<?php

namespace App\Modules\Operations\Backup;

use Generator;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Host-independent logical backups: database rows and private files as JSON lines,
 * written through EncryptedStream. Pure PHP (no mysqldump/exec) so it runs wherever
 * the scheduler runs. Restores only into an empty, migrated database and an empty
 * files directory, so a restore can never overwrite live data.
 */
final class BackupManager
{
    private const FORMAT = 1;

    private const FILE_CHUNK_BYTES = 49152;

    private const INSERT_BATCH = 500;

    /**
     * @return array{name: string, rows: int, files: int}
     */
    public function create(): array
    {
        $disk = Storage::disk('backups');
        File::ensureDirectoryExists($disk->path(''));

        $name = 'ordexa-'.now()->format('Ymd-His').'-'.Str::lower(Str::random(6)).'.backup';
        $path = $disk->path($name);
        $stream = EncryptedStream::create($path, $this->key());
        $connection = DB::connection();
        $rows = 0;
        $files = 0;

        try {
            $this->emit($stream, [
                'type' => 'meta',
                'format' => self::FORMAT,
                'created_at' => now()->toIso8601String(),
                'driver' => $connection->getDriverName(),
                'migrations' => $this->migrations($connection),
            ]);

            foreach ($this->tables($connection) as $table) {
                foreach ($connection->table($table)->cursor() as $row) {
                    $this->emit($stream, ['type' => 'row', 'table' => $table, 'data' => (array) $row]);
                    $rows++;
                }
            }

            $private = Storage::disk('local');

            foreach ($private->allFiles() as $file) {
                if (str_starts_with(basename($file), '.')) {
                    continue;
                }

                $this->emitFile($stream, $file, $private->readStream($file));
                $files++;
            }

            $this->emit($stream, ['type' => 'end', 'rows' => $rows, 'files' => $files]);
            $stream->close();
        } catch (Throwable $exception) {
            @unlink($path);

            throw $exception;
        }

        $this->prune();

        return ['name' => $name, 'rows' => $rows, 'files' => $files];
    }

    /**
     * @return array{rows: int, files: int}
     */
    public function restore(string $path, string $connectionName, string $filesRoot): array
    {
        $connection = DB::connection($connectionName);
        $records = $this->records(EncryptedStream::read($path, $this->key()));
        $meta = $records->current();

        if (($meta['type'] ?? null) !== 'meta' || ($meta['format'] ?? null) !== self::FORMAT) {
            throw new RuntimeException('Unsupported backup format.');
        }

        $targetMigrations = $this->migrations($connection);

        if ($meta['migrations'] !== $targetMigrations) {
            throw new RuntimeException(sprintf(
                'Target schema does not match the backup (backup: %d migrations, target: %d). Run the same migrations on the target first.',
                count($meta['migrations']),
                count($targetMigrations),
            ));
        }

        $tables = $this->tables($connection);

        foreach ($tables as $table) {
            if ($connection->table($table)->exists()) {
                throw new RuntimeException("Target database is not empty (table [{$table}]). Restore only into an empty database.");
            }
        }

        if ($this->hasVisibleEntries($filesRoot)) {
            throw new RuntimeException("Files target [{$filesRoot}] is not empty.");
        }

        File::ensureDirectoryExists($filesRoot);
        $written = [];

        Schema::connection($connectionName)->disableForeignKeyConstraints();

        try {
            // A full closure (not fn) so $written is shared by reference for cleanup below.
            $counts = $connection->transaction(function () use ($records, $connection, $tables, $filesRoot, &$written): array {
                return $this->apply($records, $connection, $tables, $filesRoot, $written);
            });
        } catch (Throwable $exception) {
            array_map('unlink', array_filter($written, 'is_file'));

            throw $exception;
        } finally {
            Schema::connection($connectionName)->enableForeignKeyConstraints();
        }

        return $counts;
    }

    /**
     * @param  Generator<int, array<string, mixed>>  $records
     * @param  list<string>  $tables
     * @param  list<string>  $written
     * @return array{rows: int, files: int}
     */
    private function apply(Generator $records, Connection $connection, array $tables, string $filesRoot, array &$written): array
    {
        $batch = [];
        $batchTable = null;
        $rows = 0;
        $files = 0;
        $handle = null;
        $hash = null;
        $ended = false;

        foreach ($records as $record) {
            switch ($record['type']) {
                case 'meta':
                    break;

                case 'row':
                    if (! in_array($record['table'], $tables, true)) {
                        throw new RuntimeException("Backup contains unknown table [{$record['table']}].");
                    }

                    if ($record['table'] !== $batchTable || count($batch) >= self::INSERT_BATCH) {
                        $this->flush($connection, $batchTable, $batch);
                        $batchTable = $record['table'];
                    }

                    $batch[] = $record['data'];
                    $rows++;
                    break;

                case 'file':
                    $target = $this->safeTarget($filesRoot, (string) $record['path']);
                    File::ensureDirectoryExists(dirname($target));
                    $handle = fopen($target, 'xb') ?: throw new RuntimeException("Cannot write [{$target}].");
                    $written[] = $target;
                    $hash = hash_init('sha256');
                    break;

                case 'chunk':
                    $bytes = base64_decode((string) $record['data'], true);

                    if ($handle === null || $hash === null || $bytes === false) {
                        throw new RuntimeException('Malformed file data in backup.');
                    }

                    fwrite($handle, $bytes);
                    hash_update($hash, $bytes);
                    break;

                case 'file_end':
                    if ($handle === null || $hash === null || ! hash_equals((string) $record['sha256'], hash_final($hash))) {
                        throw new RuntimeException('Restored file failed its checksum.');
                    }

                    fclose($handle);
                    $handle = $hash = null;
                    $files++;
                    break;

                case 'end':
                    $this->flush($connection, $batchTable, $batch);

                    if ($record['rows'] !== $rows || $record['files'] !== $files) {
                        throw new RuntimeException('Backup record counts do not match its contents.');
                    }

                    $ended = true;
                    break;

                default:
                    throw new RuntimeException("Unknown backup record [{$record['type']}].");
            }
        }

        if (! $ended) {
            throw new RuntimeException('Backup ended before its end marker.');
        }

        return ['rows' => $rows, 'files' => $files];
    }

    /**
     * @param  list<array<string, mixed>>  $batch
     */
    private function flush(Connection $connection, ?string $table, array &$batch): void
    {
        if ($table !== null && $batch !== []) {
            $connection->table($table)->insert($batch);
        }

        $batch = [];
    }

    /**
     * @param  resource|null  $source
     */
    private function emitFile(EncryptedStream $stream, string $path, $source): void
    {
        if (! is_resource($source)) {
            throw new RuntimeException("Cannot read private file [{$path}].");
        }

        $hash = hash_init('sha256');
        $this->emit($stream, ['type' => 'file', 'path' => $path]);

        while (! feof($source)) {
            $chunk = (string) fread($source, self::FILE_CHUNK_BYTES);

            if ($chunk === '') {
                continue;
            }

            hash_update($hash, $chunk);
            $this->emit($stream, ['type' => 'chunk', 'data' => base64_encode($chunk)]);
        }

        fclose($source);
        $this->emit($stream, ['type' => 'file_end', 'sha256' => hash_final($hash)]);
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function emit(EncryptedStream $stream, array $record): void
    {
        $stream->write(json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
    }

    /**
     * @param  Generator<int, string>  $chunks
     * @return Generator<int, array<string, mixed>>
     */
    private function records(Generator $chunks): Generator
    {
        $buffer = '';

        foreach ($chunks as $chunk) {
            $buffer .= $chunk;

            while (($newline = strpos($buffer, "\n")) !== false) {
                yield json_decode(substr($buffer, 0, $newline), true, flags: JSON_THROW_ON_ERROR);
                $buffer = substr($buffer, $newline + 1);
            }
        }

        if ($buffer !== '') {
            throw new RuntimeException('Backup ended mid-record.');
        }
    }

    /**
     * Backed-up tables in a stable order, minus ephemeral and credential tables.
     *
     * @return list<string>
     */
    private function tables(Connection $connection): array
    {
        /** @var list<string> $excluded */
        $excluded = config('backup.exclude_tables');

        $tables = array_filter(
            array_column(Schema::connection($connection->getName())->getTables(), 'name'),
            fn (string $table): bool => ! in_array($table, $excluded, true) && ! str_starts_with($table, 'sqlite_'),
        );
        sort($tables);

        return $tables;
    }

    /**
     * @return list<string>
     */
    private function migrations(Connection $connection): array
    {
        $migrations = $connection->table('migrations')->orderBy('migration')->pluck('migration')->all();

        return array_values(array_map(strval(...), $migrations));
    }

    /**
     * Dotfiles (such as the tracked storage/.gitignore) are never backed up, so they don't count.
     */
    private function hasVisibleEntries(string $directory): bool
    {
        $entries = is_dir($directory) ? scandir($directory) : false;

        foreach ($entries ?: [] as $name) {
            if (! str_starts_with($name, '.')) {
                return true;
            }
        }

        return false;
    }

    private function safeTarget(string $root, string $relative): string
    {
        if ($relative === '' || str_starts_with($relative, '/') || in_array('..', explode('/', $relative), true)) {
            throw new RuntimeException("Unsafe file path in backup [{$relative}].");
        }

        return rtrim($root, '/').'/'.$relative;
    }

    private function key(): string
    {
        $key = config('backup.key');

        if (! is_string($key) || $key === '') {
            throw new RuntimeException('BACKUP_KEY is not configured.');
        }

        return $key;
    }

    private function prune(): void
    {
        $disk = Storage::disk('backups');
        $backups = array_values(array_filter(
            $disk->files(),
            fn (string $file): bool => (bool) preg_match('/^ordexa-\d{8}-\d{6}-[a-z0-9]{6}\.backup$/', $file),
        ));
        rsort($backups);

        foreach (array_slice($backups, max(1, (int) config('backup.keep'))) as $old) {
            $disk->delete($old);
        }
    }
}
