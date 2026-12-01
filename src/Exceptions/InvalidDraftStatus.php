<?php

namespace CSeidl\EmailComposer\Exceptions;

use CSeidl\EmailComposer\Enums\EmailDraftStatus;
use CSeidl\EmailComposer\Models\EmailDraft;

/**
 * @final
 */
class InvalidDraftStatus extends EmailComposerException
{
    /**
     * @param  string  $message  a key in the drafts notifications group
     */
    public static function for(EmailDraft $draft, string $message, ?EmailDraftStatus $expected = null): self
    {
        $replace = [
            'id' => $draft->id,
            'status' => $draft->status->label(),
        ];

        if ($expected !== null) {
            $replace['expected'] = $expected->label();
        }

        return new self(__("email-composer::drafts.notifications.{$message}", $replace));
    }
}
