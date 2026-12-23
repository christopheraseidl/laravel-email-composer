<?php

namespace CSeidl\EmailComposer\Actions\Drafts;

use CSeidl\EmailComposer\Enums\EmailDraftStatus;
use CSeidl\EmailComposer\Exceptions\InvalidDraftStatus;
use CSeidl\EmailComposer\Models\EmailDraft;

/**
 * @internal
 */
class MarkDraftCancelled
{
    /** @throws InvalidDraftStatus when the draft is not sending */
    public function __invoke(EmailDraft $draft): void
    {
        throw_unless($draft->status === EmailDraftStatus::Sending, InvalidDraftStatus::for($draft, 'cannot_mark_cancelled', EmailDraftStatus::Sending));
        $draft->update([
            'status' => EmailDraftStatus::Cancelled,
        ]);
    }
}
