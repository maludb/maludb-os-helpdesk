<?php
declare(strict_types=1);
/**
 * Actions `stakeholder_question_ask` / `stakeholder_question_update` (by the presence of `stakeholder_question`; logs `stakeholder_question.ask` / `stakeholder_question.update`,
 * before/after of the changed fields — never the words of the detail). Asking: anyone on the board (questions.use), a person or an agent. Changing: an open question, by whoever asked it or a lead.
 * question (the question itself — the only field needed), detail (where it came up, what is known), business_process (optional), ask_kind (system_owner | process_owner | sme, or empty:
 * anyone who knows), ask_member (the named person it is for), ticket and backlog_item (what the asker was working on). A field left out stays.
 */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
hd_handler_begin();
$pdo = db();
$me = (int) current_member_id();
$id = request_integer('stakeholder_question');
$cur = null;
if ($id !== null) {
    $cur = question_from_request($pdo);
    if ($cur['state'] !== 'open') {
        refuse(422, 'Only an open question can be changed.');
    }
    if (!question_may($cur)['edit']) {
        refuse(403, 'Only whoever asked the question, or a lead, changes it.');
    }
} else {
    require_question_board();
}
$errors = [];
$question = req_has('question') ? trim((string) preg_replace('/\s+/u', ' ', (string) req_val('question'))) : (string) ($cur['question'] ?? '');
if ($question === '' || mb_strlen($question) > 500) {
    $errors['question'] = 'Write the question, in up to 500 characters. More goes in the detail.';
}
$detail = project_words('detail', 8000, 'The detail', $errors, $cur['detail'] ?? null);
$process = hd_ref($pdo, 'business_process', $cur['business_process_id'] ?? null, 'SELECT 1 FROM business_processes WHERE id = :id AND (archived_at IS NULL OR id = ' . (int) ($cur['business_process_id'] ?? 0) . ')', 'business process', $errors);
$askKind = req_has('ask_kind') ? ((string) req_val('ask_kind') === '' ? null : (string) req_val('ask_kind')) : ($cur['ask_kind'] ?? null);
if ($askKind !== null && !isset(QUESTION_ASK_KINDS[$askKind])) {
    $errors['ask_kind'] = 'It is for the system owner (system_owner), the business process owner (process_owner), a subject matter expert (sme), or left empty.';
}
$askMember = hd_ref($pdo, 'ask_member', $cur['ask_member_id'] ?? null, "SELECT 1 FROM members WHERE id = :id AND member_kind = 'human' AND status = 'active'", 'person', $errors);
$item = hd_ref($pdo, 'backlog_item', $cur['backlog_item_id'] ?? null, 'SELECT 1 FROM backlog_items WHERE id = :id' . (has_right('projects.read') ? '' : ' AND false'), 'backlog item', $errors);   // the backlog is the project team's to name
$ticket = $cur['ticket_id'] ?? null;
if (req_has('ticket')) {
    $ticket = request_integer('ticket');
    if ($ticket !== null && $ticket !== ($cur['ticket_id'] ?? null) && !can_see_ticket($ticket)) {
        $errors['ticket'] = 'That ticket is not here.';
    }
}
if ($errors !== []) {
    hd_refuse_fields($errors);
}
$f = ['question' => $question, 'detail' => $detail, 'business_process_id' => $process, 'ask_kind' => $askKind, 'ask_member_id' => $askMember, 'ticket_id' => $ticket, 'backlog_item_id' => $item];
$loggable = static fn (array $q): array => ['question' => $q['question'], 'has_detail' => $q['detail'] !== null, 'business_process_id' => $q['business_process_id'], 'ask_kind' => $q['ask_kind'], 'ask_member_id' => $q['ask_member_id'],
    'ticket_id' => $q['ticket_id'], 'backlog_item_id' => $q['backlog_item_id']];
$new = hd_guard($pdo, static function () use ($pdo, $me, $id, $cur, $f, $loggable): array {
    $pdo->beginTransaction();
    $newId = save_question($pdo, $id, $f, $me);
    $after = find_question($pdo, $newId);
    if ($cur === null) {
        question_log($pdo, $after, 'stakeholder_question.ask', ['ticket_id' => $f['ticket_id'], 'after' => ['number' => $after['number'], 'state' => 'open'] + $loggable($after)]);
        question_notify_posted($pdo, $after, $me);                                       // db/029: the board is told; the person it names, that it is theirs
    } else {
        $d = hd_diff($loggable($cur), $loggable($after));
        if ($d['after'] !== []) {
            question_log($pdo, $after, 'stakeholder_question.update', ['before' => $d['before'], 'after' => $d['after']]);
        }
    }
    $pdo->commit();
    return $after;
});
hd_done(($id === null ? 'Asked ' : 'Saved ') . $new['number'] . ' — ' . $new['question'], $new['question_id'], hd_land(return_path('/projects/questions/' . $new['question_id']), $id === null ? 'asked' : 'saved'), 'stakeholderQuestionChanged',
    ['stakeholder_question_id' => $new['question_id'], 'number' => $new['number']]);
