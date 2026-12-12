<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Who pays the visa fee on a Japan, Korea, China or UAE file: AMEGA, a third party or the client (asked at Step 1). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('visa_applications', 'visa_payer')) {
            return;
        }
        Schema::table('visa_applications', function (Blueprint $table) {
            $table->string('visa_payer', 20)->nullable()->after('application_kind');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('visa_applications', 'visa_payer')) {
            Schema::table('visa_applications', fn (Blueprint $table) => $table->dropColumn('visa_payer'));
        }
    }
};
