-- 019: TEST CASES and BUSINESS PROCESSES (docs/build-specs/test-cases.md, slice 1; the owner's answers of 2026-12-23).
-- A test case says how to check one thing a business process must do: a module (an application), usually a screen
-- (the same four source_* columns a ticket has, db/017), a business process, an objective, what must be in place, and
-- ordered steps (do this / this should happen). Draft → Ready → Retired: any member writes drafts, a Lead makes them
-- Ready; `version` counts the changes to the steps of a Ready test case. A business process is a name in a short list
-- (one level of parents) that Leads keep; tickets and test cases choose from it. A ticket points at a test case and a
-- business process by id (the typed words of db/018 are replaced in db/020). Additive; no view changes.
BEGIN;

INSERT INTO hd_rights (right_key, description, sort_order) VALUES
 ('tests.read',   'See the test cases that are ready or retired, and their own drafts', 15),
 ('tests.write',  'Write test cases as drafts and change their own drafts', 16),
 ('tests.manage', 'Make a test case ready, change or retire any test case, and keep the list of business processes', 17);
INSERT INTO hd_role_rights (role_key, right_key)
SELECT r, k FROM unnest(ARRAY['user', 'collaborator', 'support', 'lead', 'admin']) r, unnest(ARRAY['tests.read', 'tests.write']) k
UNION ALL SELECT r, 'tests.manage' FROM unnest(ARRAY['lead', 'admin']) r;

CREATE TABLE business_processes (
    id          bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    name        text NOT NULL CHECK (length(name) BETWEEN 1 AND 120),
    parent_id   bigint REFERENCES business_processes(id) ON DELETE RESTRICT,
    archived_at timestamptz,
    created_by  bigint REFERENCES members(id) ON DELETE SET NULL,
    created_at  timestamptz NOT NULL DEFAULT now(),
    updated_at  timestamptz NOT NULL DEFAULT now(),
    CHECK (parent_id IS NULL OR parent_id <> id)
);
CREATE UNIQUE INDEX business_processes_name_idx ON business_processes (COALESCE(parent_id, 0), lower(name)) WHERE archived_at IS NULL;

CREATE SEQUENCE test_case_number_seq START 1001;

CREATE TABLE test_cases (
    id                  bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    number              text NOT NULL UNIQUE,                    -- TC-1001, set by trigger; never reused
    title               text NOT NULL CHECK (length(title) BETWEEN 1 AND 200),
    source_app          text CHECK (source_app ~ '^[a-z][a-z0-9_]{0,39}$'),      -- the module (an application's catalog key)
    source_path         text CHECK (length(source_path) BETWEEN 1 AND 1000),
    source_title        text CHECK (length(source_title) <= 200),
    source_url          text CHECK (length(source_url) <= 2000),
    business_process_id bigint REFERENCES business_processes(id) ON DELETE SET NULL,
    objective           text CHECK (length(objective) <= 4000),
    preconditions       text CHECK (length(preconditions) <= 4000),
    state               text NOT NULL DEFAULT 'draft' CHECK (state IN ('draft', 'ready', 'retired')),
    version             integer NOT NULL DEFAULT 1 CHECK (version >= 1),
    owner_member_id     bigint REFERENCES members(id) ON DELETE SET NULL,
    ready_at            timestamptz,
    ready_by            bigint REFERENCES members(id) ON DELETE SET NULL,
    retired_at          timestamptz,
    retired_by          bigint REFERENCES members(id) ON DELETE SET NULL,
    created_by          bigint REFERENCES members(id) ON DELETE SET NULL,
    created_at          timestamptz NOT NULL DEFAULT now(),
    updated_at          timestamptz NOT NULL DEFAULT now(),
    -- a screen needs its module; a module may stand alone (a test case about the whole application)
    CHECK ((source_path IS NULL) = (source_url IS NULL) AND (source_path IS NULL OR source_app IS NOT NULL))
);
CREATE INDEX test_cases_state_idx ON test_cases (state, source_app);
CREATE INDEX test_cases_source_idx ON test_cases (source_app, source_path) WHERE source_path IS NOT NULL;
CREATE INDEX test_cases_process_idx ON test_cases (business_process_id) WHERE business_process_id IS NOT NULL;
CREATE INDEX test_cases_owner_idx ON test_cases (owner_member_id) WHERE state = 'draft';
CREATE INDEX test_cases_title_trgm_idx ON test_cases USING gin (title gin_trgm_ops);

CREATE FUNCTION test_case_number() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    NEW.number := 'TC-' || nextval('test_case_number_seq');
    RETURN NEW;
END$$;
CREATE TRIGGER test_cases_number BEFORE INSERT ON test_cases FOR EACH ROW EXECUTE FUNCTION test_case_number();

CREATE TABLE test_case_steps (
    id           bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    test_case_id bigint NOT NULL REFERENCES test_cases(id) ON DELETE CASCADE,
    position     integer NOT NULL CHECK (position >= 1),
    action       text NOT NULL CHECK (length(action) BETWEEN 1 AND 2000),      -- do this
    expected     text CHECK (length(expected) BETWEEN 1 AND 2000),            -- this should happen
    created_at   timestamptz NOT NULL DEFAULT now(),
    updated_at   timestamptz NOT NULL DEFAULT now(),
    UNIQUE (test_case_id, position) DEFERRABLE INITIALLY DEFERRED
);

ALTER TABLE tickets
    ADD COLUMN test_case_id        bigint REFERENCES test_cases(id) ON DELETE SET NULL,
    ADD COLUMN business_process_id bigint REFERENCES business_processes(id) ON DELETE SET NULL;
CREATE INDEX tickets_test_case_idx ON tickets (test_case_id) WHERE test_case_id IS NOT NULL;
CREATE INDEX tickets_process_idx ON tickets (business_process_id) WHERE business_process_id IS NOT NULL;

GRANT SELECT, INSERT, UPDATE, DELETE ON business_processes, test_cases, test_case_steps TO helpdesk_rw;
GRANT USAGE, SELECT ON SEQUENCE test_case_number_seq TO helpdesk_rw;

COMMIT;
