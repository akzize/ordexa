<?php

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Workspace\Models\Workspace;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// F06 acceptance: restore synthetic DB and files into an isolated target.
const RESTORED_TABLES = ['users', 'workspaces', 'workspace_members', 'social_accounts', 'audit_logs'];

beforeEach(function () {
    config(['backup.key' => base64_encode(random_bytes(32))]);
    Storage::fake('local');
    Storage::fake('backups');

    config(['database.connections.restore_drill' => [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
        'foreign_key_constraints' => true,
    ]]);
    $this->artisan('migrate', ['--database' => 'restore_drill', '--force' => true])->assertSuccessful();

    $this->restoreFiles = storage_path('framework/testing/restore-'.Str::random(8));
});

afterEach(function () {
    File::deleteDirectory($this->restoreFiles);
});

function seedSyntheticTenant(): array
{
    $owner = User::factory()->create(['name' => 'Élodie Brûlé']);
    $workspace = Workspace::factory()->ownedBy($owner)->create(['name' => 'Équipe synthétique']);
    $owner->socialAccounts()->create(['provider' => 'github', 'provider_user_id' => '4242']);
    AuditLog::record('test.event', $owner, $workspace, metadata: ['note' => 'données de test']);

    Storage::disk('local')->put("workspaces/{$workspace->id}/notes.txt", "Compte rendu – été\n");
    // Larger than one encryption frame, to exercise chunking.
    Storage::disk('local')->put('workspaces/blob.bin', $binary = random_bytes(200_000));

    return [$workspace, $binary];
}

function snapshot(?string $connection = null): array
{
    return collect(RESTORED_TABLES)
        ->mapWithKeys(fn (string $table) => [$table => DB::connection($connection)->table($table)->orderBy('id')->get()->toArray()])
        ->all();
}

function onlyBackup(): string
{
    return Storage::disk('backups')->files()[0];
}

function restoreInto(string $files): int
{
    return Artisan::call('ops:restore', [
        'backup' => onlyBackup(),
        '--database' => 'restore_drill',
        '--files' => $files,
    ]);
}

test('a backup restores the database and private files into an isolated target', function () {
    [$workspace, $binary] = seedSyntheticTenant();
    DB::table('sessions')->insert(['id' => 'live-session', 'payload' => '', 'last_activity' => time()]);
    $expected = snapshot();

    $this->artisan('ops:backup')->assertSuccessful();

    $raw = Storage::disk('backups')->get(onlyBackup());
    expect($raw)->toStartWith("ORDXBK1\n")
        ->not->toContain('Élodie')
        ->not->toContain('Compte rendu');

    expect(restoreInto($this->restoreFiles))->toBe(0);

    expect(snapshot('restore_drill'))->toEqual($expected)
        ->and(DB::connection('restore_drill')->table('sessions')->count())->toBe(0)
        ->and(file_get_contents("{$this->restoreFiles}/workspaces/{$workspace->id}/notes.txt"))->toBe("Compte rendu – été\n")
        ->and(file_get_contents("{$this->restoreFiles}/workspaces/blob.bin"))->toBe($binary)
        ->and(AuditLog::where('event', 'ops.backup_created')->sole()->metadata)->toMatchArray(['files' => 2]);
});

test('a modified backup is rejected and leaves the target untouched', function () {
    seedSyntheticTenant();
    $this->artisan('ops:backup')->assertSuccessful();

    $raw = Storage::disk('backups')->get(onlyBackup());
    $raw[strlen($raw) - 20] = chr(ord($raw[strlen($raw) - 20]) ^ 1);
    Storage::disk('backups')->put(onlyBackup(), $raw);

    expect(restoreInto($this->restoreFiles))->toBe(1)
        ->and(DB::connection('restore_drill')->table('users')->count())->toBe(0)
        ->and(File::allFiles($this->restoreFiles))->toBeEmpty();
});

test('a truncated backup is rejected', function () {
    seedSyntheticTenant();
    $this->artisan('ops:backup')->assertSuccessful();

    $raw = Storage::disk('backups')->get(onlyBackup());
    Storage::disk('backups')->put(onlyBackup(), substr($raw, 0, -200));

    expect(restoreInto($this->restoreFiles))->toBe(1)
        ->and(DB::connection('restore_drill')->table('users')->count())->toBe(0);
});

test('a backup cannot be restored with another key', function () {
    seedSyntheticTenant();
    $this->artisan('ops:backup')->assertSuccessful();

    config(['backup.key' => base64_encode(random_bytes(32))]);

    expect(restoreInto($this->restoreFiles))->toBe(1);
});

test('restoring into a non-empty database is refused', function () {
    seedSyntheticTenant();
    $this->artisan('ops:backup')->assertSuccessful();

    DB::connection('restore_drill')->table('users')->insert([
        'name' => 'Existing', 'email' => 'existing@example.test', 'password' => 'x',
    ]);

    expect(restoreInto($this->restoreFiles))->toBe(1)
        ->and(DB::connection('restore_drill')->table('users')->pluck('email')->all())->toBe(['existing@example.test']);
});

test('restoring into a target with a different schema is refused', function () {
    seedSyntheticTenant();
    $this->artisan('ops:backup')->assertSuccessful();

    DB::connection('restore_drill')->table('migrations')->orderByDesc('id')->limit(1)->delete();

    expect(restoreInto($this->restoreFiles))->toBe(1);
});

test('backups require a key', function () {
    config(['backup.key' => null]);

    $this->artisan('ops:backup')->assertFailed();

    expect(Storage::disk('backups')->files())->toBeEmpty();
});

test('only the configured number of backups is kept', function () {
    config(['backup.keep' => 2]);

    foreach (range(1, 3) as $run) {
        $this->artisan('ops:backup')->assertSuccessful();
    }

    expect(Storage::disk('backups')->files())->toHaveCount(2);
});

test('the scheduler runs bounded queue work and the daily backup', function () {
    Artisan::call('schedule:list');
    $schedule = Artisan::output();

    expect($schedule)->toContain('queue:work')
        ->toContain('--stop-when-empty')
        ->toContain('--max-time=50')
        ->toContain('ops:backup');
});
