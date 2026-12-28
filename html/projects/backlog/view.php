<?php
declare(strict_types=1);
/** /projects/backlog/{id} — one backlog item (screen `backlog-item-view`; projects.read, or anyone who may see the ticket it came from — read only): the ticket it came from, its artifacts with the build prompt first, the approval, and the record of what was decided. */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
$pdo = db();
$b = backlog_item_from_request($pdo);
require_human();
$artifacts = find_backlog_artifacts($pdo, $b['backlog_item_id']);
$decisions = find_backlog_decisions($pdo, $b['backlog_item_id']);
$may = backlog_may($b);
log_activity($pdo, 'screen.view', null, null, ['screen' => 'backlog-item-view', 'after' => ['backlog_item_id' => $b['backlog_item_id']]]);
if (wants_json()) {
    respond_screen(['backlog_item' => present_backlog_item($b), 'artifacts' => array_map('present_backlog_artifact', $artifacts), 'decisions' => array_map('present_backlog_decision', $decisions), 'may' => $may]);
}
render_screen($b['number'] . ' ' . $b['title'], view('projects/item.php', ['b' => $b, 'artifacts' => $artifacts, 'decisions' => $decisions, 'may' => $may, 'canList' => has_right('projects.read'), 'questions' => has_right('projects.read') ? find_questions($pdo, ['item' => $b['backlog_item_id'], 'state' => 'all'], 50) : [], 'canAsk' => has_right('projects.read') && has_right('projects.write'), 'sprints' => find_sprints($pdo), 'tz' => member_timezone(), 'here' => here_url(),
    'notice' => hd_notice($_GET['notice'] ?? null, ['saved' => ['success', 'Saved.'], 'artifact' => ['success', 'The artifact was saved.'], 'removed' => ['success', 'The artifact was removed.'],
        'submitted' => ['success', 'Submitted. A lead approves the build prompt or sends it back.'], 'approved' => ['success', 'Approved: the build prompt may be run as it stands.'],
        'sent_back' => ['success', 'Sent back: it is a draft again and can be changed.'], 'taken_back' => ['success', 'Taken back: it is a draft again.'], 'dropped' => ['success', 'The backlog item was dropped.']])]),
    ['activeNav' => 'backlog', 'screen' => 'backlog-item-view', 'entity' => 'backlog_item', 'recordId' => (string) $b['backlog_item_id']]);
