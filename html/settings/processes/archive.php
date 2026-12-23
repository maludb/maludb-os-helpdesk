<?php
declare(strict_types=1);
/** Actions `business_process_archive` / `business_process_restore` (by `restore` = yes; logs `business_process.archive` / `.restore`; tests.manage): out of the list with the processes under it — what already names it keeps it — or back in. */
require_once dirname(__DIR__, 3) . '/app/features/tests/handler.php';
hd_handler_begin();
require_right('tests.manage');
$pdo = db();
$id = request_integer('business_process') ?? refuse(422, 'Say which business process.');
$p = find_business_process($pdo, $id) ?? refuse(404, 'Business process not found.');
$restore = hd_yes('restore', false);
if ($restore === ($p['archived_at'] === null)) {
    refuse(422, $p['name'] . ($restore ? ' is in the list already.' : ' is already out of the list.'));
}
hd_guard($pdo, static function () use ($pdo, $id, $p, $restore): void {
    $pdo->beginTransaction();
    if ($restore) {
        restore_business_process($pdo, $id);
        log_activity($pdo, 'business_process.restore', 'business_process', $id, ['after' => ['name' => $p['name']]]);
    } else {
        $n = archive_business_process($pdo, $id);
        log_activity($pdo, 'business_process.archive', 'business_process', $id, ['after' => ['name' => $p['name'], 'archived' => $n]]);
    }
    $pdo->commit();
});
hd_done(($restore ? 'Restored ' : 'Archived ') . $p['name'], $id, hd_land(return_path('/settings/processes/' . ($restore ? '?archived=yes' : '')), $restore ? 'restored' : 'archived'), 'businessProcessChanged');
