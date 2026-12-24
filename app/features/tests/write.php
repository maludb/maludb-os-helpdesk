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
 * Add (id null) or change a business process. One level of parents: a process under another cannot have processes under it.
 * $moduleId (db/023): the module of a project it belongs to, or null; a process under another is in its parent's module, and
 * the processes under this one follow it.
 */
function save_business_process(PDO $pdo, ?int $id, string $name, ?int $parentId, ?int $moduleId, int $by): int
{
    $id = save_business_process_row($pdo, $id, $name, $parentId, $parentId === null ? $moduleId : (find_business_process($pdo, $parentId)['module_id'] ?? null), $by);
    $pdo->prepare('UPDATE business_processes c SET module_id = p.module_id, updated_at = now() FROM business_processes p WHERE p.id = :id AND c.parent_id = p.id AND c.module_id IS DISTINCT FROM p.module_id')->execute(['id' => $id]);
    return $id;
}

function save_business_process_row(PDO $pdo, ?int $id, string $name, ?int $parentId, ?int $moduleId, int $by): int
{
    if ($parentId !== null) {
        $p = find_business_process($pdo, $parentId);
        if ($p === null || $p['archived_at'] !== null) {
            throw new DomainException('That parent process is not in the list.');
        }
        if ($p['parent_id'] !== null) {
            throw new DomainException($p['name'] . ' is already under ' . $p['parent_name'] . '; the list has two levels.');
        }
        if ($id !== null && ($parentId === $id || (find_business_process($pdo, $id)['child_count'] ?? 0) > 0)) {
            throw new DomainException('A process that has processes under it cannot be put under another.');
        }
    }
    try {
        if ($id === null) {
            $st = $pdo->prepare('INSERT INTO business_processes (name, parent_id, module_id, created_by) VALUES (:n, :p, :m, :by) RETURNING id');
            $st->execute(['n' => $name, 'p' => $parentId, 'm' => $moduleId, 'by' => $by]);
            return (int) $st->fetchColumn();
        }
        $pdo->prepare('UPDATE business_processes SET name = :n, parent_id = :p, module_id = :m, updated_at = now() WHERE id = :id')->execute(['n' => $name, 'p' => $parentId, 'm' => $moduleId, 'id' => $id]);
        return $id;
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23505') {
            throw new DomainException('There is already a process called ' . $name . ' there.');
        }
        throw $e;
    }
}

/** Out of the list: nothing new can choose it; the test cases and tickets that name it keep it. Its children go with it. */
function archive_business_process(PDO $pdo, int $id): int
{
    $st = $pdo->prepare('UPDATE business_processes SET archived_at = now(), updated_at = now() WHERE (id = :id OR parent_id = :id2) AND archived_at IS NULL');
    $st->execute(['id' => $id, 'id2' => $id]);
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
