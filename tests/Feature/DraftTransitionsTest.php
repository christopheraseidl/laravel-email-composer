<?php

use CSeidl\EmailComposer\Actions\Drafts\ApproveDraft;
use CSeidl\EmailComposer\Actions\Drafts\MarkDraftCancelled;
use CSeidl\EmailComposer\Actions\Drafts\MarkDraftSent;
use CSeidl\EmailComposer\Actions\Drafts\ReturnDraftToDraft;
use CSeidl\EmailComposer\Actions\Drafts\SubmitDraft;
use CSeidl\EmailComposer\Enums\EmailDraftStatus;
use CSeidl\EmailComposer\Exceptions\InvalidDraftStatus;
use CSeidl\EmailComposer\Exceptions\MissingTemplate;
use CSeidl\EmailComposer\Exceptions\PublishFailed;
use CSeidl\EmailComposer\Models\EmailDraft;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToWriteFile;
use Orchestra\Testbench\Factories\UserFactory;

beforeEach(fn () => Storage::fake(config('email-composer.storage.disk')));

it('submits a draft for review', function () {
    $draft = draftWithTemplate();

    app(SubmitDraft::class)($draft);

    expect($draft->fresh())
        ->status->toBe(EmailDraftStatus::UnderReview)
        ->submitted_at->not->toBeNull();
});

it('submits a draft created without a status', function () {
    $draft = EmailDraft::create(['subject' => ['en' => 'Welcome'], 'placeholders' => []]);

    app(SubmitDraft::class)($draft);

    expect($draft->fresh()->status)->toBe(EmailDraftStatus::UnderReview);
});

it('refuses to return a draft created without a status', function () {
    $draft = EmailDraft::create(['subject' => ['en' => 'Welcome'], 'placeholders' => []]);

    expect(fn () => app(ReturnDraftToDraft::class)($draft))->toThrow(InvalidDraftStatus::class);
});

it('approves a draft under review', function () {
    $approver = UserFactory::new()->create();
    $draft = EmailDraft::factory()->underReview()->create();

    app(ApproveDraft::class)($draft, $approver);

    expect($draft->fresh())
        ->status->toBe(EmailDraftStatus::Approved)
        ->approved_at->not->toBeNull()
        ->approved_by->toBe($approver->getKey());
});

it('publishes the rendered locales when approved', function () {
    $draft = EmailDraft::factory()->underReview()->create();

    app(ApproveDraft::class)($draft, UserFactory::new()->create());

    $files = $draft->fresh()->public_files;
    expect($files)->toHaveKeys(['en', 'es']);
    foreach ($files as $path) {
        Storage::disk(config('email-composer.storage.disk'))->assertExists($path);
    }
});

it('returns a draft under review to draft', function () {
    $draft = EmailDraft::factory()->underReview()->create();

    app(ReturnDraftToDraft::class)($draft);

    expect($draft->fresh())
        ->status->toBe(EmailDraftStatus::Draft)
        ->submitted_at->toBeNull();
});

it('returns an approved draft to draft and clears the approval', function () {
    $draft = EmailDraft::factory()->approved()->create();

    app(ReturnDraftToDraft::class)($draft);

    expect($draft->fresh())
        ->status->toBe(EmailDraftStatus::Draft)
        ->submitted_at->toBeNull()
        ->approved_at->toBeNull()
        ->approved_by->toBeNull();
});

it('unpublishes an approved draft returned to draft', function () {
    $draft = EmailDraft::factory()->underReview()->create();
    app(ApproveDraft::class)($draft, UserFactory::new()->create());
    $paths = $draft->fresh()->public_files;

    app(ReturnDraftToDraft::class)($draft->fresh());

    foreach ($paths as $path) {
        Storage::disk(config('email-composer.storage.disk'))->assertMissing($path);
    }
    expect($draft->fresh()->public_files)->toBeNull();
});

it('refuses to approve a draft with no template', function () {
    $draft = EmailDraft::factory()->underReview()->create([
        'email_template_id' => null,
        'template_key' => null,
    ]);

    expect(fn () => app(ApproveDraft::class)($draft, UserFactory::new()->create()))
        ->toThrow(MissingTemplate::class, "Draft #{$draft->id} has no resolvable template.");

    expect($draft->fresh()->status)->toBe(EmailDraftStatus::UnderReview);
});

it('leaves the draft under review when the disk cannot store a file', function (Closure $put) {
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('put')->andReturnUsing($put);
    Storage::shouldReceive('disk')->with(config('email-composer.storage.disk'))->andReturn($disk);
    $draft = EmailDraft::factory()->underReview()->create();

    expect(fn () => app(ApproveDraft::class)($draft, UserFactory::new()->create()))
        ->toThrow(PublishFailed::class, "Cannot publish draft #{$draft->id}: the 'en' file could not be stored.");

    expect($draft->fresh())
        ->status->toBe(EmailDraftStatus::UnderReview)
        ->approved_at->toBeNull()
        ->public_files->toBeNull();
})->with([
    'returns false' => [fn () => false],
    'throws' => [fn (string $path) => throw UnableToWriteFile::atLocation($path)],
]);

it('refuses a draft another request has moved on', function (string $state, EmailDraftStatus $movedTo, string $action, string $message) {
    $draft = $state === 'draft'
        ? EmailDraft::factory()->create()
        : EmailDraft::factory()->{$state}()->create();
    $stale = EmailDraft::find($draft->getKey());
    $draft->update(['status' => $movedTo]);

    $call = $action === ApproveDraft::class
        ? fn () => app($action)($stale, UserFactory::new()->create())
        : fn () => app($action)($stale);

    expect($call)->toThrow(InvalidDraftStatus::class, sprintf($message, $draft->id));

    expect($draft->fresh())
        ->status->toBe($movedTo)
        ->public_files->toBe($draft->public_files);
})->with([
    'submit a draft already submitted' => ['draft', EmailDraftStatus::UnderReview, SubmitDraft::class, 'Cannot submit draft #%d:'],
    'approve a draft returned to draft' => ['underReview', EmailDraftStatus::Draft, ApproveDraft::class, 'Cannot approve draft #%d:'],
    'return a draft already sending' => ['approved', EmailDraftStatus::Sending, ReturnDraftToDraft::class, 'Cannot return draft #%d to draft:'],
]);

it('rejects an invalid transition', function (string $state, string $action, string $message) {
    $draft = $state === 'draft'
        ? EmailDraft::factory()->create()
        : EmailDraft::factory()->{$state}()->create();

    $call = $action === ApproveDraft::class
        ? fn () => app($action)($draft, UserFactory::new()->create())
        : fn () => app($action)($draft);

    expect($call)->toThrow(InvalidDraftStatus::class, sprintf($message, $draft->id));
})->with([
    'approve while in draft' => ['draft', ApproveDraft::class, 'Cannot approve draft #%d:'],
    'mark sent while in draft' => ['draft', MarkDraftSent::class, 'Cannot mark draft #%d as sent:'],
    'return a draft to draft' => ['draft', ReturnDraftToDraft::class, 'Cannot return draft #%d to draft:'],
    'submit while under review' => ['underReview', SubmitDraft::class, 'Cannot submit draft #%d:'],
    'mark sent while under review' => ['underReview', MarkDraftSent::class, 'Cannot mark draft #%d as sent:'],
    'submit while approved' => ['approved', SubmitDraft::class, 'Cannot submit draft #%d:'],
    'return a sending draft to draft' => ['sending', ReturnDraftToDraft::class, 'Cannot return draft #%d to draft:'],
    'return a sent draft to draft' => ['sent', ReturnDraftToDraft::class, 'Cannot return draft #%d to draft:'],
    'mark an approved draft sent' => ['approved', MarkDraftSent::class, 'Cannot mark draft #%d as sent:'],
    'mark an already sent draft sent' => ['sent', MarkDraftSent::class, 'Cannot mark draft #%d as sent:'],
    'mark an approved draft cancelled' => ['approved', MarkDraftCancelled::class, 'Cannot mark draft #%d as cancelled:'],
    'submit a sent draft' => ['sent', SubmitDraft::class, 'Cannot submit draft #%d:'],
]);
