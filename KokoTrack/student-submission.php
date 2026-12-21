<?php
session_start();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
require_once 'db_conn.php';
require_once __DIR__ . '/includes/pajsk_rules.php';
require_once __DIR__ . '/includes/pajsk_calculator.php';

$currentPage = basename($_SERVER['PHP_SELF']);
$pageTitle = 'FORMS SUBMISSION';

// ============================================================
// ENSURE USER IS LOGGED IN AS STUDENT
// ============================================================
if (!isset($_SESSION['username']) || $_SESSION['role'] !== 'student') {
    header("Location: login.php");
    exit();
}

$username = $_SESSION['username'];
$userRole = $_SESSION['role'];

// ============================================================
// FETCH STUDENT & SCHOOL INFORMATION
// ============================================================
$student_query = "
    SELECT
        s.matrix_number,
        s.student_name,
        s.school_code,
        sch.school_name
    FROM STUDENT s
    LEFT JOIN SCHOOL sch
        ON s.school_code = sch.school_code
    WHERE s.username = ?
";

$stmt = mysqli_prepare($conn, $student_query);
if (!$stmt) {
    die("Failed to prepare student query: " . mysqli_error($conn));
}

mysqli_stmt_bind_param($stmt, "s", $username);
mysqli_stmt_execute($stmt);
$student_result = mysqli_stmt_get_result($stmt);
$student = mysqli_fetch_assoc($student_result);

if (!$student) {
    die("Student record not found.");
}
$studentName = $student['student_name'];
$matrix_number = $student['matrix_number'];
$institution = $student['school_name'] ?? $student['school_code'];

// 2. Fetch all available academic years across Result, Co-Curriculum, and Extra-Curriculum
$years_query = "
    SELECT academic_year, MAX(form_level) AS form_level
    FROM (
        SELECT academic_year, form_level FROM RESULT WHERE matrix_number = ?
        UNION
        SELECT academic_year, NULL AS form_level FROM COCURRICULUM WHERE matrix_number = ?
        UNION
        SELECT academic_year, NULL AS form_level FROM EXTRACURRICULUM WHERE matrix_number = ?
    ) y
    GROUP BY academic_year
    ORDER BY academic_year DESC
";
$y_stmt = mysqli_prepare($conn, $years_query);
if (!$y_stmt) {
    die("Failed to prepare years query: " . mysqli_error($conn));
}

mysqli_stmt_bind_param($y_stmt, "sss", $matrix_number, $matrix_number, $matrix_number);
mysqli_stmt_execute($y_stmt);
$years_res = mysqli_stmt_get_result($y_stmt);

$available_years = [];
$currentCalYear = (int)date('Y');
$hasCurrentCalYear = false;
while ($y_row = mysqli_fetch_assoc($years_res)) {
    if ((int)$y_row['academic_year'] === $currentCalYear) {
        $hasCurrentCalYear = true;
    }
    $available_years[] = $y_row;
}
if (!$hasCurrentCalYear) {
    array_unshift($available_years, ['academic_year' => $currentCalYear, 'form_level' => null]);
}

// Determine selected academic year
$selected_year = isset($_GET['year']) ? intval($_GET['year']) : (int)($available_years[0]['academic_year'] ?? $currentCalYear);
$academicYear = $selected_year;

// 3. Fetch Class Info for selected year
$class_query = "SELECT c.class_name, c.form_level 
                FROM STUDENT_CLASS sc
                JOIN CLASS_ASSIGNED ca ON sc.assign_id = ca.assign_id
                JOIN CLASS c ON ca.class_id = c.class_id
                WHERE sc.matrix_number = ? AND ca.academic_year = ?
                LIMIT 1";
$c_stmt = mysqli_prepare($conn, $class_query);
mysqli_stmt_bind_param($c_stmt, "si", $matrix_number, $selected_year);
mysqli_stmt_execute($c_stmt);
$class_res = mysqli_stmt_get_result($c_stmt);
$class_info = mysqli_fetch_assoc($class_res);

$current_class = $class_info['class_name'] ?? 'N/A';
$current_form = pajskFormatFormLevel($class_info['form_level'] ?? ($available_years[0]['form_level'] ?? ''));

$className = $current_class;
$message = '';
$message_type = '';

// Check URL query parameters for PRG messages
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'deleted') {
        $message = "Submission record deleted successfully.";
        $message_type = "success";
    } elseif ($_GET['msg'] === 'resubmitted') {
        $message = "Submission has been successfully resubmitted for verification.";
        $message_type = "success";
    }
}

/**
 * Validate and store an uploaded certificate in uploads/certificates/.
 * Returns relative path 'uploads/certificates/<filename>' on success.
 */
function storeStudentSubmissionCert(array $file, string $matrixNumber): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new Exception("Certificate upload failed. Please try again.");
    }
    if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
        throw new Exception("Certificate file exceeds the 5MB maximum size.");
    }

    $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
    $allowedExtensions = ['pdf', 'png', 'jpg', 'jpeg'];
    if (!in_array($ext, $allowedExtensions, true)) {
        throw new Exception("Invalid file type. Allowed: PDF, PNG, JPG, JPEG.");
    }

    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? finfo_file($finfo, $file['tmp_name']) : '';
        if ($finfo) {
            finfo_close($finfo);
        }
        $allowedMimes = ['application/pdf', 'image/png', 'image/jpeg'];
        if ($mime !== '' && !in_array($mime, $allowedMimes, true)) {
            throw new Exception("Invalid certificate file format.");
        }
    }

    $uploadDir = 'uploads/certificates/';
    $absDir = __DIR__ . '/' . $uploadDir;
    if (!is_dir($absDir) && !mkdir($absDir, 0755, true)) {
        throw new Exception("Failed to prepare certificate upload directory.");
    }

    $safeFileName = preg_replace('/[^a-zA-Z0-9_\.-]/', '_', basename($file['name']));
    $newFileName = time() . '_' . $matrixNumber . '_' . $safeFileName;
    $relPath = $uploadDir . $newFileName;

    if (!move_uploaded_file($file['tmp_name'], __DIR__ . '/' . $relPath)) {
        throw new Exception("Error moving uploaded certificate file.");
    }

    return $relPath;
}

/**
 * Execute a prepared statement and fail loudly (so the transaction rolls back).
 */
function execOrFail(mysqli_stmt $stmt): void
{
    if (!$stmt->execute()) {
        throw new Exception("Database error: " . $stmt->error);
    }
}

/**
 * Same rule the submissions list uses to show a co-curriculum card as Pending,
 * plus a safety net: a participation row already marked Approved is never pending.
 */
function isParticipationPending(array $row): bool
{
    if (strtolower(trim($row['p_status'] ?? '')) === 'approved') {
        return false;
    }
    if (empty($row['verified_date'])) {
        return true;
    }
    if (
        !empty($row['participation_date'])
        && $row['participation_date'] > date('Y-m-d', strtotime($row['verified_date']))
    ) {
        return true;
    }
    return !in_array(strtolower(trim($row['co_status'] ?? '')), ['approved', 'rejected'], true);
}

/**
 * Find a certificate file on disk. Handles both stored formats:
 *  - 'uploads/certificates/<name>' (student upload)
 *  - '<name>' only                 (teacher upload)
 * Returns the real path only if it is a file inside this project folder.
 */
function resolveCertificatePath($certName): ?string
{
    $certName = trim((string)$certName);
    if ($certName === '') {
        return null;
    }

    $root = realpath(__DIR__);
    if ($root === false) {
        return null;
    }

    $clean = str_replace('\\', '/', $certName);
    if (strpos($clean, '/') !== false) {
        $candidates = [__DIR__ . '/' . ltrim($clean, '/')];
    } else {
        $candidates = [
            __DIR__ . '/uploads/certificates/' . $clean,
            __DIR__ . '/config/uploads/certificates/' . $clean
        ];
    }

    foreach ($candidates as $path) {
        $real = realpath($path);
        if (
            $real !== false
            && is_file($real)
            && strpos($real, $root . DIRECTORY_SEPARATOR) === 0
        ) {
            return $real;
        }
    }
    return null;
}

// ============================================================
// DELETE SUBMISSION (PRG IMPLEMENTATION)
// ============================================================
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['action']) &&
    $_POST['action'] === 'delete_submission'
) {
    $sourceType = $_POST['source_type'] ?? '';
    $itemId = intval($_POST['item_id'] ?? 0);
    $participationId = intval($_POST['participation_id'] ?? 0);

    if (
        $itemId > 0 &&
        in_array($sourceType, ['COCURRICULUM', 'EXTRACURRICULUM'], true)
    ) {
        $conn->begin_transaction();
        $certNamesToRemove = [];

        try {
            if ($sourceType === 'EXTRACURRICULUM') {
                $stmtCheck = $conn->prepare("
                    SELECT verification_status
                    FROM EXTRACURRICULUM
                    WHERE extra_score_id = ?
                      AND matrix_number = ?
                    LIMIT 1
                ");
                $stmtCheck->bind_param("is", $itemId, $matrix_number);
                execOrFail($stmtCheck);
                $extraRecord = $stmtCheck->get_result()->fetch_assoc();

                if (!$extraRecord) {
                    throw new Exception("Submission record not found.");
                }
                if (in_array(strtolower(trim($extraRecord['verification_status'] ?? '')), ['approved', 'rejected'], true)) {
                    throw new Exception("Only pending submissions can be deleted.");
                }

                $stmtFile = $conn->prepare("
                    SELECT cert_name
                    FROM CERTIFICATE
                    WHERE extra_score_id = ?
                      AND uploaded_by = ?
                ");
                $stmtFile->bind_param("is", $itemId, $matrix_number);
                execOrFail($stmtFile);
                $res = $stmtFile->get_result();
                while ($row = $res->fetch_assoc()) {
                    $certNamesToRemove[] = $row['cert_name'];
                }

                $stmtCert = $conn->prepare("
                    DELETE FROM CERTIFICATE
                    WHERE extra_score_id = ?
                      AND uploaded_by = ?
                ");
                $stmtCert->bind_param("is", $itemId, $matrix_number);
                execOrFail($stmtCert);

                $stmtExtra = $conn->prepare("
                    DELETE FROM EXTRACURRICULUM
                    WHERE extra_score_id = ?
                      AND matrix_number = ?
                      AND (verification_status = 'Pending' OR verification_status IS NULL)
                ");
                $stmtExtra->bind_param("is", $itemId, $matrix_number);
                execOrFail($stmtExtra);

                if ($stmtExtra->affected_rows !== 1) {
                    throw new Exception("Submission could not be deleted because it is no longer pending.");
                }
            } elseif ($sourceType === 'COCURRICULUM') {
                if ($participationId <= 0) {
                    throw new Exception("Submission could not be identified. Please refresh the page and try again.");
                }

                $stmtCheck = $conn->prepare("
                    SELECT co.verified_date,
                           co.verification_status AS co_status,
                           p.participation_date,
                           p.verification_status AS p_status
                    FROM PARTICIPATION p
                    INNER JOIN COCURRICULUM co
                        ON co.cocurriculum_id = p.cocurriculum_id
                    WHERE p.participation_id = ?
                      AND co.cocurriculum_id = ?
                      AND co.matrix_number = ?
                    LIMIT 1
                ");
                $stmtCheck->bind_param("iis", $participationId, $itemId, $matrix_number);
                execOrFail($stmtCheck);
                $submission = $stmtCheck->get_result()->fetch_assoc();

                if (!$submission) {
                    throw new Exception("Submission record not found.");
                }
                if (!isParticipationPending($submission)) {
                    throw new Exception("Only pending submissions can be deleted.");
                }

                $stmtFile = $conn->prepare("
                    SELECT cert_name
                    FROM CERTIFICATE
                    WHERE cocu_id = ?
                      AND (participation_id = ? OR participation_id IS NULL)
                      AND uploaded_by = ?
                      AND (verification_status = 'Pending' OR verification_status IS NULL)
                ");
                $stmtFile->bind_param("iis", $itemId, $participationId, $matrix_number);
                execOrFail($stmtFile);
                $res = $stmtFile->get_result();
                while ($row = $res->fetch_assoc()) {
                    $certNamesToRemove[] = $row['cert_name'];
                }

                $stmtCert = $conn->prepare("
                    DELETE FROM CERTIFICATE
                    WHERE cocu_id = ?
                      AND (participation_id = ? OR participation_id IS NULL)
                      AND uploaded_by = ?
                      AND (verification_status = 'Pending' OR verification_status IS NULL)
                ");
                $stmtCert->bind_param("iis", $itemId, $participationId, $matrix_number);
                execOrFail($stmtCert);

                $stmtAch = $conn->prepare("
                    DELETE FROM ACHIEVEMENT
                    WHERE cocurriculum_id = ?
                      AND (participation_id = ? OR participation_id IS NULL)
                      AND (verification_status = 'Pending' OR verification_status IS NULL)
                ");
                $stmtAch->bind_param("ii", $itemId, $participationId);
                execOrFail($stmtAch);

                $stmtPart = $conn->prepare("
                    DELETE FROM PARTICIPATION
                    WHERE participation_id = ?
                      AND cocurriculum_id = ?
                ");
                $stmtPart->bind_param("ii", $participationId, $itemId);
                execOrFail($stmtPart);

                if ($stmtPart->affected_rows !== 1) {
                    throw new Exception("Submission could not be deleted.");
                }
            }

            $conn->commit();

            foreach ($certNamesToRemove as $certName) {
                $filePath = resolveCertificatePath($certName);
                if ($filePath !== null) {
                    @unlink($filePath);
                }
            }

            header("Location: " . $_SERVER['PHP_SELF'] . "?year=" . $selected_year . "&msg=deleted");
            exit();

        } catch (Throwable $e) {
            $conn->rollback();
            $message = "Failed to delete submission: " . $e->getMessage();
            $message_type = "danger";
        }
    } else {
        $message = "Failed to delete submission: invalid request.";
        $message_type = "danger";
    }
}

// ============================================================
// RESUBMIT REJECTED SUBMISSION (CATEGORY-ALIGNED)
// ============================================================
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['action']) &&
    $_POST['action'] === 'resubmit_submission'
) {
    $sourceType = $_POST['source_type'] ?? '';
    $itemId = intval($_POST['item_id'] ?? 0);
    $participationId = intval($_POST['participation_id'] ?? 0);
    $activityName = trim($_POST['activity_name'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $activityLevel = trim($_POST['activity_level'] ?? '');
    $achievementRank = trim($_POST['achievement_rank'] ?? 'N/A');
    $eventFormat = strtolower(trim($_POST['event_format'] ?? 'individual'));

    if (!in_array($eventFormat, ['individual', 'group'], true)) {
        $eventFormat = 'individual';
    }

    $participation_type = trim($_POST['participation_type'] ?? 'I');
    if (!in_array($participation_type, ['I', 'II', 'III'], true)) {
        $participation_type = 'I';
    }

    $extraCategory = trim($_POST['extra_category'] ?? '');
    $extraValue = trim($_POST['extra_value'] ?? '');
    $extraLevel = trim($_POST['extra_level'] ?? '');
    $extraStar = trim($_POST['extra_star'] ?? '');
    $extraBooks = trim($_POST['extra_books'] ?? '');

    if (
        $itemId > 0 &&
        in_array($sourceType, ['COCURRICULUM', 'EXTRACURRICULUM'], true)
    ) {
        $conn->begin_transaction();
        $oldCertFilesToRemove = [];
        $recordAcademicYear = $selected_year;

        try {
            $hasNewCert = (
                isset($_FILES['certFile']) &&
                ($_FILES['certFile']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
            );
            $newCertRelPath = null;
            if ($hasNewCert) {
                $newCertRelPath = storeStudentSubmissionCert($_FILES['certFile'], $matrix_number);
            }

            if ($sourceType === 'EXTRACURRICULUM') {
                $stmtYear = $conn->prepare("
                    SELECT academic_year
                    FROM EXTRACURRICULUM
                    WHERE extra_score_id = ? AND matrix_number = ? AND verification_status = 'Rejected'
                    LIMIT 1
                ");
                $stmtYear->bind_param("is", $itemId, $matrix_number);
                $stmtYear->execute();
                $exMeta = $stmtYear->get_result()->fetch_assoc();
                $stmtYear->close();

                if (!$exMeta) {
                    throw new Exception("Only rejected submissions can be resubmitted.");
                }
                $recordAcademicYear = (int)$exMeta['academic_year'];

                $allowedExtraCategories = [
                    'Perkhidmatan',
                    'Anugerah Khas',
                    'NILAM',
                    'TIMSS & PISA',
                    'Tugas-Tugas Khas'
                ];

                if (!in_array($extraCategory, $allowedExtraCategories, true)) {
                    throw new Exception("Please select a valid Extra-Curricular category.");
                }

                $storedDescription = '';
                $storedLevel = '';
                $storedRank = '';

                if ($extraCategory === 'Perkhidmatan') {
                    $serviceMap = [
                        'H' => 'Head Prefect / Ketua Murid',
                        'DA' => 'Deputy / Assistant Head Prefect / Timbalan / Penolong Ketua Murid',
                        'MM' => 'Main Management / Pengurusan Utama',
                        'PKA' => 'Assistant Dorm Head / Library Prefect / Assistant PRS Head / BADAR',
                        'AJKU' => 'Main Service Committee / Secretary / Treasurer / Bureau Head / Class Monitor',
                        'AJKK' => 'Sub-Committee / Room Leader / Assistant Class Monitor / Assistant Room Leader'
                    ];

                    if (!isset($serviceMap[$extraValue])) {
                        throw new Exception("Please select a valid Perkhidmatan position.");
                    }

                    $storedLevel = 'School';
                    $storedRank = $serviceMap[$extraValue];
                    $storedDescription = $serviceMap[$extraValue];

                } elseif ($extraCategory === 'Anugerah Khas') {
                    $awardMap = [
                        'ARP_EMAS' => ['level' => 'National / Kebangsaan', 'rank' => 'National Youth Award (ARP) - Gold'],
                        'ARP_PERAK' => ['level' => 'National / Kebangsaan', 'rank' => 'National Youth Award (ARP) - Silver'],
                        'ARP_GANGSA' => ['level' => 'National / Kebangsaan', 'rank' => 'National Youth Award (ARP) - Bronze'],
                        'MFLS_T3' => ['level' => 'National / Kebangsaan', 'rank' => 'Malaysia Future Leaders School (MFLS) - Tier 3'],
                        'MFLS_T2' => ['level' => 'National / Kebangsaan', 'rank' => 'Malaysia Future Leaders School (MFLS) - Tier 2'],
                        'RAJA_PENGAKAP' => ['level' => 'National / Kebangsaan', 'rank' => "King's Scout / Queen's Guide / Puteri Az-Zahra"],
                        'AK_KEBANGSAAN' => ['level' => 'National / Kebangsaan', 'rank' => 'Special Co-Curricular & Sports Award - National'],
                        'AK_NEGERI' => ['level' => 'State / Negeri', 'rank' => 'Special Co-Curricular & Sports Award - State'],
                        'AK_DAERAH' => ['level' => 'District / Daerah / Zone', 'rank' => 'Special Co-Curricular & Sports Award - District / Zone'],
                        'AK_SEKOLAH' => ['level' => 'School / Sekolah', 'rank' => 'Special Co-Curricular & Sports Award - School']
                    ];

                    if (!isset($awardMap[$extraValue])) {
                        throw new Exception("Please select a valid Anugerah Khas.");
                    }

                    $storedLevel = $awardMap[$extraValue]['level'];
                    $storedRank = $awardMap[$extraValue]['rank'];
                    $storedDescription = $storedRank;

                } elseif ($extraCategory === 'NILAM') {
                    $validNilamLevels = ['School', 'District/Zone', 'State', 'National'];
                    $validStars = ['1', '2', '3', '4', '5'];

                    if (!in_array($extraLevel, $validNilamLevels, true)) {
                        throw new Exception("Please select a valid NILAM level.");
                    }

                    if (!in_array($extraStar, $validStars, true)) {
                        throw new Exception("Please select a valid NILAM star level.");
                    }

                    if ($extraBooks === '' || !ctype_digit($extraBooks) || intval($extraBooks) < 0) {
                        throw new Exception("Please enter a valid NILAM book count.");
                    }

                    $storedLevel = $extraLevel;
                    $storedRank = $extraStar . ' Star';
                    $storedDescription = "Level: {$extraLevel}; Star: {$extraStar}; Books: " . intval($extraBooks);

                } elseif ($extraCategory === 'TIMSS & PISA') {
                    $timssMap = [
                        'International Level - Excellent' => 'International Level - Excellent',
                        'International Level' => 'International Level',
                        'National Level' => 'National Level'
                    ];

                    if (!isset($timssMap[$extraValue])) {
                        throw new Exception("Please select a valid TIMSS / PISA result.");
                    }

                    $storedLevel = ($extraValue === 'National Level') ? 'National' : 'International';
                    $storedRank = $timssMap[$extraValue];
                    $storedDescription = $timssMap[$extraValue];

                } elseif ($extraCategory === 'Tugas-Tugas Khas') {
                    $taskMap = [
                        'National Level Performance' => 'National Level Performance',
                        'State Level Parade' => 'State Level Parade',
                        'Volunteer - Local International Event' => 'Volunteer - Local International Event',
                        'Audience/Supporters - Local International Event' => 'Audience/Supporters - Local International Event'
                    ];

                    if (!isset($taskMap[$extraValue])) {
                        throw new Exception("Please select a valid Special Task.");
                    }

                    if (strpos($extraValue, 'National Level') !== false) {
                        $storedLevel = 'National';
                    } elseif (strpos($extraValue, 'State Level') !== false) {
                        $storedLevel = 'State';
                    } else {
                        $storedLevel = 'International';
                    }

                    $storedRank = $taskMap[$extraValue];
                    $storedDescription = $taskMap[$extraValue];
                }

                $storedElementType = $extraCategory;
                $storedScore = 0.0;
                if ($extraCategory === 'Perkhidmatan') {
                    $storedElementType = 'SERVICE';
                    $serviceScores = ['H' => 10, 'DA' => 8, 'MM' => 7, 'PKA' => 6, 'AJKU' => 5, 'AJKK' => 3];
                    $storedScore = (float)($serviceScores[$extraValue] ?? 0);
                } elseif ($extraCategory === 'Anugerah Khas') {
                    $awardKeys = [
                        'ARP_EMAS'      => 'National Youth Award - Gold',
                        'ARP_PERAK'     => 'National Youth Award - Silver',
                        'ARP_GANGSA'    => 'National Youth Award - Bronze',
                        'MFLS_T3'       => 'Malaysia Future Leaders School (MFLS) - Tier 3',
                        'MFLS_T2'       => 'Malaysia Future Leaders School (MFLS) - Tier 2',
                        'RAJA_PENGAKAP' => "King's Scout",
                        'AK_KEBANGSAAN' => 'Special Co-Curricular & Sports Award - National',
                        'AK_NEGERI'     => 'Special Co-Curricular & Sports Award - State',
                        'AK_DAERAH'     => 'Special Co-Curricular & Sports Award - District',
                        'AK_SEKOLAH'    => 'Special Co-Curricular & Sports Award - School'
                    ];
                    $storedScore = (float)getEkstraKurikulumScore([
                        'ek_element_type'  => 'Anugerah Khas',
                        'ek_anugerah_code' => $awardKeys[$extraValue] ?? ''
                    ]);
                } elseif ($extraCategory === 'NILAM') {
                    $storedScore = (float)getEkstraKurikulumScore([
                        'ek_element_type'    => 'NILAM',
                        'ek_nilam_peringkat' => $extraLevel,
                        'ek_nilam_books'     => intval($extraBooks)
                    ]);
                } elseif ($extraCategory === 'TIMSS & PISA') {
                    $storedScore = (float)getEkstraKurikulumScore(['ek_element_type' => 'TIMSS & PISA', 'ek_timss_code' => $extraValue]);
                } elseif ($extraCategory === 'Tugas-Tugas Khas') {
                    $storedScore = (float)getEkstraKurikulumScore(['ek_element_type' => 'Tugas-Tugas Khas', 'ek_task_code' => $extraValue]);
                }
                $storedScore = min(10.0, $storedScore);

                $stmtExtra = $conn->prepare("
                    UPDATE EXTRACURRICULUM
                    SET description = ?,
                        extra_level = ?,
                        extra_rank = ?,
                        element_type = ?,
                        extra_score = ?,
                        verification_status = 'Pending',
                        verification_note = NULL,
                        verified_by = NULL,
                        verified_date = NULL
                    WHERE extra_score_id = ?
                      AND matrix_number = ?
                      AND verification_status = 'Rejected'
                ");
                $stmtExtra->bind_param(
                    "ssssdis",
                    $storedDescription,
                    $storedLevel,
                    $storedRank,
                    $storedElementType,
                    $storedScore,
                    $itemId,
                    $matrix_number
                );
                $stmtExtra->execute();
                if ($stmtExtra->affected_rows < 1) {
                    throw new Exception("Only rejected submissions can be resubmitted.");
                }
                $stmtExtra->close();

                // Update or insert certificate for this Extra-Curricular record
                $today = date('Y-m-d');
                $stmtChkCert = $conn->prepare("
                    SELECT cert_id, cert_name
                    FROM CERTIFICATE
                    WHERE extra_score_id = ? AND uploaded_by = ?
                    ORDER BY cert_id DESC
                    LIMIT 1
                ");
                $stmtChkCert->bind_param("is", $itemId, $matrix_number);
                $stmtChkCert->execute();
                $existingCert = $stmtChkCert->get_result()->fetch_assoc();
                $stmtChkCert->close();

                if ($newCertRelPath !== null) {
                    if ($existingCert) {
                        if (!empty($existingCert['cert_name'])) {
                            $oldCertFilesToRemove[] = $existingCert['cert_name'];
                        }
                        $stmtUpdCert = $conn->prepare("
                            UPDATE CERTIFICATE
                            SET cert_name = ?, uploaded_date = ?, verification_status = 'Pending',
                                verified_by = NULL, verified_date = NULL, verification_note = NULL
                            WHERE cert_id = ?
                        ");
                        $stmtUpdCert->bind_param("ssi", $newCertRelPath, $today, $existingCert['cert_id']);
                        $stmtUpdCert->execute();
                        $stmtUpdCert->close();
                    } else {
                        $stmtInsCert = $conn->prepare("
                            INSERT INTO CERTIFICATE (extra_score_id, uploaded_by, uploaded_date, cert_name, verification_status)
                            VALUES (?, ?, ?, ?, 'Pending')
                        ");
                        $stmtInsCert->bind_param("isss", $itemId, $matrix_number, $today, $newCertRelPath);
                        $stmtInsCert->execute();
                        $stmtInsCert->close();
                    }
                } elseif ($existingCert) {
                    $stmtResetCert = $conn->prepare("
                        UPDATE CERTIFICATE
                        SET verification_status = 'Pending', verified_by = NULL, verified_date = NULL, verification_note = NULL
                        WHERE cert_id = ?
                    ");
                    $stmtResetCert->bind_param("i", $existingCert['cert_id']);
                    $stmtResetCert->execute();
                    $stmtResetCert->close();
                }

            } elseif ($sourceType === 'COCURRICULUM') {
                $allowedCocuCategories = ['Club', 'Uniform Body', 'Sport'];
                if (!in_array($category, $allowedCocuCategories, true)) {
                    throw new Exception("Please select a valid co-curricular domain.");
                }

                if ($eventFormat === 'group' && in_array($achievementRank, ['4th Place', '5th Place'], true)) {
                    throw new Exception("4th and 5th Place are only applicable to Individual events.");
                }

                $allowedAchievementRanks = [
                    'N/A',
                    '1st Place',
                    '2nd Place',
                    '3rd Place',
                    '4th Place',
                    '5th Place'
                ];
                if (!in_array($achievementRank, $allowedAchievementRanks, true)) {
                    throw new Exception("Please select a valid achievement rank.");
                }

                $stmtOwn = $conn->prepare("
                    SELECT cocurriculum_id, academic_year
                    FROM COCURRICULUM
                    WHERE cocurriculum_id = ? AND matrix_number = ?
                    LIMIT 1
                ");
                $stmtOwn->bind_param("is", $itemId, $matrix_number);
                $stmtOwn->execute();
                $ownCocu = $stmtOwn->get_result()->fetch_assoc();
                $stmtOwn->close();

                if (!$ownCocu) {
                    throw new Exception("Submission record not found.");
                }
                $recordAcademicYear = (int)$ownCocu['academic_year'];

                $validLevels = ['International', 'National', 'State', 'Division', 'District/Zone', 'School'];
                if ($activityLevel !== '' && !in_array($activityLevel, $validLevels, true)) {
                    throw new Exception("Please select a valid level.");
                }

                if ($participationId > 0) {
                    $stmtFind = $conn->prepare("
                        SELECT participation_id, activity_name, participation_level, participation_type
                        FROM PARTICIPATION
                        WHERE participation_id = ? AND cocurriculum_id = ? AND verification_status = 'Rejected'
                        LIMIT 1
                    ");
                    $stmtFind->bind_param("ii", $participationId, $itemId);
                } else {
                    $stmtFind = $conn->prepare("
                        SELECT participation_id, activity_name, participation_level, participation_type
                        FROM PARTICIPATION
                        WHERE cocurriculum_id = ? AND verification_status = 'Rejected'
                        ORDER BY participation_id DESC
                        LIMIT 1
                    ");
                    $stmtFind->bind_param("i", $itemId);
                }
                $stmtFind->execute();
                $partRow = $stmtFind->get_result()->fetch_assoc();
                $stmtFind->close();

                if (!$partRow) {
                    throw new Exception("Only rejected submissions can be resubmitted.");
                }

                $partId    = (int)$partRow['participation_id'];
                $newName   = ($activityName !== '') ? $activityName : $partRow['activity_name'];
                $newLevel  = ($activityLevel !== '') ? $activityLevel : $partRow['participation_level'];
                $postedType = trim($_POST['participation_type'] ?? '');
                $newType   = in_array($postedType, ['I', 'II', 'III'], true) ? $postedType : ($partRow['participation_type'] ?: 'I');
                $newScore  = (float)getParticipationScore($newLevel, $newType);

                $stmtPart = $conn->prepare("
                    UPDATE PARTICIPATION
                    SET activity_name = ?,
                        participation_level = ?,
                        participation_type = ?,
                        participation_score = ?,
                        verification_status = 'Pending',
                        verification_note = NULL,
                        verified_by = NULL,
                        verified_date = NULL
                    WHERE participation_id = ?
                      AND cocurriculum_id = ?
                ");
                $stmtPart->bind_param("sssdii", $newName, $newLevel, $newType, $newScore, $partId, $itemId);
                $stmtPart->execute();
                $stmtPart->close();

                // Update or insert Certificate linked to this specific participation_id
                $today = date('Y-m-d');
                $stmtChkCert = $conn->prepare("
                    SELECT cert_id, cert_name
                    FROM CERTIFICATE
                    WHERE cocu_id = ?
                      AND (participation_id = ? OR participation_id IS NULL)
                      AND uploaded_by = ?
                    ORDER BY (participation_id = ?) DESC, cert_id DESC
                    LIMIT 1
                ");
                $stmtChkCert->bind_param("iisi", $itemId, $partId, $matrix_number, $partId);
                $stmtChkCert->execute();
                $existingCert = $stmtChkCert->get_result()->fetch_assoc();
                $stmtChkCert->close();

                if ($newCertRelPath !== null) {
                    if ($existingCert) {
                        if (!empty($existingCert['cert_name'])) {
                            $oldCertFilesToRemove[] = $existingCert['cert_name'];
                        }
                        $stmtUpdCert = $conn->prepare("
                            UPDATE CERTIFICATE
                            SET participation_id = ?, cert_name = ?, uploaded_date = ?, verification_status = 'Pending',
                                verified_by = NULL, verified_date = NULL, verification_note = NULL
                            WHERE cert_id = ?
                        ");
                        $stmtUpdCert->bind_param("issi", $partId, $newCertRelPath, $today, $existingCert['cert_id']);
                        $stmtUpdCert->execute();
                        $stmtUpdCert->close();
                    } else {
                        $stmtInsCert = $conn->prepare("
                            INSERT INTO CERTIFICATE (cocu_id, participation_id, uploaded_by, uploaded_date, cert_name, verification_status)
                            VALUES (?, ?, ?, ?, ?, 'Pending')
                        ");
                        $stmtInsCert->bind_param("iisss", $itemId, $partId, $matrix_number, $today, $newCertRelPath);
                        $stmtInsCert->execute();
                        $stmtInsCert->close();
                    }
                } elseif ($existingCert) {
                    $stmtResetCert = $conn->prepare("
                        UPDATE CERTIFICATE
                        SET verification_status = 'Pending', verified_by = NULL, verified_date = NULL, verification_note = NULL
                        WHERE cert_id = ?
                    ");
                    $stmtResetCert->bind_param("i", $existingCert['cert_id']);
                    $stmtResetCert->execute();
                    $stmtResetCert->close();
                }

                // Update, insert, or remove Achievement linked to this specific participation_id
                $achLevel = ($newLevel === 'Division') ? 'District/Zone' : $newLevel;

                $stmtFindAch = $conn->prepare("
                    SELECT achievement_id
                    FROM ACHIEVEMENT
                    WHERE cocurriculum_id = ?
                      AND (participation_id = ? OR participation_id IS NULL)
                      AND verification_status = 'Rejected'
                    ORDER BY (participation_id = ?) DESC, achievement_id DESC
                    LIMIT 1
                ");
                $stmtFindAch->bind_param("iii", $itemId, $partId, $partId);
                $stmtFindAch->execute();
                $achResult = $stmtFindAch->get_result()->fetch_assoc();
                $stmtFindAch->close();

                if ($achievementRank === 'N/A') {
                    if ($achResult) {
                        $stmtAch = $conn->prepare("DELETE FROM ACHIEVEMENT WHERE achievement_id = ?");
                        $stmtAch->bind_param("i", $achResult['achievement_id']);
                        $stmtAch->execute();
                        $stmtAch->close();
                    }
                } elseif ($achLevel !== '') {
                    $achScore = (float)getAchievementScore($achLevel, $achievementRank, $eventFormat);

                    if ($achResult) {
                        $stmtAch = $conn->prepare("
                            UPDATE ACHIEVEMENT
                            SET participation_id = ?,
                                participation_level = ?,
                                participation_rank = ?,
                                participation_score = ?,
                                verification_status = 'Pending',
                                verified_by = NULL,
                                verified_date = NULL,
                                verification_note = NULL
                            WHERE achievement_id = ?
                        ");
                        $stmtAch->bind_param("issdi", $partId, $achLevel, $achievementRank, $achScore, $achResult['achievement_id']);
                    } else {
                        $stmtAch = $conn->prepare("
                            INSERT INTO ACHIEVEMENT (cocurriculum_id, participation_id, participation_level, participation_rank, participation_score, verification_status)
                            VALUES (?, ?, ?, ?, ?, 'Pending')
                        ");
                        $stmtAch->bind_param("iissd", $itemId, $partId, $achLevel, $achievementRank, $achScore);
                    }
                    $stmtAch->execute();
                    $stmtAch->close();
                }
            }

            if (function_exists('recalculateResultForStudent')) {
                recalculateResultForStudent($conn, $matrix_number, $recordAcademicYear);
            }

            $conn->commit();

            foreach ($oldCertFilesToRemove as $oldCertName) {
                $oldPath = resolveCertificatePath($oldCertName);
                if ($oldPath !== null) {
                    @unlink($oldPath);
                }
            }

            header("Location: " . $_SERVER['PHP_SELF'] . "?year=" . $recordAcademicYear . "&msg=resubmitted");
            exit();

        } catch (Throwable $e) {
            $conn->rollback();
            if (!empty($newCertRelPath)) {
                $newAbs = __DIR__ . '/' . ltrim($newCertRelPath, '/');
                if (is_file($newAbs)) {
                    @unlink($newAbs);
                }
            }
            $message = "Failed to resubmit: " . $e->getMessage();
            $message_type = "danger";
        }
    }
}

// ============================================================
// FETCH SUBMISSIONS FOR SELECTED ACADEMIC YEAR
// ============================================================
$forms_q = "
    SELECT
        'COCURRICULUM' AS source_type,
        p.cocurriculum_id AS item_id,
        p.participation_id,
        co.category AS title,
        p.activity_name AS details,
        COALESCE(co.position_title, 'N/A') AS sub_detail,
        COALESCE(p.participation_level, 'N/A') AS activity_level,
        COALESCE((
            SELECT a2.participation_rank
            FROM ACHIEVEMENT a2
            WHERE a2.cocurriculum_id = p.cocurriculum_id
              AND (a2.participation_id = p.participation_id OR a2.participation_id IS NULL)
              AND a2.verification_status = COALESCE(p.verification_status, 'Pending')
            ORDER BY (a2.participation_id = p.participation_id) DESC, a2.achievement_id DESC
            LIMIT 1
        ), 'N/A') AS achievement,
        COALESCE(p.participation_type, 'I') AS kategori_penyerahan,
        COALESCE(p.verification_status, 'Pending') AS verification_status,
        p.verified_date AS verified_date,
        t.teacher_name AS verifier_name,
        COALESCE(NULLIF(p.verification_note, ''), co.verification_note) AS verification_note,
        c.cert_id,
        c.cert_name,
        c.uploaded_date AS cert_uploaded_date,
        c.verification_status AS cert_status
    FROM PARTICIPATION p
    INNER JOIN COCURRICULUM co
        ON p.cocurriculum_id = co.cocurriculum_id
    LEFT JOIN TEACHER t
        ON p.verified_by = t.staff_id
    LEFT JOIN CERTIFICATE c
        ON c.cert_id = (
            SELECT c2.cert_id
            FROM CERTIFICATE c2
            WHERE c2.cocu_id = co.cocurriculum_id
              AND (c2.participation_id = p.participation_id OR c2.participation_id IS NULL)
              AND c2.uploaded_by = ?
            ORDER BY (c2.participation_id = p.participation_id) DESC, c2.cert_id DESC
            LIMIT 1
        )
    WHERE co.matrix_number = ?
      AND co.academic_year = ?
    GROUP BY
        p.cocurriculum_id,
        p.participation_id,
        p.activity_name,
        co.category,
        co.position_title,
        p.participation_level,
        p.participation_type,
        p.verification_status,
        p.verified_date,
        p.verification_note,
        co.verification_note,
        t.teacher_name,
        c.cert_id,
        c.cert_name,
        c.uploaded_date,
        c.verification_status

    UNION ALL

    SELECT
        'EXTRACURRICULUM' AS source_type,
        ex.extra_score_id AS item_id,
        NULL AS participation_id,
        'Extra-Curricular' AS title,
        COALESCE(ex.description, ex.element_type) AS details,
        COALESCE(ex.element_type, 'N/A') AS sub_detail,
        COALESCE(ex.extra_level, 'N/A') AS activity_level,
        COALESCE(ex.extra_rank, 'N/A') AS achievement,
        'I' AS kategori_penyerahan,
        COALESCE(ex.verification_status, 'Pending') AS verification_status,
        ex.verified_date,
        t.teacher_name AS verifier_name,
        ex.verification_note,
        c.cert_id,
        c.cert_name,
        c.uploaded_date AS cert_uploaded_date,
        c.verification_status AS cert_status
    FROM EXTRACURRICULUM ex
    LEFT JOIN TEACHER t
        ON ex.verified_by = t.staff_id
    LEFT JOIN CERTIFICATE c
        ON c.cert_id = (
            SELECT MAX(c2.cert_id)
            FROM CERTIFICATE c2
            WHERE c2.extra_score_id = ex.extra_score_id
              AND c2.uploaded_by = ?
        )
    WHERE ex.matrix_number = ?
      AND ex.academic_year = ?
    GROUP BY
        ex.extra_score_id,
        ex.description,
        ex.element_type,
        ex.extra_level,
        ex.extra_rank,
        ex.verification_status,
        ex.verified_date,
        ex.verification_note,
        t.teacher_name,
        c.cert_id,
        c.cert_name,
        c.uploaded_date,
        c.verification_status
    ORDER BY
        CASE LOWER(TRIM(COALESCE(verification_status, 'Pending')))
            WHEN 'pending' THEN 0
            WHEN 'rejected' THEN 1
            ELSE 2
        END ASC,
        item_id DESC
";

$forms_stmt = mysqli_prepare($conn, $forms_q);
if (!$forms_stmt) {
    die("Failed to prepare query: " . mysqli_error($conn));
}

mysqli_stmt_bind_param(
    $forms_stmt,
    "ssissi",
    $matrix_number,
    $matrix_number,
    $selected_year,
    $matrix_number,
    $matrix_number,
    $selected_year
);
mysqli_stmt_execute($forms_stmt);
$forms_res = mysqli_stmt_get_result($forms_stmt);

// ============================================================
// BUILD SUBMISSION LIST + KPI STATISTICS
// ============================================================
$forms_list = [];
$stats = [
    'total' => 0,
    'pending' => 0,
    'approved' => 0,
    'rejected' => 0
];

while ($row = mysqli_fetch_assoc($forms_res)) {
    if (
        empty($row['verification_status']) ||
        !in_array(
            strtolower($row['verification_status']),
            ['pending', 'approved', 'rejected'],
            true
        )
    ) {
        $row['verification_status'] = 'Pending';
    }

    $row['cert_url'] = !empty($row['cert_name']) ? pajskCertUrl($row['cert_name']) : '';

    $forms_list[] = $row;
    $stats['total']++;

    $statusKey = strtolower(trim($row['verification_status']));
    if (isset($stats[$statusKey])) {
        $stats[$statusKey]++;
    }
}

// Ensure Pending forms are always prioritized first on Form Report
$statusPriority = ['pending' => 0, 'rejected' => 1, 'approved' => 2];
usort($forms_list, function ($a, $b) use ($statusPriority) {
    $pa = $statusPriority[strtolower(trim($a['verification_status'] ?? 'pending'))] ?? 0;
    $pb = $statusPriority[strtolower(trim($b['verification_status'] ?? 'pending'))] ?? 0;
    if ($pa !== $pb) {
        return $pa <=> $pb;
    }
    return (int)$b['item_id'] <=> (int)$a['item_id'];
});

// ============================================================
// CHART DATA
// ============================================================
function formDomainKey(array $f): string
{
    if (($f['source_type'] ?? '') !== 'COCURRICULUM') {
        return 'extracurricular';
    }
    $t = strtoupper($f['title'] ?? '');
    if (strpos($t, 'CLUB') !== false || strpos($t, 'KELAB') !== false) return 'club';
    if (strpos($t, 'UNIFORM') !== false || strpos($t, 'BODY') !== false) return 'uniform_body';
    if (strpos($t, 'SPORT') !== false || strpos($t, 'SUKAN') !== false) return 'sport';
    return 'club';
}
$domainChart = [
    'club'            => ['Club & Society',   ['approved' => 0, 'pending' => 0, 'rejected' => 0]],
    'uniform_body'    => ['Uniformed Body',   ['approved' => 0, 'pending' => 0, 'rejected' => 0]],
    'sport'           => ['Sports & Games',   ['approved' => 0, 'pending' => 0, 'rejected' => 0]],
    'extracurricular' => ['Extra-Curricular', ['approved' => 0, 'pending' => 0, 'rejected' => 0]],
];
foreach ($forms_list as $f) {
    $k  = formDomainKey($f);
    $st = strtolower(trim($f['verification_status']));
    if (isset($domainChart[$k][1][$st])) {
        $domainChart[$k][1][$st]++;
    }
}
$statusColors = ['approved' => '#16A34A', 'pending' => '#F59E0B', 'rejected' => '#EF4444'];
$statusNames  = ['approved' => 'Approved', 'pending' => 'Pending', 'rejected' => 'Rejected'];
$domainMax = 1;
foreach ($domainChart as $dc) { $domainMax = max($domainMax, array_sum($dc[1])); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KokoTrack - Form Submissions & Certificates</title>
    <link rel="stylesheet" href="css/student-submission.css">
    <link rel="stylesheet" href="css/layout.css">
    <link rel="stylesheet" href="css/ui.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <style>
        .year-tabs { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 16px; }
        .year-tab { padding: 7px 14px; border-radius: 6px; border: 1px solid #CBD5E1; background: #FFFFFF; color: #334155; font-size: 12.5px; font-weight: 700; text-decoration: none; }
        .year-tab.active { background: #050A58; color: #FFFFFF; border-color: #050A58; }
        .filter-section {
            display: flex;
            flex-direction: column;
            gap: 10px;
            margin-bottom: 15px;
        }
        .filter-row {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .filter-label {
            font-size: 13px;
            font-weight: 700;
            color: #050A58;
            min-width: 80px;
        }

        /* Status charts */
        .chart-row { display: grid; grid-template-columns: minmax(240px, 320px) 1fr; gap: 18px; margin-bottom: 24px; }
        .chart-card { background: #FFFFFF; border: 1px solid #E2E8F0; border-radius: 10px; padding: 16px 20px; box-shadow: 0 2px 6px rgba(5, 10, 88, 0.03); }
        .chart-card h3 { margin: 0 0 2px; font-size: 14px; font-weight: 800; color: #050A58; }
        .chart-card p { margin: 0 0 12px; font-size: 11px; color: #64748B; }
        .status-donut { width: 150px; height: 150px; display: block; margin: 0 auto 10px; }
        .status-legend { list-style: none; margin: 0; padding: 0; }
        .status-legend li { display: flex; align-items: center; gap: 8px; padding: 3px 0; font-size: 12px; color: #334155; }
        .status-legend i { width: 10px; height: 10px; border-radius: 3px; flex: 0 0 10px; }
        .status-legend span { flex: 1; }
        .domain-stack { margin-bottom: 12px; }
        .domain-stack-head { display: flex; justify-content: space-between; font-size: 12px; font-weight: 700; color: #050A58; margin-bottom: 4px; }
        .domain-stack-bar { display: flex; height: 16px; border-radius: 5px; overflow: hidden; background: #EEF2F6; }
        .domain-stack-bar div { height: 100%; }
        @media (max-width: 800px) { .chart-row { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<div class="dashboard-layout">
    <!-- SIDEBAR -->
    <?php include "includes/sidebar.php" ?>

    <!-- MAIN CONTENT -->
    <main class="main-content" id="mainContent">
        <?php include "includes/topbar.php" ?>

        <div class="certificate-content">
            <!-- PAGE HEADING -->
            <div class="page-heading">
                <div>
                    <h1>Form Submissions & Certificates</h1>
                    <p>
                        View all your submitted co-curricular and
                        extra-curricular forms along with their
                        attached certificates and verification status.
                    </p>
                </div>
            </div>

            <!-- ACADEMIC YEAR TABS -->
            <div class="year-tabs">
                <?php foreach ($available_years as $y): ?>
                    <?php $yr = (int)$y['academic_year']; ?>
                    <a href="student-submission.php?year=<?= $yr ?>"
                       class="year-tab <?= ($yr === $selected_year) ? 'active' : '' ?>">
                        <?= !empty($y['form_level']) ? htmlspecialchars(pajskFormatFormLevel($y['form_level'])) . " ({$yr})" : "Session {$yr}" ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <!-- MESSAGE -->
            <?php if ($message): ?>
                <div class="alert alert-<?= htmlspecialchars($message_type) ?>">
                    <i class="fa-solid <?= $message_type === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i>
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <!-- KPI OVERVIEW -->
            <div class="kpi-grid">
                <div class="kpi-card">
                    <div class="kpi-icon total">
                        <i class="fa-solid fa-file-shield"></i>
                    </div>
                    <div class="kpi-info">
                        <span class="kpi-value"><?= $stats['total'] ?></span>
                        <span class="kpi-label">Total Submissions</span>
                    </div>
                </div>

                <div class="kpi-card">
                    <div class="kpi-icon pending">
                        <i class="fa-solid fa-hourglass-half"></i>
                    </div>
                    <div class="kpi-info">
                        <span class="kpi-value"><?= $stats['pending'] ?></span>
                        <span class="kpi-label">Pending Verification</span>
                    </div>
                </div>

                <div class="kpi-card">
                    <div class="kpi-icon approved">
                        <i class="fa-solid fa-circle-check"></i>
                    </div>
                    <div class="kpi-info">
                        <span class="kpi-value"><?= $stats['approved'] ?></span>
                        <span class="kpi-label">Approved & Verified</span>
                    </div>
                </div>

                <div class="kpi-card">
                    <div class="kpi-icon rejected">
                        <i class="fa-solid fa-circle-xmark"></i>
                    </div>
                    <div class="kpi-info">
                        <span class="kpi-value"><?= $stats['rejected'] ?></span>
                        <span class="kpi-label">Rejected / Needs Review</span>
                    </div>
                </div>
            </div>

            <!-- STATUS CHARTS -->
            <?php if ($stats['total'] > 0): ?>
                <div class="chart-row">
                    <div class="chart-card">
                        <h3>Verification Status</h3>
                        <p>How many of your <?= $stats['total'] ?> submission(s) are verified.</p>
                        <svg class="status-donut" viewBox="0 0 42 42" role="img" aria-label="Donut chart of approved, pending and rejected submissions">
                            <circle cx="21" cy="21" r="15.9155" fill="none" stroke="#EEF2F6" stroke-width="7" />
                            <?php $off = 25.0;
                            foreach ($statusColors as $key => $color):
                                $cnt = $stats[$key];
                                if ($cnt <= 0) continue;
                                $share = ($cnt / $stats['total']) * 100; ?>
                                <circle cx="21" cy="21" r="15.9155" fill="none" stroke="<?= $color ?>" stroke-width="7"
                                        stroke-dasharray="<?= round($share, 3) ?> <?= round(100 - $share, 3) ?>"
                                        stroke-dashoffset="<?= round($off, 3) ?>">
                                    <title><?= $statusNames[$key] ?>: <?= $cnt ?></title>
                                </circle>
                                <?php $off -= $share;
                            endforeach; ?>
                            <text x="21" y="20.5" text-anchor="middle" font-size="7" font-weight="800" fill="#0F172A"><?= (int)round(($stats['approved'] / $stats['total']) * 100) ?>%</text>
                            <text x="21" y="26" text-anchor="middle" font-size="3" font-weight="700" fill="#64748B">approved</text>
                        </svg>
                        <ul class="status-legend">
                            <?php foreach ($statusColors as $key => $color): ?>
                                <li><i style="background: <?= $color ?>;"></i><span><?= $statusNames[$key] ?></span><strong><?= $stats[$key] ?></strong></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>

                    <div class="chart-card">
                        <h3>Submissions by Domain</h3>
                        <p>Approved, pending and rejected submissions in each domain.</p>
                        <?php foreach ($domainChart as $dc):
                            $total = array_sum($dc[1]); ?>
                            <div class="domain-stack">
                                <div class="domain-stack-head"><span><?= htmlspecialchars($dc[0]) ?></span><span><?= $total ?></span></div>
                                <div class="domain-stack-bar">
                                    <?php foreach ($statusColors as $key => $color):
                                        if ($dc[1][$key] <= 0) continue; ?>
                                        <div style="width: <?= round(($dc[1][$key] / $domainMax) * 100, 2) ?>%; background: <?= $color ?>;"
                                             title="<?= $statusNames[$key] ?>: <?= $dc[1][$key] ?>"></div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        <ul class="status-legend" style="display:flex; gap:16px; flex-wrap:wrap; margin-top:6px;">
                            <?php foreach ($statusColors as $key => $color): ?>
                                <li><i style="background: <?= $color ?>;"></i><?= $statusNames[$key] ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            <?php endif; ?>

            <!-- FILTERS WORKSPACE -->
            <div class="workspace-header" style="flex-direction: column; align-items: flex-start; gap: 12px;">
                <h2 style="font-size: 16px; color: #050A58; font-weight: 800;">
                    <i class="fa-solid fa-clipboard-list"></i>
                    Submissions List (<?= count($forms_list) ?>)
                </h2>

                <div class="filter-section">
                    <div class="filter-row">
                        <span class="filter-label">
                            <i class="fa-solid fa-layer-group"></i>
                            Category:
                        </span>
                        <div class="status-filter-group" id="categoryFilters">
                            <button class="filter-pill active" onclick="filterCategory('all', this)">All</button>
                            <button class="filter-pill" onclick="filterCategory('club', this)">Club & Society</button>
                            <button class="filter-pill" onclick="filterCategory('uniform_body', this)">Uniform Body</button>
                            <button class="filter-pill" onclick="filterCategory('sport', this)">Sports & Games</button>
                            <button class="filter-pill" onclick="filterCategory('extracurricular', this)">Extra-Curricular</button>
                        </div>
                    </div>

                    <div class="filter-row">
                        <span class="filter-label">
                            <i class="fa-solid fa-filter"></i>
                            Status:
                        </span>
                        <div class="status-filter-group" id="statusFilters">
                            <button class="filter-pill active" onclick="filterStatus('all', this)">All</button>
                            <button class="filter-pill" onclick="filterStatus('pending', this)">Pending</button>
                            <button class="filter-pill" onclick="filterStatus('approved', this)">Approved</button>
                            <button class="filter-pill" onclick="filterStatus('rejected', this)">Rejected</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SUBMISSIONS LIST -->
            <div class="certificate-list" id="submissionsContainer">
                <?php if (!empty($forms_list)): ?>
                    <?php foreach ($forms_list as $f): ?>
                        <?php
                        $status_class = strtolower(trim($f['verification_status']));
                        if (!in_array($status_class, ['pending', 'approved', 'rejected'], true)) {
                            $status_class = 'pending';
                        }

                        $has_cert = !empty($f['cert_url']);
                        $filename = $has_cert ? basename($f['cert_url']) : '';
                        $ext = $has_cert ? strtolower(pathinfo($filename, PATHINFO_EXTENSION)) : '';
                        $icon_class = ($ext === 'pdf') ? 'fa-file-pdf pdf-color' : 'fa-file-image img-color';

                        $json_data = htmlspecialchars(
                            json_encode(
                                $f,
                                JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
                            ),
                            ENT_QUOTES,
                            'UTF-8'
                        );

                        $title_upper = strtoupper($f['title'] ?? '');
                        $cat_key = 'extracurricular';

                        if ($f['source_type'] === 'COCURRICULUM') {
                            if (
                                strpos($title_upper, 'CLUB') !== false ||
                                strpos($title_upper, 'KELAB') !== false ||
                                strpos($title_upper, 'KP') !== false
                            ) {
                                $cat_key = 'club';
                            } elseif (
                                strpos($title_upper, 'UNIFORM') !== false ||
                                strpos($title_upper, 'PBB') !== false ||
                                strpos($title_upper, 'BODY') !== false
                            ) {
                                $cat_key = 'uniform_body';
                            } elseif (
                                strpos($title_upper, 'SPORT') !== false ||
                                strpos($title_upper, 'SUKAN') !== false ||
                                strpos($title_upper, 'SP') !== false
                            ) {
                                $cat_key = 'sport';
                            }
                        }
                        ?>

                        <div
                            class="cert-card submission-card"
                            data-status="<?= htmlspecialchars($status_class) ?>"
                            data-category="<?= htmlspecialchars($cat_key) ?>"
                        >
                            <div class="cert-card-header">
                                <div class="doc-icon">
                                    <i
                                        class="fa-solid <?= $has_cert ? $icon_class : 'fa-file-lines' ?>"
                                        style="<?= !$has_cert ? 'color: #94A3B8;' : '' ?>"
                                    ></i>
                                </div>

                                <div class="cert-title-group">
                                    <div class="cert-filename" title="<?= htmlspecialchars($f['details']) ?>">
                                        <?= htmlspecialchars($f['details']) ?>
                                    </div>
                                    <span class="category-badge">
                                        <?= htmlspecialchars($f['title']) ?>
                                    </span>
                                </div>

                                <span class="status-badge <?= htmlspecialchars($status_class) ?>">
                                    <i class="fa-solid <?= $status_class === 'approved' ? 'fa-check' : ($status_class === 'rejected' ? 'fa-xmark' : 'fa-clock') ?>"></i>
                                    <?= htmlspecialchars(ucfirst($status_class)) ?>
                                </span>
                            </div>

                            <div class="cert-card-body">
                                <div class="meta-row">
                                    <span class="meta-label">
                                        <i class="fa-solid fa-user-tie"></i>
                                        Position / Sub-Type:
                                    </span>
                                    <span class="meta-value">
                                        <?= htmlspecialchars($f['sub_detail']) ?>
                                    </span>
                                </div>

                                <div class="meta-row">
                                    <span class="meta-label">
                                        <i class="fa-solid fa-layer-group"></i>
                                        Level:
                                    </span>
                                    <span class="meta-value">
                                        <?= htmlspecialchars($f['activity_level']) ?>
                                    </span>
                                </div>

                                <div class="meta-row">
                                    <span class="meta-label">
                                        <i class="fa-solid fa-trophy"></i>
                                        Rank / Award:
                                    </span>
                                    <span class="meta-value">
                                        <?= htmlspecialchars($f['achievement']) ?>
                                    </span>
                                </div>

                                <?php if ($status_class !== 'pending'): ?>
                                    <div class="verification-box <?= htmlspecialchars($status_class) ?>">
                                        <i class="fa-solid fa-user-check"></i>
                                        <span>
                                            Reviewed by
                                            <strong>
                                                <?= htmlspecialchars($f['verifier_name'] ?? 'Teacher') ?>
                                            </strong>
                                            <?php if (!empty($f['verified_date'])): ?>
                                                on
                                                <?= date('d M Y', strtotime($f['verified_date'])) ?>
                                            <?php endif; ?>
                                        </span>
                                    </div>
                                    <?php if ($status_class === 'rejected' && !empty($f['verification_note'])): ?>
                                        <div style="margin-top: 8px; padding: 8px 10px; background-color: #FEF2F2; border-left: 3px solid #EF4444; border-radius: 4px; font-size: 12px; color: #991B1B;">
                                            <strong><i class="fa-solid fa-comment-dots"></i> Teacher Note:</strong>
                                            <?= htmlspecialchars($f['verification_note']) ?>
                                        </div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <div class="verification-box pending">
                                        <i class="fa-solid fa-hourglass-start"></i>
                                        Awaiting teacher review
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="cert-card-footer" style="display: flex; justify-content: space-between; align-items: center; gap: 8px;">
                                <?php if ($has_cert): ?>
                                    <a href="<?= htmlspecialchars($f['cert_url']) ?>" target="_blank" class="view-btn">
                                        <i class="fa-solid fa-paperclip"></i>
                                        View Certificate
                                    </a>
                                <?php else: ?>
                                    <span style="font-size: 11.5px; color: #94A3B8; font-weight: 700;">
                                        <i class="fa-solid fa-file-circle-xmark"></i>
                                        No Certificate
                                    </span>
                                <?php endif; ?>

                                <div style="display: flex; gap: 6px;">
                                    <button
                                        type="button"
                                        class="view-button"
                                        style="min-width: 80px; height: 32px; font-size: 12px;"
                                        onclick="openDetailsModal(<?= $json_data ?>)"
                                    >
                                        <i class="fa-solid fa-eye"></i>
                                        Details
                                    </button>

                                    <?php if ($status_class === 'rejected'): ?>
                                        <button
                                            type="button"
                                            class="view-button resubmit-button"
                                            style="min-width: 80px; height: 32px; font-size: 12px;"
                                            onclick="openResubmitModal(<?= $json_data ?>)"
                                        >
                                            <i class="fa-solid fa-rotate-right"></i>
                                            Resubmit
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-state" style="grid-column: 1 / -1;">
                        <div class="empty-icon">
                            <i class="fa-solid fa-folder-open"></i>
                        </div>
                        <h3>No Submissions Found</h3>
                        <p>You have not submitted any form records for session <?= $selected_year ?> yet.</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- FOOTER -->
            <footer class="footer">
                © <?= date('Y') ?> KokoTrack | Student Profile Management
            </footer>
        </div>
    </main>
</div>

<!-- DETAILS MODAL -->
<div class="modal-overlay" id="detailsModal">
    <div class="upload-card details-card">
        <button type="button" class="close-modal-btn" onclick="closeDetailsModal()">
            &times;
        </button>

        <div class="upload-card-header">
            <i class="fa-solid fa-circle-info"></i>
            <div>
                <h2>Form Submission Details</h2>
                <p id="modalSourceTitle">Activity Record Summary</p>
            </div>
        </div>

        <div class="details-grid">
            <div class="detail-item">
                <span class="detail-label">CATEGORY / TYPE</span>
                <span class="detail-value" id="modalCategory">-</span>
            </div>

            <div class="detail-item">
                <span class="detail-label">EVENT / ACTIVITY NAME</span>
                <span class="detail-value" id="modalActivity">-</span>
            </div>

            <div class="detail-item">
                <span class="detail-label">POSITION / SUB-TYPE</span>
                <span class="detail-value" id="modalSubDetail">-</span>
            </div>

            <div class="detail-item">
                <span class="detail-label">LEVEL</span>
                <span class="detail-value" id="modalLevel">-</span>
            </div>

            <div class="detail-item">
                <span class="detail-label">ACHIEVEMENT / RANK</span>
                <span class="detail-value" id="modalAchievement">-</span>
            </div>

            <div class="detail-item">
                <span class="detail-label">STATUS</span>
                <span class="detail-value" id="modalStatus">-</span>
            </div>

            <div class="detail-item">
                <span class="detail-label">VERIFIED BY</span>
                <span class="detail-value" id="modalVerifier">-</span>
            </div>

            <div class="detail-item">
                <span class="detail-label">VERIFIED DATE</span>
                <span class="detail-value" id="modalVerifyDate">-</span>
            </div>
        </div>

        <div style="margin-top: 12px; padding: 10px; background: #F8FAFC; border-radius: 6px; border: 1px solid #E2E8F0;">
            <span style="font-size: 11px; font-weight: 700; color: #64748B; text-transform: uppercase; display: block; margin-bottom: 4px;">
                Verification Note
            </span>
            <span style="font-size: 13px; color: #334155;" id="modalVerifyNote">None</span>
        </div>

        <div style="margin-top: 15px;" id="modalCertLinkBox"></div>
    </div>
</div>

<!-- RESUBMIT MODAL -->
<div class="modal-overlay" id="resubmitModal">
    <div class="upload-card">
        <button type="button" class="close-modal-btn" onclick="closeResubmitModal()">&times;</button>

        <div class="upload-card-header">
            <i class="fa-solid fa-rotate-right" style="color: #EAB308;"></i>
            <div>
                <h2>Resubmit Rejected Submission</h2>
                <p id="resubmitModalSourceTitle">Update form details & certificate to resubmit for review</p>
            </div>
        </div>

        <div style="margin-bottom: 15px; padding: 12px; background: #FEF2F2; border-left: 4px solid #EF4444; border-radius: 6px;">
            <div style="font-size: 11px; font-weight: 700; color: #991B1B; text-transform: uppercase; margin-bottom: 4px;">
                <i class="fa-solid fa-triangle-exclamation"></i> Reason for Rejection / Teacher Note
            </div>
            <div id="resubmitRejectNoteText" style="font-size: 13px; color: #7F1D1D; font-weight: 600;">
                -
            </div>
        </div>

        <form method="POST" action="student-submission.php?year=<?= $selected_year ?>" enctype="multipart/form-data">
            <input type="hidden" name="action" value="resubmit_submission">
            <input type="hidden" name="source_type" id="resubmitSourceType" value="">
            <input type="hidden" name="item_id" id="resubmitItemId" value="">
            <input type="hidden" name="participation_id" id="resubmitParticipationId" value="">
            <input type="hidden" name="participation_type" id="resubmitParticipationType" value="I">

            <div class="form-group" style="margin-bottom: 12px;" id="resubmitActivityNameGroup">
                <label style="display: block; font-size: 12px; font-weight: 700; color: #050A58; margin-bottom: 4px;">
                    <i class="fa-solid fa-pen"></i> Event / Program Name:
                </label>
                <input type="text" name="activity_name" id="resubmitActivityName" required style="width: 100%; padding: 8px 10px; border: 1px solid #CBD5E1; border-radius: 6px; font-size: 12px; color: #1E293B; background: #FFFFFF;">
            </div>

            <div class="form-group" style="margin-bottom: 12px;">
                <label style="display: block; font-size: 12px; font-weight: 700; color: #050A58; margin-bottom: 4px;">
                    <i class="fa-solid fa-layer-group"></i> Category / Domain:
                </label>
                <select name="category" id="resubmitCategorySelect" onchange="onCategoryChange()" style="width: 100%; padding: 8px 10px; border: 1px solid #CBD5E1; border-radius: 6px; font-size: 12px; color: #1E293B; background: #FFFFFF;">
                    <option value="Club">Club & Society</option>
                    <option value="Uniform Body">Uniform Body</option>
                    <option value="Sport">Sports & Games</option>
                    <option value="Extra-Curricular">Extra-Curricular</option>
                </select>
            </div>

            <div class="form-group" style="margin-bottom: 12px;" id="resubmitFormatGroup">
                <label style="display: block; font-size: 12px; font-weight: 700; color: #050A58; margin-bottom: 4px;">
                    <i class="fa-solid fa-users"></i> Event Format:
                </label>
                <select name="event_format" id="resubmitEventFormat" onchange="onFormatChange()" style="width: 100%; padding: 8px 10px; border: 1px solid #CBD5E1; border-radius: 6px; font-size: 12px; color: #1E293B; background: #FFFFFF;">
                    <option value="individual">Individual</option>
                    <option value="group">Group / Team</option>
                </select>
            </div>

            <div id="resubmitStandardFields">
                <div class="form-group" style="margin-bottom: 12px;">
                    <label style="display: block; font-size: 12px; font-weight: 700; color: #050A58; margin-bottom: 4px;">
                        <i class="fa-solid fa-signal"></i> Involvement Level:
                    </label>
                    <select name="activity_level" id="resubmitActivityLevel" style="width: 100%; padding: 8px 10px; border: 1px solid #CBD5E1; border-radius: 6px; font-size: 12px; color: #1E293B; background: #FFFFFF;">
                    </select>
                </div>

                <div class="form-group" style="margin-bottom: 16px;">
                    <label style="display: block; font-size: 12px; font-weight: 700; color: #050A58; margin-bottom: 4px;">
                        <i class="fa-solid fa-trophy"></i> Achievement Rank:
                    </label>
                    <select name="achievement_rank" id="resubmitAchievementRank" style="width: 100%; padding: 8px 10px; border: 1px solid #CBD5E1; border-radius: 6px; font-size: 12px; color: #1E293B; background: #FFFFFF;">
                    </select>
                </div>
            </div>

            <div id="resubmitExtraFields" style="display:none;">
                <div class="form-group" style="margin-bottom: 12px;">
                    <label style="display: block; font-size: 12px; font-weight: 700; color: #050A58; margin-bottom: 4px;">
                        <i class="fa-solid fa-list-check"></i> Extra-Curricular Category:
                    </label>
                    <select name="extra_category" id="resubmitExtraCategory" onchange="onExtraCategoryChange()" style="width: 100%; padding: 8px 10px; border: 1px solid #CBD5E1; border-radius: 6px; font-size: 12px; color: #1E293B; background: #FFFFFF;">
                        <option value="Perkhidmatan">Perkhidmatan / School Leadership Positions</option>
                        <option value="Anugerah Khas">Anugerah Khas / Special Awards</option>
                        <option value="NILAM">NILAM Reading Program</option>
                        <option value="TIMSS & PISA">TIMSS & PISA</option>
                        <option value="Tugas-Tugas Khas">Tugas-Tugas Khas / Special Tasks</option>
                    </select>
                </div>

                <div id="resubmitExtraDynamic"></div>
            </div>

            <div class="form-group" style="margin-bottom: 16px;">
                <label style="display: block; font-size: 12px; font-weight: 700; color: #050A58; margin-bottom: 4px;">
                    <i class="fa-solid fa-file-arrow-up"></i> Certificate File (Optional if unchanged):
                </label>
                <input type="file" name="certFile" accept=".pdf,.png,.jpg,.jpeg" style="font-size: 12px;">
                <div id="currentCertStatus" style="font-size: 11px; color: #64748B; margin-top: 4px;"></div>
            </div>

            <div class="modal-actions">
                <button type="button" class="btn-cancel" onclick="closeResubmitModal()">Cancel</button>
                <button type="submit" class="upload-btn-submit">
                    <i class="fa-solid fa-paper-plane"></i> Submit Resubmission
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function filterCategory(cat, btn) {
    document.querySelectorAll('#categoryFilters .filter-pill').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    applyFilters();
}

function filterStatus(status, btn) {
    document.querySelectorAll('#statusFilters .filter-pill').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    applyFilters();
}

function applyFilters() {
    const activeCat = document.querySelector('#categoryFilters .filter-pill.active')?.textContent.trim().toLowerCase() || 'all';
    const activeStatus = document.querySelector('#statusFilters .filter-pill.active')?.textContent.trim().toLowerCase() || 'all';

    const cards = document.querySelectorAll('.submission-card');
    cards.forEach(card => {
        const cCat = card.getAttribute('data-category');
        const cStatus = card.getAttribute('data-status');

        let catMatch = false;
        if (activeCat === 'all') catMatch = true;
        else if (activeCat.includes('club') && cCat === 'club') catMatch = true;
        else if (activeCat.includes('uniform') && cCat === 'uniform_body') catMatch = true;
        else if (activeCat.includes('sport') && cCat === 'sport') catMatch = true;
        else if (activeCat.includes('extra') && cCat === 'extracurricular') catMatch = true;

        let statusMatch = (activeStatus === 'all' || activeStatus === cStatus);

        if (catMatch && statusMatch) {
            card.style.display = 'block';
        } else {
            card.style.display = 'none';
        }
    });
}

function openDetailsModal(data) {
    document.getElementById('modalSourceTitle').textContent = data.source_type + ' SUBMISSION DETAILS';
    document.getElementById('modalCategory').textContent = data.title || '-';
    document.getElementById('modalActivity').textContent = data.details || '-';
    document.getElementById('modalSubDetail').textContent = data.sub_detail || '-';
    document.getElementById('modalLevel').textContent = data.activity_level || '-';
    document.getElementById('modalAchievement').textContent = data.achievement || '-';
    document.getElementById('modalStatus').textContent = (data.verification_status || 'Pending').toUpperCase();
    document.getElementById('modalVerifier').textContent = data.verifier_name || 'Not yet reviewed';
    document.getElementById('modalVerifyDate').textContent = data.verified_date ? data.verified_date : '-';
    document.getElementById('modalVerifyNote').textContent = data.verification_note || 'None';

    const certBox = document.getElementById('modalCertLinkBox');
    if (data.cert_url) {
        certBox.innerHTML = `
            <a href="${data.cert_url}" target="_blank" class="view-btn" style="display: inline-flex; align-items: center; gap: 6px;">
                <i class="fa-solid fa-file-pdf"></i> View Attached Certificate
            </a>
        `;
    } else {
        certBox.innerHTML = `<span style="color: #94A3B8; font-size: 13px;">No certificate attached</span>`;
    }

    document.getElementById('detailsModal').classList.add('active');
}

function closeDetailsModal() {
    document.getElementById('detailsModal').classList.remove('active');
}

function updateResubmitOptions(category, selectedLevel = '', selectedRank = '', eventFormat = 'individual') {
    const levelSelect = document.getElementById('resubmitActivityLevel');
    const rankSelect = document.getElementById('resubmitAchievementRank');

    if (!levelSelect || !rankSelect) return;

    const cocuLevels = ['School', 'District/Zone', 'Division', 'State', 'National', 'International'];
    const isIndividual = eventFormat === 'individual';

    levelSelect.innerHTML = cocuLevels.map(level =>
        `<option value="${level}">${level}</option>`
    ).join('');

    const activeRanks = isIndividual
        ? ['N/A', '1st Place', '2nd Place', '3rd Place', '4th Place', '5th Place']
        : ['N/A', '1st Place', '2nd Place', '3rd Place'];

    rankSelect.innerHTML = activeRanks.map(rank =>
        `<option value="${rank}">${rank}</option>`
    ).join('');

    levelSelect.value = cocuLevels.includes(selectedLevel) ? selectedLevel : 'School';
    rankSelect.value = activeRanks.includes(selectedRank) ? selectedRank : 'N/A';

    if (category === 'Extra-Curricular') {
        levelSelect.value = 'School';
        rankSelect.value = 'N/A';
    }
}

function onCategoryChange() {
    const catSelect = document.getElementById('resubmitCategorySelect');
    const formatGroup = document.getElementById('resubmitFormatGroup');
    const formatSelect = document.getElementById('resubmitEventFormat');
    const standardFields = document.getElementById('resubmitStandardFields');
    const extraFields = document.getElementById('resubmitExtraFields');
    const activityGroup = document.getElementById('resubmitActivityNameGroup');
    const activityInput = document.getElementById('resubmitActivityName');

    if (!catSelect) return;

    if (catSelect.value === 'Extra-Curricular') {
        if (formatGroup) formatGroup.style.display = 'none';
        if (standardFields) standardFields.style.display = 'none';
        if (activityGroup) activityGroup.style.display = 'none';
        if (activityInput) activityInput.required = false;
        if (extraFields) extraFields.style.display = 'block';
        onExtraCategoryChange();
        return;
    }

    if (formatGroup) formatGroup.style.display = 'block';
    if (standardFields) standardFields.style.display = 'block';
    if (activityGroup) activityGroup.style.display = 'block';
    if (activityInput) activityInput.required = true;
    if (extraFields) extraFields.style.display = 'none';

    updateResubmitOptions(
        catSelect.value,
        document.getElementById('resubmitActivityLevel')?.value || 'School',
        document.getElementById('resubmitAchievementRank')?.value || 'N/A',
        formatSelect ? formatSelect.value : 'individual'
    );
}

function onFormatChange() {
    const catSelect = document.getElementById('resubmitCategorySelect');
    const formatSelect = document.getElementById('resubmitEventFormat');

    if (!catSelect || catSelect.value === 'Extra-Curricular') return;

    updateResubmitOptions(
        catSelect.value,
        document.getElementById('resubmitActivityLevel')?.value || 'School',
        document.getElementById('resubmitAchievementRank')?.value || 'N/A',
        formatSelect ? formatSelect.value : 'individual'
    );
}

function normalizeResubmitText(value) {
    return String(value || '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();
}

function guessExtraCategoryValue(category, data) {
    const currentRank = normalizeResubmitText((data.achievement || '') + ' ' + (data.details || ''));
    const currentDetails = normalizeResubmitText(data.details || '');

    if (category === 'Anugerah Khas') {
        if (currentRank.includes('future leaders') || currentRank.includes('mfls')) {
            if (currentRank.includes('tier 2') || currentDetails.includes('tier 2')) return 'MFLS_T2';
            return 'MFLS_T3';
        }
        if (currentRank.includes('silver') || currentDetails.includes('silver')) return 'ARP_PERAK';
        if (currentRank.includes('bronze') || currentDetails.includes('bronze')) return 'ARP_GANGSA';
        if (currentRank.includes('youth award') || currentRank.includes('arp')) return 'ARP_EMAS';
        if (currentRank.includes('king') || currentRank.includes('queen') || currentRank.includes('puteri az zahra')) return 'RAJA_PENGAKAP';
        if (currentRank.includes('national') || currentRank.includes('kebangsaan')) return 'AK_KEBANGSAAN';
        if (currentRank.includes('state') || currentRank.includes('negeri')) return 'AK_NEGERI';
        if (currentRank.includes('district') || currentRank.includes('daerah') || currentRank.includes('zone') || currentRank.includes('zon')) return 'AK_DAERAH';
        if (currentRank.includes('school') || currentRank.includes('sekolah')) return 'AK_SEKOLAH';
        return 'ARP_EMAS';
    }

    if (category === 'TIMSS & PISA') {
        if (currentRank.includes('excellent')) return 'International Level - Excellent';
        if (currentRank.includes('national')) return 'National Level';
        return 'International Level';
    }

    if (category === 'Tugas-Tugas Khas') {
        if (currentRank.includes('national level performance')) return 'National Level Performance';
        if (currentRank.includes('state level parade')) return 'State Level Parade';
        if (currentRank.includes('volunteer')) return 'Volunteer - Local International Event';
        if (currentRank.includes('audience') || currentRank.includes('supporters')) return 'Audience/Supporters - Local International Event';
        return 'National Level Performance';
    }

    if (category === 'Perkhidmatan') {
        if (/deputy|timbalan|assistant head (boy|girl|prefect)|penolong ketua murid/.test(currentRank)) return 'DA';
        if (/head boy|head girl|head prefect|ketua murid/.test(currentRank)) return 'H';
        if (currentRank.includes('main management') || currentRank.includes('pengurusan utama')) return 'MM';
        if (/assistant hostel|assistant dorm|resource centre|library prefect|assistant prs/.test(currentRank)) return 'PKA';
        if (/sub committee|room leader|assistant class monitor/.test(currentRank)) return 'AJKK';
        if (/main service committee|secretary|treasurer|class monitor|bureau head/.test(currentRank)) return 'AJKU';
        return 'H';
    }

    return '';
}

function parseNilamBooks(details) {
    const match = String(details || '').match(/Books:\s*(\d+)/i);
    return match ? match[1] : '';
}

function parseNilamStar(details, achievement) {
    const detailMatch = String(details || '').match(/Star:\s*([1-5])/i);
    if (detailMatch) return detailMatch[1];

    const achievementMatch = String(achievement || '').match(/([1-5])\s*Star/i);
    return achievementMatch ? achievementMatch[1] : '1';
}

function renderExtraFields(category, data = {}) {
    const container = document.getElementById('resubmitExtraDynamic');
    if (!container) return;

    const currentLevel = data.activity_level || 'School';
    const currentRank = data.achievement || '';
    const currentDetails = data.details || '';

    if (category === 'Perkhidmatan') {
        const selected = guessExtraCategoryValue(category, data);
        container.innerHTML = `
            <div class="form-group" style="margin-bottom: 16px;">
                <label style="display:block;font-size:12px;font-weight:700;color:#050A58;margin-bottom:4px;">
                    <i class="fa-solid fa-user-tie"></i> Service Position:
                </label>
                <select name="extra_value" id="resubmitExtraValue" required style="width:100%;padding:8px 10px;border:1px solid #CBD5E1;border-radius:6px;font-size:12px;color:#1E293B;background:#FFFFFF;">
                    <option value="H" ${selected === 'H' ? 'selected' : ''}>Head Prefect / Ketua Murid</option>
                    <option value="DA" ${selected === 'DA' ? 'selected' : ''}>Deputy / Assistant Head Prefect</option>
                    <option value="MM" ${selected === 'MM' ? 'selected' : ''}>Main Management / Pengurusan Utama</option>
                    <option value="PKA" ${selected === 'PKA' ? 'selected' : ''}>Assistant Dorm Head / Library Prefect / Assistant PRS Head</option>
                    <option value="AJKU" ${selected === 'AJKU' ? 'selected' : ''}>Main Service Committee / Secretary / Treasurer / Bureau Head / Class Monitor</option>
                    <option value="AJKK" ${selected === 'AJKK' ? 'selected' : ''}>Sub-Committee / Room Leader / Assistant Class Monitor / Assistant Room Leader</option>
                </select>
            </div>
        `;
        return;
    }

    if (category === 'Anugerah Khas') {
        const selected = guessExtraCategoryValue(category, data);
        container.innerHTML = `
            <div class="form-group" style="margin-bottom: 16px;">
                <label style="display:block;font-size:12px;font-weight:700;color:#050A58;margin-bottom:4px;">
                    <i class="fa-solid fa-award"></i> Special Award:
                </label>
                <select name="extra_value" id="resubmitExtraValue" required style="width:100%;padding:8px 10px;border:1px solid #CBD5E1;border-radius:6px;font-size:12px;color:#1E293B;background:#FFFFFF;">
                    <option value="ARP_EMAS" ${selected === 'ARP_EMAS' ? 'selected' : ''}>National Youth Award (ARP) - Gold</option>
                    <option value="ARP_PERAK" ${selected === 'ARP_PERAK' ? 'selected' : ''}>National Youth Award (ARP) - Silver</option>
                    <option value="ARP_GANGSA" ${selected === 'ARP_GANGSA' ? 'selected' : ''}>National Youth Award (ARP) - Bronze</option>
                    <option value="MFLS_T3" ${selected === 'MFLS_T3' ? 'selected' : ''}>Malaysia Future Leaders School (MFLS) - Tier 3</option>
                    <option value="MFLS_T2" ${selected === 'MFLS_T2' ? 'selected' : ''}>Malaysia Future Leaders School (MFLS) - Tier 2</option>
                    <option value="RAJA_PENGAKAP" ${selected === 'RAJA_PENGAKAP' ? 'selected' : ''}>King's Scout / Queen's Guide / Puteri Az-Zahra</option>
                    <option value="AK_KEBANGSAAN" ${selected === 'AK_KEBANGSAAN' ? 'selected' : ''}>Special Co-Curricular & Sports Award - National</option>
                    <option value="AK_NEGERI" ${selected === 'AK_NEGERI' ? 'selected' : ''}>Special Co-Curricular & Sports Award - State</option>
                    <option value="AK_DAERAH" ${selected === 'AK_DAERAH' ? 'selected' : ''}>Special Co-Curricular & Sports Award - District / Zone</option>
                    <option value="AK_SEKOLAH" ${selected === 'AK_SEKOLAH' ? 'selected' : ''}>Special Co-Curricular & Sports Award - School</option>
                </select>
            </div>
        `;
        return;
    }

    if (category === 'NILAM') {
        const selectedStar = parseNilamStar(currentDetails, currentRank);
        const selectedBooks = parseNilamBooks(currentDetails);
        container.innerHTML = `
            <div class="form-group" style="margin-bottom: 12px;">
                <label style="display:block;font-size:12px;font-weight:700;color:#050A58;margin-bottom:4px;">
                    <i class="fa-solid fa-signal"></i> NILAM Level:
                </label>
                <select name="extra_level" required style="width:100%;padding:8px 10px;border:1px solid #CBD5E1;border-radius:6px;font-size:12px;color:#1E293B;background:#FFFFFF;">
                    <option value="School" ${currentLevel === 'School' ? 'selected' : ''}>School</option>
                    <option value="District/Zone" ${currentLevel === 'District/Zone' ? 'selected' : ''}>District / Zone</option>
                    <option value="State" ${currentLevel === 'State' ? 'selected' : ''}>State</option>
                    <option value="National" ${currentLevel === 'National' ? 'selected' : ''}>National</option>
                </select>
            </div>
            <div class="form-group" style="margin-bottom: 12px;">
                <label style="display:block;font-size:12px;font-weight:700;color:#050A58;margin-bottom:4px;">
                    <i class="fa-solid fa-star"></i> NILAM Star Level:
                </label>
                <select name="extra_star" required style="width:100%;padding:8px 10px;border:1px solid #CBD5E1;border-radius:6px;font-size:12px;color:#1E293B;background:#FFFFFF;">
                    <option value="1" ${selectedStar === '1' ? 'selected' : ''}>1 Star</option>
                    <option value="2" ${selectedStar === '2' ? 'selected' : ''}>2 Stars</option>
                    <option value="3" ${selectedStar === '3' ? 'selected' : ''}>3 Stars</option>
                    <option value="4" ${selectedStar === '4' ? 'selected' : ''}>4 Stars</option>
                    <option value="5" ${selectedStar === '5' ? 'selected' : ''}>5 Stars</option>
                </select>
            </div>
            <div class="form-group" style="margin-bottom: 16px;">
                <label style="display:block;font-size:12px;font-weight:700;color:#050A58;margin-bottom:4px;">
                    <i class="fa-solid fa-book"></i> Number of Books:
                </label>
                <input type="number" name="extra_books" min="0" step="1" value="${selectedBooks}" required style="width:100%;padding:8px 10px;border:1px solid #CBD5E1;border-radius:6px;font-size:12px;color:#1E293B;background:#FFFFFF;">
            </div>
        `;
        return;
    }

    if (category === 'TIMSS & PISA') {
        const selected = ['International Level - Excellent', 'International Level', 'National Level'].includes(currentRank)
            ? currentRank
            : 'International Level - Excellent';
        container.innerHTML = `
            <div class="form-group" style="margin-bottom: 16px;">
                <label style="display:block;font-size:12px;font-weight:700;color:#050A58;margin-bottom:4px;">
                    <i class="fa-solid fa-flask"></i> TIMSS / PISA Result:
                </label>
                <select name="extra_value" id="resubmitExtraValue" required style="width:100%;padding:8px 10px;border:1px solid #CBD5E1;border-radius:6px;font-size:12px;color:#1E293B;background:#FFFFFF;">
                    <option value="International Level - Excellent" ${selected === 'International Level - Excellent' ? 'selected' : ''}>International Level - Excellent</option>
                    <option value="International Level" ${selected === 'International Level' ? 'selected' : ''}>International Level</option>
                    <option value="National Level" ${selected === 'National Level' ? 'selected' : ''}>National Level</option>
                </select>
            </div>
        `;
        return;
    }

    if (category === 'Tugas-Tugas Khas') {
        const validTasks = [
            'National Level Performance',
            'State Level Parade',
            'Volunteer - Local International Event',
            'Audience/Supporters - Local International Event'
        ];
        const selected = validTasks.includes(currentRank) ? currentRank : validTasks[0];
        container.innerHTML = `
            <div class="form-group" style="margin-bottom: 16px;">
                <label style="display:block;font-size:12px;font-weight:700;color:#050A58;margin-bottom:4px;">
                    <i class="fa-solid fa-flag"></i> Special Task:
                </label>
                <select name="extra_value" id="resubmitExtraValue" required style="width:100%;padding:8px 10px;border:1px solid #CBD5E1;border-radius:6px;font-size:12px;color:#1E293B;background:#FFFFFF;">
                    <option value="National Level Performance" ${selected === 'National Level Performance' ? 'selected' : ''}>National Level Performance</option>
                    <option value="State Level Parade" ${selected === 'State Level Parade' ? 'selected' : ''}>State Level Parade</option>
                    <option value="Volunteer - Local International Event" ${selected === 'Volunteer - Local International Event' ? 'selected' : ''}>Volunteer - Local International Event</option>
                    <option value="Audience/Supporters - Local International Event" ${selected === 'Audience/Supporters - Local International Event' ? 'selected' : ''}>Audience / Supporters - Local International Event</option>
                </select>
            </div>
        `;
    }
}

function onExtraCategoryChange() {
    const categorySelect = document.getElementById('resubmitExtraCategory');
    if (!categorySelect) return;

    renderExtraFields(categorySelect.value, window.resubmitExtraData || {});
}

function openResubmitModal(data) {
    document.getElementById('resubmitSourceType').value = data.source_type || '';
    document.getElementById('resubmitItemId').value = data.item_id || '';
    document.getElementById('resubmitParticipationId').value = data.participation_id || '';
    document.getElementById('resubmitParticipationType').value = data.kategori_penyerahan || 'I';

    document.getElementById('resubmitModalSourceTitle').textContent = 'Check the details below, correct what was rejected and resubmit for review';
    document.getElementById('resubmitActivityName').value = data.details || '';

    const catSelect = document.getElementById('resubmitCategorySelect');
    let activeCat = 'Club';

    if (data.source_type === 'EXTRACURRICULUM') {
        activeCat = 'Extra-Curricular';
    } else {
        const t = (data.title || '').toLowerCase();
        if (t.includes('club') || t.includes('kelab') || t.includes('kp')) activeCat = 'Club';
        else if (t.includes('uniform') || t.includes('pbb') || t.includes('body')) activeCat = 'Uniform Body';
        else if (t.includes('sport') || t.includes('sukan') || t.includes('sp')) activeCat = 'Sport';
    }

    if (catSelect) {
        catSelect.value = activeCat;
        Array.from(catSelect.options).forEach(function (opt) { opt.disabled = (opt.value !== activeCat); });
    }

    window.resubmitExtraData = data;

    const formatGroup = document.getElementById('resubmitFormatGroup');
    const formatSelect = document.getElementById('resubmitEventFormat');
    const activityGroup = document.getElementById('resubmitActivityNameGroup');
    const activityInput = document.getElementById('resubmitActivityName');
    const standardFields = document.getElementById('resubmitStandardFields');
    const extraFields = document.getElementById('resubmitExtraFields');

    if (data.source_type === 'EXTRACURRICULUM') {
        if (formatGroup) formatGroup.style.display = 'none';
        if (activityGroup) activityGroup.style.display = 'none';
        if (activityInput) activityInput.required = false;
        if (standardFields) standardFields.style.display = 'none';
        if (extraFields) extraFields.style.display = 'block';

        const extraCategory = document.getElementById('resubmitExtraCategory');
        const allowedExtraCategories = ['Perkhidmatan', 'Anugerah Khas', 'NILAM', 'TIMSS & PISA', 'Tugas-Tugas Khas'];
        const isServiceRole = ['SERVICE', 'School Role'].includes(data.sub_detail);
        const existingCategory = isServiceRole ? 'Perkhidmatan' : (allowedExtraCategories.includes(data.sub_detail) ? data.sub_detail : 'Anugerah Khas');
        if (extraCategory) extraCategory.value = existingCategory;
        renderExtraFields(existingCategory, data);
    } else {
        if (formatGroup) formatGroup.style.display = 'block';
        if (activityGroup) activityGroup.style.display = 'block';
        if (activityInput) activityInput.required = true;
        if (standardFields) standardFields.style.display = 'block';
        if (extraFields) extraFields.style.display = 'none';

        const initialRank = (data.achievement && data.achievement !== 'N/A') ? data.achievement : 'N/A';
        const defaultFormat = 'individual';
        if (formatSelect) formatSelect.value = defaultFormat;

        updateResubmitOptions(
            activeCat,
            data.activity_level || 'School',
            initialRank,
            defaultFormat
        );
    }

    const noteText = data.verification_note && data.verification_note.trim() !== ''
        ? data.verification_note
        : 'No specific rejection note provided by teacher.';
    document.getElementById('resubmitRejectNoteText').textContent = noteText;

    const currentCertStatus = document.getElementById('currentCertStatus');
    if (data.cert_url) {
        currentCertStatus.innerHTML = `Current file: <strong>${data.cert_url.split('/').pop()}</strong>. Choose a file to replace it.`;
    } else {
        currentCertStatus.innerHTML = `No certificate was previously attached. You can upload one now.`;
    }

    document.getElementById('resubmitModal').classList.add('active');
}

function closeResubmitModal() {
    document.getElementById('resubmitModal').classList.remove('active');
}

document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        closeDetailsModal();
        closeResubmitModal();
    }
});

window.onclick = function(event) {
    const detailsModal = document.getElementById('detailsModal');
    const resubmitModal = document.getElementById('resubmitModal');
    if (event.target === detailsModal) closeDetailsModal();
    if (event.target === resubmitModal) closeResubmitModal();
}
</script>
</body>
</html>