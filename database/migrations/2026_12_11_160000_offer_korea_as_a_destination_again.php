<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Korea is offered again as a Non-Immigrant destination: the office sent its flow and checklists (South Korea Visa
 * Application Step-by-Step Guide, Flow and Checklist), now in config/visa_flows.php and config/visa_checklists.php.
 * Its kept price is switched back on. China and the United Kingdom stay off.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('visa_pricing_tiers')->where('service_type', 'visit_visa')->where('country', 'Korea')->update(['is_active' => true]);
    }

    public function down(): void
    {
        DB::table('visa_pricing_tiers')->where('service_type', 'visit_visa')->where('country', 'Korea')->update(['is_active' => false]);
    }
};
