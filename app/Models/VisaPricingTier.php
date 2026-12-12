<?php

namespace App\Models;

use App\Support\Schengen;
use App\Support\VisaFlow;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Counter fee schedule. Editable from the admin panel so a price change needs
 * no deploy, mirroring the immigration pricing tiers.
 */
class VisaPricingTier extends Model
{
    use HasFactory;

    public const SERVICE_TYPES = ['visit_visa', 'e_visa', 'passporting', 'immigrant'];

    protected $fillable = [
        'service_type',
        'label',
        'country',
        'condition_notes',
        'amount',
        'service_fee',
        'visa_fee',
        'insurance_fee',
        'inclusions',
        'currency',
        'processing_time',
        'needs_review',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'service_fee' => 'decimal:2',
            'visa_fee' => 'decimal:2',
            'insurance_fee' => 'decimal:2',
            'needs_review' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * Rows safe to show to the public: enabled and confirmed against the source sheet.
     */
    public function scopePublished($query)
    {
        return $query->where('is_active', true)->where('needs_review', false);
    }

    /**
     * The per-country visit visa prices from the fee breakdown, in sheet order.
     */
    /**
     * The destinations offered, one rate each: the Schengen rate stands for each Schengen country with checklists,
     * named "Netherlands (Schengen)" and so on.
     *
     * @return Collection<int, self>
     */
    public static function destinationRates(): Collection
    {
        return static::countryRates()->get()->unique('country')->flatMap(fn (self $rate) => $rate->country === Schengen::REGION
            ? collect(Schengen::destinations())->map(fn (string $name) => tap($rate->replicate(), fn (self $copy) => $copy->country = $name))
            : [$rate])->values();
    }

    /** A destination's published rate: a Schengen country takes the Schengen rate. */
    public static function rateFor(?string $country): ?self
    {
        return static::countryRates()->where('country', Schengen::region($country))->first();
    }

    public function scopeCountryRates($query)
    {
        return $query->published()
            ->where('service_type', 'visit_visa')
            ->whereNotNull('country')
            ->orderBy('sort_order');
    }

    /**
     * A destination's price for one visa duration (config/visa_flows.php), the row labelled "… (30 days)": null when
     * the destination is not priced by duration or the row is not published.
     */
    public static function forDuration(?string $country, ?int $days): ?self
    {
        $label = VisaFlow::durationLabel($country, $days);

        return $label ? static::countryRates()->where('country', Schengen::region($country))->where('label', 'like', "%({$label})")->first() : null;
    }

    public function scopeForService($query, string $serviceType)
    {
        return $query->where('service_type', $serviceType);
    }

    /**
     * The published amount for a service, matched on a label fragment.
     * Returns 0.0 when nothing confirmed is on file, so a missing fee can never
     * silently become a charge.
     */
    public static function amountFor(string $serviceType, string $labelFragment): float
    {
        return (float) (static::published()
            ->where('service_type', $serviceType)
            ->where('label', 'like', "%{$labelFragment}%")
            ->orderBy('sort_order')
            ->value('amount') ?? 0);
    }
}
