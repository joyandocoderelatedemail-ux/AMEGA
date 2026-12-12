<?php

namespace App\Support;

use App\Models\ImmigrationClientExtension;
use App\Models\ImmigrationOverstay;
use App\Models\ImmigrationPetition;
use App\Models\ImmigrationRestamping;
use App\Models\LocalTourBooking;
use App\Models\SrrvApplication;
use App\Models\SrrvRenewal;
use App\Models\SrrvServiceRequest;
use App\Models\TicketBooking;
use App\Models\User;
use App\Models\VisaApplication;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Every approved transaction an agent can earn a commission on, whichever desk it came from, as one list for the
 * admin's Agent Commissions page. Whoever approved it, the admin adds the commission here afterwards.
 *
 * @phpstan-type TransactionRow array{desk: string, kind: string, id: int, reference: string, service: string, client: ?string,
 *     agent_id: ?int, approver: ?string, approved_at: ?Carbon, total: ?string, url: ?string, cancelled: bool}
 */
class CommissionTransactions
{
    /** The desks a commission can come from, as the page names them. */
    public const DESKS = [
        'ticketing' => 'Ticketing',
        'visa_assistance' => 'Visa Assistance',
        'srrv' => 'PRA-SRRV',
        'immigration' => 'Immigration',
        'local_tours' => 'Local Tours',
    ];

    /** @var array<string, list<class-string<Model>>> */
    private const MODELS = [
        'ticketing' => [TicketBooking::class],
        'visa_assistance' => [VisaApplication::class],
        'srrv' => [SrrvApplication::class, SrrvRenewal::class, SrrvServiceRequest::class],
        'immigration' => [ImmigrationPetition::class, ImmigrationOverstay::class, ImmigrationRestamping::class, ImmigrationClientExtension::class],
        'local_tours' => [LocalTourBooking::class],
    ];

    /**
     * The approved transactions of one desk, or of all of them.
     *
     * @return Collection<int, TransactionRow>
     */
    public static function rows(?string $desk = null): Collection
    {
        return collect($desk === null ? self::MODELS : [$desk => self::MODELS[$desk]])
            ->flatMap(fn (array $models, string $desk) => collect($models)->flatMap(
                fn (string $model) => $model::with(['reviewedBy:id,name', ...($desk === 'immigration' ? ['client'] : [])])
                    ->where('approval_status', 'approved')->get()
                    ->map(fn (Model $file): array => self::row($desk, $file))
            ))->values();
    }

    /**
     * One approved transaction, or null when there is none by that desk, kind and id.
     *
     * @return TransactionRow|null
     */
    public static function find(string $desk, string $kind, int $id): ?array
    {
        foreach (self::MODELS[$desk] ?? [] as $model) {
            $file = $model::where('approval_status', 'approved')->find($id);
            if ($file !== null && self::kindOf($file) === $kind) {
                return self::row($desk, $file);
            }
        }

        return null;
    }

    private static function kindOf(Model $file): string
    {
        return match (true) {
            $file instanceof TicketBooking => 'ticket',
            $file instanceof VisaApplication => 'file',
            $file instanceof SrrvApplication => 'application',
            $file instanceof SrrvRenewal => 'renewal',
            $file instanceof SrrvServiceRequest => 'request',
            $file instanceof LocalTourBooking => 'booking',
            // Each ledger row is its own transaction: a client extends again and again.
            $file instanceof ImmigrationClientExtension => ImmigrationCases::EXTENSION,
            default => ImmigrationCases::kindOf($file),
        };
    }

    /** @return TransactionRow */
    private static function row(string $desk, Model $file): array
    {
        $kind = self::kindOf($file);
        $money = fn (mixed $amount, string $currency = 'PHP'): ?string => (float) $amount > 0 ? ($currency === 'PHP' ? '₱' : $currency.' ').number_format((float) $amount, 2) : null;

        $details = match (true) {
            $file instanceof TicketBooking => [
                'reference' => $file->booking_reference,
                'service' => collect(['Ticketing', $file->destination])->filter()->implode(' · '),
                'client' => $file->contact_name,
                'total' => $money($file->total_amount),
                'url' => route('admin.ticket-approvals.show', $file),
            ],
            $file instanceof VisaApplication => [
                'reference' => $file->reference,
                'service' => collect([VisaApplication::SERVICE_LABELS[$file->service_type] ?? $file->service_type, $file->destination_country])->filter()->implode(' · '),
                'client' => $file->client_name,
                'total' => $money($file->total_amount, (string) $file->currency),
                'url' => route('visa.applications.show', [$file, 'preview' => 1]),
            ],
            $file instanceof LocalTourBooking => [
                'reference' => $file->reference,
                'service' => $file->tourLabel(),
                'client' => $file->lead_guest_name,
                'total' => $money($file->total_amount),
                'url' => route('local-tours.bookings.show', [$file, 'preview' => 1]),
            ],
            $desk === 'srrv' => [
                'reference' => $file->reference,
                'service' => match ($kind) {
                    'application' => 'SRRV Application',
                    'request' => $file->typeLabel(),
                    default => 'ID Renewal',
                },
                'client' => $file->retiree_name,
                'total' => match ($kind) {
                    'application' => $money($file->service_fee, (string) $file->currency),
                    'renewal' => $money($file->service_fee, (string) $file->service_currency),
                    default => null,
                },
                'url' => match ($kind) {
                    'application' => route('srrv.applications.edit', ['application' => $file->getKey(), 'preview' => 1]),
                    'request' => route('srrv.requests.edit', ['serviceRequest' => $file->getKey(), 'preview' => 1]),
                    default => route('srrv.renewals.edit', ['renewal' => $file->getKey(), 'preview' => 1]),
                },
            ],
            default => [
                'reference' => $file->reference(),
                'service' => ImmigrationCases::info($kind)['label'],
                'client' => $file->client?->full_name,
                'total' => $money($file instanceof ImmigrationClientExtension ? ($file->estimated_cost ?? $file->amount_paid) : $file->fee),
                'url' => $file->client === null ? null : route('admin.client-sheets.edit', ['client_sheet' => $file->client->id]
                    + ($kind === ImmigrationCases::EXTENSION ? [] : ['service' => ImmigrationCases::info($kind)['service'], 'case' => $file->getKey()]) + ['preview' => 1]),
            ],
        };

        return [
            'desk' => $desk,
            'kind' => $kind,
            'id' => (int) $file->getKey(),
            'agent_id' => Approvals::makerOf($file),
            'approver' => $file->reviewedBy?->name,
            'approved_at' => $file->reviewed_at,
            'cancelled' => $file->getAttribute('status') === 'cancelled',
        ] + $details;
    }

    /**
     * The agents' names for a set of rows, by id.
     *
     * @param  Collection<int, TransactionRow>  $rows
     * @return Collection<int, string>
     */
    public static function agentNames(Collection $rows): Collection
    {
        return User::whereIn('id', $rows->pluck('agent_id')->filter()->unique())->orderBy('name')->pluck('name', 'id');
    }
}
