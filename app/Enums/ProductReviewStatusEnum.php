<?php

namespace App\Enums;

enum ProductReviewStatusEnum: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function translationKey(): string
    {
        return match ($this) {
            self::Pending => 'review_status_pending',
            self::Approved => 'review_status_approved',
            self::Rejected => 'review_status_rejected',
        };
    }

    public function label(): string
    {
        return __('general.'.$this->translationKey());
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'amber',
            self::Approved => 'green',
            self::Rejected => 'red',
        };
    }

    public static function tryFromSafe(?string $value): self
    {
        if ($value === null) {
            return self::Pending;
        }

        return self::tryFrom($value) ?? self::Pending;
    }
}
