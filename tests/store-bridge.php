<?php
// Test-only bridge. Imports a sandbox's JSON fixtures into SQLite, or exports
// the SQLite database back to the JSON files, so the suites can run against
// either backend. Usage: php store-bridge.php import|export <sandbox php dir>
$action = $argv[1] ?? '';
$phpDir = $argv[2] ?? '';
if (!is_file($phpDir . '/store.php')) {
    fwrite(STDERR, "no store.php in $phpDir\n");
    exit(1);
}
require $phpDir . '/store.php';
if ($action === 'import') {
    Store::ensureDbDir();
    Store::importFromJson();
    Store::setBackend('sqlite');
    echo "OK\n";
} elseif ($action === 'export') {
    Store::exportToJson();
    echo "OK\n";
} else {
    fwrite(STDERR, "unknown action\n");
    exit(1);
}
