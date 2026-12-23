<?php

use CSeidl\EmailComposer\EmailComposer;
use CSeidl\EmailComposer\Models\RecipientList;
use Orchestra\Testbench\Factories\UserFactory;

it('maps each policy method to its ability', function (string $method, string $ability, bool $withModel) {
    EmailComposer::resolveAbilityUsing(fn ($user, $granted) => $granted === $ability);

    $user = UserFactory::new()->create();
    $list = RecipientList::factory()->create();
    $argument = $withModel ? $list : RecipientList::class;

    expect($user->can($method, $argument))->toBeTrue();

    EmailComposer::resolveAbilityUsing(fn ($user, $granted) => $granted !== $ability);

    expect($user->can($method, $argument))->toBeFalse();
})->with([
    ['viewAny', 'view-recipient-lists', false],
    ['view', 'view-recipient-list', true],
    ['create', 'create-recipient-lists', false],
    ['update', 'update-recipient-list', true],
    ['delete', 'delete-recipient-list', true],
    ['restore', 'restore-recipient-list', true],
    ['forceDelete', 'force-delete-recipient-list', true],
]);

it('forwards the list instance to the resolver for per-model abilities', function () {
    $captured = [];
    EmailComposer::resolveAbilityUsing(function ($user, $ability, $model) use (&$captured) {
        $captured[$ability] = $model;

        return true;
    });

    $user = UserFactory::new()->create();
    $list = RecipientList::factory()->create();

    $user->can('view', $list);
    $user->can('update', $list);
    $user->can('delete', $list);
    $user->can('restore', $list);
    $user->can('forceDelete', $list);

    expect($captured['view-recipient-list'])->toBe($list);
    expect($captured['update-recipient-list'])->toBe($list);
    expect($captured['delete-recipient-list'])->toBe($list);
    expect($captured['restore-recipient-list'])->toBe($list);
    expect($captured['force-delete-recipient-list'])->toBe($list);
});

it('checks the bulk abilities without a model', function () {
    $captured = [];
    EmailComposer::resolveAbilityUsing(function ($user, $ability, $model) use (&$captured) {
        $captured[$ability] = $model;

        return true;
    });

    $user = UserFactory::new()->create();

    expect($user->can('deleteAny', RecipientList::class))->toBeTrue();
    expect($user->can('restoreAny', RecipientList::class))->toBeTrue();
    expect($user->can('forceDeleteAny', RecipientList::class))->toBeTrue();

    expect($captured)->toBe([
        'delete-recipient-list' => null,
        'restore-recipient-list' => null,
        'force-delete-recipient-list' => null,
    ]);
});
