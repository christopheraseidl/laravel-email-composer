<?php

use CSeidl\EmailComposer\Actions\Theme\UpdateTheme;
use CSeidl\EmailComposer\Models\EmailTheme;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    Storage::disk('public')->put('email-composer/logos/old.png', 'old');
    EmailTheme::current()->update(['logo_path' => 'email-composer/logos/old.png']);
});

it('deletes the old logo when it is replaced or removed', function (?string $newPath) {
    app(UpdateTheme::class)(EmailTheme::current(), ['logo_path' => $newPath]);

    expect(EmailTheme::current()->logo_path)->toBe($newPath);
    Storage::disk('public')->assertMissing('email-composer/logos/old.png');
})->with([
    'replaced' => 'email-composer/logos/new.png',
    'removed' => null,
]);

it('keeps an unchanged logo', function (array $attributes) {
    app(UpdateTheme::class)(EmailTheme::current(), ['css' => 'body {color: red;}', ...$attributes]);

    expect(EmailTheme::current())
        ->css->toBe('body {color: red;}')
        ->logo_path->toBe('email-composer/logos/old.png');
    Storage::disk('public')->assertExists('email-composer/logos/old.png');
})->with([
    'same path' => [['logo_path' => 'email-composer/logos/old.png']],
    'path absent' => [[]],
]);
