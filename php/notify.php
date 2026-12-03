<?php
/**
 * Shared notification and action-log helpers. One copy for every endpoint.
 *
 * sendMessage() posts to the Discord webhook in discord.txt, with short
 * timeouts so a dead webhook cannot hold a request. logAction() appends one
 * line to the daily log under an flock, so it never waits on a stale file.
 */

function sendMessage($msg)
{
    $file = __DIR__ . '/discord.txt';
    if (!file_exists($file)) {
        return;
    }

    $webhookurl = trim((string)file_get_contents($file));
    if ($webhookurl === '') {
        return;
    }

    $json_data = json_encode([
        'content' => $msg,
        'tts' => false,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    $ch = curl_init($webhookurl);
    if ($ch === false) {
        return;
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-type: application/json']);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $json_data);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
    curl_setopt($ch, CURLOPT_HEADER, 0);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    // A dead webhook must not pin a PHP worker (and the response).
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    curl_setopt($ch, CURLOPT_NOSIGNAL, 1);
    curl_exec($ch);
    curl_close($ch);
}

function logAction($msgLog)
{
    $timeLog = strval(round(microtime(true)));
    $dateLog = gmdate('Y-m-d', intval($timeLog));
    $logDir = __DIR__ . '/../logs';
    $logFile = $logDir . '/log' . $dateLog . '.txt';

    $lock = @fopen($logDir . '/logWrite.lock', 'c');
    if ($lock !== false) {
        flock($lock, LOCK_EX);
    }
    try {
        $line = $timeLog . ' ' . $msgLog;
        $contents = file_exists($logFile) ? file_get_contents($logFile) . "\n" . $line : $line;
        file_put_contents($logFile, $contents);
        @chmod($logFile, 0640);
    } finally {
        if ($lock !== false) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

function ordinal($number)
{
    $ends = ['th', 'st', 'nd', 'rd', 'th', 'th', 'th', 'th', 'th', 'th'];
    if ((($number % 100) >= 11) && (($number % 100) <= 13)) {
        return $number . 'th';
    }
    return $number . $ends[$number % 10];
}
