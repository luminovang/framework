<?php
declare(strict_types=1);
/**
 * Luminova Framework
 *
 * @package Luminova
 * @author Ujah Chigozie Peter
 * @copyright (c) Nanoblock Technology Ltd
 * @license See LICENSE file
 * @link https://luminova.ng
 */
namespace Luminova\Database;

use Luminova\Runtime;
use Luminova\Luminova;
use Luminova\Config\Env;
use Luminova\Http\Downloader;
use function Luminova\Funcs\make_dir;
use Luminova\Exceptions\DatabaseException;
use Luminova\Interface\{LazyObjectInterface, DatabaseDriverInterface};

/**
 * @see https://luminova.ng/docs/0.0.0/database-classes/backup-export-manager
 */
final class Manager implements LazyObjectInterface
{
    /**
     * Initializes the Manager class.
     * 
     * @param DatabaseDriverInterface $db The database connection driver instance.
     * @param string|null $table The name of the database table to export (default: null).
     */
    public function __construct(
        private DatabaseDriverInterface $db, 
        private ?string $table = null
    ){}

    /**
     * Set the database table to back up.
     * 
     * @param string $table The name of the database table name.
     * @return self Return instance of manager class. 
     */
    public function setTable(string $table): self 
    {
        $this->table = $table;
        return $this;
    }

    /**
     * Export the database table and download it as JSON or CSV format.
     * 
     * @param 'csv'|'json' $as Export format: 'csv' or 'json'.
     * @param string|null $filename Filename for the download.
     * @param array $columns Table columns to export (default: all).
     * 
     * @throws DatabaseException If the format is invalid or export fails.
     * @return bool Returns true on success, false on failure.
     *
     * @see https://luminova.ng/docs/0.0.0/database-classes/backup-export-manager#lmv-docs-export
     */
    public function export(string $as = 'csv', ?string $filename = null, array $columns = ['*']): bool 
    {
        $filename ??= $this->table;
        $as = strtolower($as);

        if(!in_array($as, ['csv', 'json'], true)){
            throw new DatabaseException("Unsupported export format: {$as}. Allowed formats: [csv, json]");
        }

        $directory = Luminova::root('writeable/tmp/');

        if (!make_dir($directory)) {
            return false;
        }

        $count = 0;
        $filepath = $directory . $filename . '.' . $as;
        $handle = fopen($filepath, 'w');

        if (!$handle) {
            throw new DatabaseException("Failed to open file for writing: $filepath");
        }

        $columns = ($columns === ['*'])  ? '*' : implode(", ", $columns);
        $values = $this->db->query("SELECT {$columns} FROM {$this->table}")
            ->fetch(RETURN_ALL, FETCH_ASSOC);

        if (!empty($values)) {
            if($as === 'csv'){
                $headerWritten = false;
                foreach ($values as $row) {
                    if (!$headerWritten) {
                        fputcsv($handle, array_keys($row));
                        $headerWritten = true;
                    }

                    if(fputcsv($handle, $row)){
                        $count++;
                    }
                }
            }else{
                if(fwrite($handle, json_encode($values))){
                    $count++;
                }
            }

            if($count > 0){
                $dl = new Downloader($filepath, $filename);

                if($dl->download()){
                    $count++;
                }

                $dl->deleteSourceFile();
                $dl->close();
            }
        }

        fclose($handle);
        unlink($filepath);

        return $count > 0;
    }

    /**
     * Backup the database.
     * 
     * @param string|null $filename Filename for the backup.
     * @param bool $forTable Whether to create a backup for the specified table or the entire database (default: false).
     * 
     * @throws DatabaseException If unable to create backup directory or backup fails.
     * @return bool Returns true on success, false on failure.
     */
    public function backup(?string $filename = null, bool $forTable = false): bool 
    {
        $filename ??= ($forTable  ? $this->table : bin2hex(random_bytes(4)));
        $directory = Luminova::root('writeable/backups');

        if (!make_dir($directory)) {
            return false;
        }

        return $forTable 
            ? $this->backupDatabaseTable($filename, $directory) 
            : $this->backupDatabase($filename, $directory);
    }

    /**
     * Create a backup for database table.
     * 
     * @param string $filename The backup filename.
     * @param string $directory The backup directory.
     * 
     * @return bool Return true if the backup was created successfully, false otherwise.
     */
    private function backupDatabaseTable(string $filename, string $directory): bool
    {
        $filepath = $directory . $filename . '-' . date('d-m-Y-h-i-sa') . '-tbl.sql';
        $handle = fopen($filepath, 'w');

        if (!$handle) {
            throw new DatabaseException("Failed to open file for writing backup: $filepath");
        }

        $this->writeTableStructure($handle, $this->table);

        fflush($handle);
        fsync($handle);
        fclose($handle);

        if ($dir = @fopen($directory, 'r')) {
            fsync($dir);
            fclose($dir);
        }
        
        return true;
    }

    /**
     * Create a backup for database.
     * 
     * @param string $filename The backup filename.
     * @param string $directory The backup directory.
     * 
     * @return bool Return true if the backup was created successfully, false otherwise.
     */
    private function backupDatabase(string $filename, string $directory): bool
    {
        $var = (Runtime::isProduction() ? 'database' : 'database.development');
        $database = Env::get("{$var}.name");
        $filepath = $directory . $filename . '-' . date('d-m-Y-h-i-sa') . '-db.sql';
        $handle = fopen($filepath, 'w');

        if (!$handle) {
            throw new DatabaseException(
                "Failed to open file for writing backup: {$filepath}"
            );
        }

        $structure = $this->db->query("SHOW CREATE DATABASE {$database}")
            ->fetch(RETURN_ALL, FETCH_ASSOC)['Create Database'];

        fwrite($handle, "-- Database structure\n\n");
        fwrite($handle, "$structure;\n\n");

        $tables = $this->db->query("SHOW FULL TABLES WHERE Table_Type = 'BASE TABLE'")
            ->fetch(RETURN_ALL, FETCH_COLUMN);

        foreach ($tables as $table) {
            $this->writeTableStructure($handle, $table);
        }

        $this->writeTriggers($handle);

        fflush($handle);
        fsync($handle);
        fclose($handle);

        if ($dir = @fopen($directory, 'r')) {
            fsync($dir);
            fclose($dir);
        }

        return true;
    }

    /**
     * Write datable triggers.
     * 
     * @param resource $handle The resource handler.
     * 
     * @return void
     */
    private function writeTriggers($handle): void
    {
        if ($handle && $this->db instanceof DatabaseDriverInterface) {
            $triggers = $this->db->query("SHOW TRIGGERS")
                ->fetch(RETURN_ALL, FETCH_ASSOC);

            if (!empty($triggers)) {
                fwrite($handle, "-- Triggers\n\n");
                foreach ($triggers as $trigger) {
                    fwrite($handle, "DELIMITER //\n");
                    fwrite($handle, $trigger['SQL Original Statement']);
                    fwrite($handle, "//\n\n");
                    fwrite($handle, "DELIMITER ;\n\n");
                }
            }
        }
    }

    /**
     * Write datable table structures.
     * 
     * @param resource $handle The resource handler.
     * @param string $table The name of the database table name.
     * 
     * @return void
     */
    private function writeTableStructure($handle, string $table): void
    {
        if ($handle && $this->db instanceof DatabaseDriverInterface) {
            $tableStructure = $this->db->query("SHOW CREATE TABLE {$table}")
                ->fetch(RETURN_NEXT, FETCH_ASSOC)['Create Table'];

            fwrite($handle, "-- Table structure for {$table}\n\n");
            fwrite($handle, "$tableStructure;\n\n");

            $rows = $this->db->query("SELECT * FROM {$table}")
                    ->fetch(RETURN_ALL, FETCH_ASSOC);

            if ($rows) {
                fwrite($handle, "-- Data for {$table}\n\n");
                foreach ($rows as $row) {
                    $escaped = array_map(
                        fn($v) => is_null($v)
                            ? 'NULL'
                            : (is_string($v) ? "'" . addslashes($v) . "'" : $v),
                        $row
                    );

                    fwrite(
                        $handle,
                        "INSERT INTO {$table} VALUES (" . implode(', ', $escaped) . ");\n"
                    );
                }
                fwrite($handle, "\n");
            }
        }
    }
}