-- 023: PROJECTS, MODULES and BUSINESS PROCESSES in that hierarchy (docs/build-specs/projects.md §7; the owner, 2026-12-24).
-- A PROJECT (an implementation: "Cidery go-live") has MODULES (a part of the system, usually one application — its catalog
-- key says which, so a ticket reported from that application's screens can be matched to the module), and a module has
-- BUSINESS PROCESSES (db/019's list; a process keeps its one level of parts under it, and a part is in its parent's module).
-- A process with no module stays valid: it is listed as not placed yet. Archived projects and modules leave the lists;
-- what already names them keeps them. Additive; no view changes. On an installed database:
--   sudo -n -u postgres psql -v ON_ERROR_STOP=1 -q -d <db> -f db/023_project_structure.sql
BEGIN;

CREATE TABLE projects (
    id          bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    name        text NOT NULL CHECK (length(name) BETWEEN 1 AND 120),
    description text CHECK (length(description) <= 2000),
    archived_at timestamptz,
    created_by  bigint REFERENCES members(id) ON DELETE SET NULL,
    created_at  timestamptz NOT NULL DEFAULT now(),
    updated_at  timestamptz NOT NULL DEFAULT now()
);
CREATE UNIQUE INDEX projects_name_idx ON projects (lower(name)) WHERE archived_at IS NULL;

CREATE TABLE project_modules (
    id          bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    project_id  bigint NOT NULL REFERENCES projects(id) ON DELETE RESTRICT,
    name        text NOT NULL CHECK (length(name) BETWEEN 1 AND 120),
    app_key     text CHECK (app_key ~ '^[a-z][a-z0-9_]{0,39}$'),       -- the application it is, when it is one (tickets.source_app)
    archived_at timestamptz,
    created_by  bigint REFERENCES members(id) ON DELETE SET NULL,
    created_at  timestamptz NOT NULL DEFAULT now(),
    updated_at  timestamptz NOT NULL DEFAULT now()
);
CREATE UNIQUE INDEX project_modules_name_idx ON project_modules (project_id, lower(name)) WHERE archived_at IS NULL;
CREATE INDEX project_modules_app_idx ON project_modules (app_key) WHERE app_key IS NOT NULL AND archived_at IS NULL;

ALTER TABLE business_processes ADD COLUMN module_id bigint REFERENCES project_modules(id) ON DELETE SET NULL;
CREATE INDEX business_processes_module_idx ON business_processes (module_id) WHERE module_id IS NOT NULL;

GRANT SELECT, INSERT, UPDATE, DELETE ON projects, project_modules TO helpdesk_rw;

COMMIT;
