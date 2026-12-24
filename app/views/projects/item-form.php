<?php /** Add or change a backlog item (screens `backlog-item-add`, `backlog-item-edit`). Data: cur, ticket ({ticket_id, number, subject} or null), prefill, sprints, processes (active, tree order), here */
$id = $cur['backlog_item_id'] ?? null; $screen = $cur === null ? 'backlog-item-add' : 'backlog-item-edit'; $v = static fn (string $k) => $cur[$k] ?? $prefill[$k]; ?>
<?= view('shared/header.php', ['id' => $screen, 'title' => $cur === null ? 'New backlog item' : 'Change ' . $cur['number'], 'crumbs' => [['Home', '/'], ['Backlog', '/projects/backlog/'], $cur === null ? ['New', null] : [$cur['number'], '/projects/backlog/' . (int) $id]],
    'back' => back_link() ?? ($cur === null ? ['/projects/backlog/', 'Backlog'] : ['/projects/backlog/' . (int) $id, 'the backlog item'])]) ?>
<div class="main-content" id="<?= e($screen) ?>-content">
    <form method="post" action="/projects/backlog/save.php" hx-post="/projects/backlog/save.php" hx-target="#flash" id="backlog-item-form">
        <?= csrf_field() ?><?php if ($id !== null): ?><input type="hidden" name="backlog_item" value="<?= (int) $id ?>"><?php elseif ($ticket !== null): ?><input type="hidden" name="ticket" value="<?= (int) $ticket['ticket_id'] ?>"><?php endif; ?>
        <div class="row g-3 mb-3">
            <div class="col-lg-7"><div class="card h-100 mb-0" id="backlog-item-form-what"><div class="card-header"><h5 class="card-title mb-0">The backlog item</h5></div><div class="card-body">
                <label class="form-label fs-12 text-muted" for="backlog-item-form-field-title">Title (what will be different when it is done)</label>
                <input type="text" name="title" id="backlog-item-form-field-title" class="form-control btn-touch mb-3" maxlength="200" required value="<?= e($v('title')) ?>" placeholder="Receiving a purchase order asks for the lot number">
                <label class="form-label fs-12 text-muted" for="backlog-item-form-field-description">Description</label>
                <textarea name="description" id="backlog-item-form-field-description" class="form-control" rows="8" maxlength="20000"><?= e($v('description') ?? '') ?></textarea>
            </div></div></div>
            <div class="col-lg-5"><div class="card h-100 mb-0" id="backlog-item-form-plan"><div class="card-header"><h5 class="card-title mb-0">Planning</h5></div><div class="card-body">
                <div class="fs-12 text-muted">From ticket</div>
                <div class="fw-semibold mb-3 text-break" id="backlog-item-form-ticket"><?= $ticket !== null ? e($ticket['number'] . ' ' . $ticket['subject']) : '<span class="text-muted fw-normal">— (not from a ticket)</span>' ?></div>
                <div class="row g-2 mb-3">
                    <div class="col-6"><label class="form-label fs-12 text-muted" for="backlog-item-form-field-kind">Kind</label><select name="kind" id="backlog-item-form-field-kind" class="form-select btn-touch"><?php foreach (BACKLOG_KINDS as $k => $label): ?><option value="<?= e($k) ?>" <?= $v('kind') === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
                    <div class="col-6"><label class="form-label fs-12 text-muted" for="backlog-item-form-field-priority">Priority</label><select name="priority" id="backlog-item-form-field-priority" class="form-select btn-touch"><?php foreach (PRIORITY_COLORS as $k => $c): ?><option value="<?= e($k) ?>" <?= $v('priority') === $k ? 'selected' : '' ?>><?= e(ucfirst($k)) ?></option><?php endforeach; ?></select></div>
                </div>
                <label class="form-label fs-12 text-muted" for="backlog-item-form-field-sprint">Sprint</label>
                <select name="sprint" id="backlog-item-form-field-sprint" class="form-select btn-touch"><option value="">No sprint yet</option><?php foreach ($sprints as $s): ?><option value="<?= (int) $s['sprint_id'] ?>" <?= $v('sprint_id') === $s['sprint_id'] ? 'selected' : '' ?>><?= e($s['name']) ?><?= $s['state'] === 'active' ? ' (active)' : '' ?></option><?php endforeach; ?></select>
                <label class="form-label fs-12 text-muted mt-3" for="backlog-item-form-field-process">Business process it changes</label>
                <?php $bpNow = $v('business_process_id'); ?>
                <select name="business_process" id="backlog-item-form-field-process" class="form-select btn-touch"><option value=""><?= $ticket !== null ? "The ticket's process" : 'None' ?></option><?php foreach ($processes as $p): ?><option value="<?= (int) $p['process_id'] ?>" <?= $bpNow === $p['process_id'] ? 'selected' : '' ?>><?= e($p['label']) ?></option><?php endforeach; ?><?php if ($cur !== null && $bpNow !== null && !in_array($bpNow, array_column($processes, 'process_id'), true)): ?><option value="<?= (int) $bpNow ?>" selected><?= e((string) $cur['business_process']) ?> (archived)</option><?php endif; ?></select>
            </div></div></div>
        </div>
        <button type="submit" class="btn btn-primary btn-touch w-100 mb-2" id="backlog-item-form-save-btn"><?= $cur === null ? 'Save the item and add its artifacts' : 'Save' ?></button>
        <?php if ($cur === null): ?><div class="fs-12 text-muted text-center" id="backlog-item-form-words">It is saved as a draft. You add the story, the acceptance criteria and the build prompt next; a lead approves the build prompt.</div><?php endif; ?>
    </form>
</div>
