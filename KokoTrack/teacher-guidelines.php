<?php
session_start();
require_once 'db_conn.php';

// Authentication & Role Check
if (!isset($_SESSION['username']) || $_SESSION['role'] !== 'teacher') {
    header("Location: login.php");
    exit();
}

$username = $_SESSION['username'];
$academicYear = (int)($_GET['year'] ?? date('Y'));

// Fetch Teacher details for topbar and sidebar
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
$teacherName     = $teacher['teacher_name'];
$teacherPosition = $teacher['position'];
$avatar_initial  = strtoupper(substr($teacherName, 0, 1));
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KokoTrack - Teacher Guidelines & Policies</title>
    <link rel="stylesheet" href="css/teacher-profile.css">
    <link rel="stylesheet" href="css/layout.css">
    <link rel="stylesheet" href="css/ui.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <style>
        .guideline-container { display: flex; flex-direction: column; gap: 16px; }

        .guide-card {
            background: #FFFFFF;
            border: 1px solid var(--line);
            border-radius: 8px;
            padding: 20px 24px;
            box-shadow: 0 1px 2px rgba(23, 59, 87, 0.04);
        }
        .guide-card h3 {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 12px;
            padding-bottom: 12px;
            border-bottom: 1px solid var(--line);
            color: var(--ink);
            font-size: 14px;
            font-weight: 700;
        }
        .guide-card h3 i { color: var(--blue); font-size: 14px; }
        .guide-card p,
        .guide-card li { color: var(--ink); font-size: 13px; line-height: 1.6; }
        .guide-card ul { margin: 10px 0 0 20px; }
        .guide-card li { margin-bottom: 8px; }

        .highlight-box {
            margin: 14px 0 0;
            padding: 12px 16px;
            background: var(--soft);
            border-left: 3px solid var(--blue);
            border-radius: 0 6px 6px 0;
            color: var(--ink);
            font-size: 13px;
            line-height: 1.6;
        }

        .table-responsive { overflow-x: auto; margin-top: 14px; }
        .policy-table { width: 100%; border-collapse: collapse; font-size: 13px; }
        .policy-table th,
        .policy-table td { padding: 10px 12px; border: 1px solid var(--line); text-align: left; }
        .policy-table th { background: var(--soft); color: var(--ink); font-size: 12px; font-weight: 700; }
        .policy-table tbody tr:hover td { background: #FAFCFD; }
    </style>
</head>

<body>
    <div class="dashboard-layout">

        <!-- SIDEBAR -->
        <?php include "includes/teacher-sidebar.php"; ?>

        <!-- MAIN CONTENT -->
        <main class="main-content" id="mainContent">

            <!-- TOP BAR -->
            <?php $pageTitle = 'GUIDELINES'; include "includes/teacher-topbar.php"; ?>

            <div class="profile-content">
                <div class="page-heading">
                    <div>
                        <h1>Guidelines &amp; Policies</h1>
                        <p>Procedures for managing attendance, student verification and PAJSK scoring.</p>
                    </div>
                </div>

                <div class="guideline-container">

                    <!-- SECTION 1: TEACHER PORTAL MODULES -->
                    <div class="guide-card">
                        <h3><i class="fa-solid fa-laptop-code"></i> 1. Teacher Portal Navigation &amp; Modules</h3>
                        <p>The teacher sidebar gives you access to the following modules:</p>
                        <ul>
                            <li><strong>Dashboard:</strong> Overview of total school students, pending verification counts, verified entries and performance distribution.</li>
                            <li><strong>Attendance:</strong> Record attendance for each meeting of a club, uniform body or sport activity.</li>
                            <li><strong>Submit Form:</strong> Submit PAJSK forms on behalf of a student, including registration, position, competition and extra-curricular records.</li>
                            <li><strong>Verification:</strong> Review student-submitted records and certificates, changing their status from <em>Pending</em> to <em>Approved</em> or <em>Rejected</em>.</li>
                            <li><strong>Student Performance &amp; Student Profile:</strong> Search students, review GPA/CGPA breakdowns across years, manage registrations, evaluate commitment and service, and print the official result slip.</li>
                        </ul>
                    </div>

                    <!-- SECTION 2: TEACHER RESPONSIBILITIES -->
                    <div class="guide-card">
                        <h3><i class="fa-solid fa-chalkboard-user"></i> 2. Advisor Roles &amp; Verification Workflow</h3>
                        <p>As an advisor and verifier in KokoTrack, your responsibilities include:</p>
                        <ul>
                            <li><strong>Queue Management:</strong> Check the pending verification list regularly so records do not pile up.</li>
                            <li><strong>Attendance Recording:</strong> Record attendance accurately against the physical attendance sheet, up to 12 meetings per activity each year.</li>
                            <li><strong>Scoring Commitment &amp; Service:</strong> Evaluate student commitment (up to 4 aspects) and school service contributions accurately.</li>
                        </ul>
                        <div class="highlight-box">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                            <strong>Important:</strong> Teacher approvals act as official school verification for national PAJSK reporting. Make sure all details are correct before confirming.
                        </div>
                    </div>

                    <!-- SECTION 3: SCORING & GRADING STRUCTURE -->
                    <div class="guide-card">
                        <h3><i class="fa-solid fa-calculator"></i> 3. Scoring Criteria &amp; Grading System</h3>
                        <p>Each domain is scored out of 100% based on Attendance, Position, Level of Participation, Commitment, Service and Achievement, contributing to the overall merit.</p>

                        <div class="table-responsive">
                            <table class="policy-table">
                                <thead>
                                    <tr>
                                        <th>Grade</th>
                                        <th>Percentage Score (%)</th>
                                        <th>CGPA Equivalent</th>
                                        <th>Performance Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td><strong>A</strong></td>
                                        <td>80.00% – 100.00%</td>
                                        <td>3.00 – 4.00</td>
                                        <td>Excellent</td>
                                    </tr>
                                    <tr>
                                        <td><strong>B</strong></td>
                                        <td>60.00% – 79.99%</td>
                                        <td>2.00 – 2.99</td>
                                        <td>Credit</td>
                                    </tr>
                                    <tr>
                                        <td><strong>C</strong></td>
                                        <td>40.00% – 59.99%</td>
                                        <td>1.00 – 1.99</td>
                                        <td>Good</td>
                                    </tr>
                                    <tr>
                                        <td><strong>D</strong></td>
                                        <td>20.00% – 39.99%</td>
                                        <td>0.50 – 0.99</td>
                                        <td>Less Satisfactory</td>
                                    </tr>
                                    <tr>
                                        <td><strong>E / F</strong></td>
                                        <td>0.00% – 19.99%</td>
                                        <td>0.00 – 0.49</td>
                                        <td>Weak</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <footer class="footer">
                    © <?= date('Y') ?> KokoTrack | Teacher Guidelines &amp; Policies
                </footer>
            </div>
        </main>
    </div>
</body>
</html>