<?php
// 1. Authentication Check
if (!isset($_SESSION['username']) || strtolower((string)($_SESSION['role'] ?? '')) !== 'student') {
    header('Location: login.php');
    exit;
}

$username = $_SESSION['username'];
$userRole = $_SESSION['role'];

// Use current year unless a specific year is provided
$academicYear = (int)($_GET['year'] ?? date('Y'));

$message = '';
$messageType = '';

// 2. Fetch Student & Institution Info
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
    die("Failed to prepare student query: " . $conn->error);
}

mysqli_stmt_bind_param($stmt, "s", $username);
mysqli_stmt_execute($stmt);

$student_result = mysqli_stmt_get_result($stmt);
$student = mysqli_fetch_assoc($student_result);
mysqli_stmt_close($stmt);

if (!$student) {
    die("Student record not found.");
}

$matrixNumber = $student['matrix_number'];
$studentName  = $student['student_name'];
$institution  = $student['school_name'] ?? $student['school_code'];

// 3. Fetch Assigned Class
$stmtClass = $conn->prepare("
    SELECT 
        cl.class_name,
        cl.form_level
    FROM STUDENT_CLASS sc
    INNER JOIN CLASS_ASSIGNED ca 
        ON ca.assign_id = sc.assign_id
    INNER JOIN CLASS cl 
        ON cl.class_id = ca.class_id
    WHERE sc.matrix_number = ?
      AND ca.academic_year = ?
    LIMIT 1
");

if (!$stmtClass) {
    die("Failed to prepare class query: " . $conn->error);
}

$stmtClass->bind_param("si", $matrixNumber, $academicYear);
$stmtClass->execute();

$classRow  = $stmtClass->get_result()->fetch_assoc();
$className = $classRow['class_name'] ?? 'Unassigned Class';
$stmtClass->close();

// 4. Fetch Assigned Cocurriculum Activities & Calculate Registration Flags
$stmtCocu = $conn->prepare("
    SELECT 
        cocurriculum_id,
        category,
        activity_name,
        position_title,
        position_score,
        verification_status,
        verification_note,
        position_verification_status,
        position_verification_note
    FROM COCURRICULUM
    WHERE matrix_number = ?
      AND academic_year = ?
    ORDER BY (verification_status = 'Approved') DESC, cocurriculum_id DESC
");

if (!$stmtCocu) {
    die("Failed to prepare cocurriculum query: " . $conn->error);
}

$stmtCocu->bind_param("si", $matrixNumber, $academicYear);
$stmtCocu->execute();
$resCocu = $stmtCocu->get_result();

$assigned = [
    'Club'         => null,
    'Uniform Body' => null,
    'Sport'        => null
];

$registeredCount   = 0;
$hasPositionCount  = 0;
$pendingCount      = 0;

while ($row = $resCocu->fetch_assoc()) {
    if (array_key_exists($row['category'], $assigned) && $assigned[$row['category']] === null) {
        $assigned[$row['category']] = $row;
        $registeredCount++;

        $hasPos = trim((string)($row['position_title'] ?? '')) !== '';
        if ($hasPos) {
            $hasPositionCount++;
        }

        // Domain registration & position only use Pending / Approved
        $activityStatus = $row['verification_status'] ?? 'Pending';
        $positionStatus = $hasPos ? ($row['position_verification_status'] ?? 'Pending') : null;

        if ($activityStatus === 'Pending' || $positionStatus === 'Pending') {
            $pendingCount++;
        }
    }
}
$stmtCocu->close();

// Global Registration Access Flags
$hasRegisteredAll = ($registeredCount >= 3);  // Student registered all 3 domains
$hasAllPositions  = ($hasPositionCount >= 3); // Positions assigned across all 3 domains

// Count how many domains have both activity and position approved by the teacher
$approvedCount = 0;
foreach ($assigned as $domainData) {
    if (
        isset($domainData['verification_status']) && $domainData['verification_status'] === 'Approved'
        && isset($domainData['position_verification_status']) && $domainData['position_verification_status'] === 'Approved'
    ) {
        $approvedCount++;
    }
}

$isFullyApproved   = ($hasRegisteredAll && $hasAllPositions && $approvedCount >= 3);
$isPendingApproval = ($hasRegisteredAll && $hasAllPositions && !$isFullyApproved);

// Form and attendance views unlock once all 3 domains are registered with a position
$canAccessFormsAndAttendance = ($hasRegisteredAll && $hasAllPositions);

// 5. Check if Extra-Curricular Service position is already recorded
$stmtPerkh = $conn->prepare("
    SELECT 
        extra_score_id,
        description,
        extra_score,
        verification_status,
        verification_note
    FROM EXTRACURRICULUM
    WHERE matrix_number = ?
      AND academic_year = ?
      AND element_type IN ('SERVICE', 'School Role', 'Perkhidmatan')
    LIMIT 1
");

if (!$stmtPerkh) {
    die("Failed to prepare extracurricular query: " . $conn->error);
}

$stmtPerkh->bind_param("si", $matrixNumber, $academicYear);
$stmtPerkh->execute();
$existingPerkhidmatan = $stmtPerkh->get_result()->fetch_assoc();
$stmtPerkh->close();