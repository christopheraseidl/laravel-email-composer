<?php

use CSeidl\EmailComposer\Actions\Drafts\ApproveDraft;
use CSeidl\EmailComposer\Models\Recipient;
use CSeidl\EmailComposer\Review\ReviewLink;
use CSeidl\EmailComposer\Unsubscribe\UnsubscribeLink;
use Illuminate\Support\Facades\Storage;
use Orchestra\Testbench\Factories\UserFactory;

beforeEach(function () {
    Storage::fake(config('email-composer.storage.disk'));

    $this->draft = reviewableDraft();
});

it('adds both headers to the review page', function () {
    $this->get(ReviewLink::for($this->draft))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Robots-Tag', 'noindex');
});

it('adds both headers to the redirect after review feedback', function () {
    $link = ReviewLink::for($this->draft);

    $this->post($link, [
        'reviewer_name' => 'Ada Reviewer',
        'reviewer_email' => 'ada@example.com',
        'comment' => 'Shorten the greeting.',
    ])
        ->assertRedirect($link)
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Robots-Tag', 'noindex');
});

it('adds both headers to view in browser and keeps its content security policy', function () {
    app(ApproveDraft::class)($this->draft, UserFactory::new()->create());

    $this->get($this->draft->viewInBrowserUrl('en'))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Robots-Tag', 'noindex')
        ->assertHeader('Content-Security-Policy', "script-src 'none'");
});

it('adds both headers to the unsubscribe pages', function (string $method) {
    $this->{$method}(UnsubscribeLink::for(Recipient::factory()->create()))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Robots-Tag', 'noindex');
})->with(['get', 'post']);
