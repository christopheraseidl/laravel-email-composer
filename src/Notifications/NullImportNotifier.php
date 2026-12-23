<?php

namespace CSeidl\EmailComposer\Notifications;

use CSeidl\EmailComposer\Contracts\ImportNotifierInterface;
use CSeidl\EmailComposer\Data\ImportResult;
use Illuminate\Contracts\Auth\Authenticatable;
use Override;

/**
 * Discards the results. An app binds its own ImportNotifierInterface to
 * receive them.
 *
 * @internal
 */
class NullImportNotifier implements ImportNotifierInterface
{
    #[Override]
    public function finished(Authenticatable $user, ImportResult $result, int $failedParts, int $parts): void {}

    #[Override]
    public function failed(Authenticatable $user, string $reason): void {}
}
