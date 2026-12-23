<?php

namespace CSeidl\EmailComposer\Exceptions;

use CSeidl\EmailComposer\Models\EmailDraft;

/**
 * @final
 */
class NoRecipients extends EmailComposerException
{
    /**
     * @param  string  $message  a key in the drafts notifications group
     */
    public static function for(EmailDraft $draft, string $message): self
    {
        return new self(__("email-composer::drafts.notifications.{$message}", ['id' => $draft->id]));
    }
}
