<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The costing an admin sets when approving a file: one row per line (description, amount, remarks). The file is
 * kept by type and id so other desks can use the same table later; no foreign key, as some tables are MyISAM.
 * On visa files: when and by whom the costing last changed, the total before it, the headcount it was set for, and
 * whether the client must sign the agreement again (an amount changed after they had signed).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cost_lines', function (Blueprint $table) {
            $table->id();
            $table->string('costable_type', 100);
            $table->unsignedBigInteger('costable_id');
            // The file's own fee column this line stands for (service_fee, visa_fee, ...); null for a line the admin added.
            $table->string('fee_key', 30)->nullable();
            $table->string('description', 150);
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('remarks', 500)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['costable_type', 'costable_id']);
        });

        Schema::table('visa_applications', function (Blueprint $table) {
            $table->timestamp('costing_updated_at')->nullable();
            $table->unsignedBigInteger('costing_updated_by')->nullable();
            $table->decimal('costing_previous_total', 12, 2)->nullable();
            $table->boolean('costing_amounts_changed')->default(false);
            $table->unsignedInteger('costing_headcount')->nullable();
            $table->boolean('agreement_resign_needed')->default(false);
            $table->timestamp('agreement_reprinted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('visa_applications', function (Blueprint $table) {
            $table->dropColumn([
                'costing_updated_at', 'costing_updated_by', 'costing_previous_total', 'costing_amounts_changed',
                'costing_headcount', 'agreement_resign_needed', 'agreement_reprinted_at',
            ]);
        });

        Schema::dropIfExists('cost_lines');
    }
};
