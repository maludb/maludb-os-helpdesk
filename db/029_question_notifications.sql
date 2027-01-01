-- 029: TELLING PEOPLE ABOUT THE QUESTION BOARD (docs/build-specs/stakeholder-questions.md §9; the owner, 2027-01-01).
--   question_posted      a question is posted on the board: everyone on the board, in the application (email when they choose it)
--   question_put_to_me   a question is put to me by name (email by default)
--   question_answered    someone responds to a question I asked, or a response is marked as the answer (email by default)
--   notifications.stakeholder_question_id   the question a notice is about: its title opens it
-- Additive. On an installed database:
--   sudo -n -u postgres psql -v ON_ERROR_STOP=1 -q -d <db> -f db/029_question_notifications.sql
BEGIN;

ALTER TABLE notifications DROP CONSTRAINT IF EXISTS notifications_kind_check;
ALTER TABLE notifications ADD CONSTRAINT notifications_kind_check CHECK (kind IN ('assigned', 'replied', 'noted', 'mentioned', 'sla_warning', 'sla_breached', 'rated',
    'pending_elapsed', 'escalated', 'followed_changed', 'new_in_queue', 'created', 'cc_added', 'survey', 'question_posted', 'question_put_to_me', 'question_answered'));
ALTER TABLE notifications ADD COLUMN stakeholder_question_id bigint REFERENCES stakeholder_questions(id) ON DELETE CASCADE;

CREATE OR REPLACE VIEW mcp_notifications WITH (security_barrier = true) AS
SELECT n.id AS notification_id, n.kind, n.ticket_id, n.title, n.body, n.read_at, n.created_at, n.stakeholder_question_id
  FROM notifications n WHERE n.member_id = app_current_member_id();

-- email by default for the two that are about me; people who saved their choices before gain them too
ALTER TABLE notification_prefs ALTER COLUMN kinds SET DEFAULT '{assigned,replied,mentioned,sla_warning,sla_breached,pending_elapsed,escalated,question_put_to_me,question_answered}';
UPDATE notification_prefs SET kinds = kinds || ARRAY['question_put_to_me', 'question_answered'] WHERE NOT kinds && ARRAY['question_put_to_me', 'question_answered'];

COMMIT;
