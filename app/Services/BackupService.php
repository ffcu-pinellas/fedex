<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class BackupService
{
    public function directory(): string
    {
        $dir = storage_path('app/backups');
        File::ensureDirectoryExists($dir);
        return $dir;
    }

    /** Create a gzipped SQL snapshot of all tables. @return array{path:string,size:int,tables:int} */
    public function create(): array
    {
        $dir = $this->directory();
        $name = 'fedex-backup-' . now()->format('Ymd-His') . '.sql.gz';
        $path = $dir . DIRECTORY_SEPARATOR . $name;

        $tables = collect(DB::select('SHOW TABLES'))->map(function ($row) {
            return array_values((array) $row)[0];
        })->all();

        $sql = "-- FedEx portal backup " . now()->toDateTimeString() . "\nSET FOREIGN_KEY_CHECKS=0;\n\n";
        foreach ($tables as $table) {
            $sql .= "-- Table: {$table}\n";
            try {
                $cols = collect(DB::select("SHOW COLUMNS FROM `{$table}`"))->pluck('Field')->all();
                $colList = '`' . implode('`,`', $cols) . '`';
                DB::table($table)->orderBy($cols[0] ?? '1')->chunk(500, function ($rows) use (&$sql, $table, $colList, $cols) {
                    foreach ($rows as $row) {
                        $vals = [];
                        foreach ($cols as $c) {
                            $v = $row->{$c} ?? null;
                            $vals[] = $v === null ? 'NULL' : "'" . str_replace("'", "\\'", (string) $v) . "'";
                        }
                        $sql .= "INSERT INTO `{$table}` ({$colList}) VALUES (" . implode(',', $vals) . ");\n";
                    }
                });
            } catch (\Throwable $e) {
                $sql .= "-- SKIPPED {$table}: {$e->getMessage()}\n";
            }
            $sql .= "\n";
        }
        $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";

        File::put($path, gzencode($sql, 9));
        $this->prune((int) (\App\Models\Setting::getValue('backup_keep', '4') ?: 4));

        return ['path' => $path, 'name' => $name, 'size' => filesize($path) ?: 0, 'tables' => count($tables)];
    }

    /** @return array<int,array{name:string,size:int,modified:string}> */
    public function list(): array
    {
        $out = [];
        foreach (glob($this->directory() . DIRECTORY_SEPARATOR . '*.sql.gz') ?: [] as $file) {
            $out[] = [
                'name' => basename($file),
                'size' => filesize($file) ?: 0,
                'modified' => date('Y-m-d H:i:s', filemtime($file) ?: time()),
            ];
        }
        usort($out, fn ($a, $b) => strcmp($b['name'], $a['name']));
        return $out;
    }

    public function pathFor(string $name): ?string
    {
        $safe = basename($name);
        $path = $this->directory() . DIRECTORY_SEPARATOR . $safe;
        return (str_ends_with($safe, '.sql.gz') && is_file($path)) ? $path : null;
    }

    public function prune(int $keep): void
    {
        $keep = max(1, $keep);
        $files = $this->list();
        foreach (array_slice($files, $keep) as $old) {
            @unlink($this->directory() . DIRECTORY_SEPARATOR . $old['name']);
        }
    }
}
