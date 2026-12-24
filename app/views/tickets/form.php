<?php /** File or change a ticket (screens `ticket-add`, `ticket-edit`). Data: cur (facts or null), source, context (test_case_id, business_process_id), queues, categories, types, fieldDefs, onBehalfOf, forCustomer, forBacklog, canOnBehalf, here, prefill */
$id = $cur['ticket_id'] ?? null; $screen = $cur === null ? 'ticket-add' : 'ticket-edit'; $cv = $cur['custom_values'] ?? []; ?>
<?= view('shared/header.php', ['id' => $screen, 'title' => $cur === null ? 'New request' : 'Change ' . $cur['number'], 'crumbs' => [['Home', '/'], $cur === null ? ['New request', null] : [$cur['number'], '/tickets/' . (int) $id]], 'back' => back_link() ?? ($cur === null ? ['/', 'Home'] : ['/tickets/' . (int) $id, 'the ticket'])]) ?>
<div class="main-content" id="<?= e($screen) ?>-content">
    <form method="post" action="/tickets/save.php" hx-post="/tickets/save.php" hx-target="#flash" id="ticket-form">
        <?= csrf_field() ?><?php if ($id !== null): ?><input type="hidden" name="ticket" value="<?= (int) $id ?>"><?php endif; ?>
        <?php if (!empty($source) && $cur === null): ?>
        <input type="hidden" name="source_app" value="<?= e($source['app']) ?>"><input type="hidden" name="source_url" value="<?= e($source['url']) ?>"><input type="hidden" name="source_title" value="<?= e($source['title'] ?? '') ?>">
        <?php endif; ?>
        <div class="row g-3 mb-3" id="ticket-form-top">
        <?php if ($cur === null): ?>
        <div class="col-lg-6"><div class="card h-100 mb-0" id="ticket-form-who"><div class="card-header"><h5 class="card-title mb-0">Who is it for</h5></div><div class="card-body">
            <label class="d-flex align-items-center gap-2 border rounded px-3 mb-2 btn-touch" for="ticket-form-for-me"><input type="radio" class="form-check-input mt-0" name="for" value="me" id="ticket-form-for-me" <?= !$onBehalfOf && !$forCustomer && !$forBacklog ? 'checked' : '' ?>>Me</label>
            <label class="d-flex align-items-center gap-2 border rounded px-3 mb-2 btn-touch" for="ticket-form-for-backlog"><input type="radio" class="form-check-input mt-0" name="for" value="backlog" id="ticket-form-for-backlog" <?= $forBacklog ? 'checked' : '' ?>><span>Backlog <span class="fs-12 text-muted" id="ticket-form-for-backlog-hint">— for the project team's sprint or test</span></span></label>
            <?php if ($canOnBehalf): ?>
            <label class="d-flex align-items-center gap-2 border rounded px-3 mb-2 btn-touch" for="ticket-form-for-member" id="ticket-form-for-member-label"><input type="radio" class="form-check-input mt-0" name="for" value="member" id="ticket-form-for-member" <?= $onBehalfOf && !$forBacklog ? 'checked' : '' ?>>Someone else here</label>
            <div class="mb-2<?= $onBehalfOf ? '' : ' d-none' ?>" id="ticket-form-for-member-fields" data-for="member"><?= picker_field(['id' => 'ticket-form-field-on-behalf-of', 'name' => 'on_behalf_of', 'source' => 'person', 'value' => $onBehalfOf, 'placeholder' => 'Choose a person…', 'search' => 'Search people…', 'labelledby' => 'ticket-form-for-member-label']) ?></div>
            <label class="d-flex align-items-center gap-2 border rounded px-3 mb-2 btn-touch" for="ticket-form-for-customer"><input type="radio" class="form-check-input mt-0" name="for" value="customer" id="ticket-form-for-customer" <?= $forCustomer ? 'checked' : '' ?>>A customer or outside person</label>
            <div class="row g-2<?= $forCustomer ? '' : ' d-none' ?>" id="ticket-form-for-customer-fields" data-for="customer"><div class="col-6"><input type="text" name="requester_name" id="ticket-form-field-requester-name" class="form-control btn-touch" placeholder="Their name" maxlength="120"></div><div class="col-6"><input type="email" name="requester_email" id="ticket-form-field-requester-email" class="form-control btn-touch" placeholder="their@email" maxlength="200"></div></div>
            <noscript><style>#ticket-form-for-member-fields { display: block !important; } #ticket-form-for-customer-fields { display: flex !important; }</style></noscript>
            <script>
            /* The person picker shows only for "Someone else here", the name and email only for "A customer or outside person". What is hidden is
               disabled too, so a value left in it is not sent with the form. */
            (function () {
                var card = document.getElementById('ticket-form-who');
                if (!card) { return; }
                function show() {
                    var chosen = (card.querySelector('input[name="for"]:checked') || {}).value;
                    card.querySelectorAll('[data-for]').forEach(function (box) {
                        var on = box.getAttribute('data-for') === chosen;
                        box.classList.toggle('d-none', !on);
                        box.querySelectorAll('input, button, select, textarea').forEach(function (el) { el.disabled = !on; });
                    });
                }
                card.addEventListener('change', function (e) { if (e.target.name === 'for') { show(); } });
                show();
            })();
            </script>
            <?php endif; ?>
        </div></div></div>
        <?php endif; ?>
        <div class="<?= $cur === null ? 'col-lg-6' : 'col-12' ?>"><div class="card h-100 mb-0" id="ticket-form-context"><div class="card-header"><h5 class="card-title mb-0">Context</h5></div><div class="card-body">
            <div class="row g-2 mb-3">
                <div class="col-sm-5"><div class="fs-12 text-muted">Module</div><div class="fw-semibold" id="ticket-form-context-module"><?= ($moduleName ?? null) !== null ? e($moduleName) : '<span class="text-muted fw-normal">—</span>' ?></div></div>
                <div class="col-sm-7"><div class="fs-12 text-muted">Screen</div><div class="fw-semibold text-break" id="ticket-form-context-screen"><?= !empty($source) ? e($source['title'] ?? $source['path']) : '<span class="text-muted fw-normal">—</span>' ?></div></div>
            </div>
            <?php if (!empty($source)): ?>
            <div class="d-flex flex-wrap gap-1 mb-3" id="ticket-form-source">
                <a href="<?= e($source['url']) ?>" class="btn btn-light btn-touch" id="ticket-form-source-back"><i class="feather-corner-up-left me-1"></i>Back to the screen</a>
                <?= hx_link('/tickets/page?' . source_query($source), 'Tickets for this screen', 'btn btn-light btn-touch', 'id="ticket-form-source-list"') ?>
            </div>
            <?php else: ?>
            <div class="fs-12 text-muted mb-3" id="ticket-form-context-none">The module and the screen are filled in when the ticket is opened from the Helpdesk menu of an application's screen.</div>
            <?php endif; ?>
            <label class="form-label fs-12 text-muted" id="ticket-form-test-case-label">Test case (only if this is about an existing test case)</label>
            <div class="mb-3"><?= picker_field(['id' => 'ticket-form-field-test-case', 'name' => 'test_case', 'source' => 'test_case', 'value' => $context['test_case_id'], 'placeholder' => 'Choose a test case…', 'search' => 'Number or title…', 'labelledby' => 'ticket-form-test-case-label']) ?></div>
            <label class="form-label fs-12 text-muted" id="ticket-form-process-label">Business process</label>
            <?= picker_field(['id' => 'ticket-form-field-business-process', 'name' => 'business_process', 'source' => 'business_process', 'value' => $context['business_process_id'], 'placeholder' => 'Choose a business process…', 'search' => 'Search business processes…', 'labelledby' => 'ticket-form-process-label']) ?>
        </div></div></div>
        </div>
        <div class="card mb-3"><div class="card-header"><h5 class="card-title mb-0">The request</h5></div><div class="card-body">
            <label class="form-label fs-12 text-muted" for="ticket-form-field-subject">Subject</label>
            <input type="text" name="subject" id="ticket-form-field-subject" class="form-control btn-touch mb-3" maxlength="300" required value="<?= e($cur['subject'] ?? ($prefill['subject'] ?? '')) ?>">
            <?php if ($cur === null): ?>
            <label class="form-label fs-12 text-muted" for="ticket-form-field-body">What is going on</label>
            <textarea name="body" id="ticket-form-field-body" class="form-control mb-2" rows="5" required maxlength="20000"><?= e($prefill['body'] ?? '') ?></textarea>
            <?php if ($canOnBehalf): ?><input type="hidden" name="as_note" value="no"><label class="d-flex align-items-center gap-2 border rounded px-3 mb-3 btn-touch" for="ticket-form-field-as-note"><input type="checkbox" class="form-check-input mt-0" name="as_note" value="yes" id="ticket-form-field-as-note">File the text as an internal note (not shown to the requester)</label><?php endif; ?>
            <?php endif; ?>
            <label class="form-label fs-12 text-muted" for="ticket-form-field-category">Category</label>
            <select name="category" id="ticket-form-field-category" class="form-select btn-touch mb-3"><option value="">—</option><?php foreach ($categories as $c): ?><option value="<?= (int) $c['category_id'] ?>" <?= ($cur['category_id'] ?? $prefill['category'] ?? null) === (int) $c['category_id'] ? 'selected' : '' ?>><?= e(str_repeat('· ', (int) $c['depth']) . $c['name']) ?></option><?php endforeach; ?></select>
            <div class="row g-2 mb-3">
                <div class="col-6"><label class="form-label fs-12 text-muted" for="ticket-form-field-priority">Priority</label><select name="priority" id="ticket-form-field-priority" class="form-select btn-touch"><?php foreach (PRIORITY_COLORS as $k => $c): ?><option value="<?= e($k) ?>" <?= ($cur['priority'] ?? 'normal') === $k ? 'selected' : '' ?>><?= e(ucfirst($k)) ?></option><?php endforeach; ?></select></div>
                <?php if ($canOnBehalf || $cur !== null): ?><div class="col-6"><label class="form-label fs-12 text-muted" for="ticket-form-field-type">Type</label><select name="type" id="ticket-form-field-type" class="form-select btn-touch" hx-get="/tickets/fields.php<?= $id !== null ? '?ticket=' . (int) $id : '' ?>" hx-trigger="change" hx-target="#custom-fields" hx-swap="outerHTML"><option value="">—</option><?php foreach ($types as $y): ?><option value="<?= (int) $y['type_id'] ?>" <?= ($cur['type_id'] ?? null) === (int) $y['type_id'] ? 'selected' : '' ?>><?= e($y['label']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
            </div>
            <?php if ($canOnBehalf && $cur === null): ?>
            <label class="form-label fs-12 text-muted" for="ticket-form-field-queue">Queue (empty: routed by the category, then the default)</label>
            <select name="queue" id="ticket-form-field-queue" class="form-select btn-touch mb-3"><option value="">Route it</option><?php foreach ($queues as $q): ?><option value="<?= (int) $q['queue_id'] ?>" <?= ($prefill['queue'] ?? null) === (int) $q['queue_id'] ? 'selected' : '' ?>><?= e($q['name']) ?></option><?php endforeach; ?></select>
            <label class="form-label fs-12 text-muted" for="ticket-form-field-tags">Tags (comma-separated)</label>
            <input type="text" name="tags" id="ticket-form-field-tags" class="form-control btn-touch mb-3" maxlength="200">
            <label class="form-label fs-12 text-muted" for="ticket-form-field-cc">CC (emails, comma-separated)</label>
            <input type="text" name="cc" id="ticket-form-field-cc" class="form-control btn-touch mb-3" maxlength="400">
            <?php endif; ?>
            <?php if ($canOnBehalf || $cur !== null): ?><label class="form-label fs-12 text-muted" for="ticket-form-field-due">Due</label><input type="datetime-local" name="due_at" id="ticket-form-field-due" class="form-control btn-touch mb-3" value="<?= !empty($cur['due_at']) ? e(format_ts($cur['due_at'], member_timezone(), 'Y-m-d\TH:i')) : '' ?>"><?php endif; ?>
            <?php if ($cur !== null): ?><input type="hidden" name="backlog" value="no"><label class="d-flex align-items-center gap-2 border rounded px-3 mb-3 btn-touch" for="ticket-form-field-backlog"><input type="checkbox" class="form-check-input mt-0" name="backlog" value="yes" id="ticket-form-field-backlog" <?= !empty($cur['backlog']) ? 'checked' : '' ?>>Backlog — for the project team's sprint or test</label><?php endif; ?>
            <?= view('tickets/partials/custom-fields.php', ['defs' => $fieldDefs, 'values' => $cv]) ?>
        </div></div>
        <button type="submit" class="btn btn-primary btn-touch w-100 mb-2" id="ticket-form-save-btn"><?= $cur === null ? 'File it' : 'Save' ?></button>
        <?= hx_link($cur === null ? '/' : '/tickets/' . (int) $id, 'Cancel', 'btn btn-light btn-touch w-100', 'id="ticket-form-cancel-link"') ?>
    </form>
</div>
