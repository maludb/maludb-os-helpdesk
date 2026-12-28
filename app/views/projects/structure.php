<?php /** Projects, modules and business processes as one collapsible tree (screen `project-structure`). Data: projects (each with modules, each with processes in tree order), unplaced (processes in no module), withArchived,
          manage (projects and modules), manageProcesses (business processes), apps (key => name), here, notice.
          A node with something under it is a <details> (it opens and closes without script); the script at the end remembers what was open, opens and closes everything, finds by name, and shows the small forms.
          A business process's name opens its dashboard (/projects/processes/{id}), where it is described, renamed, moved and archived. */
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
$plural = static fn (int $n, string $one): string => $n . ' ' . $one . ($n === 1 ? '' : (str_ends_with($one, 's') ? 'es' : 's'));
/** A small round button in a row that shows the form with this id. */
$reveal = static fn (string $target, string $icon, string $label, string $id): string => '<button type="button" class="btn btn-light btn-sm tree-btn" data-tree-reveal="' . $target . '" id="' . $id . '" aria-label="' . e($label) . '" title="' . e($label) . '"><i class="feather-' . $icon . '"></i></button>';
/** One node: a <details> when it has something under it (or a form to show), else a plain row. $body is what sits under the row. */
$node = static function (string $id, string $key, string $row, string $body, bool $open, bool $branch): string {
    if (!$branch && $body === '') {
        return '<div class="tree-node tree-leaf" id="' . $id . '"><div class="tree-row"><i class="feather-minus tree-chevron tree-chevron-none"></i>' . $row . '</div></div>';
    }
    return '<details class="tree-node' . ($branch ? '' : ' tree-leaf') . '" id="' . $id . '" data-tree-key="' . $key . '"' . ($open ? ' open' : '') . '><summary class="tree-row"><i class="feather-chevron-right tree-chevron' . ($branch ? '' : ' tree-chevron-none') . '"></i>' . $row . '</summary>'
        . '<div class="tree-children">' . $body . '</div></details>';
};
/** The business processes of one module (or the unplaced ones) as nested nodes. $rows are in tree order; a row whose parent is not among them starts at the top. */
$processes = static function (array $rows) use ($form, $node, $reveal, $plural, $manageProcesses, $here, $openQuestions): string {
    $ids = array_column($rows, 'process_id');
    $kids = [];
    foreach ($rows as $bp) {
        $kids[$bp['parent_id'] !== null && in_array($bp['parent_id'], $ids, true) ? $bp['parent_id'] : 0][] = $bp;
    }
    $draw = static function (array $bp) use (&$draw, $kids, $form, $node, $reveal, $plural, $manageProcesses, $here, $openQuestions): string {
        $pid = (int) $bp['process_id']; $gone = $bp['archived_at'] !== null; $mine = $kids[$pid] ?? [];
        $row = '<i class="feather-' . ($mine !== [] ? 'git-merge' : 'corner-down-right') . ' text-muted"></i>'
            . hx_link(with_back('/projects/processes/' . $pid, $here), e($bp['name']), 'tree-name ' . ($gone ? 'text-muted text-decoration-line-through' : ($mine !== [] ? 'fw-semibold' : '')), 'id="structure-process-' . $pid . '-name" title="Open its dashboard"')
            . ($gone ? '<span class="badge bg-soft-secondary text-secondary">Archived</span>' : '')
            . ($bp['description'] !== null ? '<i class="feather-file-text text-muted fs-12" title="It has a description"></i>' : '')
            . '<span class="tree-counts" id="structure-process-' . $pid . '-counts">' . ($mine !== [] ? $plural(count($mine), 'process') . ' · ' : '') . $plural((int) $bp['ticket_count'], 'ticket') . ' · ' . $plural((int) $bp['test_case_count'], 'test case') . '</span>'
            . (($openQuestions[$pid] ?? 0) > 0 ? '<span class="badge bg-soft-warning text-warning" id="structure-process-' . $pid . '-questions" title="Open stakeholder questions"><i class="feather-help-circle"></i> ' . (int) $openQuestions[$pid] . '</span>' : '')
            . '<span class="tree-actions">' . ($manageProcesses && !$gone ? $reveal('structure-process-' . $pid . '-child-form', 'plus', 'Add a process under ' . $bp['name'], 'structure-process-' . $pid . '-child-btn') : '') . '</span>';
        $body = '';
        if ($manageProcesses && !$gone) {
            $body .= $form('/settings/processes/save.php', '<input type="hidden" name="parent" value="' . $pid . '"><input type="text" name="name" id="structure-process-' . $pid . '-child-field-name" class="form-control btn-touch flex-grow-1 w-auto" maxlength="120" required aria-label="A process under ' . e($bp['name']) . '" placeholder="A process under ' . e($bp['name']) . '">'
                . '<button type="submit" class="btn btn-primary btn-touch" id="structure-process-' . $pid . '-child-add-btn">Add under it</button>', 'class="tree-form d-flex flex-wrap gap-2" id="structure-process-' . $pid . '-child-form" hidden');
        }
        foreach ($mine as $c) {
            $body .= $draw($c);
        }
        return $node('structure-process-' . $pid, 'bp' . $pid, $row, $body, false, $mine !== []);
    };
    return implode('', array_map($draw, $kids[0] ?? []));
}; ?>
<?= view('shared/header.php', ['id' => 'project-structure', 'title' => 'Projects', 'crumbs' => [['Home', '/'], ['Projects', null]]]) ?>
<div class="main-content" id="project-structure-content">
    <?= view('shared/notice.php', ['notice' => $notice]) ?>
    <div class="card mb-3" id="project-structure-card">
        <div class="card-header d-flex flex-wrap align-items-center gap-2" id="project-structure-tools">
            <input type="search" id="project-structure-find" class="form-control btn-touch flex-grow-1 w-auto" placeholder="Find a project, module or business process…" aria-label="Find in the tree" maxlength="80" autocomplete="off">
            <button type="button" class="btn btn-light btn-touch" id="project-structure-open-all"><i class="feather-chevrons-down me-1"></i>Open all</button>
            <button type="button" class="btn btn-light btn-touch" id="project-structure-close-all"><i class="feather-chevrons-up me-1"></i>Close all</button>
            <?= hx_link('/projects/structure/' . ($withArchived ? '' : '?archived=yes'), $withArchived ? 'Hide archived' : 'Show archived', 'fs-12 fw-semibold', 'id="project-structure-archived-toggle"') ?>
        </div>
        <div class="card-body">
            <div class="fs-12 text-muted mb-2" id="project-structure-intro">A project has modules; a module has business processes; a process can have processes under it, to any depth. Open a business process to see its description, tickets, sprints and history.</div>
            <?php if ($projects === []): ?>
            <div class="empty-state" id="project-structure-empty">
                <span class="avatar-text avatar-lg rounded"><i class="feather-folder"></i></span>
                <div><div class="fw-semibold">No projects yet</div><div class="fs-12 text-muted">A project is one implementation, for example "Cidery go-live". Add it, then its modules, then the business processes of each module.<?= $manage ? '' : ' A lead adds them.' ?></div></div>
            </div>
            <?php endif; ?>
            <div class="tree" id="project-structure-tree">
            <?php foreach ($projects as $p) {
                $pid = (int) $p['project_id']; $pGone = $p['archived_at'] !== null;
                $row = '<i class="feather-folder text-primary"></i><span class="tree-name fw-bold ' . ($pGone ? 'text-muted text-decoration-line-through' : '') . '" id="project-' . $pid . '-name">' . e($p['name']) . '</span>'
                    . ($pGone ? '<span class="badge bg-soft-secondary text-secondary">Archived</span>' : '')
                    . '<span class="tree-counts">' . $plural(count($p['modules']), 'module') . '</span>'
                    . '<span class="tree-actions">' . ($manage && !$pGone ? $reveal('project-' . $pid . '-module-form', 'plus', 'Add a module to ' . $p['name'], 'project-' . $pid . '-module-btn') : '')
                    . ($manage ? $reveal('project-' . $pid . '-edit', $pGone ? 'rotate-ccw' : 'edit-2', ($pGone ? 'Restore ' : 'Rename or archive ') . $p['name'], 'project-' . $pid . '-edit-btn') : '') . '</span>';
                $body = $p['description'] !== null ? '<div class="fs-12 text-muted mb-1" id="project-' . $pid . '-description">' . nl2br(e($p['description'])) . '</div>' : '';
                if ($manage) {
                    $body .= '<div class="tree-form" id="project-' . $pid . '-edit" hidden>'
                        . ($pGone ? '' : $form('/projects/structure/project.php', '<input type="hidden" name="project" value="' . $pid . '"><input type="text" name="name" id="project-' . $pid . '-field-name" class="form-control btn-touch flex-grow-1 w-auto" maxlength="120" required aria-label="Name" value="' . e($p['name']) . '">'
                            . '<input type="text" name="description" id="project-' . $pid . '-field-description" class="form-control btn-touch flex-grow-1 w-auto" maxlength="2000" placeholder="What it is for (optional)" aria-label="Description" value="' . e($p['description'] ?? '') . '">'
                            . '<button type="submit" class="btn btn-primary btn-touch" id="project-' . $pid . '-save-btn">Save</button>', 'class="d-flex flex-wrap gap-2"'))
                        . $form('/projects/structure/project-archive.php', '<input type="hidden" name="project" value="' . $pid . '">' . ($pGone ? '<input type="hidden" name="restore" value="yes">' : '')
                            . '<button type="submit" class="btn btn-light btn-sm mt-2" id="project-' . $pid . '-' . ($pGone ? 'restore' : 'archive') . '-btn">' . ($pGone ? 'Restore the project' : 'Archive the project') . '</button>',
                            $pGone ? '' : 'hx-confirm="Take ' . e($p['name']) . ' out of the list? Its modules and their business processes stay as they are and come back with it."') . '</div>';
                    if (!$pGone) {
                        $body .= $form('/projects/structure/module.php', '<input type="hidden" name="project" value="' . $pid . '"><input type="text" name="name" id="project-' . $pid . '-module-field-name" class="form-control btn-touch flex-grow-1 w-auto" maxlength="120" required placeholder="A module, for example Purchasing" aria-label="Module">'
                            . $appSelect('project-' . $pid . '-module-field-application', null) . '<button type="submit" class="btn btn-primary btn-touch" id="project-' . $pid . '-module-add-btn">Add module</button>', 'class="tree-form d-flex flex-wrap gap-2" id="project-' . $pid . '-module-form" hidden');
                    }
                }
                if ($p['modules'] === []) {
                    $body .= '<div class="fs-12 text-muted py-1" id="project-' . $pid . '-modules-empty">No modules yet.' . ($manage && !$pGone ? ' Use the + on the project to add one.' : '') . '</div>';
                }
                foreach ($p['modules'] as $m) {
                    $mid = (int) $m['module_id']; $mGone = $m['archived_at'] !== null;
                    $mrow = '<i class="feather-box text-info"></i><span class="tree-name fw-semibold ' . ($mGone ? 'text-muted text-decoration-line-through' : '') . '" id="project-module-' . $mid . '-name">' . e($m['name']) . '</span>'
                        . ($m['app_name'] !== null ? '<span class="badge bg-soft-primary text-primary" id="project-module-' . $mid . '-app">' . e($m['app_name']) . '</span>' : '')
                        . ($mGone ? '<span class="badge bg-soft-secondary text-secondary">Archived</span>' : '')
                        . '<span class="tree-counts">' . $plural(count($m['processes']), 'process') . '</span>'
                        . '<span class="tree-actions">' . ($manageProcesses && !$mGone && !$pGone ? $reveal('project-module-' . $mid . '-process-form', 'plus', 'Add a business process to ' . $m['name'], 'project-module-' . $mid . '-process-btn') : '')
                        . ($manage ? $reveal('project-module-' . $mid . '-edit', $mGone ? 'rotate-ccw' : 'edit-2', ($mGone ? 'Restore ' : 'Rename or archive ') . $m['name'], 'project-module-' . $mid . '-edit-btn') : '') . '</span>';
                    $mbody = '';
                    if ($manage) {
                        $mbody .= '<div class="tree-form" id="project-module-' . $mid . '-edit" hidden>'
                            . ($mGone ? '' : $form('/projects/structure/module.php', '<input type="hidden" name="module" value="' . $mid . '"><input type="text" name="name" id="project-module-' . $mid . '-field-name" class="form-control btn-touch flex-grow-1 w-auto" maxlength="120" required aria-label="Name" value="' . e($m['name']) . '">'
                                . $appSelect('project-module-' . $mid . '-field-application', $m['app_key']) . '<button type="submit" class="btn btn-primary btn-touch" id="project-module-' . $mid . '-save-btn">Save</button>', 'class="d-flex flex-wrap gap-2"'))
                            . $form('/projects/structure/module-archive.php', '<input type="hidden" name="module" value="' . $mid . '">' . ($mGone ? '<input type="hidden" name="restore" value="yes">' : '')
                                . '<button type="submit" class="btn btn-light btn-sm mt-2" id="project-module-' . $mid . '-' . ($mGone ? 'restore' : 'archive') . '-btn">' . ($mGone ? 'Restore the module' : 'Archive the module') . '</button>',
                                $mGone ? '' : 'hx-confirm="Take ' . e($m['name']) . ' out of ' . e($p['name']) . '? Its business processes keep it and show as not placed until it is back."') . '</div>';
                    }
                    if ($manageProcesses && !$mGone && !$pGone) {
                        $mbody .= $form('/settings/processes/save.php', '<input type="hidden" name="module" value="' . $mid . '"><input type="text" name="name" id="project-module-' . $mid . '-process-field-name" class="form-control btn-touch flex-grow-1 w-auto" maxlength="120" required placeholder="A business process, for example Purchase to pay" aria-label="Business process">'
                            . '<button type="submit" class="btn btn-primary btn-touch" id="project-module-' . $mid . '-process-add-btn">Add business process</button>', 'class="tree-form d-flex flex-wrap gap-2" id="project-module-' . $mid . '-process-form" hidden');
                    }
                    if ($m['processes'] === []) {
                        $mbody .= '<div class="fs-12 text-muted py-1" id="project-module-' . $mid . '-processes-empty">No business processes yet.' . ($manageProcesses && !$mGone && !$pGone ? ' Use the + on the module to add one.' : '') . '</div>';
                    }
                    $body .= $node('project-module-' . $mid, 'm' . $mid, $mrow, $mbody . $processes($m['processes']), true, true);
                }
                echo $node('project-' . $pid, 'p' . $pid, $row, $body, true, true);
            } ?>
            <?php if ($unplaced !== []): ?>
            <?= $node('project-structure-unplaced', 'unplaced', '<i class="feather-inbox text-warning"></i><span class="tree-name fw-bold">Business processes not in a module</span><span class="tree-counts">' . count($unplaced) . '</span><span class="tree-actions"></span>',
                '<div class="fs-12 text-muted mb-1">These still work on tickets and test cases. Open one and choose its module under "Rename, move or archive"; everything under it goes with it.</div>' . $processes($unplaced), true, true) ?>
            <?php endif; ?>
            </div>
            <div class="fs-12 text-muted mt-2" id="project-structure-none" hidden>Nothing in the tree has that in its name.</div>
        </div>
    </div>
    <?php if ($manage): ?>
    <div class="card mb-3" id="project-add"><div class="card-header"><h5 class="card-title mb-0">Add a project</h5></div><div class="card-body">
        <?= $form('/projects/structure/project.php', '<input type="text" name="name" id="project-add-field-name" class="form-control btn-touch flex-grow-1 w-auto" maxlength="120" required placeholder="Cidery go-live" aria-label="Name">'
            . '<input type="text" name="description" id="project-add-field-description" class="form-control btn-touch flex-grow-1 w-auto" maxlength="2000" placeholder="What it is for (optional)" aria-label="Description">'
            . '<button type="submit" class="btn btn-primary btn-touch" id="project-add-btn"><i class="feather-plus me-1"></i>Add the project</button>', 'class="d-flex flex-wrap gap-2" id="project-add-form"') ?>
    </div></div>
    <?php endif; ?>
</div>
<script>
(function () {
    var tree = document.getElementById('project-structure-tree');
    if (!tree) { return; }
    var KEY = 'hd-project-tree', busy = false, state = {};
    try { state = JSON.parse(localStorage.getItem(KEY) || '{}') || {}; } catch (e) { state = {}; }
    var nodes = function () { return Array.prototype.slice.call(tree.querySelectorAll('details.tree-node')); };
    var keep = function () { try { localStorage.setItem(KEY, JSON.stringify(state)); } catch (e) {} };
    var restore = function () {                                 // what this person left open or closed; a node never touched keeps the page's own choice
        busy = true;
        nodes().forEach(function (d) { var k = d.getAttribute('data-tree-key'); if (Object.prototype.hasOwnProperty.call(state, k)) { d.open = !!state[k]; } });
        setTimeout(function () { busy = false; }, 80);
    };
    nodes().forEach(function (d) {
        d.addEventListener('toggle', function () { if (!busy) { state[d.getAttribute('data-tree-key')] = d.open; keep(); } });
    });
    restore();
    var setAll = function (open) {
        nodes().forEach(function (d) { if (open && d.classList.contains('tree-leaf')) { return; } d.open = open; state[d.getAttribute('data-tree-key')] = open; });
        keep();
    };
    document.getElementById('project-structure-open-all').addEventListener('click', function () { setAll(true); });
    document.getElementById('project-structure-close-all').addEventListener('click', function () { setAll(false); });
    // The small buttons in a row: show (or hide) the form they name, open the node so it can be seen, and put the cursor in it.
    tree.addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-tree-reveal]');
        if (!b) { return; }
        ev.preventDefault();
        var f = document.getElementById(b.getAttribute('data-tree-reveal'));
        if (!f) { return; }
        var show = f.hidden;
        f.hidden = !show;
        if (show) {
            var d = f.closest('details.tree-node');
            if (d && !d.open) { d.open = true; }
            var field = f.querySelector('input[type=text], textarea');
            if (field) { field.focus(); }
        }
    });
    // Find by name: a node stays when its own name matches or something under it does; what matches is opened to view. Clearing the box puts the tree back.
    var find = document.getElementById('project-structure-find'), none = document.getElementById('project-structure-none');
    var all = function () { return Array.prototype.slice.call(tree.querySelectorAll('.tree-node')); };
    var named = function (n, q) { var name = n.querySelector('.tree-row .tree-name'); return !!name && name.textContent.toLowerCase().indexOf(q) !== -1; };
    find.addEventListener('input', function () {
        var q = find.value.trim().toLowerCase();
        if (q === '') { all().forEach(function (n) { n.hidden = false; }); none.hidden = true; restore(); return; }
        busy = true;
        var any = false;
        all().reverse().forEach(function (n) {                  // the deepest first, so a parent knows whether something under it matched
            var own = named(n, q), under = !!n.querySelector('.tree-node[data-tree-hit]');
            if (own || under) { n.setAttribute('data-tree-hit', '1'); any = true; } else { n.removeAttribute('data-tree-hit'); }
            n.hidden = !(own || under);
            if (n.tagName === 'DETAILS' && under) { n.open = true; }
        });
        all().forEach(function (n) {                            // everything under a node that matched by its own name stays in view
            if (named(n, q)) { Array.prototype.forEach.call(n.querySelectorAll('.tree-node'), function (c) { c.hidden = false; }); }
        });
        all().forEach(function (n) { n.removeAttribute('data-tree-hit'); });
        none.hidden = any;
        setTimeout(function () { busy = false; }, 80);
    });
})();
</script>
