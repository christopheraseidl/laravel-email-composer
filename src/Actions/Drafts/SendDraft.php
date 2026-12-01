<?php

namespace CSeidl\EmailComposer\Actions\Drafts;

use CSeidl\EmailComposer\Enums\EmailDeliveryStatus;
use CSeidl\EmailComposer\Enums\EmailDraftStatus;
use CSeidl\EmailComposer\Exceptions\InvalidDraftStatus;
use CSeidl\EmailComposer\Exceptions\NoRecipients;
use CSeidl\EmailComposer\Models\Delivery;
use CSeidl\EmailComposer\Models\EmailDraft;
use CSeidl\EmailComposer\Models\Recipient;
use Illuminate\Support\Collection;

/**
 * Marks the draft sending and queues its first sends. QueueSends marks it sent once every
 * recipient has a result.
 *
 * @final
 */
class SendDraft
{
    /** @internal */
    public function __construct(protected QueueSends $queueSends) {}

    /**
     * @throws InvalidDraftStatus when the draft is not approved
     * @throws NoRecipients when its audience is empty or its list is gone
     */
    public function __invoke(EmailDraft $draft): void
    {
        // With the draft row locked, so nothing acts on the delivery rows until all are written.
        $draft->getConnection()->transaction(function () use ($draft) {
            throw_unless($draft->refreshForUpdate()->canBeSent(), InvalidDraftStatus::for($draft, 'cannot_send', EmailDraftStatus::Approved));

            $recipientIds = $this->audienceIds($draft);

            if ($recipientIds->isEmpty()) {
                throw NoRecipients::for($draft, 'no_recipients');
            }

            $this->resetDeliveries($draft, $recipientIds);
            $draft->update(['status' => EmailDraftStatus::Sending]);
        });

        ($this->queueSends)($draft);
    }

    /** @return Collection<int, int> */
    protected function audienceIds(EmailDraft $draft): Collection
    {
        $query = $draft->audienceQuery()
            ?? throw NoRecipients::for($draft, 'list_missing');

        return $query->pluck((new Recipient)->getQualifiedKeyName());
    }

    /**
     * Gives each recipient one pending row and deletes the rest. Not sync(), which inserts one row per query.
     *
     * @param  Collection<int, int>  $recipientIds
     */
    protected function resetDeliveries(EmailDraft $draft, Collection $recipientIds): void
    {
        $existingIds = $draft->deliveries()->pluck('recipient_id');

        foreach ($existingIds->diff($recipientIds)->chunk(1000) as $ids) {
            $draft->deliveries()->whereIn('recipient_id', $ids)->delete();
        }

        // A draft resent after a cancel goes to its whole audience again.
        $draft->deliveries()->update([
            'delivery_status' => EmailDeliveryStatus::Pending,
            'locale' => null,
            'sent_at' => null,
            'error' => null,
            'attempts' => 0,
            'queued_at' => null,
        ]);

        $now = now();

        foreach ($recipientIds->diff($existingIds)->chunk(400) as $ids) {
            Delivery::query()->insert($ids->map(fn (int $id) => [
                'email_draft_id' => $draft->getKey(),
                'recipient_id' => $id,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all());
        }
    }
}
