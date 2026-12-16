<?php

namespace App\Mail\Concerns;

/**
 * A mail with its own From address, which can fall back to the signed-in mailbox.
 */
interface SendsAsCompany
{
    public function sendFromAccount(): void;
}
