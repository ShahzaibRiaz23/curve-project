<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AdminSeeeder extends Seeder
{
    public function run(): void
    {
        $existing = DB::table('admins')->where('username', 'softwareflare')->first();

        DB::table('admins')->updateOrInsert(
            ['username' => 'softwareflare'],
            [
                'first_name' => 'Murad',
                'last_name' => 'Ali',
                'address' => 'Office # 13, 3rd Floor, Shamasabad, Murree Road, Rawalpindi',
                'phone' => '0348-8957943',
                'email' => 'admin@softwareflare.com',
                'password' => $existing->password ?? Hash::make('password123'),
                'updated_at' => now(),
                'created_at' => $existing->created_at ?? now(),
            ]
        );
    }
}