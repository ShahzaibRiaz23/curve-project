<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

class CurveSyncAdminSeeder extends Seeder
{
    public function run(): void
    {
        $attributes = [
            'password' => Hash::make('CurveGhl@2026'),
        ];

        if (Schema::hasColumn('users', 'name')) {
            $attributes['name'] = 'Curve x GHL Sync Admin';
        }

        if (Schema::hasColumn('users', 'first_name')) {
            $attributes['first_name'] = 'Curve';
        }

        if (Schema::hasColumn('users', 'last_name')) {
            $attributes['last_name'] = 'Admin';
        }

        if (Schema::hasColumn('users', 'username')) {
            $attributes['username'] = 'curveghladmin';
        }

        $user = User::updateOrCreate(
            ['email' => 'admin@curveghlsync.com'],
            $attributes
        );

        if (class_exists(Role::class) && method_exists($user, 'assignRole')) {
            $guard = config('auth.defaults.guard', 'web');
            $role = Role::findOrCreate('admin', $guard);

            if (! $user->hasRole($role)) {
                $user->assignRole($role);
            }
        }
    }
}