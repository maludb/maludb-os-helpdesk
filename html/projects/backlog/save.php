<?php
declare(strict_types=1);
/**
 * Actions `backlog_item_create` / `backlog_item_update` (by the presence of `backlog_item`; logs `backlog_item.create` / `backlog_item.update`, before/after of the changed fields; projects.write).
 * title, description, kind (story | defect | task), priority, sprint, business_process (the process it changes — db/025; empty leaves the ticket's process to count), and — on create — ticket (the ticket it comes from; it is put on the backlog). A field left out stays.
 * The title, the description and the kind change only while the item is a draft; the priority and the sprint until it is done or dropped.
 */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
hd_handler_begin();
$pdo = db();
$me = (int) current_member_id();
$id = request_integer('backlog_item') ?? request_integer('backlog_item_id');
$cur = null;
if ($id !== null) {
    $cur = backlog_item_from_request($pdo);
}
require_right('projects.read');
require_right('projects.write');
$errors = [];
$title = req_has('title') ? trim((string) preg_replace('/\s+/u', ' ', (string) req_val('title'))) : (string) ($cur['title'] ?? '');
if ($title === '' || mb_strlen($title) > 200) {
    $errors['title'] = 'Give the backlog item a title of up to 200 characters.';
}
$description = project_words('description', 20000, 'The description', $errors, $cur['description'] ?? null);
$kind = req_has('kind') && (string) req_val('kind') !== '' ? (string) req_val('kind') : (string) ($cur['kind'] ?? 'story');
if (!isset(BACKLOG_KINDS[$kind])) {
    $errors['kind'] = 'The kind is story, defect or task.';
}
$priority = req_has('priority') && (string) req_val('priority') !== '' ? (string) req_val('priority') : (string) ($cur['priority'] ?? 'normal');
if (!isset(PRIORITY_COLORS[$priority])) {
    $errors['priority'] = 'The priority is low, normal, high or urgent.';
}
$sprint = hd_ref($pdo, req_has('sprint') ? 'sprint' : 'sprint_id', $cur['sprint_id'] ?? null, 'SELECT 1 FROM sprints WHERE id = :id' . ($cur === null ? " AND state <> 'closed'" : " AND (state <> 'closed' OR id = " . (int) ($cur['sprint_id'] ?? 0) . ')'), 'sprint', $errors);
$process = hd_ref($pdo, 'business_process', $cur['business_process_id'] ?? null, 'SELECT 1 FROM business_processes WHERE id = :id AND (archived_at IS NULL OR id = ' . (int) ($cur['business_process_id'] ?? 0) . ')', 'business process', $errors);
$ticket = null;
if ($cur === null && ($ticket = request_integer('ticket')) !== null && !can_see_ticket($ticket)) {
    $errors['ticket'] = 'That ticket is not here.';
}
if ($cur !== null) {
    if (in_array($cur['state'], ['done', 'dropped'], true)) {
        refuse(422, backlog_locked_words($cur));
    }
    if ($cur['state'] !== 'draft' && ($title !== $cur['title'] || $description !== $cur['description'] || $kind !== $cur['kind'])) {
        refuse(422, backlog_locked_words($cur));
    }
}
if ($errors !== []) {
    hd_refuse_fields($errors);
}
$f = ['title' => $title, 'description' => $description, 'kind' => $kind, 'priority' => $priority, 'sprint_id' => $sprint, 'business_process_id' => $process, 'ticket_id' => $ticket];
$loggable = static fn (array $b): array => ['title' => $b['title'], 'has_description' => $b['description'] !== null, 'kind' => $b['kind'], 'priority' => $b['priority'], 'sprint_id' => $b['sprint_id'], 'business_process_id' => $b['business_process_id']];
$new = hd_guard($pdo, static function () use ($pdo, $me, $id, $cur, $f, $loggable): array {
    $pdo->beginTransaction();
    if ($cur !== null && $cur['state'] !== 'draft' && lock_backlog_item($pdo, $id) !== $cur['state']) {
        throw new DomainException('It changed while you were looking. Open it again.');
    }
    $newId = save_backlog_item($pdo, $id, $f, $me);
    $after = find_backlog_item($pdo, $newId);
    if ($cur === null) {
        backlog_log($pdo, $after, 'backlog_item.create', ['ticket_id' => $f['ticket_id'], 'after' => ['number' => $after['number'], 'state' => 'draft', 'ticket_id' => $f['ticket_id']] + $loggable($after)]);
    } else {
        $d = hd_diff($loggable($cur), $loggable($after));
        if ($d['after'] !== []) {
            backlog_log($pdo, $after, 'backlog_item.update', ['before' => $d['before'], 'after' => $d['after']]);
        }
    }
    $pdo->commit();
    return $after;
});
hd_done(($id === null ? 'Added ' : 'Saved ') . $new['number'] . ' — ' . $new['title'], $new['backlog_item_id'], hd_land(return_path('/projects/backlog/' . $new['backlog_item_id']), 'saved'), 'backlogItemChanged',
    ['backlog_item_id' => $new['backlog_item_id'], 'number' => $new['number']]);
