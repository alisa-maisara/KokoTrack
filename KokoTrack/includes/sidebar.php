<?php
$currentPage = basename($_SERVER['PHP_SELF']);

$mainMenu = [
    ['student-dashboard.php',  'DASHBOARD',    'fa-solid fa-chart-pie'],
    ['student-form.php',       'FORMS',        'fa-solid fa-file-pen'],
    ['student-submission.php', 'FORM REPORT',  'fa-solid fa-folder-open'],
    ['student-attendance.php', 'ATTENDANCE',   'fa-solid fa-calendar-check'],
    ['student-result.php',     'MY RESULTS',   'fa-solid fa-file-lines'],
    ['student-register.php',   'REGISTRATION', 'fa-solid fa-pen-to-square'],
];

$accountMenu = [
    ['student-profile.php',    'PROFILE',      'fa-solid fa-user'],
    ['student-guidelines.php', 'GUIDELINES',   'fa-solid fa-circle-question'],
    ['logout.php',             'LOGOUT',       'fa-solid fa-right-from-bracket'],
];
?>
<!-- REUSABLE SIDEBAR COMPONENT -->
<aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
       <a href="student-dashboard.php" class="brand-link">
            <img src="images/kokotrack_logo.png" alt="KokoTrack Logo" class="sidebar-logo-img">
        </a>
        <span>KOKOTRACK</span>
    </div>

    <div class="school-info">
        <span class="school-name"><?= htmlspecialchars($institution ?? '') ?></span>
        <div class="year-box">
            <i class="fa-regular fa-calendar"></i>
            <span>Academic Year <?= htmlspecialchars($academicYear ?? date('Y')) ?></span>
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