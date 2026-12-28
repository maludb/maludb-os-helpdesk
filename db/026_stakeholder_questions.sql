-- 026: STAKEHOLDER QUESTIONS (docs/build-specs/stakeholder-questions.md; the owner, 2026-12-28). A developer meets a
-- question for the system owner, a business process owner or an SME ("the invoice says dunnage — what is it, and where
-- does it go?") and files it WITHOUT stopping work; a stakeholder answers later. A question may name a business process.
--   stakeholder_questions          SQ-1001…: the question, who it is for, what the asker was working on, its state
--   stakeholder_question_entries   the thread — answers, follow-ups, reopenings, the withdrawal: added to, never changed
-- States: open → answered (→ open again when reopened) ; withdrawn. Nothing is deleted.
-- No new rights: projects.read sees and answers, projects.write asks, projects.approve changes anyone's. The person a
-- question names sees and answers it whatever their rights (the application decides).
-- Additive. On an installed database:
--   sudo -n -u postgres psql -v ON_ERROR_STOP=1 -q -d <db> -f db/026_stakeholder_questions.sql
BEGIN;

CREATE SEQUENCE stakeholder_question_number_seq START 1001;

CREATE TABLE stakeholder_questions (
    id                  bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    number              text NOT NULL UNIQUE,                       -- SQ-1001, set by trigger; never reused
    question            text NOT NULL CHECK (length(question) BETWEEN 1 AND 500),
    detail              text CHECK (detail IS NULL OR length(detail) BETWEEN 1 AND 8000),
    business_process_id bigint REFERENCES business_processes(id) ON DELETE SET NULL,
    ask_kind            text CHECK (ask_kind IN ('system_owner', 'process_owner', 'sme')),      -- empty: anyone who knows
    ask_member_id       bigint REFERENCES members(id) ON DELETE SET NULL,                       -- the named person it is for
    ticket_id           bigint REFERENCES tickets(id) ON DELETE SET NULL,                       -- what the asker was working on
    backlog_item_id     bigint REFERENCES backlog_items(id) ON DELETE SET NULL,
    state               text NOT NULL DEFAULT 'open' CHECK (state IN ('open', 'answered', 'withdrawn')),
    asked_by            bigint REFERENCES members(id) ON DELETE SET NULL,
    answered_by         bigint REFERENCES members(id) ON DELETE SET NULL,                       -- who recorded the standing answer
    answered_at         timestamptz,
    created_at          timestamptz NOT NULL DEFAULT now(),
    updated_at          timestamptz NOT NULL DEFAULT now(),
    CHECK ((state = 'answered') = (answered_at IS NOT NULL))
);
CREATE INDEX stakeholder_questions_state_idx ON stakeholder_questions (state, created_at);
CREATE INDEX stakeholder_questions_process_idx ON stakeholder_questions (business_process_id) WHERE business_process_id IS NOT NULL;
CREATE INDEX stakeholder_questions_ask_member_idx ON stakeholder_questions (ask_member_id) WHERE ask_member_id IS NOT NULL;
CREATE INDEX stakeholder_questions_ticket_idx ON stakeholder_questions (ticket_id) WHERE ticket_id IS NOT NULL;
CREATE INDEX stakeholder_questions_item_idx ON stakeholder_questions (backlog_item_id) WHERE backlog_item_id IS NOT NULL;
CREATE INDEX stakeholder_questions_trgm_idx ON stakeholder_questions USING gin (question gin_trgm_ops);

CREATE FUNCTION stakeholder_question_number() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    NEW.number := 'SQ-' || nextval('stakeholder_question_number_seq');
    RETURN NEW;
END$$;
CREATE TRIGGER stakeholder_questions_number BEFORE INSERT ON stakeholder_questions FOR EACH ROW EXECUTE FUNCTION stakeholder_question_number();

-- the thread: what was answered, asked again, added and why it was withdrawn — never changed, never removed
CREATE TABLE stakeholder_question_entries (
    id            bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    question_id   bigint NOT NULL REFERENCES stakeholder_questions(id) ON DELETE CASCADE,
    kind          text NOT NULL CHECK (kind IN ('answer', 'follow_up', 'reopened', 'withdrawn')),
    body          text CHECK (body IS NULL OR length(body) BETWEEN 1 AND 20000),
    given_by_name text CHECK (given_by_name IS NULL OR length(given_by_name) BETWEEN 1 AND 120),   -- an answer recorded for someone: who gave it
    created_by    bigint REFERENCES members(id) ON DELETE SET NULL,
    created_at    timestamptz NOT NULL DEFAULT now(),
    CHECK (kind = 'withdrawn' OR body IS NOT NULL),
    CHECK (given_by_name IS NULL OR kind = 'answer')
);
CREATE INDEX stakeholder_question_entries_question_idx ON stakeholder_question_entries (question_id, id);

GRANT SELECT, INSERT, UPDATE ON stakeholder_questions TO helpdesk_rw;
GRANT SELECT, INSERT ON stakeholder_question_entries TO helpdesk_rw;
GRANT USAGE, SELECT ON SEQUENCE stakeholder_question_number_seq TO helpdesk_rw;

COMMIT;
