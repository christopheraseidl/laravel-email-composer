<?php

use CSeidl\EmailComposer\Actions\Drafts\SelectRecipients;
use CSeidl\EmailComposer\Models\EmailDraft;
use CSeidl\EmailComposer\Models\Recipient;

it('adds and removes recipients and leaves the kept row unchanged', function (string $cast) {
    $draft = EmailDraft::factory()->create();
    [$kept, $removed, $added] = Recipient::factory()->count(3)->create()->modelKeys();

    $this->travelTo(now()->subDay()->startOfSecond());
    $draft->recipients()->attach($kept, ['delivery_status' => 'failed', 'error' => 'Mailbox full']);
    $draft->recipients()->attach($removed);
    $this->travelBack();

    $keptRow = $draft->deliveries()->where('recipient_id', $kept)->sole()->getRawOriginal();
    $draft->load('recipients');

    app(SelectRecipients::class)($draft, array_map($cast, [$kept, $added]));

    expect($draft->recipients->modelKeys())->toEqualCanonicalizing([$kept, $added])
        ->and($draft->deliveries()->where('recipient_id', $kept)->sole()->getRawOriginal())->toBe($keptRow);
})->with([
    'integer ids' => 'intval',
    'string ids' => 'strval',
]);

it('removes every recipient when the selection is empty', function () {
    $draft = EmailDraft::factory()->create();
    $draft->recipients()->attach(Recipient::factory()->count(2)->create());

    app(SelectRecipients::class)($draft, []);

    expect($draft->recipients()->count())->toBe(0);
});
