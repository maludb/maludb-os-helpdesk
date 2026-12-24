<?php
declare(strict_types=1);
/**
 * /projects/backlog/ — the backlog (screen `backlog`; projects.read; params q, state = draft | awaiting_approval | approved | in_build | done | dropped | all, kind, sprint (an id or none),
 * ticket, mine). By default what is not done or dropped, the most urgent first. Above it, the tickets entered for the backlog that have no item yet. 50 a page.
 */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
require_right('projects.read');
require_human();
$pdo = db();
$filters = ['q' => mb_substr(request_string('q'), 0, 80), 'state' => isset(BACKLOG_STATES[request_string('state')]) || request_string('state') === 'all' ? request_string('state') : '',
            'kind' => isset(BACKLOG_KINDS[request_string('kind')]) ? request_string('kind') : '', 'sprint' => request_string('sprint') === 'none' ? 'none' : (request_integer('sprint') ?? ''),
            'ticket' => request_integer('ticket'), 'mine' => request_string('mine') === 'yes'];
$page = max(1, request_integer('page') ?? 1);
$rows = find_backlog_items($pdo, $filters, 51, ($page - 1) * 50);
$more = count($rows) > 50;
$rows = array_slice($rows, 0, 50);
$waiting = $page === 1 ? find_tickets_waiting_for_backlog($pdo) : [];
$counts = backlog_state_counts($pdo);
log_screen_view($pdo, 'backlog');
if (wants_json()) {
    respond_screen(['filters' => $filters, 'page' => $page, 'more' => $more, 'counts' => $counts, 'backlog_items' => array_map('present_backlog_item', $rows),
        'tickets_waiting' => array_map('present_ticket_brief', $waiting), 'can_write' => has_right('projects.write')]);
}
$query = array_filter(['q' => $filters['q'], 'state' => $filters['state'], 'kind' => $filters['kind'], 'sprint' => $filters['sprint'], 'ticket' => $filters['ticket'], 'mine' => $filters['mine'] ? 'yes' : ''], static fn ($v): bool => $v !== '' && $v !== null);
render_screen('Backlog', view('projects/backlog.php', ['rows' => $rows, 'filters' => $filters, 'waiting' => $waiting, 'counts' => $counts, 'sprints' => find_sprints($pdo, true), 'page' => $page, 'more' => $more, 'query' => $query,
    'canWrite' => has_right('projects.write'), 'here' => here_url(), 'notice' => hd_notice($_GET['notice'] ?? null, ['dropped' => ['success', 'The backlog item was dropped.']])]),
    ['activeNav' => 'backlog', 'screen' => 'backlog', 'entity' => 'backlog_item']);
