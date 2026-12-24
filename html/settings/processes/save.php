<?php
declare(strict_types=1);
/** Action `business_process_save` (log `business_process.save`; tests.manage): add a business process, or rename or move one (`business_process`). name; parent (the process it is under, at any depth — db/024 — or empty for the top); module (db/023: a module of a project, or empty — a process under another is in its parent's module). */
require_once dirname(__DIR__, 3) . '/app/features/tests/handler.php';
hd_handler_begin();
require_right('tests.manage');
$pdo = db();
$id = request_integer('business_process') ?? request_integer('business_process_id');
$cur = $id === null ? null : (find_business_process($pdo, $id) ?? refuse(404, 'Business process not found.'));
$errors = [];
$name = req_has('name') ? trim((string) preg_replace('/\s+/u', ' ', (string) req_val('name'))) : (string) ($cur['name'] ?? '');
if ($name === '' || mb_strlen($name) > 120) {
    $errors['name'] = 'Give the business process a name of up to 120 characters.';
}
$parent = hd_ref($pdo, 'parent', $cur['parent_id'] ?? null, 'SELECT 1 FROM business_processes WHERE id = :id AND archived_at IS NULL', 'parent process', $errors);
$module = hd_ref($pdo, 'module', $cur['module_id'] ?? null, 'SELECT 1 FROM project_modules WHERE id = :id AND archived_at IS NULL', 'module', $errors);
if ($errors !== []) {
    hd_refuse_fields($errors);
}
$newId = hd_guard($pdo, static function () use ($pdo, $id, $cur, $name, $parent, $module): int {
    $pdo->beginTransaction();
    $newId = save_business_process($pdo, $id, $name, $parent, $module, (int) current_member_id());
    $d = hd_diff($cur === null ? [] : ['name' => $cur['name'], 'parent_id' => $cur['parent_id'], 'module_id' => $cur['module_id']], ['name' => $name, 'parent_id' => $parent, 'module_id' => find_business_process($pdo, $newId)['module_id']]);
    if ($d['after'] !== []) {
        log_activity($pdo, 'business_process.save', 'business_process', $newId, ['before' => $cur === null ? null : $d['before'], 'after' => $d['after']]);
    }
    $pdo->commit();
    return $newId;
});
hd_done(($id === null ? 'Added ' : 'Saved ') . $name, $newId, hd_land(return_path('/settings/processes/'), 'saved'), 'businessProcessChanged', ['business_process_id' => $newId]);
