<?php /** The project's documents (screen `project-documents`). Data: rows, filters, total, page, more, query, processes, seesProjects (the process is a link), tz, here, notice */
$base = '/projects/documents/';
$pageUrl = static fn (int $p): string => $base . '?' . http_build_query($query + ['page' => $p]);
$filtered = $query !== []; ?>
<?= view('shared/header.php', ['id' => 'project-documents', 'title' => 'Documents', 'crumbs' => [['Home', '/'], ['Documents', null]],
    'action' => hx_link(with_back('/projects/documents/new' . (is_int($filters['process']) ? '?process=' . $filters['process'] : ''), $here), '<i class="feather-upload me-1"></i>Upload a document', 'btn btn-primary btn-touch', 'id="project-documents-upload-btn"')]) ?>
<div class="main-content" id="project-documents-content">
    <?= view('shared/notice.php', ['notice' => $notice]) ?>
    <form method="get" action="<?= $base ?>" hx-get="<?= $base ?>" hx-target="#page-content" hx-push-url="true" hx-trigger="submit, change from:.document-filter" class="card mb-3" id="project-documents-filters"><div class="card-body d-flex flex-wrap gap-2">
        <input type="search" name="q" id="project-documents-filter-q" class="form-control btn-touch flex-grow-1 w-auto" placeholder="Words of the title, the file's name, or its number…" value="<?= e($filters['q']) ?>" maxlength="80" aria-label="Search">
        <select name="process" id="project-documents-filter-process" class="form-select btn-touch w-auto document-filter" style="max-width: 22rem" aria-label="Business process"><option value="">Any business process</option><option value="none" <?= $filters['process'] === 'none' ? 'selected' : '' ?>>No process</option>
            <?php foreach ($processes as $p): ?><option value="<?= (int) $p['process_id'] ?>" <?= $filters['process'] === $p['process_id'] ? 'selected' : '' ?>><?= e($p['label']) ?></option><?php endforeach; ?></select>
        <select name="mine" id="project-documents-filter-mine" class="form-select btn-touch w-auto document-filter" aria-label="Uploaded by"><option value="">Uploaded by anyone</option><option value="yes" <?= $filters['mine'] ? 'selected' : '' ?>>Uploaded by me</option></select>
        <button type="submit" class="btn btn-light btn-touch" id="project-documents-filter-btn" aria-label="Search"><i class="feather-search"></i></button>
    </div></form>
    <?php if ($rows === []): ?>
    <div class="card" id="project-documents-card"><div class="card-body">
        <div class="empty-state" id="project-documents-empty">
            <span class="avatar-text avatar-lg rounded"><i class="feather-file-text"></i></span>
            <div><div class="fw-semibold"><?= $filtered ? 'No documents here' : 'No documents yet' ?></div>
                <div class="fs-12 text-muted"><?= $filtered ? 'Nothing matches. Clear the search, or choose another business process.'
                    : 'Anything that may help the project goes here: a vendor\'s invoice, a procedure, a spreadsheet, a screenshot. Say which business process it is about, and everyone on the project finds it there. Press Upload a document.' ?></div></div>
        </div>
    </div></div>
    <?php else: ?>
    <div class="fs-12 text-muted mb-2" id="project-documents-total"><?= (int) $total ?> document<?= $total === 1 ? '' : 's' ?></div>
    <div class="card" id="project-documents-list"><div class="card-body p-0">
        <?php foreach ($rows as $r): $did = (int) $r['document_id']; ?>
        <div class="d-flex flex-wrap align-items-center gap-3 px-3 py-2 border-bottom" id="project-document-row-<?= $did ?>">
            <span class="avatar-text avatar-md rounded"><i class="feather-<?= e(document_icon($r['mime_type'])) ?>"></i></span>
            <div class="flex-grow-1 min-w-0">
                <div class="text-break"><span class="fs-12 text-muted me-1"><?= e($r['number']) ?></span><?= hx_link(with_back($base . $did, $here), e($r['title']), 'text-dark fw-semibold', 'id="project-document-row-link-' . $did . '"') ?></div>
                <div class="fs-12 text-muted text-break"><?= e(implode(' · ', array_filter([$r['business_process'] ?? 'No process', $r['filename'], document_size_words($r['byte_size']),
                    $r['uploaded_by_name'] !== null ? 'uploaded by ' . $r['uploaded_by_name'] . ($r['uploaded_by_kind'] === 'agent' ? ' (an agent)' : '') : null, format_ts($r['created_at'], $tz, 'M j, Y')]))) ?></div>
            </div>
            <a href="/projects/documents/get.php?id=<?= $did ?>&amp;download=1" class="btn btn-light btn-touch" id="project-document-row-<?= $did ?>-download" aria-label="Download <?= e($r['filename']) ?>" title="Download"><i class="feather-download"></i></a>
        </div>
        <?php endforeach; ?>
    </div></div>
    <?php if ($page > 1 || $more): ?>
    <nav class="py-3" id="project-documents-pagination"><ul class="pagination mb-0">
        <?php if ($page > 1): ?><li class="page-item"><?= hx_link($pageUrl($page - 1), 'Previous', 'page-link') ?></li><?php endif; ?>
        <?php if ($more): ?><li class="page-item"><?= hx_link($pageUrl($page + 1), 'Next', 'page-link') ?></li><?php endif; ?>
    </ul></nav>
    <?php endif; ?>
    <?php endif; ?>
</div>
