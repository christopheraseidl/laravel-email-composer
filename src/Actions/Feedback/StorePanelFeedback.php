<?php

namespace CSeidl\EmailComposer\Actions\Feedback;

use CSeidl\EmailComposer\Models\DraftFeedback;
use CSeidl\EmailComposer\Models\EmailDraft;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * @internal
 */
class StorePanelFeedback
{
    public function __invoke(EmailDraft $draft, Authenticatable $user, string $comment): DraftFeedback
    {
        return $draft->feedback()->create([
            'user_id' => $user->getAuthIdentifier(),
            'comment' => $comment,
        ]);
    }
}
