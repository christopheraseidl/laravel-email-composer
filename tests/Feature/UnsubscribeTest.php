<?php

use CSeidl\EmailComposer\Mail\ComposedEmail;
use CSeidl\EmailComposer\Models\EmailDraft;
use CSeidl\EmailComposer\Models\Recipient;
use CSeidl\EmailComposer\Unsubscribe\UnsubscribeLink;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    config()->set('email-composer.default_locale', 'en');
});

it('builds a link without expiry when no ttl is configured', function () {
    config()->set('email-composer.unsubscribe.link_ttl_days', null);
    $link = UnsubscribeLink::for(Recipient::factory()->create());

    expect($link)->not->toContain('expires=');

    $this->travel(5)->years();

    $this->get($link)->assertOk();
});

it('builds a link that expires after the configured ttl', function () {
    $this->freezeTime();
    config()->set('email-composer.unsubscribe.link_ttl_days', 3);
    $link = UnsubscribeLink::for(Recipient::factory()->create());

    expect($link)->toContain('expires=');

    $this->travel(3)->days();
    $this->get($link)->assertOk();

    $this->travel(1)->minute();
    $this->get($link)->assertForbidden();
    $this->post($link)->assertForbidden();
});

it('shows a confirmation with the recipient email and a form posting to the signed link', function () {
    $recipient = Recipient::factory()->create(['email' => 'ada@example.com', 'locale' => 'en']);
    $link = UnsubscribeLink::for($recipient);

    $this->get($link)
        ->assertOk()
        ->assertViewIs('email-composer::unsubscribe.show')
        ->assertSee('ada@example.com')
        ->assertSee('action="'.e($link).'"', false);

    expect($recipient->fresh()->unsubscribed_at)->toBeNull();
});

it('unsubscribes the recipient and shows the done page', function () {
    $recipient = Recipient::factory()->create(['email' => 'ada@example.com', 'locale' => 'en']);

    $this->post(UnsubscribeLink::for($recipient))
        ->assertOk()
        ->assertViewIs('email-composer::unsubscribe.done')
        ->assertSee('ada@example.com');

    expect($recipient->fresh()->unsubscribed_at)->not->toBeNull();
});

it('serves the link of a deleted recipient', function () {
    $recipient = Recipient::factory()->create(['email' => 'ada@example.com']);
    $link = UnsubscribeLink::for($recipient);
    $recipient->delete();

    $this->get($link)->assertOk()->assertSee('ada@example.com');
    $this->post($link)->assertOk()->assertViewIs('email-composer::unsubscribe.done');

    expect(Recipient::withTrashed()->find($recipient->id)->unsubscribed_at)->not->toBeNull();
});

it('keeps a deleted recipient unsubscribed after restoring', function () {
    $recipient = Recipient::factory()->create();
    $link = UnsubscribeLink::for($recipient);
    $recipient->delete();

    $this->post($link)->assertOk();

    $recipient->restore();

    expect($recipient->fresh()->unsubscribed_at)->not->toBeNull();
});

it('unsubscribes the recipient on a one-click post to the list-unsubscribe header url', function () {
    $recipient = Recipient::factory()->create();
    $header = (new ComposedEmail(EmailDraft::factory()->make(), $recipient, 'en'))->headers()->text['List-Unsubscribe'];

    $this->post(substr($header, 1, -1), ['List-Unsubscribe' => 'One-Click'])->assertOk();

    expect($recipient->fresh()->unsubscribed_at)->not->toBeNull();
});

it('exempts the unsubscribe post from csrf verification', function () {
    $route = Route::getRoutes()->getByName('email-composer.unsubscribe.store');

    $csrf = collect(app('router')->gatherRouteMiddleware($route))->filter(
        fn ($middleware) => is_string($middleware)
            && (is_a($middleware, PreventRequestForgery::class, true) || is_a($middleware, ValidateCsrfToken::class, true))
    );

    expect($csrf)->toBeEmpty();
});

it('refuses a tampered link', function () {
    $recipient = Recipient::factory()->create();
    $other = Recipient::factory()->create();
    $tampered = str_replace("/unsubscribe/{$recipient->id}?", "/unsubscribe/{$other->id}?", UnsubscribeLink::for($recipient));

    $this->get($tampered)->assertForbidden();
    $this->post($tampered)->assertForbidden();
    $this->post(UnsubscribeLink::for($recipient).'x')->assertForbidden();

    expect(Recipient::unsubscribed()->count())->toBe(0);
});

it('renders in the recipient locale', function (?string $locale, string $title, string $done) {
    $recipient = Recipient::factory()->create(['locale' => $locale]);
    $link = UnsubscribeLink::for($recipient);

    $this->get($link)->assertOk()->assertSee($title);
    $this->post($link)->assertOk()->assertSee($done);
})->with([
    'english' => ['en', 'Unsubscribe', 'You have been unsubscribed'],
    'spanish' => ['es', 'Darse de baja', 'Se ha dado de baja'],
    'no locale' => [null, 'Unsubscribe', 'You have been unsubscribed'],
    'unconfigured locale' => ['fr', 'Unsubscribe', 'You have been unsubscribed'],
]);
