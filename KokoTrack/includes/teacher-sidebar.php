<?php
// Reusable teacher sidebar. Expects $teacher (with school_name) to be set by the page.
$currentPage = basename($_SERVER['PHP_SELF']);
$sidebarYear = $academicYear ?? $currentYear ?? date('Y');

$mainMenu = [
    ['teacher-dashboard.php',       'DASHBOARD',           'fa-solid fa-chart-pie'],
    ['teacher-attendance.php',      'ATTENDANCE',          'fa-solid fa-calendar-check'],
    ['teacher-submit-form.php',     'SUBMIT FORM',         'fa-solid fa-file-pen'],
    ['teacher-verification.php',    'VERIFICATION',        'fa-solid fa-clipboard-check'],
    ['teacher-performance.php',     'STUDENT PERFORMANCE', 'fa-solid fa-chart-bar'],
    ['student-profile-teacher.php', 'STUDENT PROFILE',     'fa-solid fa-id-card'],
    ['teacher-events.php',          'EVENTS',              'fa-solid fa-trophy'],
];

$accountMenu = [
    ['teacher-profile.php',    'PROFILE',    'fa-solid fa-user'],
    ['teacher-guidelines.php', 'GUIDELINES', 'fa-solid fa-circle-question'],
    ['logout.php',             'LOGOUT',     'fa-solid fa-right-from-bracket'],
];
?>
<!-- REUSABLE TEACHER SIDEBAR -->
<aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
        <a href="teacher-dashboard.php" class="brand-link">
            <img src="images/kokotrack_logo.png" alt="KokoTrack Logo" class="sidebar-logo-img">
        </a>
        <span>KOKOTRACK</span>
    </div>

    <div class="school-info">
        <span class="school-name"><?= htmlspecialchars($teacher['school_name'] ?? '') ?></span>
        <div class="year-box">
            <i class="fa-regular fa-calendar"></i>
            <span>Academic Year <?= htmlspecialchars((string)$sidebarYear) ?></span>
        </div>
    </div>

    <nav class="sidebar-nav">
        <span class="nav-section">MAIN MENU</span>
        <?php foreach ($mainMenu as [$href, $label, $icon]): ?>
            <a href="<?= $href ?>" class="nav-item <?= ($currentPage === $href) ? 'active' : '' ?>">
                <span class="nav-icon"><i class="<?= $icon ?>"></i></span>
                <span><?= $label ?></span>
            </a>
        <?php endforeach; ?>

        <span class="nav-section">ACCOUNT</span>
        <?php foreach ($accountMenu as [$href, $label, $icon]): ?>
            <a href="<?= $href ?>" class="nav-item <?= ($currentPage === $href) ? 'active' : '' ?>">
                <span class="nav-icon"><i class="<?= $icon ?>"></i></span>
                <span><?= $label ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
</aside>