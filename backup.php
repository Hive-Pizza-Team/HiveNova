<?php
/**
 * CLI database backup for HiveNova.
 *
 * Usage:
 *   php backup.php                         - Dump prefixed tables to includes/backups/
 *   php backup.php run                     - Same as above
 *   php backup.php run --dry-run           - List tables that would be dumped
 *   php backup.php run --output=file.sql   - Write to a specific .sql path
 *   php backup.php list                    - List existing backup files
 */

if (php_sapi_name() !== 'cli') {
    backupFail("This script must be run from the command line.\n");
}

define('ROOT_PATH', str_replace('\\', '/', dirname(__FILE__)) . '/');
chdir(ROOT_PATH);
set_include_path(ROOT_PATH);

if (!defined('MODE')) {
    define('MODE', 'INSTALL');
}
if (!defined('TIMESTAMP')) {
    define('TIMESTAMP', time());
}

$args = array_slice($argv, 1);
$command = 'run';
if (isset($args[0]) && !str_starts_with($args[0], '--')) {
    $command = array_shift($args);
}

$dryRun = in_array('--dry-run', $args, true);
$output = backupOptionValue($args, 'output');

if ($command === 'list') {
    backupPrintFiles(backupListFiles());
    exit(0);
}

if ($command !== 'run') {
    echo "Unknown command: {$command}\n";
    echo "Usage: php backup.php [run|list] [--dry-run] [--output=file.sql]\n";
    exit(1);
}

if ($output !== null && $output !== '' && (str_contains($output, "\0") || !str_ends_with($output, '.sql'))) {
    backupFail("Output path must be a .sql file.\n");
}

if (!file_exists('includes/config.php') || filesize('includes/config.php') === 0) {
    backupFail("Error: includes/config.php not found or empty. Run the web installer first.\n");
}

$database = [];
require 'includes/config.php';
require 'includes/dbtables.php';
require 'vendor/autoload.php';
require 'includes/constants.php';

use HiveNova\Core\SQLDumper;

try {
    $mysqlInitCommand = class_exists(\Pdo\Mysql::class)
        ? \Pdo\Mysql::ATTR_INIT_COMMAND
        : PDO::MYSQL_ATTR_INIT_COMMAND;
    $pdo = new PDO(
        "mysql:host={$database['host']};port={$database['port']};dbname={$database['databasename']}",
        $database['user'],
        $database['userpw'],
        [$mysqlInitCommand => "SET CHARACTER SET utf8mb4, NAMES utf8mb4, sql_mode = 'STRICT_ALL_TABLES'"]
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    backupFail("DB connection failed: " . $e->getMessage() . "\n");
}

$tables = backupPrefixedTables($pdo, (string) $database['databasename'], (string) DB_PREFIX);
if ($tables === []) {
    backupFail("No tables matched for backup.\n");
}

$filePath = backupResolvePath($output);

if ($dryRun) {
    echo "Dry run — no backup file will be written.\n";
    echo "Output             : {$filePath}\n";
    echo "Tables             : " . count($tables) . "\n\n";
    foreach ($tables as $table) {
        echo "  {$table}\n";
    }
    echo "\nDry run complete. No changes made.\n";
    exit(0);
}

$dir = dirname($filePath);
if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
    backupFail("Cannot create backup directory: {$dir}\n");
}

echo "Dumping " . count($tables) . " table(s)...\n";
$dump = new SQLDumper();
$dump->dumpTablesToFile($tables, $filePath);

$size = is_file($filePath) ? (int) filesize($filePath) : 0;
echo "Backup written to {$filePath} (" . number_format($size) . " bytes).\n";
exit(0);

function backupFail(string $message): never
{
    fwrite(STDERR, $message);
    exit(1);
}

function backupOptionValue(array $args, string $name): ?string
{
    $flag = '--' . $name;
    $prefix = $flag . '=';
    foreach ($args as $i => $arg) {
        if (str_starts_with($arg, $prefix)) {
            return substr($arg, strlen($prefix));
        }
        if ($arg === $flag && isset($args[$i + 1]) && !str_starts_with((string) $args[$i + 1], '--')) {
            return (string) $args[$i + 1];
        }
    }

    return null;
}

/**
 * Prefixed game tables, plus the unprefixed transactions table when present.
 *
 * @return list<string>
 */
function backupPrefixedTables(PDO $pdo, string $dbName, string $prefix): array
{
    $quotedDb = SQLDumper::quoteIdentifier($dbName);
    $statement = $pdo->query('SHOW TABLE STATUS FROM ' . $quotedDb);
    if ($statement === false) {
        return [];
    }

    $prefixLength = strlen($prefix);
    $tables = [];
    while ($table = $statement->fetch(PDO::FETCH_ASSOC)) {
        $name = (string) ($table['Name'] ?? '');
        if ($name === '') {
            continue;
        }
        if (($prefix !== '' && substr($name, 0, $prefixLength) === $prefix) || $name === 'transactions') {
            $tables[] = $name;
        }
    }

    return $tables;
}

function backupResolvePath(?string $output): string
{
    if ($output === null || $output === '') {
        return ROOT_PATH . 'includes/backups/2MoonsBackup_' . date('d_m_Y_H_i_s', TIMESTAMP) . '.sql';
    }

    if (str_starts_with($output, '/')) {
        return $output;
    }

    return ROOT_PATH . ltrim(str_replace('\\', '/', $output), '/');
}

/**
 * @return list<array{file:string,size:int,mtime:int}>
 */
function backupListFiles(): array
{
    $backupDir = ROOT_PATH . 'includes/backups/';
    if (!is_dir($backupDir)) {
        return [];
    }

    $files = [];
    foreach (scandir($backupDir) as $entry) {
        if (!str_starts_with($entry, '2MoonsBackup') || !str_ends_with($entry, '.sql')) {
            continue;
        }

        $fullPath = $backupDir . $entry;
        if (!is_file($fullPath)) {
            continue;
        }

        $files[] = [
            'file' => $entry,
            'size' => (int) filesize($fullPath),
            'mtime' => (int) filemtime($fullPath),
        ];
    }

    usort($files, static fn(array $a, array $b): int => $b['mtime'] <=> $a['mtime']);

    return $files;
}

/**
 * @param list<array{file:string,size:int,mtime:int}> $files
 */
function backupPrintFiles(array $files): void
{
    if ($files === []) {
        echo "No backup files in includes/backups/.\n";
        return;
    }

    echo count($files) . " backup file(s) in includes/backups/:\n";
    foreach ($files as $file) {
        echo '  ' . $file['file']
            . ' (' . number_format($file['size']) . ' bytes, '
            . date('Y-m-d H:i', $file['mtime']) . ")\n";
    }
}
