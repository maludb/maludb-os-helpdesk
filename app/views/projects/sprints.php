<?php /** Sprints (screen `sprints`). Data: rows, withClosed, manage, here, notice */
$fields = static function (string $p, ?array $s): string {
    return '<div class="row g-2">'
        . '<div class="col-12"><label class="form-label fs-12 text-muted" for="' . $p . '-field-name">Name</label><input type="text" name="name" id="' . $p . '-field-name" class="form-control btn-touch" maxlength="120" required value="' . e($s['name'] ?? '') . '" placeholder="Sprint 1"></div>'
        . '<div class="col-12"><label class="form-label fs-12 text-muted" for="' . $p . '-field-goal">Goal</label><textarea name="goal" id="' . $p . '-field-goal" class="form-control" rows="2" maxlength="2000">' . e($s['goal'] ?? '') . '</textarea></div>'
        . '<div class="col-6"><label class="form-label fs-12 text-muted" for="' . $p . '-field-starts">First day</label><input type="date" name="starts_on" id="' . $p . '-field-starts" class="form-control btn-touch" value="' . e($s['starts_on'] ?? '') . '"></div>'
        . '<div class="col-6"><label class="form-label fs-12 text-muted" for="' . $p . '-field-ends">Last day</label><input type="date" name="ends_on" id="' . $p . '-field-ends" class="form-control btn-touch" value="' . e($s['ends_on'] ?? '') . '"></div>'
        . '<div class="col-12"><label class="form-label fs-12 text-muted" for="' . $p . '-field-state">State</label><select name="state" id="' . $p . '-field-state" class="form-select btn-touch">'
        . implode('', array_map(static fn (string $k): string => '<option value="' . $k . '"' . (($s['state'] ?? 'planned') === $k ? ' selected' : '') . '>' . e(SPRINT_STATES[$k][0]) . '</option>', array_keys(SPRINT_STATES))) . '</select></div></div>';
}; ?>
<?= view('shared/header.php', ['id' => 'sprints', 'title' => 'Sprints', 'crumbs' => [['Home', '/'], ['Projects', null], ['Sprints', null]]]) ?>
<div class="main-content" id="sprints-content">
    <?= view('shared/notice.php', ['notice' => $notice]) ?>
    <div class="row g-3">
        <div class="<?= $manage ? 'col-lg-7' : 'col-12' ?>">
            <div class="card mb-3" id="sprints-list"><div class="card-header d-flex align-items-center"><h5 class="card-title mb-0 flex-grow-1">The sprints</h5>
                <?= hx_link('/projects/sprints/' . ($withClosed ? '' : '?closed=yes'), $withClosed ? 'Hide closed' : 'Show closed', 'fs-12 fw-semibold', 'id="sprints-closed-toggle"') ?></div><div class="card-body p-0">
                <?php if ($rows === []): ?><div class="text-muted fs-12 p-3" id="sprints-empty">No sprints yet. A sprint is a named stretch of time that backlog items are planned into.<?= $manage ? ' Add the first one.' : ' A lead adds them.' ?></div><?php endif; ?>
                <?php foreach ($rows as $s): $sid = (int) $s['sprint_id']; [$label, $color] = SPRINT_STATES[$s['state']]; ?>
                <div class="px-3 py-2 border-bottom" id="sprint-<?= $sid ?>">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="badge bg-soft-<?= e($color) ?> text-<?= e($color) ?>" id="sprint-<?= $sid ?>-state"><?= e($label) ?></span>
                        <div class="flex-grow-1 min-w-0"><div class="fw-semibold" id="sprint-<?= $sid ?>-name"><?= e($s['name']) ?></div>
                            <div class="fs-12 text-muted"><?= e(implode(' · ', array_filter([$s['starts_on'] !== null || $s['ends_on'] !== null ? ($s['starts_on'] ?? '…') . ' to ' . ($s['ends_on'] ?? '…') : null,
                                $s['item_count'] . ' item' . ($s['item_count'] === 1 ? '' : 's'), $s['approved_count'] . ' approved', $s['done_count'] . ' done']))) ?></div>
                            <?php if ($s['goal'] !== null): ?><div class="fs-12 mt-1" id="sprint-<?= $sid ?>-goal"><?= nl2br(e($s['goal'])) ?></div><?php endif; ?></div>
                        <?= hx_link(with_back('/projects/backlog/?sprint=' . $sid . '&state=all', $here), 'Its items', 'btn btn-light btn-touch', 'id="sprint-' . $sid . '-items"') ?>
                    </div>
                    <?php if ($manage): ?>
                    <details class="mt-1" id="sprint-<?= $sid ?>-edit"><summary class="fs-12 fw-semibold">Change it</summary>
                        <form method="post" action="/projects/sprints/save.php" hx-post="/projects/sprints/save.php" hx-target="#flash" class="mt-2"><?= csrf_field() ?><input type="hidden" name="sprint" value="<?= $sid ?>">
                            <?= $fields('sprint-' . $sid, $s) ?><button type="submit" class="btn btn-primary btn-touch mt-2" id="sprint-<?= $sid ?>-save-btn">Save</button></form>
                    </details>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div></div>
        </div>
        <?php if ($manage): ?>
        <div class="col-lg-5">
            <div class="card mb-3" id="sprint-add"><div class="card-header"><h5 class="card-title mb-0">Add a sprint</h5></div><div class="card-body">
                <form method="post" action="/projects/sprints/save.php" hx-post="/projects/sprints/save.php" hx-target="#flash" id="sprint-add-form"><?= csrf_field() ?>
                    <?= $fields('sprint-add', null) ?><button type="submit" class="btn btn-primary btn-touch w-100 mt-3" id="sprint-add-btn"><i class="feather-plus me-1"></i>Add the sprint</button></form>
            </div></div>
        </div>
        <?php endif; ?>
    </div>
</div>
