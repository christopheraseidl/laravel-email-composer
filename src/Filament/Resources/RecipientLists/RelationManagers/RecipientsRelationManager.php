<?php

namespace CSeidl\EmailComposer\Filament\Resources\RecipientLists\RelationManagers;

use Filament\Actions\AttachAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DetachAction;
use Filament\Actions\DetachBulkAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * @internal
 */
class RecipientsRelationManager extends RelationManager
{
    protected static string $relationship = 'recipients';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('email-composer::recipient_lists.recipients.title');
    }

    // Filament's attach and detach actions check this and no policy.
    public function isReadOnly(): bool
    {
        return ! Gate::allows('update', $this->getOwnerRecord());
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(__('email-composer::recipients.label'))
            ->pluralModelLabel(__('email-composer::recipients.plural_label'))
            ->recordTitleAttribute('email')
            // Filament guesses recipientLists(), which does not exist.
            ->inverseRelationship('lists')
            ->columns([
                TextColumn::make('email')
                    ->label(__('email-composer::recipients.columns.email'))
                    ->searchable(),
                TextColumn::make('name')
                    ->label(__('email-composer::recipients.columns.name'))
                    ->searchable()
                    ->visibleFrom('md'),
            ])
            ->headerActions([
                AttachAction::make()
                    ->multiple()
                    ->recordSelectSearchColumns(['email', 'name']),
            ])
            ->recordActions([
                DetachAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DetachBulkAction::make(),
                ]),
            ]);
    }
}
