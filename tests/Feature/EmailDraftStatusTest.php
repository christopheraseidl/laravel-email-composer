<?php

use CSeidl\EmailComposer\Enums\EmailDraftStatus;

it('has started sending when sending is still running or ended sent, failed or cancelled', function (EmailDraftStatus $status, bool $hasStartedSending) {
    expect($status->hasStartedSending())->toBe($hasStartedSending);
})->with([
    [EmailDraftStatus::Draft, false],
    [EmailDraftStatus::UnderReview, false],
    [EmailDraftStatus::Approved, false],
    [EmailDraftStatus::Sending, true],
    [EmailDraftStatus::Sent, true],
    [EmailDraftStatus::Failed, true],
    [EmailDraftStatus::Cancelled, true],
]);
