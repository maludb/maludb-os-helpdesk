<?php
declare(strict_types=1);
/** /projects/approvals — the build prompts waiting for approval, the oldest first, and what was decided lately (screen `project-approvals`; projects.read; projects.approve decides). */
require_once dirname(__DIR__, 2) . '/app/features/projects/handler.php';
require_right('projects.read');
require_human();
$pdo = db();
$rows = find_backlog_items($pdo, ['state' => 'awaiting_approval'], 100);
usort($rows, static fn (array $a, array $b): int => [$a['submitted_at'], $a['backlog_item_id']] <=> [$b['submitted_at'], $b['backlog_item_id']]);
foreach ($rows as &$r) {
    $r['prompt'] = backlog_prompt($pdo, $r['backlog_item_id']);
}
unset($r);
$recent = find_recent_decisions($pdo);
log_screen_view($pdo, 'project-approvals');
if (wants_json()) {
    respond_screen(['waiting' => array_map(static fn (array $r): array => present_backlog_item($r) + ['build_prompt' => $r['prompt']], $rows), 'decided' => array_map('present_backlog_decision', $recent), 'can_approve' => has_right('projects.approve')]);
}
render_screen('Approvals', view('projects/approvals.php', ['rows' => $rows, 'recent' => $recent, 'approve' => has_right('projects.approve'), 'tz' => member_timezone(), 'here' => here_url(),
    'notice' => hd_notice($_GET['notice'] ?? null, ['approved' => ['success', 'Approved: the build prompt may be run as it stands.'], 'sent_back' => ['success', 'Sent back: it is a draft again.']])]),
    ['activeNav' => 'approvals', 'screen' => 'project-approvals', 'entity' => 'backlog_item']);
