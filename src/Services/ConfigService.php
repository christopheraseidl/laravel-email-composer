<?php

namespace CSeidl\EmailComposer\Services;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Typed reads of the email-composer config. Fallbacks cover nested keys,
 * which mergeConfigFrom() does not fill in when a published config drops them.
 *
 * @internal
 */
class ConfigService
{
    public function defaultLocale(): string
    {
        return config()->string('email-composer.default_locale', 'en');
    }

    /** @return array<int, string> */
    public function locales(): array
    {
        return config()->array('email-composer.locales', [$this->defaultLocale()]);
    }

    /** @return array<int, string> */
    public function titleCaseLocales(): array
    {
        return config()->array('email-composer.title_case_locales', ['en']);
    }

    /** The given locale when it is configured, otherwise the default. */
    public function localeOrDefault(mixed $locale): string
    {
        return is_string($locale) && in_array($locale, $this->locales(), true)
            ? $locale
            : $this->defaultLocale();
    }

    /** null means the app's default disk. */
    public function storageDisk(): ?string
    {
        return $this->stringOrNull('email-composer.storage.disk');
    }

    /** The storage disk itself. */
    public function storage(): Filesystem
    {
        return Storage::disk($this->storageDisk());
    }

    public function storagePath(): string
    {
        return config()->string('email-composer.storage.path', 'email-composer');
    }

    public function publicDisk(): string
    {
        return config()->string('email-composer.storage.public_disk', 'public');
    }

    /**
     * 'public' only when the disk is configured that way. Uploading with 'public' sends a
     * public-read ACL, which R2 and S3 buckets with ACLs disabled refuse.
     */
    public function publicDiskVisibility(): string
    {
        return config("filesystems.disks.{$this->publicDisk()}.visibility") === 'public' ? 'public' : 'private';
    }

    public function templatesPath(): ?string
    {
        return $this->stringOrNull('email-composer.templates.path');
    }

    /** null means the app's default connection. */
    public function queueConnection(): ?string
    {
        return $this->stringOrNull('email-composer.queue.connection');
    }

    /** null means the connection's default queue. */
    public function queueName(): ?string
    {
        return $this->stringOrNull('email-composer.queue.queue');
    }

    /** null means no limit. */
    public function rateLimitPerMinute(): ?int
    {
        return $this->positiveIntOrNull('email-composer.queue.rate_limit_per_minute');
    }

    /** null means no limit. */
    public function rateLimitPerHour(): ?int
    {
        return $this->positiveIntOrNull('email-composer.queue.rate_limit_per_hour');
    }

    /** null means no limit. */
    public function rateLimitPerDay(): ?int
    {
        return $this->positiveIntOrNull('email-composer.queue.rate_limit_per_day');
    }

    /** Per rolling 30 days. null means no limit. */
    public function rateLimitPerMonth(): ?int
    {
        return $this->positiveIntOrNull('email-composer.queue.rate_limit_per_month');
    }

    /**
     * null unless both the amount and the window are set.
     *
     * @return array{amount: int, seconds: int}|null
     */
    public function customRateLimit(): ?array
    {
        $amount = $this->positiveIntOrNull('email-composer.queue.custom_rate_limit_amount');
        $seconds = $this->positiveIntOrNull('email-composer.queue.custom_rate_limit_seconds');

        return $amount === null || $seconds === null ? null : ['amount' => $amount, 'seconds' => $seconds];
    }

    /**
     * Every configured limit, keyed by name. Empty means sending is not limited.
     *
     * @return array<string, array{amount: int, seconds: int}>
     */
    public function rateLimits(): array
    {
        $periods = [
            'minute' => [$this->rateLimitPerMinute(), 60],
            'hour' => [$this->rateLimitPerHour(), 3600],
            'day' => [$this->rateLimitPerDay(), 86400],
            'month' => [$this->rateLimitPerMonth(), 30 * 86400],
        ];

        $limits = [];

        foreach ($periods as $name => [$amount, $seconds]) {
            if ($amount !== null) {
                $limits[$name] = ['amount' => $amount, 'seconds' => $seconds];
            }
        }

        if (($custom = $this->customRateLimit()) !== null) {
            $limits['custom'] = $custom;
        }

        return $limits;
    }

    public function bulkChunkSize(): int
    {
        return max(1, (int) config('email-composer.bulk.chunk_size', 100));
    }

    /** In kilobytes. */
    public function importMaxFileSize(): int
    {
        return max(1, (int) config('email-composer.import.max_file_size', 10240));
    }

    public function importRowsPerPart(): int
    {
        return max(1, (int) config('email-composer.import.rows_per_part', 2000));
    }

    public function maxSelectedRecipients(): int
    {
        return max(1, (int) config('email-composer.drafts.max_selected_recipients', 10));
    }

    /** Where queued imports' uploads wait, on the storage disk. */
    public function importsPath(): string
    {
        return $this->storagePath().'/imports';
    }

    /** null means unsubscribe links never expire. */
    public function unsubscribeLinkTtlDays(): ?int
    {
        $days = config('email-composer.unsubscribe.link_ttl_days');

        return $days === null ? null : (int) $days;
    }

    public function reviewLinkTtlDays(): int
    {
        return (int) config('email-composer.review.link_ttl_days', 7);
    }

    /**
     * A translation key or a plain string, passed through __(). null means
     * the Filament pages appear outside any navigation group.
     */
    public function navigationGroup(): ?string
    {
        $group = $this->stringOrNull('email-composer.filament.navigation_group', 'email-composer::navigation.group');

        if ($group === null) {
            return null;
        }

        $translated = __($group);

        return is_string($translated) ? $translated : $group;
    }

    /**
     * The host app's user model, which drafts and feedback belong to.
     *
     * @return class-string<Model>
     */
    public function userModel(): string
    {
        $model = config('auth.providers.users.model');

        if (! is_string($model) || ! is_a($model, Model::class, true)) {
            throw new \UnexpectedValueException('auth.providers.users.model must name an Eloquent model class.');
        }

        return $model;
    }

    /** null for null, non-numbers and anything below 1. */
    protected function positiveIntOrNull(string $key): ?int
    {
        $value = config($key);

        if (! is_numeric($value) || (int) $value < 1) {
            return null;
        }

        return (int) $value;
    }

    protected function stringOrNull(string $key, ?string $default = null): ?string
    {
        $value = config($key, $default);

        return is_string($value) ? $value : null;
    }
}
