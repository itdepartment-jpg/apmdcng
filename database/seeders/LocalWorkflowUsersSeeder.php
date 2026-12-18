<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Local-only test accounts for walking a shipment file through the
 * Front Desk → IT workflow. Refuses to run outside APP_ENV=local.
 *
 *   php artisan db:seed --class=LocalWorkflowUsersSeeder
 *
 *   frontdesk@apmdc.test / password   (role: front-desk)
 *   itdesk@apmdc.test    / password   (role: it-desk)
 */
class LocalWorkflowUsersSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('LocalWorkflowUsersSeeder only runs with APP_ENV=local.');
        }

        foreach ([
            ['frontdesk@apmdc.test', 'Front Desk (test)', 'front-desk'],
            ['itdesk@apmdc.test', 'IT Desk (test)', 'it-desk'],
        ] as [$email, $name, $role]) {
            $user = User::withTrashed()->firstOrNew(['email' => $email]);
            $user->forceFill([
                'name' => $name,
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
                'is_active' => true,
                'deleted_at' => null,
            ])->save();

            $user->syncRoles([$role]);
        }
    }
}
