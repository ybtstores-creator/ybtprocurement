<?php
if (!isset($settings)) {
    $settings = getSettings();
}
$current_page = basename($_SERVER['PHP_SELF'] ?? 'index.php');
$page_title = $page_title ?? 'Dashboard';
$page_subtitle = $page_subtitle ?? 'China-to-Nigeria procurement & invoicing desk';
$header_action_html = $header_action_html ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title) ?> — YBT Procurement</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/app.css" rel="stylesheet">
</head>
<body>
<div class="app-shell">
    <!-- Persistent Left Sidebar -->
    <aside class="app-sidebar no-print" id="appSidebar" aria-label="Primary navigation">
        <a href="index.php" class="sidebar-brand">
            <div class="sidebar-brand-mark">
                <?php if (!empty($settings['company_logo'])): ?>
                    <img src="<?= htmlspecialchars($settings['company_logo']) ?>" alt="YBT logo">
                <?php else: ?>
                    <span>Y</span>
                <?php endif; ?>
            </div>
            <div class="sidebar-brand-text">
                <span class="sidebar-brand-name">YBT Procurement</span>
                <span class="sidebar-brand-sub">Trade &amp; Invoicing</span>
            </div>
        </a>

        <div class="sidebar-section-label">Workspace</div>
        <nav class="sidebar-nav">
            <a href="index.php" class="sidebar-link <?= $current_page === 'index.php' ? 'active' : '' ?>">
                <i class="fas fa-chart-pie"></i>
                <span>Dashboard</span>
            </a>
            <a href="create_invoice.php" class="sidebar-link <?= $current_page === 'create_invoice.php' ? 'active' : '' ?>">
                <i class="fas fa-file-circle-plus"></i>
                <span>New invoice</span>
            </a>
            <a href="clients.php" class="sidebar-link <?= $current_page === 'clients.php' ? 'active' : '' ?>">
                <i class="fas fa-users"></i>
                <span>Clients</span>
            </a>
            <a href="settings.php" class="sidebar-link <?= $current_page === 'settings.php' ? 'active' : '' ?>">
                <i class="fas fa-sliders"></i>
                <span>Settings</span>
            </a>
            <a href="account.php" class="sidebar-link <?= $current_page === 'account.php' ? 'active' : '' ?>">
                <i class="fas fa-user-shield"></i>
                <span>Account</span>
            </a>
        </nav>

        <div class="sidebar-fx-card">
            <div class="sidebar-fx-label">
                <span>CNY &rarr; NGN Desk</span>
                <span class="sidebar-fx-dot" title="Active rate"></span>
            </div>
            <div class="sidebar-fx-rate">¥1 = ₦<?= number_format((float)$settings['exchange_rate'], 2) ?></div>
            <div class="sidebar-fx-meta">
                <span><?= number_format((float)$settings['procurement_rate'], 2) ?>% fee</span>
                <a href="settings.php">Adjust</a>
            </div>
        </div>

        <?php $nav_user = currentUser(); if ($nav_user): ?>
        <div class="sidebar-user-card">
            <a href="account.php" class="sidebar-user-avatar" title="Manage account">
                <?= htmlspecialchars(userInitials($nav_user['full_name'])) ?>
            </a>
            <div class="sidebar-user-info">
                <a href="account.php" class="sidebar-user-name d-block text-decoration-none">
                    <?= htmlspecialchars($nav_user['full_name']) ?>
                </a>
                <div class="sidebar-user-role"><?= htmlspecialchars($nav_user['role']) ?></div>
            </div>
            <a href="logout.php" class="sidebar-logout-btn" title="Sign out" aria-label="Sign out">
                <i class="fas fa-right-from-bracket"></i>
            </a>
        </div>
        <?php endif; ?>
    </aside>

    <div class="sidebar-backdrop no-print" id="sidebarBackdrop"></div>

    <!-- Main Column -->
    <div class="app-main">
        <header class="app-topbar no-print">
            <div class="topbar-left">
                <button type="button" class="sidebar-toggle" id="sidebarToggle" aria-label="Toggle navigation menu">
                    <i class="fas fa-bars"></i>
                </button>
                <div class="topbar-title-group">
                    <h1 class="topbar-title"><?= htmlspecialchars($page_title) ?></h1>
                    <p class="topbar-subtitle"><?= htmlspecialchars($page_subtitle) ?></p>
                </div>
            </div>

            <div class="topbar-right">
                <span class="fx-corridor-pill" title="Current exchange rate and procurement service fee">
                    ¥1 <i class="fas fa-arrow-right"></i> ₦<?= number_format((float)$settings['exchange_rate'], 2) ?>
                    <span style="opacity:0.4;">|</span>
                    <?= number_format((float)$settings['procurement_rate'], 2) ?>%
                </span>
                <?php if ($header_action_html !== ''): ?>
                    <?= $header_action_html ?>
                <?php elseif ($current_page !== 'create_invoice.php'): ?>
                    <a href="create_invoice.php" class="btn btn-primary btn-sm">
                        <i class="fas fa-plus"></i>
                        <span>New invoice</span>
                    </a>
                <?php endif; ?>
            </div>
        </header>

        <main class="app-content animate-in">
