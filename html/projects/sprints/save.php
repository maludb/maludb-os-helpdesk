<?php
declare(strict_types=1);
/**
 * Action `sprint_save` (log `sprint.save`; projects.approve): add a sprint, or change one (`sprint`). name, goal, starts_on, ends_on (days, as 2027-01-15),
 * state (planned | active | closed — one sprint is active at a time). A field left out stays.
 */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
hd_handler_begin();
require_right('projects.read');
require_right('projects.approve');
$pdo = db();
$id = request_integer('sprint') ?? request_integer('sprint_id');
$cur = $id === null ? null : (find_sprint($pdo, $id) ?? refuse(404, 'Sprint not found.'));
$errors = [];
$name = req_has('name') ? trim((string) preg_replace('/\s+/u', ' ', (string) req_val('name'))) : (string) ($cur['name'] ?? '');
if ($name === '' || mb_strlen($name) > 120) {
    $errors['name'] = 'Give the sprint a name of up to 120 characters.';
}
$goal = project_words('goal', 2000, 'The goal', $errors, $cur['goal'] ?? null);
$starts = project_day('starts_on', 'The first day', $errors, $cur['starts_on'] ?? null);
$ends = project_day('ends_on', 'The last day', $errors, $cur['ends_on'] ?? null);
if ($starts !== null && $ends !== null && $ends < $starts) {
    $errors['ends_on'] = 'The last day is on or after the first day.';
}
$state = req_has('state') && (string) req_val('state') !== '' ? (string) req_val('state') : (string) ($cur['state'] ?? 'planned');
if (!isset(SPRINT_STATES[$state])) {
    $errors['state'] = 'The state is planned, active or closed.';
}
if ($errors !== []) {
    hd_refuse_fields($errors);
}
$f = ['name' => $name, 'goal' => $goal, 'starts_on' => $starts, 'ends_on' => $ends, 'state' => $state];
$newId = hd_guard($pdo, static function () use ($pdo, $id, $cur, $f): int {
    $pdo->beginTransaction();
    $newId = save_sprint($pdo, $id, $f, (int) current_member_id());
    $d = hd_diff($cur === null ? [] : array_intersect_key($cur, $f), $f);
    if ($d['after'] !== []) {
        log_activity($pdo, 'sprint.save', 'sprint', $newId, ['before' => $cur === null ? null : $d['before'], 'after' => $d['after']]);
    }
    $pdo->commit();
    return $newId;
});
hd_done(($id === null ? 'Added ' : 'Saved ') . $name, $newId, hd_land(return_path('/projects/sprints/'), 'saved'), 'sprintChanged', ['sprint_id' => $newId]);
