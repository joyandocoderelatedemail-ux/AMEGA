<?php

use App\Support\ImmigrantPrices;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The Immigrant service's prices on the visa Fees page, from the office's Checklist and Fees sheets. Any already there is left alone. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (ImmigrantPrices::tiers() as $tier) {
            if (! DB::table('visa_pricing_tiers')->where('service_type', 'immigrant')->where('label', $tier['label'])->exists()) {
                DB::table('visa_pricing_tiers')->insert($tier + ['created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        DB::table('visa_pricing_tiers')->where('service_type', 'immigrant')->delete();
    }
};
