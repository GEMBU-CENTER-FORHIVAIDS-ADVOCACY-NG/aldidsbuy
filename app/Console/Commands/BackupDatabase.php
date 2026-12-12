<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

class BackupDatabase extends Command
{
    protected $signature = 'shop:backup';

    protected $description = 'Back up the database (gzip dump) to the configured disk and prune old backups.';

    public function handle(): int
    {
        $connection = config('database.default');
        $config = config("database.connections.{$connection}");
        $disk = Storage::disk(config('shop.backup.disk', 'local'));
        $directory = trim((string) config('shop.backup.path', 'backups'), '/');
        $stamp = now()->format('Ymd-His');

        $contents = match ($config['driver'] ?? null) {
            'mysql', 'mariadb' => $this->dumpMysql($config),
            'sqlite' => $this->dumpSqlite($config),
            default => null,
        };

        if ($contents === null) {
            $this->error('Unsupported database driver or the database file/binary is unavailable.');

            return self::FAILURE;
        }

        $filename = "{$directory}/backup-{$stamp}.sql.gz";
        $disk->put($filename, gzencode($contents, 6));
        $this->info("Backup written to {$filename} ({$disk->size($filename)} bytes).");

        $this->prune($disk, $directory);

        return self::SUCCESS;
    }

    private function dumpMysql(array $config): ?string
    {
        $result = Process::env(['MYSQL_PWD' => (string) ($config['password'] ?? '')])
            ->run([
                'mysqldump',
                '--host='.($config['host'] ?? '127.0.0.1'),
                '--port='.($config['port'] ?? '3306'),
                '--user='.($config['username'] ?? 'root'),
                '--single-transaction',
                '--quick',
                $config['database'],
            ]);

        return $result->successful() ? $result->output() : null;
    }

    private function dumpSqlite(array $config): ?string
    {
        $path = $config['database'] ?? null;
        if (! $path || $path === ':memory:' || ! file_exists($path)) {
            return null;
        }

        return file_get_contents($path) ?: null;
    }

    private function prune($disk, string $directory): void
    {
        $retentionDays = (int) config('shop.backup.retention_days', 14);
        $cutoff = now()->subDays($retentionDays)->timestamp;

        foreach ($disk->files($directory) as $file) {
            if ($disk->lastModified($file) < $cutoff) {
                $disk->delete($file);
                $this->warn("Pruned old backup {$file}.");
            }
        }
    }
}
