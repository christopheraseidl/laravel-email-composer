<?php

namespace CSeidl\EmailComposer\Exceptions;

/**
 * @final
 */
class InvalidImport extends EmailComposerException
{
    /**
     * @param  string  $message  a key in the import notifications group
     */
    public static function for(string $message, ?string $column = null): self
    {
        $replace = $column === null ? [] : ['column' => $column];

        return new self(__("email-composer::import.notifications.{$message}", $replace));
    }
}
