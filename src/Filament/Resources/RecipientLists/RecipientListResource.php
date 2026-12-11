<?php

namespace CSeidl\EmailComposer\Filament\Resources\RecipientLists;

use BackedEnum;
use CSeidl\EmailComposer\Filament\Concerns\HasEmailComposerNavigation;
use CSeidl\EmailComposer\Filament\Concerns\HasLocaleCasedLabels;
use CSeidl\EmailComposer\Filament\Resources\RecipientLists\Pages\CreateRecipientList;
use CSeidl\EmailComposer\Filament\Resources\RecipientLists\Pages\EditRecipientList;
use CSeidl\EmailComposer\Filament\Resources\RecipientLists\Pages\ListRecipientLists;
use CSeidl\EmailComposer\Filament\Resources\RecipientLists\RelationManagers\RecipientsRelationManager;
use CSeidl\EmailComposer\Filament\Resources\RecipientLists\Schemas\RecipientListForm;
use CSeidl\EmailComposer\Filament\Resources\RecipientLists\Tables\RecipientListsTable;
use CSeidl\EmailComposer\Models\RecipientList;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * @internal
 */
class RecipientListResource extends Resource
{
    use HasEmailComposerNavigation;
    use HasLocaleCasedLabels;

    protected static ?string $model = RecipientList::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?int $navigationSort = 4;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return RecipientListForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RecipientListsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            RecipientsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRecipientLists::route('/'),
            'create' => CreateRecipientList::route('/create'),
            'edit' => EditRecipientList::route('/{record}/edit'),
        ];
    }

    public static function getModelLabel(): string
    {
        return __('email-composer::recipient_lists.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('email-composer::recipient_lists.plural_label');
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }
}
