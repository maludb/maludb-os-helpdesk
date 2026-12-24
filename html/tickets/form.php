<?php
declare(strict_types=1);
/** /tickets/new (screen `ticket-add`; tickets.create; params requester, queue, category, on_behalf_of, for=backlog) and /tickets/{id}/edit (screen `ticket-edit`; work). */
require_once dirname(__DIR__, 2) . '/app/features/tickets/handler.php';
require_once dirname(__DIR__, 2) . '/app/features/vocabulary/present.php';     // the JSON answer's presenters (it answered 500 without them)
require_once dirname(__DIR__, 2) . '/app/features/fields/present.php';
require_login();
require_human();
$pdo = db();
$id = request_integer('id');
$cur = null;
if ($id !== null) {
    $cur = ticket_load($pdo, $id);
    require_work($cur);
} else {
    require_right('tickets.create');
}
$canOnBehalf = has_right('tickets.view_queue') || has_right('tickets.work');
$categories = array_values(array_filter(find_category_tree($pdo), static fn (array $c): bool => $canOnBehalf || $c['requester_visible']));
$source = $cur === null ? ticket_source_from_request() : ticket_source($pdo, (int) $id);                       // db/017: the screen another application's Helpdesk button was pressed on
if ($source === false) {
    refuse(422, 'That page is not one of your applications, so a ticket cannot be filed from it.');
}
$context = ['test_case_id' => $cur['test_case_id'] ?? null, 'business_process_id' => $cur['business_process_id'] ?? null];
if ($cur === null && ($tcId = request_integer('test_case')) !== null) {                     // "File a ticket about it" on a ready test case: its module, screen and business process come along
    $st = $pdo->prepare("SELECT id, business_process_id, source_app, source_path, source_title, source_url FROM test_cases WHERE id = :id AND state = 'ready'");
    $st->execute(['id' => $tcId]);
    if (($tc = $st->fetch()) !== false) {
        $context = ['test_case_id' => (int) $tc['id'], 'business_process_id' => $tc['business_process_id'] === null ? null : (int) $tc['business_process_id']];
        if ($source === null && $tc['source_url'] !== null) {
            $source = ticket_source_from_request(['source_app' => $tc['source_app'], 'source_url' => $tc['source_url'], 'source_title' => $tc['source_title'] ?? '']) ?: null;
        }
    }
}
if ($cur === null && ($bpId = request_integer('business_process')) !== null) {
    $context['business_process_id'] = $bpId;
}
$moduleName = $source['app_name'] ?? null;                                                    // with no screen, the module is the test case's
if ($moduleName === null && $context['test_case_id'] !== null) {
    $app = one_value($pdo, 'SELECT source_app FROM test_cases WHERE id = :id', ['id' => $context['test_case_id']]);
    $moduleName = $app === null || $app === false ? null : (source_app_name((string) $app) ?? ucfirst(str_replace('_', ' ', (string) $app)));
}
$data = ['cur' => $cur, 'source' => $source, 'context' => $context, 'moduleName' => $moduleName, 'queues' => $canOnBehalf ? find_queues($pdo) : [], 'categories' => $categories, 'types' => find_types($pdo), 'fieldDefs' => fields_for($pdo, 'ticket', $cur['type_id'] ?? null),
         'onBehalfOf' => request_integer('on_behalf_of'), 'forCustomer' => request_string('requester') !== '', 'forBacklog' => request_string('for') === 'backlog', 'canOnBehalf' => $canOnBehalf, 'here' => here_url(),
         'prefill' => ['subject' => mb_substr(request_string('subject'), 0, 300), 'body' => '', 'category' => request_integer('category'), 'queue' => request_integer('queue')]];
$screen = $cur === null ? 'ticket-add' : 'ticket-edit';
log_screen_view($pdo, $screen);
if (wants_json()) {
    respond_screen(['ticket' => $cur === null ? null : ['ticket_id' => $cur['ticket_id'], 'number' => $cur['number'], 'subject' => $cur['subject'], 'type_id' => $cur['type_id'], 'category_id' => $cur['category_id'], 'due_at' => json_ts($cur['due_at']), 'backlog' => $cur['backlog'], 'test_case_id' => $cur['test_case_id'], 'business_process_id' => $cur['business_process_id'], 'custom_values' => (object) $cur['custom_values']],
        'can_file_for_others' => $canOnBehalf, 'queues' => array_map(static fn (array $q): array => ['queue_id' => $q['queue_id'], 'name' => $q['name']], $data['queues']), 'categories' => array_map('present_category', $categories),
        'source' => present_source($source ?? null), 'types' => array_map('present_type', $data['types']), 'fields' => array_map('present_field', $data['fieldDefs']), 'priorities' => array_keys(PRIORITY_COLORS)]);
}
render_screen($cur === null ? 'New request' : 'Change ' . $cur['number'], view('tickets/form.php', $data), ['activeNav' => $cur === null ? 'new-ticket' : 'inbox', 'screen' => $screen, 'entity' => 'ticket', 'recordId' => $id === null ? '' : (string) $id]);
