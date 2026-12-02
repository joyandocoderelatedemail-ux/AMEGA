<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A destination's own visa flow (config/visa_flows.php, the UAE first): the visa duration chosen, where the documents
 * stand at Document Collection, and the visa fee AMEGA pays out after its own admin approval. User ids are indexed
 * columns, not foreign keys (some local tables are MyISAM).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('visa_applications', 'documents_status')) {
            return;
        }

        Schema::table('visa_applications', function (Blueprint $table) {
            $table->unsignedSmallInteger('visa_duration_days')->nullable();
            $table->string('documents_status', 20)->nullable();
            $table->string('visa_payout_status', 20)->nullable()->index();
            $table->decimal('visa_payout_amount', 12, 2)->nullable();
            $table->unsignedBigInteger('visa_payout_requested_by')->nullable()->index();
            $table->timestamp('visa_payout_requested_at')->nullable();
            $table->unsignedBigInteger('visa_payout_reviewed_by')->nullable()->index();
            $table->timestamp('visa_payout_reviewed_at')->nullable();
            $table->string('visa_payout_note', 500)->nullable();
            $table->date('visa_paid_out_at')->nullable();
            $table->string('visa_payout_reference', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('visa_applications', function (Blueprint $table) {
            $table->dropColumn([
                'visa_duration_days', 'documents_status', 'visa_payout_status', 'visa_payout_amount', 'visa_payout_requested_by',
                'visa_payout_requested_at', 'visa_payout_reviewed_by', 'visa_payout_reviewed_at', 'visa_payout_note',
                'visa_paid_out_at', 'visa_payout_reference',
            ]);
        });
    }
};
