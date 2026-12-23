<?php
declare(strict_types=1);
/**
 * /tests/ — the test cases (screen `test-cases`; tests.read; params q, module, process, state = draft | ready | retired | all, mine, and — from an application's
 * Helpdesk menu — source_app, source_url, source_title: the test cases of that screen). Other people's drafts are not listed. 50 a page.
 */
require_once dirname(__DIR__, 2) . '/app/features/tests/handler.php';
require_right('tests.read');
require_human();
$pdo = db();
$source = ticket_source_from_request($_GET);
if ($source === false) {
    refuse(422, 'That page is not one of your applications.');
}
$filters = ['q' => mb_substr(request_string('q'), 0, 80), 'app' => $source['app'] ?? (preg_match('/^[a-z][a-z0-9_]{0,39}$/', request_string('module')) ? request_string('module') : ''),
            'process' => request_integer('process'), 'state' => in_array(request_string('state'), ['draft', 'ready', 'retired', 'all'], true) ? request_string('state') : '',
            'mine' => request_string('mine') === 'yes', 'source_path' => $source['path'] ?? ''];
$page = max(1, request_integer('page') ?? 1);
$rows = find_test_cases($pdo, $filters, 51, ($page - 1) * 50);
$more = count($rows) > 50;
$rows = array_slice($rows, 0, 50);
log_screen_view($pdo, 'test-cases');
if (wants_json()) {
    respond_screen(['filters' => ['q' => $filters['q'], 'module' => $filters['app'], 'process' => $filters['process'], 'state' => $filters['state'], 'mine' => $filters['mine']], 'source' => present_source($source),
        'page' => $page, 'more' => $more, 'test_cases' => array_map('present_test_case', $rows), 'can_write' => has_right('tests.write')]);
}
$query = array_filter(['q' => $filters['q'], 'module' => $source === null ? $filters['app'] : '', 'process' => $filters['process'], 'state' => $filters['state'], 'mine' => $filters['mine'] ? 'yes' : ''], static fn ($v): bool => $v !== '' && $v !== null);
if ($source !== null) {
    parse_str(source_query($source), $sq);
    $query += $sq;
}
render_screen('Test cases', view('tests/list.php', ['rows' => $rows, 'filters' => $filters, 'source' => $source, 'apps' => find_test_case_apps($pdo), 'processes' => find_business_processes($pdo), 'page' => $page, 'more' => $more,
    'query' => $query, 'canWrite' => has_right('tests.write'), 'canManage' => can_manage_tests(), 'here' => here_url(), 'notice' => hd_notice($_GET['notice'] ?? null, ['retired' => ['success', 'The test case was retired.']])]),
    ['activeNav' => 'tests', 'screen' => 'test-cases', 'entity' => 'test_case']);
