<?php

use CSeidl\EmailComposer\EmailComposer;
use CSeidl\EmailComposer\Filament\Resources\EmailDrafts\Pages\ListEmailDrafts;
use CSeidl\EmailComposer\Filament\Resources\EmailTemplates\Pages\ListEmailTemplates;
use CSeidl\EmailComposer\Filament\Resources\RecipientLists\Pages\ListRecipientLists;
use CSeidl\EmailComposer\Filament\Resources\Recipients\Pages\ListRecipients;
use CSeidl\EmailComposer\Models\EmailDraft;
use Filament\Actions\Testing\TestAction;

use function Pest\Livewire\livewire;

it('hides the bulk actions from a user who may only view', function (string $page) {
    EmailComposer::resolveAbilityUsing(fn ($user, string $ability) => str_starts_with($ability, 'view-'));

    // With trashed records shown, all three bulk actions would otherwise be visible.
    livewire($page)
        ->filterTable('trashed', true)
        ->assertActionHidden(TestAction::make('delete')->table()->bulk())
        ->assertActionHidden(TestAction::make('restore')->table()->bulk())
        ->assertActionHidden(TestAction::make('forceDelete')->table()->bulk());
})->with([
    'drafts' => ListEmailDrafts::class,
    'templates' => ListEmailTemplates::class,
    'recipients' => ListRecipients::class,
    'recipient lists' => ListRecipientLists::class,
]);

it('skips a sent draft in a bulk delete', function () {
    $sent = draftInState('sent');
    $draft = draftInState('draft');

    livewire(ListEmailDrafts::class)
        ->selectTableRecords([$sent, $draft])
        ->callAction(TestAction::make('delete')->table()->bulk());

    expect($sent->fresh()->trashed())->toBeFalse()
        ->and($draft->fresh()->trashed())->toBeTrue();
});

it('skips a trashed sent draft in a bulk force delete', function () {
    $sent = EmailDraft::factory()->sent()->trashed()->create();
    $draft = EmailDraft::factory()->trashed()->create();

    livewire(ListEmailDrafts::class)
        ->filterTable('trashed', false)
        ->selectTableRecords([$sent, $draft])
        ->callAction(TestAction::make('forceDelete')->table()->bulk());

    expect(EmailDraft::withTrashed()->find($sent->id))->not->toBeNull()
        ->and(EmailDraft::withTrashed()->find($draft->id))->toBeNull();
});
