<?php

namespace CSeidl\EmailComposer\Actions\Recipients;

use CSeidl\EmailComposer\Services\ConfigService;

/**
 * Deletes uploads left behind by imports that were lost before they ran.
 *
 * @internal
 */
class PruneStaleImportUploads
{
    /** Uploads older than this are left over from imports that never ran. */
    protected const STALE_UPLOAD_SECONDS = 24 * 60 * 60;

    public function __construct(protected ConfigService $config) {}

    /**
     * @param  string  $keep  the running import's upload, kept whatever its age
     */
    public function __invoke(string $keep): void
    {
        $disk = $this->config->storage();
        $cutoff = now()->getTimestamp() - self::STALE_UPLOAD_SECONDS;

        foreach ($disk->files($this->config->importsPath()) as $file) {
            if ($file !== $keep && $disk->lastModified($file) < $cutoff) {
                $disk->delete($file);
            }
        }
    }
}
