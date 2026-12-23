<?php
declare(strict_types=1);
/** /tests/{id} — one test case (screen `test-case-view`; tests.read): its module, screen, business process, objective, what must be in place, the steps and the tickets that point at it. */
require_once dirname(__DIR__, 2) . '/app/features/tests/handler.php';
require_right('tests.read');
require_human();
$pdo = db();
$t = test_case_from_request($pdo);
$steps = find_test_case_steps($pdo, $t['test_case_id']);
$tickets = find_test_case_tickets($pdo, $t['test_case_id']);
$edit = can_edit_test_case($t);
log_activity($pdo, 'screen.view', null, null, ['screen' => 'test-case-view', 'after' => ['test_case_id' => $t['test_case_id']]]);
if (wants_json()) {
    respond_screen(['test_case' => present_test_case($t), 'steps' => array_map('present_test_step', $steps), 'tickets' => array_map('present_ticket_brief', $tickets),
        'may' => ['edit' => $edit, 'ready' => can_manage_tests() && $t['state'] === 'draft', 'retire' => can_manage_tests() && $t['state'] !== 'retired', 'file_ticket' => $t['state'] === 'ready' && has_right('tickets.create')]]);
}
render_screen($t['number'] . ' ' . $t['title'], view('tests/view.php', ['t' => $t, 'steps' => $steps, 'tickets' => $tickets, 'edit' => $edit, 'manage' => can_manage_tests(), 'canTicket' => has_right('tickets.create'),
    'tz' => member_timezone(), 'here' => here_url(), 'notice' => hd_notice($_GET['notice'] ?? null, ['saved' => ['success', 'Saved.'], 'step' => ['success', 'The step was saved.'], 'removed' => ['success', 'The step was removed.'],
        'moved' => ['success', 'The step was moved.'], 'ready' => ['success', 'The test case is ready: it can be chosen on a ticket.'], 'retired' => ['success', 'The test case was retired.']])]),
    ['activeNav' => 'tests', 'screen' => 'test-case-view', 'entity' => 'test_case', 'recordId' => (string) $t['test_case_id']]);
