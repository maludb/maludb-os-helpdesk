<?php
declare(strict_types=1);
/**
 * Action `backlog_artifact_save` (log `backlog_item.artifact_save`; projects.write; a draft): add an artifact to a backlog item, or change one (`artifact`).
 * kind (story | acceptance | design | test_plan | build_prompt | other), title, body. An item has one build prompt: it is what is approved.
 */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
hd_handler_begin();
$pdo = db();
$b = draft_backlog_item($pdo);
$artifactId = request_integer('artifact');
$cur = $artifactId === null ? null : (find_backlog_artifact($pdo, $b['backlog_item_id'], $artifactId) ?? refuse(404, 'That artifact is not in this backlog item.'));
$errors = [];
$kind = req_has('kind') && (string) req_val('kind') !== '' ? (string) req_val('kind') : (string) ($cur['kind'] ?? '');
if (!isset(ARTIFACT_KINDS[$kind])) {
    $errors['kind'] = 'Choose what kind of artifact it is.';
}
$title = project_words('title', 200, 'The title', $errors, $cur['title'] ?? null);
$body = project_words('body', 40000, 'The text', $errors, $cur['body'] ?? null);
if ($body === null && !isset($errors['body'])) {
    $errors['body'] = 'Write the text of the artifact.';
}
if ($errors !== []) {
    hd_refuse_fields($errors);
}
$r = hd_guard($pdo, static function () use ($pdo, $b, $artifactId, $cur, $kind, $title, $body): array {
    $pdo->beginTransaction();
    $aid = save_backlog_artifact($pdo, $b['backlog_item_id'], $artifactId, $kind, $title, (string) $body, (int) current_member_id());
    $r = ['artifact_id' => $aid, 'kind' => $kind, 'title' => $title, 'characters' => mb_strlen((string) $body), 'sha256' => hash('sha256', (string) $body)];
    backlog_log($pdo, $b, 'backlog_item.artifact_save', ['before' => $cur === null ? null : ['kind' => $cur['kind'], 'title' => $cur['title'], 'sha256' => hash('sha256', (string) $cur['body'])], 'after' => $r + ['number' => $b['number']]]);
    $pdo->commit();
    return $r;
});
hd_done(($artifactId === null ? 'Added the ' : 'Changed the ') . strtolower(ARTIFACT_KINDS[$kind]) . ' of ' . $b['number'], $b['backlog_item_id'], hd_land('/projects/backlog/' . $b['backlog_item_id'], 'artifact', 'backlog-artifact-' . $r['artifact_id']),
    'backlogItemChanged', ['backlog_item_id' => $b['backlog_item_id'], 'artifact_id' => $r['artifact_id'], 'kind' => $kind]);
