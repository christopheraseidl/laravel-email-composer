<?php

namespace CSeidl\EmailComposer\Filament\Resources\EmailDrafts\Tables;

use CSeidl\EmailComposer\Enums\EmailDraftStatus;
use CSeidl\EmailComposer\Filament\Resources\EmailDrafts\EmailDraftResource;
use CSeidl\EmailComposer\Models\EmailDraft;
use CSeidl\EmailComposer\Support\NameWithEmail;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;

/**
 * @internal
 */
class EmailDraftsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('subject')
                    ->label(__('email-composer::drafts.columns.subject'))
                    ->searchable(query: static::searchSubject(...))
                    ->wrap()
                    ->description(fn (EmailDraft $record): Htmlable => new HtmlString(Blade::render(
                        '<x-filament::badge :color="$color">{{ $label }}</x-filament::badge>',
                        ['color' => $record->status->color(), 'label' => $record->status->label()],
                    )), position: 'above'),
                TextColumn::make('author_id')
                    ->label(__('email-composer::drafts.columns.author'))
                    ->formatStateUsing(function ($record): string {
                        if (! $record->author) {
                            return __('email-composer::drafts.columns.no_author');
                        }

                        $label = NameWithEmail::format($record->author->name ?? null, $record->author->email ?? null);

                        return $label !== '' ? $label : __('email-composer::drafts.columns.author_fallback', ['id' => $record->author_id]);
                    })
                    ->sortable()
                    ->visibleFrom('md'),
                TextColumn::make('created_at')
                    ->label(__('email-composer::drafts.columns.created_at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->visibleFrom('md'),
                TextColumn::make('updated_at')
                    ->label(__('email-composer::drafts.columns.updated_at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->visibleFrom('md'),
            ])
            ->filters([
                TrashedFilter::make(),
                SelectFilter::make('status')
                    ->label(__('email-composer::drafts.filters.status'))
                    ->options(collect(EmailDraftStatus::cases())->mapWithKeys(
                        fn ($case) => [$case->value => $case->label()]
                    )),
            ])
            ->recordUrl(fn (EmailDraft $record): ?string => EmailDraftResource::canView($record) ? EmailDraftResource::getUrl('edit', ['record' => $record]) : null)
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->authorizeIndividualRecords(),
                    ForceDeleteBulkAction::make()
                        ->authorizeIndividualRecords(),
                    RestoreBulkAction::make()
                        ->authorizeIndividualRecords(),
                ]),
            ])
            ->modifyQueryUsing(fn ($query) => $query->with('author'));
    }

    /** @param Builder<EmailDraft> $query */
    protected static function searchSubject(Builder $query, string $search): void
    {
        $query->subjectContains($search);
    }
}
