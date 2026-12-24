<?php
declare(strict_types=1);

/** Test cases and business processes — the JSON shapes (the records tools of a later slice reuse them). */
function present_test_case(array $t): array
{
    return ['test_case_id' => $t['test_case_id'], 'number' => $t['number'], 'title' => $t['title'], 'state' => $t['state'], 'version' => $t['version'],
            'module' => $t['source_app'] === null ? null : ['application' => $t['source_app'], 'name' => $t['app_name']],
            'screen' => $t['source_path'] === null ? null : ['title' => $t['source_title'], 'path' => $t['source_path'], 'url' => $t['source_url']],
            'business_process' => $t['business_process_id'] === null ? null : ['business_process_id' => $t['business_process_id'], 'name' => $t['business_process']],
            'objective' => $t['objective'], 'preconditions' => $t['preconditions'], 'owner' => $t['owner_member_id'] === null ? null : ['member_id' => $t['owner_member_id'], 'name' => $t['owner_name']],
            'step_count' => $t['step_count'], 'updated_at' => json_ts($t['updated_at'])];
}

function present_test_step(array $s): array
{
    return ['step_id' => $s['step_id'], 'position' => $s['position'], 'action' => $s['action'], 'expected' => $s['expected']];
}

function present_business_process(array $p): array
{
    return ['business_process_id' => $p['process_id'], 'name' => $p['name'], 'label' => $p['label'], 'description' => $p['description'], 'parent_id' => $p['parent_id'], 'depth' => $p['depth'], 'module' => $p['module_id'] === null ? null : ['module_id' => $p['module_id'], 'name' => $p['module_name']], 'archived' => $p['archived_at'] !== null,
            'test_cases' => $p['test_case_count'], 'tickets' => $p['ticket_count']];
}

/** The gate every test-case screen and handler starts with: the bootstrap's rights, then the record. A test case the caller may not see is "Test case not found." */
function test_case_from_request(PDO $pdo): array
{
    $id = request_integer('test_case') ?? request_integer('id') ?? refuse(404, 'Test case not found.');
    return find_test_case($pdo, $id) ?? refuse(404, 'Test case not found.');
}

/** The module and screen a test case form names: `module` alone (a catalog key the person may open), or the source of a screen (db/017's three parameters). False when refused. */
function test_case_source_from_request(): array|false|null
{
    $in = $_POST + $_GET;
    if (is_scalar($in['source_url'] ?? null) && trim((string) $in['source_url']) !== '') {
        return ticket_source_from_request($in);
    }
    $module = is_scalar($in['module'] ?? null) ? trim((string) $in['module']) : (is_scalar($in['source_app'] ?? null) ? trim((string) $in['source_app']) : '');
    if ($module === '') {
        return null;
    }
    if (!preg_match('/^[a-z][a-z0-9_]{0,39}$/', $module) || ($name = source_app_name($module)) === null) {
        return false;
    }
    return ['app' => $module, 'app_name' => $name, 'url' => null, 'path' => null, 'title' => null];
}
