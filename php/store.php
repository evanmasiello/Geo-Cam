<?php
/**
 * Data store shared by every endpoint. See docs/rfc/sqlite-migration.md.
 *
 * Two backends share one API, so endpoint logic does not change:
 *   json   - the original flat files (users.json, ../posts/posts.json, ...)
 *   sqlite - php/db/geocam.sqlite, one table per collection. Each row holds
 *            the record as JSON, its key, and its position in the old array,
 *            so records round-trip exactly.
 * The backend comes from php/db/backend (absent means json).
 *
 * Locking: every request takes one write lock on first access. In sqlite mode
 * that is BEGIN IMMEDIATE, in json mode an exclusive flock. Read-modify-write
 * cycles therefore cannot interleave, and the old status.txt lock is no longer
 * needed. Changes are persisted inside the lock and committed when the request
 * ends. php/db/freeze makes every request answer 503 (used during a cutover).
 */

final class Store
{
    /** Collection name => JSON file, relative to this directory. */
    const COLLECTIONS = [
        'users' => 'users.json',
        'posts' => '../posts/posts.json',
        'sessions' => 'sessions.json',
        'mailKeys' => 'mailKeys.json',
        'forgotKeys' => 'forgotKeys.json',
        'flags' => 'flags.json',
        'commentFlags' => 'commentFlags.json',
        'blockedWords' => 'blockedWords.json',
    ];

    /** Field that identifies a record. Null means records are plain values. */
    const KEY_FIELDS = [
        'users' => 'id',
        'posts' => 'id',
        'sessions' => 'key',
        'mailKeys' => 'key',
        'forgotKeys' => 'key',
        'flags' => 'id',
        'commentFlags' => 'id',
        'blockedWords' => null,
    ];

    const DENY_HTACCESS = "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n";

    private static $pdo = null;
    private static $inTx = false;
    private static $txBackend = null;
    private static $lock = null;
    private static $failed = false;
    private static $hooks = false;

    public static function dbDir(): string
    {
        return __DIR__ . '/db';
    }

    public static function jsonPath(string $name): string
    {
        return __DIR__ . '/' . self::COLLECTIONS[$name];
    }

    private static function table(string $name): string
    {
        if (!array_key_exists($name, self::COLLECTIONS)) {
            throw new InvalidArgumentException("unknown collection $name");
        }
        return 'c_' . $name;
    }

    public static function ensureDbDir(): void
    {
        $dir = self::dbDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        if (!file_exists($dir . '/.htaccess')) {
            file_put_contents($dir . '/.htaccess', self::DENY_HTACCESS);
        }
    }

    /** Which backend is active. Read from disk every time so a flip is seen. */
    public static function backend(): string
    {
        $flag = self::dbDir() . '/backend';
        $value = is_file($flag) ? trim((string)file_get_contents($flag)) : '';
        return $value === 'sqlite' ? 'sqlite' : 'json';
    }

    public static function setBackend(string $name): void
    {
        self::ensureDbDir();
        file_put_contents(self::dbDir() . '/backend', $name);
    }

    private static function frozen(): bool
    {
        return file_exists(self::dbDir() . '/freeze');
    }

    private static function refuse(): void
    {
        http_response_code(503);
        header('Retry-After: 60');
        echo 'maintenance';
        exit;
    }

    private static function registerHooks(): void
    {
        if (self::$hooks) {
            return;
        }
        self::$hooks = true;
        register_shutdown_function([self::class, 'finish']);
        set_exception_handler(function (Throwable $e) {
            self::$failed = true;
            error_log('store: ' . get_class($e) . ': ' . $e->getMessage());
            http_response_code(500);
            echo 'error';
            exit;
        });
    }

    /**
     * Take the request's write lock. Re-checks the freeze flag and the backend
     * after locking, so a request that was waiting during a cutover moves to
     * the new backend instead of writing to the old one.
     */
    public static function begin(): void
    {
        if (self::$inTx) {
            return;
        }
        self::ensureDbDir();
        self::registerHooks();

        for ($attempt = 0; $attempt < 50; $attempt++) {
            if (self::frozen()) {
                self::refuse();
            }
            $want = self::backend();

            if ($want === 'sqlite') {
                $pdo = self::pdo();
                try {
                    $pdo->exec('BEGIN IMMEDIATE');
                } catch (PDOException $e) {
                    error_log('store: busy: ' . $e->getMessage());
                    self::refuse();
                }
                if (self::frozen() || self::backend() !== 'sqlite') {
                    $pdo->exec('ROLLBACK');
                    continue;
                }
                self::$txBackend = 'sqlite';
            } else {
                $handle = fopen(self::dbDir() . '/store.lock', 'c');
                flock($handle, LOCK_EX);
                if (self::frozen() || self::backend() !== 'json') {
                    flock($handle, LOCK_UN);
                    fclose($handle);
                    continue;
                }
                self::$lock = $handle;
                self::$txBackend = 'json';
            }

            self::$inTx = true;
            return;
        }
        self::refuse();
    }

    public static function commit(): void
    {
        if (!self::$inTx) {
            return;
        }
        if (self::$txBackend === 'sqlite') {
            self::$pdo->exec('COMMIT');
        } else {
            flock(self::$lock, LOCK_UN);
            fclose(self::$lock);
            self::$lock = null;
        }
        self::$inTx = false;
        self::$txBackend = null;
    }

    private static function rollbackTx(): void
    {
        if (!self::$inTx) {
            return;
        }
        if (self::$txBackend === 'sqlite') {
            self::$pdo->exec('ROLLBACK');
        } else {
            // JSON writes already reached the files; releasing the lock is all
            // that can be done here, which matches the old behaviour.
            flock(self::$lock, LOCK_UN);
            fclose(self::$lock);
            self::$lock = null;
        }
        self::$inTx = false;
        self::$txBackend = null;
    }

    /** Shutdown hook: commit the request's changes, or roll them back on a fatal error. */
    public static function finish(): void
    {
        $err = error_get_last();
        if ($err !== null && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
            self::$failed = true;
        }
        if (self::$failed) {
            self::rollbackTx();
        } else {
            self::commit();
        }
    }

    private static function pdo(): PDO
    {
        if (self::$pdo === null) {
            self::ensureDbDir();
            $pdo = new PDO('sqlite:' . self::dbDir() . '/geocam.sqlite');
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            $pdo->exec('PRAGMA busy_timeout = 10000');
            $existing = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN);
            foreach (array_keys(self::COLLECTIONS) as $name) {
                $t = self::table($name);
                if (!in_array($t, $existing, true)) {
                    $pdo->exec("CREATE TABLE $t (pos INTEGER NOT NULL, k TEXT NOT NULL PRIMARY KEY, doc TEXT NOT NULL)");
                    $pdo->exec("CREATE INDEX {$t}_pos ON $t (pos)");
                }
            }
            self::$pdo = $pdo;
        }
        return self::$pdo;
    }

    /** All records of a collection, in their original order, as decoded objects. */
    public static function all(string $name): array
    {
        self::begin();
        if (self::$txBackend === 'json') {
            return self::readJsonList(self::jsonPath($name), $name);
        }
        $rows = self::pdo()->query('SELECT doc FROM ' . self::table($name) . ' ORDER BY pos')->fetchAll(PDO::FETCH_COLUMN);
        $out = [];
        foreach ($rows as $doc) {
            $out[] = json_decode($doc);
        }
        return $out;
    }

    /** Whether the collection's datastore exists (replaces file_exists() checks). */
    public static function has(string $name): bool
    {
        self::begin();
        if (self::$txBackend === 'json') {
            return file_exists(self::jsonPath($name));
        }
        return true;
    }

    /** Replace a collection with the given list. Returns false on failure. */
    public static function save(string $name, array $records): bool
    {
        self::begin();
        $records = array_values($records);
        if (self::$txBackend === 'json') {
            $json = json_encode($records);
            if ($json === false) {
                return false;
            }
            $path = self::jsonPath($name);
            $tmp = $path . '.tmp';
            if (file_put_contents($tmp, $json) !== strlen($json)) {
                @unlink($tmp);
                return false;
            }
            return rename($tmp, $path);
        }
        return self::saveRows(self::pdo(), $name, $records);
    }

    /** Read a JSON list file. A missing or empty file is an empty list. */
    private static function readJsonList(string $path, string $name): array
    {
        if (!file_exists($path)) {
            return [];
        }
        $raw = (string)file_get_contents($path);
        if (trim($raw) === '') {
            return [];
        }
        $data = json_decode($raw);
        if (!is_array($data)) {
            throw new RuntimeException("$name is not a JSON array");
        }
        return $data;
    }

    /** Stable key for a record: its identifying field if unique, otherwise its position. */
    private static function recordKey(string $name, $record, int $pos, array $seen): string
    {
        if ($name === 'blockedWords') {
            if (is_string($record) && $record !== '' && !isset($seen['w:' . $record])) {
                return 'w:' . $record;
            }
            return '#' . $pos;
        }
        $field = self::KEY_FIELDS[$name];
        if ($field !== null && is_object($record) && isset($record->$field)
            && (is_int($record->$field) || is_string($record->$field))) {
            $candidate = (string)$record->$field;
            if (!isset($seen[$candidate])) {
                return $candidate;
            }
        }
        return '#' . $pos;
    }

    /** Write rows so the table equals $records. Only changed rows are written. */
    private static function saveRows(PDO $pdo, string $name, array $records): bool
    {
        $t = self::table($name);
        $current = [];
        foreach ($pdo->query("SELECT k, pos, doc FROM $t")->fetchAll() as $row) {
            $current[$row['k']] = [(int)$row['pos'], $row['doc']];
        }

        $upsert = $pdo->prepare("INSERT INTO $t (pos, k, doc) VALUES (?, ?, ?) "
            . "ON CONFLICT(k) DO UPDATE SET pos = excluded.pos, doc = excluded.doc");
        $seen = [];
        foreach ($records as $pos => $record) {
            $key = self::recordKey($name, $record, $pos, $seen);
            $seen[$key] = true;
            $doc = json_encode($record);
            if ($doc === false) {
                return false;
            }
            if (isset($current[$key]) && $current[$key][0] === $pos && $current[$key][1] === $doc) {
                continue;
            }
            $upsert->execute([$pos, $key, $doc]);
        }

        $delete = $pdo->prepare("DELETE FROM $t WHERE k = ?");
        foreach (array_keys($current) as $key) {
            if (!isset($seen[(string)$key])) {
                $delete->execute([(string)$key]);
            }
        }
        return true;
    }

    /**
     * Import every JSON collection into SQLite, replacing the database content.
     * The caller must hold exclusive access (see maintenance()).
     */
    public static function importFromJson(): array
    {
        self::ensureDbDir();
        $pdo = self::pdo();
        $report = [];
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            foreach (array_keys(self::COLLECTIONS) as $name) {
                $records = array_values(self::readJsonList(self::jsonPath($name), $name));
                $pdo->exec('DELETE FROM ' . self::table($name));
                if (!self::saveRows($pdo, $name, $records)) {
                    throw new RuntimeException("$name could not be encoded");
                }
                $report[$name] = count($records);
            }
            $pdo->exec('COMMIT');
        } catch (Throwable $e) {
            $pdo->exec('ROLLBACK');
            throw $e;
        }
        return $report;
    }

    /** Re-encode every collection and compare it with the JSON source. */
    public static function verifyAgainstJson(): array
    {
        $pdo = self::pdo();
        $report = [];
        foreach (array_keys(self::COLLECTIONS) as $name) {
            $source = array_values(self::readJsonList(self::jsonPath($name), $name));
            $rows = $pdo->query('SELECT doc FROM ' . self::table($name) . ' ORDER BY pos')->fetchAll(PDO::FETCH_COLUMN);
            $copy = array_map('json_decode', $rows);
            $report[$name] = [
                'sourceCount' => count($source),
                'databaseCount' => count($rows),
                'identical' => json_encode($source) === json_encode($copy),
                'sha256' => hash('sha256', (string)json_encode($copy)),
            ];
        }
        return $report;
    }

    /** Write every collection back to its JSON file (rollback path). */
    public static function exportToJson(): array
    {
        $report = [];
        foreach (array_keys(self::COLLECTIONS) as $name) {
            $records = array_map('json_decode', self::pdo()->query('SELECT doc FROM ' . self::table($name) . ' ORDER BY pos')->fetchAll(PDO::FETCH_COLUMN));
            $json = json_encode(array_values($records));
            $path = self::jsonPath($name);
            @mkdir(dirname($path), 0755, true);
            $tmp = $path . '.tmp';
            if ($json === false || file_put_contents($tmp, $json) !== strlen($json) || !rename($tmp, $path)) {
                throw new RuntimeException("could not export $name");
            }
            $report[$name] = count($records);
        }
        return $report;
    }

    /**
     * Cutover and rollback orchestration. Freezes writers, waits for in-flight
     * requests (by taking the lock they use), runs the step and releases.
     */
    public static function maintenance(string $action): array
    {
        self::ensureDbDir();
        if ($action === 'status') {
            return ['backend' => self::backend(), 'frozen' => file_exists(self::dbDir() . '/freeze')];
        }
        if ($action === 'dryrun') {
            // Rehearse the import on live data without changing the backend.
            // The live database is only ever written by the sqlite backend, so
            // refuse if it is already the active one.
            if (self::backend() !== 'json') {
                throw new RuntimeException('backend is already sqlite; dry run refused');
            }
            $handle = fopen(self::dbDir() . '/store.lock', 'c');
            flock($handle, LOCK_EX);
            try {
                $report = ['imported' => self::importFromJson(), 'verify' => self::verifyAgainstJson()];
            } finally {
                flock($handle, LOCK_UN);
                fclose($handle);
            }
            $report['backend'] = 'json';
            return $report;
        }
        if ($action === 'freeze') {
            file_put_contents(self::dbDir() . '/freeze', date('c'));
            return ['frozen' => true];
        }
        if ($action === 'unfreeze') {
            @unlink(self::dbDir() . '/freeze');
            return ['frozen' => false];
        }
        if (!file_exists(self::dbDir() . '/freeze')) {
            throw new RuntimeException('freeze the store before running ' . $action);
        }
        if ($action === 'import') {
            // Importing JSON over a live SQLite store would discard newer data.
            if (self::backend() !== 'json') {
                throw new RuntimeException('backend is already sqlite; nothing to import');
            }
            // Wait for any in-flight json-mode request to finish.
            $handle = fopen(self::dbDir() . '/store.lock', 'c');
            flock($handle, LOCK_EX);
            try {
                $report = ['imported' => self::importFromJson()];
                $report['verify'] = self::verifyAgainstJson();
                $ok = true;
                foreach ($report['verify'] as $row) {
                    $ok = $ok && $row['identical'];
                }
                if (!$ok) {
                    throw new RuntimeException('verification failed; backend not changed');
                }
                self::setBackend('sqlite');
                $report['backend'] = 'sqlite';
            } finally {
                flock($handle, LOCK_UN);
                fclose($handle);
            }
            return $report;
        }
        if ($action === 'rollback') {
            // Exporting a stale database over the JSON files would lose changes.
            if (self::backend() !== 'sqlite') {
                throw new RuntimeException('backend is not sqlite; nothing to roll back');
            }
            $pdo = self::pdo();
            $pdo->exec('BEGIN IMMEDIATE');
            try {
                $report = ['exported' => self::exportToJson()];
                $pdo->exec('COMMIT');
            } catch (Throwable $e) {
                $pdo->exec('ROLLBACK');
                throw $e;
            }
            self::setBackend('json');
            $report['backend'] = 'json';
            return $report;
        }
        throw new InvalidArgumentException("unknown action $action");
    }
}
