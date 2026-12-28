<?php
declare(strict_types=1);
/**
 * /projects/questions/ — the stakeholder questions (screen `stakeholder-questions`; db/026; params state = open | answered | withdrawn | all (open by default), process (an id: it and
 * everything under it; or none), for (system_owner | process_owner | sme | me | a member's id), mine = yes (asked by me), ticket, item, q). Open: the longest waiting first; answered: the
 * latest answer first. 50 a page. Those holding projects.read see every question; anyone else sees the questions put to them by name and the ones they asked.
 */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
require_login();
require_human();
$pdo = db();
$all = has_right('projects.read');
$state = request_string('state');
$for = request_string('for');
$filters = ['q' => mb_substr(request_string('q'), 0, 80), 'state' => isset(QUESTION_STATES[$state]) || $state === 'all' ? $state : 'open',
            'process' => request_string('process') === 'none' ? 'none' : (request_integer('process') ?? ''),
            'for' => isset(QUESTION_ASK_KINDS[$for]) || $for === 'me' ? $for : (request_integer('for') ?? ''),
            'mine' => request_string('mine') === 'yes', 'ticket' => $all ? request_integer('ticket') : null, 'item' => $all ? request_integer('item') : null, 'only_mine_or_for_me' => !$all];
$page = max(1, request_integer('page') ?? 1);
$rows = find_questions($pdo, $filters, 51, ($page - 1) * 50);
$more = count($rows) > 50;
$rows = array_slice($rows, 0, 50);
$counts = question_state_counts($pdo, $filters);
log_screen_view($pdo, 'stakeholder-questions');
if (wants_json()) {
    respond_screen(['filters' => array_diff_key($filters, ['only_mine_or_for_me' => 1]), 'page' => $page, 'more' => $more, 'counts' => $counts, 'questions' => array_map('present_question', $rows),
        'sees_all' => $all, 'can_ask' => has_right('projects.write')]);
}
$query = array_filter(['q' => $filters['q'], 'state' => $filters['state'] === 'open' ? '' : $filters['state'], 'process' => $filters['process'], 'for' => $filters['for'], 'mine' => $filters['mine'] ? 'yes' : '',
    'ticket' => $filters['ticket'], 'item' => $filters['item']], static fn ($v): bool => $v !== '' && $v !== null);
render_screen($all ? 'Stakeholder questions' : 'Questions for me', view('projects/questions.php', ['rows' => $rows, 'filters' => $filters, 'counts' => $counts, 'page' => $page, 'more' => $more, 'query' => $query, 'all' => $all,
    'canAsk' => has_right('projects.write'), 'processes' => $all ? find_business_processes($pdo) : [], 'people' => $all ? question_people($pdo) : [], 'tz' => member_timezone(), 'here' => here_url(),
    'notice' => hd_notice($_GET['notice'] ?? null, ['asked' => ['success', 'The question is filed. It waits here until someone answers.'], 'withdrawn' => ['success', 'The question was withdrawn.']])]),
    ['activeNav' => $all ? 'questions' : 'my-questions', 'screen' => 'stakeholder-questions', 'entity' => 'stakeholder_question']);
