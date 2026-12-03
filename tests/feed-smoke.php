<?php
// Functional smoke test for the feed read endpoints: newGetPost.php (feed)
// and getPostsComments.php (comment panel). Both run in a throwaway directory
// against fixture JSON, so the username mapping is exercised without a server.

require_once __DIR__ . '/backend.php';
error_reporting(E_ALL);
ini_set('display_errors', 'stderr');

if (isset($argv[1]) && strpos($argv[1], '--scenario=') === 0) {
    $scenario = substr($argv[1], strlen('--scenario='));

    if ($scenario === 'comments') {
        $_POST = ['id' => '1'];
        include './getPostsComments.php';
    } else {
        $_POST = ['lat' => '40.7128', 'long' => '-74.0060'];
        include './newGetPost.php';
    }
    exit;
}

$failures = 0;

function makeSandbox(string $name): string
{
    $dir = sys_get_temp_dir() . '/geocam-feed-' . $name . '-' . getmypid();
    exec('rm -rf ' . escapeshellarg($dir));
    foreach (['php', 'posts', 'logs'] as $sub) {
        if (!is_dir($dir . '/' . $sub)) {
            mkdir($dir . '/' . $sub, 0777, true);
        }
    }
    copy(__DIR__ . '/../php/newGetPost.php', $dir . '/php/newGetPost.php');
    copy(__DIR__ . '/../php/getPostsComments.php', $dir . '/php/getPostsComments.php');
    copy(__DIR__ . '/../php/store.php', $dir . '/php/store.php');
    copy(__DIR__ . '/../php/notify.php', $dir . '/php/notify.php');
    return $dir;
}

function writeFixtures(string $dir): void
{
    file_put_contents($dir . '/php/users.json', json_encode([
        ['id' => 1, 'user' => 'alice', 'emailIsVerified' => true],
        ['id' => 2, 'user' => 'bob', 'emailIsVerified' => true],
    ]));

    $now = time();
    $comments = json_encode([
        ['user' => 2, 'comment' => 'nice', 'time' => $now - 50],
        ['user' => 1, 'comment' => 'hidden one', 'time' => $now - 40, 'hidden' => true],
    ]);

    file_put_contents($dir . '/posts/posts.json', json_encode([
        ['id' => 1, 'image' => 'post1.jpg', 'lat' => '40.7128', 'long' => '-74.0060',
         'time' => (string)($now - 100), 'likes' => 0, 'user' => 1, 'visibility' => 'all', 'comments' => $comments],
        ['id' => 2, 'image' => 'post2.jpg', 'lat' => '40.7128', 'long' => '-74.0060',
         'time' => (string)($now - 200), 'likes' => 0, 'user' => 2, 'visibility' => 'all', 'comments' => '[]'],
        ['id' => 3, 'image' => 'post3.jpg', 'lat' => '40.7128', 'long' => '-74.0060',
         'time' => (string)($now - 300), 'likes' => 0, 'user' => -1, 'visibility' => 'all', 'comments' => '[]'],
    ]));
}

function runChild(string $dir, string $name): string
{
    $cmd = 'cd ' . escapeshellarg($dir . '/php')
         . ' && ' . escapeshellarg(PHP_BINARY)
         . ' -d display_errors=stderr ' . escapeshellarg(__FILE__)
         . ' ' . escapeshellarg('--scenario=' . $name)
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

$dir = makeSandbox('feed');
writeFixtures($dir);

$feed = json_decode(geocamRunBacked($dir, fn() => runChild($dir, 'feed')), true);
echo "feed:\n";
check('feed is a JSON array', is_array($feed), $failures);

$byId = [];
if (is_array($feed)) {
    foreach ($feed as $post) {
        $byId[$post['id']] = $post;
    }
}

check('returns the near posts', isset($byId[1], $byId[2], $byId[3]), $failures);
check('postedBy resolves to alice', ($byId[1]['postedBy'] ?? null) === 'alice', $failures);
check('postedBy resolves to bob', ($byId[2]['postedBy'] ?? null) === 'bob', $failures);
check('deleted user label kept', ($byId[3]['postedBy'] ?? null) === 'deleted user', $failures);

$postComments = json_decode($byId[1]['comments'] ?? '[]', true);
check('comment userName resolves to bob', is_array($postComments) && ($postComments[0]['userName'] ?? null) === 'bob', $failures);
check('hidden comment not counted', (int)($byId[1]['commentCount'] ?? -1) === 1, $failures);

$comments = json_decode(geocamRunBacked($dir, fn() => runChild($dir, 'comments')), true);
echo "comments:\n";
check('comments endpoint returns a JSON array', is_array($comments), $failures);
check('comments endpoint resolves userName', is_array($comments) && ($comments[0]['userName'] ?? null) === 'bob', $failures);

exec('rm -rf ' . escapeshellarg($dir));

if ($failures > 0) {
    echo "\n" . $failures . " assertion(s) failed\n";
    exit(1);
}

echo "\nall feed smoke tests passed\n";
