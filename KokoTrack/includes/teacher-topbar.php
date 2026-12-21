<?php
$pageTitle         = $pageTitle ?? '';
$notificationCount = (int)($notificationCount ?? 0);
?>
<!-- REUSABLE TEACHER TOPBAR -->
<header class="topbar">
    <div class="topbar-left">
        <button type="button" class="menu-button" id="menuButton" aria-label="Open or close menu">
            <span></span><span></span><span></span>
        </button>
        <span class="page-title"><?= htmlspecialchars($pageTitle) ?></span>
    </div>

    <div class="topbar-right">

        <div class="user-profile">
            <svg class="user-icon" viewBox="0 0 24 24">
                <circle cx="12" cy="7" r="4"/>
                <path d="M4 21C4 16.5 7.5 14 12 14C16.5 14 20 16.5 20 21"/>
            </svg>
            <div class="user-meta">
                <span class="user-name"><?= htmlspecialchars($teacherName ?? '') ?></span>
                <span class="user-role"><?= htmlspecialchars($teacherPosition ?? '') ?></span>
            </div>
        </div>
    </div>
</header>

<script>
(function () {
    var menuButton  = document.getElementById("menuButton");
    var sidebar     = document.getElementById("sidebar");
    var mainContent = document.getElementById("mainContent");
    if (!menuButton || !sidebar || !mainContent) return;

    // On phones the sidebar starts closed
    if (window.innerWidth <= 650) {
        sidebar.classList.add("collapsed");
        mainContent.classList.add("expanded");
    }

    menuButton.addEventListener("click", function () {
        sidebar.classList.toggle("collapsed");
        mainContent.classList.toggle("expanded");
    });
})();
</script>