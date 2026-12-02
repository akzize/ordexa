<?php

namespace App\Console\Commands;

use App\Modules\Operations\Backup\BackupManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class Restore extends Command
{
    /**
     * @var string
     */
    protected $signature = 'ops:restore
        {backup : Backup file name on the backups disk, or a path to a backup file}
        {--database= : Target connection; it must be migrated and empty (default: the app connection)}
        {--files= : Empty directory for restored private files (default: the private disk root)}';

    /**
     * @var string
     */
    protected $description = 'Restore an encrypted backup into an empty, migrated database (use an isolated connection for drills).';

    public function handle(BackupManager $backups): int
    {
        $backup = (string) $this->argument('backup');
        $path = is_file($backup) ? $backup : Storage::disk('backups')->path($backup);
        $connection = (string) ($this->option('database') ?: config('database.default'));
        $files = (string) ($this->option('files') ?: Storage::disk('local')->path(''));

        try {
            $result = $backups->restore($path, $connection, $files);
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Restored {$result['rows']} rows into [{$connection}] and {$result['files']} files into [{$files}].");

        return self::SUCCESS;
    }
}
