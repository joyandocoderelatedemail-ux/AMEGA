<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Japan and Korea, Step 4: the date the papers are given to the liaison agency, for the acknowledgment it signs. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('visa_applications', 'liaison_planned_at')) {
            return;
        }
        Schema::table('visa_applications', function (Blueprint $table) {
            $table->date('liaison_planned_at')->nullable()->after('liaison_agency');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('visa_applications', 'liaison_planned_at')) {
            Schema::table('visa_applications', fn (Blueprint $table) => $table->dropColumn('liaison_planned_at'));
        }
    }
};
