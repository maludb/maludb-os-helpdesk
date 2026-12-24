<?php
declare(strict_types=1);
/**
 * Action `backlog_item_send_back` (log `backlog_item.send_back`): the item is a draft again and can be changed; an approval it had no longer stands.
 * projects.approve sends back an item that is waiting or approved, and says why (**note**). The person who submitted an item may take it back while it waits (projects.write; note optional).
 */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
hd_handler_begin();
$pdo = db();
$b = backlog_item_from_request($pdo);
$me = (int) current_member_id();
$approver = has_right('projects.approve');
if (!$approver && !(has_right('projects.write') && $b['submitted_by'] === $me && $b['state'] === 'awaiting_approval')) {
    require_right('projects.approve');
}
$takeBack = !$approver || ($b['submitted_by'] === $me && $b['state'] === 'awaiting_approval' && (string) req_val('note') === '');
$errors = [];
$note = project_words('note', 4000, 'The reason', $errors);
if (!$takeBack && $note === null && !isset($errors['note'])) {
    $errors['note'] = 'Say why it is sent back, so it can be put right.';
}
if ($errors !== []) {
    hd_refuse_fields($errors);
}
$decision = $takeBack ? 'taken_back' : 'sent_back';
hd_guard($pdo, static function () use ($pdo, $b, $decision, $note, $me): void {
    $pdo->beginTransaction();
    $from = return_backlog_item($pdo, $b['backlog_item_id'], $decision, $note, $me);
    backlog_log($pdo, $b, 'backlog_item.send_back', ['before' => ['state' => $from], 'after' => ['state' => 'draft', 'number' => $b['number'], 'decision' => $decision, 'has_note' => $note !== null]]);
    $pdo->commit();
});
hd_done(($takeBack ? 'Took back ' : 'Sent back ') . $b['number'], $b['backlog_item_id'], hd_land(return_path('/projects/backlog/' . $b['backlog_item_id']), $decision), 'backlogItemChanged', ['backlog_item_id' => $b['backlog_item_id'], 'state' => 'draft']);
