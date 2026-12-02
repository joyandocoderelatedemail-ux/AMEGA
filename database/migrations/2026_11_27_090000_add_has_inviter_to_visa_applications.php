<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Whether the client has an inviter, asked at Step 0 for a destination whose flow asks (the UAE). Null: not asked. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visa_applications', function (Blueprint $table) {
            $table->boolean('has_inviter')->nullable()->after('visa_duration_days');
        });
    }

    public function down(): void
    {
        Schema::table('visa_applications', function (Blueprint $table) {
            $table->dropColumn('has_inviter');
        });
    }
};
