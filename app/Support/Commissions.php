<?php

namespace App\Support;

use App\Models\AgentCommission;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Collection;

/**
 * The agent's commission on an approved transaction, typed in as an amount by an admin on the Agent Commissions page.
 *
 * Only an admin sees or sets it. Approving is a separate job, often a specific approver's and not an admin's, so no
 * approval form asks for it. It is recorded against the agent who sent the file (Approvals::makerOf), so it follows
 * the person who did the work.
 */
class Commissions
{
    /** @var array<string, Collection<string, AgentCommission>> */
    private static array $loaded = [];

    /** Who sees and sets commissions: admins only. */
    public static function visibleTo(?User $user): bool
    {
        return (bool) $user?->isAdmin();
    }

    /**
     * Keep the commission an admin typed for a transaction, in place of an earlier amount; 0 means none is paid on it.
     *
     * @param  array<string, mixed>  $transaction  a row of CommissionTransactions
     */
    public static function set(User $admin, array $transaction, float $amount): AgentCommission
    {
        $amount = round($amount, 2);
        $key = ['desk' => $transaction['desk'], 'kind' => $transaction['kind'], 'file_id' => $transaction['id']];
        $before = AgentCommission::where($key)->value('amount');

        $commission = AgentCommission::updateOrCreate($key, [
            'agent_id' => $transaction['agent_id'], 'amount' => $amount, 'reference' => $transaction['reference'],
            'client_name' => $transaction['client'], 'set_by' => $admin->id,
        ]);

        unset(self::$loaded[$transaction['desk']]);

        $agent = $transaction['agent_id'] ? User::find($transaction['agent_id'])?->name : null;
        ActivityLogger::log('Commissions', 'SET', ($before === null ? 'Set a' : 'Changed the ₱'.number_format((float) $before, 2).' commission to a').' ₱'.number_format($amount, 2)
            .' commission for '.($agent ?? 'the agent').' on '.$transaction['reference'], ['commission_id' => $commission->id]);

        return $commission;
    }

    /** The commission recorded on a file, or null; one query per desk per request. */
    public static function amount(string $desk, string $kind, int|string $fileId): ?float
    {
        self::$loaded[$desk] ??= AgentCommission::where('desk', $desk)->get()->keyBy(fn (AgentCommission $c): string => $c->kind.':'.$c->file_id);

        $row = self::$loaded[$desk]->get($kind.':'.$fileId);

        return $row ? (float) $row->amount : null;
    }

    /**
     * The commissions recorded on several files of one kind, added up; null when none has one.
     *
     * @param  iterable<int>  $fileIds
     */
    public static function total(string $desk, string $kind, iterable $fileIds): ?float
    {
        $amounts = collect($fileIds)->map(fn ($id) => self::amount($desk, $kind, $id))->reject(fn ($amount) => $amount === null);

        return $amounts->isEmpty() ? null : round($amounts->sum(), 2);
    }
}
