<?php /** Projects, modules and business processes as a tree (screen `project-structure`). Data: projects (each with modules, each with processes), unplaced (processes in no module), withArchived, manage (projects and modules),
          manageProcesses (business processes), apps (key => name), allModules (active, for "move to"), allProcesses (active, in tree order, for "under"), here, notice */
$form = static fn (string $action, string $inner, string $extra = ''): string => '<form method="post" action="' . $action . '" hx-post="' . $action . '" hx-target="#flash" ' . $extra . '>' . csrf_field() . '<input type="hidden" name="return_to" value="' . e($here) . '">' . $inner . '</form>';
$appSelect = static function (string $id, ?string $chosen) use ($apps): string {
    if ($apps === []) {
        return '<input type="text" name="application" id="' . $id . '" class="form-control btn-touch w-auto" maxlength="40" placeholder="Application key (optional)" aria-label="Application" value="' . e($chosen ?? '') . '">';
    }
    $o = '<option value="">Not an application</option>';
    foreach ($apps + ($chosen !== null && !isset($apps[$chosen]) ? [$chosen => $chosen] : []) as $k => $n) {
        $o .= '<option value="' . e($k) . '"' . ($chosen === $k ? ' selected' : '') . '>' . e($n) . '</option>';
    }
    return '<select name="application" id="' . $id . '" class="form-select btn-touch w-auto" aria-label="Application">' . $o . '</select>';
};
$moduleSelect = static function (string $id, ?int $chosen) use ($allModules): string {
    $o = '<option value="">No module</option>';
    foreach ($allModules as $m) {
        $o .= '<option value="' . (int) $m['module_id'] . '"' . ($chosen === $m['module_id'] ? ' selected' : '') . '>' . e($m['project_name'] . ' › ' . $m['name']) . '</option>';
    }
    return '<select name="module" id="' . $id . '" class="form-select btn-touch w-auto" aria-label="Module">' . $o . '</select>';
};
/** One business process row, indented by its depth (db/024: any depth), with rename / move / add under it / archive for those who keep the list. */
$process = static function (array $bp) use ($form, $moduleSelect, $manageProcesses, $allProcesses): string {
    $pid = (int) $bp['process_id']; $gone = $bp['archived_at'] !== null; $depth = min((int) $bp['depth'], 8);
    $h = '<div class="py-1" style="padding-left: ' . (1.25 * $depth) . 'rem" id="structure-process-' . $pid . '" data-depth="' . (int) $bp['depth'] . '"><div class="d-flex flex-wrap align-items-center gap-2"><i class="feather-' . ($bp['child_count'] > 0 ? 'git-merge' : 'corner-down-right') . ' text-muted"></i>'
        . '<span class="flex-grow-1 ' . ($gone ? 'text-muted text-decoration-line-through' : ($bp['child_count'] > 0 ? 'fw-semibold' : '')) . '" id="structure-process-' . $pid . '-name">' . e($bp['name']) . '</span>'
        . '<span class="fs-12 text-muted">' . (int) $bp['test_case_count'] . ' test case' . ($bp['test_case_count'] === 1 ? '' : 's') . ' · ' . (int) $bp['ticket_count'] . ' ticket' . ($bp['ticket_count'] === 1 ? '' : 's') . '</span></div>';
    if ($manageProcesses && !$gone) {
        $under = '<option value="">At the top of its module</option>';
        foreach ($allProcesses as $o) {
            if ($o['process_id'] !== $pid) {
                $under .= '<option value="' . (int) $o['process_id'] . '"' . ($bp['parent_id'] === $o['process_id'] ? ' selected' : '') . '>Under ' . e($o['label']) . '</option>';
            }
        }
        $h .= '<details class="ms-4" id="structure-process-' . $pid . '-edit"><summary class="fs-12 fw-semibold">Add under it, rename or move</summary>'
            . $form('/settings/processes/save.php', '<input type="hidden" name="parent" value="' . $pid . '"><input type="text" name="name" id="structure-process-' . $pid . '-child-field-name" class="form-control btn-touch flex-grow-1 w-auto" maxlength="120" required aria-label="A process under ' . e($bp['name']) . '" placeholder="A process under ' . e($bp['name']) . '">'
                . '<button type="submit" class="btn btn-light btn-touch" id="structure-process-' . $pid . '-child-add-btn"><i class="feather-plus me-1"></i>Add under it</button>', 'class="d-flex flex-wrap gap-2 mt-2" id="structure-process-' . $pid . '-child-form"')
            . $form('/settings/processes/save.php', '<input type="hidden" name="business_process" value="' . $pid . '"><input type="text" name="name" id="structure-process-' . $pid . '-field-name" class="form-control btn-touch flex-grow-1 w-auto" maxlength="120" required aria-label="Name" value="' . e($bp['name']) . '">'
                . '<select name="parent" id="structure-process-' . $pid . '-field-parent" class="form-select btn-touch w-auto" style="max-width: 100%" aria-label="Under">' . $under . '</select>'
                . ($bp['parent_id'] === null ? $moduleSelect('structure-process-' . $pid . '-field-module', $bp['module_id']) : '') . '<button type="submit" class="btn btn-primary btn-touch" id="structure-process-' . $pid . '-save-btn">Save</button>', 'class="d-flex flex-wrap gap-2 mt-2"')
            . $form('/settings/processes/archive.php', '<input type="hidden" name="business_process" value="' . $pid . '"><button type="submit" class="btn btn-light btn-sm mt-2" id="structure-process-' . $pid . '-archive-btn">Archive</button>',
                'hx-confirm="Take ' . e($bp['name']) . ' out of the list, with everything under it? What already names it keeps it."') . '</details>';
    }
    return $h . '</div>';
}; ?>
<?= view('shared/header.php', ['id' => 'project-structure', 'title' => 'Projects', 'crumbs' => [['Home', '/'], ['Projects', null]]]) ?>
<div class="main-content" id="project-structure-content">
    <?= view('shared/notice.php', ['notice' => $notice]) ?>
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3" id="project-structure-intro">
        <div class="flex-grow-1 fs-12 text-muted">A project has modules; a module has business processes; a business process can have processes under it, to any depth. Tickets and test cases choose one from here, at any level.</div>
        <?= hx_link('/projects/structure/' . ($withArchived ? '' : '?archived=yes'), $withArchived ? 'Hide archived' : 'Show archived', 'fs-12 fw-semibold', 'id="project-structure-archived-toggle"') ?>
    </div>
    <?php if ($projects === []): ?>
    <div class="card mb-3" id="project-structure-card"><div class="card-body">
        <div class="empty-state" id="project-structure-empty">
            <span class="avatar-text avatar-lg rounded"><i class="feather-folder"></i></span>
            <div><div class="fw-semibold">No projects yet</div><div class="fs-12 text-muted">A project is one implementation, for example "Cidery go-live". Add it, then its modules, then the business processes of each module.<?= $manage ? '' : ' A lead adds them.' ?></div></div>
        </div>
    </div></div>
    <?php endif; ?>
    <?php foreach ($projects as $p): $pid = (int) $p['project_id']; $pGone = $p['archived_at'] !== null; ?>
    <div class="card mb-3" id="project-<?= $pid ?>"><div class="card-header d-flex flex-wrap align-items-center gap-2">
        <i class="feather-folder"></i><h5 class="card-title mb-0 flex-grow-1 <?= $pGone ? 'text-muted text-decoration-line-through' : '' ?>" id="project-<?= $pid ?>-name"><?= e($p['name']) ?></h5>
        <?php if ($pGone): ?><span class="badge bg-soft-secondary text-secondary">Archived</span><?php endif; ?>
        <span class="fs-12 text-muted"><?= count($p['modules']) ?> module<?= count($p['modules']) === 1 ? '' : 's' ?></span></div><div class="card-body">
        <?php if ($p['description'] !== null): ?><div class="fs-12 mb-2" id="project-<?= $pid ?>-description"><?= nl2br(e($p['description'])) ?></div><?php endif; ?>
        <?php if ($manage): ?>
        <details class="mb-3" id="project-<?= $pid ?>-edit"><summary class="fs-12 fw-semibold"><?= $pGone ? 'Restore' : 'Rename or archive the project' ?></summary>
            <?php if (!$pGone): ?>
            <?= $form('/projects/structure/project.php', '<input type="hidden" name="project" value="' . $pid . '"><input type="text" name="name" id="project-' . $pid . '-field-name" class="form-control btn-touch flex-grow-1 w-auto" maxlength="120" required aria-label="Name" value="' . e($p['name']) . '">'
                . '<input type="text" name="description" id="project-' . $pid . '-field-description" class="form-control btn-touch flex-grow-1 w-auto" maxlength="2000" placeholder="What it is for (optional)" aria-label="Description" value="' . e($p['description'] ?? '') . '">'
                . '<button type="submit" class="btn btn-primary btn-touch" id="project-' . $pid . '-save-btn">Save</button>', 'class="d-flex flex-wrap gap-2 mt-2"') ?>
            <?php endif; ?>
            <?= $form('/projects/structure/project-archive.php', '<input type="hidden" name="project" value="' . $pid . '">' . ($pGone ? '<input type="hidden" name="restore" value="yes">' : '')
                . '<button type="submit" class="btn btn-light btn-sm mt-2" id="project-' . $pid . '-' . ($pGone ? 'restore' : 'archive') . '-btn">' . ($pGone ? 'Restore the project' : 'Archive the project') . '</button>',
                $pGone ? '' : 'hx-confirm="Take ' . e($p['name']) . ' out of the list? Its modules and their business processes stay as they are and come back with it."') ?>
        </details>
        <?php endif; ?>
        <?php if ($p['modules'] === []): ?><div class="fs-12 text-muted mb-2" id="project-<?= $pid ?>-modules-empty">No modules yet.</div><?php endif; ?>
        <?php foreach ($p['modules'] as $m): $mid = (int) $m['module_id']; $mGone = $m['archived_at'] !== null; ?>
        <div class="border rounded p-3 mb-2" id="project-module-<?= $mid ?>">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-1"><i class="feather-box"></i><span class="fw-semibold flex-grow-1 <?= $mGone ? 'text-muted text-decoration-line-through' : '' ?>" id="project-module-<?= $mid ?>-name"><?= e($m['name']) ?></span>
                <?php if ($m['app_name'] !== null): ?><span class="badge bg-soft-primary text-primary" id="project-module-<?= $mid ?>-app"><?= e($m['app_name']) ?></span><?php endif; ?>
                <?php if ($mGone): ?><span class="badge bg-soft-secondary text-secondary">Archived</span><?php endif; ?></div>
            <?php if ($manage): ?>
            <details class="mb-2" id="project-module-<?= $mid ?>-edit"><summary class="fs-12 fw-semibold"><?= $mGone ? 'Restore' : 'Rename or archive the module' ?></summary>
                <?php if (!$mGone): ?>
                <?= $form('/projects/structure/module.php', '<input type="hidden" name="module" value="' . $mid . '"><input type="text" name="name" id="project-module-' . $mid . '-field-name" class="form-control btn-touch flex-grow-1 w-auto" maxlength="120" required aria-label="Name" value="' . e($m['name']) . '">'
                    . $appSelect('project-module-' . $mid . '-field-application', $m['app_key']) . '<button type="submit" class="btn btn-primary btn-touch" id="project-module-' . $mid . '-save-btn">Save</button>', 'class="d-flex flex-wrap gap-2 mt-2"') ?>
                <?php endif; ?>
                <?= $form('/projects/structure/module-archive.php', '<input type="hidden" name="module" value="' . $mid . '">' . ($mGone ? '<input type="hidden" name="restore" value="yes">' : '')
                    . '<button type="submit" class="btn btn-light btn-sm mt-2" id="project-module-' . $mid . '-' . ($mGone ? 'restore' : 'archive') . '-btn">' . ($mGone ? 'Restore the module' : 'Archive the module') . '</button>',
                    $mGone ? '' : 'hx-confirm="Take ' . e($m['name']) . ' out of ' . e($p['name']) . '? Its business processes keep it and show as not placed until it is back."') ?>
            </details>
            <?php endif; ?>
            <div class="ms-3" id="project-module-<?= $mid ?>-processes">
                <?php if ($m['processes'] === []): ?><div class="fs-12 text-muted" id="project-module-<?= $mid ?>-processes-empty">No business processes yet.</div><?php endif; ?>
                <?php foreach ($m['processes'] as $bp) { echo $process($bp); } ?>
                <?php if ($manageProcesses && !$mGone && !$pGone): ?>
                <?= $form('/settings/processes/save.php', '<input type="hidden" name="module" value="' . $mid . '"><input type="text" name="name" id="project-module-' . $mid . '-process-field-name" class="form-control btn-touch flex-grow-1 w-auto" maxlength="120" required placeholder="A business process, for example Purchase to pay" aria-label="Business process">'
                    . '<button type="submit" class="btn btn-light btn-touch" id="project-module-' . $mid . '-process-add-btn"><i class="feather-plus me-1"></i>Add business process</button>', 'class="d-flex flex-wrap gap-2 mt-2" id="project-module-' . $mid . '-process-form"') ?>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
        <?php if ($manage && !$pGone): ?>
        <?= $form('/projects/structure/module.php', '<input type="hidden" name="project" value="' . $pid . '"><input type="text" name="name" id="project-' . $pid . '-module-field-name" class="form-control btn-touch flex-grow-1 w-auto" maxlength="120" required placeholder="A module, for example Purchasing" aria-label="Module">'
            . $appSelect('project-' . $pid . '-module-field-application', null) . '<button type="submit" class="btn btn-light btn-touch" id="project-' . $pid . '-module-add-btn"><i class="feather-plus me-1"></i>Add module</button>', 'class="d-flex flex-wrap gap-2 mt-2" id="project-' . $pid . '-module-form"') ?>
        <?php endif; ?>
    </div></div>
    <?php endforeach; ?>
    <?php if ($manage): ?>
    <div class="card mb-3" id="project-add"><div class="card-header"><h5 class="card-title mb-0">Add a project</h5></div><div class="card-body">
        <?= $form('/projects/structure/project.php', '<input type="text" name="name" id="project-add-field-name" class="form-control btn-touch flex-grow-1 w-auto" maxlength="120" required placeholder="Cidery go-live" aria-label="Name">'
            . '<input type="text" name="description" id="project-add-field-description" class="form-control btn-touch flex-grow-1 w-auto" maxlength="2000" placeholder="What it is for (optional)" aria-label="Description">'
            . '<button type="submit" class="btn btn-primary btn-touch" id="project-add-btn"><i class="feather-plus me-1"></i>Add the project</button>', 'class="d-flex flex-wrap gap-2" id="project-add-form"') ?>
    </div></div>
    <?php endif; ?>
    <?php if ($unplaced !== []): ?>
    <div class="card mb-3" id="project-structure-unplaced"><div class="card-header"><h5 class="card-title mb-0">Business processes not in a module (<?= count($unplaced) ?>)</h5></div><div class="card-body">
        <div class="fs-12 text-muted mb-2">These still work on tickets and test cases. Open "Add under it, rename or move" to place one in a module; everything under it goes with it.</div>
        <?php foreach ($unplaced as $bp) { echo $process($bp); } ?>
    </div></div>
    <?php endif; ?>
</div>
