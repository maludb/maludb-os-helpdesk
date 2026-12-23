<?php
declare(strict_types=1);
/**
 * Actions `test_case_create` / `test_case_update` (by the presence of `test_case`; logs `test_case.create` / `test_case.update`, before/after of the changed fields).
 * Create: tests.write — a draft owned by the caller. Update: a draft by its owner or tests.manage; a ready one by tests.manage; a retired one by nobody.
 * title; module (an application's key) or the source of a screen (source_app, source_url, source_title); business_process; objective; preconditions. A field left out stays.
 */
require_once dirname(__DIR__, 2) . '/app/features/tests/handler.php';
hd_handler_begin();
$pdo = db();
$me = (int) current_member_id();
$id = request_integer('test_case') ?? request_integer('test_case_id');
$cur = null;
if ($id !== null) {
    $cur = editable_test_case($pdo);
} else {
    require_right('tests.write');
}
$errors = [];
$title = req_has('title') ? trim((string) preg_replace('/\s+/u', ' ', (string) req_val('title'))) : (string) ($cur['title'] ?? '');
if ($title === '' || mb_strlen($title) > 200) {
    $errors['title'] = 'Give the test case a title of up to 200 characters.';
}
$source = $cur === null || $cur['source_app'] === null ? null : ['app' => $cur['source_app'], 'path' => $cur['source_path'], 'title' => $cur['source_title'], 'url' => $cur['source_url']];
if (req_has('module') || req_has('source_url') || req_has('source_app')) {
    $source = test_case_source_from_request();
    if ($source === false) {
        $errors[req_has('source_url') && (string) req_val('source_url') !== '' ? 'source_url' : 'module'] = 'That is not one of your applications.';
        $source = null;
    }
}
$process = hd_ref($pdo, req_has('business_process') ? 'business_process' : 'business_process_id', $cur['business_process_id'] ?? null, 'SELECT 1 FROM business_processes WHERE id = :id AND archived_at IS NULL', 'business process', $errors);
$objective = test_words('objective', 4000, 'The objective', $errors, $cur['objective'] ?? null);
$pre = test_words('preconditions', 4000, 'What must be in place', $errors, $cur['preconditions'] ?? null);
if ($errors !== []) {
    hd_refuse_fields($errors);
}
$f = ['title' => $title, 'source' => $source, 'business_process_id' => $process, 'objective' => $objective, 'preconditions' => $pre];
$loggable = static fn (array $t): array => ['title' => $t['title'], 'module' => $t['source_app'], 'screen' => $t['source_path'], 'business_process_id' => $t['business_process_id'],
    'has_objective' => $t['objective'] !== null, 'has_preconditions' => $t['preconditions'] !== null];
$new = hd_guard($pdo, static function () use ($pdo, $me, $id, $cur, $f, $loggable): array {
    $pdo->beginTransaction();
    $newId = save_test_case($pdo, $id, $f, $me);
    $after = find_test_case($pdo, $newId);
    if ($cur === null) {
        test_log($pdo, $after, 'test_case.create', ['after' => ['number' => $after['number'], 'state' => 'draft'] + $loggable($after)]);
    } else {
        $d = hd_diff($loggable($cur), $loggable($after));
        if ($d['after'] !== []) {
            test_log($pdo, $after, 'test_case.update', ['before' => $d['before'], 'after' => $d['after']]);
        }
    }
    $pdo->commit();
    return $after;
});
hd_done(($id === null ? 'Wrote ' : 'Saved ') . $new['number'] . ' — ' . $new['title'], $new['test_case_id'], hd_land(return_path('/tests/' . $new['test_case_id']), 'saved'), 'testCaseChanged', ['test_case_id' => $new['test_case_id'], 'number' => $new['number']]);
