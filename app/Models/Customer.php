<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends BaseModel
{
    use Auditable, HasFactory;

    protected static function booted(): void
    {
        static::saving(function (Customer $customer): void {
            $customer->phone_normalized = self::normalizePhone($customer->phone);
            $customer->email_normalized = self::normalizeEmail($customer->email);
        });
    }

    /** @return HasMany<Booking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * Digits only, without a leading international prefix, so "+44 7700 900123" and
     * "07700 900123" are recognised as the same customer.
     */
    public static function normalizePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if ($digits === '') {
            return null;
        }

        $digits = ltrim($digits, '0');
        foreach (['44', '92', '1'] as $prefix) {
            if (str_starts_with($digits, $prefix) && strlen($digits) > 10) {
                $digits = substr($digits, strlen($prefix));
                break;
            }
        }

        return ltrim($digits, '0') ?: null;
    }

    public static function normalizeEmail(?string $email): ?string
    {
        $email = mb_strtolower(trim((string) $email));

        return $email === '' ? null : $email;
    }

    public function displayName(): string
    {
        return trim(($this->title ? ucfirst($this->title).' ' : '').$this->name);
    }
}
