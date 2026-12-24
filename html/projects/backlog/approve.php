<?php
declare(strict_types=1);
/**
 * Action `backlog_item_approve` (log `backlog_item.approve`; projects.approve; a person, never an agent): the build prompt of an item that is waiting, exactly as it stands,
 * may be run. The decision is kept with the words of the prompt. note.
 */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
hd_handler_begin();
require_human();
$pdo = db();
$b = backlog_item_from_request($pdo);
require_right('projects.approve');
$errors = [];
$note = project_words('note', 4000, 'The note', $errors);
if ($errors !== []) {
    hd_refuse_fields($errors);
}
$sha = hd_guard($pdo, static function () use ($pdo, $b, $note): ?string {
    $pdo->beginTransaction();
    $sha = approve_backlog_item($pdo, $b['backlog_item_id'], $note, (int) current_member_id());
    backlog_log($pdo, $b, 'backlog_item.approve', ['before' => ['state' => $b['state']], 'after' => ['state' => 'approved', 'number' => $b['number'], 'prompt_sha256' => $sha]]);
    $pdo->commit();
    return $sha;
});
hd_done('Approved the build prompt of ' . $b['number'], $b['backlog_item_id'], hd_land(return_path('/projects/backlog/' . $b['backlog_item_id']), 'approved'), 'backlogItemChanged', ['backlog_item_id' => $b['backlog_item_id'], 'state' => 'approved']);
