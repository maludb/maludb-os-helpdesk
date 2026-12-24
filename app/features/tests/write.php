<?php
declare(strict_types=1);

/**
 * Test cases and business processes — the writers (db/019). Every function runs inside the handler's transaction; a
 * refusal is a DomainException with the sentence the person reads (hd_guard() turns it into a 422).
 */

/** Create (id null) or change a test case's own fields. $f: title, source (ticket_source_from_request()'s shape, or ['app' => key] alone, or null), business_process_id, objective, preconditions. */
function save_test_case(PDO $pdo, ?int $id, array $f, int $by): int
{
    $src = $f['source'] ?? null;
    $args = ['title' => $f['title'], 'app' => $src['app'] ?? null, 'path' => $src['path'] ?? null, 'stitle' => $src['title'] ?? null, 'url' => $src['url'] ?? null,
             'bp' => $f['business_process_id'], 'obj' => $f['objective'], 'pre' => $f['preconditions']];
    if ($id === null) {
        $st = $pdo->prepare('INSERT INTO test_cases (title, source_app, source_path, source_title, source_url, business_process_id, objective, preconditions, owner_member_id, created_by)
                             VALUES (:title, :app, :path, :stitle, :url, :bp, :obj, :pre, :by, :by2) RETURNING id');
        $st->execute($args + ['by' => $by, 'by2' => $by]);
        return (int) $st->fetchColumn();
    }
    $pdo->prepare('UPDATE test_cases SET title = :title, source_app = :app, source_path = :path, source_title = :stitle, source_url = :url, business_process_id = :bp, objective = :obj,
                          preconditions = :pre, updated_at = now() WHERE id = :id')->execute($args + ['id' => $id]);
    return $id;
}

/** The steps changed: a Ready test case becomes the next version (a run keeps the version and the words it ran). */
function touch_test_case_steps(PDO $pdo, int $testCaseId): void
{
    $pdo->prepare("UPDATE test_cases SET version = version + CASE WHEN state = 'ready' THEN 1 ELSE 0 END, updated_at = now() WHERE id = :id")->execute(['id' => $testCaseId]);
}

/** Add a step at the end (stepId null) or change one. Answers the step's id. */
function save_test_step(PDO $pdo, int $testCaseId, ?int $stepId, string $action, ?string $expected): int
{
    if ($stepId === null) {
        $st = $pdo->prepare('INSERT INTO test_case_steps (test_case_id, position, action, expected)
                             VALUES (:t, (SELECT COALESCE(max(position), 0) + 1 FROM test_case_steps WHERE test_case_id = :t2), :a, :e) RETURNING id');
        $st->execute(['t' => $testCaseId, 't2' => $testCaseId, 'a' => $action, 'e' => $expected]);
        $stepId = (int) $st->fetchColumn();
    } else {
        $st = $pdo->prepare('UPDATE test_case_steps SET action = :a, expected = :e, updated_at = now() WHERE id = :s AND test_case_id = :t');
        $st->execute(['a' => $action, 'e' => $expected, 's' => $stepId, 't' => $testCaseId]);
        if ($st->rowCount() !== 1) {
            throw new DomainException('That step is not in this test case.');
        }
    }
    touch_test_case_steps($pdo, $testCaseId);
    return $stepId;
}

/** Number the steps 1..n in their present order (after a removal or a move). The unique key is deferred, so one statement may pass through duplicates. */
function renumber_test_steps(PDO $pdo, int $testCaseId): void
{
    $pdo->prepare('UPDATE test_case_steps s SET position = o.n FROM (SELECT id, row_number() OVER (ORDER BY position, id) AS n FROM test_case_steps WHERE test_case_id = :t) o WHERE o.id = s.id AND s.position <> o.n')
        ->execute(['t' => $testCaseId]);
}

function remove_test_step(PDO $pdo, int $testCaseId, int $stepId): array
{
    $st = $pdo->prepare('DELETE FROM test_case_steps WHERE id = :s AND test_case_id = :t RETURNING position, action');
    $st->execute(['s' => $stepId, 't' => $testCaseId]);
    $gone = $st->fetch();
    if ($gone === false) {
        throw new DomainException('That step is not in this test case.');
    }
    renumber_test_steps($pdo, $testCaseId);
    touch_test_case_steps($pdo, $testCaseId);
    return $gone;
}

/** Move a step one place up or down. Answers [from, to], equal when it was already at the end. */
function move_test_step(PDO $pdo, int $testCaseId, int $stepId, string $direction): array
{
    $st = $pdo->prepare('SELECT position FROM test_case_steps WHERE id = :s AND test_case_id = :t');
    $st->execute(['s' => $stepId, 't' => $testCaseId]);
    $from = $st->fetchColumn();
    if ($from === false) {
        throw new DomainException('That step is not in this test case.');
    }
    $from = (int) $from;
    $to = $direction === 'up' ? $from - 1 : $from + 1;
    $other = $pdo->prepare('SELECT id FROM test_case_steps WHERE test_case_id = :t AND position = :p');
    $other->execute(['t' => $testCaseId, 'p' => $to]);
    $otherId = $other->fetchColumn();
    if ($otherId === false) {
        return [$from, $from];
    }
    $pdo->prepare('UPDATE test_case_steps SET position = CASE WHEN id = :s THEN CAST(:to AS integer) ELSE CAST(:from AS integer) END, updated_at = now() WHERE id IN (:s2, :o)')
        ->execute(['s' => $stepId, 'to' => $to, 'from' => $from, 's2' => $stepId, 'o' => (int) $otherId]);
    touch_test_case_steps($pdo, $testCaseId);
    return [$from, $to];
}

/** Draft → Ready: it needs at least one step. */
function ready_test_case(PDO $pdo, int $id, int $by): void
{
    $n = $pdo->prepare('SELECT count(*) FROM test_case_steps WHERE test_case_id = :id');
    $n->execute(['id' => $id]);
    if ((int) $n->fetchColumn() === 0) {
        throw new DomainException('A test case needs at least one step before it is ready.');
    }
    $st = $pdo->prepare("UPDATE test_cases SET state = 'ready', ready_at = now(), ready_by = :by, updated_at = now() WHERE id = :id AND state = 'draft'");
    $st->execute(['by' => $by, 'id' => $id]);
    if ($st->rowCount() !== 1) {
        throw new DomainException('Only a draft can be made ready.');
    }
}

/** Draft or Ready → Retired: it keeps its steps and its tickets and can no longer be chosen. */
function retire_test_case(PDO $pdo, int $id, int $by): void
{
    $st = $pdo->prepare("UPDATE test_cases SET state = 'retired', retired_at = now(), retired_by = :by, updated_at = now() WHERE id = :id AND state <> 'retired'");
    $st->execute(['by' => $by, 'id' => $id]);
    if ($st->rowCount() !== 1) {
        throw new DomainException('It is already retired.');
    }
}

// ---- business processes ------------------------------------------------------------------------------------------------
/**
 * Add (id null) or change a business process. A process may sit under another to any depth (db/024); it cannot be put under
 * itself or under a process that is under it. $moduleId (db/023): the module of a project a top-level process belongs to, or
 * null; a process under another is in its parent's module, and everything under this one follows it.
 */
function save_business_process(PDO $pdo, ?int $id, string $name, ?int $parentId, ?int $moduleId, int $by): int
{
    if ($parentId !== null) {
        $p = find_business_process($pdo, $parentId);
        if ($p === null || $p['archived_at'] !== null) {
            throw new DomainException('That parent process is not in the list.');
        }
        if ($id !== null) {
            $st = $pdo->prepare('SELECT 1 FROM business_process_tree_ids(:id) t(id) WHERE t.id = :p');
            $st->execute(['id' => $id, 'p' => $parentId]);
            if ($st->fetchColumn() !== false) {
                throw new DomainException($parentId === $id ? 'A process cannot be put under itself.' : $p['label'] . ' is under this process, so this one cannot go under it.');
            }
        }
        if ($p['depth'] >= 19) {
            throw new DomainException('That is too deep: a process can be twenty levels down at most.');
        }
        $moduleId = $p['module_id'];
    }
    try {
        if ($id === null) {
            $st = $pdo->prepare('INSERT INTO business_processes (name, parent_id, module_id, created_by) VALUES (:n, :p, :m, :by) RETURNING id');
            $st->execute(['n' => $name, 'p' => $parentId, 'm' => $moduleId, 'by' => $by]);
            return (int) $st->fetchColumn();
        }
        $pdo->prepare('UPDATE business_processes SET name = :n, parent_id = :p, module_id = :m, updated_at = now() WHERE id = :id')->execute(['n' => $name, 'p' => $parentId, 'm' => $moduleId, 'id' => $id]);
        $pdo->prepare('UPDATE business_processes SET module_id = :m, updated_at = now() WHERE id IN (SELECT business_process_tree_ids(:id)) AND module_id IS DISTINCT FROM :m2')->execute(['m' => $moduleId, 'm2' => $moduleId, 'id' => $id]);
        return $id;
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23505') {
            throw new DomainException('There is already a process called ' . $name . ' there.');
        }
        throw $e;
    }
}

/** What the process is, in words (db/025), or null to clear it. */
function describe_business_process(PDO $pdo, int $id, ?string $description): void
{
    $pdo->prepare('UPDATE business_processes SET description = :d, updated_at = now() WHERE id = :id')->execute(['d' => $description, 'id' => $id]);
}

/** Out of the list: nothing new can choose it; the test cases and tickets that name it keep it. Everything under it goes with it. */
function archive_business_process(PDO $pdo, int $id): int
{
    $st = $pdo->prepare('UPDATE business_processes SET archived_at = now(), updated_at = now() WHERE id IN (SELECT business_process_tree_ids(:id)) AND archived_at IS NULL');
    $st->execute(['id' => $id]);
    return $st->rowCount();
}

function restore_business_process(PDO $pdo, int $id): void
{
    try {
        $pdo->prepare('UPDATE business_processes SET archived_at = NULL, updated_at = now() WHERE id = :id')->execute(['id' => $id]);
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23505') {
            throw new DomainException('A process of that name is in the list now; rename one of them first.');
        }
        throw $e;
    }
}
