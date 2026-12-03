<?php
// Backend switch shared by the test suites. With GEOCAM_TEST_BACKEND=sqlite,
// each endpoint run imports the sandbox fixtures into SQLite first and exports
// the database back to the JSON files afterwards. The existing assertions then
// check the SQLite results unchanged.

function geocamBackendEnabled(): bool
{
    return getenv('GEOCAM_TEST_BACKEND') === 'sqlite';
}

function geocamBackendBridge(string $action, string $phpDir): void
{
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/store-bridge.php')
         . ' ' . escapeshellarg($action) . ' ' . escapeshellarg($phpDir) . ' 2>&1';
    $out = (string)shell_exec($cmd);
    if (strpos($out, 'OK') === false) {
        throw new RuntimeException("store bridge $action failed: $out");
    }
}

/** Run one endpoint call against the configured backend. */
function geocamRunBacked(string $dir, callable $run)
{
    if (geocamBackendEnabled()) {
        geocamBackendBridge('import', $dir . '/php');
    }
    $result = $run();
    if (geocamBackendEnabled()) {
        geocamBackendBridge('export', $dir . '/php');
    }
    return $result;
}
