<?php /** Write or change a test case (screens `test-case-add`, `test-case-edit`). Data: cur, source (module alone or a screen, or null), modules (key => name), prefill, here */
$id = $cur['test_case_id'] ?? null; $screen = $cur === null ? 'test-case-add' : 'test-case-edit'; $hasScreen = $source !== null && ($source['path'] ?? null) !== null; ?>
<?= view('shared/header.php', ['id' => $screen, 'title' => $cur === null ? 'New test case' : 'Change ' . $cur['number'], 'crumbs' => [['Home', '/'], ['Test cases', '/tests/'], $cur === null ? ['New', null] : [$cur['number'], '/tests/' . (int) $id]],
    'back' => back_link() ?? ($cur === null ? ['/tests/', 'Test cases'] : ['/tests/' . (int) $id, 'the test case'])]) ?>
<div class="main-content" id="<?= e($screen) ?>-content">
    <form method="post" action="/tests/save.php" hx-post="/tests/save.php" hx-target="#flash" id="test-case-form">
        <?= csrf_field() ?><?php if ($id !== null): ?><input type="hidden" name="test_case" value="<?= (int) $id ?>"><?php endif; ?>
        <div class="row g-3 mb-3">
            <div class="col-lg-6"><div class="card h-100 mb-0" id="test-case-form-what"><div class="card-header"><h5 class="card-title mb-0">The test case</h5></div><div class="card-body">
                <label class="form-label fs-12 text-muted" for="test-case-form-field-title">Title (what it checks)</label>
                <input type="text" name="title" id="test-case-form-field-title" class="form-control btn-touch mb-3" maxlength="200" required value="<?= e($cur['title'] ?? $prefill['title']) ?>" placeholder="Receiving a purchase order creates a lot">
                <label class="form-label fs-12 text-muted" for="test-case-form-field-objective">Objective</label>
                <textarea name="objective" id="test-case-form-field-objective" class="form-control mb-3" rows="3" maxlength="4000"><?= e($cur['objective'] ?? '') ?></textarea>
                <label class="form-label fs-12 text-muted" for="test-case-form-field-preconditions">What must be in place first</label>
                <textarea name="preconditions" id="test-case-form-field-preconditions" class="form-control" rows="3" maxlength="4000" placeholder="An approved purchase order with one line"><?= e($cur['preconditions'] ?? '') ?></textarea>
            </div></div></div>
            <div class="col-lg-6"><div class="card h-100 mb-0" id="test-case-form-context"><div class="card-header"><h5 class="card-title mb-0">Context</h5></div><div class="card-body">
                <?php if ($hasScreen): ?>
                <input type="hidden" name="source_app" value="<?= e($source['app']) ?>"><input type="hidden" name="source_url" value="<?= e($source['url']) ?>"><input type="hidden" name="source_title" value="<?= e($source['title'] ?? '') ?>">
                <div class="row g-2 mb-3">
                    <div class="col-sm-5"><div class="fs-12 text-muted">Module</div><div class="fw-semibold" id="test-case-form-module"><?= e($source['app_name']) ?></div></div>
                    <div class="col-sm-7"><div class="fs-12 text-muted">Screen</div><div class="fw-semibold text-break" id="test-case-form-screen"><?= e($source['title'] ?? $source['path']) ?></div></div>
                </div>
                <?php else: ?>
                <label class="form-label fs-12 text-muted" for="test-case-form-field-module">Module</label>
                <?php if ($modules !== []): ?>
                <select name="module" id="test-case-form-field-module" class="form-select btn-touch mb-2"><option value="">—</option><?php foreach ($modules as $k => $name): ?><option value="<?= e($k) ?>" <?= ($source['app'] ?? '') === $k ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select>
                <?php else: ?>
                <input type="text" name="module" id="test-case-form-field-module" class="form-control btn-touch mb-2" maxlength="40" value="<?= e($source['app'] ?? '') ?>" placeholder="The application's key, for example cidery">
                <?php endif; ?>
                <div class="fs-12 text-muted mb-3" id="test-case-form-screen-none">To name a screen, open New Test Case from the Helpdesk menu on that screen.</div>
                <?php endif; ?>
                <label class="form-label fs-12 text-muted" id="test-case-form-process-label">Business process</label>
                <?= picker_field(['id' => 'test-case-form-field-process', 'name' => 'business_process', 'source' => 'business_process', 'value' => $cur['business_process_id'] ?? $prefill['business_process_id'], 'placeholder' => 'Choose a business process…', 'search' => 'Search business processes…', 'labelledby' => 'test-case-form-process-label']) ?>
            </div></div></div>
        </div>
        <button type="submit" class="btn btn-primary btn-touch w-100 mb-2" id="test-case-form-save-btn"><?= $cur === null ? 'Save the draft and add its steps' : 'Save' ?></button>
        <?php if ($cur === null): ?><div class="fs-12 text-muted text-center" id="test-case-form-words">It is saved as a draft. You add the steps next; a lead makes it ready.</div><?php endif; ?>
    </form>
</div>
