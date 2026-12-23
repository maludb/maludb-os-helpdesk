<?php
declare(strict_types=1);
/** Action `test_case_ready` (log `test_case.ready`; tests.manage): a draft with at least one step becomes ready — it can be chosen on a ticket. */
require_once dirname(__DIR__, 2) . '/app/features/tests/handler.php';
hd_handler_begin();
require_human();
require_right('tests.manage');
$pdo = db();
$t = test_case_from_request($pdo);
hd_guard($pdo, static function () use ($pdo, $t): void {
    $pdo->beginTransaction();
    ready_test_case($pdo, $t['test_case_id'], (int) current_member_id());
    test_log($pdo, $t, 'test_case.ready', ['before' => ['state' => $t['state']], 'after' => ['state' => 'ready', 'number' => $t['number'], 'version' => $t['version']]]);
    $pdo->commit();
});
hd_done($t['number'] . ' is ready', $t['test_case_id'], hd_land('/tests/' . $t['test_case_id'], 'ready'), 'testCaseChanged', ['test_case_id' => $t['test_case_id']]);
