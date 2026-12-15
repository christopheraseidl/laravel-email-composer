<?php

use CSeidl\EmailComposer\Models\EmailTemplate;
use CSeidl\EmailComposer\Models\EmailTheme;
use CSeidl\EmailComposer\Templates\FileTemplate;
use CSeidl\EmailComposer\Templates\TemplateRenderer;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Create a database-backed template, overriding any of the defaults.
 *
 * @param  array<string, mixed>  $attributes
 */
function template(array $attributes = []): EmailTemplate
{
    return EmailTemplate::create([
        'key' => 'greeting-and-body',
        'name' => 'Greeting + body',
        'body' => '<div>[[ greeting ]]</div><div>[[ body ]]</div>',
        'placeholders' => ['greeting', 'body'],
        ...$attributes,
    ]);
}

/**
 * Render a template through a fresh renderer in the default locale.
 *
 * @param  array<string, string>  $values
 */
function renderTemplate(EmailTemplate|FileTemplate $template, array $values = []): string
{
    return (new TemplateRenderer)->render(
        $template,
        $values,
        config('email-composer.default_locale', 'en'),
    );
}

it('interpolates tokens and preserves rich-text HTML', function () {
    $html = renderTemplate(template(), [
        'greeting' => '<h1>Greetings</h1>',
        'body' => '<p>Hello world!</p>',
    ]);

    // The CSS inliner adds style attributes, so assert on tag + content rather
    // than an exact match. The point is the markup is preserved, not escaped.
    expect($html)
        ->not->toContain('[[ greeting ]]')
        ->toContain('<h1')->toContain('Greetings</h1>')
        ->toContain('Hello world!');
});

it('strips XSS smuggled through an injected value', function () {
    $html = renderTemplate(template(), [
        'greeting' => '<h1>Hi</h1><script>alert(1)</script>',
        'body' => '<img src=x onerror="alert(2)">',
    ]);

    expect($html)
        ->toContain('Hi')
        ->not->toContain('<script')
        ->not->toContain('alert(1)')
        ->not->toContain('onerror');
});

it('caches purifier definitions in storage, not in the vendor directory', function () {
    $storage = sys_get_temp_dir().'/email-composer-storage-'.(getenv('TEST_TOKEN') ?: '0');
    app()->useStoragePath($storage);
    $cache = storage_path('framework/cache/htmlpurifier');
    $vendor = HTMLPURIFIER_PREFIX.'/HTMLPurifier/DefinitionCache/Serializer/HTML';
    File::deleteDirectory($storage);
    File::deleteDirectory($vendor);
    // Drop group write from new directories, so the result doesn't depend on the machine's umask.
    $umask = umask(0022);

    try {
        renderTemplate(template());

        expect(File::isDirectory("{$cache}/HTML"))->toBeTrue()
            ->and(File::exists($vendor))->toBeFalse()
            ->and(File::chmod($cache))->toBe('0775')
            ->and(File::chmod("{$cache}/HTML"))->toBe('0775');
    } finally {
        umask($umask);
        File::deleteDirectory($storage);
    }
})->skipOnWindows(); // Modes are Unix permissions, which Windows lacks.

it('leaves nothing behind for a missing value', function () {
    $html = renderTemplate(template(), ['greeting' => 'Hi']);

    expect($html)
        ->not->toContain('[[')
        ->not->toContain(']]')
        ->toMatch('/<div[^>]*><\/div>/');
});

it('inlines CSS into style attributes', function () {
    $html = renderTemplate(template(), [
        'greeting' => '<h1>Greetings</h1>',
        'body' => '<p>Hello world!</p>',
    ]);

    expect($html)->toContain('style="');
});

it('lets template CSS override the theme', function () {
    // 12px replaces the theme default of 16px.
    $html = renderTemplate(
        template(['css' => 'body, td, p, div {font-size: 12px;}']),
        ['greeting' => '<h1>Greetings</h1>', 'body' => '<p>Hello world!</p>'],
    );

    // Assert on inlined style attributes; the <style> block keeps both rules.
    expect($html)
        ->not->toMatch('/style="[^"]*font-size: 16px;/')
        ->toMatch('/<div style="[^"]*font-size: 12px;/');
});

it('sanitizes a script payload smuggled through CSS', function () {
    $html = renderTemplate(
        template(['css' => 'body {font-size: 12px;}</style><script>malicious.js</script>']),
        ['greeting' => '<h1>Greetings</h1>', 'body' => '<p>Hello world!</p>'],
    );

    // The payload stays inside the <style> block as inert text.
    expect($html)
        ->not->toContain('<script')
        ->not->toMatch('/<\/style>.*<\/style>/s');
});

it('keeps the dark mode rules out of the inlined styles', function () {
    expect(renderTemplate(template()))
        ->toMatch('/<style>.*#09090b.*<\/style>/s')
        ->not->toMatch('/style="[^"]*#09090b/');
});

it('renders a FileTemplate, not just a database template', function () {
    $template = new FileTemplate(
        key: 'file-template',
        name: 'File template',
        body: '<p>Hello, [[ name ]]!</p>',
        placeholders: ['name'],
        css: null,
        sourcePath: '/tmp/template.html',
    );

    expect(renderTemplate($template, ['name' => 'John']))->toContain('Hello, John!');
});

it('renders the theme logo when set', function () {
    EmailTheme::current()->update(['logo_url' => 'https://example.com/logo.png', 'logo_alt' => 'Acme']);

    expect(renderTemplate(template()))
        ->toContain('src="https://example.com/logo.png"')
        ->toContain('alt="Acme"');
});

it('renders no logo when the theme has none', function () {
    expect(renderTemplate(template()))
        ->not->toContain('<img')
        ->not->toContain('class="email-header"');
});

it('falls back to the app name for the logo alt text', function () {
    config(['app.name' => 'Acme App']);
    EmailTheme::current()->update(['logo_url' => 'https://example.com/logo.png']);

    expect(renderTemplate(template()))->toContain('alt="Acme App"');
});

it('renders an uploaded logo from the public disk', function () {
    EmailTheme::current()->update(['logo_path' => 'email-composer/logos/logo.png']);

    expect(renderTemplate(template()))
        ->toContain('src="'.Storage::disk('public')->url('email-composer/logos/logo.png').'"');
});

it('renders the layout text in the given locale and restores the app locale', function () {
    app()->setLocale('en');
    useTranslatedLayout();

    $html = (new TemplateRenderer)->render(template(), [], 'es');

    expect($html)
        ->toContain('Línea de diseño en español')
        ->not->toContain('English layout line')
        ->and(app()->getLocale())->toBe('en');
});
