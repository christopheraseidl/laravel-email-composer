<?php

use CSeidl\EmailComposer\EmailComposer;
use CSeidl\EmailComposer\Filament\Resources\RecipientLists\Pages\CreateRecipientList;
use CSeidl\EmailComposer\Filament\Resources\RecipientLists\Pages\EditRecipientList;
use CSeidl\EmailComposer\Filament\Resources\RecipientLists\Pages\ListRecipientLists;
use CSeidl\EmailComposer\Filament\Resources\RecipientLists\RelationManagers\RecipientsRelationManager;
use CSeidl\EmailComposer\Models\Recipient;
use CSeidl\EmailComposer\Models\RecipientList;
use Filament\Actions\Testing\TestAction;

use function Pest\Livewire\livewire;

afterEach(fn () => EmailComposer::flushResolvers());

function membersOf(RecipientList $list): mixed
{
    return livewire(RecipientsRelationManager::class, [
        'ownerRecord' => $list,
        'pageClass' => EditRecipientList::class,
    ]);
}

it('lists recipient lists with their recipient counts', function () {
    $list = RecipientList::factory()->hasRecipients(3)->create();

    livewire(ListRecipientLists::class)
        ->assertCanSeeTableRecords([$list])
        ->assertTableColumnStateSet('recipients_count', 3, $list);
});

it('creates a list by name', function () {
    livewire(CreateRecipientList::class)
        ->fillForm(['name' => 'Staff'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(RecipientList::where('name', 'Staff')->exists())->toBeTrue();
});

it('rejects a duplicate name', function () {
    RecipientList::factory()->create(['name' => 'Staff']);

    livewire(CreateRecipientList::class)
        ->fillForm(['name' => 'Staff'])
        ->call('create')
        ->assertHasFormErrors(['name' => 'unique']);
});

it('keeps a member added while the page is open when saving', function () {
    $list = RecipientList::factory()->hasRecipients(1)->create();
    $page = livewire(EditRecipientList::class, ['record' => $list->getRouteKey()]);
    $added = Recipient::factory()->create();
    $list->recipients()->attach($added);

    $page->fillForm(['name' => 'Renamed'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($list->recipients()->count())->toBe(2)
        ->and($list->recipients()->whereKey($added->id)->exists())->toBeTrue();
});

it('attaches several recipients and detaches one', function () {
    $list = RecipientList::factory()->create();
    [$kept, $removed] = Recipient::factory()->count(2)->create()->all();

    membersOf($list)
        ->callAction(TestAction::make('attach')->table(), ['recordId' => [$kept->id, $removed->id]])
        ->assertHasNoFormErrors()
        ->assertCanSeeTableRecords([$kept, $removed])
        ->callAction(TestAction::make('detach')->table($removed))
        ->assertCanSeeTableRecords([$kept])
        ->assertCanNotSeeTableRecords([$removed]);

    expect($list->recipients()->pluck('email_composer_recipients.id')->all())->toBe([$kept->id]);
});

it('hides attach and detach without update-recipient-list', function () {
    EmailComposer::resolveAbilityUsing(fn ($user, string $ability) => $ability !== 'update-recipient-list');
    $list = RecipientList::factory()->hasRecipients(1)->create();

    membersOf($list)
        ->assertCanSeeTableRecords($list->recipients)
        ->assertActionHidden(TestAction::make('attach')->table())
        ->assertActionHidden(TestAction::make('detach')->table($list->recipients->first()))
        ->assertActionHidden(TestAction::make('detach')->table()->bulk());
});

it('shows trashed lists through the trashed filter', function () {
    $active = RecipientList::factory()->create();
    $trashed = RecipientList::factory()->trashed()->create();

    livewire(ListRecipientLists::class)
        ->assertCanSeeTableRecords([$active])
        ->assertCanNotSeeTableRecords([$trashed])
        ->filterTable('trashed', false)
        ->assertCanSeeTableRecords([$trashed])
        ->assertCanNotSeeTableRecords([$active]);
});

it('restores and force deletes a trashed list from the table', function () {
    $restored = RecipientList::factory()->trashed()->create();
    $removed = RecipientList::factory()->trashed()->create();

    livewire(ListRecipientLists::class)
        ->filterTable('trashed', false)
        ->callAction(TestAction::make('restore')->table($restored))
        ->callAction(TestAction::make('forceDelete')->table($removed));

    expect($restored->fresh()->trashed())->toBeFalse()
        ->and(RecipientList::withTrashed()->find($removed->id))->toBeNull();
});

it('restores and force deletes trashed lists in bulk', function () {
    $restored = RecipientList::factory()->trashed()->count(2)->create();
    $removed = RecipientList::factory()->trashed()->count(2)->create();

    livewire(ListRecipientLists::class)
        ->filterTable('trashed', false)
        ->selectTableRecords($restored)
        ->callAction(TestAction::make('restore')->table()->bulk());

    livewire(ListRecipientLists::class)
        ->filterTable('trashed', false)
        ->selectTableRecords($removed)
        ->callAction(TestAction::make('forceDelete')->table()->bulk());

    expect(RecipientList::count())->toBe(2)
        ->and(RecipientList::withTrashed()->count())->toBe(2);
});
