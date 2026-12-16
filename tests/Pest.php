<?php

use CSeidl\EmailComposer\Actions\Drafts\ApproveDraft;
use CSeidl\EmailComposer\Models\EmailDraft;
use CSeidl\EmailComposer\Models\EmailTemplate;
use CSeidl\EmailComposer\Tests\TestCase;
use Illuminate\Support\Facades\View;
use Orchestra\Testbench\Factories\UserFactory;

uses(TestCase::class)->in(__DIR__);

/** Per parallel worker, so one worker's cleanup leaves another's files alone. */
function csvFixturePrefix(): string
{
    return sys_get_temp_dir().'/email-composer-import-'.(getenv('TEST_TOKEN') ?: '0').'-';
}

function csvFixture(string $contents): string
{
    $path = csvFixturePrefix().bin2hex(random_bytes(4)).'.csv';
    file_put_contents($path, $contents);

    return $path;
}

/**
 * Run every queued job on the database queue, the way a worker would. The worker's
 * default 128 MB limit stops it after one job in a long-running test process.
 */
function workDatabaseQueue(bool $once = false): void
{
    test()->artisan('queue:work', [
        'connection' => 'database',
        '--sleep' => 0,
        '--memory' => 4096,
        $once ? '--once' : '--stop-when-empty' => true,
    ]);
}

/**
 * Create a draft backed by a template that declares the given placeholders.
 *
 * @param  array<string, mixed>  $attributes
 * @param  array<int, string>  $placeholders
 */
function draftWithTemplate(array $attributes = [], array $placeholders = ['greeting', 'body']): EmailDraft
{
    $template = EmailTemplate::factory()->create([
        'key' => 'greeting-and-body',
        'body' => '<div>[[ greeting ]]</div><div>[[ body ]]</div>',
        'placeholders' => $placeholders,
    ]);

    return EmailDraft::factory()->create([
        'email_template_id' => $template->id,
        ...$attributes,
    ]);
}

/** @param  array<string, mixed>  $attributes */
function reviewableDraft(array $attributes = []): EmailDraft
{
    $template = EmailTemplate::factory()->create([
        'body' => '<div>[[ greeting ]]</div>',
        'placeholders' => ['greeting'],
    ]);

    return EmailDraft::factory()->underReview()->create([
        'email_template_id' => $template->id,
        'subject' => ['en' => 'Spring update', 'es' => 'Novedades de primavera'],
        'placeholders' => ['en' => ['greeting' => 'Hello there'], 'es' => ['greeting' => 'Hola a todos']],
        ...$attributes,
    ]);
}

/** A reviewableDraft() approved, so its files are published. */
function publishedDraft(): EmailDraft
{
    $draft = reviewableDraft();
    app(ApproveDraft::class)($draft, UserFactory::new()->create());

    return $draft;
}

/** Build a draft in the given factory state. */
function draftInState(string $state, array $attributes = []): EmailDraft
{
    return $state === 'draft'
        ? EmailDraft::factory()->create($attributes)
        : EmailDraft::factory()->{$state}()->create($attributes);
}

/** Swap in a layout with one translated line, in English and Spanish. */
function useTranslatedLayout(): void
{
    View::prependNamespace('email-composer', __DIR__.'/Fixtures/views');
    app('translator')->addLines(['layout-fixture.line' => 'English layout line'], 'en');
    app('translator')->addLines(['layout-fixture.line' => 'Línea de diseño en español'], 'es');
}
