<?php
declare(strict_types=1);
/**
 * /projects/structure/ — the projects, their modules and the business processes of each module, as one tree (screen `project-structure`; projects.read; params archived = yes).
 * A lead (projects.approve) adds, renames and archives projects and modules here; the business processes are kept by tests.manage and placed in a module.
 */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
require_right('projects.read');
require_human();
$pdo = db();
$withArchived = request_string('archived') === 'yes';
$tree = project_structure($pdo, $withArchived);
log_screen_view($pdo, 'project-structure');
if (wants_json()) {
    respond_screen(['projects' => array_map('present_project', $tree['projects']), 'unplaced_business_processes' => array_map('present_business_process', $tree['unplaced']), 'with_archived' => $withArchived,
        'can_manage' => has_right('projects.approve'), 'can_manage_processes' => has_right('tests.manage')]);
}
render_screen('Projects', view('projects/structure.php', $tree + ['withArchived' => $withArchived, 'manage' => has_right('projects.approve'), 'manageProcesses' => has_right('tests.manage'), 'apps' => test_case_modules(),
    'allModules' => find_project_modules($pdo), 'allProcesses' => find_business_processes($pdo), 'openQuestions' => open_question_counts($pdo), 'here' => here_url(), 'notice' => hd_notice($_GET['notice'] ?? null, ['saved' => ['success', 'Saved.'], 'archived' => ['success', 'Taken out of the list. What already names it keeps it.'], 'restored' => ['success', 'Back in the list.']])]),
    ['activeNav' => 'structure', 'screen' => 'project-structure', 'entity' => 'project']);
