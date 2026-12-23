<?php
declare(strict_types=1);
/**
 * /tests/new (screen `test-case-add`; tests.write; params module, source_app, source_url, source_title, from_ticket) and /tests/{id}/edit (screen `test-case-edit`; a draft: its owner or
 * tests.manage; ready: tests.manage). From an application's Helpdesk menu the module and the screen are filled in; from a ticket its module, screen, business process and subject are.
 */
require_once dirname(__DIR__, 2) . '/app/features/tests/handler.php';
require_login();
require_human();
$pdo = db();
$id = request_integer('id');
$cur = null;
$prefill = ['title' => '', 'business_process_id' => null, 'from_ticket' => null];
if ($id !== null) {
    $cur = editable_test_case($pdo);
    $source = $cur['source_app'] === null ? null : ['app' => $cur['source_app'], 'app_name' => $cur['app_name'], 'url' => $cur['source_url'], 'path' => $cur['source_path'], 'title' => $cur['source_title']];
} else {
    require_right('tests.write');
    $source = test_case_source_from_request();
    if ($source === false) {
        refuse(422, 'That page is not one of your applications, so a test case cannot be written for it.');
    }
    if (($from = request_integer('from_ticket')) !== null && can_see_ticket($from)) {          // a defect found by hand becomes a repeatable check
        $facts = ticket_facts($pdo, $from);
        $source ??= ticket_source($pdo, $from);
        $prefill = ['title' => (string) $facts['subject'], 'business_process_id' => $facts['business_process_id'] ?? null, 'from_ticket' => $from];
    }
}
$screen = $cur === null ? 'test-case-add' : 'test-case-edit';
log_screen_view($pdo, $screen);
if (wants_json()) {
    respond_screen(['test_case' => $cur === null ? null : present_test_case($cur), 'source' => $cur === null ? present_source($source !== null && $source['path'] !== null ? $source : null) : null,
        'module' => $source['app'] ?? null, 'modules' => test_case_modules(), 'business_processes' => array_map('present_business_process', find_business_processes($pdo))]);
}
render_screen($cur === null ? 'New test case' : 'Change ' . $cur['number'], view('tests/form.php', ['cur' => $cur, 'source' => $source, 'modules' => test_case_modules(), 'prefill' => $prefill, 'here' => here_url()]),
    ['activeNav' => 'tests', 'screen' => $screen, 'entity' => 'test_case', 'recordId' => $id === null ? '' : (string) $id]);
