<?php

namespace CSeidl\EmailComposer\Http\Controllers;

use CSeidl\EmailComposer\Actions\Drafts\ReadPublishedDraft;
use CSeidl\EmailComposer\Actions\Drafts\RenderDraft;
use CSeidl\EmailComposer\Models\EmailDraft;
use CSeidl\EmailComposer\Services\ConfigService;
use Illuminate\Http\Response;

/**
 * @internal
 */
class ViewInBrowserController
{
    public function __construct(
        protected ConfigService $config,
        protected ReadPublishedDraft $readPublishedDraft,
        protected RenderDraft $renderDraft,
    ) {}

    /**
     * Show the published draft HTML.
     */
    public function show(EmailDraft $draft, string $locale): Response
    {
        abort_if($draft->publicFileFor($locale) === null, 404);

        $html = ($this->readPublishedDraft)($draft, $locale)
            ?? rescue(fn () => ($this->renderDraft)($draft, $this->config->localeOrDefault($locale)), null, false);

        abort_if($html === null, 404);

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Security-Policy' => "script-src 'none'",
        ]);
    }
}
