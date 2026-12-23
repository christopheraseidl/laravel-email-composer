<?php

use CSeidl\EmailComposer\Actions\Drafts\ApproveDraft;
use CSeidl\EmailComposer\Actions\Drafts\ReturnDraftToDraft;
use CSeidl\EmailComposer\Actions\Drafts\SendDraft;
use CSeidl\EmailComposer\Actions\Drafts\SubmitDraft;
use CSeidl\EmailComposer\EmailComposer;
use CSeidl\EmailComposer\Enums\EmailAudience;
use CSeidl\EmailComposer\Enums\EmailDraftStatus;
use CSeidl\EmailComposer\Filament\Resources\EmailDrafts\EmailDraftResource;
use CSeidl\EmailComposer\Filament\Resources\EmailDrafts\Pages\CreateEmailDraft;
use CSeidl\EmailComposer\Filament\Resources\EmailDrafts\Pages\EditEmailDraft;
use CSeidl\EmailComposer\Filament\Resources\EmailDrafts\Pages\ListEmailDrafts;
use CSeidl\EmailComposer\Models\EmailDraft;
use CSeidl\EmailComposer\Models\EmailTemplate;
use CSeidl\EmailComposer\Models\Recipient;
use CSeidl\EmailComposer\Models\RecipientList;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Orchestra\Testbench\Factories\UserFactory;

use function Pest\Livewire\livewire;

it('lists drafts', function () {
    EmailDraft::factory()->count(5)->create();

    livewire(ListEmailDrafts::class)
        ->assertCountTableRecords(5);
});

it('filters drafts by status', function () {
    EmailDraft::factory()->count(3)->create();
    $underReview = EmailDraft::factory()->underReview()->create();

    livewire(ListEmailDrafts::class)
        ->filterTable('status', EmailDraftStatus::UnderReview->value)
        ->assertCanSeeTableRecords([$underReview])
        ->assertCountTableRecords(1);
});

it('shows how many deliveries failed only once sending has started', function (EmailDraftStatus $status) {
    [$one, $two] = EmailDraft::factory()->count(2)->create(['status' => $status])->all();
    $one->recipients()->attach(Recipient::factory()->create(), ['delivery_status' => 'failed']);
    $one->recipients()->attach(Recipient::factory()->create(), ['delivery_status' => 'sent']);
    $two->recipients()->attach(Recipient::factory()->count(2)->create()->modelKeys(), ['delivery_status' => 'failed']);

    $list = livewire(ListEmailDrafts::class);

    $status->hasStartedSending()
        ? $list->assertSee(['1 delivery failed', '2 deliveries failed'])
        : $list->assertDontSee(['1 delivery failed', '2 deliveries failed']);
})->with(EmailDraftStatus::cases());

it('shows no failed count when no delivery failed', function () {
    $draft = EmailDraft::factory()->sent()->create();
    $draft->recipients()->attach(Recipient::factory()->create(), ['delivery_status' => 'sent']);

    livewire(ListEmailDrafts::class)
        ->assertCanSeeTableRecords([$draft])
        ->assertDontSee(['delivery failed', 'deliveries failed']);
});

it('lists several drafts with as many queries as one', function () {
    $createDraft = fn () => EmailDraft::factory()->sent()->create()
        ->recipients()->attach(Recipient::factory()->create(), ['delivery_status' => 'failed']);
    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });
    $listQueries = function () use (&$queries) {
        $queries = 0;
        livewire(ListEmailDrafts::class)->assertSee('1 delivery failed');

        return $queries;
    };

    $createDraft();
    $forOne = $listQueries();
    $createDraft();
    $createDraft();

    expect($listQueries())->toBe($forOne);
});

it('searches drafts by subject in every locale, ignoring case', function () {
    $english = EmailDraft::factory()->create(['subject' => ['en' => 'Zephyr news', 'es' => 'Noticias']]);
    $spanish = EmailDraft::factory()->create(['subject' => ['en' => 'News', 'es' => 'Noticias de Zephyr']]);
    $other = EmailDraft::factory()->create(['subject' => ['en' => 'Autumn news', 'es' => 'Noticias de otoño']]);

    livewire(ListEmailDrafts::class)
        ->searchTable('ZEPHYR')
        ->assertCanSeeTableRecords([$english, $spanish])
        ->assertCanNotSeeTableRecords([$other]);
});

it('lists the subject in the picked language or its fallback', function (array $subject, string $locale, string $shown) {
    $draft = EmailDraft::factory()->create(['subject' => $subject]);

    livewire(ListEmailDrafts::class)
        ->set('activeLocale', $locale)
        ->assertTableColumnStateSet('subject', $shown, $draft);
})->with([
    'picked language' => [['en' => 'Welcome', 'es' => 'Bienvenido'], 'es', 'Bienvenido'],
    'default locale' => [['en' => 'Welcome'], 'es', 'Welcome'],
    'another locale' => [['es' => 'Bienvenido'], 'en', 'Bienvenido'],
    'no subject' => [[], 'es', 'Untitled Draft'],
    'blank subjects' => [['en' => '', 'es' => '   '], 'es', 'Untitled Draft'],
]);

it('leaves the subject field empty for a language without a subject', function (array $subject, string $locale) {
    $draft = EmailDraft::factory()->create(['subject' => $subject]);

    livewire(EditEmailDraft::class, ['record' => $draft->getRouteKey()])
        ->set('activeLocale', $locale)
        ->assertSchemaStateSet(['subject' => null]);
})->with([
    'English only' => [['en' => 'Welcome'], 'es'],
    'Spanish only' => [['es' => 'Bienvenido'], 'en'],
]);

it('shows the submit action only where the policy allows it', function () {
    EmailComposer::resolveAbilityUsing(fn ($user, $ability) => in_array($ability, ['view-any-draft', 'submit-draft'], true));

    $author = UserFactory::new()->create();
    $this->actingAs($author);

    $draft = EmailDraft::factory()->create(['author_id' => $author->getKey()]);
    $sent = EmailDraft::factory()->sent()->create(['author_id' => $author->getKey()]);

    livewire(EditEmailDraft::class, ['record' => $draft->getRouteKey()])
        ->assertActionVisible('submit');

    livewire(EditEmailDraft::class, ['record' => $sent->getRouteKey()])
        ->assertActionHidden('submit');
});

it('words the cancel action for a retry', function () {
    $draft = EmailDraft::factory()->sending()->create(['sent_at' => now()->subHour()]);
    $draft->recipients()->attach(Recipient::factory()->create());

    livewire(EditEmailDraft::class, ['record' => $draft->getRouteKey()])
        ->mountAction('cancel')
        ->assertMountedActionModalSee('Recipients being retried will not receive this email and go back to Failed. The draft stays Sent.')
        ->callMountedAction()
        ->assertNotified('Retry cancelled');

    expect($draft->fresh()->status)->toBe(EmailDraftStatus::Sent);
});

it('shows resume only when a cancelled draft has recipients not reached', function (array $deliveries, bool $visible) {
    $draft = EmailDraft::factory()->cancelled()->create();

    foreach ($deliveries as $status) {
        $draft->recipients()->attach(Recipient::factory()->create(), ['delivery_status' => $status]);
    }

    $page = livewire(EditEmailDraft::class, ['record' => $draft->getRouteKey()]);

    $visible ? $page->assertActionVisible('resume') : $page->assertActionHidden('resume');
})->with([
    'cancelled partway' => [['sent', 'cancelled'], true],
    'cancelled with a failure' => [['sent', 'failed'], true],
    'cancelled after every send' => [['sent', 'skipped'], false],
]);

it('counts the recipients not reached only for a cancelled draft', function (EmailDraftStatus $status) {
    $draft = EmailDraft::factory()->create(['status' => $status]);
    $draft->recipients()->attach(Recipient::factory()->create(), ['delivery_status' => 'cancelled']);
    $counts = 0;
    DB::listen(function ($query) use (&$counts) {
        if (str_starts_with($query->sql, 'select count(*)') && str_contains($query->sql, 'email_composer_draft_recipient')) {
            $counts++;
        }
    });

    livewire(EditEmailDraft::class, ['record' => $draft->getRouteKey()]);

    expect($counts > 0)->toBe($status === EmailDraftStatus::Cancelled);
})->with(EmailDraftStatus::cases());

it('hides resume without send-draft', function () {
    EmailComposer::resolveAbilityUsing(fn ($user, string $ability) => $ability !== 'send-draft');
    $draft = EmailDraft::factory()->cancelled()->create();
    $draft->recipients()->attach(Recipient::factory()->create(), ['delivery_status' => 'cancelled']);

    livewire(EditEmailDraft::class, ['record' => $draft->getRouteKey()])
        ->assertActionHidden('resume');
});

it('resumes a cancelled draft', function () {
    config()->set('queue.default', 'database');
    $draft = EmailDraft::factory()->cancelled()->create();
    $draft->recipients()->attach(Recipient::factory()->create(), ['delivery_status' => 'sent']);
    $draft->recipients()->attach(Recipient::factory()->count(2)->create()->modelKeys(), ['delivery_status' => 'cancelled']);

    livewire(EditEmailDraft::class, ['record' => $draft->getRouteKey()])
        ->mountAction('resume')
        ->assertMountedActionModalSee('The 2 recipients not reached yet will be sent this email. Recipients already sent to will not get it again.')
        ->callMountedAction()
        ->assertNotified(Notification::make()
            ->success()
            ->title('Send resumed')
            ->body('Sending to 2 recipients.'));

    expect($draft->fresh()->status)->toBe(EmailDraftStatus::Sending);
});

it('links a row only when the user can view the draft', function () {
    $hidden = EmailDraft::factory()->create();
    $shown = EmailDraft::factory()->create();

    EmailComposer::resolveAbilityUsing(
        fn ($user, $ability, $model) => $ability === 'view-draft' && ! $model?->is($hidden)
    );

    $table = livewire(ListEmailDrafts::class)->instance()->getTable();

    expect($table->getRecordUrl($hidden))->toBeNull()
        ->and($table->getRecordUrl($shown))->toBe(EditEmailDraft::getUrl(['record' => $shown]));
});

it('hides return to draft without the approve-draft ability', function () {
    EmailComposer::resolveAbilityUsing(fn ($user, $ability) => $ability !== 'approve-draft');

    $draft = EmailDraft::factory()->underReview()->create();

    livewire(EditEmailDraft::class, ['record' => $draft->getRouteKey()])
        ->assertActionHidden('returnToDraft');
});

it('reopens the form after returning a draft to draft', function (string $state) {
    $draft = EmailDraft::factory()->{$state}()->create();

    livewire(EditEmailDraft::class, ['record' => $draft->getRouteKey()])
        ->assertFormFieldDisabled('subject')
        ->callAction('returnToDraft')
        ->assertNoRedirect()
        ->assertFormFieldEnabled('subject')
        ->assertActionHidden('returnToDraft')
        ->assertActionVisible('submit');

    expect($draft->fresh())
        ->status->toBe(EmailDraftStatus::Draft)
        ->submitted_at->toBeNull();
})->with(['underReview', 'approved']);

it('locks the form after submitting a draft', function () {
    $draft = EmailDraft::factory()->create();

    livewire(EditEmailDraft::class, ['record' => $draft->getRouteKey()])
        ->assertFormFieldEnabled('subject')
        ->callAction('submit')
        ->assertNoRedirect()
        ->assertFormFieldDisabled('subject')
        ->assertActionHidden('submit')
        ->assertActionVisible('returnToDraft');

    expect($draft->fresh()->status)->toBe(EmailDraftStatus::UnderReview);
});

it('calls the draft action bound in the container', function (EmailDraftStatus $status, string $name, string $action) {
    $draft = EmailDraft::factory()->create(['status' => $status]);
    $draft->recipients()->attach(Recipient::factory()->create());
    $this->mock($action)->shouldReceive('__invoke')->once();

    livewire(EditEmailDraft::class, ['record' => $draft->getRouteKey()])->callAction($name);
})->with([
    'submit' => [EmailDraftStatus::Draft, 'submit', SubmitDraft::class],
    'approve' => [EmailDraftStatus::UnderReview, 'approve', ApproveDraft::class],
    'return to draft' => [EmailDraftStatus::UnderReview, 'returnToDraft', ReturnDraftToDraft::class],
    'send' => [EmailDraftStatus::Approved, 'send', SendDraft::class],
]);

it('shows the send counts in the send modal', function () {
    $draft = EmailDraft::factory()->approved()->create([
        'public_files' => ['en' => 'drafts/1/en.html', 'es' => 'drafts/1/es.html'],
        'placeholders' => [
            'en' => ['greeting' => 'Hello', 'body' => '', 'signature' => ''],
            'es' => ['greeting' => 'Hola', 'body' => 'Cuerpo.', 'signature' => ''],
        ],
    ]);
    $draft->recipients()->attach(Recipient::factory()->count(2)->create(['locale' => 'en']));
    $draft->recipients()->attach(Recipient::factory()->create(['locale' => 'es']));
    $draft->recipients()->attach(Recipient::factory()->unsubscribed()->create());

    livewire(EditEmailDraft::class, ['record' => $draft->getRouteKey()])
        ->mountAction('send')
        ->assertMountedActionModalSee([
            'Sends to 3 recipients (en: 2, es: 1). 1 will be skipped.',
            'en: missing values for body, signature.',
            'es: missing a value for signature.',
        ]);
});

it('warns in the send modal how many recipients will receive the email again', function () {
    $draft = EmailDraft::factory()->approved()->create(['public_files' => ['en' => 'drafts/1/en.html']]);
    $draft->recipients()->attach(Recipient::factory()->count(2)->create(['locale' => 'en']), ['delivery_status' => 'sent']);
    $draft->recipients()->attach(Recipient::factory()->create(['locale' => 'en']), ['delivery_status' => 'cancelled']);

    livewire(EditEmailDraft::class, ['record' => $draft->getRouteKey()])
        ->mountAction('send')
        ->assertMountedActionModalSee('2 recipients already received this email and will receive it again.');
});

it('refuses to save a draft that has left draft status', function () {
    $draft = EmailDraft::factory()->underReview()->create();

    livewire(EditEmailDraft::class, ['record' => $draft->getKey()])
        ->call('save')
        ->assertForbidden();
});

it('refuses the edit page to a user who cannot view the draft', function () {
    EmailComposer::flushResolvers();

    $draft = EmailDraft::factory()->create();

    livewire(EditEmailDraft::class, ['record' => $draft->getKey()])
        ->assertForbidden();
});

it('creates a draft in every locale filled through the locale switcher', function () {
    $template = EmailTemplate::factory()->create(['placeholders' => ['greeting']]);

    livewire(CreateEmailDraft::class)
        ->fillForm([
            'template' => "db:{$template->getKey()}",
            'subject' => 'Hello',
            'placeholders' => ['greeting' => 'Hi'],
        ])
        ->set('activeLocale', 'es')
        ->fillForm([
            'subject' => 'Hola',
            'placeholders' => ['greeting' => 'Buenas'],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $draft = EmailDraft::sole();

    expect($draft->getTranslations('subject'))->toEqual(['es' => 'Hola', 'en' => 'Hello'])
        ->and($draft->getTranslations('placeholders'))->toEqual(['es' => ['greeting' => 'Buenas'], 'en' => ['greeting' => 'Hi']]);
});

it('creates a draft with a locale filled only in part', function () {
    $template = EmailTemplate::factory()->create(['placeholders' => ['greeting', 'body']]);

    livewire(CreateEmailDraft::class)
        ->fillForm([
            'template' => "db:{$template->getKey()}",
            'subject' => 'Hello',
            'placeholders' => ['greeting' => 'Hi', 'body' => 'Welcome.'],
        ])
        ->set('activeLocale', 'es')
        ->fillForm(['placeholders' => ['greeting' => 'Buenas']])
        ->set('activeLocale', 'en')
        ->call('create')
        ->assertHasNoFormErrors();

    $draft = EmailDraft::sole();

    expect($draft->getTranslations('subject'))->toBe(['en' => 'Hello'])
        ->and($draft->getTranslations('placeholders'))->toEqual([
            'en' => ['greeting' => 'Hi', 'body' => 'Welcome.'],
            'es' => ['greeting' => 'Buenas', 'body' => null],
        ])
        ->and($draft->getTranslations('placeholders')['es']['body'])->toBeNull();
});

it('keeps a key for each placeholder after switching the create page to a locale with no values', function () {
    $template = EmailTemplate::factory()->create(['placeholders' => ['greeting', 'body']]);

    livewire(CreateEmailDraft::class)
        ->fillForm([
            'template' => "db:{$template->getKey()}",
            'subject' => 'Hello',
            'placeholders' => ['greeting' => 'Hi', 'body' => 'Welcome.'],
        ])
        ->set('activeLocale', 'es')
        ->assertSet('data.placeholders', ['greeting' => null, 'body' => null]);
});

it('keeps a key for each placeholder after switching the edit page to a locale with no values', function () {
    $draft = draftWithTemplate([
        'subject' => ['en' => 'Hello'],
        'placeholders' => ['en' => ['greeting' => 'Hi', 'body' => 'Welcome.']],
    ]);

    livewire(EditEmailDraft::class, ['record' => $draft->getKey()])
        ->set('activeLocale', 'es')
        ->assertSet('data.placeholders', ['greeting' => null, 'body' => null]);
});

it('keeps a key for each placeholder after picking a template on the create page', function () {
    $template = EmailTemplate::factory()->create(['placeholders' => ['title', 'action_url']]);

    livewire(CreateEmailDraft::class)
        ->set('data.template', "db:{$template->getKey()}")
        ->assertSet('data.placeholders', ['title' => null, 'action_url' => null]);
});

it('keeps the saved values beside a key for each new placeholder after picking a template on the edit page', function () {
    $draft = draftWithTemplate([
        'subject' => ['en' => 'Hello'],
        'placeholders' => ['en' => ['greeting' => 'Hi', 'body' => 'Welcome.']],
    ]);
    $template = EmailTemplate::factory()->create(['placeholders' => ['greeting', 'action_url']]);

    livewire(EditEmailDraft::class, ['record' => $draft->getKey()])
        ->set('data.template', "db:{$template->getKey()}")
        ->assertSet('data.placeholders', ['greeting' => 'Hi', 'action_url' => null, 'body' => 'Welcome.']);
});

it('creates a draft in the active locale only', function () {
    app()->setLocale('es');

    $template = EmailTemplate::factory()->create(['placeholders' => ['greeting']]);

    livewire(CreateEmailDraft::class)
        ->fillForm([
            'template' => "db:{$template->getKey()}",
            'subject' => 'Hola',
            'placeholders' => ['greeting' => 'Buenas'],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $draft = EmailDraft::sole();

    expect($draft->getTranslations('subject'))->toBe(['es' => 'Hola'])
        ->and($draft->getTranslations('placeholders'))->toBe(['es' => ['greeting' => 'Buenas']]);
});

it('records the signed-in user as the author of a new draft', function () {
    $author = UserFactory::new()->create();
    $this->actingAs($author);

    livewire(CreateEmailDraft::class)
        ->fillForm(['template' => 'file:default', 'subject' => 'Hello', 'placeholders' => ['body' => 'Hi']])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(EmailDraft::sole()->author_id)->toBe($author->getKey());
});

it('opens a new draft only for its author when the resolver scopes drafts to authors', function () {
    EmailComposer::resolveAbilityUsing(
        fn ($user, $ability, $model) => $ability !== 'view-any-draft'
            && (! $model instanceof EmailDraft || $model->author_id === $user->getKey())
    );

    livewire(CreateEmailDraft::class)
        ->fillForm(['template' => 'file:default', 'subject' => 'Hello', 'placeholders' => ['body' => 'Hi']])
        ->call('create')
        ->assertHasNoFormErrors();

    $draft = EmailDraft::sole();

    livewire(EditEmailDraft::class, ['record' => $draft->getRouteKey()])
        ->assertOk();

    $this->actingAs(UserFactory::new()->create());

    livewire(EditEmailDraft::class, ['record' => $draft->getRouteKey()])
        ->assertForbidden();
});

it('fills the edit form with the active locale', function () {
    $draft = EmailDraft::factory()->create(['subject' => ['en' => 'Hello', 'es' => 'Hola']]);

    app()->setLocale('es');

    livewire(EditEmailDraft::class, ['record' => $draft->getKey()])
        ->assertSchemaStateSet(['subject' => 'Hola']);
});

it('opens the edit form in the panel language when only another language has a subject', function (array $subject, string $locale) {
    $draft = EmailDraft::factory()->create(['subject' => $subject]);

    app()->setLocale($locale);

    livewire(EditEmailDraft::class, ['record' => $draft->getKey()])
        ->assertSet('activeLocale', $locale)
        ->assertSchemaStateSet(['subject' => null]);
})->with([
    'Spanish only' => [['es' => 'Hola'], 'en'],
    'English only' => [['en' => 'Hello'], 'es'],
]);

it('keeps a key for each placeholder when the edit page opens in a locale with no values', function () {
    $draft = draftWithTemplate([
        'subject' => ['es' => 'Hola'],
        'placeholders' => ['es' => ['greeting' => 'Buenas', 'body' => 'Bienvenido.']],
    ]);

    livewire(EditEmailDraft::class, ['record' => $draft->getKey()])
        ->assertSet('data.placeholders', ['greeting' => null, 'body' => null]);
});

it('saves edits to the active locale and keeps the others', function () {
    $draft = EmailDraft::factory()->create(['subject' => ['en' => 'Hello', 'es' => 'Hola']]);

    app()->setLocale('es');

    livewire(EditEmailDraft::class, ['record' => $draft->getKey()])
        ->fillForm(['subject' => 'Buenas'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($draft->refresh()->getTranslations('subject'))->toBe(['en' => 'Hello', 'es' => 'Buenas']);
});

it('creates a draft from a file template', function () {
    livewire(CreateEmailDraft::class)
        ->fillForm(['template' => 'file:default'])
        ->assertSeeText('BODY')
        ->fillForm(['subject' => 'Hello', 'placeholders' => ['body' => 'Hi']])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(EmailDraft::sole())
        ->template_key->toBe('default')
        ->email_template_id->toBeNull();
});

it('creates a draft from a database template', function () {
    $template = EmailTemplate::factory()->create(['placeholders' => ['greeting']]);

    livewire(CreateEmailDraft::class)
        ->fillForm([
            'template' => "db:{$template->getKey()}",
            'subject' => 'Hello',
            'placeholders' => ['greeting' => 'Hi'],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(EmailDraft::sole())
        ->email_template_id->toBe($template->getKey())
        ->template_key->toBeNull();
});

it('saves each audience', function (EmailAudience $audience) {
    $list = RecipientList::factory()->create();
    $recipients = Recipient::factory()->count(2)->create();

    $component = livewire(CreateEmailDraft::class)
        ->assertSchemaStateSet(['audience' => EmailAudience::All->value])
        ->assertSchemaComponentHidden('recipient_list_id')
        ->assertSchemaComponentHidden('recipients')
        ->fillForm(['template' => 'file:default', 'subject' => 'Hello', 'audience' => $audience->value]);

    foreach (['recipient_list_id' => EmailAudience::List, 'recipients' => EmailAudience::Selected] as $field => $shownFor) {
        $audience === $shownFor
            ? $component->assertSchemaComponentVisible($field)
            : $component->assertSchemaComponentHidden($field);
    }

    match ($audience) {
        EmailAudience::All => null,
        EmailAudience::List => $component->fillForm(['recipient_list_id' => $list->id]),
        EmailAudience::Selected => $component->fillForm(['recipients' => $recipients->modelKeys()]),
    };

    $component
        ->call('create')
        ->assertHasNoFormErrors();

    $draft = EmailDraft::sole();

    expect($draft->audience)->toBe($audience)
        ->and($draft->recipient_list_id)->toBe($audience === EmailAudience::List ? $list->id : null)
        ->and($draft->recipients()->count())->toBe($audience === EmailAudience::Selected ? 2 : 0);
})->with(EmailAudience::cases());

it('requires a list when the audience is a list', function () {
    livewire(CreateEmailDraft::class)
        ->fillForm(['template' => 'file:default', 'subject' => 'Hello', 'audience' => EmailAudience::List->value])
        ->call('create')
        ->assertHasFormErrors(['recipient_list_id' => 'required']);
});

it('clears the list when another audience is picked', function () {
    $list = RecipientList::factory()->create();
    $draft = EmailDraft::factory()->create(['audience' => EmailAudience::List, 'recipient_list_id' => $list->id]);

    livewire(EditEmailDraft::class, ['record' => $draft->getKey()])
        ->fillForm(['audience' => EmailAudience::All->value])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($draft->refresh())
        ->audience->toBe(EmailAudience::All)
        ->recipient_list_id->toBeNull();
});

it('fills the recipient picker only for a selected audience before sending', function (EmailAudience $audience, EmailDraftStatus $status) {
    $draft = EmailDraft::factory()->create(['audience' => $audience, 'status' => $status]);
    $ids = Recipient::factory()->count(2)->create()->modelKeys();
    $draft->recipients()->attach($ids);
    Recipient::retrieved(fn () => throw new RuntimeException('A recipient model was loaded.'));

    $shown = $audience === EmailAudience::Selected && ! $status->hasStartedSending();

    $component = livewire(EditEmailDraft::class, ['record' => $draft->getRouteKey()])
        ->assertSchemaStateSet(['recipients' => $shown ? array_map('strval', $ids) : []]);

    $shown
        ? $component->assertSchemaComponentVisible('recipients')
        : $component->assertSchemaComponentHidden('recipients');
})->with(EmailAudience::cases())->with(EmailDraftStatus::cases());

it('keeps the recipients when saving an unchanged draft', function () {
    $draft = EmailDraft::factory()->create(['audience' => EmailAudience::Selected]);
    $ids = Recipient::factory()->count(2)->create()->modelKeys();
    $draft->recipients()->attach($ids);
    Recipient::retrieved(fn () => throw new RuntimeException('A recipient model was loaded.'));

    livewire(EditEmailDraft::class, ['record' => $draft->getRouteKey()])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($draft->recipients()->pluck('recipient_id')->all())->toEqualCanonicalizing($ids);
});

it('saves a removed and an added recipient', function () {
    $draft = EmailDraft::factory()->create(['audience' => EmailAudience::Selected]);
    [$kept, $removed, $added] = Recipient::factory()->count(3)->create()->modelKeys();
    $draft->recipients()->attach([$kept, $removed]);
    Recipient::retrieved(fn () => throw new RuntimeException('A recipient model was loaded.'));

    livewire(EditEmailDraft::class, ['record' => $draft->getRouteKey()])
        ->fillForm(['recipients' => [(string) $kept, (string) $added]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($draft->recipients()->pluck('recipient_id')->all())->toEqualCanonicalizing([$kept, $added]);
});

it('refuses a new draft with more recipients than the limit', function () {
    config(['email-composer.drafts.max_selected_recipients' => 2]);
    $ids = Recipient::factory()->count(3)->create()->modelKeys();

    livewire(CreateEmailDraft::class)
        ->fillForm([
            'template' => 'file:default',
            'subject' => 'Hello',
            'audience' => EmailAudience::Selected->value,
            'recipients' => $ids,
        ])
        ->call('create')
        ->assertHasFormErrors(['recipients' => 'max']);

    expect(EmailDraft::count())->toBe(0);
});

it('refuses an edit with more recipients than the limit', function () {
    config(['email-composer.drafts.max_selected_recipients' => 2]);
    $draft = EmailDraft::factory()->create(['audience' => EmailAudience::Selected]);
    $ids = Recipient::factory()->count(3)->create()->modelKeys();

    livewire(EditEmailDraft::class, ['record' => $draft->getRouteKey()])
        ->fillForm(['recipients' => array_map('strval', $ids)])
        ->call('save')
        ->assertHasFormErrors(['recipients' => 'max']);

    expect($draft->recipients()->count())->toBe(0);
});

it('saves a draft with exactly the limit of recipients', function () {
    config(['email-composer.drafts.max_selected_recipients' => 2]);
    $ids = Recipient::factory()->count(2)->create()->modelKeys();

    livewire(CreateEmailDraft::class)
        ->fillForm([
            'template' => 'file:default',
            'subject' => 'Hello',
            'audience' => EmailAudience::Selected->value,
            'recipients' => $ids,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(EmailDraft::sole()->recipients()->pluck('recipient_id')->all())->toEqualCanonicalizing($ids);
});

it('saves an all draft whose hidden picker holds more recipients than the limit', function () {
    config(['email-composer.drafts.max_selected_recipients' => 2]);
    $ids = Recipient::factory()->count(3)->create()->modelKeys();

    livewire(CreateEmailDraft::class)
        ->fillForm([
            'template' => 'file:default',
            'subject' => 'Hello',
            'audience' => EmailAudience::Selected->value,
            'recipients' => $ids,
        ])
        ->fillForm(['audience' => EmailAudience::All->value])
        ->assertSchemaStateSet(['recipients' => $ids])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(EmailDraft::sole())
        ->audience->toBe(EmailAudience::All)
        ->recipients()->count()->toBe(0);
});

it('selects the file template when editing a draft that uses one', function () {
    $draft = EmailDraft::factory()->create(['email_template_id' => null, 'template_key' => 'default']);

    livewire(EditEmailDraft::class, ['record' => $draft->getKey()])
        ->assertSchemaStateSet(['template' => 'file:default']);
});

it('cases resource titles for the locale', function (string $locale, string $title) {
    app()->setLocale($locale);

    expect(EmailDraftResource::getTitleCasePluralModelLabel())->toBe($title);
})->with([
    ['en', 'Email Drafts'],
    ['es', 'Borradores de correo'],
]);
