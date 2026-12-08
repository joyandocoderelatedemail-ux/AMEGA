<?php

namespace App\Support;

/**
 * The counter's per-country steps for the Non-Immigrant flow (config/visa_playbooks.php).
 * A country with no playbook still runs the generic stages.
 */
class VisaPlaybook
{
    /**
     * @return array{portal: ?string, fees: list<string>, tasks: array<string, array<string, string>>, notes: array<string, list<string>>}|null
     */
    public static function for(?string $country): ?array
    {
        $playbook = $country ? (config('visa_playbooks') ?? [])[Schengen::region($country)] ?? null : null;

        return is_array($playbook) ? $playbook : null;
    }

    /**
     * @return list<string>
     */
    public static function notes(?string $country, string $stage): array
    {
        return self::for($country)['notes'][$stage] ?? [];
    }

    /**
     * The notes that hold a website, to show as buttons: what it is for, its address and its host.
     *
     * @return list<array{label: string, url: string, host: string}>
     */
    public static function links(?string $country, string $stage): array
    {
        return collect(self::notes($country, $stage))
            ->filter(fn (string $note) => preg_match('#https?://#', $note) === 1)
            ->map(function (string $note): array {
                [$label, $url] = preg_split('#(?=https?://)#', $note, 2);
                $url = preg_split('/\s/', $url)[0];

                return ['label' => preg_replace('/ here$/', '', rtrim(trim($label), ':')), 'url' => $url, 'host' => (string) parse_url($url, PHP_URL_HOST)];
            })
            ->values()->all();
    }
}
