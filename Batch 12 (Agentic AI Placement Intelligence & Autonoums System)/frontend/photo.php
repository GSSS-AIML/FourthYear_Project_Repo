<?php
/**
 * photo.php — Stream a student's profile photo by USN.
 *   photo.php?usn=4GW23CI003   →  ../photos/<USN>.{jpg,jpeg,png}
 *
 * Returns the image bytes with the correct Content-Type, or a lightweight SVG
 * placeholder when no photo file exists — so an <img> always renders something.
 */
require_once __DIR__.'/config.php';
@ini_set('display_errors', 0);

// USNs are alphanumeric (e.g. 4GW23CI003); strip anything else to prevent path traversal.
$usn = preg_replace('/[^A-Za-z0-9]/', '', $_GET['usn'] ?? '');
if ($usn === '') {
    http_response_code(404);
    exit('Missing USN');
}

$photosDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'photos';
$found     = null;
foreach (['jpg', 'jpeg', 'png', 'JPG', 'JPEG', 'PNG'] as $ext) {
    $candidate = $photosDir . DIRECTORY_SEPARATOR . $usn . '.' . $ext;
    if (is_file($candidate)) {
        $found = $candidate;
        break;
    }
}

if ($found !== null) {
    $ext  = strtolower(pathinfo($found, PATHINFO_EXTENSION));
    $mime = $ext === 'png' ? 'image/png' : 'image/jpeg';
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($found));
    // USN → photo mapping is stable; cache aggressively on the client.
    header('Cache-Control: public, max-age=604800, immutable');
    readfile($found);
    exit;
}

// No photo on disk → return an SVG avatar placeholder (still a valid <img> source).
header('Content-Type: image/svg+xml');
header('Cache-Control: no-cache');
echo '<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 64 64">'
   . '<rect width="64" height="64" rx="8" fill="#2a2f42"/>'
   . '<circle cx="32" cy="24" r="11" fill="#6b7280"/>'
   . '<path d="M12 57c0-12 9-19 20-19s20 7 20 19z" fill="#6b7280"/>'
   . '</svg>';
