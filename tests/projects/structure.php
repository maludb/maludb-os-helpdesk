<?php
/**
 * Proof — projects, modules and business processes in that hierarchy (db/023; docs/build-specs/projects.md §7): a lead builds the tree, a business process is placed in a
 * module and its parts follow, the tree as a screen and as JSON, archive and restore at each level, and what each role is refused. Runs after flow.php on the same database.
 */
require dirname(__DIR__) . '/phase3/slice3/lib.php';
$W = world();
$priya = as_member(26); $marco = as_member(27); $lena = as_member(28); $colin = as_member(29);
$bp = static fn (int $id): array => q('SELECT * FROM business_processes WHERE id = :id', ['id' => $id])[0];

echo "1. the screen and who keeps it\n";
$r = page($marco, '/');
ok(preg_match('/<label>Projects<\/label>.*id="nav-structure".*id="nav-backlog"/s', $r['body']) === 1 && !str_contains($r['body'], 'id="nav-processes"'), 'Projects is the first item of the Projects section; Business processes left Settings');
ok(!str_contains(page($lena, '/')['body'], 'id="nav-processes"'), 'for a lead too');
ok(page($priya, '/projects/structure/')['code'] === 403, 'a requester may not open it: 403');
$r = page($colin, '/projects/structure/');
ok($r['code'] === 200 && str_contains($r['body'], 'id="project-structure-empty"') && !str_contains($r['body'], 'id="project-add-form"'), 'a collaborator reads it (empty so far) and cannot add');
ok(str_contains(page($lena, '/projects/structure/')['body'], 'id="project-add-form"'), 'a lead has Add a project');
[$c, $b] = act($marco, '/projects/structure/project.php', ['name' => 'SMOKE mine']);
ok($c === 403, 'support may not add a project: 403');

echo "2. project › module › business process\n";
$since = last_activity_id();
[$c, $b] = act($lena, '/projects/structure/project.php', ['name' => '  SMOKE Cidery   go-live ', 'description' => 'The first pilot.']);
$p1 = (int) ($b['record_id'] ?? 0);
ok($c === 200 && $p1 > 0 && one('SELECT name FROM projects WHERE id = :id', ['id' => $p1]) === 'SMOKE Cidery go-live' && count(activity('project.save', $since)) === 1, 'project_save: "SMOKE Cidery go-live" (the spaces tidied); logged');
[$c, $b] = act($lena, '/projects/structure/project.php', ['name' => 'smoke cidery go-live']);
ok($c === 422 && str_contains(msg($b), 'already a project called'), 'the same name again: 422');
[$c, $b] = act($lena, '/projects/structure/project.php', ['name' => '']);
ok($c === 422 && isset(fields($b)['name']), 'no name: 422');
[$c, $b] = act($lena, '/projects/structure/module.php', ['name' => 'SMOKE Purchasing']);
ok($c === 422 && isset(fields($b)['project']), 'a module needs its project: 422');
[$c, $b] = act($lena, '/projects/structure/module.php', ['project' => $p1, 'name' => 'SMOKE Purchasing', 'application' => 'Not A Key']);
ok($c === 422 && isset(fields($b)['application']), 'an application that is not one: 422');
$since = last_activity_id();
[$c, $b] = act($lena, '/projects/structure/module.php', ['project' => $p1, 'name' => 'SMOKE Purchasing', 'application' => 'cidery']);
$m1 = (int) ($b['record_id'] ?? 0);
ok($c === 200 && $m1 > 0 && one('SELECT app_key FROM project_modules WHERE id = :id', ['id' => $m1]) === 'cidery' && count(activity('project_module.save', $since)) === 1, 'project_module_save: "SMOKE Purchasing" in the project, the application Cidery; logged');
[$c, $b] = act($lena, '/projects/structure/module.php', ['project' => $p1, 'name' => 'smoke purchasing']);
ok($c === 422 && str_contains(msg($b), 'already has a module called'), 'the same module name in the project: 422');
[$c, $b] = act($lena, '/projects/structure/module.php', ['project' => $p1, 'name' => 'SMOKE Inventory']);
$m2 = (int) $b['record_id'];
[$c, $b] = act($marco, '/projects/structure/module.php', ['project' => $p1, 'name' => 'SMOKE mine']);
ok($c === 403, 'support may not add a module: 403');
$since = last_activity_id();
[$c, $b] = act($lena, '/settings/processes/save.php', ['name' => 'SMOKE Procure to pay', 'module' => $m1]);
$bp1 = (int) ($b['record_id'] ?? 0);
ok($c === 200 && (int) $bp($bp1)['module_id'] === $m1 && json_decode((string) activity('business_process.save', $since)[0]['after'], true)['module_id'] === $m1, 'business_process_save with a module places the process in it; logged');
[$c, $b] = act($lena, '/settings/processes/save.php', ['name' => 'SMOKE Receive goods', 'parent' => $bp1, 'module' => $m2]);
$bp2 = (int) $b['record_id'];
ok($c === 200 && (int) $bp($bp2)['module_id'] === $m1, 'a part of a process is in its parent\'s module, whatever was sent');
[$c, $b] = act($lena, '/settings/processes/save.php', ['name' => 'SMOKE Loose end']);
$bp3 = (int) $b['record_id'];
ok($c === 200 && $bp($bp3)['module_id'] === null, 'a process with no module is still accepted');
[$c, $b] = act($lena, '/settings/processes/save.php', ['name' => 'SMOKE x', 'module' => 999999]);
ok($c === 422 && isset(fields($b)['module']), 'a module that is not there: 422');
[$c, $b] = act($lena, '/settings/processes/save.php', ['business_process' => $bp1, 'name' => 'SMOKE Procure to pay (P2P)']);
ok($c === 200 && (int) $bp($bp1)['module_id'] === $m1, 'renaming a process leaves its module');
[$c, $b] = act($lena, '/settings/processes/save.php', ['business_process' => $bp1, 'module' => $m2]);
ok($c === 200 && (int) $bp($bp1)['module_id'] === $m2 && (int) $bp($bp2)['module_id'] === $m2, 'moving a process to another module takes its parts with it');
act($lena, '/settings/processes/save.php', ['business_process' => $bp1, 'module' => $m1]);

echo "3. the tree\n";
[$c, $d] = screen($colin, '/projects/structure/');
$pj = array_values(array_filter($d['projects'], static fn (array $p): bool => $p['project_id'] === $p1))[0] ?? [];
$mods = array_column($pj['modules'] ?? [], null, 'module_id');
ok($c === 200 && array_keys($mods) === [$m2, $m1] && array_column($mods[$m1]['business_processes'], 'business_process_id') === [$bp1, $bp2] && $mods[$m2]['business_processes'] === [] && ($mods[$m1]['application']['key'] ?? '') === 'cidery',
    'as JSON: the project, its modules by name, the process and its part under Purchasing, none under Inventory');
ok(in_array($bp3, array_column($d['unplaced_business_processes'], 'business_process_id'), true) && !in_array($bp1, array_column($d['unplaced_business_processes'], 'business_process_id'), true) && $d['can_manage'] === false, 'the loose process is listed as not placed; a collaborator cannot manage');
$r = page($lena, '/projects/structure/');
ok(preg_match('/id="project-' . $p1 . '".*id="project-module-' . $m2 . '".*id="project-module-' . $m1 . '".*id="structure-process-' . $bp1 . '".*id="structure-process-' . $bp2 . '".*id="project-structure-unplaced".*id="structure-process-' . $bp3 . '"/s', $r['body']) === 1,
    'the screen nests them: project, modules, the process and its part, then the processes not in a module');
ok(str_contains($r['body'], 'id="project-module-' . $m1 . '-process-form"') && str_contains($r['body'], 'id="project-' . $p1 . '-module-form"') && str_contains($r['body'], 'id="project-module-' . $m1 . '-app"'), 'with Add business process on a module, Add module on the project, and the module\'s application');
$r = page($colin, '/projects/structure/');
ok(str_contains($r['body'], 'id="structure-process-' . $bp1 . '"') && !preg_match('/-process-form"|-module-form"|-edit"|project-add-form/', $r['body']), 'a collaborator sees the same tree with nothing to change');
[$c, $d] = screen($lena, '/settings/processes/');
$row = array_column($d['business_processes'], null, 'business_process_id')[$bp1] ?? [];
ok(($row['module']['module_id'] ?? 0) === $m1 && ($row['module']['name'] ?? '') === 'SMOKE Purchasing', 'the list of business processes names each one\'s module');
[$c, $b] = act($priya, '/tickets/save.php', ['subject' => 'SMOKE structure ticket', 'body' => 'x', 'business_process' => $bp2]);
ok($c === 200 && (int) ticket_row((int) $b['record_id'])['business_process_id'] === $bp2, 'a ticket still chooses a business process as before');

echo "4. archive and restore\n";
[$c, $b] = act($marco, '/projects/structure/module-archive.php', ['module' => $m1]);
ok($c === 403, 'support may not archive a module: 403');
$since = last_activity_id();
[$c, $b] = act($lena, '/projects/structure/module-archive.php', ['module' => $m1]);
ok($c === 200 && one('SELECT archived_at IS NOT NULL FROM project_modules WHERE id = :id', ['id' => $m1]) === true && (int) $bp($bp1)['module_id'] === $m1 && count(activity('project_module.archive', $since)) === 1, 'project_module_archive: out of the project; its processes keep it; logged');
[$c, $d] = screen($lena, '/projects/structure/');
$pj = array_values(array_filter($d['projects'], static fn (array $p): bool => $p['project_id'] === $p1))[0];
ok(array_column($pj['modules'], 'module_id') === [$m2] && in_array($bp1, array_column($d['unplaced_business_processes'], 'business_process_id'), true), 'the tree: the module is gone, its processes show as not placed');
[$c, $b] = act($lena, '/settings/processes/save.php', ['name' => 'SMOKE y', 'module' => $m1]);
ok($c === 422 && isset(fields($b)['module']), 'nothing new is placed in an archived module: 422');
[$c, $b] = act($lena, '/projects/structure/module-archive.php', ['module' => $m1]);
ok($c === 422, 'archiving it twice: 422');
[$c, $d] = screen($lena, '/projects/structure/?archived=yes');
$pj = array_values(array_filter($d['projects'], static fn (array $p): bool => $p['project_id'] === $p1))[0];
ok(in_array($m1, array_column($pj['modules'], 'module_id'), true) && array_column($pj['modules'], 'archived', 'module_id')[$m1] === true, 'with archived shown it is there, marked');
[$c, $b] = act($lena, '/projects/structure/module-archive.php', ['module' => $m1, 'restore' => 'yes']);
[$c2, $d] = screen($lena, '/projects/structure/');
$pj = array_values(array_filter($d['projects'], static fn (array $p): bool => $p['project_id'] === $p1))[0];
ok($c === 200 && array_column(array_column($pj['modules'], null, 'module_id')[$m1]['business_processes'], 'business_process_id') === [$bp1, $bp2], 'restored: the module is back with its processes');
$since = last_activity_id();
[$c, $b] = act($lena, '/projects/structure/project-archive.php', ['project' => $p1]);
[$c2, $d] = screen($lena, '/projects/structure/');
ok($c === 200 && !in_array($p1, array_column($d['projects'], 'project_id'), true) && count(activity('project.archive', $since)) === 1, 'project_archive: out of the list; logged');
[$c, $b] = act($lena, '/projects/structure/module.php', ['project' => $p1, 'name' => 'SMOKE z']);
ok($c === 422 && isset(fields($b)['project']), 'no module is added to an archived project: 422');
[$c, $b] = act($lena, '/projects/structure/project-archive.php', ['project' => $p1, 'restore' => 'yes']);
[$c2, $d] = screen($lena, '/projects/structure/');
$pj = array_values(array_filter($d['projects'], static fn (array $p): bool => $p['project_id'] === $p1))[0] ?? [];
ok($c === 200 && count($pj['modules'] ?? []) === 2, 'project restored: back with both modules');
[$c, $b] = act($lena, '/projects/structure/module.php', ['module' => $m2, 'name' => 'SMOKE Stock']);
ok($c === 200 && one('SELECT name FROM project_modules WHERE id = :id', ['id' => $m2]) === 'SMOKE Stock' && (int) one('SELECT project_id FROM project_modules WHERE id = :id', ['id' => $m2]) === $p1, 'renaming a module leaves it in its project');
ok(act($lena, '/projects/structure/project.php', ['project' => 999999, 'name' => 'x'])[0] === 404 && act($lena, '/projects/structure/module-archive.php', ['module' => 999999])[0] === 404, 'a project or module that is not there: 404');
finish();
