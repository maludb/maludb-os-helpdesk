<?php
declare(strict_types=1);
/**
 * /projects/backlog/new (screen `backlog-item-add`; projects.write; params ticket — the ticket it comes from: its subject, its first words and its business process are filled in — sprint, and process: the business process it changes) and
 * /projects/backlog/{id}/edit (screen `backlog-item-edit`; projects.write; a draft).
 */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
require_login();
require_human();
$pdo = db();
$id = request_integer('id');
$cur = null;
$ticket = null;
$prefill = ['title' => '', 'description' => '', 'kind' => 'story', 'priority' => 'normal', 'sprint_id' => request_integer('sprint'), 'business_process_id' => request_integer('process')];
if ($id !== null) {
    $cur = draft_backlog_item($pdo);
    $ticket = $cur['ticket_visible'] ? ['ticket_id' => $cur['ticket_id'], 'number' => $cur['ticket_number'], 'subject' => $cur['ticket_subject']] : null;
} else {
    require_right('projects.read');
    require_right('projects.write');
    if (($from = request_integer('ticket')) !== null) {
        if (!can_see_ticket($from)) {
            refuse(404, 'Ticket not found.');
        }
        $facts = ticket_facts($pdo, $from) ?? refuse(404, 'Ticket not found.');
        $first = ticket_conversation($pdo, $from, false)[0]['body_text'] ?? '';
        $ticket = ['ticket_id' => $from, 'number' => $facts['number'], 'subject' => $facts['subject']];
        $prefill = ['title' => mb_substr((string) $facts['subject'], 0, 200), 'description' => mb_substr((string) $first, 0, 20000), 'kind' => 'story', 'priority' => (string) $facts['priority'],
            'business_process_id' => $prefill['business_process_id'] ?? $facts['business_process_id']] + $prefill;
    }
}
$screen = $cur === null ? 'backlog-item-add' : 'backlog-item-edit';
log_screen_view($pdo, $screen);
$sprints = find_sprints($pdo);
$processes = find_business_processes($pdo);
if (wants_json()) {
    respond_screen(['backlog_item' => $cur === null ? null : present_backlog_item($cur), 'ticket' => $ticket, 'prefill' => $cur === null ? $prefill : null, 'kinds' => array_keys(BACKLOG_KINDS), 'priorities' => array_keys(PRIORITY_COLORS),
        'sprints' => array_map('present_sprint', $sprints)]);
}
render_screen($cur === null ? 'New backlog item' : 'Change ' . $cur['number'], view('projects/item-form.php', ['cur' => $cur, 'ticket' => $ticket, 'prefill' => $prefill, 'sprints' => $sprints, 'processes' => $processes, 'here' => here_url()]),
    ['activeNav' => 'backlog', 'screen' => $screen, 'entity' => 'backlog_item', 'recordId' => $id === null ? '' : (string) $id]);
