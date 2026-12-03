<?php
// Golden equivalence test. The same request sequence runs on the JSON backend
// and on the SQLite backend. Every response and every stored collection must
// match after random tokens, password salts and clock values are normalised.
// Covers endpoints the focused suites do not: likes, comments, follows, blocks,
// flags, deletes, username changes and the feed variants.

error_reporting(E_ALL);
ini_set('display_errors', 'stderr');

// Child mode: run one endpoint with a JSON POST body inside the sandbox.
if (isset($argv[1]) && $argv[1] === '--child') {
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = json_decode($argv[3], true) ?? [];
    include $argv[2];
    exit;
}

require_once __DIR__ . '/backend.php';

const LAT = '40.7128';
const LONG = '-74.0060';
const TOK1 = 'golden-token-alice';
const TOK2 = 'golden-token-bob';
const TOK3 = 'golden-token-carol';

// Each call: endpoint file, POST body. Order matters: later calls see the
// effects of earlier ones, exactly as in production.
const CALLS = [
    ['newGetPost.php', ['lat' => LAT, 'long' => LONG]],
    ['getGlobalFeed.php', ['lat' => LAT, 'long' => LONG]],
    ['getAllUserPosts.php', ['lat' => LAT, 'long' => LONG, 'session' => TOK1]],
    ['getAllPosts.php', ['lat' => LAT, 'long' => LONG]],
    ['likePost.php', ['id' => '2', 'session' => TOK1]],
    ['likePost.php', ['id' => '4', 'session' => TOK2]],
    ['unlikePost.php', ['id' => '4', 'session' => TOK2]],
    ['addComment.php', ['id' => '2', 'comment' => 'hello there', 'session' => TOK3]],
    ['getPostsComments.php', ['id' => '4']],
    ['deleteComment.php', ['id' => '4', 'commentId' => '1', 'session' => TOK1]],
    ['followUser.php', ['name' => 'carol', 'session' => TOK1]],
    ['unfollowUser.php', ['id' => '3', 'session' => TOK1]],
    ['blockUser.php', ['name' => 'carol', 'session' => TOK2]],
    ['unblockUser.php', ['id' => '3', 'session' => TOK2]],
    ['flagPost.php', ['id' => '2', 'reason' => 'spam', 'session' => TOK3]],
    ['flagComment.php', ['id' => '1', 'commentId' => '1', 'session' => TOK2]],
    ['changePostVis.php', ['session' => TOK2, 'vis' => 'following', 'postId' => '2']],
    ['deletePost.php', ['session' => TOK1, 'pass' => 'pw-alice', 'postId' => '3']],
    ['updateUserLikes.php', ['likes' => '[1,2]', 'session' => TOK3]],
    ['getUserLikes.php', ['session' => TOK3]],
    ['getFollowedMe.php', ['session' => TOK1]],
    ['getFollowedLiked.php', ['session' => TOK1]],
    ['getUsersBlockedMe.php', ['session' => TOK1]],
    ['checkSession.php', ['session' => TOK1]],
    ['getDashboardData.php', []],
    ['execChangeName.php', ['session' => TOK3, 'pass' => 'pw-carol', 'newName' => 'carol2']],
    ['newGetPost.php', ['lat' => LAT, 'long' => LONG]],
    ['signIn.php', ['uname' => 'alice', 'pass' => 'pw-alice']],
    ['deleteUser.php', ['session' => TOK2, 'pass' => 'pw-bob']],
    ['getGlobalFeed.php', ['lat' => LAT, 'long' => LONG]],
];

const FILES = ['users.json', '../posts/posts.json', 'sessions.json', 'mailKeys.json',
    'forgotKeys.json', 'flags.json', 'commentFlags.json', 'blockedWords.json'];

function fixtures(): array
{
    $now = time();
    $comments1 = json_encode([['id' => 1, 'time' => '1700000001', 'user' => 2, 'comment' => 'nice']]);
    $comments4 = json_encode([['id' => 1, 'time' => '1700000004', 'user' => 1, 'comment' => 'hey']]);
    return [
        'users.json' => [
            ['id' => 1, 'user' => 'alice', 'pass' => hash('sha256', 'pw-alice', false), 'email' => 'a@example.com',
             'emailIsVerified' => true, 'time' => '1700000000', 'postCount' => 2, 'likes' => '[]',
             'commentCount' => 1, 'followed' => '[2]', 'blocked' => '[]'],
            ['id' => 2, 'user' => 'bob', 'pass' => hash('sha256', 'pw-bob', false), 'email' => 'b@example.com',
             'emailIsVerified' => true, 'time' => '1700000000', 'postCount' => 2, 'likes' => '[1]',
             'commentCount' => 0, 'followed' => '[1]', 'blocked' => '[3]'],
            ['id' => 3, 'user' => 'carol', 'pass' => hash('sha256', 'pw-carol', false), 'email' => 'c@example.com',
             'emailIsVerified' => true, 'time' => '1700000000', 'postCount' => 1, 'likes' => '[]',
             'commentCount' => 0, 'followed' => '[]', 'blocked' => '[]'],
        ],
        '../posts/posts.json' => [
            ['id' => 1, 'image' => 'post1.jpg', 'lat' => LAT, 'long' => LONG, 'time' => '1700000001', 'likes' => 1,
             'user' => 1, 'visibility' => 'all', 'comments' => $comments1],
            ['id' => 2, 'image' => 'post2.jpg', 'lat' => LAT, 'long' => LONG, 'time' => '1700000002', 'likes' => 0,
             'user' => 2, 'visibility' => 'all', 'comments' => '[]'],
            ['id' => 3, 'image' => 'post3.jpg', 'lat' => LAT, 'long' => LONG, 'time' => '1700000003', 'likes' => 0,
             'user' => 1, 'visibility' => 'following', 'comments' => '[]'],
            ['id' => 4, 'image' => 'post4.jpg', 'lat' => LAT, 'long' => LONG, 'time' => '1700000004', 'likes' => 0,
             'user' => 3, 'visibility' => 'all', 'comments' => $comments4],
            ['id' => 5, 'image' => 'post5.jpg', 'lat' => LAT, 'long' => LONG, 'time' => '1700000005', 'likes' => 0,
             'user' => 2, 'visibility' => 'all', 'comments' => '[]', 'hidden' => true],
        ],
        'sessions.json' => [
            ['key' => hash('sha256', TOK1, false), 'userId' => 1, 'time' => $now],
            ['key' => hash('sha256', TOK2, false), 'userId' => 2, 'time' => $now],
            ['key' => hash('sha256', TOK3, false), 'userId' => 3, 'time' => $now],
        ],
        'blockedWords.json' => ['forbiddenword'],
        'mailKeys.json' => [],
        'forgotKeys.json' => [],
        'flags.json' => [],
        'commentFlags.json' => [],
    ];
}

/** Replace values that legitimately differ between runs. */
function normalize(string $json): string
{
    $json = preg_replace('/\b[0-9a-f]{64}\b/', '<hex>', $json);
    $json = preg_replace('/\$2y\$\d\d\$[^"]*/', '<bcrypt>', $json);
    $json = preg_replace('/\b1[67]\d{8}(\.\d+)?\b/', '<ts>', $json);
    $json = preg_replace('/"time":"[^"]*"/', '"time":"<ts>"', $json);
    return $json;
}

function runGolden(string $backend): array
{
    $dir = sys_get_temp_dir() . '/geocam-golden-' . $backend . '-' . getmypid();
    exec('rm -rf ' . escapeshellarg($dir));
    foreach (['php', 'posts', 'logs'] as $sub) {
        mkdir($dir . '/' . $sub, 0777, true);
    }
    foreach (glob(__DIR__ . '/../php/*.php') as $file) {
        copy($file, $dir . '/php/' . basename($file));
    }
    foreach (fixtures() as $file => $data) {
        $path = $dir . '/php/' . $file;
        if (strpos($file, '../') === 0) {
            $path = $dir . '/posts/' . basename($file);
        }
        file_put_contents($path, json_encode($data));
    }
    file_put_contents($dir . '/php/status.txt', 'CLOSED');

    $outputs = [];
    foreach (CALLS as [$endpoint, $post]) {
        if ($backend === 'sqlite') {
            geocamBackendBridge('import', $dir . '/php');
        }
        $cmd = 'cd ' . escapeshellarg($dir . '/php') . ' && ' . escapeshellarg(PHP_BINARY)
             . ' -d display_errors=stderr ' . escapeshellarg(__FILE__)
             . ' --child ' . escapeshellarg($endpoint) . ' ' . escapeshellarg(json_encode($post))
             . ' 2>/dev/null';
        $outputs[] = normalize(trim((string)shell_exec($cmd)));
        if ($backend === 'sqlite') {
            geocamBackendBridge('export', $dir . '/php');
        }
    }

    $files = [];
    foreach (array_keys(fixtures()) as $file) {
        $path = strpos($file, '../') === 0 ? $dir . '/posts/' . basename($file) : $dir . '/php/' . $file;
        $files[$file] = is_file($path) ? normalize((string)file_get_contents($path)) : null;
    }
    exec('rm -rf ' . escapeshellarg($dir));
    return ['outputs' => $outputs, 'files' => $files];
}

$json = runGolden('json');
$sqlite = runGolden('sqlite');

$failures = 0;
foreach (CALLS as $i => [$endpoint, $post]) {
    if ($json['outputs'][$i] !== $sqlite['outputs'][$i]) {
        $failures++;
        echo "MISMATCH response #$i $endpoint\n  json:   " . substr($json['outputs'][$i], 0, 300)
            . "\n  sqlite: " . substr($sqlite['outputs'][$i], 0, 300) . "\n";
    }
}
foreach ($json['files'] as $file => $value) {
    if ($value !== $sqlite['files'][$file]) {
        $failures++;
        $a = (string)$value; $b = (string)$sqlite['files'][$file]; $at = 0; $n = min(strlen($a), strlen($b));
        while ($at < $n && $a[$at] === $b[$at]) { $at++; }
        echo "MISMATCH stored data: $file at byte $at\n  json:   " . substr($a, max(0, $at - 120), 260) . "\n  sqlite: " . substr($b, max(0, $at - 120), 260) . "\n";
    }
}

echo 'golden: ' . count(CALLS) . ' calls, ' . count($json['files']) . " collections compared\n";
if ($failures > 0) {
    echo "$failures mismatch(es)\n";
    exit(1);
}
echo "all golden checks passed\n";
