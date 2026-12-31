<?php /** Upload a document, or change what is said about one (screens `project-document-add`, `project-document-edit`). Data: cur, prefill, processes (active, tree order), maxBytes, here */
$id = $cur['document_id'] ?? null; $screen = $cur === null ? 'project-document-add' : 'project-document-edit'; $v = static fn (string $k) => $cur === null ? $prefill[$k] : $cur[$k];
$bpNow = $v('business_process_id'); ?>
<?= view('shared/header.php', ['id' => $screen, 'title' => $cur === null ? 'Upload a document' : 'Change ' . $cur['number'], 'crumbs' => [['Home', '/'], ['Documents', '/projects/documents/'], $cur === null ? ['Upload', null] : [$cur['number'], '/projects/documents/' . (int) $id]],
    'back' => back_link() ?? ($cur === null ? ['/projects/documents/', 'Documents'] : ['/projects/documents/' . (int) $id, 'the document'])]) ?>
<div class="main-content" id="<?= e($screen) ?>-content">
    <form method="post" action="/projects/documents/save.php" hx-post="/projects/documents/save.php" hx-target="#flash" hx-encoding="multipart/form-data" enctype="multipart/form-data" hx-indicator="#project-document-form-busy" id="project-document-form">
        <?= csrf_field() ?><?php if ($id !== null): ?><input type="hidden" name="project_document" value="<?= (int) $id ?>"><?php endif; ?>
        <?php if ($cur === null && ($b = back_link()) !== null): ?><input type="hidden" name="return_to" value="<?= e($b[0]) ?>"><?php endif; ?>
        <div class="card mb-3" id="project-document-form-card"><div class="card-body">
            <?php if ($cur === null): ?>
            <label class="form-label fs-12 text-muted" for="project-document-form-field-file">The file — one document at a time, up to <?= e(document_size_words($maxBytes)) ?></label>
            <input type="file" name="file" id="project-document-form-field-file" class="form-control btn-touch mb-1" required data-max-bytes="<?= (int) $maxBytes ?>"
                   onchange="var f=this.files[0],m=+this.dataset.maxBytes,w=document.getElementById('project-document-form-too-large');w.classList.toggle('d-none',!f||f.size<=m);document.getElementById('project-document-form-save-btn').disabled=!!f&&f.size>m;">
            <div class="fs-12 text-danger d-none" id="project-document-form-too-large">That file is larger than <?= e(document_size_words($maxBytes)) ?>.</div>
            <div class="fs-12 text-muted mb-3">PDFs, office documents, text, images and zip.</div>
            <?php else: ?>
            <div class="fs-12 text-muted">The file</div>
            <div class="mb-3 text-break" id="project-document-form-file"><i class="feather-<?= e(document_icon($cur['mime_type'])) ?> me-1"></i><?= e($cur['filename']) ?> · <?= e(document_size_words($cur['byte_size'])) ?><div class="fs-12 text-muted">The file itself does not change. For a newer one, upload it as a new document and remove this one.</div></div>
            <?php endif; ?>
            <label class="form-label fs-12 text-muted" for="project-document-form-field-title">Title<?= $cur === null ? ' (left empty, the file\'s name is used)' : '' ?></label>
            <input type="text" name="title" id="project-document-form-field-title" class="form-control btn-touch mb-3" maxlength="200" value="<?= e($v('title')) ?>" <?= $cur === null ? 'placeholder="Acme invoice with a dunnage line"' : 'required' ?>>
            <label class="form-label fs-12 text-muted" for="project-document-form-field-process">Business process it is about</label>
            <select name="business_process" id="project-document-form-field-process" class="form-select btn-touch mb-3"><option value="">No process</option><?php foreach ($processes as $p): ?><option value="<?= (int) $p['process_id'] ?>" <?= $bpNow === $p['process_id'] ? 'selected' : '' ?>><?= e($p['label']) ?></option><?php endforeach; ?><?php if ($cur !== null && $bpNow !== null && !in_array($bpNow, array_column($processes, 'process_id'), true)): ?><option value="<?= (int) $bpNow ?>" selected><?= e((string) $cur['business_process']) ?> (archived)</option><?php endif; ?></select>
            <label class="form-label fs-12 text-muted" for="project-document-form-field-description">What it is and why it helps</label>
            <textarea name="description" id="project-document-form-field-description" class="form-control mb-3" rows="4" maxlength="4000"><?= e($v('description') ?? '') ?></textarea>
            <button type="submit" class="btn btn-primary btn-touch w-100" id="project-document-form-save-btn"><?= $cur === null ? '<i class="feather-upload me-1"></i>Upload' : 'Save' ?></button>
            <div class="fs-12 text-muted mt-2 htmx-indicator" id="project-document-form-busy">Uploading…</div>
            <div class="fs-12 text-muted mt-2">Everyone on the project can open the documents uploaded here.</div>
        </div></div>
    </form>
</div>
