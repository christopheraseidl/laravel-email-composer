<?php

namespace CSeidl\EmailComposer\Actions\Drafts;

use CSeidl\EmailComposer\Actions\Drafts\Concerns\AssertsDraftStatus;
use CSeidl\EmailComposer\Enums\EmailDraftStatus;
use CSeidl\EmailComposer\Exceptions\InvalidDraftStatus;
use CSeidl\EmailComposer\Exceptions\MissingTemplate;
use CSeidl\EmailComposer\Models\EmailDraft;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * @final
 */
class ApproveDraft
{
    use AssertsDraftStatus;

    /** @internal */
    public function __construct(protected PublishDraft $publishDraft) {}

    /**
     * @throws InvalidDraftStatus when the draft is not under review
     * @throws MissingTemplate when the draft has no template
     */
    public function __invoke(EmailDraft $draft, Authenticatable $approver): void
    {
        $this->assertStatus($draft, EmailDraftStatus::UnderReview, 'cannot_approve');

        if (! $draft->resolveTemplate()) {
            throw MissingTemplate::for($draft);
        }

        $draft->update([
            'status' => EmailDraftStatus::Approved,
            'approved_at' => now(),
            'approved_by' => $approver->getAuthIdentifier(),
        ]);

        ($this->publishDraft)($draft->refresh());
    }
}
