<?php

namespace CSeidl\EmailComposer\Jobs;

use Closure;
use CSeidl\EmailComposer\Actions\Recipients\PruneStaleImportUploads;
use CSeidl\EmailComposer\Actions\Recipients\SplitImportFile;
use CSeidl\EmailComposer\Contracts\ImportNotifierInterface;
use CSeidl\EmailComposer\Data\ImportResult;
use CSeidl\EmailComposer\EmailComposer;
use CSeidl\EmailComposer\Exceptions\InvalidImport;
use CSeidl\EmailComposer\Models\RecipientList;
use CSeidl\EmailComposer\Services\ConfigService;
use Illuminate\Bus\Batch;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Support\Traits\Localizable;
use Throwable;

/**
 * Splits an uploaded CSV into parts small enough to finish within a
 * worker's timeout, imports them as a batch, and reports the totals to the
 * user through ImportNotifierInterface.
 *
 * @final
 */
class ImportRecipientsJob implements ShouldQueue
{
    use Queueable;

    /** Seconds the parts' results wait in the cache for the report. */
    public const RESULT_TTL = 7 * 24 * 60 * 60;

    /** A retry would split and import the file again. */
    public int $tries = 1;

    public string $importId;

    /** An id rather than the model, so a user deleted before the job runs does not fail it. */
    public mixed $userId;

    /** The dispatching request's locale, which the notifications use. */
    public string $locale;

    /**
     * @param  string  $path  the upload, on the configured storage disk
     */
    public function __construct(
        Authenticatable $user,
        public string $path,
        public ?int $listId = null,
    ) {
        $this->userId = $user->getAuthIdentifier();
        $this->importId = (string) Str::uuid();
        $this->locale = app()->getLocale();

        $this->onConnection(EmailComposer::config()->queueConnection())
            ->onQueue(EmailComposer::config()->queueName());
    }

    /** @internal */
    public function handle(
        SplitImportFile $split,
        PruneStaleImportUploads $pruneStaleUploads,
        ImportNotifierInterface $notifier,
        ConfigService $config,
    ): void {
        static::inLocale($this->locale, fn () => $this->import($split, $pruneStaleUploads, $notifier, $config));
    }

    /**
     * Handle an unexpected error before the parts are dispatched.
     *
     * @internal
     */
    public function failed(Throwable $e): void
    {
        EmailComposer::config()->storage()->delete($this->path);

        static::notifyUser($this->userId, fn (Authenticatable $user) => static::inLocale(
            $this->locale,
            fn () => app(ImportNotifierInterface::class)->failed($user, __('email-composer::import.notifications.stopped')),
        ));
    }

    /**
     * Total the parts' cached results and notify the user, if they still exist.
     *
     * @internal
     */
    public static function notifyTotals(string $importId, mixed $userId, int $parts, int $failed, string $locale): void
    {
        $result = ImportResult::combine(...array_map(
            fn (int $part) => ImportResult::fromArray((array) Cache::pull(static::resultKey($importId, $part), [])),
            range(0, $parts - 1),
        ));

        static::notifyUser($userId, fn (Authenticatable $user) => static::inLocale(
            $locale,
            fn () => app(ImportNotifierInterface::class)->finished($user, $result, $failed, $parts),
        ));
    }

    /** @internal */
    public static function resultKey(string $importId, int $part): string
    {
        return "email-composer:import:{$importId}:{$part}";
    }

    protected function import(
        SplitImportFile $split,
        PruneStaleImportUploads $pruneStaleUploads,
        ImportNotifierInterface $notifier,
        ConfigService $config,
    ): void {
        $pruneStaleUploads($this->path);

        $disk = $config->storage();
        $local = tempnam(sys_get_temp_dir(), 'email-composer-import-')
            ?: throw new \RuntimeException('Cannot create a temporary file for the import.');

        try {
            if ($this->listId !== null && ! RecipientList::whereKey($this->listId)->exists()) {
                throw InvalidImport::for('missing_list');
            }

            $this->copyToLocal($disk, $local);
            $parts = $split($local, $config->importRowsPerPart());
        } catch (InvalidImport $e) {
            static::notifyUser($this->userId, fn (Authenticatable $user) => $notifier->failed($user, $e->getMessage()));

            return;
        } finally {
            File::delete($local);
            $disk->delete($this->path);
        }

        if ($parts === []) {
            static::notifyUser($this->userId, fn (Authenticatable $user) => $notifier->finished($user, new ImportResult, 0, 0));

            return;
        }

        // The callback is stored with the batch, so it holds only scalars: a
        // captured model that was since deleted would keep it from loading.
        $importId = $this->importId;
        $userId = $this->userId;
        $count = count($parts);
        $locale = $this->locale;

        Bus::batch(array_map(
            fn (int $part) => new ImportRecipientsPartJob($importId, $part, $parts[$part], $this->listId, $locale),
            array_keys($parts),
        ))
            ->name('email-composer: import recipients')
            ->allowFailures()
            ->when($config->queueConnection(), fn ($batch, $connection) => $batch->onConnection($connection))
            ->onQueue($config->queueName())
            ->finally(static fn (Batch $batch) => static::notifyTotals($importId, $userId, $count, $batch->failedJobs, $locale))
            ->dispatch();
    }

    /** CsvReader uses SplFileObject, which needs a local path. */
    protected function copyToLocal(Filesystem $disk, string $local): void
    {
        $stream = $disk->readStream($this->path)
            ?? throw new \RuntimeException("Cannot read the uploaded file {$this->path}.");

        try {
            file_put_contents($local, $stream);
        } finally {
            fclose($stream);
        }
    }

    /**
     * Call the callback with the importing user, unless they were deleted
     * since. Static, since the batch callback holds no job.
     *
     * @param  Closure(Authenticatable): mixed  $callback
     */
    protected static function notifyUser(mixed $userId, Closure $callback): void
    {
        $user = EmailComposer::config()->userModel()::query()->whereKey($userId)->first();

        if ($user instanceof Authenticatable) {
            $callback($user);
        }
    }

    /**
     * Run the callback in the importing user's locale. Static, since the
     * batch callback holds no job, so it takes Localizable from a bare object.
     *
     * @param  Closure(): mixed  $callback
     */
    protected static function inLocale(string $locale, Closure $callback): void
    {
        (new class
        {
            use Localizable;
        })->withLocale($locale, $callback);
    }
}
