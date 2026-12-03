<?php

namespace App\Console\Commands;

use App\Services\ActivityLogger;
use App\Support\DocumentStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Empties every desk's transactions, for a clean start on the live site: tickets, visa files, SRRV files,
 * local tours, cruises, Immigration files and quotations, website bookings, their payments, uploads, status
 * history and commissions. The people stay: user and client accounts, Immigration client folders and their
 * own documents, companies and groups. So do enquiries, chats, the CRM, the activity log, and every price
 * list and setting.
 *
 * The tables are emptied with TRUNCATE, so references start again at 0001. Back the database up first
 * (bash scripts/post-deploy.sh --backup-only): this cannot be undone.
 */
class PurgeTransactions extends Command
{
    protected $signature = 'transactions:purge
                            {--dry-run : Show what would be removed, change nothing}';

    protected $description = 'Remove every desk transaction (keeps clients, folders, accounts and settings)';

    /** What a person types to go ahead. */
    public const CONFIRMATION = 'DELETE ALL TRANSACTIONS';

    /**
     * The transaction tables, by desk, children before their parents.
     *
     * @var array<string, list<string>>
     */
    public const TABLES = [
        'Ticketing' => ['ticket_payments', 'ticket_passenger_documents', 'ticket_passengers', 'ticket_flight_changes', 'ticket_booking_documents', 'booking_agreements', 'ticket_drafts', 'ticket_bookings', 'corporate_payments'],
        'Website bookings' => ['bookings'],
        'Visa Assistance' => ['visa_payments', 'visa_application_documents', 'visa_applicants', 'visa_applications', 'tourist_visa_payments', 'tourist_visa_applications'],
        'SRRV' => ['srrv_payments', 'srrv_application_documents', 'srrv_applications', 'srrv_renewal_documents', 'srrv_renewal_notes', 'srrv_renewals', 'srrv_service_request_documents', 'srrv_service_requests'],
        'Local Tours' => ['local_tour_payments', 'local_tour_documents', 'local_tour_bookings'],
        'Cruise Services' => ['cruise_bookings'],
        'Immigration' => ['immigration_extension_payments', 'immigration_case_payments', 'immigration_status_changes', 'immigration_client_extensions', 'immigration_overstays', 'immigration_restampings', 'immigration_petitions', 'immigration_quotation_items', 'immigration_quotations'],
        'Every desk' => ['agent_commissions', 'desk_drafts'],
    ];

    /** Columns holding one stored file's path. */
    private const PATH_COLUMNS = ['file_path', 'receipt_file_path', 'visa_waiver_path', 'photo_path'];

    /** Columns holding a JSON map of uploads, each with a 'path'. */
    private const DOCUMENT_MAP_COLUMNS = ['documents'];

    /** Folders on the document disk that hold only transaction files (Immigration's are per client, so are removed file by file). */
    private const FOLDERS = ['tickets', 'visa', 'tourist-visa', 'srrv', 'local-tours'];

    public function handle(): int
    {
        $tables = collect(self::TABLES)->map(fn (array $names) => array_values(array_filter($names, fn (string $table) => Schema::hasTable($table))));
        $files = $this->storedFiles($tables->flatten()->all());

        $this->line('These would be emptied:');
        $this->table(['Desk', 'Table', 'Rows'], $tables->flatMap(fn (array $names, string $desk) => array_map(
            fn (string $table) => [$desk, $table, DB::table($table)->count()],
            $names,
        ))->all());
        $this->line(count($files).' uploaded files, and the folders '.implode(', ', self::FOLDERS).' on the "'.DocumentStorage::diskName().'" disk.');
        $this->line('Kept: users and client accounts, Immigration client folders and their documents, companies and groups, enquiries, chats, CRM, activity log, prices and settings.');

        if ($this->option('dry-run')) {
            $this->info('Dry run: nothing was changed.');

            return self::SUCCESS;
        }

        $this->warn('This cannot be undone. Back up the database first: bash scripts/post-deploy.sh --backup-only');
        if ($this->ask('Type '.self::CONFIRMATION.' to go ahead') !== self::CONFIRMATION) {
            $this->error('Not confirmed: nothing was changed.');

            return self::FAILURE;
        }

        $rows = 0;
        foreach ($tables->flatten() as $table) {
            $rows += DB::table($table)->count();
            DB::table($table)->truncate();
        }

        $disk = DocumentStorage::disk();
        foreach ($files as $path) {
            $disk->delete($path);
        }
        foreach (self::FOLDERS as $folder) {
            $disk->deleteDirectory($folder);
        }

        ActivityLogger::log('System', 'TRANSACTIONS_PURGED', "Removed every desk transaction: {$rows} rows in {$tables->flatten()->count()} tables, and ".count($files).' uploaded files.');
        $this->info("Done: {$rows} rows and ".count($files).' files removed.');

        return self::SUCCESS;
    }

    /**
     * The uploads the transaction rows point at, read before the rows go.
     *
     * @param  list<string>  $tables
     * @return list<string>
     */
    private function storedFiles(array $tables): array
    {
        $paths = [];

        foreach ($tables as $table) {
            $columns = Schema::getColumnListing($table);

            foreach (array_intersect(self::PATH_COLUMNS, $columns) as $column) {
                array_push($paths, ...DB::table($table)->whereNotNull($column)->pluck($column)->all());
            }

            foreach (array_intersect(self::DOCUMENT_MAP_COLUMNS, $columns) as $column) {
                foreach (DB::table($table)->whereNotNull($column)->pluck($column) as $json) {
                    foreach ((array) json_decode((string) $json, true) as $upload) {
                        if (is_array($upload) && filled($upload['path'] ?? null)) {
                            $paths[] = $upload['path'];
                        }
                    }
                }
            }
        }

        return array_values(array_unique(array_filter($paths, fn ($path) => is_string($path) && $path !== '')));
    }
}
