<?php

namespace App\Services;

use App\Models\DatabaseBackup;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;
use ZipArchive;

class DatabaseRestoreService
{
    public const MAX_UNCOMPRESSED_BYTES = 209715200; // 200 MB

    /**
     * Inspect, decrypt (if ZIP-protected), and extract valid SQL statements from a backup archive.
     *
     * @return array{sql: string, statements: list<string>, was_protected: bool, entry_name: string}
     */
    public function extractSqlFromArchive(
        string $archivePath,
        string $originalName,
        ?string $archivePassword = null
    ): array {
        if (!is_file($archivePath) || !is_readable($archivePath)) {
            throw new RuntimeException('Backup file could not be read on disk.');
        }

        $lowerName = mb_strtolower($originalName);
        $wasProtected = false;
        $entryName = basename($originalName);

        if (str_ends_with($lowerName, '.zip') || $this->looksLikeZip($archivePath)) {
            [$sql, $wasProtected, $entryName] = $this->readSqlFromZip($archivePath, $archivePassword);
        } elseif (str_ends_with($lowerName, '.gz') || $this->looksLikeGzip($archivePath)) {
            $sql = $this->readSqlFromGzip($archivePath);
        } elseif (str_ends_with($lowerName, '.sql')) {
            $size = (int) filesize($archivePath);
            if ($size > self::MAX_UNCOMPRESSED_BYTES) {
                throw new RuntimeException('SQL backup exceeds the 200 MB safety size limit.');
            }
            $sql = (string) file_get_contents($archivePath);
        } else {
            throw new RuntimeException('Unsupported backup format. Upload a protected .zip, .sql.gz, or .sql file.');
        }

        // Strip UTF-8 BOM if present
        $sql = preg_replace('/^\xEF\xBB\xBF/', '', $sql) ?? $sql;

        if (trim($sql) === '' || !preg_match('/\b(CREATE\s+TABLE|INSERT\s+INTO|DROP\s+TABLE|PRAGMA|SET\s+)/i', $sql)) {
            throw new RuntimeException('The selected archive does not contain valid SQL restore statements.');
        }

        $statements = $this->splitSqlStatements($sql);
        if (empty($statements)) {
            throw new RuntimeException('No executable SQL statements were found inside the backup file.');
        }

        return [
            'sql' => $sql,
            'statements' => $statements,
            'was_protected' => $wasProtected,
            'entry_name' => $entryName,
        ];
    }

    /**
     * Restore the active database connection from an archive after creating a pre-restore safety snapshot.
     *
     * @return array{statements_executed: int, was_protected: bool, entry_name: string, pre_restore_file: ?string, converted_from: ?string, tables_restored: ?int, rows_restored: ?int}
     */
    public function restoreFromArchive(
        string $archivePath,
        string $originalName,
        ?string $archivePassword,
        int $adminUserId,
        DatabaseBackupService $backupService,
        ?DatabaseBackup $sourceRecord = null,
        bool $createSafetySnapshot = true
    ): array {
        @set_time_limit(300);

        $extracted = $this->extractSqlFromArchive($archivePath, $originalName, $archivePassword);
        $statements = $extracted['statements'];

        $connectionName = (string) config('database.default');
        $connection = DB::connection($connectionName);
        $pdo = $connection->getPdo();
        $driver = (string) $connection->getDriverName();

        $converter = new MySqlDumpToSqliteConverter();
        $isMySqlToSqlite = $driver === 'sqlite' && $converter->isMySqlDump($extracted['sql'], $statements);
        $isSqliteToMySql = in_array($driver, ['mysql', 'mariadb'], true) && $converter->isSqliteDump($extracted['sql'], $statements);

        if ($isSqliteToMySql) {
            throw new RuntimeException(
                'This backup archive is a SQLite dump and cannot be restored directly into MySQL/MariaDB. Upload a MySQL backup archive for this database.'
            );
        }

        $parsedMySql = null;
        $sqliteSchemas = null;
        if ($isMySqlToSqlite) {
            $parsedMySql = $converter->parseDump($statements);
            $sqliteSchemas = $converter->inspectAndValidateTargetSchema($pdo, $parsedMySql);
        }

        $preRestoreFile = null;
        if ($createSafetySnapshot) {
            $preSnapshot = $backupService->runBackup('pre_restore', $adminUserId, true);
            if ($preSnapshot->status === 'failed') {
                throw new RuntimeException('Restore aborted because the pre-restore safety snapshot failed.');
            }
            $preRestoreFile = $preSnapshot->file_name;
        }

        $convertedFrom = null;
        $tablesRestored = null;
        $rowsRestored = null;
        $statementsExecuted = count($statements);

        if ($isMySqlToSqlite && $parsedMySql !== null && $sqliteSchemas !== null) {
            $result = $converter->restoreParsedIntoSqlite($pdo, $parsedMySql, $sqliteSchemas);
            $convertedFrom = 'mysql';
            $tablesRestored = $result['tables_restored'];
            $rowsRestored = $result['rows_restored'];
            $statementsExecuted = $result['statements_executed'];
        } else {
            $this->executeRestoreStatements($pdo, $driver, $statements);
        }

        Cache::flush();

        if ($sourceRecord) {
            $restoredRow = DatabaseBackup::find($sourceRecord->id);
            if ($restoredRow) {
                $restoredRow->update([
                    'restored_at' => now(),
                    'restored_by' => $adminUserId,
                ]);
            }
        }

        $auditDetail = $convertedFrom === 'mysql'
            ? "MySQL dump converted & restored into SQLite: {$rowsRestored} row(s) across {$tablesRestored} table(s)"
            : "{$statementsExecuted} SQL statements";

        AuditService::log(
            'backup.restored',
            'DatabaseBackup',
            $sourceRecord?->id,
            "Database restored from '{$originalName}' ({$extracted['entry_name']}, {$auditDetail}"
                .($preRestoreFile ? ", pre-restore safety snapshot: {$preRestoreFile}" : '')
                .')'
        );

        return [
            'statements_executed' => $statementsExecuted,
            'was_protected' => $extracted['was_protected'],
            'entry_name' => $extracted['entry_name'],
            'pre_restore_file' => $preRestoreFile,
            'converted_from' => $convertedFrom,
            'tables_restored' => $tablesRestored,
            'rows_restored' => $rowsRestored,
        ];
    }

    /**
     * @return array{0: string, 1: bool, 2: string}
     */
    private function readSqlFromZip(string $zipPath, ?string $password): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ZipArchive extension is required to read encrypted ZIP backups.');
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('Unable to open ZIP backup archive. File may be corrupted.');
        }

        try {
            $targetIndex = null;
            $targetStat = null;

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if (!is_array($stat)) {
                    continue;
                }

                $name = (string) ($stat['name'] ?? '');
                if ($name === '' || str_ends_with($name, '/')) {
                    continue;
                }

                if (str_contains($name, '..') || str_starts_with($name, '/') || str_starts_with($name, '\\')) {
                    throw new RuntimeException('Unsafe path entry detected inside ZIP archive.');
                }

                $lower = mb_strtolower($name);
                if (str_ends_with($lower, '.sql') || str_ends_with($lower, '.sql.gz')) {
                    $targetIndex = $i;
                    $targetStat = $stat;
                    break;
                }
            }

            if ($targetIndex === null || $targetStat === null) {
                throw new RuntimeException('No .sql or .sql.gz dump was found inside the ZIP archive.');
            }

            if ((int) ($targetStat['size'] ?? 0) > self::MAX_UNCOMPRESSED_BYTES) {
                throw new RuntimeException('Extracted backup SQL exceeds the 200 MB safety limit.');
            }

            $entryName = basename((string) $targetStat['name']);
            $isEncrypted = ((int) ($targetStat['encryption_method'] ?? 0)) > 0;
            $trimmedPassword = trim((string) $password);

            if ($isEncrypted) {
                if ($trimmedPassword === '') {
                    throw new RuntimeException('This backup file is password-protected. Enter the Backup Archive Password.');
                }
                $zip->setPassword($trimmedPassword);
            }

            $stream = @$zip->getStreamIndex($targetIndex);
            if ($stream === false) {
                throw new RuntimeException(
                    $isEncrypted
                        ? 'Incorrect backup archive password or corrupted encrypted ZIP file.'
                        : 'Unable to extract SQL content from ZIP archive.'
                );
            }

            $raw = '';
            $readBytes = 0;
            try {
                while (!feof($stream)) {
                    $chunk = fread($stream, 65536);
                    if ($chunk === false) {
                        break;
                    }
                    $readBytes += strlen($chunk);
                    if ($readBytes > self::MAX_UNCOMPRESSED_BYTES) {
                        throw new RuntimeException('Extracted backup SQL exceeds the 200 MB safety limit.');
                    }
                    $raw .= $chunk;
                }
            } finally {
                fclose($stream);
            }

            if ($raw === '') {
                throw new RuntimeException(
                    $isEncrypted
                        ? 'Incorrect backup archive password or corrupted encrypted ZIP file.'
                        : 'Unable to extract SQL content from ZIP archive.'
                );
            }

            if (str_ends_with(mb_strtolower($entryName), '.sql.gz')) {
                $decoded = @gzdecode($raw, self::MAX_UNCOMPRESSED_BYTES);
                if ($decoded === false) {
                    throw new RuntimeException(
                        $isEncrypted
                            ? 'Incorrect backup archive password or compressed SQL entry exceeds the 200 MB safety limit.'
                            : 'Failed decompressing .sql.gz entry inside ZIP archive (or exceeds the 200 MB limit).'
                    );
                }
                $raw = $decoded;
            }

            return [$raw, $isEncrypted, $entryName];
        } finally {
            $zip->close();
        }
    }

    private function readSqlFromGzip(string $gzPath): string
    {
        $gz = @gzopen($gzPath, 'rb');
        if ($gz === false) {
            throw new RuntimeException('Unable to open compressed .sql.gz archive.');
        }

        $sql = '';
        try {
            while (!gzeof($gz)) {
                $chunk = @gzread($gz, 65536);
                if ($chunk === false) {
                    throw new RuntimeException('Corrupted gzip data encountered while reading backup.');
                }
                $sql .= $chunk;
                if (strlen($sql) > self::MAX_UNCOMPRESSED_BYTES) {
                    throw new RuntimeException('Decompressed SQL backup exceeds the 200 MB safety limit.');
                }
            }
        } finally {
            @gzclose($gz);
        }

        return $sql;
    }

    /**
     * Execute parsed SQL statements safely across SQLite, MySQL/MariaDB, and PostgreSQL.
     *
     * @param  list<string>  $statements
     */
    private function executeRestoreStatements(PDO $pdo, string $driver, array $statements): void
    {
        if ($driver === 'sqlite') {
            $alreadyInTransaction = $pdo->inTransaction();
            $startedTransaction = false;

            if ($alreadyInTransaction) {
                $pdo->exec('PRAGMA defer_foreign_keys = ON');
            } else {
                $pdo->exec('PRAGMA foreign_keys = OFF');
                $pdo->beginTransaction();
                $startedTransaction = true;
            }

            try {
                foreach ($statements as $stmt) {
                    if ($this->isTransactionControlStatement($stmt) || $this->isSqliteForeignKeyPragma($stmt)) {
                        continue;
                    }
                    $pdo->exec($stmt);
                }

                if ($startedTransaction && $pdo->inTransaction()) {
                    $pdo->commit();
                }
            } catch (\Throwable $e) {
                if ($startedTransaction && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw new RuntimeException('Database restore failed: '.$e->getMessage(), 0, $e);
            } finally {
                if (!$alreadyInTransaction) {
                    @$pdo->exec('PRAGMA foreign_keys = ON');
                }
            }

            return;
        }

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
            try {
                foreach ($statements as $stmt) {
                    if ($this->isTransactionControlStatement($stmt)) {
                        continue;
                    }
                    $pdo->exec($stmt);
                }
            } catch (\Throwable $e) {
                throw new RuntimeException('Database restore failed: '.$e->getMessage(), 0, $e);
            } finally {
                @$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            }

            return;
        }

        foreach ($statements as $stmt) {
            if ($this->isTransactionControlStatement($stmt)) {
                continue;
            }
            $pdo->exec($stmt);
        }
    }

    /**
     * Split SQL text into individual statements while respecting quotes and comments.
     *
     * @return list<string>
     */
    public function splitSqlStatements(string $sql): array
    {
        $statements = [];
        $current = '';
        $len = strlen($sql);

        $inSingle = false;
        $inDouble = false;
        $inBacktick = false;
        $inLineComment = false;
        $inBlockComment = false;

        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            $next = ($i + 1 < $len) ? $sql[$i + 1] : '';

            if ($inLineComment) {
                if ($ch === "\n") {
                    $inLineComment = false;
                    $current .= $ch;
                }
                continue;
            }

            if ($inBlockComment) {
                if ($ch === '*' && $next === '/') {
                    $inBlockComment = false;
                    $i++;
                }
                continue;
            }

            if ($inSingle) {
                $current .= $ch;
                if ($ch === '\\' && $next !== '') {
                    $current .= $next;
                    $i++;
                    continue;
                }
                if ($ch === "'") {
                    if ($next === "'") {
                        $current .= $next;
                        $i++;
                    } else {
                        $inSingle = false;
                    }
                }
                continue;
            }

            if ($inDouble) {
                $current .= $ch;
                if ($ch === '"') {
                    if ($next === '"') {
                        $current .= $next;
                        $i++;
                    } else {
                        $inDouble = false;
                    }
                }
                continue;
            }

            if ($inBacktick) {
                $current .= $ch;
                if ($ch === '`') {
                    if ($next === '`') {
                        $current .= $next;
                        $i++;
                    } else {
                        $inBacktick = false;
                    }
                }
                continue;
            }

            // Outside quotes & comments
            if ($ch === '-' && $next === '-' && ($i + 2 >= $len || $sql[$i + 2] === ' ' || $sql[$i + 2] === "\t" || $sql[$i + 2] === "\r" || $sql[$i + 2] === "\n")) {
                $inLineComment = true;
                $i++;
                continue;
            }

            if ($ch === '#') {
                $inLineComment = true;
                continue;
            }

            if ($ch === '/' && $next === '*') {
                $inBlockComment = true;
                $i++;
                continue;
            }

            if ($ch === "'") {
                $inSingle = true;
                $current .= $ch;
                continue;
            }

            if ($ch === '"') {
                $inDouble = true;
                $current .= $ch;
                continue;
            }

            if ($ch === '`') {
                $inBacktick = true;
                $current .= $ch;
                continue;
            }

            if ($ch === ';') {
                $trimmed = trim($current);
                if ($trimmed !== '') {
                    $statements[] = $trimmed;
                }
                $current = '';
                continue;
            }

            $current .= $ch;
        }

        $tail = trim($current);
        if ($tail !== '') {
            $statements[] = $tail;
        }

        return $statements;
    }

    private function isTransactionControlStatement(string $stmt): bool
    {
        return (bool) preg_match('/^(BEGIN(\s+TRANSACTION)?|START\s+TRANSACTION|COMMIT|ROLLBACK)$/i', trim($stmt));
    }

    private function isSqliteForeignKeyPragma(string $stmt): bool
    {
        return (bool) preg_match('/^PRAGMA\s+foreign_keys\s*=/i', trim($stmt));
    }

    private function looksLikeZip(string $path): bool
    {
        $fh = @fopen($path, 'rb');
        if (!$fh) {
            return false;
        }
        $magic = fread($fh, 4);
        fclose($fh);

        return str_starts_with((string) $magic, 'PK');
    }

    private function looksLikeGzip(string $path): bool
    {
        $fh = @fopen($path, 'rb');
        if (!$fh) {
            return false;
        }
        $magic = fread($fh, 2);
        fclose($fh);

        return $magic === "\x1f\x8b";
    }
}
