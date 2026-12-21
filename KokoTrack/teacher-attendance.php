<?php
session_start();
require_once 'db_conn.php';
require_once __DIR__ . '/includes/pajsk_calculator.php';
require_once __DIR__ . '/includes/pajsk_rules.php';   // which students may be marked (approved registration, usable position)
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/*
 * Status given to attendance marked by a teacher.
 * 'Approved' = counts towards the score immediately (the teacher is the verifier).
 * 'Pending'  = must still be verified in the Verification page.
 */
const TEACHER_ATTENDANCE_STATUS = 'Approved';

if (!isset($_SESSION['username']) || ($_SESSION['role'] ?? '') !== 'teacher') {
    header("Location: login.php");
    exit();
}

$currentPage = basename($_SERVER['PHP_SELF']);
$pageTitle   = 'ATTENDANCE';

// ---------- Teacher + school ----------
$stmt = $conn->prepare("
    SELECT t.staff_id, t.teacher_name, t.teacher_gender, t.position,
           t.institution, t.username, t.school_code, sch.school_name
    FROM TEACHER t
    JOIN SCHOOL sch ON t.school_code = sch.school_code
    WHERE t.username = ?
");
$stmt->bind_param("s", $_SESSION['username']);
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

// ---------- Flash messages ----------
$flashMessage = $_SESSION['flash_message'] ?? '';
$flashError   = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_message'], $_SESSION['flash_error']);

// ---------- Academic year: teachers only work on the CURRENT year ----------
// (Attendance is recorded by teachers only; students cannot submit it.)
$year = (int)date('Y');

// ---------- Helper functions ----------
function fetchActivities(mysqli $conn, string $staffId, string $schoolCode, int $year, string $domain): array
{
    $stmt = $conn->prepare("
        SELECT a.activity_name,
               MAX(CASE WHEN adv.staff_id IS NULL THEN 0 ELSE 1 END) AS is_advisor
        FROM ACTIVITY a
        LEFT JOIN ACTIVITY_ADVISOR adv
               ON adv.activity_id = a.activity_id
              AND adv.staff_id = ?
              AND adv.academic_year = a.academic_year
        WHERE a.school_code = ? AND a.academic_year = ? AND a.category = ?
        GROUP BY a.activity_name
        ORDER BY is_advisor DESC, a.activity_name ASC
    ");
    $stmt->bind_param("ssis", $staffId, $schoolCode, $year, $domain);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

function resolveScope(string $activity, array $activities): ?array
{
    if ($activity === '__ALL__') {
        return ['names' => null, 'label' => 'All activities'];
    }
    if ($activity === '__MINE__') {
        $mine = [];
        foreach ($activities as $a) {
            if ($a['is_advisor']) {
                $mine[] = $a['activity_name'];
            }
        }
        return empty($mine) ? null : ['names' => $mine, 'label' => 'My advised activities'];
    }
    foreach ($activities as $a) {
        if ($a['activity_name'] === $activity) {
            return ['names' => [$activity], 'label' => $activity];
        }
    }
    return null;
}

function fetchStudents(mysqli $conn, string $schoolCode, int $year, string $domain, ?array $names, string $mode = 'active'): array
{
    if ($names !== null && empty($names)) {
        return [];
    }

    $sql = "
        SELECT s.matrix_number, s.student_name, co.cocurriculum_id, co.activity_name,
               co.verification_status AS reg_status, c.class_name
        FROM COCURRICULUM co
        JOIN STUDENT s ON co.matrix_number = s.matrix_number
        LEFT JOIN STUDENT_CLASS sc ON sc.matrix_number = s.matrix_number
        LEFT JOIN CLASS_ASSIGNED ca ON ca.assign_id = sc.assign_id AND ca.academic_year = co.academic_year
        LEFT JOIN CLASS c ON c.class_id = ca.class_id
        WHERE s.school_code = ? AND co.academic_year = ? AND co.category = ?
    ";
    $types  = "sis";
    $params = [$schoolCode, $year, $domain];

    if ($names !== null) {
        $sql .= " AND co.activity_name IN (" . implode(',', array_fill(0, count($names), '?')) . ")";
        $types .= str_repeat('s', count($names));
        foreach ($names as $n) {
            $params[] = $n;
        }
    }

    // Attendance can only be marked for students with an approved registration AND a registered position that is
    // not rejected. Everyone else is counted as "not listed".
    $sql .= ($mode === 'active')
        ? " AND " . pajskUsableDomainSql('co')
        : " AND NOT (" . pajskUsableDomainSql('co') . ")";
    $sql .= " ORDER BY co.activity_name ASC, s.student_name ASC";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();

    $students = [];
    while ($r = $res->fetch_assoc()) {
        $key = (string)$r['matrix_number'];
        if (!isset($students[$key]) || (empty($students[$key]['class_name']) && !empty($r['class_name']))) {
            $students[$key] = $r;
        }
    }
    $stmt->close();
    return $students;
}

function validMeetingDate(string $date): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date;
}

// ---------- Input (GET for viewing, POST for saving) ----------
$domains = [
    'Club'         => 'Club & Society',
    'Uniform Body' => 'Uniformed Body',
    'Sport'        => 'Sports & Games'
];

$source = ($_SERVER['REQUEST_METHOD'] === 'POST') ? $_POST : $_GET;
$domain = $source['domain'] ?? 'Club';
if (!isset($domains[$domain])) {
    $domain = 'Club';
}
$activity = trim($source['activity'] ?? '');
$meeting  = (int)($source['meeting'] ?? 0);

$activities = fetchActivities($conn, $staffId, $schoolCode, $year, $domain);
$hasAdvised = false;
foreach ($activities as $a) {
    if ($a['is_advisor']) {
        $hasAdvised = true;
        break;
    }
}

// ---------- Registered (approved) students per activity, shown in the Activity dropdown ----------
$advisedNames   = [];
foreach ($activities as $a) {
    if ($a['is_advisor']) {
        $advisedNames[$a['activity_name']] = true;
    }
}
$activityMatrix = [];
$allMatrix      = [];
$mineMatrix     = [];
$stmtAc = $conn->prepare("
    SELECT co.activity_name, co.matrix_number
    FROM COCURRICULUM co
    JOIN STUDENT s ON co.matrix_number = s.matrix_number
    WHERE s.school_code = ? AND co.academic_year = ? AND co.category = ?
      AND " . pajskUsableDomainSql('co') . "
");
$stmtAc->bind_param("sis", $schoolCode, $year, $domain);
$stmtAc->execute();
$resAc = $stmtAc->get_result();
while ($r = $resAc->fetch_assoc()) {
    $mx = (string)$r['matrix_number'];
    $activityMatrix[$r['activity_name']][$mx] = true;
    $allMatrix[$mx] = true;
    if (isset($advisedNames[$r['activity_name']])) {
        $mineMatrix[$mx] = true;
    }
}
$stmtAc->close();
$activityCounts      = array_map('count', $activityMatrix);
$allRegisteredCount  = count($allMatrix);
$mineRegisteredCount = count($mineMatrix);

$scope = ($activity !== '') ? resolveScope($activity, $activities) : null;
if ($scope === null) {
    $activity = '';
}

// ---------- Save batch attendance ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_batch') {

    $redirect = "teacher-attendance.php?domain=" . urlencode($domain)
              . "&activity=" . urlencode($activity)
              . "&meeting=" . $meeting;

    if ($scope === null) {
        $_SESSION['flash_error'] = "Please select a valid activity.";
    } elseif ($meeting < 1 || $meeting > 12) {
        $_SESSION['flash_error'] = "Please select a valid meeting number (1 - 12).";
    } else {
        $students    = fetchStudents($conn, $schoolCode, $year, $domain, $scope['names'], 'active');
        $statuses    = $_POST['status'] ?? [];
        $dates       = $_POST['meeting_date'] ?? [];
        $notes       = $_POST['absent_note'] ?? [];
        $meetingName = "Meeting " . $meeting;

        $dateError = '';
        $groupDates = [];
        foreach ($students as $matrix => $st) {
            $matrix = (string)$matrix;
            if (!in_array($statuses[$matrix] ?? '', ['Present', 'Absent'], true)) {
                continue;
            }
            $gKey = md5($st['activity_name']);
            if (isset($groupDates[$gKey])) {
                continue;
            }
            $date = trim($dates[$gKey] ?? '');
            if (!validMeetingDate($date)) {
                $dateError = "Please select a valid meeting date for " . $st['activity_name'] . ".";
                break;
            }
            if ($date > date('Y-m-d')) {
                $dateError = "The meeting date for " . $st['activity_name'] . " cannot be in the future.";
                break;
            }
            if ((int)substr($date, 0, 4) !== $year) {
                $dateError = "The meeting date for " . $st['activity_name'] . " must be in the current academic year ({$year}).";
                break;
            }
            $groupDates[$gKey] = $date;
        }

        if ($dateError !== '') {
            $_SESSION['flash_error'] = $dateError;
        } else {
            $vStatus = TEACHER_ATTENDANCE_STATUS;
            $vBy     = ($vStatus === 'Approved') ? $staffId : null;
            $vDate   = ($vStatus === 'Approved') ? date('Y-m-d') : null;

            $newCount = 0;
            $updatedCount = 0;
            $touched = [];

            $uploadDir = 'config/uploads/attendance/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }

            $conn->begin_transaction();
            try {
                $chk = $conn->prepare("SELECT attendance_id, file_path FROM ATTENDANCE WHERE cocurriculum_id = ? AND activity_name = ? LIMIT 1");
                $ins = $conn->prepare("
                    INSERT INTO ATTENDANCE
                        (cocurriculum_id, activity_name, attendance_status, activity_date,
                         verification_status, verified_by, verified_date, file_path, verification_note)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $upd = $conn->prepare("
                    UPDATE ATTENDANCE
                    SET attendance_status = ?, activity_date = ?, verification_status = ?,
                        verified_by = ?, verified_date = ?, file_path = ?, verification_note = ?
                    WHERE attendance_id = ?
                ");

                foreach ($students as $matrix => $st) {
                    $matrix = (string)$matrix;
                    $attStatus = $statuses[$matrix] ?? '';
                    if (!in_array($attStatus, ['Present', 'Absent'], true)) {
                        continue;
                    }

                    $meetingDate = $groupDates[md5($st['activity_name'])];
                    $cocuId = (int)$st['cocurriculum_id'];
                    $absentNote = ($attStatus === 'Absent') ? trim($notes[$matrix] ?? '') : null;
                    $uploadedFilePath = null;

                    if ($attStatus === 'Absent' && isset($_FILES['absent_file']['error'][$matrix])) {
                        $fileError = $_FILES['absent_file']['error'][$matrix];
                        if ($fileError === UPLOAD_ERR_OK) {
                            $tmpName = $_FILES['absent_file']['tmp_name'][$matrix];
                            $origName = $_FILES['absent_file']['name'][$matrix];
                            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
                            if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true)) {
                                throw new RuntimeException("Invalid proof file type for {$st['student_name']}. Only PDF, JPG, JPEG, and PNG are allowed.");
                            }
                            $safeName = preg_replace('/[^a-zA-Z0-9_\.-]/', '_', $origName);
                            $newFileName = time() . '_' . $matrix . '_' . $safeName;
                            $destPath = $uploadDir . $newFileName;
                            if (!move_uploaded_file($tmpName, $destPath)) {
                                throw new RuntimeException("Failed to save uploaded proof file for {$st['student_name']}.");
                            }
                            $uploadedFilePath = $destPath;
                        } elseif ($fileError !== UPLOAD_ERR_NO_FILE) {
                            throw new RuntimeException("Proof file upload failed for {$st['student_name']} (error code {$fileError}).");
                        }
                    }

                    $chk->bind_param("is", $cocuId, $meetingName);
                    $chk->execute();
                    $existing = $chk->get_result()->fetch_assoc();

                    if ($existing) {
                        $attId = (int)$existing['attendance_id'];
                        $finalFilePath = ($attStatus === 'Absent')
                            ? ($uploadedFilePath ?? ($existing['file_path'] ?? null))
                            : null;
                        $upd->bind_param("sssssssi", $attStatus, $meetingDate, $vStatus, $vBy, $vDate, $finalFilePath, $absentNote, $attId);
                        $upd->execute();
                        $updatedCount++;
                    } else {
                        $finalFilePath = ($attStatus === 'Absent') ? $uploadedFilePath : null;
                        $ins->bind_param("issssssss", $cocuId, $meetingName, $attStatus, $meetingDate, $vStatus, $vBy, $vDate, $finalFilePath, $absentNote);
                        $ins->execute();
                        $newCount++;
                    }
                    $touched[] = $matrix;
                }

                if ($vStatus === 'Approved') {
                    foreach ($touched as $matrix) {
                        recalculateResultForStudent($conn, $matrix, $year);
                    }
                }

                $conn->commit();

                $total = $newCount + $updatedCount;
                if ($total === 0) {
                    $_SESSION['flash_error'] = "No attendance was saved. Please choose Present or Absent for the students.";
                } else {
                    $msg = "{$meetingName} attendance saved for {$total} student(s) ({$newCount} new, {$updatedCount} updated).";
                    $_SESSION['flash_message'] = $msg;
                }
            } catch (Throwable $e) {
                $conn->rollback();
                $_SESSION['flash_error'] = ($e instanceof RuntimeException)
                    ? $e->getMessage()
                    : "Could not save attendance. Please try again.";
            }
        }
    }

    header("Location: " . $redirect);
    exit();
}

// ---------- Data for the page ----------
$students      = [];
$groups        = [];
$rejectedCount = 0;
$recordedCount = [];
$existing      = [];

if ($scope !== null) {
    $students         = fetchStudents($conn, $schoolCode, $year, $domain, $scope['names'], 'active');
    $rejectedStudents = fetchStudents($conn, $schoolCode, $year, $domain, $scope['names'], 'rejected');
    $rejectedCount    = count(array_diff_key($rejectedStudents, $students));

    foreach ($students as $matrix => $st) {
        $groups[$st['activity_name']][(string)$matrix] = $st;
    }

    if (!empty($students)) {
        $ids = array_map('intval', array_column($students, 'cocurriculum_id'));
        $idList = implode(',', $ids);

        $res = $conn->query("
            SELECT activity_name, COUNT(*) AS total
            FROM ATTENDANCE
            WHERE cocurriculum_id IN ($idList)
            GROUP BY activity_name
        ");
        while ($r = $res->fetch_assoc()) {
            $recordedCount[$r['activity_name']] = (int)$r['total'];
        }

        if ($meeting >= 1 && $meeting <= 12) {
            $meetingName = "Meeting " . $meeting;
            $stmt = $conn->prepare("
                SELECT cocurriculum_id, attendance_status, activity_date, verification_status, file_path, verification_note
                FROM ATTENDANCE
                WHERE cocurriculum_id IN ($idList) AND activity_name = ?
            ");
            $stmt->bind_param("s", $meetingName);
            $stmt->execute();
            $resEx = $stmt->get_result();
            while ($r = $resEx->fetch_assoc()) {
                $existing[(int)$r['cocurriculum_id']] = $r;
            }
            $stmt->close();
        }
    }
}

$showBatch = ($scope !== null && $meeting >= 1 && $meeting <= 12);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KokoTrack - Teacher Attendance</title>
    <link rel="stylesheet" href="css/teacher-verification.css">
    <link rel="stylesheet" href="css/layout.css">
    <link rel="stylesheet" href="css/ui.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <style>
        /* Page-only styles (alerts, buttons, fonts come from ui.css) */
        .alert-info { background: #EAF2FF; color: #1E4BA3; border: 1px solid #C7DCFF; }

        .filter-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px; }
        .filter-grid label,
        .batch-toolbar .field label,
        .group-tools label { display: block; margin-bottom: 6px; color: var(--muted); font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.3px; }
        .filter-grid select { width: 100%; }
        .filter-note { margin-top: 10px; }

        .batch-title { margin-bottom: 14px; color: var(--ink); font-size: 14px; font-weight: 700; }
        .batch-count { margin-left: 6px; color: var(--muted); font-size: 12px; font-weight: 400; }

        .batch-toolbar { display: flex; gap: 12px; align-items: flex-end; flex-wrap: wrap; margin-bottom: 14px; }
        .batch-toolbar .search-input-wrapper { min-width: 220px; }
        .batch-toolbar button,
        .group-tools button { height: 38px; padding: 0 16px; border-radius: 6px; font-size: 12px; font-weight: 700; }
        .group-tools input[type="date"] { height: 38px; padding: 0 10px; border: 1px solid #CBD5DE; border-radius: 6px; color: var(--ink); font-size: 13px; }

        .group-box { border: 1px solid var(--line); border-radius: 8px; margin-bottom: 18px; overflow: hidden; }
        .group-head { display: flex; justify-content: space-between; align-items: flex-end; gap: 12px; flex-wrap: wrap;
                      padding: 12px 16px; background: var(--soft); border-bottom: 1px solid var(--line); }
        .group-head h4 { color: var(--ink); font-size: 14px; font-weight: 700; }
        .group-head small { display: block; margin-top: 2px; color: var(--muted); font-size: 12px; }
        .group-tools { display: flex; gap: 10px; align-items: flex-end; flex-wrap: wrap; }

        /* Present / Absent buttons */
        .att-toggle { display: flex; gap: 8px; }
        .att-opt { cursor: pointer; }
        .att-opt input { display: none; }
        .att-opt span { display: inline-block; padding: 6px 14px; border: 2px solid #CBD5DE; border-radius: 8px; font-size: 12px; font-weight: 700; background: #fff; color: #66788A; }
        .att-opt.present input:checked + span { border-color: #22C55E; background: #F0FDF4; color: #15803D; }
        .att-opt.absent input:checked + span { border-color: #EF4444; background: #FEF2F2; color: #B91C1C; }

        /* Absent reason + proof */
        .absent-details-container { margin-top: 8px; }
        .absent-note { display: block; width: 100%; height: 32px; margin-bottom: 6px; padding: 0 10px; border: 1px solid #CBD5DE; border-radius: 6px; color: var(--ink); font-size: 12px; }
        .absent-proof { color: var(--muted); font-size: 11px; }
        .absent-proof input[type="file"] { font-size: 11px; }
        .absent-proof a { color: var(--blue); font-weight: 600; text-decoration: none; }

        /* Current Record pill coloured by attendance status */
        .status-pill.att-saved-present { background: #DCFCE7; color: #15803D; }
        .status-pill.att-saved-absent { background: #FEE2E2; color: #B91C1C; }

        .summary-line { margin: 10px 0 0; color: var(--muted); font-size: 12px; }
        .save-row { display: flex; justify-content: flex-end; margin-top: 16px; }

        @media (max-width: 768px) { .filter-grid { grid-template-columns: 1fr; } }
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

            <!-- PAGE CONTENT BODY -->
            <div class="form-content">
                <div class="page-heading">
                    <div>
                        <h1>Activity Attendance</h1>
                        <p>Record attendance for each meeting of a club, uniformed body or sport. Academic Year <?= (int)$year ?>.</p>
                    </div>
                </div>

                <?php if ($flashMessage): ?>
                    <div class="alert alert-success"><?= htmlspecialchars($flashMessage) ?></div>
                <?php endif; ?>
                <?php if ($flashError): ?>
                    <div class="alert alert-error"><?= htmlspecialchars($flashError) ?></div>
                <?php endif; ?>

                <!-- STEP 1: CHOOSE DOMAIN / ACTIVITY / MEETING (Year selection removed) -->
                <div class="card">
                    <form method="GET" action="teacher-attendance.php" id="filterForm">
                        <div class="filter-grid">
                            <div>
                                <label for="domain">Domain / Kategori</label>
                                <select name="domain" id="domain" class="status-dropdown" onchange="this.form.activity.value=''; this.form.submit()">
                                    <?php foreach ($domains as $key => $label): ?>
                                        <option value="<?= htmlspecialchars($key) ?>" <?= $key === $domain ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div>
                                <label for="activity">Activity / Aktiviti</label>
                                <select name="activity" id="activity" class="status-dropdown" onchange="this.form.submit()">
                                    <option value="">-- Select Activity --</option>
                                    <?php if (!empty($activities)): ?>
                                        <option value="__ALL__" <?= $activity === '__ALL__' ? 'selected' : '' ?>>All activities in this domain (registered: <?= (int)$allRegisteredCount ?>)</option>
                                        <?php if ($hasAdvised): ?>
                                            <option value="__MINE__" <?= $activity === '__MINE__' ? 'selected' : '' ?>>★ My advised activities (registered: <?= (int)$mineRegisteredCount ?>)</option>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <?php foreach ($activities as $a): ?>
                                        <option value="<?= htmlspecialchars($a['activity_name']) ?>" <?= $a['activity_name'] === $activity ? 'selected' : '' ?>>
                                            <?= $a['is_advisor'] ? '★ ' : '' ?><?= htmlspecialchars($a['activity_name']) ?> (registered: <?= (int)($activityCounts[$a['activity_name']] ?? 0) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div>
                                <label for="meeting">Meeting / Perjumpaan</label>
                                <select name="meeting" id="meeting" class="status-dropdown" onchange="this.form.submit()" <?= $activity === '' ? 'disabled' : '' ?>>
                                    <option value="0">-- Select Meeting --</option>
                                    <?php for ($m = 1; $m <= 12; $m++):
                                        $mName = "Meeting " . $m;
                                        $recorded = $recordedCount[$mName] ?? 0;
                                    ?>
                                        <option value="<?= $m ?>" <?= $m === $meeting ? 'selected' : '' ?>>
                                            Meeting <?= $m ?><?= $recorded > 0 ? " (recorded: {$recorded})" : '' ?>
                                        </option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                        </div>
                    </form>
                    <small class="count-text filter-note">
                        ★ = activities you advise. Choose "All activities" to mark a whole domain in one batch.
                    </small>
                </div>

                <?php if (empty($activities)): ?>
                    <div class="card">
                        <div class="empty-state">
                            <i class="fa-solid fa-folder-open empty-icon"></i>
                            <p>No <?= htmlspecialchars($domains[$domain]) ?> activities found for Academic Year <?= (int)$year ?>.</p>
                        </div>
                    </div>

                <?php elseif ($activity === ''): ?>
                    <div class="alert alert-info">Select an activity (or "All activities") and a meeting to display the students.</div>

                <?php elseif (!$showBatch): ?>
                    <div class="alert alert-info">Select a meeting (1 - 12) to record attendance for <strong><?= htmlspecialchars($scope['label']) ?></strong>.</div>

                <?php else: ?>
                    <!-- STEP 2: BATCH ATTENDANCE -->
                    <?php if ($rejectedCount > 0): ?>
                        <div class="alert alert-info">
                            <?= (int)$rejectedCount ?> student(s) are not listed because their registration is pending or rejected, or their position is missing or rejected (only students with an approved registration and a valid position can be marked).
                        </div>
                    <?php endif; ?>

                    <?php if (empty($students)): ?>
                        <div class="card">
                            <div class="empty-state">
                                <i class="fa-solid fa-user-slash empty-icon"></i>
                                <p>No officially approved registered students found in <?= htmlspecialchars($scope['label']) ?> for <?= (int)$year ?>.</p>
                            </div>
                        </div>
                    <?php else: ?>
                        <form method="POST" action="teacher-attendance.php" id="batchForm" enctype="multipart/form-data">
                            <input type="hidden" name="action" value="save_batch">
                            <input type="hidden" name="domain" value="<?= htmlspecialchars($domain) ?>">
                            <input type="hidden" name="activity" value="<?= htmlspecialchars($activity) ?>">
                            <input type="hidden" name="meeting" value="<?= (int)$meeting ?>">

                            <div class="card">
                                <h3 class="batch-title">
                                    <?= htmlspecialchars($domains[$domain]) ?>: <?= htmlspecialchars($scope['label']) ?> &ndash; Meeting <?= (int)$meeting ?>
                                    <span class="batch-count">(<?= count($students) ?> students)</span>
                                </h3>

                                <div class="batch-toolbar">
                                    <div class="search-input-wrapper">
                                        <i class="fa-solid fa-magnifying-glass search-icon"></i>
                                        <input type="text" id="searchStudent" placeholder="Search by name or matrix number...">
                                    </div>
                                    <button type="button" class="reject-button" id="allAbsent">All Absent (everything)</button>
                                    <button type="button" class="approve-button" id="allPresent">All Present (everything)</button>
                                </div>

                                <?php foreach ($groups as $actName => $groupStudents):
                                    $gKey = md5($actName);

                                    $groupDate = date('Y-m-d');
                                    foreach ($groupStudents as $gs) {
                                        $ex = $existing[(int)$gs['cocurriculum_id']] ?? null;
                                        if ($ex && !empty($ex['activity_date'])) {
                                            $groupDate = $ex['activity_date'];
                                            break;
                                        }
                                    }
                                ?>
                                    <div class="group-box" data-group="<?= htmlspecialchars($gKey) ?>">
                                        <div class="group-head">
                                            <div>
                                                <h4><?= htmlspecialchars($actName) ?></h4>
                                                <small><?= count($groupStudents) ?> students</small>
                                            </div>
                                            <div class="group-tools">
                                                <div>
                                                    <label>Meeting Date / Tarikh</label>
                                                    <input type="date" name="meeting_date[<?= htmlspecialchars($gKey) ?>]"
                                                           value="<?= htmlspecialchars($groupDate) ?>" max="<?= date('Y-m-d') ?>" required>
                                                </div>
                                                <button type="button" class="reject-button group-absent">Mark all Absent</button>
                                                <button type="button" class="approve-button group-present">Mark all Present</button>
                                            </div>
                                        </div>

                                        <table class="student-table">
                                            <thead>
                                                <tr>
                                                    <th>No.</th>
                                                    <th>Matrix Number</th>
                                                    <th>Student Name</th>
                                                    <th>Class</th>
                                                    <th>Registration</th>
                                                    <th>Current Record</th>
                                                    <th>Attendance & Proof</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php $no = 1; foreach ($groupStudents as $matrix => $st):
                                                    $cid = (int)$st['cocurriculum_id'];
                                                    $ex  = $existing[$cid] ?? null;
                                                    // New meeting (no saved record): nothing selected yet
                                                    $checkedStatus = $ex['attendance_status'] ?? '';
                                                    $searchText = strtolower($st['student_name'] . ' ' . $matrix);
                                                ?>
                                                    <tr class="student-row" data-search="<?= htmlspecialchars($searchText) ?>" data-saved="<?= $ex ? '1' : '0' ?>">
                                                        <td><?= $no++ ?>.</td>
                                                        <td><strong><?= htmlspecialchars((string)$matrix) ?></strong></td>
                                                        <td><?= htmlspecialchars($st['student_name']) ?></td>
                                                        <td><?= !empty($st['class_name']) ? htmlspecialchars($st['class_name']) : '-' ?></td>
                                                        <td>
                                                            <span class="status-pill status-approved">
                                                                <?= htmlspecialchars($st['reg_status']) ?>
                                                            </span>
                                                        </td>
                                                        <td>
                                                            <?php if ($ex):
                                                                $attClass = strtolower($ex['attendance_status'] ?? '') === 'absent' ? 'att-saved-absent' : 'att-saved-present';
                                                            ?>
                                                                <span class="status-pill <?= $attClass ?>">
                                                                    <?= htmlspecialchars($ex['attendance_status']) ?>
                                                                </span>
                                                            <?php else: ?>
                                                                <span class="text-muted">Not recorded</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td>
                                                            <div class="att-toggle">
                                                                <label class="att-opt present">
                                                                    <input type="radio" name="status[<?= htmlspecialchars((string)$matrix) ?>]" value="Present" <?= $checkedStatus === 'Present' ? 'checked' : '' ?> onchange="toggleAbsentDetails(this)">
                                                                    <span><i class="fa-solid fa-circle-check"></i> Present</span>
                                                                </label>
                                                                <label class="att-opt absent">
                                                                    <input type="radio" name="status[<?= htmlspecialchars((string)$matrix) ?>]" value="Absent" <?= $checkedStatus === 'Absent' ? 'checked' : '' ?> onchange="toggleAbsentDetails(this)">
                                                                    <span><i class="fa-solid fa-circle-xmark"></i> Absent</span>
                                                                </label>
                                                            </div>
                                                            <div class="absent-details-container" style="<?= $checkedStatus === 'Absent' ? '' : 'display: none;' ?>">
                                                                <input type="text" class="absent-note" name="absent_note[<?= htmlspecialchars((string)$matrix) ?>]" placeholder="Reason (e.g., MC / Sick Leave)" value="<?= htmlspecialchars($ex['verification_note'] ?? '') ?>" <?= $checkedStatus === 'Absent' ? '' : 'disabled' ?>>
                                                                <div class="absent-proof">
                                                                    Proof File: <input type="file" name="absent_file[<?= htmlspecialchars((string)$matrix) ?>]" accept=".pdf,.jpg,.jpeg,.png" <?= $checkedStatus === 'Absent' ? '' : 'disabled' ?>>
                                                                    <?php if (!empty($ex['file_path'])): ?>
                                                                        <br><a href="<?= htmlspecialchars($ex['file_path']) ?>" target="_blank"><i class="fa-solid fa-paperclip"></i> View current proof</a>
                                                                    <?php endif; ?>
                                                                </div>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endforeach; ?>

                                <p class="summary-line" id="summaryLine"></p>
                                <p class="summary-line">
                                    Attendance can only be recorded for students with an approved registration and a registered, not rejected position.
                                </p>
                                <p class="summary-line">
                                    A saved record cannot be cleared. To correct a mistake, switch it to Present or Absent and save again.
                                </p>

                                <div class="save-row">
                                    <button type="submit" class="view-button">
                                        <i class="fa-solid fa-floppy-disk"></i> Save Attendance
                                    </button>
                                </div>
                            </div>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <script>
        function toggleAbsentDetails(radio) {
            const td = radio.closest('td');
            const detailsDiv = td.querySelector('.absent-details-container');
            const absentRadio = td.querySelector('input[value="Absent"]');
            const isAbsent = !!(absentRadio && absentRadio.checked);
            if (detailsDiv) {
                detailsDiv.style.display = isAbsent ? 'block' : 'none';
                detailsDiv.querySelectorAll('input').forEach(function (inp) {
                    inp.disabled = !isAbsent;
                });
            }
        }

        // Batch form helpers
        const batchForm = document.getElementById("batchForm");

        if (batchForm) {
            const summaryLine = document.getElementById("summaryLine");
            const searchInput = document.getElementById("searchStudent");

            function updateSummary() {
                const total   = batchForm.querySelectorAll('.student-row').length;
                const present = batchForm.querySelectorAll('input[value="Present"]:checked').length;
                const absent  = batchForm.querySelectorAll('input[value="Absent"]:checked').length;
                const notMarked = total - present - absent;
                summaryLine.textContent = "Present: " + present + "  |  Absent: " + absent + "  |  Not marked: " + notMarked;
            }

            function markIn(container, value) {
                container.querySelectorAll('input[type="radio"][value="' + value + '"]').forEach(function (radio) {
                    radio.checked = true;
                    toggleAbsentDetails(radio);
                });
                updateSummary();
            }

            document.getElementById("allPresent").addEventListener("click", function () { markIn(batchForm, "Present"); });
            document.getElementById("allAbsent").addEventListener("click", function () { markIn(batchForm, "Absent"); });

            batchForm.querySelectorAll(".group-box").forEach(function (box) {
                box.querySelector(".group-present").addEventListener("click", function () { markIn(box, "Present"); });
                box.querySelector(".group-absent").addEventListener("click", function () { markIn(box, "Absent"); });
            });

            batchForm.addEventListener("change", updateSummary);

            // New record: click a selected Present/Absent button again to unselect it.
            // Saved record: the buttons only switch between Present and Absent (never cleared).
            batchForm.querySelectorAll(".att-opt").forEach(function (label) {
                label.addEventListener("click", function (e) {
                    e.preventDefault();
                    const radio = label.querySelector('input[type="radio"]');
                    const row = label.closest('.student-row');
                    const hasSavedRecord = row && row.getAttribute('data-saved') === '1';
                    radio.checked = hasSavedRecord ? true : !radio.checked;
                    toggleAbsentDetails(radio);
                    updateSummary();
                });
            });

            searchInput.addEventListener("input", function () {
                const term = this.value.toLowerCase().trim();
                batchForm.querySelectorAll(".student-row").forEach(function (row) {
                    row.style.display = row.getAttribute("data-search").indexOf(term) !== -1 ? "" : "none";
                });
            });

            updateSummary();
        }
    </script>
</body>
</html>