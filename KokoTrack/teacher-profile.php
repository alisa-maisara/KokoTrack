<?php
session_start();
require_once 'db_conn.php';

// Authentication & Role Check
if (!isset($_SESSION['username']) || $_SESSION['role'] !== 'teacher') {
    header("Location: login.php");
    exit();
}

$username = $_SESSION['username'];
// Use current year unless a specific year is provided
$academicYear = (int)($_GET['year'] ?? date('Y'));

// Fetch Teacher and School details
$query = "
    SELECT
        t.staff_id, 
        t.teacher_name, 
        t.teacher_gender, 
        t.position, 
        t.institution, 
        t.username, 
        t.school_code,
        u.email_address,
        sch.school_name
    FROM TEACHER t
    JOIN USER u ON t.username = u.username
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
$staffId         = $teacher['staff_id'];
$teacherName     = $teacher['teacher_name']; 
$teacherPosition = $teacher['position'];
$schoolCode      = $teacher['school_code'];

// Avatar initial calculation
$avatar_initial = strtoupper(substr($teacher['teacher_name'], 0, 1));
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KokoTrack - Teacher Profile</title>
    <link rel="stylesheet" href="css/teacher-profile.css">
    <link rel="stylesheet" href="css/layout.css">
    <link rel="stylesheet" href="css/ui.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
</head>

<body>
    <div class="dashboard-layout">

        <!-- SIDEBAR -->
        <?php include "includes/teacher-sidebar.php"; ?>

        <!-- MAIN CONTENT -->
        <main class="main-content" id="mainContent">

            <!-- TOP BAR -->
            <?php $pageTitle = 'PROFILE'; include "includes/teacher-topbar.php"; ?>

            <div class="profile-content">
                <div class="page-heading">
                    <div>
                        <h1>My Profile</h1>
                        <p>View your personal and service information.</p>
                    </div>
                </div>

                <!-- PROFILE HEADER CARD -->
                <div class="profile-header-card">
                    <div class="avatar-circle">
                        <?= $avatar_initial ?>
                    </div>
                    <div class="teacher-header-info">
                        <h2><?= htmlspecialchars($teacher['teacher_name']) ?></h2>
                        <p>
                            STAFF ID: <strong><?= htmlspecialchars($teacher['staff_id']) ?></strong>
                            &nbsp;|&nbsp;
                            USERNAME: <strong><?= htmlspecialchars($teacher['username']) ?></strong>
                        </p>
                    </div>
                </div>

                <!-- PROFILE DETAILS (READ-ONLY DISPLAY) -->
                <div class="profile-grid">

                    <!-- PERSONAL INFORMATION -->
                    <div class="profile-card">
                        <div class="card-title"><span><i class="fa-solid fa-user"></i></span> PERSONAL INFORMATION</div>
                        <div class="details-grid">
                            <div class="detail-item">
                                <span class="detail-label">TEACHER NAME</span>
                                <div class="detail-value highlight"><?= htmlspecialchars($teacher['teacher_name']) ?></div>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">STAFF ID</span>
                                <div class="detail-value"><?= htmlspecialchars($teacher['staff_id']) ?></div>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">EMAIL ADDRESS</span>
                                <div class="detail-value highlight"><?= htmlspecialchars($teacher['email_address'] ?? 'N/A') ?></div>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">GENDER</span>
                                <div class="detail-value"><?= strtoupper(htmlspecialchars($teacher['teacher_gender'])) ?></div>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">USERNAME</span>
                                <div class="detail-value"><?= htmlspecialchars($teacher['username']) ?></div>
                            </div>
                        </div>
                    </div>

                    <!-- SERVICE INFORMATION -->
                    <div class="profile-card">
                        <div class="card-title"><span><i class="fa-solid fa-school"></i></span> SERVICE INFORMATION</div>
                        <div class="details-grid">
                            <div class="detail-item">
                                <span class="detail-label">POSITION</span>
                                <div class="detail-value highlight"><?= htmlspecialchars($teacher['position']) ?></div>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">INSTITUTION</span>
                                <div class="detail-value"><?= htmlspecialchars($teacher['school_name']) ?></div>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">ACADEMIC YEAR</span>
                                <div class="detail-value"><?= (int)$academicYear ?></div>
                            </div>
                        </div>
                    </div>

                    <!-- SYSTEM ACCESS -->
                    <div class="profile-card access-card">
                        <div class="card-title"><span><i class="fa-solid fa-lock"></i></span> SYSTEM ACCESS</div>
                        <div class="access-content">
                            <div class="access-item">
                                <div class="access-icon"><i class="fa-solid fa-check"></i></div>
                                <div>
                                    <strong>Student Management</strong>
                                    <p>View student list and related information.</p>
                                </div>
                            </div>
                            <div class="access-item">
                                <div class="access-icon"><i class="fa-solid fa-check"></i></div>
                                <div>
                                    <strong>Record Verification</strong>
                                    <p>Review and verify PAJSK forms and student certificates.</p>
                                </div>
                            </div>
                            <div class="access-item">
                                <div class="access-icon"><i class="fa-solid fa-check"></i></div>
                                <div>
                                    <strong>Student Performance</strong>
                                    <p>View co-curricular performance summary of monitored students.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <footer class="footer">
                    © <?= date('Y') ?> KokoTrack | Teacher Profile Management
                </footer>
            </div>
        </main>
    </div>
</body>
</html>