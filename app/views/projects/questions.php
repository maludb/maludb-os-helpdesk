<?php /** The board of open questions (screen `stakeholder-questions`). Data: rows, filters, counts (state => n, all), page, more, query, all (sees every question; else only theirs), canAsk, processes, people, tz, here, notice */
$base = '/projects/questions/';
$pageUrl = static fn (int $p): string => $base . '?' . http_build_query($query + ['page' => $p]);
$tabUrl = static function (string $s) use ($query, $base): string { $q = array_diff_key($query, ['state' => 1]) + ($s === 'open' ? [] : ['state' => $s]); return $base . ($q === [] ? '' : '?' . http_build_query($q)); };
$ago = static function (string $ts): string { $d = max(0, time() - strtotime($ts)); return $d < 3600 ? 'under an hour' : ($d < 86400 ? (int) floor($d / 3600) . ' h' : (int) floor($d / 86400) . ' day' . ((int) floor($d / 86400) === 1 ? '' : 's')); };
$title = $all ? 'Open questions' : 'Questions for me'; ?>
<?= view('shared/header.php', ['id' => 'stakeholder-questions', 'title' => $title, 'crumbs' => [['Home', '/'], [$title, null]],
    'action' => $canAsk ? hx_link(with_back('/projects/questions/new' . (is_int($filters['process']) ? '?process=' . $filters['process'] : ''), $here), '<i class="feather-help-circle me-1"></i>Ask a question', 'btn btn-primary btn-touch', 'id="stakeholder-questions-ask-btn"') : '']) ?>
<div class="main-content" id="stakeholder-questions-content">
    <?= view('shared/notice.php', ['notice' => $notice]) ?>
    <div class="d-flex flex-wrap gap-2 mb-3" id="stakeholder-questions-tabs">
        <?php foreach (['open' => 'Open', 'answered' => 'Answered', 'all' => 'All'] as $s => $label): $color = QUESTION_STATES[$s][1] ?? 'secondary'; ?>
        <?= hx_link($tabUrl($s), '<span class="badge bg-soft-' . e($color) . ' text-' . e($color) . ' me-1" id="stakeholder-questions-count-' . e($s) . '">' . (int) $counts[$s] . '</span>' . e($label), 'btn btn-light btn-touch' . ($filters['state'] === $s ? ' active' : ''), 'id="stakeholder-questions-tab-' . e($s) . '"') ?>
        <?php endforeach; ?>
    </div>
    <?php if ($all): ?>
    <form method="get" action="<?= $base ?>" hx-get="<?= $base ?>" hx-target="#page-content" hx-push-url="true" hx-trigger="submit, change from:.question-filter" class="card mb-3" id="stakeholder-questions-filters"><div class="card-body d-flex flex-wrap gap-2">
        <?php if ($filters['state'] !== 'open'): ?><input type="hidden" name="state" value="<?= e($filters['state']) ?>"><?php endif; ?>
        <input type="search" name="q" id="stakeholder-questions-filter-q" class="form-control btn-touch flex-grow-1 w-auto" placeholder="Words of the question, or its number…" value="<?= e($filters['q']) ?>" maxlength="80" aria-label="Search">
        <select name="process" id="stakeholder-questions-filter-process" class="form-select btn-touch w-auto question-filter" style="max-width: 22rem" aria-label="Business process"><option value="">Any business process</option><option value="none" <?= $filters['process'] === 'none' ? 'selected' : '' ?>>No process</option>
            <?php foreach ($processes as $p): ?><option value="<?= (int) $p['process_id'] ?>" <?= $filters['process'] === $p['process_id'] ? 'selected' : '' ?>><?= e($p['label']) ?></option><?php endforeach; ?></select>
        <select name="for" id="stakeholder-questions-filter-for" class="form-select btn-touch w-auto question-filter" aria-label="Who it is for"><option value="">For anyone</option><option value="me" <?= $filters['for'] === 'me' ? 'selected' : '' ?>>For me</option>
            <?php foreach (QUESTION_ASK_KINDS as $k => $label): ?><option value="<?= e($k) ?>" <?= $filters['for'] === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
            <?php foreach ($people as $m): ?><option value="<?= (int) $m['member_id'] ?>" <?= $filters['for'] === (int) $m['member_id'] ? 'selected' : '' ?>><?= e($m['display_name']) ?></option><?php endforeach; ?></select>
        <select name="mine" id="stakeholder-questions-filter-mine" class="form-select btn-touch w-auto question-filter" aria-label="Asked by"><option value="">Asked by anyone</option><option value="yes" <?= $filters['mine'] ? 'selected' : '' ?>>Asked by me</option></select>
        <button type="submit" class="btn btn-light btn-touch" id="stakeholder-questions-filter-btn" aria-label="Search"><i class="feather-search"></i></button>
    </div></form>
    <?php endif; ?>
    <?php if ($rows === []): ?>
    <div class="card" id="stakeholder-questions-card"><div class="card-body">
        <div class="empty-state" id="stakeholder-questions-empty">
            <span class="avatar-text avatar-lg rounded"><i class="feather-help-circle"></i></span>
            <div><div class="fw-semibold"><?= $filters['state'] === 'open' ? 'No open questions here' : 'No questions here' ?></div>
                <div class="fs-12 text-muted"><?= $all ? 'Anything you need to know and do not want to stop for goes here: post it and carry on. Anyone who knows responds, and you mark the response that settled it. Press Ask a question.'
                    : 'Questions put to you by name wait here for your response.' ?></div></div>
        </div>
    </div></div>
    <?php else: ?>
    <div class="card" id="stakeholder-questions-list"><div class="card-body p-0">
        <?php foreach ($rows as $r): $qid = (int) $r['question_id']; [$stateLabel, $stateColor] = QUESTION_STATES[$r['state']]; ?>
        <div class="d-flex flex-wrap align-items-center gap-2 px-3 py-2 border-bottom<?= $r['state'] === 'withdrawn' ? ' opacity-50' : '' ?>" id="stakeholder-question-row-<?= $qid ?>">
            <span class="badge bg-soft-<?= e($stateColor) ?> text-<?= e($stateColor) ?>" id="stakeholder-question-row-<?= $qid ?>-state"><?= e($stateLabel) ?></span>
            <div class="flex-grow-1 min-w-0">
                <div class="text-break"><span class="fs-12 text-muted me-1"><?= e($r['number']) ?></span><?= hx_link(with_back($base . $qid, $here), e($r['question']), 'text-dark fw-semibold', 'id="stakeholder-question-row-link-' . $qid . '"') ?></div>
                <div class="fs-12 text-muted text-break"><?= e(implode(' · ', array_filter([$r['business_process'] ?? 'No process', 'for ' . question_for_words($r, true), $r['asked_by_name'] !== null || $r['asked_agent_name'] !== null ? 'asked by ' . question_author_words($r['asked_by_name'], $r['asked_by_kind'], $r['asked_agent_name']) : null,
                    $r['responses'] === 0 ? 'no response yet' : $r['responses'] . ' response' . ($r['responses'] === 1 ? '' : 's')]))) ?></div>
                <?php if ($r['state'] === 'answered' && $r['answer'] !== null): ?><div class="fs-12 text-break mt-1" id="stakeholder-question-row-<?= $qid ?>-answer"><i class="feather-corner-down-right text-success me-1"></i><?= e(excerpt($r['answer'], 160)) ?></div><?php endif; ?>
            </div>
            <span class="fs-12 text-muted text-nowrap" id="stakeholder-question-row-<?= $qid ?>-when"><?= $r['state'] === 'open' ? 'waiting ' . e($ago($r['created_at'])) : ($r['state'] === 'answered' ? 'answered ' . e(format_ts($r['answered_at'], $tz, 'M j')) : e(format_ts($r['updated_at'], $tz, 'M j'))) ?></span>
        </div>
        <?php endforeach; ?>
    </div></div>
    <?php if ($page > 1 || $more): ?>
    <nav class="py-3" id="stakeholder-questions-pagination"><ul class="pagination mb-0">
        <?php if ($page > 1): ?><li class="page-item"><?= hx_link($pageUrl($page - 1), 'Previous', 'page-link') ?></li><?php endif; ?>
        <?php if ($more): ?><li class="page-item"><?= hx_link($pageUrl($page + 1), 'Next', 'page-link') ?></li><?php endif; ?>
    </ul></nav>
    <?php endif; ?>
    <?php endif; ?>
</div>
