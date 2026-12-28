<?php /** One backlog item (screen `backlog-item-view`). Data: b, artifacts (the build prompt first), decisions (newest first), may, canList (sees the backlog; else came from their ticket), questions (asked while working on it), canAsk, sprints, tz, here, notice */
$id = (int) $b['backlog_item_id']; [$stateLabel, $stateColor] = BACKLOG_STATES[$b['state']];
$prompt = null; foreach ($artifacts as $a) { if ($a['kind'] === 'build_prompt') { $prompt = $a; } }
$post = static fn (string $file, string $inner, string $extra = ''): string => '<form method="post" action="/projects/backlog/' . $file . '" hx-post="/projects/backlog/' . $file . '" hx-target="#flash" ' . $extra . '>' . csrf_field() . '<input type="hidden" name="backlog_item" value="' . $id . '">' . $inner . '</form>';
$steps = ['draft' => 'Write the artifacts', 'awaiting_approval' => 'Approval', 'approved' => 'Approved', 'in_build' => 'Build', 'done' => 'Done']; $at = array_search($b['state'], array_keys($steps), true); ?>
<?= view('shared/header.php', ['id' => 'backlog-item-view', 'title' => $b['number'] . ' ' . $b['title'], 'crumbs' => $canList ? [['Home', '/'], ['Backlog', '/projects/backlog/'], [$b['number'], null]] : [['Home', '/'], [$b['ticket_number'], '/tickets/' . (int) $b['ticket_id']], [$b['number'], null]],
    'back' => back_link() ?? ($canList ? ['/projects/backlog/', 'Backlog'] : ['/tickets/' . (int) $b['ticket_id'], 'the ticket']),
    'action' => $may['edit'] ? hx_link(with_back('/projects/backlog/' . $id . '/edit', $here), '<i class="feather-edit-2 me-1"></i>Edit', 'btn btn-light btn-touch', 'id="backlog-item-edit-btn"') : '']) ?>
<div class="main-content" id="backlog-item-view-content">
    <?= view('shared/notice.php', ['notice' => $notice]) ?>
    <?php if ($b['state'] !== 'dropped'): ?>
    <div class="card mb-3" id="backlog-item-steps"><div class="card-body py-2 d-flex flex-wrap align-items-center gap-2">
        <?php $i = 0; foreach ($steps as $k => $label): ?>
        <span class="badge <?= $i < $at ? 'bg-soft-success text-success' : ($i === $at ? 'bg-primary' : 'bg-soft-secondary text-secondary') ?>" id="backlog-item-step-<?= e($k) ?>"><?= $i < $at ? '<i class="feather-check"></i> ' : '' ?><?= $i + 1 ?>. <?= e($label) ?></span>
        <?php $i++; endforeach; ?>
    </div></div>
    <?php endif; ?>
    <div class="row g-3">
        <?php /* on a phone, an item that waits for approval shows what is to be approved before the buttons */ $first = $b['state'] === 'awaiting_approval'; ?>
        <div class="col-lg-4<?= $first ? ' order-2 order-lg-1' : '' ?>">
            <div class="card mb-3" id="backlog-item-facts"><div class="card-body">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2"><span class="badge bg-soft-<?= e($stateColor) ?> text-<?= e($stateColor) ?>" id="backlog-item-state"><?= e($stateLabel) ?></span>
                    <span class="badge bg-soft-<?= e(PRIORITY_COLORS[$b['priority']]) ?> text-<?= e(PRIORITY_COLORS[$b['priority']]) ?>" id="backlog-item-priority"><?= e($b['priority']) ?></span></div>
                <dl class="row mb-0 fs-12">
                    <dt class="col-5 text-muted">Kind</dt><dd class="col-7" id="backlog-item-kind"><?= e(BACKLOG_KINDS[$b['kind']]) ?></dd>
                    <dt class="col-5 text-muted">From ticket</dt><dd class="col-7 text-break" id="backlog-item-ticket"><?= $b['ticket_visible'] ? hx_link(with_back('/tickets/' . (int) $b['ticket_id'], $here), e($b['ticket_number'] . ' ' . $b['ticket_subject']), '', 'id="backlog-item-ticket-link"') : ($b['ticket_id'] !== null ? 'A ticket you may not see' : '—') ?></dd>
                    <dt class="col-5 text-muted">Sprint</dt><dd class="col-7" id="backlog-item-sprint"><?= $b['sprint_name'] !== null ? e($b['sprint_name']) : '—' ?></dd>
                    <dt class="col-5 text-muted">Business process</dt><dd class="col-7 text-break" id="backlog-item-process"><?= $b['process_id'] === null ? '—' : ($canList ? hx_link(with_back('/projects/processes/' . (int) $b['process_id'], $here), e($b['business_process'])) : e($b['business_process'])) ?><?= $b['process_id'] !== null && $b['business_process_id'] === null ? ' <span class="fs-12 text-muted">(the ticket\'s)</span>' : '' ?></dd>
                    <dt class="col-5 text-muted">Owner</dt><dd class="col-7" id="backlog-item-owner"><?= $b['owner_name'] !== null ? e($b['owner_name']) : '—' ?></dd>
                    <?php if ($b['state'] !== 'draft' && $b['submitted_at'] !== null): ?><dt class="col-5 text-muted">Submitted</dt><dd class="col-7" id="backlog-item-submitted"><?= e(format_ts($b['submitted_at'], $tz, 'M j, g:i A')) ?><?= $b['submitted_by_name'] !== null ? ' · ' . e($b['submitted_by_name']) : '' ?></dd><?php endif; ?>
                    <?php if ($b['approved_at'] !== null): ?><dt class="col-5 text-muted">Approved</dt><dd class="col-7" id="backlog-item-approved"><?= e(format_ts($b['approved_at'], $tz, 'M j, g:i A')) ?><?= $b['approved_by_name'] !== null ? ' · ' . e($b['approved_by_name']) : '' ?></dd><?php endif; ?>
                    <dt class="col-5 text-muted">Changed</dt><dd class="col-7"><?= e(format_ts($b['updated_at'], $tz, 'M j, Y g:i A')) ?></dd>
                </dl>
                <?php if ($b['description'] !== null): ?><div class="border-top pt-2 mt-2 fs-12" id="backlog-item-description"><div class="text-muted">Description</div><?= nl2br(e($b['description'])) ?></div><?php endif; ?>
                <?php if ($may['plan'] && $sprints !== []): ?>
                <?= $post('save.php', '<label class="form-label fs-12 text-muted" for="backlog-item-plan-sprint">Plan it into a sprint</label><div class="d-flex gap-2"><select name="sprint" id="backlog-item-plan-sprint" class="form-select btn-touch"><option value="">No sprint</option>'
                    . implode('', array_map(static fn (array $s): string => '<option value="' . (int) $s['sprint_id'] . '"' . ($b['sprint_id'] === $s['sprint_id'] ? ' selected' : '') . '>' . e($s['name']) . ($s['state'] === 'active' ? ' (active)' : '') . '</option>', $sprints))
                    . '</select><button type="submit" class="btn btn-light btn-touch" id="backlog-item-plan-btn">Set</button></div>', 'class="border-top pt-2 mt-2" id="backlog-item-plan"') ?>
                <?php endif; ?>
            </div></div>

            <?php if ($b['state'] === 'draft' && ($may['submit'] || has_right('projects.write'))): ?>
            <div class="card mb-3" id="backlog-item-submit"><div class="card-header"><h5 class="card-title mb-0">Send for approval</h5></div><div class="card-body">
                <?php if ($may['submit']): ?>
                <?= $post('submit.php', '<label class="form-label fs-12 text-muted" for="backlog-item-submit-note">A note for the approver (optional)</label><textarea name="note" id="backlog-item-submit-note" class="form-control mb-2" rows="2" maxlength="4000"></textarea>'
                    . '<button type="submit" class="btn btn-primary btn-touch w-100" id="backlog-item-submit-btn"><i class="feather-send me-1"></i>Submit for approval</button>') ?>
                <div class="fs-12 text-muted mt-2">Once submitted, the artifacts cannot be changed until it is approved or sent back.</div>
                <?php else: ?>
                <div class="fs-12 text-muted" id="backlog-item-submit-needs">Write the build prompt first: it is what a lead approves, and what the agent will run.</div>
                <?php endif; ?>
            </div></div>
            <?php endif; ?>

            <?php if ($may['approve'] || $may['send_back']): ?>
            <div class="card mb-3 border-<?= $b['state'] === 'awaiting_approval' ? 'warning' : 'light' ?>" id="backlog-item-approval"><div class="card-header"><h5 class="card-title mb-0"><?= $b['state'] === 'approved' ? 'Approved' : 'Approval' ?></h5></div><div class="card-body">
                <?php if ($may['approve']): ?><div class="fs-12 mb-2" id="backlog-item-approval-words">Read the build prompt. Approving says it may be run by the agent exactly as it stands.</div><?php endif; ?>
                <?= $post('approve.php', '<label class="form-label fs-12 text-muted" for="backlog-item-approval-note">' . ($may['approve'] ? 'Note (needed to send it back)' : ($b['state'] === 'approved' ? 'Why it is sent back' : 'Note (optional)')) . '</label><textarea name="note" id="backlog-item-approval-note" class="form-control mb-2" rows="2" maxlength="4000"></textarea><div class="d-flex flex-wrap gap-2">'
                    . ($may['approve'] ? '<button type="submit" class="btn btn-success btn-touch flex-grow-1" id="backlog-item-approve-btn"><i class="feather-check me-1"></i>Approve the build prompt</button>' : '')
                    . '<button type="submit" formaction="/projects/backlog/send-back.php" hx-post="/projects/backlog/send-back.php" class="btn btn-light btn-touch flex-grow-1" id="backlog-item-send-back-btn"><i class="feather-corner-up-left me-1"></i>' . (has_right('projects.approve') ? 'Send it back' : 'Take it back') . '</button></div>') ?>
            </div></div>
            <?php endif; ?>

            <div class="card mb-3" id="backlog-item-decisions"><div class="card-header"><h5 class="card-title mb-0">What was decided (<?= count($decisions) ?>)</h5></div><div class="card-body p-0">
                <?php if ($decisions === []): ?><div class="text-muted fs-12 p-3" id="backlog-item-decisions-empty">Nothing yet. Each submission, approval and return is kept here with the build prompt it was made on.</div><?php endif; ?>
                <?php foreach ($decisions as $d): ?>
                <div class="px-3 py-2 border-bottom fs-12" id="backlog-decision-<?= (int) $d['decision_id'] ?>">
                    <div><span class="fw-semibold"><?= e($d['member_name'] ?? 'Someone') ?></span> <?= e(DECISION_WORDS[$d['decision']]) ?> <span class="text-muted">· <?= e(format_ts($d['decided_at'], $tz, 'M j, g:i A')) ?></span></div>
                    <?php if ($d['note'] !== null): ?><div class="mt-1"><?= nl2br(e($d['note'])) ?></div><?php endif; ?>
                    <?php if ($d['prompt_sha256'] !== null): ?><div class="text-muted" title="The fingerprint of the build prompt as it stood">prompt <?= e(substr($d['prompt_sha256'], 0, 12)) ?></div><?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div></div>

            <?php if ($canList): ?>
            <div class="card mb-3" id="backlog-item-questions"><div class="card-header d-flex align-items-center"><h5 class="card-title mb-0 flex-grow-1">Stakeholder questions (<?= count($questions) ?>)</h5>
                <?php if ($canAsk): ?><?= hx_link(with_back('/projects/questions/new?item=' . $id, $here), '<i class="feather-help-circle me-1"></i>Ask', 'btn btn-light btn-sm', 'id="backlog-item-question-ask"') ?><?php endif; ?></div><div class="card-body p-0">
                <?php if ($questions === []): ?><div class="text-muted fs-12 p-3" id="backlog-item-questions-empty">Something only the owner or an expert knows? Ask it here and carry on; the answer comes later.</div><?php endif; ?>
                <?php foreach ($questions as $x): $xid = (int) $x['question_id']; [$xl, $xc] = QUESTION_STATES[$x['state']]; ?>
                <div class="px-3 py-2 border-bottom fs-12 d-flex flex-wrap align-items-center gap-2" id="backlog-item-question-<?= $xid ?>"><div class="flex-grow-1 min-w-0 text-break"><?= hx_link(with_back('/projects/questions/' . $xid, $here), e($x['number'] . ' ' . $x['question']), 'text-dark') ?></div>
                    <span class="badge bg-soft-<?= e($xc) ?> text-<?= e($xc) ?>"><?= e($xl) ?></span></div>
                <?php endforeach; ?>
            </div></div>
            <?php endif; ?>

            <?php if ($may['drop']): ?>
            <?= $post('drop.php', '<button type="submit" class="btn btn-light btn-touch w-100" id="backlog-item-drop-btn">Drop this item</button>', 'class="mb-3" hx-confirm="Drop ' . e($b['number']) . '? It keeps its artifacts and its record, and can no longer be changed."') ?>
            <?php endif; ?>
        </div>

        <div class="col-lg-8<?= $first ? ' order-1 order-lg-2' : '' ?>" id="backlog-item-artifacts">
            <div class="card mb-3 border-primary" id="backlog-item-prompt"><div class="card-header d-flex align-items-center gap-2"><h5 class="card-title mb-0 flex-grow-1"><i class="feather-cpu me-1"></i>Build prompt</h5>
                <?php if ($b['state'] === 'approved'): ?><span class="badge bg-success" id="backlog-item-prompt-approved">Approved</span><?php elseif ($b['state'] === 'awaiting_approval'): ?><span class="badge bg-warning" id="backlog-item-prompt-waiting">Awaiting approval</span><?php endif; ?></div><div class="card-body">
                <?php if ($prompt === null): ?>
                <div class="text-muted fs-12 mb-2" id="backlog-item-prompt-empty">No build prompt yet. It is the instruction an agent will run to build the code for this item, and the thing a lead approves.</div>
                <?php else: ?>
                <pre class="mb-2 p-3 bg-light rounded" style="white-space: pre-wrap; word-break: break-word; max-height: 32rem; overflow: auto" id="backlog-artifact-<?= (int) $prompt['artifact_id'] ?>"><?= e($prompt['body']) ?></pre>
                <div class="fs-12 text-muted mb-2">Last changed by <?= e($prompt['updated_by_name'] ?? 'someone') ?> · <?= e(format_ts($prompt['updated_at'], $tz, 'M j, g:i A')) ?> · <?= number_format(mb_strlen($prompt['body'])) ?> characters</div>
                <?php endif; ?>
                <?php if ($may['edit']): ?>
                <details id="backlog-item-prompt-edit" <?= $prompt === null ? 'open' : '' ?>><summary class="fs-12 fw-semibold"><?= $prompt === null ? 'Write the build prompt' : 'Change the build prompt' ?></summary>
                    <?= $post('artifact.php', ($prompt !== null ? '<input type="hidden" name="artifact" value="' . (int) $prompt['artifact_id'] . '">' : '') . '<input type="hidden" name="kind" value="build_prompt">'
                        . '<textarea name="body" id="backlog-item-prompt-field-body" class="form-control font-monospace mb-2" rows="10" required maxlength="40000" aria-label="Build prompt" placeholder="In the Cidery application, on the Receive screen of a purchase order, add a required Lot number field…">' . e($prompt['body'] ?? '') . '</textarea>'
                        . '<button type="submit" class="btn btn-primary btn-touch" id="backlog-item-prompt-save-btn">Save the build prompt</button>', 'class="mt-2"') ?>
                    <?php if ($prompt !== null): ?><?= $post('artifact-remove.php', '<input type="hidden" name="artifact" value="' . (int) $prompt['artifact_id'] . '"><button type="submit" class="btn btn-light btn-sm mt-2" id="backlog-item-prompt-remove-btn">Remove the build prompt</button>', 'hx-confirm="Remove the build prompt?"') ?><?php endif; ?>
                </details>
                <?php endif; ?>
            </div></div>

            <?php foreach ($artifacts as $a): if ($a['kind'] === 'build_prompt') { continue; } $aid = (int) $a['artifact_id']; ?>
            <div class="card mb-3" id="backlog-artifact-<?= $aid ?>"><div class="card-header d-flex align-items-center gap-2"><span class="badge bg-soft-primary text-primary" id="backlog-artifact-<?= $aid ?>-kind"><?= e(ARTIFACT_KINDS[$a['kind']]) ?></span><h5 class="card-title mb-0 flex-grow-1"><?= e($a['title'] ?? '') ?></h5></div><div class="card-body">
                <div id="backlog-artifact-<?= $aid ?>-body" style="word-break: break-word"><?= nl2br(e($a['body'])) ?></div>
                <div class="fs-12 text-muted mt-2">Last changed by <?= e($a['updated_by_name'] ?? 'someone') ?> · <?= e(format_ts($a['updated_at'], $tz, 'M j, g:i A')) ?></div>
                <?php if ($may['edit']): ?>
                <details class="mt-2" id="backlog-artifact-<?= $aid ?>-edit"><summary class="fs-12 fw-semibold">Change it</summary>
                    <?= $post('artifact.php', '<input type="hidden" name="artifact" value="' . $aid . '"><input type="hidden" name="kind" value="' . e($a['kind']) . '">'
                        . '<input type="text" name="title" id="backlog-artifact-' . $aid . '-field-title" class="form-control btn-touch mb-2" maxlength="200" placeholder="Title (optional)" aria-label="Title" value="' . e($a['title'] ?? '') . '">'
                        . '<textarea name="body" id="backlog-artifact-' . $aid . '-field-body" class="form-control mb-2" rows="6" required maxlength="40000" aria-label="Text">' . e($a['body']) . '</textarea>'
                        . '<button type="submit" class="btn btn-primary btn-touch" id="backlog-artifact-' . $aid . '-save-btn">Save</button>', 'class="mt-2"') ?>
                    <?= $post('artifact-remove.php', '<input type="hidden" name="artifact" value="' . $aid . '"><button type="submit" class="btn btn-light btn-sm mt-2" id="backlog-artifact-' . $aid . '-remove-btn">Remove</button>', 'hx-confirm="Remove this ' . e(strtolower(ARTIFACT_KINDS[$a['kind']])) . '?"') ?>
                </details>
                <?php endif; ?>
            </div></div>
            <?php endforeach; ?>

            <?php if ($may['edit']): ?>
            <div class="card mb-3" id="backlog-artifact-add"><div class="card-header"><h5 class="card-title mb-0">Add an artifact</h5></div><div class="card-body">
                <?= $post('artifact.php', '<div class="row g-2 mb-2"><div class="col-sm-5"><select name="kind" id="backlog-artifact-add-field-kind" class="form-select btn-touch" aria-label="Kind" required>'
                    . implode('', array_map(static fn (string $k): string => '<option value="' . e($k) . '">' . e(ARTIFACT_KINDS[$k]) . '</option>', array_values(array_filter(array_keys(ARTIFACT_KINDS), static fn (string $k): bool => $k !== 'build_prompt'))))
                    . '</select></div><div class="col-sm-7"><input type="text" name="title" id="backlog-artifact-add-field-title" class="form-control btn-touch" maxlength="200" placeholder="Title (optional)" aria-label="Title"></div></div>'
                    . '<textarea name="body" id="backlog-artifact-add-field-body" class="form-control mb-2" rows="5" required maxlength="40000" aria-label="Text" placeholder="As a receiving clerk I want to record the lot number when I receive a purchase order, so that stock can be traced."></textarea>'
                    . '<button type="submit" class="btn btn-primary btn-touch" id="backlog-artifact-add-btn"><i class="feather-plus me-1"></i>Add the artifact</button>', 'id="backlog-artifact-add-form"') ?>
            </div></div>
            <?php elseif ($b['state'] !== 'draft' && count($artifacts) === ($prompt === null ? 0 : 1)): ?>
            <div class="fs-12 text-muted" id="backlog-item-artifacts-none">No other artifacts were written for this item.</div>
            <?php endif; ?>
        </div>
    </div>
</div>
