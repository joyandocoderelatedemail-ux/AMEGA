<?php

namespace App\Support;

use App\Models\CostLine;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * The costing an admin sets on a file when approving it: lines of description, amount and remarks, whose sum is the
 * file's total. Written for any desk; the file passes its own fee columns (column => label), which start the list and
 * stay in step with their lines. Visa Assistance is the first desk to use it.
 */
class Costing
{
    public const MAX_LINES = 30;

    /** The most parts the main fee (the Service Fee) can be broken down into. */
    public const MAX_PARTS = 20;

    /**
     * Validation for the costing lines sent with an approval.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'costing' => ['nullable', 'array', 'max:'.self::MAX_LINES],
            'costing.*.id' => ['nullable', 'integer'],
            'costing.*.fee_key' => ['nullable', 'string', 'max:30'],
            'costing.*.description' => ['required', 'string', 'max:150'],
            'costing.*.amount' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'costing.*.remarks' => ['nullable', 'string', 'max:500'],
            // The Service Fee's breakdown: its parts add up to it.
            'costing.*.parts' => ['nullable', 'array', 'max:'.self::MAX_PARTS],
            'costing.*.parts.*.description' => ['required', 'string', 'max:150'],
            'costing.*.parts.*.amount' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'costing.*.description.required' => 'Every costing line needs a description.',
            'costing.*.amount.required' => 'Every costing line needs an amount (0 is allowed).',
            'costing.*.amount.min' => 'A costing amount cannot be negative.',
            'costing.max' => 'A file can have up to '.self::MAX_LINES.' costing lines.',
            'costing.*.parts.*.description.required' => 'Every part of the Service Fee breakdown needs a description.',
            'costing.*.parts.*.amount.required' => 'Every part of the Service Fee breakdown needs an amount (0 is allowed).',
            'costing.*.parts.*.amount.min' => 'A breakdown amount cannot be negative.',
            'costing.*.parts.max' => 'The Service Fee can be broken down into up to '.self::MAX_PARTS.' parts.',
        ];
    }

    /**
     * The lines as they stand: the saved ones, or (none saved yet) the file's own fees. The first fee column is always
     * listed (with the second, the two main fees); the others only when they hold an amount.
     *
     * @param  array<string, string>  $feeColumns  column => label
     * @return list<array{id: ?int, fee_key: ?string, description: string, amount: float, remarks: string, parts: list<array{description: string, amount: float}>}>
     */
    public static function rows(Model $file, array $feeColumns): array
    {
        $saved = $file->costLines;
        if ($saved->isNotEmpty()) {
            return $saved->map(fn (CostLine $line): array => [
                'id' => $line->id,
                'fee_key' => $line->fee_key,
                'description' => $line->description,
                'amount' => (float) $line->amount,
                'remarks' => (string) $line->remarks,
                'parts' => self::cleanParts($line->parts ?? []),
            ])->values()->all();
        }

        $rows = [];
        $main = array_slice(array_keys($feeColumns), 0, 2);
        foreach ($feeColumns as $column => $label) {
            $amount = (float) $file->getAttribute($column);
            if ($amount > 0 || in_array($column, $main, true)) {
                $rows[] = ['id' => null, 'fee_key' => $column, 'description' => $label, 'amount' => $amount, 'remarks' => '', 'parts' => []];
            }
        }

        return $rows;
    }

    /**
     * Save the lines an admin sent and set the file's fee columns and total from them. Nothing is written when the
     * lines are the same as before.
     *
     * @param  array<string, string>  $feeColumns  column => label
     * @param  array<int, array<string, mixed>>  $submitted  validated by rules()
     * @param  float  $minimum  the lowest total allowed (what the client has paid)
     * @return array{changed: bool, amounts_changed: bool, old_total: float, new_total: float, log: list<string>}
     *
     * @throws ValidationException
     */
    public static function apply(Model $file, array $feeColumns, array $submitted, User $by, float $minimum = 0): array
    {
        $before = self::rows($file, $feeColumns);
        $savedIds = $file->costLines->pluck('id')->all();

        // Each fee column is one line at most: a second line naming the same column counts as an added cost.
        $seenKeys = [];
        $after = [];
        foreach (array_values($submitted) as $row) {
            $key = in_array($row['fee_key'] ?? null, array_keys($feeColumns), true) && ! in_array($row['fee_key'], $seenKeys, true) ? $row['fee_key'] : null;
            if ($key !== null) {
                $seenKeys[] = $key;
            }
            $id = in_array((int) ($row['id'] ?? 0), $savedIds, true) ? (int) $row['id'] : null;
            // Only the main fee (the Service Fee) is broken down; its parts set its amount.
            $parts = $key !== null && $key === array_key_first($feeColumns) ? self::cleanParts($row['parts'] ?? []) : [];
            $after[] = [
                'id' => $id,
                'fee_key' => $key,
                'description' => trim((string) $row['description']),
                'amount' => $parts !== [] ? round(array_sum(array_column($parts, 'amount')), 2) : round((float) $row['amount'], 2),
                'remarks' => trim((string) ($row['remarks'] ?? '')),
                'parts' => $parts,
            ];
        }

        // A fee column left off the list is kept at 0, so the file's own fees still add up to the total.
        foreach (array_slice(array_keys($feeColumns), 0, 2) as $column) {
            if (! in_array($column, $seenKeys, true)) {
                $after[] = ['id' => null, 'fee_key' => $column, 'description' => $feeColumns[$column], 'amount' => 0.0, 'remarks' => '', 'parts' => []];
                $seenKeys[] = $column;
            }
        }

        $oldTotal = round(array_sum(array_column($before, 'amount')), 2);
        $newTotal = round(array_sum(array_column($after, 'amount')), 2);

        if ($newTotal + 0.005 < $minimum) {
            throw ValidationException::withMessages(['costing' => 'The new total ('.number_format($newTotal, 2).') is less than what the client has already paid ('.number_format($minimum, 2).').']);
        }

        $amountsChanged = self::amounts($before) != self::amounts($after);
        $strip = fn (array $rows): array => array_map(fn (array $row): array => [$row['fee_key'], $row['description'], $row['amount'], $row['remarks'], $row['parts']], $rows);
        $changed = $strip($before) !== $strip($after);

        if (! $changed) {
            return ['changed' => false, 'amounts_changed' => false, 'old_total' => $oldTotal, 'new_total' => $newTotal, 'log' => []];
        }

        $file->costLines()->delete();
        foreach ($after as $position => $row) {
            $file->costLines()->create([
                'fee_key' => $row['fee_key'],
                'description' => $row['description'],
                'amount' => $row['amount'],
                'remarks' => $row['remarks'] !== '' ? $row['remarks'] : null,
                'parts' => $row['parts'] !== [] ? $row['parts'] : null,
                'position' => $position,
                'created_by' => $by->id,
            ]);
        }
        $file->unsetRelation('costLines');

        $columns = array_fill_keys(array_keys($feeColumns), 0.0);
        foreach ($after as $row) {
            if ($row['fee_key'] !== null) {
                $columns[$row['fee_key']] = $row['amount'];
            }
        }
        $file->forceFill($columns + ['total_amount' => $newTotal])->save();

        return [
            'changed' => true,
            'amounts_changed' => $amountsChanged,
            'old_total' => $oldTotal,
            'new_total' => $newTotal,
            'log' => self::describe($before, $after),
        ];
    }

    /**
     * After staff change a fee column on a file that has costing lines: its line follows the column (a line is added
     * for a fee that now holds an amount), and the total is the sum of the lines again. Lines the admin added stay.
     *
     * @param  array<string, string>  $feeColumns  column => label
     */
    public static function sync(Model $file, array $feeColumns, ?int $by = null): void
    {
        $lines = $file->costLines()->get();
        if ($lines->isEmpty()) {
            return;
        }

        foreach ($feeColumns as $column => $label) {
            $amount = round((float) $file->getAttribute($column), 2);
            $line = $lines->firstWhere('fee_key', $column);
            if ($line !== null && abs((float) $line->amount - $amount) > 0.004) {
                // A breakdown no longer adds up to the new fee, so it is dropped.
                $line->update(['amount' => $amount, 'parts' => null]);
            } elseif ($line === null && $amount > 0) {
                $lines->push($file->costLines()->create([
                    'fee_key' => $column, 'description' => $label, 'amount' => $amount,
                    'position' => (int) $lines->max('position') + 1, 'created_by' => $by,
                ]));
            }
        }

        $file->unsetRelation('costLines');
        $file->forceFill(['total_amount' => round((float) $lines->sum(fn (CostLine $line) => (float) $line->amount), 2)])->save();
    }

    /**
     * Each line's amount, by the line it is (its saved id, else the fee column it stands for, else its place).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, float>
     */
    private static function amounts(array $rows): array
    {
        $amounts = [];
        foreach ($rows as $index => $row) {
            $amount = round((float) $row['amount'], 2);
            if ($amount == 0.0) {
                continue; // a ₱0 line adds or takes away nothing the client pays
            }
            // A breakdown's part amounts print on the agreement too, so moving money between parts counts.
            $parts = array_map(fn (array $part): string => number_format((float) $part['amount'], 2, '.', ''), $row['parts'] ?? []);
            $amounts[$row['id'] ? 'id:'.$row['id'] : ($row['fee_key'] ? 'fee:'.$row['fee_key'] : 'new:'.$index)] = number_format($amount, 2, '.', '').($parts ? '|'.implode(',', $parts) : '');
        }
        ksort($amounts);

        return $amounts;
    }

    /**
     * What changed, line by line, for the activity log: name, old amount, new amount.
     *
     * @param  list<array<string, mixed>>  $before
     * @param  list<array<string, mixed>>  $after
     * @return list<string>
     */
    private static function describe(array $before, array $after): array
    {
        $ident = fn (array $row, int $index): string => $row['id'] ? 'id:'.$row['id'] : ($row['fee_key'] ? 'fee:'.$row['fee_key'] : 'new:'.$index);
        $old = [];
        foreach ($before as $index => $row) {
            $old[$ident($row, $index)] = $row;
        }

        $money = fn (float $amount): string => number_format($amount, 2);
        $log = [];
        foreach ($after as $index => $row) {
            $key = $ident($row, $index);
            $was = $old[$key] ?? null;
            unset($old[$key]);
            if ($was === null) {
                $log[] = "added {$row['description']} {$money($row['amount'])}";
            } elseif ($was['amount'] != $row['amount'] || $was['description'] !== $row['description'] || $was['remarks'] !== $row['remarks'] || ($was['parts'] ?? []) != $row['parts']) {
                $log[] = "{$was['description']} {$money($was['amount'])} → ".($was['description'] !== $row['description'] ? "{$row['description']} " : '').$money($row['amount'])
                    .($was['remarks'] !== $row['remarks'] ? ' (remarks changed)' : '')
                    .(($was['parts'] ?? []) != $row['parts'] ? ($row['parts'] ? ' (breakdown: '.implode(', ', array_map(fn (array $part): string => $part['description'].' '.$money($part['amount']), $row['parts'])).')' : ' (breakdown removed)') : '');
            }
        }
        foreach ($old as $row) {
            $log[] = "removed {$row['description']} {$money($row['amount'])}";
        }

        return $log;
    }

    /**
     * A breakdown as kept: each part's description trimmed and amount rounded, empty parts left out.
     *
     * @param  array<int, mixed>  $parts
     * @return list<array{description: string, amount: float}>
     */
    private static function cleanParts(array $parts): array
    {
        return array_values(array_filter(array_map(fn ($part): array => [
            'description' => trim((string) ($part['description'] ?? '')),
            'amount' => round((float) ($part['amount'] ?? 0), 2),
        ], array_filter($parts, 'is_array')), fn (array $part): bool => $part['description'] !== ''));
    }
}
