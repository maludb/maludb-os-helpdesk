<?php
declare(strict_types=1);
/** Actions `project_archive` / `project_restore` (by `restore` = yes; logs `project.archive` / `.restore`; projects.approve): out of the lists with its modules — they stay as they are and come back with it — or back in. */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
hd_handler_begin();
require_right('projects.read');
require_right('projects.approve');
$pdo = db();
$id = request_integer('project') ?? refuse(422, 'Say which project.');
$p = find_project($pdo, $id) ?? refuse(404, 'Project not found.');
$restore = hd_yes('restore', false);
if ($restore === ($p['archived_at'] === null)) {
    refuse(422, $p['name'] . ($restore ? ' is in the list already.' : ' is already out of the list.'));
}
hd_guard($pdo, static function () use ($pdo, $id, $p, $restore): void {
    $pdo->beginTransaction();
    archive_project($pdo, $id, $restore);
    log_activity($pdo, $restore ? 'project.restore' : 'project.archive', 'project', $id, ['after' => ['name' => $p['name']]]);
    $pdo->commit();
});
hd_done(($restore ? 'Restored ' : 'Archived ') . $p['name'], $id, hd_land(return_path('/projects/structure/' . ($restore ? '?archived=yes' : '')), $restore ? 'restored' : 'archived'), 'projectStructureChanged', ['project_id' => $id]);
