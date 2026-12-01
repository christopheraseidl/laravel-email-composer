<?php

namespace CSeidl\EmailComposer\Actions\Drafts;

use CSeidl\EmailComposer\Enums\EmailDraftStatus;
use CSeidl\EmailComposer\Exceptions\InvalidDraftStatus;
use CSeidl\EmailComposer\Models\EmailDraft;

/**
 * @internal
 */
class MarkDraftSent
{
    /** @throws InvalidDraftStatus when the draft is not sending */
    public function __invoke(EmailDraft $draft): void
    {
        throw_unless($draft->status === EmailDraftStatus::Sending, InvalidDraftStatus::for($draft, 'cannot_mark_sent', EmailDraftStatus::Sending));
        // A retry ends sent again and keeps the first send's time.
        $draft->update([
            'status' => EmailDraftStatus::Sent,
            'sent_at' => $draft->sent_at ?? now(),
        ]);
    }
}
