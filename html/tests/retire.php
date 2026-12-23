<?php
declare(strict_types=1);
/** Action `test_case_retire` (log `test_case.retire`; tests.manage): out of use — it keeps its steps and its tickets, and can no longer be changed or chosen. */
require_once dirname(__DIR__, 2) . '/app/features/tests/handler.php';
hd_handler_begin();
require_human();
require_right('tests.manage');
$pdo = db();
$t = test_case_from_request($pdo);
hd_guard($pdo, static function () use ($pdo, $t): void {
    $pdo->beginTransaction();
    retire_test_case($pdo, $t['test_case_id'], (int) current_member_id());
    test_log($pdo, $t, 'test_case.retire', ['before' => ['state' => $t['state']], 'after' => ['state' => 'retired', 'number' => $t['number']]]);
    $pdo->commit();
});
hd_done('Retired ' . $t['number'], $t['test_case_id'], hd_land('/tests/' . $t['test_case_id'], 'retired'), 'testCaseChanged', ['test_case_id' => $t['test_case_id']]);
