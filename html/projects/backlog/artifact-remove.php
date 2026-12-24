<?php
declare(strict_types=1);
/** Action `backlog_artifact_remove` (log `backlog_item.artifact_remove`; projects.write; a draft): take an artifact off a backlog item. */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
hd_handler_begin();
$pdo = db();
$b = draft_backlog_item($pdo);
$artifactId = request_integer('artifact') ?? refuse(422, 'Say which artifact.');
$gone = hd_guard($pdo, static function () use ($pdo, $b, $artifactId): array {
    $pdo->beginTransaction();
    $gone = remove_backlog_artifact($pdo, $b['backlog_item_id'], $artifactId);
    backlog_log($pdo, $b, 'backlog_item.artifact_remove', ['before' => ['artifact_id' => $artifactId, 'kind' => $gone['kind'], 'title' => $gone['title']], 'after' => ['number' => $b['number']]]);
    $pdo->commit();
    return $gone;
});
hd_done('Removed the ' . strtolower(ARTIFACT_KINDS[$gone['kind']]) . ' of ' . $b['number'], $b['backlog_item_id'], hd_land('/projects/backlog/' . $b['backlog_item_id'], 'removed', 'backlog-item-artifacts'), 'backlogItemChanged', ['backlog_item_id' => $b['backlog_item_id']]);
