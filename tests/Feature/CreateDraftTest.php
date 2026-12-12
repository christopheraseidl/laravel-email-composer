<?php

use CSeidl\EmailComposer\Actions\Drafts\CreateDraft;
use CSeidl\EmailComposer\Models\EmailDraft;
use CSeidl\EmailComposer\Tests\Fixtures\User;

it('saves a new draft under its author with its translations', function () {
    $author = User::factory()->create();
    $draft = (new EmailDraft)
        ->setTranslations('subject', ['en' => 'Hello', 'es' => 'Hola'])
        ->setTranslations('placeholders', ['en' => ['greeting' => 'Hi'], 'es' => ['greeting' => 'Buenas']]);

    app(CreateDraft::class)($draft, $author);

    $saved = EmailDraft::sole();

    expect($saved->author_id)->toBe($author->id)
        ->and($saved->getTranslations('subject'))->toEqual(['en' => 'Hello', 'es' => 'Hola'])
        ->and($saved->getTranslations('placeholders'))->toEqual(['en' => ['greeting' => 'Hi'], 'es' => ['greeting' => 'Buenas']]);
});
