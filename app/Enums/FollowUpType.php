<?php

namespace App\Enums;

enum FollowUpType: string
{
    case InquiryCall = 'inquiry_call';
    case PaymentCall = 'payment_call';
    case ReminderCall = 'reminder_call';

    public function label(): string
    {
        return match ($this) {
            self::InquiryCall => 'Inquiry call',
            self::PaymentCall => 'Payment call',
            self::ReminderCall => 'Reminder call',
        };
    }
}
