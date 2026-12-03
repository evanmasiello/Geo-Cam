<?php
// Smoke sweep: every endpoint must load and run without a PHP fatal, a parse
// error, or an undefined function/class, both on an empty request and on a
// request with a bogus session. Catches broken includes and conversions on
// paths the focused suites do not reach. Runs on the configured backend.

error_reporting(E_ALL);
ini_set('display_errors', 'stderr');

if (isset($argv[1]) && $argv[1] === '--child') {
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = json_decode($argv[3], true) ?? [];
    include $argv[2];
    exit;
}

require_once __DIR__ . '/backend.php';

$skip = ['store.php', 'notify.php', 'passwordHelpers.php', 'sessionHelpers.php',
    'testMessage.php', 'checkCharacters.php', 'getAllLocations.php'];
$requests = [
    'empty' => [],
    'bogus' => ['session' => 'bogus', 'id' => '1', 'pass' => 'x', 'name' => 'nobody',
        'lat' => '40.7', 'long' => '-74.0', 'postId' => '1', 'commentId' => '1', 'vis' => 'all',
        'comment' => 'hi', 'reason' => 'x', 'likes' => '[]', 'uname' => 'nobody', 'email' => 'x@example.com'],
];

$dir = sys_get_temp_dir() . '/geocam-sweep-' . getmypid();
exec('rm -rf ' . escapeshellarg($dir));
mkdir($dir . '/php', 0777, true);
mkdir($dir . '/posts', 0777, true);
mkdir($dir . '/logs', 0777, true);
foreach (glob(__DIR__ . '/../php/*.php') as $file) {
    copy($file, $dir . '/php/' . basename($file));
}
file_put_contents($dir . '/php/users.json', json_encode([['id' => 1, 'user' => 'a', 'pass' => hash('sha256', 'x', false), 'emailIsVerified' => true, 'postCount' => 0, 'likes' => '[]', 'followed' => '[]', 'blocked' => '[]']]));
file_put_contents($dir . '/php/sessions.json', json_encode([]));
file_put_contents($dir . '/posts/posts.json', json_encode([]));
file_put_contents($dir . '/php/blockedWords.json', json_encode([]));
file_put_contents($dir . '/php/status.txt', 'CLOSED');

$failures = 0;
$checked = 0;
$endpoints = array_filter(array_map('basename', glob($dir . '/php/*.php')), fn($f) => !in_array($f, $skip, true));
sort($endpoints);
foreach ($endpoints as $endpoint) {
    foreach ($requests as $label => $post) {
        geocamBackendBridge('import', $dir . '/php');
        $cmd = 'cd ' . escapeshellarg($dir . '/php') . ' && ' . escapeshellarg(PHP_BINARY)
             . ' -d display_errors=stderr ' . escapeshellarg(__FILE__)
             . ' --child ' . escapeshellarg($endpoint) . ' ' . escapeshellarg(json_encode($post))
             . ' 2>&1';
        $out = (string)shell_exec($cmd);
        if (getenv('GEOCAM_TEST_BACKEND') === 'sqlite') {
            geocamBackendBridge('export', $dir . '/php');
        }
        $checked++;
        if (preg_match('/Fatal error|Parse error|Uncaught|Call to undefined|Class ".*" not found/i', $out)) {
            $failures++;
            echo "FAIL $endpoint ($label): " . substr(trim($out), 0, 300) . "\n";
        }
    }
}
exec('rm -rf ' . escapeshellarg($dir));

echo "endpoint sweep: $checked runs\n";
if ($failures > 0) {
    echo "$failures endpoint(s) crashed\n";
    exit(1);
}
echo "all endpoints load and run\n";
