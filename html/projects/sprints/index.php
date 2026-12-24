<?php
declare(strict_types=1);
/** /projects/sprints/ — the sprints (screen `sprints`; projects.read; params closed = yes): the active one, the planned ones, how many backlog items each holds; a lead adds and changes them here. */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
require_right('projects.read');
require_human();
$pdo = db();
$withClosed = request_string('closed') === 'yes';
$rows = find_sprints($pdo, $withClosed);
log_screen_view($pdo, 'sprints');
if (wants_json()) {
    respond_screen(['sprints' => array_map('present_sprint', $rows), 'with_closed' => $withClosed, 'can_manage' => has_right('projects.approve')]);
}
render_screen('Sprints', view('projects/sprints.php', ['rows' => $rows, 'withClosed' => $withClosed, 'manage' => has_right('projects.approve'), 'here' => here_url(),
    'notice' => hd_notice($_GET['notice'] ?? null, ['saved' => ['success', 'Saved.']])]), ['activeNav' => 'sprints', 'screen' => 'sprints', 'entity' => 'sprint']);
