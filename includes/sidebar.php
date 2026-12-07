<?php
$sidebarMenu = $sidebarMenu ?? [];
$sidebarTitle = $sidebarTitle ?? 'Dashboard';
$sidebarUser = current_user();

// SVG icons map
$iconMap = [
    'dashboard' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>',
    'cart' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 01-8 0"/></svg>',
    'swap' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 3h5v5"/><path d="M8 21H3v-5"/><path d="M21 3l-7 7"/><path d="M3 21l7-7"/></svg>',
    'wrench' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14.7 6.3a1 1 0 000 1.4l1.6 1.6a1 1 0 001.4 0l3.77-3.77a6 6 0 01-7.94 7.94l-6.91 6.91a2.12 2.12 0 01-3-3l6.91-6.91a6 6 0 017.94-7.94l-3.76 3.76z"/></svg>',
    'user' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
    'users' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>',
    'phone' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 01-2.18 2 19.79 19.79 0 01-8.63-3.07 19.5 19.5 0 01-6-6A19.79 19.79 0 012.12 4.18 2 2 0 014.11 2h3a2 2 0 012 1.72c.127.96.361 1.903.7 2.81a2 2 0 01-.45 2.11L8.09 9.91a16 16 0 006 6l1.27-1.27a2 2 0 012.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0122 16.92z"/></svg>',
    'receipt' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1-2-1z"/><path d="M8 10h8"/><path d="M8 14h4"/></svg>',
    'car' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>',
    'tag' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.59 13.41l-7.17 7.17a2 2 0 01-2.83 0L2 12V2h10l8.59 8.59a2 2 0 010 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>',
    'briefcase' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="7" width="20" height="14" rx="2" ry="2"/><path d="M16 21V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v16"/></svg>',
    'percent' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="19" y1="5" x2="5" y2="19"/><circle cx="6.5" cy="6.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/></svg>',
    'credit' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>',
    'shield' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>',
    'chart' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>',
    'clock' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>',
    'award' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/></svg>',
    'sliders' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/></svg>',
    'trending' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>',
];

if ($sidebarTitle === 'Admin Panel') {
    foreach ($sidebarMenu as &$menuItem) {
        if (($menuItem['url'] ?? '') === '/admin/reports/index.php' && empty($menuItem['children'])) {
            $menuItem['children'] = [
                ['url' => '/admin/reports/index.php', 'label' => 'Laporan Sistem'],
                ['url' => '/admin/reports/top-sales-3-months.php', 'label' => 'Top Unit (3 Bulan)'],
                ['url' => '/admin/reports/top-brands-1-year.php', 'label' => 'Top Merek (1 Tahun)'],
                ['url' => '/admin/reports/top-sales-people-1-year.php', 'label' => 'Top Sales (1 Tahun)'],
            ];
        }
    }
    unset($menuItem);
} elseif ($sidebarTitle === 'Sales Panel') {
    $hasAttendance = false;
    foreach ($sidebarMenu as $menuItem) {
        if (($menuItem['url'] ?? '') === '/sales/attendance.php') {
            $hasAttendance = true;
            break;
        }
    }
    if (!$hasAttendance) {
        $sidebarMenu[] = ['url' => '/sales/attendance.php', 'label' => 'Presensi', 'icon' => 'clock'];
    }
}
?>
<aside class="sidebar" id="dashboardSidebar">
    <div class="sidebar-header">
        <a href="/" class="sidebar-brand">
            <img src="/assets/images/garasigo-logo.png" alt="GarasiGo Logo" class="sidebar-logo-img">
            <span>Garasi<span style="color:var(--primary);">Go</span></span>
        </a>
        <button class="sidebar-close" id="sidebarCloseBtn" type="button" aria-label="Close sidebar">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
        </button>
    </div>
    
    <div class="sidebar-content">
        <div class="sidebar-section-title"><?= e($sidebarTitle) ?></div>
        <ul class="sidebar-nav">
            <?php foreach ($sidebarMenu as $item): ?>
                <?php
                    $children = $item['children'] ?? [];
                    $hasChildren = !empty($children);
                    $childActive = false;
                    if ($hasChildren) {
                        foreach ($children as $ch) {
                            if (is_active($ch['url'])) {
                                $childActive = true;
                                break;
                            }
                        }
                    }
                    $parentActive = is_active($item['url']) || $childActive;
                ?>
                <li class="sidebar-nav-item <?= $hasChildren ? 'has-children' : '' ?>">
                    <a href="<?= e($item['url']) ?>" class="sidebar-nav-link <?= $parentActive ? 'active' : '' ?>">
                        <span class="sidebar-icon"><?= $iconMap[$item['icon']] ?? '' ?></span>
                        <span class="sidebar-label"><?= e($item['label']) ?></span>
                    </a>
                    <?php if ($hasChildren): ?>
                        <ul class="sidebar-subnav">
                            <?php foreach ($children as $ch): ?>
                                <li>
                                    <a href="<?= e($ch['url']) ?>" class="sidebar-subnav-link <?= is_active($ch['url']) ? 'active' : '' ?>">
                                        <?= e($ch['label']) ?>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
    
    <div class="sidebar-footer">
        <div class="sidebar-user">
            <div class="sidebar-user-avatar">
                <?= e(strtoupper(mb_substr($sidebarUser['name'] ?? 'U', 0, 1))) ?>
            </div>
            <div class="sidebar-user-info">
                <div class="sidebar-user-name"><?= e($sidebarUser['name'] ?? 'User') ?></div>
                <div class="sidebar-user-role"><?= e(ucfirst($sidebarUser['role'] ?? 'Guest')) ?></div>
            </div>
        </div>
        <a href="/logout.php" class="sidebar-logout" title="Keluar">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
        </a>
    </div>
</aside>
<div class="sidebar-overlay" id="sidebarOverlay"></div>
