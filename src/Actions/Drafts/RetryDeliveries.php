<?php

namespace CSeidl\EmailComposer\Actions\Drafts;

use CSeidl\EmailComposer\Enums\EmailDeliveryStatus;
use CSeidl\EmailComposer\Enums\EmailDraftStatus;
use CSeidl\EmailComposer\Exceptions\InvalidDraftStatus;
use CSeidl\EmailComposer\Exceptions\NoRecipients;
use CSeidl\EmailComposer\Models\EmailDraft;

/**
 * Sends a draft again to the chosen recipients it did not reach: those that failed or were
 * cancelled. The draft is sending until QueueSends finds none pending. Failure rows stay.
 *
 * @final
 */
class RetryDeliveries
{
    /** @internal */
    public function __construct(protected QueueSends $queueSends) {}

    /**
     * @param  array<int, int|string>  $recipientIds  recipients in other statuses are left alone
     * @return int the recipients sent again
     *
     * @throws InvalidDraftStatus when the draft is not sending, sent or cancelled
     * @throws NoRecipients when none of the recipients failed or was cancelled
     */
    public function __invoke(EmailDraft $draft, array $recipientIds): int
    {
        // With the draft row locked, so QueueSends never marks it sent while the rows are reset.
        $reset = $draft->getConnection()->transaction(function () use ($draft, $recipientIds) {
            if (! $draft->refreshForUpdate()->status->hasStartedSending()) {
                throw InvalidDraftStatus::for($draft, 'cannot_retry');
            }

            $reset = $draft->deliveries()
                ->whereIn('recipient_id', $recipientIds)
                ->unreached()
                ->update([
                    'delivery_status' => EmailDeliveryStatus::Pending,
                    'error' => null,
                    'sent_at' => null,
                    'attempts' => 0,
                    // A failed job retried by hand would otherwise still match its row.
                    'queued_at' => null,
                ]);

            if ($reset === 0) {
                throw NoRecipients::for($draft, 'nothing_to_retry');
            }

            if ($draft->status !== EmailDraftStatus::Sending) {
                $draft->update(['status' => EmailDraftStatus::Sending]);
            }

            return $reset;
        });

        ($this->queueSends)($draft);

        return $reset;
    }
}
