<?php /** Business processes (screen `business-processes`). Data: rows (in tree order: a process, then everything under it; `depth` 0 is the top), withArchived, here, notice */
$tops = array_values(array_filter($rows, static fn (array $p): bool => $p['archived_at'] === null));   // db/024: a process may go under any other ?>
<?= view('shared/header.php', ['id' => 'business-processes', 'title' => 'Business processes', 'crumbs' => [['Home', '/'], ['Business processes', null]]]) ?>
<div class="main-content" id="business-processes-content">
    <?= view('shared/notice.php', ['notice' => $notice]) ?>
    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card mb-3" id="business-processes-list"><div class="card-header d-flex align-items-center"><h5 class="card-title mb-0 flex-grow-1">The list</h5>
                <?= hx_link('/settings/processes/' . ($withArchived ? '' : '?archived=yes'), $withArchived ? 'Hide archived' : 'Show archived', 'fs-12 fw-semibold', 'id="business-processes-archived-toggle"') ?></div><div class="card-body p-0">
                <?php if ($rows === []): ?><div class="text-muted fs-12 p-3" id="business-processes-empty">No business processes yet. Add the first one: for example "Purchase to pay". Tickets and test cases choose from this list.</div><?php endif; ?>
                <?php foreach ($rows as $p): $pid = (int) $p['process_id']; $gone = $p['archived_at'] !== null; ?>
                <div class="px-3 py-2 border-bottom" style="padding-left: <?= 1 + 1.5 * min((int) $p['depth'], 8) ?>rem !important" id="business-process-<?= $pid ?>">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <div class="flex-grow-1"><span class="fw-semibold <?= $gone ? 'text-muted text-decoration-line-through' : '' ?>" id="business-process-<?= $pid ?>-name"><?= e($p['name']) ?></span><?php if ($gone): ?> <span class="badge bg-soft-secondary text-secondary">Archived</span><?php endif; ?>
                            <div class="fs-12 text-muted"><?= (int) $p['test_case_count'] ?> test case<?= $p['test_case_count'] === 1 ? '' : 's' ?> · <?= (int) $p['ticket_count'] ?> ticket<?= $p['ticket_count'] === 1 ? '' : 's' ?></div></div>
                        <form method="post" action="/settings/processes/archive.php" hx-post="/settings/processes/archive.php" hx-target="#flash" <?= $gone ? '' : 'hx-confirm="Take ' . e($p['name']) . ' out of the list' . ($p['child_count'] > 0 ? ', with the ' . (int) $p['child_count'] . ' under it' : '') . '? What already names it keeps it."' ?>>
                            <?= csrf_field() ?><input type="hidden" name="business_process" value="<?= $pid ?>"><?php if ($gone): ?><input type="hidden" name="restore" value="yes"><?php endif; ?>
                            <button type="submit" class="btn btn-light btn-sm" id="business-process-<?= $pid ?>-<?= $gone ? 'restore' : 'archive' ?>-btn"><?= $gone ? 'Restore' : 'Archive' ?></button></form>
                    </div>
                    <?php if (!$gone): ?>
                    <details class="mt-1" id="business-process-<?= $pid ?>-edit"><summary class="fs-12 fw-semibold">Rename or move</summary>
                        <form method="post" action="/settings/processes/save.php" hx-post="/settings/processes/save.php" hx-target="#flash" class="d-flex flex-wrap gap-2 mt-2"><?= csrf_field() ?><input type="hidden" name="business_process" value="<?= $pid ?>">
                            <input type="text" name="name" id="business-process-<?= $pid ?>-field-name" class="form-control btn-touch flex-grow-1 w-auto" maxlength="120" required value="<?= e($p['name']) ?>" aria-label="Name">
                            <select name="parent" id="business-process-<?= $pid ?>-field-parent" class="form-select btn-touch w-auto" aria-label="Under"><option value="">At the top</option><?php foreach ($tops as $o): if ($o['process_id'] === $pid) { continue; } ?><option value="<?= (int) $o['process_id'] ?>" <?= $p['parent_id'] === $o['process_id'] ? 'selected' : '' ?>>Under <?= e($o['label']) ?></option><?php endforeach; ?></select>
                            <button type="submit" class="btn btn-primary btn-touch" id="business-process-<?= $pid ?>-save-btn">Save</button></form>
                    </details>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div></div>
        </div>
        <div class="col-lg-5">
            <div class="card" id="business-process-add"><div class="card-header"><h5 class="card-title mb-0">Add a business process</h5></div><div class="card-body">
                <form method="post" action="/settings/processes/save.php" hx-post="/settings/processes/save.php" hx-target="#flash" id="business-process-form"><?= csrf_field() ?>
                    <label class="form-label fs-12 text-muted" for="business-process-form-field-name">Name</label>
                    <input type="text" name="name" id="business-process-form-field-name" class="form-control btn-touch mb-3" maxlength="120" required placeholder="Purchase to pay">
                    <label class="form-label fs-12 text-muted" for="business-process-form-field-parent">Under (for a part of a larger process, at any depth)</label>
                    <select name="parent" id="business-process-form-field-parent" class="form-select btn-touch mb-3"><option value="">At the top</option><?php foreach ($tops as $o): ?><option value="<?= (int) $o['process_id'] ?>"><?= e($o['label']) ?></option><?php endforeach; ?></select>
                    <button type="submit" class="btn btn-primary btn-touch w-100" id="business-process-form-save-btn">Add it</button>
                </form>
            </div></div>
        </div>
    </div>
</div>
