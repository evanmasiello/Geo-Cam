<?php
// Focused tests for pruning sessions whose existing 90-day validity expired.
require_once __DIR__ . '/../php/sessionHelpers.php';

$now = 1800000000;
$sessions = [
    (object)['key' => 'active', 'userId' => 1, 'time' => $now - 100],
    (object)['key' => 'boundary', 'userId' => 2, 'time' => $now - 7775999],
    (object)['key' => 'expired', 'userId' => 3, 'time' => $now - 7776000],
    (object)['key' => 'older', 'userId' => 4, 'time' => $now - 9000000],
    (object)['userId' => 5, 'time' => $now - 100],
    null,
];

$kept = pruneExpiredSessions($sessions, $now);
$keys = array_map(static fn($session) => $session->key, $kept);

if ($keys !== ['active', 'boundary']) {
    fwrite(STDERR, 'session prune failed: expected active sessions only, got ' . json_encode($keys) . PHP_EOL);
    exit(1);
}

if (array_keys($kept) !== [0, 1]) {
    fwrite(STDERR, 'session prune failed: result was not reindexed' . PHP_EOL);
    exit(1);
}

echo "session prune tests passed\n";
