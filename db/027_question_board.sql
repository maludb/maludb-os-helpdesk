-- 027: THE QUESTION BOARD (docs/build-specs/stakeholder-questions.md §8; the owner, 2026-12-31). Stakeholder questions
-- (db/026) widen into one board of open questions for everyone who signs in: anyone posts a question, anyone responds,
-- and a question stays OPEN until its asker (or a lead) marks the response that settled it.
--   questions.use                         the right to see the board, post and respond: every role
--   stakeholder_questions.answer_entry_id the response that settled it (the standing answer); resolved_by who said so
--   …asked_agent_name / entries.agent_name  set when an agent wrote it from a terminal on a person's behalf (bin/question)
-- An entry of kind 'answer' is now a RESPONSE: it no longer closes the question. Nothing is deleted.
-- Additive. On an installed database:
--   sudo -n -u postgres psql -v ON_ERROR_STOP=1 -q -d <db> -f db/027_question_board.sql
BEGIN;

INSERT INTO hd_rights (right_key, description, sort_order) VALUES
 ('questions.use', 'See the open questions, post one and respond', 21);
INSERT INTO hd_role_rights (role_key, right_key)
SELECT r, 'questions.use' FROM unnest(ARRAY['user', 'collaborator', 'support', 'lead', 'admin']) r;

ALTER TABLE stakeholder_questions
    ADD COLUMN answer_entry_id  bigint REFERENCES stakeholder_question_entries(id) ON DELETE SET NULL,   -- the response that settled it
    ADD COLUMN resolved_by      bigint REFERENCES members(id) ON DELETE SET NULL,                        -- who marked it answered
    ADD COLUMN asked_agent_name text CHECK (asked_agent_name IS NULL OR length(asked_agent_name) BETWEEN 1 AND 120);
ALTER TABLE stakeholder_question_entries
    ADD COLUMN agent_name text CHECK (agent_name IS NULL OR length(agent_name) BETWEEN 1 AND 120);

-- questions answered under db/026: their latest answer is the one that stands, marked by whoever gave it
UPDATE stakeholder_questions q
   SET answer_entry_id = (SELECT max(e.id) FROM stakeholder_question_entries e WHERE e.question_id = q.id AND e.kind = 'answer'),
       resolved_by = q.answered_by
 WHERE q.state = 'answered';

COMMIT;
