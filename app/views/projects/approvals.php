<?php /** Approvals (screen `project-approvals`). Data: rows (items awaiting approval with `prompt`, the oldest first), recent (decisions), approve, tz, here, notice */ ?>
<?= view('shared/header.php', ['id' => 'project-approvals', 'title' => 'Approvals', 'crumbs' => [['Home', '/'], ['Projects', null], ['Approvals', null]]]) ?>
<div class="main-content" id="project-approvals-content">
    <?= view('shared/notice.php', ['notice' => $notice]) ?>
    <div class="row g-3">
        <div class="col-lg-8">
            <?php if ($rows === []): ?>
            <div class="card" id="project-approvals-card"><div class="card-body">
                <div class="empty-state" id="project-approvals-empty">
                    <span class="avatar-text avatar-lg rounded"><i class="feather-check-circle"></i></span>
                    <div><div class="fw-semibold">Nothing is waiting for approval</div><div class="fs-12 text-muted">A backlog item comes here when its build prompt is submitted. A lead approves the prompt or sends it back; only an approved prompt is run by an agent.</div></div>
                </div>
            </div></div>
            <?php endif; ?>
            <?php foreach ($rows as $b): $bid = (int) $b['backlog_item_id']; ?>
            <div class="card mb-3" id="project-approval-<?= $bid ?>"><div class="card-header d-flex flex-wrap align-items-center gap-2">
                <h5 class="card-title mb-0 flex-grow-1"><span class="fs-12 text-muted me-1"><?= e($b['number']) ?></span><?= hx_link(with_back('/projects/backlog/' . $bid, $here), e($b['title']), 'text-dark', 'id="project-approval-' . $bid . '-link"') ?></h5>
                <span class="badge bg-soft-<?= e(PRIORITY_COLORS[$b['priority']]) ?> text-<?= e(PRIORITY_COLORS[$b['priority']]) ?>"><?= e($b['priority']) ?></span></div><div class="card-body">
                <div class="fs-12 text-muted mb-2"><?= e(implode(' · ', array_filter([BACKLOG_KINDS[$b['kind']], $b['ticket_number'] !== null ? 'from ' . $b['ticket_number'] : null, $b['sprint_name'],
                    'submitted ' . format_ts($b['submitted_at'], $tz, 'M j, g:i A') . ($b['submitted_by_name'] !== null ? ' by ' . $b['submitted_by_name'] : ''), ($b['artifact_count'] - 1) . ' other artifact' . ($b['artifact_count'] === 2 ? '' : 's')]))) ?></div>
                <div class="fs-12 text-muted">Build prompt</div>
                <pre class="mb-3 p-3 bg-light rounded" style="white-space: pre-wrap; word-break: break-word; max-height: 18rem; overflow: auto" id="project-approval-<?= $bid ?>-prompt"><?= e($b['prompt'] ?? '') ?></pre>
                <?php if ($approve): ?>
                <form method="post" action="/projects/backlog/approve.php" hx-post="/projects/backlog/approve.php" hx-target="#flash" id="project-approval-<?= $bid ?>-form"><?= csrf_field() ?><input type="hidden" name="backlog_item" value="<?= $bid ?>"><input type="hidden" name="return_to" value="/projects/approvals">
                    <textarea name="note" id="project-approval-<?= $bid ?>-note" class="form-control mb-2" rows="2" maxlength="4000" placeholder="Note (needed to send it back)" aria-label="Note"></textarea>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-success btn-touch flex-grow-1" id="project-approval-<?= $bid ?>-approve-btn"><i class="feather-check me-1"></i>Approve the build prompt</button>
                        <button type="submit" formaction="/projects/backlog/send-back.php" hx-post="/projects/backlog/send-back.php" class="btn btn-light btn-touch flex-grow-1" id="project-approval-<?= $bid ?>-send-back-btn"><i class="feather-corner-up-left me-1"></i>Send it back</button>
                    </div>
                </form>
                <?php else: ?><div class="fs-12 text-muted" id="project-approval-<?= $bid ?>-words">A lead approves it or sends it back.</div><?php endif; ?>
            </div></div>
            <?php endforeach; ?>
        </div>
        <div class="col-lg-4">
            <div class="card mb-3" id="project-approvals-recent"><div class="card-header"><h5 class="card-title mb-0">Decided lately</h5></div><div class="card-body p-0">
                <?php if ($recent === []): ?><div class="text-muted fs-12 p-3" id="project-approvals-recent-empty">No approvals or returns yet.</div><?php endif; ?>
                <?php foreach ($recent as $d): ?>
                <div class="px-3 py-2 border-bottom fs-12" id="project-approvals-decision-<?= (int) $d['decision_id'] ?>">
                    <div><span class="badge bg-soft-<?= $d['decision'] === 'approved' ? 'success text-success' : 'secondary text-secondary' ?>"><?= $d['decision'] === 'approved' ? 'Approved' : 'Sent back' ?></span> <?= hx_link(with_back('/projects/backlog/' . (int) $d['backlog_item_id'], $here), e($d['number'] . ' ' . $d['title']), 'text-dark fw-semibold') ?></div>
                    <div class="text-muted"><?= e($d['member_name'] ?? 'Someone') ?> · <?= e(format_ts($d['decided_at'], $tz, 'M j, g:i A')) ?></div>
                    <?php if ($d['note'] !== null): ?><div class="mt-1"><?= nl2br(e($d['note'])) ?></div><?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div></div>
        </div>
    </div>
</div>
