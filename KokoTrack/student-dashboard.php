<?php
session_start();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
require_once 'db_conn.php';
require_once 'includes/student_data.php';
require_once __DIR__ . '/includes/pajsk_calculator.php'; // same marking rules as the saved result
require_once __DIR__ . '/includes/pajsk_summary.php';   // same domain ranking as KokoBot
require_once __DIR__ . '/includes/pajsk_viz.php';       // KPM grade bands, colours and tahap names

$currentPage = basename($_SERVER['PHP_SELF']);
$pageTitle   = 'DASHBOARD';

/* =========================================================
   CONFIG (Aligned with official PAJSK 0-100 Scoring Scale)
   ========================================================= */
const SCORE_MAX = 100;    // PAJSK domain scores & CGPA are out of 100
const GRADE_A   = 80.0;   // CGPA needed for Grade A (80 - 100)

// Grade bands, colours and tahap names come from includes/pajsk_viz.php (KPM rules):
// A 80-100, B 60-79.9, C 40-59.9, D 20-39.9, E 0-19.9, TL = Tidak Laksana (not assessed)
function gradeFromScore($s) {
    $g = kpmGradeFromScore((float)$s);
    return $g === 'TL' ? 'E' : $g;
}

$gradeOrder  = ['E', 'D', 'C', 'B', 'A'];   // low to high, left to right
$kpmBands    = kpmGradeBands();
$gradeColors = [];
$gradeRanges = [];
foreach ($gradeOrder as $g) {
    $gradeColors[$g] = $kpmBands[$g]['color'];
    $gradeRanges[$g] = $kpmBands[$g]['range'];
}
$gradeRanges10 = [
    'A' => '8 - 10',
    'B' => '6 - 7.99',
    'C' => '4 - 5.99',
    'D' => '2 - 3.99',
    'E' => '0 - 1.99',
];

function pct($v) { return max(0, min(100, ($v / SCORE_MAX) * 100)); }

/* =========================================================
   LOAD STUDENT + RESULTS
   ========================================================= */
$username = $_SESSION['username'] ?? '';
$student  = null;
$results  = [];     // indexed by form level 1..5
$byYear   = [];     // indexed by academic year
$pending  = 0;

$stmt = $conn->prepare("SELECT matrix_number, student_name FROM STUDENT WHERE username = ?");
$stmt->bind_param('s', $username);
$stmt->execute();
$student = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($student) {
    $matrix = $student['matrix_number'];

    if (function_exists('recalculateResultForStudent')) {
        recalculateResultForStudent($conn, $matrix, (int)$academicYear);
    }

    // Enrolment year is the first 4-digit number of the matrix number (S2022001 -> 2022 = Form 1)
    $enrolYear = preg_match('/(\d{4})/', $matrix, $em) ? (int)$em[1] : 0;

    $stmt = $conn->prepare(
        "SELECT form_level, academic_year, club_score, uniform_score, sport_score,
                extra_score, total_score, gpa, cgpa, grade
         FROM RESULT WHERE matrix_number = ? ORDER BY academic_year ASC"
    );
    $stmt->bind_param('s', $matrix);
    $stmt->execute();
    $rs = $stmt->get_result();
    while ($row = $rs->fetch_assoc()) {
        $yr = (int)$row['academic_year'];

        // The form of each result is worked out from its academic year, so a wrong saved
        // form_level can never put two years on the same point. form_level is only the fallback.
        $n = 0;
        if ($enrolYear > 0) {
            $calc = $yr - $enrolYear + 1;
            if ($calc >= 1 && $calc <= 5) { $n = $calc; }
        }
        if ($n === 0 && preg_match('/[1-5]/', (string)$row['form_level'], $m)) { $n = (int)$m[0]; }
        if ($n === 0) { continue; }

        $row['form_no'] = $n;
        $results[$n]    = $row;
        $byYear[$yr]    = $row;
    }
    $stmt->close();
}

/* =========================================================
   DERIVED VALUES
   ========================================================= */
$hasData = !empty($results);
// Show the result of the selected year ($academicYear); fall back to the newest result
$latest  = $hasData ? ($byYear[(int)$academicYear] ?? $results[max(array_keys($results))]) : null;
$shownYear  = $hasData ? (int)$latest['academic_year'] : (int)$academicYear;
$shownForm  = $hasData ? (int)$latest['form_no'] : 0;

if ($student) {
    // Records still waiting for teacher verification in the displayed academic year
    $stmt = $conn->prepare("
        SELECT
            (SELECT COUNT(*) FROM COCURRICULUM
             WHERE matrix_number = ? AND academic_year = ?
               AND (verification_status = 'Pending'
                    OR (TRIM(COALESCE(position_title, '')) <> '' AND COALESCE(position_verification_status, 'Pending') = 'Pending')))
          + (SELECT COUNT(*) FROM PARTICIPATION p
             INNER JOIN COCURRICULUM co ON p.cocurriculum_id = co.cocurriculum_id
             WHERE co.matrix_number = ? AND co.academic_year = ?
               AND COALESCE(p.verification_status, 'Pending') = 'Pending')
          + (SELECT COUNT(*) FROM EXTRACURRICULUM
             WHERE matrix_number = ? AND academic_year = ?
               AND COALESCE(verification_status, 'Pending') = 'Pending') AS c
    ");
    $stmt->bind_param('sisisi', $matrix, $shownYear, $matrix, $shownYear, $matrix, $shownYear);
    $stmt->execute();
    $pending = (int)($stmt->get_result()->fetch_assoc()['c'] ?? 0);
    $stmt->close();
}

$gpa     = $hasData ? (float)$latest['gpa']  : 0;   // THIS YEAR's score (out of 100)
$cgpa    = $hasData ? (float)$latest['cgpa'] : 0;   // cumulative score, shown for information only
$overall = pct($gpa);                               // 0-100 for the bar

// The grade is based on THIS YEAR's score, exactly as saved by the calculator
$grade = '-';
if ($hasData) {
    $grade = trim((string)($latest['grade'] ?? ''));
    if ($grade === 'F') { $grade = 'E'; }           // old rows
    if ($grade === '')  { $grade = $gpa > 0 ? gradeFromScore($gpa) : 'TL'; }
}
$toA     = max(0, GRADE_A - $gpa);
$gradeInfo = kpmGradeInfo($grade);                  // level of the grade, in English (Excellent, Commendable, ...)

// Years that can be shown (every year with a result, plus the one on screen)
$yearOptions = array_keys($byYear);
$yearOptions[] = $shownYear;
$yearOptions = array_values(array_unique($yearOptions));
rsort($yearOptions);

// Overall score = 10% of the CGPA (out of 10); yearly GPA out of 10
$overall10 = round($cgpa * 0.10, 2);
$gpa10     = round($gpa * 0.10, 2);
$liveSignature = ($student && function_exists('pajskLiveScoreSignature'))
    ? pajskLiveScoreSignature($conn, $matrix, (int)$shownYear)
    : '';

// PAJSK domain scales:
// - Club, Uniform Body and Sport scores are stored out of 100.
// - Extra-Curricular is stored out of 10.
// Keep each component's real mark scale for display.
$domains = [
    'clubs'   => ['label' => 'Clubs & Societies', 'max' => 100, 'score' => $hasData ? round((float)$latest['club_score'], 2)    : 0],
    'uniform' => ['label' => 'Uniform Bodies',    'max' => 100, 'score' => $hasData ? round((float)$latest['uniform_score'], 2) : 0],
    'sports'  => ['label' => 'Sports & Games',    'max' => 100, 'score' => $hasData ? round((float)$latest['sport_score'], 2)   : 0],
    'extra'   => ['label' => 'Extra-Curricular',  'max' => 10,  'score' => $hasData ? round((float)$latest['extra_score'], 2)   : 0],
];
// Normalize each domain to a percentage only for fair visual comparison.
foreach ($domains as $k => $d) {
    $domains[$k]['pct'] = max(0, min(100, ($d['score'] / $d['max']) * 100));
}

// Strongest / focus only compare the 3 main domains (Extra-Curricular is left out)
// PAJSK counts only the BEST TWO main domains, so "focus" is the lower of those two and the third
// domain is shown as "not counted". Same function as KokoBot, so both always agree.
$mainScores = [];
foreach (['clubs', 'uniform', 'sports'] as $k) { $mainScores[$k] = (float)$domains[$k]['score']; }
$rank        = pajskRankDomains($mainScores);
$strongest   = $rank['counted'][0];
$focusDomain = $rank['counted'][1];
$leftOut     = $rank['left_out'];
$countedKeys = $rank['counted'];

/* ---------- Gauge geometry (centre 150,150 · radius 100 · E at the left, A at the right) ---------- */
function gaugePoint($r, $deg) {
    $rad = deg2rad($deg);
    return [round(150 - $r * cos($rad), 2), round(150 - $r * sin($rad), 2)];
}
$gaugeArcs = [];
foreach ($gradeOrder as $i => $g) {
    [$x0, $y0] = gaugePoint(100, 36 * $i);
    [$x1, $y1] = gaugePoint(100, 36 * ($i + 1));
    [$lx, $ly] = gaugePoint(124, 36 * $i + 18);
    $gaugeArcs[$g] = ['d' => "M $x0 $y0 A 100 100 0 0 1 $x1 $y1", 'lx' => $lx, 'ly' => $ly + 4];
}
[$needleX, $needleY] = gaugePoint(80, 180 * ($overall / 100));
$gradeLetter = in_array($grade, $gradeOrder, true) ? $grade : '-';

/* ---------- Line chart geometry (Form 1 → Form 5, cumulative score = CGPA out of 100) ---------- */
$lineX  = [1 => 60, 2 => 155, 3 => 250, 4 => 345, 5 => 440];
$lineY  = fn($score) => round(150 - (pct($score) / 100) * 120, 1);
$linePts  = [];     // CGPA points
$yearPts  = [];     // yearly score points
$linePath = '';     // CGPA path
$yearPath = '';     // yearly score path

// A new "M" starts after a missing form, so the line breaks instead of joining across the gap.
foreach ($lineX as $form => $x) {
    if (!isset($results[$form])) continue;
    $y  = $lineY((float)$results[$form]['cgpa']);
    $yy = $lineY((float)$results[$form]['gpa']);
    $linePts[$form] = [$x, $y];
    $yearPts[$form] = [$x, $yy];
    $joined = isset($results[$form - 1]);
    $linePath .= (($linePath === '' || !$joined) ? ' M' : ' L') . " $x $y";
    $yearPath .= (($yearPath === '' || !$joined) ? ' M' : ' L') . " $x $yy";
}
$linePath = trim($linePath);
$yearPath = trim($yearPath);

$lastForm = isset($linePts[$shownForm]) ? $shownForm : ($linePts ? array_key_last($linePts) : null);
$targetY  = $lineY(GRADE_A);

/* ---------- The six marks of every domain for the shown year (same calculator as the result) ---------- */
// Commitment and Service Contribution are marked by the teacher, so both are rendered in grey
// and excluded from "biggest chance to gain".
const TEACHER_MARKED = ['commitment', 'service'];
const TEACHER_GREY   = '#94A3B8';

$componentDefs = [
    'attendance'  => ['Attendance',           40, '#2563EB'],
    'involvement' => ['Involvement',          20, '#16A34A'],
    'achievement' => ['Achievement',          20, '#F97316'],
    'position'    => ['Position',             10, '#7C3AED'],
    'commitment'  => ['Commitment',           10, TEACHER_GREY],
    'service'     => ['Service Contribution', 10, TEACHER_GREY],
];

$gainTitles = ['Club' => 'Clubs & Societies', 'Uniform Body' => 'Uniform Bodies', 'Sport' => 'Sports & Games'];
$gain = [];
if ($student) {
    $stmt = $conn->prepare("SELECT cocurriculum_id, category, activity_name, verification_status
                            FROM COCURRICULUM WHERE matrix_number = ? AND academic_year = ?
                            ORDER BY (verification_status = 'Approved') DESC, cocurriculum_id DESC");
    $stmt->bind_param('si', $matrix, $shownYear);
    $stmt->execute();
    $gRows = $stmt->get_result();
    while ($g = $gRows->fetch_assoc()) {
        if (!isset($gainTitles[$g['category']])) continue;
        if (isset($gain[$g['category']])) continue;   // newest approved record only, like the calculator
        $gain[$g['category']] = [
            'activity' => $g['activity_name'],
            'status'   => $g['verification_status'],
            'comp'     => calculateCocurricularComponent($conn, (int)$g['cocurriculum_id']),
        ];
    }
    $stmt->close();
}

/** "Where can I still gain marks?": one bar per domain, each of the six marks has a slot as wide as its maximum. */
function renderGainCard(array $gain, array $componentDefs, array $gainTitles, int $year): void
{
    if (empty($gain)) return; ?>
    <div class="dashboard-card">
        <div class="card-header">
            <h2>Where Can I Still Gain Marks?</h2>
            <p>The six marks of each domain for <?= $year ?>, out of 110. The coloured part is what you earned and the pale part is what is still open. Grey marks (Commitment and Service Contribution) are given by your teacher, so you cannot work on them. The 110 is converted to a score out of 100 (110 &rarr; 100) in the Domain Scores above.</p>
        </div>

        <div class="gain-legend">
            <?php foreach ($componentDefs as $key => $def):
                $tm = in_array($key, TEACHER_MARKED, true);
                $col = $tm ? TEACHER_GREY : $def[2]; ?>
                <span<?= $tm ? ' class="gain-teacher"' : '' ?>><i style="background-color: <?= $col ?> !important;"></i><?= htmlspecialchars($def[0]) ?> (<?= $def[1] ?>)<?= $tm ? ' &middot; marked by teacher' : '' ?></span>
            <?php endforeach; ?>
        </div>

        <?php foreach ($gainTitles as $cat => $title):
            if (!isset($gain[$cat])) continue;
            $comp = $gain[$cat]['comp'];
            $total = 0.0; $bestKey = null; $bestGap = 0.0;
            foreach ($componentDefs as $key => $def) {
                $total += (float)$comp[$key];
                $gap = $def[1] - (float)$comp[$key];
                if (!in_array($key, TEACHER_MARKED, true) && $gap > $bestGap) { $bestGap = $gap; $bestKey = $key; }
            } ?>
            <div class="gain-domain">
                <div class="gain-head">
                    <span><strong><?= htmlspecialchars($title) ?></strong> &middot; <?= htmlspecialchars($gain[$cat]['activity']) ?></span>
                    <span><strong><?= number_format($total, 2) ?></strong> / 110</span>
                </div>

                <div class="gain-bar">
                    <?php foreach ($componentDefs as $key => $def):
                        $v   = (float)$comp[$key];
                        $p   = max(0, min(100, ($v / $def[1]) * 100));
                        $tm  = in_array($key, TEACHER_MARKED, true);
                        $col = $tm ? TEACHER_GREY : $def[2];
                        $bg  = $tm ? '#E2E8F0' : ($col . '26'); ?>
                        <div class="gain-slot<?= $tm ? ' gain-slot-teacher' : '' ?>" style="flex: <?= $def[1] ?> 1 0; background-color: <?= $bg ?> !important;"
                             title="<?= htmlspecialchars($def[0]) ?>: <?= number_format($v, 2) ?> / <?= $def[1] ?><?= $tm ? ' (marked by your teacher)' : '' ?>">
                            <div style="width: <?= $p ?>%; background-color: <?= $col ?> !important;"></div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="gain-values">
                    <?php foreach ($componentDefs as $key => $def):
                        $tm  = in_array($key, TEACHER_MARKED, true);
                        $col = $tm ? TEACHER_GREY : $def[2]; ?>
                        <span<?= $tm ? ' class="gain-teacher"' : '' ?>><i style="background-color: <?= $col ?> !important;"></i><?= htmlspecialchars($def[0]) ?> <strong><?= number_format((float)$comp[$key], 2) ?></strong> / <?= $def[1] ?><?= $tm ? ' <em>(teacher)</em>' : '' ?></span>
                    <?php endforeach; ?>
                </div>

                <div class="gain-note">
                    <?php if ($gain[$cat]['status'] !== 'Approved'): ?>
                        Marks count after your registration for this domain is approved.
                    <?php elseif ($bestKey !== null): ?>
                        Biggest chance to gain: <strong><?= htmlspecialchars($componentDefs[$bestKey][0]) ?></strong>
                        (+<?= number_format($bestGap, 2) ?> marks still open).
                        Commitment and Service Contribution are marked by your teacher.
                    <?php else: ?>
                        All marks you can work on are earned. Commitment and Service Contribution are marked by your teacher.
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php }

/* ---------- Year-by-year comparison geometry (grouped bars: Club, Uniform Body, Sport) ---------- */
// The last value is each score's maximum: Extra-Curricular is out of 10, so its bar is drawn as a share of 10.
$cmpSeries = [
    'club_score'    => ['Clubs & Societies', '#0EA5E9', 100],
    'uniform_score' => ['Uniform Bodies',    '#8B5CF6', 100],
    'sport_score'   => ['Sports & Games',    '#14B8A6', 100],
    'extra_score'   => ['Extra-Curricular',  '#F59E0B', 10],
];
$cmpY = fn($v) => round(170 - (max(0, min(100, (float)$v)) / 100) * 150, 1);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KokoTrack - Student Dashboard</title>

    <link rel="stylesheet" href="css/student-dashboard.css">
    <link rel="stylesheet" href="css/layout.css">
    <link rel="stylesheet" href="css/ui.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">

    <style>
        /* Grade milestones: uniform pill styling for all 5 grades + clean spacing below */
        .grade-milestones {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 8px;
            margin-top: 10px;
        }
        .grade-milestones .grade-level {
            margin: 0;
            padding: 8px 6px;
            border-radius: 8px;
            text-align: center;
            font-size: 12px;
            line-height: 1.35;
            border: 1px solid transparent;
        }
        .grade-milestones .grade-level strong {
            display: block;
            font-weight: 800;
        }
        .grade-milestones .grade-level.grade-e {
            background: #F1F5F9;
            color: #475569;
        }
        .grade-milestones .grade-level.grade-e.active {
            background: #64748B;
            color: #FFFFFF;
            border-color: #64748B;
        }
        .grade-milestones .grade-level.grade-c {
            background: #FFEDD5;
            color: #C2410C;
        }
        .grade-milestones .grade-level.grade-c.active {
            background: #F97316;
            color: #FFFFFF;
            border-color: #F97316;
        }
        .grade-target-label {
            margin-top: 12px;
        }
        @media (max-width: 640px) {
            .grade-milestones {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        /* Where can I still gain marks styles */
        .gain-legend { display: flex; flex-wrap: wrap; gap: 6px 16px; margin: 4px 20px 16px; font-size: 11px; font-weight: 700; color: #475569; }
        .gain-legend i, .gain-values i { display: inline-block; width: 9px; height: 9px; border-radius: 3px; margin-right: 5px; }
        .gain-domain { margin: 0 20px 22px; padding-bottom: 16px; border-bottom: 1px solid #E2E8F0; }
        .gain-domain:last-child { border-bottom: none; margin-bottom: 0; padding-bottom: 0; }
        .gain-head { display: flex; justify-content: space-between; gap: 10px; margin-bottom: 6px; font-size: 12px; color: #0F172A; }
        .gain-bar { display: flex; gap: 4px; height: 16px; border-radius: 6px; overflow: hidden; background: #F8FAFC; }
        .gain-slot { border-radius: 4px; overflow: hidden; }
        .gain-slot > div { height: 100%; transition: width 0.4s ease; }
        .gain-values { display: grid; grid-template-columns: repeat(auto-fit, minmax(155px, 1fr)); gap: 4px 12px; margin-top: 8px; font-size: 11px; color: #334155; }
        .gain-note { margin-top: 6px; font-size: 11px; color: #64748B; font-weight: 600; display: flex; align-items: center; gap: 5px; }
        .gain-teacher, .gain-teacher strong { color: #64748B !important; }
        .gain-teacher i { background-color: #94A3B8 !important; }
        .gain-slot-teacher { background-color: #E2E8F0 !important; }
        .gain-slot-teacher > div { background-color: #94A3B8 !important; }
        .gain-values em { font-style: normal; color: #94A3B8; font-weight: 600; }
        .gain-empty-state { padding: 32px 20px; text-align: center; color: #64748B; font-size: 11px; }
        .gain-empty-state i { font-size: 18px; margin-bottom: 8px; display: block; color: #94A3B8; }

        .cmp-legend { display: flex; flex-wrap: wrap; justify-content: center; gap: 6px 16px; margin-top: 4px; font-size: 11px; font-weight: 700; color: #475569; }
        .cmp-legend i { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: 5px; }

        /* Year filter */
        .year-filter { display: flex; align-items: center; gap: 8px; }
        .year-filter label { font-size: 11px; font-weight: 800; letter-spacing: 0.4px; color: #66788A; text-transform: uppercase; }
        .year-filter select { height: 36px; padding: 0 30px 0 12px; border: 1px solid #CBD5DE; border-radius: 6px; background: #FFFFFF; color: #173B57; font-size: 13px; font-weight: 700; cursor: pointer; }
        .year-filter select:focus { outline: none; border-color: #173B57; box-shadow: 0 0 0 3px rgba(23, 59, 87, 0.14); }
        @media print { .year-filter { display: none !important; } }
    </style>
</head>

<body>
<div class="dashboard-layout">

    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content" id="mainContent">

        <?php include 'includes/topbar.php'; ?>

        <div class="dashboard-content">

            <div class="page-heading">
                <div>
                    <h1>Dashboard</h1>
                    <p>Overview of your PAJSK performance for <?= (int)$shownYear ?>.</p>
                </div>
                <?php if (count($yearOptions) > 1): ?>
                <form method="get" class="year-filter" aria-label="Choose academic year">
                    <label for="yearSelect">Academic year</label>
                    <select id="yearSelect" name="year" onchange="this.form.submit()">
                        <?php foreach ($yearOptions as $y): ?>
                            <option value="<?= (int)$y ?>" <?= (int)$y === (int)$shownYear ? 'selected' : '' ?>><?= (int)$y ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
                <?php endif; ?>
            </div>

            <?php if (!$hasData): ?>
                <div class="dashboard-card empty-card">
                    <h2>No results yet</h2>
                    <p>Your scores appear here once your teacher verifies your co-curricular records.</p>
                </div>
                <?php renderGainCard($gain, $componentDefs, $gainTitles, (int)$shownYear); ?>
            <?php else: ?>

            <!-- 1. TREND: cumulative score, Form 1 to Form 5 -->
            <div class="dashboard-card progression-card">
                <div class="card-header">
                    <h2>Cumulative Score Progression</h2>
                    <p>CGPA (solid line) and each year's own score (dashed line) from Form 1 to Form 5. The letter on each point is that year's grade. A gap means no result for that form.</p>
                </div>

                <div class="line-chart-container">
                    <svg class="line-chart" viewBox="0 0 500 170" role="img"
                         aria-label="Line chart of CGPA from Form 1 to Form 5">
                        <?php foreach ([30, 60, 90, 120, 150] as $y): ?>
                            <line x1="40" y1="<?= $y ?>" x2="480" y2="<?= $y ?>" class="chart-grid" />
                        <?php endforeach; ?>

                        <text x="30" y="33"  text-anchor="end" class="axis-label">100</text>
                        <text x="30" y="63"  text-anchor="end" class="axis-label">75</text>
                        <text x="30" y="93"  text-anchor="end" class="axis-label">50</text>
                        <text x="30" y="123" text-anchor="end" class="axis-label">25</text>
                        <text x="30" y="153" text-anchor="end" class="axis-label">0</text>

                        <!-- Grade A target line -->
                        <line x1="40" y1="<?= $targetY ?>" x2="480" y2="<?= $targetY ?>" class="chart-target" />
                        <text x="480" y="<?= $targetY - 4 ?>" text-anchor="end" class="axis-label target-text">Grade A (80)</text>

                        <?php foreach ($lineX as $form => $x): ?>
                            <text x="<?= $x ?>" y="166" text-anchor="middle"
                                  class="axis-label <?= isset($results[$form]) ? '' : 'muted' ?>">Form <?= $form ?></text>
                        <?php endforeach; ?>

                        <?php if ($linePath): ?>
                            <!-- Yearly score (dashed, hollow points) -->
                            <path d="<?= $yearPath ?>" fill="none" stroke="#94A3B8" stroke-width="1.6" stroke-dasharray="3 3" stroke-linejoin="round" />
                            <?php foreach ($yearPts as $form => $p): ?>
                                <circle cx="<?= $p[0] ?>" cy="<?= $p[1] ?>" r="3" fill="#FFFFFF" stroke="#94A3B8" stroke-width="1.5">
                                    <title>Form <?= $form ?> (<?= (int)$results[$form]['academic_year'] ?>): yearly score <?= number_format((float)$results[$form]['gpa'], 2) ?></title>
                                </circle>
                            <?php endforeach; ?>

                            <!-- Cumulative score (CGPA), breaks at any form without a result -->
                            <path d="<?= $linePath ?>" class="progress-line" />
                            <?php foreach ($linePts as $form => $p):
                                $pg = strtoupper(trim((string)$results[$form]['grade']));
                                if ($pg === 'F') { $pg = 'E'; } ?>
                                <circle cx="<?= $p[0] ?>" cy="<?= $p[1] ?>"
                                        r="<?= $form === $lastForm ? 5 : 4 ?>"
                                        class="progress-point <?= $form === $lastForm ? 'current' : '' ?>">
                                    <title>Form <?= $form ?> (<?= (int)$results[$form]['academic_year'] ?>): CGPA <?= number_format((float)$results[$form]['cgpa'], 2) ?>, yearly score <?= number_format((float)$results[$form]['gpa'], 2) ?>, Grade <?= htmlspecialchars($pg) ?></title>
                                </circle>
                                <text x="<?= $p[0] ?>" y="<?= max(11, $p[1] - 9) ?>" text-anchor="middle" font-size="11" font-weight="800"
                                      fill="<?= $gradeColors[$pg] ?? '#475569' ?>"><?= htmlspecialchars($pg !== '' ? $pg : '-') ?></text>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </svg>
                </div>

                <div class="merit-values">
                    <?php foreach ($lineX as $form => $x):
                        if (!isset($results[$form])) continue; ?>
                        <span class="<?= $form === $lastForm ? 'current' : '' ?>">
                            F<?= $form ?> (<?= (int)$results[$form]['academic_year'] ?>): <strong><?= number_format((float)$results[$form]['cgpa'], 2) ?></strong>
                            · Grade <?= htmlspecialchars((string)$results[$form]['grade']) ?>
                        </span>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- 2. WHERE AM I: grade and score -->
            <div class="dashboard-card grade-card">
                <div class="grade-header">
                    <div>
                        <h2>Overall Grade & Score</h2>
                        <p>Form <?= $shownForm ?> · <?= $shownYear ?></p>
                        <p style="margin-top:4px;">
                            <strong>Cumulative (CGPA):</strong> <?= number_format($overall10, 2) ?> / 10
                            <small style="color:#66788A;">(<?= number_format($cgpa, 2) ?> / <?= SCORE_MAX ?>)</small><br>
                            <strong>This year's GPA:</strong> <?= number_format($gpa10, 2) ?> / 10
                            <small style="color:#66788A;">(<?= number_format($gpa, 2) ?> / <?= SCORE_MAX ?>)</small>
                        </p>
                    </div>
                    <div class="grade-score" title="CGPA = 10% of the cumulative score (out of 10). The grade is based on this year's GPA.">
                        <strong>CGPA: <?= number_format($overall10, 2) ?> <small>/ 10</small></strong>
                        <span>Grade <?= htmlspecialchars($grade) ?></span>
                    </div>
                </div>

                <div class="progress-wrapper">
                    <div class="progress-track">
                        <div class="progress-fill" style="width: <?= $overall ?>%;"></div>
                        <?php foreach ([20, 40, 60] as $tick): ?>
                            <span style="position:absolute; top:0; bottom:0; left:<?= $tick ?>%; width:1px; background:rgba(255,255,255,0.8);"></span>
                        <?php endforeach; ?>
                        <span class="target-marker" style="left: <?= pct(GRADE_A) ?>%;"></span>
                    </div>
                    <span class="progress-start">0%</span>
                    <span class="progress-end">100%</span>
                </div>

                <div class="grade-milestones">
                    <?php foreach ($gradeOrder as $g): ?>
                        <div class="grade-level grade-<?= strtolower($g) ?><?= $grade === $g ? ' active' : '' ?>">
                            <strong>Grade <?= $g ?></strong>
                            <span>(<?= htmlspecialchars($gradeRanges[$g]) ?>)</span>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="grade-target-label <?= $toA > 0 ? '' : 'reached' ?>">
                    <?php if ($toA > 0): ?>
                        <strong><?= number_format($toA, 2) ?></strong> more points to reach Grade A (<?= pct(GRADE_A) ?>%) on this year's score
                    <?php else: ?>
                        <i class="fa-solid fa-circle-check"></i> Grade A reached — keep it up
                    <?php endif; ?>
                </div>
            </div>

            <!-- 3. GRADE GAUGE (shows the level in English) -->
            <div class="dashboard-card">
                <div class="card-header">
                    <h2>Grade Level Gauge</h2>
                    <p>Where this year's score sits between Grade E and Grade A (out of 10)</p>
                </div>

                <div style="display:flex; justify-content:center;">
                    <svg viewBox="0 0 300 182" style="width:100%; max-width:380px; height:auto;" role="img"
                         aria-label="Gauge showing grade <?= htmlspecialchars($gradeLetter) ?>, score <?= number_format($gpa10, 2) ?> out of 10">
                        <?php foreach ($gradeOrder as $g): $a = $gaugeArcs[$g]; ?>
                            <path d="<?= $a['d'] ?>" fill="none" stroke="<?= $gradeColors[$g] ?>" stroke-width="22"
                                  opacity="<?= $grade === $g ? '1' : '0.45' ?>" />
                            <text x="<?= $a['lx'] ?>" y="<?= $a['ly'] ?>" text-anchor="middle"
                                  font-size="13" font-weight="800" fill="<?= $gradeColors[$g] ?>"><?= $g ?></text>
                        <?php endforeach; ?>

                        <line x1="150" y1="150" x2="<?= $needleX ?>" y2="<?= $needleY ?>" stroke="#0F172A" stroke-width="4" stroke-linecap="round" />
                        <circle cx="150" cy="150" r="8" fill="#0F172A" />

                        <text x="150" y="132" text-anchor="middle" font-size="34" font-weight="800"
                              fill="<?= $gradeColors[$gradeLetter] ?? '#475569' ?>"><?= htmlspecialchars($gradeLetter) ?></text>
                        <text x="150" y="174" text-anchor="middle" font-size="12" font-weight="800" fill="#0F172A"><?= number_format($gpa10, 2) ?> / 10</text>
                    </svg>
                </div>
                <p style="text-align:center; font-size:12px; color:#64748B; font-weight:600; margin-top:4px;">
                    Grade <?= htmlspecialchars($grade) ?> &middot; <?= htmlspecialchars($gradeInfo['en']) ?> (<?= $gradeRanges10[$gradeLetter] ?? 'not assessed' ?> / 10)
                </p>
            </div>

            <!-- 4. WHAT COUNTS: domain scores (best two count; Extra-Curricular /10) -->
            <div class="dashboard-card">
                <div class="card-header">
                    <h2>Domain Scores</h2>
                    <p>Club, Uniform Body and Sport out of 100; Extra-Curricular out of 10. The marker shows the Grade A level (80%).</p>
                </div>

                <div class="domain-bars">
                    <?php foreach ($domains as $key => $d):
                        $p   = $d['pct'];
                        $gap = max(0, (GRADE_A / SCORE_MAX) * $d['max'] - $d['score']); ?>
                        <div class="domain-bar <?= $key ?>">
                            <div class="domain-bar-head">
                                <span class="domain-bar-name"><?= $d['label'] ?>
                                </span>
                                <span class="domain-bar-score">
                                    <strong><?= number_format($d['score'], 2) ?></strong> / <?= (int)$d['max'] ?>
                                </span>
                            </div>
                            <div class="domain-track">
                                <div class="domain-fill" style="width: <?= $p ?>%;"></div>
                                <span class="target-marker" style="left: <?= pct(GRADE_A) ?>%;"></span>
                            </div>
                            <div class="domain-bar-note">
                                <?= $gap > 0 ? number_format($gap, 2) . ' marks to Grade A level' : 'At Grade A level' ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="insight-row">
                    <span class="insight good"><i class="fa-solid fa-arrow-trend-up"></i>
                        Strongest: <?= $domains[$strongest]['label'] ?></span>
                    <span class="insight focus"><i class="fa-solid fa-bullseye"></i>
                        Focus on: <?= $domains[$focusDomain]['label'] ?></span>
                    <?php if ($leftOut !== null && !$rank['all_zero']): ?>
                    <span class="insight"><i class="fa-solid fa-circle-info"></i>
                        <?= $domains[$leftOut]['label'] ?> is not included on 2 highest domain<?= $rank['tied'] ? ' (tied)' : '' ?></span>
                    <?php endif; ?>
                    <?php if ($pending > 0): ?>
                    <span class="insight wait"><i class="fa-solid fa-hourglass-half"></i>
                        <?= $pending ?> record<?= $pending > 1 ? 's' : '' ?> awaiting verification</span>
                    <?php endif; ?>
                </div>
            </div>

            <!-- 5. WHAT TO DO: where can I still gain marks -->
            <?php renderGainCard($gain, $componentDefs, $gainTitles, (int)$shownYear); ?>

            <!-- 5. HISTORY: domain scores by year -->
            <div class="dashboard-card">
                <div class="card-header">
                    <h2>Domain Scores by Year</h2>
                    <p>Club, Uniform Body and Sport score of each form (out of 100), and Extra-Curricular (out of 10, drawn as a share of 10). The dashed line is the Grade A level (80%).</p>
                </div>

                <div style="display:flex; justify-content:center;">
                    <svg viewBox="0 0 500 215" style="width:100%; max-width:640px; height:auto;" role="img"
                         aria-label="Grouped bar chart of the Club, Uniform Body and Sport score of each form">
                        <?php foreach ([0, 20, 40, 60, 80, 100] as $t): ?>
                            <line x1="40" y1="<?= $cmpY($t) ?>" x2="490" y2="<?= $cmpY($t) ?>" stroke="#E2E8F0" stroke-width="1" />
                            <text x="34" y="<?= $cmpY($t) + 3 ?>" text-anchor="end" font-size="9" font-weight="700" fill="#64748B"><?= $t ?></text>
                        <?php endforeach; ?>
                        <line x1="40" y1="<?= $cmpY(GRADE_A) ?>" x2="490" y2="<?= $cmpY(GRADE_A) ?>" stroke="#16A34A" stroke-width="1.2" stroke-dasharray="5 4" />

                        <?php foreach ([1, 2, 3, 4, 5] as $form):
                            $cx = 40 + 45 + ($form - 1) * 90;   // centre of the group
                            if (!isset($results[$form])): ?>
                                <text x="<?= $cx ?>" y="<?= $cmpY(0) - 6 ?>" text-anchor="middle" font-size="12" fill="#CBD5E1">-</text>
                            <?php else:
                                $bx = $cx - 34; ?>
                                <?php foreach ($cmpSeries as $col => $ser):
                                    $v    = (float)$results[$form][$col];
                                    $vPct = $v / $ser[2] * 100;          // share of this score's own maximum
                                    $h    = round(170 - $cmpY($vPct), 1); ?>
                                    <rect x="<?= $bx ?>" y="<?= $cmpY($vPct) ?>" width="15" height="<?= $h ?>" rx="3" fill="<?= $ser[1] ?>">
                                        <title>Form <?= $form ?> (<?= (int)$results[$form]['academic_year'] ?>) - <?= $ser[0] ?>: <?= number_format($v, 2) ?> / <?= $ser[2] ?></title>
                                    </rect>
                                    <text x="<?= $bx + 7.5 ?>" y="<?= $cmpY($vPct) - 3 ?>" text-anchor="middle" font-size="9" font-weight="800" fill="#0F172A"><?= number_format($v, $ser[2] === 10 ? 1 : 0) ?></text>
                                    <?php $bx += 17;
                                endforeach; ?>
                            <?php endif; ?>
                            <text x="<?= $cx ?>" y="188" text-anchor="middle" font-size="11" font-weight="800" fill="#173B57">Form <?= $form ?></text>
                            <?php if (isset($results[$form])): ?>
                                <text x="<?= $cx ?>" y="201" text-anchor="middle" font-size="9" font-weight="700" fill="#64748B"><?= (int)$results[$form]['academic_year'] ?></text>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </svg>
                </div>

                <div class="cmp-legend">
                    <?php foreach ($cmpSeries as $ser): ?>
                        <span><i style="background: <?= $ser[1] ?>;"></i><?= $ser[0] ?></span>
                    <?php endforeach; ?>
                </div>
            </div>

            <?php endif; ?>
        </div>
    </main>
</div>

<?php include 'includes/chatbot_widget.php'; // KokoBot, the PAJSK chat coach ?>
<script>
    const menuButton  = document.getElementById("menuButton");
    const sidebar     = document.getElementById("sidebar");
    const mainContent = document.getElementById("mainContent");

    if (menuButton && sidebar && mainContent) {
        menuButton.addEventListener("click", function () {
            sidebar.classList.toggle("collapsed");
            mainContent.classList.toggle("expanded");
        });
    }

    (function () {
        let currentSig = <?= json_encode($liveSignature ?? '') ?>;
        const checkUrl = "api/live_score_check.php?year=<?= (int)$shownYear ?>";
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
</body>
</html>