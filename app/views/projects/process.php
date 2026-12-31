<?php /** One business process as a dashboard (screen `business-process-view`). Data: bp, ancestors, children, all (active processes, tree order), module (or null), tickets, ticketCounts {seen, open, hidden}, allTickets,
          cases, seesTests, items, sprints (each with items, done), questions (open first), documents (newest first), seesDocuments, history, manage (tests.manage), canWrite (projects.write), allModules, tz, here, notice */
$pid = (int) $bp['process_id']; $gone = $bp['archived_at'] !== null; $self = '/projects/processes/' . $pid;
$form = static fn (string $action, string $inner, string $extra = ''): string => '<form method="post" action="' . $action . '" hx-post="' . $action . '" hx-target="#flash" ' . $extra . '>' . csrf_field() . '<input type="hidden" name="return_to" value="' . e($self) . '">' . $inner . '</form>';
$names = array_column($all, 'name', 'process_id');
$underName = static fn (?int $id): string => $id === null || $id === $pid || !isset($names[$id]) ? '' : ' <span class="badge bg-soft-secondary text-secondary">' . e($names[$id]) . '</span>';
$crumbs = [['Home', '/'], ['Projects', '/projects/structure/']];
foreach ($ancestors as $a) { $crumbs[] = [$a['name'], '/projects/processes/' . (int) $a['process_id']]; }
$crumbs[] = [$bp['name'], null];
$tile = static fn (string $id, string $icon, string $n, string $label, string $href): string => '<div class="col-6 col-lg"><a href="' . $href . '" class="card mb-0 h-100 text-reset" id="' . $id . '"><div class="card-body p-3 d-flex align-items-center gap-3">'
    . '<span class="avatar-text avatar-md rounded"><i class="feather-' . $icon . '"></i></span><div><div class="fs-4 fw-bold lh-1" id="' . $id . '-n">' . $n . '</div><div class="fs-12 text-muted">' . $label . '</div></div></div></a></div>';
$openQs = array_values(array_filter($questions, static fn (array $x): bool => $x['state'] === 'open')); $answeredQs = array_values(array_filter($questions, static fn (array $x): bool => $x['state'] === 'answered'));
$openItems = count(array_filter($items, static fn (array $b): bool => !in_array($b['state'], ['done', 'dropped'], true))); ?>
<?= view('shared/header.php', ['id' => 'business-process', 'title' => $bp['name'], 'crumbs' => $crumbs, 'back' => back_link() ?? ['/projects/structure/', 'Projects']]) ?>
<div class="main-content" id="business-process-content">
    <?= view('shared/notice.php', ['notice' => $notice]) ?>
    <div class="card mb-3" id="business-process-place"><div class="card-body py-3">
        <div class="d-flex flex-wrap align-items-center gap-2 fs-12" id="business-process-path">
            <?php if ($module !== null): ?><span class="text-muted"><i class="feather-folder me-1"></i><?= e($module['project_name']) ?></span><i class="feather-chevron-right text-muted"></i><span class="text-muted"><i class="feather-box me-1"></i><?= e($module['name']) ?></span><i class="feather-chevron-right text-muted"></i>
            <?php else: ?><span class="badge bg-soft-warning text-warning" id="business-process-unplaced">Not in a module</span><?php endif; ?>
            <?php foreach ($ancestors as $a): ?><?= hx_link('/projects/processes/' . (int) $a['process_id'], e($a['name']), 'fw-semibold') ?><i class="feather-chevron-right text-muted"></i><?php endforeach; ?>
            <span class="fw-bold" id="business-process-name"><?= e($bp['name']) ?></span>
            <?php if ($gone): ?><span class="badge bg-soft-secondary text-secondary" id="business-process-archived">Archived</span><?php endif; ?>
        </div>
        <div class="fs-12 text-muted mt-1">Added <?= e(format_ts($bp['created_at'], $tz, 'M j, Y')) ?><?= $bp['created_by_name'] !== null ? ' by ' . e($bp['created_by_name']) : '' ?>. Everything on this page counts this process and every process under it.</div>
    </div></div>
    <div class="row g-3 mb-3" id="business-process-tiles">
        <?= $tile('business-process-tile-tickets', 'message-square', (string) $ticketCounts['open'], 'open ticket' . ($ticketCounts['open'] === 1 ? '' : 's') . ' of ' . $ticketCounts['seen'], '#business-process-tickets') ?>
        <?= $tile('business-process-tile-items', 'layers', (string) $openItems, 'backlog item' . ($openItems === 1 ? '' : 's') . ' in work of ' . count($items), '#business-process-items') ?>
        <?= $tile('business-process-tile-sprints', 'calendar', (string) count($sprints), 'sprint' . (count($sprints) === 1 ? '' : 's') . ' updated it', '#business-process-sprints') ?>
        <?= $tile('business-process-tile-questions', 'help-circle', (string) count($openQs), 'open question' . (count($openQs) === 1 ? '' : 's') . ' of ' . (count($openQs) + count($answeredQs)), '#business-process-questions') ?>
        <?php if ($seesDocuments): ?><?= $tile('business-process-tile-documents', 'file-text', (string) count($documents), 'document' . (count($documents) === 1 ? '' : 's'), '#business-process-documents') ?><?php endif; ?>
        <?= $tile('business-process-tile-tests', 'check-square', $seesTests ? (string) count($cases) : '—', 'test case' . (count($cases) === 1 ? '' : 's'), '#business-process-tests') ?>
    </div>
    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card mb-3" id="business-process-description"><div class="card-header"><h5 class="card-title mb-0">Description</h5></div><div class="card-body">
                <?php if ($bp['description'] !== null): ?><div class="text-break" id="business-process-description-words"><?= nl2br(e($bp['description'])) ?></div>
                <?php else: ?><div class="fs-12 text-muted" id="business-process-description-empty">Nothing is written yet about what this process is.<?= $manage ? '' : ' A lead writes it.' ?></div><?php endif; ?>
                <?php if ($manage && !$gone): ?>
                <details class="mt-2" id="business-process-describe" <?= $bp['description'] === null ? 'open' : '' ?>><summary class="fs-12 fw-semibold"><?= $bp['description'] === null ? 'Write the description' : 'Change the description' ?></summary>
                    <?= $form('/settings/processes/save.php', '<input type="hidden" name="business_process" value="' . $pid . '"><textarea name="description" id="business-process-field-description" class="form-control mb-2" rows="5" maxlength="4000" aria-label="Description" placeholder="What the process is for, who does it, where it starts and ends.">' . e($bp['description'] ?? '') . '</textarea>'
                        . '<button type="submit" class="btn btn-primary btn-touch" id="business-process-describe-btn">Save the description</button>', 'class="mt-2" id="business-process-describe-form"') ?>
                </details>
                <?php endif; ?>
            </div></div>

            <div class="card mb-3" id="business-process-tickets"><div class="card-header d-flex align-items-center"><h5 class="card-title mb-0 flex-grow-1">Tickets (<?= (int) $ticketCounts['seen'] ?>)</h5>
                <?php if ($ticketCounts['seen'] > count($tickets) || $allTickets): ?><?= hx_link($self . ($allTickets ? '' : '?tickets=all'), $allTickets ? 'Latest only' : 'Show all', 'fs-12 fw-semibold', 'id="business-process-tickets-all"') ?><?php endif; ?></div><div class="card-body p-0">
                <?php if ($tickets === []): ?><div class="fs-12 text-muted p-3" id="business-process-tickets-empty">No ticket names this process yet. A ticket chooses its business process when it is entered or changed.</div><?php endif; ?>
                <?php foreach ($tickets as $t): $tid = (int) $t['ticket_id']; ?>
                <div class="px-3 py-2 border-bottom d-flex flex-wrap align-items-center gap-2" id="business-process-ticket-<?= $tid ?>">
                    <div class="flex-grow-1 min-w-0"><?= hx_link(with_back('/tickets/' . $tid, $here), '<span class="text-muted fs-12">' . e($t['number']) . '</span> <span class="fw-semibold">' . e($t['subject']) . '</span>', 'text-dark') ?>
                        <div class="fs-12 text-muted"><?= e($t['requester_name']) ?> · <?= e(format_ts($t['last_activity_at'], $tz, 'M j, g:i A')) ?><?= $underName($t['business_process_id']) ?><?= $t['backlog'] ? ' <span class="badge bg-soft-primary text-primary">Backlog</span>' : '' ?></div></div>
                    <span class="badge bg-<?= e($t['status_color']) ?> text-nowrap"><?= e($t['status_label']) ?></span>
                </div>
                <?php endforeach; ?>
                <?php if ($ticketCounts['hidden'] > 0): ?><div class="fs-12 text-muted px-3 py-2" id="business-process-tickets-hidden"><?= (int) $ticketCounts['hidden'] ?> more in queues you do not see.</div><?php endif; ?>
            </div></div>

            <div class="card mb-3" id="business-process-questions"><div class="card-header d-flex align-items-center gap-2"><h5 class="card-title mb-0 flex-grow-1">Questions (<?= count($openQs) ?> open, <?= count($answeredQs) ?> answered)</h5>
                <?= hx_link(with_back('/projects/questions/?state=all&process=' . $pid, $here), 'In the list', 'fs-12 fw-semibold', 'id="business-process-questions-all"') ?>
                <?php if (question_board() && !$gone): ?><?= hx_link(with_back('/projects/questions/new?process=' . $pid, $here), '<i class="feather-help-circle me-1"></i>Ask', 'btn btn-light btn-sm', 'id="business-process-question-ask"') ?><?php endif; ?></div><div class="card-body p-0">
                <?php if ($openQs === [] && $answeredQs === []): ?><div class="fs-12 text-muted p-3" id="business-process-questions-empty">No question has been asked about this process. Anyone posts one here when something is not known, and carries on.</div><?php endif; ?>
                <?php foreach ([['open', 'Open', $openQs], ['answered', 'Answered', $answeredQs]] as [$qk, $ql, $qs]): if ($qs === []) { continue; } ?>
                <div class="px-3 py-1 fs-12 fw-semibold text-muted bg-light border-bottom" id="business-process-questions-<?= $qk ?>"><?= $ql ?> (<?= count($qs) ?>)</div>
                <?php foreach ($qs as $x): $xid = (int) $x['question_id']; ?>
                <div class="px-3 py-2 border-bottom" id="business-process-question-<?= $xid ?>">
                    <?= hx_link(with_back('/projects/questions/' . $xid, $here), '<span class="text-muted fs-12">' . e($x['number']) . '</span> <span class="fw-semibold">' . e($x['question']) . '</span>', 'text-dark text-break') ?>
                    <div class="fs-12 text-muted">for <?= e(question_for_words($x, true)) ?><?= $x['asked_by_name'] !== null ? ' · asked by ' . e($x['asked_by_name']) : '' ?> · <?= e(format_ts($x['created_at'], $tz, 'M j, Y')) ?><?= $underName($x['business_process_id']) ?></div>
                    <?php if ($qk === 'answered' && $x['answer'] !== null): ?><div class="fs-12 text-break mt-1"><i class="feather-corner-down-right text-success me-1"></i><?= e(excerpt($x['answer'], 200)) ?> <span class="text-muted">— <?= e($x['answered_by_name'] ?? 'someone') ?></span></div><?php endif; ?>
                </div>
                <?php endforeach; ?>
                <?php endforeach; ?>
            </div></div>

            <div class="card mb-3" id="business-process-sprints"><div class="card-header"><h5 class="card-title mb-0">Sprints that updated it (<?= count($sprints) ?>)</h5></div><div class="card-body p-0">
                <?php if ($sprints === []): ?><div class="fs-12 text-muted p-3" id="business-process-sprints-empty">No sprint has touched this process yet. A sprint shows here when a backlog item for this process is planned into it.</div><?php endif; ?>
                <?php foreach ($sprints as $s): $sid = (int) $s['sprint_id']; [$label, $color] = SPRINT_STATES[$s['state']]; ?>
                <div class="px-3 py-2 border-bottom" id="business-process-sprint-<?= $sid ?>">
                    <div class="d-flex flex-wrap align-items-center gap-2"><span class="badge bg-soft-<?= e($color) ?> text-<?= e($color) ?>"><?= e($label) ?></span>
                        <div class="flex-grow-1 min-w-0"><span class="fw-semibold"><?= e($s['name']) ?></span>
                            <div class="fs-12 text-muted"><?= e(implode(' · ', array_filter([$s['starts_on'] !== null || $s['ends_on'] !== null ? ($s['starts_on'] ?? '…') . ' to ' . ($s['ends_on'] ?? '…') : null, count($s['items']) . ' item' . (count($s['items']) === 1 ? '' : 's') . ' for this process', $s['done'] . ' done']))) ?></div></div></div>
                    <?php foreach ($s['items'] as $b): [$bl, $bc] = BACKLOG_STATES[$b['state']]; ?>
                    <div class="d-flex flex-wrap align-items-center gap-2 fs-12 ms-3 mt-1"><span class="badge bg-soft-<?= e($bc) ?> text-<?= e($bc) ?>"><?= e($bl) ?></span><?= hx_link(with_back('/projects/backlog/' . (int) $b['backlog_item_id'], $here), e($b['number'] . ' ' . $b['title']), 'text-dark min-w-0 text-break') ?><?= $underName($b['process_id']) ?></div>
                    <?php endforeach; ?>
                </div>
                <?php endforeach; ?>
            </div></div>

            <div class="card mb-3" id="business-process-items"><div class="card-header d-flex align-items-center"><h5 class="card-title mb-0 flex-grow-1">Backlog items (<?= count($items) ?>)</h5>
                <?php if ($canWrite && !$gone): ?><?= hx_link(with_back('/projects/backlog/new?process=' . $pid, $here), '<i class="feather-plus me-1"></i>New item', 'btn btn-light btn-sm', 'id="business-process-item-add"') ?><?php endif; ?></div><div class="card-body p-0">
                <?php if ($items === []): ?><div class="fs-12 text-muted p-3" id="business-process-items-empty">No backlog item changes this process yet. An item counts when it names this process, or when its ticket does.</div><?php endif; ?>
                <?php foreach ($items as $b): $bid = (int) $b['backlog_item_id']; [$bl, $bc] = BACKLOG_STATES[$b['state']]; ?>
                <div class="px-3 py-2 border-bottom d-flex flex-wrap align-items-center gap-2" id="business-process-item-<?= $bid ?>">
                    <div class="flex-grow-1 min-w-0"><?= hx_link(with_back('/projects/backlog/' . $bid, $here), '<span class="text-muted fs-12">' . e($b['number']) . '</span> <span class="fw-semibold">' . e($b['title']) . '</span>', 'text-dark') ?>
                        <div class="fs-12 text-muted"><?= e(implode(' · ', array_filter([BACKLOG_KINDS[$b['kind']], $b['sprint_name'] ?? 'No sprint', $b['ticket_number'] !== null ? 'from ' . $b['ticket_number'] : null]))) ?><?= $underName($b['process_id']) ?></div></div>
                    <span class="badge bg-soft-<?= e($bc) ?> text-<?= e($bc) ?> text-nowrap"><?= e($bl) ?></span>
                </div>
                <?php endforeach; ?>
            </div></div>
        </div>

        <div class="col-lg-5">
            <div class="card mb-3" id="business-process-children"><div class="card-header"><h5 class="card-title mb-0">Processes under it (<?= count($children) ?>)</h5></div><div class="card-body">
                <?php if ($children === []): ?><div class="fs-12 text-muted" id="business-process-children-empty">Nothing under it.</div><?php endif; ?>
                <?php foreach ($children as $c): $cid = (int) $c['process_id']; ?>
                <div class="d-flex flex-wrap align-items-center gap-2 py-1" id="business-process-child-<?= $cid ?>"><i class="feather-<?= $c['child_count'] > 0 ? 'git-merge' : 'corner-down-right' ?> text-muted"></i><?= hx_link('/projects/processes/' . $cid, e($c['name']), 'fw-semibold flex-grow-1') ?>
                    <span class="fs-12 text-muted"><?= (int) $c['ticket_count'] ?> ticket<?= $c['ticket_count'] === 1 ? '' : 's' ?></span></div>
                <?php endforeach; ?>
                <?php if ($manage && !$gone): ?>
                <?= $form('/settings/processes/save.php', '<input type="hidden" name="parent" value="' . $pid . '"><input type="text" name="name" id="business-process-child-field-name" class="form-control btn-touch flex-grow-1 w-auto" maxlength="120" required aria-label="A process under it" placeholder="A process under it">'
                    . '<button type="submit" class="btn btn-light btn-touch" id="business-process-child-add-btn"><i class="feather-plus me-1"></i>Add</button>', 'class="d-flex flex-wrap gap-2 mt-2" id="business-process-child-form"') ?>
                <?php endif; ?>
            </div></div>

            <?php if ($seesDocuments): ?>
            <div class="card mb-3" id="business-process-documents"><div class="card-header d-flex align-items-center gap-2"><h5 class="card-title mb-0 flex-grow-1">Documents (<?= count($documents) ?>)</h5>
                <?= hx_link(with_back('/projects/documents/?process=' . $pid, $here), 'In the list', 'fs-12 fw-semibold', 'id="business-process-documents-all"') ?>
                <?php if (!$gone): ?><?= hx_link(with_back('/projects/documents/new?process=' . $pid, $here), '<i class="feather-upload me-1"></i>Upload', 'btn btn-light btn-sm', 'id="business-process-document-upload"') ?><?php endif; ?></div><div class="card-body p-0">
                <?php if ($documents === []): ?><div class="fs-12 text-muted p-3" id="business-process-documents-empty">No document has been uploaded for this process. Anything that may help — an invoice, a procedure, a spreadsheet — goes here.</div><?php endif; ?>
                <?php foreach ($documents as $x): $xid = (int) $x['document_id']; ?>
                <div class="px-3 py-2 border-bottom d-flex flex-wrap align-items-center gap-2" id="business-process-document-<?= $xid ?>">
                    <div class="flex-grow-1 min-w-0"><?= hx_link(with_back('/projects/documents/' . $xid, $here), '<span class="text-muted fs-12">' . e($x['number']) . '</span> <span class="fw-semibold">' . e($x['title']) . '</span>', 'text-dark text-break') ?>
                        <div class="fs-12 text-muted text-break"><?= e(implode(' · ', array_filter([$x['filename'], document_size_words($x['byte_size']), $x['uploaded_by_name'], format_ts($x['created_at'], $tz, 'M j, Y')]))) ?><?= $underName($x['business_process_id']) ?></div></div>
                    <a href="/projects/documents/get.php?id=<?= $xid ?>&amp;download=1" class="btn btn-light btn-sm" id="business-process-document-<?= $xid ?>-download" aria-label="Download <?= e($x['filename']) ?>" title="Download"><i class="feather-download"></i></a>
                </div>
                <?php endforeach; ?>
            </div></div>
            <?php endif; ?>

            <?php if ($seesTests): ?>
            <div class="card mb-3" id="business-process-tests"><div class="card-header d-flex align-items-center"><h5 class="card-title mb-0 flex-grow-1">Test cases (<?= count($cases) ?>)</h5>
                <?= hx_link(with_back('/tests/?process=' . $pid . '&state=all', $here), 'In the list', 'fs-12 fw-semibold', 'id="business-process-tests-all"') ?></div><div class="card-body p-0">
                <?php if ($cases === []): ?><div class="fs-12 text-muted p-3" id="business-process-tests-empty">No test case covers this process yet.</div><?php endif; ?>
                <?php foreach ($cases as $c): $cid = (int) $c['test_case_id']; [$sl, $sc] = TEST_STATES[$c['state']]; ?>
                <div class="px-3 py-2 border-bottom d-flex flex-wrap align-items-center gap-2" id="business-process-test-<?= $cid ?>">
                    <div class="flex-grow-1 min-w-0"><?= hx_link(with_back('/tests/' . $cid, $here), '<span class="text-muted fs-12">' . e($c['number']) . '</span> <span class="fw-semibold">' . e($c['title']) . '</span>', 'text-dark') ?><?= $underName($c['business_process_id']) ?></div>
                    <span class="badge bg-soft-<?= e($sc) ?> text-<?= e($sc) ?>"><?= e($sl) ?></span>
                </div>
                <?php endforeach; ?>
            </div></div>
            <?php endif; ?>

            <div class="card mb-3" id="business-process-history"><div class="card-header"><h5 class="card-title mb-0">History</h5></div><div class="card-body">
                <?php if ($history === []): ?><div class="fs-12 text-muted" id="business-process-history-empty">Nothing has happened yet.</div><?php endif; ?>
                <?php foreach ($history as $i => $h): ?>
                <div class="d-flex gap-2 py-1 <?= $i > 0 ? 'border-top' : '' ?>" id="business-process-history-<?= $i ?>"><i class="feather-<?= e($h['icon']) ?> text-muted mt-1"></i>
                    <div class="min-w-0"><div class="text-break"><?= $h['url'] !== null ? hx_link(with_back($h['url'], $here), e($h['words']), 'text-dark') : e($h['words']) ?><?= $h['process'] !== null ? ' <span class="badge bg-soft-secondary text-secondary">' . e($h['process']) . '</span>' : '' ?></div>
                        <div class="fs-12 text-muted"><?= e(format_ts($h['at'], $tz, 'M j, Y g:i A')) ?><?= $h['who'] !== null ? ' · ' . e($h['who']) : '' ?></div></div></div>
                <?php endforeach; ?>
            </div></div>

            <?php if ($manage): ?>
            <div class="card mb-3" id="business-process-manage"><div class="card-header"><h5 class="card-title mb-0"><?= $gone ? 'Archived' : 'Rename, move or archive' ?></h5></div><div class="card-body">
                <?php if (!$gone): ?>
                <?php $under = '<option value="">At the top of its module</option>';
                    foreach ($all as $o) { if ($o['process_id'] !== $pid) { $under .= '<option value="' . (int) $o['process_id'] . '"' . ($bp['parent_id'] === $o['process_id'] ? ' selected' : '') . '>Under ' . e($o['label']) . '</option>'; } }
                    $mods = '<option value="">No module</option>';
                    foreach ($allModules as $m) { $mods .= '<option value="' . (int) $m['module_id'] . '"' . ($bp['module_id'] === $m['module_id'] ? ' selected' : '') . '>' . e($m['project_name'] . ' › ' . $m['name']) . '</option>'; } ?>
                <?= $form('/settings/processes/save.php', '<input type="hidden" name="business_process" value="' . $pid . '">'
                    . '<label class="form-label fs-12 text-muted" for="business-process-field-name">Name</label><input type="text" name="name" id="business-process-field-name" class="form-control btn-touch mb-2" maxlength="120" required value="' . e($bp['name']) . '">'
                    . '<label class="form-label fs-12 text-muted" for="business-process-field-parent">Where it sits</label><select name="parent" id="business-process-field-parent" class="form-select btn-touch mb-2">' . $under . '</select>'
                    . ($bp['parent_id'] === null ? '<label class="form-label fs-12 text-muted" for="business-process-field-module">Module</label><select name="module" id="business-process-field-module" class="form-select btn-touch mb-2">' . $mods . '</select>' : '')
                    . '<button type="submit" class="btn btn-primary btn-touch w-100" id="business-process-save-btn">Save</button>', 'id="business-process-manage-form"') ?>
                <?= $form('/settings/processes/archive.php', '<input type="hidden" name="business_process" value="' . $pid . '"><button type="submit" class="btn btn-light btn-touch w-100 mt-2" id="business-process-archive-btn">Archive</button>',
                    'hx-confirm="Take ' . e($bp['name']) . ' out of the list, with everything under it? What already names it keeps it."') ?>
                <?php else: ?>
                <div class="fs-12 text-muted mb-2">It is out of the list: nothing new can choose it. What already names it keeps it.</div>
                <?= $form('/settings/processes/archive.php', '<input type="hidden" name="business_process" value="' . $pid . '"><input type="hidden" name="restore" value="yes"><button type="submit" class="btn btn-primary btn-touch w-100" id="business-process-restore-btn">Restore</button>') ?>
                <?php endif; ?>
            </div></div>
            <?php endif; ?>
        </div>
    </div>
</div>
