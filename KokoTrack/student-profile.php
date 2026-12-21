<?php
session_start();
require_once 'db_conn.php';

$currentPage = basename($_SERVER['PHP_SELF']);
$pageTitle = 'PROFILE';

// Security check
if (!isset($_SESSION['username']) || strtolower((string)($_SESSION['role'] ?? '')) !== 'student') {
    header("Location: login.php");
    exit();
}

$username = $_SESSION['username'];

// Handle Profile Update Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_profile') {
    $student_phone   = trim($_POST['student_phone'] ?? '');
    $email_address   = trim($_POST['email_address'] ?? '');
    $emergency_name  = trim($_POST['emergency_ctc_name'] ?? '');
    $emergency_phone = trim($_POST['emergency_ctc_phone'] ?? '');

    if ($email_address !== '' && !filter_var($email_address, FILTER_VALIDATE_EMAIL)) {
        $_SESSION['updateError'] = "Please enter a valid email address.";
        header("Location: student-profile.php");
        exit();
    }

    mysqli_begin_transaction($conn);

    try {
        // Update STUDENT table
        $update_student = "
            UPDATE STUDENT 
            SET student_phone = ?, 
                emergency_ctc_name = ?, 
                emergency_ctc_phone = ? 
            WHERE username = ?
        ";
        $up_stmt1 = mysqli_prepare($conn, $update_student);
        mysqli_stmt_bind_param($up_stmt1, "ssss", $student_phone, $emergency_name, $emergency_phone, $username);
        mysqli_stmt_execute($up_stmt1);
        mysqli_stmt_close($up_stmt1);

        // Update USER table for email address
        $update_user = "UPDATE USER SET email_address = ? WHERE username = ?";
        $up_stmt2 = mysqli_prepare($conn, $update_user);
        mysqli_stmt_bind_param($up_stmt2, "ss", $email_address, $username);
        mysqli_stmt_execute($up_stmt2);
        mysqli_stmt_close($up_stmt2);

        mysqli_commit($conn);
        $_SESSION['updateMessage'] = "Profile updated successfully!";
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        $_SESSION['updateError'] = "Failed to update profile. Please try again.";
    }

    header("Location: student-profile.php");
    exit();
}

$updateMessage = $_SESSION['updateMessage'] ?? '';
$updateError   = $_SESSION['updateError'] ?? '';
unset($_SESSION['updateMessage'], $_SESSION['updateError']);

// 1. Query student profile with user and class information FIRST
$query = "
    SELECT
        s.matrix_number, 
        s.student_name, 
        s.student_ic, 
        s.student_dob,
        s.student_gender, 
        s.student_phone, 
        s.emergency_ctc_name, 
        s.emergency_ctc_phone,
        s.username, 
        u.email_address,
        sch.school_name, 
        c.class_name, 
        t.teacher_name AS class_teacher,
        ca.academic_year,
        u.role
    FROM STUDENT s
    JOIN USER u ON s.username = u.username
    JOIN SCHOOL sch ON s.school_code = sch.school_code
    LEFT JOIN STUDENT_CLASS sc ON s.matrix_number = sc.matrix_number
    LEFT JOIN CLASS_ASSIGNED ca ON sc.assign_id = ca.assign_id
    LEFT JOIN CLASS c ON ca.class_id = c.class_id
    LEFT JOIN TEACHER t ON ca.staff_id = t.staff_id
    WHERE s.username = ?
    ORDER BY ca.academic_year DESC
    LIMIT 1
";

$stmt = mysqli_prepare($conn, $query);
mysqli_stmt_bind_param($stmt, "s", $username);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$student = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

if (!$student) {
    die("Student record not found.");
}

$studentName    = $student['student_name'];
$className      = $student['class_name'] ?? 'Unassigned';
$institution    = $student['school_name'] ?? 'SEKOLAH MENENGAH';
$academicYear   = (int)($_GET['year'] ?? $student['academic_year'] ?? date('Y'));
$userRole       = $student['role'] ?? 'student';
$avatar_initial = strtoupper(substr($student['student_name'], 0, 1));
$formattedDob   = !empty($student['student_dob']) ? date('d F Y', strtotime($student['student_dob'])) : '-';

// 2. Fetch Core 3 Domains from COCURRICULUM
$cocu_query = "
    SELECT category, activity_name, position_title 
    FROM COCURRICULUM 
    WHERE matrix_number = ? AND academic_year = ?
    ORDER BY (verification_status = 'Approved') DESC, cocurriculum_id DESC
";
$cocu_stmt = mysqli_prepare($conn, $cocu_query);
mysqli_stmt_bind_param($cocu_stmt, "si", $student['matrix_number'], $academicYear);
mysqli_stmt_execute($cocu_stmt);
$cocu_results = mysqli_stmt_get_result($cocu_stmt)->fetch_all(MYSQLI_ASSOC);
mysqli_stmt_close($cocu_stmt);

$domains = [
    'Club'         => null,
    'Uniform Body' => null,
    'Sport'        => null
];
foreach ($cocu_results as $row) {
    if (array_key_exists($row['category'], $domains) && $domains[$row['category']] === null) {
        $domains[$row['category']] = $row;
    }
}

// 3. Fetch Extracurricular Service Position (if present)
$extra_query = "
    SELECT element_type, description, extra_level, extra_rank 
    FROM EXTRACURRICULUM 
    WHERE matrix_number = ? AND academic_year = ? AND LOWER(element_type) IN ('service', 'school role', 'perkhidmatan')
    LIMIT 1
";
$extra_stmt = mysqli_prepare($conn, $extra_query);
mysqli_stmt_bind_param($extra_stmt, "si", $student['matrix_number'], $academicYear);
mysqli_stmt_execute($extra_stmt);
$service_position = mysqli_fetch_assoc(mysqli_stmt_get_result($extra_stmt));
mysqli_stmt_close($extra_stmt);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KokoTrack - Student Profile</title>
    <link rel="stylesheet" href="css/student-profile.css">
    <link rel="stylesheet" href="css/layout.css">
    <link rel="stylesheet" href="css/ui.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
</head>

<body>
    <div class="dashboard-layout">

        <!-- SIDEBAR -->
        <?php include "includes/sidebar.php" ?>

        <!-- MAIN CONTENT AND TOP BAR-->
        <main class="main-content" id="mainContent">
            <?php include "includes/topbar.php" ?>

            <div class="profile-content">
                <div class="page-heading">
                    <div>
                        <h1>My Profile</h1>
                        <p>View and manage your personal and academic information.</p>
                    </div>
                </div>

                <?php if ($updateMessage): ?>
                    <div class="alert alert-success"><?= htmlspecialchars($updateMessage) ?></div>
                <?php endif; ?>
                <?php if ($updateError): ?>
                    <div class="alert alert-danger"><?= htmlspecialchars($updateError) ?></div>
                <?php endif; ?>

                <!-- PROFILE HEADER CARD -->
                <div class="profile-header-card">
                    <div class="avatar-circle">
                        <?= $avatar_initial ?>
                    </div>
                    <div class="student-header-info">
                        <h2><?= htmlspecialchars($student['student_name']) ?></h2>
                        <p>
                            MATRIX NO: <strong><?= htmlspecialchars($student['matrix_number']) ?></strong>
                            &nbsp;|&nbsp;
                            USERNAME: <strong><?= htmlspecialchars($student['username']) ?></strong>
                        </p>
                    </div>
                </div>

                <!-- PROFILE FORM -->
                <form id="profileForm" method="POST" action="student-profile.php">
                    <input type="hidden" name="action" value="update_profile">

                    <div class="profile-grid">
                        <!-- PERSONAL INFORMATION -->
                        <div class="profile-card">
                            <div class="card-title"><span><i class="fa-solid fa-user"></i></span> PERSONAL INFORMATION</div>  
                            <div class="details-grid">
                                <div class="detail-item">
                                    <span class="detail-label">STUDENT NAME</span>
                                    <input type="text" class="detail-value non-editable" value="<?= htmlspecialchars($student['student_name']) ?>" readonly tabindex="-1">
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">STUDENT IC</span>
                                    <input type="text" class="detail-value non-editable" value="<?= htmlspecialchars($student['student_ic']) ?>" readonly tabindex="-1">
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">DATE OF BIRTH</span>
                                    <input type="text" class="detail-value non-editable" value="<?= htmlspecialchars($formattedDob) ?>" readonly tabindex="-1">
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">GENDER</span>
                                    <input type="text" class="detail-value non-editable" value="<?= strtoupper(htmlspecialchars($student['student_gender'])) ?>" readonly tabindex="-1">
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">EMAIL ADDRESS</span>
                                    <input type="email" name="email_address" id="email_address" class="detail-value highlight editable-field" value="<?= htmlspecialchars($student['email_address'] ?? '') ?>" readonly required>
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">STUDENT PHONE</span>
                                    <input type="text" name="student_phone" id="student_phone" class="detail-value highlight editable-field" value="<?= htmlspecialchars($student['student_phone'] ?? '') ?>" readonly required>
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">MATRIX NUMBER</span>
                                    <input type="text" class="detail-value non-editable" value="<?= htmlspecialchars($student['matrix_number']) ?>" readonly tabindex="-1">
                                </div>
                            </div>
                        </div>

                        <!-- ACADEMIC & CLASS INFORMATION -->
                        <div class="profile-card">
                            <div class="card-title"><span><i class="fa-solid fa-school"></i></span> ACADEMIC &amp; CLASS INFORMATION</div>
                            <div class="details-grid">
                                <div class="detail-item">
                                    <span class="detail-label">CLASS NAME</span>
                                    <input type="text" class="detail-value non-editable" value="<?= htmlspecialchars($student['class_name'] ?? 'Unassigned') ?>" readonly tabindex="-1">
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">CLASS TEACHER</span>
                                    <input type="text" class="detail-value non-editable" value="<?= htmlspecialchars($student['class_teacher'] ?? 'Unassigned') ?>" readonly tabindex="-1">
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">SYSTEM USERNAME</span>
                                    <input type="text" class="detail-value non-editable" value="<?= htmlspecialchars($student['username']) ?>" readonly tabindex="-1">
                                </div>
                            </div>
                        </div>

                        <!-- CO-CURRICULAR & EXTRACURRICULAR ACTIVITIES -->
                        <div class="profile-card">
                            <div class="card-title"><span><i class="fa-solid fa-trophy"></i></span> CO-CURRICULAR ACTIVITIES</div>
                            <div class="details-grid">
                                <div class="detail-item">
                                    <span class="detail-label">CLUB / PERSATUAN</span>
                                    <input type="text" class="detail-value non-editable" 
                                           value="<?= htmlspecialchars($domains['Club']['activity_name'] ?? 'Not Registered') ?><?= !empty($domains['Club']['position_title']) ? ' (' . htmlspecialchars($domains['Club']['position_title']) . ')' : '' ?>" 
                                           readonly tabindex="-1">
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">UNIFORM BODY</span>
                                    <input type="text" class="detail-value non-editable" 
                                           value="<?= htmlspecialchars($domains['Uniform Body']['activity_name'] ?? 'Not Registered') ?><?= !empty($domains['Uniform Body']['position_title']) ? ' (' . htmlspecialchars($domains['Uniform Body']['position_title']) . ')' : '' ?>" 
                                           readonly tabindex="-1">
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">SPORTS & GAMES</span>
                                    <input type="text" class="detail-value non-editable" 
                                           value="<?= htmlspecialchars($domains['Sport']['activity_name'] ?? 'Not Registered') ?><?= !empty($domains['Sport']['position_title']) ? ' (' . htmlspecialchars($domains['Sport']['position_title']) . ')' : '' ?>" 
                                           readonly tabindex="-1">
                                </div>
                                <?php if ($service_position): ?>
                                <div class="detail-item">
                                    <span class="detail-label">SERVICE POSITION (EXTRACURRICULAR)</span>
                                    <input type="text" class="detail-value non-editable" 
                                           value="<?= htmlspecialchars($service_position['description'] ?? $service_position['element_type']) ?><?= !empty($service_position['extra_rank']) ? ' - ' . htmlspecialchars($service_position['extra_rank']) : '' ?>" 
                                           readonly tabindex="-1">
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- EMERGENCY CONTACT -->
                        <div class="profile-card">
                            <div class="card-title"><span><i class="fa-solid fa-phone"></i></span> EMERGENCY CONTACT</div>
                            <div class="details-grid">
                                <div class="detail-item">
                                    <span class="detail-label">GUARDIAN NAME</span>
                                    <input type="text" name="emergency_ctc_name" id="emergency_ctc_name" class="detail-value editable-field" value="<?= htmlspecialchars($student['emergency_ctc_name'] ?? '') ?>" readonly required>
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">GUARDIAN PHONE</span>
                                    <input type="text" name="emergency_ctc_phone" id="emergency_ctc_phone" class="detail-value highlight editable-field" value="<?= htmlspecialchars($student['emergency_ctc_phone'] ?? '') ?>" readonly required>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="profile-actions">
                        <button type="button" id="cancelBtn" class="cancel-btn" style="display: none;">
                            CANCEL
                        </button>
                        <button type="button" id="actionBtn" class="login-button">
                            UPDATE PROFILE
                        </button>
                    </div>
                </form>

                <footer class="footer">
                    © <?= date('Y') ?> KokoTrack | Student Profile Management
                </footer>
            </div>
        </main>
    </div>

    <script>
        const menuButton = document.getElementById("menuButton");
        const sidebar = document.getElementById("sidebar");
        const mainContent = document.getElementById("mainContent");

        if (menuButton) {
            menuButton.addEventListener("click", function () {
                sidebar.classList.toggle("collapsed");
                mainContent.classList.toggle("expanded");
            });
        }

        const actionBtn = document.getElementById("actionBtn");
        const cancelBtn = document.getElementById("cancelBtn");
        const profileForm = document.getElementById("profileForm");
        const editableInputs = document.querySelectorAll(".editable-field");
        const nonEditableInputs = document.querySelectorAll(".non-editable");
        let isEditing = false;

        actionBtn.addEventListener("click", function (e) {
            if (!isEditing) {
                e.preventDefault();
                isEditing = true;

                editableInputs.forEach(input => {
                    input.removeAttribute("readonly");
                    input.classList.add("editing-active");
                });

                nonEditableInputs.forEach(input => {
                    input.classList.add("dimmed");
                });

                actionBtn.textContent = "SUBMIT";
                cancelBtn.style.display = "inline-block";
                document.getElementById("email_address").focus();
            } else {
                profileForm.submit();
            }
        });

        cancelBtn.addEventListener("click", function () {
            isEditing = false;

            editableInputs.forEach(input => {
                input.setAttribute("readonly", true);
                input.classList.remove("editing-active");
            });

            nonEditableInputs.forEach(input => {
                input.classList.remove("dimmed");
            });

            actionBtn.textContent = "UPDATE PROFILE";
            cancelBtn.style.display = "none";
        });
    </script>
</body>
</html>