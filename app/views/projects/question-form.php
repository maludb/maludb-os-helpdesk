<?php /** Ask or change a stakeholder question (screens `stakeholder-question-add`, `stakeholder-question-edit`). Data: cur, ticket ({ticket_id, number, subject} or null), item ({backlog_item_id, number, title} or null), prefill, processes (active, tree order), people, here */
$id = $cur['question_id'] ?? null; $screen = $cur === null ? 'stakeholder-question-add' : 'stakeholder-question-edit'; $v = static fn (string $k) => $cur === null ? $prefill[$k] : $cur[$k];
$bpNow = $v('business_process_id'); $more = $cur !== null || $bpNow !== null || $ticket !== null || $item !== null; ?>
<?= view('shared/header.php', ['id' => $screen, 'title' => $cur === null ? 'Ask a stakeholder' : 'Change ' . $cur['number'], 'crumbs' => [['Home', '/'], ['Stakeholder questions', '/projects/questions/'], $cur === null ? ['Ask', null] : [$cur['number'], '/projects/questions/' . (int) $id]],
    'back' => back_link() ?? ($cur === null ? ['/projects/questions/', 'Stakeholder questions'] : ['/projects/questions/' . (int) $id, 'the question'])]) ?>
<div class="main-content" id="<?= e($screen) ?>-content">
    <form method="post" action="/projects/questions/save.php" hx-post="/projects/questions/save.php" hx-target="#flash" id="stakeholder-question-form">
        <?= csrf_field() ?><?php if ($id !== null): ?><input type="hidden" name="stakeholder_question" value="<?= (int) $id ?>"><?php endif; ?>
        <?php if ($cur === null && $ticket !== null): ?><input type="hidden" name="ticket" value="<?= (int) $ticket['ticket_id'] ?>"><?php endif; ?>
        <?php if ($cur === null && $item !== null): ?><input type="hidden" name="backlog_item" value="<?= (int) $item['backlog_item_id'] ?>"><?php endif; ?>
        <?php if ($cur === null && ($b = back_link()) !== null): ?><input type="hidden" name="return_to" value="<?= e($b[0]) ?>"><?php endif; ?>
        <div class="card mb-3" id="stakeholder-question-form-what"><div class="card-body">
            <label class="form-label fs-12 text-muted" for="stakeholder-question-form-field-question">The question — this is all that is needed</label>
            <textarea name="question" id="stakeholder-question-form-field-question" class="form-control mb-2" rows="2" maxlength="500" required autofocus placeholder="The vendor's invoice has a line for &quot;dunnage&quot;. What is it, and where does it go in the system?"><?= e($v('question')) ?></textarea>
            <?php if ($ticket !== null || $item !== null): ?><div class="fs-12 text-muted mb-2" id="stakeholder-question-form-from">Asked while working on <?= e(implode(' and ', array_filter([$item !== null ? $item['number'] . ' ' . $item['title'] : null, $ticket !== null ? $ticket['number'] . ' ' . $ticket['subject'] : null]))) ?></div><?php endif; ?>
            <button type="submit" class="btn btn-primary btn-touch w-100" id="stakeholder-question-form-save-btn"><?= $cur === null ? 'File the question and get back to work' : 'Save' ?></button>
        </div></div>
        <details class="card mb-3" id="stakeholder-question-form-more" <?= $more ? 'open' : '' ?>><summary class="card-body fw-semibold">More, if you have a moment: the detail, the business process, who should answer</summary><div class="card-body pt-0">
            <label class="form-label fs-12 text-muted" for="stakeholder-question-form-field-detail">Detail (where it came up, what you already know)</label>
            <textarea name="detail" id="stakeholder-question-form-field-detail" class="form-control mb-3" rows="4" maxlength="8000"><?= e($v('detail') ?? '') ?></textarea>
            <div class="row g-3">
                <div class="col-lg-6"><label class="form-label fs-12 text-muted" for="stakeholder-question-form-field-process">Business process</label>
                    <select name="business_process" id="stakeholder-question-form-field-process" class="form-select btn-touch"><option value="">No process</option><?php foreach ($processes as $p): ?><option value="<?= (int) $p['process_id'] ?>" <?= $bpNow === $p['process_id'] ? 'selected' : '' ?>><?= e($p['label']) ?></option><?php endforeach; ?><?php if ($cur !== null && $bpNow !== null && !in_array($bpNow, array_column($processes, 'process_id'), true)): ?><option value="<?= (int) $bpNow ?>" selected><?= e((string) $cur['business_process']) ?> (archived)</option><?php endif; ?></select></div>
                <div class="col-sm-6 col-lg-3"><label class="form-label fs-12 text-muted" for="stakeholder-question-form-field-ask-kind">Who it is for</label>
                    <select name="ask_kind" id="stakeholder-question-form-field-ask-kind" class="form-select btn-touch"><option value="">Anyone who knows</option><?php foreach (QUESTION_ASK_KINDS as $k => $label): ?><option value="<?= e($k) ?>" <?= $v('ask_kind') === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
                <div class="col-sm-6 col-lg-3"><label class="form-label fs-12 text-muted" for="stakeholder-question-form-field-ask-member">A person by name</label>
                    <select name="ask_member" id="stakeholder-question-form-field-ask-member" class="form-select btn-touch"><option value="">Nobody by name</option><?php foreach ($people as $m): ?><option value="<?= (int) $m['member_id'] ?>" <?= $v('ask_member_id') === (int) $m['member_id'] ? 'selected' : '' ?>><?= e($m['display_name']) ?></option><?php endforeach; ?></select></div>
            </div>
            <div class="fs-12 text-muted mt-2">A person named here sees the question under "Questions for me" and can answer it, even without the Projects section.</div>
        </div></details>
    </form>
</div>
