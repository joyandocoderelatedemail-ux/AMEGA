<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether a Non-Immigrant client needs a biometrics schedule, answered per file next to the embassy appearance
 * (requires_appearance). Null on older files: they follow the appearance answer, as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visa_applications', function (Blueprint $table) {
            $table->boolean('requires_biometrics')->nullable()->after('requires_appearance');
        });
    }

    public function down(): void
    {
        Schema::table('visa_applications', function (Blueprint $table) {
            $table->dropColumn('requires_biometrics');
        });
    }
};
