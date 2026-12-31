<?php /** One document (screen `project-document-view`). Data: d, may {see, edit, delete}, seesProjects (the process is a link to its dashboard), tz, here, notice */
$id = (int) $d['document_id']; $self = '/projects/documents/' . $id; $file = '/projects/documents/get.php?id=' . $id; $inline = in_array($d['mime_type'], DOCUMENT_INLINE, true); ?>
<?= view('shared/header.php', ['id' => 'project-document-view', 'title' => $d['number'], 'crumbs' => [['Home', '/'], ['Documents', '/projects/documents/'], [$d['number'], null]],
    'back' => back_link() ?? ['/projects/documents/', 'Documents'],
    'action' => $may['edit'] ? hx_link(with_back($self . '/edit', $here), '<i class="feather-edit-2 me-1"></i>Edit', 'btn btn-light btn-touch', 'id="project-document-edit-btn"') : '']) ?>
<div class="main-content" id="project-document-view-content">
    <?= view('shared/notice.php', ['notice' => $notice]) ?>
    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card mb-3" id="project-document-what"><div class="card-body">
                <div class="fs-12 text-muted mb-1"><?= e($d['number']) ?></div>
                <div class="fs-5 fw-semibold text-break" id="project-document-title"><?= e($d['title']) ?></div>
                <?php if ($d['description'] !== null): ?><div class="text-break mt-2" id="project-document-description"><?= nl2br(e($d['description'])) ?></div>
                <?php else: ?><div class="fs-12 text-muted mt-2" id="project-document-description-empty">Nothing is written about this document yet.<?= $may['edit'] ? ' Press Edit to say what it is and why it helps.' : '' ?></div><?php endif; ?>
            </div></div>
            <div class="card mb-3" id="project-document-file"><div class="card-body d-flex flex-wrap align-items-center gap-3">
                <span class="avatar-text avatar-lg rounded"><i class="feather-<?= e(document_icon($d['mime_type'])) ?>"></i></span>
                <div class="flex-grow-1 min-w-0"><div class="fw-semibold text-break" id="project-document-filename"><?= e($d['filename']) ?></div>
                    <div class="fs-12 text-muted" id="project-document-size"><?= e(document_size_words($d['byte_size'])) ?></div></div>
                <?php if ($inline): ?><a href="<?= e($file) ?>" target="_blank" rel="noopener" class="btn btn-primary btn-touch" id="project-document-open-btn"><i class="feather-external-link me-1"></i>Open</a><?php endif; ?>
                <a href="<?= e($file) ?>&amp;download=1" class="btn btn-<?= $inline ? 'light' : 'primary' ?> btn-touch" id="project-document-download-btn"><i class="feather-download me-1"></i>Download</a>
            </div>
            <?php if (str_starts_with($d['mime_type'], 'image/') && $inline): ?><div class="card-body pt-0"><a href="<?= e($file) ?>" target="_blank" rel="noopener"><img src="<?= e($file) ?>" alt="<?= e($d['title']) ?>" class="img-fluid rounded border" id="project-document-preview" loading="lazy"></a></div><?php endif; ?>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card mb-3" id="project-document-facts"><div class="card-body">
                <div class="fs-12 text-muted">Business process</div>
                <div class="mb-3 text-break" id="project-document-process"><?php if ($d['business_process_id'] === null): ?>No process<?php elseif ($seesProjects): ?><?= hx_link(with_back('/projects/processes/' . (int) $d['business_process_id'], $here), e((string) $d['business_process']), 'fw-semibold') ?><?php else: ?><?= e((string) $d['business_process']) ?><?php endif; ?></div>
                <div class="fs-12 text-muted">Uploaded</div>
                <div class="mb-3" id="project-document-uploaded"><?= e(($d['uploaded_by_name'] ?? 'Someone') . ($d['uploaded_by_kind'] === 'agent' ? ' (an agent)' : '')) ?> · <?= e(format_ts($d['created_at'], $tz, 'M j, Y g:i A')) ?></div>
                <?php if ($d['updated_at'] !== $d['created_at']): ?><div class="fs-12 text-muted">Changed</div><div class="mb-3" id="project-document-updated"><?= e(format_ts($d['updated_at'], $tz, 'M j, Y g:i A')) ?></div><?php endif; ?>
                <div class="fs-12 text-muted" id="project-document-who-sees">Everyone on the project can open this document.</div>
            </div></div>
            <?php if ($may['delete']): ?>
            <form method="post" action="/projects/documents/delete.php" hx-post="/projects/documents/delete.php" hx-target="#flash" hx-confirm="Remove <?= e($d['number']) ?>? The file is deleted and cannot be brought back." id="project-document-delete-form">
                <?= csrf_field() ?><input type="hidden" name="project_document" value="<?= $id ?>">
                <?php if (($b = back_link()) !== null): ?><input type="hidden" name="return_to" value="<?= e($b[0]) ?>"><?php endif; ?>
                <button type="submit" class="btn btn-light btn-touch w-100 text-danger" id="project-document-delete-btn"><i class="feather-trash-2 me-1"></i>Remove this document</button>
            </form>
            <?php endif; ?>
        </div>
    </div>
</div>
