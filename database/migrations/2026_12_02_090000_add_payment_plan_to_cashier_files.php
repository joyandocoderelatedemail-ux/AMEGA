<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How the cashier collects a file: in full, a downpayment, or terms (several payments a set number of days apart).
 * Ticket bookings already had the terms columns; every other file the cashier takes payment on gets the same set.
 * No foreign key on terms_set_by: some local tables are MyISAM.
 */
return new class extends Migration
{
    private const TABLES = [
        'ticket_bookings',
        'visa_applications',
        'local_tour_bookings',
        'srrv_applications',
        'srrv_renewals',
        'srrv_service_requests',
        'immigration_client_extensions',
        'immigration_petitions',
        'immigration_overstays',
        'immigration_restampings',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint) use ($table) {
                if (! Schema::hasColumn($table, 'payment_plan')) {
                    $blueprint->string('payment_plan', 20)->nullable();
                }
                if (! Schema::hasColumn($table, 'terms_payments')) {
                    $blueprint->unsignedTinyInteger('terms_payments')->nullable();
                    $blueprint->unsignedSmallInteger('terms_days')->nullable();
                    $blueprint->date('terms_start')->nullable();
                    $blueprint->unsignedBigInteger('terms_set_by')->nullable()->index();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $blueprint) use ($table) {
                $blueprint->dropColumn('payment_plan');
                if ($table !== 'ticket_bookings') {
                    $blueprint->dropIndex(['terms_set_by']);
                    $blueprint->dropColumn(['terms_payments', 'terms_days', 'terms_start', 'terms_set_by']);
                }
            });
        }
    }
};
