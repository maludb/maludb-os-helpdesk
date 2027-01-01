<?php
declare(strict_types=1);
/**
 * Action `stakeholder_question_resolve` (log `stakeholder_question.resolve`; a person, never an agent: whoever asked the question, or a lead): this response settled it. The question
 * is answered and the response stands as its answer; on an answered question it replaces the one chosen before. entry (the response's id; needed).
 */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
hd_handler_begin();
require_human();
$pdo = db();
$q = question_from_request($pdo);
if ($q['state'] === 'withdrawn') {
    refuse(422, 'The question was withdrawn.');
}
if (!question_may($q)['resolve']) {
    refuse(403, 'Whoever asked the question, or a lead, says which response settled it.');
}
$entry = request_integer('entry');
if ($entry === null) {
    hd_refuse_fields(['entry' => 'Choose the response that settled it.']);
}
if ($entry === $q['answer_entry_id']) {
    refuse(422, 'That response is already the answer.');
}
hd_guard($pdo, static function () use ($pdo, $q, $entry): void {
    $pdo->beginTransaction();
    $from = resolve_question($pdo, $q['question_id'], $entry, (int) current_member_id());
    question_notify_resolved($pdo, $q, $entry, (int) current_member_id());           // db/029: the asker, and whoever wrote the response
    question_log($pdo, $q, 'stakeholder_question.resolve', ['ticket_id' => $q['ticket_id'], 'before' => ['state' => $from], 'after' => ['state' => 'answered', 'number' => $q['number'], 'entry_id' => $entry]]);
    $pdo->commit();
});
hd_done('Answered ' . $q['number'], $q['question_id'], hd_land(return_path('/projects/questions/' . $q['question_id']), 'answered'), 'stakeholderQuestionChanged', ['stakeholder_question_id' => $q['question_id'], 'state' => 'answered']);
