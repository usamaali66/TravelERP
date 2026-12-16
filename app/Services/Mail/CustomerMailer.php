<?php

namespace App\Services\Mail;

use App\Mail\Concerns\SendsAsCompany;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

/**
 * Sends an e-mail while the agent waits (no queue worker or cron needed) and says why when it cannot.
 *
 * Mail servers such as Hostinger's refuse a From address the signed-in mailbox does not own. When that happens
 * the message goes from the mailbox itself, with the wanted address as Reply-To, so the customer still gets it.
 */
class CustomerMailer
{
    private const SENDER_REFUSED = '/sender address rejected|not owned by|sender[^.]*(denied|rejected|not allowed)|not allowed to send as|code "553"/i';

    public function send(string $to, Mailable $mail): MailResult
    {
        if (config('mail.default') === 'log' && app()->isProduction()) {
            return MailResult::failed('E-mail is switched off on this server (MAIL_MAILER=log).');
        }

        // Copied before sending: a message already built keeps its first From address.
        $retry = clone $mail;

        try {
            Mail::to($to)->sendNow($mail);

            return MailResult::sent();
        } catch (Throwable $e) {
            report($e);

            if (! $retry instanceof SendsAsCompany || preg_match(self::SENDER_REFUSED, $e->getMessage()) !== 1) {
                return MailResult::failed($this->explain($e));
            }
        }

        try {
            $retry->sendFromAccount();
            Mail::to($to)->sendNow($retry);

            return MailResult::sent(fromAccount: true);
        } catch (Throwable $e) {
            report($e);

            return MailResult::failed($this->explain($e));
        }
    }

    private function explain(Throwable $e): string
    {
        $message = $e->getMessage();

        return match (true) {
            preg_match('/code "535"|authenticat/i', $message) === 1 => 'The mail server refused the login: check MAIL_USERNAME and MAIL_PASSWORD.',
            preg_match(self::SENDER_REFUSED, $message) === 1 => 'The mail account is not allowed to send from that address: check MAIL_FROM_ADDRESS.',
            preg_match('/connection could not be established|timed out|getaddrinfo/i', $message) === 1 => 'The mail server could not be reached: check MAIL_HOST, MAIL_PORT and MAIL_SCHEME.',
            $e instanceof TransportExceptionInterface => 'The mail server answered: '.Str::limit(Str::squish($message), 180),
            default => 'The e-mail could not be prepared: '.Str::limit(Str::squish($message), 180),
        };
    }
}
