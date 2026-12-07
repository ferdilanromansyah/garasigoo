<?php
$pageTitle = $pageTitle ?? 'Dashboard';
$breadcrumbs = $breadcrumbs ?? [];
?>
<div class="dashboard-header">
    <div class="dashboard-header-left">
        <button class="btn btn-icon dashboard-sidebar-toggle" id="dashboardSidebarToggle" type="button" aria-label="Buka/Tutup Sidebar" title="Buka / Tutup Sidebar">
            <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="3" x2="21" y1="6" y2="6"/><line x1="3" x2="21" y1="12" y2="12"/><line x1="3" x2="21" y1="18" y2="18"/></svg>
        </button>
        <div>
            <h1 class="dashboard-title"><?= e($pageTitle) ?></h1>
            
            <?php if (!empty($breadcrumbs)): ?>
            <nav class="breadcrumb" aria-label="breadcrumb">
                <ol>
                    <?php foreach ($breadcrumbs as $index => $crumb): ?>
                        <?php if ($index === count($breadcrumbs) - 1): ?>
                            <li class="active" aria-current="page"><?= e($crumb['label']) ?></li>
                        <?php else: ?>
                            <li><a href="<?= e($crumb['url']) ?>"><?= e($crumb['label']) ?></a></li>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </ol>
            </nav>
            <?php endif; ?>
        </div>
    </div>
</div>
