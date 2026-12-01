<?php

namespace CSeidl\EmailComposer\Actions\Drafts;

use CSeidl\EmailComposer\Enums\EmailDeliveryStatus;
use CSeidl\EmailComposer\Enums\EmailDraftStatus;
use CSeidl\EmailComposer\Jobs\SendEmailJob;
use CSeidl\EmailComposer\Models\EmailDraft;
use CSeidl\EmailComposer\Models\Recipient;
use CSeidl\EmailComposer\Services\ConfigService;
use CSeidl\EmailComposer\Services\SendRateLimiter;
use Illuminate\Contracts\Queue\Factory as QueueFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Queues a sending draft's unqueued recipients, as many as the rate limits have room for,
 * and once none is pending, marks the draft sent, or cancelled while any recipient is. SendDraft runs it on Send, and the
 * scheduled email-composer:queue-sends command runs it again for the rest. Nothing waits
 * in the queue: a recipient not queued yet waits in its pivot row.
 *
 * @internal
 */
class QueueSends
{
    public function __construct(
        protected SendRateLimiter $limiter,
        protected QueueFactory $queue,
        protected MarkDraftSent $markDraftSent,
        protected MarkDraftCancelled $markDraftCancelled,
        protected ConfigService $config,
    ) {}

    public function __invoke(EmailDraft $draft): void
    {
        // A dispatch and a scheduled run, or two servers, must not queue the same rows.
        Cache::lock("email-composer:queue-sends:{$draft->getKey()}", 60)->get(fn () => $this->queue($draft));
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

        while ($room > 0) {
            $ids = $draft->deliveries()->inStatus(EmailDeliveryStatus::Pending)
                ->where(fn (Builder $query) => $query->whereNull('queued_at')->orWhere('queued_at', '<', $lostBefore))
                ->orderBy('recipient_id')
                ->limit(min($room, $this->config->bulkChunkSize()))
                ->pluck('recipient_id');

            if ($ids->isEmpty()) {
                break;
            }

            $queuedAt = now();
            $draft->deliveries()->inStatus(EmailDeliveryStatus::Pending)->whereIn('recipient_id', $ids)->update(['queued_at' => $queuedAt]);
            // Trashed recipients too: their jobs mark them skipped, which ends their rows.
            $jobs = Recipient::withTrashed()->whereKey($ids)->get()
                ->map(fn (Recipient $recipient) => new SendEmailJob($draft, $recipient, $queuedAt));

            $this->queue->connection($this->config->queueConnection())
                ->bulk($jobs->all(), queue: $this->config->queueName());
            $room -= $ids->count();
        }

        // A cancel may have landed while these were queued, and a retry may be adding rows.
        $draft->getConnection()->transaction(function () use ($draft) {
            if ($draft->refreshForUpdate()->status !== EmailDraftStatus::Sending
                || $draft->deliveries()->inStatus(EmailDeliveryStatus::Pending)->exists()) {
                return;
            }

            // A cancelled draft retried in part stays cancelled.
            $draft->deliveries()->inStatus(EmailDeliveryStatus::Cancelled)->exists()
                ? ($this->markDraftCancelled)($draft)
                : ($this->markDraftSent)($draft);
        });
    }
}
