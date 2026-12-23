<?php

namespace CSeidl\EmailComposer\Filament\Resources\EmailDrafts\Tables;

use CSeidl\EmailComposer\Enums\EmailDeliveryStatus;
use CSeidl\EmailComposer\Enums\EmailDraftStatus;
use CSeidl\EmailComposer\Filament\Resources\EmailDrafts\EmailDraftResource;
use CSeidl\EmailComposer\Models\Delivery;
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
                    ->state(static::subject(...))
                    ->searchable(query: static::searchSubject(...))
                    ->wrap()
                    ->description(static::badges(...), position: 'above'),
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
            ->modifyQueryUsing(fn ($query) => $query->with('author')->withCount([
                'deliveries as failed_deliveries_count' => static::whereFailed(...),
            ]));
    }

    protected static function subject(EmailDraft $record): string
    {
        return $record->subjectFor($record->getLocale()) ?: __('email-composer::drafts.untitled');
    }

    protected static function badges(EmailDraft $record): Htmlable
    {
        // A draft returned to draft keeps the delivery rows of its last send.
        $failed = $record->status->hasStartedSending() ? (int) $record->getAttribute('failed_deliveries_count') : 0;

        return new HtmlString(Blade::render(
            <<<'BLADE'
                <x-filament::badge :color="$color">{{ $label }}</x-filament::badge>
                @if ($failed > 0)
                    <x-filament::badge color="danger">{{ trans_choice('email-composer::drafts.deliveries.failed_count', $failed) }}</x-filament::badge>
                @endif
                BLADE,
            ['color' => $record->status->color(), 'label' => $record->status->label(), 'failed' => $failed],
        ));
    }

    /** @param Builder<Delivery> $query */
    protected static function whereFailed(Builder $query): void
    {
        $query->inStatus(EmailDeliveryStatus::Failed);
    }

    /** @param Builder<EmailDraft> $query */
    protected static function searchSubject(Builder $query, string $search): void
    {
        $query->subjectContains($search);
    }
}
