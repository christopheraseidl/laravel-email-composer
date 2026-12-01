<?php

namespace CSeidl\EmailComposer\Actions\Drafts;

use CSeidl\EmailComposer\Enums\EmailDeliveryStatus;
use CSeidl\EmailComposer\Enums\EmailDraftStatus;
use CSeidl\EmailComposer\Exceptions\InvalidDraftStatus;
use CSeidl\EmailComposer\Models\EmailDraft;

/**
 * Cancels every recipient not sent yet, and the draft. A job already queued finds its
 * row cancelled and sends nothing; one already sending finishes.
 *
 * A cancelled retry of a sent draft instead fails its recipients again, so they can be
 * retried, and leaves the draft sent.
 *
 * @final
 */
class CancelSend
{
    /** @internal */
    public function __construct(
        protected MarkDraftSent $markDraftSent,
        protected MarkDraftCancelled $markDraftCancelled,
    ) {}

    /** @throws InvalidDraftStatus when the draft is not sending */
    public function __invoke(EmailDraft $draft): void
    {
        // With the draft row locked, so a retry adds no rows while these are cancelled.
        $draft->getConnection()->transaction(function () use ($draft) {
            if ($draft->refreshForUpdate()->status !== EmailDraftStatus::Sending) {
                throw InvalidDraftStatus::for($draft, 'cannot_cancel', EmailDraftStatus::Sending);
            }

            $pending = $draft->deliveries()->inStatus(EmailDeliveryStatus::Pending);

            if ($draft->isRetryingSent()) {
                $pending->update([
                    'delivery_status' => EmailDeliveryStatus::Failed,
                    'error' => __('email-composer::drafts.deliveries.retry_cancelled'),
                ]);
                ($this->markDraftSent)($draft);

                return;
            }

            $pending->update(['delivery_status' => EmailDeliveryStatus::Cancelled]);
            ($this->markDraftCancelled)($draft);
        });
    }
}
