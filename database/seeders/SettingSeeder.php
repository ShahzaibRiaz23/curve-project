<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            ['key' => 'site_general_name', 'value' => 'Website Name'],
            ['key' => 'site_general_textarea_description', 'value' => 'Website Description'],
            ['key' => 'site_general_logo', 'value' => 'assets/images/your-logo.webp'],
            ['key' => 'site_general_favicon', 'value' => 'assets/images/favicon.webp'],
            ['key' => 'site_general_email', 'value' => null],
            ['key' => 'site_general_phone', 'value' => null],
            ['key' => 'site_general_address', 'value' => null],
            ['key' => 'site_social_facebook', 'value' => null],
            ['key' => 'site_social_twitter', 'value' => null],
            ['key' => 'site_social_instagram', 'value' => null],
            ['key' => 'site_social_linkedin', 'value' => null],
            ['key' => 'site_social_youtube', 'value' => null],
        ];

        foreach ($settings as $setting) {
            DB::table('settings')->updateOrInsert(
                ['key' => $setting['key']],
                ['value' => $setting['value']]
            );
        }
    }
}