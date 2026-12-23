<?php

use CSeidl\EmailComposer\Actions\Drafts\PublishDraft;
use CSeidl\EmailComposer\Actions\Drafts\RenderDraft;
use CSeidl\EmailComposer\Actions\Drafts\UnpublishDraft;
use CSeidl\EmailComposer\Models\EmailDraft;
use CSeidl\EmailComposer\Models\EmailTemplate;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake(config('email-composer.storage.disk')));

/** @param array<string, mixed> $attributes */
function publishableDraft(array $attributes = []): EmailDraft
{
    $template = EmailTemplate::factory()->create([
        'body' => '<div>[[ body ]]</div>',
        'placeholders' => ['body'],
    ]);

    return EmailDraft::factory()->create([
        'email_template_id' => $template->id,
        ...$attributes,
    ]);
}

function expectedFolder(EmailDraft $draft): string
{
    return hash_hmac('sha256', (string) $draft->getKey(), (string) config('app.key'));
}

it('writes one file per content locale plus the default', function () {
    // es only in subject, fr only in placeholders, en only as the default.
    $draft = publishableDraft([
        'subject' => ['es' => 'Bienvenido'],
        'placeholders' => ['fr' => ['body' => 'Corps français.']],
    ]);

    $paths = app(PublishDraft::class)($draft);

    $base = 'email-composer/drafts/'.expectedFolder($draft);
    expect($paths)->toBe([
        'es' => "{$base}/es.txt",
        'fr' => "{$base}/fr.txt",
        'en' => "{$base}/en.txt",
    ]);

    $disk = Storage::disk(config('email-composer.storage.disk'));
    foreach ($paths as $path) {
        $disk->assertExists($path);
    }
    expect($disk->allFiles($base))->toHaveCount(3);
});

it('writes the files private', function () {
    $draft = publishableDraft();

    $path = app(PublishDraft::class)($draft)['en'];

    expect(Storage::disk(config('email-composer.storage.disk'))->getVisibility($path))->toBe('private');
})->skipOnWindows(); // Visibility is read from Unix permissions, which Windows lacks.

it('saves the locale to path map on the draft', function () {
    $draft = publishableDraft();

    $paths = app(PublishDraft::class)($draft);

    expect($draft->fresh()->public_files)->toBe($paths);
});

it('stores the rendered body for each locale', function () {
    $draft = publishableDraft([
        'subject' => ['en' => 'Welcome', 'es' => 'Bienvenido'],
        'placeholders' => [
            'en' => ['body' => 'English body.'],
            'es' => ['body' => 'Cuerpo español.'],
        ],
    ]);

    $paths = app(PublishDraft::class)($draft);
    $disk = Storage::disk(config('email-composer.storage.disk'));

    expect($disk->get($paths['en']))
        ->toBe(app(RenderDraft::class)($draft, 'en'))
        ->toContain('English body.')
        ->not->toContain('Cuerpo español.');

    expect($disk->get($paths['es']))
        ->toBe(app(RenderDraft::class)($draft, 'es'))
        ->toContain('Cuerpo español.')
        ->not->toContain('English body.');
});

it('trims slashes from the configured storage path', function () {
    config()->set('email-composer.storage.path', '/custom/root/');
    $draft = publishableDraft(['subject' => ['en' => 'Welcome'], 'placeholders' => []]);

    $paths = app(PublishDraft::class)($draft);

    expect($paths)->toBe(['en' => 'custom/root/drafts/'.expectedFolder($draft).'/en.txt']);
});

it('stores each draft under a folder that does not reveal its id', function () {
    $first = publishableDraft();
    $second = publishableDraft();

    $publisher = app(PublishDraft::class);
    $firstFolder = dirname($publisher($first)['en']);
    $secondFolder = dirname($publisher($second)['en']);

    expect(basename($firstFolder))
        ->toMatch('/^[0-9a-f]{64}$/')
        ->not->toBe((string) $first->id);
    expect($firstFolder)->not->toBe($secondFolder);
});

it('overwrites the same files when a draft is published again', function () {
    $draft = publishableDraft();
    $publisher = app(PublishDraft::class);

    $paths = $publisher($draft);

    expect($publisher($draft))->toBe($paths);
    expect(Storage::disk(config('email-composer.storage.disk'))->allFiles('email-composer/drafts'))
        ->toHaveCount(count($paths));
});

it('deletes the published files and clears them from the draft', function () {
    $draft = publishableDraft(['subject' => ['en' => 'Welcome', 'es' => 'Bienvenido']]);
    $other = publishableDraft();
    $publisher = app(PublishDraft::class);

    $paths = $publisher($draft);
    $otherPaths = $publisher($other);

    app(UnpublishDraft::class)($draft);

    $disk = Storage::disk(config('email-composer.storage.disk'));
    foreach ($paths as $path) {
        $disk->assertMissing($path);
    }
    foreach ($otherPaths as $path) {
        $disk->assertExists($path);
    }
    expect($draft->fresh()->public_files)->toBeNull();
});

it('deletes files from locales the draft no longer has', function () {
    $draft = publishableDraft(['subject' => ['en' => 'Welcome', 'es' => 'Bienvenido']]);
    $publisher = app(PublishDraft::class);
    $publisher($draft);

    $draft->forceFill(['public_files' => ['en' => 'email-composer/drafts/'.expectedFolder($draft).'/en.txt']])->save();

    app(UnpublishDraft::class)($draft);

    expect(Storage::disk(config('email-composer.storage.disk'))->allFiles('email-composer/drafts'))->toBeEmpty();
});

it('unpublishes a draft that was never published', function () {
    $draft = publishableDraft();

    app(UnpublishDraft::class)($draft);

    expect($draft->fresh()->public_files)->toBeNull();
});

it('renders the layout text of each copy in its own locale', function () {
    app()->setLocale('en');
    useTranslatedLayout();
    $draft = publishableDraft(['subject' => ['en' => 'Welcome', 'es' => 'Bienvenido']]);

    $paths = app(PublishDraft::class)($draft);
    $disk = Storage::disk(config('email-composer.storage.disk'));

    expect($disk->get($paths['en']))
        ->toContain('English layout line')
        ->not->toContain('Línea de diseño en español');

    expect($disk->get($paths['es']))
        ->toContain('Línea de diseño en español')
        ->not->toContain('English layout line');
});
