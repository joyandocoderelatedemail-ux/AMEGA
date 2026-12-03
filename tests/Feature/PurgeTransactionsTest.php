<?php

use App\Console\Commands\PurgeTransactions;
use App\Models\ImmigrationClient;
use App\Models\ImmigrationClientDocument;
use App\Models\ImmigrationClientExtension;
use App\Models\ImmigrationPetition;
use App\Models\User;
use App\Support\DocumentStorage;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake(DocumentStorage::diskName());
});

/** A folder with a ledger row and an ECC file carrying an upload, plus a ticket upload on disk. */
function purgeFixture(): array
{
    $client = ImmigrationClient::factory()->create(['last_name' => 'Keepme']);
    $folderDocument = ImmigrationClientDocument::factory()->for($client, 'client')->create();
    ImmigrationClientExtension::factory()->for($client, 'client')->create(['sequence' => 1]);
    DocumentStorage::disk()->put("immigration/{$client->id}/ecc-passport.pdf", 'scan');
    DocumentStorage::disk()->put('tickets/TB-0001/p1/passport.pdf', 'scan');
    ImmigrationPetition::create(['immigration_client_id' => $client->id, 'type' => 'ecc', 'details' => [],
        'documents' => ['passport' => ['path' => "immigration/{$client->id}/ecc-passport.pdf", 'name' => 'p.pdf', 'size' => 4, 'mime' => 'application/pdf']]]);

    return [$client, $folderDocument];
}

test('every table the purge empties exists, and none of them holds people, folders or settings', function () {
    $tables = collect(PurgeTransactions::TABLES)->flatten();

    expect($tables->reject(fn (string $table) => Schema::hasTable($table))->all())->toBe([])
        ->and($tables->intersect(['users', 'immigration_clients', 'immigration_client_documents', 'corporate_accounts', 'activity_logs', 'staff_roles', 'inquiries'])->all())->toBe([]);
});

test('a dry run lists what would go and changes nothing', function () {
    purgeFixture();

    $this->artisan('transactions:purge', ['--dry-run' => true])->expectsOutputToContain('Dry run')->assertSuccessful();

    expect(ImmigrationPetition::count())->toBe(1)->and(ImmigrationClientExtension::count())->toBe(1);
    Storage::disk(DocumentStorage::diskName())->assertExists('tickets/TB-0001/p1/passport.pdf');
});

test('without the typed confirmation nothing is removed', function () {
    purgeFixture();

    $this->artisan('transactions:purge')->expectsQuestion('Type '.PurgeTransactions::CONFIRMATION.' to go ahead', 'yes')->assertFailed();

    expect(ImmigrationPetition::count())->toBe(1);
});

test('confirmed, it removes the transactions and their uploads but keeps the clients and their folders', function () {
    [$client, $folderDocument] = purgeFixture();
    $user = User::factory()->create();

    $this->artisan('transactions:purge')->expectsQuestion('Type '.PurgeTransactions::CONFIRMATION.' to go ahead', PurgeTransactions::CONFIRMATION)->assertSuccessful();

    expect(ImmigrationPetition::count())->toBe(0)
        ->and(ImmigrationClientExtension::withoutGlobalScopes()->count())->toBe(0)
        ->and($client->fresh())->not->toBeNull()
        ->and($folderDocument->fresh())->not->toBeNull()
        ->and($user->fresh())->not->toBeNull();
    Storage::disk(DocumentStorage::diskName())->assertMissing("immigration/{$client->id}/ecc-passport.pdf");
    Storage::disk(DocumentStorage::diskName())->assertMissing('tickets/TB-0001/p1/passport.pdf');
});
