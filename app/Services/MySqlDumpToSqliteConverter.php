<?php

namespace App\Services;

use PDO;
use RuntimeException;

class MySqlDumpToSqliteConverter
{
    /**
     * Detect whether SQL statements or header text represent a MySQL / MariaDB dump.
     *
     * @param  list<string>  $statements
     */
    public function isMySqlDump(string $rawSql, array $statements = []): bool
    {
        if (preg_match('/^--\s*(?:Guru Hospital Database Backup\s*\(MySQL|MySQL dump|MariaDB dump|phpMyAdmin SQL Dump)/mi', $rawSql)) {
            return true;
        }

        foreach ($statements as $stmt) {
            $trimmed = ltrim($stmt);
            if (preg_match('/^SET\s+(?:NAMES|FOREIGN_KEY_CHECKS|SQL_MODE|CHARACTER_SET_CLIENT|CHARACTER_SET_RESULTS|COLLATION_CONNECTION|TIME_ZONE|UNIQUE_CHECKS|AUTOCOMMIT)\b/i', $trimmed)) {
                return true;
            }
            if (preg_match('/^(?:LOCK|UNLOCK)\s+TABLES\b/i', $trimmed)) {
                return true;
            }
            if (preg_match('/^CREATE\s+TABLE\b.*\b(?:AUTO_INCREMENT|ENGINE\s*=|DEFAULT\s+CHARSET\s*=|COLLATE\s*=\s*utf8|UNSIGNED)\b/is', $trimmed)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Detect whether SQL statements or header text represent a SQLite dump.
     *
     * @param  list<string>  $statements
     */
    public function isSqliteDump(string $rawSql, array $statements = []): bool
    {
        if (preg_match('/^--\s*Guru Hospital Database Backup\s*\(SQLite/mi', $rawSql)) {
            return true;
        }

        foreach ($statements as $stmt) {
            $trimmed = ltrim($stmt);
            if (preg_match('/^PRAGMA\s+(?:foreign_keys|journal_mode|synchronous|encoding)\s*=/i', $trimmed)) {
                return true;
            }
            if (preg_match('/\bINTEGER\s+PRIMARY\s+KEY\s+AUTOINCREMENT\b/i', $trimmed)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Parse a MySQL dump's DDL and INSERT/REPLACE statements into structured table payloads.
     *
     * @param  list<string>  $statements
     * @return array{
     *     tables_to_clear: list<string>,
     *     table_columns: array<string, list<string>>,
     *     inserts: list<array{table: string, columns: list<string>, rows: list<list<array{value: mixed, is_blob: bool}>>}>,
     *     non_empty_tables: list<string>
     * }
     */
    public function parseDump(array $statements): array
    {
        $tablesToClear = [];
        $tableColumns = [];
        $inserts = [];
        $nonEmptyTables = [];

        foreach ($statements as $stmt) {
            $trimmed = trim($stmt);
            if ($trimmed === '') {
                continue;
            }

            if (preg_match('/^DROP\s+TABLE\s+(?:IF\s+EXISTS\s+)?(?:`[^`]+`\.)?`?([A-Za-z0-9_]+)`?/i', $trimmed, $m)) {
                $tablesToClear[$m[1]] = $m[1];
                continue;
            }

            if (preg_match('/^TRUNCATE\s+(?:TABLE\s+)?(?:`[^`]+`\.)?`?([A-Za-z0-9_]+)`?/i', $trimmed, $m)) {
                $tablesToClear[$m[1]] = $m[1];
                continue;
            }

            if (preg_match('/^CREATE\s+TABLE\b/i', $trimmed)) {
                $parsedCreate = $this->parseCreateTableColumns($trimmed);
                if ($parsedCreate !== null) {
                    [$tbl, $cols] = $parsedCreate;
                    $tableColumns[$tbl] = $cols;
                    $tablesToClear[$tbl] = $tbl;
                }
                continue;
            }

            if (preg_match('/^(?:INSERT|REPLACE)\b/i', $trimmed)) {
                $parsedInsert = $this->parseInsertStatement($trimmed, $tableColumns);
                if ($parsedInsert !== null && !empty($parsedInsert['rows'])) {
                    $tbl = $parsedInsert['table'];
                    $tablesToClear[$tbl] = $tbl;
                    $nonEmptyTables[$tbl] = $tbl;
                    $inserts[] = $parsedInsert;
                }
                continue;
            }

            // Skip MySQL-specific statements (SET, LOCK/UNLOCK TABLES, ALTER TABLE ... KEYS, DROP/CREATE VIEW, etc.)
        }

        return [
            'tables_to_clear' => array_values($tablesToClear),
            'table_columns' => $tableColumns,
            'inserts' => $inserts,
            'non_empty_tables' => array_values($nonEmptyTables),
        ];
    }

    /**
     * Validate that every non-empty table in the parsed MySQL dump exists in the target SQLite database.
     *
     * @param  array{tables_to_clear: list<string>, table_columns: array<string, list<string>>, inserts: list<array{table: string, columns: list<string>, rows: list<list<array{value: mixed, is_blob: bool}>>}>, non_empty_tables: list<string>}  $parsed
     * @return array<string, list<string>>
     */
    public function inspectAndValidateTargetSchema(PDO $pdo, array $parsed): array
    {
        $sqliteTables = $this->loadSqliteTableSchemas($pdo);

        $missing = [];
        foreach ($parsed['non_empty_tables'] as $table) {
            if (!isset($sqliteTables[$table])) {
                $missing[] = $table;
            }
        }

        if (!empty($missing)) {
            $list = implode(', ', array_slice($missing, 0, 12));
            if (count($missing) > 12) {
                $list .= ' (+'.(count($missing) - 12).' more)';
            }

            throw new RuntimeException(
                "Cannot restore MySQL backup into SQLite because target table(s) are missing: {$list}. Run 'php artisan migrate' locally and try again."
            );
        }

        if (empty($parsed['inserts']) && empty($parsed['tables_to_clear'])) {
            throw new RuntimeException('No restorable MySQL table data was found in the selected backup file.');
        }

        return $sqliteTables;
    }

    /**
     * Restore parsed MySQL dump data into an existing SQLite database schema using parameterized inserts.
     *
     * @param  array{tables_to_clear: list<string>, table_columns: array<string, list<string>>, inserts: list<array{table: string, columns: list<string>, rows: list<list<array{value: mixed, is_blob: bool}>>}>, non_empty_tables: list<string>}  $parsed
     * @param  array<string, list<string>>  $sqliteTables
     * @return array{tables_restored: int, rows_restored: int, statements_executed: int}
     */
    public function restoreParsedIntoSqlite(PDO $pdo, array $parsed, array $sqliteTables): array
    {
        $alreadyInTransaction = $pdo->inTransaction();
        $startedTransaction = false;

        if ($alreadyInTransaction) {
            $pdo->exec('PRAGMA defer_foreign_keys = ON');
        } else {
            $pdo->exec('PRAGMA foreign_keys = OFF');
            $pdo->beginTransaction();
            $startedTransaction = true;
        }

        $tablesCleared = [];
        $rowsRestored = 0;
        $statementsExecuted = 0;
        $stmtCache = [];

        try {
            // Clear existing rows for every table present in both the dump and the SQLite schema
            foreach ($parsed['tables_to_clear'] as $table) {
                if (!isset($sqliteTables[$table]) || str_starts_with($table, 'sqlite_')) {
                    continue;
                }
                $quotedTable = $this->quoteSqliteIdent($table);
                $pdo->exec("DELETE FROM {$quotedTable}");
                $tablesCleared[$table] = true;
                $statementsExecuted++;
            }

            foreach ($parsed['inserts'] as $insert) {
                $table = $insert['table'];
                if (!isset($sqliteTables[$table]) || str_starts_with($table, 'sqlite_')) {
                    continue;
                }

                $targetColSet = array_flip($sqliteTables[$table]);
                $mappedIndices = [];
                $mappedCols = [];

                foreach ($insert['columns'] as $idx => $colName) {
                    if (isset($targetColSet[$colName])) {
                        $mappedIndices[] = $idx;
                        $mappedCols[] = $colName;
                    }
                }

                if (empty($mappedCols)) {
                    throw new RuntimeException(
                        "Cannot map MySQL columns for table '{$table}' into the target SQLite schema."
                    );
                }

                $cacheKey = $table.'::'.implode(',', $mappedCols);
                if (!isset($stmtCache[$cacheKey])) {
                    $quotedTable = $this->quoteSqliteIdent($table);
                    $quotedCols = implode(', ', array_map([$this, 'quoteSqliteIdent'], $mappedCols));
                    $placeholders = implode(', ', array_fill(0, count($mappedCols), '?'));
                    $stmtCache[$cacheKey] = $pdo->prepare(
                        "INSERT INTO {$quotedTable} ({$quotedCols}) VALUES ({$placeholders})"
                    );
                }

                $prepared = $stmtCache[$cacheKey];
                $colCount = count($mappedIndices);

                foreach ($insert['rows'] as $row) {
                    if (count($row) < max($mappedIndices) + 1) {
                        throw new RuntimeException(
                            "Column count mismatch while importing row into SQLite table '{$table}'."
                        );
                    }

                    for ($p = 0; $p < $colCount; $p++) {
                        $cell = $row[$mappedIndices[$p]];
                        $paramIdx = $p + 1;
                        if ($cell['value'] === null) {
                            $prepared->bindValue($paramIdx, null, PDO::PARAM_NULL);
                        } elseif ($cell['is_blob']) {
                            $prepared->bindValue($paramIdx, $cell['value'], PDO::PARAM_LOB);
                        } elseif (is_int($cell['value'])) {
                            $prepared->bindValue($paramIdx, $cell['value'], PDO::PARAM_INT);
                        } else {
                            $prepared->bindValue($paramIdx, (string) $cell['value'], PDO::PARAM_STR);
                        }
                    }

                    $prepared->execute();
                    $rowsRestored++;
                    $statementsExecuted++;
                }
            }

            $this->syncSqliteSequences($pdo, array_keys($tablesCleared));

            if ($startedTransaction && $pdo->inTransaction()) {
                $pdo->commit();
            }

            return [
                'tables_restored' => count($tablesCleared),
                'rows_restored' => $rowsRestored,
                'statements_executed' => $statementsExecuted,
            ];
        } catch (\Throwable $e) {
            if ($startedTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e instanceof RuntimeException) {
                throw $e;
            }
            throw new RuntimeException('Database restore failed: '.$e->getMessage(), 0, $e);
        } finally {
            if (!$alreadyInTransaction) {
                @$pdo->exec('PRAGMA foreign_keys = ON');
            }
        }
    }

    /**
     * @return array<string, list<string>>
     */
    private function loadSqliteTableSchemas(PDO $pdo): array
    {
        $stmt = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'");
        $tables = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN, 0) : [];
        $schemas = [];

        foreach ($tables as $table) {
            $tableName = (string) $table;
            $infoStmt = $pdo->query('PRAGMA table_info('.$this->quoteSqliteIdent($tableName).')');
            $cols = [];
            if ($infoStmt) {
                foreach ($infoStmt->fetchAll(PDO::FETCH_ASSOC) as $colInfo) {
                    $cols[] = (string) $colInfo['name'];
                }
            }
            $schemas[$tableName] = $cols;
        }

        return $schemas;
    }

    /**
     * @param  list<string>  $tables
     */
    private function syncSqliteSequences(PDO $pdo, array $tables): void
    {
        $hasSeqTable = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'sqlite_sequence'")->fetchColumn();
        if (!$hasSeqTable) {
            return;
        }

        $checkStmt = $pdo->prepare('SELECT 1 FROM sqlite_sequence WHERE name = ?');
        $updateStmt = $pdo->prepare('UPDATE sqlite_sequence SET seq = ? WHERE name = ?');

        foreach ($tables as $table) {
            $checkStmt->execute([$table]);
            if (!$checkStmt->fetchColumn()) {
                continue;
            }
            $quotedTable = $this->quoteSqliteIdent($table);
            $maxRowId = (int) ($pdo->query("SELECT COALESCE(MAX(rowid), 0) FROM {$quotedTable}")->fetchColumn() ?: 0);
            $updateStmt->execute([$maxRowId, $table]);
        }
    }

    /**
     * Extract table name and ordered column list from a MySQL CREATE TABLE statement.
     *
     * @return array{0: string, 1: list<string>}|null
     */
    public function parseCreateTableColumns(string $stmt): ?array
    {
        if (!preg_match('/^CREATE\s+(?:TEMPORARY\s+)?TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?(?:`[^`]+`\.)?`?([A-Za-z0-9_]+)`?\s*\(/i', $stmt, $m, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $table = $m[1][0];
        $openParenPos = strpos($stmt, '(', $m[0][1]);
        if ($openParenPos === false) {
            return null;
        }

        $closeParenPos = $this->findMatchingParen($stmt, $openParenPos);
        if ($closeParenPos === false) {
            return null;
        }

        $body = substr($stmt, $openParenPos + 1, $closeParenPos - $openParenPos - 1);
        $entries = $this->splitTopLevelCommaList($body);
        $columns = [];

        foreach ($entries as $entry) {
            $entry = trim($entry);
            if ($entry === '') {
                continue;
            }

            if (preg_match('/^(?:PRIMARY\s+KEY|UNIQUE(?:\s+(?:KEY|INDEX))?|KEY|INDEX|FULLTEXT|SPATIAL|CONSTRAINT|FOREIGN\s+KEY|CHECK)\b/i', $entry)) {
                continue;
            }

            if (preg_match('/^`((?:``|[^`])+)`/', $entry, $cm)) {
                $columns[] = str_replace('``', '`', $cm[1]);
            } elseif (preg_match('/^"((?:""|[^"])+)"/', $entry, $cm)) {
                $columns[] = str_replace('""', '"', $cm[1]);
            } elseif (preg_match('/^([A-Za-z0-9_]+)/', $entry, $cm)) {
                $columns[] = $cm[1];
            }
        }

        return !empty($columns) ? [$table, $columns] : null;
    }

    /**
     * Parse a MySQL INSERT or REPLACE statement into table name, columns, and typed row cells.
     *
     * @param  array<string, list<string>>  $tableColumns
     * @return array{table: string, columns: list<string>, rows: list<list<array{value: mixed, is_blob: bool}>>}|null
     */
    public function parseInsertStatement(string $stmt, array $tableColumns): ?array
    {
        if (!preg_match('/^(?:INSERT|REPLACE)(?:\s+(?:LOW_PRIORITY|DELAYED|HIGH_PRIORITY))?(?:\s+IGNORE)?(?:\s+INTO)?\s+(?:`[^`]+`\.)?`?([A-Za-z0-9_]+)`?/i', $stmt, $m, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $table = $m[1][0];
        $pos = $m[0][1] + strlen($m[0][0]);
        $len = strlen($stmt);

        while ($pos < $len && ctype_space($stmt[$pos])) {
            $pos++;
        }

        $columns = null;
        if ($pos < $len && $stmt[$pos] === '(') {
            $closeCols = $this->findMatchingParen($stmt, $pos);
            if ($closeCols === false) {
                throw new RuntimeException("Malformed column list in INSERT statement for table '{$table}'.");
            }
            $colListStr = substr($stmt, $pos + 1, $closeCols - $pos - 1);
            $columns = [];
            foreach ($this->splitTopLevelCommaList($colListStr) as $rawCol) {
                $rawCol = trim($rawCol);
                if (preg_match('/^`((?:``|[^`])+)`$/', $rawCol, $cm)) {
                    $columns[] = str_replace('``', '`', $cm[1]);
                } elseif (preg_match('/^"((?:""|[^"])+)"$/', $rawCol, $cm)) {
                    $columns[] = str_replace('""', '"', $cm[1]);
                } else {
                    $columns[] = trim($rawCol, "`\" \t\r\n");
                }
            }
            $pos = $closeCols + 1;
            while ($pos < $len && ctype_space($stmt[$pos])) {
                $pos++;
            }
        }

        if (!preg_match('/^(?:VALUES|VALUE)\b/i', substr($stmt, $pos), $vm)) {
            return null;
        }

        if ($columns === null) {
            $columns = $tableColumns[$table] ?? null;
            if ($columns === null) {
                throw new RuntimeException(
                    "MySQL INSERT for table '{$table}' omits column names and no matching CREATE TABLE definition was found in the backup."
                );
            }
        }

        $valuesOffset = $pos + strlen($vm[0]);
        $valuesBody = substr($stmt, $valuesOffset);
        $rows = $this->parseValuesTuples($valuesBody, $table);

        return [
            'table' => $table,
            'columns' => $columns,
            'rows' => $rows,
        ];
    }

    /**
     * @return list<list<array{value: mixed, is_blob: bool}>>
     */
    private function parseValuesTuples(string $valuesBody, string $table): array
    {
        $rows = [];
        $len = strlen($valuesBody);
        $pos = 0;

        while ($pos < $len) {
            while ($pos < $len && (ctype_space($valuesBody[$pos]) || $valuesBody[$pos] === ',')) {
                $pos++;
            }
            if ($pos >= $len) {
                break;
            }
            if ($valuesBody[$pos] !== '(') {
                // Stop on trailing MySQL clauses such as ON DUPLICATE KEY UPDATE
                break;
            }

            $closeParen = $this->findMatchingParen($valuesBody, $pos);
            if ($closeParen === false) {
                throw new RuntimeException("Malformed VALUES tuple in INSERT statement for table '{$table}'.");
            }

            $tupleBody = substr($valuesBody, $pos + 1, $closeParen - $pos - 1);
            $rawCells = $this->splitTopLevelCommaList($tupleBody);
            $parsedRow = [];
            foreach ($rawCells as $rawCell) {
                $parsedRow[] = $this->decodeMySqlLiteral($rawCell);
            }
            $rows[] = $parsedRow;

            $pos = $closeParen + 1;
        }

        return $rows;
    }

    /**
     * @return array{value: mixed, is_blob: bool}
     */
    private function decodeMySqlLiteral(string $raw): array
    {
        $trimmed = trim($raw);
        if ($trimmed === '' || strcasecmp($trimmed, 'NULL') === 0) {
            return ['value' => null, 'is_blob' => false];
        }

        if (strcasecmp($trimmed, 'TRUE') === 0) {
            return ['value' => 1, 'is_blob' => false];
        }
        if (strcasecmp($trimmed, 'FALSE') === 0) {
            return ['value' => 0, 'is_blob' => false];
        }

        // Handle optional charset introducer such as _binary '...', _utf8mb4'...'
        $isBinaryIntroducer = false;
        if (preg_match('/^_([a-zA-Z0-9]+)\s*(.+)$/s', $trimmed, $im)) {
            $isBinaryIntroducer = strtolower($im[1]) === 'binary';
            $trimmed = trim($im[2]);
        }

        // Hex blob literals: 0xABCD or X'ABCD' / x'ABCD'
        if (preg_match('/^0x([0-9a-fA-F]*)$/', $trimmed, $hm)) {
            $hex = strlen($hm[1]) % 2 === 1 ? '0'.$hm[1] : $hm[1];
            $bin = $hex === '' ? '' : hex2bin($hex);
            return ['value' => $bin === false ? '' : $bin, 'is_blob' => true];
        }
        if (preg_match('/^[xX]\'([0-9a-fA-F]*)\'$/', $trimmed, $hm)) {
            $hex = strlen($hm[1]) % 2 === 1 ? '0'.$hm[1] : $hm[1];
            $bin = $hex === '' ? '' : hex2bin($hex);
            return ['value' => $bin === false ? '' : $bin, 'is_blob' => true];
        }

        // Single-quoted or double-quoted MySQL string literal
        $first = $trimmed[0];
        if (($first === "'" || $first === '"') && str_ends_with($trimmed, $first) && strlen($trimmed) >= 2) {
            $inner = substr($trimmed, 1, -1);
            $decoded = $this->unescapeMySqlString($inner, $first);
            return ['value' => $decoded, 'is_blob' => $isBinaryIntroducer];
        }

        // Integer literal
        if (preg_match('/^-?\d+$/', $trimmed)) {
            return ['value' => (int) $trimmed, 'is_blob' => false];
        }

        // Float / decimal / scientific literal
        if (is_numeric($trimmed)) {
            return ['value' => $trimmed, 'is_blob' => false];
        }

        return ['value' => $trimmed, 'is_blob' => false];
    }

    private function unescapeMySqlString(string $inner, string $quoteChar): string
    {
        $len = strlen($inner);
        $out = '';

        for ($i = 0; $i < $len; $i++) {
            $ch = $inner[$i];
            if ($ch === '\\' && $i + 1 < $len) {
                $next = $inner[++$i];
                $out .= match ($next) {
                    '0' => "\0",
                    'b' => "\x08",
                    'n' => "\n",
                    'r' => "\r",
                    't' => "\t",
                    'Z' => "\x1a",
                    '\\' => '\\',
                    "'" => "'",
                    '"' => '"',
                    default => $next,
                };
                continue;
            }

            if ($ch === $quoteChar && $i + 1 < $len && $inner[$i + 1] === $quoteChar) {
                $out .= $quoteChar;
                $i++;
                continue;
            }

            $out .= $ch;
        }

        return $out;
    }

    private function findMatchingParen(string $str, int $openPos): int|false
    {
        $len = strlen($str);
        $depth = 0;
        $inSingle = false;
        $inDouble = false;
        $inBacktick = false;

        for ($i = $openPos; $i < $len; $i++) {
            $ch = $str[$i];
            $next = $i + 1 < $len ? $str[$i + 1] : '';

            if ($inSingle) {
                if ($ch === '\\' && $next !== '') {
                    $i++;
                } elseif ($ch === "'") {
                    if ($next === "'") {
                        $i++;
                    } else {
                        $inSingle = false;
                    }
                }
                continue;
            }

            if ($inDouble) {
                if ($ch === '\\' && $next !== '') {
                    $i++;
                } elseif ($ch === '"') {
                    if ($next === '"') {
                        $i++;
                    } else {
                        $inDouble = false;
                    }
                }
                continue;
            }

            if ($inBacktick) {
                if ($ch === '`') {
                    if ($next === '`') {
                        $i++;
                    } else {
                        $inBacktick = false;
                    }
                }
                continue;
            }

            if ($ch === "'") {
                $inSingle = true;
            } elseif ($ch === '"') {
                $inDouble = true;
            } elseif ($ch === '`') {
                $inBacktick = true;
            } elseif ($ch === '(') {
                $depth++;
            } elseif ($ch === ')') {
                $depth--;
                if ($depth === 0) {
                    return $i;
                }
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function splitTopLevelCommaList(string $str): array
    {
        $parts = [];
        $current = '';
        $len = strlen($str);
        $depth = 0;
        $inSingle = false;
        $inDouble = false;
        $inBacktick = false;

        for ($i = 0; $i < $len; $i++) {
            $ch = $str[$i];
            $next = $i + 1 < $len ? $str[$i + 1] : '';

            if ($inSingle) {
                $current .= $ch;
                if ($ch === '\\' && $next !== '') {
                    $current .= $next;
                    $i++;
                } elseif ($ch === "'") {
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
                if ($ch === '\\' && $next !== '') {
                    $current .= $next;
                    $i++;
                } elseif ($ch === '"') {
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

            if ($ch === "'") {
                $inSingle = true;
                $current .= $ch;
            } elseif ($ch === '"') {
                $inDouble = true;
                $current .= $ch;
            } elseif ($ch === '`') {
                $inBacktick = true;
                $current .= $ch;
            } elseif ($ch === '(') {
                $depth++;
                $current .= $ch;
            } elseif ($ch === ')') {
                $depth = max(0, $depth - 1);
                $current .= $ch;
            } elseif ($ch === ',' && $depth === 0) {
                $parts[] = $current;
                $current = '';
            } else {
                $current .= $ch;
            }
        }

        if (trim($current) !== '') {
            $parts[] = $current;
        }

        return $parts;
    }

    private function quoteSqliteIdent(string $name): string
    {
        return '"'.str_replace('"', '""', $name).'"';
    }
}
