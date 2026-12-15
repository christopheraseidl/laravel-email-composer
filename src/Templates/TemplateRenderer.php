<?php

namespace CSeidl\EmailComposer\Templates;

use CSeidl\EmailComposer\Models\EmailTemplate;
use CSeidl\EmailComposer\Models\EmailTheme;
use HTMLPurifier;
use HTMLPurifier_Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Traits\Localizable;
use TijsVerkoyen\CssToInlineStyles\CssToInlineStyles;

/**
 * @internal
 */
class TemplateRenderer
{
    use Localizable;

    /**
     * @param  array<string, string>  $values  placeholder name => value, already resolved to one locale
     */
    public function render(EmailTemplate|FileTemplate $template, array $values, string $locale): string
    {
        $theme = EmailTheme::current();
        $body = $this->sanitize($this->interpolate($template->body, $values));
        $css = $this->assembleCss($theme, $template);

        $data = compact('body', 'css', 'locale', 'theme');
        $html = $this->withLocale($locale, fn () => View::make('email-composer::layout', $data)->render());

        return (new CssToInlineStyles)->convert($html, $css);
    }

    /** @param array<string, string> $values */
    protected function interpolate(string $body, array $values): string
    {
        return preg_replace_callback(
            '/\[\[\s*([a-zA-Z0-9_]+)\s*\]\]/',
            fn ($m) => $values[$m[1]] ?? '',
            $body
        ) ?? throw new \RuntimeException('Could not interpolate placeholders: '.preg_last_error_msg());
    }

    protected function assembleCss(EmailTheme $theme, EmailTemplate|FileTemplate $template): string
    {
        return str_replace('<', '', trim($theme->css."\n".($template->css ?? '')));
    }

    protected function sanitize(string $html): string
    {
        $config = HTMLPurifier_Config::createDefault();
        $config->set('HTML.Allowed', null);
        $config->set('CSS.AllowImportant', true);
        $config->set('Attr.AllowedFrameTargets', ['_blank']);

        $this->configureCache($config);

        return (new HTMLPurifier($config))->purify($html);
    }

    protected function configureCache(HTMLPurifier_Config $config): void
    {
        // vendor/ is the default write path and may be read-only.
        $path = storage_path('framework/cache/htmlpurifier');
        // Lets web and queue users in one group both write.
        $mode = 0775;

        // Only the creator chmods in order to undo its umask.
        if (! File::isDirectory($path) && File::makeDirectory($path, $mode, true, true)) {
            File::chmod($path, $mode);
        }

        $config->set('Cache.SerializerPath', $path);
        $config->set('Cache.SerializerPermissions', $mode);
    }
}
