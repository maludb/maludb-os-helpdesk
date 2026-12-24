-- 022: PROJECTS — the structure (docs/build-specs/projects.md, slice 1). The menu section "Projects" under "Work".
-- A ticket a user entered becomes a BACKLOG ITEM (BL-1001…); the team adds its ARTIFACTS (the story, the acceptance
-- criteria, a design note, a test plan, and the BUILD PROMPT an agent will run to build the code); the item is submitted
-- and a Lead APPROVES the prompt or sends it back. Every decision is kept with the exact words of the prompt it was
-- made on (backlog_decisions). A SPRINT is a named stretch of time items are planned into.
-- An item's artifacts change only while it is a draft: what was approved is what is there.
-- States: draft → awaiting_approval → approved (→ in_build → done: the slice that runs the agent) ; dropped.
-- Additive; no view changes. On an installed database:
--   sudo -n -u postgres psql -v ON_ERROR_STOP=1 -q -d <db> -f db/022_projects.sql
BEGIN;

INSERT INTO hd_rights (right_key, description, sort_order) VALUES
 ('projects.read',    'See the backlog, the sprints and the approvals', 18),
 ('projects.write',   'Create backlog items, write their artifacts and submit them for approval', 19),
 ('projects.approve', 'Approve a build prompt or send it back, keep the sprints, and drop backlog items', 20);
INSERT INTO hd_role_rights (role_key, right_key)
SELECT r, 'projects.read' FROM unnest(ARRAY['collaborator', 'support', 'lead', 'admin']) r
UNION ALL SELECT r, 'projects.write' FROM unnest(ARRAY['support', 'lead', 'admin']) r
UNION ALL SELECT r, 'projects.approve' FROM unnest(ARRAY['lead', 'admin']) r;

CREATE TABLE sprints (
    id         bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    name       text NOT NULL CHECK (length(name) BETWEEN 1 AND 120),
    goal       text CHECK (length(goal) <= 2000),
    starts_on  date,
    ends_on    date,
    state      text NOT NULL DEFAULT 'planned' CHECK (state IN ('planned', 'active', 'closed')),
    created_by bigint REFERENCES members(id) ON DELETE SET NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    CHECK (starts_on IS NULL OR ends_on IS NULL OR ends_on >= starts_on)
);
CREATE UNIQUE INDEX sprints_name_idx ON sprints (lower(name));

CREATE SEQUENCE backlog_item_number_seq START 1001;

CREATE TABLE backlog_items (
    id              bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    number          text NOT NULL UNIQUE,                       -- BL-1001, set by trigger; never reused
    title           text NOT NULL CHECK (length(title) BETWEEN 1 AND 200),
    description     text CHECK (length(description) <= 20000),
    kind            text NOT NULL DEFAULT 'story' CHECK (kind IN ('story', 'defect', 'task')),
    priority        text NOT NULL DEFAULT 'normal' CHECK (priority IN ('low', 'normal', 'high', 'urgent')),
    state           text NOT NULL DEFAULT 'draft' CHECK (state IN ('draft', 'awaiting_approval', 'approved', 'in_build', 'done', 'dropped')),
    ticket_id       bigint REFERENCES tickets(id) ON DELETE SET NULL,      -- the ticket it came from (a ticket may have several items)
    sprint_id       bigint REFERENCES sprints(id) ON DELETE SET NULL,
    owner_member_id bigint REFERENCES members(id) ON DELETE SET NULL,
    submitted_at    timestamptz,
    submitted_by    bigint REFERENCES members(id) ON DELETE SET NULL,
    approved_at     timestamptz,
    approved_by     bigint REFERENCES members(id) ON DELETE SET NULL,
    created_by      bigint REFERENCES members(id) ON DELETE SET NULL,
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX backlog_items_state_idx ON backlog_items (state, updated_at DESC);
CREATE INDEX backlog_items_ticket_idx ON backlog_items (ticket_id) WHERE ticket_id IS NOT NULL;
CREATE INDEX backlog_items_sprint_idx ON backlog_items (sprint_id) WHERE sprint_id IS NOT NULL;
CREATE INDEX backlog_items_title_trgm_idx ON backlog_items USING gin (title gin_trgm_ops);

CREATE FUNCTION backlog_item_number() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    NEW.number := 'BL-' || nextval('backlog_item_number_seq');
    RETURN NEW;
END$$;
CREATE TRIGGER backlog_items_number BEFORE INSERT ON backlog_items FOR EACH ROW EXECUTE FUNCTION backlog_item_number();

CREATE TABLE backlog_artifacts (
    id              bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    backlog_item_id bigint NOT NULL REFERENCES backlog_items(id) ON DELETE CASCADE,
    kind            text NOT NULL CHECK (kind IN ('story', 'acceptance', 'design', 'test_plan', 'build_prompt', 'other')),
    title           text CHECK (length(title) <= 200),
    body            text NOT NULL CHECK (length(body) BETWEEN 1 AND 40000),
    created_by      bigint REFERENCES members(id) ON DELETE SET NULL,
    updated_by      bigint REFERENCES members(id) ON DELETE SET NULL,
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX backlog_artifacts_item_idx ON backlog_artifacts (backlog_item_id, id);
-- one build prompt an item: it is the thing that is approved
CREATE UNIQUE INDEX backlog_artifacts_prompt_idx ON backlog_artifacts (backlog_item_id) WHERE kind = 'build_prompt';

-- what was decided, by whom, on which words: never changed, never removed with the artifact
CREATE TABLE backlog_decisions (
    id              bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    backlog_item_id bigint NOT NULL REFERENCES backlog_items(id) ON DELETE CASCADE,
    decision        text NOT NULL CHECK (decision IN ('submitted', 'approved', 'sent_back', 'taken_back', 'dropped')),
    note            text CHECK (length(note) <= 4000),
    prompt          text,                                        -- the build prompt as it stood when this was decided
    prompt_sha256   text CHECK (prompt_sha256 ~ '^[0-9a-f]{64}$'),
    member_id       bigint REFERENCES members(id) ON DELETE SET NULL,
    decided_at      timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX backlog_decisions_item_idx ON backlog_decisions (backlog_item_id, id);

GRANT SELECT, INSERT, UPDATE, DELETE ON sprints, backlog_items, backlog_artifacts TO helpdesk_rw;
GRANT SELECT, INSERT ON backlog_decisions TO helpdesk_rw;
GRANT USAGE, SELECT ON SEQUENCE backlog_item_number_seq TO helpdesk_rw;

COMMIT;
