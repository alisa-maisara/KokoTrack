<?php
session_start();

// Guard check: ensure user is logged in as a teacher
if (!isset($_SESSION['username']) || $_SESSION['role'] !== 'teacher') {
    header("Location: login.php");
    exit();
}

require_once 'db_conn.php';
require_once __DIR__ . '/includes/pajsk_viz.php';   // KPM grade bands, colours and tahap names
$currentPage = basename($_SERVER['PHP_SELF']);
$pageTitle = 'DASHBOARD';

// Session variables
$username  = $_SESSION['username'];
$teacherName = $_SESSION['teacher_name'] ?? 'Teacher';

// 1. FETCH TEACHER & SCHOOL DETAILS (Including school_code for school-wide access)
$query = "
    SELECT
        t.staff_id, t.teacher_name, t.teacher_gender, t.position, 
        t.institution, t.username, t.school_code, sch.school_name
    FROM TEACHER t
    JOIN SCHOOL sch ON t.school_code = sch.school_code
    WHERE t.username = ?
";

$stmt = mysqli_prepare($conn, $query);
mysqli_stmt_bind_param($stmt, "s", $username);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$teacher = mysqli_fetch_assoc($result);

if (!$teacher) {
    die("Teacher record not found.");
}

$staffId = $teacher['staff_id'];
$schoolCode = $teacher['school_code'];
$teacherName = $teacher['teacher_name'];
$teacherPosition = $teacher['position']; // Added position variable

// 2. DETERMINE ACTIVE ACADEMIC YEAR 
if (isset($_GET['year']) && (int)$_GET['year'] > 2000) {
    $currentYear = (int)$_GET['year'];
} else {
    // Fallback to max year in COCURRICULUM or current year since school-wide scope applies
    $yearQuery = "SELECT MAX(c.academic_year) AS current_year
                  FROM COCURRICULUM c
                  JOIN STUDENT s ON s.matrix_number = c.matrix_number
                  WHERE s.school_code = ?";
    $stmtYear = $conn->prepare($yearQuery);
    $stmtYear->bind_param("s", $schoolCode);
    $stmtYear->execute();
    $yearRes = $stmtYear->get_result()->fetch_assoc();
    $currentYear = !empty($yearRes['current_year']) ? (int)$yearRes['current_year'] : (int)date('Y');
    $stmtYear->close();
}

// 3. FETCH ALL STUDENTS UNDER THIS SCHOOL (School-wide access)
$totalStudents = 0;
$studentMatrixNumbers = [];

if (!empty($schoolCode)) {
    $studentsQuery = "SELECT matrix_number FROM STUDENT WHERE school_code = ?";
    $stmt = $conn->prepare($studentsQuery);
    $stmt->bind_param("s", $schoolCode);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $studentMatrixNumbers[] = $row['matrix_number'];
    }
    $stmt->close();
    $totalStudents = count($studentMatrixNumbers);
}

// 4. FETCH PENDING & VERIFIED COUNTS (school-wide, selected academic year)
/* One shared definition of every record type that needs verification (registration and form submissions).
   The counters and the "Record Verification" list below both read from this array,
   so they always use the same school + academic-year filter and can never disagree. */
$verifySources = [
    'Registration' => [
        'from'   => 'COCURRICULUM c JOIN STUDENT s ON s.matrix_number = c.matrix_number',
        'id'     => 'c.cocurriculum_id',
        'status' => "CASE WHEN c.verification_status = 'Pending' OR (c.position_title IS NOT NULL AND TRIM(c.position_title) <> '' AND COALESCE(c.position_verification_status, 'Pending') = 'Pending') THEN 'Pending' ELSE c.verification_status END",
        'year'   => 'c.academic_year',
        'detail' => "CONCAT(c.category, ' - ', c.activity_name)",
    ],
    'Activity Submission' => [
        'from'   => 'PARTICIPATION p JOIN COCURRICULUM c ON c.cocurriculum_id = p.cocurriculum_id
                     JOIN STUDENT s ON s.matrix_number = c.matrix_number',
        'id'     => 'p.participation_id',
        'status' => 'p.verification_status',
        'year'   => 'c.academic_year',
        'detail' => "CONCAT(c.category, ' - ', p.activity_name)",
    ],
    // A certificate belongs to EITHER a cocurriculum record OR an extracurriculum record (see chk_cert_xor)
    'Form' => [
        'from'   => 'CERTIFICATE cert JOIN STUDENT s ON s.matrix_number = cert.uploaded_by
                     LEFT JOIN COCURRICULUM c ON c.cocurriculum_id = cert.cocu_id
                     LEFT JOIN EXTRACURRICULUM e ON e.extra_score_id = cert.extra_score_id',
        'id'     => 'cert.cert_id',
        'status' => 'cert.verification_status',
        'year'   => 'COALESCE(c.academic_year, e.academic_year)',
        'detail' => 'cert.cert_name',
    ],
    'Extra-Curricular' => [
        'from'   => 'EXTRACURRICULUM e JOIN STUDENT s ON s.matrix_number = e.matrix_number',
        'id'     => 'e.extra_score_id',
        'status' => 'e.verification_status',
        'year'   => 'e.academic_year',
        'detail' => 'e.element_type',
    ],
];

$pendingCount  = 0;
$verifiedCount = 0;
$workload      = [];   // record type => ['Pending' => n, 'Approved' => n, 'Rejected' => n]

if (!empty($schoolCode)) {
    foreach ($verifySources as $srcType => $src) {
        $workload[$srcType] = ['Pending' => 0, 'Approved' => 0, 'Rejected' => 0];
        $sql = "SELECT {$src['status']} AS st, COUNT(*) AS cnt
                FROM {$src['from']}
                WHERE s.school_code = ? AND {$src['year']} = ?
                GROUP BY st";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("si", $schoolCode, $currentYear);
        $stmt->execute();
        $cRes = $stmt->get_result();
        while ($row = $cRes->fetch_assoc()) {
            if ($row['st'] === 'Pending')  $pendingCount  += (int)$row['cnt'];
            if ($row['st'] === 'Approved') $verifiedCount += (int)$row['cnt'];
            if (isset($workload[$srcType][$row['st']])) { $workload[$srcType][$row['st']] += (int)$row['cnt']; }
        }
        $stmt->close();
    }
}

// 5a. PERFORMANCE OVERVIEW (restored): students at or above GPA 5.0 (yearly score 50) against below it.
// This is the school's own benchmark, not a KPM grade, so the KPM grade chart sits next to it.
$gpaAbove5 = 0;
$gpaBelow5 = 0;
$unscoredCount = 0;
if (!empty($schoolCode)) {
    $stmt = $conn->prepare("
        SELECT r.gpa
        FROM RESULT r
        JOIN STUDENT s ON s.matrix_number = r.matrix_number
        WHERE s.school_code = ? AND r.academic_year = ?
    ");
    $stmt->bind_param("si", $schoolCode, $currentYear);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $gr) {
        if (((float)$gr['gpa'] / 10.0) >= 5.0) { $gpaAbove5++; } else { $gpaBelow5++; }
    }
    $stmt->close();
}
$totalCount    = $gpaAbove5 + $gpaBelow5;
$unscoredCount = max(0, $totalStudents - $totalCount);
$aboveDeg      = ($totalCount > 0) ? round(($gpaAbove5 / $totalCount) * 360) : 0;

// 5b. GRADE DISTRIBUTION (number of students per grade, selected academic year)
// The grade is the one saved in RESULT by the calculator (based on the student's yearly score).
// KPM grade bands, colours and tahap names: includes/pajsk_viz.php
$kpmBands    = kpmGradeBands();
$gradeOrder  = array_keys($kpmBands);                        // A, B, C, D, E
$gradeColors = array_map(fn($b) => $b['color'], $kpmBands);
$gradeRanges = array_map(fn($b) => $b['range'], $kpmBands);
$gradeCounts = array_fill_keys($gradeOrder, 0);
$gradeTL     = 0;

// Form filter of the Student Grades chart (Form 1 to Form 5, taken from the school's own classes)
$formOptions = [];
if (!empty($schoolCode)) {
    $stmt = $conn->prepare("SELECT DISTINCT form_level FROM CLASS WHERE school_code = ? ORDER BY form_level ASC");
    $stmt->bind_param("s", $schoolCode);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $fr) { $formOptions[] = (string)$fr['form_level']; }
    $stmt->close();
}
$gradeForm = trim((string)($_GET['form'] ?? ''));
if ($gradeForm !== '' && !in_array($gradeForm, $formOptions, true)) { $gradeForm = ''; }

if (!empty($schoolCode)) {
    $gradeSql = "
        SELECT r.grade, COUNT(DISTINCT r.matrix_number) AS cnt
        FROM RESULT r
        JOIN STUDENT s ON s.matrix_number = r.matrix_number"
        . ($gradeForm !== '' ? "
        JOIN STUDENT_CLASS sc ON sc.matrix_number = s.matrix_number
        JOIN CLASS_ASSIGNED ca ON ca.assign_id = sc.assign_id AND ca.academic_year = r.academic_year
        JOIN CLASS c ON c.class_id = ca.class_id AND c.form_level = ?" : "") . "
        WHERE s.school_code = ? AND r.academic_year = ?
        GROUP BY r.grade";
    $stmt = $conn->prepare($gradeSql);
    if ($gradeForm !== '') { $stmt->bind_param("ssi", $gradeForm, $schoolCode, $currentYear); }
    else                   { $stmt->bind_param("si", $schoolCode, $currentYear); }
    $stmt->execute();
    $gRes = $stmt->get_result();
    while ($row = $gRes->fetch_assoc()) {
        $g = strtoupper(trim((string)$row['grade']));
        if ($g === 'F') { $g = 'E'; }                     // old rows
        if (isset($gradeCounts[$g])) {
            $gradeCounts[$g] += (int)$row['cnt'];
        } else {
            $gradeTL += (int)$row['cnt'];                 // TL (not assessed)
        }
    }
    $stmt->close();
}
$gradeTotal = array_sum($gradeCounts);
$gradeMax   = max(1, max($gradeCounts));
$gradeNoResult = ($gradeForm === '') ? max(0, $totalStudents - $gradeTotal - $gradeTL) : 0;   // only meaningful for the whole school

// 5c. STUDENTS NEEDING ATTENTION: yearly score below KPM_AT_RISK_BELOW (40 = Grade D or E, below Grade C "Baik").
// The number is set once in includes/pajsk_viz.php. It is a school choice, not a KPM rule.
$atRiskLine = KPM_AT_RISK_BELOW;
$atRisk = [];
if (!empty($schoolCode)) {
    $stmt = $conn->prepare("
        SELECT s.matrix_number, s.student_name, r.gpa AS yearly_score, r.grade, c.class_name, c.form_level
        FROM RESULT r
        JOIN STUDENT s ON s.matrix_number = r.matrix_number
        LEFT JOIN STUDENT_CLASS sc ON sc.matrix_number = s.matrix_number
        LEFT JOIN CLASS_ASSIGNED ca ON ca.assign_id = sc.assign_id AND ca.academic_year = r.academic_year
        LEFT JOIN CLASS c ON c.class_id = ca.class_id
        WHERE s.school_code = ? AND r.academic_year = ? AND r.gpa < ?
        ORDER BY r.gpa ASC, s.student_name ASC
    ");
    $stmt->bind_param("sid", $schoolCode, $currentYear, $atRiskLine);
    $stmt->execute();
    $riskRes = $stmt->get_result();
    while ($row = $riskRes->fetch_assoc()) {
        $mKey = (string)$row['matrix_number'];
        if (!isset($atRisk[$mKey]) || ($atRisk[$mKey]['class_name'] === null && $row['class_name'] !== null)) {
            $atRisk[$mKey] = $row;
        }
    }
    $stmt->close();
}
$atRiskTotal = count($atRisk);
$atRisk = array_slice(array_values($atRisk), 0, 8);

// 5d. EARLY WARNINGS (leading indicators, useful before the yearly score is complete)
//  - Low attendance: present rate among the meetings recorded so far (works mid-year)
//  - Score drop: yearly score fell compared with the year before. Compared on the last COMPLETED
//    year, because the score of a running year is still incomplete and would look like a drop for everyone.
$lowAttPercent   = 60;   // flag when the present rate is below this
$lowAttMinMeet   = 3;    // need at least this many recorded meetings before judging
$dropMinPoints   = 10;   // flag when the yearly score fell by at least this many marks (out of 100)
$trendBase       = ($currentYear < (int)date('Y')) ? $currentYear : $currentYear - 1;
$lowAttendance   = [];
$scoreDrops      = [];

if (!empty($schoolCode)) {
    $stmt = $conn->prepare("
        SELECT t.matrix_number, t.student_name, t.recorded, t.present,
               (SELECT c.class_name
                  FROM STUDENT_CLASS sc
                  JOIN CLASS_ASSIGNED ca ON ca.assign_id = sc.assign_id AND ca.academic_year = ?
                  JOIN CLASS c ON c.class_id = ca.class_id
                 WHERE sc.matrix_number = t.matrix_number LIMIT 1) AS class_name,
               (SELECT c.form_level
                  FROM STUDENT_CLASS sc
                  JOIN CLASS_ASSIGNED ca ON ca.assign_id = sc.assign_id AND ca.academic_year = ?
                  JOIN CLASS c ON c.class_id = ca.class_id
                 WHERE sc.matrix_number = t.matrix_number LIMIT 1) AS form_level
        FROM (
            SELECT s.matrix_number, s.student_name,
                   COUNT(*) AS recorded,
                   SUM(a.attendance_status = 'Present') AS present
            FROM ATTENDANCE a
            JOIN COCURRICULUM co ON co.cocurriculum_id = a.cocurriculum_id
            JOIN STUDENT s ON s.matrix_number = co.matrix_number
            WHERE s.school_code = ? AND co.academic_year = ?
              AND co.verification_status = 'Approved'
              AND a.activity_name LIKE 'Meeting %'
            GROUP BY s.matrix_number, s.student_name
            HAVING COUNT(*) >= ? AND SUM(a.attendance_status = 'Present') / COUNT(*) < " . ($lowAttPercent / 100) . "
        ) t
        ORDER BY t.present / t.recorded ASC, t.recorded DESC, t.student_name ASC
    ");
    $stmt->bind_param("iisii", $currentYear, $currentYear, $schoolCode, $currentYear, $lowAttMinMeet);
    $stmt->execute();
    $lowAttendance = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $stmt = $conn->prepare("
        SELECT s.matrix_number, s.student_name, r.gpa AS cur_score, p.gpa AS prev_score,
               (SELECT c.class_name
                  FROM STUDENT_CLASS sc
                  JOIN CLASS_ASSIGNED ca ON ca.assign_id = sc.assign_id AND ca.academic_year = r.academic_year
                  JOIN CLASS c ON c.class_id = ca.class_id
                 WHERE sc.matrix_number = s.matrix_number LIMIT 1) AS class_name,
               (SELECT c.form_level
                  FROM STUDENT_CLASS sc
                  JOIN CLASS_ASSIGNED ca ON ca.assign_id = sc.assign_id AND ca.academic_year = r.academic_year
                  JOIN CLASS c ON c.class_id = ca.class_id
                 WHERE sc.matrix_number = s.matrix_number LIMIT 1) AS form_level
        FROM RESULT r
        JOIN STUDENT s ON s.matrix_number = r.matrix_number
        JOIN RESULT p ON p.matrix_number = r.matrix_number AND p.academic_year = r.academic_year - 1
        WHERE s.school_code = ? AND r.academic_year = ? AND (p.gpa - r.gpa) >= ?
        ORDER BY (p.gpa - r.gpa) DESC, s.student_name ASC
    ");
    $stmt->bind_param("sii", $schoolCode, $trendBase, $dropMinPoints);
    $stmt->execute();
    $scoreDrops = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}
$lowAttTotal   = count($lowAttendance);
$scoreDropTotal = count($scoreDrops);
$lowAttendance = array_slice($lowAttendance, 0, 5);
$scoreDrops    = array_slice($scoreDrops, 0, 5);

/** "1 Amanah (Form 1)": the class with its form beside it */
function classWithForm(array $row): string
{
    if (empty($row['class_name'])) { return 'No class'; }
    return $row['class_name'] . (!empty($row['form_level']) ? ' (' . $row['form_level'] . ')' : '');
}

// Verification page tab of every record type (the "Pending" bars link there)
$verifyTab = [
    'Registration'        => 'register',
    'Activity Submission' => 'all',
    'Form'                => 'all',
    'Extra-Curricular'    => 'extra',
];

// 6. FETCH RECENT PENDING RECORDS FOR VERIFICATION
// Newest 5 pending records of EACH type (highest id first), then mixed together so every
// record type can appear in the list (the old UNION ... LIMIT 5 only ever showed the first type).
$pendingList = [];
if (!empty($schoolCode)) {
    $buckets = [];
    foreach ($verifySources as $type => $src) {
        $sql = "SELECT {$src['id']} AS record_id, s.student_name, ? AS record_type, {$src['detail']} AS activity_detail
                FROM {$src['from']}
                WHERE s.school_code = ? AND {$src['year']} = ? AND {$src['status']} = 'Pending'
                ORDER BY {$src['id']} DESC
                LIMIT 5";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssi", $type, $schoolCode, $currentYear);
        $stmt->execute();
        $buckets[$type] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
    // round-robin across the record types until 5 items are collected
    for ($i = 0; count($pendingList) < 5; $i++) {
        $added = false;
        foreach ($buckets as $rows) {
            if (isset($rows[$i]) && count($pendingList) < 5) {
                $pendingList[] = $rows[$i];
                $added = true;
            }
        }
        if (!$added) break;
    }
}

// 7. ACTIVITY CAPACITY AND ATTENDANCE COMPLETION (every activity of the school, selected academic year)
$activityStats = [];
if (!empty($schoolCode)) {
    $stmt = $conn->prepare("
        SELECT a.category, a.activity_name, a.max_capacity,
               (SELECT COUNT(*) FROM COCURRICULUM co
                  JOIN STUDENT s2 ON s2.matrix_number = co.matrix_number
                 WHERE s2.school_code = a.school_code AND co.academic_year = a.academic_year
                   AND co.category = a.category AND co.activity_name = a.activity_name
                   AND co.verification_status <> 'Rejected') AS members,
               (SELECT COUNT(DISTINCT att.activity_name) FROM ATTENDANCE att
                  JOIN COCURRICULUM co2 ON co2.cocurriculum_id = att.cocurriculum_id
                  JOIN STUDENT s3 ON s3.matrix_number = co2.matrix_number
                 WHERE s3.school_code = a.school_code AND co2.academic_year = a.academic_year
                   AND co2.category = a.category AND co2.activity_name = a.activity_name
                   AND att.activity_name LIKE 'Meeting %') AS meetings
        FROM ACTIVITY a
        WHERE a.school_code = ? AND a.academic_year = ?
        ORDER BY a.category ASC, a.activity_name ASC
    ");
    $stmt->bind_param("si", $schoolCode, $currentYear);
    $stmt->execute();
    $activityStats = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

// capacity: most crowded first
$capacityRows = array_values(array_filter($activityStats, fn($a) => (int)$a['max_capacity'] > 0));
usort($capacityRows, function ($a, $b) {
    $pa = $a['members'] / $a['max_capacity'];
    $pb = $b['members'] / $b['max_capacity'];
    return $pb <=> $pa ?: strcasecmp($a['activity_name'], $b['activity_name']);
});

// attendance: only activities that have members; the ones furthest behind first
$attendanceRows = array_values(array_filter($activityStats, fn($a) => (int)$a['members'] > 0));
usort($attendanceRows, function ($a, $b) {
    return ((int)$a['meetings'] <=> (int)$b['meetings']) ?: strcasecmp($a['activity_name'], $b['activity_name']);
});
$domainShort = ['Club' => 'Club', 'Uniform Body' => 'Uniform', 'Sport' => 'Sport'];

// Topbar badge shows the real pending count (hidden when 0)
$notificationCount = $pendingCount;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KokoTrack - Teacher Dashboard</title>
    <link rel="stylesheet" href="css/teacher-dashboard.css">
    <link rel="stylesheet" href="css/layout.css">
    <link rel="stylesheet" href="css/ui.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">

    <style>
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

        /* Horizontal bars (workload, capacity, attendance recording) */
        .chart-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(380px, 1fr)); gap: 20px; margin-bottom: 20px; }
        .bar-row { display: grid; grid-template-columns: 170px minmax(0, 1fr) 96px; gap: 12px; align-items: center; margin-bottom: 10px; font-size: 12px; color: #173B57; }
        .bar-row .bar-name { font-weight: 700; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: #173B57; text-decoration: none; }
        .bar-row .bar-name small { font-weight: 600; color: #66788A; }
        .bar-row .bar-val { text-align: right; font-weight: 700; color: #475569; white-space: nowrap; text-decoration: none; }
        a.bar-name:hover, a.bar-val:hover { color: #2A9D8F; text-decoration: underline; }
        .bar-track { display: flex; height: 16px; border-radius: 5px; overflow: hidden; background: #EEF2F6; }
        .bar-track > div, .bar-track > a { height: 100%; display: block; }
        .bar-track > a { transition: filter 0.15s ease; cursor: pointer; }
        .bar-track > a:hover { filter: brightness(0.85); }
        .bar-scroll { max-height: 330px; overflow-y: auto; padding-right: 6px; }

        /* Students needing attention */
        .risk-list { display: flex; flex-direction: column; gap: 6px; }
        .risk-row { display: grid; grid-template-columns: minmax(0, 1fr) auto auto; gap: 12px; align-items: center; padding: 9px 12px; border: 1px solid #E3E9ED; border-radius: 7px; text-decoration: none; color: #173B57; background: #FFFFFF; transition: background 0.15s ease, border-color 0.15s ease; }
        .risk-row:hover { background: #F8FAFC; border-color: #173B57; }
        .risk-name { font-size: 13px; font-weight: 700; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .risk-name small { display: block; font-size: 11px; font-weight: 600; color: #66788A; }
        .risk-score { font-size: 13px; font-weight: 800; color: #173B57; white-space: nowrap; }
        .risk-score small { font-weight: 600; color: #66788A; }
        .risk-grade { min-width: 26px; text-align: center; padding: 3px 8px; border-radius: 6px; font-size: 12px; font-weight: 800; }

        /* Clickable pending card and grade bars */
        .summary-cards { grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); }
        .kpi-link { cursor: pointer; }
        .kpi-card.kpi-risk strong { color: #B91C1C; }

        /* Search and filter row inside a card (activity capacity) */
        .viz-tools { display: flex; flex-wrap: wrap; gap: 8px; margin: 0 0 12px; }
        .viz-tools input, .viz-tools select { height: 36px; padding: 0 10px; border: 1px solid #CBD5DE; border-radius: 6px; background: #FFFFFF; color: #173B57; font-family: inherit; font-size: 12px; font-weight: 600; }
        .viz-tools input { flex: 1 1 160px; min-width: 0; }
        .viz-tools input:focus, .viz-tools select:focus { outline: none; border-color: #173B57; box-shadow: 0 0 0 3px rgba(23, 59, 87, 0.14); }
        .grade-filter { display: flex; align-items: center; gap: 8px; margin: -4px 0 10px; font-size: 12px; font-weight: 700; color: #173B57; flex-wrap: wrap; }
        .grade-filter select { padding: 5px 10px; border: 1px solid #CBD5DE; border-radius: 6px; font-size: 12px; background: #fff; color: #173B57; }
        .grade-filter a { color: #173B57; text-decoration: none; }
        .grade-filter a:hover { color: #2A9D8F; text-decoration: underline; }
        .grade-tahap-label { font-size: 8.5px; font-weight: 700; fill: #475569; }
        .kpi-link:hover { border-color: #173B57; }
        .svg-link { cursor: pointer; }
        .svg-link:hover rect { opacity: 0.85; }
        @media (max-width: 600px) { .bar-row { grid-template-columns: 110px minmax(0, 1fr) 70px; } }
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

            <!-- DASHBOARD CONTENT -->
            <div class="dashboard-content">

                <!-- PAGE HEADING -->
                <div class="page-heading">
                    <div>
                        <h1>Welcome, <?php echo htmlspecialchars($teacherName); ?></h1>
                        <p>Overview of school-wide student co-curricular activity management and performance.</p>
                    </div>

                    <div class="academic-badge">
                        <span>ACADEMIC YEAR</span>
                        <strong><?php echo $currentYear; ?></strong>
                    </div>
                </div>

                <!-- SUMMARY CARDS: what needs action first -->
                <div class="summary-cards">
                    <div class="summary-card kpi-card kpi-link" onclick="window.location.href='teacher-verification.php?tab=register&amp;status=Pending';"
                         onkeydown="if (event.key === 'Enter') { window.location.href='teacher-verification.php?tab=register&amp;status=Pending'; }"
                         role="link" tabindex="0" title="Go to the pending verifications">
                        <div class="summary-icon pending-icon"><i class="fa-solid fa-hourglass-half"></i></div>
                        <div class="summary-information">
                            <span>PENDING VERIFICATION</span>
                            <strong><?php echo $pendingCount; ?></strong>
                            <small>Records awaiting review</small>
                        </div>
                    </div>

                    <div class="summary-card kpi-card kpi-risk kpi-link" onclick="window.location.href='teacher-performance.php?year=<?php echo (int)$currentYear; ?>&amp;status=attention';"
                         onkeydown="if (event.key === 'Enter') { window.location.href='teacher-performance.php?year=<?php echo (int)$currentYear; ?>&amp;status=attention'; }"
                         role="link" tabindex="0" title="Show these students in Student Performance">
                        <div class="summary-icon pending-icon"><i class="fa-solid fa-triangle-exclamation"></i></div>
                        <div class="summary-information">
                            <span>NEEDS ATTENTION</span>
                            <strong><?php echo $atRiskTotal; ?></strong>
                            <small>Yearly score below <?php echo (int)KPM_AT_RISK_BELOW; ?> (Grade D or E)</small>
                        </div>
                    </div>

                    <div class="summary-card kpi-card">
                        <div class="summary-icon students-icon"><i class="fa-solid fa-users"></i></div>
                        <div class="summary-information">
                            <span>TOTAL STUDENTS</span>
                            <strong><?php echo $totalStudents; ?></strong>
                            <small><?php echo $gradeTotal + $gradeTL; ?> with a <?php echo (int)$currentYear; ?> result</small>
                        </div>
                    </div>

                    <div class="summary-card kpi-card">
                        <div class="summary-icon verified-icon"><i class="fa-solid fa-circle-check"></i></div>
                        <div class="summary-information">
                            <span>VERIFIED</span>
                            <strong><?php echo $verifiedCount; ?></strong>
                            <small>Records have been verified</small>
                        </div>
                    </div>
                </div>

                <!-- 1. ACT NOW: records to verify, and how the workload is spread -->
                <div class="dashboard-grid">

                    <!-- PENDING VERIFICATION -->
                    <div class="dashboard-card verification-card">
                        <div class="card-heading">
                            <div>
                                <h2>Record Verification</h2>
                                <p>Student records requiring teacher verification.</p>
                            </div>
                            <span class="pending-count"><?php echo $pendingCount; ?></span>
                        </div>

                        <div class="verification-list">
                            <?php if (count($pendingList) > 0): ?>
                                <?php foreach ($pendingList as $item): ?>
                                    <div class="verification-item">
                                        <div class="student-avatar">
                                            <?php echo strtoupper(substr($item['student_name'], 0, 1)); ?>
                                        </div>
                                        <div class="verification-information">
                                            <strong><?php echo htmlspecialchars($item['student_name']); ?></strong>
                                            <span><?php echo htmlspecialchars($item['activity_detail']); ?></span>
                                        </div>
                                        <span class="pending-label"><?php echo htmlspecialchars($item['record_type']); ?></span>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p class="no-data-msg">No pending verifications found.</p>
                            <?php endif; ?>
                        </div>

                        <div class="verification-card-footer">
                            <a href="teacher-verification.php" class="verification-button">
                                <i class="fa-solid fa-check-double"></i> Review All Records
                            </a>
                        </div>
                    </div>

                    <div class="viz-card">
                        <div class="viz-head">
                            <div>
                                <h2>Verification Workload</h2>
                                <p>Records of each type for academic year <?php echo (int)$currentYear; ?>, by status.</p>
                            </div>
                            <a href="teacher-verification.php" class="viz-link">Open Verification</a>
                        </div>

                        <?php
                        $wlColors = ['Pending' => '#F59E0B', 'Approved' => '#16A34A', 'Rejected' => '#EF4444'];
                        $wlMax = 1;
                        foreach ($workload as $wl) { $wlMax = max($wlMax, array_sum($wl)); }
                        $wlAll = 0;
                        foreach ($workload as $wl) { $wlAll += array_sum($wl); }
                        ?>
                        <?php if ($wlAll === 0): ?>
                            <p class="viz-empty">No records to verify for <?php echo (int)$currentYear; ?> yet.</p>
                        <?php else: ?>
                            <?php foreach ($workload as $type => $wl): $wlTotal = array_sum($wl); ?>
                                <div class="bar-row">
                                    <a class="bar-name" href="teacher-verification.php?tab=<?php echo urlencode($verifyTab[$type] ?? 'register'); ?>&amp;status=Pending"><?php echo htmlspecialchars($type); ?></a>
                                    <div class="bar-track">
                                        <?php foreach ($wlColors as $st => $col):
                                            if ($wl[$st] <= 0) continue;
                                            $segW = round($wl[$st] / $wlMax * 100, 2);
                                            if ($st === 'Approved'): ?>
                                                <div style="width: <?php echo $segW; ?>%; background: <?php echo $col; ?>;" title="Approved: <?php echo $wl[$st]; ?>"></div>
                                            <?php else: ?>
                                                <a href="teacher-verification.php?tab=<?php echo urlencode($verifyTab[$type] ?? 'register'); ?>&amp;status=<?php echo $st; ?>"
                                                   style="width: <?php echo $segW; ?>%; background: <?php echo $col; ?>;"
                                                   title="<?php echo $st; ?>: <?php echo $wl[$st]; ?> (click to review)"></a>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </div>
                                    <?php if ($wl['Pending'] > 0): ?>
                                        <a class="bar-val" href="teacher-verification.php?tab=<?php echo urlencode($verifyTab[$type] ?? 'register'); ?>&amp;status=Pending"><?php echo $wl['Pending']; ?> / <?php echo $wlTotal; ?> pending</a>
                                    <?php else: ?>
                                        <span class="bar-val">0 / <?php echo $wlTotal; ?> pending</span>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                            <div class="viz-legend">
                                <?php foreach ($wlColors as $st => $col): ?>
                                    <span><i style="background: <?php echo $col; ?>;"></i><?php echo $st; ?></span>
                                <?php endforeach; ?>
                            </div>
                            <p class="viz-note">Click an amber (pending) or red (rejected) part to open those records in Verification.</p>
                        <?php endif; ?>
                    </div>

                </div>

                <!-- 2. WHO NEEDS HELP: students below Grade C and early warnings -->
                <div class="chart-grid">

                    <div class="viz-card">
                        <div class="viz-head">
                            <div>
                                <h2>Students Needing Attention</h2>
                                <p>Yearly score below <?php echo (int)KPM_AT_RISK_BELOW; ?> in <?php echo (int)$currentYear; ?> (Grade D or E, below Grade C &ldquo;Good&rdquo;). Click a student to open the profile.</p>
                            </div>
                            <a href="teacher-performance.php?year=<?php echo (int)$currentYear; ?>&amp;status=attention" class="viz-link">See all <?php echo (int)$atRiskTotal; ?></a>
                        </div>

                        <?php if ($atRiskTotal === 0): ?>
                            <p class="viz-empty">No student is below the attention line (score <?php echo (int)KPM_AT_RISK_BELOW; ?>) for <?php echo (int)$currentYear; ?>.</p>
                        <?php else: ?>
                            <div class="risk-list">
                                <?php foreach ($atRisk as $rs):
                                    $rg = kpmNormaliseGrade($rs['grade']);
                                    $rc = $gradeColors[$rg] ?? '#64748B'; ?>
                                    <a class="risk-row" href="student-profile-teacher.php?matrix_number=<?php echo urlencode($rs['matrix_number']); ?>">
                                        <span class="risk-name"><?php echo htmlspecialchars($rs['student_name']); ?>
                                            <small><?php echo htmlspecialchars(classWithForm($rs)); ?> &middot; <?php echo htmlspecialchars($rs['matrix_number']); ?></small>
                                        </span>
                                        <span class="risk-score"><?php echo number_format($rs['yearly_score'], 1); ?> <small>/ 100</small></span>
                                        <span class="risk-grade" style="background: <?php echo $rc; ?>1F; color: <?php echo $rc; ?>;"><?php echo htmlspecialchars($rg ?: '-'); ?></span>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                            <?php if ($atRiskTotal > count($atRisk)): ?>
                                <p class="viz-note">Showing the lowest <?php echo count($atRisk); ?> of <?php echo $atRiskTotal; ?> students. <a href="teacher-performance.php?year=<?php echo (int)$currentYear; ?>&amp;status=attention" style="color:#173B57; font-weight:800;">Search and filter all of them</a>.</p>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>

                    <div class="viz-card">
                        <div class="viz-head">
                            <div>
                                <h2>Early Warnings</h2>
                                <p>Signs of trouble that show up before the yearly score is complete.</p>
                            </div>
                        </div>

                        <p class="viz-note" style="margin:0 0 8px; color:#173B57;">Low attendance <small>(below <?php echo (int)$lowAttPercent; ?>% present, at least <?php echo (int)$lowAttMinMeet; ?> meetings recorded)</small></p>
                        <?php if ($lowAttTotal === 0): ?>
                            <p class="viz-empty" style="padding:6px 0 12px;">No student is below <?php echo (int)$lowAttPercent; ?>% attendance so far.</p>
                        <?php else: ?>
                            <div class="risk-list">
                                <?php foreach ($lowAttendance as $la):
                                    $rate = $la['recorded'] > 0 ? round($la['present'] / $la['recorded'] * 100) : 0; ?>
                                    <a class="risk-row" style="grid-template-columns: minmax(0, 1fr) auto;" href="student-profile-teacher.php?matrix_number=<?php echo urlencode($la['matrix_number']); ?>">
                                        <span class="risk-name"><?php echo htmlspecialchars($la['student_name']); ?>
                                            <small><?php echo htmlspecialchars(classWithForm($la)); ?> &middot; <?php echo htmlspecialchars($la['matrix_number']); ?></small>
                                        </span>
                                        <span class="risk-score" style="color:#B91C1C;"><?php echo (int)$la['present']; ?> / <?php echo (int)$la['recorded']; ?> <small>present (<?php echo $rate; ?>%)</small></span>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                            <?php if ($lowAttTotal > count($lowAttendance)): ?>
                                <p class="viz-note">Showing the lowest <?php echo count($lowAttendance); ?> of <?php echo $lowAttTotal; ?> students.</p>
                            <?php endif; ?>
                        <?php endif; ?>

                        <p class="viz-note" style="margin:16px 0 8px; color:#173B57;">Score dropped <small>(<?php echo (int)$trendBase - 1; ?> to <?php echo (int)$trendBase; ?>, by <?php echo (int)$dropMinPoints; ?> marks or more)</small></p>
                        <?php if ($scoreDropTotal === 0): ?>
                            <p class="viz-empty" style="padding:6px 0 0;">No student's score fell by <?php echo (int)$dropMinPoints; ?> marks or more.</p>
                        <?php else: ?>
                            <div class="risk-list">
                                <?php foreach ($scoreDrops as $sd):
                                    $diff = (float)$sd['prev_score'] - (float)$sd['cur_score']; ?>
                                    <a class="risk-row" style="grid-template-columns: minmax(0, 1fr) auto;" href="student-profile-teacher.php?matrix_number=<?php echo urlencode($sd['matrix_number']); ?>">
                                        <span class="risk-name"><?php echo htmlspecialchars($sd['student_name']); ?>
                                            <small><?php echo htmlspecialchars(classWithForm($sd)); ?> &middot; <?php echo number_format($sd['prev_score'], 1); ?> to <?php echo number_format($sd['cur_score'], 1); ?></small>
                                        </span>
                                        <span class="risk-score" style="color:#B91C1C;">&minus;<?php echo number_format($diff, 1); ?> <small>marks</small></span>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                            <?php if ($scoreDropTotal > count($scoreDrops)): ?>
                                <p class="viz-note">Showing the biggest <?php echo count($scoreDrops); ?> of <?php echo $scoreDropTotal; ?> students.</p>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>

                </div>

                <!-- 3. HOW IS THE SCHOOL DOING: KPM grades and the GPA 5.0 overview -->
                <div class="chart-grid" id="grades">

                    <div class="viz-card">
                    <div class="viz-head">
                        <div>
                            <h2>Student Grades</h2>
                            <p>Number of students in each KPM grade for academic year <?php echo (int)$currentYear; ?><?php echo $gradeForm !== '' ? ' (' . htmlspecialchars($gradeForm) . ')' : ''; ?>. Click a bar to list those students.</p>
                        </div>
                        <a href="teacher-performance.php?year=<?php echo (int)$currentYear; ?><?php echo $gradeForm !== '' ? '&amp;form=' . urlencode($gradeForm) : ''; ?>" class="viz-link">View Ranking</a>
                    </div>

                    <?php if (!empty($formOptions)): ?>
                        <form method="get" action="teacher-dashboard.php#grades" class="grade-filter">
                            <input type="hidden" name="year" value="<?php echo (int)$currentYear; ?>">
                            <label for="gradeForm">Form</label>
                            <select name="form" id="gradeForm" onchange="this.form.submit()">
                                <option value="">All forms</option>
                                <?php foreach ($formOptions as $fo): ?>
                                    <option value="<?php echo htmlspecialchars($fo); ?>" <?php echo $fo === $gradeForm ? 'selected' : ''; ?>><?php echo htmlspecialchars($fo); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($gradeForm !== ''): ?><a href="teacher-dashboard.php?year=<?php echo (int)$currentYear; ?>#grades">Show all forms</a><?php endif; ?>
                        </form>
                    <?php endif; ?>

                    <?php if ($gradeTotal === 0): ?>
                        <p class="viz-empty">No student has a result for <?php echo (int)$currentYear; ?><?php echo $gradeForm !== '' ? ' in ' . htmlspecialchars($gradeForm) : ''; ?> yet.</p>
                    <?php else: ?>
                        <div style="display:flex; justify-content:center;">
                            <svg viewBox="0 0 500 250" style="width:100%; max-width:640px; height:auto;" role="img"
                                 aria-label="Bar chart of the number of students in each grade">
                                <?php
                                $chartTop = 30; $chartBottom = 190; $chartLeft = 50; $chartWidth = 430;
                                $slot = $chartWidth / 5; $barW = 56;
                                // horizontal guide lines with whole-number ticks
                                $ticks = ($gradeMax <= 4) ? range(0, $gradeMax) : [0, (int)ceil($gradeMax / 2), $gradeMax];
                                foreach ($ticks as $t):
                                    $ty = round($chartBottom - ($t / $gradeMax) * ($chartBottom - $chartTop), 1); ?>
                                    <line x1="<?php echo $chartLeft; ?>" y1="<?php echo $ty; ?>" x2="<?php echo $chartLeft + $chartWidth; ?>" y2="<?php echo $ty; ?>" stroke="#E2E8F0" stroke-width="1" />
                                    <text x="<?php echo $chartLeft - 8; ?>" y="<?php echo $ty + 3; ?>" text-anchor="end" font-size="10" fill="#64748B" font-weight="700"><?php echo $t; ?></text>
                                <?php endforeach; ?>

                                <?php foreach ($gradeOrder as $i => $g):
                                    $cnt = $gradeCounts[$g];
                                    $bh  = round(($cnt / $gradeMax) * ($chartBottom - $chartTop), 1);
                                    $bx  = round($chartLeft + $slot * $i + ($slot - $barW) / 2, 1);
                                    $by  = $chartBottom - $bh; ?>
                                    <a class="svg-link" href="teacher-performance.php?year=<?php echo (int)$currentYear; ?>&amp;status=<?php echo $g; ?><?php echo $gradeForm !== '' ? '&amp;form=' . urlencode($gradeForm) : ''; ?>">
                                    <rect x="<?php echo $bx; ?>" y="<?php echo $by; ?>" width="<?php echo $barW; ?>" height="<?php echo $bh; ?>" rx="5" fill="<?php echo $gradeColors[$g]; ?>">
                                        <title>Grade <?php echo $g; ?> (<?php echo htmlspecialchars($kpmBands[$g]['en']); ?>): <?php echo $cnt; ?> student(s)</title>
                                    </rect>
                                    <text x="<?php echo $bx + $barW / 2; ?>" y="<?php echo max(14, $by - 6); ?>" text-anchor="middle" font-size="12" font-weight="800" fill="#0F172A"><?php echo $cnt; ?></text>
                                    <text x="<?php echo $bx + $barW / 2; ?>" y="<?php echo $chartBottom + 18; ?>" text-anchor="middle" font-size="14" font-weight="800" fill="<?php echo $gradeColors[$g]; ?>"><?php echo $g; ?></text>
                                    <text x="<?php echo $bx + $barW / 2; ?>" y="<?php echo $chartBottom + 33; ?>" text-anchor="middle" font-size="9" font-weight="700" fill="#64748B"><?php echo $gradeRanges[$g]; ?></text>
                                    <text class="grade-tahap-label" x="<?php echo $bx + $barW / 2; ?>" y="<?php echo $chartBottom + 46; ?>" text-anchor="middle"><?php echo htmlspecialchars($kpmBands[$g]['en']); ?></text>
                                    </a>
                                <?php endforeach; ?>
                            </svg>
                        </div>
                        <p class="viz-note" style="text-align:center;">
                            <?php echo $gradeTotal; ?> student(s) graded<?php if ($gradeTL > 0): ?>, <?php echo $gradeTL; ?> not assessed (TL)<?php endif; ?><?php if ($gradeNoResult > 0): ?>, <?php echo $gradeNoResult; ?> without a result yet<?php endif; ?>.
                        </p>
                    <?php endif; ?>
                </div>

                    <!-- PERFORMANCE OVERVIEW (GPA 5.0 benchmark, restored) -->
                    <div class="dashboard-card performance-card">
                        <div class="card-heading">
                            <div>
                                <h2>Performance Overview</h2>
                                <p>School students performance distribution based on co-curricular GPA (school benchmark of 5.0, not a KPM grade).</p>
                            </div>
                            <a href="teacher-performance.php?year=<?php echo (int)$currentYear; ?>" class="view-link">View Performance</a>
                        </div>

                        <div class="performance-content">
                            <div class="donut-wrapper">
                                <div class="donut-chart" style="background: <?php
                                    if ($totalCount === 0) {
                                        echo '#E8EDF1';
                                    } else {
                                        echo "conic-gradient(#25865A 0deg {$aboveDeg}deg, #B54F4F {$aboveDeg}deg 360deg)";
                                    }
                                ?>;">
                                    <div class="donut-center">
                                        <strong><?php echo $gpaBelow5; ?></strong>
                                        <span>Below 5.0</span>
                                    </div>
                                </div>
                            </div>

                            <div class="performance-legend">
                                <div class="legend-item">
                                    <span class="legend-dot above"></span>
                                    <span>GPA 5.0 and above</span>
                                    <strong><?php echo $gpaAbove5; ?></strong>
                                </div>

                                <div class="legend-item">
                                    <span class="legend-dot below"></span>
                                    <span>GPA below 5.0</span>
                                    <strong><?php echo $gpaBelow5; ?></strong>
                                </div>

                                <?php if ($unscoredCount > 0): ?>
                                    <small class="legend-note">
                                        <?php echo $unscoredCount; ?> student(s) have no result yet and are not included.
                                    </small>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                </div>

                <!-- 4. ACTIVITY CAPACITY -->
                <div class="chart-grid" style="grid-template-columns: 1fr;">

                    <div class="viz-card">
                        <div class="viz-head">
                            <div>
                                <h2>Activity Capacity</h2>
                                <p>Registered students against the maximum of each activity.</p>
                            </div>
                        </div>

                        <?php if (empty($capacityRows)): ?>
                            <p class="viz-empty">No activities are set up for <?php echo (int)$currentYear; ?> yet.</p>
                        <?php else: ?>
                            <div class="viz-tools">
                                <input type="search" id="capSearch" placeholder="Search activity..." aria-label="Search activity">
                                <select id="capDomain" aria-label="Filter by domain">
                                    <option value="">All domains</option>
                                    <?php foreach ($domainShort as $dk => $dl): ?>
                                        <option value="<?php echo htmlspecialchars($dk); ?>"><?php echo htmlspecialchars($dl); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <select id="capLevel" aria-label="Filter by how full">
                                    <option value="">Any size</option>
                                    <option value="80">80% or more</option>
                                    <option value="100">Full</option>
                                </select>
                            </div>
                            <div class="bar-scroll" id="capList">
                                <?php foreach ($capacityRows as $ac):
                                    $members = (int)$ac['members']; $cap = (int)$ac['max_capacity'];
                                    $share = $members / $cap * 100;
                                    $col = $share >= 100 ? '#EF4444' : ($share >= 80 ? '#F97316' : '#2563EB'); ?>
                                    <div class="bar-row cap-row"
                                         data-name="<?php echo htmlspecialchars(strtolower($ac['activity_name']), ENT_QUOTES, 'UTF-8'); ?>"
                                         data-cat="<?php echo htmlspecialchars($ac['category'], ENT_QUOTES, 'UTF-8'); ?>"
                                         data-share="<?php echo round($share, 2); ?>">
                                        <span class="bar-name" title="<?php echo htmlspecialchars($ac['category'] . ' - ' . $ac['activity_name']); ?>">
                                            <?php echo htmlspecialchars($ac['activity_name']); ?> <small><?php echo htmlspecialchars($domainShort[$ac['category']] ?? $ac['category']); ?></small>
                                        </span>
                                        <div class="bar-track">
                                            <div style="width: <?php echo round(min(100, $share), 2); ?>%; background: <?php echo $col; ?>;"></div>
                                        </div>
                                        <span class="bar-val"><?php echo $members; ?> / <?php echo $cap; ?><?php echo $share >= 100 ? ' full' : ''; ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <p class="viz-empty" id="capNone" style="display:none;">No activity matches.</p>
                            <div class="viz-legend">
                                <span><i style="background:#2563EB;"></i>Below 80%</span>
                                <span><i style="background:#F97316;"></i>80% or more</span>
                                <span><i style="background:#EF4444;"></i>Full</span>
                            </div>
                        <?php endif; ?>
                    </div>

                </div>

                <!-- QUICK MANAGEMENT ACTIONS -->
                <div class="quick-section">
                    <div class="section-heading">
                        <h2>Quick Actions</h2>
                        <p>Fast navigation to key teacher tools and reports.</p>
                    </div>

                    <div class="quick-actions">
                        <a href="teacher-verification.php" class="quick-action">
                            <div class="quick-icon"><i class="fa-solid fa-clipboard-check"></i></div>
                            <div>
                                <strong>Verify Certificates</strong>
                                <span>Review pending student activity submissions</span>
                            </div>
                            <span class="arrow"><i class="fa-solid fa-chevron-right"></i></span>
                        </a>

                        <a href="teacher-performance.php" class="quick-action">
                            <div class="quick-icon"><i class="fa-solid fa-chart-line"></i></div>
                            <div>
                                <strong>Student Analytics</strong>
                                <span>Check co-curricular marks and standings</span>
                            </div>
                            <span class="arrow"><i class="fa-solid fa-chevron-right"></i></span>
                        </a>

                        <a href="teacher-profile.php" class="quick-action">
                            <div class="quick-icon"><i class="fa-solid fa-id-card"></i></div>
                            <div>
                                <strong>Teacher Profile</strong>
                                <span>View teacher details and service status</span>
                            </div>
                            <span class="arrow"><i class="fa-solid fa-chevron-right"></i></span>
                        </a>
                    </div>
                </div>

                <!-- FOOTER -->
                <footer class="footer">
                    © <?php echo date('Y'); ?> KokoTrack | PAJSK Management and Analysis System
                </footer>

            </div>

        </main>

    </div>


<script>
    // Search and filter of the activity capacity list (runs in the browser, no reload)
    (function () {
        var box = document.getElementById("capSearch");
        var dom = document.getElementById("capDomain");
        var lvl = document.getElementById("capLevel");
        var none = document.getElementById("capNone");
        var rows = document.querySelectorAll(".cap-row");
        if (!box || !rows.length) return;

        function apply() {
            var q = box.value.toLowerCase().trim();
            var cat = dom.value;
            var min = lvl.value === "" ? 0 : parseFloat(lvl.value);
            var shown = 0;
            rows.forEach(function (r) {
                var ok = (q === "" || (r.dataset.name || "").indexOf(q) !== -1)
                      && (cat === "" || r.dataset.cat === cat)
                      && (parseFloat(r.dataset.share) >= min);
                r.style.display = ok ? "" : "none";
                if (ok) shown++;
            });
            if (none) none.style.display = shown === 0 ? "" : "none";
        }
        box.addEventListener("input", apply);
        dom.addEventListener("change", apply);
        lvl.addEventListener("change", apply);
    })();
</script>
</body>
</html>