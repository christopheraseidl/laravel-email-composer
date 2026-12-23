<?php

namespace CSeidl\EmailComposer\Actions\Drafts;

use CSeidl\EmailComposer\Enums\EmailDraftStatus;
use CSeidl\EmailComposer\Exceptions\InvalidDraftStatus;
use CSeidl\EmailComposer\Models\EmailDraft;

/**
 * @final
 */
class SubmitDraft
{
    /** @throws InvalidDraftStatus when the draft is not a draft */
    public function __invoke(EmailDraft $draft): void
    {
        $draft->getConnection()->transaction(function () use ($draft) {
            throw_unless($draft->refreshForUpdate()->canBeSubmitted(), InvalidDraftStatus::for($draft, 'cannot_submit', EmailDraftStatus::Draft));

            $draft->update([
                'status' => EmailDraftStatus::UnderReview,
                'submitted_at' => now(),
            ]);
        });
    }
}
