<?php

namespace CSeidl\EmailComposer\Exceptions;

use CSeidl\EmailComposer\Models\EmailDraft;

/**
 * @final
 */
class PublishFailed extends EmailComposerException
{
    public static function for(EmailDraft $draft, string $locale): self
    {
        return new self(__('email-composer::drafts.notifications.cannot_publish', [
            'id' => $draft->id,
            'locale' => $locale,
        ]));
    }
}
