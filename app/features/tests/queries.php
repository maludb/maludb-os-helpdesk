<?php
declare(strict_types=1);

/**
 * Test cases and business processes — the reads (db/019; docs/build-specs/test-cases.md, slice 1). Who sees a test case:
 * a Ready or Retired one, everyone holding tests.read; a Draft, its owner and those holding tests.manage. A test case the
 * caller may not see does not exist to them. Every list here applies that rule itself (test_case_visible()).
 */

const TEST_STATES = ['draft' => ['Draft', 'secondary'], 'ready' => ['Ready', 'success'], 'retired' => ['Retired', 'dark']];

function can_manage_tests(): bool
{
    return has_right('tests.manage');
}

/** The WHERE that hides other people's drafts: [sql, args]. `tc` is the alias of test_cases. */
function test_case_visible(): array
{
    return can_manage_tests() ? ['true', []] : ["(tc.state <> 'draft' OR tc.owner_member_id = :visible_me)", ['visible_me' => (int) current_member_id()]];
}

const TEST_CASE_SELECT = "SELECT tc.id AS test_case_id, tc.number, tc.title, tc.source_app, tc.source_path, tc.source_title, tc.source_url, tc.business_process_id,
        business_process_path(tc.business_process_id) AS business_process, tc.objective, tc.preconditions,
        tc.state, tc.version, tc.owner_member_id, om.display_name AS owner_name, tc.ready_at, tc.retired_at, tc.created_at, tc.updated_at,
        (SELECT count(*) FROM test_case_steps s WHERE s.test_case_id = tc.id) AS step_count
   FROM test_cases tc
        LEFT JOIN members om ON om.id = tc.owner_member_id";

function test_case_cast(array $t): array
{
    foreach (['test_case_id', 'business_process_id', 'version', 'owner_member_id', 'step_count'] as $k) {
        $t[$k] = $t[$k] === null ? null : (int) $t[$k];
    }
    $t['app_name'] = $t['source_app'] === null ? null : (source_app_name((string) $t['source_app']) ?? ucfirst(str_replace('_', ' ', (string) $t['source_app'])));
    return $t;
}

/** The filters of the list: q (number or title), app, process (an id; its children count too), state, mine, source_app + source_path (one screen). */
function test_cases_where(array $f): array
{
    [$where, $args] = test_case_visible();
    $w = [$where];
    if (($f['q'] ?? '') !== '') {
        $w[] = '(tc.title ILIKE :q OR tc.number ILIKE :q)';
        $args['q'] = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $f['q']) . '%';
    }
    if (($f['app'] ?? '') !== '') {
        $w[] = 'tc.source_app = :app';
        $args['app'] = (string) $f['app'];
    }
    if (!empty($f['process'])) {
        $w[] = 'tc.business_process_id IN (SELECT business_process_tree_ids(:process))';       // it, and every process under it (db/024)
        $args['process'] = (int) $f['process'];
    }
    if (isset(TEST_STATES[$f['state'] ?? ''])) {
        $w[] = 'tc.state = :state';
        $args['state'] = (string) $f['state'];
    } elseif (($f['state'] ?? '') !== 'all') {
        $w[] = "tc.state <> 'retired'";                         // the list's default: what is in use
    }
    if (!empty($f['mine'])) {
        $w[] = 'tc.owner_member_id = :mine';
        $args['mine'] = (int) current_member_id();
    }
    if (($f['source_path'] ?? '') !== '') {
        $w[] = 'tc.source_path = :source_path';
        $args['source_path'] = (string) $f['source_path'];
    }
    return [implode(' AND ', $w), $args];
}

function find_test_cases(PDO $pdo, array $filters, int $limit = 50, int $offset = 0): array
{
    [$where, $args] = test_cases_where($filters);
    $st = $pdo->prepare(TEST_CASE_SELECT . ' WHERE ' . $where . ' ORDER BY tc.updated_at DESC, tc.id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset);
    $st->execute($args);
    return array_map('test_case_cast', $st->fetchAll());
}

/** One test case the caller may see, or null. */
function find_test_case(PDO $pdo, int $id): ?array
{
    [$where, $args] = test_case_visible();
    $st = $pdo->prepare(TEST_CASE_SELECT . ' WHERE tc.id = :id AND ' . $where);
    $st->execute($args + ['id' => $id]);
    $t = $st->fetch();
    return $t === false ? null : test_case_cast($t);
}

function find_test_case_steps(PDO $pdo, int $id): array
{
    $st = $pdo->prepare('SELECT id AS step_id, position, action, expected FROM test_case_steps WHERE test_case_id = :id ORDER BY position');
    $st->execute(['id' => $id]);
    return array_map(static fn (array $s): array => ['step_id' => (int) $s['step_id'], 'position' => (int) $s['position']] + $s, $st->fetchAll());
}

/** May the caller change this test case and its steps? A draft: its owner or a manager. Ready: a manager. Retired: nobody. */
function can_edit_test_case(array $t): bool
{
    if ($t['state'] === 'retired' || !has_right('tests.write')) {
        return false;
    }
    return can_manage_tests() || ($t['state'] === 'draft' && $t['owner_member_id'] === (int) current_member_id());
}

/** The tickets that point at a test case, as far as the caller may see tickets (mcp_tickets decides). */
function find_test_case_tickets(PDO $pdo, int $id, int $limit = 50): array
{
    $st = $pdo->prepare('SELECT t.* FROM mcp_tickets t WHERE t.ticket_id IN (SELECT id FROM tickets WHERE test_case_id = :id) ORDER BY t.last_activity_at DESC, t.ticket_id DESC LIMIT ' . (int) $limit);
    $st->execute(['id' => $id]);
    return array_map('ticket_cast', $st->fetchAll());
}

/** The modules that have test cases the caller may see: key => name. */
function find_test_case_apps(PDO $pdo): array
{
    [$where, $args] = test_case_visible();
    $st = $pdo->prepare('SELECT DISTINCT tc.source_app FROM test_cases tc WHERE tc.source_app IS NOT NULL AND ' . $where . ' ORDER BY 1');
    $st->execute($args);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $k) {
        $out[$k] = source_app_name((string) $k) ?? ucfirst(str_replace('_', ' ', (string) $k));
    }
    return $out;
}

/** Ready test cases for the chooser on a ticket (the record picker's page shape). */
function find_test_cases_page(PDO $pdo, string $q, int $page): array
{
    $where = "tc.state = 'ready'";
    $args = [];
    if ($q !== '') {
        $where .= ' AND (tc.title ILIKE :q OR tc.number ILIKE :q)';
        $args['q'] = picker_like($q);
    }
    $n = $pdo->prepare("SELECT count(*) FROM test_cases tc WHERE $where");
    $n->execute($args);
    $st = $pdo->prepare(TEST_CASE_SELECT . " WHERE $where ORDER BY tc.number DESC LIMIT " . PICKER_PAGE_SIZE . ' OFFSET ' . (($page - 1) * PICKER_PAGE_SIZE));
    $st->execute($args);
    return picker_result(array_map('test_case_cast', $st->fetchAll()), (int) $n->fetchColumn(), $page);
}

// ---- business processes ------------------------------------------------------------------------------------------------
// db/024: a process may have processes under it to any depth. `label` is the whole path; `depth` 0 is the top.
const PROCESS_ORDER = ' ORDER BY (SELECT array_agg(lower(n) ORDER BY o) FROM unnest(business_process_names(bp.id)) WITH ORDINALITY AS u(n, o)), bp.id';
const PROCESS_SELECT = "SELECT bp.id AS process_id, bp.name, bp.parent_id, pp.name AS parent_name, business_process_path(bp.id) AS label, cardinality(business_process_names(bp.id)) - 1 AS depth, bp.archived_at,
        bp.description, bp.created_at, bp.updated_at, (SELECT cm.display_name FROM members cm WHERE cm.id = bp.created_by) AS created_by_name,
        bp.module_id, (SELECT pm.name FROM project_modules pm WHERE pm.id = bp.module_id) AS module_name,
        (SELECT count(*) FROM test_cases tc WHERE tc.business_process_id = bp.id) AS test_case_count, (SELECT count(*) FROM tickets t WHERE t.business_process_id = bp.id) AS ticket_count,
        (SELECT count(*) FROM business_processes c WHERE c.parent_id = bp.id AND c.archived_at IS NULL) AS child_count
   FROM business_processes bp LEFT JOIN business_processes pp ON pp.id = bp.parent_id";

function process_cast(array $p): array
{
    foreach (['process_id', 'parent_id', 'module_id', 'depth', 'test_case_count', 'ticket_count', 'child_count'] as $k) {
        $p[$k] = $p[$k] === null ? null : (int) $p[$k];
    }
    return $p;
}

/** The list in reading order: a process, then everything under it, level by level. Archived ones only when asked. */
function find_business_processes(PDO $pdo, bool $withArchived = false): array
{
    $st = $pdo->query(PROCESS_SELECT . ($withArchived ? '' : ' WHERE bp.archived_at IS NULL') . PROCESS_ORDER);
    return array_map('process_cast', $st->fetchAll());
}

function find_business_process(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare(PROCESS_SELECT . ' WHERE bp.id = :id');
    $st->execute(['id' => $id]);
    $p = $st->fetch();
    return $p === false ? null : process_cast($p);
}

function find_business_processes_page(PDO $pdo, string $q, int $page): array
{
    $where = 'bp.archived_at IS NULL';
    $args = [];
    if ($q !== '') {
        $where .= ' AND business_process_path(bp.id) ILIKE :q';
        $args['q'] = picker_like($q);
    }
    $n = $pdo->prepare("SELECT count(*) FROM business_processes bp WHERE $where");
    $n->execute($args);
    $st = $pdo->prepare(PROCESS_SELECT . " WHERE $where" . PROCESS_ORDER . ' LIMIT ' . PICKER_PAGE_SIZE . ' OFFSET ' . (($page - 1) * PICKER_PAGE_SIZE));
    $st->execute($args);
    return picker_result(array_map('process_cast', $st->fetchAll()), (int) $n->fetchColumn(), $page);
}
