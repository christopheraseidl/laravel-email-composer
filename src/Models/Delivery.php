<?php

namespace CSeidl\EmailComposer\Models;

use CSeidl\EmailComposer\Enums\EmailDeliveryStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One recipient's row in a draft's send.
 *
 * @property int $email_draft_id
 * @property int $recipient_id
 * @property EmailDeliveryStatus $delivery_status
 * @property string|null $locale
 * @property Carbon|null $sent_at
 * @property string|null $error
 * @property int $attempts
 * @property Carbon|null $queued_at
 * @property-read EmailDraft $draft
 * @property-read Recipient $recipient
 *
 * @final
 */
class Delivery extends Model
{
    protected $table = 'email_composer_draft_recipient';

    public $incrementing = true;

    protected function casts(): array
    {
        return [
            'delivery_status' => EmailDeliveryStatus::class,
            'sent_at' => 'datetime',
            'queued_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }

    /** @return BelongsTo<EmailDraft, $this> */
    public function draft(): BelongsTo
    {
        return $this->belongsTo(EmailDraft::class, 'email_draft_id');
    }

    /** @return BelongsTo<Recipient, $this> */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(Recipient::class, 'recipient_id')->withTrashed();
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function inStatus(Builder $query, EmailDeliveryStatus ...$statuses): void
    {
        $query->whereIn('delivery_status', $statuses);
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function unreached(Builder $query): void
    {
        $this->inStatus($query, ...EmailDeliveryStatus::unreached());
    }
}
