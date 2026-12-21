<?php

session_start();

require_once dirname(__DIR__) . '/db_conn.php';
require_once dirname(__DIR__) . '/includes/pajsk_calculator.php';

header('Content-Type: application/json');

if (!isset($_SESSION['username'])) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'error'   => 'Please log in first.'
    ]);
    exit();
}

$academicYear = (int)($_REQUEST['academic_year'] ?? date('Y'));

// Teachers only work on the CURRENT academic year and on students of their own school
$isTeacher     = (($_SESSION['role'] ?? '') !== 'student');
$teacherSchool = null;
if ($isTeacher) {
    if ($academicYear !== (int)date('Y')) {
        http_response_code(403);
        echo json_encode([
            'success' => false,
            'error'   => 'Teachers can only recalculate the current academic year.'
        ]);
        exit();
    }
    $stmtT = $conn->prepare("SELECT school_code FROM TEACHER WHERE username = ? LIMIT 1");
    $stmtT->bind_param("s", $_SESSION['username']);
    $stmtT->execute();
    $teacherSchool = $stmtT->get_result()->fetch_assoc()['school_code'] ?? null;
    $stmtT->close();
    if ($teacherSchool === null) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Teacher record not found.']);
        exit();
    }
}

// The class (form level) is looked up for the requested year only. The old version joined
// every class year and then filtered, so a student with classes in other years but none
// in this year got "Student record not found".
$studentSql = "
    SELECT s.matrix_number, s.student_name, s.school_code,
           (SELECT c.form_level
              FROM STUDENT_CLASS sc
              INNER JOIN CLASS_ASSIGNED ca ON ca.assign_id = sc.assign_id
              INNER JOIN CLASS c ON c.class_id = ca.class_id
             WHERE sc.matrix_number = s.matrix_number
               AND ca.academic_year = ?
             LIMIT 1) AS form_level
    FROM STUDENT s
";

if (($_SESSION['role'] ?? '') === 'student') {
    $stmt = $conn->prepare($studentSql . " WHERE s.username = ? LIMIT 1");
    $stmt->bind_param("is", $academicYear, $_SESSION['username']);
} else {
    $matrixNumber = $_REQUEST['matrix_number'] ?? '';
    if (empty($matrixNumber)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error'   => 'matrix_number parameter is required for teacher recalculation.'
        ]);
        exit();
    }

    $stmt = $conn->prepare($studentSql . " WHERE s.matrix_number = ? LIMIT 1");
    $stmt->bind_param("is", $academicYear, $matrixNumber);
}

$stmt->execute();
$student = $stmt->get_result()->fetch_assoc();

if (!$student || ($isTeacher && $student['school_code'] !== $teacherSchool)) {
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'error'   => 'Student record not found.'
    ]);
    exit();
}

if (!isPAJSKReady($conn, $student['matrix_number'], $academicYear)) {
    // Not all 3 domains are approved: remove any old saved result (and refresh later years' CGPA),
    // so a rejected or unverified record is never left showing as a final result.
    recalculateResultForStudent($conn, $student['matrix_number'], $academicYear);

    echo json_encode([
        'success'       => true,
        'ready'         => false,
        'message'       => 'Result cannot be calculated yet. Club, Uniform Body, and Sport must all be approved.',
        'student'       => $student,
        'academic_year' => $academicYear
    ]);
    exit();
}

try {
    $formLevel = $student['form_level'] ?? getStudentFormLevel($conn, $student['matrix_number'], $academicYear);

    $result = upsertStudentResult(
        $conn,
        $student['matrix_number'],
        $formLevel,
        $academicYear
    );

    echo json_encode([
        'success'       => true,
        'ready'         => true,
        'student'       => $student,
        'academic_year' => $academicYear,
        'result'        => $result
    ], JSON_PRETTY_PRINT);

} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error'   => $e->getMessage()
    ]);
}