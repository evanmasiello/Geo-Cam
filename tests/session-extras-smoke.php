<?php
// Smoke test for checkSession.php's combined "me" lists (followingMe,
// blockedMe, followLiked) that replaced three separate client requests.

require_once __DIR__ . '/backend.php';
error_reporting(E_ALL);
ini_set('display_errors', 'stderr');

if (isset($argv[1]) && strpos($argv[1], '--scenario=') === 0) {
    $_POST = ['session' => substr($argv[1], strlen('--scenario='))];
    include './checkSession.php';
    exit;
}

$failures = 0;
$token = 'extra-session-token';

$dir = sys_get_temp_dir() . '/geocam-session-extras-' . getmypid();
exec('rm -rf ' . escapeshellarg($dir));
mkdir($dir . '/php', 0777, true);
copy(__DIR__ . '/../php/checkSession.php', $dir . '/php/checkSession.php');
copy(__DIR__ . '/../php/store.php', $dir . '/php/store.php');
copy(__DIR__ . '/../php/notify.php', $dir . '/php/notify.php');

file_put_contents($dir . '/php/sessions.json', json_encode([
    ['key' => hash('sha256', $token), 'userId' => 1, 'time' => time()],
]));

file_put_contents($dir . '/php/users.json', json_encode([
    ['id' => 1, 'user' => 'me', 'pass' => 'hash', 'email' => 'me@example.com', 'emailIsVerified' => true,
     'followed' => '[2]', 'blocked' => '[]', 'likes' => '[10,11]'],
    ['id' => 2, 'user' => 'bob', 'followed' => '[1]', 'blocked' => '[3]', 'likes' => '[11,12]'],
    ['id' => 3, 'user' => 'carol', 'followed' => '[]', 'blocked' => '[1]', 'likes' => '[]'],
]));

function runChild(string $dir, string $token): string
{
    $cmd = 'cd ' . escapeshellarg($dir . '/php')
         . ' && ' . escapeshellarg(PHP_BINARY)
         . ' -d display_errors=stderr ' . escapeshellarg(__FILE__)
         . ' ' . escapeshellarg('--scenario=' . $token)
         . ' 2>/dev/null';
    return (string)shell_exec($cmd);
}

function check(string $label, bool $ok, int &$failures): void
{
    if ($ok) {
        echo "  PASS $label\n";
    } else {
        echo "  FAIL $label\n";
        $failures++;
    }
}

$valid = json_decode(geocamRunBacked($dir, fn() => runChild($dir, $token)), true);
echo "valid session:\n";
check('session is valid', is_array($valid) && ($valid['user'] ?? null) === 'me', $failures);
check('followingMe lists users who follow me', ($valid['followingMe'] ?? null) === [2], $failures);
check('blockedMe lists users who blocked me', ($valid['blockedMe'] ?? null) === [3], $failures);
check('followLiked merges likes of followed users', ($valid['followLiked'] ?? null) === [11, 12], $failures);
check('password and email are not exposed', is_array($valid) && !isset($valid['pass']) && !isset($valid['email']), $failures);

$invalid = trim(geocamRunBacked($dir, fn() => runChild($dir, 'not-a-real-token')));
echo "invalid session:\n";
check('invalid session is rejected', $invalid === 'invalidSession', $failures);

exec('rm -rf ' . escapeshellarg($dir));

if ($failures > 0) {
    echo "\n" . $failures . " assertion(s) failed\n";
    exit(1);
}

echo "\nall session extras tests passed\n";
