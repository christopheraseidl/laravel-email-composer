<?php

use CSeidl\EmailComposer\Actions\Feedback\StorePanelFeedback;
use CSeidl\EmailComposer\Models\EmailDraft;
use CSeidl\EmailComposer\Tests\Fixtures\User;

it('stores open feedback from a panel user on the draft', function () {
    $draft = EmailDraft::factory()->underReview()->create();
    $user = User::factory()->create();

    $feedback = app(StorePanelFeedback::class)($draft, $user, 'Shorten the greeting.');

    expect($feedback->fresh())
        ->email_draft_id->toBe($draft->id)
        ->user_id->toBe($user->id)
        ->reviewer_name->toBeNull()
        ->reviewer_email->toBeNull()
        ->comment->toBe('Shorten the greeting.')
        ->resolved->toBeFalse();
});
