<?php
declare(strict_types=1);
/** Action `test_case_step_save` (log `test_case.step_save`): add a step at the end, or change one (`step`). action = what to do; expected = what should happen. Changing a ready test case's steps makes its next version. */
require_once dirname(__DIR__, 2) . '/app/features/tests/handler.php';
hd_handler_begin();
$pdo = db();
$t = editable_test_case($pdo);
$stepId = request_integer('step');
$errors = [];
$action = trim((string) req_val('action'));
if ($action === '' || mb_strlen($action) > 2000) {
    $errors['action'] = 'Say what to do in the step (up to 2,000 characters).';
}
$expected = test_words('expected', 2000, 'What should happen', $errors);
if ($errors !== []) {
    hd_refuse_fields($errors);
}
$r = hd_guard($pdo, static function () use ($pdo, $t, $stepId, $action, $expected): array {
    $pdo->beginTransaction();
    $sid = save_test_step($pdo, $t['test_case_id'], $stepId, $action, $expected);
    $after = find_test_case($pdo, $t['test_case_id']);
    $pos = (int) $pdo->query('SELECT position FROM test_case_steps WHERE id = ' . $sid)->fetchColumn();
    test_log($pdo, $t, 'test_case.step_save', ['after' => ['step' => $pos, 'added' => $stepId === null, 'version' => $after['version']]]);
    $pdo->commit();
    return ['step_id' => $sid, 'position' => $pos, 'version' => $after['version']];
});
hd_done(($stepId === null ? 'Added step ' : 'Changed step ') . $r['position'] . ' of ' . $t['number'], $t['test_case_id'], hd_land('/tests/' . $t['test_case_id'], 'step', 'test-case-steps'), 'testCaseChanged', $r + ['test_case_id' => $t['test_case_id']]);
