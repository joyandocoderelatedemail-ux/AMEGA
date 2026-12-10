<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The Service Fee's breakdown on a costing line: its parts (description and amount), whose sum is the line's amount. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cost_lines', function (Blueprint $table) {
            $table->json('parts')->nullable()->after('remarks');
        });
    }

    public function down(): void
    {
        Schema::table('cost_lines', function (Blueprint $table) {
            $table->dropColumn('parts');
        });
    }
};
