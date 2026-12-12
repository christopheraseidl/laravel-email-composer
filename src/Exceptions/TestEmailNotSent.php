<?php

namespace CSeidl\EmailComposer\Exceptions;

use Throwable;

/**
 * @final
 */
class TestEmailNotSent extends EmailComposerException
{
    public static function for(string $email, Throwable $previous): self
    {
        return new self(__('email-composer::drafts.notifications.test_email_failed', [
            'email' => $email,
            'error' => $previous->getMessage(),
        ]), previous: $previous);
    }
}
