<?php

namespace CSeidl\EmailComposer\Actions\Drafts\Concerns;

use CSeidl\EmailComposer\Enums\EmailDraftStatus;
use CSeidl\EmailComposer\Exceptions\InvalidDraftStatus;
use CSeidl\EmailComposer\Models\EmailDraft;

/**
 * @internal
 */
trait AssertsDraftStatus
{
    /**
     * @param  string  $message  a key in the drafts notifications group
     *
     * @throws InvalidDraftStatus when the draft is not in the expected status
     */
    protected function assertStatus(EmailDraft $draft, EmailDraftStatus $expected, string $message): void
    {
        if ($draft->status !== $expected) {
            throw InvalidDraftStatus::for($draft, $message, $expected);
        }
    }
}
