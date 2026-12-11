<?php

namespace CSeidl\EmailComposer\Filament\Resources\EmailDrafts\Schemas;

use CSeidl\EmailComposer\EmailComposer;
use CSeidl\EmailComposer\Enums\EmailAudience;
use CSeidl\EmailComposer\Enums\EmailDraftStatus;
use CSeidl\EmailComposer\Models\EmailDraft;
use CSeidl\EmailComposer\Models\EmailTemplate;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * @internal
 */
class EmailDraftForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('status')
                    ->label(__('email-composer::drafts.fields.status'))
                    ->readOnly()
                    ->dehydrated(false)
                    ->formatStateUsing(fn (?EmailDraft $record) => static::status($record)->label())
                    ->prefixIconColor(fn (?EmailDraft $record) => static::status($record)->color())
                    ->prefixIcon(fn (?EmailDraft $record) => match (static::status($record)) {
                        EmailDraftStatus::Draft => Heroicon::OutlinedPencil,
                        EmailDraftStatus::UnderReview => Heroicon::OutlinedEye,
                        EmailDraftStatus::Approved => Heroicon::OutlinedCheckCircle,
                        EmailDraftStatus::Sending => Heroicon::OutlinedArrowPath,
                        EmailDraftStatus::Sent => Heroicon::OutlinedPaperAirplane,
                        EmailDraftStatus::Cancelled => Heroicon::OutlinedStopCircle,
                    }),
                Select::make('template')
                    ->label(__('email-composer::drafts.fields.template'))
                    ->required()
                    ->live()
                    ->dehydrated(false)
                    ->options(fn () => [
                        __('email-composer::drafts.fields.template_groups.database') => EmailTemplate::pluck('name', 'id')
                            ->mapWithKeys(fn ($name, $id) => ["db:{$id}" => $name])
                            ->all(),
                        __('email-composer::drafts.fields.template_groups.files') => EmailComposer::templates()->fileTemplates()
                            ->mapWithKeys(fn ($template, $key) => ["file:{$key}" => $template->name])
                            ->all(),
                    ])
                    ->afterStateHydrated(fn (Select $component, Get $get) => $component->state(match (true) {
                        filled($get('email_template_id')) => "db:{$get('email_template_id')}",
                        filled($get('template_key')) => "file:{$get('template_key')}",
                        default => null,
                    }))
                    ->afterStateUpdated(function (?string $state, Set $set) {
                        [$source, $value] = array_pad(explode(':', $state ?? '', 2), 2, null);

                        $set('email_template_id', $source === 'db' ? (int) $value : null);
                        $set('template_key', $source === 'file' ? $value : null);
                    }),
                Hidden::make('email_template_id'),
                Hidden::make('template_key'),
                TextInput::make('subject')
                    ->label(__('email-composer::drafts.fields.subject')),
                Section::make(__('email-composer::drafts.fields.placeholders'))
                    ->schema(function (Get $get) {
                        $templateId = $get('email_template_id');
                        $template = EmailComposer::templates()->resolve(
                            filled($templateId) ? (int) $templateId : null,
                            $get('template_key'),
                        );

                        if (! $template) {
                            return [
                                Text::make(__('email-composer::drafts.helpers.pick_template')),
                            ];
                        }

                        return collect($template->placeholderNames())->map(
                            fn ($name) => Textarea::make("placeholders.{$name}")
                                ->label(mb_strtoupper($name))
                        )->all();
                    }),
                Radio::make('audience')
                    ->label(__('email-composer::drafts.fields.audience'))
                    ->options(collect(EmailAudience::cases())->mapWithKeys(
                        fn ($case) => [$case->value => $case->label()]
                    ))
                    ->default(EmailAudience::All->value)
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (Get $get, Set $set) {
                        if (static::audience($get) !== EmailAudience::List) {
                            $set('recipient_list_id', null);
                        }
                    }),
                Select::make('recipient_list_id')
                    ->label(__('email-composer::drafts.fields.recipient_list'))
                    ->relationship('recipientList', 'name')
                    ->searchable()
                    ->preload()
                    ->visible(fn (Get $get) => static::audience($get) === EmailAudience::List)
                    ->required(fn (Get $get) => static::audience($get) === EmailAudience::List)
                    ->dehydratedWhenHidden(),
                Select::make('recipients')
                    ->label(__('email-composer::drafts.fields.recipients'))
                    ->multiple()
                    ->relationship('recipients', 'email')
                    ->loadStateFromRelationshipsUsing(fn (Select $component, EmailDraft $record) => $component->state(
                        $record->audience === EmailAudience::Selected && ! $record->status->hasStartedSending()
                            ? $record->recipients()->pluck('recipient_id')->map(fn ($id) => (string) $id)->all()
                            : []
                    ))
                    // Filament's default loads every attached recipient model to find what to detach.
                    ->saveRelationshipsUsing(function (EmailDraft $record, ?array $state) {
                        $state = array_map('strval', $state ?? []);
                        $current = $record->recipients()->pluck('recipient_id')->map(fn ($id) => (string) $id)->all();

                        $record->recipients()->detach(array_values(array_diff($current, $state)));
                        $record->recipients()->attach(array_values(array_diff($state, $current)));
                        $record->unsetRelation('recipients');
                    })
                    ->searchable(['email', 'name'])
                    ->maxItems(fn () => EmailComposer::config()->maxSelectedRecipients())
                    ->helperText(function () {
                        $max = EmailComposer::config()->maxSelectedRecipients();

                        return trans_choice('email-composer::drafts.helpers.recipients_limit', $max);
                    })
                    ->visible(fn (Get $get, ?EmailDraft $record) => static::audience($get) === EmailAudience::Selected
                        && ! static::status($record)->hasStartedSending()),
            ])
            ->columns(1)
            ->disabled(fn (?EmailDraft $record) => $record !== null && ! $record->canBeEdited());
    }

    protected static function audience(Get $get): ?EmailAudience
    {
        $state = $get('audience');

        return $state instanceof EmailAudience ? $state : EmailAudience::tryFrom((string) $state);
    }

    protected static function status(?EmailDraft $record): EmailDraftStatus
    {
        return $record->status ?? EmailDraftStatus::Draft;
    }
}
