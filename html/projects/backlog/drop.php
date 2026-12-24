<?php
declare(strict_types=1);
/** Action `backlog_item_drop` (log `backlog_item.drop`; projects.approve): out of the backlog — it keeps its artifacts and its record, and can no longer be changed. note. */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
hd_handler_begin();
$pdo = db();
$b = backlog_item_from_request($pdo);
require_right('projects.approve');
$errors = [];
$note = project_words('note', 4000, 'The note', $errors);
if ($errors !== []) {
    hd_refuse_fields($errors);
}
hd_guard($pdo, static function () use ($pdo, $b, $note): void {
    $pdo->beginTransaction();
    $from = drop_backlog_item($pdo, $b['backlog_item_id'], $note, (int) current_member_id());
    backlog_log($pdo, $b, 'backlog_item.drop', ['before' => ['state' => $from], 'after' => ['state' => 'dropped', 'number' => $b['number']]]);
    $pdo->commit();
});
hd_done('Dropped ' . $b['number'], $b['backlog_item_id'], hd_land('/projects/backlog/' . $b['backlog_item_id'], 'dropped'), 'backlogItemChanged', ['backlog_item_id' => $b['backlog_item_id'], 'state' => 'dropped']);
