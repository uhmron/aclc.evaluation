<?php

function adminUiRoleLabel(string $role): string
{
    return str_replace('_', ' ', $role);
}

function renderAdminUiStyles(string $primaryColor = '#1F24AD'): void
{
    ?>
    <style>
        :root {
            --admin-primary: <?= htmlspecialchars($primaryColor) ?>;
            --admin-bg: #f4f6fb;
            --admin-surface: #ffffff;
            --admin-surface-soft: #f8fafc;
            --admin-border: #e2e8f0;
            --admin-text: #111827;
            --admin-muted: #64748b;
            --admin-dark-bg: #0f1218;
            --admin-dark-surface: #171b24;
            --admin-dark-surface-soft: #202633;
            --admin-dark-border: #2f3746;
            --admin-dark-text: #f8fafc;
            --admin-dark-muted: #aab4c4;
        }
        body[data-theme="dark"] {
            background: var(--admin-dark-bg);
            color: var(--admin-dark-text);
        }
        .admin-topbar,
        .navbar.admin-topbar {
            background-color: var(--admin-primary) !important;
            box-shadow: 0 6px 18px rgba(15, 23, 42, 0.12);
            left: 0;
            position: fixed;
            right: 0;
            top: 0;
            z-index: 1000;
        }
        .admin-topbar .navbar-brand {
            min-height: 55px;
        }
        .admin-topbar .navbar-nav .nav-item {
            margin: 0 !important;
            padding: 0 !important;
            position: relative;
        }
        .admin-topbar .navbar-nav .dropdown-toggle {
            margin: 0 !important;
            padding: 0.5rem 0.75rem !important;
            pointer-events: auto !important;
        }
        .admin-topbar .navbar-nav .dropdown-toggle::after {
            margin-left: 0.4rem;
            transition: transform 0.2s ease;
            vertical-align: middle;
        }
        .admin-topbar .navbar-nav .dropdown-toggle[aria-expanded="true"]::after {
            transform: rotate(180deg);
        }
        .admin-topbar .navbar-nav .dropdown-toggle img {
            transition: border-color 0.2s ease, transform 0.2s ease;
        }
        .admin-topbar .navbar-nav .dropdown-toggle:hover img {
            border-color: #fff !important;
            transform: scale(1.05);
        }
        .admin-topbar .btn-light {
            border: 0;
            color: var(--admin-primary);
            font-weight: 600;
        }
        .admin-topbar .btn-light:hover,
        .admin-topbar .btn-light:focus {
            background: #eef2ff;
            color: var(--admin-primary);
        }
        .admin-sidebar,
        #adminTabs.admin-sidebar {
            background: var(--admin-surface);
            border: 0;
            border-right: 1px solid var(--admin-border);
            border-radius: 0;
            box-shadow: 8px 0 24px rgba(15, 23, 42, 0.04);
            display: flex;
            flex-direction: column;
            gap: 4px;
            height: calc(100vh - 71px);
            left: 0;
            margin: 0;
            overflow-y: auto;
            padding: 12px;
            position: fixed;
            top: 71px;
            width: 260px;
            z-index: 900;
        }
        .admin-sidebar .nav-item,
        #adminTabs.admin-sidebar .nav-item {
            width: 100%;
        }
        .admin-sidebar .sidebar-link,
        #adminTabs.admin-sidebar .nav-link {
            align-items: center;
            background: transparent !important;
            border: 0;
            border-radius: 6px;
            color: #334155 !important;
            display: flex;
            gap: 12px;
            padding: 10px 12px;
            text-align: left;
            text-decoration: none;
            width: 100%;
        }
        .admin-sidebar .sidebar-link i,
        #adminTabs.admin-sidebar .nav-link i {
            align-items: center;
            display: inline-flex;
            font-size: 1.18rem;
            justify-content: center;
            width: 34px;
        }
        .admin-sidebar .sidebar-link:hover,
        #adminTabs.admin-sidebar .nav-link:hover {
            background: color-mix(in srgb, var(--admin-primary) 10%, white) !important;
            color: var(--admin-primary) !important;
        }
        .admin-sidebar .sidebar-link.active,
        #adminTabs.admin-sidebar .nav-link.active {
            background: var(--admin-primary) !important;
            color: #fff !important;
            font-weight: 700;
        }
        .admin-sidebar .sidebar-divider,
        #adminTabs.admin-sidebar .sidebar-divider {
            border-top: 1px solid var(--admin-border);
            margin: 8px 4px;
        }
        .admin-sidebar .sidebar-title,
        .admin-sidebar .sidebar-label,
        #adminTabs.admin-sidebar .sidebar-label {
            color: var(--admin-muted);
            font-size: 0.72rem;
            font-weight: 700;
            padding: 4px 12px;
            text-transform: uppercase;
        }
        .admin-sidebar .sidebar-admin,
        #adminTabs.admin-sidebar .sidebar-admin {
            align-items: center;
            border-bottom: 1px solid var(--admin-border);
            display: flex;
            gap: 12px;
            margin-bottom: 8px;
            padding: 4px 12px 12px;
            width: 100%;
        }
        .admin-sidebar .sidebar-admin img,
        #adminTabs.admin-sidebar .sidebar-admin img {
            border: 2px solid color-mix(in srgb, var(--admin-primary) 22%, transparent);
            border-radius: 50%;
            flex: 0 0 auto;
            height: 34px;
            object-fit: cover;
            width: 34px;
        }
        .admin-sidebar .sidebar-admin-text,
        #adminTabs.admin-sidebar .sidebar-admin-text {
            min-width: 0;
        }
        .admin-sidebar .sidebar-admin-name,
        #adminTabs.admin-sidebar .sidebar-admin-name {
            color: var(--admin-text);
            font-weight: 700;
            line-height: 1.2;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .admin-sidebar .sidebar-admin-role,
        #adminTabs.admin-sidebar .sidebar-admin-role {
            color: var(--admin-muted);
            font-size: 0.78rem;
            margin-top: 2px;
            overflow: hidden;
            text-overflow: ellipsis;
            text-transform: capitalize;
            white-space: nowrap;
        }
        body[data-theme="dark"] .admin-sidebar,
        body[data-theme="dark"] #adminTabs.admin-sidebar {
            background: var(--admin-dark-surface);
            border-color: var(--admin-dark-border);
            box-shadow: 8px 0 24px rgba(0, 0, 0, 0.18);
        }
        body[data-theme="dark"] .admin-sidebar .sidebar-title,
        body[data-theme="dark"] .admin-sidebar .sidebar-label,
        body[data-theme="dark"] .admin-sidebar .sidebar-admin-role,
        body[data-theme="dark"] #adminTabs.admin-sidebar .sidebar-label,
        body[data-theme="dark"] #adminTabs.admin-sidebar .sidebar-admin-role {
            color: var(--admin-dark-muted) !important;
        }
        body[data-theme="dark"] .admin-sidebar .sidebar-link,
        body[data-theme="dark"] #adminTabs.admin-sidebar .nav-link {
            background: transparent !important;
            color: #dbe4f0 !important;
        }
        body[data-theme="dark"] .admin-sidebar .sidebar-link:hover,
        body[data-theme="dark"] #adminTabs.admin-sidebar .nav-link:hover {
            background: rgba(255, 255, 255, 0.09) !important;
            color: var(--admin-dark-text) !important;
        }
        body[data-theme="dark"] .admin-sidebar .sidebar-link.active,
        body[data-theme="dark"] #adminTabs.admin-sidebar .nav-link.active {
            background: var(--admin-primary) !important;
            color: #fff !important;
        }
        body[data-theme="dark"] .admin-sidebar .sidebar-admin-name,
        body[data-theme="dark"] #adminTabs.admin-sidebar .sidebar-admin-name {
            color: var(--admin-dark-text);
        }
        .admin-profile-menu {
            backdrop-filter: blur(10px);
            background: rgba(255, 255, 255, 0.98) !important;
            border: 0;
            border-radius: 8px;
            box-shadow: 0 16px 34px rgba(15, 23, 42, 0.16);
            display: block;
            left: auto !important;
            margin-top: 0.5rem !important;
            min-width: 280px;
            opacity: 0;
            overflow: hidden;
            padding: 8px;
            position: absolute !important;
            right: 0 !important;
            top: 100% !important;
            transform: translateY(-12px) scale(0.96);
            transform-origin: top right;
            transition: opacity 0.2s ease, transform 0.2s ease, visibility 0.2s ease;
            visibility: hidden;
            z-index: 1050 !important;
        }
        .admin-profile-menu.show {
            opacity: 1;
            transform: translateY(0) scale(1);
            visibility: visible;
        }
        .admin-profile-menu .dropdown-header {
            background: var(--admin-surface-soft) !important;
            border-radius: 8px;
            color: var(--admin-text) !important;
            margin: 0 0 6px;
            padding: 14px 12px !important;
        }
        .admin-profile-menu .dropdown-header .text-muted {
            color: var(--admin-muted) !important;
        }
        .admin-profile-menu .dropdown-divider {
            border-top: 1px solid var(--admin-border);
            margin: 6px 0;
            opacity: 1;
        }
        .profile-menu-view.d-none {
            display: none !important;
        }
        .admin-profile-menu .dropdown-item {
            align-items: center;
            border-radius: 6px;
            color: #334155;
            display: flex;
            gap: 10px;
            padding: 10px 12px;
        }
        .admin-profile-menu .dropdown-item i.ms-auto {
            margin-left: auto !important;
        }
        .admin-profile-menu .dropdown-item:hover,
        .admin-profile-menu .dropdown-item:focus {
            background: color-mix(in srgb, var(--admin-primary) 10%, white);
            color: var(--admin-primary);
        }
        .admin-profile-menu .dropdown-item.text-danger {
            color: #dc2626 !important;
        }
        .admin-profile-menu .dropdown-item.text-danger:hover,
        .admin-profile-menu .dropdown-item.text-danger:focus {
            background: #fee2e2;
            color: #b91c1c !important;
        }
        .admin-profile-menu .display-option {
            justify-content: space-between;
            width: 100%;
        }
        .admin-profile-menu .display-option .bi-check-circle-fill {
            color: var(--admin-primary);
        }
        .role-badge {
            background: var(--admin-primary);
            border-radius: 20px;
            color: #fff;
            display: inline-block;
            font-size: 12px;
            padding: 5px 12px;
            text-transform: capitalize;
        }
        body[data-theme="dark"] .admin-profile-menu {
            background: var(--admin-dark-surface-soft) !important;
            border-color: var(--admin-dark-border);
            box-shadow: 0 12px 28px rgba(0, 0, 0, 0.45);
            color: var(--admin-dark-text);
        }
        body[data-theme="dark"] .admin-profile-menu .dropdown-header {
            background: var(--admin-dark-surface) !important;
            color: var(--admin-dark-text) !important;
        }
        body[data-theme="dark"] .admin-profile-menu .dropdown-header .text-muted {
            color: var(--admin-dark-muted) !important;
        }
        body[data-theme="dark"] .admin-profile-menu .dropdown-item {
            color: #dbe4f0 !important;
        }
        body[data-theme="dark"] .admin-profile-menu .dropdown-item:hover,
        body[data-theme="dark"] .admin-profile-menu .dropdown-item:focus,
        body[data-theme="dark"] .admin-profile-menu .display-option.is-active {
            background: rgba(255, 255, 255, 0.09) !important;
            color: var(--admin-dark-text) !important;
        }
        body[data-theme="dark"] .admin-profile-menu .dropdown-item.text-danger {
            color: #f87171 !important;
        }
        body[data-theme="dark"] .admin-profile-menu .dropdown-item.text-danger:hover,
        body[data-theme="dark"] .admin-profile-menu .dropdown-item.text-danger:focus {
            background: rgba(248, 113, 113, 0.14) !important;
            color: #fecaca !important;
        }
        body[data-theme="dark"] .admin-profile-menu .dropdown-divider {
            background: none;
            border-top-color: var(--admin-dark-border) !important;
        }
        body[data-theme="dark"] .admin-profile-menu .display-option .bi-check-circle-fill {
            color: #fff;
        }
        @media (max-width: 991.98px) {
            .admin-sidebar,
            #adminTabs.admin-sidebar {
                border: 1px solid rgba(0, 0, 0, 0.08);
                border-radius: 8px;
                height: auto;
                margin: 16px;
                position: static;
                width: auto;
            }
        }
    </style>
    <?php
}

function renderAdminTopbar(array $options): void
{
    $title = $options['title'] ?? 'Admin Dashboard';
    $profilePic = $options['profile_pic'] ?? '../images/default.png';
    $adminName = $options['admin_name'] ?? 'Admin';
    $adminEmail = $options['admin_email'] ?? '';
    $adminRole = $options['admin_role'] ?? 'admin';
    $primaryColor = $options['primary_color'] ?? '#1F24AD';
    $generateLink = $options['generate_link'] ?? true;
    $generateAsModal = $options['generate_as_modal'] ?? false;
    ?>
    <nav class="navbar navbar-expand-lg navbar-dark no-print admin-topbar" style="background-color: <?= htmlspecialchars($primaryColor) ?>;">
        <div class="container-fluid">
            <a class="navbar-brand d-flex align-items-center" href="dashboard.php">
                <img src="../images/logo.png" alt="ACLC Logo" height="45" class="me-2">
                <span class="fw-bold fs-5" style="font-family: Montserrat, sans-serif;"><?= htmlspecialchars($title) ?></span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarMain">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarMain">
                <ul class="navbar-nav ms-auto align-items-center">
                    <?php if ($generateLink): ?>
                        <li class="nav-item">
                            <?php if ($generateAsModal): ?>
                                <button type="button" class="btn btn-light btn-sm ms-lg-2 my-2 my-lg-0" data-bs-toggle="modal" data-bs-target="#generateTokenModal">
                                    <i class="bi bi-link-45deg"></i> Generate Link
                                </button>
                            <?php else: ?>
                                <a class="btn btn-light btn-sm ms-lg-2 my-2 my-lg-0" href="dashboard.php">
                                    <i class="bi bi-link-45deg"></i> Generate Link
                                </a>
                            <?php endif; ?>
                        </li>
                    <?php endif; ?>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" id="profileDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false" style="gap:0;">
                            <img src="<?= htmlspecialchars($profilePic) ?>" alt="Profile" class="rounded-circle" width="35" height="35" style="object-fit: cover; border: 2px solid rgba(255,255,255,0.3);">
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end admin-profile-menu" aria-labelledby="profileDropdown" id="profileMenu">
                            <li class="profile-menu-view" id="profileMainMenu">
                                <div class="dropdown-header text-center py-2">
                                    <img src="<?= htmlspecialchars($profilePic) ?>" alt="Admin Avatar" class="rounded-circle mb-2" width="50" height="50" style="object-fit: cover; border: 2px solid <?= htmlspecialchars($primaryColor) ?>;">
                                    <div><strong><?= htmlspecialchars($adminName) ?></strong></div>
                                    <small class="text-muted"><?= htmlspecialchars($adminEmail) ?></small>
                                    <div class="mt-1"><span class="role-badge"><?= htmlspecialchars(adminUiRoleLabel($adminRole)) ?></span></div>
                                </div>
                                <hr class="dropdown-divider">
                                <a class="dropdown-item" href="dashboard.php"><i class="bi bi-speedometer2"></i> Dashboard</a>
                                <a class="dropdown-item" href="analytics.php"><i class="bi bi-graph-up"></i> Analytics</a>
                                <button type="button" class="dropdown-item" id="openSettingsMenu"><i class="bi bi-gear"></i> Settings <i class="bi bi-chevron-right ms-auto"></i></button>
                                <button type="button" class="dropdown-item" id="openDisplayMenu"><i class="bi bi-display"></i> Display <i class="bi bi-chevron-right ms-auto"></i></button>
                                <hr class="dropdown-divider">
                                <a class="dropdown-item text-danger" href="logout.php"><i class="bi bi-box-arrow-right"></i> Logout</a>
                            </li>
                            <li class="profile-menu-view d-none" id="profileDisplayMenu">
                                <button type="button" class="dropdown-item fw-bold" id="backToProfileMenu"><i class="bi bi-arrow-left"></i> Display</button>
                                <hr class="dropdown-divider">
                                <div class="px-3 pb-2"><div class="fw-bold">Dark mode</div><small class="text-muted">Adjust the appearance of admin pages.</small></div>
                                <button type="button" class="dropdown-item display-option" data-display-mode="light"><span>Off</span><i class="bi bi-circle"></i></button>
                                <button type="button" class="dropdown-item display-option" data-display-mode="dark"><span>On</span><i class="bi bi-circle"></i></button>
                            </li>
                            <li class="profile-menu-view d-none" id="profileSettingsMenu">
                                <button type="button" class="dropdown-item fw-bold" id="backFromSettingsMenu"><i class="bi bi-arrow-left"></i> Settings</button>
                                <hr class="dropdown-divider">
                                <a class="dropdown-item" href="settings.php"><i class="bi bi-person-circle"></i> Account settings</a>
                                <a class="dropdown-item" href="activity_logs.php"><i class="bi bi-clock-history"></i> Activity Logs</a>
                            </li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
    <?php
}

function renderAdminSidebar(array $options): void
{
    $profilePic = $options['profile_pic'] ?? '../images/default.png';
    $adminName = $options['admin_name'] ?? 'Admin';
    $adminRole = $options['admin_role'] ?? 'admin';
    $mode = $options['mode'] ?? 'dashboard';
    $active = $options['active'] ?? 'dashboard';
    $isDashboardPage = (($options['dashboard_page'] ?? false) === true);
    $sidebarClasses = 'admin-sidebar no-print' . ($isDashboardPage ? ' nav flex-column' : '');
    $sidebarAttrs = $isDashboardPage ? ' id="adminTabs" role="tablist"' : '';
    $dashboardTabs = [
        'dashboard' => ['Dashboard', 'bi-speedometer2', '#dashboard'],
        'teachers' => ['Teachers', 'bi-people', '#teachers'],
        'students' => ['Students', 'bi-person-lines-fill', '#students'],
        'subjects' => ['Subjects', 'bi-book', '#subjects'],
        'parts' => ['Question Parts', 'bi-layers', '#parts'],
        'questions' => ['Questions', 'bi-question-circle', '#questions'],
        'evaluations' => ['Evaluations', 'bi-chat-dots', '#evaluations'],
    ];
    ?>
    <aside class="<?= htmlspecialchars($sidebarClasses) ?>"<?= $sidebarAttrs ?>>
        <div class="sidebar-admin">
            <img src="<?= htmlspecialchars($profilePic) ?>" alt="Admin">
            <div class="sidebar-admin-text">
                <div class="sidebar-admin-name"><?= htmlspecialchars($adminName) ?></div>
                <div class="sidebar-admin-role"><?= htmlspecialchars(adminUiRoleLabel($adminRole)) ?></div>
            </div>
        </div>
        <?php if ($mode === 'settings'): ?>
            <div class="sidebar-title sidebar-label">Settings</div>
            <a class="sidebar-link <?= $active === 'settings' ? 'active' : '' ?>" href="settings.php"><i class="bi bi-person-circle"></i> Account settings</a>
            <a class="sidebar-link <?= $active === 'activity_logs' ? 'active' : '' ?>" href="activity_logs.php"><i class="bi bi-clock-history"></i> Activity logs</a>
        <?php else: ?>
            <?php foreach ($dashboardTabs as $key => [$label, $icon, $target]): ?>
                <?php if ($isDashboardPage): ?>
                    <button class="sidebar-link nav-link <?= $active === $key ? 'active' : '' ?>" data-bs-toggle="tab" data-bs-target="<?= htmlspecialchars($target) ?>" type="button" role="tab" aria-selected="<?= $active === $key ? 'true' : 'false' ?>">
                        <i class="bi <?= htmlspecialchars($icon) ?>"></i> <?= htmlspecialchars($label) ?>
                    </button>
                <?php else: ?>
                    <a class="sidebar-link <?= $active === $key ? 'active' : '' ?>" href="dashboard.php<?= htmlspecialchars($target) ?>">
                        <i class="bi <?= htmlspecialchars($icon) ?>"></i> <?= htmlspecialchars($label) ?>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>
            <div class="sidebar-divider"></div>
            <a class="sidebar-link <?= $active === 'analytics' ? 'active' : '' ?>" href="analytics.php"><i class="bi bi-graph-up-arrow"></i> Analytics</a>
        <?php endif; ?>
        <small style="text-align: center; display: block; margin-top: 1rem;">Made by Josh</small>
    </aside>
    <?php
}

function renderAdminUiScript(): void
{
    ?>
    <script>
    (() => {
        const profileMainMenu = document.getElementById('profileMainMenu');
        const profileDisplayMenu = document.getElementById('profileDisplayMenu');
        const profileSettingsMenu = document.getElementById('profileSettingsMenu');
        const openDisplayMenu = document.getElementById('openDisplayMenu');
        const openSettingsMenu = document.getElementById('openSettingsMenu');
        const backToProfileMenu = document.getElementById('backToProfileMenu');
        const backFromSettingsMenu = document.getElementById('backFromSettingsMenu');
        const profileDropdown = document.getElementById('profileDropdown');
        const displayModeOptions = document.querySelectorAll('[data-display-mode]');

        function showProfileMenu(menu) {
            profileMainMenu?.classList.add('d-none');
            profileDisplayMenu?.classList.add('d-none');
            profileSettingsMenu?.classList.add('d-none');
            menu?.classList.remove('d-none');
        }

        function applyDisplayMode(mode) {
            document.body.setAttribute('data-theme', mode);
            localStorage.setItem('adminDisplayMode', mode);
            displayModeOptions.forEach(option => {
                const icon = option.querySelector('i');
                const isActive = option.dataset.displayMode === mode;
                if (icon) {
                    icon.className = isActive ? 'bi bi-check-circle-fill' : 'bi bi-circle';
                }
                option.classList.toggle('is-active', isActive);
            });
        }

        applyDisplayMode(localStorage.getItem('adminDisplayMode') || 'light');
        profileDropdown?.addEventListener('show.bs.dropdown', () => showProfileMenu(profileMainMenu));
        openDisplayMenu?.addEventListener('click', event => { event.stopPropagation(); showProfileMenu(profileDisplayMenu); });
        backToProfileMenu?.addEventListener('click', event => { event.stopPropagation(); showProfileMenu(profileMainMenu); });
        openSettingsMenu?.addEventListener('click', event => { event.stopPropagation(); showProfileMenu(profileSettingsMenu); });
        backFromSettingsMenu?.addEventListener('click', event => { event.stopPropagation(); showProfileMenu(profileMainMenu); });
        displayModeOptions.forEach(option => option.addEventListener('click', event => {
            event.stopPropagation();
            applyDisplayMode(option.dataset.displayMode || 'light');
        }));
    })();
    </script>
    <?php
}
