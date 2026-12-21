<?php
// 1. INITIALIZATION & SESSION
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'db_conn.php';
require_once __DIR__ . '/includes/pajsk_calculator.php'; // the same marking rules as the saved result
require_once __DIR__ . '/includes/pajsk_summary.php';    // which two domains count (pajskRankDomains)
require_once __DIR__ . '/includes/pajsk_viz.php';        // KPM grade bands, colours and tahap names
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$currentPage = basename($_SERVER['PHP_SELF']);
$pageTitle   = 'STUDENT PERFORMANCE';

$sessionUsername = $_SESSION['username'] ?? '';
$sessionStaffId  = $_SESSION['staff_id'] ?? '';

if ($sessionUsername === '' && $sessionStaffId === '') {
    header("Location: login.php");
    exit();
}
if (isset($_SESSION['role']) && $_SESSION['role'] !== 'teacher') {
    header("Location: login.php");
    exit();
}

// 2. FETCH TEACHER & SCHOOL DETAILS
$stmt = $conn->prepare("
    SELECT
        t.staff_id, t.teacher_name, t.teacher_gender, t.position,
        t.institution, t.username, t.school_code, sch.school_name
    FROM TEACHER t
    JOIN SCHOOL sch ON t.school_code = sch.school_code
    WHERE t.username = ? OR t.staff_id = ?
    LIMIT 1
");
$stmt->bind_param("ss", $sessionUsername, $sessionStaffId);
$stmt->execute();
$teacher = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$teacher) {
    die("Teacher record not found.");
}

$staffId         = $teacher['staff_id'];
$teacherName     = $teacher['teacher_name'];
$teacherPosition = $teacher['position'];
$schoolCode      = $teacher['school_code'];

// 3. HELPERS
function showNum($value, int $decimals = 1): string
{
    return ($value === null || $value === '') ? '-' : number_format((float)$value, $decimals);
}

function showTen($value): string
{
    return ($value === null || $value === '') ? '-' : number_format((float)$value / 10.0, 2);
}

function gradeClass(?string $grade): string
{
    $grade = strtoupper(trim((string)$grade));
    if ($grade === 'A') return 'grade-a';
    if ($grade === 'B') return 'grade-b';
    if ($grade === 'C') return 'grade-c';
    if ($grade === 'D' || $grade === 'E' || $grade === 'F') return 'grade-d';
    return '';
}

/**
 * Status of a student = the KPM level (tahap) of the saved grade:
 * A Excellent, B Commendable, C Good, D Less satisfactory, E Not satisfactory, TL Not assessed.
 * (This replaces the old "Excellent / Good / Needs Attention" split at GPA 8 and 5, which is not a KPM band.)
 */
function statusFromResult(bool $hasResult, $gpa, $grade): array
{
    if (!$hasResult) {
        return ['key' => 'none', 'text' => 'No result', 'class' => ''];
    }
    $raw  = trim((string)$grade);
    $g    = ($raw === '') ? kpmGradeFromScore((float)$gpa) : kpmNormaliseGrade($raw);
    $info = kpmGradeInfo($g);
    return [
        'key'   => strtolower($g),
        'text'  => $info['en'],
        'class' => in_array($g, ['A', 'B', 'C'], true) ? 'status-good' : 'status-attention',
    ];
}

/**
 * Render one donut for a domain's six score components.
 * Slice size = the marks the student earned in that component.
 * The hole shows the earned total out of 110.
 */
function renderComponentDonut(array $slices, float $earnedTotal, float $maxTotal, float $size = 180.0, float $holeRatio = 0.58): string
{
    $total = 0.0;
    foreach ($slices as $s) {
        $total += max(0.0, (float)$s['value']);
    }

    $cx    = $size / 2.0;
    $cy    = $size / 2.0;
    $r     = $size / 2.0;
    $inner = $r * $holeRatio;

    $svg  = '<svg class="pie-svg" viewBox="0 0 ' . $size . ' ' . $size . '" role="img" aria-label="Score component share">';

    if ($total <= 0.0) {
        $svg .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . $r . '" fill="#EEF2F6"/>';
        $svg .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . $inner . '" fill="#FFFFFF"/>';
        $svg .= '<text x="' . $cx . '" y="' . ($cy + 4) . '" text-anchor="middle" font-size="' . round($size * 0.14, 1) . '" font-weight="800" fill="#94A3B8">0</text>';
        return $svg . '</svg>';
    }

    $positive = array_values(array_filter($slices, fn($s) => (float)$s['value'] > 0.0));

    if (count($positive) === 1) {
        // A 360° arc has no start/end point, so draw a filled disc instead.
        $only = $positive[0];
        $svg .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . $r . '" fill="' . $only['color'] . '">'
              . '<title>' . htmlspecialchars($only['label'] . ': ' . $only['tip'], ENT_QUOTES, 'UTF-8') . '</title></circle>';
    } else {
        $angle = -M_PI / 2.0;                          // start at 12 o'clock
        foreach ($slices as $s) {
            $v = max(0.0, (float)$s['value']);
            if ($v <= 0.0) {
                continue;
            }

            $sweep = ($v / $total) * 2.0 * M_PI;
            if ($sweep >= 2.0 * M_PI) {
                $sweep = 2.0 * M_PI - 1e-6;
            }

            $a2 = $angle + $sweep;
            $x1 = $cx + $r * cos($angle);
            $y1 = $cy + $r * sin($angle);
            $x2 = $cx + $r * cos($a2);
            $y2 = $cy + $r * sin($a2);
            $large = $sweep > M_PI ? 1 : 0;

            $svg .= sprintf(
                '<path d="M %.2f %.2f L %.2f %.2f A %.2f %.2f 0 %d 1 %.2f %.2f Z" fill="%s"><title>%s</title></path>',
                $cx, $cy, $x1, $y1, $r, $r, $large, $x2, $y2,
                $s['color'],
                htmlspecialchars($s['label'] . ': ' . $s['tip'], ENT_QUOTES, 'UTF-8')
            );
            $angle = $a2;
        }
    }

    // Punch the hole, then centre readout
    $svg .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . $inner . '" fill="#FFFFFF"/>';
    $svg .= '<text x="' . $cx . '" y="' . ($cy + $size * 0.02) . '" text-anchor="middle"'
          . ' font-size="' . round($size * 0.14, 1) . '" font-weight="800" fill="#173B57">'
          . number_format($earnedTotal, 2) . '</text>';
    $svg .= '<text x="' . $cx . '" y="' . ($cy + $size * 0.115) . '" text-anchor="middle"'
          . ' font-size="' . round($size * 0.06, 1) . '" font-weight="700" fill="#66788A">'
          . 'of ' . number_format($maxTotal, 0) . '</text>';

    return $svg . '</svg>';
}

// 4. FILTER INPUT
$view = (($_GET['view'] ?? 'class') === 'student') ? 'student' : 'class';
$year = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');

// The Individual view is scoped to one student. Keep year selectable, but
// ignore class-wide form, class and domain filters in this view.
$classId = ($view === 'class') ? trim($_GET['class'] ?? '') : '';
$form    = ($view === 'class') ? trim($_GET['form'] ?? '') : '';
$domain  = ($view === 'class') ? trim($_GET['domain'] ?? '') : '';
$selectedMatrix = trim($_GET['student'] ?? '');

// Performance level filter (KPM grade). It can be preset from a link, e.g. ?status=attention or ?status=D
$statusOptions = ['all' => 'All status', 'attention' => 'Needs attention (score below ' . (int)KPM_AT_RISK_BELOW . ': D, E)'];
foreach (kpmGradeBands() as $gKey => $gBand) {
    $statusOptions[strtolower($gKey)] = 'Grade ' . $gKey . ' - ' . $gBand['en'] . ' (' . $gBand['range'] . ')';
}
$statusOptions['tl']   = 'TL - Not assessed';
$statusOptions['none'] = 'No result yet';
$statusFilterValue = strtolower(trim($_GET['status'] ?? 'all'));
if (!isset($statusOptions[$statusFilterValue])) {
    $statusFilterValue = 'all';
}

$domainOptions = [
    'Club'          => 'Club / Society',
    'Uniform Body'  => 'Uniformed Body',
    'Sport'         => 'Sports / Games',
    'Extra'         => 'Extra-Curricular'
];
if ($domain !== '' && !isset($domainOptions[$domain])) {
    $domain = '';
}

// Year options
$years = [];
$stmt = $conn->prepare("
    SELECT DISTINCT ca.academic_year
    FROM CLASS_ASSIGNED ca
    JOIN CLASS c ON ca.class_id = c.class_id
    WHERE c.school_code = ?
    ORDER BY ca.academic_year DESC
");
$stmt->bind_param("s", $schoolCode);
$stmt->execute();
$resYears = $stmt->get_result();
while ($r = $resYears->fetch_assoc()) {
    $years[] = (int)$r['academic_year'];
}
$stmt->close();
if (!in_array((int)date('Y'), $years, true)) {
    $years[] = (int)date('Y');
}
if (!in_array($year, $years, true)) {
    $years[] = $year;
}
rsort($years);

// Form level options
$forms = [];
$stmt = $conn->prepare("SELECT DISTINCT form_level FROM CLASS WHERE school_code = ? ORDER BY form_level ASC");
$stmt->bind_param("s", $schoolCode);
$stmt->execute();
$resForms = $stmt->get_result();
while ($r = $resForms->fetch_assoc()) {
    $forms[] = $r['form_level'];
}
$stmt->close();
if ($form !== '' && !in_array($form, $forms, true)) {
    $form = '';
}

// Class options
$classes = [];
$classSql = "
    SELECT c.class_id, c.class_name, c.form_level,
           (SELECT COUNT(*) FROM CLASS_ASSIGNED ca
             WHERE ca.class_id = c.class_id AND ca.staff_id = ? AND ca.academic_year = ?) AS mine
    FROM CLASS c
    WHERE c.school_code = ?
";
$classTypes  = "sis";
$classParams = [$staffId, $year, $schoolCode];
if ($form !== '') {
    $classSql .= " AND c.form_level = ?";
    $classTypes .= "s";
    $classParams[] = $form;
}
$classSql .= " ORDER BY c.form_level ASC, c.class_name ASC";
$stmt = $conn->prepare($classSql);
$stmt->bind_param($classTypes, ...$classParams);
$stmt->execute();
$classes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$validClassIds = array_column($classes, 'class_id');
if ($classId !== '' && !in_array($classId, $validClassIds, true)) {
    $classId = '';
}

// Resolve selected class name safely for the official report header
$selectedClassName = '';
if ($classId !== '') {
    foreach ($classes as $c) {
        if ($c['class_id'] === $classId) {
            $selectedClassName = $c['class_name'] . ' (' . $c['form_level'] . ')';
            break;
        }
    }
}

// 5. FETCH STUDENTS OF THE SCHOOL
$sql = "
    SELECT
        s.matrix_number, s.student_name, s.student_ic,
        c.class_id, c.class_name, c.form_level,
        r.result_id, r.club_score, r.uniform_score, r.sport_score, r.extra_score,
        r.total_score, r.gpa, r.cgpa, r.grade
    FROM STUDENT s
    LEFT JOIN STUDENT_CLASS sc ON sc.matrix_number = s.matrix_number
    LEFT JOIN CLASS_ASSIGNED ca ON ca.assign_id = sc.assign_id AND ca.academic_year = ?
    LEFT JOIN CLASS c ON c.class_id = ca.class_id
    LEFT JOIN RESULT r ON r.matrix_number = s.matrix_number AND r.academic_year = ?
    WHERE s.school_code = ?
      AND (
            ca.assign_id IS NOT NULL
            OR r.result_id IS NOT NULL
            OR ? = 'student'
          )
";
$types  = "iiss";
$params = [$year, $year, $schoolCode, $view];

if ($classId !== '') {
    $sql .= " AND c.class_id = ?";
    $types .= "s";
    $params[] = $classId;
}
if ($form !== '') {
    $sql .= " AND c.form_level = ?";
    $types .= "s";
    $params[] = $form;
}
if ($domain === 'Club' || $domain === 'Uniform Body' || $domain === 'Sport') {
    $sql .= " AND EXISTS (SELECT 1 FROM COCURRICULUM co
                          WHERE co.matrix_number = s.matrix_number
                            AND co.academic_year = ? AND co.category = ?)";
    $types .= "is";
    $params[] = $year;
    $params[] = $domain;
} elseif ($domain === 'Extra') {
    $sql .= " AND EXISTS (SELECT 1 FROM EXTRACURRICULUM ex
                          WHERE ex.matrix_number = s.matrix_number AND ex.academic_year = ?)";
    $types .= "i";
    $params[] = $year;
}
$sql .= " ORDER BY (c.class_id IS NULL), c.form_level ASC, c.class_name ASC, s.student_name ASC";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$resStudents = $stmt->get_result();

$students = [];
while ($row = $resStudents->fetch_assoc()) {
    $key = (string)$row['matrix_number'];
    if (!isset($students[$key]) || ($students[$key]['class_id'] === null && $row['class_id'] !== null)) {
        $students[$key] = $row;
    }
}
$stmt->close();

// Individual Student tab: the teacher types a name or matrix number instead of picking from a long list.
//   exact matrix number or a single match -> that student opens
//   several matches                         -> a short list to click
//   no match                                -> a message
$studentQuery   = '';
$studentMatches = [];
if ($view === 'student' && $selectedMatrix !== '') {
    $studentQuery = $selectedMatrix;
    if (!isset($students[$selectedMatrix])) {
        $needle = mb_strtolower($selectedMatrix);
        $exact  = null;
        foreach ($students as $m => $st) {
            $m = (string)$m;
            if (mb_strtolower($m) === $needle) { $exact = $m; break; }
            if (mb_strpos(mb_strtolower($st['student_name']), $needle) !== false || mb_strpos(mb_strtolower($m), $needle) !== false) {
                $studentMatches[] = $m;
            }
        }
        if ($exact !== null)                  { $selectedMatrix = $exact; $studentMatches = []; }
        elseif (count($studentMatches) === 1) { $selectedMatrix = $studentMatches[0]; $studentMatches = []; }
        else                                  { $selectedMatrix = ''; }
    }
    if ($selectedMatrix !== '') { $studentQuery = $selectedMatrix; }
}

// 6. SUMMARY
$totalStudents  = count($students);
$withResult     = 0;
$sumGpa         = 0.0;
$needsAttention = 0;
$highestGPA     = null;
$highestGrade   = 'N/A';
$gradeRank      = ['A' => 5, 'B' => 4, 'C' => 3, 'D' => 2, 'E' => 1];
$bestRank       = -1;

foreach ($students as $st) {
    if ($st['result_id'] === null) {
        continue;
    }
    $withResult++;
    $gpa10 = (float)$st['gpa'] / 10.0;
    $sumGpa += $gpa10;

    if (kpmNeedsAttention((float)$st['gpa'])) {
        $needsAttention++;
    }
    if ($highestGPA === null || $gpa10 > $highestGPA) {
        $highestGPA = $gpa10;
    }
    $g = kpmNormaliseGrade((string)$st['grade']);
    $rank = $gradeRank[$g] ?? 0;
    if ($rank > $bestRank) {
        $bestRank = $rank;
        $highestGrade = $g;
    }
}
$avgGPA = $withResult > 0 ? number_format($sumGpa / $withResult, 2) : '-';

// 6b. RANKING — show one form's ranking at a time.
// With All Forms selected, students from different form levels may appear in
// the roster, so rank is hidden rather than showing several separate rankings.
$kpmBands       = kpmGradeBands();
$gradeOrderList = array_keys($kpmBands);                              // A, B, C, D, E
$gradeColorMap  = array_map(fn($b) => $b['color'], $kpmBands);
$gradeSortIndex = ['A' => 0, 'B' => 1, 'C' => 2, 'D' => 3, 'E' => 4];
$formRanking    = [];

// A selected class identifies its form, even if the Form filter is All Forms.
$rankingTargetForm = $form;
if ($rankingTargetForm === '' && $classId !== '') {
    foreach ($classes as $classOption) {
        if ((string)$classOption['class_id'] === (string)$classId) {
            $rankingTargetForm = (string)$classOption['form_level'];
            break;
        }
    }
}

if ($view === 'class' && $rankingTargetForm !== '') {
    $stmt = $conn->prepare("
        SELECT s.matrix_number, s.student_name,
               c.class_name, c.form_level,
               r.gpa, r.cgpa, r.grade
        FROM STUDENT s
        JOIN RESULT r ON r.matrix_number = s.matrix_number AND r.academic_year = ?
        LEFT JOIN STUDENT_CLASS sc ON sc.matrix_number = s.matrix_number
        LEFT JOIN CLASS_ASSIGNED ca ON ca.assign_id = sc.assign_id AND ca.academic_year = ?
        LEFT JOIN CLASS c ON c.class_id = ca.class_id
        WHERE s.school_code = ?
    ");
    $stmt->bind_param("iis", $year, $year, $schoolCode);
    $stmt->execute();
    $rankRes = $stmt->get_result();

    $byMatrix = [];
    while ($row = $rankRes->fetch_assoc()) {
        $mKey = (string)$row['matrix_number'];
        if (!isset($byMatrix[$mKey]) || ($byMatrix[$mKey]['form_level'] === null && $row['form_level'] !== null)) {
            $byMatrix[$mKey] = $row;
        }
    }
    $stmt->close();

    foreach ($byMatrix as $mKey => $row) {
        // Form of the student in this year: the class record, else the enrolment year in the matrix number
        $formName = $row['form_level'];
        if ($formName === null || $formName === '') {
            $formName = null;
            if (preg_match('/(\d{4})/', $mKey, $em)) {
                $n = $year - (int)$em[1] + 1;
                if ($n >= 1 && $n <= 5) { $formName = 'Form ' . $n; }
            }
        }
        if ($formName === null || $formName !== $rankingTargetForm) { continue; }

        $g = strtoupper(trim((string)$row['grade']));
        if ($g === 'F') { $g = 'E'; }
        $row['grade_norm'] = $g;
        $row['matrix']     = $mKey;
        $formRanking[$formName][] = $row;
    }
    uksort($formRanking, 'strnatcmp');

    foreach ($formRanking as $formName => $list) {
        // highest score first, same score = same rank, then name A-Z
        usort($list, function ($a, $b) {
            $c = ((float)$b['gpa']) <=> ((float)$a['gpa']);
            return $c !== 0 ? $c : strcasecmp($a['student_name'], $b['student_name']);
        });
        $rank = 0; $prev = null;
        foreach ($list as $i => $row) {
            if ($prev === null || (float)$row['gpa'] !== $prev) {
                $rank = $i + 1;
                $prev = (float)$row['gpa'];
            }
            $list[$i]['rank'] = $rank;
        }
        $formRanking[$formName] = $list;
    }
}

// Reuse the selected-form ranking in the roster. With All Forms and no
// class selected, the map stays empty and the Rank column displays a dash.
$rankingByMatrix = [];
foreach ($formRanking as $formName => $list) {
    foreach ($list as $rankedStudent) {
        $rankingByMatrix[(string)$rankedStudent['matrix']] = [
            'rank' => (int)$rankedStudent['rank'],
            'form' => $formName
        ];
    }
}

// 6c. CLASS INSIGHTS (charts of the students displayed above; the same filters apply)
$insightClasses = [];                                   // class => grade counts, total, sum of scores
$insightHist    = array_fill(0, 10, 0);                 // score bands 0-10 ... 90-100
$insightLevels  = ['School' => 0, 'District/Zone' => 0, 'Division' => 0, 'State' => 0, 'National' => 0, 'International' => 0];

if ($view === 'class' && $withResult > 0) {
    foreach ($students as $mKey => $st) {
        if ($st['result_id'] === null) { continue; }
        $g = strtoupper(trim((string)$st['grade']));
        if ($g === 'F') { $g = 'E'; }
        $score = (float)$st['gpa'];                     // yearly score out of 100

        $cn = ($st['class_name'] !== null && $st['class_name'] !== '') ? $st['class_name'] : 'No class';
        if (!isset($insightClasses[$cn])) {
            $insightClasses[$cn] = ['counts' => array_fill_keys($gradeOrderList, 0), 'other' => 0, 'total' => 0, 'sum' => 0.0];
        }
        if (isset($insightClasses[$cn]['counts'][$g])) { $insightClasses[$cn]['counts'][$g]++; } else { $insightClasses[$cn]['other']++; }
        $insightClasses[$cn]['total']++;
        $insightClasses[$cn]['sum'] += $score;

        $insightHist[(int)min(9, floor($score / 10))]++;
    }
    uksort($insightClasses, 'strnatcmp');

    // Approved participations of the displayed students by level
    $stmt = $conn->prepare("
        SELECT co.matrix_number, p.participation_level, COUNT(*) AS cnt
        FROM PARTICIPATION p
        JOIN COCURRICULUM co ON co.cocurriculum_id = p.cocurriculum_id
        JOIN STUDENT s ON s.matrix_number = co.matrix_number
        WHERE s.school_code = ? AND co.academic_year = ? AND p.verification_status = 'Approved'
        GROUP BY co.matrix_number, p.participation_level
    ");
    $stmt->bind_param("si", $schoolCode, $year);
    $stmt->execute();
    $lvRes = $stmt->get_result();
    while ($lr = $lvRes->fetch_assoc()) {
        if (isset($students[(string)$lr['matrix_number']]) && isset($insightLevels[$lr['participation_level']])) {
            $insightLevels[$lr['participation_level']] += (int)$lr['cnt'];
        }
    }
    $stmt->close();
}
$levelMax = max(1, max($insightLevels));
$histMax  = max(1, max($insightHist));

// 7. INDIVIDUAL STUDENT DETAIL
$detail = null;
$detailDomains = [];
$detailExtraTotal = 0;
$detailExtraApproved = 0;
$detailComponents = [];   // [domain] => the six raw marks (maximum 110)
$detailTopTwoAverage = null;
$detailRank = null;

if ($view === 'student' && $selectedMatrix !== '' && isset($students[$selectedMatrix])) {
    $detail = $students[$selectedMatrix];

    // Recalculate with the calculator so the breakdown always matches the six
    // components (the saved RESULT row may be older than the current marks).
    if ($detail['result_id'] !== null) {
        $live = calculateStudentPAJSK($conn, $selectedMatrix, $year);
        foreach (['club_score', 'uniform_score', 'sport_score', 'extra_score', 'total_score', 'gpa', 'cgpa', 'grade'] as $f) {
            $detail[$f] = $live[$f];
        }
        $detailTopTwoAverage = $live['top_two_average'];
    }
    // which two domains count in the total (the same function the student dashboard and KokoBot use)
    $detailRank = pajskRankDomains([
        'Club'         => (float)$detail['club_score'],
        'Uniform Body' => (float)$detail['uniform_score'],
        'Sport'        => (float)$detail['sport_score'],
    ]);

    // Same record the calculator uses: newest Approved record, otherwise the newest one.
    $stmt = $conn->prepare("
        SELECT cocurriculum_id, category, activity_name, position_title, verification_status
        FROM COCURRICULUM
        WHERE matrix_number = ? AND academic_year = ?
        ORDER BY (verification_status = 'Approved') DESC, cocurriculum_id DESC
    ");
    $stmt->bind_param("si", $selectedMatrix, $year);
    $stmt->execute();
    $resD = $stmt->get_result();
    while ($r = $resD->fetch_assoc()) {
        if (!isset($detailDomains[$r['category']])) {
            $detailDomains[$r['category']] = $r;
        }
    }
    $stmt->close();

    // The six marks of each domain (same calculator as the saved result)
    foreach (['Club', 'Uniform Body', 'Sport'] as $catKey) {
        if (isset($detailDomains[$catKey])) {
            $detailComponents[$catKey] = calculateCocurricularComponent($conn, (int)$detailDomains[$catKey]['cocurriculum_id']);
        }
    }

    $stmt = $conn->prepare("
        SELECT COUNT(*) AS total,
               COALESCE(SUM(CASE WHEN verification_status = 'Approved' THEN 1 ELSE 0 END), 0) AS approved
        FROM EXTRACURRICULUM
        WHERE matrix_number = ? AND academic_year = ?
    ");
    $stmt->bind_param("si", $selectedMatrix, $year);
    $stmt->execute();
    $ex = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $detailExtraTotal    = (int)($ex['total'] ?? 0);
    $detailExtraApproved = (int)($ex['approved'] ?? 0);
}

function pageUrl(array $override = []): string
{
    global $year, $classId, $form, $domain, $view, $selectedMatrix, $statusFilterValue;
    $q = [
        'year'   => $year,
        'class'  => $classId,
        'form'   => $form,
        'domain' => $domain,
        'view'   => $view,
        'status' => ($view === 'class' && $statusFilterValue !== 'all') ? $statusFilterValue : ''
    ];
    if ($view === 'student' && $selectedMatrix !== '') {
        $q['student'] = $selectedMatrix;
    }
    $q = array_merge($q, $override);
    foreach ($q as $k => $v) {
        if ($v === '' || $v === null) {
            unset($q[$k]);
        }
    }
    return 'teacher-performance.php?' . http_build_query($q);
}

function domainStatusText(?array $rec): array
{
    if (!$rec) return ['Not submitted', '#94A3B8'];
    if ($rec['verification_status'] === 'Approved') return ['Approved', '#15803D'];
    if ($rec['verification_status'] === 'Rejected') return ['Rejected', '#B91C1C'];
    return ['Pending', '#A16207'];
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KokoTrack - Teacher Student Performance</title>
    <link rel="stylesheet" href="css/teacher-performance.css">
    <link rel="stylesheet" href="css/layout.css">
    <link rel="stylesheet" href="css/ui.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <style>
        /* View switch tabs (same look as the Verification tabs) */
        .view-tabs { display: flex; gap: 4px; margin-bottom: 18px; border-bottom: 1px solid var(--line); }
        .view-tab { display: inline-flex; align-items: center; gap: 6px; padding: 10px 14px; margin-bottom: -1px;
                    border-bottom: 2px solid transparent; color: var(--muted); font-size: 12px; font-weight: 700; text-decoration: none; }
        .view-tab:hover { color: #2A9D8F; }
        .view-tab.active { color: #173B57; border-bottom-color: #173B57; }

        .note-line { font-size: 12px; color: var(--muted); margin: 12px 0 0; }
        .filter-row.individual-filter-row { grid-template-columns: minmax(180px, 0.7fr) minmax(260px, 1fr); max-width: 720px; }
        @media (max-width: 650px) {
            .filter-row.individual-filter-row { grid-template-columns: 1fr; max-width: none; }
        }
        .note-line.pad { padding: 0 20px 16px; }
        .no-value { color: #94A3B8; }
        .empty-cell { text-align: center; padding: 20px; }
        .detail-box { padding: 22px; }
        .section-gap { margin-top: 20px; }
        .modal-summary-grid.four { grid-template-columns: repeat(4, 1fr); }
        .detail-actions { display: flex; justify-content: flex-end; margin-top: 16px; }
        .empty-note { padding: 16px; background: var(--soft); border: 1px solid var(--line); border-radius: 8px;
                      font-size: 13px; color: var(--muted); margin-top: 14px; }

        /* Buttons: same size and colour as the rest of the teacher pages */
        .print-btn,
        .detail-actions a { height: 38px; padding: 0 18px; border: none; border-radius: 6px; background: #173B57; color: #FFFFFF;
                            font-size: 12px; font-weight: 700; letter-spacing: 0.4px; cursor: pointer; text-decoration: none;
                            display: inline-flex; align-items: center; justify-content: center; gap: 6px; }
        .print-btn:hover,
        .detail-actions a:hover { background: #2A9D8F; }

        /* Search and sorting controls for the combined student roster */
        #studentRosterCard .table-header { gap: 18px; }
        #studentRosterCard .table-tools { display: flex; align-items: center; justify-content: flex-end; gap: 8px; flex: 0 0 auto; }
        #studentRosterCard .roster-order { width: 205px; min-width: 0; height: 38px; padding: 0 30px 0 11px; border: 1px solid #CBD5DE; border-radius: 6px; background: #FFFFFF; color: #173B57; font-family: inherit; font-size: 12px; font-weight: 600; cursor: pointer; }
        #studentRosterCard .roster-order:focus { outline: none; border-color: #2861C9; box-shadow: 0 0 0 3px rgba(41, 98, 201, 0.10); }
        #studentRosterCard .table-tools input { width: 220px; }
        #studentRosterCard .rank-no { color: #66788A; font-weight: 800; }
        @media (max-width: 900px) {
            #studentRosterCard .table-header { align-items: flex-start; flex-direction: column; }
            #studentRosterCard .table-tools { width: 100%; }
            #studentRosterCard .roster-order, #studentRosterCard .table-tools input { flex: 1 1 0; width: 100%; }
        }
        @media (max-width: 520px) {
            #studentRosterCard .table-tools { align-items: stretch; flex-direction: column; }
            #studentRosterCard .roster-order, #studentRosterCard .table-tools input { width: 100%; }
        }
        .dist-chart { width: 100%; max-width: 360px; height: auto; display: block; }
        .student-search { display: flex; gap: 8px; }
        .student-search input { flex: 1; min-width: 220px; padding: 9px 12px; border: 1px solid #CBD5DE; border-radius: 6px; font-size: 13px; }
        .student-search .search-go { padding: 9px 16px; border: none; border-radius: 6px; background: #173B57; color: #fff; font-size: 12px; font-weight: 800; cursor: pointer; }
        .student-search .search-go:hover { background: #2A9D8F; }
        .match-list { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 8px; margin-top: 12px; text-align: left; }
        .match-list a { display: block; padding: 10px 12px; border: 1px solid #E3E9ED; border-radius: 7px; text-decoration: none; color: #173B57; background: #fff; }
        .match-list a:hover { border-color: #173B57; background: #F8FAFC; }
        .match-list small { display: block; color: #66788A; font-weight: 600; }
        .count-tag { display: inline-block; margin-left: 8px; padding: 1px 8px; border-radius: 10px; font-size: 10px; font-weight: 800; vertical-align: middle; }
        .count-tag.on   { background: #DCFCE7; color: #15803D; }
        .count-tag.off  { background: #F1F5F9; color: #64748B; }
        .count-tag.tied { background: #FEF9C3; color: #A16207; }
        .tahap-line { display: block; margin-top: 2px; font-size: 11px; font-weight: 700; color: #66788A; }
        .filter-actions { display: flex; align-items: center; gap: 14px; margin-top: 12px; flex-wrap: wrap; }
        .filter-actions a { font-size: 12px; font-weight: 700; color: #173B57; text-decoration: none; }
        .filter-actions a:hover { color: #2A9D8F; text-decoration: underline; }
        .filter-actions .note-line { margin: 0; }
        .filter-actions .active-filter { padding: 3px 10px; border-radius: 12px; background: #EAF2FF; color: #173B57; font-size: 11px; font-weight: 800; }
        @media print { .filter-actions { display: none !important; } }
        .rank-details > summary { cursor: pointer; font-size: 12px; font-weight: 700; color: #173B57; padding: 8px 0; }
        .rank-no { font-weight: 800; color: #173B57; }
        .rank-order { height: 34px; padding: 0 10px; border: 1px solid #CBD5E1; border-radius: 6px; font-size: 12px; background: #fff; }

        /* Score components pie charts */
        .pie-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(290px, 1fr)); gap: 16px; margin-top: 10px; }
        .pie-card { border: 1px solid var(--line); border-radius: 10px; padding: 16px; background: #fff; }
        .pie-card h5 { margin: 0 0 2px; font-size: 13px; color: #173B57; }
        .pie-card .pie-sub { margin: 0 0 8px; font-size: 11px; color: var(--muted); }
        .pie-svg { width: 100%; max-width: 190px; height: auto; display: block; margin: 0 auto; }
        .pie-legend { list-style: none; margin: 10px 0 0; padding: 0; }
        .pie-legend li { display: flex; align-items: center; gap: 8px; font-size: 11px; padding: 3px 0; color: #334155; }
        .pie-legend .dot { width: 10px; height: 10px; border-radius: 3px; flex: 0 0 10px; }
        .pie-legend .lbl { flex: 1; }
        .pie-legend .val { font-weight: 800; color: #0F172A; white-space: nowrap; }

        /* Score components: earned vs maximum bars */
        .comp-bars { margin: 8px 0 6px; }
        .comp-bar { display: grid; grid-template-columns: 96px minmax(0,1fr) 78px; gap: 8px; align-items: center; margin-bottom: 7px; font-size: 12px; color: #173B57; }
        .comp-bar .lbl { font-weight: 700; }
        .comp-bar .track { display: block; height: 10px; border-radius: 5px; background: #EEF2F6; overflow: hidden; }
        .comp-bar .track > span { display: block; height: 100%; }
        .comp-bar .val { text-align: right; font-weight: 800; white-space: nowrap; }
        .comp-bar .val small { color: #94A3B8; font-weight: 700; }
        .comp-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(290px, 1fr)); gap: 16px; margin-top: 10px; }
        .comp-card { border: 1px solid var(--line); border-radius: 10px; padding: 16px; background: #fff; }
        .comp-card h5 { margin: 0 0 2px; font-size: 13px; color: #173B57; }
        .comp-sub { margin: 0 0 12px; font-size: 11px; color: var(--muted); }
        .comp-row { margin-bottom: 10px; }
        .comp-head { display: flex; justify-content: space-between; gap: 8px; font-size: 11px; color: #334155; margin-bottom: 4px; }
        .comp-head strong { color: #0F172A; white-space: nowrap; }
        .comp-track { height: 10px; border-radius: 5px; background: #EEF2F6; overflow: hidden; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .comp-track > div { height: 100%; border-radius: 5px; }
        .comp-foot { margin: 12px 0 0; padding-top: 10px; border-top: 1px solid var(--line); font-size: 12px; color: #475569; }

        /* Official Print Stylesheet */
        .print-only { display: none; }
        .report-signature { display: none; }

        .official-report-header { color: #111827; }
        .report-letterhead { display: flex; align-items: center; gap: 16px; padding: 0 0 12px; border-bottom: 3px double #1f2937; }
        .report-emblem { width: 62px; height: 62px; border: 2px solid #1f2937; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 16pt; flex: 0 0 62px; }
        .report-school-details { flex: 1; text-align: center; }
        .report-school-details p, .report-school-details h2 { margin: 2px 0; }
        .report-country { font-size: 9pt; letter-spacing: 1px; font-weight: 700; }
        .report-school-details h2 { font-size: 16pt; text-transform: uppercase; }
        .report-school-details p { font-size: 9pt; }
        .report-school-code { font-weight: 700; }
        .report-title-band { text-align: center; padding: 13px 0 10px; }
        .report-title-band h1 { font-size: 15pt; margin: 0 0 4px; letter-spacing: .5px; }
        .report-title-band p { font-size: 10pt; font-weight: 700; margin: 0; }
        .report-meta { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 0; border: 1px solid #374151; margin: 4px 0 18px; }
        .report-meta > div { padding: 7px 9px; border-right: 1px solid #9ca3af; border-bottom: 1px solid #9ca3af; }
        .report-meta span { display: block; font-size: 8pt; text-transform: uppercase; color: #4b5563; margin-bottom: 3px; }
        .report-meta strong { display: block; font-size: 9pt; font-weight: 700; }

        @media print {
            @page { size: A4 landscape; margin: 12mm 10mm 15mm; }
            html, body { background: #fff !important; color: #111 !important; font-family: Arial, Helvetica, sans-serif; font-size: 9pt; }
            body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .dashboard-layout { display: block !important; }
            #sidebar, .topbar, .view-tabs, .filter-card, .table-tools, .print-btn, .footer, .view-btn, .no-print { display: none !important; }
            .main-content, .performance-content { display: block !important; width: 100% !important; max-width: none !important; margin: 0 !important; padding: 0 !important; }
            .page-heading { display: none !important; }
            .print-only { display: block !important; }
            .students-card, .detail-box, .table-wrapper { border: none !important; box-shadow: none !important; background: #fff !important; padding: 0 !important; margin: 0 !important; overflow: visible !important; }
            .summary-grid { display: grid !important; grid-template-columns: repeat(4, 1fr) !important; gap: 8px !important; margin: 0 0 14px !important; }
            .summary-card { border: 1px solid #6b7280 !important; box-shadow: none !important; padding: 8px 10px !important; break-inside: avoid; }
            .summary-label { font-size: 8pt !important; color: #374151 !important; }
            .summary-value { font-size: 13pt !important; color: #111 !important; }
            .summary-description { font-size: 7.5pt !important; color: #4b5563 !important; }
            .table-header { margin: 0 0 8px !important; padding: 0 !important; }
            .table-header h3 { font-size: 11pt !important; margin: 0 0 4px !important; }
            table { width: 100% !important; border-collapse: collapse !important; table-layout: auto !important; }
            thead { display: table-header-group; }
            tfoot { display: table-footer-group; }
            tr { break-inside: avoid; page-break-inside: avoid; }
            th, td { border: 1px solid #4b5563 !important; padding: 5px 6px !important; font-size: 8pt !important; color: #111 !important; vertical-align: middle !important; }
            th { background: #e5e7eb !important; font-weight: 700 !important; text-transform: uppercase; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .student-name { display: block !important; }
            .student-avatar { display: none !important; }
            .grade, .status { background: transparent !important; color: #111 !important; border: none !important; padding: 0 !important; font-weight: 700 !important; }
            .note-line { font-size: 8pt !important; color: #374151 !important; padding: 8px 0 !important; }
            .report-signature { display: block !important; margin-top: 24px !important; break-inside: avoid; page-break-inside: avoid; }
            .report-signature > div { width: 250px !important; margin-top: 24px !important; }
            .report-signature p { font-size: 9pt !important; }
            a { color: #111 !important; text-decoration: none !important; }
        }
        /* ---- Data visualisation cards (self-contained: they do not depend on other CSS files) ---- */
        .viz-card { background: #FFFFFF; border: 1px solid #E3E9ED; border-radius: 8px; padding: 20px; box-shadow: 0 2px 8px rgba(23, 59, 87, 0.05); min-width: 0; box-sizing: border-box; }
        .viz-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; margin-bottom: 14px; }
        .viz-head h2, .viz-head h3 { margin: 0; font-size: 15px; font-weight: 800; color: #173B57; line-height: 1.3; }
        .viz-head p { margin: 3px 0 0; font-size: 12px; color: #66788A; line-height: 1.45; }
        .viz-link { flex: 0 0 auto; padding: 6px 12px; border: 1px solid #CBD5DE; border-radius: 6px; font-size: 12px; font-weight: 700; color: #173B57; text-decoration: none; white-space: nowrap; background: #FFFFFF; transition: background 0.15s ease, border-color 0.15s ease; }
        .viz-link:hover { background: #F1F5F9; border-color: #173B57; }
        .viz-empty { margin: 0; padding: 14px 0; font-size: 13px; color: #66788A; }
        .viz-note { margin: 10px 0 0; font-size: 12px; color: #66788A; font-weight: 600; line-height: 1.5; }
        .viz-legend { display: flex; flex-wrap: wrap; gap: 6px 14px; margin-top: 12px; font-size: 11px; font-weight: 700; color: #475569; }
        .viz-legend i { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: 5px; vertical-align: -1px; }

        /* Class insights */
        .insight-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; margin-bottom: 20px; }
        .insight-card h3 { margin: 0 0 2px; font-size: 15px; font-weight: 800; color: #173B57; }
        .insight-card .insight-sub { margin: 0 0 12px; font-size: 12px; color: #66788A; }
        .insight-wide { grid-column: 1 / -1; }
        .insight-svg { width: 100%; height: auto; display: block; }
        .cls-row { display: grid; grid-template-columns: 150px minmax(0, 1fr) 170px; gap: 10px; align-items: center; margin-bottom: 8px; font-size: 12px; color: #173B57; }
        .cls-row .cls-name { font-weight: 700; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .cls-row .cls-avg { text-align: right; color: #66788A; font-weight: 600; }
        .cls-bar { display: flex; height: 18px; border-radius: 5px; overflow: hidden; background: #EEF2F6; }
        .cls-bar div { height: 100%; }
        .insight-legend { display: flex; flex-wrap: wrap; gap: 6px 14px; margin-top: 10px; font-size: 11px; font-weight: 700; color: #475569; }
        .insight-legend i { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: 5px; }
        .insight-note { margin-top: 8px; font-size: 12px; color: #64748B; font-weight: 600; }
        @media (max-width: 900px) { .insight-grid { grid-template-columns: 1fr; } .cls-row { grid-template-columns: 110px 1fr 70px; } }
    </style>
</head>

<body>

    <div class="dashboard-layout">

        <!-- SIDEBAR -->
        <?php include "includes/teacher-sidebar.php"; ?>

        <!-- MAIN CONTENT -->
        <main class="main-content" id="mainContent">

            <!-- TOP BAR -->
            <?php include "includes/teacher-topbar.php"; ?>

            <div class="performance-content form-content">

                <div class="page-heading">
                    <div>
                        <h1>Student Performance</h1>
                        <p><?= htmlspecialchars($teacher['school_name']) ?> &middot; Academic Year <?= (int)$year ?></p>
                    </div>
                    <div>
                        <button type="button" class="print-btn" onclick="window.print()">
                            <i class="fa-solid fa-print"></i> EXPORT / PRINT REPORT
                        </button>
                    </div>
                </div>

                <!-- OFFICIAL SCHOOL REPORT HEADER (Visible only when printing) -->
                <section class="print-only official-report-header">
                    <div class="report-letterhead">
                        <div class="report-emblem" aria-hidden="true">SMK</div>
                        <div class="report-school-details">
                            <p class="report-country">KEMENTERIAN PENDIDIKAN MALAYSIA</p>
                            <h2><?= htmlspecialchars($teacher['school_name']) ?></h2>
                            <p>PAJSK • Pentaksiran Aktiviti Jasmani, Sukan dan Kokurikulum</p>
                            <p class="report-school-code">Kod Sekolah: <?= htmlspecialchars($schoolCode) ?></p>
                        </div>
                    </div>
                    <div class="report-title-band">
                        <h1>LAPORAN PRESTASI PAJSK MURID</h1>
                        <p>TAHUN AKADEMIK <?= (int)$year ?></p>
                    </div>
                    <div class="report-meta">
                        <div><span>Jenis Laporan</span><strong><?= $view === 'student' ? 'Laporan Individu Murid' : 'Laporan Prestasi Kelas / Senarai Murid' ?></strong></div>
                        <div><span>Tahun Akademik</span><strong><?= (int)$year ?></strong></div>
                        <div><span>Tarikh Cetakan</span><strong><?= date('d/m/Y') ?></strong></div>
                        <?php if ($view === 'student' && $detail): ?>
                            <div><span>Nama Murid</span><strong><?= htmlspecialchars($detail['student_name']) ?></strong></div>
                            <div><span>No. Matrik</span><strong><?= htmlspecialchars($selectedMatrix) ?></strong></div>
                        <?php endif; ?>
                        <?php if ($form !== ''): ?><div><span>Tingkatan</span><strong><?= htmlspecialchars($form) ?></strong></div><?php endif; ?>
                        <?php if ($classId !== ''): ?><div><span>Kelas</span><strong><?= htmlspecialchars($selectedClassName) ?></strong></div><?php endif; ?>
                        <?php if ($domain !== ''): ?><div><span>Bidang</span><strong><?= htmlspecialchars($domainOptions[$domain] ?? $domain) ?></strong></div><?php endif; ?>
                    </div>
                </section>

                <!-- VIEW SWITCH -->
                <div class="view-tabs">
                    <a class="view-tab <?= $view === 'class' ? 'active' : '' ?>" href="<?= htmlspecialchars(pageUrl(['view' => 'class', 'student' => ''])) ?>">
                        <i class="fa-solid fa-table-list"></i> Class-wide View
                    </a>
                    <a class="view-tab <?= $view === 'student' ? 'active' : '' ?>" href="<?= htmlspecialchars(pageUrl(['view' => 'student'])) ?>">
                        <i class="fa-solid fa-user-graduate"></i> Individual Student
                    </a>
                </div>

                <!-- FILTER CARD -->
                <div class="filter-card dashboard-card">
                    <div class="filter-title">
                        <h3><?= $view === 'student' ? 'Select Student & Academic Year' : 'Filter Students' ?></h3>
                    </div>

                    <form method="GET" action="teacher-performance.php" id="filterForm">
                        <input type="hidden" name="view" value="<?= htmlspecialchars($view) ?>">

                        <div class="filter-row <?= $view === 'student' ? 'individual-filter-row' : '' ?>">
                            <div class="filter-group">
                                <label for="year">ACADEMIC YEAR</label>
                                <select name="year" id="year" onchange="this.form.submit()">
                                    <?php foreach ($years as $y): ?>
                                        <option value="<?= $y ?>" <?= $y === $year ? 'selected' : '' ?>><?= $y ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <?php if ($view === 'class'): ?>
                                <div class="filter-group">
                                    <label for="form">FORM</label>
                                    <select name="form" id="form" onchange="this.form.class.value=''; this.form.submit()">
                                        <option value="">All Forms</option>
                                        <?php foreach ($forms as $f): ?>
                                            <option value="<?= htmlspecialchars($f) ?>" <?= $f === $form ? 'selected' : '' ?>><?= htmlspecialchars($f) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="filter-group">
                                    <label for="class">CLASS</label>
                                    <select name="class" id="class" onchange="this.form.submit()">
                                        <option value="">All Classes</option>
                                        <?php foreach ($classes as $c): ?>
                                            <option value="<?= htmlspecialchars($c['class_id']) ?>" <?= $c['class_id'] === $classId ? 'selected' : '' ?>>
                                                <?= $c['mine'] > 0 ? '★ ' : '' ?><?= htmlspecialchars($c['class_name']) ?> (<?= htmlspecialchars($c['form_level']) ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="filter-group">
                                    <label for="domain">DOMAIN</label>
                                    <select name="domain" id="domain" onchange="this.form.submit()">
                                        <option value="">All Domains</option>
                                        <?php foreach ($domainOptions as $key => $label): ?>
                                            <option value="<?= htmlspecialchars($key) ?>" <?= $key === $domain ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="filter-group">
                                    <label for="statusFilter">PERFORMANCE LEVEL (KPM)</label>
                                    <select name="status" id="statusFilter">
                                        <?php foreach ($statusOptions as $sk => $sl): ?>
                                            <option value="<?= htmlspecialchars($sk) ?>" <?= $sk === $statusFilterValue ? 'selected' : '' ?>><?= htmlspecialchars($sl) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            <?php else: ?>
                                <div class="filter-group">
                                    <label for="student">STUDENT</label>
                                    <div class="student-search">
                                        <input type="search" name="student" id="student" list="studentSuggestions"
                                               value="<?= htmlspecialchars($studentQuery) ?>" autocomplete="off"
                                               placeholder="Type a name or matrix number..." aria-label="Search student by name or matrix number">
                                        <button type="submit" class="search-go"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
                                    </div>
                                    <datalist id="studentSuggestions">
                                        <?php foreach ($students as $matrix => $st): ?>
                                            <option value="<?= htmlspecialchars((string)$matrix) ?>"><?= htmlspecialchars($st['student_name']) ?></option>
                                        <?php endforeach; ?>
                                    </datalist>
                                </div>
                            <?php endif; ?>
                        </div>
                    </form>
                    <?php if ($view === 'class'): ?>
                        <div class="filter-actions">
                            <p class="note-line">★ = your class</p>
                            <?php if ($statusFilterValue !== 'all' || $classId !== '' || $form !== '' || $domain !== ''): ?>
                                <span class="active-filter">Filters on</span>
                            <?php endif; ?>
                            <a href="teacher-performance.php?view=class&amp;year=<?= (int)$year ?>"><i class="fa-solid fa-rotate-left"></i> Reset filters</a>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- CLASS-WIDE SUMMARY CARDS -->
                <?php if ($view === 'class'): ?>
                <div class="summary-grid">
                    <div class="summary-card kpi-card">
                        <div class="summary-label">Students Displayed</div>
                        <div class="summary-value" id="statTotalStudents"><?= $totalStudents ?></div>
                        <div class="summary-description"><?= $withResult ?> with result, <?= $totalStudents - $withResult ?> without</div>
                    </div>

                    <div class="summary-card kpi-card">
                        <div class="summary-label">Average GPA (10%)</div>
                        <div class="summary-value"><span id="statAvgScore"><?= $avgGPA ?></span> <span>/ 10.0</span></div>
                        <div class="summary-description">Mean of students with a result</div>
                    </div>

                    <div class="summary-card kpi-card">
                        <div class="summary-label">Highest Grade</div>
                        <div class="summary-value grade-a">
                            <?= htmlspecialchars($highestGrade) ?>
                            <?php if ($highestGPA !== null): ?><span>(<?= number_format($highestGPA, 2) ?> GPA)</span><?php endif; ?>
                        </div>
                        <div class="summary-description">Top student achievement</div>
                    </div>

                    <div class="summary-card kpi-card attention-card">
                        <div class="summary-label">Needs Attention</div>
                        <div class="summary-value" id="statNeedsAttention"><?= $needsAttention ?></div>
                        <div class="summary-description">Yearly score below <?= (int)KPM_AT_RISK_BELOW ?> (Grade D or E)</div>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($view === 'class' && $withResult > 0): ?>
                    <!-- CLASS INSIGHTS -->
                    <div class="insight-grid">

                        <div class="viz-card insight-card insight-wide">
                            <h3>Grade Distribution by Class</h3>
                            <p class="insight-sub">Share of Grade A to E in every class of the students shown. Compare classes, and see the average score of each.</p>
                            <?php foreach ($insightClasses as $cn => $ic): ?>
                                <div class="cls-row">
                                    <span class="cls-name" title="<?= htmlspecialchars($cn) ?>"><?= htmlspecialchars($cn) ?></span>
                                    <div class="cls-bar">
                                        <?php foreach ($gradeOrderList as $g):
                                            if ($ic['counts'][$g] <= 0) continue; ?>
                                            <div style="width: <?= round($ic['counts'][$g] / $ic['total'] * 100, 2) ?>%; background: <?= $gradeColorMap[$g] ?>;"
                                                 title="Grade <?= $g ?> (<?= htmlspecialchars($kpmBands[$g]['en']) ?>): <?= $ic['counts'][$g] ?> student(s)"></div>
                                        <?php endforeach; ?>
                                        <?php if ($ic['other'] > 0): ?>
                                            <div style="width: <?= round($ic['other'] / $ic['total'] * 100, 2) ?>%; background: #94A3B8;" title="Not assessed: <?= $ic['other'] ?>"></div>
                                        <?php endif; ?>
                                    </div>
                                    <span class="cls-avg"><?= $ic['total'] ?> student(s) &middot; avg <?= number_format($ic['sum'] / $ic['total'] / 10, 2) ?>/10</span>
                                </div>
                            <?php endforeach; ?>
                            <div class="insight-legend">
                                <?php foreach ($gradeOrderList as $g): ?>
                                    <span><i style="background: <?= $gradeColorMap[$g] ?>;"></i>Grade <?= $g ?> &middot; <?= htmlspecialchars($kpmBands[$g]['en']) ?></span>
                                <?php endforeach; ?>
                                <span><i style="background: #94A3B8;"></i>TL &middot; Not assessed</span>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($view === 'class'): ?>
                    <!-- COMBINED STUDENT RANKING & ROSTER -->
                    <div class="students-card dashboard-card" id="studentRosterCard">
                        <div class="table-header">
                            <div>
                                <h3>Student Performance</h3>
                                <p id="studentCount"><?= $totalStudents ?> students recorded</p>
                            </div>
                            <div class="table-tools no-print">
                                <select id="rosterOrder" class="roster-order" aria-label="Order students by">
                                    <option value="score">Order by: Score (high to low)</option>
                                    <option value="name">Order by: Name (A - Z)</option>
                                    <option value="grade">Order by: Grade (A - E)</option>
                                </select>
                                <input type="search" id="studentSearch" placeholder="Search student name or matrix..." aria-label="Search student name or matrix number">
                            </div>
                        </div>

                        <div class="table-wrapper">
                            <table>
                                <thead>
                                    <tr>
                                        <th>RANK*</th>
                                        <th>STUDENT NAME</th>
                                        <th>CLASS</th>
                                        <th>CLUB</th>
                                        <th>UNIFORM</th>
                                        <th>SPORT</th>
                                        <th>EXTRA</th>
                                        <th>SCORE (/100)</th>
                                        <th>GPA (10%)</th>
                                        <th>CGPA (10%)</th>
                                        <th>GRADE</th>
                                        <th>STATUS</th>
                                        <th class="no-print">ACTION</th>
                                    </tr>
                                </thead>
                                <tbody id="studentTable">
                                    <?php if (empty($students)): ?>
                                        <tr>
                                            <td colspan="13" class="empty-cell">
                                                No students found for the selected filters in year <?= (int)$year ?>.
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($students as $matrix => $st):
                                            $hasResult = ($st['result_id'] !== null);
                                            $initial = strtoupper(substr($st['student_name'], 0, 1));
                                            $status = statusFromResult($hasResult, $st['gpa'], $st['grade']);
                                            $ranking = $rankingByMatrix[(string)$matrix] ?? null;
                                            $rankValue = $ranking['rank'] ?? null;
                                            $gradeValue = strtoupper(trim((string)$st['grade']));
                                            if ($gradeValue === 'F') { $gradeValue = 'E'; }
                                            $gradeSortValue = $gradeSortIndex[$gradeValue] ?? 9;
                                            $isAttention = ($hasResult && kpmNeedsAttention((float)$st['gpa'])) ? '1' : '0';
                                        ?>
                                            <tr
                                                data-matrix="<?= htmlspecialchars((string)$matrix, ENT_QUOTES, 'UTF-8') ?>"
                                                data-name="<?= htmlspecialchars(strtolower($st['student_name']), ENT_QUOTES, 'UTF-8') ?>"
                                                data-status="<?= $status['key'] ?>"
                                                data-attention="<?= $isAttention ?>"
                                                data-score="<?= $hasResult ? (float)$st['gpa'] : -1 ?>"
                                                data-grade="<?= $hasResult ? $gradeSortValue : 99 ?>">
                                                <td class="rank-no"><?= $rankValue !== null ? '#' . (int)$rankValue : '<span class="no-value">-</span>' ?></td>
                                                <td>
                                                    <div class="student-name">
                                                        <div class="student-avatar avatar-a"><?= $initial ?></div>
                                                        <span><?= htmlspecialchars($st['student_name']) ?></span>
                                                    </div>
                                                </td>
                                                <td><?= $st['class_name'] !== null ? htmlspecialchars($st['class_name']) . ' (' . htmlspecialchars($st['form_level']) . ')' : '<span class="no-value">-</span>' ?></td>
                                                <td><?= $hasResult ? showNum($st['club_score']) : '<span class="no-value">-</span>' ?></td>
                                                <td><?= $hasResult ? showNum($st['uniform_score']) : '<span class="no-value">-</span>' ?></td>
                                                <td><?= $hasResult ? showNum($st['sport_score']) : '<span class="no-value">-</span>' ?></td>
                                                <td><?= $hasResult ? showNum($st['extra_score']) : '<span class="no-value">-</span>' ?></td>
                                                <td>
                                                    <?php if ($hasResult): ?>
                                                        <span><?= showNum($st['total_score']) ?></span>
                                                    <?php else: ?>
                                                        <span class="no-value">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if ($hasResult): ?>
                                                        <strong class="<?= kpmNeedsAttention((float)$st['gpa']) ? 'low-score' : '' ?>"><?= showTen($st['gpa']) ?></strong>
                                                        <span class="score-small">/ 10</span>
                                                    <?php else: ?>
                                                        <span class="no-value">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if ($hasResult): ?>
                                                        <span><?= showTen($st['cgpa']) ?></span>
                                                        <span class="score-small">/ 10</span>
                                                    <?php else: ?>
                                                        <span class="no-value">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if ($hasResult): ?>
                                                        <span class="grade <?= gradeClass($st['grade']) ?>"><?= htmlspecialchars($st['grade']) ?></span>
                                                    <?php else: ?>
                                                        <span class="no-value">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if ($hasResult): ?>
                                                        <span class="status <?= $status['class'] ?>"><?= $status['text'] ?></span>
                                                    <?php else: ?>
                                                        <span class="score-small">No result</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="no-print">
                                                    <a href="<?= htmlspecialchars(pageUrl(['view' => 'student', 'student' => (string)$matrix])) ?>">
                                                        <button type="button" class="view-btn">VIEW</button>
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                        <tr id="noMatchRow" style="display:none;">
                                            <td colspan="13" class="empty-cell">No student matches the search or the filter.</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <p class="note-line pad">* Rank is shown when a form or class is selected.</p>
                    </div>

                <?php else: ?>
                    <!-- INDIVIDUAL STUDENT VIEW -->
                    <div class="students-card detail-box dashboard-card">
                        <?php if (!$detail): ?>
                            <div class="empty-note">
                                <?php if (empty($students)): ?>
                                    No students found for the selected filters.
                                <?php elseif (!empty($studentMatches)): ?>
                                    <?= count($studentMatches) ?> students match &ldquo;<?= htmlspecialchars($studentQuery) ?>&rdquo;. Pick one:
                                    <div class="match-list">
                                        <?php foreach (array_slice($studentMatches, 0, 20) as $mm): ?>
                                            <a href="<?= htmlspecialchars(pageUrl(['student' => $mm])) ?>">
                                                <strong><?= htmlspecialchars($students[$mm]['student_name']) ?></strong>
                                                <small><?= htmlspecialchars($mm) ?><?= !empty($students[$mm]['class_name']) ? ' &middot; ' . htmlspecialchars($students[$mm]['class_name']) . (!empty($students[$mm]['form_level']) ? ' (' . htmlspecialchars($students[$mm]['form_level']) . ')' : '') : '' ?></small>
                                            </a>
                                        <?php endforeach; ?>
                                    </div>
                                    <?php if (count($studentMatches) > 20): ?><small>Showing the first 20. Type more of the name to narrow it down.</small><?php endif; ?>
                                <?php elseif ($studentQuery !== ''): ?>
                                    No student matches &ldquo;<?= htmlspecialchars($studentQuery) ?>&rdquo;. Check the spelling or try the matrix number.
                                <?php else: ?>
                                    Type a student&rsquo;s name or matrix number above to open the report.
                                <?php endif; ?>
                            </div>
                        <?php else:
                            $hasResult = ($detail['result_id'] !== null);
                            $initial = strtoupper(substr($detail['student_name'], 0, 1));
                        ?>
                            <div class="modal-student-card">
                                <div class="student-avatar avatar-a"><?= $initial ?></div>
                                <div class="modal-student-info">
                                    <h4><?= htmlspecialchars($detail['student_name']) ?></h4>
                                    <p>
                                        <?= $detail['class_name'] !== null ? htmlspecialchars($detail['class_name']) . ' (' . htmlspecialchars($detail['form_level']) . ')' : 'No class' ?>
                                        | MyKad: <?= !empty($detail['student_ic']) ? htmlspecialchars((string)$detail['student_ic']) : '-' ?>
                                        | Matrix: <?= htmlspecialchars($selectedMatrix) ?>
                                    </p>
                                </div>
                            </div>

                            <?php if ($hasResult): ?>
                                <div class="modal-summary-grid four">
                                    <div class="modal-metric-card">
                                        <div class="modal-metric-label">Final PAJSK Score</div>
                                        <div class="modal-metric-value"><?= showNum($detail['total_score']) ?> <span>/ 100</span></div>
                                    </div>
                                    <div class="modal-metric-card">
                                        <div class="modal-metric-label">CGPA (10%)</div>
                                        <div class="modal-metric-value"><?= showTen($detail['cgpa']) ?> <span>/ 10.0</span></div>
                                    </div>
                                    <div class="modal-metric-card">
                                        <div class="modal-metric-label">PAJSK GPA (10%)</div>
                                        <div class="modal-metric-value"><?= showTen($detail['gpa']) ?> <span>/ 10.0</span></div>
                                    </div>
                                    <div class="modal-metric-card">
                                        <div class="modal-metric-label">Grade</div>
                                        <div class="modal-metric-value"><?= htmlspecialchars($detail['grade']) ?>
                                            <span class="tahap-line"><?= htmlspecialchars(kpmGradeInfo($detail['grade'])['en']) ?></span>
                                        </div>
                                    </div>
                                </div>
                            <?php else: ?>
                                <div class="empty-note">No result available for <?= (int)$year ?>.</div>
                            <?php endif; ?>

                            <div class="section-gap">
                                <div class="modal-section-title">Domain Score Breakdown</div>
                                <div class="table-wrapper">
                                    <table class="breakdown-table">
                                        <thead>
                                            <tr>
                                                <th>DOMAIN / CATEGORY</th>
                                                <th>ACTIVITY</th>
                                                <th>REGISTRATION</th>
                                                <th>SCORE BREAKDOWN</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            $rows = [
                                                ['Club',         'Club / Society (Kelab & Persatuan)',          'club_score'],
                                                ['Uniform Body', 'Uniformed Body (Badan Beruniform)',          'uniform_score'],
                                                ['Sport',        'Sports / Games (Sukan & Permainan)',         'sport_score']
                                            ];
                                            foreach ($rows as $r):
                                                $rec = $detailDomains[$r[0]] ?? null;
                                                [$stText, $stColor] = domainStatusText($rec);
                                            ?>
                                                <tr>
                                                    <td><strong><?= $r[1] ?></strong>
                                                        <?php if ($hasResult && $detailRank && !$detailRank['all_zero']): ?>
                                                            <?php if (in_array($r[0], $detailRank['counted'], true)): ?>
                                                                <span class="count-tag on">Counts in total</span>
                                                            <?php elseif ($detailRank['tied']): ?>
                                                                <span class="count-tag tied">Tied for 2nd</span>
                                                            <?php else: ?>
                                                                <span class="count-tag off">Not counted</span>
                                                            <?php endif; ?>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td><?= $rec ? htmlspecialchars($rec['activity_name']) : '<span class="no-value">-</span>' ?></td>
                                                    <td><span style="color:<?= $stColor ?>; font-weight:700;"><?= $stText ?></span></td>
                                                    <td>
                                                        <?php if ($hasResult): ?>
                                                            <strong><?= showNum($detail[$r[2]]) ?></strong> <span class="score-small">/ 100</span>
                                                        <?php else: ?>
                                                            <span class="no-value">- / 100</span>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>

                                            <tr>
                                                <td><strong>Extra-Curricular (Ekstra Kurikulum)</strong></td>
                                                <td>
                                                    <?= $detailExtraTotal > 0
                                                        ? $detailExtraTotal . ' record(s)'
                                                        : '<span class="no-value">-</span>' ?>
                                                </td>
                                                <td>
                                                    <?php if ($detailExtraTotal > 0): ?>
                                                        <span style="font-weight:700;"><?= $detailExtraApproved ?> approved</span>
                                                    <?php else: ?>
                                                        <span style="color:#94A3B8; font-weight:700;">Not submitted</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if ($hasResult): ?>
                                                        <strong><?= showNum($detail['extra_score']) ?></strong> <span class="score-small">/ 10</span>
                                                    <?php else: ?>
                                                        <span class="no-value">- / 10</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>

                                            <tr style="background: #F8FAFC;">
                                                <td colspan="3"><strong>Best Two Domains (Average)</strong></td>
                                                <td>
                                                    <?php if ($hasResult): ?>
                                                        <strong><?= showNum($detailTopTwoAverage) ?></strong> <span class="score-small">/ 100</span>
                                                    <?php else: ?>
                                                        <span class="no-value">- / 100</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                            <tr style="background: #F8FAFC;">
                                                <td colspan="3"><strong>Total Score (Best Two Domains + Extra-Curricular)</strong></td>
                                                <td>
                                                    <?php if ($hasResult): ?>
                                                        <strong><?= showNum($detail['total_score']) ?></strong> <span class="score-small">/ 100</span>
                                                    <?php else: ?>
                                                        <span class="no-value">- / 100</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <?php if (!empty($detailComponents)):
                            $componentDefs = [
                                'attendance'  => ['Attendance / Kehadiran',            40, '#2563EB'],
                                'involvement' => ['Involvement / Penglibatan',         20, '#16A34A'],
                                'achievement' => ['Achievement / Pencapaian',          20, '#F97316'],
                                'position'    => ['Position / Jawatan',                10, '#7C3AED'],
                                'commitment'  => ['Commitment / Komitmen',             10, '#0891B2'],
                                'service'     => ['Service Contribution / Khidmat',    10, '#DB2777'],
                            ];
                            $domainTitle = ['Club' => 'Club / Society', 'Uniform Body' => 'Uniformed Body', 'Sport' => 'Sports / Games'];
                        ?>
                            <div class="section-gap">
                                <div class="modal-section-title">Score Components per Domain</div>
                                <div class="pie-grid">
                                    <?php foreach ($detailComponents as $catKey => $comp):
                                        $earnedTotal = 0.0;
                                        $weakKey     = null;
                                        $weakRatio   = 2.0;
                                        $slices      = [];

                                        foreach ($componentDefs as $ck => $def) {
                                            $v     = (float)$comp[$ck];
                                            $max   = (float)$def[1];
                                            $ratio = $max > 0 ? $v / $max : 0.0;

                                            $earnedTotal += $v;
                                            if ($ratio < $weakRatio) {
                                                $weakRatio = $ratio;
                                                $weakKey   = $ck;
                                            }

                                            $slices[] = [
                                                'label' => strstr($def[0], ' /', true) ?: $def[0],
                                                'value' => $v,
                                                'max'   => $def[1],
                                                'color' => $def[2],
                                                'tip'   => number_format($v, 2) . ' / ' . $def[1]
                                                        . ' (' . round(max(0, min(1, $ratio)) * 100) . '% of max)',
                                            ];
                                        }

                                        $weakLabel = $weakKey !== null
                                            ? (strstr($componentDefs[$weakKey][0], ' /', true) ?: $componentDefs[$weakKey][0])
                                            : '';
                                    ?>
                                        <div class="pie-card">
                                            <h5><?= htmlspecialchars($domainTitle[$catKey]) ?></h5>
                                            <p class="pie-sub">
                                                <?= htmlspecialchars($detailDomains[$catKey]['activity_name']) ?> &middot;
                                                <?= $comp['approved'] ? 'Approved' : 'Not approved' ?>
                                            </p>

                                            <?= renderComponentDonut($slices, $earnedTotal, 110.0) ?>

                                            <ul class="pie-legend">
                                                <?php foreach ($slices as $sl): ?>
                                                    <li>
                                                        <span class="dot" style="background: <?= $sl['color'] ?>;"></span>
                                                        <span class="lbl"><?= htmlspecialchars($sl['label']) ?></span>
                                                        <span class="val"><?= number_format($sl['value'], 2) ?> / <?= (int)$sl['max'] ?></span>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ul>

                                            <?php if ($weakLabel !== '' && $weakRatio < 0.7): ?>
                                                <p class="comp-foot">
                                                    Weakest: <strong><?= htmlspecialchars($weakLabel) ?></strong>
                                                    (<?= round($weakRatio * 100) ?>%)
                                                </p>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                            <div class="detail-actions no-print">
                                <a href="student-profile-teacher.php?matrix_number=<?= urlencode($selectedMatrix) ?>">
                                    <i class="fa-solid fa-school"></i> View Full Profile
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php if ($view === 'class' && $withResult > 0): ?>
                    <!-- SUPPORTING CHARTS (less urgent than the grade chart and the student list) -->
                    <div class="insight-grid" style="margin-top: 20px;">

                        <div class="viz-card insight-card">
                            <h3>Score Histogram</h3>
                            <p class="insight-sub">Number of students in each 1-mark band of the GPA (10% of the yearly score, out of 10).</p>
                            <svg class="insight-svg" viewBox="0 0 400 200" role="img" aria-label="Histogram of student scores">
                                <?php
                                $hx0 = 34; $hw = 350; $hTop = 14; $hBottom = 160; $slot = $hw / 10;
                                $bandGrade = ['E', 'E', 'D', 'D', 'C', 'C', 'B', 'B', 'A', 'A'];
                                foreach ([0, (int)ceil($histMax / 2), $histMax] as $tk):
                                    $ty = round($hBottom - ($tk / $histMax) * ($hBottom - $hTop), 1); ?>
                                    <line x1="<?= $hx0 ?>" y1="<?= $ty ?>" x2="<?= $hx0 + $hw ?>" y2="<?= $ty ?>" stroke="#E2E8F0" />
                                    <text x="<?= $hx0 - 6 ?>" y="<?= $ty + 3 ?>" text-anchor="end" font-size="9" font-weight="700" fill="#64748B"><?= $tk ?></text>
                                <?php endforeach; ?>
                                <?php foreach ($insightHist as $i => $cnt):
                                    $bh = round(($cnt / $histMax) * ($hBottom - $hTop), 1);
                                    $bx = round($hx0 + $slot * $i + 3, 1); ?>
                                    <rect x="<?= $bx ?>" y="<?= $hBottom - $bh ?>" width="<?= round($slot - 6, 1) ?>" height="<?= $bh ?>" rx="3" fill="<?= $gradeColorMap[$bandGrade[$i]] ?>">
                                        <title>GPA <?= $i ?> - <?= $i + 1 ?>: <?= $cnt ?> student(s)</title>
                                    </rect>
                                    <?php if ($cnt > 0): ?>
                                        <text x="<?= $bx + ($slot - 6) / 2 ?>" y="<?= $hBottom - $bh - 4 ?>" text-anchor="middle" font-size="10" font-weight="800" fill="#0F172A"><?= $cnt ?></text>
                                    <?php endif; ?>
                                    <text x="<?= $bx + ($slot - 6) / 2 ?>" y="<?= $hBottom + 14 ?>" text-anchor="middle" font-size="8.5" font-weight="700" fill="#475569"><?= $i ?>-<?= $i + 1 ?></text>
                                <?php endforeach; ?>
                                <text x="<?= $hx0 + $hw / 2 ?>" y="192" text-anchor="middle" font-size="9" font-weight="700" fill="#64748B">GPA (10% of the yearly score, out of 10) &middot; colour = grade band</text>
                            </svg>
                            <div class="insight-legend">
                                <?php foreach ($gradeOrderList as $g): ?>
                                    <span><i style="background: <?= $gradeColorMap[$g] ?>;"></i><?= $g ?> = GPA <?= rtrim(rtrim(number_format($kpmBands[$g]['min'] / 10, 1), '0'), '.') ?>-<?= $g === 'A' ? '10' : rtrim(rtrim(number_format($kpmBands[$g]['max'] / 10, 1), '0'), '.') ?></span>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="viz-card insight-card">
                            <h3>Participation by Level</h3>
                            <p class="insight-sub">Approved participations of the students shown, by the level of the event. It shows how far students go beyond school level.</p>
                            <?php foreach ($insightLevels as $lv => $cnt): ?>
                                <div class="cls-row" style="grid-template-columns: 120px minmax(0, 1fr) 50px;">
                                    <span class="cls-name"><?= htmlspecialchars($lv) ?></span>
                                    <div class="cls-bar"><div style="width: <?= round($cnt / $levelMax * 100, 2) ?>%; background: #173B57;"></div></div>
                                    <span class="cls-avg"><strong><?= $cnt ?></strong></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- OFFICIAL SIGNATURE BLOCK (Visible only when printing) -->
                <div class="report-signature">
                    <div style="float: right; width: 280px; text-align: center; margin-top: 50px;">
                        <p style="margin-bottom: 50px;">Verified and Submitted by,</p>
                        <p>___________________________________</p>
                        <p style="margin: 3px 0;"><strong><?= htmlspecialchars($teacherName) ?></strong></p>
                        <p style="margin: 3px 0;"><?= htmlspecialchars($teacherPosition) ?></p>
                        <p style="margin: 3px 0;"><?= htmlspecialchars($teacher['school_name']) ?></p>
                        <p style="margin: 3px 0;">Date: <?= date('d/m/Y') ?></p>
                    </div>
                </div>

                <footer class="footer">
                    © <?= date('Y') ?> KokoTrack | PAJSK Management and Analysis System
                </footer>

            </div>
        </main>
    </div>

    <script>
        document.addEventListener("DOMContentLoaded", function () {
            // Search and sorting now operate on the single combined student table.
            const searchInput = document.getElementById("studentSearch");
            const statusFilter = document.getElementById("statusFilter");
            const rosterOrder = document.getElementById("rosterOrder");
            const studentBody = document.getElementById("studentTable");
            const studentCountEl = document.getElementById("studentCount");

            function sortRoster() {
                if (!studentBody) return;
                const mode = rosterOrder ? rosterOrder.value : "score";
                const rows = Array.from(studentBody.querySelectorAll("tr[data-name]"));
                rows.sort(function (a, b) {
                    const nameA = a.dataset.name || "";
                    const nameB = b.dataset.name || "";
                    const scoreA = parseFloat(a.dataset.score || "-1");
                    const scoreB = parseFloat(b.dataset.score || "-1");
                    const gradeA = parseInt(a.dataset.grade || "99", 10);
                    const gradeB = parseInt(b.dataset.grade || "99", 10);

                    if (mode === "name") return nameA.localeCompare(nameB);
                    if (mode === "grade") {
                        if (gradeA !== gradeB) return gradeA - gradeB;
                        if (scoreA !== scoreB) return scoreB - scoreA;
                        return nameA.localeCompare(nameB);
                    }
                    if (scoreA !== scoreB) return scoreB - scoreA;
                    return nameA.localeCompare(nameB);
                });
                rows.forEach(function (row) { studentBody.appendChild(row); });
            }

            function filterStudents() {
                if (!studentBody) return;
                const searchTerm = searchInput ? searchInput.value.toLowerCase().trim() : "";
                const selectedStatus = statusFilter ? statusFilter.value.toLowerCase() : "all";
                let visibleCount = 0;

                studentBody.querySelectorAll("tr[data-name]").forEach(function (row) {
                    const name = (row.dataset.name || "").toLowerCase();
                    const matrix = (row.dataset.matrix || "").toLowerCase();
                    const status = (row.dataset.status || "").toLowerCase();
                    const isAttention = row.dataset.attention === "1";
                    const matchesSearch = name.includes(searchTerm) || matrix.includes(searchTerm);
                    const matchesStatus = selectedStatus === "all" || status === selectedStatus
                        || (selectedStatus === "attention" && isAttention);
                    row.style.display = matchesSearch && matchesStatus ? "" : "none";
                    if (matchesSearch && matchesStatus) visibleCount++;
                });

                const totalRows = studentBody.querySelectorAll("tr[data-name]").length;
                if (studentCountEl) {
                    studentCountEl.textContent = (visibleCount === totalRows)
                        ? totalRows + " students recorded"
                        : visibleCount + " of " + totalRows + " students shown";
                }
                const noMatch = document.getElementById("noMatchRow");
                if (noMatch) noMatch.style.display = (visibleCount === 0 && totalRows > 0) ? "" : "none";
            }

            if (rosterOrder) rosterOrder.addEventListener("change", sortRoster);
            if (searchInput) searchInput.addEventListener("input", filterStudents);
            if (statusFilter) statusFilter.addEventListener("change", filterStudents);
            sortRoster();
            filterStudents();
        });
    </script>
</body>
</html>