<?php
/**
 * export.php — Download Excel files from DB
 * ?type=eligible&id=X | ?type=interest&id=X | ?type=students&batch=X&dept=Y
 * ?type=placed&id=X   — Placed students Excel with photos (proxied from Python API)
 * ?type=placed_all    — All placed students across all drives
 * ?type=custom  POST body: {dept, batch, columns[], db_cols[]}
 */
require_once __DIR__.'/config.php';
require_once __DIR__.'/encrypt.php';
require_once __DIR__.'/decrypt.php';
require_once __DIR__.'/placed_helpers.php';
@ini_set('display_errors',0);

$type = $_GET['type'] ?? $_POST['type'] ?? 'eligible';
$id   = (int)($_GET['id'] ?? 0);

try {
    $pdo = db();

    // ── Placed students Excel (photos, proxied from Python API) ──────────
    if ($type === 'placed' || $type === 'placed_all') {
        if ($type === 'placed_all') {
            $stmt = $pdo->query(
                "SELECT s.name, s.usn, s.email, s.dept, s.batch, s.CGPA, s.mobile,
                        po.company_name, po.job_role, po.salary_package
                 FROM student_placement sp
                 JOIN student s ON s.id = sp.student_id
                 JOIN placement_opportunity po ON po.id = sp.opportunity_id
                 ORDER BY po.company_name, s.name"
            );
            $raw = $stmt->fetchAll();
            $headers = ['Name','USN','Email','Dept','Batch','CGPA','Mobile','Company','Role','Package'];
            $rows = [];
            foreach ($raw as $r) {
                $rows[] = [
                    $r['name'], $r['usn'], $r['email']??'',
                    $r['dept']??'', $r['batch']??'', $r['CGPA']??'',
                    fmt_mobile(decrypt_field($r['mobile']??'')),
                    $r['company_name'], $r['job_role']??'', $r['salary_package']??'',
                ];
            }
            stream_xlsx($headers, $rows, 'Placed', 'Placed_All_Students.xlsx');
        } else {
            $oppRow = $pdo->prepare("SELECT company_name, job_role, salary_package FROM placement_opportunity WHERE id=:id");
            $oppRow->execute([':id'=>$id]);
            $opp = $oppRow->fetch();
            $co  = preg_replace('/[^A-Za-z0-9_\-]/', '_', $opp['company_name'] ?? 'Drive');

            $stmt = $pdo->prepare(
                "SELECT s.name, s.usn, s.email, s.dept, s.batch, s.CGPA, s.mobile
                 FROM student_placement sp
                 JOIN student s ON s.id = sp.student_id
                 WHERE sp.opportunity_id = :id
                 ORDER BY s.name"
            );
            $stmt->execute([':id'=>$id]);
            $raw = $stmt->fetchAll();
            $headers = ['Name','USN','Email','Dept','Batch','CGPA','Mobile'];
            $rows = [];
            foreach ($raw as $r) {
                $rows[] = [
                    $r['name'], $r['usn'], $r['email']??'',
                    $r['dept']??'', $r['batch']??'', $r['CGPA']??'',
                    fmt_mobile(decrypt_field($r['mobile']??'')),
                ];
            }
            stream_xlsx($headers, $rows, 'Placed', "Placed_{$co}_{$id}.xlsx");
        }
        exit;
    }

    // ── Placed students Excel — batch/dept filtered, with embedded photos ──
    if ($type === 'placed_filtered') {
        $batch = trim($_GET['batch'] ?? '');
        $dept  = trim($_GET['dept']  ?? '');
        $rows  = placed_students_query($pdo, $batch, $dept);

        if (empty($rows)) {
            http_response_code(404);
            echo 'No placed students match the selected filters.';
            exit;
        }

        $photosDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'photos';
        $title = 'PLACEMENT REPORT';
        $tagParts = array_filter([$batch ? 'Batch '.$batch : '', $dept ?: '']);
        if ($tagParts) $title .= ' — ' . implode(' · ', $tagParts);

        $safe = 'Placed'
              . ($batch ? '_batch' . preg_replace('/[^A-Za-z0-9]/', '_', $batch) : '')
              . ($dept  ? '_'      . preg_replace('/[^A-Za-z0-9]/', '_', $dept)  : '');
        $fn = $safe . '.xlsx';

        // Photo-embedded Excel requires ZipArchive; otherwise fall back to a
        // basic (photo-less) Excel so the user still gets the data out.
        if (class_exists('ZipArchive')) {
            $bytes = make_placed_xlsx($rows, $photosDir, 'Placed Students', $title);
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="'.$fn.'"');
            header('Content-Length: '.strlen($bytes));
            header('Cache-Control: no-cache');
            echo $bytes;
        } else {
            $headers = ['SL NO','Student Name','USN','Department','Batch','Company Placed','CTC'];
            $out = [];
            foreach ($rows as $i => $r) {
                $out[] = [$i+1, $r['name']??'', $r['usn']??'', $r['dept']??'', $r['batch']??'', $r['company']??'', $r['ctc']??''];
            }
            stream_xlsx($headers, $out, 'Placed', $fn);
        }
        exit;
    }

    // ── Custom column export (from AI assistant) ──────────────────────────
    if ($type === 'custom') {
        $raw   = file_get_contents('php://input');
        $input = json_decode($raw, true) ?: [];

        // Also accept GET params for direct link clicks
        $dept    = trim($input['dept']    ?? $_GET['dept']    ?? '');
        $batch   = trim($input['batch']   ?? $_GET['batch']   ?? '');
        $headers = $input['columns']      ?? [];
        $dbCols  = $input['db_cols']      ?? [];

        // Fallback to simple format if GET request with col list
        if (empty($dbCols) && isset($_GET['cols'])) {
            $ALLOWED = [
                'name'=>'name','usn'=>'usn','email'=>'email','mobile'=>'mobile',
                'dept'=>'dept','batch'=>'batch','cgpa'=>'CGPA','backlogs'=>'backlogs',
                '10th'=>'10thp','12th'=>'12thp','diploma'=>'dipper',
                'gender'=>'Gender','dob'=>'DOB','linkedin'=>'LinkedInlink',
                'father name'=>'FatherName','mother name'=>'MotherName',
                'address'=>'PermanentAddress','city'=>'City','state'=>'State',
                'sgpa1'=>'SGPA1','sgpa2'=>'SGPA2','sgpa3'=>'SGPA3','sgpa4'=>'SGPA4',
                'sgpa5'=>'SGPA5','sgpa6'=>'SGPA6','sgpa7'=>'SGPA7','sgpa8'=>'SGPA8',
                'blood group'=>'BloodGroup','nationality'=>'Nationality',
                'resume'=>'RESUME','degree'=>'Degree','college'=>'College','section'=>'Section',
            ];
            $reqCols = explode(',', $_GET['cols']);
            foreach ($reqCols as $c) {
                $k = strtolower(trim($c));
                if (isset($ALLOWED[$k])) { $headers[] = $c; $dbCols[] = $ALLOWED[$k]; }
            }
        }

        if (empty($dbCols)) {
            $headers = ['Name','USN','Email','Mobile','Dept','Batch','CGPA','Backlogs'];
            $dbCols  = ['name','usn','email','mobile','dept','batch','CGPA','backlogs'];
        }

        // Build safe SELECT (db cols already validated in ajax.php)
        $sel = implode(', ', array_map(fn($c)=>"`$c`", $dbCols));
        $w=[]; $p=[];
        if ($dept)  { $w[]='dept LIKE :d';  $p[':d']="%$dept%"; }
        if ($batch) { $w[]='batch = :b';    $p[':b']=$batch; }
        $wc = $w ? 'WHERE '.implode(' AND ',$w) : '';
        $stmt = $pdo->prepare("SELECT $sel FROM student $wc ORDER BY CGPA DESC LIMIT 500");
        $stmt->execute($p);
        $rawRows = $stmt->fetchAll(PDO::FETCH_NUM);

        // Format mobile if mobile column is included
        $mobileIdx = array_search('mobile', $dbCols);
        $rows = [];
        foreach ($rawRows as $r) {
            // Combine into associative to decrypt, then back to numeric
            $assoc = array_combine($dbCols, array_values($r));
            // Decrypt ALL sensitive fields that appear in this export
            foreach (SENSITIVE_FIELDS as $sf) {
                if (isset($assoc[$sf])) {
                    $assoc[$sf] = decrypt_field($assoc[$sf]);
                }
            }
            $row = array_values($assoc);
            $rows[] = $row;
        }

        $safe  = preg_replace('/[^A-Za-z0-9_-]/', '_', ($dept?:($batch?:"Students")));
        $fn    = "Students_{$safe}".($batch?"_batch{$batch}":'').".xlsx";
        stream_xlsx($headers, $rows, 'Students', $fn);
        exit;
    }

    // ── Students export — ALL columns ────────────────────────────────────
    if ($type === 'students') {
        $batch = $_GET['batch'] ?? '';
        $dept  = $_GET['dept']  ?? '';
        $w=[]; $p=[];
        if($batch){$w[]='batch=:b';$p[':b']=$batch;}
        if($dept) {$w[]='dept LIKE :d';$p[':d']="%$dept%";}
        $wc=$w?'WHERE '.implode(' AND ',$w):'';
        $stmt=$pdo->prepare(
            "SELECT usn, name, FirstName, LastName, DOB, Gender, BloodGroup,
                    mobile, email, Adhaar, DL, Passport, Nationality, Religion, Caste, Domicile, MotherTongue,
                    FatherName, FatherOccupation, FatherMobile, FatherEmailId, FatherIncome,
                    MotherName, MotherOccupation, MotherMobile, MotherEmailId, MotherIncome,
                    Degree, dept, batch, Section, College, ModeofAdmission, AdmissionCategory,
                    AcademicYear, JoiningAcademicYear,
                    10thp, 12thp, dipper, CGPA,
                    SGPA1, SGPA2, SGPA3, SGPA4, SGPA5, SGPA6, SGPA7, SGPA8,
                    backlogs, BacklogHistory, PermanentAddress, City, State, Country,
                    LinkedInlink, RESUME
             FROM student $wc ORDER BY CGPA DESC"
        );
        $stmt->execute($p);
        $raw=$stmt->fetchAll();

        $headers = [
            'USN','Name','First Name','Last Name','DOB','Gender','Blood Group',
            'Mobile','Email','Adhaar','DL','Passport','Nationality','Religion','Caste','Domicile','Mother Tongue',
            'Father Name','Father Occupation','Father Mobile','Father Email','Father Income',
            'Mother Name','Mother Occupation','Mother Mobile','Mother Email','Mother Income',
            'Degree','Department','Batch','Section','College','Mode of Admission','Admission Category',
            'Academic Year','Joining Year',
            '10th %','12th %','Diploma %','CGPA',
            'SGPA1','SGPA2','SGPA3','SGPA4','SGPA5','SGPA6','SGPA7','SGPA8',
            'Backlogs','Backlog History','Address','City','State','Country',
            'LinkedIn','Resume'
        ];

        $rows=[];
        foreach($raw as $r){
            // Decrypt sensitive fields before export
            $r = dec_student_row($r);
            // Format mobiles
            if (!empty($r['mobile']))       $r['mobile']       = fmt_mobile($r['mobile']);
            if (!empty($r['FatherMobile'])) $r['FatherMobile'] = fmt_mobile($r['FatherMobile']);
            if (!empty($r['MotherMobile'])) $r['MotherMobile'] = fmt_mobile($r['MotherMobile']);
            $rows[] = array_values($r);
        }
        $fn='Students'.($batch?"_batch{$batch}":'').($dept?'_'.preg_replace('/[^A-Za-z0-9]/','_',$dept):'').'.xlsx';
        stream_xlsx($headers,$rows,'Students',$fn);
        exit;
    }

    if ($id <= 0) { http_response_code(400); echo 'Missing id'; exit; }

    // ── Opportunity details ──────────────────────────────────────────────
    $oppStmt=$pdo->prepare("SELECT company_name,job_role FROM placement_opportunity WHERE id=:id");
    $oppStmt->execute([':id'=>$id]);
    $opp=$oppStmt->fetch();
    $co=preg_replace('/[^A-Za-z0-9_-]/','_',$opp['company_name']??'Company');

    // ── Ineligible students export ───────────────────────────────────────
    if ($type === 'ineligible') {
        $oppRow = $pdo->prepare("SELECT required_batch FROM placement_opportunity WHERE id=:id");
        $oppRow->execute([':id'=>$id]);
        $reqBatch = $oppRow->fetchColumn();

        if ($reqBatch) {
            $stmt=$pdo->prepare(
                "SELECT s.name,s.usn,s.email,s.dept,s.batch,s.CGPA,s.mobile
                 FROM eligibility_result er JOIN student s ON s.id=er.student_id
                 WHERE er.opportunity_id=:id AND er.eligible=0
                   AND CAST(s.batch AS CHAR)=:batch
                 ORDER BY s.CGPA DESC"
            );
            $stmt->execute([':id'=>$id, ':batch'=>(string)$reqBatch]);
        } else {
            $stmt=$pdo->prepare(
                "SELECT s.name,s.usn,s.email,s.dept,s.batch,s.CGPA,s.mobile
                 FROM eligibility_result er JOIN student s ON s.id=er.student_id
                 WHERE er.opportunity_id=:id AND er.eligible=0 ORDER BY s.CGPA DESC"
            );
            $stmt->execute([':id'=>$id]);
        }
        $raw=$stmt->fetchAll();

        $headers=['Name','USN','Email','Department','Batch','CGPA','Mobile'];
        $rows=[];
        foreach($raw as $r){
            $rows[]=[
                $r['name'], $r['usn'], $r['email']??'',
                $r['dept']??'', $r['batch']??'',
                $r['CGPA']??'',
                fmt_mobile(decrypt_field($r['mobile'] ?? '')),
            ];
        }
        stream_xlsx($headers,$rows,'Ineligible',"Ineligible_{$co}_{$id}.xlsx");

    // ── Eligible students export ─────────────────────────────────────────
    } elseif ($type === 'eligible') {
        $stmt=$pdo->prepare(
            "SELECT s.name,s.usn,s.email,s.dept,s.batch,s.CGPA,s.mobile
             FROM eligibility_result er JOIN student s ON s.id=er.student_id
             WHERE er.opportunity_id=:id AND er.eligible=1 ORDER BY s.CGPA DESC"
        );
        $stmt->execute([':id'=>$id]);
        $raw=$stmt->fetchAll();

        $headers=['Name','USN','Email','Department','Batch','CGPA','Mobile'];
        $rows=[];
        foreach($raw as $r){
            $rows[]=[
                $r['name'], $r['usn'], $r['email']??'',
                $r['dept']??'', $r['batch']??'',
                $r['CGPA']??'',
                fmt_mobile(decrypt_field($r['mobile'] ?? '')),
            ];
        }
        stream_xlsx($headers,$rows,'Eligible',"Eligible_{$co}_{$id}.xlsx");

    // ── Interest export ──────────────────────────────────────────────────
    } else {
        $stmt=$pdo->prepare(
            "SELECT s.name,s.usn,s.email,s.dept,s.batch,s.CGPA,s.backlogs,s.mobile,
                    si.status,DATE_FORMAT(si.responded_at,'%d-%m-%Y %H:%i') AS responded
             FROM student_interest si JOIN student s ON s.id=si.student_id
             WHERE si.opportunity_id=:id AND si.status='INTERESTED' ORDER BY s.name"
        );
        $stmt->execute([':id'=>$id]);
        $raw=$stmt->fetchAll();

        $headers=['Name','USN','Email','Department','Batch','CGPA','Backlogs','Mobile(+91)','Status','Responded At'];
        $rows=[];
        foreach($raw as $r){
            $rows[]=[
                $r['name'], $r['usn'], $r['email']??'',
                $r['dept']??'', $r['batch']??'',
                $r['CGPA']??'', $r['backlogs']??0,
                fmt_mobile(decrypt_field($r['mobile'] ?? '')),
                'Interested', $r['responded']??'',
            ];
        }
        stream_xlsx($headers,$rows,'Interested',"Interested_{$co}_{$id}.xlsx");
    }

} catch (Throwable $e) {
    http_response_code(500);
    echo 'Export failed: '.htmlspecialchars($e->getMessage());
}

// ─────────────────────────────────────────────────────────────────────────────
// Format mobile → +91 XXXXX XXXXX
// ─────────────────────────────────────────────────────────────────────────────
function fmt_mobile(?string $m): string {
    if (!$m) return '';
    $d = preg_replace('/\D/', '', $m);
    // Strip leading country code 91 if 12 digits
    if (strlen($d) === 12 && str_starts_with($d, '91')) $d = substr($d, 2);
    if (strlen($d) !== 10) return $d;
    // Prefix with +91 so Excel treats it as text, not a number
    return '+91' . $d;
}

// ─────────────────────────────────────────────────────────────────────────────
// Shorten the verbose eligibility reason string
// Input:  "CGPA 8.73 >= 8.00; Backlogs 0 <= 0; Batch matches 2027; 10th 96.70 >= 80; 12th unknown is below 80"
// Output (eligible):   "CGPA ✓  |  No Backlog ✓  |  Batch ✓"
// Output (ineligible): "CGPA ✓ | 12th % missing | Dept ✗"
// ─────────────────────────────────────────────────────────────────────────────
function short_reason(?string $reason, string $mode='eligible'): string {
    if (!$reason) return $mode==='eligible' ? 'All criteria met' : '—';
    $parts = preg_split('/;\s*/', $reason);
    $short = [];
    foreach ($parts as $p) {
        $p = trim($p);
        if (!$p) continue;
        if ($mode === 'eligible') {
            if (preg_match('/CGPA .* >= .*/i', $p))         $short[] = 'CGPA Pass';
            elseif (preg_match('/Backlogs .* <= .*/i', $p)) $short[] = 'Backlog Pass';
            elseif (preg_match('/Batch matches/i', $p))     $short[] = 'Batch Pass';
            elseif (preg_match('/Department matches/i', $p))$short[] = 'Dept Pass';
            elseif (preg_match('/10th.*>=|>=.*10th/i', $p)) $short[] = '10th Pass';
            elseif (preg_match('/12th.*>=|>=.*12th/i', $p)) $short[] = '12th Pass';
        } else {
            if (preg_match('/CGPA .* < .*/i', $p) || preg_match('/CGPA.*below/i', $p))         $short[] = 'CGPA Fail';
            elseif (preg_match('/CGPA .* >= .*/i', $p))                                         $short[] = 'CGPA Pass';
            elseif (preg_match('/Backlogs .* > .*/i', $p) || preg_match('/Backlogs.*exceed/i', $p)) $short[] = 'Backlog Fail';
            elseif (preg_match('/Backlogs .* <= .*/i', $p))                                     $short[] = 'Backlog Pass';
            elseif (preg_match('/Department.*not eligible|Dept.*not/i', $p))                    $short[] = 'Dept Fail';
            elseif (preg_match('/Department matches/i', $p))                                    $short[] = 'Dept Pass';
            elseif (preg_match('/Batch.*not|not.*batch/i', $p))                                 $short[] = 'Batch Fail';
            elseif (preg_match('/Batch matches/i', $p))                                         $short[] = 'Batch Pass';
            elseif (preg_match('/10th.*below|10th.*<|< .*10th/i', $p))                          $short[] = '10th Fail';
            elseif (preg_match('/10th.*>=/i', $p))                                              $short[] = '10th Pass';
            elseif (preg_match('/12th.*below|12th.*unknown/i', $p))                             $short[] = '12th N/A';
            elseif (preg_match('/12th.*>=/i', $p))                                              $short[] = '12th Pass';
            elseif (preg_match('/Diploma.*below|Diploma.*unknown/i', $p))                       $short[] = 'Diploma N/A';
        }
    }
    if (empty($short)) return $mode==='eligible' ? 'Criteria met' : trim($reason);
    return implode(' | ', array_unique($short));
}

// ─────────────────────────────────────────────────────────────────────────────
// Stream XLSX to browser
// ─────────────────────────────────────────────────────────────────────────────
function stream_xlsx(array $headers, array $rows, string $sheet, string $fn): void {
    if (class_exists('ZipArchive')) {
        $bytes = make_xlsx($headers,$rows,$sheet);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header("Content-Disposition: attachment; filename=\"$fn\"");
        header('Content-Length: '.strlen($bytes));
        header('Cache-Control: no-cache');
        echo $bytes;
    } else {
        // CSV fallback
        $csv="\xEF\xBB\xBF";
        $csv.=implode(',',array_map(fn($h)=>'"'.str_replace('"','""',$h).'"',$headers))."\n";
        foreach($rows as $r){
            $csv.=implode(',',array_map(fn($v)=>$v===null?'':'"'.str_replace('"','""',(string)$v).'"',$r))."\n";
        }
        $fn2=str_replace('.xlsx','.csv',$fn);
        header('Content-Type: text/csv; charset=utf-8');
        header("Content-Disposition: attachment; filename=\"$fn2\"");
        echo $csv;
    }
}

function make_xlsx(array $headers, array $rows, string $sheet): string {
    $sheet=mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/u','_',$sheet),0,31);
    $ss=[]; $si=[];
    $add=function(string $s) use (&$ss,&$si):int{if(!isset($si[$s])){$si[$s]=count($ss);$ss[]=$s;}return $si[$s];};
    $xml=''; $rn=1;
    $xml.="<row r=\"$rn\">";
    foreach($headers as $ci=>$h){$col=xl_col($ci);$i=$add((string)$h);$xml.="<c r=\"{$col}{$rn}\" t=\"s\"><v>$i</v></c>";}
    $xml.='</row>'; $rn++;
    foreach($rows as $row){
        $xml.="<row r=\"$rn\">";
        foreach($row as $ci=>$v){
            $col=xl_col($ci);
            if($v===null){$xml.="<c r=\"{$col}{$rn}\"/>";}
            elseif(is_numeric($v)&&!str_starts_with((string)$v,'0')&&!str_starts_with((string)$v,'+')){$xml.="<c r=\"{$col}{$rn}\"><v>".htmlspecialchars((string)$v,ENT_XML1)."</v></c>";}
            else{$i=$add((string)$v);$xml.="<c r=\"{$col}{$rn}\" t=\"s\"><v>$i</v></c>";}
        }
        $xml.='</row>'; $rn++;
    }
    $ssX='<?xml version="1.0" encoding="UTF-8"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="'.count($ss).'" uniqueCount="'.count($ss).'">';
    foreach($ss as $s) $ssX.='<si><t xml:space="preserve">'.htmlspecialchars($s,ENT_XML1).'</t></si>';
    $ssX.='</sst>';
    $shX='<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$xml.'</sheetData></worksheet>';
    $wbX='<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="'.htmlspecialchars($sheet,ENT_XML1).'" sheetId="1" r:id="rId1"/></sheets></workbook>';
    $wbR='<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/></Relationships>';
    $pkR='<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>';
    $ct='<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/></Types>';
    $tmp=tempnam(sys_get_temp_dir(),'xlsx_');
    $z=new ZipArchive; $z->open($tmp,ZipArchive::CREATE|ZipArchive::OVERWRITE);
    $z->addFromString('[Content_Types].xml',$ct);
    $z->addFromString('_rels/.rels',$pkR);
    $z->addFromString('xl/workbook.xml',$wbX);
    $z->addFromString('xl/_rels/workbook.xml.rels',$wbR);
    $z->addFromString('xl/worksheets/sheet1.xml',$shX);
    $z->addFromString('xl/sharedStrings.xml',$ssX);
    $z->close();
    $b=file_get_contents($tmp); unlink($tmp); return $b;
}
function xl_col(int $i):string{$l='';$i++;while($i>0){$i--;$l=chr(65+$i%26).$l;$i=intdiv($i,26);}return $l;}

// ─────────────────────────────────────────────────────────────────────────────
// Build the "Placed Students" Excel with embedded photos.
//   Columns: SL NO | STUDENT NAME | USN | DEPARTMENT | BATCH | COMPANY PLACED | CTC | PHOTO
//   Row 1 = maroon title (merged A1:H1), Row 2 = maroon header, Row 3+ = data
//   Photos are loaded from <photosDir>/<USN>.{jpg,jpeg,png} and anchored in the
//   PHOTO column. Pure-PHP ZipArchive build (no external Excel library needed).
// ─────────────────────────────────────────────────────────────────────────────
function make_placed_xlsx(array $rows, string $photosDir, string $sheetName, string $title): string {
    $sheetName = mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/u', '_', $sheetName), 0, 31);
    $photosDir = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $photosDir), DIRECTORY_SEPARATOR);

    // ── Shared strings ─────────────────────────────────────────────────────
    $ss = []; $sidx = [];
    $addStr = function(string $s) use (&$ss, &$sidx): int {
        if (!isset($sidx[$s])) { $sidx[$s] = count($ss); $ss[] = $s; }
        return $sidx[$s];
    };

    // ── Layout constants ───────────────────────────────────────────────────
    // Columns: A=SL NO  B=STUDENT NAME  C=USN  D=DEPT  E=BATCH  F=COMPANY  G=CTC  H=PHOTO
    // Photo column index (0-based): 7 → column H
    $photoColIdx = 7;
    $headers     = ['SL NO', 'STUDENT NAME', 'USN', 'DEPARTMENT', 'BATCH', 'COMPANY PLACED', 'CTC', 'PHOTO'];
    $numCols     = 8;
    $dataRowHt   = 72;   // row height in points (≈96 px)
    // Image size in EMU (1 px = 9525 EMU). 68 px ≈ 647700 EMU.
    $imgEmu      = 647700;

    $rowXml = '';

    // Row 1 — title merged A1:H1
    $rowXml .= '<row r="1">';
    for ($c = 0; $c < $numCols; $c++) {
        $col = xl_col($c);
        if ($c === 0) {
            $rowXml .= '<c r="'.$col.'1" s="2" t="s"><v>'.$addStr($title).'</v></c>';
        } else {
            $rowXml .= '<c r="'.$col.'1" s="2"/>';
        }
    }
    $rowXml .= '</row>';

    // Row 2 — headers
    $rowXml .= '<row r="2">';
    foreach ($headers as $ci => $h) {
        $rowXml .= '<c r="'.xl_col($ci).'2" s="1" t="s"><v>'.$addStr($h).'</v></c>';
    }
    $rowXml .= '</row>';

    // Data rows + photo collection
    // images[]: row=0-based Excel row of the data cell, col=photoColIdx
    $images = [];
    foreach ($rows as $idx => $r) {
        $excelRow = $idx + 3;         // 1-based (row1=title, row2=header, row3+=data)
        $zeroRow  = $excelRow - 1;    // 0-based for drawing anchor
        $alt      = (($idx % 2) === 1);
        $sc = $alt ? 6 : 4;  // center style (alt or normal)
        $sl = $alt ? 5 : 3;  // left   style (alt or normal)

        $rowXml .= '<row r="'.$excelRow.'" ht="'.$dataRowHt.'" customHeight="1">';
        $rowXml .= '<c r="A'.$excelRow.'" s="'.$sc.'"><v>'.($idx + 1).'</v></c>';
        $rowXml .= '<c r="B'.$excelRow.'" s="'.$sl.'"   t="s"><v>'.$addStr((string)($r['name']    ?? '')).'</v></c>';
        $rowXml .= '<c r="C'.$excelRow.'" s="'.$sc.'" t="s"><v>'.$addStr((string)($r['usn']     ?? '')).'</v></c>';
        $rowXml .= '<c r="D'.$excelRow.'" s="'.$sc.'" t="s"><v>'.$addStr((string)($r['dept']    ?? '')).'</v></c>';
        $rowXml .= '<c r="E'.$excelRow.'" s="'.$sc.'" t="s"><v>'.$addStr((string)($r['batch']   ?? '')).'</v></c>';
        $rowXml .= '<c r="F'.$excelRow.'" s="'.$sl.'"   t="s"><v>'.$addStr((string)($r['company'] ?? '')).'</v></c>';
        $rowXml .= '<c r="G'.$excelRow.'" s="'.$sc.'" t="s"><v>'.$addStr((string)($r['ctc']     ?? '')).'</v></c>';
        $rowXml .= '<c r="H'.$excelRow.'" s="'.$sc.'"/>';   // photo cell — image floats here
        $rowXml .= '</row>';

        // Find photo file
        $usn = preg_replace('/[^A-Za-z0-9]/', '', (string)($r['usn'] ?? ''));
        if ($usn !== '') {
            foreach (['jpg', 'jpeg', 'png', 'JPG', 'JPEG', 'PNG'] as $ext) {
                $fp = $photosDir . DIRECTORY_SEPARATOR . $usn . '.' . $ext;
                if (is_file($fp)) {
                    $images[] = [
                        'usn'  => $usn,
                        'ext'  => strtolower($ext),
                        'path' => $fp,
                        'row'  => $zeroRow,       // 0-based row of data cell
                        'col'  => $photoColIdx,   // 0-based col = 7 (H)
                    ];
                    break;
                }
            }
        }
    }

    // ── Drawing XML (twoCellAnchor — most compatible with Excel & LibreOffice) ──
    $hasImages  = !empty($images);
    $drawingXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing"'
        . ' xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"'
        . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';
    $drawingRels = '<?xml version="1.0" encoding="UTF-8"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
    $media = [];

    foreach ($images as $k => $img) {
        $imgId     = $k + 1;
        $relId     = 'rId' . $imgId;
        $mediaName = 'image' . $imgId . '.' . $img['ext'];
        $media[$mediaName] = $img['path'];

        $drawingRels .= '<Relationship Id="'.$relId.'"'
            . ' Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image"'
            . ' Target="../media/' . $mediaName . '"/>';

        // twoCellAnchor with editAs="oneCell" pins the top-left corner to cell H<row>
        // and the bottom-right one row + one col later.  Small inset (76200 EMU = 8 px).
        $inset   = 76200;
        $fromCol = $img['col'];        // 7  (H, 0-based)
        $fromRow = $img['row'];        // 0-based row of the data cell
        $toCol   = $fromCol + 1;       // 8  (I)
        $toRow   = $fromRow + 1;       // next row (0-based)

        $drawingXml .=
            '<xdr:twoCellAnchor editAs="oneCell">'
          .   '<xdr:from>'
          .     '<xdr:col>' . $fromCol . '</xdr:col>'
          .     '<xdr:colOff>' . $inset . '</xdr:colOff>'
          .     '<xdr:row>' . $fromRow . '</xdr:row>'
          .     '<xdr:rowOff>' . $inset . '</xdr:rowOff>'
          .   '</xdr:from>'
          .   '<xdr:to>'
          .     '<xdr:col>' . $toCol . '</xdr:col>'
          .     '<xdr:colOff>0</xdr:colOff>'
          .     '<xdr:row>' . $toRow . '</xdr:row>'
          .     '<xdr:rowOff>-' . $inset . '</xdr:rowOff>'
          .   '</xdr:to>'
          .   '<xdr:pic>'
          .     '<xdr:nvPicPr>'
          .       '<xdr:cNvPr id="' . $imgId . '" name="' . htmlspecialchars($img['usn'], ENT_XML1) . '"/>'
          .       '<xdr:cNvPicPr><a:picLocks noChangeAspect="1"/></xdr:cNvPicPr>'
          .     '</xdr:nvPicPr>'
          .     '<xdr:blipFill>'
          .       '<a:blip r:embed="' . $relId . '">'
          .         '<a:extLst>'
          .           '<a:ext uri="{28A0092B-C50C-407E-A947-70E740481C1C}">'
          .             '<a14:useLocalDpi xmlns:a14="http://schemas.microsoft.com/office/drawing/2010/main" val="0"/>'
          .           '</a:ext>'
          .         '</a:extLst>'
          .       '</a:blip>'
          .       '<a:stretch><a:fillRect/></a:stretch>'
          .     '</xdr:blipFill>'
          .     '<xdr:spPr>'
          .       '<a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $imgEmu . '" cy="' . $imgEmu . '"/></a:xfrm>'
          .       '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom>'
          .     '</xdr:spPr>'
          .   '</xdr:pic>'
          .   '<xdr:clientData/>'
          . '</xdr:twoCellAnchor>';
    }

    $drawingXml  .= '</xdr:wsDr>';
    $drawingRels .= '</Relationships>';

    // ── Shared strings XML ─────────────────────────────────────────────────
    $ssXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
        . ' count="' . count($ss) . '" uniqueCount="' . count($ss) . '">';
    foreach ($ss as $s) {
        $ssXml .= '<si><t xml:space="preserve">' . htmlspecialchars($s, ENT_XML1) . '</t></si>';
    }
    $ssXml .= '</sst>';

    // ── Column widths ──────────────────────────────────────────────────────
    $colsXml = '<cols>'
        . '<col min="1" max="1" width="8"  customWidth="1"/>'  // A SL NO
        . '<col min="2" max="2" width="26" customWidth="1"/>'  // B STUDENT NAME
        . '<col min="3" max="3" width="16" customWidth="1"/>'  // C USN
        . '<col min="4" max="4" width="16" customWidth="1"/>'  // D DEPARTMENT
        . '<col min="5" max="5" width="10" customWidth="1"/>'  // E BATCH
        . '<col min="6" max="6" width="28" customWidth="1"/>'  // F COMPANY PLACED
        . '<col min="7" max="7" width="14" customWidth="1"/>'  // G CTC
        . '<col min="8" max="8" width="12" customWidth="1"/>'  // H PHOTO
        . '</cols>';

    $mergeXml   = '<mergeCells count="1"><mergeCell ref="A1:H1"/></mergeCells>';
    $drawingRef = $hasImages ? '<drawing r:id="rId2"/>' : '';

    $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
        . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . $colsXml
        . '<sheetData>' . $rowXml . '</sheetData>'
        . $mergeXml
        . $drawingRef
        . '</worksheet>';

    // ── Worksheet rels ─────────────────────────────────────────────────────
    $sheetRels = '<?xml version="1.0" encoding="UTF-8"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1"'
        . ' Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings"'
        . ' Target="sharedStrings.xml"/>';
    if ($hasImages) {
        $sheetRels .= '<Relationship Id="rId2"'
            . ' Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/drawing"'
            . ' Target="../drawings/drawing1.xml"/>';
    }
    $sheetRels .= '</Relationships>';

    // ── Workbook rels ──────────────────────────────────────────────────────
    $wbXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
        . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets><sheet name="' . htmlspecialchars($sheetName, ENT_XML1) . '" sheetId="1" r:id="rId1"/></sheets>'
        . '</workbook>';
    $wbRels = '<?xml version="1.0" encoding="UTF-8"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>'
        . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
        . '</Relationships>';

    // ── Content types ──────────────────────────────────────────────────────
    $ct = '<?xml version="1.0" encoding="UTF-8"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels"  ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml"   ContentType="application/xml"/>'
        . '<Default Extension="jpg"   ContentType="image/jpeg"/>'
        . '<Default Extension="jpeg"  ContentType="image/jpeg"/>'
        . '<Default Extension="png"   ContentType="image/png"/>'
        . '<Override PartName="/xl/workbook.xml"            ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet1.xml"   ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '<Override PartName="/xl/sharedStrings.xml"       ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>'
        . '<Override PartName="/xl/styles.xml"              ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
    if ($hasImages) {
        $ct .= '<Override PartName="/xl/drawings/drawing1.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/>';
    }
    $ct .= '</Types>';

    // ── Package rels ───────────────────────────────────────────────────────
    $pkRels = '<?xml version="1.0" encoding="UTF-8"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>';

    // ── Assemble zip ───────────────────────────────────────────────────────
    $tmp = tempnam(sys_get_temp_dir(), 'placed_');
    $z   = new ZipArchive();
    $z->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $z->addFromString('[Content_Types].xml',                  $ct);
    $z->addFromString('_rels/.rels',                          $pkRels);
    $z->addFromString('xl/workbook.xml',                      $wbXml);
    $z->addFromString('xl/_rels/workbook.xml.rels',           $wbRels);
    $z->addFromString('xl/worksheets/sheet1.xml',             $sheetXml);
    $z->addFromString('xl/worksheets/_rels/sheet1.xml.rels',  $sheetRels);
    $z->addFromString('xl/sharedStrings.xml',                 $ssXml);
    $z->addFromString('xl/styles.xml',                        make_placed_styles_xml());
    if ($hasImages) {
        $z->addFromString('xl/drawings/drawing1.xml',                  $drawingXml);
        $z->addFromString('xl/drawings/_rels/drawing1.xml.rels',       $drawingRels);
        foreach ($media as $name => $fp) {
            $z->addFile($fp, 'xl/media/' . $name);
        }
    }
    $z->close();
    $bytes = file_get_contents($tmp);
    @unlink($tmp);
    return $bytes;
}

// styles.xml for the placed-students Excel:
//   fonts: 0 default · 1 white-bold (header) · 2 white-bold-14 (title)
//   fills: 0 none · 1 gray125 · 2 maroon(722F37) · 3 alt-row(F2F2F2)
//   borders: 0 none · 1 white-thin (header) · 2 gray-thin (data)
//   xfs: 0 default · 1 header · 2 title · 3 data-left · 4 data-center · 5 data-left-alt · 6 data-center-alt
function make_placed_styles_xml(): string {
    return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <fonts count="3">
    <font><sz val="11"/><color rgb="FF000000"/><name val="Calibri"/></font>
    <font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>
    <font><b/><sz val="14"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>
  </fonts>
  <fills count="4">
    <fill><patternFill patternType="none"/></fill>
    <fill><patternFill patternType="gray125"/></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FF722F37"/><bgColor indexed="64"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFF2F2F2"/><bgColor indexed="64"/></patternFill></fill>
  </fills>
  <borders count="3">
    <border><left/><right/><top/><bottom/><diagonal/></border>
    <border><left style="thin"><color rgb="FFFFFFFF"/></left><right style="thin"><color rgb="FFFFFFFF"/></right><top style="thin"><color rgb="FFFFFFFF"/></top><bottom style="thin"><color rgb="FFFFFFFF"/></bottom><diagonal/></border>
    <border><left style="thin"><color rgb="FFBFBFBF"/></left><right style="thin"><color rgb="FFBFBFBF"/></right><top style="thin"><color rgb="FFBFBFBF"/></top><bottom style="thin"><color rgb="FFBFBFBF"/></bottom><diagonal/></border>
  </borders>
  <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
  <cellXfs count="7">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
    <xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>
    <xf numFmtId="0" fontId="2" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>
    <xf numFmtId="0" fontId="0" fillId="0" borderId="2" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>
    <xf numFmtId="0" fontId="0" fillId="0" borderId="2" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>
    <xf numFmtId="0" fontId="0" fillId="3" borderId="2" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>
    <xf numFmtId="0" fontId="0" fillId="3" borderId="2" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>
  </cellXfs>
  <cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>
  <dxfs count="0"/>
  <tableStyles count="0" defaultTableStyle="TableStyleMedium2" defaultPivotStyle="PivotStyleLight16"/>
</styleSheet>
XML;
}
