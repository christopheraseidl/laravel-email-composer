<?php

namespace CSeidl\EmailComposer\Filament\Resources\EmailDrafts\Pages\Concerns;

use CSeidl\EmailComposer\EmailComposer;

/**
 * Keeps a key in the form's `placeholders` for each of the template's
 * placeholders, also after a template is picked. The browser cannot set
 * `placeholders.<name>` without the key, or while `placeholders` is `null`
 * or `""`, as a locale with no values leaves it.
 *
 * @internal
 */
trait KeepsPlaceholderKeys
{
    public function updatedDataTemplate(): void
    {
        $this->keepPlaceholderKeys();
    }

    protected function keepPlaceholderKeys(): void
    {
        $templateId = $this->data['email_template_id'] ?? null;
        $names = EmailComposer::templates()->resolve(
            filled($templateId) ? (int) $templateId : null,
            $this->data['template_key'] ?? null,
        )?->placeholderNames() ?? [];
        $current = $this->data['placeholders'] ?? null;

        $this->data['placeholders'] = [
            ...array_fill_keys($names, null),
            ...(is_array($current) ? $current : []),
        ];
    }
}
