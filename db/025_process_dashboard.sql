-- 025: A DASHBOARD FOR EACH BUSINESS PROCESS (the owner, 2026-12-24: users want, for each business process, its
-- description, its history, the tickets attached to it and the sprints that have updated it).
--   business_processes.description      what the process is, in the words of the people who run it
--   backlog_items.business_process_id   the process a backlog item changes; when empty, the process of its ticket counts
-- Additive. On an installed database:
--   sudo -n -u postgres psql -v ON_ERROR_STOP=1 -q -d <db> -f db/025_process_dashboard.sql
BEGIN;

ALTER TABLE business_processes ADD COLUMN description text CHECK (description IS NULL OR length(description) BETWEEN 1 AND 4000);

ALTER TABLE backlog_items ADD COLUMN business_process_id bigint REFERENCES business_processes(id) ON DELETE SET NULL;
CREATE INDEX backlog_items_process_idx ON backlog_items (business_process_id) WHERE business_process_id IS NOT NULL;
CREATE INDEX IF NOT EXISTS tickets_business_process_idx ON tickets (business_process_id) WHERE business_process_id IS NOT NULL;

COMMIT;
