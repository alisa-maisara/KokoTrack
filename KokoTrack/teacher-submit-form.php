<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'db_conn.php';
require_once __DIR__ . '/includes/pajsk_calculator.php'; // also loads score_matrix.php
require_once __DIR__ . '/includes/pajsk_rules.php';      // registration / position rules shared with the other pages
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/*
 * Status given to records submitted by a teacher for a student.
 * 'Approved' = counted immediately (the teacher is the verifier).
 * 'Pending'  = must still be verified in the Verification page.
 */
const TEACHER_SUBMISSION_STATUS = 'Approved';

/*
 * Folder (relative to this file) where certificate / proof files are stored.
 */
const CERTIFICATE_DIR = 'uploads/certificates/';
const CERTIFICATE_MAX_BYTES = 5242880; // 5 MB

$currentPage = basename($_SERVER['PHP_SELF']);
$pageTitle   = 'SUBMIT FORM';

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

// ---------- Helpers ----------
function h($value): string
{
    return htmlspecialchars((string)$value);
}

function dash($value): string
{
    return ($value === null || trim((string)$value) === '') ? '-' : h($value);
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
    $stmt = $conn->prepare("
        SELECT s.matrix_number, s.student_name, s.student_ic
        FROM STUDENT s
        WHERE s.matrix_number = ? AND s.school_code = ?
        LIMIT 1
    ");
    $stmt->bind_param("ss", $matrix, $schoolCode);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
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

function getCocu(mysqli $conn, string $matrix, int $year, string $category): ?array
{
    $stmt = $conn->prepare("
        SELECT cocurriculum_id, activity_name, position_title, verification_status,
               position_verification_status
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

function validPastDate(string $date): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date && $date <= date('Y-m-d');
}

/**
 * Stars for the NILAM label. Same thresholds as getEkstraKurikulumScore()
 * in score_matrix.php (Jadual 16), so the label always agrees with the score.
 */
function nilamStars(int $books): int
{
    if ($books >= 600) return 5;
    if ($books >= 480) return 4;
    if ($books >= 360) return 3;
    if ($books >= 240) return 2;
    if ($books >= 120) return 1;
    return 0;
}

function submissionFields(string $staffId): array
{
    $status = TEACHER_SUBMISSION_STATUS;
    return [
        $status,
        ($status === 'Approved') ? $staffId : null,
        ($status === 'Approved') ? date('Y-m-d') : null
    ];
}

function hasUpload(string $field): bool
{
    return isset($_FILES[$field]) && ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
}

function storeCertificateFile(array $file): string
{
    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('The certificate could not be uploaded. Please try again (maximum 5 MB).');
    }
    if ($file['size'] > CERTIFICATE_MAX_BYTES) {
        throw new RuntimeException('The certificate is too large (maximum 5 MB).');
    }

    $allowed = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!isset($allowed[$ext])) {
        throw new RuntimeException('Only PDF, JPG or PNG files are allowed.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    if ($finfo->file($file['tmp_name']) !== $allowed[$ext]) {
        throw new RuntimeException('The file content does not match its type.');
    }

    $dir = __DIR__ . '/' . CERTIFICATE_DIR;
    if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
        throw new RuntimeException('The certificate folder could not be created.');
    }

    $name = date('YmdHis') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . $name)) {
        throw new RuntimeException('The certificate could not be saved.');
    }
    return $name;
}

/* Web path of a certificate: files saved by teachers store only the file name,
   files saved from the student pages already store the folder (uploads/certificates/...). */
function certUrl(string $name): string
{
    return (strpos($name, '/') !== false) ? $name : CERTIFICATE_DIR . $name;
}

function removeCertificateFile(string $name): void
{
    $path = __DIR__ . '/' . CERTIFICATE_DIR . basename($name);
    if (is_file($path)) {
        @unlink($path);
    }
}

function insertCertificate(mysqli $conn, string $matrix, ?int $cocuId, ?int $extraId, string $certName, string $staffId, ?int $participationId = null): void
{
    [$vStatus, $vBy, $vDate] = submissionFields($staffId);
    $today = date('Y-m-d');

    if ($cocuId !== null && $participationId !== null) {
        // Certificate that belongs to one submitted form
        $stmt = $conn->prepare("
            INSERT INTO CERTIFICATE (cocu_id, participation_id, uploaded_by, uploaded_date, cert_name, verification_status, verified_by, verified_date)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param("iissssss", $cocuId, $participationId, $matrix, $today, $certName, $vStatus, $vBy, $vDate);
    } elseif ($cocuId !== null) {
        $stmt = $conn->prepare("
            INSERT INTO CERTIFICATE (cocu_id, uploaded_by, uploaded_date, cert_name, verification_status, verified_by, verified_date)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param("issssss", $cocuId, $matrix, $today, $certName, $vStatus, $vBy, $vDate);
    } else {
        $stmt = $conn->prepare("
            INSERT INTO CERTIFICATE (extra_score_id, uploaded_by, uploaded_date, cert_name, verification_status, verified_by, verified_date)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param("issssss", $extraId, $matrix, $today, $certName, $vStatus, $vBy, $vDate);
    }
    $stmt->execute();
    $stmt->close();
}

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

// ---------- ACTION HANDLERS ----------
function actionRegisterDomain(mysqli $conn, array $stu, int $year, string $staffId, string $schoolCode): string
{
    $matrix = $stu['matrix_number'];
    $cat = $_POST['category'] ?? '';
    if (!in_array($cat, ['Club', 'Uniform Body', 'Sport'], true)) {
        throw new RuntimeException('Invalid domain.');
    }
    if (getCocu($conn, $matrix, $year, $cat)) {
        throw new RuntimeException('This domain is already registered for this year.');
    }

    $activity = trim($_POST['activity_name'] ?? '');
    $position = trim($_POST['position_title'] ?? '');

    // The activity row is locked until the end of the transaction, so two registrations cannot take the last slot together
    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare("SELECT max_capacity FROM ACTIVITY WHERE school_code = ? AND academic_year = ? AND category = ? AND activity_name = ? FOR UPDATE");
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
              AND co.verification_status <> 'Rejected'
        ");
        $stmt->bind_param("sisss", $schoolCode, $year, $cat, $activity, $matrix);
        $stmt->execute();
        $members = (int)$stmt->get_result()->fetch_row()[0];
        $stmt->close();
        if ($members >= (int)$act['max_capacity']) {
            throw new RuntimeException('This activity is full (' . $members . '/' . (int)$act['max_capacity'] . ').');
        }

        $score = min(10.0, (float)getJawatanScore($position, $cat === 'Uniform Body' ? $activity : ''));
        [$vStatus, $vBy, $vDate] = submissionFields($staffId);

        // The position is verified together with the registration. Without this the column
        // defaults to 'Pending' and the position marks are not counted in the result.
        $ins = $conn->prepare("
            INSERT INTO COCURRICULUM
                (matrix_number, academic_year, category, activity_name, position_title, position_score,
                 verification_status, verified_by, verified_date, position_verification_status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $ins->bind_param("sisssdssss", $matrix, $year, $cat, $activity, $position, $score, $vStatus, $vBy, $vDate, $vStatus);
        $ins->execute();
        $ins->close();

        recalculateResultForStudent($conn, $matrix, $year);
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
    return "{$cat} registered: {$activity}.";
}

function postStr(string $name): string
{
    $v = $_POST[$name] ?? '';
    return is_string($v) ? trim($v) : '';
}

/*
 * Gets the position number from labels such as "1st Place" or "First Place".
 * The matrix order is used as a fallback for labels without a number or ordinal word.
 */
function getRankPositionPHP(string $name, int $index): int
{
    if (preg_match('/\b([1-5])(?:st|nd|rd|th)?\b/i', $name, $match)) {
        return (int)$match[1];
    }

    $words = [
        'first'  => 1,
        'second' => 2,
        'third'  => 3,
        'fourth' => 4,
        'fifth'  => 5
    ];

    if (preg_match('/\b(first|second|third|fourth|fifth)\b/i', $name, $match)) {
        return $words[strtolower($match[1])];
    }

    return $index + 1;
}

/*
 * Reads and checks the fields of ONE form: participation (required) with an optional achievement.
 * The marks are worked out here with the shared score tables, never taken from the browser.
 */
function readRecordFields(): array
{
    $f = [
        'event'    => postStr('event_name'),
        'date'     => postStr('event_date'),
        'level'    => postStr('level'),
        'type'     => postStr('type'),
        'achLevel' => postStr('ach_level'),
        'achRank'  => postStr('ach_rank'),
        'format'   => (postStr('format') === 'group') ? 'group' : 'individual',
    ];

    if ($f['event'] === '' || strlen($f['event']) > 100) {
        throw new RuntimeException('Please enter the activity / event name (max 100 characters).');
    }
    if (!validPastDate($f['date'])) {
        throw new RuntimeException('Please enter a valid event date (not in the future).');
    }
    if (!isset(PAJSK_INVOLVEMENT_MATRIX[$f['level']]) || !in_array($f['type'], ['I', 'II', 'III'], true)) {
        throw new RuntimeException('Please select the involvement level and type.');
    }
    $f['partScore'] = (float)getParticipationScore($f['level'], $f['type']);

    $f['hasAch']   = ($f['achLevel'] !== '' || $f['achRank'] !== '');
    $f['achScore'] = 0.0;
    if ($f['hasAch']) {
        if (!isset(PAJSK_ACHIEVEMENT_MATRIX[$f['achLevel']][$f['achRank']])) {
            throw new RuntimeException('Achievement: please select both the level and the rank.');
        }

        $rankOptions = array_keys(PAJSK_ACHIEVEMENT_MATRIX[$f['achLevel']]);
        $rankPosition = null;
        foreach ($rankOptions as $index => $rankName) {
            if ($rankName === $f['achRank']) {
                $rankPosition = getRankPositionPHP($rankName, $index);
                break;
            }
        }

        $maxRank = ($f['format'] === 'group') ? 3 : 5;
        if ($rankPosition === null || $rankPosition > $maxRank) {
            if ($f['format'] === 'group') {
                throw new RuntimeException('Group achievement rank must be 1st, 2nd or 3rd place.');
            }
            throw new RuntimeException('Individual achievement rank must be between 1st and 5th place.');
        }

        $f['achScore'] = (float)getAchievementScore($f['achLevel'], $f['achRank'], $f['format']);
        if ($f['achScore'] <= 0) {
            throw new RuntimeException('Achievement: a group event only scores 1st to 3rd place.');
        }
    }
    return $f;
}

function actionSaveRecord(mysqli $conn, array $stu, int $year, string $staffId): string
{
    $matrix = $stu['matrix_number'];
    $cat = $_POST['category'] ?? '';
    $cocu = in_array($cat, ['Club', 'Uniform Body', 'Sport'], true) ? getCocu($conn, $matrix, $year, $cat) : null;
    if (!$cocu) {
        throw new RuntimeException('Register the domain first.');
    }
    $cid = (int)$cocu['cocurriculum_id'];

    // A rejected registration / position, or a missing position, cannot take a form
    $blockReason = pajskDomainBlockReason($cocu, $cat);
    if ($blockReason !== null) {
        throw new RuntimeException($blockReason . ' A form cannot be submitted for this domain.');
    }

    $f = readRecordFields();
    $hasFile = hasUpload('certificate');
    if (!$hasFile) {
        throw new RuntimeException('A certificate or proof file must be uploaded for every form.');
    }

    $chk = $conn->prepare("
        SELECT participation_id FROM PARTICIPATION
        WHERE cocurriculum_id = ? AND activity_name = ? AND participation_date = ?
          AND participation_level = ? AND participation_type = ? LIMIT 1
    ");
    $chk->bind_param("issss", $cid, $f['event'], $f['date'], $f['level'], $f['type']);
    $chk->execute();
    $dup = $chk->get_result()->fetch_assoc();
    $chk->close();
    if ($dup) {
        throw new RuntimeException('This form is already recorded.');
    }

    [$vStatus, $vBy, $vDate] = submissionFields($staffId);
    $certName = $hasFile ? storeCertificateFile($_FILES['certificate']) : null;

    try {
        $conn->begin_transaction();

        $ins = $conn->prepare("
            INSERT INTO PARTICIPATION
                (cocurriculum_id, activity_name, participation_date, participation_level, participation_type,
                 participation_score, verification_status, verified_by, verified_date)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $ins->bind_param("issssdsss", $cid, $f['event'], $f['date'], $f['level'], $f['type'], $f['partScore'], $vStatus, $vBy, $vDate);
        $ins->execute();
        $partId = (int)$conn->insert_id;
        $ins->close();

        if ($f['hasAch']) {
            $ins = $conn->prepare("
                INSERT INTO ACHIEVEMENT (cocurriculum_id, participation_id, participation_level, participation_rank, participation_score, verification_status)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $ins->bind_param("iissds", $cid, $partId, $f['achLevel'], $f['achRank'], $f['achScore'], $vStatus);
            $ins->execute();
            $ins->close();
        }

        if ($certName !== null) {
            insertCertificate($conn, $matrix, $cid, null, $certName, $staffId, $partId);
        }

        recalculateResultForStudent($conn, $matrix, $year);
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        if ($certName !== null) {
            removeCertificateFile($certName);
        }
        throw $e;
    }

    $parts = ["involvement (" . number_format($f['partScore'], 0) . " marks)"];
    if ($f['hasAch']) $parts[] = "achievement (" . number_format($f['achScore'], 0) . " marks)";
    if ($hasFile)     $parts[] = "certificate";
    return "Form saved: " . implode(', ', $parts) . ".";
}

/* Finds one submitted form of this student in the current year (never trust the posted id). */
function findOwnForm(mysqli $conn, string $matrix, int $year): array
{
    $pid = (int)($_POST['participation_id'] ?? 0);
    $stmt = $conn->prepare("
        SELECT p.participation_id, p.cocurriculum_id,
               co.category, co.verification_status, co.position_title, co.position_verification_status
        FROM PARTICIPATION p
        JOIN COCURRICULUM co ON co.cocurriculum_id = p.cocurriculum_id
        WHERE p.participation_id = ? AND co.matrix_number = ? AND co.academic_year = ?
        LIMIT 1
    ");
    $stmt->bind_param("isi", $pid, $matrix, $year);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        throw new RuntimeException('Form not found for the current academic year.');
    }
    return $row;
}

/* Edit one submitted form (activity, involvement, achievement, date, certificate) and recalculate. */
function actionUpdateRecord(mysqli $conn, array $stu, int $year, string $staffId): string
{
    $matrix = $stu['matrix_number'];
    $form   = findOwnForm($conn, $matrix, $year);
    $pid    = (int)$form['participation_id'];
    $cid    = (int)$form['cocurriculum_id'];

    $blockReason = pajskDomainBlockReason($form, (string)$form['category']);
    if ($blockReason !== null) {
        throw new RuntimeException($blockReason . ' A form cannot be edited for this domain.');
    }

    $f = readRecordFields();

    $chk = $conn->prepare("
        SELECT participation_id FROM PARTICIPATION
        WHERE cocurriculum_id = ? AND activity_name = ? AND participation_date = ?
          AND participation_level = ? AND participation_type = ? AND participation_id <> ? LIMIT 1
    ");
    $chk->bind_param("issssi", $cid, $f['event'], $f['date'], $f['level'], $f['type'], $pid);
    $chk->execute();
    $dup = $chk->get_result()->fetch_assoc();
    $chk->close();
    if ($dup) {
        throw new RuntimeException('Another form with the same details already exists.');
    }

    [$vStatus, $vBy, $vDate] = submissionFields($staffId);
    $removeCert = isset($_POST['remove_certificate']);

    // Every form must keep a certificate / proof: removing it needs a new file
    $q = $conn->prepare("SELECT COUNT(*) FROM CERTIFICATE WHERE participation_id = ?");
    $q->bind_param("i", $pid);
    $q->execute();
    $hadCerts = (int)$q->get_result()->fetch_row()[0];
    $q->close();
    if (!hasUpload('certificate') && ($removeCert || $hadCerts === 0)) {
        throw new RuntimeException('A certificate or proof file must be uploaded for every form.');
    }

    $newFile    = hasUpload('certificate') ? storeCertificateFile($_FILES['certificate']) : null;
    $oldFiles   = [];

    try {
        $conn->begin_transaction();

        $upd = $conn->prepare("
            UPDATE PARTICIPATION
            SET activity_name = ?, participation_date = ?, participation_level = ?, participation_type = ?,
                participation_score = ?, verification_status = ?, verified_by = ?, verified_date = ?,
                verification_note = NULL
            WHERE participation_id = ? AND cocurriculum_id = ?
        ");
        $upd->bind_param("ssssdsssii", $f['event'], $f['date'], $f['level'], $f['type'], $f['partScore'], $vStatus, $vBy, $vDate, $pid, $cid);
        $upd->execute();
        $upd->close();

        // Achievement of this form
        $q = $conn->prepare("SELECT achievement_id FROM ACHIEVEMENT WHERE participation_id = ? LIMIT 1");
        $q->bind_param("i", $pid);
        $q->execute();
        $ach = $q->get_result()->fetch_assoc();
        $q->close();

        if ($f['hasAch']) {
            if ($ach) {
                $aid = (int)$ach['achievement_id'];
                $upd = $conn->prepare("
                    UPDATE ACHIEVEMENT
                    SET participation_level = ?, participation_rank = ?, participation_score = ?, verification_status = ?
                    WHERE achievement_id = ?
                ");
                $upd->bind_param("ssdsi", $f['achLevel'], $f['achRank'], $f['achScore'], $vStatus, $aid);
            } else {
                $upd = $conn->prepare("
                    INSERT INTO ACHIEVEMENT (cocurriculum_id, participation_id, participation_level, participation_rank, participation_score, verification_status)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $upd->bind_param("iissds", $cid, $pid, $f['achLevel'], $f['achRank'], $f['achScore'], $vStatus);
            }
            $upd->execute();
            $upd->close();
        } elseif ($ach) {
            $del = $conn->prepare("DELETE FROM ACHIEVEMENT WHERE participation_id = ?");
            $del->bind_param("i", $pid);
            $del->execute();
            $del->close();
        }

        // Certificate of this form: a new file replaces the old one, or the old one can be removed
        if ($newFile !== null || $removeCert) {
            $q = $conn->prepare("SELECT cert_id, cert_name FROM CERTIFICATE WHERE participation_id = ?");
            $q->bind_param("i", $pid);
            $q->execute();
            $old = $q->get_result()->fetch_all(MYSQLI_ASSOC);
            $q->close();

            foreach ($old as $c) {
                $oldFiles[] = $c['cert_name'];
                $del = $conn->prepare("DELETE FROM CERTIFICATE WHERE cert_id = ?");
                $del->bind_param("i", $c['cert_id']);
                $del->execute();
                $del->close();
            }
            if ($newFile !== null) {
                insertCertificate($conn, $matrix, $cid, null, $newFile, $staffId, $pid);
            }
        }

        recalculateResultForStudent($conn, $matrix, $year);
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        if ($newFile !== null) {
            removeCertificateFile($newFile);
        }
        throw $e;
    }

    foreach ($oldFiles as $file) {
        removeCertificateFile($file);
    }
    return "Form updated and the score recalculated.";
}

/* Attach an older (unlinked) certificate to one submitted form of the same domain. */
function actionLinkCertificate(mysqli $conn, array $stu, int $year): string
{
    $matrix = $stu['matrix_number'];
    $form   = findOwnForm($conn, $matrix, $year);
    $pid    = (int)$form['participation_id'];
    $cid    = (int)$form['cocurriculum_id'];
    $certId = (int)($_POST['cert_id'] ?? 0);

    $upd = $conn->prepare("
        UPDATE CERTIFICATE
        SET participation_id = ?
        WHERE cert_id = ? AND uploaded_by = ? AND cocu_id = ?
    ");
    $upd->bind_param("iisi", $pid, $certId, $matrix, $cid);
    $upd->execute();
    $linked = $upd->affected_rows;
    $upd->close();

    if ($linked < 1) {
        throw new RuntimeException('The certificate could not be linked. It must belong to the same domain as the form.');
    }
    return "Certificate linked to the form.";
}

/* Remove one submitted form with everything that belongs to it, then recalculate. */
function actionDeleteForm(mysqli $conn, array $stu, int $year): string
{
    $matrix = $stu['matrix_number'];
    $form   = findOwnForm($conn, $matrix, $year);
    $pid    = (int)$form['participation_id'];

    $conn->begin_transaction();
    try {
        $q = $conn->prepare("SELECT cert_name FROM CERTIFICATE WHERE participation_id = ?");
        $q->bind_param("i", $pid);
        $q->execute();
        $files = array_column($q->get_result()->fetch_all(MYSQLI_ASSOC), 'cert_name');
        $q->close();

        foreach (['CERTIFICATE', 'ACHIEVEMENT'] as $table) {
            $del = $conn->prepare("DELETE FROM {$table} WHERE participation_id = ?");
            $del->bind_param("i", $pid);
            $del->execute();
            $del->close();
        }
        $del = $conn->prepare("DELETE FROM PARTICIPATION WHERE participation_id = ?");
        $del->bind_param("i", $pid);
        $del->execute();
        $del->close();

        recalculateResultForStudent($conn, $matrix, $year);
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }

    foreach ($files as $file) {
        removeCertificateFile($file);
    }
    return "Form removed (activity, involvement, achievement and certificate) and the score recalculated.";
}

function actionDeleteParticipation(mysqli $conn, array $stu, int $year): string
{
    $matrix = $stu['matrix_number'];
    $id = (int)($_POST['participation_id'] ?? 0);

    $conn->begin_transaction();
    try {
        $del = $conn->prepare("
            DELETE p FROM PARTICIPATION p
            JOIN COCURRICULUM co ON co.cocurriculum_id = p.cocurriculum_id
            WHERE p.participation_id = ? AND co.matrix_number = ? AND co.academic_year = ?
        ");
        $del->bind_param("isi", $id, $matrix, $year);
        $del->execute();
        $del->close();

        recalculateResultForStudent($conn, $matrix, $year);
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
    return "Participation record removed.";
}

function actionDeleteAchievement(mysqli $conn, array $stu, int $year): string
{
    $matrix = $stu['matrix_number'];
    $id = (int)($_POST['achievement_id'] ?? 0);

    $conn->begin_transaction();
    try {
        $del = $conn->prepare("
            DELETE a FROM ACHIEVEMENT a
            JOIN COCURRICULUM co ON co.cocurriculum_id = a.cocurriculum_id
            WHERE a.achievement_id = ? AND co.matrix_number = ? AND co.academic_year = ?
        ");
        $del->bind_param("isi", $id, $matrix, $year);
        $del->execute();
        $del->close();

        recalculateResultForStudent($conn, $matrix, $year);
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
    return "Achievement record removed.";
}

function actionDeleteCertificate(mysqli $conn, array $stu, int $year): string
{
    $matrix = $stu['matrix_number'];
    $id = (int)($_POST['cert_id'] ?? 0);

    $stmt = $conn->prepare("
        SELECT c.cert_id, c.cert_name
        FROM CERTIFICATE c
        LEFT JOIN COCURRICULUM co ON co.cocurriculum_id = c.cocu_id
        LEFT JOIN EXTRACURRICULUM ex ON ex.extra_score_id = c.extra_score_id
        WHERE c.cert_id = ? AND c.uploaded_by = ? AND (co.academic_year = ? OR ex.academic_year = ?)
        LIMIT 1
    ");
    $stmt->bind_param("isii", $id, $matrix, $year, $year);
    $stmt->execute();
    $cert = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$cert) {
        throw new RuntimeException('Certificate not found.');
    }

    $del = $conn->prepare("DELETE FROM CERTIFICATE WHERE cert_id = ?");
    $del->bind_param("i", $id);
    $del->execute();
    $del->close();

    removeCertificateFile($cert['cert_name']);
    return "Certificate removed.";
}

function actionSaveExtra(mysqli $conn, array $stu, int $year, string $staffId): string
{
    $matrix = $stu['matrix_number'];
    $type = $_POST['element_type'] ?? '';
    $validTypes = ['Anugerah Khas', 'NILAM', 'TIMSS & PISA', 'Tugas-Tugas Khas', 'School Role'];
    if (!in_array($type, $validTypes, true)) {
        throw new RuntimeException('Please select an extra-curricular element.');
    }

    $level = null;
    $rank = null;
    $description = '';
    $ek = ['ek_element_type' => $type];

    if ($type === 'Anugerah Khas') {
        $description = $_POST['ek_anugerah_code'] ?? '';
        $ek['ek_anugerah_code'] = $description;
    } elseif ($type === 'NILAM') {
        $level = $_POST['ek_nilam_peringkat'] ?? '';
        $books = max(0, (int)($_POST['ek_nilam_books'] ?? 0));
        if (!in_array($level, ['School', 'District', 'State', 'National'], true)) {
            throw new RuntimeException('Please select a NILAM level.');
        }
        $ek['ek_nilam_peringkat'] = $level;
        $ek['ek_nilam_books'] = $books;
        $rank = nilamStars($books) . ' star(s)';
        $description = 'Books read: ' . $books;
    } elseif ($type === 'TIMSS & PISA') {
        $description = $_POST['ek_timss_code'] ?? '';
        $ek['ek_timss_code'] = $description;
    } elseif ($type === 'Tugas-Tugas Khas') {
        $description = $_POST['ek_task_code'] ?? '';
        $ek['ek_task_code'] = $description;
    } else {
        $description = $_POST['role_code'] ?? '';
        $ek['role_code'] = $description;
    }

    $score = (float)min(10, getEkstraKurikulumScore($ek));
    if ($score <= 0) {
        throw new RuntimeException('The selected option has no score. Please check your selection.');
    }

    [$vStatus, $vBy, $vDate] = submissionFields($staffId);

    if ($type === 'NILAM') {
        $chk = $conn->prepare("SELECT extra_score_id FROM EXTRACURRICULUM WHERE matrix_number = ? AND academic_year = ? AND element_type = ? LIMIT 1");
        $chk->bind_param("sis", $matrix, $year, $type);
    } else {
        $chk = $conn->prepare("SELECT extra_score_id FROM EXTRACURRICULUM WHERE matrix_number = ? AND academic_year = ? AND element_type = ? AND description = ? LIMIT 1");
        $chk->bind_param("siss", $matrix, $year, $type, $description);
    }
    $chk->execute();
    $existing = $chk->get_result()->fetch_assoc();
    $chk->close();

    $hasFile  = hasUpload('certificate');
    if (!$hasFile) {
        throw new RuntimeException('A certificate or proof file must be uploaded for every record.');
    }
    $certName = storeCertificateFile($_FILES['certificate']);

    try {
        $conn->begin_transaction();

        if ($existing) {
            $extraId = (int)$existing['extra_score_id'];
            $upd = $conn->prepare("
                UPDATE EXTRACURRICULUM
                SET extra_level = ?, extra_rank = ?, description = ?, extra_score = ?,
                    verification_status = ?, verified_by = ?, verified_date = ?, verification_note = NULL
                WHERE extra_score_id = ?
            ");
            $upd->bind_param("sssdsssi", $level, $rank, $description, $score, $vStatus, $vBy, $vDate, $extraId);
            $upd->execute();
            $upd->close();
            $message = "Extra-curricular record updated ({$score} marks).";
        } else {
            $ins = $conn->prepare("
                INSERT INTO EXTRACURRICULUM
                    (matrix_number, academic_year, element_type, extra_level, extra_rank, description,
                     extra_score, verification_status, verified_by, verified_date)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $ins->bind_param("sissssdsss", $matrix, $year, $type, $level, $rank, $description, $score, $vStatus, $vBy, $vDate);
            $ins->execute();
            $extraId = (int)$conn->insert_id;
            $ins->close();
            $message = "Extra-curricular record added ({$score} marks).";
        }

        if ($certName !== null) {
            insertCertificate($conn, $matrix, null, $extraId, $certName, $staffId);
            $message .= " Certificate uploaded.";
        }

        recalculateResultForStudent($conn, $matrix, $year);
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        if ($certName !== null) {
            removeCertificateFile($certName);
        }
        throw $e;
    }
    return $message;
}

function actionDeleteExtra(mysqli $conn, array $stu, int $year): string
{
    $matrix = $stu['matrix_number'];
    $id = (int)($_POST['extra_score_id'] ?? 0);

    $chk = $conn->prepare("SELECT extra_score_id FROM EXTRACURRICULUM WHERE extra_score_id = ? AND matrix_number = ? AND academic_year = ? LIMIT 1");
    $chk->bind_param("isi", $id, $matrix, $year);
    $chk->execute();
    $exists = $chk->get_result()->fetch_assoc();
    $chk->close();
    if (!$exists) {
        throw new RuntimeException('Extra-curricular record not found.');
    }

    $stmt = $conn->prepare("SELECT cert_name FROM CERTIFICATE WHERE extra_score_id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $files = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'cert_name');
    $stmt->close();

    $conn->begin_transaction();
    try {
        $delCert = $conn->prepare("DELETE FROM CERTIFICATE WHERE extra_score_id = ?");
        $delCert->bind_param("i", $id);
        $delCert->execute();
        $delCert->close();

        $del = $conn->prepare("DELETE FROM EXTRACURRICULUM WHERE extra_score_id = ? AND matrix_number = ? AND academic_year = ?");
        $del->bind_param("isi", $id, $matrix, $year);
        $del->execute();
        $del->close();

        recalculateResultForStudent($conn, $matrix, $year);
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }

    foreach ($files as $f) {
        removeCertificateFile($f);
    }
    return "Extra-curricular record removed.";
}

// ---------- Flash messages ----------
$flashMessage = $_SESSION['flash_message'] ?? '';
$flashError   = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_message'], $_SESSION['flash_error']);

// ---------- POST ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $_SESSION['flash_error'] = "The file is too large. Please upload a file of 5 MB or less.";
        header("Location: teacher-submit-form.php");
        exit();
    }

    $action  = $_POST['action'] ?? '';
    $pMatrix = trim($_POST['matrix_number'] ?? '');
    $pCat    = $_POST['category'] ?? '';

    // Teachers only work on the CURRENT academic year
    $pYear = (int)date('Y');

    $anchor = '';
    if (in_array($pCat, ['Club', 'Uniform Body', 'Sport'], true)) {
        $anchor = 'card-' . str_replace(' ', '', $pCat);
    }
    if (in_array($action, ['save_extra', 'delete_extra'], true)) {
        $anchor = 'extra';
    }
    $redirect = "teacher-submit-form.php?matrix_number=" . urlencode($pMatrix)
              . ($anchor !== '' ? "#" . $anchor : '');

    $stu = getStudent($conn, $pMatrix, $schoolCode);

    if (!$stu) {
        $_SESSION['flash_error'] = "Student not found in your school.";
    } else {
        try {
            switch ($action) {
                case 'register_domain':      $msg = actionRegisterDomain($conn, $stu, $pYear, $staffId, $schoolCode); break;
                case 'save_record':          $msg = actionSaveRecord($conn, $stu, $pYear, $staffId); break;
                case 'update_record':        $msg = actionUpdateRecord($conn, $stu, $pYear, $staffId); break;
                case 'delete_form':          $msg = actionDeleteForm($conn, $stu, $pYear); break;
                case 'link_certificate':     $msg = actionLinkCertificate($conn, $stu, $pYear); break;
                case 'delete_participation': $msg = actionDeleteParticipation($conn, $stu, $pYear); break;
                case 'delete_achievement':   $msg = actionDeleteAchievement($conn, $stu, $pYear); break;
                case 'delete_certificate':   $msg = actionDeleteCertificate($conn, $stu, $pYear); break;
                case 'save_extra':           $msg = actionSaveExtra($conn, $stu, $pYear, $staffId); break;
                case 'delete_extra':         $msg = actionDeleteExtra($conn, $stu, $pYear); break;
                default: throw new RuntimeException('Unknown action.');
            }
            $_SESSION['flash_message'] = $msg;
        } catch (RuntimeException $e) {
            if ($conn->in_transaction) {
                $conn->rollback();
            }
            $_SESSION['flash_error'] = $e->getMessage();
        } catch (Throwable $e) {
            if ($conn->in_transaction) {
                $conn->rollback();
            }
            $_SESSION['flash_error'] = "Could not save. Please try again.";
        }
    }

    header("Location: " . $redirect);
    exit();
}

// ---------- GET: student search / selection ----------
$q           = trim($_GET['q'] ?? '');
$matrixParam = trim($_GET['matrix_number'] ?? '');
$student     = null;
$error       = '';

if ($matrixParam !== '') {
    $student = getStudent($conn, $matrixParam, $schoolCode);
    if (!$student) {
        $error = "Student not found in your school.";
    }
}

// Domain & activity filter (optional, so students who are not registered yet can still be found)
$filterYear = (int)date('Y');
$domain     = $_GET['domain'] ?? '';
if ($domain !== '' && !isset($domains[$domain])) {
    $domain = '';
}
$activity = trim($_GET['activity'] ?? '');

$activitiesList = ($domain !== '') ? fetchActivities($conn, $staffId, $schoolCode, $filterYear, $domain) : [];
if ($activity !== '' && !in_array($activity, array_column($activitiesList, 'activity_name'), true)) {
    $activity = '';
}

$searchResults = [];
if (!$student) {
    $like = '%' . addcslashes($q, '%_\\') . '%';

    $sql = "
        SELECT s.matrix_number, s.student_name, s.student_ic,
               (SELECT CONCAT(c.class_name, ' (', c.form_level, ')')
                FROM STUDENT_CLASS sc
                JOIN CLASS_ASSIGNED ca ON ca.assign_id = sc.assign_id
                JOIN CLASS c ON c.class_id = ca.class_id
                WHERE sc.matrix_number = s.matrix_number
                ORDER BY ca.academic_year DESC
                LIMIT 1) AS latest_class
        FROM STUDENT s
        WHERE s.school_code = ?
          AND (s.student_name LIKE ? OR s.matrix_number LIKE ?)
    ";
    $types  = "sss";
    $params = [$schoolCode, $like, $like];

    if ($domain !== '') {
        $sql .= " AND EXISTS (
                    SELECT 1 FROM COCURRICULUM co
                    WHERE co.matrix_number = s.matrix_number
                      AND co.academic_year = ? AND co.category = ?";
        $types   .= "is";
        $params[] = $filterYear;
        $params[] = $domain;
        if ($activity !== '') {
            $sql .= " AND co.activity_name = ?";
            $types   .= "s";
            $params[] = $activity;
        }
        $sql .= ")";
    }

    $sql .= " ORDER BY s.student_name ASC LIMIT 30";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $searchResults = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

// ---------- Data for the selected student ----------
$year         = (int)date('Y');
$cocus        = [];
$activities   = [];
$positionMap  = [];
$partByCat    = [];
$achByCat     = [];
$extras       = [];
$certsByCocu  = [];
$certsByExtra = [];

if ($student) {
    $matrix = $student['matrix_number'];
    $year   = (int)date('Y'); // current academic year only

    $stmt = $conn->prepare("
        SELECT cocurriculum_id, category, activity_name, position_title, verification_status,
               position_verification_status
        FROM COCURRICULUM
        WHERE matrix_number = ? AND academic_year = ?
    ");
    $stmt->bind_param("si", $matrix, $year);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $cocus[$r['category']] = $r;
    }
    $stmt->close();

    $stmt = $conn->prepare("
        SELECT a.category, a.activity_name, a.max_capacity,
               (SELECT COUNT(*) FROM COCURRICULUM co
                  JOIN STUDENT s2 ON s2.matrix_number = co.matrix_number
                 WHERE s2.school_code = a.school_code AND co.academic_year = a.academic_year
                   AND co.category = a.category AND co.activity_name = a.activity_name
                   AND co.verification_status <> 'Rejected') AS members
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

    $stmt = $conn->prepare("
        SELECT p.participation_id, co.category, p.activity_name, p.participation_date,
               p.participation_level, p.participation_type, p.participation_score, p.verification_status
        FROM PARTICIPATION p
        JOIN COCURRICULUM co ON co.cocurriculum_id = p.cocurriculum_id
        WHERE co.matrix_number = ? AND co.academic_year = ?
        ORDER BY p.participation_date DESC, p.participation_id DESC
    ");
    $stmt->bind_param("si", $matrix, $year);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $partByCat[$r['category']][] = $r;
    }
    $stmt->close();

    $stmt = $conn->prepare("
        SELECT a.achievement_id, a.participation_id, co.category, a.participation_level, a.participation_rank, a.participation_score, a.verification_status
        FROM ACHIEVEMENT a
        JOIN COCURRICULUM co ON co.cocurriculum_id = a.cocurriculum_id
        WHERE co.matrix_number = ? AND co.academic_year = ?
        ORDER BY a.achievement_id DESC
    ");
    $stmt->bind_param("si", $matrix, $year);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $achByCat[$r['category']][] = $r;
    }
    $stmt->close();

    $stmt = $conn->prepare("
        SELECT extra_score_id, element_type, extra_level, extra_rank, description, extra_score
        FROM EXTRACURRICULUM
        WHERE matrix_number = ? AND academic_year = ?
        ORDER BY extra_score_id DESC
    ");
    $stmt->bind_param("si", $matrix, $year);
    $stmt->execute();
    $extras = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $stmt = $conn->prepare("
        SELECT c.cert_id, c.cocu_id, c.participation_id, c.extra_score_id, c.cert_name
        FROM CERTIFICATE c
        LEFT JOIN COCURRICULUM co ON co.cocurriculum_id = c.cocu_id
        LEFT JOIN EXTRACURRICULUM ex ON ex.extra_score_id = c.extra_score_id
        WHERE c.uploaded_by = ? AND (co.academic_year = ? OR ex.academic_year = ?)
        ORDER BY c.cert_id DESC
    ");
    $stmt->bind_param("sii", $matrix, $year, $year);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        if ($r['cocu_id'] !== null) {
            $certsByCocu[(int)$r['cocu_id']][] = $r;
        } else {
            $certsByExtra[(int)$r['extra_score_id']][] = $r;
        }
    }
    $stmt->close();
}

// ---------- One row per submitted form: participation + its achievement + its certificate ----------
$formRows    = [];   // [category] => rows of the table
$legacyAch   = [];   // older achievements that are not linked to a form
$legacyCerts = [];   // older certificates that are not linked to a form
$bestPart    = [];   // highest approved involvement mark per domain (the one that counts)
$bestAch     = [];   // highest approved achievement mark per domain (the one that counts)

if ($student) {
    $achByPart  = [];
    $certByPart = [];

    foreach ($achByCat as $cat => $list) {
        foreach ($list as $a) {
            if ($a['participation_id'] !== null) {
                $achByPart[(int)$a['participation_id']] = $a;
            } else {
                $legacyAch[$cat][] = $a;
            }
        }
    }
    foreach ($certsByCocu as $cocuKey => $list) {
        foreach ($list as $c) {
            if ($c['participation_id'] !== null) {
                $certByPart[(int)$c['participation_id']][] = $c;
            } else {
                $legacyCerts[$cocuKey][] = $c;
            }
        }
    }

    foreach ($domains as $cat => $catLabel) {
        $bestPart[$cat] = 0.0;
        $bestAch[$cat]  = 0.0;
        foreach ($partByCat[$cat] ?? [] as $p) {
            $pid = (int)$p['participation_id'];
            $row = $p;
            $row['ach']   = $achByPart[$pid] ?? null;
            $row['certs'] = $certByPart[$pid] ?? [];
            $formRows[$cat][] = $row;

            if ($p['verification_status'] === 'Approved') {
                $bestPart[$cat] = max($bestPart[$cat], (float)$p['participation_score']);
            }
            if ($row['ach'] && $row['ach']['verification_status'] === 'Approved') {
                $bestAch[$cat] = max($bestAch[$cat], (float)$row['ach']['participation_score']);
            }
        }
        // Older achievements still count in the domain, so they are part of the "best" mark too
        foreach ($legacyAch[$cat] ?? [] as $a) {
            if (($a['verification_status'] ?? 'Approved') === 'Approved') {
                $bestAch[$cat] = max($bestAch[$cat], (float)$a['participation_score']);
            }
        }
    }
}

function statusBadge(string $status): string
{
    $cls = ['Approved' => 'st-approved', 'Rejected' => 'st-rejected'][$status] ?? 'st-pending';
    return '<span class="st-badge ' . $cls . '">' . h($status) . '</span>';
}

function renderCertificates(array $certs, string $matrix, int $year): void
{
    foreach ($certs as $c) {
        ?>
        <div class="rec-line">
            <span><i class="fa-solid fa-file-lines"></i>
                <a href="<?= h(certUrl($c['cert_name'])) ?>" target="_blank" rel="noopener"><?= h(basename($c['cert_name'])) ?></a>
            </span>
            <form method="POST" action="teacher-submit-form.php" onsubmit="return confirm('Remove this certificate?');">
                <input type="hidden" name="action" value="delete_certificate">
                <input type="hidden" name="matrix_number" value="<?= h($matrix) ?>">
                <input type="hidden" name="cert_id" value="<?= (int)$c['cert_id'] ?>">
                <button type="submit" class="sp-btn red small"><i class="fa-solid fa-trash"></i></button>
            </form>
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
    <title>KokoTrack - Submit Form for Student</title>
    <link rel="stylesheet" href="css/teacher-profile.css">
    <link rel="stylesheet" href="css/layout.css">
    <link rel="stylesheet" href="css/ui.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <style>
        /* Page-only styles (alerts, fonts, cards come from ui.css) */
        .spaced { margin-bottom: 18px; }

        /* Domain / activity filter */
        .filter-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 14px; margin-bottom: 14px; }
        .filter-grid label { display: block; margin-bottom: 6px; color: var(--muted); font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.3px; }
        .filter-grid select { width: 100%; }
        .status-dropdown { height: 38px; padding: 0 32px 0 14px; border: 1px solid #CBD5DE; border-radius: 6px; background: #FFFFFF;
                           color: #173B57; font-size: 13px; font-weight: 600; outline: none; cursor: pointer; }
        .status-dropdown:disabled { background: #F4F6F8; color: #94A3B8; cursor: not-allowed; }
        .filter-note { display: block; margin-top: 10px; color: var(--muted); font-size: 12px; }
        @media (max-width: 768px) { .filter-grid { grid-template-columns: 1fr; } }

        .sp-search { display: flex; gap: 10px; }
        .sp-search input { flex: 1; height: 38px; padding: 0 14px; border: 1px solid #CBD5DE; border-radius: 6px;
                           font-size: 13px; color: var(--ink); outline: none; }
        .sp-search input:focus { border-color: var(--blue); box-shadow: #173B57; }
        /* Buttons: one blue primary, a light variant and a small delete */
        .sp-btn { height: 38px; padding: 0 18px; border: none; border-radius: 6px; background: #173B57; color: #FFFFFF;
                  font-size: 12px; font-weight: 700; letter-spacing: 0.4px; cursor: pointer; text-decoration: none;
                  display: inline-flex; align-items: center; justify-content: center; gap: 6px; transition: background 0.2s ease; }
        .sp-btn:hover { background: #2A9D8F; }
        .sp-btn.light { background: #EAF2FF; color: #173B57; }
        .sp-btn.light:hover { background: #DCE9FF; }
        .sp-btn.red { background: #FEE2E2; color: #B91C1C; }
        .sp-btn.red:hover { background: #FCA5A5; }
        .sp-btn.small { height: 26px; padding: 0 8px; }

        .sp-note { margin-top: 10px; color: var(--muted); font-size: 12px; }
        .sp-table { width: 100%; border-collapse: collapse; }
        .sp-table th { padding: 10px 12px; border-bottom: 2px solid var(--line); background: var(--soft); color: var(--muted);
                       font-size: 11px; font-weight: 700; text-align: left; text-transform: uppercase; letter-spacing: 0.4px; }
        .sp-table td { padding: 10px 12px; border-bottom: 1px solid #E8EDF1; font-size: 13px; }
        .sp-table tbody tr:hover td { background: #FAFCFD; }
        .sp-empty { padding: 22px; color: var(--muted); font-size: 13px; text-align: center; }
        .table-scroll { overflow-x: auto; }

        .section-heading { margin: 26px 0 14px; color: var(--ink); font-size: 14px; font-weight: 700; }

        .profile-header-card .header-action { margin-left: auto; }

        .f-select, .f-input { width: 100%; height: 38px; padding: 0 12px; border: 1px solid #CBD5DE; border-radius: 6px;
                              background: #FFFFFF; color: var(--ink); font-size: 13px; }
        .f-select:focus, .f-input:focus { border-color: var(--blue); box-shadow: 0 0 0 3px rgba(40, 97, 201, 0.14); outline: none; }
        .f-file { width: 100%; padding: 8px 0; font-size: 12px; }
        .f-label { display: block; margin: 0 0 6px; color: var(--muted); font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.3px; }
        .form-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 12px; align-items: end; margin-bottom: 12px; }

        /* Domain cards */
        .domain-card { margin-bottom: 18px; overflow: hidden; background: #FFFFFF; border: 1px solid var(--line); border-radius: 8px; }
        .domain-head { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;
                       padding: 14px 20px; background: var(--soft); border-bottom: 1px solid var(--line); }
        .domain-head h3 { color: var(--ink); font-size: 14px; font-weight: 700; }
        .domain-head small { display: block; margin-top: 3px; color: var(--muted); font-size: 12px; }
        .domain-body { padding: 18px 20px; }
        .block-title { margin: 0 0 10px; color: var(--ink); font-size: 13px; font-weight: 700; }
        .block-sub { margin: 4px 0 8px; color: var(--blue); font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.3px; }
        .add-box { padding: 14px 16px; background: var(--soft); border: 1px solid var(--line); border-radius: 8px; }
        .summary-line { margin-top: 12px; color: var(--muted); font-size: 12px; }
        details.review { margin-top: 8px; font-size: 12px; }
        details.review summary { cursor: pointer; color: var(--blue); font-weight: 700; }
        .rec-line { display: flex; justify-content: space-between; align-items: center; gap: 10px; padding: 6px 0; border-bottom: 1px solid #F1F3F4; font-size: 12px; }
        .rec-line form { margin: 0; }
        .rec-line a { color: var(--blue); text-decoration: none; font-weight: 700; }
        .ek-group { display: none; }
        .ek-group.show { display: block; }

        /* Submitted forms table */
        .form-table td { vertical-align: top; }
        .form-table .score-cell div { white-space: nowrap; line-height: 1.7; }
        .form-table .cert-link { font-size: 12px; white-space: nowrap; }
        .form-table .cert-link a { color: var(--blue); text-decoration: none; font-weight: 700; }
        .form-table .legacy-row td { background: #FAFAF7; color: var(--muted); }
        .action-cell { display: flex; gap: 6px; align-items: center; flex-wrap: wrap; }
        .action-cell form { margin: 0; }
        .link-form { display: flex; gap: 6px; align-items: center; }
        .link-select { height: 26px; width: 190px; padding: 0 6px; font-size: 11px; }
        .st-badge { display: inline-block; padding: 3px 9px; border-radius: 5px; font-size: 11px; font-weight: 800; text-transform: uppercase; }
        .st-approved { background: #D1FAE5; color: #065F46; }
        .st-pending  { background: #FEF3C7; color: #92400E; }
        .st-rejected { background: #FEE2E2; color: #991B1B; }
        .counted-tag { display: inline-block; margin-left: 4px; padding: 1px 6px; border-radius: 4px; background: #E0F2FE; color: #0369A1; font-size: 10px; font-weight: 800; text-transform: uppercase; }
        .text-muted { color: var(--muted); }

        /* Edit form popup */
        .ef-overlay { position: fixed; inset: 0; background: rgba(5, 10, 88, 0.55); display: flex; align-items: center; justify-content: center;
                      padding: 20px; z-index: 9999; opacity: 0; visibility: hidden; transition: opacity 0.2s ease, visibility 0.2s ease; }
        .ef-overlay.open { opacity: 1; visibility: visible; }
        .ef-card { position: relative; width: 100%; max-width: 640px; max-height: 90vh; overflow-y: auto; padding: 26px; background: #FFFFFF; border-radius: 12px;
                   box-shadow: 0 12px 32px rgba(5, 10, 88, 0.2); }
        .ef-card h3 { margin: 0 0 4px; color: var(--ink); font-size: 16px; font-weight: 800; }
        .ef-card .ef-sub { margin: 0 0 16px; color: var(--muted); font-size: 12px; }
        .ef-x { position: absolute; top: 14px; right: 18px; border: none; background: transparent; color: #64748B; font-size: 24px; line-height: 1; cursor: pointer; }
        .ef-x:hover { color: var(--ink); }
        .ef-actions { display: flex; justify-content: flex-end; gap: 10px; margin-top: 18px; padding-top: 14px; border-top: 1px solid var(--line); }
        .ef-current { margin-bottom: 8px; font-size: 12px; }
        .ef-current a { color: var(--blue); font-weight: 700; text-decoration: none; }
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

        <div class="profile-content">

            <div class="page-heading">
                <div>
                    <h1>Submit PAJSK Form for Student</h1>
                    <p>Submit a student's activity domains, participation, achievements, certificates and extra-curricular records for Academic Year <?= (int)$year ?>.</p>
                </div>
            </div>

            <?php if ($flashMessage): ?><div class="alert alert-success"><?= h($flashMessage) ?></div><?php endif; ?>
            <?php if ($flashError): ?><div class="alert alert-error"><?= h($flashError) ?></div><?php endif; ?>
            <?php if ($error): ?><div class="alert alert-error"><?= h($error) ?></div><?php endif; ?>

            <?php if (!$student): ?>
                <!-- STUDENT SELECTOR (Only shown when no student is selected) -->
                <div class="profile-card spaced">
                    <div class="card-title"><span><i class="fa-solid fa-magnifying-glass"></i></span> FIND STUDENT</div>
                    <form method="GET" action="teacher-submit-form.php" id="filterForm">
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
                                <select name="activity" id="activity" class="status-dropdown" onchange="this.form.submit()" <?= $domain === '' ? 'disabled' : '' ?>>
                                    <option value="">-- All Activities in Domain --</option>
                                    <?php foreach ($activitiesList as $a): ?>
                                        <option value="<?= h($a['activity_name']) ?>" <?= $a['activity_name'] === $activity ? 'selected' : '' ?>>
                                            <?= $a['is_advisor'] ? '★ ' : '' ?><?= h($a['activity_name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="sp-search">
                            <input type="text" name="q" value="<?= h($q) ?>" placeholder="Search by student name or matrix number...">
                            <button type="submit" class="sp-btn"><i class="fa-solid fa-magnifying-glass"></i> SEARCH</button>
                        </div>
                    </form>
                    <small class="filter-note">
                        ★ = activities you advise. Leave the domain on "All Domains" to find students who are not registered yet.
                    </small>
                    <p class="sp-note">Only students from <?= h($teacher['school_name']) ?> are shown.</p>
                </div>

                <div class="profile-card">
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
                                                <a class="sp-btn" href="teacher-submit-form.php?matrix_number=<?= urlencode($row['matrix_number']) ?>">
                                                    <i class="fa-solid fa-file-pen"></i> SELECT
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

            <?php else: ?>
                <!-- SELECTED STUDENT (Search box is hidden here) -->
                <div class="profile-header-card">
                    <div class="avatar-circle"><?= h(strtoupper(substr($student['student_name'], 0, 1))) ?></div>
                    <div class="teacher-header-info">
                        <h2><?= h($student['student_name']) ?></h2>
                        <p>Matrix: <strong><?= h($student['matrix_number']) ?></strong> | MyKad: <?= dash($student['student_ic']) ?> | Academic Year: <strong><?= (int)$year ?></strong></p>
                    </div>
                    <div class="header-action">
                        <a class="sp-btn light" href="teacher-submit-form.php"><i class="fa-solid fa-arrow-left"></i> CHANGE STUDENT</a>
                    </div>
                </div>

                <div class="section-heading">CLUB, UNIFORM BODY & SPORT (<?= (int)$year ?>)</div>

                <?php foreach ($domains as $cat => $catLabel):
                    $rec    = $cocus[$cat] ?? null;
                    $cid    = $rec ? (int)$rec['cocurriculum_id'] : 0;
                    $catKey = str_replace(' ', '', $cat);
                ?>
                    <div class="domain-card" id="card-<?= h($catKey) ?>">
                        <div class="domain-head">
                            <div>
                                <h3><?= $catLabel ?></h3>
                                <small>
                                    <?php if ($rec): ?>
                                        <?= h($rec['activity_name']) ?> &middot; <?= h($rec['position_title']) ?>
                                    <?php else: ?>
                                        Not registered for <?= (int)$year ?>
                                    <?php endif; ?>
                                </small>
                            </div>
                        </div>

                        <div class="domain-body">
                        <?php if (!$rec): ?>
                            <!-- REGISTER THE DOMAIN -->
                            <?php $list = $activities[$cat] ?? []; ?>
                            <?php if (empty($list)): ?>
                                <div class="sp-empty">No activities are set up for this domain in <?= (int)$year ?>.</div>
                            <?php else: ?>
                                <form method="POST" action="teacher-submit-form.php" class="reg-form" data-cat="<?= h($cat) ?>">
                                    <input type="hidden" name="action" value="register_domain">
                                    <input type="hidden" name="matrix_number" value="<?= h($student['matrix_number']) ?>">
                                    <input type="hidden" name="category" value="<?= h($cat) ?>">

                                    <p class="block-title">Register this domain</p>
                                    <div class="form-row">
                                        <div>
                                            <label class="f-label">Activity / Aktiviti</label>
                                            <select name="activity_name" class="f-select act-select" required>
                                                <option value="">-- Select Activity --</option>
                                                <?php foreach ($list as $a):
                                                    $full = ((int)$a['members'] >= (int)$a['max_capacity']);
                                                ?>
                                                    <option value="<?= h($a['activity_name']) ?>" <?= $full ? 'disabled' : '' ?>>
                                                        <?= h($a['activity_name']) ?> (<?= (int)$a['members'] ?>/<?= (int)$a['max_capacity'] ?><?= $full ? ' full' : '' ?>)
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div>
                                            <label class="f-label">Position / Jawatan</label>
                                            <select name="position_title" class="f-select pos-select" required></select>
                                        </div>
                                        <div>
                                            <button type="submit" class="sp-btn"><i class="fa-solid fa-floppy-disk"></i> REGISTER</button>
                                        </div>
                                    </div>
                                </form>
                            <?php endif; ?>

                        <?php elseif ($blockWhy = pajskDomainBlockReason($rec, (string)$cat)): ?>
                            <!-- REJECTED / NO POSITION: nothing can be submitted until this is fixed in Student Profile -->
                            <div class="alert alert-error" style="margin:0;">
                                <?= h($blockWhy) ?> No form can be submitted for this domain until it is corrected in Student Profile.
                            </div>

                        <?php else: ?>
                            <!-- PARTICIPATION + ACHIEVEMENT + CERTIFICATE -->
                            <form method="POST" action="teacher-submit-form.php" enctype="multipart/form-data" class="add-box ach-form">
                                <input type="hidden" name="action" value="save_record">
                                <input type="hidden" name="matrix_number" value="<?= h($student['matrix_number']) ?>">
                                <input type="hidden" name="category" value="<?= h($cat) ?>">

                                <p class="block-title">Submit a form: activity, involvement and a certificate / proof file are required, achievement is optional</p>

                                <p class="block-sub">Activity & Involvement / Penglibatan</p>
                                <div class="form-row">
                                    <div>
                                        <label class="f-label">Activity / Event Name</label>
                                        <input type="text" name="event_name" class="f-input" maxlength="100" required>
                                    </div>
                                    <div>
                                        <label class="f-label">Event Date</label>
                                        <input type="date" name="event_date" class="f-input" max="<?= date('Y-m-d') ?>" required>
                                    </div>
                                    <div>
                                        <label class="f-label">Level / Peringkat</label>
                                        <select name="level" class="f-select" required>
                                            <option value="">-- Select --</option>
                                            <?php foreach (array_keys(PAJSK_INVOLVEMENT_MATRIX) as $lv): ?>
                                                <option value="<?= h($lv) ?>"><?= h($lv) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="f-label">Type / Jenis</label>
                                        <select name="type" class="f-select" required>
                                            <option value="">-- Select --</option>
                                            <option value="I">I</option>
                                            <option value="II">II</option>
                                            <option value="III">III</option>
                                        </select>
                                    </div>
                                </div>

                                <p class="block-sub">Achievement / Pencapaian</p>
                                <div class="form-row">
                                    <div>
                                        <label class="f-label">Level / Peringkat</label>
                                        <select name="ach_level" class="f-select ach-level">
                                            <option value="">-- None --</option>
                                            <?php foreach (array_keys(PAJSK_ACHIEVEMENT_MATRIX) as $lv): ?>
                                                <option value="<?= h($lv) ?>"><?= h($lv) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="f-label">Category / Kategori</label>
                                        <select name="format" class="f-select ach-format">
                                            <option value="individual">Individual</option>
                                            <option value="group">Group</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="f-label">Rank / Kedudukan</label>
                                        <select name="ach_rank" class="f-select ach-rank">
                                            <option value="">-- None --</option>
                                        </select>
                                    </div>
                                </div>

                                <p class="block-sub">Certificate / Proof (required, PDF, JPG or PNG, max 5 MB)</p>
                                <div class="form-row">
                                    <div><input type="file" name="certificate" class="f-file" accept=".pdf,.jpg,.jpeg,.png" required></div>
                                    <div><button type="submit" class="sp-btn"><i class="fa-solid fa-paper-plane"></i> SUBMIT</button></div>
                                </div>
                            </form>

                            <?php
                                $rowsHere  = $formRows[$cat] ?? [];
                                $legA      = $legacyAch[$cat] ?? [];
                                $legC      = $legacyCerts[$cid] ?? [];
                                $countedP  = false;
                                $countedA  = false;
                            ?>
                            <?php
                                $nForms  = count($rowsHere);
                                $nCertOn = 0;
                                foreach ($rowsHere as $rr) { $nCertOn += count($rr['certs']); }
                                $nCertAll = $nCertOn + count($legC);
                            ?>
                            <p class="summary-line">
                                Submitted so far: <?= $nForms ?> form(s), <?= $nCertAll ?> certificate(s)<?= (!empty($legA) || !empty($legC)) ? ', and ' . (count($legA) + count($legC)) . ' older record(s) not linked to a form' : '' ?>.
                            </p>

                            <?php if (!empty($rowsHere) || !empty($legA) || !empty($legC)): ?>
                                <details class="review">
                                <summary>Review / edit / remove submitted forms</summary>
                                <div class="table-scroll">
                                    <table class="sp-table form-table">
                                        <thead>
                                            <tr>
                                                <th>Activity</th>
                                                <th>Involvement</th>
                                                <th>Achievement</th>
                                                <th>Date</th>
                                                <th>Certificate</th>
                                                <th>Score</th>
                                                <th>Status</th>
                                                <th>Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($rowsHere as $r):
                                                $ach = $r['ach'];
                                                $isBestP = (!$countedP && $r['verification_status'] === 'Approved' && (float)$r['participation_score'] === $bestPart[$cat] && $bestPart[$cat] > 0);
                                                if ($isBestP) { $countedP = true; }
                                                $isBestA = ($ach && !$countedA && $ach['verification_status'] === 'Approved' && (float)$ach['participation_score'] === $bestAch[$cat] && $bestAch[$cat] > 0);
                                                if ($isBestA) { $countedA = true; }

                                                $achFormat = 'individual';
                                                if ($ach) {
                                                    $grpScore = (float)getAchievementScore($ach['participation_level'], $ach['participation_rank'], 'group');
                                                    $indScore = (float)getAchievementScore($ach['participation_level'], $ach['participation_rank'], 'individual');
                                                    $savedScore = (float)$ach['participation_score'];
                                                    if ($grpScore > 0 && abs($savedScore - $grpScore) < 0.01 && abs($grpScore - $indScore) >= 0.01) {
                                                        $achFormat = 'group';
                                                    }
                                                }

                                                $payload = [
                                                    'participation_id' => (int)$r['participation_id'],
                                                    'category'   => $cat,
                                                    'event'      => $r['activity_name'],
                                                    'date'       => $r['participation_date'],
                                                    'level'      => $r['participation_level'],
                                                    'type'       => $r['participation_type'],
                                                    'ach_level'  => $ach ? $ach['participation_level'] : '',
                                                    'ach_rank'   => $ach ? $ach['participation_rank'] : '',
                                                    'ach_format' => $achFormat,
                                                    'certs'      => array_map(function ($c) { return ['name' => $c['cert_name'], 'url' => certUrl($c['cert_name'])]; }, $r['certs']),
                                                ];
                                            ?>
                                                <tr>
                                                    <td><strong><?= h($r['activity_name']) ?></strong></td>
                                                    <td><?= h($r['participation_level']) ?> &middot; Type <?= h($r['participation_type']) ?></td>
                                                    <td><?= $ach ? h($ach['participation_level']) . ' &middot; ' . h($ach['participation_rank']) : '<span class="text-muted">-</span>' ?></td>
                                                    <td><?= $r['participation_date'] ? h(date('d M Y', strtotime($r['participation_date']))) : '-' ?></td>
                                                    <td>
                                                        <?php if (empty($r['certs'])): ?>
                                                            <span class="text-muted">-</span>
                                                        <?php else: foreach ($r['certs'] as $c): ?>
                                                            <div class="cert-link"><i class="fa-solid fa-paperclip"></i>
                                                                <a href="<?= h(certUrl($c['cert_name'])) ?>" target="_blank" rel="noopener">View</a>
                                                            </div>
                                                        <?php endforeach; endif; ?>
                                                    </td>
                                                    <td class="score-cell">
                                                        <div>Involvement: <strong><?= number_format((float)$r['participation_score'], 0) ?></strong>
                                                            <?php if ($isBestP): ?><span class="counted-tag">highest</span><?php endif; ?></div>
                                                        <?php if ($ach): ?>
                                                            <div>Achievement: <strong><?= number_format((float)$ach['participation_score'], 0) ?></strong>
                                                                <?php if ($isBestA): ?><span class="counted-tag">highest</span><?php endif; ?></div>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td><?= statusBadge($r['verification_status']) ?></td>
                                                    <td>
                                                        <div class="action-cell">
                                                            <button type="button" class="sp-btn light small" onclick="openEditModal(this)"
                                                                    data-record="<?= h(json_encode($payload, JSON_UNESCAPED_UNICODE)) ?>">
                                                                <i class="fa-solid fa-pen"></i> Edit
                                                            </button>
                                                            <form method="POST" action="teacher-submit-form.php"
                                                                  onsubmit="return confirm('Remove this whole form? The activity, involvement, achievement and certificate will all be deleted.');">
                                                                <input type="hidden" name="action" value="delete_form">
                                                                <input type="hidden" name="matrix_number" value="<?= h($student['matrix_number']) ?>">
                                                                <input type="hidden" name="category" value="<?= h($cat) ?>">
                                                                <input type="hidden" name="participation_id" value="<?= (int)$r['participation_id'] ?>">
                                                                <button type="submit" class="sp-btn red small"><i class="fa-solid fa-trash"></i> Remove</button>
                                                            </form>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>

                                            <?php foreach ($legA as $a): ?>
                                                <tr class="legacy-row">
                                                    <td><em>Older achievement (not linked to a form)</em></td>
                                                    <td><span class="text-muted">-</span></td>
                                                    <td><?= h($a['participation_level']) ?> &middot; <?= h($a['participation_rank']) ?></td>
                                                    <td>-</td>
                                                    <td>-</td>
                                                    <td class="score-cell"><div>Achievement: <strong><?= number_format((float)$a['participation_score'], 0) ?></strong></div></td>
                                                    <td><?= statusBadge($a['verification_status'] ?? 'Approved') ?></td>
                                                    <td>
                                                        <form method="POST" action="teacher-submit-form.php" onsubmit="return confirm('Remove this older achievement?');">
                                                            <input type="hidden" name="action" value="delete_achievement">
                                                            <input type="hidden" name="matrix_number" value="<?= h($student['matrix_number']) ?>">
                                                            <input type="hidden" name="category" value="<?= h($cat) ?>">
                                                            <input type="hidden" name="achievement_id" value="<?= (int)$a['achievement_id'] ?>">
                                                            <button type="submit" class="sp-btn red small"><i class="fa-solid fa-trash"></i> Remove</button>
                                                        </form>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>

                                            <?php foreach ($legC as $c): ?>
                                                <tr class="legacy-row">
                                                    <td><em>Older certificate (not linked to a form)</em></td>
                                                    <td>-</td><td>-</td><td>-</td>
                                                    <td><div class="cert-link"><i class="fa-solid fa-paperclip"></i>
                                                        <a href="<?= h(certUrl($c['cert_name'])) ?>" target="_blank" rel="noopener">View</a></div></td>
                                                    <td>-</td><td>-</td>
                                                    <td>
                                                        <div class="action-cell">
                                                            <?php if (!empty($rowsHere)): ?>
                                                                <form method="POST" action="teacher-submit-form.php" class="link-form">
                                                                    <input type="hidden" name="action" value="link_certificate">
                                                                    <input type="hidden" name="matrix_number" value="<?= h($student['matrix_number']) ?>">
                                                                    <input type="hidden" name="category" value="<?= h($cat) ?>">
                                                                    <input type="hidden" name="cert_id" value="<?= (int)$c['cert_id'] ?>">
                                                                    <select name="participation_id" class="f-select link-select" required>
                                                                        <option value="">Link to form...</option>
                                                                        <?php foreach ($rowsHere as $opt): ?>
                                                                            <option value="<?= (int)$opt['participation_id'] ?>">
                                                                                <?= h($opt['activity_name']) ?> (<?= h($opt['verification_status']) ?>)
                                                                            </option>
                                                                        <?php endforeach; ?>
                                                                    </select>
                                                                    <button type="submit" class="sp-btn light small"><i class="fa-solid fa-link"></i> Link</button>
                                                                </form>
                                                            <?php endif; ?>
                                                            <form method="POST" action="teacher-submit-form.php" onsubmit="return confirm('Remove this certificate?');">
                                                                <input type="hidden" name="action" value="delete_certificate">
                                                                <input type="hidden" name="matrix_number" value="<?= h($student['matrix_number']) ?>">
                                                                <input type="hidden" name="category" value="<?= h($cat) ?>">
                                                                <input type="hidden" name="cert_id" value="<?= (int)$c['cert_id'] ?>">
                                                                <button type="submit" class="sp-btn red small"><i class="fa-solid fa-trash"></i> Remove</button>
                                                            </form>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <p class="summary-line">
                                    Highest in this domain: involvement <strong><?= number_format($bestPart[$cat], 0) ?></strong> (max 20)
                                    and achievement <strong><?= number_format($bestAch[$cat], 0) ?></strong> (max 20).
                                    Only the highest approved mark of each is used in the score, so a lower form does not add to it.
                                </p>
                                </details>
                            <?php endif; ?>
                        <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                <p class="sp-note">
                    Saved as <?= h(TEACHER_SUBMISSION_STATUS) ?>. To change a registered activity or position, use Student Profile.
                </p>

                <!-- EXTRA-CURRICULAR -->
                <div class="section-heading" id="extra">EXTRA-CURRICULAR / EKSTRA KURIKULUM (<?= (int)$year ?>)</div>
                <div class="domain-card">
                    <div class="domain-body">
                        <form method="POST" action="teacher-submit-form.php" enctype="multipart/form-data" class="add-box">
                            <input type="hidden" name="action" value="save_extra">
                            <input type="hidden" name="matrix_number" value="<?= h($student['matrix_number']) ?>">

                            <p class="block-title">Add extra-curricular record</p>
                            <div class="form-row">
                                <div>
                                    <label class="f-label">Element</label>
                                    <select name="element_type" id="ek_type" class="f-select" required>
                                        <option value="">-- Select Element --</option>
                                        <option value="Anugerah Khas">Special Award / Anugerah Khas</option>
                                        <option value="NILAM">NILAM</option>
                                        <option value="TIMSS & PISA">TIMSS &amp; PISA</option>
                                        <option value="Tugas-Tugas Khas">Special Tasks / Tugas-Tugas Khas</option>
                                        <option value="School Role">School Role / Jawatan Sekolah</option>
                                    </select>
                                </div>

                                <div class="ek-group" data-type="Anugerah Khas">
                                    <label class="f-label">Award</label>
                                    <select name="ek_anugerah_code" class="f-select">
                                        <?php foreach (PAJSK_SPECIAL_AWARDS_MATRIX as $name => $pts): ?>
                                            <option value="<?= h($name) ?>"><?= h($name) ?> (+<?= (int)$pts ?>)</option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="ek-group" data-type="NILAM">
                                    <label class="f-label">NILAM Level</label>
                                    <select name="ek_nilam_peringkat" class="f-select">
                                        <option value="School">School</option>
                                        <option value="District">District</option>
                                        <option value="State">State</option>
                                        <option value="National">National</option>
                                    </select>
                                </div>
                                <div class="ek-group" data-type="NILAM">
                                    <label class="f-label">Books Read</label>
                                    <input type="number" name="ek_nilam_books" class="f-input" min="0" max="2000" value="0">
                                </div>

                                <div class="ek-group" data-type="TIMSS & PISA">
                                    <label class="f-label">Level</label>
                                    <select name="ek_timss_code" class="f-select">
                                        <?php foreach (PAJSK_TIMSS_PISA_MATRIX as $name => $pts): ?>
                                            <option value="<?= h($name) ?>"><?= h($name) ?> (+<?= (int)$pts ?>)</option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="ek-group" data-type="Tugas-Tugas Khas">
                                    <label class="f-label">Task</label>
                                    <select name="ek_task_code" class="f-select">
                                        <?php foreach (PAJSK_SPECIAL_TASKS_MATRIX as $name => $pts): ?>
                                            <option value="<?= h($name) ?>"><?= h($name) ?> (+<?= (int)$pts ?>)</option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="ek-group" data-type="School Role">
                                    <label class="f-label">Role</label>
                                    <select name="role_code" class="f-select">
                                        <?php foreach (PAJSK_EXTRACURRICULAR_SERVICE_MATRIX as $name => $pts): ?>
                                            <option value="<?= h($name) ?>"><?= h($name) ?> (+<?= (int)$pts ?>)</option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <p class="block-sub">Certificate / Proof (required, PDF, JPG or PNG, max 5 MB)</p>
                            <div class="form-row">
                                <div><input type="file" name="certificate" class="f-file" accept=".pdf,.jpg,.jpeg,.png" required></div>
                                <div><button type="submit" class="sp-btn"><i class="fa-solid fa-paper-plane"></i> SUBMIT</button></div>
                            </div>
                        </form>

                        <p class="summary-line">Submitted so far: <?= count($extras) ?> extra-curricular record(s).</p>

                        <?php if (!empty($extras)): ?>
                            <details class="review">
                                <summary>Review / remove submitted records</summary>
                                <?php foreach ($extras as $e): $eid = (int)$e['extra_score_id']; ?>
                                    <div class="rec-line">
                                        <span><strong><?= h($e['element_type']) ?>:</strong> <?= dash($e['description']) ?>
                                            - <?= number_format((float)$e['extra_score'], 0) ?> marks</span>
                                        <form method="POST" action="teacher-submit-form.php" onsubmit="return confirm('Remove this record and its certificates?');">
                                            <input type="hidden" name="action" value="delete_extra">
                                            <input type="hidden" name="matrix_number" value="<?= h($student['matrix_number']) ?>">
                                            <input type="hidden" name="extra_score_id" value="<?= $eid ?>">
                                            <button type="submit" class="sp-btn red small"><i class="fa-solid fa-trash"></i></button>
                                        </form>
                                    </div>
                                    <?php renderCertificates($certsByExtra[$eid] ?? [], $student['matrix_number'], $year); ?>
                                <?php endforeach; ?>
                            </details>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <footer class="footer">
                © <?= date('Y') ?> KokoTrack | PAJSK Management and Analysis System
            </footer>
        </div>
    </main>
</div>

<!-- EDIT SUBMITTED FORM -->
<div class="ef-overlay" id="editOverlay">
    <div class="ef-card">
        <button type="button" class="ef-x" onclick="closeEditModal()" aria-label="Close">&times;</button>
        <h3>Edit submitted form</h3>
        <p class="ef-sub">Change what is wrong and save. The activity, involvement, achievement and certificate are updated together and the score is recalculated.</p>

        <form method="POST" action="teacher-submit-form.php" enctype="multipart/form-data" id="editForm">
            <input type="hidden" name="action" value="update_record">
            <input type="hidden" name="matrix_number" value="<?= $student ? h($student['matrix_number']) : '' ?>">
            <input type="hidden" name="category" id="ef_category" value="">
            <input type="hidden" name="participation_id" id="ef_pid" value="">

            <p class="block-sub">Activity & Involvement</p>
            <div class="form-row">
                <div>
                    <label class="f-label" for="ef_event">Activity / Event Name</label>
                    <input type="text" name="event_name" id="ef_event" class="f-input" maxlength="100" required>
                </div>
                <div>
                    <label class="f-label" for="ef_date">Event Date</label>
                    <input type="date" name="event_date" id="ef_date" class="f-input" max="<?= date('Y-m-d') ?>" required>
                </div>
                <div>
                    <label class="f-label" for="ef_level">Level / Peringkat</label>
                    <select name="level" id="ef_level" class="f-select" required>
                        <option value="">-- Select --</option>
                        <?php foreach (array_keys(PAJSK_INVOLVEMENT_MATRIX) as $lv): ?>
                            <option value="<?= h($lv) ?>"><?= h($lv) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="f-label" for="ef_type">Type / Jenis</label>
                    <select name="type" id="ef_type" class="f-select" required>
                        <option value="">-- Select --</option>
                        <option value="I">I</option>
                        <option value="II">II</option>
                        <option value="III">III</option>
                    </select>
                </div>
            </div>

            <p class="block-sub">Achievement / Pencapaian (optional)</p>
            <div class="form-row">
                <div>
                    <label class="f-label" for="ef_ach_level">Level / Peringkat</label>
                    <select name="ach_level" id="ef_ach_level" class="f-select">
                        <option value="">-- None --</option>
                        <?php foreach (array_keys(PAJSK_ACHIEVEMENT_MATRIX) as $lv): ?>
                            <option value="<?= h($lv) ?>"><?= h($lv) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="f-label" for="ef_format">Category / Kategori</label>
                    <select name="format" id="ef_format" class="f-select">
                        <option value="individual">Individual</option>
                        <option value="group">Group</option>
                    </select>
                </div>
                <div>
                    <label class="f-label" for="ef_ach_rank">Rank / Kedudukan</label>
                    <select name="ach_rank" id="ef_ach_rank" class="f-select">
                        <option value="">-- None --</option>
                    </select>
                </div>
            </div>

            <p class="block-sub">Certificate / Proof</p>
            <div id="ef_cert_current" class="ef-current"></div>
            <div class="form-row">
                <div><input type="file" name="certificate" class="f-file" accept=".pdf,.jpg,.jpeg,.png"></div>
                <div>
                    <label class="checkbox-line" id="ef_remove_wrap" style="display:none; font-size:12px;">
                        <input type="checkbox" name="remove_certificate" value="1"> Remove the current certificate
                    </label>
                </div>
            </div>
            <p class="sp-note" style="margin-top:0;">Choosing a new file replaces the current certificate. Leave it empty to keep it. Every form must keep a certificate, so a certificate can only be removed together with a new file.</p>

            <div class="ef-actions">
                <button type="button" class="sp-btn light" onclick="closeEditModal()">CANCEL</button>
                <button type="submit" class="sp-btn"><i class="fa-solid fa-floppy-disk"></i> SAVE CHANGES</button>
            </div>
        </form>
    </div>
</div>

<script>
    // Position list follows the chosen activity
    const POSITIONS = <?= json_encode($positionMap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;

    document.querySelectorAll(".reg-form").forEach(function (form) {
        const cat = form.dataset.cat;
        const act = form.querySelector(".act-select");
        const pos = form.querySelector(".pos-select");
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
                pos.appendChild(opt);
            });
        }

        act.addEventListener("change", fillPositions);
        fillPositions();
    });

    // Achievement ranks follow the achievement level and category.
    const ACH = <?= json_encode(PAJSK_ACHIEVEMENT_MATRIX, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

    // Determine the placing from labels such as "1st Place" or "First Place".
    // If there is no number/ordinal word, use its order in the score matrix.
    function getRankPosition(name, index) {
        const label = String(name);
        const numericMatch = label.match(/\b([1-5])(?:st|nd|rd|th)?\b/i);
        if (numericMatch) return Number(numericMatch[1]);

        const words = {
            first: 1,
            second: 2,
            third: 3,
            fourth: 4,
            fifth: 5
        };
        const wordMatch = label.match(/\b(first|second|third|fourth|fifth)\b/i);
        if (wordMatch) return words[wordMatch[1].toLowerCase()];

        return index + 1;
    }

    function fillRankSelect(rank, levelValue, categoryValue, selectedRank) {
        rank.innerHTML = "";

        const none = document.createElement("option");
        none.value = "";
        none.textContent = "-- None --";
        rank.appendChild(none);

        const maxRank = categoryValue === "group" ? 3 : 5;
        Object.keys(ACH[levelValue] || {}).forEach(function (name, index) {
            if (getRankPosition(name, index) > maxRank) return;

            const opt = document.createElement("option");
            opt.value = name;
            opt.textContent = name;
            if (name === selectedRank) opt.selected = true;
            rank.appendChild(opt);
        });
    }

    document.querySelectorAll(".ach-form").forEach(function (form) {
        const level = form.querySelector(".ach-level");
        const category = form.querySelector(".ach-format");
        const rank = form.querySelector(".ach-rank");
        if (!level || !category || !rank) return;

        function refresh() {
            // keep the chosen rank when it is still allowed for the new category
            fillRankSelect(rank, level.value, category.value, rank.value);
        }
        level.addEventListener("change", refresh);
        category.addEventListener("change", refresh);
        refresh();
    });

    // Extra-curricular fields follow the element type
    const ekType = document.getElementById("ek_type");
    if (ekType) {
        function showEkGroup() {
            document.querySelectorAll(".ek-group").forEach(function (g) {
                const on = g.dataset.type === ekType.value;
                g.classList.toggle("show", on);
                g.querySelectorAll("select, input").forEach(function (el) { el.disabled = !on; });
            });
        }
        ekType.addEventListener("change", showEkGroup);
        showEkGroup();
    }

    // ---- Edit submitted form popup (the values come from the saved record) ----
    function fillAchRanks(levelValue, categoryValue, selectedRank) {
        fillRankSelect(document.getElementById("ef_ach_rank"), levelValue, categoryValue, selectedRank);
    }

    function openEditModal(btn) {
        const d = JSON.parse(btn.dataset.record);
        const fmt = d.ach_format === "group" ? "group" : "individual";
        document.getElementById("ef_category").value = d.category;
        document.getElementById("ef_pid").value = d.participation_id;
        document.getElementById("ef_event").value = d.event || "";
        document.getElementById("ef_date").value = d.date || "";
        document.getElementById("ef_level").value = d.level || "";
        document.getElementById("ef_type").value = d.type || "";
        document.getElementById("ef_ach_level").value = d.ach_level || "";
        document.getElementById("ef_format").value = fmt;
        fillAchRanks(d.ach_level || "", fmt, d.ach_rank || "");

        const box = document.getElementById("ef_cert_current");
        box.innerHTML = "";
        (d.certs || []).forEach(function (c) {
            const line = document.createElement("div");
            const a = document.createElement("a");
            a.href = c.url; a.target = "_blank"; a.rel = "noopener"; a.textContent = c.name;
            line.appendChild(document.createTextNode("Current certificate: "));
            line.appendChild(a);
            box.appendChild(line);
        });
        if (!(d.certs || []).length) box.textContent = "No certificate attached.";
        document.getElementById("ef_remove_wrap").style.display = (d.certs || []).length ? "block" : "none";
        document.querySelector("#editForm input[name=remove_certificate]").checked = false;
        document.querySelector("#editForm input[type=file]").value = "";

        document.getElementById("editOverlay").classList.add("open");
    }

    function closeEditModal() {
        document.getElementById("editOverlay").classList.remove("open");
    }

    function refreshEditRanks() {
        const rank = document.getElementById("ef_ach_rank");
        fillAchRanks(document.getElementById("ef_ach_level").value, document.getElementById("ef_format").value, rank.value);
    }
    document.getElementById("ef_ach_level").addEventListener("change", refreshEditRanks);
    document.getElementById("ef_format").addEventListener("change", refreshEditRanks);
    document.getElementById("editOverlay").addEventListener("click", function (e) {
        if (e.target === this) closeEditModal();
    });
    document.addEventListener("keydown", function (e) {
        if (e.key === "Escape") closeEditModal();
    });
</script>
</body>
</html>