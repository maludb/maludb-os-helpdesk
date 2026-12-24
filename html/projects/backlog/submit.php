<?php
declare(strict_types=1);
/** Action `backlog_item_submit` (log `backlog_item.submit`; projects.write): a draft with its build prompt goes for approval; from here its artifacts are locked. note (for the approver). */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
hd_handler_begin();
$pdo = db();
$b = backlog_item_from_request($pdo);
require_right('projects.write');
$errors = [];
$note = project_words('note', 4000, 'The note', $errors);
if ($errors !== []) {
    hd_refuse_fields($errors);
}
$sha = hd_guard($pdo, static function () use ($pdo, $b, $note): ?string {
    $pdo->beginTransaction();
    $sha = submit_backlog_item($pdo, $b['backlog_item_id'], $note, (int) current_member_id());
    backlog_log($pdo, $b, 'backlog_item.submit', ['before' => ['state' => $b['state']], 'after' => ['state' => 'awaiting_approval', 'number' => $b['number'], 'prompt_sha256' => $sha]]);
    $pdo->commit();
    return $sha;
});
hd_done('Submitted ' . $b['number'] . ' for approval', $b['backlog_item_id'], hd_land('/projects/backlog/' . $b['backlog_item_id'], 'submitted'), 'backlogItemChanged', ['backlog_item_id' => $b['backlog_item_id'], 'state' => 'awaiting_approval']);
