<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

class BackupDatabase extends Command
{
    protected $signature = 'backup:database {--keep= : Days of backups to keep (default from config/fees.php)}';

    protected $description = 'Dump the MySQL database to storage and delete old dumps';

    public function handle(): int
    {
        $connection = config('database.default');
        $db = config("database.connections.{$connection}");

        if (($db['driver'] ?? null) !== 'mysql') {
            $this->error('Backups are supported for MySQL or MariaDB only.');

            return self::FAILURE;
        }

        $dir = config('fees.backup.directory');
        File::ensureDirectoryExists($dir);

        $file = $dir.DIRECTORY_SEPARATOR.'fees-portal-'.now()->format('Ymd-His').'.sql';

        // The password travels in the environment, not on the command line where `ps` could show it.
        $result = Process::timeout(300)
            ->env(['MYSQL_PWD' => (string) ($db['password'] ?? '')])
            ->run([
                config('fees.backup.dump_binary'),
                '--host='.$db['host'],
                '--port='.$db['port'],
                '--user='.$db['username'],
                '--single-transaction',
                '--routines',
                '--default-character-set=utf8mb4',
                '--result-file='.$file,
                $db['database'],
            ]);

        if ($result->failed() || ! is_file($file) || filesize($file) === 0) {
            File::delete($file);
            $this->error('Backup failed: '.trim($result->errorOutput() ?: 'no dump file was produced'));

            return self::FAILURE;
        }

        $this->info('Backup written: '.$file);

        $cutoff = now()->subDays((int) ($this->option('keep') ?: config('fees.backup.keep_days')))->getTimestamp();
        $removed = 0;

        foreach (File::glob($dir.DIRECTORY_SEPARATOR.'fees-portal-*.sql') as $old) {
            if ($old !== $file && File::lastModified($old) < $cutoff) {
                File::delete($old);
                $removed++;
            }
        }

        if ($removed) {
            $this->info("Removed {$removed} old backup(s).");
        }

        return self::SUCCESS;
    }
}
