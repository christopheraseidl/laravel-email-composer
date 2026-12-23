<?php

namespace CSeidl\EmailComposer\Actions\Drafts;

use CSeidl\EmailComposer\Enums\EmailDraftStatus;
use CSeidl\EmailComposer\Exceptions\InvalidDraftStatus;
use CSeidl\EmailComposer\Exceptions\MissingTemplate;
use CSeidl\EmailComposer\Exceptions\PublishFailed;
use CSeidl\EmailComposer\Models\EmailDraft;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * @final
 */
class ApproveDraft
{
    /** @internal */
    public function __construct(protected PublishDraft $publishDraft) {}

    /**
     * @throws InvalidDraftStatus when the draft is not under review
     * @throws MissingTemplate when the draft has no template
     * @throws PublishFailed when a file cannot be stored
     */
    public function __invoke(EmailDraft $draft, Authenticatable $approver): void
    {
        // Publishes first, so a draft is never approved without its files.
        $draft->getConnection()->transaction(function () use ($draft, $approver) {
            throw_unless($draft->refreshForUpdate()->canBeApproved(), InvalidDraftStatus::for($draft, 'cannot_approve', EmailDraftStatus::UnderReview));

            ($this->publishDraft)($draft);

            $draft->update([
                'status' => EmailDraftStatus::Approved,
                'approved_at' => now(),
                'approved_by' => $approver->getAuthIdentifier(),
            ]);
        });
    }
}
