<?php /** Test cases (screen `test-cases`). Data: rows, filters, source (a screen's, or null), apps, processes, page, more, query, canWrite, canManage, here, notice */
$newUrl = '/tests/new' . ($source !== null ? '?' . source_query($source) : ($filters['app'] !== '' ? '?module=' . rawurlencode($filters['app']) : ''));
$pageUrl = static fn (int $p): string => '/tests/?' . http_build_query($query + ['page' => $p]); ?>
<?= view('shared/header.php', ['id' => 'test-cases', 'title' => $source !== null ? 'Test cases for this screen' : 'Test cases', 'crumbs' => [['Home', '/'], ['Test cases', $source !== null ? '/tests/' : null]] + ($source !== null ? [2 => ['This screen', null]] : []),
    'action' => $canWrite ? hx_link($newUrl, '<i class="feather-plus-circle me-1"></i>New test case', 'btn btn-primary btn-touch', 'id="test-cases-new-btn"') : '']) ?>
<div class="main-content" id="test-cases-content">
    <?= view('shared/notice.php', ['notice' => $notice]) ?>
    <?php if ($source !== null): ?>
    <div class="card mb-3" id="test-cases-source"><div class="card-body py-2 d-flex flex-wrap align-items-center gap-2">
        <span class="avatar-text avatar-sm rounded"><i class="feather-map-pin"></i></span>
        <div class="flex-grow-1"><div class="fs-12 text-muted">Screen</div><div class="fw-semibold" id="test-cases-source-words"><?= e(source_words($source)) ?></div></div>
        <a href="<?= e($source['url']) ?>" class="btn btn-light btn-touch" id="test-cases-source-back"><i class="feather-corner-up-left me-1"></i>Back to the screen</a>
        <?= hx_link('/tests/?module=' . rawurlencode($source['app']), 'All of ' . e($source['app_name']), 'btn btn-light btn-touch', 'id="test-cases-source-all"') ?>
    </div></div>
    <?php else: ?>
    <form method="get" action="/tests/" hx-get="/tests/" hx-target="#page-content" hx-push-url="true" hx-trigger="submit, change from:.test-cases-filter" class="card mb-3" id="test-cases-filters"><div class="card-body d-flex flex-wrap gap-2">
        <input type="search" name="q" id="test-cases-filter-q" class="form-control btn-touch flex-grow-1" placeholder="Number or title…" value="<?= e($filters['q']) ?>" maxlength="80" aria-label="Search">
        <select name="module" id="test-cases-filter-module" class="form-select btn-touch w-auto test-cases-filter" aria-label="Module"><option value="">Any module</option><?php foreach ($apps as $k => $n): ?><option value="<?= e($k) ?>" <?= $filters['app'] === $k ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select>
        <select name="process" id="test-cases-filter-process" class="form-select btn-touch w-auto test-cases-filter" aria-label="Business process"><option value="">Any business process</option><?php foreach ($processes as $p): ?><option value="<?= (int) $p['process_id'] ?>" <?= $filters['process'] === $p['process_id'] ? 'selected' : '' ?>><?= e($p['label']) ?></option><?php endforeach; ?></select>
        <select name="state" id="test-cases-filter-state" class="form-select btn-touch w-auto test-cases-filter" aria-label="State"><option value="">Draft and ready</option><?php foreach (['draft' => 'Draft', 'ready' => 'Ready', 'retired' => 'Retired', 'all' => 'All'] as $k => $n): ?><option value="<?= e($k) ?>" <?= $filters['state'] === $k ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select>
        <select name="mine" id="test-cases-filter-mine" class="form-select btn-touch w-auto test-cases-filter" aria-label="Whose"><option value="">Anyone's</option><option value="yes" <?= $filters['mine'] ? 'selected' : '' ?>>Mine</option></select>
        <button type="submit" class="btn btn-light btn-touch" id="test-cases-filter-btn" aria-label="Search"><i class="feather-search"></i></button>
    </div></form>
    <?php endif; ?>
    <?php if ($rows === []): ?>
    <div class="card" id="test-cases-card"><div class="card-body">
        <div class="empty-state" id="test-cases-empty">
            <span class="avatar-text avatar-lg rounded"><i class="feather-check-square"></i></span>
            <div><div class="fw-semibold"><?= $source !== null ? 'No test cases for this screen yet' : 'No test cases here' ?></div>
                <div class="fs-12 text-muted"><?= $canWrite ? 'Press New test case to write one: where to go, what to do step by step, and what should happen. ' : '' ?>Other people's drafts are not listed.</div></div>
        </div>
    </div></div>
    <?php else: ?>
    <div class="row g-3" id="test-cases-cards">
        <?php foreach ($rows as $t): [$stateLabel, $stateColor] = TEST_STATES[$t['state']]; ?>
        <div class="col-12 col-md-6 col-xl-4"><div class="card h-100 mb-0" id="test-case-card-<?= (int) $t['test_case_id'] ?>"><div class="card-body">
            <div class="d-flex align-items-center gap-2 mb-1"><span class="fs-12 text-muted"><?= e($t['number']) ?></span><span class="badge bg-soft-<?= e($stateColor) ?> text-<?= e($stateColor) ?>"><?= e($stateLabel) ?></span><?php if ($t['version'] > 1): ?><span class="fs-12 text-muted">v<?= (int) $t['version'] ?></span><?php endif; ?></div>
            <div class="fw-semibold mb-1"><?= hx_link(with_back('/tests/' . (int) $t['test_case_id'], $here), e($t['title']), 'text-dark', 'id="test-case-card-link-' . (int) $t['test_case_id'] . '"') ?></div>
            <div class="fs-12 text-muted"><?= e(implode(' · ', array_filter([$t['app_name'], $t['source_title'], $t['business_process']]))) ?: 'No module yet' ?></div>
            <div class="fs-12 text-muted mt-1"><?= (int) $t['step_count'] ?> step<?= $t['step_count'] === 1 ? '' : 's' ?><?= $t['owner_name'] !== null ? ' · ' . e($t['owner_name']) : '' ?></div>
        </div></div></div>
        <?php endforeach; ?>
    </div>
    <?php if ($page > 1 || $more): ?>
    <nav class="py-3" id="test-cases-pagination"><ul class="pagination mb-0">
        <?php if ($page > 1): ?><li class="page-item"><?= hx_link($pageUrl($page - 1), 'Newer', 'page-link') ?></li><?php endif; ?>
        <?php if ($more): ?><li class="page-item"><?= hx_link($pageUrl($page + 1), 'Older', 'page-link') ?></li><?php endif; ?>
    </ul></nav>
    <?php endif; ?>
    <?php endif; ?>
</div>
