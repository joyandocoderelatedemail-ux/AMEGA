<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Korea, China and the United Kingdom are no longer offered as Non-Immigrant destinations until the office sends
 * their flow or checklist. Their prices are kept (inactive), so an admin can switch them back on at Visa Prices.
 */
return new class extends Migration
{
    private const COUNTRIES = ['Korea', 'China', 'United Kingdom'];

    public function up(): void
    {
        DB::table('visa_pricing_tiers')->where('service_type', 'visit_visa')->whereIn('country', self::COUNTRIES)->update(['is_active' => false]);
    }

    public function down(): void
    {
        DB::table('visa_pricing_tiers')->where('service_type', 'visit_visa')->whereIn('country', self::COUNTRIES)->update(['is_active' => true]);
    }
};
