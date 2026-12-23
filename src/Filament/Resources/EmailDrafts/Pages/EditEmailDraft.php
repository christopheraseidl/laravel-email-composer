<?php

namespace CSeidl\EmailComposer\Filament\Resources\EmailDrafts\Pages;

use CSeidl\EmailComposer\Filament\Resources\EmailDrafts\Actions\AddFeedbackAction;
use CSeidl\EmailComposer\Filament\Resources\EmailDrafts\Actions\ApproveDraftAction;
use CSeidl\EmailComposer\Filament\Resources\EmailDrafts\Actions\CancelSendAction;
use CSeidl\EmailComposer\Filament\Resources\EmailDrafts\Actions\PreviewDraftAction;
use CSeidl\EmailComposer\Filament\Resources\EmailDrafts\Actions\ResumeSendAction;
use CSeidl\EmailComposer\Filament\Resources\EmailDrafts\Actions\ReturnToDraftAction;
use CSeidl\EmailComposer\Filament\Resources\EmailDrafts\Actions\ReviewLinkAction;
use CSeidl\EmailComposer\Filament\Resources\EmailDrafts\Actions\SendDraftAction;
use CSeidl\EmailComposer\Filament\Resources\EmailDrafts\Actions\SendTestAction;
use CSeidl\EmailComposer\Filament\Resources\EmailDrafts\Actions\SubmitDraftAction;
use CSeidl\EmailComposer\Filament\Resources\EmailDrafts\EmailDraftResource;
use CSeidl\EmailComposer\Filament\Resources\EmailDrafts\Pages\Concerns\KeepsPlaceholderKeys;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use LaraZeus\SpatieTranslatable\Actions\LocaleSwitcher;
use LaraZeus\SpatieTranslatable\Resources\Pages\EditRecord\Concerns\Translatable;
use Override;

/**
 * @internal
 */
class EditEmailDraft extends EditRecord
{
    use KeepsPlaceholderKeys;
    use Translatable {
        updatedActiveLocale as protected switchTranslatableLocale;
    }

    protected static string $resource = EmailDraftResource::class;

    #[Override]
    public function save(bool $shouldRedirect = true, bool $shouldSendSavedNotification = true): void
    {
        abort_unless(static::getResource()::canEdit($this->getRecord()), 403);

        parent::save($shouldRedirect, $shouldSendSavedNotification);
    }

    public function updatedActiveLocale(): void
    {
        $this->switchTranslatableLocale();
        $this->keepPlaceholderKeys();
    }

    // Drafts that have left draft status open read-only, so reviewers can
    // reach the feedback relation manager. Saving still needs `update`.
    #[Override]
    protected function authorizeAccess(): void
    {
        abort_unless(static::getResource()::canView($this->getRecord()), 403);
    }

    #[Override]
    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()
            ->visible(fn () => static::getResource()::canEdit($this->getRecord()));
    }

    // With nothing to save, Cancel has nothing to cancel.
    #[Override]
    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()
            ->visible(fn () => static::getResource()::canEdit($this->getRecord()));
    }

    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            PreviewDraftAction::make()
                ->modalDescription(__('email-composer::drafts.helpers.preview')),
            SendTestAction::make(),
            ReviewLinkAction::make(),
            AddFeedbackAction::make(),
            SubmitDraftAction::make(),
            ApproveDraftAction::make(),
            ReturnToDraftAction::make(),
            SendDraftAction::make(),
            CancelSendAction::make(),
            ResumeSendAction::make(),
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
            LocaleSwitcher::make(),
        ];
    }

    // The plugin's version opens the first locale that has a subject when the panel's has none.
    protected function getDefaultTranslatableLocale(): string
    {
        return static::getResource()::getDefaultTranslatableLocale();
    }
}
