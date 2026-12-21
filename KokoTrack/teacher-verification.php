<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'db_conn.php';
require_once __DIR__ . '/includes/pajsk_calculator.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

const CERTIFICATE_DIR = 'uploads/certificates/';

$currentPage = basename($_SERVER['PHP_SELF']);
$pageTitle   = 'VERIFICATION';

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

$tabs = [
    'register'     => ['label' => 'Register',         'icon' => 'fa-user-plus'],
    'all'          => ['label' => 'All Domain',       'icon' => 'fa-layer-group'],
    'Club'         => ['label' => 'Club',             'icon' => 'fa-users'],
    'Uniform Body' => ['label' => 'Uniform Body',     'icon' => 'fa-user-shield'],
    'Sport'        => ['label' => 'Sport',            'icon' => 'fa-futbol'],
    'extra'        => ['label' => 'Extra-Curricular', 'icon' => 'fa-award']
];

function h($value): string
{
    return htmlspecialchars((string)$value);
}

function fetchActivities(mysqli $conn, string $staffId, string $schoolCode, int $year, ?string $domain = null): array
{
    $sql = "
        SELECT a.activity_name,
               MAX(CASE WHEN adv.staff_id IS NULL THEN 0 ELSE 1 END) AS is_advisor
        FROM ACTIVITY a
        LEFT JOIN ACTIVITY_ADVISOR adv
               ON adv.activity_id = a.activity_id
              AND adv.staff_id = ?
              AND adv.academic_year = a.academic_year
        WHERE a.school_code = ? AND a.academic_year = ?
    ";
    $types  = "ssi";
    $params = [$staffId, $schoolCode, $year];

    if ($domain !== null) {
        $sql .= " AND a.category = ?";
        $types .= "s";
        $params[] = $domain;
    }

    $sql .= " GROUP BY a.activity_name ORDER BY is_advisor DESC, a.activity_name ASC";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

function rowNeedsAction(array $it, string $status, bool $registerTab = false): bool
{
    if (!$registerTab) {
        return !empty($it['participation']) || !empty($it['certificates']) || !empty($it['achievement']);
    }
    if (($it['reg_status'] ?? '') === $status) {
        return true;
    }
    return trim((string)($it['position_title'] ?? '')) !== '' && ($it['pos_status'] ?? 'Pending') === $status;
}

function statusColor(?string $status): string
{
    if ($status === 'Approved') return '#15803D';
    if ($status === 'Rejected') return '#B91C1C';
    if ($status === 'Pending')  return '#A16207';
    return '#94A3B8';
}

function checkReason(string $status, string $note): void
{
    if ($status === 'Rejected') {
        if ($note === '') {
            throw new RuntimeException('Please give a rejection reason.');
        }
        if (strlen($note) > 500) {
            throw new RuntimeException('The rejection reason is too long (maximum 500 characters).');
        }
    }
}

function loadRegistration(mysqli $conn, string $schoolCode, int $id): ?array
{
    $currentYear = (int)date('Y');
    $stmt = $conn->prepare("
        SELECT co.cocurriculum_id, co.matrix_number, co.academic_year, co.category, co.activity_name,
               co.verification_status, co.position_title, co.position_score, co.position_verification_status
        FROM COCURRICULUM co
        JOIN STUDENT s ON s.matrix_number = co.matrix_number
        WHERE co.cocurriculum_id = ? AND s.school_code = ? AND co.academic_year = ?
        LIMIT 1
    ");
    $stmt->bind_param("isi", $id, $schoolCode, $currentYear);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function registrationReady(array $row): bool
{
    return $row['verification_status'] === 'Approved'
        && trim((string)$row['position_title']) !== ''
        && ($row['position_verification_status'] ?? 'Pending') === 'Approved';
}

// $what: 'registration' | 'position'
function applyRegistrationApproval(mysqli $conn, string $staffId, array $row, string $what): array
{
    $id          = (int)$row['cocurriculum_id'];
    $changed     = [];
    $regApproved = ($row['verification_status'] === 'Approved');
    $hasPosition = trim((string)$row['position_title']) !== '';

    if ($what === 'registration') {
        if (!$regApproved) {
            $today = date('Y-m-d');
            $upd = $conn->prepare("
                UPDATE COCURRICULUM
                SET verification_status = 'Approved', verification_note = NULL, verified_by = ?, verified_date = ?
                WHERE cocurriculum_id = ?
            ");
            $upd->bind_param("ssi", $staffId, $today, $id);
            $upd->execute();
            $upd->close();
            $changed[] = 'activity registration';
        }
    } elseif ($what === 'position') {
        if (!$regApproved) {
            throw new RuntimeException('Approve the activity registration first before approving the position.');
        }
        if (!$hasPosition) {
            throw new RuntimeException('This student has not registered a position yet.');
        }
        if (($row['position_verification_status'] ?? 'Pending') !== 'Approved') {
            $activityForRank = ($row['category'] === 'Uniform Body') ? (string)$row['activity_name'] : '';
            $posScore = ($row['position_score'] !== null && (float)$row['position_score'] > 0)
                ? (float)$row['position_score']
                : (function_exists('getJawatanScore') ? getJawatanScore((string)$row['position_title'], $activityForRank) : 0.0);

            $upd = $conn->prepare("
                UPDATE COCURRICULUM
                SET position_verification_status = 'Approved',
                    position_verification_note = NULL,
                    position_score = ?
                WHERE cocurriculum_id = ?
            ");
            $upd->bind_param("di", $posScore, $id);
            $upd->execute();
            $upd->close();
            $changed[] = 'position';
        }
    }

    // Verify database actually updated
    if (!empty($changed)) {
        $chk = $conn->prepare("SELECT verification_status, position_verification_status FROM COCURRICULUM WHERE cocurriculum_id = ?");
        $chk->bind_param("i", $id);
        $chk->execute();
        $now = $chk->get_result()->fetch_assoc();
        $chk->close();

        if (in_array('activity registration', $changed, true) && ($now['verification_status'] ?? '') !== 'Approved') {
            throw new RuntimeException('Failed to save activity registration status.');
        }
        if (in_array('position', $changed, true) && ($now['position_verification_status'] ?? '') !== 'Approved') {
            throw new RuntimeException('Failed to save position status.');
        }
    }

    return $changed;
}

function approveRegistration(mysqli $conn, string $staffId, string $schoolCode, int $id, string $what): string
{
    $row = loadRegistration($conn, $schoolCode, $id);
    if (!$row) {
        throw new RuntimeException('Registration record not found for the current academic year.');
    }

    $conn->begin_transaction();
    try {
        $changed = applyRegistrationApproval($conn, $staffId, $row, $what);
        recalculateResultForStudent($conn, $row['matrix_number'], (int)$row['academic_year']);
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }

    if (empty($changed)) {
        return 'Already approved.';
    }
    return ucfirst(implode(' and ', $changed)) . ' approved.';
}

function bulkApproveRegistrationStep(mysqli $conn, string $staffId, string $schoolCode, array $ids, string $what): string
{
    if (empty($ids)) {
        throw new RuntimeException('No records selected.');
    }
    $count   = 0;
    $skipped = 0;
    $conn->begin_transaction();
    try {
        foreach ($ids as $id) {
            $row = loadRegistration($conn, $schoolCode, (int)$id);
            if (!$row) continue;

            if ($what === 'position' && $row['verification_status'] !== 'Approved') {
                $skipped++;
                continue;
            }
            if (!empty(applyRegistrationApproval($conn, $staffId, $row, $what))) {
                recalculateResultForStudent($conn, $row['matrix_number'], (int)$row['academic_year']);
                $count++;
            }
        }
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }

    $label = ($what === 'registration') ? 'Activity registration' : 'Position';
    $msg = "{$label} approved for {$count} student(s).";
    if ($skipped > 0) {
        $msg .= " ({$skipped} skipped because activity registration must be approved first.)";
    }
    return $msg;
}

function applyFormItems(mysqli $conn, string $staffId, array $row, string $status, string $note, string $from): void
{
    $id        = (int)$row['cocurriculum_id'];
    $noteValue = ($status === 'Rejected') ? $note : null;
    $today     = date('Y-m-d');
    $fromSafe  = ($status === 'Approved' && $from === 'Rejected') ? 'Rejected' : 'Pending';
    $itemWhere = " AND verification_status = '" . $fromSafe . "'";

    $upd = $conn->prepare("
        UPDATE PARTICIPATION
        SET verification_status = ?, verification_note = ?, verified_by = ?, verified_date = ?
        WHERE cocurriculum_id = ?" . $itemWhere);
    $upd->bind_param("ssssi", $status, $noteValue, $staffId, $today, $id);
    $upd->execute();
    $upd->close();

    $upd = $conn->prepare("UPDATE ACHIEVEMENT SET verification_status = ? WHERE cocurriculum_id = ?" . $itemWhere);
    $upd->bind_param("si", $status, $id);
    $upd->execute();
    $upd->close();

    $upd = $conn->prepare("
        UPDATE CERTIFICATE
        SET verification_status = ?, verification_note = ?, verified_by = ?, verified_date = ?
        WHERE cocu_id = ?" . $itemWhere);
    $upd->bind_param("ssssi", $status, $noteValue, $staffId, $today, $id);
    $upd->execute();
    $upd->close();
}

function verifyForm(mysqli $conn, string $staffId, string $schoolCode, int $id, string $status, string $note, string $from = 'Pending'): string
{
    checkReason($status, $note);

    $row = loadRegistration($conn, $schoolCode, $id);
    if (!$row) {
        throw new RuntimeException('Form not found for the current academic year.');
    }
    if ($status === 'Approved' && !registrationReady($row)) {
        throw new RuntimeException('Approve the activity registration and position first (Register tab).');
    }

    $conn->begin_transaction();
    try {
        applyFormItems($conn, $staffId, $row, $status, $note, $from);
        recalculateResultForStudent($conn, $row['matrix_number'], (int)$row['academic_year']);
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }

    return ($status === 'Approved') ? "Form submission approved." : "Form submission rejected.";
}

function verifyExtra(mysqli $conn, string $staffId, string $schoolCode, int $id, string $status, string $note): string
{
    checkReason($status, $note);
    $currentYear = (int)date('Y');

    $stmt = $conn->prepare("
        SELECT ex.matrix_number, ex.academic_year
        FROM EXTRACURRICULUM ex
        JOIN STUDENT s ON s.matrix_number = ex.matrix_number
        WHERE ex.extra_score_id = ? AND s.school_code = ? AND ex.academic_year = ?
        LIMIT 1
    ");
    $stmt->bind_param("isi", $id, $schoolCode, $currentYear);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        throw new RuntimeException('Record not found for the current academic year.');
    }

    $noteValue = ($status === 'Rejected') ? $note : null;
    $today = date('Y-m-d');

    $conn->begin_transaction();
    try {
        $upd = $conn->prepare("
            UPDATE EXTRACURRICULUM
            SET verification_status = ?, verification_note = ?, verified_by = ?, verified_date = ?
            WHERE extra_score_id = ?
        ");
        $upd->bind_param("ssssi", $status, $noteValue, $staffId, $today, $id);
        $upd->execute();
        $upd->close();

        $upd = $conn->prepare("
            UPDATE CERTIFICATE
            SET verification_status = ?, verification_note = ?, verified_by = ?, verified_date = ?
            WHERE extra_score_id = ?
        ");
        $upd->bind_param("ssssi", $status, $noteValue, $staffId, $today, $id);
        $upd->execute();
        $upd->close();

        recalculateResultForStudent($conn, $row['matrix_number'], (int)$row['academic_year']);
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }

    return ($status === 'Approved') ? "Extra-curricular record approved." : "Extra-curricular record rejected.";
}

function bulkVerifyForm(mysqli $conn, string $staffId, string $schoolCode, array $ids, string $status, string $note, string $from = 'Pending'): string
{
    if (empty($ids)) {
        throw new RuntimeException('No records selected.');
    }
    checkReason($status, $note);

    $done = 0;
    $skipped = 0;
    $conn->begin_transaction();
    try {
        foreach ($ids as $id) {
            $row = loadRegistration($conn, $schoolCode, (int)$id);
            if (!$row) continue;

            if ($status === 'Approved' && !registrationReady($row)) {
                $skipped++;
                continue;
            }
            applyFormItems($conn, $staffId, $row, $status, $note, $from);
            recalculateResultForStudent($conn, $row['matrix_number'], (int)$row['academic_year']);
            $done++;
        }
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }

    $msg = "Selected forms successfully " . strtolower($status) . " ({$done}).";
    if ($skipped > 0) {
        $msg .= " {$skipped} skipped because the activity registration or position is not approved yet.";
    }
    return $msg;
}

function bulkVerifyExtra(mysqli $conn, string $staffId, string $schoolCode, array $ids, string $status, string $note): string
{
    if (empty($ids)) {
        throw new RuntimeException('No records selected.');
    }
    checkReason($status, $note);
    $currentYear = (int)date('Y');
    $today = date('Y-m-d');
    $noteValue = ($status === 'Rejected') ? $note : null;

    $conn->begin_transaction();
    try {
        foreach ($ids as $id) {
            $id = (int)$id;
            $stmt = $conn->prepare("
                SELECT ex.matrix_number, ex.academic_year
                FROM EXTRACURRICULUM ex
                JOIN STUDENT s ON s.matrix_number = ex.matrix_number
                WHERE ex.extra_score_id = ? AND s.school_code = ? AND ex.academic_year = ?
                LIMIT 1
            ");
            $stmt->bind_param("isi", $id, $schoolCode, $currentYear);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$row) continue;

            $upd = $conn->prepare("UPDATE EXTRACURRICULUM SET verification_status = ?, verification_note = ?, verified_by = ?, verified_date = ? WHERE extra_score_id = ?");
            $upd->bind_param("ssssi", $status, $noteValue, $staffId, $today, $id);
            $upd->execute();
            $upd->close();

            $upd = $conn->prepare("UPDATE CERTIFICATE SET verification_status = ?, verification_note = ?, verified_by = ?, verified_date = ? WHERE extra_score_id = ?");
            $upd->bind_param("ssssi", $status, $noteValue, $staffId, $today, $id);
            $upd->execute();
            $upd->close();

            recalculateResultForStudent($conn, $row['matrix_number'], (int)$row['academic_year']);
        }
        $conn->commit();
        return "Selected extra-curricular records successfully " . strtolower($status) . ".";
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}

$flashMessage = $_SESSION['flash_message'] ?? '';
$flashError   = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_message'], $_SESSION['flash_error']);

$year           = (int)date('Y');
$status         = (($_GET['status'] ?? $_POST['status'] ?? 'Pending') === 'Rejected') ? 'Rejected' : 'Pending';
$tabParam       = $_GET['tab'] ?? $_POST['tab'] ?? '';
$tab            = isset($tabs[$tabParam]) ? $tabParam : '';
$regStep        = (($_GET['step'] ?? $_POST['step'] ?? 'activity') === 'position') ? 'position' : 'activity';
$activityFilter = trim($_GET['activity'] ?? $_POST['activity'] ?? '');

function pageUrl(array $override = []): string
{
    global $tab, $status, $activityFilter, $regStep;
    $q = [
        'tab'      => $tab,
        'step'     => ($tab === 'register') ? $regStep : '',
        'status'   => ($tab === 'register') ? 'Pending' : $status,
        'activity' => $activityFilter
    ];
    $q = array_merge($q, $override);
    foreach ($q as $k => $v) {
        if ($v === '' || $v === null) {
            unset($q[$k]);
        }
    }
    return 'teacher-verification.php?' . http_build_query($q);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id     = (int)($_POST['record_id'] ?? 0);
    $ids    = $_POST['record_ids'] ?? [];
    $note   = trim($_POST['verification_note'] ?? '');

    if ($tab === '') {
        $tab = 'register';
    }

    try {
        switch ($action) {
            case 'approve_registration':       $msg = approveRegistration($conn, $staffId, $schoolCode, $id, 'registration'); break;
            case 'approve_position':           $msg = approveRegistration($conn, $staffId, $schoolCode, $id, 'position'); break;
            case 'bulk_approve_registration':  $msg = bulkApproveRegistrationStep($conn, $staffId, $schoolCode, $ids, 'registration'); break;
            case 'bulk_approve_position':      $msg = bulkApproveRegistrationStep($conn, $staffId, $schoolCode, $ids, 'position'); break;
            case 'approve_form':               $msg = verifyForm($conn, $staffId, $schoolCode, $id, 'Approved', '', $status); break;
            case 'reject_form':                $msg = verifyForm($conn, $staffId, $schoolCode, $id, 'Rejected', $note, 'Pending'); break;
            case 'approve_extra':              $msg = verifyExtra($conn, $staffId, $schoolCode, $id, 'Approved', ''); break;
            case 'reject_extra':               $msg = verifyExtra($conn, $staffId, $schoolCode, $id, 'Rejected', $note); break;
            case 'bulk_approve_form':          $msg = bulkVerifyForm($conn, $staffId, $schoolCode, $ids, 'Approved', '', $status); break;
            case 'bulk_reject_form':           $msg = bulkVerifyForm($conn, $staffId, $schoolCode, $ids, 'Rejected', $note, 'Pending'); break;
            case 'bulk_approve_extra':         $msg = bulkVerifyExtra($conn, $staffId, $schoolCode, $ids, 'Approved', ''); break;
            case 'bulk_reject_extra':          $msg = bulkVerifyExtra($conn, $staffId, $schoolCode, $ids, 'Rejected', $note); break;
            default: throw new RuntimeException('Unknown action.');
        }
        $_SESSION['flash_message'] = $msg;
    } catch (RuntimeException $e) {
        $_SESSION['flash_error'] = $e->getMessage();
    } catch (Throwable $e) {
        $_SESSION['flash_error'] = "Could not save: " . $e->getMessage();
    }

    header("Location: " . pageUrl());
    exit();
}

// ---------- Pending badge counts ----------
$pendingByTab = ['register' => 0, 'all' => 0, 'Club' => 0, 'Uniform Body' => 0, 'Sport' => 0, 'extra' => 0];

$stmt = $conn->prepare("
    SELECT co.category, COUNT(*) AS total
    FROM COCURRICULUM co
    JOIN STUDENT s ON s.matrix_number = co.matrix_number
    WHERE s.school_code = ? AND co.academic_year = ?
      AND (EXISTS (SELECT 1 FROM PARTICIPATION p WHERE p.cocurriculum_id = co.cocurriculum_id AND p.verification_status = 'Pending')
           OR EXISTS (SELECT 1 FROM ACHIEVEMENT ac WHERE ac.cocurriculum_id = co.cocurriculum_id AND ac.verification_status = 'Pending')
           OR EXISTS (SELECT 1 FROM CERTIFICATE ce WHERE ce.cocu_id = co.cocurriculum_id AND ce.verification_status = 'Pending'))
    GROUP BY co.category
");
$stmt->bind_param("si", $schoolCode, $year);
$stmt->execute();
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) {
    if (isset($pendingByTab[$r['category']])) {
        $pendingByTab[$r['category']] = (int)$r['total'];
        $pendingByTab['all'] += (int)$r['total'];
    }
}
$stmt->close();

$stmt = $conn->prepare("
    SELECT COUNT(*) FROM EXTRACURRICULUM ex JOIN STUDENT s ON s.matrix_number = ex.matrix_number
    WHERE s.school_code = ? AND ex.academic_year = ? AND ex.verification_status = 'Pending'
");
$stmt->bind_param("si", $schoolCode, $year);
$stmt->execute();
$pendingByTab['extra'] = (int)$stmt->get_result()->fetch_row()[0];
$stmt->close();

// Step 1 count: Activity Registration Pending
$stmt = $conn->prepare("
    SELECT COUNT(*) FROM COCURRICULUM co JOIN STUDENT s ON s.matrix_number = co.matrix_number
    WHERE s.school_code = ? AND co.academic_year = ? AND co.verification_status = 'Pending'
");
$stmt->bind_param("si", $schoolCode, $year);
$stmt->execute();
$pendingActivityCount = (int)$stmt->get_result()->fetch_row()[0];
$stmt->close();

// Step 2 count: Activity Approved, Position Pending
$stmt = $conn->prepare("
    SELECT COUNT(*) FROM COCURRICULUM co JOIN STUDENT s ON s.matrix_number = co.matrix_number
    WHERE s.school_code = ? AND co.academic_year = ?
      AND co.verification_status = 'Approved'
      AND co.position_title IS NOT NULL AND TRIM(co.position_title) <> ''
      AND COALESCE(co.position_verification_status, 'Pending') = 'Pending'
");
$stmt->bind_param("si", $schoolCode, $year);
$stmt->execute();
$pendingPositionCount = (int)$stmt->get_result()->fetch_row()[0];
$stmt->close();

$pendingByTab['register'] = $pendingActivityCount + $pendingPositionCount;

if ($tab === '') {
    $tab = 'register';
    foreach ($pendingByTab as $key => $count) {
        if ($count > 0) {
            $tab = $key;
            break;
        }
    }
}

// Auto-switch step if Step 1 has 0 pending and Step 2 has pending (when step wasn't explicitly clicked)
if ($tab === 'register' && !isset($_GET['step']) && !isset($_POST['step']) && $pendingActivityCount === 0 && $pendingPositionCount > 0) {
    $regStep = 'position';
}

$notificationCount = $pendingByTab['all'] + $pendingByTab['extra'] + $pendingByTab['register'];

$filterDomain   = in_array($tab, ['Club', 'Uniform Body', 'Sport'], true) ? $tab : null;
$activitiesList = fetchActivities($conn, $staffId, $schoolCode, $year, $filterDomain);

$items = [];

if ($tab === 'register') {
    $stepCondition = ($regStep === 'activity')
        ? "co.verification_status = 'Pending'"
        : "co.verification_status = 'Approved' AND co.position_title IS NOT NULL AND TRIM(co.position_title) <> '' AND COALESCE(co.position_verification_status, 'Pending') = 'Pending'";

    $sql = "
        SELECT co.cocurriculum_id, co.matrix_number, s.student_name, co.category, co.activity_name,
               co.position_title, co.position_score, co.verification_status AS reg_status,
               co.position_verification_status AS pos_status,
               c.class_name, c.form_level
        FROM COCURRICULUM co
        JOIN STUDENT s ON s.matrix_number = co.matrix_number
        LEFT JOIN STUDENT_CLASS sc ON sc.matrix_number = s.matrix_number
        LEFT JOIN CLASS_ASSIGNED ca ON ca.assign_id = sc.assign_id AND ca.academic_year = co.academic_year
        LEFT JOIN CLASS c ON c.class_id = ca.class_id
        WHERE s.school_code = ? AND co.academic_year = ?
          AND {$stepCondition}
    ";
    $types  = "si";
    $params = [$schoolCode, $year];
    if ($activityFilter !== '') {
        $sql .= " AND co.activity_name = ?";
        $types .= "s";
        $params[] = $activityFilter;
    }
    $sql .= " ORDER BY s.student_name ASC";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $key = (int)$r['cocurriculum_id'];
        if (!isset($items[$key]) || (empty($items[$key]['class_name']) && !empty($r['class_name']))) {
            $items[$key] = $r;
        }
    }
    $stmt->close();
} elseif ($tab === 'all') {
    $sql = "
        SELECT co.cocurriculum_id, co.matrix_number, s.student_name, co.category, co.activity_name,
               co.position_title, co.verification_status AS reg_status, co.verification_note,
               co.position_verification_status AS pos_status, co.position_verification_note AS pos_note,
               c.class_name, c.form_level
        FROM COCURRICULUM co
        JOIN STUDENT s ON s.matrix_number = co.matrix_number
        LEFT JOIN STUDENT_CLASS sc ON sc.matrix_number = s.matrix_number
        LEFT JOIN CLASS_ASSIGNED ca ON ca.assign_id = sc.assign_id AND ca.academic_year = co.academic_year
        LEFT JOIN CLASS c ON c.class_id = ca.class_id
        WHERE s.school_code = ? AND co.academic_year = ?
          AND (EXISTS (SELECT 1 FROM PARTICIPATION p WHERE p.cocurriculum_id = co.cocurriculum_id AND p.verification_status = ?)
               OR EXISTS (SELECT 1 FROM ACHIEVEMENT ac WHERE ac.cocurriculum_id = co.cocurriculum_id AND ac.verification_status = ?)
               OR EXISTS (SELECT 1 FROM CERTIFICATE ce WHERE ce.cocu_id = co.cocurriculum_id AND ce.verification_status = ?))
    ";
    $types  = "sisss";
    $params = [$schoolCode, $year, $status, $status, $status];
    if ($activityFilter !== '') {
        $sql .= " AND co.activity_name = ?";
        $types .= "s";
        $params[] = $activityFilter;
    }
    $sql .= " ORDER BY s.student_name ASC";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $key = (int)$r['cocurriculum_id'];
        if (!isset($items[$key]) || (empty($items[$key]['class_name']) && !empty($r['class_name']))) {
            $items[$key] = $r;
        }
    }
    $stmt->close();

    $qPart = $conn->prepare("SELECT activity_name, participation_date, participation_level, participation_type, participation_score, verification_status FROM PARTICIPATION WHERE cocurriculum_id = ?");
    $qAch  = $conn->prepare("SELECT participation_level, participation_rank, participation_score, verification_status FROM ACHIEVEMENT WHERE cocurriculum_id = ? ORDER BY achievement_id DESC");
    $qCert = $conn->prepare("SELECT cert_name, verification_status FROM CERTIFICATE WHERE cocu_id = ?");

    foreach ($items as $id => $it) {
        $qPart->bind_param("i", $id); $qPart->execute(); $items[$id]['participation'] = $qPart->get_result()->fetch_all(MYSQLI_ASSOC);
        $qAch->bind_param("i", $id); $qAch->execute(); $items[$id]['achievement'] = $qAch->get_result()->fetch_all(MYSQLI_ASSOC);
        $qCert->bind_param("i", $id); $qCert->execute(); $items[$id]['certificates'] = $qCert->get_result()->fetch_all(MYSQLI_ASSOC);
    }
} elseif ($tab !== 'extra') {
    $sql = "
        SELECT co.cocurriculum_id, co.matrix_number, s.student_name, co.category, co.activity_name,
               co.position_title, co.verification_status AS reg_status, co.verification_note,
               co.position_verification_status AS pos_status, co.position_verification_note AS pos_note,
               c.class_name, c.form_level
        FROM COCURRICULUM co
        JOIN STUDENT s ON s.matrix_number = co.matrix_number
        LEFT JOIN STUDENT_CLASS sc ON sc.matrix_number = s.matrix_number
        LEFT JOIN CLASS_ASSIGNED ca ON ca.assign_id = sc.assign_id AND ca.academic_year = co.academic_year
        LEFT JOIN CLASS c ON c.class_id = ca.class_id
        WHERE s.school_code = ? AND co.academic_year = ? AND co.category = ?
          AND (EXISTS (SELECT 1 FROM PARTICIPATION p WHERE p.cocurriculum_id = co.cocurriculum_id AND p.verification_status = ?)
               OR EXISTS (SELECT 1 FROM ACHIEVEMENT ac WHERE ac.cocurriculum_id = co.cocurriculum_id AND ac.verification_status = ?)
               OR EXISTS (SELECT 1 FROM CERTIFICATE ce WHERE ce.cocu_id = co.cocurriculum_id AND ce.verification_status = ?))
    ";
    $types  = "sissss";
    $params = [$schoolCode, $year, $tab, $status, $status, $status];
    if ($activityFilter !== '') {
        $sql .= " AND co.activity_name = ?";
        $types .= "s";
        $params[] = $activityFilter;
    }
    $sql .= " ORDER BY s.student_name ASC";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $key = (int)$r['cocurriculum_id'];
        if (!isset($items[$key]) || (empty($items[$key]['class_name']) && !empty($r['class_name']))) {
            $items[$key] = $r;
        }
    }
    $stmt->close();

    $qPart = $conn->prepare("
        SELECT activity_name, participation_date, participation_level, participation_type, participation_score, verification_status
        FROM PARTICIPATION WHERE cocurriculum_id = ? ORDER BY participation_id DESC
    ");
    $qAch  = $conn->prepare("SELECT participation_level, participation_rank, participation_score, verification_status FROM ACHIEVEMENT WHERE cocurriculum_id = ? ORDER BY achievement_id DESC");
    $qCert = $conn->prepare("SELECT cert_name, verification_status FROM CERTIFICATE WHERE cocu_id = ? ORDER BY cert_id DESC");

    foreach ($items as $id => $it) {
        $qPart->bind_param("i", $id); $qPart->execute(); $items[$id]['participation'] = $qPart->get_result()->fetch_all(MYSQLI_ASSOC);
        $qAch->bind_param("i", $id); $qAch->execute(); $items[$id]['achievement'] = $qAch->get_result()->fetch_all(MYSQLI_ASSOC);
        $qCert->bind_param("i", $id); $qCert->execute(); $items[$id]['certificates'] = $qCert->get_result()->fetch_all(MYSQLI_ASSOC);
    }
} else {
    $stmt = $conn->prepare("
        SELECT ex.extra_score_id, ex.matrix_number, s.student_name, ex.element_type, ex.extra_level, ex.extra_rank,
               ex.description, ex.extra_score, ex.verification_note, c.class_name, c.form_level
        FROM EXTRACURRICULUM ex
        JOIN STUDENT s ON s.matrix_number = ex.matrix_number
        LEFT JOIN STUDENT_CLASS sc ON sc.matrix_number = s.matrix_number
        LEFT JOIN CLASS_ASSIGNED ca ON ca.assign_id = sc.assign_id AND ca.academic_year = ex.academic_year
        LEFT JOIN CLASS c ON c.class_id = ca.class_id
        WHERE s.school_code = ? AND ex.academic_year = ? AND ex.verification_status = ?
        ORDER BY s.student_name ASC
    ");
    $stmt->bind_param("sis", $schoolCode, $year, $status);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $key = (int)$r['extra_score_id'];
        if (!isset($items[$key]) || (empty($items[$key]['class_name']) && !empty($r['class_name']))) {
            $items[$key] = $r;
        }
    }
    $stmt->close();

    $qCert = $conn->prepare("SELECT cert_name, verification_status FROM CERTIFICATE WHERE extra_score_id = ? ORDER BY cert_id DESC");
    foreach ($items as $id => $it) {
        $qCert->bind_param("i", $id);
        $qCert->execute();
        $items[$id]['certificates'] = $qCert->get_result()->fetch_all(MYSQLI_ASSOC);
    }
}

if ($tab !== 'register' && $tab !== 'extra') {
    foreach ($items as $id => $it) {
        $items[$id]['participation'] = array_values(array_filter(
            $it['participation'] ?? [],
            fn($p) => $p['verification_status'] === $status
        ));
        $items[$id]['certificates'] = array_values(array_filter(
            $it['certificates'] ?? [],
            fn($c) => $c['verification_status'] === $status
        ));
        $items[$id]['achievement'] = array_values(array_filter(
            $it['achievement'] ?? [],
            fn($a) => ($a['verification_status'] ?? '') === $status
        ));
    }
}

function filterFields(): void
{
    global $tab, $status, $activityFilter, $regStep;
    ?>
    <input type="hidden" name="tab" value="<?= h($tab) ?>">
    <input type="hidden" name="step" value="<?= h($regStep) ?>">
    <input type="hidden" name="status" value="<?= h($status) ?>">
    <input type="hidden" name="activity" value="<?= h($activityFilter) ?>">
    <?php
}

function renderCertificateLinks(array $certs): void
{
    if (empty($certs)) {
        echo '<span class="text-muted">None</span>';
        return;
    }
    foreach ($certs as $c) {
        ?>
        <div class="item-line">
            <i class="fa-solid fa-file-lines"></i>
            <a href="<?= h(CERTIFICATE_DIR . $c['cert_name']) ?>" target="_blank" rel="noopener"><?= h($c['cert_name']) ?></a>
            <span class="mini-status" style="color:<?= statusColor($c['verification_status']) ?>;"><?= h($c['verification_status']) ?></span>
        </div>
        <?php
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KokoTrack - Teacher Verification</title>
    <link rel="stylesheet" href="css/teacher-verification.css">
    <link rel="stylesheet" href="css/layout.css">
    <link rel="stylesheet" href="css/ui.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <style>
        .tabs { display: flex; gap: 4px; margin-bottom: 18px; flex-wrap: wrap; border-bottom: 1px solid var(--line); }
        .tab { display: inline-flex; align-items: center; gap: 6px; padding: 10px 14px; margin-bottom: -1px;
            border-bottom: 2px solid transparent; color: var(--muted); font-size: 12px; font-weight: 700; text-decoration: none; }
        .tab:hover { color: var(--ink); }
        .tab.active { color: #173B57; border-bottom-color: #173B57; }
        .tab .badge { min-width: 20px; padding: 1px 7px; border-radius: 10px; background: var(--soft); color: var(--muted);
                    font-size: 11px; font-weight: 700; text-align: center; }
        .tab .badge.has-pending { background: #FEF9C3; color: #A16207; }
        .tab.active .badge { background: #E0E7FF; color: #173B57; }

        /* Two-step sub-navigation inside Register tab */
        .step-bar { display: flex; gap: 10px; margin-bottom: 16px; flex-wrap: wrap; }
        .step-pill { display: inline-flex; align-items: center; gap: 8px; padding: 9px 16px; border-radius: 8px;
            border: 1px solid #CBD5DE; background: #fff; color: var(--muted); font-size: 12.5px; font-weight: 700; text-decoration: none; }
        .step-pill:hover { border-color: #173B57; color: #173B57; }
        .step-pill.active { background: #173B57; border-color: #173B57; color: #fff; }
        .step-pill .step-num { display: inline-flex; align-items: center; justify-content: center; width: 20px; height: 20px;
            border-radius: 50%; background: rgba(0,0,0,0.08); font-size: 11px; }
        .step-pill.active .step-num { background: rgba(255,255,255,0.22); }
        .step-pill .step-count { padding: 1px 8px; border-radius: 10px; background: #FEF9C3; color: #A16207; font-size: 11px; }
        .step-pill.active .step-count { background: #fff; color: #173B57; }

        .filter-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px; align-items: flex-end; }
        .filter-grid.two-col { grid-template-columns: repeat(2, 1fr); }
        .filter-grid label { display: block; margin-bottom: 6px; color: var(--muted); font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.3px; }
        .filter-grid select { width: 100%; }
        .filter-grid .search-input-wrapper { min-width: 240px; }
        .count-line { margin-top: 10px; }

        .table-scroll { overflow-x: auto; }
        .col-check { width: 40px; }
        .row-actions { display: flex; gap: 8px; flex-wrap: wrap; }
        .row-actions button { height: 32px; padding: 0 14px; border-radius: 6px; font-size: 12px; font-weight: 700; }
        .item-line { padding: 3px 0; color: var(--ink); font-size: 12px; }
        .item-line a { color: var(--blue); text-decoration: none; font-weight: 700; }
        .mini-status { margin-left: 4px; font-size: 11px; font-weight: 700; }
        .mini-status.flush { margin-left: 0; }
        .mini-status.lg { font-size: 12px; }
        .need-tag { display: inline-block; margin-top: 6px; padding: 3px 9px; border-radius: 12px; font-size: 11px; font-weight: 700; }
        .need-tag.stack { margin: 0 0 4px; }
        .need-tag.reg { background: #FEF9C3; color: #A16207; }
        .need-tag.form { background: #EAF2FF; color: var(--blue); }
        .reject-reason { margin-top: 4px; color: #B91C1C; font-size: 12px; }
        .page-note { margin-top: 6px; }

        .bulk-bar { display: none; align-items: center; gap: 12px; padding: 12px 16px; margin-bottom: 14px;
                    background: #EAF2FF; border: 1px solid #C7DCFF; border-radius: 6px; }
        .bulk-bar.show { display: flex; }
        .bulk-count { color: var(--ink); font-size: 12px; font-weight: 700; }
        .bulk-bar button,
        .modal-actions button { height: 38px; padding: 0 16px; border-radius: 6px; font-size: 12px; font-weight: 700; }

        .reject-modal { width: 480px; }
        .reason-label { display: block; margin-bottom: 8px; color: var(--ink); font-size: 13px; font-weight: 700; }
        .reason-field { width: 100%; margin-bottom: 14px; padding: 10px 12px; border: 1px solid #CBD5DE; border-radius: 6px; color: var(--ink); font-size: 13px; }
        .modal-actions { display: flex; justify-content: flex-end; gap: 10px; }

        @media (max-width: 768px) { .filter-grid, .filter-grid.two-col { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
    <div class="dashboard-layout">
        <?php include "includes/teacher-sidebar.php"; ?>

        <main class="main-content" id="mainContent">
            <?php include "includes/teacher-topbar.php"; ?>

            <div class="form-content">
                <div class="page-heading">
                    <div>
                        <h1>Student Form Verification</h1>
                        <p>Review pending and rejected student records for Academic Year <?= (int)$year ?>.</p>
                    </div>
                </div>

                <?php if ($flashMessage): ?><div class="alert alert-success"><?= h($flashMessage) ?></div><?php endif; ?>
                <?php if ($flashError): ?><div class="alert alert-error"><?= h($flashError) ?></div><?php endif; ?>

                <!-- MAIN TABS -->
                <div class="tabs">
                    <?php foreach ($tabs as $key => $t): ?>
                        <a class="tab <?= $tab === $key ? 'active' : '' ?>" href="<?= h(pageUrl(['tab' => $key, 'step' => '', 'activity' => ''])) ?>">
                            <i class="fa-solid <?= h($t['icon']) ?>"></i> <?= h($t['label']) ?>
                            <span class="badge <?= ((int)$pendingByTab[$key] > 0) ? 'has-pending' : '' ?>"><?= (int)$pendingByTab[$key] ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>

                <!-- TWO-STEP SUB-BAR FOR REGISTER TAB -->
                <?php if ($tab === 'register'): ?>
                    <div class="step-bar">
                        <a class="step-pill <?= $regStep === 'activity' ? 'active' : '' ?>" href="<?= h(pageUrl(['tab' => 'register', 'step' => 'activity'])) ?>">
                            <span class="step-num">1</span>
                            <span>Approve Activity Registration</span>
                            <span class="step-count"><?= $pendingActivityCount ?></span>
                        </a>
                        <a class="step-pill <?= $regStep === 'position' ? 'active' : '' ?>" href="<?= h(pageUrl(['tab' => 'register', 'step' => 'position'])) ?>">
                            <span class="step-num">2</span>
                            <span>Approve Position / Jawatan</span>
                            <span class="step-count"><?= $pendingPositionCount ?></span>
                        </a>
                    </div>
                <?php endif; ?>

                <!-- FILTERS -->
                <div class="card filter-card">
                    <form method="GET" action="teacher-verification.php" class="filter-grid <?= $tab === 'register' ? 'two-col' : '' ?>">
                        <input type="hidden" name="tab" value="<?= h($tab) ?>">
                        <?php if ($tab === 'register'): ?>
                            <input type="hidden" name="step" value="<?= h($regStep) ?>">
                        <?php else: ?>
                            <div>
                                <label for="status">Show</label>
                                <select name="status" id="status" class="status-dropdown" onchange="this.form.submit()">
                                    <option value="Pending" <?= $status === 'Pending' ? 'selected' : '' ?>>Pending</option>
                                    <option value="Rejected" <?= $status === 'Rejected' ? 'selected' : '' ?>>Rejected</option>
                                </select>
                            </div>
                        <?php endif; ?>

                        <?php if ($tab !== 'extra'): ?>
                        <div>
                            <label for="activity">Activity / Aktiviti</label>
                            <select name="activity" id="activity" class="status-dropdown" onchange="this.form.submit()">
                                <option value="">-- All Activities --</option>
                                <?php foreach ($activitiesList as $a): ?>
                                    <option value="<?= h($a['activity_name']) ?>" <?= $a['activity_name'] === $activityFilter ? 'selected' : '' ?>>
                                        <?= $a['is_advisor'] ? '★ ' : '' ?><?= h($a['activity_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php else: ?>
                        <div>
                            <label>Activity / Aktiviti</label>
                            <select class="status-dropdown" disabled>
                                <option>-- N/A for Extra-Curricular --</option>
                            </select>
                        </div>
                        <?php endif; ?>

                        <div class="search-input-wrapper">
                            <label for="searchStudent">Search Student</label>
                            <div style="position: relative;">
                                <input type="text" id="searchStudent" placeholder="Search by name or matrix number..." style="padding-left: 36px; width: 100%; height: 38px; border: 1px solid #CBD5DE; border-radius: 6px; font-size: 13px;">
                            </div>
                        </div>
                    </form>
                    <small id="countText" class="count-text count-line"><?= count($items) ?> item(s)</small>
                </div>

                <!-- MAIN LIST FORM -->
                <form method="POST" action="teacher-verification.php" id="bulkForm">
                    <?php filterFields(); ?>
                    <input type="hidden" name="action" id="bulkActionInput" value="">
                    <input type="hidden" name="verification_note" id="bulkReasonInput" value="">
                    <input type="hidden" name="record_id" id="singleRecordId" value="">

                    <!-- BULK ACTION BAR -->
                    <div class="bulk-bar" id="bulkBar">
                        <span class="bulk-count"><span id="selectedCount">0</span> selected</span>
                        <button type="button" class="approve-button" id="bulkApproveBtn">
                            <i class="fa-solid fa-check"></i>
                            <?= ($tab === 'register')
                                ? ($regStep === 'activity' ? 'Approve Selected Activities' : 'Approve Selected Positions')
                                : 'Approve Selected' ?>
                        </button>
                        <?php if ($status === 'Pending' && $tab !== 'register'): ?>
                            <button type="button" class="reject-button" id="bulkRejectBtn"><i class="fa-solid fa-xmark"></i> Reject Selected</button>
                        <?php endif; ?>
                    </div>

                    <!-- LIST -->
                    <div class="card table-card">
                        <div class="table-scroll">
                        <?php if ($tab === 'register'): ?>
                            <table class="student-table">
                                <thead>
                                    <tr>
                                        <th class="col-check"><input type="checkbox" id="selectAll"></th>
                                        <th>Student</th>
                                        <th>Class</th>
                                        <th>Domain & Activity</th>
                                        <?php if ($regStep === 'activity'): ?>
                                            <th>Registration Status</th>
                                            <th>Action</th>
                                        <?php else: ?>
                                            <th>Position & Marks</th>
                                            <th>Position Status</th>
                                            <th>Action</th>
                                        <?php endif; ?>
                                    </tr>
                                </thead>
                                <tbody id="itemRows">
                                    <?php if (empty($items)): ?>
                                        <tr>
                                            <td colspan="<?= $regStep === 'activity' ? 6 : 7 ?>" class="empty-state">
                                                <i class="fa-solid fa-circle-check empty-icon"></i>
                                                <p>
                                                    <?= ($regStep === 'activity')
                                                        ? 'No pending activity registrations for Academic Year ' . (int)$year . '.'
                                                        : 'No pending student positions waiting for approval for Academic Year ' . (int)$year . '.' ?>
                                                </p>
                                            </td>
                                        </tr>
                                    <?php else: foreach ($items as $id => $it): ?>
                                        <tr class="item-row" data-search="<?= h(strtolower($it['student_name'] . ' ' . $it['matrix_number'])) ?>">
                                            <td><input type="checkbox" name="record_ids[]" value="<?= (int)$id ?>" class="row-checkbox"></td>
                                            <td>
                                                <strong><?= h($it['student_name']) ?></strong><br>
                                                <small class="text-muted"><?= h($it['matrix_number']) ?></small>
                                            </td>
                                            <td><?= !empty($it['class_name']) ? h($it['class_name']) . ' (' . h($it['form_level']) . ')' : '-' ?></td>
                                            <td>
                                                <span class="need-tag form stack"><?= h($it['category']) ?></span><br>
                                                <strong><?= h($it['activity_name']) ?></strong>
                                                <?php if ($regStep === 'position'): ?>
                                                    <br><small style="color:#15803D; font-weight:700;"><i class="fa-solid fa-circle-check"></i> Activity Approved</small>
                                                <?php endif; ?>
                                            </td>

                                            <?php if ($regStep === 'activity'): ?>
                                                <td>
                                                    <span class="mini-status flush lg" style="color:<?= statusColor($it['reg_status']) ?>;">
                                                        <?= h($it['reg_status']) ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <div class="row-actions">
                                                        <button type="button" class="approve-button" onclick="submitSingleAction('approve_registration', <?= (int)$id ?>)">
                                                            <i class="fa-solid fa-check"></i> Approve Registration
                                                        </button>
                                                    </div>
                                                </td>
                                            <?php else:
                                                $actForRank = ($it['category'] === 'Uniform Body') ? (string)$it['activity_name'] : '';
                                                $previewScore = ($it['position_score'] !== null && (float)$it['position_score'] > 0)
                                                    ? (float)$it['position_score']
                                                    : (function_exists('getJawatanScore') ? getJawatanScore((string)$it['position_title'], $actForRank) : 0);
                                            ?>
                                                <td>
                                                    <strong><?= h($it['position_title']) ?></strong><br>
                                                    <small class="text-muted"><?= number_format((float)$previewScore, 0) ?> / 10 marks</small>
                                                </td>
                                                <td>
                                                    <span class="mini-status flush lg" style="color:<?= statusColor($it['pos_status'] ?? 'Pending') ?>;">
                                                        <?= h($it['pos_status'] ?? 'Pending') ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <div class="row-actions">
                                                        <button type="button" class="approve-button" onclick="submitSingleAction('approve_position', <?= (int)$id ?>)">
                                                            <i class="fa-solid fa-check"></i> Approve Position
                                                        </button>
                                                    </div>
                                                </td>
                                            <?php endif; ?>
                                        </tr>
                                    <?php endforeach; endif; ?>
                                </tbody>
                            </table>

                        <?php elseif ($tab !== 'extra'): ?>
                            <table class="student-table">
                                <thead>
                                    <tr>
                                        <th class="col-check"><input type="checkbox" id="selectAll"></th>
                                        <th>Student</th>
                                        <th>Class</th>
                                        <?php if ($tab === 'all'): ?><th>Domain</th><?php endif; ?>
                                        <th>Activity & Position</th>
                                        <th>Participation</th>
                                        <th>Achievement</th>
                                        <th>Certificate</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody id="itemRows">
                                    <?php if (empty($items)): ?>
                                        <tr>
                                            <td colspan="<?= $tab === 'all' ? 9 : 8 ?>" class="empty-state">
                                                <i class="fa-solid fa-circle-check empty-icon"></i>
                                                <p>No <?= strtolower($status) ?> forms for Academic Year <?= (int)$year ?>.</p>
                                            </td>
                                        </tr>
                                    <?php else: foreach ($items as $id => $it):
                                        $regDone = ($it['reg_status'] === 'Approved');
                                        $canApproveForm = $regDone && trim((string)$it['position_title']) !== '' && (($it['pos_status'] ?? 'Pending') === 'Approved');
                                    ?>
                                        <tr class="item-row" data-search="<?= h(strtolower($it['student_name'] . ' ' . $it['matrix_number'])) ?>">
                                            <td><input type="checkbox" name="record_ids[]" value="<?= (int)$id ?>" class="row-checkbox"></td>
                                            <td>
                                                <strong><?= h($it['student_name']) ?></strong><br>
                                                <small class="text-muted"><?= h($it['matrix_number']) ?></small>
                                            </td>
                                            <td><?= !empty($it['class_name']) ? h($it['class_name']) . ' (' . h($it['form_level']) . ')' : '-' ?></td>
                                            <?php if ($tab === 'all'): ?>
                                                <td><span class="need-tag form"><?= h($it['category']) ?></span></td>
                                            <?php endif; ?>
                                            <td>
                                                <strong><?= h($it['activity_name']) ?></strong><br>
                                                <small class="text-muted"><?= h($it['position_title']) ?></small><br>
                                                <?php if (trim((string)$it['position_title']) !== ''): ?>
                                                    <span class="mini-status flush" style="color:<?= statusColor($it['pos_status'] ?? 'Pending') ?>;">
                                                        Position: <?= h($it['pos_status'] ?? 'Pending') ?>
                                                    </span><br>
                                                <?php endif; ?>
                                                <span class="mini-status flush" style="color:<?= statusColor($it['reg_status']) ?>;">
                                                    Registration: <?= h($it['reg_status']) ?>
                                                </span><br>
                                                <?php if ($canApproveForm): ?>
                                                    <span class="need-tag form">Form submission</span>
                                                <?php else: ?>
                                                    <span class="need-tag reg">Activity / position not approved yet</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if (empty($it['participation'])): ?>
                                                    <span class="text-muted">None</span>
                                                <?php else: foreach ($it['participation'] as $p): ?>
                                                    <div class="item-line">
                                                        <?= h($p['activity_name']) ?>
                                                        (<?= h($p['participation_level']) ?>, Type <?= h($p['participation_type']) ?>)
                                                        - <?= number_format((float)$p['participation_score'], 0) ?> marks
                                                        <span class="mini-status" style="color:<?= statusColor($p['verification_status']) ?>;"><?= h($p['verification_status']) ?></span>
                                                    </div>
                                                <?php endforeach; endif; ?>
                                            </td>
                                            <td>
                                                <?php if (empty($it['achievement'])): ?>
                                                    <span class="text-muted">None</span>
                                                <?php else: foreach ($it['achievement'] as $a): ?>
                                                    <div class="item-line">
                                                        <?= h($a['participation_level']) ?> - <?= h($a['participation_rank']) ?>
                                                        - <?= number_format((float)$a['participation_score'], 0) ?> marks
                                                    </div>
                                                <?php endforeach; endif; ?>
                                            </td>
                                            <td><?php renderCertificateLinks($it['certificates']); ?></td>
                                            <td>
                                                <?php if (rowNeedsAction($it, $status, false)): ?>
                                                <div class="row-actions">
                                                    <?php if ($canApproveForm): ?>
                                                        <button type="button" class="approve-button" onclick="submitSingleAction('approve_form', <?= (int)$id ?>)"><i class="fa-solid fa-check"></i> Approve</button>
                                                    <?php else: ?>
                                                        <button type="button" class="approve-button" disabled title="Approve the activity registration and position first (Register tab)"><i class="fa-solid fa-check"></i> Approve</button>
                                                    <?php endif; ?>
                                                    <?php if ($status === 'Pending'): ?>
                                                        <button type="button" class="reject-button"
                                                                data-action="reject_form" data-id="<?= (int)$id ?>"
                                                                data-label="<?= h($it['student_name'] . ' - ' . $it['category']) ?>">
                                                            <i class="fa-solid fa-xmark"></i> Reject
                                                        </button>
                                                    <?php endif; ?>
                                                </div>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; endif; ?>
                                </tbody>
                            </table>

                        <?php else: ?>
                            <table class="student-table">
                                <thead>
                                    <tr>
                                        <th class="col-check"><input type="checkbox" id="selectAll"></th>
                                        <th>Student</th>
                                        <th>Class</th>
                                        <th>Element</th>
                                        <th>Detail</th>
                                        <th>Score</th>
                                        <th>Certificate</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody id="itemRows">
                                    <?php if (empty($items)): ?>
                                        <tr>
                                            <td colspan="8" class="empty-state">
                                                <i class="fa-solid fa-circle-check empty-icon"></i>
                                                <p>No <?= strtolower($status) ?> extra-curricular records for Academic Year <?= (int)$year ?>.</p>
                                            </td>
                                        </tr>
                                    <?php else: foreach ($items as $id => $it): ?>
                                        <tr class="item-row" data-search="<?= h(strtolower($it['student_name'] . ' ' . $it['matrix_number'])) ?>">
                                            <td><input type="checkbox" name="record_ids[]" value="<?= (int)$id ?>" class="row-checkbox"></td>
                                            <td>
                                                <strong><?= h($it['student_name']) ?></strong><br>
                                                <small class="text-muted"><?= h($it['matrix_number']) ?></small>
                                            </td>
                                            <td><?= !empty($it['class_name']) ? h($it['class_name']) . ' (' . h($it['form_level']) . ')' : '-' ?></td>
                                            <td><?= h($it['element_type']) ?></td>
                                            <td>
                                                <?= ($it['description'] !== null && $it['description'] !== '') ? h($it['description']) : '-' ?>
                                                <?php if (!empty($it['extra_level'])): ?><br><small class="text-muted"><?= h($it['extra_level']) ?></small><?php endif; ?>
                                                <?php if (!empty($it['extra_rank'])): ?><small class="text-muted"> &middot; <?= h($it['extra_rank']) ?></small><?php endif; ?>
                                                <?php if ($status === 'Rejected' && !empty($it['verification_note'])): ?>
                                                    <div class="reject-reason">Reason: <?= h($it['verification_note']) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td><strong><?= number_format((float)$it['extra_score'], 0) ?></strong> / 10</td>
                                            <td><?php renderCertificateLinks($it['certificates']); ?></td>
                                            <td>
                                                <div class="row-actions">
                                                    <button type="button" class="approve-button" onclick="submitSingleAction('approve_extra', <?= (int)$id ?>)"><i class="fa-solid fa-check"></i> Approve</button>
                                                    <?php if ($status === 'Pending'): ?>
                                                        <button type="button" class="reject-button"
                                                                data-action="reject_extra" data-id="<?= (int)$id ?>"
                                                                data-label="<?= h($it['student_name'] . ' - ' . $it['element_type']) ?>">
                                                            <i class="fa-solid fa-xmark"></i> Reject
                                                        </button>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; endif; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                        </div>
                    </div>
                </form>

                <p class="text-muted page-note">
                    Register tab: Step 1 approves the student's activity registration first; Step 2 unlocks and approves their position (Jawatan).
                    Form tabs: Approve / Reject applies only to participation, achievement and certificate items, and requires both activity and position to be Approved first.
                </p>
            </div>
        </main>
    </div>

    <!-- REJECTION MODAL -->
    <div id="rejectModal" class="modal-overlay">
        <div class="modal-container reject-modal">
            <div class="modal-header">
                <div>
                    <h2>Reject Submission</h2>
                    <p id="rejectTarget"></p>
                </div>
                <button type="button" class="close-modal" id="closeReject">&times;</button>
            </div>

            <div class="modal-section">
                <label class="reason-label" for="reasonSelect">Select Rejection Reason:</label>
                <select id="reasonSelect" class="reason-field">
                    <option value="No certificate / proof document attached">No certificate / proof document attached</option>
                    <option value="Invalid or unreadable certificate">Invalid or unreadable certificate</option>
                    <option value="Incorrect activity or position">Incorrect activity or position</option>
                    <option value="Incomplete or incorrect information">Incomplete or incorrect information</option>
                    <option value="Other">Other</option>
                </select>

                <div id="customWrap" style="display:none;">
                    <label class="reason-label" for="customReason">Other Reason:</label>
                    <textarea id="customReason" rows="4" class="reason-field" maxlength="500" placeholder="Enter rejection reason..."></textarea>
                </div>

                <div class="modal-actions">
                    <button type="button" class="reject-button" id="cancelReject">Cancel</button>
                    <button type="button" class="approve-button" id="confirmRejectBtn">Confirm Rejection</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        const searchInput = document.getElementById("searchStudent");
        const countText = document.getElementById("countText");
        if (searchInput) {
            searchInput.addEventListener("input", function () {
                const term = this.value.toLowerCase().trim();
                let visible = 0;
                document.querySelectorAll(".item-row").forEach(function (row) {
                    const show = row.getAttribute("data-search").indexOf(term) !== -1;
                    row.style.display = show ? "" : "none";
                    if (show) visible++;
                });
                countText.textContent = visible + " item(s)";
            });
        }

        const selectAllCheckbox = document.getElementById("selectAll");
        const rowCheckboxes = document.querySelectorAll(".row-checkbox");
        const bulkBar = document.getElementById("bulkBar");
        const selectedCountSpan = document.getElementById("selectedCount");
        const bulkForm = document.getElementById("bulkForm");
        const bulkActionInput = document.getElementById("bulkActionInput");
        const bulkReasonInput = document.getElementById("bulkReasonInput");
        const singleRecordId = document.getElementById("singleRecordId");

        function submitSingleAction(actionName, recordId) {
            rowCheckboxes.forEach(function (cb) { cb.checked = false; });
            bulkActionInput.value = actionName;
            bulkReasonInput.value = "";
            singleRecordId.value = recordId;
            bulkForm.submit();
        }

        function updateBulkBar() {
            let checkedCount = 0;
            rowCheckboxes.forEach(function (cb) {
                if (cb.checked) checkedCount++;
            });
            selectedCountSpan.textContent = checkedCount;
            bulkBar.classList.toggle("show", checkedCount > 0);
        }

        if (selectAllCheckbox) {
            selectAllCheckbox.addEventListener("change", function () {
                rowCheckboxes.forEach(function (cb) {
                    cb.checked = selectAllCheckbox.checked;
                });
                updateBulkBar();
            });
        }

        rowCheckboxes.forEach(function (cb) {
            cb.addEventListener("change", updateBulkBar);
        });

        const modal = document.getElementById("rejectModal");
        const reasonSelect = document.getElementById("reasonSelect");
        const customWrap = document.getElementById("customWrap");
        const customReason = document.getElementById("customReason");

        let currentRejectMode = 'single';
        let targetSingleId = null;

        function closeReject() { modal.classList.remove("show"); }

        document.querySelectorAll(".reject-button[data-action]").forEach(function (btn) {
            btn.addEventListener("click", function () {
                currentRejectMode = 'single';
                bulkActionInput.value = btn.dataset.action;
                targetSingleId = btn.dataset.id;
                document.getElementById("rejectTarget").textContent = btn.dataset.label;
                reasonSelect.selectedIndex = 0;
                customReason.value = "";
                customWrap.style.display = "none";
                modal.classList.add("show");
            });
        });

        const bulkRejectBtn = document.getElementById("bulkRejectBtn");
        if (bulkRejectBtn) {
            bulkRejectBtn.addEventListener("click", function () {
                currentRejectMode = 'bulk';
                const currentTab = "<?= $tab ?>";
                bulkActionInput.value = (currentTab === 'extra') ? 'bulk_reject_extra' : 'bulk_reject_form';
                document.getElementById("rejectTarget").textContent = "Selected items (" + document.querySelectorAll(".row-checkbox:checked").length + " items)";
                reasonSelect.selectedIndex = 0;
                customReason.value = "";
                customWrap.style.display = "none";
                modal.classList.add("show");
            });
        }

        const bulkApproveBtn = document.getElementById("bulkApproveBtn");
        if (bulkApproveBtn) {
            bulkApproveBtn.addEventListener("click", function () {
                const currentTab = "<?= $tab ?>";
                const currentStep = "<?= $regStep ?>";
                if (currentTab === 'extra') {
                    bulkActionInput.value = 'bulk_approve_extra';
                } else if (currentTab === 'register') {
                    bulkActionInput.value = (currentStep === 'activity') ? 'bulk_approve_registration' : 'bulk_approve_position';
                } else {
                    bulkActionInput.value = 'bulk_approve_form';
                }
                bulkReasonInput.value = "";
                singleRecordId.value = "";
                bulkForm.submit();
            });
        }

        reasonSelect.addEventListener("change", function () {
            customWrap.style.display = (reasonSelect.value === "Other") ? "block" : "none";
        });

        document.getElementById("closeReject").addEventListener("click", closeReject);
        document.getElementById("cancelReject").addEventListener("click", closeReject);

        document.getElementById("confirmRejectBtn").addEventListener("click", function () {
            let reason = reasonSelect.value;
            if (reason === "Other") {
                reason = customReason.value.trim();
                if (reason === "") {
                    alert("Please enter the rejection reason.");
                    return;
                }
            }
            bulkReasonInput.value = reason;

            if (currentRejectMode === 'single') {
                rowCheckboxes.forEach(function(cb) { cb.checked = false; });
                singleRecordId.value = targetSingleId;
            } else {
                singleRecordId.value = "";
            }

            bulkForm.submit();
        });
    </script>
</body>
</html>