<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Whether a Non-Immigrant visa is applied for new or renewed: asked at Step 1, shown on the file. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('visa_applications', 'application_kind')) {
            return;
        }
        Schema::table('visa_applications', function (Blueprint $table) {
            $table->string('application_kind', 10)->nullable()->after('entry_type');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('visa_applications', 'application_kind')) {
            Schema::table('visa_applications', fn (Blueprint $table) => $table->dropColumn('application_kind'));
        }
    }
};
