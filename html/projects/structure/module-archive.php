<?php
declare(strict_types=1);
/** Actions `project_module_archive` / `project_module_restore` (by `restore` = yes; logs `project_module.archive` / `.restore`; projects.approve): out of its project — its business processes keep it and show as not placed — or back in. */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
hd_handler_begin();
require_right('projects.read');
require_right('projects.approve');
$pdo = db();
$id = request_integer('module') ?? refuse(422, 'Say which module.');
$m = find_project_module($pdo, $id) ?? refuse(404, 'Module not found.');
$restore = hd_yes('restore', false);
if ($restore === ($m['archived_at'] === null)) {
    refuse(422, $m['name'] . ($restore ? ' is in its project already.' : ' is already out of its project.'));
}
hd_guard($pdo, static function () use ($pdo, $id, $m, $restore): void {
    $pdo->beginTransaction();
    archive_project_module($pdo, $id, $restore);
    log_activity($pdo, $restore ? 'project_module.restore' : 'project_module.archive', 'project_module', $id, ['after' => ['name' => $m['name'], 'project_id' => $m['project_id']]]);
    $pdo->commit();
});
hd_done(($restore ? 'Restored ' : 'Archived ') . $m['name'], $id, hd_land(return_path('/projects/structure/' . ($restore ? '?archived=yes' : '')), $restore ? 'restored' : 'archived'), 'projectStructureChanged', ['module_id' => $id]);
