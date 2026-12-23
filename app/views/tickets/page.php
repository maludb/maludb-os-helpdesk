<?php /** The tickets reported from one screen of another application (screen `tickets-for-page`). Data: source, canCreate, rows, page, more, query, here, tz */
$new = '/tickets/new?' . source_query($source); ?>
<?= view('shared/header.php', ['id' => 'tickets-for-page', 'title' => 'Tickets for this page', 'crumbs' => [['Home', '/'], ['Tickets for this page', null]],
    'action' => $canCreate ? hx_link($new, '<i class="feather-plus-circle me-1"></i>New ticket', 'btn btn-primary btn-touch', 'id="tickets-for-page-new-btn"') : '']) ?>
<div class="main-content" id="tickets-for-page-content">
    <div class="card mb-3" id="tickets-for-page-source"><div class="card-body py-2 d-flex flex-wrap align-items-center gap-2">
        <span class="avatar-text avatar-sm rounded"><i class="feather-map-pin"></i></span>
        <div class="flex-grow-1"><div class="fs-12 text-muted">Reported from</div><div class="fw-semibold" id="tickets-for-page-words"><?= e(source_words($source)) ?></div></div>
        <a href="<?= e($source['url']) ?>" class="btn btn-light btn-touch" id="tickets-for-page-back"><i class="feather-corner-up-left me-1"></i>Back to the page</a>
    </div></div>
    <?php if ($rows === [] && $page === 1): ?>
    <div class="card" id="tickets-for-page-card"><div class="card-body">
        <div class="empty-state" id="tickets-for-page-empty">
            <span class="avatar-text avatar-lg rounded"><i class="feather-inbox"></i></span>
            <div><div class="fw-semibold">No tickets for this page yet</div>
                <div class="fs-12 text-muted"><?= $canCreate ? 'Press New ticket to report something about it. ' : '' ?>Only tickets you may see are listed.</div></div>
        </div>
    </div></div>
    <?php else: ?>
    <?= view('tickets/partials/ticket-list.php', ['rows' => $rows, 'page' => $page, 'more' => $more, 'query' => $query, 'here' => $here, 'tz' => $tz, 'base' => '/tickets/page']) ?>
    <?php endif; ?>
</div>
