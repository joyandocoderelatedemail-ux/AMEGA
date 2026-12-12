<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * China is offered again as a Non-Immigrant destination: the office sent its flow and checklist (China Visa
 * Application Process Flow, China Visa Document Checklist), now in config/visa_flows.php and config/visa_checklists.php.
 * Its kept price is switched back on. The United Kingdom stays off.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('visa_pricing_tiers')->where('service_type', 'visit_visa')->where('country', 'China')->update(['is_active' => true]);
    }

    public function down(): void
    {
        DB::table('visa_pricing_tiers')->where('service_type', 'visit_visa')->where('country', 'China')->update(['is_active' => false]);
    }
};
