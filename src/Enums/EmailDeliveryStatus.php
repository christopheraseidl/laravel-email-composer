<?php

namespace CSeidl\EmailComposer\Enums;

enum EmailDeliveryStatus: string
{
    case Pending = 'pending';
    case Sent = 'sent';
    case Failed = 'failed';
    case Skipped = 'skipped';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return __('email-composer::drafts.delivery_status.'.$this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'gray',
            self::Sent => 'success',
            self::Failed => 'danger',
            self::Skipped => 'info',
            self::Cancelled => 'gray',
        };
    }

    /**
     * The statuses retry and resume send again.
     *
     * @return list<self>
     */
    public static function unreached(): array
    {
        return [self::Cancelled, self::Failed];
    }
}
