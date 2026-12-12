<?php

namespace App\Support;

use App\Models\VisaPricingTier;

/**
 * The Immigrant service's prices: the service fee of each visa type and, where the office has one, of each dependent,
 * from the Fees page (Visa Assistance > Fees). The government and medical fees are the client's own, never billed here.
 */
class ImmigrantPrices
{
    /** The office's prices (Checklist and Fees sheets, November 2026), as first put on the Fees page. */
    public const ROWS = [
        ['USA', 'US Spouse Visa (CR-1 / IR-1)', 90000],
        ['USA', 'US Fiancé(e) Visa (K-1)', 90000],
        ['USA', 'US Family-Based Visa', 90000],
        ['USA', 'US Widow(er) Visa (IW-1)', 90000],
        ['USA', 'US Immigrant: each Dependent', 45000],
        ['United Kingdom', 'UK Settlement Visa (Spouse / Partner)', 60000],
        ['Australia', 'Australia Partner Visa (Subclass 820/801)', 60000],
        ['Australia', 'Australia Citizenship by Descent (Form 118)', 60000],
    ];

    /** @return list<array<string, mixed>> */
    public static function tiers(): array
    {
        return array_map(fn (array $row, int $at): array => [
            'service_type' => 'immigrant', 'country' => $row[0], 'label' => $row[1],
            'amount' => $row[2], 'service_fee' => $row[2], 'visa_fee' => null, 'currency' => 'PHP',
            'condition_notes' => 'AMEGA service fee only; government and medical fees are paid by the client.',
            'needs_review' => false, 'is_active' => true, 'sort_order' => $at + 1,
        ], self::ROWS, array_keys(self::ROWS));
    }

    /** The published service fee of a visa type, and of each dependent; null where the Fees page has none. */
    public static function for(string $type): array
    {
        $visa = config('immigrant_visas')[$type] ?? null;
        $fee = fn (?string $name): ?float => $visa === null || $name === null ? null : VisaPricingTier::published()
            ->where('service_type', 'immigrant')->where('country', $visa['country'])
            ->where('label', 'like', '%'.$name.'%')->orderBy('sort_order')->value('service_fee');

        return ['applicant' => $fee($visa['price'] ?? null), 'dependent' => $fee($visa['dependent_price'] ?? null)];
    }

    /** The whole service fee for an applicant and their dependents, or null when a price it needs is not on the list. */
    public static function total(string $type, int $dependents): ?float
    {
        ['applicant' => $applicant, 'dependent' => $dependent] = self::for($type);
        if ($applicant === null || ($dependents > 0 && $dependent === null)) {
            return null;
        }

        return round((float) $applicant + (float) $dependent * $dependents, 2);
    }
}
