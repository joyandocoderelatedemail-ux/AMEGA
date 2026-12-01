<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One payment on an immigration case (petition, overstay or re-stamping), recorded by the cashier (or an admin).
 */
class ImmigrationCasePayment extends Model
{
    /** How the client paid: the same choices as the ticket payments. */
    public const METHODS = TicketPayment::METHODS;

    protected $fillable = ['payable_type', 'payable_id', 'amount', 'method', 'reference', 'note', 'received_by', 'received_at'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'received_at' => 'datetime',
        ];
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function methodLabel(): string
    {
        return self::METHODS[$this->method] ?? ucfirst((string) $this->method);
    }
}
