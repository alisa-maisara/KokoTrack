<?php
session_start();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
require_once 'db_conn.php';
require_once __DIR__ . '/includes/pajsk_lang.php';
require_once __DIR__ . '/includes/pajsk_rules.php';
require_once __DIR__ . '/includes/pajsk_calculator.php';
require_once __DIR__ . '/includes/pajsk_viz.php';
require_once __DIR__ . '/includes/pajsk_slip.php';

$currentPage = basename($_SERVER['PHP_SELF']);
$pageTitle = 'RESULT';

// Ensure user is logged in as student
if (!isset($_SESSION['username']) || $_SESSION['role'] !== 'student') {
    header("Location: login.php");
    exit();
}

$username = $_SESSION['username'];
$userRole = $_SESSION['role'];

// 1. Fetch Student & School Information
$student_query = "SELECT s.matrix_number, s.student_name, s.student_ic, s.school_code, sch.school_name 
                  FROM STUDENT s 
                  LEFT JOIN SCHOOL sch ON s.school_code = sch.school_code 
                  WHERE s.username = ?";
$stmt = mysqli_prepare($conn, $student_query);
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

// Sync current year first so a newly approved 2026 record is inserted into RESULT before loading tabs
$current_year = (int)date('Y');
if (function_exists('recalculateResultForStudent')) {
    recalculateResultForStudent($conn, $matrix_number, $current_year);
}

// 2. Fetch all available years across RESULT, STUDENT_CLASS, and COCURRICULUM
$years_query = "
    SELECT y.academic_year,
           COALESCE(r.form_level, c.form_level, '') AS form_level
    FROM (
        SELECT academic_year FROM RESULT WHERE matrix_number = ?
        UNION
        SELECT ca.academic_year
        FROM STUDENT_CLASS sc
        JOIN CLASS_ASSIGNED ca ON sc.assign_id = ca.assign_id
        WHERE sc.matrix_number = ?
        UNION
        SELECT academic_year FROM COCURRICULUM WHERE matrix_number = ?
    ) y
    LEFT JOIN RESULT r
        ON r.matrix_number = ? AND r.academic_year = y.academic_year
    LEFT JOIN (
        SELECT ca.academic_year, MAX(cl.form_level) AS form_level
        FROM STUDENT_CLASS sc
        JOIN CLASS_ASSIGNED ca ON sc.assign_id = ca.assign_id
        JOIN CLASS cl ON ca.class_id = cl.class_id
        WHERE sc.matrix_number = ?
        GROUP BY ca.academic_year
    ) c ON c.academic_year = y.academic_year
    ORDER BY y.academic_year DESC
";
$y_stmt = mysqli_prepare($conn, $years_query);
mysqli_stmt_bind_param($y_stmt, "sssss", $matrix_number, $matrix_number, $matrix_number, $matrix_number, $matrix_number);
mysqli_stmt_execute($y_stmt);
$years_res = mysqli_stmt_get_result($y_stmt);

$available_years = [];
while ($y_row = mysqli_fetch_assoc($years_res)) {
    if (empty($y_row['form_level']) && function_exists('getStudentFormLevel')) {
        $y_row['form_level'] = getStudentFormLevel($conn, $matrix_number, (int)$y_row['academic_year']);
    }
    $available_years[] = $y_row;
}

// Determine if student has reached Form 5 (from RESULT, STUDENT_CLASS, COCURRICULUM, or enrolment year)
$is_form5 = false;
$form5_year = null;
foreach ($available_years as $y) {
    $fmtForm = pajskFormatFormLevel($y['form_level'] ?? '');
    if (strcasecmp($fmtForm, 'Form 5') === 0) {
        $is_form5 = true;
        $form5_year = (int)$y['academic_year'];
        break;
    }
}
if (!$is_form5 && function_exists('getStudentFormLevel')) {
    $curFormCheck = pajskFormatFormLevel(getStudentFormLevel($conn, $matrix_number, $current_year));
    if (strcasecmp($curFormCheck, 'Form 5') === 0) {
        $is_form5 = true;
        $form5_year = $current_year;
    }
}

$requested_view = trim((string)($_GET['view'] ?? ''));
$is_overall_view = $is_form5 && ($requested_view === 'overall' || (!isset($_GET['year']) && $requested_view === ''));

// Determine selected academic year (defaults to latest available year, including current year)
$selected_year = isset($_GET['year'])
    ? intval($_GET['year'])
    : ($form5_year ?? ($available_years[0]['academic_year'] ?? $current_year));
$academicYear = $selected_year;

// Keep RESULT table synchronized for the selected year if different from current year
if ($selected_year !== $current_year && function_exists('recalculateResultForStudent')) {
    recalculateResultForStudent($conn, $matrix_number, $selected_year);
}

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

$fallback_form = $class_info['form_level'] ?? (function_exists('getStudentFormLevel') ? getStudentFormLevel($conn, $matrix_number, $selected_year) : '');
$current_class = $class_info['class_name'] ?? 'N/A';
$current_form = pajskFormatFormLevel($fallback_form);
$className = $current_class;

// Live score signature for real-time updates
$liveSignature = function_exists('pajskLiveScoreSignature')
    ? pajskLiveScoreSignature($conn, $matrix_number, $selected_year)
    : '';

// 4. Fetch Result Record for the selected year
$result_query = "SELECT * FROM RESULT WHERE matrix_number = ? AND academic_year = ?";
$r_stmt = mysqli_prepare($conn, $result_query);
mysqli_stmt_bind_param($r_stmt, "si", $matrix_number, $selected_year);
mysqli_stmt_execute($r_stmt);
$result_data = mysqli_fetch_assoc(mysqli_stmt_get_result($r_stmt));

// Live fallback calculation when 1 or 2 domains are approved (before all 3 are approved into RESULT)
$live_calc = (!$result_data && function_exists('calculateStudentPAJSK'))
    ? calculateStudentPAJSK($conn, $matrix_number, $selected_year)
    : null;

$display_form = pajskFormatFormLevel($result_data['form_level'] ?? $current_form);

// 6. Fetch Summary CGPA/GPA across all years for Summary Cards and Form 5 Overall Slip
$all_results_q = "SELECT form_level, academic_year, club_score, uniform_score, sport_score, extra_score, total_score, gpa, cgpa, grade FROM RESULT WHERE matrix_number = ? ORDER BY academic_year ASC";
$ar_stmt = mysqli_prepare($conn, $all_results_q);
mysqli_stmt_bind_param($ar_stmt, "s", $matrix_number);
mysqli_stmt_execute($ar_stmt);
$all_results = mysqli_stmt_get_result($ar_stmt);
$all_results_rows = [];
while ($ar_row = mysqli_fetch_assoc($all_results)) {
    $all_results_rows[] = $ar_row;
}

// Build Form 1..5 map & overall cumulative summary for Form 5 students
$enrolYear = preg_match('/(\d{4})/', $matrix_number, $em) ? (int)$em[1] : 0;
$overall_forms = [];
$year_by_form = [];
foreach ($available_years as $ay) {
    $yr = (int)$ay['academic_year'];
    $fn = 0;
    if ($enrolYear > 0) {
        $calc = $yr - $enrolYear + 1;
        if ($calc >= 1 && $calc <= 5) { $fn = $calc; }
    }
    if ($fn === 0 && preg_match('/[1-5]/', (string)($ay['form_level'] ?? ''), $fm)) {
        $fn = (int)$fm[0];
    }
    if ($fn >= 1 && $fn <= 5 && !isset($year_by_form[$fn])) {
        $year_by_form[$fn] = $yr;
    }
}
foreach ($all_results_rows as $ar_row) {
    $yr = (int)$ar_row['academic_year'];
    $fn = 0;
    if ($enrolYear > 0) {
        $calc = $yr - $enrolYear + 1;
        if ($calc >= 1 && $calc <= 5) { $fn = $calc; }
    }
    if ($fn === 0 && preg_match('/[1-5]/', (string)$ar_row['form_level'], $fm)) {
        $fn = (int)$fm[0];
    }
    if ($fn >= 1 && $fn <= 5) {
        $overall_forms[$fn] = $ar_row;
        $year_by_form[$fn] = $yr;
    }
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

// Deterministic serial number for the printable result slip
$serial_scope  = $is_overall_view ? 'OVR' : (string)$selected_year;
$serial_number = pajskSerialNumber((string)($student['school_code'] ?? ''), (string)$matrix_number, $serial_scope);

// 7. Fetch Detailed Cocurriculum Activities for the selected year
$blank_domain = [
    'name' => 'N/A', 'position' => 'N/A', 'position_score' => 0,
    'part_level' => null, 'part_score' => 0,
    'commitments' => [], 'services' => [], 'raw_110' => 0,
    'attendance' => 0, 'attendance_score' => 0,
    'achievement' => null, 'ach_rank' => null, 'ach_level' => null, 'ach_score' => 0
];
$cocu_details = [
    'Club' => $blank_domain,
    'Uniform Body' => $blank_domain,
    'Sport' => $blank_domain
];

$cocu_q = "SELECT cocurriculum_id, category, activity_name, position_title
          FROM COCURRICULUM
          WHERE matrix_number = ? AND academic_year = ?";
$cocu_stmt = mysqli_prepare($conn, $cocu_q);
mysqli_stmt_bind_param($cocu_stmt, "si", $matrix_number, $selected_year);
mysqli_stmt_execute($cocu_stmt);
$cocu_res = mysqli_stmt_get_result($cocu_stmt);

while ($c_row = mysqli_fetch_assoc($cocu_res)) {
    $cat = $c_row['category'];
    $cid = (int)$c_row['cocurriculum_id'];

    if (!isset($cocu_details[$cat])) {
        continue;
    }

    $comp = calculateCocurricularComponent($conn, $cid);

    $hasTitle = trim((string)($c_row['position_title'] ?? '')) !== '';
    $cocu_details[$cat]['name'] = $c_row['activity_name'];
    $cocu_details[$cat]['position'] = ($comp['position_approved'] && $hasTitle) ? $c_row['position_title'] : 'N/A';
    $cocu_details[$cat]['position_score'] = $comp['position'];
    $cocu_details[$cat]['raw_110'] = $comp['raw_110'];
    $cocu_details[$cat]['attendance'] = $comp['attendance_count'];
    $cocu_details[$cat]['attendance_score'] = $comp['attendance'];

    if (!$comp['approved']) {
        continue;
    }

    $pt_stmt = mysqli_prepare($conn, "SELECT participation_level, participation_score FROM PARTICIPATION WHERE cocurriculum_id = ? AND verification_status = 'Approved' ORDER BY participation_score DESC LIMIT 1");
    mysqli_stmt_bind_param($pt_stmt, "i", $cid);
    mysqli_stmt_execute($pt_stmt);
    $pt_row = mysqli_fetch_assoc(mysqli_stmt_get_result($pt_stmt));
    if ($pt_row) {
        $cocu_details[$cat]['part_level'] = $pt_row['participation_level'];
        $cocu_details[$cat]['part_score'] = $pt_row['participation_score'];
    }

    $cm_stmt = mysqli_prepare($conn, "SELECT commitment_type, commitment_score FROM COMMITMENT WHERE cocurriculum_id = ?");
    mysqli_stmt_bind_param($cm_stmt, "i", $cid);
    mysqli_stmt_execute($cm_stmt);
    $cm_res = mysqli_stmt_get_result($cm_stmt);
    while ($cm = mysqli_fetch_assoc($cm_res)) {
        $cocu_details[$cat]['commitments'][] = ['label' => $cm['commitment_type'], 'score' => $cm['commitment_score']];
    }

    $sv_stmt = mysqli_prepare($conn, "SELECT contribution_type, contribution_score FROM SERVICE_CONTRIBUTION WHERE cocurriculum_id = ?");
    mysqli_stmt_bind_param($sv_stmt, "i", $cid);
    mysqli_stmt_execute($sv_stmt);
    $sv_res = mysqli_stmt_get_result($sv_stmt);
    while ($sv = mysqli_fetch_assoc($sv_res)) {
        $cocu_details[$cat]['services'][] = ['label' => $sv['contribution_type'], 'score' => $sv['contribution_score']];
    }

    $ach_stmt = mysqli_prepare($conn, "SELECT participation_level, participation_rank, participation_score FROM ACHIEVEMENT WHERE cocurriculum_id = ? AND verification_status = 'Approved' ORDER BY participation_score DESC LIMIT 1");
    mysqli_stmt_bind_param($ach_stmt, "i", $cid);
    mysqli_stmt_execute($ach_stmt);
    $ach_row = mysqli_fetch_assoc(mysqli_stmt_get_result($ach_stmt));
    if ($ach_row) {
        $cocu_details[$cat]['ach_rank'] = $ach_row['participation_rank'];
        $cocu_details[$cat]['ach_level'] = $ach_row['participation_level'];
        $cocu_details[$cat]['ach_score'] = $ach_row['participation_score'];
    }
}

// 8. Fetch Extra-curricular Activities for the selected year
$extra_q = "SELECT element_type, description, extra_score FROM EXTRACURRICULUM WHERE matrix_number = ? AND academic_year = ? AND verification_status = 'Approved' ORDER BY extra_score DESC";
$extra_stmt = mysqli_prepare($conn, $extra_q);
mysqli_stmt_bind_param($extra_stmt, "si", $matrix_number, $selected_year);
mysqli_stmt_execute($extra_stmt);
$extra_res = mysqli_stmt_get_result($extra_stmt);
$extra_items = [];
while ($e_row = mysqli_fetch_assoc($extra_res)) {
    $extra_items[] = $e_row;
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KokoTrack - Student Results</title>
    <link rel="stylesheet" href="css/student-result.css">
    <link rel="stylesheet" href="css/layout.css">
    <link rel="stylesheet" href="css/ui.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <?php pajskSlipStyles(); ?>
</head>

<body>
    <div class="dashboard-layout">
        <?php include 'includes/sidebar.php'; ?>
        <main class="main-content" id="mainContent">
            <?php include 'includes/topbar.php'; ?>
            <div class="result-content">
                <div class="page-heading">
                    <div>
                        <h1>Student PAJSK Result</h1>
                        <p>View comprehensive co-curricular assessment performance and GPA summary.</p>
                    </div>
                </div>

                <div class="controls-row no-print">
                    <div class="year-tabs">
                        <?php if ($is_form5): ?>
                            <a href="student-result.php?view=overall"
                               class="year-tab <?= $is_overall_view ? 'active' : '' ?>">
                                <i class="fa-solid fa-award"></i> Overall Result (Form 1–5)
                            </a>
                        <?php endif; ?>
                        <?php if (!empty($available_years)): ?>
                            <?php foreach ($available_years as $y): ?>
                                <a href="student-result.php?year=<?= (int)$y['academic_year'] ?>" 
                                   class="year-tab <?= (!$is_overall_view && $y['academic_year'] == $selected_year) ? 'active' : '' ?>">
                                   <?= htmlspecialchars(!empty($y['form_level']) ? pajskFormatFormLevel($y['form_level']) : ('Year ' . $y['academic_year'])) ?> (<?= (int)$y['academic_year'] ?>)
                                </a>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <span class="year-tab active"><?= $selected_year ?></span>
                        <?php endif; ?>
                    </div>

                    <button type="button" class="login-button print-btn" onclick="window.print()">
                        <svg viewBox="0 0 24 24" class="btn-icon">
                            <polyline points="6 9 6 2 18 2 18 9"></polyline>
                            <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path>
                            <rect x="6" y="14" width="12" height="8"></rect>
                        </svg>
                        <span>PRINT RESULT</span>
                    </button>
                </div>

                <?php
                $slip_info = [
                    'school_code'  => $student['school_code'],
                    'school_name'  => $institution,
                    'student_name' => $student['student_name'],
                    'student_ic'   => $student['student_ic'],
                    'matrix'       => $matrix_number,
                    'class'        => $current_class,
                    'serial'       => $serial_number,
                ];

                if ($is_overall_view) {
                    $session_span = $year_by_form
                        ? (min($year_by_form) === max($year_by_form) ? (string)min($year_by_form) : min($year_by_form) . ' - ' . max($year_by_form))
                        : (string)$selected_year;
                    if ($enrolYear > 0) {
                        for ($f = 1; $f <= 5; $f++) { $year_by_form[$f] = $year_by_form[$f] ?? $enrolYear + $f - 1; }
                    }
                    pajskRenderOverallSlip($slip_info, $session_span, $overall_forms, $year_by_form, $all_results_rows);
                } else {
                    $slip_domains = [];
                    foreach ($cocu_details as $cat => $x) {
                        $slip_domains[$cat] = ($x['name'] === 'N/A') ? null : ['activity' => $x['name']] + $x;
                    }
                    pajskRenderYearSlip(
                        $slip_info, (int)$selected_year, $display_form, $result_data ?: ($live_calc ?? []),
                        $slip_domains, $extra_items, pajskHistoryUpTo($all_results_rows, (int)$selected_year)
                    );
                }
                ?>
            </div>

            <footer class="footer">
                © <?= date('Y') ?> KokoTrack | Student Profile Management
            </footer>
        </main>
    </div>

    <script>
        const menuButton = document.getElementById("menuButton");
        const sidebar = document.getElementById("sidebar");
        const mainContent = document.getElementById("mainContent");

        menuButton.addEventListener("click", function () {
            sidebar.classList.toggle("collapsed");
            mainContent.classList.toggle("expanded");
        });

        (function () {
            let currentSig = <?= json_encode($liveSignature ?? '') ?>;
            const checkUrl = "api/live_score_check.php?year=<?= (int)$selected_year ?>";
            if (!currentSig) return;

            let checking = false;
            async function checkLiveScore() {
                if (checking || document.visibilityState === "hidden") return;
                checking = true;
                try {
                    const res = await fetch(checkUrl + "&_t=" + Date.now(), {
                        cache: "no-store",
                        headers: { "Accept": "application/json" }
                    });
                    if (!res.ok) return;
                    const data = await res.json();
                    if (data.success && data.signature && data.signature !== currentSig) {
                        currentSig = data.signature;
                        window.location.reload();
                    }
                } catch (e) {
                    // Ignore transient network errors
                } finally {
                    checking = false;
                }
            }

            setInterval(checkLiveScore, 3000);
            document.addEventListener("visibilitychange", function () {
                if (document.visibilityState === "visible") checkLiveScore();
            });
            window.addEventListener("focus", checkLiveScore);
        })();

    </script>
    <?php pajskSlipScript(); ?>
</body>
</html>