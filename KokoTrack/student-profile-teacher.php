<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'db_conn.php';
require_once __DIR__ . '/includes/pajsk_lang.php';
require_once __DIR__ . '/includes/pajsk_calculator.php';
require_once __DIR__ . '/includes/pajsk_rules.php';   // Commitment and Service can never be more than 10 marks each
require_once __DIR__ . '/includes/pajsk_viz.php';     // KPM grade bands, colours and tahap names
require_once __DIR__ . '/includes/pajsk_slip.php';    // printable result slip (shared with the student page)

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/*
 * Status given to a registration changed by a teacher.
 * 'Approved' = counted immediately (the teacher is the verifier).
 * 'Pending'  = must still be verified in the Verification page.
 */
const TEACHER_SUBMISSION_STATUS = 'Approved';

$currentPage = basename($_SERVER['PHP_SELF']);
$pageTitle   = 'STUDENT PROFILE';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

// ---------- Teacher authentication ----------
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

$stmt = $conn->prepare("
    SELECT t.staff_id, t.teacher_name, t.teacher_gender, t.position,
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

$domains = [
    'Club'         => 'Club / Kelab & Persatuan',
    'Uniform Body' => 'Uniform Body / Badan Beruniform',
    'Sport'        => 'Sport / Sukan & Permainan'
];

$year = (int)date('Y');

// ---------- Helper functions ----------
function fetchActivities(mysqli $conn, string $staffId, string $schoolCode, int $year, string $domain): array
{
    $stmt = $conn->prepare("
        SELECT a.activity_name,
               CASE WHEN adv.staff_id IS NULL THEN 0 ELSE 1 END AS is_advisor
        FROM ACTIVITY a
        LEFT JOIN ACTIVITY_ADVISOR adv
               ON adv.activity_id = a.activity_id
              AND adv.staff_id = ?
              AND adv.academic_year = a.academic_year
        WHERE a.school_code = ? AND a.academic_year = ? AND a.category = ?
        ORDER BY is_advisor DESC, a.activity_name ASC
    ");
    $stmt->bind_param("ssis", $staffId, $schoolCode, $year, $domain);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function dash($value): string
{
    return ($value === null || trim((string)$value) === '') ? '-' : h($value);
}

function statusColor(?string $status): string
{
    if ($status === 'Approved') return '#15803D';
    if ($status === 'Rejected') return '#B91C1C';
    if ($status === 'Pending')  return '#A16207';
    return '#94A3B8';
}

function enrolYearOf(string $matrix): ?int
{
    return preg_match('/(\d{4})/', $matrix, $m) ? (int)$m[1] : null;
}

function allowedYears(string $matrix): array
{
    $current = (int)date('Y');
    $enrol = enrolYearOf($matrix);
    $start = ($enrol !== null && $enrol <= $current) ? $enrol : $current - 4;
    $end   = ($enrol !== null && $enrol + 4 < $current) ? $enrol + 4 : $current;
    $years = [];
    for ($y = $start; $y <= $end; $y++) {
        $years[] = $y;
    }
    return $years ?: [$current];
}

function positionOptions(string $category, string $activityName): array
{
    $default = [
        'Chairman/Presiden', 'Deputy Chairman/Vise President', 'Secretary', 'Treasurer',
        'Asst. Secretary', 'Asst. Treasurer', 'Committee Member',
        'Participant/Active Member', 'Registered Member'
    ];

    if ($category === 'Sport') {
        return ['Team Captain', 'Asst. Team Captain', 'Secretary', 'Treasurer',
                'Committee Member', 'Participant/Active Member', 'Registered Member'];
    }
    if ($category !== 'Uniform Body') {
        return $default;
    }

    $up = strtoupper(trim($activityName));
    $tail = ['Active Member', 'Registered Member'];

    $groups = [
        [['SCHOOL YOUTH CADET', 'KRS'], array_merge(['Warrant Officer KRS I & II', 'Staff Sergeant KRS', 'Sergeant KRS', 'Corporal KRS', 'Lance Corporal KRS'], $tail)],
        [['PKBM ARMY', 'PKBM DARAT'],   array_merge(['Warrant II', 'Staff Sergeant', 'Sergeant', 'Corporal', 'Lance Corporal'], $tail)],
        [['PKBM NAVY', 'PKBM LAUT'],    array_merge(['Warrant II', 'Senior Petty Officer', 'Junior Petty Officer', 'Leading Seaman', 'Ordinary Seaman'], $tail)],
        [['PKBM AIR', 'PKBM UDARA'],    array_merge(['Warrant II', 'Flight Sergeant', 'Air Sergeant', 'Air Corporal', 'Lance Corporal'], $tail)],
        [['POLICE CADET', 'POLIS'],     array_merge(['Sub-Inspector', 'Sergeant Major', 'Sergeant', 'Corporal', 'Lance Corporal'], $tail)],
        [['JBPM', 'BOMBA'],             array_merge(['Cadet Officer', 'Staff Sergeant', 'Sergeant', 'Corporal', 'Lance Corporal'], $tail)],
        [['APM'],                       array_merge(['Senior Cadet Officer', 'Cadet Warrant Officer', 'Cadet Sergeant', 'Cadet Corporal', 'Cadet Lance Corporal'], $tail)],
        [['CADET CORR', 'KOREKSIONAL'], array_merge(['Correctional Cadet Inspector', 'Correctional Cadet Sergeant Major', 'Correctional Cadet Sergeant', 'Correctional Cadet Corporal', 'Correctional Cadet Lance Corporal'], $tail)],
        [['JPJ'],                       array_merge(['JPJ Assistant Enforcement Cadet', 'JPJ Senior Assistant Enforcement Cadet', 'JPJ Chief Assistant Enforcement Cadet', 'JPJ Enforcement Cadet Corporal', 'JPJ Enforcement Cadet Lance Corporal'], $tail)],
        [['SCOUT', 'PENGAKAP'],         array_merge(['Troop Leader', 'Assistant Troop Leader', 'Patrol Leader', 'Assistant Patrol Leader', 'Quartermaster'], $tail)],
        [['GIRL GUIDES', 'PANDU PUTERI'], ['Chairperson', 'Vice Chairperson', 'Secretary/Treasurer', 'Assistant Secretary/Assistant Treasurer', 'Committee Member', 'Active Member', 'Registered Member']],
        [['PPIM', 'PUTERI ISLAM'],      ['Mega Puteri', 'Puteri Megasari', 'Puteri Bistaria', 'Puteri Kejora', 'Puteri Saujana/Team Leader', 'Puteri Mestika/Active Member / Group Leader', 'Registered Member']],
        [['BSSM', 'BSMM'],              ['Chief Section Leader/Chairperson', 'Assistant Section Leader/Deputy Chairperson', 'Platoon Leader', 'Assistant Platoon Leader', 'Committee Member', 'Active Member–Passed First Aid Test', 'Registered Member']],
        [['SJAM', 'ST. JOHN'],          ['Adult Sergeant/Cadet Leader', 'Adult Corporal/Cadet Sergeant', 'Adult Lance Corporal/Cadet Corporal', 'Cadet Lance Corporal', 'Committee Member', 'Active Member (Passed Basic First Aid Course)', 'Registered Member']]
    ];

    foreach ($groups as $g) {
        foreach ($g[0] as $keyword) {
            if (strpos($up, $keyword) !== false) {
                return $g[1];
            }
        }
    }
    return $default;
}

function getStudent(mysqli $conn, string $matrix, string $schoolCode): ?array
{
    $stmt = $conn->prepare("SELECT matrix_number, student_name FROM STUDENT WHERE matrix_number = ? AND school_code = ? LIMIT 1");
    $stmt->bind_param("ss", $matrix, $schoolCode);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function getCocu(mysqli $conn, string $matrix, int $year, string $category): ?array
{
    $stmt = $conn->prepare("
        SELECT cocurriculum_id, activity_name, position_title, verification_status
        FROM COCURRICULUM
        WHERE matrix_number = ? AND academic_year = ? AND category = ?
        LIMIT 1
    ");
    $stmt->bind_param("sis", $matrix, $year, $category);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function countChildRows(mysqli $conn, string $table, int $cocuId): int
{
    $allowed = ['ATTENDANCE', 'COMMITMENT', 'SERVICE_CONTRIBUTION', 'PARTICIPATION', 'ACHIEVEMENT'];
    if (!in_array($table, $allowed, true)) {
        return 0;
    }
    $stmt = $conn->prepare("SELECT COUNT(*) FROM $table WHERE cocurriculum_id = ?");
    $stmt->bind_param("i", $cocuId);
    $stmt->execute();
    $n = (int)$stmt->get_result()->fetch_row()[0];
    $stmt->close();
    return $n;
}

function loadDomainInfo(mysqli $conn, string $matrix, int $year): array
{
    $info = ['Club' => null, 'Uniform Body' => null, 'Sport' => null];

    $stmt = $conn->prepare("
        SELECT cocurriculum_id, category, activity_name, position_title, position_score,
               verification_status, position_verification_status
        FROM COCURRICULUM
        WHERE matrix_number = ? AND academic_year = ?
    ");
    $stmt->bind_param("si", $matrix, $year);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($rows as $r) {
        $cid = (int)$r['cocurriculum_id'];
        $d = [
            'activity'         => $r['activity_name'],
            'position'         => (($r['verification_status'] ?? '') === 'Approved'
                                   && ($r['position_verification_status'] ?? '') === 'Approved'
                                   && trim((string)$r['position_title']) !== '') ? $r['position_title'] : null,
            'position_score'   => $r['position_score'],
            'part_level'       => null,
            'part_score'       => null,
            'commitments'      => [],
            'commit_total'     => 0.0,
            'services'         => [],
            'service_total'    => 0.0,
            'attendance'       => 0,
            'attendance_score' => 0,
            'achievement'      => null,
            'ach_rank'         => null,
            'ach_level'        => null,
            'ach_score'        => null
        ];

        $q = $conn->prepare("SELECT participation_level, participation_score FROM PARTICIPATION WHERE cocurriculum_id = ? AND verification_status = 'Approved' ORDER BY participation_score DESC LIMIT 1");
        $q->bind_param("i", $cid);
        $q->execute();
        $p = $q->get_result()->fetch_assoc();
        $q->close();
        if ($p) {
            $d['part_level'] = $p['participation_level'];
            $d['part_score'] = $p['participation_score'];
        }

        $q = $conn->prepare("SELECT commitment_type, commitment_score FROM COMMITMENT WHERE cocurriculum_id = ?");
        $q->bind_param("i", $cid);
        $q->execute();
        foreach ($q->get_result()->fetch_all(MYSQLI_ASSOC) as $c) {
            $d['commitments'][] = ['label' => $c['commitment_type'], 'score' => $c['commitment_score']];
            $d['commit_total'] += (float)$c['commitment_score'];
        }
        $q->close();
        $d['commit_total'] = min(10.0, $d['commit_total']);

        $q = $conn->prepare("SELECT contribution_type, contribution_score FROM SERVICE_CONTRIBUTION WHERE cocurriculum_id = ?");
        $q->bind_param("i", $cid);
        $q->execute();
        foreach ($q->get_result()->fetch_all(MYSQLI_ASSOC) as $s) {
            $d['services'][] = ['label' => $s['contribution_type'], 'score' => $s['contribution_score']];
            $d['service_total'] += (float)$s['contribution_score'];
        }
        $q->close();
        $d['service_total'] = min(10.0, $d['service_total']);

        $q = $conn->prepare("SELECT COUNT(*) FROM ATTENDANCE WHERE cocurriculum_id = ? AND verification_status = 'Approved' AND attendance_status = 'Present'");
        $q->bind_param("i", $cid);
        $q->execute();
        $d['attendance'] = (int)$q->get_result()->fetch_row()[0];
        $q->close();
        $d['attendance_score'] = calculateAttendanceScore($d['attendance']);

        $q = $conn->prepare("SELECT participation_level, participation_rank, participation_score FROM ACHIEVEMENT WHERE cocurriculum_id = ? AND verification_status = 'Approved' ORDER BY participation_score DESC LIMIT 1");
        $q->bind_param("i", $cid);
        $q->execute();
        $a = $q->get_result()->fetch_assoc();
        $q->close();
        if ($a) {
            $d['achievement'] = $a['participation_rank'] . ' [' . $a['participation_level'] . ']';
            $d['ach_rank'] = $a['participation_rank'];
            $d['ach_level'] = $a['participation_level'];
            $d['ach_score'] = $a['participation_score'];
        }

        $info[$r['category']] = $d;
    }
    return $info;
}

function actionReassign(mysqli $conn, string $matrix, int $year, string $staffId, string $schoolCode, bool &$inTransaction): string
{
    $cat = $_POST['category'] ?? '';
    if (!in_array($cat, ['Club', 'Uniform Body', 'Sport'], true)) {
        throw new RuntimeException('Invalid domain.');
    }

    $existing = getCocu($conn, $matrix, $year, $cat);
    if (!$existing) {
        throw new RuntimeException('This domain is not registered yet. Register it in Submit Form first.');
    }

    $activity = trim($_POST['activity_name'] ?? '');
    $position = trim($_POST['position_title'] ?? '');
    $confirm  = isset($_POST['confirm_reassign']);

    $stmt = $conn->prepare("SELECT max_capacity FROM ACTIVITY WHERE school_code = ? AND academic_year = ? AND category = ? AND activity_name = ?");
    $stmt->bind_param("siss", $schoolCode, $year, $cat, $activity);
    $stmt->execute();
    $act = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$act) {
        throw new RuntimeException('Please select a valid activity.');
    }
    if (!in_array($position, positionOptions($cat, $activity), true)) {
        throw new RuntimeException('Please select a valid position.');
    }

    $stmt = $conn->prepare("
        SELECT COUNT(*)
        FROM COCURRICULUM co
        JOIN STUDENT s2 ON s2.matrix_number = co.matrix_number
        WHERE s2.school_code = ? AND co.academic_year = ? AND co.category = ?
          AND co.activity_name = ? AND co.matrix_number <> ?
    ");
    $stmt->bind_param("sisss", $schoolCode, $year, $cat, $activity, $matrix);
    $stmt->execute();
    $members = (int)$stmt->get_result()->fetch_row()[0];
    $stmt->close();
    if ($members >= (int)$act['max_capacity']) {
        throw new RuntimeException('This activity is full (' . $members . '/' . (int)$act['max_capacity'] . ').');
    }

    $cid = (int)$existing['cocurriculum_id'];
    $changedActivity = ($existing['activity_name'] !== $activity);
    $childTables = ['ATTENDANCE', 'COMMITMENT', 'SERVICE_CONTRIBUTION', 'PARTICIPATION', 'ACHIEVEMENT'];

    if ($changedActivity && !$confirm) {
        $n = 0;
        foreach ($childTables as $table) {
            $n += countChildRows($conn, $table, $cid);
        }
        if ($n > 0) {
            throw new RuntimeException('Changing the activity clears existing attendance, commitment, service, participation, and achievement records. Tick the confirmation box to continue.');
        }
    }

    $score   = min(10.0, (float)getJawatanScore($position, $cat === 'Uniform Body' ? $activity : ''));
    $vStatus = TEACHER_SUBMISSION_STATUS;
    $vBy     = ($vStatus === 'Approved') ? $staffId : null;
    $vDate   = ($vStatus === 'Approved') ? date('Y-m-d') : null;

    $conn->begin_transaction();
    $inTransaction = true;

    if ($changedActivity) {
        foreach ($childTables as $table) {
            $del = $conn->prepare("DELETE FROM $table WHERE cocurriculum_id = ?");
            $del->bind_param("i", $cid);
            $del->execute();
            $del->close();
        }
    }

    $upd = $conn->prepare("
        UPDATE COCURRICULUM
        SET activity_name = ?, position_title = ?, position_score = ?,
            verification_status = ?, verified_by = ?, verified_date = ?, verification_note = NULL,
            position_verification_status = ?, position_verification_note = NULL
        WHERE cocurriculum_id = ?
    ");
    $upd->bind_param("ssdssssi", $activity, $position, $score, $vStatus, $vBy, $vDate, $vStatus, $cid);
    $upd->execute();
    $upd->close();

    recalculateResultForStudent($conn, $matrix, $year);
    $conn->commit();
    $inTransaction = false;

    return $changedActivity ? "{$cat} reassigned to {$activity}." : "{$cat} position updated.";
}

function actionSaveEvaluation(mysqli $conn, string $matrix, int $year, bool &$inTransaction): string
{
    $cocuId = (int)($_POST['cocurriculum_id'] ?? 0);

    $stmt = $conn->prepare("SELECT cocurriculum_id FROM COCURRICULUM WHERE cocurriculum_id = ? AND matrix_number = ? AND academic_year = ? LIMIT 1");
    $stmt->bind_param("isi", $cocuId, $matrix, $year);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        throw new RuntimeException('Co-curricular record not found for this student.');
    }

    $postedCommitments = is_array($_POST['commitments'] ?? null) ? $_POST['commitments'] : [];
    $commitments = [];
    foreach ($postedCommitments as $aspect) {
        if (is_string($aspect) && isset(PAJSK_COMMITMENT_MATRIX[$aspect]) && !in_array($aspect, $commitments, true)) {
            $commitments[] = $aspect;
        }
    }
    $commitments = array_slice($commitments, 0, 4);

    $postedServices = is_array($_POST['service_contribution'] ?? null) ? $_POST['service_contribution'] : [];
    $services = [];
    foreach ($postedServices as $item) {
        if (is_string($item) && isset(PAJSK_SERVICE_CONTRIBUTION_MATRIX[$item]) && !in_array($item, $services, true)) {
            $services[] = $item;
        }
    }
    $services = array_slice($services, 0, 2);

    // Commitment and Service Contribution are each worth 10 marks at most
    pajskAssertTeacherMarksWithinMax($commitments, $services);

    $conn->begin_transaction();
    $inTransaction = true;

    $del = $conn->prepare("DELETE FROM COMMITMENT WHERE cocurriculum_id = ?");
    $del->bind_param("i", $cocuId);
    $del->execute();
    $del->close();

    $ins = $conn->prepare("INSERT INTO COMMITMENT (cocurriculum_id, commitment_type, commitment_score) VALUES (?, ?, ?)");
    foreach ($commitments as $aspect) {
        $itemScore = (float)PAJSK_COMMITMENT_MATRIX[$aspect];
        $ins->bind_param("isd", $cocuId, $aspect, $itemScore);
        $ins->execute();
    }
    $ins->close();

    $del = $conn->prepare("DELETE FROM SERVICE_CONTRIBUTION WHERE cocurriculum_id = ?");
    $del->bind_param("i", $cocuId);
    $del->execute();
    $del->close();

    $ins = $conn->prepare("INSERT INTO SERVICE_CONTRIBUTION (cocurriculum_id, contribution_type, contribution_score) VALUES (?, ?, ?)");
    foreach ($services as $item) {
        $serviceScore = (float)getServiceContributionScore($item);
        $ins->bind_param("isd", $cocuId, $item, $serviceScore);
        $ins->execute();
    }
    $ins->close();

    recalculateResultForStudent($conn, $matrix, $year);
    $conn->commit();
    $inTransaction = false;

    return "Evaluation saved. The PAJSK result is updated once all three domains are approved.";
}

$flashMessage = $_SESSION['flash_message'] ?? '';
$flashError   = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_message'], $_SESSION['flash_error']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action  = $_POST['action'] ?? '';
    $pMatrix = trim($_POST['matrix_number'] ?? '');
    $pYear   = (int)($_POST['year'] ?? date('Y'));
    $token   = (string)($_POST['csrf_token'] ?? '');

    $redirect = $currentPage . "?matrix_number=" . urlencode($pMatrix) . "&year=" . $pYear . "#manage";
    $stu = getStudent($conn, $pMatrix, $schoolCode);

    if (!hash_equals($csrfToken, $token)) {
        $_SESSION['flash_error'] = "Invalid security token. Please refresh the page and try again.";
    } elseif (!$stu) {
        $_SESSION['flash_error'] = "Student not found in your school.";
    } elseif ($pYear !== (int)date('Y')) {
        $_SESSION['flash_error'] = "Teachers can only change the current academic year (" . (int)date('Y') . ").";
    } elseif (!in_array($pYear, allowedYears($pMatrix), true)) {
        $_SESSION['flash_error'] = "Invalid academic year for this student.";
    } else {
        $inTransaction = false;
        try {
            if ($action === 'save_reassign') {
                $msg = actionReassign($conn, $pMatrix, $pYear, $staffId, $schoolCode, $inTransaction);
            } elseif ($action === 'save_evaluation') {
                $msg = actionSaveEvaluation($conn, $pMatrix, $pYear, $inTransaction);
            } else {
                throw new RuntimeException('Unknown action.');
            }
            $_SESSION['flash_message'] = $msg;
        } catch (RuntimeException $e) {
            if ($inTransaction) {
                try { $conn->rollback(); } catch (Throwable $r) {}
            }
            $_SESSION['flash_error'] = $e->getMessage();
        } catch (Throwable $e) {
            if ($inTransaction) {
                try { $conn->rollback(); } catch (Throwable $r) {}
            }
            $_SESSION['flash_error'] = "Could not save. Please try again.";
        }
    }

    header("Location: " . $redirect);
    exit();
}

$q           = trim($_GET['q'] ?? '');
$matrixParam = trim($_GET['matrix_number'] ?? '');

$student = null;
$error   = '';

if ($matrixParam !== '') {
    $stmt = $conn->prepare("
        SELECT s.matrix_number, s.student_name, s.student_ic, s.student_phone, s.student_dob,
               s.student_gender, s.emergency_ctc_name, s.emergency_ctc_phone, s.school_code,
               u.email_address, sch.school_name
        FROM STUDENT s
        JOIN SCHOOL sch ON sch.school_code = s.school_code
        LEFT JOIN USER u ON u.username = s.username
        WHERE s.matrix_number = ? AND s.school_code = ?
        LIMIT 1
    ");
    $stmt->bind_param("ss", $matrixParam, $schoolCode);
    $stmt->execute();
    $student = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$student) {
        $error = "Student not found in your school.";
    }
}

// Domain & activity filter parameters
// '' = all domains (the default), otherwise Club / Uniform Body / Sport
$domain = (string)($_GET['domain'] ?? '');
if ($domain !== '' && !isset($domains[$domain])) {
    $domain = '';
}
$activity       = ($domain === '') ? '' : trim($_GET['activity'] ?? '');
$activitiesList = ($domain === '') ? [] : fetchActivities($conn, $staffId, $schoolCode, $year, $domain);

$searchResults = [];
if (!$student) {
    $like     = '%' . addcslashes($q, '%_\\') . '%';
    $joinType = ($domain !== '' || $activity !== '') ? 'JOIN' : 'LEFT JOIN';

    $stmt = $conn->prepare("
        SELECT s.matrix_number, s.student_name, s.student_ic,
               (SELECT CONCAT(c.class_name, ' (', c.form_level, ')')
                FROM STUDENT_CLASS sc
                JOIN CLASS_ASSIGNED ca ON ca.assign_id = sc.assign_id
                JOIN CLASS c ON c.class_id = ca.class_id
                WHERE sc.matrix_number = s.matrix_number
                ORDER BY ca.academic_year DESC
                LIMIT 1) AS latest_class
        FROM STUDENT s
        {$joinType} COCURRICULUM co ON co.matrix_number = s.matrix_number AND co.academic_year = ?
             " . ($domain !== '' ? " AND co.category = ?" : "") . "
        WHERE s.school_code = ?
          AND (s.student_name LIKE ? OR s.matrix_number LIKE ?)
          " . ($activity !== '' ? " AND co.activity_name = ?" : "") . "
        GROUP BY s.matrix_number, s.student_name, s.student_ic
        ORDER BY s.student_name ASC
        LIMIT 30
    ");
    $types  = 'i' . ($domain !== '' ? 's' : '') . 'sss' . ($activity !== '' ? 's' : '');
    $params = [$year];
    if ($domain !== '') {
        $params[] = $domain;
    }
    array_push($params, $schoolCode, $like, $like);
    if ($activity !== '') {
        $params[] = $activity;
    }
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $searchResults = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

$classHistory = [];
$results      = [];
$enrolYear    = null;
$latestClass  = null;

$resultYears = [];
$ry          = 0;
$report      = null;
$historyRows = [];

$manage      = [];
$activities  = [];
$positionMap = [];

if ($student) {
    $matrix    = $student['matrix_number'];
    $enrolYear = enrolYearOf($matrix);

    if (function_exists('recalculateResultForStudent')) {
        recalculateResultForStudent($conn, $matrix, (int)date('Y'));
    }

    $stmt = $conn->prepare("
        SELECT ca.academic_year, c.class_name, c.form_level
        FROM STUDENT_CLASS sc
        JOIN CLASS_ASSIGNED ca ON ca.assign_id = sc.assign_id
        JOIN CLASS c ON c.class_id = ca.class_id
        WHERE sc.matrix_number = ?
        ORDER BY ca.academic_year ASC
    ");
    $stmt->bind_param("s", $matrix);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $classHistory[(int)$r['academic_year']] = $r;
    }
    $stmt->close();

    if (!empty($classHistory)) {
        $lastKey = max(array_keys($classHistory));
        $latestClass = $classHistory[$lastKey];
        $latestClass['academic_year'] = $lastKey;
    }

    $stmt = $conn->prepare("SELECT * FROM RESULT WHERE matrix_number = ? ORDER BY academic_year ASC");
    $stmt->bind_param("s", $matrix);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $results[(int)$r['academic_year']] = $r;
        $historyRows[] = $r;
    }
    $stmt->close();

    $resultYears = array_reverse(array_keys($results));

    $isForm5 = false;
    foreach ($classHistory as $ch) {
        if (strcasecmp(pajskFormatFormLevel($ch['form_level'] ?? ''), 'Form 5') === 0) {
            $isForm5 = true;
            break;
        }
    }
    if (!$isForm5) {
        foreach ($results as $rr) {
            if (strcasecmp(pajskFormatFormLevel($rr['form_level'] ?? ''), 'Form 5') === 0) {
                $isForm5 = true;
                break;
            }
        }
    }
    if (!$isForm5 && function_exists('getStudentFormLevel')) {
        if (strcasecmp(pajskFormatFormLevel(getStudentFormLevel($conn, $matrix, (int)date('Y'))), 'Form 5') === 0) {
            $isForm5 = true;
        }
    }

    $ryParam       = trim((string)($_GET['ry'] ?? ''));
    $isOverallView = $isForm5 && ($ryParam === 'overall' || $ryParam === '');

    if (!empty($resultYears)) {
        $ry = ($ryParam !== '' && $ryParam !== 'overall') ? (int)$ryParam : $resultYears[0];
        if (!isset($results[$ry])) {
            $ry = $resultYears[0];
        }

        $domainInfo = loadDomainInfo($conn, $matrix, $ry);

        $stmt = $conn->prepare("
            SELECT element_type, description, extra_score
            FROM EXTRACURRICULUM
            WHERE matrix_number = ? AND academic_year = ? AND verification_status = 'Approved'
            ORDER BY extra_score DESC
        ");
        $stmt->bind_param("si", $matrix, $ry);
        $stmt->execute();
        $extraItems = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $report = [
            'result' => $results[$ry],
            'domain' => $domainInfo,
            'extra'  => $extraItems,
            'class'  => $classHistory[$ry]['class_name'] ?? '-'
        ];
    }

    // ---------- Charts: score over the years, and this student compared with the same form ----------
    $trendRows = [];
    foreach ($results as $y => $rr) {
        $fm = preg_match('/[1-5]/', (string)$rr['form_level'], $fmm) ? (int)$fmm[0] : 0;
        if ($enrolYear) {
            $calc = (int)$y - $enrolYear + 1;
            if ($calc >= 1 && $calc <= 5) {
                $fm = $calc;
            }
        }
        $trendRows[] = [
            'year'  => (int)$y,
            'form'  => $fm,
            'gpa'   => (float)$rr['gpa'],
            'cgpa'  => (float)$rr['cgpa'],
            'grade' => strtoupper(trim((string)$rr['grade']))
        ];
    }

    $formAvg      = null;
    $formAvgLabel = '';
    if ($ry && isset($classHistory[$ry])) {
        $formAvgLabel = (string)$classHistory[$ry]['form_level'];
        $stmt = $conn->prepare("
            SELECT COUNT(*) AS n,
                   AVG(r.club_score) AS club, AVG(r.uniform_score) AS uniform, AVG(r.sport_score) AS sport,
                   AVG(r.extra_score) AS extra, AVG(r.gpa) AS gpa
            FROM RESULT r
            JOIN STUDENT s ON s.matrix_number = r.matrix_number
            JOIN STUDENT_CLASS sc ON sc.matrix_number = s.matrix_number
            JOIN CLASS_ASSIGNED ca ON ca.assign_id = sc.assign_id AND ca.academic_year = r.academic_year
            JOIN CLASS c ON c.class_id = ca.class_id
            WHERE s.school_code = ? AND r.academic_year = ? AND c.form_level = ?
        ");
        $stmt->bind_param("sis", $schoolCode, $ry, $formAvgLabel);
        $stmt->execute();
        $fa = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($fa && (int)$fa['n'] > 0) {
            $formAvg = $fa;
        }
    }

    $currentYear = (int)date('Y');
    $year        = $currentYear;

    // ---------- Early warnings for this student (same rules as the teacher dashboard) ----------
    $warnLowAttPercent = 60;
    $warnMinMeetings   = 3;
    $warnDropMarks     = 10;
    $domainAtt         = [];

    $stmt = $conn->prepare("
        SELECT co.category, co.activity_name, co.verification_status,
               COUNT(a.attendance_id) AS recorded,
               COALESCE(SUM(a.attendance_status = 'Present'), 0) AS present
        FROM COCURRICULUM co
        LEFT JOIN ATTENDANCE a ON a.cocurriculum_id = co.cocurriculum_id AND a.activity_name LIKE 'Meeting %'
        WHERE co.matrix_number = ? AND co.academic_year = ?
        GROUP BY co.cocurriculum_id, co.category, co.activity_name, co.verification_status
        ORDER BY FIELD(co.category, 'Club', 'Uniform Body', 'Sport')
    ");
    $stmt->bind_param("si", $matrix, $currentYear);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $attRow) {
        if (!isset($domainAtt[$attRow['category']])) {
            $domainAtt[$attRow['category']] = $attRow;
        }
    }
    $stmt->close();

    $profileWarnings  = [];
    $totRec           = 0;
    $totPres          = 0;
    $approvedWithRec  = 0;
    $lowestCat        = null;
    $lowestRate       = 2.0;

    foreach ($domainAtt as $attCat => $attRow) {
        if ($attRow['verification_status'] !== 'Approved' || (int)$attRow['recorded'] <= 0) {
            continue;
        }
        $approvedWithRec++;
        $totRec  += (int)$attRow['recorded'];
        $totPres += (int)$attRow['present'];
        $rateHere = (int)$attRow['present'] / (int)$attRow['recorded'];
        if ($rateHere < $lowestRate) {
            $lowestRate = $rateHere;
            $lowestCat  = $attCat;
        }
    }
    if ($totRec >= $warnMinMeetings && ($totPres / $totRec) < ($warnLowAttPercent / 100)) {
        $txt = $totPres . ' of ' . $totRec . ' recorded meetings attended (' . round($totPres / $totRec * 100) . '%) in ' . $currentYear . '.';
        if ($lowestCat !== null && $approvedWithRec > 1) {
            $txt .= ' Lowest: ' . $lowestCat . ' (' . (int)$domainAtt[$lowestCat]['present'] . ' of ' . (int)$domainAtt[$lowestCat]['recorded'] . ').';
        }
        $profileWarnings[] = ['title' => 'Low attendance', 'text' => $txt];
    }

    $baseYear = $currentYear - 1;
    if (isset($results[$baseYear], $results[$baseYear - 1])) {
        $dropAmt = (float)$results[$baseYear - 1]['gpa'] - (float)$results[$baseYear]['gpa'];
        if ($dropAmt >= $warnDropMarks) {
            $profileWarnings[] = [
                'title' => 'Score dropped',
                'text'  => 'Yearly score fell from ' . number_format((float)$results[$baseYear - 1]['gpa'], 1) . ' (' . ($baseYear - 1) . ') to '
                         . number_format((float)$results[$baseYear]['gpa'], 1) . ' (' . $baseYear . '), down ' . number_format($dropAmt, 1) . ' marks.'
            ];
        }
    }

    $stmt = $conn->prepare("
        SELECT cocurriculum_id, category, activity_name, position_title, verification_status
        FROM COCURRICULUM
        WHERE matrix_number = ? AND academic_year = ?
    ");
    $stmt->bind_param("si", $matrix, $year);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $manage[$r['category']] = $r;
    }
    $stmt->close();

    foreach ($manage as $cat => $rec) {
        $cid = (int)$rec['cocurriculum_id'];

        $stmt = $conn->prepare("SELECT commitment_type, commitment_score FROM COMMITMENT WHERE cocurriculum_id = ?");
        $stmt->bind_param("i", $cid);
        $stmt->execute();
        $manage[$cat]['commitments'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $stmt = $conn->prepare("SELECT contribution_type, contribution_score FROM SERVICE_CONTRIBUTION WHERE cocurriculum_id = ?");
        $stmt->bind_param("i", $cid);
        $stmt->execute();
        $manage[$cat]['services'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $manage[$cat]['n_attendance']    = countChildRows($conn, 'ATTENDANCE', $cid);
        $manage[$cat]['n_commitment']    = count($manage[$cat]['commitments']);
        $manage[$cat]['n_service']       = count($manage[$cat]['services']);
        $manage[$cat]['n_participation'] = countChildRows($conn, 'PARTICIPATION', $cid);
        $manage[$cat]['n_achievement']   = countChildRows($conn, 'ACHIEVEMENT', $cid);
    }

    $stmt = $conn->prepare("
        SELECT a.category, a.activity_name, a.max_capacity,
               (SELECT COUNT(*) FROM COCURRICULUM co
                  JOIN STUDENT s2 ON s2.matrix_number = co.matrix_number
                 WHERE s2.school_code = a.school_code AND co.academic_year = a.academic_year
                   AND co.category = a.category AND co.activity_name = a.activity_name) AS members
        FROM ACTIVITY a
        WHERE a.school_code = ? AND a.academic_year = ?
        ORDER BY a.category, a.activity_name
    ");
    $stmt->bind_param("si", $schoolCode, $year);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $activities[$r['category']][] = $r;
        $positionMap[$r['category']][$r['activity_name']] = positionOptions($r['category'], $r['activity_name']);
    }
    $stmt->close();
}

// Official-style result serial number: KT/PAJSK/<scope>/<school>/<8-digit number>-<check>
if (!function_exists('pajskSerialNumber')) {
    function pajskSerialNumber(string $schoolCode, string $matrix, string $scope): string
    {
        $school = preg_replace('/[^A-Z0-9]/', '', strtoupper($schoolCode));
        if ($school === '') { $school = 'SCH'; }
        $scopeLabel = ($scope === 'OVR') ? 'F1-5' : $scope;
        $digest = hash('sha256', strtoupper($schoolCode) . '|' . strtoupper($matrix) . '|' . $scope . '|PAJSK');
        $number = sprintf('%08d', hexdec(substr($digest, 0, 7)) % 100000000);
        $body   = "KT/PAJSK/{$scopeLabel}/{$school}/{$number}";
        $check  = strtoupper(substr(hash('crc32b', $body), 0, 2));
        return "{$body}-{$check}";
    }
}

function profileUrl(string $matrix, array $extra = []): string
{
    global $currentPage;
    return $currentPage . '?' . http_build_query(array_merge(['matrix_number' => $matrix], $extra));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KokoTrack - Student Profile</title>
    <link rel="stylesheet" href="css/teacher-profile.css">
    <link rel="stylesheet" href="css/layout.css">
    <link rel="stylesheet" href="css/ui.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <style>
        .filter-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 14px; margin-bottom: 14px; }
        .filter-grid label { display: block; margin-bottom: 6px; color: var(--muted); font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.3px; }
        .filter-grid select { width: 100%; }
        .filter-note { margin-top: 10px; display: block; color: var(--muted); font-size: 12px; }
        .status-dropdown { height: 38px; padding: 0 32px 0 14px; border: 1px solid #CBD5DE; border-radius: 6px; background: #FFFFFF;
                           color: #173B57; font-size: 13px; font-weight: 600; outline: none; cursor: pointer; }
        .status-dropdown:focus { border-color: #173B57; }

        .spaced { margin-bottom: 18px; }
        .table-scroll { overflow-x: auto; }

        .sp-search { display: flex; gap: 10px; margin-bottom: 14px; }
        .sp-search input { flex: 1; height: 38px; padding: 0 14px; border: 1px solid #CBD5DE; border-radius: 6px;
                           font-size: 13px; color: var(--ink); outline: none; }
        .sp-search input:focus { border-color: #173B57; box-shadow: 0 0 0 3px rgba(23, 59, 87, 0.14); }

        .sp-btn { height: 38px; padding: 0 18px; border: none; border-radius: 6px; background: #173B57; color: #FFFFFF;
                  font-size: 12px; font-weight: 700; letter-spacing: 0.4px; cursor: pointer; text-decoration: none;
                  display: inline-flex; align-items: center; justify-content: center; gap: 6px; }
        .sp-btn:hover { background: #2A9D8F; }
        .sp-btn.light { background: #EAF2FF; color: #173B57; }
        .sp-btn.light:hover { background: #DCE9FF; color: #2A9D8F; }

        .sp-note { margin-top: 10px; color: var(--muted); font-size: 12px; }
        .sp-note.flush { margin: 0; }
        .sp-note.gap { margin-top: 14px; }
        .sp-table { width: 100%; border-collapse: collapse; }
        .sp-table th { padding: 10px 12px; border-bottom: 2px solid var(--line); background: var(--soft); color: var(--muted);
                       font-size: 11px; font-weight: 700; text-align: left; text-transform: uppercase; letter-spacing: 0.4px; }
        .sp-table td { padding: 11px 12px; border-bottom: 1px solid #E8EDF1; font-size: 13px; }
        .sp-table tbody tr:hover td { background: #FAFCFD; }
        .sp-empty { padding: 26px; color: var(--muted); font-size: 13px; text-align: center; }
        .sp-actions { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 16px; }
        .section-heading { margin: 26px 0 14px; color: var(--ink); font-size: 14px; font-weight: 700; }

        .quick-nav { position: sticky; top: 0; z-index: 99; display: flex; gap: 8px; align-items: center; flex-wrap: wrap;
                     margin-bottom: 20px; padding: 10px 14px; background: #FFFFFF; border: 1px solid var(--line); border-radius: 8px; }
        .quick-label { margin-right: 4px; color: var(--muted); font-size: 12px; font-weight: 700; }
        .quick-nav a { display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border-radius: 6px;
                       background: var(--soft); border: 1px solid var(--line); color: var(--ink);
                       font-size: 12px; font-weight: 700; text-decoration: none; }
        .quick-nav a:hover { background: #2A9D8F; border-color: #2A9D8F; color: #FFFFFF; }
        .quick-nav a.quick-back { margin-left: auto; }

        .domain-tabs { display: flex; gap: 4px; margin-bottom: 16px; border-bottom: 1px solid var(--line); flex-wrap: wrap; }
        .domain-tab-btn { padding: 10px 14px; margin-bottom: -1px; border: none; border-bottom: 2px solid transparent;
                          background: transparent; color: var(--muted); font-size: 12px; font-weight: 700; cursor: pointer; }
        .domain-tab-btn:hover { color: #2A9D8F; }
        .domain-tab-btn.active { color: #173B57; border-bottom-color: #173B57; }
        .domain-tab-pane { display: none; }
        .domain-tab-pane.active { display: block; }

        .manage-intro { margin-bottom: 16px; }
        .manage-card { margin-bottom: 18px; overflow: hidden; background: #FFFFFF; border: 1px solid var(--line); border-radius: 8px; }
        .manage-head { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;
                       padding: 14px 20px; background: var(--soft); border-bottom: 1px solid var(--line); }
        .manage-head h3 { color: var(--ink); font-size: 14px; font-weight: 700; }
        .manage-head small { display: block; margin-top: 3px; color: var(--muted); font-size: 12px; }
        .head-badges { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
        .status-chip { padding: 4px 12px; border-radius: 20px; background: #FFFFFF; border: 1px solid var(--line); font-size: 11px; font-weight: 700; }
        .manage-body { padding: 18px 20px; }
        .manage-block { margin-bottom: 14px; padding: 14px 16px; background: var(--soft); border: 1px solid var(--line); border-radius: 8px; }
        .manage-block:last-child { margin-bottom: 0; }
        .block-title { margin-bottom: 10px; color: var(--ink); font-size: 13px; font-weight: 700; }
        .f-label { display: block; margin: 10px 0 6px; color: var(--muted); font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.3px; }
        .f-label.first { margin-top: 0; }
        .f-select { width: 100%; height: 38px; padding: 0 12px; border: 1px solid #CBD5DE; border-radius: 6px;
                    background: #FFFFFF; color: var(--ink); font-size: 13px; }
        .f-select:focus { border-color: #173B57; box-shadow: 0 0 0 3px rgba(23, 59, 87, 0.14); outline: none; }
        .two-col { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .confirm-box { margin-top: 10px; padding: 8px 10px; background: #FEF9C3; border-radius: 6px; font-size: 12px; color: #A16207; }
        .confirm-box label { display: flex; gap: 8px; align-items: flex-start; cursor: pointer; }
        .eval-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 8px; }
        .eval-check { display: flex; align-items: center; gap: 8px; padding: 6px 9px; border: 1px solid var(--line); border-radius: 6px;
                      background: #FFFFFF; color: var(--ink); font-size: 12px; cursor: pointer; }
        .eval-check.disabled { opacity: 0.45; cursor: not-allowed; }
        .eval-check.saved { background: #DCFCE7; border-color: #86EFAC; color: #15803D; font-weight: 700; }
        .eval-check.changed { background: #EAF2FF; border-color: #93C5FD; color: #1D4ED8; }
        .eval-foot { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; margin-top: 14px; }
        .eval-current { color: var(--muted); font-size: 12px; }
        .eval-status-row { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 12px; }
        .eval-badge { display: inline-block; padding: 4px 12px; border-radius: 14px; font-size: 11px; font-weight: 700; }
        .eval-badge.done { background: #DCFCE7; color: #15803D; }
        .eval-badge.none { background: #F1F5F9; color: #64748B; }
        .unsaved-note { display: none; color: #173B57; font-size: 12px; font-weight: 700; }

        .kpm-controls { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 16px; }
        .kpm-tabs { display: flex; gap: 8px; flex-wrap: wrap; }
        .kpm-tab { padding: 8px 16px; border-radius: 6px; border: 1px solid #CBD5DE; background: #FFFFFF; color: var(--ink);
                   font-size: 12px; font-weight: 700; text-decoration: none; }
        .kpm-tab:hover { background: var(--soft); color: #2A9D8F; }
        .kpm-tab.active { background: #173B57; border-color: #173B57; color: #FFFFFF; }
        @media (max-width: 900px) { .two-col { grid-template-columns: 1fr; } }
        @media (max-width: 768px) { .filter-grid { grid-template-columns: 1fr; } }

        /* Charts */
        .pc-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 18px; align-items: start; }
        .pc-card { background: #FFFFFF; border: 1px solid #E3E9ED; border-radius: 8px; padding: 16px 18px; box-sizing: border-box; min-width: 0; }
        .pc-card h3 { margin: 0 0 2px; font-size: 14px; font-weight: 800; color: #173B57; }
        .pc-card p.pc-sub { margin: 0 0 12px; font-size: 12px; color: #66788A; }
        .pc-svg { width: 100%; height: auto; display: block; }
        .pc-row { margin-bottom: 14px; }
        .pc-row-head { display: flex; justify-content: space-between; gap: 10px; font-size: 12px; font-weight: 700; color: #173B57; margin-bottom: 4px; }
        .pc-row-head span:last-child { font-weight: 600; color: #66788A; }
        .pc-track { position: relative; height: 14px; background: #EEF2F6; border-radius: 7px; }
        .pc-fill { height: 100%; border-radius: 7px; }
        .pc-avg { position: absolute; top: -3px; bottom: -3px; width: 3px; background: #0F172A; border-radius: 2px; }
        .pc-legend { display: flex; flex-wrap: wrap; gap: 6px 14px; margin-top: 8px; font-size: 11px; font-weight: 700; color: #475569; }
        .pc-legend i { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: 5px; }
        .warn-banner { margin-bottom: 18px; padding: 14px 18px; background: #FEF2F2; border: 1px solid #FECACA; border-left: 4px solid #EF4444; border-radius: 8px; color: #7F1D1D; }
        .warn-banner .warn-title { font-size: 13px; font-weight: 800; margin-bottom: 6px; }
        .warn-banner ul { margin: 0; padding-left: 18px; font-size: 13px; line-height: 1.6; }
        .warn-banner a { display: inline-block; margin-top: 6px; font-size: 12px; font-weight: 700; color: #B91C1C; text-decoration: none; }
        .warn-banner a:hover { text-decoration: underline; }
        .pc-h { margin: 0 0 2px; font-size: 14px; font-weight: 800; color: #173B57; }
        .att-seg { display: flex; height: 14px; border-radius: 7px; overflow: hidden; background: #E2E8F0; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .att-seg > div { height: 100%; }
    
    </style>
    <?php pajskSlipStyles(); ?>
</head>
<body>
<div class="dashboard-layout">

    <!-- SIDEBAR -->
    <?php include "includes/teacher-sidebar.php"; ?>

    <!-- MAIN CONTENT -->
    <main class="main-content" id="mainContent">

        <!-- TOP BAR -->
        <?php include "includes/teacher-topbar.php"; ?>

        <div class="profile-content">

            <div class="page-heading no-print">
                <div>
                    <h1>Student Profile</h1>
                    <p>Search any student in <?= h($teacher['school_name']) ?> to see the profile, PAJSK result, reassignment and evaluation.</p>
                </div>
            </div>

            <?php if ($flashMessage): ?><div class="alert alert-success no-print"><?= h($flashMessage) ?></div><?php endif; ?>
            <?php if ($flashError): ?><div class="alert alert-error no-print"><?= h($flashError) ?></div><?php endif; ?>
            <?php if ($error): ?><div class="alert alert-error no-print"><?= h($error) ?></div><?php endif; ?>

            <!-- SEARCH (Only shown when no student is selected) -->
            <?php if (!$student): ?>
            <div class="profile-card spaced no-print">
                <div class="card-title"><span><i class="fa-solid fa-magnifying-glass"></i></span> FIND STUDENT & FILTER</div>
                <form method="GET" action="<?= h($currentPage) ?>" id="filterForm">
                    <div class="filter-grid">
                        <div>
                            <label for="domain">Domain / Kategori</label>
                            <select name="domain" id="domain" class="status-dropdown" onchange="this.form.activity.value=''; this.form.submit()">
                                <option value="">-- All Domains --</option>
                                <?php foreach ($domains as $key => $label): ?>
                                    <option value="<?= h($key) ?>" <?= $key === $domain ? 'selected' : '' ?>><?= h($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label for="activity">Activity / Aktiviti</label>
                            <select name="activity" id="activity" class="status-dropdown" onchange="this.form.submit()" <?= $domain === '' ? 'disabled title="Choose a domain first"' : '' ?>>
                                <option value="">-- All Activities in Domain --</option>
                                <?php foreach ($activitiesList as $a): ?>
                                    <option value="<?= h($a['activity_name']) ?>" <?= $a['activity_name'] === $activity ? 'selected' : '' ?>>
                                        <?= $a['is_advisor'] ? '★ ' : '' ?><?= h($a['activity_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="sp-search" style="margin-top: 14px;">
                        <input type="text" name="q" value="<?= h($q) ?>" placeholder="Search by student name or matrix number...">
                        <button type="submit" class="sp-btn"><i class="fa-solid fa-magnifying-glass"></i> SEARCH</button>
                    </div>
                </form>
                <small class="count-text filter-note">
                    ★ = activities you advise. Filter by domain and activity to narrow down students.
                    <?php if ($domain !== '' || $q !== ''): ?>
                        &nbsp;<a href="<?= h($currentPage) ?>"><i class="fa-solid fa-rotate-left"></i> Reset filters</a>
                    <?php endif; ?>
                </small>
            </div>

            <!-- SEARCH RESULTS -->
            <div class="profile-card no-print">
                <div class="card-title">
                    <span><i class="fa-solid fa-users"></i></span>
                    <?= $q !== '' ? 'SEARCH RESULTS' : 'STUDENTS' ?> (<?= count($searchResults) ?><?= count($searchResults) === 30 ? '+' : '' ?>)
                </div>

                <?php if (empty($searchResults)): ?>
                    <div class="sp-empty">No students found.</div>
                <?php else: ?>
                    <div class="table-scroll">
                        <table class="sp-table">
                            <thead>
                                <tr><th>Matrix Number</th><th>Student Name</th><th>MyKad</th><th>Latest Class</th><th>Action</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($searchResults as $row): ?>
                                    <tr>
                                        <td><strong><?= h($row['matrix_number']) ?></strong></td>
                                        <td><?= h($row['student_name']) ?></td>
                                        <td><?= dash($row['student_ic']) ?></td>
                                        <td><?= dash($row['latest_class']) ?></td>
                                        <td>
                                            <a class="sp-btn" href="<?= h(profileUrl($row['matrix_number'])) ?>">
                                                <i class="fa-solid fa-eye"></i> VIEW
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if (count($searchResults) === 30): ?>
                        <p class="sp-note">Showing the first 30 students. Type a name or matrix number to narrow the list.</p>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if ($student): ?>
                <!-- QUICK NAVIGATION BAR -->
                <nav class="quick-nav no-print">
                    <span class="quick-label"><i class="fa-solid fa-compass"></i> Jump to:</span>
                    <a href="#charts"><i class="fa-solid fa-chart-line"></i> Performance Charts</a>
                    <a href="#result"><i class="fa-solid fa-chart-bar"></i> PAJSK Result</a>
                    <a href="#manage"><i class="fa-solid fa-sliders"></i> Manage &amp; Evaluation</a>
                    <a href="#info"><i class="fa-regular fa-id-card"></i> Student Information</a>
                    <a href="<?= h($currentPage) ?>" class="quick-back"><i class="fa-solid fa-arrow-left"></i> Back to Search</a>
                </nav>

                <!-- STUDENT HEADER -->
                <div class="profile-header-card no-print" id="profile">
                    <div class="avatar-circle"><?= h(strtoupper(substr($student['student_name'], 0, 1))) ?></div>
                    <div class="teacher-header-info">
                        <h2><?= h($student['student_name']) ?></h2>
                        <p>Matrix: <strong><?= h($student['matrix_number']) ?></strong> | <?= h($student['school_name']) ?></p>
                    </div>
                </div>

                <?php if (!empty($profileWarnings)): ?>
                    <div class="warn-banner no-print">
                        <div class="warn-title"><i class="fa-solid fa-triangle-exclamation"></i> Needs attention</div>
                        <ul>
                            <?php foreach ($profileWarnings as $pw): ?>
                                <li><strong><?= h($pw['title']) ?>:</strong> <?= h($pw['text']) ?></li>
                            <?php endforeach; ?>
                        </ul>
                        <a href="#charts">See the charts below</a>
                    </div>
                <?php endif; ?>

                <!-- PERFORMANCE CHARTS -->
                <div class="section-heading no-print" id="charts">PERFORMANCE CHARTS</div>
                <div class="profile-card no-print">
                    <?php if (empty($trendRows)): ?>
                        <p class="pc-sub" style="margin:0;">Charts appear once this student has a result.</p>
                    <?php else: ?>
                        <div class="pc-grid">

                            <!-- Score over the years -->
                            <div class="pc-card">
                                <h3>Score Across the Years</h3>
                                <p class="pc-sub">Yearly score and cumulative score (CGPA) of every form, out of 100. The dashed green line is Grade A. A gap in the line means no result for that form.</p>
                                <?php
                                $trendX = [1 => 60, 2 => 155, 3 => 250, 4 => 345, 5 => 440];
                                $trendY = fn($v) => round(160 - (max(0, min(100, (float)$v)) / 100) * 130, 1);
                                $kpmB     = kpmGradeBands();
                                $gradeCol = array_map(fn($b) => $b['color'], $kpmB);
                                $pathYear = '';
                                $pathCum  = '';
                                $prevForm = null;
                                foreach ($trendRows as $tr) {
                                    if (!isset($trendX[$tr['form']])) continue;
                                    $cmd = ($prevForm !== null && $tr['form'] === $prevForm + 1) ? ' L' : ' M';
                                    $pathYear .= $cmd . ' ' . $trendX[$tr['form']] . ' ' . $trendY($tr['gpa']);
                                    $pathCum  .= $cmd . ' ' . $trendX[$tr['form']] . ' ' . $trendY($tr['cgpa']);
                                    $prevForm = $tr['form'];
                                }
                                $pathYear = trim($pathYear);
                                $pathCum  = trim($pathCum);
                                ?>
                                <svg class="pc-svg" viewBox="0 0 500 215" role="img" aria-label="Line chart of the yearly score and CGPA from Form 1 to Form 5">
                                    <?php foreach ($kpmB as $bg => $bb): ?>
                                        <rect x="40" y="<?= $trendY($bb['max'] >= 100 ? 100 : $bb['min'] + 20) ?>" width="450" height="<?= round($trendY($bb['min']) - $trendY($bb['max'] >= 100 ? 100 : $bb['min'] + 20), 1) ?>" fill="<?= $bb['color'] ?>" opacity="0.07" />
                                        <text x="486" y="<?= round(($trendY($bb['min']) + $trendY($bb['max'] >= 100 ? 100 : $bb['min'] + 20)) / 2 + 4, 1) ?>" text-anchor="end" font-size="11" font-weight="800" fill="<?= $bb['color'] ?>" opacity="0.55"><?= $bg ?></text>
                                    <?php endforeach; ?>
                                    <?php foreach ([0, 20, 40, 60, 80, 100] as $tk): ?>
                                        <line x1="40" y1="<?= $trendY($tk) ?>" x2="490" y2="<?= $trendY($tk) ?>" stroke="#E2E8F0" />
                                        <text x="34" y="<?= $trendY($tk) + 3 ?>" text-anchor="end" font-size="9" font-weight="700" fill="#64748B"><?= $tk ?></text>
                                    <?php endforeach; ?>
                                    <line x1="40" y1="<?= $trendY(80) ?>" x2="490" y2="<?= $trendY(80) ?>" stroke="#16A34A" stroke-width="1.2" stroke-dasharray="5 4" />
                                    <?php foreach ($trendX as $f => $x): ?>
                                        <text x="<?= $x ?>" y="184" text-anchor="middle" font-size="11" font-weight="800" fill="#173B57">Form <?= $f ?></text>
                                    <?php endforeach; ?>

                                    <?php if ($pathCum !== ''): ?>
                                        <path d="<?= $pathCum ?>" fill="none" stroke="#173B57" stroke-width="2.2" stroke-linejoin="round" stroke-linecap="round" />
                                        <path d="<?= $pathYear ?>" fill="none" stroke="#94A3B8" stroke-width="1.6" stroke-dasharray="3 3" stroke-linejoin="round" />
                                    <?php endif; ?>

                                    <?php foreach ($trendRows as $tr):
                                        if (!isset($trendX[$tr['form']])) continue;
                                        $x = $trendX[$tr['form']]; ?>
                                        <circle cx="<?= $x ?>" cy="<?= $trendY($tr['gpa']) ?>" r="3.5" fill="#FFFFFF" stroke="#94A3B8" stroke-width="1.5">
                                            <title>Form <?= $tr['form'] ?> (<?= $tr['year'] ?>): yearly score <?= number_format($tr['gpa'], 2) ?></title>
                                        </circle>
                                        <circle cx="<?= $x ?>" cy="<?= $trendY($tr['cgpa']) ?>" r="5" fill="<?= $gradeCol[$tr['grade']] ?? '#173B57' ?>" stroke="#FFFFFF" stroke-width="1.5">
                                            <title>Form <?= $tr['form'] ?> (<?= $tr['year'] ?>): CGPA <?= number_format($tr['cgpa'], 2) ?>, Grade <?= h($tr['grade']) ?></title>
                                        </circle>
                                        <text x="<?= $x ?>" y="<?= $trendY($tr['cgpa']) - 9 ?>" text-anchor="middle" font-size="9" font-weight="800" fill="#0F172A"><?= number_format($tr['cgpa'], 1) ?> &middot; <?= h($tr['grade']) ?></text>
                                        <text x="<?= $x ?>" y="197" text-anchor="middle" font-size="9" font-weight="700" fill="#64748B"><?= $tr['year'] ?></text>
                                    <?php endforeach; ?>
                                </svg>
                                <div class="pc-legend">
                                    <span><i style="background:#173B57;"></i>CGPA (coloured by grade)</span>
                                    <span><i style="background:#94A3B8;"></i>Yearly score</span>
                                    <span>Shaded bands = KPM grades A to E</span>
                                </div>
                            </div>

                            <!-- Compared with the same form -->
                            <div class="pc-card">
                                <h3>Compared with <?= $formAvg ? h($formAvgLabel) : 'the Same Form' ?></h3>
                                <p class="pc-sub">
                                    <?php if ($formAvg): ?>
                                        <?= (int)$ry ?>: the coloured bar is this student, the black mark is the average of the <?= (int)$formAvg['n'] ?> student(s) of <?= h($formAvgLabel) ?> in your school.
                                    <?php else: ?>
                                        The form average is not available for this year (the student has no class record for it).
                                    <?php endif; ?>
                                </p>
                                <?php if ($formAvg && isset($results[$ry])):
                                    $r0 = $results[$ry];
                                    $cmpRows = [
                                        ['Club / Society',   (float)$r0['club_score'],    (float)$formAvg['club'],    100, '#0EA5E9'],
                                        ['Uniformed Body',   (float)$r0['uniform_score'], (float)$formAvg['uniform'], 100, '#8B5CF6'],
                                        ['Sports / Games',   (float)$r0['sport_score'],   (float)$formAvg['sport'],   100, '#14B8A6'],
                                        ['Extra-Curricular', (float)$r0['extra_score'],   (float)$formAvg['extra'],    10, '#F59E0B'],
                                        ['Overall score',    (float)$r0['gpa'],           (float)$formAvg['gpa'],     100, '#173B57'],
                                    ];
                                    foreach ($cmpRows as $cr):
                                        $diff = $cr[1] - $cr[2]; ?>
                                        <div class="pc-row">
                                            <div class="pc-row-head">
                                                <span><?= h($cr[0]) ?></span>
                                                <span><strong><?= number_format($cr[1], 2) ?></strong> vs avg <?= number_format($cr[2], 2) ?> / <?= $cr[3] ?>
                                                    (<?= ($diff >= 0 ? '+' : '') . number_format($diff, 2) ?>)</span>
                                            </div>
                                            <div class="pc-track">
                                                <div class="pc-fill" style="width: <?= round(max(0, min(100, $cr[1] / $cr[3] * 100)), 2) ?>%; background: <?= $cr[4] ?>;"></div>
                                                <span class="pc-avg" style="left: calc(<?= round(max(0, min(100, $cr[2] / $cr[3] * 100)), 2) ?>% - 1px);" title="Form average"></span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>

                        </div>
                    <?php endif; ?>
                </div>

                <?php if (!empty($domainAtt)): ?>
                    <div class="profile-card no-print spaced">
                        <h3 class="pc-h">Attendance by Domain <?= (int)$currentYear ?></h3>
                        <p class="pc-sub">The 12 meetings of the year. Green = present, red = absent, grey = not recorded yet.</p>
                        <?php foreach ($domainAtt as $attCat => $attRow):
                            $attRec  = (int)$attRow['recorded'];
                            $attPres = (int)$attRow['present'];
                            $attAbs  = $attRec - $attPres;
                            $attDen  = max(12, $attRec);
                            $attOk   = ($attRow['verification_status'] === 'Approved');
                            $attLow  = $attOk && $attRec >= $warnMinMeetings && ($attPres / $attRec) < ($warnLowAttPercent / 100);
                        ?>
                            <div class="pc-row">
                                <div class="pc-row-head">
                                    <span><?= h($attCat) ?> &middot; <?= h($attRow['activity_name']) ?></span>
                                    <span>
                                        <?php if (!$attOk): ?>
                                            Registration <?= h($attRow['verification_status']) ?> (not counted)
                                        <?php elseif ($attRec === 0): ?>
                                            No meeting recorded yet
                                        <?php else: ?>
                                            <strong style="color: <?= $attLow ? '#B91C1C' : '#173B57' ?>;"><?= $attPres ?> / <?= $attRec ?> present</strong>
                                            (<?= round($attPres / $attRec * 100) ?>%)
                                        <?php endif; ?>
                                    </span>
                                </div>
                                <div class="att-seg" title="<?= $attPres ?> present, <?= $attAbs ?> absent, <?= max(0, 12 - $attRec) ?> not recorded">
                                    <?php if ($attOk): ?>
                                        <div style="width: <?= round($attPres / $attDen * 100, 2) ?>%; background: #16A34A;"></div>
                                        <div style="width: <?= round($attAbs / $attDen * 100, 2) ?>%; background: #EF4444;"></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <!-- PAJSK RESULT (KPM format, printable) -->
                <div class="section-heading no-print" id="result">PAJSK RESULT</div>

                <?php if (!$report && !$isForm5): ?>
                    <div class="profile-card no-print"><div class="sp-empty">No result available.</div></div>
                <?php else:
                    $serialScope  = !empty($isOverallView) ? 'OVR' : (string)$ry;
                    $serialNumber = pajskSerialNumber((string)($student['school_code'] ?? ''), (string)$student['matrix_number'], $serialScope);
                ?>
                    <div class="kpm-controls no-print">
                        <div class="kpm-tabs">
                            <?php if (!empty($isForm5)): ?>
                                <a class="kpm-tab <?= !empty($isOverallView) ? 'active' : '' ?>"
                                   href="<?= h(profileUrl($student['matrix_number'], ['ry' => 'overall', 'year' => $year]) . '#result') ?>">
                                    <i class="fa-solid fa-award"></i> Overall Result (Form 1–5)
                                </a>
                            <?php endif; ?>
                            <?php foreach ($resultYears as $y): ?>
                                <a class="kpm-tab <?= (empty($isOverallView) && $y === $ry) ? 'active' : '' ?>"
                                   href="<?= h(profileUrl($student['matrix_number'], ['ry' => $y, 'year' => $year]) . '#result') ?>">
                                   <?= h($results[$y]['form_level']) ?> (<?= (int)$y ?>)
                                </a>
                            <?php endforeach; ?>
                        </div>
                        <button type="button" class="sp-btn" onclick="window.print()"><i class="fa-solid fa-print"></i> PRINT RESULT</button>
                    </div>

                    <?php
                    $slipInfo = [
                        'school_code'  => $student['school_code'],
                        'school_name'  => $student['school_name'],
                        'student_name' => $student['student_name'],
                        'student_ic'   => $student['student_ic'],
                        'matrix'       => $student['matrix_number'],
                        'serial'       => $serialNumber,
                    ];

                    if (!empty($isOverallView)) {
                        $overallForms = [];
                        $yearByForm   = [];
                        foreach ($classHistory as $cy => $ch) {
                            $fn = 0;
                            if ($enrolYear) {
                                $c = (int)$cy - $enrolYear + 1;
                                if ($c >= 1 && $c <= 5) { $fn = $c; }
                            }
                            if ($fn === 0 && preg_match('/[1-5]/', (string)$ch['form_level'], $fm)) { $fn = (int)$fm[0]; }
                            if ($fn >= 1 && $fn <= 5) { $yearByForm[$fn] = (int)$cy; }
                        }
                        foreach ($results as $yrKey => $rr) {
                            $fn = 0;
                            if ($enrolYear) {
                                $c = (int)$yrKey - $enrolYear + 1;
                                if ($c >= 1 && $c <= 5) { $fn = $c; }
                            }
                            if ($fn === 0 && preg_match('/[1-5]/', (string)$rr['form_level'], $fm)) { $fn = (int)$fm[0]; }
                            if ($fn >= 1 && $fn <= 5) {
                                $overallForms[$fn] = $rr;
                                $yearByForm[$fn] = (int)$yrKey;
                            }
                        }
                        $ovSpan = $yearByForm
                            ? (min($yearByForm) === max($yearByForm) ? (string)min($yearByForm) : min($yearByForm) . ' - ' . max($yearByForm))
                            : (string)$year;
                        if ($enrolYear) {
                            for ($f = 1; $f <= 5; $f++) { $yearByForm[$f] = $yearByForm[$f] ?? $enrolYear + $f - 1; }
                        }
                        $slipInfo['class'] = $latestClass['class_name'] ?? '-';
                        pajskRenderOverallSlip($slipInfo, $ovSpan, $overallForms, $yearByForm, $historyRows);
                    } elseif ($report) {
                        $slipInfo['class'] = $report['class'];
                        pajskRenderYearSlip(
                            $slipInfo, (int)$ry, (string)$report['result']['form_level'], $report['result'],
                            $report['domain'], $report['extra'], pajskHistoryUpTo($historyRows, (int)$ry)
                        );
                    }
                    ?>
                <?php endif; ?>

                <!-- MANAGE: REASSIGN + COMMITMENT & SERVICE EVALUATION -->
                <div class="section-heading no-print" id="manage">MANAGE REGISTRATION & EVALUATION</div>

                <div class="profile-card no-print">
                    <p class="sp-note flush manage-intro">Select a domain tab below to reassign the activity or evaluate commitment &amp; service contribution.</p>

                    <!-- Domain Tabs Navigation -->
                    <div class="domain-tabs">
                        <?php $firstDomain = true; foreach ($domains as $cat => $catLabel): ?>
                            <button type="button" class="domain-tab-btn <?= $firstDomain ? 'active' : '' ?>" data-target="pane-<?= h($cat) ?>">
                                <?= h($catLabel) ?>
                            </button>
                        <?php $firstDomain = false; endforeach; ?>
                    </div>

                    <!-- Domain Tab Content Panes -->
                    <?php $firstDomain = true; foreach ($domains as $cat => $catLabel):
                        $rec = $manage[$cat] ?? null;

                        $commitTotal  = 0;
                        $serviceTotal = 0;
                        $commitDone   = false;
                        $serviceDone  = false;
                        if ($rec) {
                            foreach ($rec['commitments'] as $c) { $commitTotal += (float)$c['commitment_score']; }
                            foreach ($rec['services'] as $s) { $serviceTotal += (float)$s['contribution_score']; }
                            $commitTotal  = min(10, $commitTotal);
                            $serviceTotal = min(10, $serviceTotal);
                            $commitDone   = !empty($rec['commitments']);
                            $serviceDone  = !empty($rec['services']);
                        }
                    ?>
                        <div id="pane-<?= h($cat) ?>" class="domain-tab-pane <?= $firstDomain ? 'active' : '' ?>">
                            <div class="manage-card">
                                <div class="manage-head">
                                    <div>
                                        <h3><?= h($catLabel) ?></h3>
                                        <small>
                                            <?php if ($rec): ?>
                                                <?= h($rec['activity_name']) ?> &middot; <?= h($rec['position_title']) ?>
                                            <?php else: ?>
                                                Not registered for <?= (int)$year ?>
                                            <?php endif; ?>
                                        </small>
                                    </div>
                                    <?php if ($rec): ?>
                                        <div class="head-badges">
                                            <span class="eval-badge <?= $commitDone ? 'done' : 'none' ?>">
                                                Commitment: <?= $commitDone ? 'Evaluated' : 'Not evaluated' ?>
                                            </span>
                                            <span class="eval-badge <?= $serviceDone ? 'done' : 'none' ?>">
                                                Service: <?= $serviceDone ? 'Evaluated' : 'Not evaluated' ?>
                                            </span>
                                            <span class="status-chip" style="color:<?= statusColor($rec['verification_status']) ?>;">
                                                <?= h($rec['verification_status']) ?>
                                            </span>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="manage-body">
                                <?php if (!$rec): ?>
                                    <div class="sp-empty">
                                        This domain is not registered for <?= (int)$year ?>.
                                        <a href="teacher-submit-form.php?matrix_number=<?= urlencode($student['matrix_number']) ?>&year=<?= (int)$year ?>#card-<?= str_replace(' ', '', $cat) ?>">Register it in Submit Form</a>.
                                    </div>
                                <?php else:
                                    $list = $activities[$cat] ?? [];
                                    $selectedAspects  = array_column($rec['commitments'], 'commitment_type');
                                    $selectedServices = array_column($rec['services'], 'contribution_type');
                                    $existingRecordCount = $rec['n_attendance'] + $rec['n_commitment'] + $rec['n_service'] + $rec['n_participation'] + $rec['n_achievement'];
                                ?>
                                    <form method="POST" action="<?= h($currentPage) ?>" class="manage-block reg-form"
                                          data-cat="<?= h($cat) ?>" data-current-position="<?= h($rec['position_title']) ?>">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                        <input type="hidden" name="action" value="save_reassign">
                                        <input type="hidden" name="matrix_number" value="<?= h($student['matrix_number']) ?>">
                                        <input type="hidden" name="year" value="<?= (int)$year ?>">
                                        <input type="hidden" name="category" value="<?= h($cat) ?>">

                                        <p class="block-title"><i class="fa-solid fa-right-left"></i> Reassign activity / position</p>

                                        <?php if (empty($list)): ?>
                                            <div class="sp-empty">No activities are set up for this domain in <?= (int)$year ?>.</div>
                                        <?php else: ?>
                                            <div class="two-col">
                                                <div>
                                                    <label class="f-label first">Activity / Aktiviti</label>
                                                    <select name="activity_name" class="f-select act-select" required>
                                                        <?php foreach ($list as $a):
                                                            $isCurrent = ($rec['activity_name'] === $a['activity_name']);
                                                            $full = ((int)$a['members'] >= (int)$a['max_capacity']) && !$isCurrent;
                                                        ?>
                                                            <option value="<?= h($a['activity_name']) ?>" <?= $isCurrent ? 'selected' : '' ?> <?= $full ? 'disabled' : '' ?>>
                                                                <?= h($a['activity_name']) ?> (<?= (int)$a['members'] ?>/<?= (int)$a['max_capacity'] ?><?= $full ? ' full' : '' ?>)
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                                <div>
                                                    <label class="f-label first">Position / Jawatan</label>
                                                    <select name="position_title" class="f-select pos-select" required></select>
                                                </div>
                                            </div>

                                            <?php if ($existingRecordCount > 0): ?>
                                                <div class="confirm-box">
                                                    <label>
                                                        <input type="checkbox" name="confirm_reassign" value="1">
                                                        <span>Needed only if the activity changes: this clears the old activity's records
                                                            (attendance: <?= (int)$rec['n_attendance'] ?>,
                                                            commitment: <?= (int)$rec['n_commitment'] ?>,
                                                            service: <?= (int)$rec['n_service'] ?>,
                                                            participation: <?= (int)$rec['n_participation'] ?>,
                                                            achievement: <?= (int)$rec['n_achievement'] ?>).</span>
                                                    </label>
                                                </div>
                                            <?php endif; ?>

                                            <div class="eval-foot">
                                                <span class="eval-current">Saved as <?= h(TEACHER_SUBMISSION_STATUS) ?>.</span>
                                                <button type="submit" class="sp-btn"><i class="fa-solid fa-floppy-disk"></i> SAVE REASSIGNMENT</button>
                                            </div>
                                        <?php endif; ?>
                                    </form>

                                    <form method="POST" action="<?= h($currentPage) ?>" class="manage-block eval-form">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                                        <input type="hidden" name="action" value="save_evaluation">
                                        <input type="hidden" name="matrix_number" value="<?= h($student['matrix_number']) ?>">
                                        <input type="hidden" name="year" value="<?= (int)$year ?>">
                                        <input type="hidden" name="cocurriculum_id" value="<?= (int)$rec['cocurriculum_id'] ?>">

                                        <p class="block-title"><i class="fa-solid fa-star"></i> Commitment & Service Contribution</p>

                                        <div class="eval-status-row">
                                            <span class="eval-badge <?= $commitDone ? 'done' : 'none' ?>">
                                                Commitment: <?= $commitDone ? 'Evaluated' : 'Not evaluated yet' ?>
                                                &middot; <?= number_format($commitTotal, 0) ?> / 10
                                            </span>
                                            <span class="eval-badge <?= $serviceDone ? 'done' : 'none' ?>">
                                                Service: <?= $serviceDone ? 'Evaluated' : 'Not evaluated yet' ?>
                                                &middot; <?= number_format($serviceTotal, 0) ?> / 10
                                            </span>
                                        </div>

                                        <label class="f-label first">Commitment / Komitmen (select up to 4, total of 10 marks at most)</label>
                                        <div class="eval-grid" data-limit="4">
                                            <?php foreach (PAJSK_COMMITMENT_MATRIX as $aspect => $score):
                                                $isSaved = in_array($aspect, $selectedAspects, true);
                                            ?>
                                                <label class="eval-check <?= $isSaved ? 'saved' : '' ?>" data-saved="<?= $isSaved ? '1' : '0' ?>">
                                                    <input type="checkbox" name="commitments[]" value="<?= h($aspect) ?>" data-score="<?= (float)$score ?>" <?= $isSaved ? 'checked' : '' ?>>
                                                    <span><?= pajskInline('commitment', $aspect) ?> (+<?= (int)$score ?>)</span>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>

                                        <label class="f-label">Service Contribution / Khidmat Sumbangan (select up to 2, total of 10 marks at most)</label>
                                        <div class="eval-grid" data-limit="2">
                                            <?php foreach (PAJSK_SERVICE_CONTRIBUTION_MATRIX as $item => $score):
                                                $isSaved = in_array($item, $selectedServices, true);
                                            ?>
                                                <label class="eval-check <?= $isSaved ? 'saved' : '' ?>" data-saved="<?= $isSaved ? '1' : '0' ?>">
                                                    <input type="checkbox" name="service_contribution[]" value="<?= h($item) ?>" data-score="<?= (float)$score ?>" <?= $isSaved ? 'checked' : '' ?>>
                                                    <span><?= pajskInline('service', $item) ?> (+<?= (int)$score ?>)</span>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>

                                        <div class="eval-foot">
                                            <span class="eval-current">
                                                <span class="unsaved-note">Unsaved changes. Press save to apply.</span>
                                            </span>
                                            <button type="submit" class="sp-btn">
                                                <i class="fa-solid fa-calculator"></i>
                                                <?= ($commitDone || $serviceDone) ? 'UPDATE EVALUATION' : 'SAVE EVALUATION' ?>
                                            </button>
                                        </div>
                                    </form>
                                <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php $firstDomain = false; endforeach; ?>

                    <p class="sp-note gap">
                        Green = already saved. Blue = changed but not saved yet. Commitment and service contribution are each capped at 10 marks
                        and count only when the registration is approved and Club, Uniform Body and Sport are all approved.
                    </p>
                </div>

                <!-- STUDENT INFORMATION -->
                <div class="section-heading no-print" id="info">STUDENT INFORMATION</div>
                <div class="profile-grid no-print">
                    <div class="profile-card">
                        <div class="card-title"><span><i class="fa-regular fa-id-card"></i></span> STUDENT INFORMATION</div>
                        <div class="details-grid">
                            <div class="detail-item"><span class="detail-label">Full Name</span><div class="detail-value"><?= dash($student['student_name']) ?></div></div>
                            <div class="detail-item"><span class="detail-label">Matrix Number</span><div class="detail-value highlight"><?= dash($student['matrix_number']) ?></div></div>
                            <div class="detail-item"><span class="detail-label">MyKad / IC</span><div class="detail-value"><?= dash($student['student_ic']) ?></div></div>
                            <div class="detail-item"><span class="detail-label">Gender</span><div class="detail-value"><?= dash($student['student_gender']) ?></div></div>
                            <div class="detail-item"><span class="detail-label">Date of Birth</span>
                                <div class="detail-value"><?= !empty($student['student_dob']) ? h(date('d/m/Y', strtotime($student['student_dob']))) : '-' ?></div></div>
                            <div class="detail-item"><span class="detail-label">Phone Number</span><div class="detail-value"><?= dash($student['student_phone']) ?></div></div>
                            <div class="detail-item"><span class="detail-label">Email Address</span><div class="detail-value"><?= dash($student['email_address']) ?></div></div>
                            <div class="detail-item"><span class="detail-label">School</span><div class="detail-value"><?= dash($student['school_name']) ?></div></div>
                        </div>
                    </div>

                    <div class="profile-card">
                        <div class="card-title"><span><i class="fa-solid fa-school"></i></span> CLASS & EMERGENCY CONTACT</div>
                        <div class="details-grid">
                            <div class="detail-item"><span class="detail-label">Enrolment Year</span><div class="detail-value"><?= $enrolYear !== null ? (int)$enrolYear : '-' ?></div></div>
                            <div class="detail-item"><span class="detail-label">Latest Class</span>
                                <div class="detail-value highlight">
                                    <?php if ($latestClass): ?>
                                        <?= h($latestClass['class_name']) ?> (<?= h($latestClass['form_level']) ?>, <?= (int)$latestClass['academic_year'] ?>)
                                    <?php else: ?>-<?php endif; ?>
                                </div></div>
                            <div class="detail-item"><span class="detail-label">Emergency Contact Name</span><div class="detail-value"><?= dash($student['emergency_ctc_name']) ?></div></div>
                            <div class="detail-item"><span class="detail-label">Emergency Contact Phone</span><div class="detail-value"><?= dash($student['emergency_ctc_phone']) ?></div></div>
                        </div>

                        <div class="sp-actions">
                            <a class="sp-btn light" href="teacher-performance.php?view=student&student=<?= urlencode($student['matrix_number']) ?>&year=<?= (int)date('Y') ?>">
                                <i class="fa-solid fa-chart-bar"></i> VIEW PERFORMANCE
                            </a>
                            <a class="sp-btn light" href="teacher-submit-form.php?matrix_number=<?= urlencode($student['matrix_number']) ?>">
                                <i class="fa-solid fa-file-pen"></i> SUBMIT FORM
                            </a>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <footer class="footer no-print">
                © <?= date('Y') ?> KokoTrack | PAJSK Management and Analysis System
            </footer>
        </div>
    </main>
</div>

<script>
    document.querySelectorAll(".domain-tab-btn").forEach(function (btn) {
        btn.addEventListener("click", function () {
            document.querySelectorAll(".domain-tab-btn").forEach(b => b.classList.remove("active"));
            document.querySelectorAll(".domain-tab-pane").forEach(p => p.classList.remove("active"));
            this.classList.add("active");
            const targetPane = document.getElementById(this.dataset.target);
            if (targetPane) targetPane.classList.add("active");
        });
    });

    const POSITIONS = <?= json_encode($positionMap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;

    document.querySelectorAll(".reg-form").forEach(function (form) {
        const cat = form.dataset.cat;
        const act = form.querySelector(".act-select");
        const pos = form.querySelector(".pos-select");
        const current = form.dataset.currentPosition || "";
        if (!act || !pos) return;

        function fillPositions() {
            const list = (POSITIONS[cat] && POSITIONS[cat][act.value]) ? POSITIONS[cat][act.value] : [];
            pos.innerHTML = "";
            const first = document.createElement("option");
            first.value = "";
            first.textContent = "-- Select Position --";
            pos.appendChild(first);
            list.forEach(function (title) {
                const opt = document.createElement("option");
                opt.value = title;
                opt.textContent = title;
                if (title === current) opt.selected = true;
                pos.appendChild(opt);
            });
        }

        act.addEventListener("change", fillPositions);
        fillPositions();
    });

    document.querySelectorAll(".eval-grid[data-limit]").forEach(function (grid) {
        const limit = parseInt(grid.dataset.limit, 10);
        const boxes = grid.querySelectorAll('input[type="checkbox"]');
        const MAX_MARKS = 10;

        function updateLimit() {
            const checkedBoxes = grid.querySelectorAll('input[type="checkbox"]:checked');
            const checked = checkedBoxes.length;
            let total = 0;
            checkedBoxes.forEach(function (c) { total += parseFloat(c.dataset.score || '0'); });
            boxes.forEach(function (box) {
                const score = parseFloat(box.dataset.score || '0');
                const lock = !box.checked && (checked >= limit || total + score > MAX_MARKS);
                box.disabled = lock;
                box.parentElement.classList.toggle("disabled", lock);
            });
        }

        boxes.forEach(function (box) { box.addEventListener("change", updateLimit); });
        updateLimit();
    });

    document.querySelectorAll(".eval-form").forEach(function (form) {
        const boxes = form.querySelectorAll('.eval-check input[type="checkbox"]');
        const note = form.querySelector(".unsaved-note");

        function refresh() {
            let changed = false;
            boxes.forEach(function (box) {
                const label = box.parentElement;
                const wasSaved = (label.dataset.saved === "1");
                label.classList.toggle("saved", box.checked && wasSaved);
                label.classList.toggle("changed", box.checked !== wasSaved);
                if (box.checked !== wasSaved) changed = true;
            });
            if (note) note.style.display = changed ? "inline" : "none";
        }

        boxes.forEach(function (box) { box.addEventListener("change", refresh); });
        refresh();
    });

</script>
<?php pajskSlipScript(); ?>
</body>
</html>