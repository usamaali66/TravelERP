<?php

namespace App\Enums;

use Illuminate\Support\Facades\Auth;

enum BookingStage: string
{
    case Booking = 'booking';
    case Issued = 'issued';
    case Clear = 'clear';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * The only moves the client allows. Anything else is an invalid transition.
     *
     * @return list<self>
     */
    public function allowedMoves(): array
    {
        return match ($this) {
            self::Booking => [self::Issued],
            self::Issued => [self::Clear, self::Booking],
            self::Clear => [self::Issued, self::Booking],
        };
    }

    public function canMoveTo(self $target): bool
    {
        return in_array($target, $this->allowedMoves(), true);
    }

    public function next(): ?self
    {
        return match ($this) {
            self::Booking => self::Issued,
            self::Issued => self::Clear,
            self::Clear => null,
        };
    }

    public function previous(): ?self
    {
        return match ($this) {
            self::Booking => null,
            self::Issued => self::Booking,
            self::Clear => self::Issued,
        };
    }

    /**
     * Issued and Clear bookings are locked for everyone except the Creator.
     */
    public function isLocked(): bool
    {
        $user = Auth::user();

        return $this !== self::Booking || ! $user->role_id == 1;
    }

    public function badge(): string
    {
        return match ($this) {
            self::Booking => 'info',
            self::Issued => 'warning',
            self::Clear => 'success',
        };
    }

    public function position(): int
    {
        return match ($this) {
            self::Booking => 0,
            self::Issued => 1,
            self::Clear => 2,
        };
    }
}
