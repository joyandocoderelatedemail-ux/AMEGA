<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Courtesy ID renewals charge the annual fee of who they are for (a foreign national or a former Filipino), so the
 * renewal keeps it. Renewals saved before this have none and keep the fee they were saved with.
 *
 * PRA Submission gains Oath Taking as Step 4: Document Receive moves to Step 5 and Client Turnover to Step 6, with the
 * step each file reached, its remarks and the documents filed on it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('srrv_renewals', function (Blueprint $table) {
            $table->string('courtesy_type', 30)->nullable()->after('visa_class');
        });

        // The last step first, so nothing is moved twice.
        $this->moveSteps([5 => 6, 4 => 5]);
    }

    public function down(): void
    {
        // Anything kept on Oath Taking itself goes to Document Receive's old place.
        $this->moveSteps([5 => 4, 6 => 5]);

        Schema::table('srrv_renewals', function (Blueprint $table) {
            $table->dropColumn('courtesy_type');
        });
    }

    /** @param  array<int, int>  $moves  old step => new step, in the order to move them */
    private function moveSteps(array $moves): void
    {
        foreach ($moves as $from => $to) {
            DB::table('srrv_application_documents')->where('document_type', "pra_step_{$from}")->update(['document_type' => "pra_step_{$to}"]);
        }

        DB::table('srrv_applications')->whereNotNull('pra_flow')->orderBy('id')->each(function (object $file) use ($moves) {
            $flow = json_decode((string) $file->pra_flow, true);
            if (! is_array($flow)) {
                return;
            }

            $step = (int) ($flow['step'] ?? 1);
            $flow['step'] = $moves[$step] ?? $step;

            $remarks = [];
            foreach ((array) ($flow['remarks'] ?? []) as $on => $text) {
                $target = $moves[(int) $on] ?? (int) $on;
                $remarks[$target] = implode("\n", array_filter([$remarks[$target] ?? null, $text])) ?: null;
            }
            $flow['remarks'] = $remarks;

            DB::table('srrv_applications')->where('id', $file->id)->update(['pra_flow' => json_encode($flow)]);
        });
    }
};
