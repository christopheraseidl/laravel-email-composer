<?php

use CSeidl\EmailComposer\EmailComposer;
use CSeidl\EmailComposer\Models\Recipient;
use Orchestra\Testbench\Factories\UserFactory;

it('grants actions based on the registered resolver', function () {
    EmailComposer::resolveAbilityUsing(fn ($user, $ability, $model) => in_array($ability, [
        'view-recipients',
        'view-recipient',
        'create-recipients',
        'update-recipient',
        'restore-recipient',
    ]));

    $user = UserFactory::new()->create();
    $recipient = Recipient::factory()->create();

    expect($user->can('viewAny', $recipient))->toBeTrue();
    expect($user->can('view', $recipient))->toBeTrue();
    expect($user->can('create', $recipient))->toBeTrue();
    expect($user->can('update', $recipient))->toBeTrue();
    expect($user->can('delete', $recipient))->toBeFalse();
    expect($user->can('restore', $recipient))->toBeTrue();
    expect($user->can('forceDelete', $recipient))->toBeFalse();
});

it('forwards the recipient instance to the resolver for per-model abilities', function () {
    $captured = [];
    EmailComposer::resolveAbilityUsing(function ($user, $ability, $model) use (&$captured) {
        $captured[$ability] = $model;

        return true;
    });

    $user = UserFactory::new()->create();
    $recipient = Recipient::factory()->create();

    $user->can('view', $recipient);
    $user->can('update', $recipient);
    $user->can('delete', $recipient);
    $user->can('restore', $recipient);
    $user->can('forceDelete', $recipient);

    expect($captured['view-recipient'])->toBe($recipient);
    expect($captured['update-recipient'])->toBe($recipient);
    expect($captured['delete-recipient'])->toBe($recipient);
    expect($captured['restore-recipient'])->toBe($recipient);
    expect($captured['force-delete-recipient'])->toBe($recipient);
});

it('checks the bulk abilities without a model', function () {
    $captured = [];
    EmailComposer::resolveAbilityUsing(function ($user, $ability, $model) use (&$captured) {
        $captured[$ability] = $model;

        return true;
    });

    $user = UserFactory::new()->create();

    expect($user->can('deleteAny', Recipient::class))->toBeTrue();
    expect($user->can('restoreAny', Recipient::class))->toBeTrue();
    expect($user->can('forceDeleteAny', Recipient::class))->toBeTrue();

    expect($captured)->toBe([
        'delete-recipient' => null,
        'restore-recipient' => null,
        'force-delete-recipient' => null,
    ]);
});
