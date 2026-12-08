<?php
/**
 * decrypt.php — Standalone decryption utility
 *
 * Provides AES-256-GCM decryption functions only.
 * Include this file only in contexts that are authorised to read sensitive data
 * (AI assistant, export, admin configuration panel).
 *
 * Usage:
 *   require_once __DIR__.'/decrypt.php';
 *   $plain = decrypt_field("ENC:base64...");   // => "9876543210"
 *   $plain = decrypt_field("plain text");       // => "plain text" (passthrough)
 *   $row   = decrypt_student_row($rowArray);    // decrypt all sensitive cols
 */

if (!defined('ENC_SECRET')) {
    define('ENC_SECRET', 'placement-ai-enc-secret-gsssietw-2026!!');
}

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
 * Derive the same 32-byte AES-256 key used by encrypt.php.
 */
function _decrypt_key(): string {
    static $key = null;
    if ($key === null) {
        $key = hash('sha256', 'placement-enc:' . ENC_SECRET, true);
    }
    return $key;
}

/**
 * Decrypt a single encrypted value.
 *
 * Accepts "ENC:<base64>" format produced by encrypt_field().
 * If the value does not start with "ENC:" it is returned as-is (passthrough).
 * Returns '' for null/empty input.
 * Returns '[decryption error]' if the ciphertext is corrupt.
 *
 * @param string|null $value  Possibly-encrypted value
 * @return string             Decrypted plaintext
 */
function decrypt_field(?string $value): string {
    if ($value === null || $value === '') return '';
    if (!str_starts_with($value, 'ENC:')) return $value; // not encrypted

    $raw = base64_decode(substr($value, 4));
    if ($raw === false || strlen($raw) < 29) return '[decryption error]';

    $iv  = substr($raw, 0, 12);   // 96-bit IV
    $tag = substr($raw, 12, 16);  // 128-bit auth tag
    $ct  = substr($raw, 28);      // remaining ciphertext

    $plain = openssl_decrypt(
        $ct,
        'aes-256-gcm',
        _decrypt_key(),
        OPENSSL_RAW_DATA,
        $iv,
        $tag
    );

    return $plain === false ? '[decryption error]' : $plain;
}

/**
 * Decrypt all sensitive fields in a student row array.
 *
 * Fields listed in SENSITIVE_FIELDS are decrypted in-place.
 *
 * @param array $row  Associative array possibly containing encrypted fields
 * @return array      Row with sensitive fields decrypted to plaintext
 */
function decrypt_student_row(array $row): array {
    foreach (SENSITIVE_FIELDS as $field) {
        if (isset($row[$field])) {
            $row[$field] = decrypt_field($row[$field]);
        }
    }
    return $row;
}

/**
 * Mask a value for safe display (shows last 4 chars, rest as bullets).
 * Encrypted values are shown as "••••••••" without decrypting.
 *
 * @param string|null $value
 * @return string
 */
function mask_field(?string $value): string {
    if ($value === null || $value === '') return '';
    if (str_starts_with($value, 'ENC:')) return '••••••••';
    $len = mb_strlen($value);
    if ($len <= 4) return str_repeat('•', $len);
    return str_repeat('•', max(4, $len - 4)) . mb_substr($value, -4);
}

// ── Backward-compatible aliases ───────────────────────────────────────────────
if (!function_exists('dec_field')) {
    function dec_field(?string $value): string {
        return decrypt_field($value);
    }
}
if (!function_exists('dec_student_row')) {
    function dec_student_row(array $row): array {
        return decrypt_student_row($row);
    }
}
