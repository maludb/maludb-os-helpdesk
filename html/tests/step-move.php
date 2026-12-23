<?php
declare(strict_types=1);
/** Action `test_case_step_move` (log `test_case.step_move`): move a step one place `up` or `down`. */
require_once dirname(__DIR__, 2) . '/app/features/tests/handler.php';
hd_handler_begin();
$pdo = db();
$t = editable_test_case($pdo);
$stepId = request_integer('step') ?? refuse(422, 'Say which step.');
$direction = (string) req_val('direction');
if (!in_array($direction, ['up', 'down'], true)) {
    refuse(422, 'Move a step up or down.');
}
[$from, $to] = hd_guard($pdo, static function () use ($pdo, $t, $stepId, $direction): array {
    $pdo->beginTransaction();
    $r = move_test_step($pdo, $t['test_case_id'], $stepId, $direction);
    if ($r[0] !== $r[1]) {
        test_log($pdo, $t, 'test_case.step_move', ['before' => ['step' => $r[0]], 'after' => ['step' => $r[1]]]);
    }
    $pdo->commit();
    return $r;
});
hd_done($from === $to ? 'Step ' . $from . ' is already at the ' . ($direction === 'up' ? 'top' : 'bottom') : 'Moved step ' . $from . ' to ' . $to, $t['test_case_id'], hd_land('/tests/' . $t['test_case_id'], $from === $to ? null : 'moved', 'test-case-steps'), 'testCaseChanged', ['test_case_id' => $t['test_case_id'], 'from' => $from, 'to' => $to]);
