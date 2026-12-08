<?php
/**
 * upload.php â€” Excel â†’ Database importer
 *
 * POST modes:
 *   type=full    â†’ Full student upload (creates / overwrites rows by USN)
 *   type=partial â†’ Partial column update (USN must exist; only provided columns updated)
 *   type=update  â†’ Single-student field update via AJAX
 *
 * GET  ?action=usn_list  â†’ Returns all USNs as JSON (for update dropdown)
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/encrypt.php';
require_once __DIR__ . '/decrypt.php';
header('Content-Type: application/json; charset=utf-8');
@ini_set('display_errors', 0);

// â”€â”€ GET: return USN list â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $action = $_GET['action'] ?? '';
    if ($action === 'usn_list') {
        try {
            $pdo  = db();
            $rows = $pdo->query("SELECT id, usn, name, dept, batch FROM student ORDER BY usn")->fetchAll();
            echo json_encode($rows);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(['error' => $e->getMessage()]);
        }
    } elseif ($action === 'student_fields') {
        // All updatable fields for the update modal
        $fields = [
            ['key'=>'name',          'label'=>'Full Name'],
            ['key'=>'FirstName',     'label'=>'First Name'],
            ['key'=>'LastName',      'label'=>'Last Name'],
            ['key'=>'email',         'label'=>'Email'],
            ['key'=>'mobile',        'label'=>'Mobile (sensitive)','sensitive'=>true],
            ['key'=>'DOB',           'label'=>'Date of Birth (sensitive)','sensitive'=>true],
            ['key'=>'Gender',        'label'=>'Gender'],
            ['key'=>'BloodGroup',    'label'=>'Blood Group'],
            ['key'=>'Adhaar',        'label'=>'Adhaar Number (sensitive)','sensitive'=>true],
            ['key'=>'PAN',           'label'=>'PAN Number (sensitive)','sensitive'=>true],
            ['key'=>'DL',            'label'=>'DL Number (sensitive)','sensitive'=>true],
            ['key'=>'Passport',      'label'=>'Passport (sensitive)','sensitive'=>true],
            ['key'=>'dept',          'label'=>'Department'],
            ['key'=>'batch',         'label'=>'Batch Year'],
            ['key'=>'CGPA',          'label'=>'CGPA'],
            ['key'=>'backlogs',      'label'=>'Active Backlogs'],
            ['key'=>'SGPA1',         'label'=>'SGPA Semester 1'],
            ['key'=>'SGPA2',         'label'=>'SGPA Semester 2'],
            ['key'=>'SGPA3',         'label'=>'SGPA Semester 3'],
            ['key'=>'SGPA4',         'label'=>'SGPA Semester 4'],
            ['key'=>'SGPA5',         'label'=>'SGPA Semester 5'],
            ['key'=>'SGPA6',         'label'=>'SGPA Semester 6'],
            ['key'=>'SGPA7',         'label'=>'SGPA Semester 7'],
            ['key'=>'SGPA8',         'label'=>'SGPA Semester 8'],
            ['key'=>'10thp',         'label'=>'10th Percentage'],
            ['key'=>'10thBoard',     'label'=>'10th Board'],
            ['key'=>'10thYearofPassing','label'=>'10th Year'],
            ['key'=>'10thInstitution','label'=>'10th Institution (sensitive)','sensitive'=>true],
            ['key'=>'12thp',         'label'=>'12th Percentage'],
            ['key'=>'XIIBoard',      'label'=>'12th/PUC Board'],
            ['key'=>'12thYearofPassing','label'=>'12th Year'],
            ['key'=>'XIIInstitution','label'=>'12th Institution (sensitive)','sensitive'=>true],
            ['key'=>'dipper',        'label'=>'Diploma Percentage'],
            ['key'=>'DIPLOMABoard',  'label'=>'Diploma Board'],
            ['key'=>'DIPLOMAYearofPassing','label'=>'Diploma Year'],
            ['key'=>'DIPLOMAInstitution','label'=>'Diploma Institution (sensitive)','sensitive'=>true],
            ['key'=>'FatherName',    'label'=>'Father Name'],
            ['key'=>'FatherMobile',  'label'=>'Father Mobile (sensitive)','sensitive'=>true],
            ['key'=>'FatherEmailId', 'label'=>'Father Email (sensitive)','sensitive'=>true],
            ['key'=>'MotherName',    'label'=>'Mother Name'],
            ['key'=>'MotherMobile',  'label'=>'Mother Mobile (sensitive)','sensitive'=>true],
            ['key'=>'MotherEmailId', 'label'=>'Mother Email (sensitive)','sensitive'=>true],
            ['key'=>'PermanentAddress','label'=>'Address (sensitive)','sensitive'=>true],
            ['key'=>'City',          'label'=>'City'],
            ['key'=>'State',         'label'=>'State'],
            ['key'=>'LinkedInlink',  'label'=>'LinkedIn URL'],
            ['key'=>'RESUME',        'label'=>'Resume URL (sensitive)','sensitive'=>true],
            ['key'=>'College',       'label'=>'College'],
            ['key'=>'Section',       'label'=>'Section'],
        ];
        echo json_encode($fields);
    } else {
        http_response_code(400);
        echo json_encode(['error' => 'Unknown action']);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'POST only']);
    exit;
}

$type = $_POST['type'] ?? $_GET['type'] ?? 'full';

try {
    $pdo = db();

    // â”€â”€ Single student field update (from Update modal) â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
    if ($type === 'update') {
        $raw   = json_decode(file_get_contents('php://input'), true) ?? [];
        $id    = (int)($raw['id'] ?? 0);
        $field = trim($raw['field'] ?? '');
        $value = $raw['value'] ?? '';

        if (!$id || !$field) {
            echo json_encode(['error' => 'Missing id or field']); exit;
        }

        // Whitelist allowed fields
        $allowed = array_merge(
            ['name','FirstName','LastName','email','Gender','BloodGroup','dept','batch',
             'CGPA','backlogs','SGPA1','SGPA2','SGPA3','SGPA4','SGPA5','SGPA6','SGPA7','SGPA8',
             '10thp','10thBoard','10thYearofPassing','12thp','XIIBoard','12thYearofPassing',
             'dipper','DIPLOMABoard','DIPLOMAYearofPassing','FatherName','MotherName',
             'City','State','LinkedInlink','College','Section'],
            SENSITIVE_FIELDS
        );

        if (!in_array($field, $allowed)) {
            echo json_encode(['error' => "Field '$field' not allowed"]); exit;
        }

        // Encrypt if sensitive
        $storeVal = in_array($field, SENSITIVE_FIELDS) ? enc_field((string)$value) : $value;
        $encFlag  = in_array($field, SENSITIVE_FIELDS) ? 1 : null;

        $stmt = $pdo->prepare("UPDATE student SET `$field` = :v" . ($encFlag ? ", enc_flag = 1" : "") . " WHERE id = :id");
        $stmt->execute([':v' => $storeVal, ':id' => $id]);

        $student = $pdo->prepare("SELECT name, usn FROM student WHERE id = :id");
        $student->execute([':id' => $id]);
        $s = $student->fetch();

        echo json_encode([
            'success' => true,
            'message' => "Updated $field for {$s['name']} ({$s['usn']})",
            'encrypted' => in_array($field, SENSITIVE_FIELDS),
        ]);
        exit;
    }

    // â”€â”€ File upload (full or partial) â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
    if (!isset($_FILES['excel']) || $_FILES['excel']['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['error' => 'No file uploaded or upload error: ' . ($_FILES['excel']['error'] ?? 'no file')]); exit;
    }

    $tmpPath = $_FILES['excel']['tmp_name'];
    $rows    = read_excel($tmpPath);

    if (empty($rows)) {
        echo json_encode(['error' => 'Excel file is empty or could not be parsed']); exit;
    }

    // Normalise headers
    $headers = array_shift($rows);
    $headers = array_map(fn($h) => trim((string)$h), $headers);

    if ($type === 'full') {
        $result = import_full($pdo, $headers, $rows);
    } else {
        $result = import_partial($pdo, $headers, $rows);
    }

    echo json_encode($result);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}

// â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•
// Full import â€” creates or replaces students by USN
// â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•
function import_full(PDO $pdo, array $headers, array $rows): array {
    $inserted = 0; $updated = 0; $skipped = 0; $errors = [];

    // Column map: excel header (lowercase, normalised) â†’ DB column
    $COL_MAP = build_column_map();

    // Build & log the headerâ†’DB mapping for debug feedback
    $headerMap = [];
    foreach ($headers as $header) {
        $key   = norm_header($header);
        $dbCol = resolve_column($key, $COL_MAP);
        $headerMap[$header] = $dbCol ?? '(skipped)';
    }

    foreach ($rows as $ri => $row) {
        // Skip entirely empty rows
        if (empty(array_filter($row, fn($v) => $v !== '' && $v !== null))) { $skipped++; continue; }

        // Build key-value map from this row using fuzzy normalised headers
        $data = [];
        foreach ($headers as $hi => $header) {
            $key   = norm_header($header);
            $val   = trim((string)($row[$hi] ?? ''));
            $dbCol = resolve_column($key, $COL_MAP);
            if ($dbCol !== null && $val !== '') $data[$dbCol] = $val;
        }
        // USN is mandatory
        $usn = $data['usn'] ?? '';
        if (!$usn) { $errors[] = "Row " . ($ri+2) . ": missing USN â€” skipped"; $skipped++; continue; }

        // Build name from parts if full name not provided
        if (empty($data['name'])) {
            $fn = $data['FirstName'] ?? '';
            $ln = $data['LastName'] ?? '';
            if ($fn || $ln) $data['name'] = trim("$fn $ln");
        }

        // Encrypt sensitive fields
        foreach (SENSITIVE_FIELDS as $sf) {
            if (isset($data[$sf]) && $data[$sf] !== '') {
                $data[$sf] = enc_field($data[$sf]);
            }
        }
        $data['enc_flag'] = 1;

        // Check if USN exists
        $exists = $pdo->prepare("SELECT COUNT(*) FROM student WHERE usn = :u");
        $exists->execute([':u' => $usn]);
        $existing = (int)$exists->fetchColumn();

        if ($existing > 0) {  // EXISTS in DB → UPDATE
            // UPDATE
            $sets = implode(', ', array_map(fn($c) => "`$c` = :$c", array_keys($data)));
            $stmt = $pdo->prepare("UPDATE student SET $sets WHERE usn = :usn_key");
            $params = $data;
            $params['usn_key'] = $usn;
            $stmt->execute($params);
            $updated++;
        } else {
            // INSERT
            $cols   = implode(', ', array_map(fn($c) => "`$c`", array_keys($data)));
            $vals   = implode(', ', array_map(fn($c) => ":$c", array_keys($data)));
            $stmt   = $pdo->prepare("INSERT INTO student ($cols) VALUES ($vals)");
            $stmt->execute($data);
            $inserted++;
        }
    }

    return [
        'success'    => true,
        'type'       => 'full',
        'inserted'   => $inserted,
        'updated'    => $updated,
        'skipped'    => $skipped,
        'errors'     => $errors,
        'header_map' => $headerMap,
        'message'    => "Full import done: $inserted new, $updated updated, $skipped skipped",
    ];
}

// â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•
// Partial import â€” updates only the columns present in the Excel
// USN must exist in DB; only provided columns are overwritten
// â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•
function import_partial(PDO $pdo, array $headers, array $rows): array {
    $updated = 0; $not_found = 0; $skipped = 0; $errors = [];
    $COL_MAP = build_column_map();

    // Build & log the headerâ†’DB mapping for debug feedback
    $headerMap = [];
    foreach ($headers as $header) {
        $key   = norm_header($header);
        $dbCol = resolve_column($key, $COL_MAP);
        $headerMap[$header] = $dbCol ?? '(skipped)';
    }

    // Find which DB columns are present in this Excel (excluding USN itself)
    $presentCols = [];
    foreach ($headers as $header) {
        $key   = norm_header($header);
        $dbCol = resolve_column($key, $COL_MAP);
        if ($dbCol && $dbCol !== 'usn') $presentCols[$header] = $dbCol;
    }

    if (empty($presentCols)) {
        return ['error' => 'No recognisable columns found in the Excel. At least USN + one data column required.'];
    }

    foreach ($rows as $ri => $row) {
        if (empty(array_filter($row, fn($v) => $v !== '' && $v !== null))) { $skipped++; continue; }

        $data = [];
        foreach ($headers as $hi => $header) {
            $key   = norm_header($header);
            $val   = trim((string)($row[$hi] ?? ''));
            $dbCol = resolve_column($key, $COL_MAP);
            if ($dbCol !== null && $val !== '') $data[$dbCol] = $val;
        }

        $usn = $data['usn'] ?? '';
        if (!$usn) { $errors[] = "Row " . ($ri+2) . ": missing USN"; $skipped++; continue; }
        unset($data['usn']);

        if (empty($data)) { $skipped++; continue; }

        // Check USN exists
        // COUNT(*) avoids id=0 false-negative (all rows have id=0 in this DB)
        $exists = $pdo->prepare("SELECT COUNT(*) FROM student WHERE usn = :u");
        $exists->execute([':u' => $usn]);
        $found = (int)$exists->fetchColumn();
        if (!$found) { $not_found++; $errors[] = "USN $usn not found in DB â€” skipped"; continue; }

        // Encrypt sensitive fields
        $hasEnc = false;
        foreach (SENSITIVE_FIELDS as $sf) {
            if (isset($data[$sf]) && $data[$sf] !== '') {
                $data[$sf] = enc_field($data[$sf]);
                $hasEnc = true;
            }
        }
        if ($hasEnc) $data['enc_flag'] = 1;

        $sets = implode(', ', array_map(fn($c) => "`$c` = :$c", array_keys($data)));
        $stmt = $pdo->prepare("UPDATE student SET $sets WHERE usn = :usn_key");
        $params = $data;
        $params['usn_key'] = $usn;
        $stmt->execute($params);
        $updated++;
    }

    return [
        'success'    => true,
        'type'       => 'partial',
        'updated'    => $updated,
        'not_found'  => $not_found,
        'skipped'    => $skipped,
        'errors'     => array_slice($errors, 0, 20),
        'header_map' => $headerMap,
        'message'    => "Partial import done: $updated updated, $not_found USNs not found",
    ];
}

// â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•
// Read Excel â†’ array of rows using ZipArchive + SimpleXML (no openpyxl needed)
// â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•
function read_excel(string $path): array {
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) return [];

    // Load shared strings
    $ss = [];
    $ssXml = $zip->getFromName('xl/sharedStrings.xml');
    if ($ssXml) {
        $ssDoc = simplexml_load_string($ssXml);
        if ($ssDoc) {
            foreach ($ssDoc->si as $si) {
                $t = '';
                foreach ($si->r ?? [] as $r) $t .= (string)$r->t;
                if ($t === '') $t = (string)($si->t ?? '');
                $ss[] = $t;
            }
        }
    }

    // Load first sheet
    $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    if (!$sheetXml) return [];

    $sheet = simplexml_load_string($sheetXml);
    if (!$sheet) return [];

    $rows = [];
    $maxCol = 0;

    foreach ($sheet->sheetData->row ?? [] as $row) {
        $rowData = [];
        foreach ($row->c as $cell) {
            $ref  = (string)$cell['r'];
            $type = (string)$cell['t'];
            $col  = col_idx($ref);
            $val  = (string)($cell->v ?? '');

            if ($type === 's') {
                // Shared string
                $val = $ss[(int)$val] ?? '';
            } elseif ($type === 'str') {
                $val = (string)($cell->f ?? $val);
            } elseif ($type === 'b') {
                $val = $val === '1' ? 'TRUE' : 'FALSE';
            }
            // Date serial â†’ keep as number for now
            $rowData[$col] = $val;
            if ($col > $maxCol) $maxCol = $col;
        }
        // Fill gaps
        $filled = [];
        for ($c = 0; $c <= $maxCol; $c++) $filled[] = $rowData[$c] ?? '';
        $rows[] = $filled;
    }

    return $rows;
}

// Convert cell ref "A1" â†’ 0-based column index
function col_idx(string $ref): int {
    preg_match('/([A-Z]+)/', $ref, $m);
    $letters = $m[1] ?? 'A';
    $n = 0;
    foreach (str_split($letters) as $ch) $n = $n * 26 + (ord($ch) - 64);
    return $n - 1;
}

// â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•
// Master column map: normalised Excel header â†’ DB column name
// Covers all columns from your Excel and common variants

// â”€â”€ Normalise a header string for fuzzy matching â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
// Strips ALL punctuation and special chars, lowercases, collapses whitespace.
// Keeps digits so "10th", "12th", "1st", "2nd" etc. are preserved.
function norm_header(string $h): string {
    // Strip newlines / carriage returns first (multi-line cell formulas)
    $h = str_replace(["\n", "\r", "\t"], ' ', $h);
    $h = strtolower($h);
    // Remove everything except letters, digits, spaces
    $h = preg_replace('/[^a-z0-9]+/', ' ', $h);
    // Collapse whitespace
    $h = trim(preg_replace('/\s+/', ' ', $h));
    return $h;
}

/**
 * Resolve a normalised header key to a DB column.
 *
 * Strategy (in priority order):
 *  1. Direct exact match in $COL_MAP  â†’ return mapped value (even null = intentional skip)
 *  2. Key is NOT in map at all         â†’ try similar_text fallback ONLY against
 *     non-null map entries, threshold 0.80, requires matched chars >= 6
 *     to avoid spurious short-string matches.
 *
 * The old bug was running similar_text even when the key WAS already in the
 * map as null (intentional skip), which caused "12th board" (null) to be
 * re-mapped to "10thBoard" via fuzzy match.
 */
function resolve_column(string $key, array $COL_MAP): ?string {
    // 1. Exact match â€” covers both null (skip) and real columns
    if (array_key_exists($key, $COL_MAP)) {
        return $COL_MAP[$key]; // may be null = intentional skip
    }

    // 2. Key not in map at all â€” fuzzy fallback
    //    Only match against non-null entries; require threshold 0.80
    //    AND at least 6 common characters to avoid short-string false positives
    $bestCol   = null;
    $bestRatio = 0.0;
    $kLen      = strlen($key);

    foreach ($COL_MAP as $mapKey => $mapCol) {
        if ($mapCol === null) continue;          // never fuzzy-match to a skip entry
        $mLen = strlen($mapKey);
        $denom = max($kLen, $mLen, 1);
        $common = similar_text($key, $mapKey);
        $ratio  = $common / $denom;
        if ($ratio > $bestRatio && $ratio >= 0.80 && $common >= 6) {
            $bestRatio = $ratio;
            $bestCol   = $mapCol;
        }
    }

    return $bestCol; // null if nothing matched well enough
}

// â”€â”€ Map normalised header â†’ exact DB column name â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
// Keys: lowercase, only alphanumeric + spaces, single spaces, no punctuation.
// null value = intentionally skip this column (do not import).
// DB columns reference: id,usn,name,FirstName,MiddleName,LastName,FullName,DOB,
// Gender,BloodGroup,mobile,email,Adhaar,PAN,enc_flag,DL,Passport,Nationality,
// Domicile,MotherTongue,Religion,Caste,CountryofBirth,StateofBirth,CandidateId,
// FatherName,FatherOccupation,FatherMobile,FatherEmailId,FatherIncome,
// MotherName,MotherOccupation,MotherMobile,MotherEmailId,MotherIncome,
// Degree,dept,ModeofAdmission,AdmissionCategory,AcademicYear,JoiningAcademicYear,
// batch,File,Section,Hostel,EntranceName,
// 10thInstitution,10thBoard,10thYearofPassing,10thp,
// XIInstitution,XIIInstitution,XIIBoard,12thYearofPassing,12thp,
// DIPLOMAInstitution,DIPLOMABoard,DIPLOMASpecialization,DIPLOMAYearofPassing,dipper,
// City,State,Country,PermanentAddress,College,BacklogHistory,backlogs,
// RESUME,LinkedInlink,SGPA1-8,CGPA,register,grup
function build_column_map(): array {
    // Key  = norm_header() output  (lowercase, only a-z 0-9 space, single space)
    // Value = exact DB column name  (null = intentionally skip)
    // DB cols confirmed from SHOW COLUMNS FROM student.
    return [

        // ══ SKIP — no DB column or computed ═══════════════════════════════════
        'sl no'               => null, 'slno'                 => null,
        'sl'                  => null, 's no'                 => null,
        'sno'                 => null, 'sr no'                => null,
        'no'                  => null, '#'                    => null,
        'serial number'       => null, 'serial no'            => null,
        'is registered'       => null, 'student group'        => null,
        'enc flag'            => null, 'register'             => null,
        'grup'                => null, 'file'                 => null,
        // CGPA×10 computed column
        'cgpa in percentage'                      => null,
        'cgpa in percentage formula cgpa x10'     => null,
        'cgpa in percentage formula  cgpa x10'    => null,
        'cgpa in percentage formula'              => null,
        'cgpa x10'            => null, 'cgpa x 10'            => null,
        'cgpa percentage'     => null,
        // skip misc
        'pin code'            => null, 'pincode'              => null,

        // ══ IDENTITY ══════════════════════════════════════════════════════════
        'usn'                 => 'usn',
        'university serial number' => 'usn',
        'university sl no'    => 'usn',
        'name'                => 'name',
        'full name'           => 'name',
        'fullname'            => 'name',
        'student name'        => 'name',
        'students name'       => 'name',
        'first name'          => 'FirstName',
        'firstname'           => 'FirstName',
        'fname'               => 'FirstName',
        'middle name'         => 'MiddleName',
        'middlename'          => 'MiddleName',
        'mname'               => 'MiddleName',
        'last name'           => 'LastName',
        'lastname'            => 'LastName',
        'lname'               => 'LastName',
        'surname'             => 'LastName',
        'candidate id'        => 'CandidateId',
        'candidateid'         => 'CandidateId',
        'candidate id no'     => 'CandidateId',

        // ══ CONTACT ═══════════════════════════════════════════════════════════
        'email'               => 'email',
        'email id'            => 'email',
        'emailid'             => 'email',
        'email address'       => 'email',
        'mail'                => 'email',
        'mail id'             => 'email',
        'e mail'              => 'email',
        'e mail id'           => 'email',
        'student email'       => 'email',
        'mobile'              => 'mobile',
        'mobile number'       => 'mobile',
        'mobilenumber'        => 'mobile',
        'mobile no'           => 'mobile',
        'phone'               => 'mobile',
        'phone number'        => 'mobile',
        'phonenumber'         => 'mobile',
        'phone no'            => 'mobile',
        'ph no'               => 'mobile',
        'ph'                  => 'mobile',
        'mob'                 => 'mobile',
        'mob no'              => 'mobile',
        'contact'             => 'mobile',
        'contact number'      => 'mobile',
        'contact no'          => 'mobile',
        'cell'                => 'mobile',
        'cell number'         => 'mobile',
        'whatsapp'            => 'mobile',
        'whatsapp number'     => 'mobile',

        // ══ PERSONAL ══════════════════════════════════════════════════════════
        'dob'                 => 'DOB',
        'date of birth'       => 'DOB',
        'd o b'               => 'DOB',
        'birth date'          => 'DOB',
        'birthday'            => 'DOB',
        'gender'              => 'Gender',
        'sex'                 => 'Gender',
        'blood group'         => 'BloodGroup',
        'bloodgroup'          => 'BloodGroup',
        'blood type'          => 'BloodGroup',
        'nationality'         => 'Nationality',
        'religion'            => 'Religion',
        'caste'               => 'Caste',
        'domicile'            => 'Domicile',
        'mother tongue'       => 'MotherTongue',
        'mothertongue'        => 'MotherTongue',
        'country of birth'    => 'CountryofBirth',
        'countryofbirth'      => 'CountryofBirth',
        'state of birth'      => 'StateofBirth',
        'stateofbirth'        => 'StateofBirth',

        // ══ ID DOCUMENTS ══════════════════════════════════════════════════════
        'aadhaar'             => 'Adhaar',
        'aadhar'              => 'Adhaar',
        'adhaar'              => 'Adhaar',
        'adhar'               => 'Adhaar',
        'aadhar card number'  => 'Adhaar',
        'aadhaar card number' => 'Adhaar',
        'aadhar number'       => 'Adhaar',
        'aadhaar number'      => 'Adhaar',
        'aadhar card'         => 'Adhaar',
        'aadhaar card'        => 'Adhaar',
        'aadhar no'           => 'Adhaar',
        'aadhaar no'          => 'Adhaar',
        'pan'                 => 'PAN',
        'pan card number'     => 'PAN',
        'pan number'          => 'PAN',
        'pan no'              => 'PAN',
        'pan card'            => 'PAN',
        'pan card no'         => 'PAN',
        'dl'                  => 'DL',
        'driving license'     => 'DL',
        'driving licence'     => 'DL',
        'dl number'           => 'DL',
        'dl no'               => 'DL',
        'driving license number' => 'DL',
        'passport'            => 'Passport',
        'passport number'     => 'Passport',
        'passport no'         => 'Passport',

        // ══ ACADEMIC BASICS ════════════════════════════════════════════════════
        'dept'                => 'dept',
        'branch'              => 'dept',
        'department'          => 'dept',
        'discipline'          => 'dept',
        'college'             => 'College',
        'college name'        => 'College',
        'degree'              => 'Degree',
        'batch'               => 'batch',
        'passing year'        => 'batch',
        'graduation year'     => 'batch',
        'year of graduation'  => 'batch',
        'pass out year'       => 'batch',
        'section'             => 'Section',
        'sec'                 => 'Section',
        'hostel'              => 'Hostel',
        'hostel name'         => 'Hostel',
        'entrance exam'       => 'EntranceName',
        'entrance name'       => 'EntranceName',
        'entrancename'        => 'EntranceName',
        'entrance exam name'  => 'EntranceName',
        'mode of admission'   => 'ModeofAdmission',
        'modeofadmission'     => 'ModeofAdmission',
        'admission mode'      => 'ModeofAdmission',
        'admission category'  => 'AdmissionCategory',
        'admissioncategory'   => 'AdmissionCategory',
        'adm category'        => 'AdmissionCategory',
        'academic year'       => 'AcademicYear',
        'academicyear'        => 'AcademicYear',
        'joining year'        => 'JoiningAcademicYear',
        'joiningyear'         => 'JoiningAcademicYear',
        'joining academic year' => 'JoiningAcademicYear',
        'joiningacademicyear' => 'JoiningAcademicYear',
        'year of joining'     => 'JoiningAcademicYear',
        'year of admission'   => 'JoiningAcademicYear',

        // ══ 10TH / SSLC ════════════════════════════════════════════════════════
        // — Percentage
        '10thp'               => '10thp',
        '10th'                => '10thp',
        '10th p'              => '10thp',
        '10th percentage'     => '10thp',
        '10th marks'          => '10thp',
        '10th score'          => '10thp',
        '10th sslc percentage' => '10thp',
        '10 th percentage'    => '10thp',
        'x percentage'        => '10thp',
        'class 10 percentage' => '10thp',
        'sslc'                => '10thp',
        'sslc percentage'     => '10thp',
        'sslc marks'          => '10thp',
        'tenth percentage'    => '10thp',
        'tenth marks'         => '10thp',
        'tenth p'             => '10thp',
        'tenth sslc percentage' => '10thp',
        // — Board → 10thBoard
        '10th board'          => '10thBoard',
        '10thboard'           => '10thBoard',
        '10 th board'         => '10thBoard',
        'sslc board'          => '10thBoard',
        'sslcboard'           => '10thBoard',
        'class 10 board'      => '10thBoard',
        'x board'             => '10thBoard',
        'tenth board'         => '10thBoard',
        'tenthboard'          => '10thBoard',
        // — Year → 10thYearofPassing
        '10th year'           => '10thYearofPassing',
        '10thyearofpassing'   => '10thYearofPassing',
        '10th year of passing' => '10thYearofPassing',
        '10th yop'            => '10thYearofPassing',
        '10th passing year'   => '10thYearofPassing',
        'year of passing 10th' => '10thYearofPassing',
        'sslc year'           => '10thYearofPassing',
        'sslc year of passing' => '10thYearofPassing',
        'tenth year'          => '10thYearofPassing',
        'tenthyearofpassing'  => '10thYearofPassing',
        'tenth year of passing' => '10thYearofPassing',
        'tenth yop'           => '10thYearofPassing',
        'tenth passing year'  => '10thYearofPassing',
        // — Institution → 10thInstitution  (sensitive)
        '10th institution'    => '10thInstitution',
        '10thinstitution'     => '10thInstitution',
        '10th school'         => '10thInstitution',
        '10th college'        => '10thInstitution',
        '10th institute'      => '10thInstitution',
        'sslc institution'    => '10thInstitution',
        'sslc school'         => '10thInstitution',
        'sslc school name'    => '10thInstitution',
        'school name'         => '10thInstitution',
        'tenth institution'   => '10thInstitution',
        'tenthinstitution'    => '10thInstitution',
        'tenth school'        => '10thInstitution',
        'tenth college'       => '10thInstitution',
        'tenth institute'     => '10thInstitution',

        // ══ 12TH / PUC / II PUC ════════════════════════════════════════════════
        // — Percentage
        '12thp'               => '12thp',
        '12th'                => '12thp',
        '12th p'              => '12thp',
        '12th percentage'     => '12thp',
        '12th marks'          => '12thp',
        '12th score'          => '12thp',
        '12th 2nd puc percentage' => '12thp',
        '12th 2 nd puc percentage' => '12thp',
        '12 th 2nd puc percentage' => '12thp',
        '2nd puc percentage'  => '12thp',
        'puc percentage'      => '12thp',
        'pucpercentage'       => '12thp',
        'puc marks'           => '12thp',
        'puc p'               => '12thp',
        'hsc percentage'      => '12thp',
        'hsc marks'           => '12thp',
        'intermediate percentage' => '12thp',
        'plus two percentage' => '12thp',
        'xii percentage'      => '12thp',
        'class 12 percentage' => '12thp',
        'twelfth percentage'  => '12thp',
        'twelfth marks'       => '12thp',
        'twelfth p'           => '12thp',
        // — Board → XIIBoard  (DB column is XIIBoard)
        '12th board'          => 'XIIBoard',
        '12thboard'           => 'XIIBoard',
        'puc board'           => 'XIIBoard',
        'pucboard'            => 'XIIBoard',
        '2nd puc board'       => 'XIIBoard',
        '2ndpucboard'         => 'XIIBoard',
        'ii puc board'        => 'XIIBoard',
        'iipucboard'          => 'XIIBoard',
        'puc 2nd board'       => 'XIIBoard',
        'twelfth board'       => 'XIIBoard',
        'twelfthboard'        => 'XIIBoard',
        'twelfth puc board'   => 'XIIBoard',
        'xiiboard'            => 'XIIBoard',
        'xii board'           => 'XIIBoard',
        'hsc board'           => 'XIIBoard',
        'hscboard'            => 'XIIBoard',
        'intermediate board'  => 'XIIBoard',
        'plus two board'      => 'XIIBoard',
        // — Year → 12thYearofPassing
        '12th year'           => '12thYearofPassing',
        '12thyearofpassing'   => '12thYearofPassing',
        '12th year of passing' => '12thYearofPassing',
        '12th yop'            => '12thYearofPassing',
        '12th passing year'   => '12thYearofPassing',
        'year of passing 12th' => '12thYearofPassing',
        'puc year'            => '12thYearofPassing',
        'pucyear'             => '12thYearofPassing',
        'puc year of passing' => '12thYearofPassing',
        'pucyearofpassing'    => '12thYearofPassing',
        'hsc year'            => '12thYearofPassing',
        'hsc year of passing' => '12thYearofPassing',
        'twelfth year'        => '12thYearofPassing',
        'twelfthyearofpassing' => '12thYearofPassing',
        'twelfth year of passing' => '12thYearofPassing',
        'twelfth yop'         => '12thYearofPassing',
        'twelfth passing year' => '12thYearofPassing',
        // — Institution → XIIInstitution  (sensitive)
        '12th institution'    => 'XIIInstitution',
        'xiinstitution'       => 'XIIInstitution',
        'xiiinstitution'      => 'XIIInstitution',
        '12th school'         => 'XIIInstitution',
        '12th college'        => 'XIIInstitution',
        '12th institute'      => 'XIIInstitution',
        'puc institution'     => 'XIIInstitution',
        'pucinstitution'      => 'XIIInstitution',
        'puc college'         => 'XIIInstitution',
        'puc school'          => 'XIIInstitution',
        'hsc institution'     => 'XIIInstitution',
        'hsc college'         => 'XIIInstitution',
        'intermediate institution' => 'XIIInstitution',
        'twelfth institution' => 'XIIInstitution',
        'twelfth college'     => 'XIIInstitution',
        'twelfth school'      => 'XIIInstitution',
        'twelfth institute'   => 'XIIInstitution',
        'twelfth puc institution' => 'XIIInstitution',

        // ══ DIPLOMA / POLYTECHNIC ══════════════════════════════════════════════
        // — Percentage
        'dipper'              => 'dipper',
        'diploma percentage'  => 'dipper',
        'diploma p'           => 'dipper',
        'diploma marks'       => 'dipper',
        'diploma score'       => 'dipper',
        'dip percentage'      => 'dipper',
        'dip marks'           => 'dipper',
        'dip p'               => 'dipper',
        'poly percentage'     => 'dipper',
        'polytechnic percentage' => 'dipper',
        // — Board → DIPLOMABoard
        'dip board'           => 'DIPLOMABoard',
        'dipboard'            => 'DIPLOMABoard',
        'diploma board'       => 'DIPLOMABoard',
        'diplomaboard'        => 'DIPLOMABoard',
        'poly board'          => 'DIPLOMABoard',
        'polytechnic board'   => 'DIPLOMABoard',
        // — Year → DIPLOMAYearofPassing
        'diploma year'        => 'DIPLOMAYearofPassing',
        'diplomayearofpassing' => 'DIPLOMAYearofPassing',
        'diploma year of passing' => 'DIPLOMAYearofPassing',
        'diploma passing year' => 'DIPLOMAYearofPassing',
        'dip year'            => 'DIPLOMAYearofPassing',
        'dip year of passing' => 'DIPLOMAYearofPassing',
        'year of passing dip' => 'DIPLOMAYearofPassing',
        'year of passing diploma' => 'DIPLOMAYearofPassing',
        'poly year'           => 'DIPLOMAYearofPassing',
        'polytechnic year'    => 'DIPLOMAYearofPassing',
        // — Institution → DIPLOMAInstitution  (sensitive)
        'diploma institution' => 'DIPLOMAInstitution',
        'diplomainstitution'  => 'DIPLOMAInstitution',
        'diplomo institution' => 'DIPLOMAInstitution',
        'diploma college'     => 'DIPLOMAInstitution',
        'diploma school'      => 'DIPLOMAInstitution',
        'diploma institute'   => 'DIPLOMAInstitution',
        'dip institution'     => 'DIPLOMAInstitution',
        'poly institution'    => 'DIPLOMAInstitution',
        'polytechnic institution' => 'DIPLOMAInstitution',
        // — Specialization → DIPLOMASpecialization
        'diploma specialization'  => 'DIPLOMASpecialization',
        'diploma specialisation'  => 'DIPLOMASpecialization',
        'dip specialization'      => 'DIPLOMASpecialization',
        'diploma branch'          => 'DIPLOMASpecialization',
        'diploma stream'          => 'DIPLOMASpecialization',

        // ══ SGPA ═══════════════════════════════════════════════════════════════
        'sgpa of 1st semester'  => 'SGPA1',
        'sgpa of 2nd semester'  => 'SGPA2',
        'sgpa of 3rd semester'  => 'SGPA3',
        'sgpa of 4th semester'  => 'SGPA4',
        'sgpa of 5th semester'  => 'SGPA5',
        'sgpa of 6th semester'  => 'SGPA6',
        'sgpa of 7th semester'  => 'SGPA7',
        'sgpa of 8th semester'  => 'SGPA8',
        'sgpa 1st semester'     => 'SGPA1',
        'sgpa 2nd semester'     => 'SGPA2',
        'sgpa 3rd semester'     => 'SGPA3',
        'sgpa 4th semester'     => 'SGPA4',
        'sgpa 5th semester'     => 'SGPA5',
        'sgpa 6th semester'     => 'SGPA6',
        'sgpa 7th semester'     => 'SGPA7',
        'sgpa 8th semester'     => 'SGPA8',
        'sgpa 1'                => 'SGPA1',
        'sgpa 2'                => 'SGPA2',
        'sgpa 3'                => 'SGPA3',
        'sgpa 4'                => 'SGPA4',
        'sgpa 5'                => 'SGPA5',
        'sgpa 6'                => 'SGPA6',
        'sgpa 7'                => 'SGPA7',
        'sgpa 8'                => 'SGPA8',
        'sgpa1'                 => 'SGPA1',
        'sgpa2'                 => 'SGPA2',
        'sgpa3'                 => 'SGPA3',
        'sgpa4'                 => 'SGPA4',
        'sgpa5'                 => 'SGPA5',
        'sgpa6'                 => 'SGPA6',
        'sgpa7'                 => 'SGPA7',
        'sgpa8'                 => 'SGPA8',
        'sgpa sem 1'            => 'SGPA1',
        'sgpa sem 2'            => 'SGPA2',
        'sgpa sem 3'            => 'SGPA3',
        'sgpa sem 4'            => 'SGPA4',
        'sgpa sem 5'            => 'SGPA5',
        'sgpa sem 6'            => 'SGPA6',
        'sgpa sem 7'            => 'SGPA7',
        'sgpa sem 8'            => 'SGPA8',
        'semester 1 sgpa'       => 'SGPA1',
        'semester 2 sgpa'       => 'SGPA2',
        'semester 3 sgpa'       => 'SGPA3',
        'semester 4 sgpa'       => 'SGPA4',
        'semester 5 sgpa'       => 'SGPA5',
        'semester 6 sgpa'       => 'SGPA6',
        'semester 7 sgpa'       => 'SGPA7',
        'semester 8 sgpa'       => 'SGPA8',
        's1 sgpa'               => 'SGPA1',
        's2 sgpa'               => 'SGPA2',
        's3 sgpa'               => 'SGPA3',
        's4 sgpa'               => 'SGPA4',
        's5 sgpa'               => 'SGPA5',
        's6 sgpa'               => 'SGPA6',
        's7 sgpa'               => 'SGPA7',
        's8 sgpa'               => 'SGPA8',

        // ══ CGPA ═══════════════════════════════════════════════════════════════
        'cgpa'                    => 'CGPA',
        'cgpa upto current semester' => 'CGPA',
        'cgpa current'            => 'CGPA',
        'cgpa till date'          => 'CGPA',
        'overall cgpa'            => 'CGPA',
        'cumulative gpa'          => 'CGPA',
        'gpa'                     => 'CGPA',

        // ══ BACKLOGS ═══════════════════════════════════════════════════════════
        'backlogs'                => 'backlogs',
        'backlog'                 => 'backlogs',
        'number of active backlogs' => 'backlogs',
        'no of active backlogs'   => 'backlogs',
        'active backlogs'         => 'backlogs',
        'no of backlogs'          => 'backlogs',
        'pending backlogs'        => 'backlogs',
        'current backlogs'        => 'backlogs',
        'live backlogs'           => 'backlogs',
        'arrears'                 => 'backlogs',
        'backlog history'         => 'BacklogHistory',
        'backloghistory'          => 'BacklogHistory',
        'history of backlogs'     => 'BacklogHistory',

        // ══ RESUME & LINKS ═════════════════════════════════════════════════════
        'resume'                  => 'RESUME',
        'resume link'             => 'RESUME',
        'resume url'              => 'RESUME',
        'cv'                      => 'RESUME',
        'cv link'                 => 'RESUME',
        'cv url'                  => 'RESUME',
        'linkedin link'           => 'LinkedInlink',
        'linkedin'                => 'LinkedInlink',
        'linkedin url'            => 'LinkedInlink',
        'linkedin profile'        => 'LinkedInlink',
        'linkedin profile url'    => 'LinkedInlink',
        'linkedinlink'            => 'LinkedInlink',

        // ══ ADDRESS ════════════════════════════════════════════════════════════
        'city'                    => 'City',
        'town'                    => 'City',
        'state'                   => 'State',
        'country'                 => 'Country',
        'permanent address'       => 'PermanentAddress',
        'permanentaddress'        => 'PermanentAddress',
        'address'                 => 'PermanentAddress',
        'home address'            => 'PermanentAddress',
        'residential address'     => 'PermanentAddress',

        // ══ PARENTS — FATHER ═══════════════════════════════════════════════════
        'father name'             => 'FatherName',
        'fathername'              => 'FatherName',
        'fathers name'            => 'FatherName',
        'father s name'           => 'FatherName',
        'father full name'        => 'FatherName',
        'father occupation'       => 'FatherOccupation',
        'fatheroccupation'        => 'FatherOccupation',
        'father s occupation'     => 'FatherOccupation',
        'fathers occupation'      => 'FatherOccupation',
        'father mobile'           => 'FatherMobile',
        'fathermobile'            => 'FatherMobile',
        'father phone'            => 'FatherMobile',
        'father contact'          => 'FatherMobile',
        'father mobile number'    => 'FatherMobile',
        'father phone number'     => 'FatherMobile',
        'father contact number'   => 'FatherMobile',
        'father email'            => 'FatherEmailId',
        'fatheremailid'           => 'FatherEmailId',
        'father email id'         => 'FatherEmailId',
        'father s email'          => 'FatherEmailId',
        'fathers email'           => 'FatherEmailId',
        'father mail'             => 'FatherEmailId',
        'father mail id'          => 'FatherEmailId',
        'father income'           => 'FatherIncome',
        'fatherincome'            => 'FatherIncome',
        'father annual income'    => 'FatherIncome',

        // ══ PARENTS — MOTHER ═══════════════════════════════════════════════════
        'mother name'             => 'MotherName',
        'mothername'              => 'MotherName',
        'mothers name'            => 'MotherName',
        'mother s name'           => 'MotherName',
        'mother full name'        => 'MotherName',
        'mother occupation'       => 'MotherOccupation',
        'motheroccupation'        => 'MotherOccupation',
        'mother s occupation'     => 'MotherOccupation',
        'mothers occupation'      => 'MotherOccupation',
        'mother mobile'           => 'MotherMobile',
        'mothermobile'            => 'MotherMobile',
        'mother phone'            => 'MotherMobile',
        'mother contact'          => 'MotherMobile',
        'mother mobile number'    => 'MotherMobile',
        'mother phone number'     => 'MotherMobile',
        'mother contact number'   => 'MotherMobile',
        'mother email'            => 'MotherEmailId',
        'motheremailid'           => 'MotherEmailId',
        'mother email id'         => 'MotherEmailId',
        'mother s email'          => 'MotherEmailId',
        'mothers email'           => 'MotherEmailId',
        'mother mail'             => 'MotherEmailId',
        'mother mail id'          => 'MotherEmailId',
        'mother income'           => 'MotherIncome',
        'motherincome'            => 'MotherIncome',
        'mother annual income'    => 'MotherIncome',
    ];
}
