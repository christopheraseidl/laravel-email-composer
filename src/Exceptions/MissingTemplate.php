<?php

namespace CSeidl\EmailComposer\Exceptions;

use CSeidl\EmailComposer\Models\EmailDraft;

/**
 * @final
 */
class MissingTemplate extends EmailComposerException
{
    public static function for(EmailDraft $draft): self
    {
        return new self(__('email-composer::drafts.notifications.no_template', ['id' => $draft->id]));
    }
}
