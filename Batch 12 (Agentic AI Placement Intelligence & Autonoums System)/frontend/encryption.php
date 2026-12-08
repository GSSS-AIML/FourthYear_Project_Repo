<?php
/**
 * encryption.php — Backward-compatibility shim
 *
 * This file delegates to the two dedicated files:
 *   encrypt.php  — encryption-only functions
 *   decrypt.php  — decryption-only functions
 *
 * Existing code that require_once's encryption.php continues to work unchanged.
 */

require_once __DIR__ . '/encrypt.php';
require_once __DIR__ . '/decrypt.php';
