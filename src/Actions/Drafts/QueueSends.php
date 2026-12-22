<?php

namespace CSeidl\EmailComposer\Actions\Drafts;

use CSeidl\EmailComposer\Enums\EmailDeliveryStatus;
use CSeidl\EmailComposer\Enums\EmailDraftStatus;
use CSeidl\EmailComposer\Jobs\SendEmailJob;
use CSeidl\EmailComposer\Models\Delivery;
use CSeidl\EmailComposer\Models\EmailDraft;
use CSeidl\EmailComposer\Models\Recipient;
use CSeidl\EmailComposer\Services\ConfigService;
use CSeidl\EmailComposer\Services\SendRateLimiter;
use Illuminate\Contracts\Queue\Factory as QueueFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Queues a sending draft's unqueued recipients, as many as the rate limits have room for.
 * Once none is pending, marks the draft cancelled while any recipient is, failed when a
 * delivery failed and none was sent, and otherwise sent.
 *
 * @internal
 */
class QueueSends
{
    /** Stops a run well inside a queue worker's default 60-second timeout. */
    public const RUN_SECONDS = 45;

    /** Outlasts a run and the chunk it is on when its time is up. */
    public const LOCK_SECONDS = 600;

    public function __construct(
        protected SendRateLimiter $limiter,
        protected QueueFactory $queue,
        protected MarkDraftSent $markDraftSent,
        protected MarkDraftFailed $markDraftFailed,
        protected MarkDraftCancelled $markDraftCancelled,
        protected ConfigService $config,
    ) {}

    public function __invoke(EmailDraft $draft): void
    {
        // Two runs at once would each fill the room in the rate limits.
        Cache::lock("email-composer:queue-sends:{$draft->getKey()}", self::LOCK_SECONDS)->get(fn () => $this->queue($draft));
    }

    protected function queue(EmailDraft $draft): void
    {
        $draft->refresh();

        if ($draft->status !== EmailDraftStatus::Sending) {
            return;
        }

        // A job may retry for a day, so a row queued longer ago than that lost its job.
        $lostBefore = now()->subDay();
        $remaining = $this->limiter->remaining();
        $room = $remaining === null
            ? PHP_INT_MAX
            : $remaining - $draft->deliveries()->inStatus(EmailDeliveryStatus::Pending)->where('queued_at', '>=', $lostBefore)->count();

        $stopAt = now()->addSeconds(self::RUN_SECONDS);

        while ($room > 0 && now()->lt($stopAt)) {
            $ids = $draft->deliveries()->inStatus(EmailDeliveryStatus::Pending)
                ->where(fn (Builder $query) => $query->whereNull('queued_at')->orWhere('queued_at', '<', $lostBefore))
                ->orderBy('recipient_id')
                ->limit(min($room, $this->config->bulkChunkSize()))
                ->pluck('id');

            if ($ids->isEmpty()) {
                break;
            }

            $queuedAt = now();
            $recipientIds = $this->claim($draft, $ids, $lostBefore, $queuedAt);
            // Trashed recipients too: their jobs mark them skipped, which ends their rows.
            $jobs = Recipient::withTrashed()->whereKey($recipientIds)->get()
                ->map(fn (Recipient $recipient) => new SendEmailJob($draft, $recipient, $queuedAt));

            $this->queue->connection($this->config->queueConnection())
                ->bulk($jobs->all(), queue: $this->config->queueName());
            $room -= $recipientIds->count();
        }

        // A cancel may have landed while these were queued, and a retry may be adding rows.
        $draft->getConnection()->transaction(function () use ($draft) {
            if ($draft->refreshForUpdate()->status !== EmailDraftStatus::Sending
                || $draft->deliveries()->inStatus(EmailDeliveryStatus::Pending)->exists()) {
                return;
            }

            match (true) {
                // A cancelled draft retried in part stays cancelled.
                $draft->deliveries()->inStatus(EmailDeliveryStatus::Cancelled)->exists() => ($this->markDraftCancelled)($draft),
                $this->sendFailed($draft) => ($this->markDraftFailed)($draft),
                default => ($this->markDraftSent)($draft),
            };
        });
    }

    /** A draft with a sent_at was sent before, so a retry that fails leaves it sent. */
    protected function sendFailed(EmailDraft $draft): bool
    {
        return $draft->sent_at === null
            && $draft->deliveries()->inStatus(EmailDeliveryStatus::Failed)->exists()
            && $draft->deliveries()->inStatus(EmailDeliveryStatus::Sent)->doesntExist();
    }

    /**
     * Stamps the rows that are still unqueued and returns their recipient ids, so a run whose
     * cache lock expired cannot queue a row another run queued. The rows are locked by id alone
     * and only until the stamp is written, before any job is pushed. A run and a worker marking
     * its email sent therefore never each hold a row the other is waiting for, so they cannot
     * deadlock.
     *
     * @param  Collection<int, int>  $ids
     * @return Collection<int, int>
     */
    protected function claim(EmailDraft $draft, Collection $ids, Carbon $lostBefore, Carbon $queuedAt): Collection
    {
        return $draft->getConnection()->transaction(function () use ($draft, $ids, $lostBefore, $queuedAt) {
            // The status and queued_at checks are in filter(), not where(), so MySQL searches by
            // id alone and locks only these rows.
            $rows = Delivery::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get()
                ->filter(fn (Delivery $row) => $row->delivery_status === EmailDeliveryStatus::Pending
                    && ($row->queued_at === null || $row->queued_at->lt($lostBefore)));

            $draft->deliveries()->whereKey($rows->modelKeys())->update(['queued_at' => $queuedAt]);

            return $rows->pluck('recipient_id')->values();
        });
    }
}
