<?php

namespace CSeidl\EmailComposer\Actions\Drafts;

use CSeidl\EmailComposer\Enums\EmailDeliveryStatus;
use CSeidl\EmailComposer\Enums\EmailDraftStatus;
use CSeidl\EmailComposer\Exceptions\InvalidDraftStatus;
use CSeidl\EmailComposer\Exceptions\NoRecipients;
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
     * @throws InvalidDraftStatus when the draft is not approved, or another send claimed it
     * @throws NoRecipients when its audience is empty or its list is gone
     */
    public function __invoke(EmailDraft $draft): void
    {
        if ($draft->status !== EmailDraftStatus::Approved) {
            throw InvalidDraftStatus::for($draft, 'cannot_send', EmailDraftStatus::Approved);
        }

        $recipientIds = $this->audienceIds($draft);

        if ($recipientIds->isEmpty()) {
            throw NoRecipients::for($draft, 'no_recipients');
        }

        $claimed = EmailDraft::whereKey($draft->getKey())
            ->where('status', EmailDraftStatus::Approved)
            ->update(['status' => EmailDraftStatus::Sending]);

        if ($claimed === 0) {
            throw InvalidDraftStatus::for($draft, 'already_sending');
        }

        $draft->status = EmailDraftStatus::Sending;
        $draft->syncOriginalAttribute('status');
        $draft->recipients()->sync($recipientIds);
        // A draft resent after a cancel goes to its whole audience again.
        $draft->deliveries()->update([
            'delivery_status' => EmailDeliveryStatus::Pending,
            'locale' => null,
            'sent_at' => null,
            'error' => null,
            'attempts' => 0,
            'queued_at' => null,
        ]);
        ($this->queueSends)($draft);
    }

    /** @return Collection<int, int> */
    protected function audienceIds(EmailDraft $draft): Collection
    {
        $query = $draft->audienceQuery()
            ?? throw NoRecipients::for($draft, 'list_missing');

        return $query->pluck((new Recipient)->getQualifiedKeyName());
    }
}
