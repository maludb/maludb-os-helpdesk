<?php
declare(strict_types=1);
/**
 * Action `stakeholder_question_answer` (log `stakeholder_question.answer`; a person, never an agent; projects.read, or the person the question is put to): the answer to an open question,
 * or a better answer to an answered one — the new answer stands, the earlier one stays in the thread. answer (the words), given_by (the name of whoever gave it, when it is recorded for them).
 */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
hd_handler_begin();
require_human();
$pdo = db();
$q = question_from_request($pdo);
if (!has_right('projects.read') && $q['ask_member_id'] !== (int) current_member_id()) {
    refuse(403, 'The question is answered by the person it was put to, or by the project team.');
}
$errors = [];
$body = project_words('answer', 20000, 'The answer', $errors);
if ($body === null && $errors === []) {
    $errors['answer'] = 'Write the answer.';
}
$givenBy = project_words('given_by', 120, 'The name of who gave it', $errors);
if ($errors !== []) {
    hd_refuse_fields($errors);
}
hd_guard($pdo, static function () use ($pdo, $q, $body, $givenBy): void {
    $pdo->beginTransaction();
    $from = answer_question($pdo, $q['question_id'], $body, $givenBy, (int) current_member_id());
    question_log($pdo, $q, 'stakeholder_question.answer', ['ticket_id' => $q['ticket_id'], 'before' => ['state' => $from], 'after' => ['state' => 'answered', 'number' => $q['number'], 'recorded_for_someone' => $givenBy !== null]]);
    $pdo->commit();
});
hd_done('Answered ' . $q['number'], $q['question_id'], hd_land(return_path('/projects/questions/' . $q['question_id']), 'answered'), 'stakeholderQuestionChanged', ['stakeholder_question_id' => $q['question_id'], 'state' => 'answered']);
