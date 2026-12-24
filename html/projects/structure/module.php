<?php
declare(strict_types=1);
/**
 * Action `project_module_save` (log `project_module.save`; projects.approve): add a module to a project, or rename or move one (`module`).
 * project; name; application (the catalog key of the application the module is, or empty). A field left out stays.
 */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
hd_handler_begin();
require_right('projects.read');
require_right('projects.approve');
$pdo = db();
$id = request_integer('module') ?? request_integer('module_id');
$cur = $id === null ? null : (find_project_module($pdo, $id) ?? refuse(404, 'Module not found.'));
$errors = [];
$project = hd_ref($pdo, 'project', $cur['project_id'] ?? null, 'SELECT 1 FROM projects WHERE id = :id AND archived_at IS NULL', 'project', $errors);
if ($project === null && !isset($errors['project'])) {
    $errors['project'] = 'Say which project the module belongs to.';
}
$name = req_has('name') ? trim((string) preg_replace('/\s+/u', ' ', (string) req_val('name'))) : (string) ($cur['name'] ?? '');
if ($name === '' || mb_strlen($name) > 120) {
    $errors['name'] = 'Give the module a name of up to 120 characters.';
}
$app = $cur['app_key'] ?? null;
if (req_has('application')) {
    $app = trim((string) req_val('application'));
    if ($app === '') {
        $app = null;
    } elseif (!preg_match('/^[a-z][a-z0-9_]{0,39}$/', $app) || (test_case_modules() !== [] && !isset(test_case_modules()[$app]) && $app !== ($cur['app_key'] ?? null))) {
        $errors['application'] = 'That is not one of your applications.';
    }
}
if ($errors !== []) {
    hd_refuse_fields($errors);
}
$newId = hd_guard($pdo, static function () use ($pdo, $id, $cur, $project, $name, $app): int {
    $pdo->beginTransaction();
    $newId = save_project_module($pdo, $id, (int) $project, $name, $app, (int) current_member_id());
    $d = hd_diff($cur === null ? [] : ['project_id' => $cur['project_id'], 'name' => $cur['name'], 'application' => $cur['app_key']], ['project_id' => $project, 'name' => $name, 'application' => $app]);
    if ($d['after'] !== []) {
        log_activity($pdo, 'project_module.save', 'project_module', $newId, ['before' => $cur === null ? null : $d['before'], 'after' => $d['after']]);
    }
    $pdo->commit();
    return $newId;
});
hd_done(($id === null ? 'Added ' : 'Saved ') . $name, $newId, hd_land(return_path('/projects/structure/'), 'saved', 'project-module-' . $newId), 'projectStructureChanged', ['module_id' => $newId, 'project_id' => $project]);
