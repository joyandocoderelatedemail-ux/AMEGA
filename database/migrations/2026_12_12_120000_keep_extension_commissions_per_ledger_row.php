<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A Visa Extension commission was kept on the client's folder, one per client, so a client's next extension replaced
 * the earlier one. It is now kept on the ledger row it was earned on: each saved one moves to the approved row whose
 * approval is nearest to when the commission was set. One with no approved row left stays as it is, in the report.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('agent_commissions')->where('desk', 'immigration')->where('kind', 'extensions')->get() as $commission) {
            $set = Carbon::parse($commission->updated_at ?? $commission->created_at);
            $row = DB::table('immigration_client_extensions')->where('immigration_client_id', $commission->file_id)
                ->where('approval_status', 'approved')->whereNotNull('reviewed_at')->orderBy('sequence')->get(['id', 'reviewed_at'])
                ->sortBy(fn ($row): int => (int) abs(Carbon::parse($row->reviewed_at)->getTimestamp() - $set->getTimestamp()))->first();

            if ($row !== null) {
                DB::table('agent_commissions')->where('id', $commission->id)->update(['kind' => 'extension', 'file_id' => $row->id]);
            }
        }
    }

    public function down(): void
    {
        foreach (DB::table('agent_commissions')->where('desk', 'immigration')->where('kind', 'extension')->orderByDesc('updated_at')->get() as $commission) {
            $client = DB::table('immigration_client_extensions')->where('id', $commission->file_id)->value('immigration_client_id');
            // A folder holds only one: the latest goes back to it, the others stay on their rows.
            $taken = DB::table('agent_commissions')->where('desk', 'immigration')->where('kind', 'extensions')->where('file_id', $client)->exists();
            if ($client !== null && ! $taken) {
                DB::table('agent_commissions')->where('id', $commission->id)->update(['kind' => 'extensions', 'file_id' => $client]);
            }
        }
    }
};
