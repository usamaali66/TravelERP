<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateSettingsRequest;
use App\Models\Currency;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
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
        return view('admin.settings.index', ['groups' => $this->groups(), 'editing' => false]);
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
