<?php
/**
 * Remove malformed or expired session records before adding a new session.
 * The app's existing session validity window is 90 days (7,776,000 seconds).
 *
 * @param array $sessions Decoded session records.
 * @param int|null $now Current Unix timestamp (injectable for tests).
 * @return array Reindexed session records that are still within the validity window.
 */
function pruneExpiredSessions(array $sessions, ?int $now = null): array
{
    if ($now === null) {
        $now = time();
    }

    $activeSessions = [];

    foreach ($sessions as $session) {
        if (!is_object($session)
            || !isset($session->key, $session->userId, $session->time)
            || !is_numeric($session->time)) {
            continue;
        }

        // Match the session validation rule used by the API endpoints.
        if ($now - intval($session->time) < 7776000) {
            $activeSessions[] = $session;
        }
    }

    return $activeSessions;
}
?>
