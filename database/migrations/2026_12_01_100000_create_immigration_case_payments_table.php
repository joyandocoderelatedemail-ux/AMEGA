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
        // A run that failed on the index (MyISAM caps a key at 1000 bytes) left the table without it:
        // shorten payable_type and add the index instead of creating the table again.
        if (Schema::hasTable('immigration_case_payments')) {
            Schema::table('immigration_case_payments', function (Blueprint $table) {
                $table->string('payable_type', 100)->change();
            });

            if (! Schema::hasIndex('immigration_case_payments', 'imm_case_payments_payable_idx')) {
                Schema::table('immigration_case_payments', function (Blueprint $table) {
                    $table->index(['payable_type', 'payable_id'], 'imm_case_payments_payable_idx');
                });
            }

            return;
        }

        Schema::create('immigration_case_payments', function (Blueprint $table) {
            $table->id();
            // 100 characters (a model class name): at 255, the index passes MyISAM's 1000-byte key limit in utf8mb4.
            $table->string('payable_type', 100);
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
