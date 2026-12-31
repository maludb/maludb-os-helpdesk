<?php /** One question of the board (screen `stakeholder-question-view`). Data: q, entries (the thread, oldest first), may, canList (sees Projects: the process and the backlog item are links), board, tz, here, notice */
$id = (int) $q['question_id']; [$stateLabel, $stateColor] = QUESTION_STATES[$q['state']]; $self = '/projects/questions/' . $id;
$post = static fn (string $file, string $inner, string $extra = ''): string => '<form method="post" action="/projects/questions/' . $file . '" hx-post="/projects/questions/' . $file . '" hx-target="#flash" ' . $extra . '>' . csrf_field() . '<input type="hidden" name="stakeholder_question" value="' . $id . '">' . $inner . '</form>'; ?>
<?= view('shared/header.php', ['id' => 'stakeholder-question-view', 'title' => $q['number'], 'crumbs' => [['Home', '/'], ['Open questions', '/projects/questions/'], [$q['number'], null]],
    'back' => back_link() ?? ['/projects/questions/', 'Open questions'],
    'action' => $may['edit'] ? hx_link(with_back($self . '/edit', $here), '<i class="feather-edit-2 me-1"></i>Edit', 'btn btn-light btn-touch', 'id="stakeholder-question-edit-btn"') : '']) ?>
<div class="main-content" id="stakeholder-question-view-content">
    <?= view('shared/notice.php', ['notice' => $notice]) ?>
    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card mb-3" id="stakeholder-question-what"><div class="card-body">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2"><span class="badge bg-soft-<?= e($stateColor) ?> text-<?= e($stateColor) ?>" id="stakeholder-question-state"><?= e($stateLabel) ?></span><span class="fs-12 text-muted"><?= e($q['number']) ?></span></div>
                <div class="fs-5 fw-semibold text-break" id="stakeholder-question-words"><?= e($q['question']) ?></div>
                <?php if ($q['detail'] !== null): ?><div class="text-break mt-2" id="stakeholder-question-detail"><?= nl2br(e($q['detail'])) ?></div><?php endif; ?>
            </div></div>

            <?php if ($q['state'] === 'answered'): ?>
            <div class="card mb-3 border-success" id="stakeholder-question-answer"><div class="card-header"><h5 class="card-title mb-0"><i class="feather-check-circle text-success me-1"></i>The answer</h5></div><div class="card-body">
                <div class="text-break" id="stakeholder-question-answer-words"><?= nl2br(e((string) $q['answer'])) ?></div>
                <div class="fs-12 text-muted mt-2" id="stakeholder-question-answer-by"><?= e($q['answer_agent_name'] !== null || $q['answered_by_kind'] === 'agent' ? question_author_words($q['answered_by_name'], $q['answered_by_kind'], $q['answer_agent_name']) : ($q['answered_by_name'] ?? 'Someone')) ?> · <?= e(format_ts($q['answered_at'], $tz, 'M j, Y g:i A')) ?><?php if ($q['resolved_by_name'] !== null): ?> · marked as the answer by <?= e($q['resolved_by_name']) ?><?php endif; ?></div>
            </div></div>
            <?php endif; ?>

            <div class="card mb-3" id="stakeholder-question-thread"><div class="card-header"><h5 class="card-title mb-0">Responses (<?= (int) $q['responses'] ?>)</h5></div><div class="card-body p-0">
                <?php if ($entries === []): ?><div class="text-muted fs-12 p-3" id="stakeholder-question-thread-empty">Nobody has responded yet. Anyone who knows may.</div><?php endif; ?>
                <?php foreach ($entries as $e): $eid = (int) $e['entry_id']; $chosen = $q['answer_entry_id'] === $eid; $isAgent = $e['agent_name'] !== null || $e['created_by_kind'] === 'agent'; ?>
                <div class="px-3 py-2 border-bottom<?= $chosen ? ' bg-soft-success' : '' ?>" id="stakeholder-question-entry-<?= $eid ?>">
                    <div class="fs-12 d-flex flex-wrap align-items-center gap-1"><span class="fw-semibold"><?= e($e['given_by_name'] ?? question_author_words($e['created_by_name'], $e['created_by_kind'], $e['agent_name'])) ?></span> <?= e(QUESTION_ENTRY_WORDS[$e['kind']]) ?>
                        <?php if ($e['given_by_name'] !== null): ?><span class="text-muted">(recorded by <?= e($e['created_by_name'] ?? 'someone') ?>)</span><?php endif; ?>
                        <?php if ($isAgent): ?><span class="badge bg-soft-info text-info" id="stakeholder-question-entry-<?= $eid ?>-agent">agent</span><?php endif; ?>
                        <span class="text-muted">· <?= e(format_ts($e['created_at'], $tz, 'M j, Y g:i A')) ?></span>
                        <?php if ($chosen): ?><span class="badge bg-soft-success text-success" id="stakeholder-question-entry-<?= $eid ?>-chosen"><i class="feather-check me-1"></i>the answer</span><?php endif; ?></div>
                    <?php if ($e['body'] !== null): ?><div class="text-break mt-1"><?= nl2br(e($e['body'])) ?></div><?php endif; ?>
                    <?php if ($may['resolve'] && $e['kind'] === 'answer' && !$chosen): ?><?= $post('resolve.php', '<input type="hidden" name="entry" value="' . $eid . '"><button type="submit" class="btn btn-light btn-sm mt-2" id="stakeholder-question-resolve-btn-' . $eid . '"><i class="feather-check me-1"></i>' . ($q['state'] === 'open' ? 'This answers it' : 'Make this the answer') . '</button>') ?><?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div></div>

            <?php if ($may['answer']): ?>
            <div class="card mb-3<?= $q['state'] === 'open' ? ' border-primary' : '' ?>" id="stakeholder-question-answer-card"><div class="card-header"><h5 class="card-title mb-0"><?= $q['state'] === 'open' ? 'Respond' : 'Add a response' ?></h5></div><div class="card-body">
                <?= $post('answer.php', '<textarea name="answer" id="stakeholder-question-field-answer" class="form-control mb-2" rows="4" required maxlength="20000" aria-label="Your response" placeholder="What you know about it."></textarea>'
                    . '<details class="mb-2" id="stakeholder-question-given"><summary class="fs-12 fw-semibold">I am recording what someone else said</summary><input type="text" name="given_by" id="stakeholder-question-field-given-by" class="form-control btn-touch mt-2" maxlength="120" aria-label="Who said it" placeholder="Their name"></details>'
                    . ($may['resolve'] ? '<div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="settles" value="yes" id="stakeholder-question-field-settles"><label class="form-check-label fs-12" for="stakeholder-question-field-settles">This settles it — mark the question answered</label></div>' : '')
                    . '<button type="submit" class="btn btn-primary btn-touch" id="stakeholder-question-answer-btn"><i class="feather-message-circle me-1"></i>Respond</button>', 'id="stakeholder-question-answer-form"') ?>
                <?php if ($q['state'] === 'open' && !$may['resolve']): ?><div class="fs-12 text-muted mt-2">The question stays open until whoever asked it says which response settled it.</div><?php endif; ?>
            </div></div>
            <?php endif; ?>
        </div>

        <div class="col-lg-4">
            <div class="card mb-3" id="stakeholder-question-facts"><div class="card-body">
                <dl class="row mb-0 fs-12">
                    <dt class="col-5 text-muted">For</dt><dd class="col-7 text-break" id="stakeholder-question-for"><?= e(question_for_words($q)) ?></dd>
                    <dt class="col-5 text-muted">Business process</dt><dd class="col-7 text-break" id="stakeholder-question-process"><?= $q['business_process_id'] === null ? 'No process' : ($canList ? hx_link(with_back('/projects/processes/' . (int) $q['business_process_id'], $here), e($q['business_process'])) : e($q['business_process'])) ?></dd>
                    <dt class="col-5 text-muted">Asked by</dt><dd class="col-7" id="stakeholder-question-asked"><?= e($q['asked_by_name'] === null && $q['asked_agent_name'] === null ? '—' : question_author_words($q['asked_by_name'], $q['asked_by_kind'], $q['asked_agent_name'])) ?> · <?= e(format_ts($q['created_at'], $tz, 'M j, Y g:i A')) ?></dd>
                    <?php if ($q['backlog_item_id'] !== null): ?><dt class="col-5 text-muted">While working on</dt><dd class="col-7 text-break" id="stakeholder-question-item"><?= $canList ? hx_link(with_back('/projects/backlog/' . (int) $q['backlog_item_id'], $here), e($q['backlog_item_number'] . ' ' . $q['backlog_item_title'])) : e($q['backlog_item_number'] . ' ' . $q['backlog_item_title']) ?></dd><?php endif; ?>
                    <?php if ($q['ticket_visible']): ?><dt class="col-5 text-muted">Ticket</dt><dd class="col-7 text-break" id="stakeholder-question-ticket"><?= hx_link(with_back('/tickets/' . (int) $q['ticket_id'], $here), e($q['ticket_number'] . ' ' . $q['ticket_subject'])) ?></dd>
                    <?php elseif ($q['ticket_id'] !== null): ?><dt class="col-5 text-muted">Ticket</dt><dd class="col-7 text-muted" id="stakeholder-question-ticket">A ticket in a queue you do not see</dd><?php endif; ?>
                    <dt class="col-5 text-muted">Changed</dt><dd class="col-7"><?= e(format_ts($q['updated_at'], $tz, 'M j, Y g:i A')) ?></dd>
                </dl>
            </div></div>

            <?php if ($may['reopen']): ?>
            <div class="card mb-3" id="stakeholder-question-reopen"><div class="card-header"><h5 class="card-title mb-0">Not settled?</h5></div><div class="card-body">
                <?= $post('reopen.php', '<label class="form-label fs-12 text-muted" for="stakeholder-question-field-reopen">What the answer left open</label><textarea name="follow_up" id="stakeholder-question-field-reopen" class="form-control mb-2" rows="3" required maxlength="20000"></textarea>'
                    . '<button type="submit" class="btn btn-light btn-touch w-100" id="stakeholder-question-reopen-btn"><i class="feather-rotate-ccw me-1"></i>Ask again</button>') ?>
                <div class="fs-12 text-muted mt-2">It is open again; every response stays in the thread.</div>
            </div></div>
            <?php endif; ?>

            <?php if ($may['withdraw']): ?>
            <details class="card mb-3" id="stakeholder-question-withdraw"><summary class="card-body fs-12 fw-semibold">Withdraw this question</summary><div class="card-body pt-0">
                <?= $post('withdraw.php', '<label class="form-label fs-12 text-muted" for="stakeholder-question-field-withdraw">Why (optional)</label><textarea name="note" id="stakeholder-question-field-withdraw" class="form-control mb-2" rows="2" maxlength="4000"></textarea>'
                    . '<button type="submit" class="btn btn-light btn-touch w-100" id="stakeholder-question-withdraw-btn">Withdraw</button>', 'hx-confirm="Withdraw ' . e($q['number']) . '? It keeps its thread and leaves the lists."') ?>
            </div></details>
            <?php endif; ?>
        </div>
    </div>
</div>
