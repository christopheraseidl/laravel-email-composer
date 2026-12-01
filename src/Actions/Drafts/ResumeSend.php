<?php

namespace CSeidl\EmailComposer\Actions\Drafts;

use CSeidl\EmailComposer\Enums\EmailDraftStatus;
use CSeidl\EmailComposer\Exceptions\InvalidDraftStatus;
use CSeidl\EmailComposer\Exceptions\NoRecipients;
use CSeidl\EmailComposer\Models\EmailDraft;

/**
 * Sends a cancelled draft to the recipients it did not reach, cancelled or failed, and not to
 * those already sent to. The draft is sent once they are.
 *
 * @final
 */
class ResumeSend
{
    /** @internal */
    public function __construct(protected RetryDeliveries $retryDeliveries) {}

    /**
     * @return int the recipients sent to
     *
     * @throws InvalidDraftStatus when the draft is not cancelled
     * @throws NoRecipients when every recipient was sent to or skipped
     */
    public function __invoke(EmailDraft $draft): int
    {
        if ($draft->status !== EmailDraftStatus::Cancelled) {
            throw InvalidDraftStatus::for($draft, 'cannot_resume', EmailDraftStatus::Cancelled);
        }

        $recipientIds = $draft->deliveries()->unreached()->pluck('recipient_id')->all();

        if ($recipientIds === []) {
            throw NoRecipients::for($draft, 'nothing_to_resume');
        }

        return ($this->retryDeliveries)($draft, $recipientIds);
    }
}
