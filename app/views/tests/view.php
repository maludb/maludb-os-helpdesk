<?php /** One test case (screen `test-case-view`). Data: t, steps, tickets, edit, manage, canTicket, tz, here, notice */
$id = (int) $t['test_case_id']; [$stateLabel, $stateColor] = TEST_STATES[$t['state']]; $n = count($steps);
$post = static fn (string $file, string $inner, string $extra = ''): string => '<form method="post" action="/tests/' . $file . '" hx-post="/tests/' . $file . '" hx-target="#flash" class="d-inline" ' . $extra . '>' . csrf_field() . '<input type="hidden" name="test_case" value="' . $id . '">' . $inner . '</form>'; ?>
<?= view('shared/header.php', ['id' => 'test-case-view', 'title' => $t['number'] . ' ' . $t['title'], 'crumbs' => [['Home', '/'], ['Test cases', '/tests/'], [$t['number'], null]], 'back' => back_link() ?? ['/tests/', 'Test cases'],
    'action' => $edit ? hx_link(with_back('/tests/' . $id . '/edit', $here), '<i class="feather-edit-2 me-1"></i>Edit', 'btn btn-light btn-touch', 'id="test-case-view-edit-btn"') : '']) ?>
<div class="main-content" id="test-case-view-content">
    <?= view('shared/notice.php', ['notice' => $notice]) ?>
    <div class="row g-3">
        <div class="col-lg-5">
            <div class="card mb-3" id="test-case-facts"><div class="card-body">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2"><span class="badge bg-soft-<?= e($stateColor) ?> text-<?= e($stateColor) ?>" id="test-case-state"><?= e($stateLabel) ?></span><span class="fs-12 text-muted" id="test-case-version">Version <?= (int) $t['version'] ?></span></div>
                <dl class="row mb-0 fs-12">
                    <dt class="col-5 text-muted">Module</dt><dd class="col-7" id="test-case-module"><?= $t['app_name'] !== null ? e($t['app_name']) : '—' ?></dd>
                    <dt class="col-5 text-muted">Screen</dt><dd class="col-7 text-break" id="test-case-screen"><?= $t['source_url'] !== null ? '<a href="' . e($t['source_url']) . '" id="test-case-screen-link">' . e($t['source_title'] ?? $t['source_path']) . '</a>' : '—' ?></dd>
                    <dt class="col-5 text-muted">Business process</dt><dd class="col-7" id="test-case-process"><?= $t['business_process'] !== null ? (has_right('projects.read') ? hx_link(with_back('/projects/processes/' . (int) $t['business_process_id'], here_url()), e($t['business_process'])) : e($t['business_process'])) : '—' ?></dd>
                    <dt class="col-5 text-muted">Owner</dt><dd class="col-7" id="test-case-owner"><?= $t['owner_name'] !== null ? e($t['owner_name']) : '—' ?></dd>
                    <dt class="col-5 text-muted">Changed</dt><dd class="col-7"><?= e(format_ts($t['updated_at'], $tz, 'M j, Y g:i A')) ?></dd>
                </dl>
                <?php if ($t['objective'] !== null): ?><div class="border-top pt-2 mt-2 fs-12" id="test-case-objective"><div class="text-muted">Objective</div><?= nl2br(e($t['objective'])) ?></div><?php endif; ?>
                <?php if ($t['preconditions'] !== null): ?><div class="border-top pt-2 mt-2 fs-12" id="test-case-preconditions"><div class="text-muted">What must be in place first</div><?= nl2br(e($t['preconditions'])) ?></div><?php endif; ?>
                <div class="d-flex flex-wrap gap-1 mt-3" id="test-case-actions">
                    <?php if ($t['state'] === 'ready' && $canTicket): ?><?= hx_link('/tickets/new?test_case=' . $id, '<i class="feather-alert-circle me-1"></i>File a ticket about it', 'btn btn-primary btn-touch', 'id="test-case-ticket-btn"') ?><?php endif; ?>
                    <?php if ($manage && $t['state'] === 'draft'): ?><?= $post('ready.php', '<button type="submit" class="btn btn-success btn-touch" id="test-case-ready-btn"' . ($n === 0 ? ' disabled title="Add a step first"' : '') . '><i class="feather-check me-1"></i>Make it ready</button>') ?><?php endif; ?>
                    <?php if ($manage && $t['state'] !== 'retired'): ?><?= $post('retire.php', '<button type="submit" class="btn btn-light btn-touch" id="test-case-retire-btn">Retire</button>', 'hx-confirm="Retire ' . e($t['number']) . '? It keeps its steps and its tickets, and can no longer be changed or chosen."') ?><?php endif; ?>
                </div>
                <?php if ($t['state'] === 'draft' && !$manage): ?><div class="fs-12 text-muted mt-2" id="test-case-draft-words">A draft is yours alone until a lead makes it ready.</div><?php endif; ?>
            </div></div>
            <div class="card mb-3" id="test-case-tickets"><div class="card-header"><h5 class="card-title mb-0">Tickets (<?= count($tickets) ?>)</h5></div><div class="card-body p-0">
                <?php if ($tickets === []): ?><div class="text-muted fs-12 p-3" id="test-case-tickets-empty">No ticket you may see points at this test case.</div><?php endif; ?>
                <?php foreach ($tickets as $k): ?>
                <div class="d-flex align-items-center gap-2 px-3 py-2 border-bottom" id="test-case-ticket-<?= (int) $k['ticket_id'] ?>">
                    <span class="badge bg-<?= e($k['status_color']) ?>"><?= e($k['status_label']) ?></span>
                    <div class="flex-grow-1 text-truncate"><?= hx_link(with_back('/tickets/' . (int) $k['ticket_id'], $here), e($k['number'] . ' ' . $k['subject']), 'text-dark fs-12 fw-semibold') ?></div>
                </div>
                <?php endforeach; ?>
            </div></div>
        </div>
        <div class="col-lg-7">
            <div class="card mb-3" id="test-case-steps"><div class="card-header"><h5 class="card-title mb-0">Steps (<?= $n ?>)</h5></div><div class="card-body">
                <?php if ($n === 0): ?><div class="text-muted fs-12 mb-3" id="test-case-steps-empty"><?= $edit ? 'No steps yet. Add the first one below: what to do, and what should happen.' : 'No steps yet.' ?></div><?php endif; ?>
                <?php foreach ($steps as $s): $sid = (int) $s['step_id']; ?>
                <div class="border rounded p-3 mb-2" id="test-step-<?= $sid ?>">
                    <div class="d-flex align-items-start gap-2">
                        <span class="avatar-text avatar-sm rounded-circle flex-shrink-0" id="test-step-<?= $sid ?>-no"><?= (int) $s['position'] ?></span>
                        <div class="flex-grow-1">
                            <div class="fw-semibold" id="test-step-<?= $sid ?>-action"><?= nl2br(e($s['action'])) ?></div>
                            <?php if ($s['expected'] !== null): ?><div class="fs-12 mt-1" id="test-step-<?= $sid ?>-expected"><span class="text-muted">Should happen:</span> <?= nl2br(e($s['expected'])) ?></div><?php endif; ?>
                        </div>
                    </div>
                    <?php if ($edit): ?>
                    <div class="d-flex flex-wrap gap-1 mt-2">
                        <?= $post('step-move.php', '<input type="hidden" name="step" value="' . $sid . '"><input type="hidden" name="direction" value="up"><button type="submit" class="btn btn-light btn-sm" id="test-step-' . $sid . '-up" aria-label="Move step ' . (int) $s['position'] . ' up"' . ($s['position'] === 1 ? ' disabled' : '') . '><i class="feather-arrow-up"></i></button>') ?>
                        <?= $post('step-move.php', '<input type="hidden" name="step" value="' . $sid . '"><input type="hidden" name="direction" value="down"><button type="submit" class="btn btn-light btn-sm" id="test-step-' . $sid . '-down" aria-label="Move step ' . (int) $s['position'] . ' down"' . ($s['position'] === $n ? ' disabled' : '') . '><i class="feather-arrow-down"></i></button>') ?>
                        <?= $post('step-remove.php', '<input type="hidden" name="step" value="' . $sid . '"><button type="submit" class="btn btn-light btn-sm" id="test-step-' . $sid . '-remove">Remove</button>', 'hx-confirm="Remove step ' . (int) $s['position'] . '?"') ?>
                    </div>
                    <details class="mt-2" id="test-step-<?= $sid ?>-edit"><summary class="fs-12 fw-semibold">Change this step</summary>
                        <form method="post" action="/tests/step.php" hx-post="/tests/step.php" hx-target="#flash" class="mt-2"><?= csrf_field() ?><input type="hidden" name="test_case" value="<?= $id ?>"><input type="hidden" name="step" value="<?= $sid ?>">
                            <label class="form-label fs-12 text-muted" for="test-step-<?= $sid ?>-field-action">Do this</label>
                            <textarea name="action" id="test-step-<?= $sid ?>-field-action" class="form-control mb-2" rows="2" required maxlength="2000"><?= e($s['action']) ?></textarea>
                            <label class="form-label fs-12 text-muted" for="test-step-<?= $sid ?>-field-expected">This should happen</label>
                            <textarea name="expected" id="test-step-<?= $sid ?>-field-expected" class="form-control mb-2" rows="2" maxlength="2000"><?= e($s['expected'] ?? '') ?></textarea>
                            <button type="submit" class="btn btn-primary btn-touch" id="test-step-<?= $sid ?>-save-btn">Save the step</button>
                        </form>
                    </details>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
                <?php if ($edit): ?>
                <form method="post" action="/tests/step.php" hx-post="/tests/step.php" hx-target="#flash" class="border rounded p-3" id="test-step-add-form"><?= csrf_field() ?><input type="hidden" name="test_case" value="<?= $id ?>">
                    <div class="fw-semibold mb-2">Step <?= $n + 1 ?></div>
                    <label class="form-label fs-12 text-muted" for="test-step-add-field-action">Do this</label>
                    <textarea name="action" id="test-step-add-field-action" class="form-control mb-2" rows="2" required maxlength="2000" placeholder="Open Purchase orders and press Receive on PO 7"></textarea>
                    <label class="form-label fs-12 text-muted" for="test-step-add-field-expected">This should happen</label>
                    <textarea name="expected" id="test-step-add-field-expected" class="form-control mb-2" rows="2" maxlength="2000" placeholder="The lot is created and the stock goes up by the quantity received"></textarea>
                    <button type="submit" class="btn btn-primary btn-touch" id="test-step-add-btn"><i class="feather-plus me-1"></i>Add the step</button>
                    <?php if ($t['state'] === 'ready'): ?><div class="fs-12 text-muted mt-2">This test case is ready: changing its steps makes version <?= (int) $t['version'] + 1 ?>.</div><?php endif; ?>
                </form>
                <?php endif; ?>
            </div></div>
        </div>
    </div>
</div>
