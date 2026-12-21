<!-- REUSABLE TOPBAR COMPONENT -->
<header class="topbar">
    <div class="topbar-left">
        <button type="button" class="menu-button" id="menuButton" aria-label="Open or close menu">
            <span></span><span></span><span></span>
        </button>
        <span class="page-title"><?= htmlspecialchars($pageTitle ?? 'DASHBOARD') ?></span>
    </div>

    <div class="topbar-right">

        <div class="user-profile">
            <svg class="user-icon" viewBox="0 0 24 24">
                <circle cx="12" cy="7" r="4"/>
                <path d="M4 21C4 16.5 7.5 14 12 14C16.5 14 20 16.5 20 21"/>
            </svg>
            <div class="user-meta">
                <?php if (isset($studentName)): ?>
                    <span class="user-name"><?= htmlspecialchars($studentName) ?></span>
                    <span class="user-role"><?= htmlspecialchars($className ?? $current_class ?? 'Student') ?></span>
                <?php elseif (isset($teacherName)): ?>
                    <span class="user-name"><?= htmlspecialchars($teacherName) ?></span>
                    <span class="user-role"><?= htmlspecialchars($teacherPosition ?? 'Teacher') ?></span>
                <?php else: ?>
                    <span class="user-name"><?= htmlspecialchars($_SESSION['username'] ?? 'User') ?></span>
                    <span class="user-role"><?= htmlspecialchars(strtoupper($userRole ?? 'STUDENT')) ?></span>
                <?php endif; ?>
            </div>
        </div>
    </div>
</header>