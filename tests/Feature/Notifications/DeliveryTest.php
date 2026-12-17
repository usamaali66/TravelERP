<?php

use App\Enums\DiscordChannel;
use App\Mail\TestMail;
use App\Models\FollowUp;
use App\Services\Mail\CustomerMailer;
use App\Services\Notifications\DiscordNotifier;
use App\Services\Notifications\ReminderHeartbeat;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/*
| E-mail and timed reminders on a real server: a mail account that may only send as itself, and a missing cron job.
*/

/** A mail server that refuses every From address except the signed-in mailbox, or refuses the login. */
function pickyMailServer(string $mode = 'sender'): object
{
    $transport = new class($mode) extends AbstractTransport
    {
        /** @var list<array{from: string, replyTo: string}> */
        public array $delivered = [];

        public function __construct(private readonly string $mode)
        {
            parent::__construct();
        }

        protected function doSend(SentMessage $message): void
        {
            $email = $message->getOriginalMessage();
            $from = $email->getFrom()[0]->getAddress();

            if ($this->mode === 'login') {
                throw new TransportException('Failed to authenticate on SMTP server. Expected response code "235" but got code "535".');
            }
            if ($from !== 'mailbox@example.test') {
                throw new TransportException('Expected response code "250" but got code "553", with message "553 5.7.1 <'.$from.'>: Sender address rejected: not owned by user".');
            }

            $this->delivered[] = ['from' => $from, 'replyTo' => ($email->getReplyTo()[0] ?? null)?->getAddress() ?? ''];
        }

        public function __toString(): string
        {
            return 'picky://';
        }
    };

    Mail::extend('picky', fn () => $transport);
    config(['mail.mailers.picky' => ['transport' => 'picky'], 'mail.default' => 'picky', 'mail.mailers.smtp.username' => 'mailbox@example.test']);

    return $transport;
}

test('a refused From address is retried from the mailbox itself, with bookings@ as Reply-To', function () {
    $server = pickyMailServer();

    $result = app(CustomerMailer::class)->send('customer@example.test', new TestMail);

    expect($result->sent)->toBeTrue()
        ->and($result->fromAccount)->toBeTrue()
        ->and($server->delivered)->toBe([['from' => 'mailbox@example.test', 'replyTo' => 'bookings@yourflighthub.co.uk']]);
})->group('MAIL-01');

test('the Settings screen shows what is missing and says why a test e-mail failed', function () {
    pickyMailServer('login');
    actingAsRole('creator');

    $this->get(route('admin.settings.index'))->assertOk()->assertSee('System check')->assertSee('Not running')->assertSee('api/cron/run');

    $this->post(route('admin.settings.mail-test'), ['email' => 'me@example.test'])
        ->assertSessionHas('toast.message', 'Not sent. The mail server refused the login: check MAIL_USERNAME and MAIL_PASSWORD.');

    ReminderHeartbeat::beat();
    $this->get(route('admin.settings.index'))->assertSee('Running')->assertDontSee('api/cron/run');

    actingAsRole('agent');
    $this->assertDenied($this->post(route('admin.settings.mail-test'), ['email' => 'me@example.test']));
})->group('MAIL-01');

test('without a cron job a due follow-up is still posted while someone uses the portal, once', function () {
    Http::fake(['discord.test/*' => Http::response(null, 204)]);
    config(['yourflights.web_reminders' => true, 'yourflights.discord_webhooks' => [DiscordChannel::FollowUps->value => 'https://discord.test/api/webhooks/1/token']]);
    app()->forgetInstance(DiscordNotifier::class);
    $agent = actingAsRole('agent');
    $followUp = FollowUp::factory()->create(['assigned_to' => $agent->id, 'scheduled_at' => now()->subMinute()]);

    $this->get(route('dashboard'))->assertOk();
    $this->get(route('dashboard'))->assertOk();

    expect($followUp->fresh()->reminded_at)->not->toBeNull();
    Http::assertSentCount(1);
})->group('NTF-DUE');

test('while the cron job works, page visits leave the reminders to it', function () {
    config(['yourflights.web_reminders' => true]);
    $agent = actingAsRole('agent');
    $followUp = FollowUp::factory()->create(['assigned_to' => $agent->id, 'scheduled_at' => now()->subMinute()]);
    ReminderHeartbeat::beat();

    $this->get(route('dashboard'))->assertOk();

    expect($followUp->fresh()->reminded_at)->toBeNull();
})->group('NTF-DUE');

test('a reminder run by the cron URL really reaches Discord', function () {
    Http::fake(['discord.test/*' => Http::response(null, 204)]);
    config(['yourflights.discord_webhooks' => [DiscordChannel::FollowUps->value => 'https://discord.test/api/webhooks/1/token']]);
    app()->forgetInstance(DiscordNotifier::class);
    // On a server every command announces that it finished, which empties the list of delayed work.
    // Tests leave that off unless asked for.
    $this->travelTo(Carbon::parse('2026-03-10 09:02:00')); // not a five-minute mark, when the overdue flag also posts
    app(Kernel::class)->rerouteSymfonyCommandEvents()->setArtisan(null);
    (new ReflectionProperty(Application::class, 'isRunningInConsole'))->setValue(app(), false); // as in a web request
    FollowUp::factory()->create(['assigned_to' => userWithRole('agent')->id, 'scheduled_at' => now()->subMinute()]);

    $this->getJson(route('cron.run', ['key' => 'test-cron-key']))->assertOk();

    Http::assertSentCount(1);
})->group('NTF-DUE');
