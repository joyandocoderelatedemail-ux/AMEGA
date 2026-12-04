<?php

namespace App\Support;

/**
 * Each Schengen country is its own Non-Immigrant destination, named "Netherlands (Schengen)", with its own checklists
 * (config/visa_checklists.php). They all share the one Schengen flow, tick-lists, draft form and price, which stay
 * keyed on the region, "Schengen (Europe)".
 */
class Schengen
{
    public const REGION = 'Schengen (Europe)';

    private const SUFFIX = ' (Schengen)';

    /** The destination name of a Schengen country: "Netherlands (Schengen)". */
    public static function destination(string $country): string
    {
        return $country.self::SUFFIX;
    }

    /** Whether a destination is a Schengen country (or the region itself, on files opened before). */
    public static function covers(?string $destination): bool
    {
        return $destination === self::REGION || str_ends_with((string) $destination, self::SUFFIX);
    }

    /** The country alone: "Netherlands" for "Netherlands (Schengen)". */
    public static function country(?string $destination): ?string
    {
        return str_ends_with((string) $destination, self::SUFFIX) ? substr((string) $destination, 0, -strlen(self::SUFFIX)) : $destination;
    }

    /** The name the shared flow, tick-lists, draft form and price are kept under: the region for a Schengen country. */
    public static function region(?string $destination): ?string
    {
        return self::covers($destination) ? self::REGION : $destination;
    }

    /**
     * The Schengen countries offered: those with checklists, in the order they were added.
     *
     * @return list<string>
     */
    public static function destinations(): array
    {
        return array_values(array_filter(array_keys(config('visa_checklists') ?? []), fn (string $name): bool => str_ends_with($name, self::SUFFIX)));
    }
}
