<?php

namespace App\Policies;

use App\Models\Booking;
use App\Models\User;
use App\Services\Booking\BookingService;
use Illuminate\Database\Eloquent\Model;

/**
 * Bookings: role switch + data scope, plus the stage lock for the core form.
 */
class BookingPolicy extends ScopedPolicy
{
    protected function feature(): string
    {
        return 'booking';
    }

    /**
     * Saving the core form: Update switch, in scope, and not locked (unless Creator).
     */
    public function update(User $user, Model $record): bool
    {
        return parent::update($user, $record) && $record instanceof Booking && app(BookingService::class)->canEditCore($record, $user);
    }

    /**
     * Opening the Edit form follows the same lock.
     */
    public function edit(User $user, Model $record): bool
    {
        return parent::edit($user, $record) && $record instanceof Booking && app(BookingService::class)->canEditCore($record, $user);
    }

    /**
     * Moving a stage needs Edit and scope; the lock does not block stage moves.
     */
    public function stage(User $user, Booking $booking): bool
    {
        return $user->canDo('booking', 'edit') && $this->inScope($user, $booking);
    }

    /**
     * Giving the file to another agent needs Edit and scope; BookingService::assign() checks who it may go to.
     * The stage lock does not block it: a file can change hands after it was issued.
     */
    public function assign(User $user, Booking $booking): bool
    {
        return $user->canDo('booking', 'edit') && $this->inScope($user, $booking);
    }

    public function duplicate(User $user, Booking $booking): bool
    {
        return $user->canDo('booking', 'create') && $this->inScope($user, $booking);
    }
}
