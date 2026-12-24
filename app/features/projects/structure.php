<?php
declare(strict_types=1);

/**
 * Projects, modules and business processes in that hierarchy (db/023; docs/build-specs/projects.md §7): the reads and the
 * writers. Everyone holding projects.read sees the structure; projects.approve (a lead) keeps the projects and the modules;
 * the business processes stay with tests.manage (db/019), now placed in a module.
 */

const PROJECT_SELECT = 'SELECT p.id AS project_id, p.name, p.description, p.archived_at,
        (SELECT count(*) FROM project_modules m WHERE m.project_id = p.id AND m.archived_at IS NULL) AS module_count FROM projects p';
const MODULE_SELECT = 'SELECT m.id AS module_id, m.project_id, p.name AS project_name, m.name, m.app_key, m.archived_at,
        (SELECT count(*) FROM business_processes b WHERE b.module_id = m.id AND b.archived_at IS NULL) AS process_count
   FROM project_modules m JOIN projects p ON p.id = m.project_id';

function project_cast(array $p): array
{
    return ['project_id' => (int) $p['project_id'], 'module_count' => (int) $p['module_count']] + $p;
}

function module_cast(array $m): array
{
    $m = ['module_id' => (int) $m['module_id'], 'project_id' => (int) $m['project_id'], 'process_count' => (int) $m['process_count']] + $m;
    $m['app_name'] = $m['app_key'] === null ? null : (source_app_name((string) $m['app_key']) ?? ucfirst(str_replace('_', ' ', (string) $m['app_key'])));
    return $m;
}

function find_projects(PDO $pdo, bool $withArchived = false): array
{
    return array_map('project_cast', $pdo->query(PROJECT_SELECT . ($withArchived ? '' : ' WHERE p.archived_at IS NULL') . ' ORDER BY (p.archived_at IS NOT NULL), lower(p.name), p.id')->fetchAll());
}

function find_project(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare(PROJECT_SELECT . ' WHERE p.id = :id');
    $st->execute(['id' => $id]);
    $p = $st->fetch();
    return $p === false ? null : project_cast($p);
}

function find_project_modules(PDO $pdo, bool $withArchived = false): array
{
    return array_map('module_cast', $pdo->query(MODULE_SELECT . ($withArchived ? '' : ' WHERE m.archived_at IS NULL') . ' ORDER BY (m.archived_at IS NOT NULL), lower(m.name), m.id')->fetchAll());
}

function find_project_module(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare(MODULE_SELECT . ' WHERE m.id = :id');
    $st->execute(['id' => $id]);
    $m = $st->fetch();
    return $m === false ? null : module_cast($m);
}

/**
 * The whole structure as a tree: projects, each with `modules`, each with `processes` (db/019's rows in reading order: a
 * process, then its parts) — and `unplaced`, the business processes that are in no module (or in one that is not shown).
 */
function project_structure(PDO $pdo, bool $withArchived = false): array
{
    $projects = [];
    foreach (find_projects($pdo, $withArchived) as $p) {
        $projects[$p['project_id']] = $p + ['modules' => []];
    }
    $where = [];                                                // module id => [project id, index]
    foreach (find_project_modules($pdo, $withArchived) as $m) {
        if (isset($projects[$m['project_id']])) {
            $projects[$m['project_id']]['modules'][] = $m + ['processes' => []];
            $where[$m['module_id']] = [$m['project_id'], count($projects[$m['project_id']]['modules']) - 1];
        }
    }
    $unplaced = [];
    foreach (find_business_processes($pdo, $withArchived) as $bp) {
        if ($bp['module_id'] !== null && isset($where[$bp['module_id']])) {
            [$pid, $i] = $where[$bp['module_id']];
            $projects[$pid]['modules'][$i]['processes'][] = $bp;
        } else {
            $unplaced[] = $bp;
        }
    }
    return ['projects' => array_values($projects), 'unplaced' => $unplaced];
}

// ---- the writers (inside the handler's transaction; a refusal is a DomainException) -----------------------------------------
function save_project(PDO $pdo, ?int $id, string $name, ?string $description, int $by): int
{
    try {
        if ($id === null) {
            $st = $pdo->prepare('INSERT INTO projects (name, description, created_by) VALUES (:n, :d, :by) RETURNING id');
            $st->execute(['n' => $name, 'd' => $description, 'by' => $by]);
            return (int) $st->fetchColumn();
        }
        $pdo->prepare('UPDATE projects SET name = :n, description = :d, updated_at = now() WHERE id = :id')->execute(['n' => $name, 'd' => $description, 'id' => $id]);
        return $id;
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23505') {
            throw new DomainException('There is already a project called ' . $name . '.');
        }
        throw $e;
    }
}

/** Out of the lists (its modules and their processes stay as they are and come back with it), or back in. */
function archive_project(PDO $pdo, int $id, bool $restore): void
{
    try {
        $pdo->prepare('UPDATE projects SET archived_at = ' . ($restore ? 'NULL' : 'now()') . ', updated_at = now() WHERE id = :id')->execute(['id' => $id]);
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23505') {
            throw new DomainException('A project of that name is in the list now; rename one of them first.');
        }
        throw $e;
    }
}

function save_project_module(PDO $pdo, ?int $id, int $projectId, string $name, ?string $appKey, int $by): int
{
    $p = find_project($pdo, $projectId);
    if ($p === null || $p['archived_at'] !== null) {
        throw new DomainException('That project is not in the list.');
    }
    try {
        if ($id === null) {
            $st = $pdo->prepare('INSERT INTO project_modules (project_id, name, app_key, created_by) VALUES (:p, :n, :a, :by) RETURNING id');
            $st->execute(['p' => $projectId, 'n' => $name, 'a' => $appKey, 'by' => $by]);
            return (int) $st->fetchColumn();
        }
        $pdo->prepare('UPDATE project_modules SET project_id = :p, name = :n, app_key = :a, updated_at = now() WHERE id = :id')->execute(['p' => $projectId, 'n' => $name, 'a' => $appKey, 'id' => $id]);
        return $id;
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23505') {
            throw new DomainException($p['name'] . ' already has a module called ' . $name . '.');
        }
        throw $e;
    }
}

/** Out of the lists: nothing new is placed in it; its business processes keep it and show as not placed until it is back. */
function archive_project_module(PDO $pdo, int $id, bool $restore): void
{
    try {
        $pdo->prepare('UPDATE project_modules SET archived_at = ' . ($restore ? 'NULL' : 'now()') . ', updated_at = now() WHERE id = :id')->execute(['id' => $id]);
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23505') {
            throw new DomainException('A module of that name is in the project now; rename one of them first.');
        }
        throw $e;
    }
}

function present_project_module(array $m): array
{
    return ['module_id' => $m['module_id'], 'project_id' => $m['project_id'], 'name' => $m['name'], 'application' => $m['app_key'] === null ? null : ['key' => $m['app_key'], 'name' => $m['app_name']],
            'archived' => $m['archived_at'] !== null] + (isset($m['processes']) ? ['business_processes' => array_map('present_business_process', $m['processes'])] : []);
}

function present_project(array $p): array
{
    return ['project_id' => $p['project_id'], 'name' => $p['name'], 'description' => $p['description'], 'archived' => $p['archived_at'] !== null]
        + (isset($p['modules']) ? ['modules' => array_map('present_project_module', $p['modules'])] : []);
}
