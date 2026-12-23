<?php

namespace CSeidl\EmailComposer\Actions\Drafts;

use CSeidl\EmailComposer\Exceptions\MissingTemplate;
use CSeidl\EmailComposer\Models\EmailDraft;
use CSeidl\EmailComposer\Templates\TemplateRenderer;

/**
 * Renders the draft's current template and placeholder values in one locale.
 *
 * @internal
 */
class RenderDraft
{
    public function __construct(protected TemplateRenderer $renderer) {}

    /** @throws MissingTemplate when the draft has no template */
    public function __invoke(EmailDraft $draft, string $locale): string
    {
        $template = $draft->resolveTemplate();

        if (! $template) {
            throw MissingTemplate::for($draft);
        }

        return $this->renderer->render($template, $draft->placeholderValues($locale), $locale);
    }
}
