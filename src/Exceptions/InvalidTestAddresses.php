<?php

namespace CSeidl\EmailComposer\Exceptions;

use Illuminate\Contracts\Validation\Validator;

/**
 * @final
 */
class InvalidTestAddresses extends EmailComposerException
{
    public static function for(Validator $validator): self
    {
        return new self($validator->errors()->first());
    }
}
