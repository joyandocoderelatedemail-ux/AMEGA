<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'immigration_client_extensions';

    /**
     * Each Visa Extension row gets the status the other Immigration files have (On-going Preparation through
     * Approved, Released, Denied and so on), with the same dates, Approved lock and edit requests.
     * Nullable columns only and no foreign key, as the live host's tables are MyISAM.
     */
    public function up(): void
    {
        Schema::table(self::TABLE, function (Blueprint $table) {
            if (! Schema::hasColumn(self::TABLE, 'workflow_status')) {
                $table->string('workflow_status', 30)->nullable()->index();
            }
            if (! Schema::hasColumn(self::TABLE, 'workflow_status_at')) {
                $table->timestamp('workflow_status_at')->nullable();
            }
            if (! Schema::hasColumn(self::TABLE, 'filed_on')) {
                $table->date('filed_on')->nullable();
            }
            if (! Schema::hasColumn(self::TABLE, 'released_on')) {
                $table->date('released_on')->nullable();
            }
            if (! Schema::hasColumn(self::TABLE, 'status_unlocked_at')) {
                $table->timestamp('status_unlocked_at')->nullable();
            }
            if (! Schema::hasColumn(self::TABLE, 'edit_request_type')) {
                $table->string('edit_request_type', 20)->nullable();
            }
            if (! Schema::hasColumn(self::TABLE, 'edit_requested_at')) {
                $table->timestamp('edit_requested_at')->nullable();
            }
            if (! Schema::hasColumn(self::TABLE, 'edit_requested_by')) {
                $table->unsignedBigInteger('edit_requested_by')->nullable();
            }
            if (! Schema::hasColumn(self::TABLE, 'edit_request_note')) {
                $table->text('edit_request_note')->nullable();
            }
            if (! Schema::hasColumn(self::TABLE, 'edit_request_reply')) {
                $table->text('edit_request_reply')->nullable();
            }
            if (! Schema::hasColumn(self::TABLE, 'edit_request_replied_at')) {
                $table->timestamp('edit_request_replied_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn(self::TABLE, 'workflow_status')) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropIndex(['workflow_status']));
        }

        $present = array_values(array_filter([
            'workflow_status', 'workflow_status_at', 'filed_on', 'released_on', 'status_unlocked_at', 'edit_request_type',
            'edit_requested_at', 'edit_requested_by', 'edit_request_note', 'edit_request_reply', 'edit_request_replied_at',
        ], fn (string $column) => Schema::hasColumn(self::TABLE, $column)));

        if ($present !== []) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropColumn($present));
        }
    }
};
