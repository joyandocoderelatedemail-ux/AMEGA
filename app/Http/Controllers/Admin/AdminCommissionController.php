<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AgentCommission;
use App\Models\User;
use App\Support\Commissions;
use App\Support\CommissionTransactions;
use App\Support\DateRange;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

/**
 * Agents' commissions: an admin adds them to approved transactions (transactions, store), and the report adds them up
 * per agent, per month and file by file (index). Approving is separate, so a specific approver can do it.
 * Admin only (the route sits behind admin.only): nobody else sees what an agent earns.
 */
class AdminCommissionController extends Controller
{
    /** The desks a commission can come from, as the page names them. */
    public const DESKS = CommissionTransactions::DESKS;

    /** What the transactions page shows: what still needs a commission, first. */
    private const STATUSES = ['without' => 'No commission yet', 'with' => 'With a commission', 'all' => 'All transactions'];

    /** The approved transactions of every desk, filtered by service, agent, client and approval date, to add a commission to. */
    public function transactions(Request $request): View
    {
        $status = array_key_exists((string) $request->input('status'), self::STATUSES) ? (string) $request->input('status') : 'without';
        $desk = array_key_exists((string) $request->input('desk'), self::DESKS) ? (string) $request->input('desk') : '';
        $search = mb_strtolower(trim((string) $request->input('search')));
        $range = DateRange::fromRequest($request);

        $amounts = AgentCommission::query()->get(['desk', 'kind', 'file_id', 'amount'])
            ->mapWithKeys(fn (AgentCommission $c): array => ["{$c->desk}:{$c->kind}:{$c->file_id}" => (float) $c->amount]);
        $all = CommissionTransactions::rows()
            ->map(fn (array $row): array => $row + ['commission' => $amounts["{$row['desk']}:{$row['kind']}:{$row['id']}"] ?? null]);

        $rows = $all
            ->filter(fn (array $row): bool => match ($status) {
                // A cancelled transaction earns nothing, so it is not waiting for a commission.
                'without' => $row['commission'] === null && ! $row['cancelled'],
                'with' => $row['commission'] !== null,
                default => true,
            })
            ->when($request->filled('agent'), fn ($rows) => $rows->where('agent_id', $request->integer('agent')))
            ->when($search !== '', fn ($rows) => $rows->filter(fn (array $row): bool => str_contains(mb_strtolower($row['reference'].' '.$row['client']), $search)))
            ->filter(fn (array $row): bool => $range->contains($row['approved_at']));

        $listed = $rows->when($desk !== '', fn ($rows) => $rows->where('desk', $desk))
            ->sortByDesc(fn (array $row): int => $row['approved_at']?->timestamp ?? 0)->values();
        $page = LengthAwarePaginator::resolveCurrentPage();

        return view('admin.commissions.transactions', [
            'transactions' => new LengthAwarePaginator($listed->forPage($page, 25), $listed->count(), 25, $page, ['path' => $request->url(), 'query' => $request->query()]),
            'desk' => $desk,
            'desks' => self::DESKS,
            'deskCounts' => $rows->countBy('desk'),
            'status' => $status,
            'statuses' => self::STATUSES,
            'agents' => CommissionTransactions::agentNames($all),
        ]);
    }

    /** Add the commission of one approved transaction, or change it. */
    public function store(Request $request, string $desk, string $kind, int $id): RedirectResponse
    {
        $transaction = CommissionTransactions::find($desk, $kind, $id) ?? abort(404);

        $validated = $request->validate(['commission' => ['required', 'numeric', 'min:0', 'max:99999999.99']], [
            'commission.required' => 'Enter the commission.',
            'commission.numeric' => 'Enter the commission as an amount.',
            'commission.min' => 'The commission cannot be negative.',
            'commission.max' => 'That commission is too large.',
        ]);

        $commission = Commissions::set($request->user(), $transaction, (float) $validated['commission']);

        return back()->with('success', '₱'.number_format((float) $commission->amount, 2).' commission saved for '.($commission->agent?->name ?? 'the agent')." on {$transaction['reference']}.");
    }

    public function index(Request $request): View
    {
        $range = DateRange::fromRequest($request);

        $query = AgentCommission::query()
            ->when($request->filled('agent'), fn ($q) => $request->input('agent') === 'none'
                ? $q->whereNull('agent_id')
                : $q->where('agent_id', $request->integer('agent')))
            ->when(array_key_exists((string) $request->input('desk'), self::DESKS), fn ($q) => $q->where('desk', $request->input('desk')))
            ->when($request->filled('search'), function ($q) use ($request) {
                $like = '%'.addcslashes(trim((string) $request->input('search')), '%_\\').'%';
                $q->where(fn ($inner) => $inner->where('reference', 'like', $like)->orWhere('client_name', 'like', $like));
            });

        $range->apply($query);

        // Light rows for the totals; the list below is paged.
        $rows = (clone $query)->get(['id', 'agent_id', 'amount', 'created_at']);
        $agentNames = User::whereIn('id', $rows->pluck('agent_id')->filter()->unique())->pluck('name', 'id');

        $perAgent = $rows->groupBy(fn (AgentCommission $c) => $c->agent_id ?? 0)
            ->map(fn ($group, $agentId) => [
                'agent_id' => (int) $agentId,
                'name' => $agentId ? ($agentNames[$agentId] ?? 'Removed staff') : 'No agent recorded',
                'files' => $group->count(),
                'total' => round($group->sum(fn (AgentCommission $c) => (float) $c->amount), 2),
            ])
            ->sortByDesc('total')
            ->values();

        $perMonth = $rows->groupBy(fn (AgentCommission $c) => $c->created_at->format('Y-m'))
            ->map(fn ($group, $month) => [
                'month' => $month,
                'label' => Carbon::createFromFormat('Y-m-d', $month.'-01')->format('F Y'),
                'files' => $group->count(),
                'total' => round($group->sum(fn (AgentCommission $c) => (float) $c->amount), 2),
            ])
            ->sortByDesc('month')
            ->values();

        $commissions = $query->with(['agent:id,name', 'setBy:id,name'])->latest('id')->paginate(25)->withQueryString();

        return view('admin.commissions.index', [
            'commissions' => $commissions,
            'perAgent' => $perAgent,
            'perMonth' => $perMonth,
            'grandTotal' => round($rows->sum(fn (AgentCommission $c) => (float) $c->amount), 2),
            'fileCount' => $rows->count(),
            // Everyone who has earned a commission, for the agent filter (not narrowed by the other filters).
            'agents' => User::whereIn('id', AgentCommission::query()->whereNotNull('agent_id')->distinct()->pluck('agent_id'))->orderBy('name')->get(['id', 'name']),
            'desks' => self::DESKS,
        ]);
    }
}
