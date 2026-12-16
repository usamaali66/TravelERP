<?php

namespace App\Mail\Concerns;

use App\Support\Settings;
use Illuminate\Mail\Mailables\Address;

/**
 * The From address the client asked for (bookings@, noreply@). If the mail server will not allow it,
 * $fromAccount sends from the mailbox that is signed in and keeps the asked address as Reply-To.
 */
trait UsesCompanySender
{
    public bool $fromAccount = false;

    public function sendFromAccount(): void
    {
        $this->fromAccount = true;
    }

    protected function sender(string $wanted): Address
    {
        $account = (string) config('mail.mailers.smtp.username');
        if (! str_contains($account, '@')) {
            $account = (string) config('mail.from.address');
        }

        return new Address($this->fromAccount ? $account : $wanted, Settings::string('company_name', 'Your Flight Hub Ltd'));
    }

    /**
     * @return list<Address>
     */
    protected function replyAddresses(string $wanted): array
    {
        return $this->fromAccount ? [new Address($wanted)] : [];
    }
}
