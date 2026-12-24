<?php
declare(strict_types=1);

/** Projects — the JSON shapes. */
function present_backlog_item(array $b): array
{
    return ['backlog_item_id' => $b['backlog_item_id'], 'number' => $b['number'], 'title' => $b['title'], 'description' => $b['description'], 'kind' => $b['kind'], 'priority' => $b['priority'],
            'state' => $b['state'], 'state_label' => BACKLOG_STATES[$b['state']][0],
            'ticket' => empty($b['ticket_visible']) ? null : ['ticket_id' => $b['ticket_id'], 'number' => $b['ticket_number'], 'subject' => $b['ticket_subject']],
            'sprint' => $b['sprint_id'] === null ? null : ['sprint_id' => $b['sprint_id'], 'name' => $b['sprint_name']],
            'business_process' => $b['process_id'] === null ? null : ['business_process_id' => $b['process_id'], 'label' => $b['business_process'], 'from_ticket' => $b['business_process_id'] === null],
            'owner' => $b['owner_member_id'] === null ? null : ['member_id' => $b['owner_member_id'], 'name' => $b['owner_name']],
            'artifact_count' => $b['artifact_count'], 'has_build_prompt' => $b['has_prompt'],
            'submitted' => $b['submitted_at'] === null ? null : ['at' => json_ts($b['submitted_at']), 'by' => $b['submitted_by_name']],
            'approved' => $b['approved_at'] === null ? null : ['at' => json_ts($b['approved_at']), 'by' => $b['approved_by_name']],
            'updated_at' => json_ts($b['updated_at'])];
}

function present_backlog_artifact(array $a): array
{
    return ['artifact_id' => $a['artifact_id'], 'kind' => $a['kind'], 'kind_label' => ARTIFACT_KINDS[$a['kind']], 'title' => $a['title'], 'body' => $a['body'],
            'updated_by' => $a['updated_by_name'], 'updated_at' => json_ts($a['updated_at'])];
}

function present_backlog_decision(array $d): array
{
    return ['decision' => $d['decision'], 'note' => $d['note'], 'by' => $d['member_name'], 'at' => json_ts($d['decided_at'])]
        + (isset($d['number']) ? ['backlog_item_id' => (int) $d['backlog_item_id'], 'number' => $d['number'], 'title' => $d['title']] : ['prompt_sha256' => $d['prompt_sha256']]);
}

function present_sprint(array $s): array
{
    return ['sprint_id' => $s['sprint_id'], 'name' => $s['name'], 'goal' => $s['goal'], 'starts_on' => $s['starts_on'], 'ends_on' => $s['ends_on'], 'state' => $s['state'],
            'items' => $s['item_count'], 'approved' => $s['approved_count'], 'done' => $s['done_count']];
}
