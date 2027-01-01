<?php
declare(strict_types=1);
/**
 * Action `stakeholder_question_answer` (log `stakeholder_question.answer`; anyone on the board — questions.use — a person or an agent): a response to an open or an answered question.
 * It joins the thread and the question stays as it was: its asker, or a lead, marks the response that settled it (`stakeholder_question_resolve`). answer (the words), given_by (the
 * name of whoever gave it, when it is recorded for them), settles = yes (the asker or a lead, a person: this response is the answer — also logs `stakeholder_question.resolve`).
 */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
hd_handler_begin();
$pdo = db();
$q = question_from_request($pdo);
$may = question_may($q);
if ($q['state'] === 'withdrawn') {
    refuse(422, 'The question was withdrawn; it takes no response.');
}
if (!$may['answer']) {
    refuse(403, 'You may not respond to this question.');
}
$settles = request_string('settles') === 'yes';
if ($settles && !$may['resolve']) {
    refuse(403, 'Whoever asked the question, or a lead, says which response settled it — a person, never an agent.');
}
$errors = [];
$body = project_words('answer', 20000, 'The response', $errors);
if ($body === null && $errors === []) {
    $errors['answer'] = 'Write the response.';
}
$givenBy = project_words('given_by', 120, 'The name of who gave it', $errors);
if ($errors !== []) {
    hd_refuse_fields($errors);
}
hd_guard($pdo, static function () use ($pdo, $q, $body, $givenBy, $settles): void {
    $pdo->beginTransaction();
    $me = (int) current_member_id();
    $entry = answer_question($pdo, $q['question_id'], $body, $givenBy, $me);
    question_log($pdo, $q, 'stakeholder_question.answer', ['ticket_id' => $q['ticket_id'], 'after' => ['number' => $q['number'], 'entry_id' => $entry, 'recorded_for_someone' => $givenBy !== null]]);
    if (!$settles) {
        question_notify_response($pdo, $q, $entry, $body, $givenBy ?? question_author_words(current_member()['display_name'] ?? null, current_member()['member_kind'] ?? null, null), $me);   // db/029
    } else {
        $from = resolve_question($pdo, $q['question_id'], $entry, $me);
        question_notify_resolved($pdo, $q, $entry, $me);
        question_log($pdo, $q, 'stakeholder_question.resolve', ['ticket_id' => $q['ticket_id'], 'before' => ['state' => $from], 'after' => ['state' => 'answered', 'number' => $q['number'], 'entry_id' => $entry]]);
    }
    $pdo->commit();
});
hd_done(($settles ? 'Answered ' : 'Responded to ') . $q['number'], $q['question_id'], hd_land(return_path('/projects/questions/' . $q['question_id']), $settles ? 'answered' : 'responded'), 'stakeholderQuestionChanged',
    ['stakeholder_question_id' => $q['question_id'], 'state' => $settles ? 'answered' : $q['state']]);
