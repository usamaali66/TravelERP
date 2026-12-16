<?php

namespace App\Services\Mail;

/**
 * What happened to an e-mail: sent, or why not in words an agent can act on.
 */
final readonly class MailResult
{
    private function __construct(public bool $sent, public ?string $reason = null, public bool $fromAccount = false) {}

    public static function sent(bool $fromAccount = false): self
    {
        return new self(true, fromAccount: $fromAccount);
    }

    public static function failed(string $reason): self
    {
        return new self(false, $reason);
    }
}
