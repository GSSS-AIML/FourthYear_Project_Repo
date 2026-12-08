<?php
/**
 * placed_helpers.php — shared logic for the "Placed Students" dashboard view
 * and its Excel export. Included by ajax.php and export.php.
 *
 * canonical_dept() and dept_variants() are guarded so they do not collide with
 * the identical copies already declared in ajax.php (the AJAX entry point).
 * When this file is loaded from export.php instead, the guarded copies are used.
 */

if (!function_exists('canonical_dept')) {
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
}

if (!function_exists('dept_variants')) {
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
}

/**
 * Return placed students (student.is_placed = 1) filtered by batch and/or dept.
 *
 * Company / CTC fall back to the drive's student_placement / opportunity when the
 * student row itself has none — the per-drive "Mark Placed" action sets
 * placed_company but not placed_ctc, so the drive's package is used as a fallback.
 * GROUP BY keeps one row per student even if placed through multiple drives.
 */
function placed_students_query(PDO $pdo, string $batch, string $dept): array {
    $where  = ['s.is_placed = 1'];
    $params = [];
    if ($batch !== '') { $where[] = 's.batch = :b'; $params[':b'] = $batch; }
    if ($dept !== '') {
        $variants = dept_variants($dept);
        if (count($variants) === 1) {
            $where[] = 's.dept = :d'; $params[':d'] = $variants[0];
        } else {
            $ph = implode(',', array_map(fn($i) => ":d$i", array_keys($variants)));
            $where[] = "s.dept IN ($ph)";
            foreach ($variants as $i => $v) $params[":d$i"] = $v;
        }
    }
    $wc = 'WHERE ' . implode(' AND ', $where);

    $sql = "SELECT s.usn, s.name, s.dept, s.batch,
                   COALESCE(s.placed_company, MAX(po.company_name))     AS company,
                   COALESCE(s.placed_ctc, MAX(sp.ctc), MAX(po.salary_package)) AS ctc
            FROM student s
            LEFT JOIN student_placement sp ON sp.student_id = s.id
            LEFT JOIN placement_opportunity po ON po.id = sp.opportunity_id
            $wc
            GROUP BY s.id, s.usn, s.name, s.dept, s.batch, s.placed_company, s.placed_ctc
            ORDER BY s.batch DESC, s.dept, s.name";

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        // Fallback: some deployments may lack the student_placement.ctc column
        $sql2 = "SELECT s.usn, s.name, s.dept, s.batch,
                        COALESCE(s.placed_company, MAX(po.company_name)) AS company,
                        COALESCE(s.placed_ctc, MAX(po.salary_package))   AS ctc
                 FROM student s
                 LEFT JOIN student_placement sp ON sp.student_id = s.id
                 LEFT JOIN placement_opportunity po ON po.id = sp.opportunity_id
                 $wc
                 GROUP BY s.id, s.usn, s.name, s.dept, s.batch, s.placed_company, s.placed_ctc
                 ORDER BY s.batch DESC, s.dept, s.name";
        $stmt = $pdo->prepare($sql2);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
