<?php

namespace CSeidl\EmailComposer\Actions\Drafts;

use CSeidl\EmailComposer\Models\EmailDraft;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Saves an unsaved draft under its author.
 *
 * @internal
 */
class CreateDraft
{
    public function __invoke(EmailDraft $draft, Authenticatable $author): void
    {
        $draft->author_id = $author->getAuthIdentifier();
        $draft->save();
    }
}
