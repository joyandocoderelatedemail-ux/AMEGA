<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The cashier's payments on a Visa Extension ledger row. An indexed column rather than a foreign key:
 * the live host's MyISAM tables refuse foreign keys.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('immigration_extension_payments', function (Blueprint $table) {
            $table->id();
            // A short index name: the default, with the table prefix, is past MySQL's 64 characters.
            $table->unsignedBigInteger('immigration_client_extension_id')->index('imm_ext_payments_extension_idx');
            $table->decimal('amount', 12, 2);
            $table->string('method', 30);
            $table->string('reference', 100)->nullable();
            $table->string('note')->nullable();
            $table->unsignedBigInteger('received_by')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('immigration_extension_payments');
    }
};
