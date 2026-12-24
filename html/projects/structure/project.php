<?php
declare(strict_types=1);
/** Action `project_save` (log `project.save`; projects.approve): add a project, or change one (`project`). name, description. A field left out stays. */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
hd_handler_begin();
require_right('projects.read');
require_right('projects.approve');
$pdo = db();
$id = request_integer('project') ?? request_integer('project_id');
$cur = $id === null ? null : (find_project($pdo, $id) ?? refuse(404, 'Project not found.'));
$errors = [];
$name = req_has('name') ? trim((string) preg_replace('/\s+/u', ' ', (string) req_val('name'))) : (string) ($cur['name'] ?? '');
if ($name === '' || mb_strlen($name) > 120) {
    $errors['name'] = 'Give the project a name of up to 120 characters.';
}
$description = project_words('description', 2000, 'The description', $errors, $cur['description'] ?? null);
if ($errors !== []) {
    hd_refuse_fields($errors);
}
$newId = hd_guard($pdo, static function () use ($pdo, $id, $cur, $name, $description): int {
    $pdo->beginTransaction();
    $newId = save_project($pdo, $id, $name, $description, (int) current_member_id());
    $d = hd_diff($cur === null ? [] : ['name' => $cur['name'], 'description' => $cur['description']], ['name' => $name, 'description' => $description]);
    if ($d['after'] !== []) {
        log_activity($pdo, 'project.save', 'project', $newId, ['before' => $cur === null ? null : $d['before'], 'after' => $d['after']]);
    }
    $pdo->commit();
    return $newId;
});
hd_done(($id === null ? 'Added ' : 'Saved ') . $name, $newId, hd_land(return_path('/projects/structure/'), 'saved', 'project-' . $newId), 'projectStructureChanged', ['project_id' => $newId]);
