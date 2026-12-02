<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Workspace\Actions\EnsurePersonalWorkspace;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Synthetic local data only. Never seed real ANEF data, credentials or client details.
 */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(EnsurePersonalWorkspace $ensureWorkspace): void
    {
        // Two tenants, so cross-workspace isolation can be checked by hand.
        foreach (['Test User' => 'test@example.com', 'Other Tenant' => 'other@example.com'] as $name => $email) {
            $ensureWorkspace->handle(User::factory()->create(['name' => $name, 'email' => $email]));
        }
    }
}
