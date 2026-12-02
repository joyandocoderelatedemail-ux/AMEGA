<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The visit visa destination "Dubai" is the United Arab Emirates, priced by duration: the fee-schedule row becomes the
 * 30-day price, and a 60-day row starts at the same amounts for an admin to correct on the fees page. Files filed
 * under "Dubai" follow the new name.
 */
return new class extends Migration
{
    private const OLD = 'Dubai';

    private const NEW = 'United Arab Emirates';

    public function up(): void
    {
        $row = DB::table('visa_pricing_tiers')->where('service_type', 'visit_visa')->where('country', self::OLD)->first();
        // Already priced under the new name (a fresh install seeds it so): nothing to rename, nothing to add twice.
        $priced = DB::table('visa_pricing_tiers')->where('service_type', 'visit_visa')->where('country', self::NEW)->exists();

        if ($row && ! $priced) {
            DB::table('visa_pricing_tiers')->where('id', $row->id)->update([
                'country' => self::NEW,
                'label' => 'Visit Visa — '.self::NEW.' (30 days)',
                'updated_at' => now(),
            ]);

            $sixty = (array) $row;
            unset($sixty['id']);
            DB::table('visa_pricing_tiers')->insert(array_merge($sixty, [
                'country' => self::NEW,
                'label' => 'Visit Visa — '.self::NEW.' (60 days)',
                'sort_order' => (int) $row->sort_order,
                'created_at' => now(),
                'updated_at' => now(),
            ]));
        }

        DB::table('visa_applications')->where('destination_country', self::OLD)->update(['destination_country' => self::NEW]);
    }

    public function down(): void
    {
        DB::table('visa_pricing_tiers')->where('service_type', 'visit_visa')->where('label', 'Visit Visa — '.self::NEW.' (60 days)')->delete();
        DB::table('visa_pricing_tiers')->where('service_type', 'visit_visa')->where('country', self::NEW)
            ->update(['country' => self::OLD, 'label' => 'Visit Visa — '.self::OLD]);
        DB::table('visa_applications')->where('destination_country', self::NEW)->update(['destination_country' => self::OLD]);
    }
};
