<?php

namespace CSeidl\EmailComposer\Actions\Drafts;

use CSeidl\EmailComposer\Actions\Drafts\Concerns\LocatesPublishedFiles;
use CSeidl\EmailComposer\Exceptions\MissingTemplate;
use CSeidl\EmailComposer\Exceptions\PublishFailed;
use CSeidl\EmailComposer\Models\EmailDraft;
use CSeidl\EmailComposer\Services\ConfigService;

/**
 * Renders the draft once per locale and stores each as private text. Only the
 * app reads these, never by URL.
 *
 * @internal
 */
class PublishDraft
{
    use LocatesPublishedFiles;

    public function __construct(
        protected ConfigService $config,
        protected RenderDraft $renderDraft,
    ) {}

    /**
     * @return array<string, string> the { locale: storage-relative path } map, also saved on the draft
     *
     * @throws MissingTemplate when the draft has no template
     * @throws PublishFailed when a file cannot be stored
     */
    public function __invoke(EmailDraft $draft): array
    {
        $disk = $this->config->storage();
        $directory = $this->directoryFor($draft);

        $paths = [];
        foreach ($this->localesFor($draft) as $locale) {
            $path = "{$directory}/{$locale}.txt";
            $rendered = ($this->renderDraft)($draft, $locale);

            // A disk reports a failure by returning false or throwing, as its `throw` config says.
            $stored = rescue(fn () => $disk->put($path, $rendered, [
                'visibility' => 'private',
                'ContentType' => 'text/plain; charset=UTF-8',
            ]), false);

            throw_unless($stored === true, PublishFailed::for($draft, $locale));
            $paths[$locale] = $path;
        }

        $draft->forceFill(['public_files' => $paths])->save();

        return $paths;
    }

    /**
     * Locales the draft actually has content in, always including the default.
     *
     * @return array<int, string>
     */
    protected function localesFor(EmailDraft $draft): array
    {
        return array_values(array_unique(array_merge(
            array_keys($draft->getTranslations('subject')),
            array_keys($draft->getTranslations('placeholders')),
            [$this->config->defaultLocale()],
        )));
    }
}
