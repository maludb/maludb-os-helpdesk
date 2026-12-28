<?php
declare(strict_types=1);
/**
 * Action `stakeholder_question_withdraw` (log `stakeholder_question.withdraw`; an open question by whoever asked it (projects.write), any question by a lead): nobody needs the answer
 * any more. It keeps its thread and leaves the lists of open and answered questions. note (why).
 */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
hd_handler_begin();
$pdo = db();
$q = question_from_request($pdo);
if ($q['state'] === 'withdrawn') {
    refuse(422, 'It was already withdrawn.');
}
if (!question_may($q)['withdraw']) {
    refuse(403, $q['state'] === 'open' ? 'Only whoever asked the question, or a lead, withdraws it.' : 'Only a lead withdraws an answered question.');
}
$errors = [];
$note = project_words('note', 4000, 'The note', $errors);
if ($errors !== []) {
    hd_refuse_fields($errors);
}
hd_guard($pdo, static function () use ($pdo, $q, $note): void {
    $pdo->beginTransaction();
    $from = withdraw_question($pdo, $q['question_id'], $note, (int) current_member_id());
    question_log($pdo, $q, 'stakeholder_question.withdraw', ['ticket_id' => $q['ticket_id'], 'before' => ['state' => $from], 'after' => ['state' => 'withdrawn', 'number' => $q['number']]]);
    $pdo->commit();
});
hd_done('Withdrew ' . $q['number'], $q['question_id'], hd_land(return_path('/projects/questions/' . $q['question_id']), 'withdrawn'), 'stakeholderQuestionChanged', ['stakeholder_question_id' => $q['question_id'], 'state' => 'withdrawn']);
