<?php
declare(strict_types=1);
/**
 * /projects/questions/{id} — one question of the board (screen `stakeholder-question-view`; questions.use): the question, who it is
 * for, what the asker was working on, the response chosen as its answer, and the thread — every response, reopening and the withdrawal.
 */
require_once dirname(__DIR__, 3) . '/app/features/projects/handler.php';
$pdo = db();
$q = question_from_request($pdo);
require_human();
$entries = find_question_entries($pdo, $q['question_id']);
$may = question_may($q);
log_activity($pdo, 'screen.view', null, null, ['screen' => 'stakeholder-question-view', 'after' => ['stakeholder_question_id' => $q['question_id']]]);
if (wants_json()) {
    respond_screen(['question' => present_question($q), 'thread' => array_map('present_question_entry', $entries), 'may' => $may]);
}
render_screen($q['number'] . ' ' . $q['question'], view('projects/question.php', ['q' => $q, 'entries' => $entries, 'may' => $may, 'canList' => has_right('projects.read'), 'board' => question_board(), 'tz' => member_timezone(), 'here' => here_url(),
    'notice' => hd_notice($_GET['notice'] ?? null, ['asked' => ['success', 'The question is posted. It waits for responses.'], 'responded' => ['success', 'Your response is on the question.'], 'saved' => ['success', 'Saved.'], 'answered' => ['success', 'Answered. The response that settled it stands at the top.'],
        'reopened' => ['success', 'Asked again: it is open.'], 'added' => ['success', 'Added to the question.'], 'withdrawn' => ['success', 'The question was withdrawn.']])]),
    ['activeNav' => 'questions', 'screen' => 'stakeholder-question-view', 'entity' => 'stakeholder_question', 'recordId' => (string) $q['question_id']]);
