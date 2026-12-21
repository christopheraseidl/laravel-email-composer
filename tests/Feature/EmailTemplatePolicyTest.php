<?php

use CSeidl\EmailComposer\EmailComposer;
use CSeidl\EmailComposer\Models\EmailTemplate;
use Orchestra\Testbench\Factories\UserFactory;

it('grants view and update but not delete with a partial resolver', function () {
    EmailComposer::resolveAbilityUsing(fn ($user, $ability) => in_array($ability, [
        'view-templates', 'view-template', 'update-template',
    ]));

    $user = UserFactory::new()->create();
    $template = EmailTemplate::factory()->create();

    expect($user->can('viewAny', EmailTemplate::class))->toBeTrue();
    expect($user->can('view', $template))->toBeTrue();
    expect($user->can('create', EmailTemplate::class))->toBeFalse();
    expect($user->can('update', $template))->toBeTrue();
    expect($user->can('delete', $template))->toBeFalse();
    expect($user->can('restore', $template))->toBeFalse();
    expect($user->can('force-delete', $template))->toBeFalse();
});

it('checks the bulk abilities without a model', function () {
    $captured = [];
    EmailComposer::resolveAbilityUsing(function ($user, $ability, $model) use (&$captured) {
        $captured[$ability] = $model;

        return true;
    });

    $user = UserFactory::new()->create();

    expect($user->can('deleteAny', EmailTemplate::class))->toBeTrue();
    expect($user->can('restoreAny', EmailTemplate::class))->toBeTrue();
    expect($user->can('forceDeleteAny', EmailTemplate::class))->toBeTrue();

    expect($captured)->toBe([
        'delete-template' => null,
        'restore-template' => null,
        'force-delete-template' => null,
    ]);
});
