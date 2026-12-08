<?php
/**
 * ajax.php  — All AJAX/AI endpoints
 * Smart universal query engine: any natural language → DB results
 */
require_once __DIR__.'/config.php';
require_once __DIR__.'/encrypt.php';
require_once __DIR__.'/decrypt.php';
require_once __DIR__.'/placed_helpers.php';
header('Content-Type: application/json; charset=utf-8');
@ini_set('display_errors', 0);

$action = $_REQUEST['action'] ?? '';

try {
    $pdo = db();

    switch ($action) {

    // ── Dashboard stats ────────────────────────────────────────────────────
    case 'stats':
        // Check which optional tables exist
        $hasSI = $pdo->query("SHOW TABLES LIKE 'student_interest'")->fetchColumn() !== false;
        $hasSP = $pdo->query("SHOW TABLES LIKE 'student_placement'")->fetchColumn() !== false;
        echo json_encode([
            'students'   => (int)$pdo->query("SELECT COUNT(*) FROM student")->fetchColumn(),
            'drives'     => (int)$pdo->query("SELECT COUNT(*) FROM placement_opportunity")->fetchColumn(),
            'eligible'   => (int)$pdo->query("SELECT COUNT(DISTINCT student_id) FROM eligibility_result WHERE eligible=1")->fetchColumn(),
            'interested' => $hasSI ? (int)$pdo->query("SELECT COUNT(*) FROM student_interest WHERE status='INTERESTED'")->fetchColumn() : 0,
            'placed'     => $hasSP ? (int)$pdo->query("SELECT COUNT(DISTINCT student_id) FROM student_placement")->fetchColumn() : 0,
            'mandatory'  => (int)$pdo->query("SELECT COUNT(*) FROM placement_opportunity WHERE mandatory_status='MANDATORY'")->fetchColumn(),
            'optional'   => (int)$pdo->query("SELECT COUNT(*) FROM placement_opportunity WHERE mandatory_status='OPTIONAL'")->fetchColumn(),
        ]);
        break;

    // ── Opportunity list ───────────────────────────────────────────────────
    case 'opportunities':
        $type   = $_GET['type']  ?? '';
        $search = $_GET['q']     ?? '';
        $limit  = min((int)($_GET['limit'] ?? 100), 200);
        $where  = []; $params = [];
        if ($type)   { $where[] = 'po.mandatory_status=:t'; $params[':t']=$type; }
        if ($search) { $where[] = 'po.company_name LIKE :q'; $params[':q']="%$search%"; }
        $wc = $where ? 'WHERE '.implode(' AND ',$where) : '';
        $stmt = $pdo->prepare(
            "SELECT po.id, po.company_name, po.job_role, po.salary_package,
                    po.mandatory_status, po.status, po.registration_deadline,
                    COUNT(CASE WHEN er.eligible=1 THEN 1 END) AS eligible_count,
                    COUNT(er.opportunity_id) AS total_checked
             FROM placement_opportunity po
             LEFT JOIN eligibility_result er ON er.opportunity_id=po.id
             $wc GROUP BY po.id ORDER BY po.created_at DESC LIMIT :lim"
        );
        foreach ($params as $k=>$v) $stmt->bindValue($k,$v);
        $stmt->bindValue(':lim',$limit,PDO::PARAM_INT);
        $stmt->execute();
        echo json_encode($stmt->fetchAll());
        break;

    // ── Eligibility for one opportunity ───────────────────────────────────
    case 'eligibility':
        $id = (int)($_GET['id'] ?? 0);
        $oppStmt = $pdo->prepare("SELECT * FROM placement_opportunity WHERE id=:id");
        $oppStmt->execute([':id'=>$id]);
        $opp = $oppStmt->fetch();

        // When the drive targets a specific batch, restrict ineligible students
        // to that batch only — students from other batches were never relevant.
        $requiredBatch = $opp['required_batch'] ?? null;
        if ($requiredBatch) {
            $stmt = $pdo->prepare(
                "SELECT er.eligible, er.reason,
                        s.id AS student_id, s.name, s.usn, s.email, s.dept, s.batch,
                        s.CGPA, s.backlogs, s.mobile,
                        s.is_placed, s.placed_company
                 FROM eligibility_result er
                 JOIN student s ON s.id=er.student_id
                 WHERE er.opportunity_id=:id
                   AND (er.eligible=1 OR CAST(s.batch AS CHAR)=:batch)
                 ORDER BY er.eligible DESC, s.CGPA DESC"
            );
            $stmt->execute([':id'=>$id, ':batch'=>(string)$requiredBatch]);
        } else {
            $stmt = $pdo->prepare(
                "SELECT er.eligible, er.reason,
                        s.id AS student_id, s.name, s.usn, s.email, s.dept, s.batch,
                        s.CGPA, s.backlogs, s.mobile,
                        s.is_placed, s.placed_company
                 FROM eligibility_result er
                 JOIN student s ON s.id=er.student_id
                 WHERE er.opportunity_id=:id
                 ORDER BY er.eligible DESC, s.CGPA DESC"
            );
            $stmt->execute([':id'=>$id]);
        }
        $rows = $stmt->fetchAll();
        echo json_encode(['opportunity'=>$opp,'students'=>$rows]);
        break;

    // ── Batches & Depts (for config dropdowns) ────────────────────────────
    case 'batches_depts':
        $batches = $pdo->query("SELECT DISTINCT batch FROM student WHERE batch IS NOT NULL AND batch != '' ORDER BY batch DESC")->fetchAll(PDO::FETCH_COLUMN);
        $depts   = $pdo->query("SELECT DISTINCT dept  FROM student WHERE dept  IS NOT NULL AND dept  != '' ORDER BY dept")->fetchAll(PDO::FETCH_COLUMN);
        // Normalise dept values before returning — merge all AIML variants into canonical
        $normDepts = [];
        foreach ($depts as $d) {
            $canon = canonical_dept($d);
            if (!in_array($canon, $normDepts)) $normDepts[] = $canon;
        }
        sort($normDepts);
        echo json_encode(['batches' => $batches, 'depts' => $normDepts]);
        break;

    // ── Students for config panel (batch + dept filter, no sensitive decrypt) ─
    case 'config_students':
        $batch = trim($_GET['batch'] ?? '');
        $dept  = trim($_GET['dept']  ?? '');
        $w=[]; $p=[];
        if ($batch !== '') { $w[] = 'batch = :b'; $p[':b'] = $batch; }
        if ($dept  !== '') {
            // Match all DB variants that canonicalise to the same dept
            $variants = dept_variants($dept);
            if (count($variants) === 1) {
                $w[] = 'dept = :d'; $p[':d'] = $variants[0];
            } else {
                $ph = implode(',', array_map(fn($i) => ":d$i", array_keys($variants)));
                $w[] = "dept IN ($ph)";
                foreach ($variants as $i => $v) $p[":d$i"] = $v;
            }
        }
        if (empty($w)) { echo json_encode(['students'=>[]]); break; }
        $wc   = 'WHERE '.implode(' AND ',$w);
        $stmt = $pdo->prepare("SELECT usn, name, dept, batch, is_placed, placed_company, placed_ctc FROM student $wc ORDER BY name ASC LIMIT 500");
        $stmt->execute($p);
        $rows = $stmt->fetchAll();
        echo json_encode(['students' => $rows]);
        break;

    // ── Placed students (global, filtered by batch & dept) — Placed Students page ──
    case 'placed_list':
        $batch = trim($_GET['batch'] ?? '');
        $dept  = trim($_GET['dept']  ?? '');
        $rows  = placed_students_query($pdo, $batch, $dept);

        // Distinct batches/depts among placed students, for the filter dropdowns
        $batches = $pdo->query("SELECT DISTINCT batch FROM student WHERE is_placed=1 AND batch IS NOT NULL AND batch!='' ORDER BY batch DESC")->fetchAll(PDO::FETCH_COLUMN);
        $deptsRaw = $pdo->query("SELECT DISTINCT dept FROM student WHERE is_placed=1 AND dept IS NOT NULL AND dept!=''")->fetchAll(PDO::FETCH_COLUMN);
        $depts = [];
        foreach ($deptsRaw as $d) {
            $c = canonical_dept($d);
            if (!in_array($c, $depts, true)) $depts[] = $c;
        }
        sort($depts);

        echo json_encode(['students' => $rows, 'batches' => $batches, 'depts' => $depts]);
        break;

    // ── Bulk update multiple students ────────────────────────────────────
    case 'bulk_update':
        $raw   = json_decode(file_get_contents('php://input'), true) ?? [];
        // Accept usns (preferred) or ids for backward compat
        $usns  = array_values(array_filter(array_map('trim', $raw['usns'] ?? []), fn($v) => $v !== ''));
        $field = trim($raw['field'] ?? '');
        $value = $raw['value'] ?? '';

        if (empty($usns)) {
            echo json_encode(['error' => 'No student USNs provided']); break;
        }
        if (!$field) {
            echo json_encode(['error' => 'No field specified']); break;
        }
        if (count($usns) > 500) {
            echo json_encode(['error' => 'Too many USNs (max 500)']); break;
        }
        $allowed = [
            'email','mobile','FatherName','FatherMobile','FatherEmailId',
            'MotherName','MotherMobile','MotherEmailId','Section','batch','dept',
            'City','State','LinkedInlink',
            // encrypted-at-rest fields
            'DOB','Adhaar','PAN','DL','Passport','RESUME','PermanentAddress',
            '10thInstitution','XIInstitution','XIIInstitution','DIPLOMAInstitution',
        ];
        if (!in_array($field, $allowed)) {
            echo json_encode(['error' => "Field '$field' not allowed for bulk update"]); break;
        }
        $isSensitive = in_array($field, SENSITIVE_FIELDS);
        $storeVal    = $isSensitive ? encrypt_field((string)$value) : $value;

        $placeholders = implode(',', array_fill(0, count($usns), '?'));
        if ($isSensitive) {
            $sql = "UPDATE student SET `$field` = ?, enc_flag = 1 WHERE usn IN ($placeholders)";
        } else {
            $sql = "UPDATE student SET `$field` = ? WHERE usn IN ($placeholders)";
        }
        $params = array_merge([$storeVal], $usns);
        $stmt   = $pdo->prepare($sql);
        $stmt->execute($params);
        $affected = $stmt->rowCount();

        echo json_encode([
            'success'   => true,
            'affected'  => $affected,
            'usns_sent' => count($usns),
            'message'   => "Updated $field for $affected student(s)",
            'encrypted' => $isSensitive,
        ]);
        break;

    // ── Single student update (from config panel) ─────────────────────────
    case 'student_update':
        $raw   = json_decode(file_get_contents('php://input'), true) ?? [];
        $usn   = trim($raw['usn'] ?? '');
        $field = trim($raw['field'] ?? '');
        $value = $raw['value'] ?? '';
        if (!$usn || !$field) { echo json_encode(['error'=>'Missing usn or field']); break; }
        $allowed = [
            'email','mobile','FatherName','FatherMobile','FatherEmailId',
            'MotherName','MotherMobile','MotherEmailId','Section','batch','dept',
            'City','State','LinkedInlink','name','FirstName','LastName',
            'CGPA','backlogs','Gender','BloodGroup',
            // encrypted-at-rest fields
            'DOB','Adhaar','PAN','DL','Passport','RESUME','PermanentAddress',
            '10thInstitution','XIInstitution','XIIInstitution','DIPLOMAInstitution',
        ];
        if (!in_array($field, $allowed)) { echo json_encode(['error'=>"Field '$field' not allowed"]); break; }
        $isSensitive = in_array($field, SENSITIVE_FIELDS);
        $storeVal    = $isSensitive ? encrypt_field((string)$value) : $value;
        $encPart     = $isSensitive ? ', enc_flag = 1' : '';
        $stmt = $pdo->prepare("UPDATE student SET `$field` = ? $encPart WHERE usn = ?");
        $stmt->execute([$storeVal, $usn]);
        $affected = $stmt->rowCount();
        echo json_encode(['success' => true, 'affected' => $affected, 'encrypted' => $isSensitive]);
        break;

    // ── Student list ───────────────────────────────────────────────────────
    case 'students':
        $batch = $_GET['batch'] ?? '';
        $dept  = $_GET['dept']  ?? '';
        $q     = $_GET['q']     ?? '';
        $where=[]; $params=[];
        if ($batch) { $where[]='batch=:b'; $params[':b']=$batch; }
        if ($dept) {
            $variants = dept_variants($dept);
            if (count($variants) === 1) {
                $where[]='dept = :d'; $params[':d']=$variants[0];
            } else {
                $ph = implode(',', array_map(fn($i) => ":d$i", array_keys($variants)));
                $where[] = "dept IN ($ph)";
                foreach ($variants as $i => $v) $params[":d$i"] = $v;
            }
        }
        if ($q) { $where[]='(name LIKE :q OR usn LIKE :q2)'; $params[':q']="%$q%"; $params[':q2']="%$q%"; }
        $wc = $where ? 'WHERE '.implode(' AND ',$where) : '';
        // Return ALL columns
        $stmt = $pdo->prepare(
            "SELECT id, usn, name, FirstName, LastName, DOB, Gender, BloodGroup,
                    mobile, email, Adhaar, DL, Passport,
                    Nationality, Religion, Caste, Domicile, MotherTongue,
                    FatherName, FatherOccupation, FatherMobile, FatherEmailId, FatherIncome,
                    MotherName, MotherOccupation, MotherMobile, MotherEmailId, MotherIncome,
                    Degree, dept, batch, Section, College,
                    ModeofAdmission, AdmissionCategory, AcademicYear, JoiningAcademicYear,
                    10thp, 12thp, dipper, CGPA,
                    SGPA1, SGPA2, SGPA3, SGPA4, SGPA5, SGPA6, SGPA7, SGPA8,
                    backlogs, BacklogHistory, PermanentAddress, City, State, Country,
                    LinkedInlink, RESUME
             FROM student $wc ORDER BY CGPA DESC"
        );
        $stmt->execute($params);
        $students = $stmt->fetchAll();
        // Decrypt sensitive fields for display
        $students = array_map('dec_student_row', $students);
        // Format mobile numbers
        foreach ($students as &$s) {
            if (!empty($s['mobile']))       $s['mobile']       = fmt_mob($s['mobile']);
            if (!empty($s['FatherMobile'])) $s['FatherMobile'] = fmt_mob($s['FatherMobile']);
            if (!empty($s['MotherMobile'])) $s['MotherMobile'] = fmt_mob($s['MotherMobile']);
        }
        unset($s);
        $batches = $pdo->query("SELECT DISTINCT batch FROM student WHERE batch IS NOT NULL ORDER BY batch")->fetchAll(PDO::FETCH_COLUMN);
        $depts   = $pdo->query("SELECT DISTINCT dept  FROM student WHERE dept  IS NOT NULL ORDER BY dept")->fetchAll(PDO::FETCH_COLUMN);
        echo json_encode(['students'=>$students,'batches'=>$batches,'depts'=>$depts]);
        break;

    // ── Universal AI Query ─────────────────────────────────────────────────
    case 'ai_query':
        $raw   = file_get_contents('php://input');
        $input = json_decode($raw, true);
        $prompt = trim($input['prompt'] ?? $_POST['prompt'] ?? '');
        if (!$prompt) { echo json_encode(['error'=>'Empty prompt']); break; }
        echo json_encode(smart_query($pdo, $prompt));
        break;

    // ── Health ─────────────────────────────────────────────────────────────
    case 'health':
        $api = api('GET','/health');
        echo json_encode(['db'=>'connected','api'=>$api?($api['status']??'unknown'):'unreachable','api_data'=>$api]);
        break;

    case 'poll':
        $r = api('POST','/emails/poll');
        echo json_encode($r ?? ['error'=>'API unreachable']);
        break;

    case 'alerts':
        $r = api('POST','/alerts/check');
        echo json_encode($r ?? ['error'=>'API unreachable']);
        break;

    // ── Placed students for a drive ────────────────────────────────────────
    case 'placed_students':
        $id = (int)($_GET['id'] ?? 0);
        if (!$id) { echo json_encode(['error'=>'Missing id']); break; }
        $stmt = $pdo->prepare(
            "SELECT sp.student_id, s.usn, s.name, s.dept, s.batch, s.CGPA
             FROM student_placement sp
             JOIN student s ON s.id = sp.student_id
             WHERE sp.opportunity_id = :id
             ORDER BY s.name"
        );
        $stmt->execute([':id' => $id]);
        echo json_encode($stmt->fetchAll());
        break;

    // ── Mark students as placed (drive modal) ─────────────────────────────
    case 'mark_placed':
        $raw  = json_decode(file_get_contents('php://input'), true) ?? [];
        $oid  = (int)($raw['opportunity_id'] ?? 0);
        $sids = array_filter(array_map('intval', $raw['student_ids'] ?? []), fn($v) => $v > 0);
        if (!$oid || empty($sids)) { echo json_encode(['error'=>'Missing data']); break; }

        $added = 0; $skipped = 0;
        $chk = $pdo->prepare("SELECT id FROM student_placement WHERE opportunity_id=:o AND student_id=:s");
        $ins = $pdo->prepare("INSERT INTO student_placement (opportunity_id, student_id, usn) VALUES (:o,:s,:u)");
        $getUsn = $pdo->prepare("SELECT usn FROM student WHERE id=:s");
        // Also sync is_placed on the student row
        $getComp = $pdo->prepare("SELECT company_name FROM placement_opportunity WHERE id=:o");
        $getComp->execute([':o'=>$oid]);
        $compName = $getComp->fetchColumn() ?: '';
        $syncStu = $pdo->prepare("UPDATE student SET is_placed=1, placed_company=:c WHERE id=:s");

        foreach ($sids as $sid) {
            $chk->execute([':o'=>$oid, ':s'=>$sid]);
            if ($chk->fetchColumn()) { $skipped++; continue; }
            $getUsn->execute([':s'=>$sid]);
            $usn = $getUsn->fetchColumn() ?: '';
            $ins->execute([':o'=>$oid, ':s'=>$sid, ':u'=>$usn]);
            $syncStu->execute([':c'=>$compName, ':s'=>$sid]);
            $added++;
        }
        echo json_encode(['added'=>$added, 'skipped'=>$skipped]);
        break;

    // ── Unmark a single placed student (drive modal) ───────────────────────
    case 'unmark_placed':
        $raw  = json_decode(file_get_contents('php://input'), true) ?? [];
        $oid  = (int)($raw['opportunity_id'] ?? 0);
        $sid  = (int)($raw['student_id']     ?? 0);
        if (!$oid || !$sid) { echo json_encode(['error'=>'Missing data']); break; }
        $del = $pdo->prepare("DELETE FROM student_placement WHERE opportunity_id=:o AND student_id=:s");
        $del->execute([':o'=>$oid, ':s'=>$sid]);
        // Clear is_placed on student only if not placed elsewhere
        $others = $pdo->prepare("SELECT COUNT(*) FROM student_placement WHERE student_id=:s AND opportunity_id!=:o");
        $others->execute([':s'=>$sid, ':o'=>$oid]);
        if ((int)$others->fetchColumn() === 0) {
            $pdo->prepare("UPDATE student SET is_placed=0, placed_company=NULL, placed_ctc=NULL WHERE id=:s")
                ->execute([':s'=>$sid]);
        }
        echo json_encode(['removed'=>true]);
        break;

    // ── Mark students as placed from Configuration panel ──────────────────
    case 'mark_placed_global':
        $raw     = json_decode(file_get_contents('php://input'), true) ?? [];
        $usns    = $raw['usns']    ?? [];
        $company = trim($raw['company'] ?? '');
        $ctc     = trim($raw['ctc']     ?? '');
        if (empty($usns)) { echo json_encode(['error'=>'No USNs']); break; }
        $r = api('POST', '/students/mark-placed', ['usns'=>$usns,'company'=>$company,'ctc'=>$ctc]);
        echo json_encode($r ?? ['error'=>'API unreachable']);
        break;

    // ── Unmark placed from Configuration panel ─────────────────────────────
    case 'unmark_placed_global':
        $raw  = json_decode(file_get_contents('php://input'), true) ?? [];
        $usns = $raw['usns'] ?? [];
        if (empty($usns)) { echo json_encode(['error'=>'No USNs']); break; }
        $r = api('POST', '/students/unmark-placed', ['usns'=>$usns]);
        echo json_encode($r ?? ['error'=>'API unreachable']);
        break;

    // ── Interested students for a specific optional drive ─────────────────
    case 'interested_students':
        $id = (int)($_GET['id'] ?? 0);
        if (!$id) { echo json_encode([]); break; }
        $hasSI3 = $pdo->query("SHOW TABLES LIKE 'student_interest'")->fetchColumn() !== false;
        if (!$hasSI3) { echo json_encode([]); break; }
        $stmt = $pdo->prepare(
            "SELECT si.status, s.id AS student_id, s.name, s.usn, s.dept, s.batch,
                    s.CGPA, s.backlogs, s.is_placed, s.placed_company
             FROM student_interest si
             JOIN student s ON s.id = si.student_id
             WHERE si.opportunity_id = :id
               AND si.status = 'INTERESTED'
             ORDER BY s.CGPA DESC"
        );
        $stmt->execute([':id' => $id]);
        echo json_encode($stmt->fetchAll());
        break;

    case 'interest':
        $hasSI2 = $pdo->query("SHOW TABLES LIKE 'student_interest'")->fetchColumn() !== false;
        if (!$hasSI2) { echo json_encode([]); break; }
        $stmt = $pdo->query(
            "SELECT po.id,po.company_name,po.job_role,
                    SUM(si.status='INTERESTED')     AS yes,
                    SUM(si.status='NOT_INTERESTED') AS no_int,
                    SUM(si.status='NO_RESPONSE')    AS pending,
                    COUNT(si.id) AS total
             FROM student_interest si
             JOIN placement_opportunity po ON po.id=si.opportunity_id
             GROUP BY si.opportunity_id ORDER BY po.created_at DESC"
        );
        echo json_encode($stmt->fetchAll());
        break;

    default:
        http_response_code(400);
        echo json_encode(['error'=>"Unknown action: $action"]);
    }

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error'=>$e->getMessage()]);
}

// ═══════════════════════════════════════════════════════════════════════════════
// DEPT NORMALISATION
// Maps every stored variation of a dept name to a single canonical value,
// and returns all DB variants that belong to that canonical name.
// ═══════════════════════════════════════════════════════════════════════════════

/**
 * Return the canonical display name for any dept string.
 * e.g. "cse(aiml)", "CS(AI&ML)", "CSE(AI&ML)" all → "CSE(AI&ML)"
 */
function canonical_dept(string $dept): string {
    static $rules = null;
    if ($rules === null) {
        $rules = [
            // AIML / CSE(AI&ML)
            '/cse\s*[\(\[]?\s*ai\s*[&a]\s*ml\s*[\)\]]?/i'  => 'CSE(AI&ML)',
            '/cs\s*[\(\[]?\s*ai\s*[&a]\s*ml\s*[\)\]]?/i'    => 'CSE(AI&ML)',
            '/cse\s*[\(\[]?\s*aiml\s*[\)\]]?/i'             => 'CSE(AI&ML)',
            '/\baiml\b/i'                                    => 'CSE(AI&ML)',
            '/\bai\s*&\s*ml\b/i'                             => 'CSE(AI&ML)',
            // AIDS / CSE(AI&DS)
            '/cse\s*[\(\[]?\s*ai\s*[&a]\s*ds\s*[\)\]]?/i'  => 'CSE(AI&DS)',
            '/cs\s*[\(\[]?\s*ai\s*[&a]\s*ds\s*[\)\]]?/i'   => 'CSE(AI&DS)',
            '/\baids\b/i'                                    => 'CSE(AI&DS)',
            '/\bai\s*&\s*ds\b/i'                             => 'CSE(AI&DS)',
            // ISE
            '/\bise\b/i'                                     => 'ISE',
            '/information\s*science/i'                       => 'ISE',
            '/is\s*&\s*e/i'                                  => 'ISE',
            // CSE
            '/^cse$/i'                                       => 'CSE',
            '/computer\s*science\s*&?\s*engineering/i'       => 'CSE',
            // ECE
            '/^ece$/i'                                       => 'ECE',
            '/electronics?\s*&?\s*communication/i'           => 'ECE',
            // ME
            '/^me$/i'                                        => 'ME',
            '/mechanical/i'                                  => 'ME',
            // CV / Civil
            '/^cv$/i'                                        => 'CV',
            '/\bcivil\b/i'                                   => 'CV',
        ];
    }
    $t = trim($dept);
    foreach ($rules as $pattern => $canonical) {
        if (preg_match($pattern, $t)) return $canonical;
    }
    return $t; // unknown — return as-is
}

/**
 * Return every known DB spelling that maps to the given canonical dept.
 * Used to build the IN (...) clause so we match all variants stored in DB.
 */
function dept_variants(string $canonical): array {
    static $variantMap = [
        'CSE(AI&ML)' => [
            'CSE(AI&ML)', 'cse(ai&ml)', 'CSE(AIML)', 'cse(aiml)',
            'CS(AI&ML)', 'cs(ai&ml)', 'CSE(AI ML)', 'cse(ai ml)',
            'CSE AI&ML', 'CSE AIML', 'AIML', 'AI&ML',
            'CSE(Artificial Intelligence & Machine Learning)',
        ],
        'AI&DS' => [
            'CSE(AI&DS)', 'cse(ai&ds)', 'CSE(AIDS)', 'cse(aids)',
            'CS(AI&DS)', 'cs(ai&ds)','ai&ds', 'AIDS', 'AI&DS',
        ],
        'ISE' => ['ISE', 'ise', 'IS&E', 'is&e', 'Information Science'],
        'CSE' => ['CSE', 'cse', 'Computer Science', 'Computer Science & Engineering'],
        'ECE' => ['ECE', 'ece', 'Electronics & Communication'],
        'ME'  => ['ME', 'me', 'Mechanical', 'Mechanical Engineering'],
        'CV'  => ['CV', 'cv', 'Civil', 'Civil Engineering'],
    ];
    $canon = canonical_dept($canonical);
    return $variantMap[$canon] ?? [$canonical];
}

// ═══════════════════════════════════════════════════════════════════════════════
// SMART UNIVERSAL QUERY ENGINE
// Handles ANY natural language query about students, drives, packages etc.
// ═══════════════════════════════════════════════════════════════════════════════
function smart_query(PDO $pdo, string $prompt): array {
    $lp = mb_strtolower(trim($prompt));

    // ── Step 1: Extract filters (dept, batch, cgpa, backlogs) from prompt ──
    $filters = extract_filters($lp, $pdo);

    // ── Step 2: Extract requested columns from prompt ──────────────────────
    $columns = extract_columns($lp);

    // ── Step 3: Route to the right handler ─────────────────────────────────
    // NOTE: specific intent checks MUST come before the generic custom column check

    // TOP N CGPA — check first (prevents "top 10 cgpa" routing to custom columns)
    if (preg_match('/top\s*(\d+)?\s*(?:highest|best)?\s*(cgpa|student|topper|ranker)/i', $prompt, $m)) {
        $n = (int)($m[1] ?: 10);
        // Extract any extra columns the user specified AFTER the cgpa keyword
        // e.g. "top 10 cgpa in aiml name usn" → columns = [name, usn]
        $afterCgpa = preg_replace('/.*?(?:cgpa|student|topper|ranker)\s*/i', '', $lp, 1);
        // strip filter words (dept/batch) from afterCgpa
        $afterCgpa = preg_replace('/\b(?:in|of|from|for)\s+(?:aiml|cse|ise|aids|batch|\d{4})[^\s]*/i', '', $afterCgpa);
        $afterCgpa = preg_replace('/\b(?:aiml|cse|ise|aids|\d{4}|batch|department|dept)\b/i', '', $afterCgpa);
        $extraCols = extract_columns(trim($afterCgpa));
        if (!empty($extraCols) && !(count($extraCols) === 1 && $extraCols[0] === 'CGPA')) {
            return handle_top_cgpa_custom($pdo, $prompt, $n, $filters, $extraCols);
        }
        return handle_top_cgpa($pdo, $prompt, $n, $filters);
    }

    // HIGHEST CGPA / TOPPER
    if (preg_match('/highest\s*cgpa|best\s*cgpa|topper|top\s*student/i', $prompt)) {
        return handle_top_cgpa($pdo, $prompt, 10, $filters);
    }

    // ELIGIBILITY
    if (preg_match('/eligible|eligibilit|who can apply/i', $prompt)) {
        $company = extract_company($lp, $pdo);
        if ($company) return handle_eligibility($pdo, $prompt, $company);
        return handle_all_drives($pdo, $prompt);
    }

    // STATISTICS
    if (preg_match('/stat|overview|summary|dashboard/i', $prompt)) {
        return handle_statistics($pdo);
    }

    // HIGHEST/LOWEST PACKAGE
    if (preg_match('/highest.*package|best.*package|top.*package|highest.*salary|max.*package|lowest.*package/i', $prompt)) {
        $dir = preg_match('/lowest|min/i', $prompt) ? 'ASC' : 'DESC';
        $n   = 1;
        if (preg_match('/top\s*(\d+)/i', $prompt, $m)) $n = (int)$m[1];
        return handle_packages($pdo, $prompt, $dir, $n, $filters);
    }

    // CGPA FILTER — "students with cgpa above X"
    if (preg_match('/cgpa\s*(above|over|>=|>|greater|more\s*than)\s*([0-9.]+)/i', $prompt, $m)) {
        return handle_cgpa_filter($pdo, $prompt, (float)$m[2], '>=', $filters);
    }
    if (preg_match('/cgpa\s*(below|under|<=|<|less\s*than)\s*([0-9.]+)/i', $prompt, $m)) {
        return handle_cgpa_filter($pdo, $prompt, (float)$m[2], '<=', $filters);
    }

    // CUSTOM COLUMN QUERY — runs BEFORE filtered students
    // Triggers if specific columns are mentioned (even with "students" keyword)
    $isCustomQuery = !empty($columns) && (
        preg_match('/^(?:show|give|get|fetch|list|export|display|find|what)\b/i', $prompt) ||
        count($columns) >= 2 ||
        (!empty($filters['dept']) || !empty($filters['batch']))
    );
    if ($isCustomQuery) {
        return handle_custom_columns($pdo, $prompt, $columns, $filters);
    }

    // BACKLOG QUERIES
    if (preg_match('/no backlog|zero backlog|without backlog|backlog.*free/i', $prompt)) {
        return handle_backlog($pdo, $prompt, 0, $filters);
    }
    if (preg_match('/backlog|arrear/i', $prompt)) {
        return handle_backlog($pdo, $prompt, 1, $filters);
    }

    // BATCH / DEPT STUDENTS — generic handler (no specific columns requested)
    if (!empty($filters['batch']) || !empty($filters['dept'])) {
        if (preg_match('/student|list|show|all|who/i', $prompt)) {
            return handle_filtered_students($pdo, $prompt, $filters);
        }
    }

    // STUDENT COUNT
    if (preg_match('/how many|count.*student|total.*student/i', $prompt)) {
        return handle_count($pdo, $prompt, $filters);
    }

    // MANDATORY / OPTIONAL DRIVES
    if (preg_match('/mandatory/i', $prompt)) return handle_drives_by_type($pdo, 'MANDATORY');
    if (preg_match('/optional|voluntary/i', $prompt)) return handle_drives_by_type($pdo, 'OPTIONAL');

    // COMPANY LIST
    if (preg_match('/compan|list.*drive|all.*drive|recent/i', $prompt)) {
        return handle_all_drives($pdo, $prompt);
    }

    // DEPARTMENT BREAKDOWN
    if (preg_match('/department|dept|branch/i', $prompt)) {
        return handle_dept_breakdown($pdo, $prompt);
    }

    // AVERAGE CGPA
    if (preg_match('/average.*cgpa|avg.*cgpa|mean.*cgpa/i', $prompt)) {
        return handle_avg_cgpa($pdo, $prompt, $filters);
    }

    // INTEREST SUMMARY
    if (preg_match('/interest|said yes|responded/i', $prompt)) {
        return handle_interest($pdo, $prompt);
    }

    // FALLBACK: try to search by company or student name
    return handle_search($pdo, $prompt);
}

// ═══════════════════════════════════════════════════════════════════════════════
// FILTER EXTRACTION
// Extracts: dept, batch, cgpa threshold, backlog limit from any prompt
// ═══════════════════════════════════════════════════════════════════════════════
function extract_filters(string $lp, PDO $pdo): array {
    // Get actual dept values from DB to match against
    static $deptList = null;
    if ($deptList === null) {
        $deptList = $pdo->query("SELECT DISTINCT dept FROM student WHERE dept IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
    }

    $filters = ['dept'=>'', 'batch'=>'', 'cgpa'=>null, 'backlogs'=>null];

    // ── Dept: try matching actual DB dept values first ─────────────────────
    foreach ($deptList as $d) {
        if (str_contains($lp, strtolower($d))) {
            $filters['dept'] = $d;
            break;
        }
    }

    // ── Dept: keyword aliases ──────────────────────────────────────────────
    if (!$filters['dept']) {
        $deptAliases = [
            'cse(ai&ml)'  => 'CSE(AI&ML)', 'cse(aiml)'  => 'CSE(AI&ML)',
            'cs(ai&ml)'   => 'CSE(AI&ML)', 'cs(aiml)'   => 'CSE(AI&ML)',
            'ai&ml'       => 'CSE(AI&ML)', 'aiml'        => 'CSE(AI&ML)',
            'csaiml'      => 'CSE(AI&ML)', 'cse ai'      => 'CSE(AI&ML)',
            'artificial intelligence' => 'CSE(AI&ML)',
            'machine learning'        => 'CSE(AI&ML)',
            'cse(ai&ds)'  => 'CSE(AI&DS)', 'cse(aids)'  => 'CSE(AI&DS)',
            'cs(ai&ds)'   => 'CSE(AI&DS)', 'ai&ds'       => 'CSE(AI&DS)',
            'aids'        => 'CSE(AI&DS)', 'data science' => 'CSE(AI&DS)',
            'ise'         => 'ISE',        'is&e'         => 'ISE',
            'information science'     => 'ISE',
        ];
        foreach ($deptAliases as $alias => $dbDept) {
            if (str_contains($lp, $alias)) {
                $filters['dept'] = $dbDept;
                break;
            }
        }
    }

    // ── Batch: look for 4-digit year ───────────────────────────────────────
    if (preg_match('/batch\s*(\d{4})|(\d{4})\s*batch|(?:^|\s)(\d{4})(?:\s|$)/i', $lp, $bm)) {
        $filters['batch'] = $bm[1] ?: $bm[2] ?: $bm[3];
    } elseif (preg_match('/\b(20\d{2})\b/', $lp, $bm)) {
        $filters['batch'] = $bm[1];
    }

    return $filters;
}

// ═══════════════════════════════════════════════════════════════════════════════
// COLUMN EXTRACTION
// Detects which DB columns user wants to see
// ═══════════════════════════════════════════════════════════════════════════════
function extract_columns(string $lp): array {
    // ── Master map: keyword (lowercase) => DB column name ─────────────────
    // Ordered from LONGEST to shortest so multi-word matches win first
    $MAP = [
        // Multi-word aliases first (longest match priority)
        'father name'        => 'FatherName',
        'father occupation'  => 'FatherOccupation',
        'father mobile'      => 'FatherMobile',
        'father email'       => 'FatherEmailId',
        'father income'      => 'FatherIncome',
        'mother name'        => 'MotherName',
        'mother occupation'  => 'MotherOccupation',
        'mother mobile'      => 'MotherMobile',
        'mother email'       => 'MotherEmailId',
        'mother income'      => 'MotherIncome',
        'blood group'        => 'BloodGroup',
        'permanent address'  => 'PermanentAddress',
        'date of birth'      => 'DOB',
        'linkedin url'       => 'LinkedInlink',
        'country of birth'   => 'CountryofBirth',
        'state of birth'     => 'StateofBirth',
        'first name'         => 'FirstName',
        'middle name'        => 'MiddleName',
        'last name'          => 'LastName',
        'full name'          => 'FullName',
        'mode of admission'  => 'ModeofAdmission',
        'academic year'      => 'AcademicYear',
        'backlog history'    => 'BacklogHistory',
        '10th percentage'    => '10thp',
        '12th percentage'    => '12thp',
        'diploma percentage' => 'dipper',

        // Single-word aliases
        'name'         => 'name',
        'usn'          => 'usn',
        'email'        => 'email',
        'mail'         => 'email',
        'gmail'        => 'email',
        'emailid'      => 'email',
        'e-mail'       => 'email',
        'mobile'       => 'mobile',
        'phone'        => 'mobile',
        'contact'      => 'mobile',
        'cell'         => 'mobile',
        'mob'          => 'mobile',
        'phno'         => 'mobile',
        'ph'           => 'mobile',
        'cgpa'         => 'CGPA',
        'backlogs'     => 'backlogs',
        'backlog'      => 'backlogs',
        'arrear'       => 'backlogs',
        '10th'         => '10thp',
        '10thp'        => '10thp',
        'tenth'        => '10thp',
        '12th'         => '12thp',
        '12thp'        => '12thp',
        'twelfth'      => '12thp',
        'diploma'      => 'dipper',
        'dipper'       => 'dipper',
        'gender'       => 'Gender',
        'dob'          => 'DOB',
        'birthday'     => 'DOB',
        'blood'        => 'BloodGroup',
        'bloodgroup'   => 'BloodGroup',
        'nationality'  => 'Nationality',
        'domicile'     => 'Domicile',
        'mothertongue' => 'MotherTongue',
        'religion'     => 'Religion',
        'caste'        => 'Caste',
        'father'       => 'FatherName',
        'mother'       => 'MotherName',
        'fathername'   => 'FatherName',
        'fatheroccupation' => 'FatherOccupation',
        'fathermobile' => 'FatherMobile',
        'fatheremailid'=> 'FatherEmailId',
        'fatherincome' => 'FatherIncome',
        'mothername'   => 'MotherName',
        'motheroccupation' => 'MotherOccupation',
        'mothermobile' => 'MotherMobile',
        'motheremailid'=> 'MotherEmailId',
        'motherincome' => 'MotherIncome',
        'adhaar'       => 'Adhaar',
        'aadhar'       => 'Adhaar',
        'aadhaar'      => 'Adhaar',
        'adhar'        => 'Adhaar',
        'dl'           => 'DL',
        'passport'     => 'Passport',
        'candidateid'  => 'CandidateId',
        'degree'       => 'Degree',
        'modeofadmission' => 'ModeofAdmission',
        'admissioncategory'=> 'AdmissionCategory',
        'academicyear' => 'AcademicYear',
        'joiningacademicyear' => 'JoiningAcademicYear',
        'address'      => 'PermanentAddress',
        'permanentaddress' => 'PermanentAddress',
        'city'         => 'City',
        'state'        => 'State',
        'country'      => 'Country',
        'college'      => 'College',
        'section'      => 'Section',
        'hostel'       => 'Hostel',
        'linkedin'     => 'LinkedInlink',
        'linkedinlink' => 'LinkedInlink',
        'resume'       => 'RESUME',
        'sgpa1'        => 'SGPA1', 'sgpa2' => 'SGPA2',
        'sgpa3'        => 'SGPA3', 'sgpa4' => 'SGPA4',
        'sgpa5'        => 'SGPA5', 'sgpa6' => 'SGPA6',
        'sgpa7'        => 'SGPA7', 'sgpa8' => 'SGPA8',
        'sgpa'         => 'SGPA1',
        'countryofbirth'  => 'CountryofBirth',
        'stateofbirth'    => 'StateofBirth',
        'firstname'    => 'FirstName',
        'middlename'   => 'MiddleName',
        'lastname'     => 'LastName',
        'fullname'     => 'FullName',
        'backloghistory'  => 'BacklogHistory',
        'batch'        => 'batch',
        'dept'         => 'dept',
        'department'   => 'dept',
    ];

    // ── Extract only the column-list portion (before filter words) ─────────
    $colPart = $lp;

    // Pattern 1: "give/show students in X with col1 col2..."  → take after "with"
    if (preg_match('/\bwith\b\s+(.+?)(?:\s+(?:of|from|for|in)\s+.*)?$/i', $lp, $pm)) {
        $colPart = strtolower(trim($pm[1]));
        $colPart = preg_replace('/\bstudents?\b|\bof\b.*|\bfrom\b.*|\bfor\b.*|\bin\b.*/i', '', $colPart);
    }
    // Pattern 2: "show/give/get col1 col2 of/from/for/in/with Y" → take col list before filter
    elseif (preg_match(
        '/^(?:show|give|get|fetch|list|export|display|find|what is|what are)\s+(.+?)\s+(?:of\s+all\s+students?|of\s+(?:cse|ise|aids|aiml)|from\s+all|of\s+batch|of\s+\d{4}|\bof\b|\bfrom\b|\bfor\b|\bin\b|\bwith\b)/i',
        $lp, $pm
    )) {
        $colPart = strtolower(trim($pm[1]));
        $colPart = preg_replace('/\bstudents?\b/i', '', $colPart);
    }
    // Pattern 3: "show/give ... name usn email ..." with column names after verb
    elseif (preg_match('/^(?:show|give|get|fetch|list|export|display|find)\s+(.+)/i', $lp, $pm)) {
        $colPart = strtolower(trim($pm[1]));
        // Strip filter tail (dept/batch/year after filter word)
        $colPart = preg_replace('/\s+(?:of|from|for|in|with)\s+.*/i', '', $colPart);
        $colPart = preg_replace('/\bstudents?\b/i', '', $colPart);
    }
    // Pattern 4: column names appear AFTER cgpa/batch/dept keywords anywhere in prompt
    // e.g. "aiml students name usn cgpa" — take everything, filter will remove noise
    else {
        // Remove only pure noise words — keep 'batch' and 'dept' so they can be recognised as columns
        $colPart = preg_replace('/\b(?:students?|aiml|cse|ise|aids|\d{4}|all|the|and|or|with|of|in|from|for|give|show|list|get|fetch)\b/i', ' ', $lp);
    }

    // ── Scan colPart left-to-right preserving order ───────────────────────
    $result   = [];   // ordered list of DB col names
    $usedDBCols = []; // prevent duplicates
    $pos = 0;
    $len = strlen($colPart);

    while ($pos < $len) {
        $matched = false;

        // Try multi-word keys first (longest first already in $MAP declaration order)
        foreach ($MAP as $keyword => $dbCol) {
            $kl = strlen($keyword);
            if ($pos + $kl > $len) continue;
            $chunk = substr($colPart, $pos, $kl);
            if (strtolower($chunk) === $keyword) {
                // Make sure it's a word boundary after
                $after = $pos + $kl < $len ? $colPart[$pos + $kl] : ' ';
                if (ctype_alpha($after) && ctype_alpha($keyword[-1])) {
                    // not a full word boundary — skip
                    continue;
                }
                if (!isset($usedDBCols[$dbCol])) {
                    $result[] = $dbCol;
                    $usedDBCols[$dbCol] = true;
                }
                $pos += $kl;
                $matched = true;
                break;
            }
        }

        if (!$matched) $pos++;
    }

    return $result;
}


function handle_custom_columns(PDO $pdo, string $prompt, array $cols, array $filters): array {
    // Build SELECT — always include name+usn first
    // ── ALL DB columns allowed + their labels ─────────────────────────────
    $ALLOWED_DB = [
        // key = what extract_columns() returns, value = actual DB column
        'name'=>'name','usn'=>'usn','email'=>'email','mobile'=>'mobile',
        'CGPA'=>'CGPA','backlogs'=>'backlogs','dept'=>'dept','batch'=>'batch',
        '10thp'=>'10thp','12thp'=>'12thp','12thPercentage'=>'12thPercentage','dipper'=>'dipper',
        'Gender'=>'Gender','DOB'=>'DOB','BloodGroup'=>'BloodGroup',
        'Nationality'=>'Nationality','Domicile'=>'Domicile','MotherTongue'=>'MotherTongue',
        'Religion'=>'Religion','Caste'=>'Caste',
        'FatherName'=>'FatherName','FatherOccupation'=>'FatherOccupation',
        'FatherMobile'=>'FatherMobile','FatherEmailId'=>'FatherEmailId','FatherIncome'=>'FatherIncome',
        'MotherName'=>'MotherName','MotherOccupation'=>'MotherOccupation',
        'MotherMobile'=>'MotherMobile','MotherEmailId'=>'MotherEmailId','MotherIncome'=>'MotherIncome',
        'Adhaar'=>'Adhaar','DL'=>'DL','Passport'=>'Passport',
        'CandidateId'=>'CandidateId',
        'Degree'=>'Degree','ModeofAdmission'=>'ModeofAdmission','AdmissionCategory'=>'AdmissionCategory',
        'AcademicYear'=>'AcademicYear','JoiningAcademicYear'=>'JoiningAcademicYear',
        'PermanentAddress'=>'PermanentAddress','City'=>'City','State'=>'State','Country'=>'Country',
        'College'=>'College','Section'=>'Section',
        'LinkedInlink'=>'LinkedInlink','RESUME'=>'RESUME',
        'SGPA1'=>'SGPA1','SGPA2'=>'SGPA2','SGPA3'=>'SGPA3','SGPA4'=>'SGPA4',
        'SGPA5'=>'SGPA5','SGPA6'=>'SGPA6','SGPA7'=>'SGPA7','SGPA8'=>'SGPA8',
        'CountryofBirth'=>'CountryofBirth','StateofBirth'=>'StateofBirth',
        'FirstName'=>'FirstName','MiddleName'=>'MiddleName','LastName'=>'LastName','FullName'=>'FullName',
        'BacklogHistory'=>'BacklogHistory','Hostel'=>'Hostel',
    ];

    $friendly_labels = [
        'name'=>'Name','usn'=>'USN','email'=>'Email','mobile'=>'Mobile',
        'CGPA'=>'CGPA','backlogs'=>'Backlogs','dept'=>'Dept','batch'=>'Batch',
        '10thp'=>'10th %','12thp'=>'12th %','12thPercentage'=>'12th %','dipper'=>'Diploma %',
        'Gender'=>'Gender','DOB'=>'Date of Birth','BloodGroup'=>'Blood Group',
        'Nationality'=>'Nationality','Domicile'=>'Domicile','MotherTongue'=>'Mother Tongue',
        'Religion'=>'Religion','Caste'=>'Caste',
        'FatherName'=>'Father Name','FatherOccupation'=>'Father Occupation',
        'FatherMobile'=>'Father Mobile','FatherEmailId'=>'Father Email','FatherIncome'=>'Father Income',
        'MotherName'=>'Mother Name','MotherOccupation'=>'Mother Occupation',
        'MotherMobile'=>'Mother Mobile','MotherEmailId'=>'Mother Email','MotherIncome'=>'Mother Income',
        'Adhaar'=>'Adhaar No','DL'=>'DL No','Passport'=>'Passport No',
        'CandidateId'=>'Candidate ID',
        'Degree'=>'Degree','ModeofAdmission'=>'Mode of Admission','AdmissionCategory'=>'Admission Category',
        'AcademicYear'=>'Academic Year','JoiningAcademicYear'=>'Joining Year',
        'PermanentAddress'=>'Address','City'=>'City','State'=>'State','Country'=>'Country',
        'College'=>'College','Section'=>'Section',
        'LinkedInlink'=>'LinkedIn','RESUME'=>'Resume',
        'SGPA1'=>'SGPA1','SGPA2'=>'SGPA2','SGPA3'=>'SGPA3','SGPA4'=>'SGPA4',
        'SGPA5'=>'SGPA5','SGPA6'=>'SGPA6','SGPA7'=>'SGPA7','SGPA8'=>'SGPA8',
        'CountryofBirth'=>'Country of Birth','StateofBirth'=>'State of Birth',
        'FirstName'=>'First Name','MiddleName'=>'Middle Name','LastName'=>'Last Name','FullName'=>'Full Name',
        'BacklogHistory'=>'Backlog History','Hostel'=>'Hostel',
    ];

    // ── Build columns IN THE EXACT ORDER the user specified ───────────────
    // DO NOT force name/usn to front — respect user's order
    // Only add name+usn silently if user gave zero recognizable columns
    $selCols = []; // db_col => label (ordered)
    foreach ($cols as $c) {
        if (isset($ALLOWED_DB[$c])) {
            $selCols[$c] = $friendly_labels[$c] ?? ucfirst($c);
        }
    }

    // Fallback if nothing matched
    if (empty($selCols)) {
        $selCols = ['name'=>'Name','usn'=>'USN','email'=>'Email','mobile'=>'Mobile','CGPA'=>'CGPA','backlogs'=>'Backlogs'];
    }

    $sel = implode(', ', array_map(fn($c)=>"`$c`", array_keys($selCols)));
    $w=[]; $p=[];
    if (!empty($filters['dept']))  { $w[]='dept LIKE :d';  $p[':d']="%{$filters['dept']}%"; }
    if (!empty($filters['batch'])) { $w[]='batch = :b';    $p[':b']=$filters['batch']; }

    $wc = $w ? 'WHERE '.implode(' AND ',$w) : '';
    $stmt = $pdo->prepare("SELECT $sel FROM student $wc ORDER BY CGPA DESC LIMIT 500");
    $stmt->execute($p);
    $rawRows = $stmt->fetchAll(PDO::FETCH_NUM);

    // Format mobile
    $dbColList = array_keys($selCols);
    $mIdx = array_search('mobile', $dbColList);
    $rows = [];
    foreach ($rawRows as $r) {
        // Decrypt sensitive fields
        $r = dec_student_row(array_combine($dbColList, array_values($r)));
        $row = array_values($r);
        if ($mIdx !== false && isset($row[$mIdx])) $row[$mIdx] = fmt_mob($row[$mIdx]);
        $rows[] = $row;
    }

    $total = count($rows);
    $dept  = $filters['dept'];
    $batch = $filters['batch'];

    $answerParts = ["$total students"];
    if ($dept)  $answerParts[] = "Dept: $dept";
    if ($batch) $answerParts[] = "Batch: $batch";

    return [
        'type'    => 'custom_table',
        'headers' => array_values($selCols),
        'db_cols' => $dbColList,
        'rows'    => $rows,
        'total'   => $total,
        'dept'    => $dept,
        'batch'   => $batch,
        'answer'  => implode(' — ', $answerParts),
        'prompt'  => $prompt,
        'export_payload' => [
            'dept'    => $dept,
            'batch'   => $batch,
            'columns' => array_values($selCols),
            'db_cols' => $dbColList,
        ],
    ];
}

function handle_top_cgpa(PDO $pdo, string $prompt, int $n, array $filters): array {
    $n = max(1, min($n, 100));
    $w=[]; $p=[];
    if (!empty($filters['batch'])) { $w[]='batch=:b';     $p[':b']=$filters['batch']; }
    if (!empty($filters['dept']))  { $w[]='dept LIKE :d'; $p[':d']="%{$filters['dept']}%"; }
    $w[] = 'CGPA IS NOT NULL';
    $wc  = 'WHERE '.implode(' AND ',$w);
    $stmt = $pdo->prepare("SELECT name,usn,email,dept,batch,CGPA FROM student $wc ORDER BY CGPA DESC LIMIT :n");
    foreach ($p as $k=>$v) $stmt->bindValue($k,$v);
    $stmt->bindValue(':n',$n,PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();
    // No sensitive fields in this query


    $label = "Top $n students by CGPA";
    if (!empty($filters['dept']))  $label .= " — {$filters['dept']}";
    if (!empty($filters['batch'])) $label .= " (Batch {$filters['batch']})";
    return [
        'type'           => 'student_list',
        'rows'           => $rows,
        'ranked'         => true,
        'answer'         => $label,
        'prompt'         => $prompt,
        'export_payload' => [
            'dept'    => $filters['dept']  ?? '',
            'batch'   => $filters['batch'] ?? '',
            'columns' => ['Name','USN','Dept','Batch','CGPA','Email'],
            'db_cols' => ['name','usn','dept','batch','CGPA','email'],
        ],
    ];
}

// Top N CGPA but user wants only specific columns
function handle_top_cgpa_custom(PDO $pdo, string $prompt, int $n, array $filters, array $cols): array {
    $n = max(1, min($n, 100));

    $ALLOWED = [
        'name'=>'name','usn'=>'usn','email'=>'email','mobile'=>'mobile',
        'CGPA'=>'CGPA','backlogs'=>'backlogs','dept'=>'dept','batch'=>'batch',
        '10thp'=>'10thp','12thp'=>'12thp','dipper'=>'dipper',
        'Gender'=>'Gender','DOB'=>'DOB','BloodGroup'=>'BloodGroup',
        'Nationality'=>'Nationality','Domicile'=>'Domicile','Religion'=>'Religion','Caste'=>'Caste',
        'FatherName'=>'FatherName','FatherOccupation'=>'FatherOccupation',
        'FatherMobile'=>'FatherMobile','FatherEmailId'=>'FatherEmailId','FatherIncome'=>'FatherIncome',
        'MotherName'=>'MotherName','MotherOccupation'=>'MotherOccupation',
        'MotherMobile'=>'MotherMobile','MotherEmailId'=>'MotherEmailId','MotherIncome'=>'MotherIncome',
        'Adhaar'=>'Adhaar','DL'=>'DL','Passport'=>'Passport','CandidateId'=>'CandidateId',
        'Degree'=>'Degree','College'=>'College','Section'=>'Section',
        'PermanentAddress'=>'PermanentAddress','City'=>'City','State'=>'State','Country'=>'Country',
        'LinkedInlink'=>'LinkedInlink','RESUME'=>'RESUME',
        'SGPA1'=>'SGPA1','SGPA2'=>'SGPA2','SGPA3'=>'SGPA3','SGPA4'=>'SGPA4',
        'SGPA5'=>'SGPA5','SGPA6'=>'SGPA6','SGPA7'=>'SGPA7','SGPA8'=>'SGPA8',
    ];
    $LABELS = [
        'name'=>'Name','usn'=>'USN','email'=>'Email','mobile'=>'Mobile',
        'CGPA'=>'CGPA','backlogs'=>'Backlogs','dept'=>'Dept','batch'=>'Batch',
        '10thp'=>'10th %','12thp'=>'12th %','dipper'=>'Diploma %',
        'Gender'=>'Gender','DOB'=>'DOB','BloodGroup'=>'Blood Group',
        'Nationality'=>'Nationality','Domicile'=>'Domicile','Religion'=>'Religion','Caste'=>'Caste',
        'FatherName'=>'Father Name','FatherOccupation'=>'Father Occupation',
        'FatherMobile'=>'Father Mobile','FatherEmailId'=>'Father Email','FatherIncome'=>'Father Income',
        'MotherName'=>'Mother Name','MotherOccupation'=>'Mother Occupation',
        'MotherMobile'=>'Mother Mobile','MotherEmailId'=>'Mother Email','MotherIncome'=>'Mother Income',
        'Adhaar'=>'Adhaar No','DL'=>'DL No','Passport'=>'Passport No','CandidateId'=>'Candidate ID',
        'Degree'=>'Degree','College'=>'College','Section'=>'Section',
        'PermanentAddress'=>'Address','City'=>'City','State'=>'State','Country'=>'Country',
        'LinkedInlink'=>'LinkedIn','RESUME'=>'Resume',
        'SGPA1'=>'SGPA1','SGPA2'=>'SGPA2','SGPA3'=>'SGPA3','SGPA4'=>'SGPA4',
        'SGPA5'=>'SGPA5','SGPA6'=>'SGPA6','SGPA7'=>'SGPA7','SGPA8'=>'SGPA8',
    ];

    // Build display cols in user's exact order
    $selCols = [];
    foreach ($cols as $c) {
        if (isset($ALLOWED[$c])) $selCols[$c] = $LABELS[$c] ?? ucfirst($c);
    }
    if (empty($selCols)) $selCols = ['name'=>'Name','usn'=>'USN','CGPA'=>'CGPA'];

    // Always fetch CGPA for ORDER BY
    $fetchList = array_keys($selCols);
    $needCgpa  = !in_array('CGPA', $fetchList);
    if ($needCgpa) $fetchList[] = 'CGPA';

    $sel = implode(',', array_map(fn($c)=>"`$c`", $fetchList));
    $w=[]; $p=[];
    if (!empty($filters['batch'])) { $w[]='batch=:b';     $p[':b']=$filters['batch']; }
    if (!empty($filters['dept']))  { $w[]='dept LIKE :d'; $p[':d']="%{$filters['dept']}%"; }
    $w[] = 'CGPA IS NOT NULL';
    $wc  = 'WHERE '.implode(' AND ',$w);

    $stmt = $pdo->prepare("SELECT $sel FROM student $wc ORDER BY CGPA DESC LIMIT :n");
    foreach ($p as $k=>$v) $stmt->bindValue($k,$v);
    $stmt->bindValue(':n',$n,PDO::PARAM_INT);
    $stmt->execute();
    $rawRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Return only requested columns in user's order
    $displayCols = array_keys($selCols);
    $rows = [];
    foreach ($rawRows as $r) {
        $row = [];
        foreach ($displayCols as $col) $row[] = isset($r[$col]) ? $r[$col] : null;
        $rows[] = $row;
    }

    $label = "Top $n students by CGPA";
    if (!empty($filters['dept']))  $label .= " — {$filters['dept']}";
    if (!empty($filters['batch'])) $label .= " (Batch {$filters['batch']})";

    return [
        'type'    => 'custom_table',
        'headers' => array_values($selCols),
        'db_cols' => $displayCols,
        'rows'    => $rows,
        'total'   => count($rows),
        'ranked'  => true,
        'answer'  => $label,
        'prompt'  => $prompt,
        'export_payload' => [
            'dept'    => $filters['dept']  ?? '',
            'batch'   => $filters['batch'] ?? '',
            'columns' => array_values($selCols),
            'db_cols' => $displayCols,
        ],
    ];
}

function handle_packages(PDO $pdo, string $prompt, string $dir, int $n, array $filters): array {
    $w=[]; $p=[];
    if (!empty($filters['batch'])) { $w[]='s.batch=:b'; $p[':b']=$filters['batch']; }
    $bwJoin = !empty($filters['batch']) ? "LEFT JOIN eligibility_result er ON er.opportunity_id=po.id LEFT JOIN student s ON s.id=er.student_id" : "";
    $bwWhere = $w ? 'AND '.implode(' AND ',$w) : '';

    $stmt = $pdo->prepare(
        "SELECT po.id,po.company_name,po.job_role,po.salary_package,po.mandatory_status,
                COUNT(CASE WHEN er2.eligible=1 THEN 1 END) AS eligible_count
         FROM placement_opportunity po
         LEFT JOIN eligibility_result er2 ON er2.opportunity_id=po.id
         WHERE po.salary_package IS NOT NULL AND po.salary_package NOT IN ('','*','- Internship Stipend: ₹55,000 per month')
         GROUP BY po.id"
    );
    $stmt->execute();
    $rows = $stmt->fetchAll();
    usort($rows, fn($a,$b) => pkg_val($b['salary_package']) <=> pkg_val($a['salary_package']));
    if ($dir === 'ASC') $rows = array_reverse($rows);
    $rows = array_slice($rows, 0, max(1,$n));
    $label = ($dir==='DESC' ? ($n===1?'Highest':'Top '.$n) : ($n===1?'Lowest':'Bottom '.$n)).' Package'.($n>1?'s':'');
    if (!empty($filters['batch'])) $label .= " (Batch {$filters['batch']})";
    return ['type'=>'package_list','rows'=>$rows,'answer'=>$label,'prompt'=>$prompt];
}

function handle_eligibility(PDO $pdo, string $prompt, string $company): array {
    $stmt = $pdo->prepare("SELECT * FROM placement_opportunity WHERE company_name LIKE :c ORDER BY id DESC LIMIT 1");
    $stmt->execute([':c'=>"%$company%"]);
    $opp = $stmt->fetch();
    if (!$opp) return ['type'=>'text','answer'=>"No drive found for \"$company\". Try listing all companies first.",'prompt'=>$prompt];

    $requiredBatch = $opp['required_batch'] ?? null;
    if ($requiredBatch) {
        $stmt2 = $pdo->prepare(
            "SELECT er.eligible,er.reason,s.name,s.usn,s.email,s.dept,s.batch,s.CGPA,s.backlogs,s.mobile
             FROM eligibility_result er JOIN student s ON s.id=er.student_id
             WHERE er.opportunity_id=:oid
               AND (er.eligible=1 OR CAST(s.batch AS CHAR)=:batch)
             ORDER BY er.eligible DESC,s.CGPA DESC"
        );
        $stmt2->execute([':oid'=>$opp['id'], ':batch'=>(string)$requiredBatch]);
    } else {
        $stmt2 = $pdo->prepare(
            "SELECT er.eligible,er.reason,s.name,s.usn,s.email,s.dept,s.batch,s.CGPA,s.backlogs,s.mobile
             FROM eligibility_result er JOIN student s ON s.id=er.student_id
             WHERE er.opportunity_id=:oid ORDER BY er.eligible DESC,s.CGPA DESC"
        );
        $stmt2->execute([':oid'=>$opp['id']]);
    }
    $rows = $stmt2->fetchAll();
    $e  = array_values(array_filter($rows,fn($r)=>$r['eligible']));
    $ie = array_values(array_filter($rows,fn($r)=>!$r['eligible']));
    return ['type'=>'eligibility','opportunity'=>$opp,'eligible'=>$e,'ineligible'=>$ie,
            'answer'=>count($e)." eligible, ".count($ie)." ineligible for {$opp['company_name']}",'prompt'=>$prompt];
}

function handle_filtered_students(PDO $pdo, string $prompt, array $filters): array {
    $w=[]; $p=[];
    if (!empty($filters['dept']))  { $w[]='dept LIKE :d'; $p[':d']="%{$filters['dept']}%"; }
    if (!empty($filters['batch'])) { $w[]='batch=:b';     $p[':b']=$filters['batch']; }
    $wc = $w ? 'WHERE '.implode(' AND ',$w) : '';

    // Fetch ALL database columns for display and export
    $stmt = $pdo->prepare(
        "SELECT usn,name,FirstName,MiddleName,LastName,DOB,Gender,BloodGroup,
                mobile,email,Adhaar,PAN,DL,Passport,Nationality,Domicile,
                MotherTongue,Religion,Caste,CountryofBirth,StateofBirth,CandidateId,
                FatherName,FatherOccupation,FatherMobile,FatherEmailId,FatherIncome,
                MotherName,MotherOccupation,MotherMobile,MotherEmailId,MotherIncome,
                Degree,dept,ModeofAdmission,AdmissionCategory,AcademicYear,
                JoiningAcademicYear,batch,Section,Hostel,EntranceName,
                `10thInstitution`,`10thBoard`,`10thYearofPassing`,`10thp`,
                XIIInstitution,XIIBoard,`12thYearofPassing`,`12thp`,
                DIPLOMAInstitution,DIPLOMABoard,DIPLOMASpecialization,DIPLOMAYearofPassing,dipper,
                City,State,Country,PermanentAddress,College,BacklogHistory,backlogs,
                RESUME,LinkedInlink,SGPA1,SGPA2,SGPA3,SGPA4,SGPA5,SGPA6,SGPA7,SGPA8,CGPA
         FROM student $wc ORDER BY CGPA DESC"
    );
    $stmt->execute($p);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Decrypt all sensitive fields
    $rows = array_map('decrypt_student_row', $rows);

    $label = count($rows)." students";
    if (!empty($filters['dept']))  $label .= " — {$filters['dept']}";
    if (!empty($filters['batch'])) $label .= " batch {$filters['batch']}";

    // All columns for display table (key => header label)
    $allCols = [
        'usn'=>'USN','name'=>'Name','FirstName'=>'First Name','MiddleName'=>'Middle Name',
        'LastName'=>'Last Name','DOB'=>'DOB','Gender'=>'Gender','BloodGroup'=>'Blood Group',
        'mobile'=>'Mobile','email'=>'Email','Adhaar'=>'Aadhaar','PAN'=>'PAN',
        'DL'=>'DL','Passport'=>'Passport','Nationality'=>'Nationality','Domicile'=>'Domicile',
        'MotherTongue'=>'Mother Tongue','Religion'=>'Religion','Caste'=>'Caste',
        'CountryofBirth'=>'Country of Birth','StateofBirth'=>'State of Birth',
        'CandidateId'=>'Candidate ID',
        'FatherName'=>'Father Name','FatherOccupation'=>'Father Occupation',
        'FatherMobile'=>'Father Mobile','FatherEmailId'=>'Father Email',
        'FatherIncome'=>'Father Income','MotherName'=>'Mother Name',
        'MotherOccupation'=>'Mother Occupation','MotherMobile'=>'Mother Mobile',
        'MotherEmailId'=>'Mother Email','MotherIncome'=>'Mother Income',
        'Degree'=>'Degree','dept'=>'Dept','ModeofAdmission'=>'Mode of Admission',
        'AdmissionCategory'=>'Admission Category','AcademicYear'=>'Academic Year',
        'JoiningAcademicYear'=>'Joining Year','batch'=>'Batch','Section'=>'Section',
        'Hostel'=>'Hostel','EntranceName'=>'Entrance',
        '10thInstitution'=>'10th Institution','10thBoard'=>'10th Board',
        '10thYearofPassing'=>'10th Year','10thp'=>'10th %',
        'XIIInstitution'=>'PUC Institution','XIIBoard'=>'PUC Board',
        '12thYearofPassing'=>'PUC Year','12thp'=>'PUC %',
        'DIPLOMAInstitution'=>'Diploma Institution','DIPLOMABoard'=>'Diploma Board',
        'DIPLOMASpecialization'=>'Diploma Specialization',
        'DIPLOMAYearofPassing'=>'Diploma Year','dipper'=>'Diploma %',
        'City'=>'City','State'=>'State','Country'=>'Country',
        'PermanentAddress'=>'Permanent Address','College'=>'College',
        'BacklogHistory'=>'Backlog History','backlogs'=>'Backlogs',
        'RESUME'=>'Resume','LinkedInlink'=>'LinkedIn',
        'SGPA1'=>'SGPA1','SGPA2'=>'SGPA2','SGPA3'=>'SGPA3','SGPA4'=>'SGPA4',
        'SGPA5'=>'SGPA5','SGPA6'=>'SGPA6','SGPA7'=>'SGPA7','SGPA8'=>'SGPA8',
        'CGPA'=>'CGPA',
    ];

    return [
        'type'           => 'full_student_list',
        'rows'           => $rows,
        'col_map'        => $allCols,
        'answer'         => $label,
        'prompt'         => $prompt,
        'export_payload' => [
            'dept'    => $filters['dept']  ?? '',
            'batch'   => $filters['batch'] ?? '',
            'columns' => array_values($allCols),
            'db_cols' => array_keys($allCols),
        ],
    ];
}

function handle_cgpa_filter(PDO $pdo, string $prompt, float $cgpa, string $op, array $filters): array {
    $w=["CGPA $op :c"]; $p=[':c'=>$cgpa];
    if (!empty($filters['dept']))  { $w[]='dept LIKE :d'; $p[':d']="%{$filters['dept']}%"; }
    if (!empty($filters['batch'])) { $w[]='batch=:b';     $p[':b']=$filters['batch']; }
    $stmt = $pdo->prepare("SELECT name,usn,email,dept,batch,CGPA,backlogs,mobile FROM student WHERE ".implode(' AND ',$w)." ORDER BY CGPA DESC");
    $stmt->execute($p);
    $rows = $stmt->fetchAll();
    foreach ($rows as &$r) { $r['mobile'] = decrypt_field($r['mobile'] ?? ''); } unset($r);
    $sym = $op === '>=' ? '≥' : '≤';
    return ['type'=>'student_list','rows'=>$rows,'answer'=>count($rows)." students with CGPA $sym $cgpa",'prompt'=>$prompt,
        'export_payload'=>['dept'=>$filters['dept']??'','batch'=>$filters['batch']??'',
            'columns'=>['Name','USN','Dept','Batch','CGPA','Backlogs','Mobile','Email'],
            'db_cols'=>['name','usn','dept','batch','CGPA','backlogs','mobile','email']]];
}

function handle_backlog(PDO $pdo, string $prompt, int $mode, array $filters): array {
    $op = $mode === 0 ? '=' : '>';
    $w=["backlogs $op 0"]; $p=[];
    if (!empty($filters['dept']))  { $w[]='dept LIKE :d'; $p[':d']="%{$filters['dept']}%"; }
    if (!empty($filters['batch'])) { $w[]='batch=:b';     $p[':b']=$filters['batch']; }
    $stmt = $pdo->prepare("SELECT name,usn,email,dept,batch,CGPA,backlogs,mobile FROM student WHERE ".implode(' AND ',$w)." ORDER BY CGPA DESC");
    $stmt->execute($p);
    $rows = $stmt->fetchAll();
    foreach ($rows as &$r) { $r['mobile'] = decrypt_field($r['mobile'] ?? ''); } unset($r);
    $label = count($rows).($mode===0?" students with zero backlogs":" students with backlogs");
    return ['type'=>'student_list','rows'=>$rows,'answer'=>$label,'prompt'=>$prompt,
        'export_payload'=>['dept'=>$filters['dept']??'','batch'=>$filters['batch']??'',
            'columns'=>['Name','USN','Dept','Batch','CGPA','Backlogs','Mobile','Email'],
            'db_cols'=>['name','usn','dept','batch','CGPA','backlogs','mobile','email']]];
}

function handle_count(PDO $pdo, string $prompt, array $filters): array {
    $w=[]; $p=[];
    if (!empty($filters['dept']))  { $w[]='dept LIKE :d'; $p[':d']="%{$filters['dept']}%"; }
    if (!empty($filters['batch'])) { $w[]='batch=:b';     $p[':b']=$filters['batch']; }
    $wc = $w ? 'WHERE '.implode(' AND ',$w) : '';
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM student $wc");
    $stmt->execute($p);
    $total = (int)$stmt->fetchColumn();
    $batches = $pdo->query("SELECT batch,COUNT(*) cnt FROM student GROUP BY batch ORDER BY batch")->fetchAll();
    $label = "$total students";
    if (!empty($filters['dept']))  $label .= " in {$filters['dept']}";
    if (!empty($filters['batch'])) $label .= " batch {$filters['batch']}";
    return ['type'=>'count','total'=>$total,'batches'=>$batches,'answer'=>$label,'prompt'=>$prompt];
}

function handle_statistics(PDO $pdo): array {
    $hasSI = $pdo->query("SHOW TABLES LIKE 'student_interest'")->fetchColumn() !== false;
    $s = [
        'students'   => $pdo->query("SELECT COUNT(*) FROM student")->fetchColumn(),
        'drives'     => $pdo->query("SELECT COUNT(*) FROM placement_opportunity")->fetchColumn(),
        'mandatory'  => $pdo->query("SELECT COUNT(*) FROM placement_opportunity WHERE mandatory_status='MANDATORY'")->fetchColumn(),
        'optional'   => $pdo->query("SELECT COUNT(*) FROM placement_opportunity WHERE mandatory_status='OPTIONAL'")->fetchColumn(),
        'eligible'   => $pdo->query("SELECT COUNT(*) FROM eligibility_result WHERE eligible=1")->fetchColumn(),
        'interested' => $hasSI ? $pdo->query("SELECT COUNT(*) FROM student_interest WHERE status='INTERESTED'")->fetchColumn() : 0,
    ];
    $batches = $pdo->query("SELECT batch,COUNT(*) cnt FROM student GROUP BY batch ORDER BY batch")->fetchAll();
    $recent  = $pdo->query("SELECT company_name,job_role,salary_package,mandatory_status FROM placement_opportunity ORDER BY created_at DESC LIMIT 5")->fetchAll();
    return ['type'=>'statistics','stats'=>$s,'batches'=>$batches,'recent'=>$recent,'answer'=>'Placement Overview','prompt'=>'stats'];
}

function handle_dept_breakdown(PDO $pdo, string $prompt): array {
    $rows = $pdo->query("SELECT dept,COUNT(*) total,ROUND(AVG(CGPA),2) avg_cgpa,SUM(backlogs=0) no_backlog FROM student GROUP BY dept ORDER BY total DESC")->fetchAll();
    return ['type'=>'dept','rows'=>$rows,'answer'=>'Department breakdown','prompt'=>$prompt];
}

function handle_avg_cgpa(PDO $pdo, string $prompt, array $filters): array {
    $w=[]; $p=[];
    if (!empty($filters['dept']))  { $w[]='dept LIKE :d'; $p[':d']="%{$filters['dept']}%"; }
    if (!empty($filters['batch'])) { $w[]='batch=:b';     $p[':b']=$filters['batch']; }
    $wc = $w ? 'WHERE '.implode(' AND ',$w) : '';
    $stmt = $pdo->prepare("SELECT ROUND(AVG(CGPA),2) avg, ROUND(MAX(CGPA),2) max, ROUND(MIN(CGPA),2) min FROM student $wc");
    $stmt->execute($p);
    $data = $stmt->fetch();
    $by_dept = $pdo->query("SELECT dept,ROUND(AVG(CGPA),2) avg_cgpa FROM student GROUP BY dept ORDER BY avg_cgpa DESC")->fetchAll();
    $label = "Average CGPA: {$data['avg']}";
    if (!empty($filters['batch'])) $label .= " (Batch {$filters['batch']})";
    return ['type'=>'cgpa_summary','data'=>$data,'by_dept'=>$by_dept,'answer'=>$label,'prompt'=>$prompt];
}

function handle_all_drives(PDO $pdo, string $prompt): array {
    $rows = $pdo->query(
        "SELECT po.id,po.company_name,po.job_role,po.salary_package,po.mandatory_status,po.registration_deadline,po.status,
                COUNT(CASE WHEN er.eligible=1 THEN 1 END) eligible_count
         FROM placement_opportunity po LEFT JOIN eligibility_result er ON er.opportunity_id=po.id
         GROUP BY po.id ORDER BY po.created_at DESC LIMIT 50"
    )->fetchAll();
    return ['type'=>'company_list','rows'=>$rows,'answer'=>count($rows)." placement drives",'prompt'=>$prompt];
}

function handle_drives_by_type(PDO $pdo, string $type): array {
    $stmt = $pdo->prepare(
        "SELECT po.id,po.company_name,po.job_role,po.salary_package,po.mandatory_status,po.registration_deadline,po.status,
                COUNT(CASE WHEN er.eligible=1 THEN 1 END) eligible_count
         FROM placement_opportunity po LEFT JOIN eligibility_result er ON er.opportunity_id=po.id
         WHERE po.mandatory_status=:t GROUP BY po.id ORDER BY po.created_at DESC"
    );
    $stmt->execute([':t'=>$type]);
    $rows = $stmt->fetchAll();
    return ['type'=>'company_list','rows'=>$rows,'answer'=>count($rows)." $type drives",'prompt'=>$type];
}

function handle_interest(PDO $pdo, string $prompt): array {
    $hasSI = $pdo->query("SHOW TABLES LIKE 'student_interest'")->fetchColumn() !== false;
    if (!$hasSI) return ['type'=>'interest','rows'=>[],'answer'=>'No interest data yet','prompt'=>$prompt];
    $rows = $pdo->query(
        "SELECT po.company_name,po.job_role,
                SUM(si.status='INTERESTED') yes,SUM(si.status='NOT_INTERESTED') no_int,
                SUM(si.status='NO_RESPONSE') pending,COUNT(*) total
         FROM student_interest si JOIN placement_opportunity po ON po.id=si.opportunity_id
         GROUP BY si.opportunity_id ORDER BY po.created_at DESC"
    )->fetchAll();
    return ['type'=>'interest','rows'=>$rows,'answer'=>'Interest summary','prompt'=>$prompt];
}

function handle_search(PDO $pdo, string $prompt): array {
    $words = array_filter(preg_split('/\s+/', $prompt), fn($w)=>strlen($w)>3);
    $cos=[]; $sts=[];
    foreach ($words as $w) {
        $l="%$w%";
        $s=$pdo->prepare("SELECT id,company_name,job_role,salary_package,mandatory_status FROM placement_opportunity WHERE company_name LIKE :l LIMIT 3");
        $s->execute([':l'=>$l]); $cos=array_merge($cos,$s->fetchAll());
        $s2=$pdo->prepare("SELECT name,usn,dept,batch,CGPA,backlogs,mobile FROM student WHERE name LIKE :l LIMIT 3");
        $s2->execute([':l'=>$l]); $sts=array_merge($sts,$s2->fetchAll());
    }
    if ($cos||$sts) return ['type'=>'search','companies'=>array_unique($cos,SORT_REGULAR),'students'=>array_unique($sts,SORT_REGULAR),'answer'=>"Found ".count($cos)." companies, ".count($sts)." students",'prompt'=>$prompt];

    return ['type'=>'text','answer'=>"I couldn't find data for: \"$prompt\"\n\nTry:\n• Top 10 highest CGPA students\n• Highest package company\n• Show name, USN, CGPA, mobile of AIML batch 2027\n• Students with CGPA above 8.5\n• How many students have no backlogs?\n• Eligible students for HPE\n• Placement statistics\n• Average CGPA batch 2027",'prompt'=>$prompt];
}

function extract_company(string $lp, PDO $pdo): string {
    $companies = $pdo->query("SELECT DISTINCT company_name FROM placement_opportunity")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($companies as $c) {
        if (str_contains($lp, strtolower($c))) return $c;
    }
    // fallback: word after "for"
    if (preg_match('/for\s+([A-Za-z][A-Za-z0-9 &.\-]{2,40}?)(?:\s*\?|$|\s+company|\s+drive)/i', $lp, $m)) {
        return trim($m[1]);
    }
    return '';
}

// ── Helpers ──────────────────────────────────────────────────────────────────
function pkg_val(string $pkg): float {
    $s = preg_replace('/[₹,\s]/u', '', $pkg);
    $s = mb_strtolower($s);
    if (preg_match('/ncgsalary[:\s]*([\d.]+)/i', $s, $m)) { $v=(float)$m[1]; return $v<1000?$v*100000:$v; }
    if (preg_match('/([\d.]+)\s*lpa/i', $s, $m)) return (float)$m[1]*100000;
    if (preg_match('/ctc[:\s]*([\d.]+)/i', $s, $m)) { $v=(float)$m[1]; return $v<1000?$v*100000:$v; }
    if (preg_match('/([\d.]+)\s*perannum/i', $s, $m)) { $v=(float)$m[1]; return $v<1000?$v*100000:$v; }
    if (preg_match('/([\d]+)\s*(?:\/month|permonth)/i', $s, $m)) return (float)$m[1]*12;
    if (preg_match('/([\d]{5,})/', $s, $m)) return (float)$m[1];
    return 0.0;
}

function fmt_mob(?string $m): string {
    if (!$m) return '';
    $d = preg_replace('/\D/','',$m);
    $n = strlen($d)===12 && str_starts_with($d,'91') ? substr($d,2) : $d;
    return strlen($n)===10 ? $n : $m;
}
