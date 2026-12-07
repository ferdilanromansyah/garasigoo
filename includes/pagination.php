<?php
// Resolve current page number (1-indexed)
$currentPage = (int)($currentPage ?? $page ?? $_GET['page'] ?? 1);
if ($currentPage < 1) $currentPage = 1;

// Resolve total pages
$totalPages = (int)($totalPages ?? 1);
if ($totalPages <= 1) return;

// Determine base path and query parameters cleanly
$rawBase = $baseUrl ?? $paginationBaseUrl ?? $paginationUrl ?? null;
if (!empty($rawBase)) {
    $parsed = parse_url($rawBase);
    $basePath = $parsed['path'] ?? parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    $paramsFromUrl = [];
    if (!empty($parsed['query'])) {
        parse_str($parsed['query'], $paramsFromUrl);
    }
    $allParams = array_merge($_GET, $paramsFromUrl);
} else {
    $basePath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    $allParams = $_GET;
}

// Always remove 'page' from query params
unset($allParams['page']);

if (!function_exists('garasigo_build_pagination_url')) {
    function garasigo_build_pagination_url($path, $params, $pageNumber) {
        $p = $params;
        $p['page'] = (int)$pageNumber;
        $qs = http_build_query($p);
        return htmlspecialchars($path . ($qs ? '?' . $qs : ''), ENT_QUOTES, 'UTF-8');
    }
}

$startPage = max(1, $currentPage - 2);
$endPage = min($totalPages, $currentPage + 2);
?>
<nav class="pagination-container" aria-label="Pagination">
    <ul class="pagination">
        <!-- Previous Button -->
        <?php if ($currentPage > 1): ?>
            <li class="page-item">
                <a class="page-link" href="<?= garasigo_build_pagination_url($basePath, $allParams, $currentPage - 1) ?>" aria-label="Halaman Sebelumnya" title="Halaman Sebelumnya">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
                </a>
            </li>
        <?php else: ?>
            <li class="page-item disabled">
                <span class="page-link" aria-disabled="true">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
                </span>
            </li>
        <?php endif; ?>

        <!-- First Page and Ellipsis if needed -->
        <?php if ($startPage > 1): ?>
            <li class="page-item">
                <a class="page-link" href="<?= garasigo_build_pagination_url($basePath, $allParams, 1) ?>">1</a>
            </li>
            <?php if ($startPage > 2): ?>
                <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
            <?php endif; ?>
        <?php endif; ?>

        <!-- Numbered Pages -->
        <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
            <li class="page-item <?= $i === $currentPage ? 'active' : '' ?>" <?= $i === $currentPage ? 'aria-current="page"' : '' ?>>
                <?php if ($i === $currentPage): ?>
                    <span class="page-link"><?= $i ?></span>
                <?php else: ?>
                    <a class="page-link" href="<?= garasigo_build_pagination_url($basePath, $allParams, $i) ?>"><?= $i ?></a>
                <?php endif; ?>
            </li>
        <?php endfor; ?>

        <!-- Last Page and Ellipsis if needed -->
        <?php if ($endPage < $totalPages): ?>
            <?php if ($endPage < $totalPages - 1): ?>
                <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
            <?php endif; ?>
            <li class="page-item">
                <a class="page-link" href="<?= garasigo_build_pagination_url($basePath, $allParams, $totalPages) ?>"><?= $totalPages ?></a>
            </li>
        <?php endif; ?>

        <!-- Next Button -->
        <?php if ($currentPage < $totalPages): ?>
            <li class="page-item">
                <a class="page-link" href="<?= garasigo_build_pagination_url($basePath, $allParams, $currentPage + 1) ?>" aria-label="Halaman Selanjutnya" title="Halaman Selanjutnya">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
                </a>
            </li>
        <?php else: ?>
            <li class="page-item disabled">
                <span class="page-link" aria-disabled="true">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
                </span>
            </li>
        <?php endif; ?>
    </ul>
</nav>
<?php
unset($currentPage, $totalPages, $baseUrl, $paginationBaseUrl, $paginationUrl, $rawBase, $parsed, $basePath, $paramsFromUrl, $allParams, $startPage, $endPage);
?>
