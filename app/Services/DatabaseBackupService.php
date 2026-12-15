<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

class DatabaseBackupService
{
    public const BACKUP_DIR = 'app/backups';

    public const MAX_BACKUPS_TO_KEEP = 30;

    /**
     * Create a gzip-compressed full database backup (.sql.gz) suitable for offline/USB archiving.
     *
     * @return array{filename: string, path: string, size_bytes: int, table_count: int, row_count: int}
     */
    public function createBackup(): array
    {
        $dir = storage_path(self::BACKUP_DIR);
        File::ensureDirectoryExists($dir);

        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $tables = $this->listTables($driver);

        $sql = [];
        $sql[] = '-- DOLE-CARE Full Database Backup';
        $sql[] = '-- Generated: '.now()->toIso8601String();
        $sql[] = '-- Driver: '.$driver;
        $sql[] = '';

        if ($driver === 'mysql' || $driver === 'mariadb') {
            $sql[] = 'SET FOREIGN_KEY_CHECKS=0;';
            $sql[] = '';
        }

        $totalRows = 0;

        foreach ($tables as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $sql[] = "-- Table: `{$table}`";
            $quotedTable = $this->quoteIdentifier($table, $driver);

            if ($driver === 'mysql' || $driver === 'mariadb') {
                $createRow = $connection->selectOne("SHOW CREATE TABLE {$quotedTable}");
                if ($createRow) {
                    $createArray = (array) $createRow;
                    $createSql = $createArray['Create Table'] ?? array_values($createArray)[1] ?? null;
                    if ($createSql) {
                        $sql[] = "DROP TABLE IF EXISTS {$quotedTable};";
                        $sql[] = $createSql.';';
                    }
                }
            }

            $rows = $connection->table($table)->get();
            foreach ($rows as $row) {
                $values = [];
                $columns = [];
                foreach ((array) $row as $col => $val) {
                    $columns[] = $this->quoteIdentifier((string) $col, $driver);
                    $values[] = $this->formatSqlValue($val, $connection);
                }

                $sql[] = sprintf(
                    'INSERT INTO %s (%s) VALUES (%s);',
                    $quotedTable,
                    implode(', ', $columns),
                    implode(', ', $values)
                );
                $totalRows++;
            }

            $sql[] = '';
        }

        if ($driver === 'mysql' || $driver === 'mariadb') {
            $sql[] = 'SET FOREIGN_KEY_CHECKS=1;';
        }

        $rawSql = implode("\n", $sql)."\n";
        $compressed = (string) gzencode($rawSql, 9);

        $filename = sprintf('dole_care_backup_%s.sql.gz', now()->format('Ymd_His'));
        $fullPath = $dir.DIRECTORY_SEPARATOR.$filename;
        File::put($fullPath, $compressed);

        $this->rotateOldBackups($dir);

        if (Schema::hasTable('audit_logs')) {
            AuditLog::log([
                'action' => 'database_backup',
                'description' => sprintf(
                    'Created full database backup %s (%d tables, %d rows, %s)',
                    $filename,
                    count($tables),
                    $totalRows,
                    $this->formatBytes(strlen($compressed))
                ),
            ]);
        }

        return [
            'filename' => $filename,
            'path' => $fullPath,
            'size_bytes' => strlen($compressed),
            'table_count' => count($tables),
            'row_count' => $totalRows,
        ];
    }

    /**
     * List stored database backup files newest-first.
     *
     * @return Collection<int, array{filename: string, size_bytes: int, size_human: string, modified_at: string}>
     */
    public function listBackups(): Collection
    {
        $dir = storage_path(self::BACKUP_DIR);
        if (! File::isDirectory($dir)) {
            return collect();
        }

        return collect(File::files($dir))
            ->filter(fn ($file) => str_ends_with($file->getFilename(), '.sql.gz'))
            ->sortByDesc(fn ($file) => $file->getMTime())
            ->values()
            ->map(fn ($file) => [
                'filename' => $file->getFilename(),
                'size_bytes' => $file->getSize(),
                'size_human' => $this->formatBytes($file->getSize()),
                'modified_at' => date('M d, Y h:i A', $file->getMTime()),
            ]);
    }

    /**
     * Safely resolve a backup filename inside storage/app/backups (prevents path traversal).
     */
    public function resolveBackupPath(string $filename): ?string
    {
        if (! preg_match('/^[a-zA-Z0-9._-]+\.sql\.gz$/', $filename)) {
            return null;
        }

        $fullPath = storage_path(self::BACKUP_DIR.DIRECTORY_SEPARATOR.$filename);

        return File::exists($fullPath) ? $fullPath : null;
    }

    public function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes.' B';
        }
        if ($bytes < 1048576) {
            return number_format($bytes / 1024, 1).' KB';
        }

        return number_format($bytes / 1048576, 2).' MB';
    }

    /**
     * @return list<string>
     */
    private function listTables(string $driver): array
    {
        $tables = Schema::getTableListing();

        return array_values(array_filter(array_map(static function (string $name): string {
            if (str_contains($name, '.')) {
                $parts = explode('.', $name);

                return end($parts);
            }

            return $name;
        }, $tables), static fn (string $name): bool => ! str_starts_with($name, 'sqlite_')));
    }

    private function quoteIdentifier(string $identifier, string $driver): string
    {
        $clean = str_replace(['`', '"'], '', $identifier);

        return $driver === 'sqlite' ? '"'.$clean.'"' : '`'.$clean.'`';
    }

    private function formatSqlValue(mixed $value, Connection $connection): string
    {
        if ($value === null) {
            return 'NULL';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return $connection->getPdo()->quote((string) $value);
    }

    private function rotateOldBackups(string $dir): void
    {
        $files = collect(File::files($dir))
            ->filter(fn ($file) => str_ends_with($file->getFilename(), '.sql.gz'))
            ->sortByDesc(fn ($file) => $file->getMTime())
            ->values();

        foreach ($files->slice(self::MAX_BACKUPS_TO_KEEP) as $stale) {
            File::delete($stale->getPathname());
        }
    }
}
