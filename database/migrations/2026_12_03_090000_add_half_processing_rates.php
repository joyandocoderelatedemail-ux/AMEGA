<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Half processing (2-3 working days), between Regular and Express, from the office's BI rate sheet
 * (December 2026). Cash only: the sheet has no card prices for it. The condition wording matches the
 * Regular and Express rows, so the Visa Extension ledger finds the right one (valid I-Card, new, renewal).
 * A row already there (same category, extension, length, process, payment and condition) is left alone.
 */
return new class extends Migration
{
    private const PROCESSING_TIME = '2-3 working days';

    /** @var array<string, list<array{0: ?string, 1: string, 2: ?string, 3: int}>> [extension, length, condition, price] per category slug */
    private const RATES = [
        'visa-extension' => [
            ['1st Extension', '29 days', 'Visa waiver on arrival', 3800],
            ['2nd Extension', '2 months', 'Valid ACR I-Card', 4100],
            ['2nd Extension', '1 month', 'Valid ACR I-Card', 3600],
            ['2nd Extension', '2 months', 'No valid ACR I-Card', 8100],
            ['2nd Extension', '1 month', 'No valid ACR I-Card', 7600],
            ['2nd Extension', '2 months', 'I-Card needs renewal', 7300],
            ['2nd Extension', '1 month', 'I-Card needs renewal', 6800],
            ['3rd Extension', '2 months', null, 3600],
            ['3rd Extension', '1 month', null, 3100],
            ['3rd Extension', '2 months', 'Plus I-Card renewal', 6800],
            ['3rd Extension', '1 month', 'Plus I-Card renewal', 6300],
        ],
        'crtv' => [
            [null, '2 months', null, 5000],
            [null, '1 month', null, 4500],
        ],
    ];

    public function up(): void
    {
        foreach (self::RATES as $slug => $rates) {
            $categoryId = DB::table('immigration_categories')->where('slug', $slug)->value('id');
            if ($categoryId === null) {
                continue;
            }

            $order = (int) DB::table('immigration_pricing_tiers')->where('immigration_category_id', $categoryId)->max('sort_order');

            foreach ($rates as [$extension, $length, $condition, $price]) {
                $key = [
                    'immigration_category_id' => $categoryId,
                    'extension_label' => $extension,
                    'duration_label' => $length,
                    'process_type' => 'half',
                    'payment_method' => 'cash',
                    'condition_notes' => $condition,
                ];

                $exists = DB::table('immigration_pricing_tiers')->where($key)->exists();
                if ($exists) {
                    continue;
                }

                DB::table('immigration_pricing_tiers')->insert($key + [
                    'price' => $price,
                    'processing_time' => self::PROCESSING_TIME,
                    'needs_review' => false,
                    'is_active' => true,
                    'sort_order' => ++$order,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('immigration_pricing_tiers')->where('process_type', 'half')->delete();
    }
};
