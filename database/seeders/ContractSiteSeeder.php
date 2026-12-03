<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\ContractWorkflow\App\Models\ContractSite;

class ContractSiteSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            'گل گهر',
            'گهرروش',
            'نظم اوران',
            'جهان فولاد',
            'توسعه آهن و فولاد',
            'عمران روش',
        ] as $name) {
            ContractSite::updateOrCreate(['name' => $name], ['is_active' => true]);
        }
    }
}
