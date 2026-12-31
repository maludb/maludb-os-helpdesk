<?php
declare(strict_types=1);
/**
 * Action `stakeholder_question_reopen` (log `stakeholder_question.reopen`; whoever asked it, or projects.write): the answer did not settle it — the question is open again, with what is
 * still not known. The earlier answer stays in the thread. follow_up (the words; needed).
 */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
hd_handler_begin();
$pdo = db();
$q = question_from_request($pdo);
if (!has_right('projects.write') && $q['asked_by'] !== (int) current_member_id()) {
    refuse(403, 'Whoever asked the question, or the project team, asks it again.');
}
$errors = [];
$body = project_words('follow_up', 20000, 'The follow-up', $errors);
if ($body === null && $errors === []) {
    $errors['follow_up'] = 'Say what the answer left open.';
}
if ($errors !== []) {
    hd_refuse_fields($errors);
}
hd_guard($pdo, static function () use ($pdo, $q, $body): void {
    $pdo->beginTransaction();
    reopen_question($pdo, $q['question_id'], $body, (int) current_member_id());
    question_log($pdo, $q, 'stakeholder_question.reopen', ['ticket_id' => $q['ticket_id'], 'before' => ['state' => 'answered'], 'after' => ['state' => 'open', 'number' => $q['number']]]);
    $pdo->commit();
});
hd_done('Asked ' . $q['number'] . ' again', $q['question_id'], hd_land(return_path('/projects/questions/' . $q['question_id']), 'reopened'), 'stakeholderQuestionChanged', ['stakeholder_question_id' => $q['question_id'], 'state' => 'open']);
