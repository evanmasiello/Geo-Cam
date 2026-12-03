<?php
// Functional smoke test for php/createJsonPost.php.
//
// No web server or image extension is required. Each scenario copies the
// endpoint into a throwaway directory with fixture JSON files and runs it in
// a fresh PHP process (the endpoint calls exit()), then asserts its response
// and side effects.
//
// Usage: php tests/upload-smoke.php

require_once __DIR__ . '/backend.php';
error_reporting(E_ALL);
ini_set('display_errors', 'stderr');

const VALID_PNG_B64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';
const VALID_JPEG_B64 = '/9j/4AAQSkZJRgABAQEAYABgAAD//gA7Q1JFQVRPUjogZ2QtanBlZyB2MS4wICh1c2luZyBJSkcgSlBFRyB2NjIpLCBxdWFsaXR5ID0gODUK/9sAQwAFAwQEBAMFBAQEBQUFBgcMCAcHBwcPCwsJDBEPEhIRDxERExYcFxMUGhURERghGBodHR8fHxMXIiQiHiQcHh4e/9sAQwEFBQUHBgcOCAgOHhARFB4eHh4eHh4eHh4eHh4eHh4eHh4eHh4eHh4eHh4eHh4eHh4eHh4eHh4eHh4eHh4eHh4eHh4e/8AAEQgAAgACAwEiAAIRAQMRAf/EAB8AAAEFAQEBAQEBAAAAAAAAAAABAgMEBQYHCAkKC//EALUQAAIBAwMCBAMFBQQEAAABfQECAwAEEQUSITFBBhNRYQcicRQygZGhCCNCscEVUtHwJDNicoIJChYXGBkaJSYnKCkqNDU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6g4SFhoeIiYqSk5SVlpeYmZqio6Slpqeoqaqys7S1tre4ubrCw8TFxsfIycrS09TV1tfY2drh4uPk5ebn6Onq8fLz9PX29/j5+v/EAB8BAAMBAQEBAQEBAQEAAAAAAAABAgMEBQYHCAkKC//EALURAAIBAgQEAwQHBQQEAAECdwABAgMRBAUhMQYSQVEHYXETIjKBCBRCkaGxwQkjM1LwFWJy0QoWJDThJfEXGBkaJicoKSo1Njc4OTpDREVGR0hJSlNUVVZXWFlaY2RlZmdoaWpzdHV2d3h5eoKDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uLj5OXm5+jp6vLz9PX29/j5+v/aAAwDAQACEQMRAD8A8sooor86P7LP/9k=';

// Child mode: synthesize one request and run the endpoint from the sandbox.
if (isset($argv[1]) && strpos($argv[1], '--scenario=') === 0) {
    $scenario = substr($argv[1], strlen('--scenario='));

    $_POST = [
        'image' => 'data:image/png;base64,' . VALID_PNG_B64,
        'lat' => '40.1',
        'long' => '-74.2',
        'session' => 'test-session-token',
        'vis' => 'all',
    ];
    $_SERVER['CONTENT_LENGTH'] = '1234';

    if ($scenario === 'file' || $scenario === 'fileerror') {
        $_POST = [
            'lat' => '40.1',
            'long' => '-74.2',
            'session' => 'test-session-token',
            'vis' => 'all',
        ];
        $_FILES['image'] = [
            'name' => 'post.png',
            'type' => 'image/png',
            'tmp_name' => './upload.png',
            'error' => $scenario === 'fileerror' ? UPLOAD_ERR_INI_SIZE : UPLOAD_ERR_OK,
            'size' => filesize('./upload.png'),
        ];
    } elseif ($scenario === 'filejpg' || $scenario === 'filebad') {
        $_POST = [
            'lat' => '40.1',
            'long' => '-74.2',
            'session' => 'test-session-token',
            'vis' => 'all',
        ];
        $_FILES['image'] = [
            'name' => 'post.jpg',
            'type' => 'image/jpeg',
            'tmp_name' => './upload.jpg',
            'error' => UPLOAD_ERR_OK,
            'size' => filesize('./upload.jpg'),
        ];
    }

    if ($scenario === 'badimage') {
        $_POST['image'] = 'data:image/png;base64,' . base64_encode('definitely not a png');
    } elseif ($scenario === 'toobig') {
        $_POST['image'] = str_repeat('A', 16000001);
    } elseif ($scenario === 'badsession') {
        $_POST['session'] = 'not-a-real-token';
    } elseif ($scenario === 'badrequest') {
        $_POST['lat'] = 'not-a-number';
    } elseif ($scenario === 'postmax') {
        // PHP drops the whole POST body when post_max_size is exceeded.
        $_POST = [];
    }

    include './createJsonPost.php';
    exit;
}

$failures = 0;

function makeSandbox(string $name): string
{
    $dir = sys_get_temp_dir() . '/geocam-upload-' . $name . '-' . getmypid();
    exec('rm -rf ' . escapeshellarg($dir));
    foreach (['php', 'posts', 'logs'] as $sub) {
        if (!is_dir($dir . '/' . $sub)) {
            mkdir($dir . '/' . $sub, 0777, true);
        }
    }
    copy(__DIR__ . '/../php/createJsonPost.php', $dir . '/php/createJsonPost.php');
    copy(__DIR__ . '/../php/store.php', $dir . '/php/store.php');
    copy(__DIR__ . '/../php/notify.php', $dir . '/php/notify.php');
    file_put_contents($dir . '/php/upload.png', base64_decode(VALID_PNG_B64));
    file_put_contents($dir . '/php/upload.jpg', base64_decode(VALID_JPEG_B64));
    return $dir;
}

function writeFixtures(string $dir): void
{
    $token = 'test-session-token';
    file_put_contents($dir . '/php/sessions.json', json_encode([
        ['key' => hash('sha256', $token), 'userId' => 1, 'time' => time()],
    ]));
    file_put_contents($dir . '/php/users.json', json_encode([
        ['id' => 1, 'user' => 'tester', 'emailIsVerified' => true, 'postCount' => 0,
         'likes' => '[]', 'followed' => '[]', 'blocked' => '[]'],
    ]));
    file_put_contents($dir . '/php/status.txt', 'CLOSED');
    file_put_contents($dir . '/posts/posts.json', json_encode([
        ['id' => 10, 'image' => 'post10.png', 'lat' => '1', 'long' => '1',
         'time' => '1', 'likes' => 0, 'user' => 1, 'visibility' => 'all'],
    ]));
}

function runChild(string $dir, string $name): string
{
    $cmd = 'cd ' . escapeshellarg($dir . '/php')
         . ' && ' . escapeshellarg(PHP_BINARY)
         . ' -d display_errors=stderr ' . escapeshellarg(__FILE__)
         . ' ' . escapeshellarg('--scenario=' . $name)
         . ' 2>/dev/null';
    return trim((string)shell_exec($cmd));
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

function scenario(string $name, string $expected, callable $extra, ?callable $prepare = null): void
{
    global $failures;
    $dir = makeSandbox($name);
    writeFixtures($dir);
    if ($prepare !== null) {
        $prepare($dir);
    }
    $out = geocamRunBacked($dir, fn() => runChild($dir, $name));
    echo $name . ":\n";
    check('response is ' . $expected, $out === $expected, $failures);
    $extra($dir);
    exec('rm -rf ' . escapeshellarg($dir));
}

scenario('valid', '1', function (string $dir) use (&$failures): void {
    $posts = json_decode((string)file_get_contents($dir . '/posts/posts.json'), true);
    $last = is_array($posts) ? end($posts) : null;
    check('post appended with next id', is_array($last) && ($last['id'] ?? null) === 11, $failures);
    check('image file written', file_exists($dir . '/posts/post11.png'), $failures);
    $users = json_decode((string)file_get_contents($dir . '/php/users.json'), true);
    check('postCount incremented', is_array($users) && (int)($users[0]['postCount'] ?? 0) === 1, $failures);
    if (extension_loaded('gd')) {
        check('thumbnail written', file_exists($dir . '/posts/smallPost11.jpg'), $failures);
    }
});

// First post ever: posts.json does not exist yet. The endpoint must create it
// with a real first id instead of failing on count(null).
scenario('fresh', '1', function (string $dir) use (&$failures): void {
    $posts = json_decode((string)file_get_contents($dir . '/posts/posts.json'), true);
    check('new posts.json has one post with id 1',
        is_array($posts) && count($posts) === 1 && ($posts[0]['id'] ?? null) === 1, $failures);
    check('image file written', file_exists($dir . '/posts/post1.png'), $failures);
}, function (string $dir): void {
    @unlink($dir . '/posts/posts.json');
});

scenario('badimage', 'badImage', function (string $dir) use (&$failures): void {
    check('no image written', !file_exists($dir . '/posts/post11.png'), $failures);
});

scenario('toobig', 'tooBig', function (string $dir) use (&$failures): void {
    check('no image written', !file_exists($dir . '/posts/post11.png'), $failures);
});

scenario('badsession', 'badSession', function (string $dir) use (&$failures): void {
    check('no image written', !file_exists($dir . '/posts/post11.png'), $failures);
});

scenario('badrequest', 'badRequest', function (string $dir) use (&$failures): void {
});

scenario('postmax', 'tooBig', function (string $dir) use (&$failures): void {
});

scenario('file', '1', function (string $dir) use (&$failures): void {
    $posts = json_decode((string)file_get_contents($dir . '/posts/posts.json'), true);
    $last = is_array($posts) ? end($posts) : null;
    check('file upload appended with next id', is_array($last) && ($last['id'] ?? null) === 11, $failures);
    check('png filename recorded', is_array($last) && ($last['image'] ?? null) === 'post11.png', $failures);
    check('image file written', file_exists($dir . '/posts/post11.png'), $failures);
});

scenario('fileerror', 'tooBig', function (string $dir) use (&$failures): void {
    check('no image written', !file_exists($dir . '/posts/post11.png'), $failures);
});

scenario('filejpg', '1', function (string $dir) use (&$failures): void {
    $posts = json_decode((string)file_get_contents($dir . '/posts/posts.json'), true);
    $last = is_array($posts) ? end($posts) : null;
    check('jpeg upload appended with next id', is_array($last) && ($last['id'] ?? null) === 11, $failures);
    check('jpeg filename recorded', is_array($last) && ($last['image'] ?? null) === 'post11.jpg', $failures);
    check('jpeg file written', file_exists($dir . '/posts/post11.jpg'), $failures);
    check('no png written', !file_exists($dir . '/posts/post11.png'), $failures);
});

scenario('filebad', 'badImage', function (string $dir) use (&$failures): void {
    check('no jpeg written', !file_exists($dir . '/posts/post11.jpg'), $failures);
}, function (string $dir): void {
    file_put_contents($dir . '/php/upload.jpg', 'not really an image');
});

if ($failures > 0) {
    echo "\n" . $failures . " assertion(s) failed\n";
    exit(1);
}

echo "\nall upload smoke tests passed\n";
