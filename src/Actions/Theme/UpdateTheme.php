<?php

namespace CSeidl\EmailComposer\Actions\Theme;

use CSeidl\EmailComposer\Models\EmailTheme;
use CSeidl\EmailComposer\Services\ConfigService;
use Illuminate\Support\Facades\Storage;

/**
 * Updates the theme and deletes an uploaded logo that was replaced or removed.
 *
 * @internal
 */
class UpdateTheme
{
    public function __construct(protected ConfigService $config) {}

    /** @param  array<string, mixed>  $attributes */
    public function __invoke(EmailTheme $theme, array $attributes): void
    {
        $previousPath = $theme->logo_path;

        $theme->update($attributes);

        if ($previousPath && $previousPath !== $theme->logo_path) {
            Storage::disk($this->config->publicDisk())->delete($previousPath);
        }
    }
}
