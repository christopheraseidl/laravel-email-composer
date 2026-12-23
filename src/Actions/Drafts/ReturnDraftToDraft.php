<?php

namespace CSeidl\EmailComposer\Actions\Drafts;

use CSeidl\EmailComposer\Enums\EmailDraftStatus;
use CSeidl\EmailComposer\Exceptions\InvalidDraftStatus;
use CSeidl\EmailComposer\Models\EmailDraft;

/**
 * @final
 */
class ReturnDraftToDraft
{
    /** @internal */
    public function __construct(protected UnpublishDraft $unpublishDraft) {}

    /** @throws InvalidDraftStatus when the draft is a draft, sending or sent */
    public function __invoke(EmailDraft $draft): void
    {
        $draft->getConnection()->transaction(function () use ($draft) {
            throw_unless($draft->refreshForUpdate()->canReturnToDraft(), InvalidDraftStatus::for($draft, 'cannot_return'));

            $draft->update([
                'status' => EmailDraftStatus::Draft,
                'submitted_at' => null,
                'approved_at' => null,
                'approved_by' => null,
            ]);
        });

        ($this->unpublishDraft)($draft);
    }
}
