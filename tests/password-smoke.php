<?php
// Functional tests for password storage: bcrypt for new passwords, legacy
// SHA-256 accepted and upgraded on sign-in, and password change.
//
// Each endpoint runs in a fresh PHP process inside a throwaway directory with
// fixture JSON files, because the endpoints call exit() and write to disk.

require_once __DIR__ . '/backend.php';
error_reporting(E_ALL);
ini_set('display_errors', 'stderr');

// Child mode: run one endpoint with a JSON POST body from the sandbox. This
// must not load the repo copy of the helper, because the endpoint loads its
// own sandbox copy and PHP cannot declare the same functions twice.
if (isset($argv[1]) && $argv[1] === '--child') {
    $endpoint = $argv[2];
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = json_decode($argv[3], true);
    include $endpoint;
    exit;
}

require_once __DIR__ . '/../php/passwordHelpers.php';

$failures = 0;

function check(string $label, bool $ok, int &$failures): void
{
    if ($ok) {
        echo "  PASS $label\n";
    } else {
        echo "  FAIL $label\n";
        $failures++;
    }
}

// --- unit checks on the helper -------------------------------------------

echo "helpers:\n";
$bcrypt = hashPassword('correct-horse');
check('new hashes are bcrypt', str_starts_with($bcrypt, '$2y$'), $failures);
check('bcrypt hash verifies', verifyPassword('correct-horse', $bcrypt), $failures);
check('bcrypt rejects wrong password', !verifyPassword('wrong', $bcrypt), $failures);

$legacy = hash('sha256', 'legacy-pass', false);
check('legacy sha256 is classified as legacy', isLegacyPasswordHash($legacy), $failures);
check('bcrypt is not classified as legacy', !isLegacyPasswordHash($bcrypt), $failures);
check('legacy hash verifies', verifyPassword('legacy-pass', $legacy), $failures);
check('legacy hash rejects wrong password', !verifyPassword('wrong', $legacy), $failures);
check('empty stored hash never verifies', !verifyPassword('', ''), $failures);
check('null stored hash never verifies', !verifyPassword('anything', null), $failures);

// --- endpoint checks in a sandbox -----------------------------------------

function makeSandbox(string $name): string
{
    $dir = sys_get_temp_dir() . '/geocam-password-' . $name . '-' . getmypid();
    exec('rm -rf ' . escapeshellarg($dir));
    foreach (['php', 'posts', 'logs'] as $sub) {
        mkdir($dir . '/' . $sub, 0777, true);
    }
    foreach (['signIn.php', 'execChangePass.php', 'sessionHelpers.php', 'passwordHelpers.php', 'store.php', 'notify.php'] as $file) {
        copy(__DIR__ . '/../php/' . $file, $dir . '/php/' . $file);
    }
    return $dir;
}

function writeFixtures(string $dir): void
{
    file_put_contents($dir . '/php/users.json', json_encode([
        ['id' => 1, 'user' => 'tester', 'pass' => hash('sha256', 'correct-horse', false),
         'email' => 'tester@example.com', 'emailIsVerified' => true, 'postCount' => 0,
         'likes' => '[]', 'followed' => '[]', 'blocked' => '[]'],
    ]));
    file_put_contents($dir . '/php/sessions.json', json_encode([
        ['key' => hash('sha256', 'existing-session', false), 'userId' => 1, 'time' => time()],
    ]));
    file_put_contents($dir . '/php/status.txt', 'CLOSED');
    file_put_contents($dir . '/posts/posts.json', json_encode([]));
    file_put_contents($dir . '/php/discord.txt', '');
}

function runEndpoint(string $dir, string $endpoint, array $post): string
{
    $cmd = 'cd ' . escapeshellarg($dir . '/php')
         . ' && ' . escapeshellarg(PHP_BINARY)
         . ' -d display_errors=stderr ' . escapeshellarg(__FILE__)
         . ' --child ' . escapeshellarg($endpoint)
         . ' ' . escapeshellarg(json_encode($post))
         . ' 2>/dev/null';
    return trim((string)geocamRunBacked($dir, fn() => shell_exec($cmd)));
}

function storedUser(string $dir): array
{
    $users = json_decode((string)file_get_contents($dir . '/php/users.json'), true);
    return $users[0];
}

echo "sign-in upgrade:\n";
$dir = makeSandbox('signin');
writeFixtures($dir);

$wrong = runEndpoint($dir, 'signIn.php', ['uname' => 'tester', 'pass' => 'not-it']);
// signIn.php prints nothing for a wrong password; the client treats an empty
// body as "login failed", so that contract is what must hold.
check('wrong password is refused with an empty body', $wrong === '', $failures);
check('wrong password leaves legacy hash alone', isLegacyPasswordHash(storedUser($dir)['pass']), $failures);

$first = runEndpoint($dir, 'signIn.php', ['uname' => 'tester', 'pass' => 'correct-horse']);
check('legacy account signs in and gets a session', (bool)preg_match('/^[0-9a-f]{64}$/', $first), $failures);
check('legacy hash upgraded to bcrypt after sign-in', str_starts_with(storedUser($dir)['pass'], '$2y$'), $failures);
check('upgraded hash still verifies the same password', verifyPassword('correct-horse', storedUser($dir)['pass']), $failures);

$second = runEndpoint($dir, 'signIn.php', ['uname' => 'tester', 'pass' => 'correct-horse']);
check('bcrypt account signs in again', (bool)preg_match('/^[0-9a-f]{64}$/', $second), $failures);
exec('rm -rf ' . escapeshellarg($dir));

echo "password change:\n";
$dir = makeSandbox('change');
writeFixtures($dir);

$badOld = runEndpoint($dir, 'execChangePass.php', [
    'session' => 'existing-session', 'pass' => 'not-it', 'passNew' => 'brand-new-pass',
]);
check('wrong current password is refused', $badOld === 'badPass', $failures);

$changed = runEndpoint($dir, 'execChangePass.php', [
    'session' => 'existing-session', 'pass' => 'correct-horse', 'passNew' => 'brand-new-pass',
]);
check('password change returns a new session', (bool)preg_match('/^[0-9a-f]{64}$/', $changed), $failures);
check('new password is stored as bcrypt', str_starts_with(storedUser($dir)['pass'], '$2y$'), $failures);
check('new password verifies', verifyPassword('brand-new-pass', storedUser($dir)['pass']), $failures);
check('old password no longer verifies', !verifyPassword('correct-horse', storedUser($dir)['pass']), $failures);
exec('rm -rf ' . escapeshellarg($dir));

if ($failures > 0) {
    echo "\n" . $failures . " assertion(s) failed\n";
    exit(1);
}

echo "\nall password tests passed\n";
