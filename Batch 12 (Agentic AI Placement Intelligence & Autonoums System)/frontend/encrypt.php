<?php
/**
 * encrypt.php — Standalone encryption utility
 *
 * Provides AES-256-GCM encryption functions only.
 * Include this file wherever you need to encrypt data.
 * Never include decrypt.php alongside this for write-only contexts.
 *
 * Usage:
 *   require_once __DIR__.'/encrypt.php';
 *   $encrypted = encrypt_field("9876543210");   // => "ENC:base64..."
 *   $row       = encrypt_student_row($rowArray); // encrypt all sensitive cols
 */

if (!defined('ENC_SECRET')) {
    define('ENC_SECRET', 'placement-ai-enc-secret-gsssietw-2026!!');
}

// ── Sensitive columns that must always be encrypted at rest ──────────────────
if (!defined('SENSITIVE_FIELDS')) {
    define('SENSITIVE_FIELDS', [
        'mobile',
        'DOB',
        'Adhaar',
        'PAN',
        'DL',
        'Passport',
        'FatherMobile',
        'FatherEmailId',
        'MotherMobile',
        'MotherEmailId',
        'RESUME',
        'PermanentAddress',
        '10thInstitution',
        'XIInstitution',
        'XIIInstitution',
        'DIPLOMAInstitution',
    ]);
}

/**
 * Derive a 32-byte AES-256 key from ENC_SECRET using SHA-256.
 */
function _encrypt_key(): string {
    static $key = null;
    if ($key === null) {
        $key = hash('sha256', 'placement-enc:' . ENC_SECRET, true);
    }
    return $key;
}

/**
 * Encrypt a single plaintext value using AES-256-GCM.
 *
 * Returns "ENC:<base64(iv[12] + tag[16] + ciphertext)>"
 * Returns '' if input is null or empty.
 * Returns the input unchanged if it is already encrypted (starts with "ENC:").
 *
 * @param string|null $value  The plaintext to encrypt
 * @return string             Encrypted string with ENC: prefix, or ''
 */
function encrypt_field(?string $value): string {
    if ($value === null || $value === '') return '';
    if (str_starts_with($value, 'ENC:')) return $value; // idempotent

    $key = _encrypt_key();
    $iv  = random_bytes(12);   // 96-bit IV — required for AES-GCM
    $tag = '';

    $ct = openssl_encrypt(
        $value,
        'aes-256-gcm',
        $key,
        OPENSSL_RAW_DATA,
        $iv,
        $tag,
        '',
        16                     // 128-bit authentication tag
    );

    if ($ct === false) {
        // openssl unavailable — return plaintext as fallback (should never happen)
        return $value;
    }

    return 'ENC:' . base64_encode($iv . $tag . $ct);
}

/**
 * Encrypt all sensitive fields in a student row array.
 *
 * Fields listed in SENSITIVE_FIELDS are encrypted in-place.
 * enc_flag is set to 1 if any field was encrypted.
 *
 * @param array $row  Associative array of student data
 * @return array      Row with sensitive fields encrypted
 */
function encrypt_student_row(array $row): array {
    $encryptedAny = false;
    foreach (SENSITIVE_FIELDS as $field) {
        if (!empty($row[$field])) {
            $row[$field]  = encrypt_field((string)$row[$field]);
            $encryptedAny = true;
        }
    }
    if ($encryptedAny) {
        $row['enc_flag'] = 1;
    }
    return $row;
}

/**
 * Returns true if a value is currently stored as encrypted.
 *
 * @param string|null $value
 * @return bool
 */
function is_encrypted(?string $value): bool {
    return $value !== null && str_starts_with($value, 'ENC:');
}

// ── Backward-compatible aliases (used in upload.php / existing code) ─────────
// enc_field() — same as encrypt_field()
if (!function_exists('enc_field')) {
    function enc_field(?string $value): string {
        return encrypt_field($value);
    }
}
if (!function_exists('enc_student_row')) {
    function enc_student_row(array $row): array {
        return encrypt_student_row($row);
    }
}
