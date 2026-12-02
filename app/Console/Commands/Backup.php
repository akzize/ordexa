<?php

namespace App\Console\Commands;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Operations\Backup\BackupManager;
use Illuminate\Console\Command;
use RuntimeException;

class Backup extends Command
{
    /**
     * @var string
     */
    protected $signature = 'ops:backup';

    /**
     * @var string
     */
    protected $description = 'Write an encrypted backup of the database and private files to the backups disk.';

    public function handle(BackupManager $backups): int
    {
        try {
            $result = $backups->create();
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        AuditLog::record('ops.backup_created', metadata: $result);

        $this->components->info("Backup {$result['name']} written: {$result['rows']} rows, {$result['files']} files.");

        return self::SUCCESS;
    }
}
