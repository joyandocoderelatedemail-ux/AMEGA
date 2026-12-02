<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Termination, re-stamping and conversion fees are taken by the cashier, like an application's and a renewal's: each
 * payment row names the service request it is on. An indexed column, not a foreign key (some local tables are MyISAM).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('srrv_payments', 'srrv_service_request_id')) {
            return;
        }

        Schema::table('srrv_payments', function (Blueprint $table) {
            $table->unsignedBigInteger('srrv_service_request_id')->nullable()->index()->after('srrv_renewal_id');
        });
    }

    public function down(): void
    {
        Schema::table('srrv_payments', function (Blueprint $table) {
            $table->dropColumn('srrv_service_request_id');
        });
    }
};
