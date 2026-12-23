<?php

use CSeidl\EmailComposer\Enums\EmailDeliveryStatus;
use CSeidl\EmailComposer\Models\EmailDraft;
use CSeidl\EmailComposer\Models\Recipient;

it('finds only the cancelled and failed rows via unreached', function () {
    $draft = EmailDraft::factory()->cancelled()->create();
    $other = EmailDraft::factory()->cancelled()->create();

    foreach (EmailDeliveryStatus::cases() as $status) {
        $recipient = Recipient::factory()->create();
        $draft->recipients()->attach($recipient, ['delivery_status' => $status]);
        $other->recipients()->attach($recipient, ['delivery_status' => $status]);
    }

    expect($draft->deliveries()->unreached()->get())
        ->toHaveCount(2)
        ->each(fn ($delivery) => $delivery->email_draft_id->toBe($draft->id))
        ->and($draft->deliveries()->unreached()->get()->pluck('delivery_status')->all())
        ->toEqualCanonicalizing([EmailDeliveryStatus::Cancelled, EmailDeliveryStatus::Failed]);
});

it('reads its delivery status as an enum', function (EmailDeliveryStatus $status) {
    $draft = EmailDraft::factory()->sending()->create();
    $draft->recipients()->attach(Recipient::factory()->create(), ['delivery_status' => $status]);

    expect($draft->deliveries()->sole()->delivery_status)->toBe($status);
})->with(EmailDeliveryStatus::cases());

it('changes any number of recipients in the same number of queries', function (int $queries, Closure $change) {
    $draft = EmailDraft::factory()->create();
    $attached = Recipient::factory()->count(5)->create()->modelKeys();
    $new = Recipient::factory()->count(5)->create()->modelKeys();
    $draft->recipients()->attach($attached);

    $this->expectsDatabaseQueryCount($queries);

    $change($draft, $attached, $new);
})->with([
    'attach' => [1, fn (EmailDraft $draft, array $attached, array $new) => $draft->recipients()->attach($new)],
    'detach' => [1, fn (EmailDraft $draft, array $attached) => $draft->recipients()->detach($attached)],
    'sync that removes' => [2, fn (EmailDraft $draft, array $attached) => $draft->recipients()->sync([$attached[0]])],
]);
