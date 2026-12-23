<?php
declare(strict_types=1);
/** Action `test_case_step_remove` (log `test_case.step_remove`): take a step out; the ones after it move up. */
require_once dirname(__DIR__, 2) . '/app/features/tests/handler.php';
hd_handler_begin();
$pdo = db();
$t = editable_test_case($pdo);
$stepId = request_integer('step') ?? refuse(422, 'Say which step.');
$gone = hd_guard($pdo, static function () use ($pdo, $t, $stepId): array {
    $pdo->beginTransaction();
    $gone = remove_test_step($pdo, $t['test_case_id'], $stepId);
    test_log($pdo, $t, 'test_case.step_remove', ['before' => ['step' => (int) $gone['position']], 'after' => ['version' => find_test_case($pdo, $t['test_case_id'])['version']]]);
    $pdo->commit();
    return $gone;
});
hd_done('Removed step ' . (int) $gone['position'] . ' of ' . $t['number'], $t['test_case_id'], hd_land('/tests/' . $t['test_case_id'], 'removed', 'test-case-steps'), 'testCaseChanged', ['test_case_id' => $t['test_case_id']]);
