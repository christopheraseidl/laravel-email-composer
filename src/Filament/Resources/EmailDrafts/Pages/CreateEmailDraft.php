<?php

namespace CSeidl\EmailComposer\Filament\Resources\EmailDrafts\Pages;

use CSeidl\EmailComposer\Filament\Resources\EmailDrafts\EmailDraftResource;
use CSeidl\EmailComposer\Filament\Resources\EmailDrafts\Pages\Concerns\KeepsPlaceholderKeys;
use Filament\Resources\Pages\CreateRecord;
use LaraZeus\SpatieTranslatable\Actions\LocaleSwitcher;
use LaraZeus\SpatieTranslatable\Resources\Pages\CreateRecord\Concerns\Translatable;
use Override;

/**
 * @internal
 */
class CreateEmailDraft extends CreateRecord
{
    use KeepsPlaceholderKeys;
    use Translatable {
        updatedActiveLocale as protected switchTranslatableLocale;
    }

    protected static string $resource = EmailDraftResource::class;

    public function updatedActiveLocale(): void
    {
        $this->switchTranslatableLocale();
        $this->keepPlaceholderKeys();
    }

    protected function getHeaderActions(): array
    {
        return [
            LocaleSwitcher::make(),
        ];
    }

    #[Override]
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return [...$data, 'author_id' => auth()->authenticate()->getAuthIdentifier()];
    }
}
