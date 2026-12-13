<?php

namespace App\Enums;

/**
 * The stage of an inquiry: just received (Intake), being worked on (Engaged), turned into a booking (Converted).
 */
enum InquiryStatus: string
{
    case Intake = 'intake';
    case Engaged = 'engaged';
    case Converted = 'converted';

    public function label(): string
    {
        return match ($this) {
            self::Intake => 'Intake',
            self::Engaged => 'Engaged',
            self::Converted => 'Converted',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Intake => 'info',
            self::Engaged => 'warning',
            self::Converted => 'success',
        };
    }

    public function isOpen(): bool
    {
        return $this !== self::Converted;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $status): array => [$status->value => $status->label()])->all();
    }
}
