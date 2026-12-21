<?php
session_start();
require_once 'db_conn.php';
require_once 'includes/student_data.php';
require_once __DIR__ . '/includes/pajsk_calculator.php'; // the PAJSK attendance table (score_matrix.php)

$currentPage = basename($_SERVER['PHP_SELF']);
$pageTitle   = 'ATTENDANCE';

/* Same rule as student-result.php:
   12 meetings = full 40 marks. The teacher records attendance, so each
   meeting is simply Present, Absent or Not recorded (no pending state). */
const ATT_MEETINGS  = 12;
const ATT_MAX_SCORE = 40;

$domainLabels = [
    'Club'         => 'Club / Persatuan',
    'Uniform Body' => 'Uniformed Body / Badan Beruniform',
    'Sport'        => 'Sports / Sukan',
];

/* ---------- Load approved attendance for each registered domain (read-only) ---------- */
$attStmt = $conn->prepare("
    SELECT activity_name, attendance_status, activity_date, verification_note
    FROM ATTENDANCE
    WHERE cocurriculum_id = ?
      AND verification_status = 'Approved'
");

if (!$attStmt) {
    die("Failed to prepare attendance query: " . $conn->error);
}

$attendance = [];

foreach ($assigned as $category => $domainRow) {
    $meetings = array_fill(1, ATT_MEETINGS, null);
    $present  = 0;
    $recorded = 0;

    if ($domainRow) {
        $cocuId = (int)$domainRow['cocurriculum_id'];
        $attStmt->bind_param('i', $cocuId);
        $attStmt->execute();
        $result = $attStmt->get_result();

        while ($a = $result->fetch_assoc()) {
            // Teacher saves each meeting as "Meeting 1" ... "Meeting 12"
            if (!preg_match('/^Meeting (\d+)$/', $a['activity_name'], $m)) {
                continue;
            }
            $n = (int)$m[1];
            if ($n < 1 || $n > ATT_MEETINGS) {
                continue;
            }
            $meetings[$n] = $a;
            $recorded++;

            if ($a['attendance_status'] === 'Present') {
                $present++;
            }
        }
    }

    $attendance[$category] = [
        'meetings' => $meetings,
        'present'  => $present,
        'recorded' => $recorded,
        // Same table as the saved result (Jadual 10A): for example 7 meetings = 23.21, not 23
        'score'    => calculateAttendanceScore($present, ATT_MEETINGS),
    ];
}

/* ---------- Summary of all registered domains: how many of the meetings are in each state ---------- */
$summary = ['present' => 0, 'absent' => 0, 'none' => 0];
$summaryMarks = 0.0;
$registeredDomains = 0;
foreach ($assigned as $category => $domainRow) {
    if (!$domainRow) continue;
    $registeredDomains++;
    $summaryMarks += $attendance[$category]['score'];
    foreach ($attendance[$category]['meetings'] as $a) {
        if (!$a)                                          { $summary['none']++; }
        elseif ($a['attendance_status'] === 'Present')    { $summary['present']++; }
        else                                              { $summary['absent']++; }
    }
}
$summaryTotal  = array_sum($summary);
$summaryColors = ['present' => '#16A34A', 'absent' => '#EF4444', 'none' => '#CBD5E1'];
$summaryLabels = ['present' => 'Present', 'absent' => 'Absent', 'none' => 'Not recorded'];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>KokoTrack - My Attendance</title>

    <link rel="stylesheet" href="css/student-attendance.css">
    <link rel="stylesheet" href="css/layout.css">
    <link rel="stylesheet" href="css/ui.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">

    <style>
        .att-summary { display: flex; flex-wrap: wrap; align-items: center; gap: 24px; }
        .att-donut { width: 150px; height: 150px; flex: 0 0 150px; }
        .att-summary-list { list-style: none; margin: 0; padding: 0; flex: 1; min-width: 220px; }
        .att-summary-list li { display: flex; align-items: center; gap: 8px; padding: 4px 0; font-size: 13px; color: #334155; }
        .att-summary-list i { width: 11px; height: 11px; border-radius: 3px; flex: 0 0 11px; }
        .att-summary-list span { flex: 1; }
        .att-summary-list strong { color: #0F172A; }
        .att-summary-total { margin-top: 8px; font-size: 12px; color: #64748B; font-weight: 600; }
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
                        <h1>Attendance</h1>
                        <p>Meetings recorded by your advisor teachers for Academic Year <?= (int)$academicYear ?>. / Kehadiran anda.</p>
                    </div>
                </div>

                <div class="att-legend">
                    <span><i class="att-dot present"></i> Present</span>
                    <span><i class="att-dot absent"></i> Absent</span>
                    <span><i class="att-dot none"></i> Not recorded</span>
                </div>

                <?php if ($registeredDomains > 0): ?>
                    <section class="dashboard-card att-card">
                        <div class="att-card-header">
                            <div>
                                <h2>Attendance Summary</h2>
                                <p>All your registered domains together (<?= $registeredDomains ?> &times; <?= ATT_MEETINGS ?> meetings).</p>
                            </div>
                        </div>

                        <div class="att-summary">
                            <svg class="att-donut" viewBox="0 0 42 42" role="img" aria-label="Donut chart of attendance states">
                                <circle cx="21" cy="21" r="15.9155" fill="none" stroke="#EEF2F6" stroke-width="7" />
                                <?php $offset = 25.0;
                                foreach ($summary as $state => $count):
                                    if ($count <= 0) continue;
                                    $share = ($count / $summaryTotal) * 100; ?>
                                    <circle cx="21" cy="21" r="15.9155" fill="none" stroke="<?= $summaryColors[$state] ?>" stroke-width="7"
                                            stroke-dasharray="<?= round($share, 3) ?> <?= round(100 - $share, 3) ?>"
                                            stroke-dashoffset="<?= round($offset, 3) ?>">
                                        <title><?= $summaryLabels[$state] ?>: <?= $count ?></title>
                                    </circle>
                                    <?php $offset -= $share;
                                endforeach; ?>
                                <text x="21" y="20.5" text-anchor="middle" font-size="7" font-weight="800" fill="#0F172A"><?= $summary['present'] ?></text>
                                <text x="21" y="26" text-anchor="middle" font-size="3" font-weight="700" fill="#64748B">present</text>
                            </svg>

                            <div style="flex:1; min-width:220px;">
                                <ul class="att-summary-list">
                                    <?php foreach ($summary as $state => $count): ?>
                                        <li><i style="background: <?= $summaryColors[$state] ?>;"></i><span><?= $summaryLabels[$state] ?></span><strong><?= $count ?></strong></li>
                                    <?php endforeach; ?>
                                </ul>
                                <div class="att-summary-total">
                                    Attendance marks so far: <strong><?= number_format($summaryMarks, 2) ?></strong> / <?= ATT_MAX_SCORE * $registeredDomains ?>
                                </div>
                            </div>
                        </div>
                    </section>
                <?php endif; ?>

                <?php foreach ($domainLabels as $category => $label):
                    $domainRow = $assigned[$category] ?? null;
                    $data      = $attendance[$category];
                    $percent   = (int)round(min($data['present'], ATT_MEETINGS) / ATT_MEETINGS * 100);
                ?>
                    <section class="dashboard-card att-card">

                        <div class="att-card-header">
                            <div>
                                <h2><?= htmlspecialchars($label) ?></h2>
                                <p>
                                    <?php if ($domainRow): ?>
                                        <?= htmlspecialchars($domainRow['activity_name']) ?>
                                    <?php else: ?>
                                        Not registered yet
                                    <?php endif; ?>
                                </p>
                            </div>

                            <?php if ($domainRow): ?>
                                <div class="att-score">
                                    <strong><?= (int)$data['present'] ?> / <?= ATT_MEETINGS ?></strong>
                                    <span>meetings attended</span>
                                    <em><?= number_format($data['score'], 2) ?> / <?= ATT_MAX_SCORE ?> marks</em>
                                </div>
                            <?php endif; ?>
                        </div>

                        <?php if (!$domainRow): ?>
                            <div class="att-note">
                                Register for this domain first on the <a href="student-register.php?year=<?= (int)$academicYear ?>">Registration</a> page.
                            </div>

                        <?php else: ?>

                            <div class="att-progress" aria-hidden="true">
                                <div class="att-progress-fill" style="width: <?= $percent ?>%;"></div>
                            </div>

                            <?php if (($domainRow['verification_status'] ?? '') !== 'Approved'): ?>
                                <div class="att-note">
                                    Attendance is recorded once your registration for this domain is approved.
                                </div>
                            <?php endif; ?>

                            <div class="att-grid">
                                <?php foreach ($data['meetings'] as $n => $a):
                                    if (!$a) {
                                        $cls = 'none';
                                        $text = 'Not recorded';
                                    } elseif ($a['attendance_status'] === 'Present') {
                                        $cls = 'present';
                                        $text = 'Present';
                                    } else {
                                        $cls = 'absent';
                                        $text = 'Absent';
                                    }

                                    $dateText = ($a && !empty($a['activity_date']))
                                        ? date('d M Y', strtotime($a['activity_date']))
                                        : '';
                                    $reason = ($a && $cls === 'absent') ? trim((string)($a['verification_note'] ?? '')) : '';
                                ?>
                                    <div class="att-tile <?= $cls ?>" <?= $reason !== '' ? 'title="Reason: ' . htmlspecialchars($reason) . '"' : '' ?>>
                                        <span class="att-tile-no">Meeting <?= (int)$n ?></span>
                                        <strong class="att-tile-status"><?= $text ?></strong>
                                        <small class="att-tile-date"><?= $dateText !== '' ? htmlspecialchars($dateText) : '&nbsp;' ?></small>
                                        <?php if ($reason !== ''): ?>
                                            <small class="att-tile-reason"><?= htmlspecialchars($reason) ?></small>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                        <?php endif; ?>

                    </section>
                <?php endforeach; ?>

                <p class="att-footnote">
                    Each domain is marked out of <?= ATT_MAX_SCORE ?> for attendance, using the PAJSK attendance table (for example 7 meetings = 23.21 marks). Attending all <?= ATT_MEETINGS ?> meetings in the year gives the full marks.
                </p>

            </div>

        </main>

    </div>
    <script>
        const menuButton = document.getElementById("menuButton");
        const sidebar = document.getElementById("sidebar");
        const mainContent = document.getElementById("mainContent");

        if (menuButton && sidebar && mainContent) {
            menuButton.addEventListener("click", function () {
                sidebar.classList.toggle("collapsed");
                mainContent.classList.toggle("expanded");
            });
        }
    </script>

</body>
</html>