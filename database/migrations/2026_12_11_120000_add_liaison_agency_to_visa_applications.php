<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A Non-Immigrant file filed through a partner accredited agency (config/visa_liaison.php: Japan, Korea): the agency,
 * when the documents and visa fee were handed to it, the fee paid to it, its reference, and when it returned the passport.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visa_applications', function (Blueprint $table) {
            $table->string('liaison_agency', 150)->nullable();
            $table->date('liaison_handed_at')->nullable();
            $table->decimal('liaison_fee_amount', 12, 2)->nullable();
            $table->string('liaison_reference', 100)->nullable();
            $table->date('liaison_returned_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('visa_applications', function (Blueprint $table) {
            $table->dropColumn(['liaison_agency', 'liaison_handed_at', 'liaison_fee_amount', 'liaison_reference', 'liaison_returned_at']);
        });
    }
};
