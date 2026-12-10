<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/** No database is touched here (and no RefreshDatabase): the dump itself is faked. */
class BackupCommandTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'fees-backup-test-'.uniqid();

        config([
            'database.default' => 'mysql',
            'database.connections.mysql.host' => '127.0.0.1',
            'database.connections.mysql.port' => '3306',
            'database.connections.mysql.username' => 'root',
            'database.connections.mysql.password' => 's3cret',
            'database.connections.mysql.database' => 'fees_portal',
            'fees.backup.directory' => $this->dir,
            'fees.backup.dump_binary' => 'mysqldump',
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function fakeDump(int $exitCode = 0, bool $writeFile = true): void
    {
        Process::fake(function ($process) use ($exitCode, $writeFile) {
            foreach ($process->command as $part) {
                if ($writeFile && str_starts_with($part, '--result-file=')) {
                    file_put_contents(substr($part, strlen('--result-file=')), '-- fake dump');
                }
            }

            return Process::result(output: '', errorOutput: $exitCode ? 'access denied' : '', exitCode: $exitCode);
        });
    }

    public function test_it_writes_a_dump_without_putting_the_password_on_the_command_line(): void
    {
        $this->fakeDump();

        $this->artisan('backup:database')->assertSuccessful();

        $this->assertCount(1, File::glob($this->dir.'/fees-portal-*.sql'));

        Process::assertRan(function ($process) {
            return in_array('--single-transaction', $process->command, true)
                && in_array('fees_portal', $process->command, true)
                && ! str_contains(implode(' ', $process->command), 's3cret')
                && ($process->environment['MYSQL_PWD'] ?? null) === 's3cret';
        });
    }

    public function test_old_backups_are_pruned_and_recent_ones_kept(): void
    {
        File::ensureDirectoryExists($this->dir);
        $old = $this->dir.'/fees-portal-20200101-020000.sql';
        $recent = $this->dir.'/fees-portal-20991231-020000.sql';
        file_put_contents($old, 'old');
        file_put_contents($recent, 'recent');
        touch($old, time() - 20 * 86400);
        touch($recent, time() - 2 * 86400);

        $this->fakeDump();
        $this->artisan('backup:database')->assertSuccessful();

        $this->assertFileDoesNotExist($old);
        $this->assertFileExists($recent);
    }

    public function test_a_failed_dump_is_reported_and_leaves_no_empty_file(): void
    {
        $this->fakeDump(exitCode: 2, writeFile: false);

        $this->artisan('backup:database')->assertFailed();

        $this->assertCount(0, File::glob($this->dir.'/fees-portal-*.sql'));
    }

    public function test_a_failed_dump_never_deletes_existing_backups(): void
    {
        File::ensureDirectoryExists($this->dir);
        $old = $this->dir.'/fees-portal-20200101-020000.sql';
        file_put_contents($old, 'old but the only copy');
        touch($old, time() - 40 * 86400);

        $this->fakeDump(exitCode: 2, writeFile: false);
        $this->artisan('backup:database')->assertFailed();

        $this->assertFileExists($old, 'pruning must only happen after a successful new backup');
    }

    public function test_other_database_drivers_are_refused(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.driver' => 'sqlite']);
        Process::fake();

        $this->artisan('backup:database')->assertFailed();

        Process::assertNothingRan();
    }
}
