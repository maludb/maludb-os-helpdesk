<?php
declare(strict_types=1);
/**
 * /projects/questions/new (screen `stakeholder-question-add`; projects.write; params process — the business process it is about; item — the backlog item the asker is working on (its
 * process is filled in); ticket — the ticket (its process is filled in)) and /projects/questions/{id}/edit (screen `stakeholder-question-edit`; an open question: its asker, or a lead).
 */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
require_login();
require_human();
$pdo = db();
$id = request_integer('id');
$cur = null;
$ticket = null;
$item = null;
$prefill = ['question' => '', 'detail' => null, 'business_process_id' => request_integer('process'), 'ask_kind' => null, 'ask_member_id' => null];
if ($id !== null) {
    $cur = question_from_request($pdo);
    if (!question_may($cur)['edit']) {
        refuse($cur['state'] === 'open' ? 403 : 422, $cur['state'] === 'open' ? 'Only whoever asked the question, or a lead, changes it.' : 'Only an open question can be changed.');
    }
    $ticket = $cur['ticket_visible'] ? ['ticket_id' => $cur['ticket_id'], 'number' => $cur['ticket_number'], 'subject' => $cur['ticket_subject']] : null;
    $item = $cur['backlog_item_id'] === null ? null : ['backlog_item_id' => $cur['backlog_item_id'], 'number' => $cur['backlog_item_number'], 'title' => $cur['backlog_item_title']];
} else {
    require_right('projects.read');
    require_right('projects.write');
    if (($fromItem = request_integer('item')) !== null) {
        $b = find_backlog_item($pdo, $fromItem) ?? refuse(404, 'Backlog item not found.');
        $item = ['backlog_item_id' => $b['backlog_item_id'], 'number' => $b['number'], 'title' => $b['title']];
        $prefill['business_process_id'] ??= $b['process_id'];
    }
    if (($fromTicket = request_integer('ticket')) !== null) {
        if (!can_see_ticket($fromTicket)) {
            refuse(404, 'Ticket not found.');
        }
        $facts = ticket_facts($pdo, $fromTicket) ?? refuse(404, 'Ticket not found.');
        $ticket = ['ticket_id' => $fromTicket, 'number' => $facts['number'], 'subject' => $facts['subject']];
        $prefill['business_process_id'] ??= $facts['business_process_id'] === null ? null : (int) $facts['business_process_id'];
    }
}
$screen = $cur === null ? 'stakeholder-question-add' : 'stakeholder-question-edit';
log_screen_view($pdo, $screen);
$processes = find_business_processes($pdo);
$people = question_people($pdo);
if (wants_json()) {
    respond_screen(['question' => $cur === null ? null : present_question($cur), 'ticket' => $ticket, 'backlog_item' => $item, 'prefill' => $cur === null ? $prefill : null, 'ask_kinds' => array_keys(QUESTION_ASK_KINDS)]);
}
render_screen($cur === null ? 'Ask a stakeholder' : 'Change ' . $cur['number'], view('projects/question-form.php', ['cur' => $cur, 'ticket' => $ticket, 'item' => $item, 'prefill' => $prefill, 'processes' => $processes, 'people' => $people, 'here' => here_url()]),
    ['activeNav' => 'questions', 'screen' => $screen, 'entity' => 'stakeholder_question', 'recordId' => $id === null ? '' : (string) $id]);
