<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_owner();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Use the protected backup form in Settings.');
}
verify_csrf();
@set_time_limit(0);

$pdo = db();
$stream = fopen('php://temp/maxmemory:10485760', 'w+b');
if ($stream === false) {
    http_response_code(500);
    exit('A temporary backup stream could not be opened.');
}
$write = static function (string $contents) use ($stream): void {
    $length = strlen($contents);
    $offset = 0;
    while ($offset < $length) {
        $written = fwrite($stream, substr($contents, $offset));
        if ($written === false || $written === 0) {
            throw new RuntimeException('The backup stream stopped accepting data.');
        }
        $offset += $written;
    }
};
// Stream table rows instead of buffering an entire large table in PHP memory.
$pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
$quoteIdentifier = static fn(string $name): string => '`' . str_replace('`', '``', $name) . '`';
$filename = 'nexatech-retail-os-' . date('Ymd-His') . '.sql';
try {
    $pdo->beginTransaction();
    $write("-- NexaTech Retail OS full SQL backup\n-- Generated: " . date('Y-m-d H:i:s') . "\n-- Restore into an already-selected MySQL 8+ / MariaDB 10.6+ database.\n\nSET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;\nSET FOREIGN_KEY_CHECKS=0;\n\n");
    $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type='BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
    foreach ($tables as $tableRow) {
        $table = (string)($tableRow[0] ?? '');
        if ($table === '') { continue; }
        $quotedTable = $quoteIdentifier($table);
        $createStatement = $pdo->query('SHOW CREATE TABLE ' . $quotedTable);
        $createRows = $createStatement->fetch(PDO::FETCH_NUM);
        // The backup uses unbuffered PDO queries; release even this one-row metadata cursor.
        $createStatement->closeCursor();
        $createSql = (string)($createRows[1] ?? '');
        if ($createSql === '') { throw new RuntimeException('A table definition could not be read.'); }
        $write('DROP TABLE IF EXISTS ' . $quotedTable . ";\n" . rtrim($createSql, "; \t\r\n") . ";\n");

        $columnRows = $pdo->query('SHOW FULL COLUMNS FROM ' . $quotedTable)->fetchAll(PDO::FETCH_ASSOC);
        $columns = [];
        $binaryColumns = [];
        foreach ($columnRows as $columnRow) {
            $columnName = (string)$columnRow['Field'];
            $columns[] = $columnName;
            if (preg_match('/(?:^|\b)(?:tinyblob|blob|mediumblob|longblob|binary|varbinary|geometry)(?:\b|$)/i', (string)$columnRow['Type'])) {
                $binaryColumns[$columnName] = true;
            }
        }
        if ($columns === []) { $write("\n"); continue; }
        $select = $pdo->query('SELECT * FROM ' . $quotedTable);
        while ($row = $select->fetch(PDO::FETCH_ASSOC)) {
            $values = [];
            foreach ($columns as $columnName) {
                $value = $row[$columnName] ?? null;
                if ($value === null) {
                    $values[] = 'NULL';
                } elseif (isset($binaryColumns[$columnName])) {
                    $values[] = '0x' . bin2hex((string)$value);
                } else {
                    $quotedValue = $pdo->quote((string)$value);
                    if (!is_string($quotedValue)) { throw new RuntimeException('A field could not be safely quoted.'); }
                    $values[] = $quotedValue;
                }
            }
            $quotedColumns = implode(',', array_map($quoteIdentifier, $columns));
            $write('INSERT INTO ' . $quotedTable . ' (' . $quotedColumns . ') VALUES (' . implode(',', $values) . ");\n");
        }
        $write("\n");
    }
    $write("SET FOREIGN_KEY_CHECKS=1;\n");
    if (!fflush($stream) || ftell($stream) === false) {
        throw new RuntimeException('The backup stream could not be finalized.');
    }
    $pdo->commit();
    audit('sql_backup_downloaded','system',null,'Full SQL backup generated and downloaded.');
    rewind($stream);
    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store, private, max-age=0');
    header('Pragma: no-cache');
    fpassthru($stream);
    fclose($stream);
    exit;
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    fclose($stream);
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('The SQL backup could not be generated. Check database permissions and available server memory.');
}
