<?php

namespace CSeidl\EmailComposer\Actions\Drafts;

use CSeidl\EmailComposer\Models\EmailDraft;

/**
 * Makes the given recipients the draft's selection. Those already selected keep their rows.
 *
 * @internal
 */
class SelectRecipients
{
    /** @param  array<int|string>  $recipientIds */
    public function __invoke(EmailDraft $draft, array $recipientIds): void
    {
        $selected = array_map('strval', $recipientIds);
        $current = $draft->recipients()->pluck('recipient_id')->map(fn ($id) => (string) $id)->all();

        $draft->recipients()->detach(array_values(array_diff($current, $selected)));
        $draft->recipients()->attach(array_values(array_diff($selected, $current)));
        $draft->unsetRelation('recipients');
    }
}
