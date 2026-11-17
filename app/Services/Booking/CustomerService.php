<?php

namespace App\Services\Booking;

use App\Enums\DataScope;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Returning customers: scoped suggestions and matching by normalized phone / e-mail.
 */
class CustomerService
{
    /**
     * Customers the user may see: with scope "all" everyone, otherwise customers who have
     * a booking inside the user's booking scope.
     *
     * @return Builder<Customer>
     */
    public function visibleTo(User $user): Builder
    {
        $query = Customer::query();

        if ($user->scopeFor('customer') === DataScope::All || $user->scopeFor('booking') === DataScope::All) {
            return $query;
        }

        return $query->whereHas('bookings', fn (Builder $bookings) => $bookings->visibleTo($user, 'booking'));
    }

    /**
     * Up to 8 matches for the booking form, by name, phone or e-mail.
     *
     * @return Collection<int, Customer>
     */
    public function suggest(User $user, string $term, int $limit = 8): Collection
    {
        $term = trim($term);
        if (mb_strlen($term) < 2) {
            return collect();
        }

        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
        $phone = Customer::normalizePhone($term);
        $email = Customer::normalizeEmail($term);

        return $this->visibleTo($user)
            ->where(function (Builder $query) use ($like, $phone, $email): void {
                $query->where('name', 'like', $like)->orWhere('email_normalized', 'like', '%'.$email.'%');
                if ($phone !== null && strlen($phone) >= 3) {
                    $query->orWhere('phone_normalized', 'like', '%'.$phone.'%');
                }
            })
            ->orderBy('name')
            ->limit($limit)
            ->get();
    }

    /**
     * Reuse the customer that matches by normalized phone or e-mail; otherwise create one.
     * Two people with the same name stay separate because the name is never used to match.
     *
     * @param  array{title?: ?string, name: string, phone?: ?string, email?: ?string, post_code?: ?string}  $details
     */
    public function findOrCreate(array $details, ?int $customerId = null): Customer
    {
        $phone = Customer::normalizePhone($details['phone'] ?? null);
        $email = Customer::normalizeEmail($details['email'] ?? null);

        $customer = $customerId !== null ? Customer::query()->find($customerId) : null;

        // A chosen suggestion is only kept when it really is the same person.
        if ($customer !== null && ! (($phone !== null && $customer->phone_normalized === $phone) || ($email !== null && $customer->email_normalized === $email))) {
            $customer = null;
        }

        $customer ??= Customer::query()
            ->where(function (Builder $query) use ($phone, $email): void {
                if ($phone !== null) {
                    $query->orWhere('phone_normalized', $phone);
                }
                if ($email !== null) {
                    $query->orWhere('email_normalized', $email);
                }
            })
            ->when($phone === null && $email === null, fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->orderBy('id')
            ->first();

        $values = array_filter([
            'title' => $details['title'] ?? null,
            'name' => $details['name'],
            'phone' => $details['phone'] ?? null,
            'email' => $details['email'] ?? null,
            'post_code' => $details['post_code'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');

        if ($customer === null) {
            return Customer::query()->create($values);
        }

        $customer->fill($values)->save();

        return $customer;
    }

    /**
     * Earlier files of the customer, oldest first ("file record 1, 2, ...").
     *
     * @return Collection<int, Booking>
     */
    public function history(Customer $customer, ?int $exceptBookingId = null): Collection
    {
        return Booking::query()
            ->where('customer_id', $customer->id)
            ->when($exceptBookingId, fn (Builder $query) => $query->where('id', '!=', $exceptBookingId))
            ->with('creator')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }
}
