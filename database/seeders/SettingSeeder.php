<?php

namespace Database\Seeders;

use App\Models\Setting;
use App\Support\Settings;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    /**
     * Copies the defaults from config/yourflights.php. Existing values are never overwritten.
     */
    public function run(): void
    {
        foreach (config('yourflights.settings') as $key => [$default, $type, $group, $label]) {
            $setting = Setting::withoutEvents(fn () => Setting::query()->firstOrCreate(
                ['key' => $key],
                ['value' => $default, 'type' => $type, 'group' => $group, 'label' => $label]
            ));

            // Keep labels and grouping in step with the config without touching the value.
            if ($setting->label !== $label || $setting->group !== $group || $setting->type !== $type) {
                Setting::withoutEvents(fn () => $setting->update(['label' => $label, 'group' => $group, 'type' => $type]));
            }
        }

        Settings::flush();
    }
}
