<?php
declare(strict_types=1);
/**
 * /projects/processes/{id} — one business process as a dashboard (screen `business-process-view`; projects.read; db/025; params tickets = all): where it sits (project, module, the processes above
 * and under it), its description, the tickets and test cases that name it, the stakeholder questions about it (db/026), the documents uploaded for it (db/028), the backlog items that change it, the sprints those items were planned into, and its history.
 * Everything counts the process and every process under it. Those holding tests.manage describe, rename, move and archive it here.
 */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
require_right('projects.read');
require_human();
$pdo = db();
$id = request_integer('id') ?? refuse(404, 'Business process not found.');
$place = process_dashboard_place($pdo, $id) ?? refuse(404, 'Business process not found.');
$bp = $place['process'];
$allTickets = request_string('tickets') === 'all';                                  // by default the 25 with the latest activity
[$tickets, $ticketCounts] = find_process_tickets($pdo, $place['tree_ids'], $allTickets ? 500 : 25);
$seesTests = has_right('tests.read');
$cases = $seesTests ? find_test_cases($pdo, ['process' => $id, 'state' => 'all'], 100) : [];
$items = find_process_backlog_items($pdo, $place['tree_ids']);
$sprints = process_sprints($pdo, $items);
$questions = find_process_questions($pdo, $place['tree_ids']);
$seesDocuments = document_library();
$documents = $seesDocuments ? find_process_documents($pdo, $place['tree_ids']) : [];
$history = process_history($pdo, $place, $tickets, $cases, $items, $questions, 60, $documents);
log_activity($pdo, 'screen.view', null, null, ['screen' => 'business-process-view', 'after' => ['business_process_id' => $id]]);
if (wants_json()) {
    respond_screen(['business_process' => present_business_process($bp), 'project' => $place['module'] === null ? null : ['project_id' => $place['module']['project_id'], 'name' => $place['module']['project_name']],
        'above' => array_map(static fn (array $a): array => ['business_process_id' => $a['process_id'], 'name' => $a['name']], $place['ancestors']),
        'under' => array_map('present_business_process', $place['children']),
        'tickets' => array_map(static fn (array $t): array => ['ticket_id' => $t['ticket_id'], 'number' => $t['number'], 'subject' => $t['subject'], 'status' => $t['status_label'], 'business_process_id' => $t['business_process_id'], 'last_activity_at' => json_ts($t['last_activity_at'])], $tickets),
        'ticket_counts' => $ticketCounts, 'test_cases' => array_map('present_test_case', $cases), 'backlog_items' => array_map('present_backlog_item', $items),
        'sprints' => array_map(static fn (array $s): array => present_sprint($s) + ['items_here' => array_column($s['items'], 'number'), 'done_here' => $s['done']], $sprints),
        'questions' => array_map('present_question', $questions), 'documents' => array_map('present_document', $documents), 'history' => array_map('present_process_event', $history), 'can_manage' => has_right('tests.manage')]);
}
render_screen($bp['name'], view('projects/process.php', $place + ['bp' => $bp, 'tickets' => $tickets, 'ticketCounts' => $ticketCounts, 'cases' => $cases, 'seesTests' => $seesTests, 'items' => $items, 'sprints' => $sprints, 'questions' => $questions, 'documents' => $documents, 'seesDocuments' => $seesDocuments,
    'allTickets' => $allTickets, 'history' => $history, 'manage' => has_right('tests.manage'), 'canWrite' => has_right('projects.write'), 'allModules' => find_project_modules($pdo), 'tz' => member_timezone(), 'here' => here_url(),
    'notice' => hd_notice($_GET['notice'] ?? null, ['saved' => ['success', 'Saved.'], 'archived' => ['success', 'Taken out of the list, with everything under it. What already names it keeps it.'], 'restored' => ['success', 'Back in the list.']])]),
    ['activeNav' => 'structure', 'screen' => 'business-process-view', 'entity' => 'business_process', 'recordId' => (string) $id]);
