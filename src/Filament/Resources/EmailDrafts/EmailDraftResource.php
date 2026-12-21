<?php

namespace CSeidl\EmailComposer\Filament\Resources\EmailDrafts;

use BackedEnum;
use CSeidl\EmailComposer\EmailComposer;
use CSeidl\EmailComposer\Filament\Concerns\BindsTrashedRecords;
use CSeidl\EmailComposer\Filament\Concerns\HasEmailComposerNavigation;
use CSeidl\EmailComposer\Filament\Concerns\HasLocaleCasedLabels;
use CSeidl\EmailComposer\Filament\Resources\EmailDrafts\Pages\CreateEmailDraft;
use CSeidl\EmailComposer\Filament\Resources\EmailDrafts\Pages\EditEmailDraft;
use CSeidl\EmailComposer\Filament\Resources\EmailDrafts\Pages\ListEmailDrafts;
use CSeidl\EmailComposer\Filament\Resources\EmailDrafts\RelationManagers\DeliveriesRelationManager;
use CSeidl\EmailComposer\Filament\Resources\EmailDrafts\RelationManagers\FeedbackRelationManager;
use CSeidl\EmailComposer\Filament\Resources\EmailDrafts\Schemas\EmailDraftForm;
use CSeidl\EmailComposer\Filament\Resources\EmailDrafts\Tables\EmailDraftsTable;
use CSeidl\EmailComposer\Models\EmailDraft;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use LaraZeus\SpatieTranslatable\Resources\Concerns\Translatable;

/**
 * @internal
 */
class EmailDraftResource extends Resource
{
    use BindsTrashedRecords;
    use HasEmailComposerNavigation;
    use HasLocaleCasedLabels;
    use Translatable;

    protected static ?string $model = EmailDraft::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'localized_subject';

    // JSON values extract with a binary collation on MySQL, so the search lowercases both sides.
    protected static ?bool $isGlobalSearchForcedCaseInsensitive = true;

    public static function form(Schema $schema): Schema
    {
        return EmailDraftForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return EmailDraftsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            FeedbackRelationManager::class,
            DeliveriesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEmailDrafts::route('/'),
            'create' => CreateEmailDraft::route('/create'),
            'edit' => EditEmailDraft::route('/{record}/edit'),
        ];
    }

    public static function getModelLabel(): string
    {
        return __('email-composer::drafts.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('email-composer::drafts.plural_label');
    }

    /**
     * The subject's JSON paths, one for each configured locale. The subject is
     * searched by path, since `localized_subject` is an accessor and not a column.
     *
     * @return list<string>
     */
    public static function getSubjectSearchColumns(): array
    {
        return array_map(
            fn (string $locale): string => "subject->{$locale}",
            array_values(array_unique([...static::getTranslatableLocales(), EmailComposer::config()->defaultLocale()])),
        );
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return static::getSubjectSearchColumns();
    }

    // Opens the edit page, as the table's rows do. Filament would point a draft the user
    // can view but not edit at a view table action the resource does not have.
    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        return static::canView($record) ? static::getUrl('edit', ['record' => $record]) : null;
    }

    /** @return array<int, string> */
    public static function getTranslatableLocales(): array
    {
        return EmailComposer::config()->locales();
    }

    // Open the form in the panel's active language.
    public static function getDefaultTranslatableLocale(): string
    {
        $locale = app()->getLocale();

        return in_array($locale, static::getTranslatableLocales(), true)
            ? $locale
            : static::getTranslatableLocales()[0];
    }
}
