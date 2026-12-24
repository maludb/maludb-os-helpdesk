<?php /** The backlog (screen `backlog`). Data: rows, filters, waiting (tickets for the backlog with no item), counts (state => n), sprints, page, more, query, canWrite, here, notice */
$pageUrl = static fn (int $p): string => '/projects/backlog/?' . http_build_query($query + ['page' => $p]);
$stateUrl = static fn (string $s): string => '/projects/backlog/' . ($s === '' ? '' : '?state=' . $s); ?>
<?= view('shared/header.php', ['id' => 'backlog', 'title' => 'Backlog', 'crumbs' => [['Home', '/'], ['Projects', null], ['Backlog', null]],
    'action' => $canWrite ? hx_link('/projects/backlog/new', '<i class="feather-plus-circle me-1"></i>New backlog item', 'btn btn-primary btn-touch', 'id="backlog-new-btn"') : '']) ?>
<div class="main-content" id="backlog-content">
    <?= view('shared/notice.php', ['notice' => $notice]) ?>
    <div class="d-flex flex-wrap gap-2 mb-3" id="backlog-counts">
        <?php foreach (['draft', 'awaiting_approval', 'approved', 'in_build', 'done'] as $s): [$label, $color] = BACKLOG_STATES[$s]; ?>
        <?= hx_link($stateUrl($s), '<span class="badge bg-soft-' . e($color) . ' text-' . e($color) . ' me-1" id="backlog-count-' . e($s) . '">' . (int) $counts[$s] . '</span>' . e($label), 'btn btn-light btn-touch' . ($filters['state'] === $s ? ' active' : ''), 'id="backlog-count-link-' . e($s) . '"') ?>
        <?php endforeach; ?>
    </div>
    <?php if ($waiting !== []): ?>
    <div class="card mb-3" id="backlog-waiting"><div class="card-header"><h5 class="card-title mb-0">Tickets waiting for a backlog item (<?= count($waiting) ?>)</h5></div><div class="card-body p-0">
        <?php foreach ($waiting as $k): $kid = (int) $k['ticket_id']; ?>
        <div class="d-flex flex-wrap align-items-center gap-2 px-3 py-2 border-bottom" id="backlog-waiting-<?= $kid ?>">
            <span class="badge bg-<?= e($k['status_color']) ?>"><?= e($k['status_label']) ?></span>
            <div class="flex-grow-1 min-w-0"><div class="text-truncate"><?= hx_link(with_back('/tickets/' . $kid, $here), e($k['number'] . ' ' . $k['subject']), 'text-dark fw-semibold') ?></div><div class="fs-12 text-muted"><?= e($k['requester_name']) ?> · <?= e($k['priority']) ?></div></div>
            <?php if ($canWrite): ?><?= hx_link(with_back('/projects/backlog/new?ticket=' . $kid, $here), '<i class="feather-plus me-1"></i>Create backlog item', 'btn btn-light btn-touch', 'id="backlog-waiting-' . $kid . '-create"') ?><?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div></div>
    <?php endif; ?>
    <form method="get" action="/projects/backlog/" hx-get="/projects/backlog/" hx-target="#page-content" hx-push-url="true" hx-trigger="submit, change from:.backlog-filter" class="card mb-3" id="backlog-filters"><div class="card-body d-flex flex-wrap gap-2">
        <input type="search" name="q" id="backlog-filter-q" class="form-control btn-touch flex-grow-1 w-auto" placeholder="Number or title…" value="<?= e($filters['q']) ?>" maxlength="80" aria-label="Search">
        <select name="state" id="backlog-filter-state" class="form-select btn-touch w-auto backlog-filter" aria-label="State"><option value="">Not done or dropped</option><?php foreach (BACKLOG_STATES as $k => [$label]): ?><option value="<?= e($k) ?>" <?= $filters['state'] === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?><option value="all" <?= $filters['state'] === 'all' ? 'selected' : '' ?>>All</option></select>
        <select name="kind" id="backlog-filter-kind" class="form-select btn-touch w-auto backlog-filter" aria-label="Kind"><option value="">Any kind</option><?php foreach (BACKLOG_KINDS as $k => $label): ?><option value="<?= e($k) ?>" <?= $filters['kind'] === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
        <select name="sprint" id="backlog-filter-sprint" class="form-select btn-touch w-auto backlog-filter" aria-label="Sprint"><option value="">Any sprint</option><option value="none" <?= $filters['sprint'] === 'none' ? 'selected' : '' ?>>No sprint</option><?php foreach ($sprints as $s): ?><option value="<?= (int) $s['sprint_id'] ?>" <?= $filters['sprint'] === $s['sprint_id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select>
        <select name="mine" id="backlog-filter-mine" class="form-select btn-touch w-auto backlog-filter" aria-label="Whose"><option value="">Anyone's</option><option value="yes" <?= $filters['mine'] ? 'selected' : '' ?>>Mine</option></select>
        <button type="submit" class="btn btn-light btn-touch" id="backlog-filter-btn" aria-label="Search"><i class="feather-search"></i></button>
    </div></form>
    <?php if ($rows === []): ?>
    <div class="card" id="backlog-card"><div class="card-body">
        <div class="empty-state" id="backlog-empty">
            <span class="avatar-text avatar-lg rounded"><i class="feather-list"></i></span>
            <div><div class="fw-semibold">No backlog items here</div>
                <div class="fs-12 text-muted">A backlog item is the work that comes out of a ticket: its story, its acceptance criteria, and the build prompt a lead approves before an agent builds it.<?= $canWrite ? ' Open a ticket and press Create backlog item, or press New backlog item.' : '' ?></div></div>
        </div>
    </div></div>
    <?php else: ?>
    <div class="card" id="backlog-list"><div class="card-body p-0">
        <?php foreach ($rows as $b): $bid = (int) $b['backlog_item_id']; [$stateLabel, $stateColor] = BACKLOG_STATES[$b['state']]; ?>
        <div class="d-flex flex-wrap align-items-center gap-2 px-3 py-2 border-bottom" id="backlog-item-row-<?= $bid ?>">
            <span class="badge bg-soft-<?= e($stateColor) ?> text-<?= e($stateColor) ?>" id="backlog-item-row-<?= $bid ?>-state"><?= e($stateLabel) ?></span>
            <div class="flex-grow-1 min-w-0">
                <div class="text-truncate"><span class="fs-12 text-muted me-1"><?= e($b['number']) ?></span><?= hx_link(with_back('/projects/backlog/' . $bid, $here), e($b['title']), 'text-dark fw-semibold', 'id="backlog-item-row-link-' . $bid . '"') ?></div>
                <div class="fs-12 text-muted"><?= e(implode(' · ', array_filter([BACKLOG_KINDS[$b['kind']], $b['ticket_number'] !== null ? 'from ' . $b['ticket_number'] : null, $b['sprint_name'], $b['owner_name'],
                    $b['has_prompt'] ? 'build prompt written' : 'no build prompt yet']))) ?></div>
            </div>
            <span class="badge bg-soft-<?= e(PRIORITY_COLORS[$b['priority']]) ?> text-<?= e(PRIORITY_COLORS[$b['priority']]) ?>"><?= e($b['priority']) ?></span>
        </div>
        <?php endforeach; ?>
    </div></div>
    <?php if ($page > 1 || $more): ?>
    <nav class="py-3" id="backlog-pagination"><ul class="pagination mb-0">
        <?php if ($page > 1): ?><li class="page-item"><?= hx_link($pageUrl($page - 1), 'Previous', 'page-link') ?></li><?php endif; ?>
        <?php if ($more): ?><li class="page-item"><?= hx_link($pageUrl($page + 1), 'Next', 'page-link') ?></li><?php endif; ?>
    </ul></nav>
    <?php endif; ?>
    <?php endif; ?>
</div>
