<?php
declare(strict_types=1);
/**
 * Action `stakeholder_question_follow_up` (log `stakeholder_question.follow_up`; anyone who may see the question): more about an open question, from either side — the stakeholder asks
 * which invoice, the developer says. It stays open. follow_up (the words; needed).
 */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
hd_handler_begin();
$pdo = db();
$q = question_from_request($pdo);
$errors = [];
$body = project_words('follow_up', 20000, 'What you add', $errors);
if ($body === null && $errors === []) {
    $errors['follow_up'] = 'Write what you want to add.';
}
if ($errors !== []) {
    hd_refuse_fields($errors);
}
hd_guard($pdo, static function () use ($pdo, $q, $body): void {
    $pdo->beginTransaction();
    follow_up_question($pdo, $q['question_id'], $body, (int) current_member_id());
    question_log($pdo, $q, 'stakeholder_question.follow_up', ['ticket_id' => $q['ticket_id'], 'after' => ['number' => $q['number']]]);
    $pdo->commit();
});
hd_done('Added to ' . $q['number'], $q['question_id'], hd_land(return_path('/projects/questions/' . $q['question_id']), 'added'), 'stakeholderQuestionChanged', ['stakeholder_question_id' => $q['question_id']]);
