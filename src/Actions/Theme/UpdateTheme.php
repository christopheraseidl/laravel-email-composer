<?php

namespace CSeidl\EmailComposer\Actions\Theme;

use CSeidl\EmailComposer\Models\EmailTheme;

/**
 * Updates the theme.
 *
 * @internal
 */
class UpdateTheme
{
    /** @param  array<string, mixed>  $attributes */
    public function __invoke(EmailTheme $theme, array $attributes): void
    {
        $theme->update($attributes);
    }
}
