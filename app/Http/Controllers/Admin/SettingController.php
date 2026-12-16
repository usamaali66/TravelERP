<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DiscordChannel;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateSettingsRequest;
use App\Mail\TestMail;
use App\Models\Currency;
use App\Services\Mail\CustomerMailer;
use App\Services\Notifications\DiscordNotifier;
use App\Services\Notifications\ReminderHeartbeat;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Every business number the client may change lives here (never in code).
 */
class SettingController extends Controller
{
    public function index(): View
    {
        return view('admin.settings.index', [
            'groups' => $this->groups(),
            'editing' => false,
            'system' => $this->systemCheck(),
        ]);
    }

    /**
     * Sends one e-mail the way booking drafts are sent, and reports what the mail server said.
     */
    public function testMail(Request $request, CustomerMailer $mailer): RedirectResponse
    {
        $to = $request->validate(['email' => ['required', 'email', 'max:255']])['email'];
        $result = $mailer->send($to, new TestMail);

        return back()->with('toast', $result->sent
            ? ['type' => 'success', 'message' => 'Test e-mail sent to '.$to.($result->fromAccount ? '. The server refused the bookings address, so it went from the mailbox itself.' : '')]
            : ['type' => 'error', 'message' => 'Not sent. '.$result->reason]);
    }

    /**
     * What has to be set up on the server for reminders and e-mail to work. No secrets are shown.
     *
     * @return array<string, mixed>
     */
    private function systemCheck(): array
    {
        $discord = app(DiscordNotifier::class);

        return [
            'cronRunning' => ReminderHeartbeat::isRunning(),
            'cronLastRun' => ReminderHeartbeat::lastRun(),
            'cronKeySet' => (string) config('yourflights.cron_key') !== '',
            'followUpChannel' => $discord->isConfigured(DiscordChannel::FollowUps),
            'dueDateChannel' => $discord->isConfigured(DiscordChannel::DueDate),
            'mailer' => (string) config('mail.default'),
            'mailAccount' => (string) config('mail.mailers.smtp.username'),
        ];
    }

    public function edit(): View
    {
        return view('admin.settings.index', [
            'groups' => $this->groups(),
            'editing' => true,
            'timezones' => array_combine(timezone_identifiers_list(), timezone_identifiers_list()),
            'currencies' => Currency::options(),
        ]);
    }

    public function update(UpdateSettingsRequest $request): RedirectResponse
    {
        $values = $request->validated('settings');

        DB::transaction(function () use ($request, $values): void {
            foreach (config('yourflights.settings') as $key => [, $type]) {
                if ($type === 'image') {
                    $this->saveImage($request, $key);

                    continue;
                }

                $value = match ($type) {
                    'bool' => $request->boolean("settings.{$key}") ? '1' : '0',
                    default => trim((string) ($values[$key] ?? '')),
                };

                if ($key === 'reminder_send_days' || $key === 'upload_allowed_types') {
                    $value = strtolower(str_replace(' ', '', $value));
                }

                // Only touch rows that changed, so the audit trail shows exactly what was edited.
                if ((string) Settings::get($key, '') !== $value) {
                    Settings::set($key, $value);
                }
            }
        });

        Settings::flush();

        return $this->done('admin.settings.index', 'Settings saved');
    }

    private function saveImage(UpdateSettingsRequest $request, string $key): void
    {
        $current = Settings::string($key);

        if ($request->boolean('remove_logo') && $current !== '') {
            Storage::disk('public')->delete($current);
            Settings::set($key, '');

            return;
        }

        if ($request->hasFile("settings.{$key}")) {
            if ($current !== '') {
                Storage::disk('public')->delete($current);
            }
            Settings::set($key, $request->file("settings.{$key}")->store('branding', 'public'));
        }
    }

    /**
     * @return array<string, list<array{key: string, label: string, type: string, value: string}>>
     */
    private function groups(): array
    {
        $groups = [];
        foreach (config('yourflights.settings') as $key => [, $type, $group, $label]) {
            $groups[$group][] = ['key' => $key, 'label' => $label, 'type' => $type, 'value' => Settings::string($key)];
        }

        return $groups;
    }
}
