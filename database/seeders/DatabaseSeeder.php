<?php

namespace Database\Seeders;

// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class, // ط§ظˆظ„ ط¯ط³طھط±ط³غŒâ€Œظ‡ط§ ط³ط§ط®طھظ‡ ط¨ط´ظ†
            RoleSeeder::class,       // ط¨ط¹ط¯ ظ†ظ‚ط´â€Œظ‡ط§ ط³ط§ط®طھظ‡ ظˆ ط¨ظ‡ ط¯ط³طھط±ط³غŒâ€Œظ‡ط§ ظˆطµظ„ ط¨ط´ظ†
            ContractSiteSeeder::class,
        ]);


        // \App\Models\User::factory(10)->create();

        // \App\Models\User::factory()->create([
        //     'name' => 'Test User',
        //     'email' => 'test@example.com',
        // ]);
    }
}
