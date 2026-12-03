<?php
/**
 * Password storage helpers.
 *
 * New and changed passwords are stored with password_hash() (bcrypt via
 * PASSWORD_DEFAULT). Accounts created before this change still hold the
 * legacy unsalted SHA-256 hex digest. Those keep working, and signIn.php
 * upgrades them to bcrypt on their next successful sign-in.
 */

/** Legacy format: 64 lowercase hex characters (unsalted SHA-256). */
function isLegacyPasswordHash(string $stored): bool
{
    return preg_match('/^[0-9a-f]{64}$/', $stored) === 1;
}

/** Hash a new or changed password. */
function hashPassword(string $plain): string
{
    return password_hash($plain, PASSWORD_DEFAULT);
}

/** Check a submitted password against a stored hash in either format. */
function verifyPassword(string $plain, $stored): bool
{
    // A user record without a usable hash must simply fail to verify.
    if (!is_string($stored) || $stored === '') {
        return false;
    }
    if (isLegacyPasswordHash($stored)) {
        return hash_equals($stored, hash("sha256", $plain, false));
    }
    return password_verify($plain, $stored);
}
?>
