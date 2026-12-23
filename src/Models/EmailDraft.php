<?php

namespace CSeidl\EmailComposer\Models;

use Carbon\Carbon;
use CSeidl\EmailComposer\Database\Factories\EmailDraftFactory;
use CSeidl\EmailComposer\EmailComposer;
use CSeidl\EmailComposer\Enums\EmailAudience;
use CSeidl\EmailComposer\Enums\EmailDraftStatus;
use CSeidl\EmailComposer\Templates\FileTemplate;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\URL;
use Spatie\Translatable\HasTranslations;

/**
 * @property int|string|null $author_id
 * @property int|null $email_template_id
 * @property string|null $template_key
 * @property array<string, string> $subject
 * @property array<string, array<string, string>> $placeholders
 * @property EmailDraftStatus $status
 * @property EmailAudience $audience
 * @property int|null $recipient_list_id
 * @property array<string, string>|null $public_files
 * @property Carbon|null $submitted_at
 * @property Carbon|null $approved_at
 * @property int|string|null $approved_by
 * @property Carbon|null $sent_at
 * @property-read EmailTemplate|null $template
 * @property-read RecipientList|null $recipientList
 * @property-read Collection<int, Delivery> $deliveries
 * @property-read Collection<int, DraftFeedback> $feedback
 * @property-read Collection<int, SendFailure> $sendFailures
 *
 * @final
 */
#[UseFactory(EmailDraftFactory::class)]
class EmailDraft extends Model
{
    /** @use HasFactory<EmailDraftFactory> */
    use HasFactory;

    use HasTranslations;
    use SoftDeletes;

    protected $table = 'email_composer_drafts';

    protected $fillable = [
        'author_id',
        'email_template_id',
        'template_key',
        'subject',
        'placeholders',
        'status',
        'audience',
        'recipient_list_id',
        'public_files',
        'submitted_at',
        'approved_at',
        'approved_by',
        'sent_at',
    ];

    protected $attributes = [
        'status' => 'draft',
        'audience' => 'selected',
    ];

    /** @var array<int, string> spatie/laravel-translatable */
    public array $translatable = ['subject', 'placeholders'];

    protected function casts(): array
    {
        return [
            'status' => EmailDraftStatus::class,
            'audience' => EmailAudience::class,
            'public_files' => 'array',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Model, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(EmailComposer::config()->userModel(), 'author_id');
    }

    /** @return BelongsTo<Model, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(EmailComposer::config()->userModel(), 'approved_by');
    }

    /** @return BelongsTo<EmailTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(EmailTemplate::class, 'email_template_id');
    }

    /** @return BelongsToMany<Recipient, $this> */
    public function recipients(): BelongsToMany
    {
        return $this->belongsToMany(Recipient::class, 'email_composer_draft_recipient')
            ->withPivot(['delivery_status', 'locale', 'sent_at', 'error', 'attempts', 'queued_at'])
            ->withTimestamps();
    }

    /** @return HasMany<Delivery, $this> */
    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class, 'email_draft_id');
    }

    /** @return BelongsTo<RecipientList, $this> */
    public function recipientList(): BelongsTo
    {
        return $this->belongsTo(RecipientList::class, 'recipient_list_id');
    }

    /** @return HasMany<DraftFeedback, $this> */
    public function feedback(): HasMany
    {
        return $this->hasMany(DraftFeedback::class, 'email_draft_id');
    }

    /** @return HasMany<SendFailure, $this> */
    public function sendFailures(): HasMany
    {
        return $this->hasMany(SendFailure::class, 'email_draft_id');
    }

    public function resolveTemplate(): EmailTemplate|FileTemplate|null
    {
        if ($this->email_template_id) {
            return $this->template;
        }

        if ($this->template_key) {
            return EmailComposer::templates()->find($this->template_key);
        }

        return null;
    }

    /** @return Builder<Recipient>|BelongsToMany<Recipient, $this>|BelongsToMany<Recipient, RecipientList>|null null when the draft's list no longer exists */
    public function audienceQuery(): Builder|BelongsToMany|null
    {
        return match ($this->audience) {
            EmailAudience::All => Recipient::query(),
            EmailAudience::List => $this->recipientList?->recipients(),
            EmailAudience::Selected => $this->recipients(),
        };
    }

    public function hasAudience(): bool
    {
        return $this->audienceQuery()?->exists() ?? false;
    }

    /**
     * The first subject that is not blank: the given locale's, then the default locale's,
     * then that of each configured locale in order. Empty when there is none.
     */
    public function subjectFor(string $locale): string
    {
        $config = EmailComposer::config();
        $subjects = $this->getTranslations('subject');

        foreach ([$locale, $config->defaultLocale(), ...$config->locales()] as $candidate) {
            if (filled($subjects[$candidate] ?? null)) {
                return $subjects[$candidate];
            }
        }

        return '';
    }

    /**
     * Get the published file path for the locale, falling back to the default locale.
     */
    public function publicFileFor(string $locale): ?string
    {
        return $this->public_files[$locale]
            ?? $this->public_files[EmailComposer::config()->defaultLocale()]
            ?? null;
    }

    /**
     * The locale a recipient is sent in: their preferred one when the draft
     * was published in it, otherwise the default.
     */
    public function deliveryLocaleFor(?string $preferred): string
    {
        $default = EmailComposer::config()->defaultLocale();
        $preferred ??= $default;

        return isset($this->public_files[$preferred]) ? $preferred : $default;
    }

    /**
     * Get the localized subject for the current application locale.
     */
    public function getLocalizedSubjectAttribute(): string
    {
        return $this->subjectFor(app()->getLocale()) ?: __('email-composer::drafts.untitled');
    }

    /** @return array<string, string> placeholder name => value for locale (with fallback) */
    public function placeholderValues(string $locale): array
    {
        $fallback = EmailComposer::config()->defaultLocale();
        $perLocale = $this->getTranslations('placeholders'); // [locale => [name => value]]
        $names = $this->resolveTemplate()?->placeholderNames() ?? [];

        $out = [];
        foreach ($names as $name) {
            $out[$name] = $perLocale[$locale][$name]
                ?? $perLocale[$fallback][$name]
                ?? $this->firstNotEmpty($perLocale, $name)
                ?? '';
        }

        return $out;
    }

    /**
     * Declared placeholders with no value in the given locale (nor any fallback).
     *
     * @return list<string>
     */
    public function missingPlaceholders(string $locale): array
    {
        $values = $this->placeholderValues($locale);

        return array_keys(array_filter($values, fn ($v) => $v === ''));
    }

    public function viewInBrowserUrl(string $locale): string
    {
        return URL::signedRoute('email-composer.view-in-browser', [
            'draft' => $this->getKey(),
            'locale' => $locale,
        ]);
    }

    /**
     * Reloads the draft and locks its row until the transaction ends. Every action that changes
     * the status should take it first, so none acts on a status another request has since changed.
     */
    public function refreshForUpdate(): static
    {
        $locked = $this->newQueryWithoutScopes()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();
        $this->setRawAttributes($locked->getAttributes(), true);

        return $this;
    }

    /**
     * Whether a sent draft is sending again to recipients it did not reach. Only MarkDraftSent sets
     * sent_at, and a sent draft never sends to its whole audience again.
     */
    public function isRetryingSent(): bool
    {
        return $this->status === EmailDraftStatus::Sending && $this->sent_at !== null;
    }

    // Excludes the statuses that cannot return rather than listing the ones
    // that can, so statuses added later are returnable by default.
    public function canReturnToDraft(): bool
    {
        return ! $this->trashed() && ! in_array($this->status, [
            EmailDraftStatus::Draft,
            EmailDraftStatus::Sending,
            EmailDraftStatus::Sent,
        ], true);
    }

    public function canBeEdited(): bool
    {
        return $this->isLive(EmailDraftStatus::Draft);
    }

    public function canBeSubmitted(): bool
    {
        return $this->isLive(EmailDraftStatus::Draft);
    }

    public function canBeApproved(): bool
    {
        return $this->isLive(EmailDraftStatus::UnderReview);
    }

    public function canBeReviewed(): bool
    {
        return $this->isLive(EmailDraftStatus::UnderReview);
    }

    public function canBeSent(): bool
    {
        return $this->isLive(EmailDraftStatus::Approved);
    }

    public function canBeCancelled(): bool
    {
        return $this->isLive(EmailDraftStatus::Sending);
    }

    public function canBeResumed(): bool
    {
        return $this->isLive(EmailDraftStatus::Cancelled);
    }

    public function canBeRetried(): bool
    {
        return ! $this->trashed() && $this->status->hasStartedSending();
    }

    public function canBeTested(): bool
    {
        return ! $this->trashed() && $this->status !== EmailDraftStatus::Sent;
    }

    public function canBeDeleted(): bool
    {
        return ! $this->status->hasStartedSending();
    }

    /** @param array<string, array<string, string>> $perLocale */
    protected function firstNotEmpty(array $perLocale, string $name): ?string
    {
        foreach ($perLocale as $values) {
            if (! empty($values[$name])) {
                return $values[$name];
            }
        }

        return null;
    }

    protected function isLive(EmailDraftStatus $status): bool
    {
        return ! $this->trashed() && $this->status === $status;
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function inStatus(Builder $query, EmailDraftStatus $status): void
    {
        $query->where('status', $status->value);
    }

    /**
     * Drafts whose subject contains the search in any configured locale, ignoring case.
     * `lower()` runs on both sides because MySQL compares JSON values with a binary
     * collation. The JSON path is passed as a query parameter, not written into the SQL,
     * because PHPStan accepts raw SQL only as a fixed string.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function subjectContains(Builder $query, string $search): void
    {
        $config = EmailComposer::config();
        $locales = array_unique([...$config->locales(), $config->defaultLocale()]);
        $driver = $this->getConnection()->getDriverName();
        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';

        $sql = match ($driver) {
            'pgsql' => "lower(subject ->> ?::text) like lower(?) escape '!'",
            'sqlite' => "lower(json_extract(subject, ?)) like lower(?) escape '!'",
            default => "lower(json_unquote(json_extract(subject, ?))) like lower(?) escape '!'",
        };

        $query->where(function (Builder $query) use ($locales, $driver, $pattern, $sql): void {
            foreach ($locales as $locale) {
                $path = $driver === 'pgsql' ? $locale : "$.\"{$locale}\"";

                $query->orWhereRaw($sql, [$path, $pattern]);
            }
        });
    }
}
