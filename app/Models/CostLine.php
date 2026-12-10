<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One line of a file's costing, set by an admin when approving it: a description, an amount and optional remarks.
 * A line with a fee_key stands for one of the file's own fee columns (service_fee, visa_fee, ...) and is kept in
 * step with it; a line without one is a cost the admin added. The Service Fee line can hold a breakdown (parts:
 * description and amount), whose sum is its amount.
 */
class CostLine extends Model
{
    protected $fillable = ['fee_key', 'description', 'amount', 'remarks', 'parts', 'position', 'created_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'position' => 'integer', 'parts' => 'array'];
    }

    public function costable(): MorphTo
    {
        return $this->morphTo();
    }
}
