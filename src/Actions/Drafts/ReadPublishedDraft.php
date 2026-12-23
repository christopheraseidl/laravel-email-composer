<?php

namespace CSeidl\EmailComposer\Actions\Drafts;

use CSeidl\EmailComposer\Models\EmailDraft;
use CSeidl\EmailComposer\Services\ConfigService;

/**
 * Reads the draft's published file.
 *
 * @internal
 */
class ReadPublishedDraft
{
    public function __construct(protected ConfigService $config) {}

    /** @return string|null the file's contents, or null when there is no file for the locale or it is missing */
    public function __invoke(EmailDraft $draft, string $locale): ?string
    {
        $path = $draft->publicFileFor($locale);
        $disk = $this->config->storage();

        return $path !== null && $disk->exists($path) ? $disk->get($path) : null;
    }
}
