<?php

namespace CSeidl\EmailComposer\Enums;

enum EmailDraftStatus: string
{
    case Draft = 'draft';
    case UnderReview = 'under_review';
    case Approved = 'approved';
    case Sending = 'sending';
    case Sent = 'sent';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return __('email-composer::drafts.status.'.$this->value);
    }

    /** Sending has begun, whether it is still running or ended sent, failed or cancelled. */
    public function hasStartedSending(): bool
    {
        return in_array($this, [self::Sending, self::Sent, self::Failed, self::Cancelled], true);
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::UnderReview => 'warning',
            self::Approved => 'info',
            self::Sending => 'primary',
            self::Sent => 'success',
            self::Failed => 'danger',
            self::Cancelled => 'gray',
        };
    }
}
