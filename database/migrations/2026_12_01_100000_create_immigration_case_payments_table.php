<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The cashier's payments on an immigration case (13A, dual citizenship, downgrading, ECC, re-stamping,
 * overstay): the case is the payable. No foreign key, as the live host's MyISAM tables refuse them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('immigration_case_payments', function (Blueprint $table) {
            $table->id();
            $table->string('payable_type');
            $table->unsignedBigInteger('payable_id');
            $table->decimal('amount', 12, 2);
            $table->string('method', 30);
            $table->string('reference', 100)->nullable();
            $table->string('note')->nullable();
            $table->unsignedBigInteger('received_by')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();

            // A short index name: the default, with the table prefix, is too long for MySQL.
            $table->index(['payable_type', 'payable_id'], 'imm_case_payments_payable_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('immigration_case_payments');
    }
};
