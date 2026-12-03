<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The cash Visa Extension rates with an I-Card, set to the office's BI rate sheet (December 2026): the 2nd
 * extension's I-Card prices are 100 more than first transcribed, and the 3rd extension's I-Card renewal rows,
 * held for review, are confirmed by the sheet and published. A row is found by its extension, length,
 * process, payment and condition; one missing is added.
 */
return new class extends Migration
{
    /** @var list<array{0: string, 1: string, 2: string, 3: int, 4: int}> [extension, length, condition, sheet price, price before] */
    private const RATES = [
        ['2nd Extension', '2 months', 'No valid ACR I-Card, visa expired', 11980, 11880],
        ['2nd Extension', '1 month', 'No valid ACR I-Card, visa expired', 11480, 11380],
        ['2nd Extension', '2 months', 'I-Card needs renewal', 9600, 9500],
        ['2nd Extension', '2 months', 'I-Card needs renewal, visa expired', 10780, 10680],
        ['2nd Extension', '1 month', 'I-Card needs renewal', 9100, 9000],
        ['2nd Extension', '1 month', 'I-Card needs renewal, visa expired', 10280, 10180],
        ['3rd Extension', '2 months', 'Plus I-Card renewal', 9100, 9000],
        ['3rd Extension', '2 months', 'Plus I-Card renewal, visa expired', 10100, 10000],
        ['3rd Extension', '1 month', 'Plus I-Card renewal', 8600, 8500],
        ['3rd Extension', '1 month', 'Plus I-Card renewal, visa expired', 9600, 9500],
    ];

    /** The rows the first transcription held for review, unpublished, before the sheet confirmed them. */
    private const WERE_HELD = [
        ['3rd Extension', '2 months', 'Plus I-Card renewal, visa expired'],
        ['3rd Extension', '1 month', 'Plus I-Card renewal'],
        ['3rd Extension', '1 month', 'Plus I-Card renewal, visa expired'],
    ];

    public function up(): void
    {
        $categoryId = $this->categoryId();
        if ($categoryId === null) {
            return;
        }

        $order = (int) DB::table('immigration_pricing_tiers')->where('immigration_category_id', $categoryId)->max('sort_order');

        foreach (self::RATES as [$extension, $length, $condition, $price]) {
            $key = $this->key($categoryId, $extension, $length, $condition);
            $values = ['price' => $price, 'is_active' => true, 'needs_review' => false, 'updated_at' => now()];

            if (DB::table('immigration_pricing_tiers')->where($key)->exists()) {
                DB::table('immigration_pricing_tiers')->where($key)->update($values);
            } else {
                DB::table('immigration_pricing_tiers')->insert($key + $values + [
                    'processing_time' => '1 day', 'sort_order' => ++$order, 'created_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        $categoryId = $this->categoryId();
        if ($categoryId === null) {
            return;
        }

        foreach (self::RATES as [$extension, $length, $condition, , $before]) {
            $held = in_array([$extension, $length, $condition], self::WERE_HELD, true);

            DB::table('immigration_pricing_tiers')->where($this->key($categoryId, $extension, $length, $condition))
                ->update(['price' => $before, 'is_active' => ! $held, 'needs_review' => $held, 'updated_at' => now()]);
        }
    }

    private function categoryId(): ?int
    {
        return DB::table('immigration_categories')->where('slug', 'visa-extension')->value('id');
    }

    /** @return array<string, mixed> */
    private function key(int $categoryId, string $extension, string $length, string $condition): array
    {
        return [
            'immigration_category_id' => $categoryId,
            'extension_label' => $extension,
            'duration_label' => $length,
            'process_type' => 'express',
            'payment_method' => 'cash',
            'condition_notes' => $condition,
        ];
    }
};
