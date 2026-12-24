<?php
declare(strict_types=1);
/** /settings/processes/ — the list of business processes that tickets and test cases choose from (screen `business-processes`; tests.manage — a Lead keeps it; params archived). */
require_once dirname(__DIR__, 3) . '/app/features/tests/handler.php';
require_right('tests.manage');
require_human();
$pdo = db();
$withArchived = request_string('archived') === 'yes';
$rows = find_business_processes($pdo, $withArchived);
log_screen_view($pdo, 'business-processes');
if (wants_json()) {
    respond_screen(['business_processes' => array_map('present_business_process', $rows), 'with_archived' => $withArchived]);
}
render_screen('Business processes', view('processes/page.php', ['rows' => $rows, 'withArchived' => $withArchived, 'here' => here_url(),
    'notice' => hd_notice($_GET['notice'] ?? null, ['saved' => ['success', 'Saved.'], 'archived' => ['success', 'Taken out of the list. What already names it keeps it.'], 'restored' => ['success', 'Back in the list.']])]),
    ['activeNav' => 'structure', 'screen' => 'business-processes', 'entity' => 'business_process']);
