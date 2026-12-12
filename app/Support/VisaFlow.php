<?php

namespace App\Support;

/**
 * A destination's own Non-Immigrant flow (config/visa_flows.php): its stages, step titles and rules. Destinations
 * without one follow the standard flow.
 */
class VisaFlow
{
    /** @return array<string, mixed>|null */
    public static function for(?string $country): ?array
    {
        return $country ? (config('visa_flows') ?? [])[Schengen::region($country)] ?? null : null;
    }

    /** One setting of the destination's flow, or $default when it has none. */
    public static function get(?string $country, string $key, mixed $default = null): mixed
    {
        return self::for($country)[$key] ?? $default;
    }

    /** The entries the destination's visa is applied for with (key => label, e.g. China's single / double / multiple), empty when none. */
    public static function entries(?string $country): array
    {
        return self::get($country, 'entries', []);
    }

    /** The visa durations the destination offers (days => label), empty when none. */
    public static function durations(?string $country): array
    {
        return self::get($country, 'durations', []);
    }

    /** The pricing-tier label of a duration ("30 days"), or null. */
    public static function durationLabel(?string $country, ?int $days): ?string
    {
        return $days ? (self::durations($country)[$days] ?? null) : null;
    }
}
