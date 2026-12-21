<?php

use CSeidl\EmailComposer\EmailComposer;
use CSeidl\EmailComposer\Filament\Resources\EmailDrafts\Pages\EditEmailDraft;
use CSeidl\EmailComposer\Models\EmailDraft;
use CSeidl\EmailComposer\Models\EmailTemplate;
use CSeidl\EmailComposer\Models\Recipient;
use CSeidl\EmailComposer\Models\RecipientList;
use Filament\Facades\Filament;
use Filament\GlobalSearch\GlobalSearchResult;
use Illuminate\Support\Collection;

/** @return Collection<int, GlobalSearchResult> */
function globalSearch(string $search): Collection
{
    return Filament::getGlobalSearchProvider()->getResults($search)
        ->getCategories()
        ->flatMap(fn (iterable $results) => collect($results))
        ->values();
}

/** @return list<string> */
function globalSearchTitles(string $search): array
{
    return globalSearch($search)->map(fn (GlobalSearchResult $result) => (string) $result->title)->all();
}

it('finds drafts, templates, lists and recipients', function () {
    EmailDraft::factory()->create(['subject' => ['en' => 'Zephyr draft', 'es' => 'Borrador Zephyr']]);
    EmailTemplate::factory()->create(['name' => 'Zephyr template']);
    RecipientList::factory()->create(['name' => 'Zephyr list']);
    Recipient::factory()->create(['name' => 'Zephyr recipient']);

    expect(globalSearchTitles('Zephyr'))
        ->toEqualCanonicalizing(['Zephyr draft', 'Zephyr template', 'Zephyr list', 'Zephyr recipient']);
});

it('finds a draft by its subject in another locale, ignoring case', function () {
    EmailDraft::factory()->create(['subject' => ['en' => 'Spring news', 'es' => 'Noticias de primavera']]);
    EmailDraft::factory()->create(['subject' => ['en' => 'Autumn news', 'es' => 'Noticias de otoño']]);

    expect(globalSearchTitles('PRIMAVERA'))->toBe(['Spring news']);
});

it('links a draft that has left draft status to its edit page', function () {
    $draft = EmailDraft::factory()->underReview()->create(['subject' => ['en' => 'Zephyr draft']]);

    expect(globalSearch('Zephyr')->sole()->url)->toBe(EditEmailDraft::getUrl(['record' => $draft]));
});

it('leaves out a draft the user cannot view', function () {
    $hidden = EmailDraft::factory()->create(['subject' => ['en' => 'Zephyr hidden']]);
    EmailDraft::factory()->create(['subject' => ['en' => 'Zephyr shown']]);

    EmailComposer::resolveAbilityUsing(
        fn ($user, $ability, $model) => $ability === 'view-draft' && ! $model?->is($hidden)
    );

    expect(globalSearchTitles('Zephyr'))->toBe(['Zephyr shown']);
});
