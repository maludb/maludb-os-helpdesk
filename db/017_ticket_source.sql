-- 017: WHERE A TICKET WAS REPORTED FROM (docs/crp-proposal.md §4.1; the owner's request of 2026-12-23). The Helpdesk
-- button of another application sends its key, the address of the screen and the screen's title; a ticket filed that
-- way keeps them. `source_path` is the address's path and query: the key "Existing tickets for this page" matches on.
-- A hint from the person's browser, never an authority: nothing is granted or hidden by it. Additive; no view changes.
BEGIN;

ALTER TABLE tickets
    ADD COLUMN source_app   text CHECK (source_app ~ '^[a-z][a-z0-9_]{0,39}$'),
    ADD COLUMN source_path  text CHECK (length(source_path) BETWEEN 1 AND 1000),
    ADD COLUMN source_title text CHECK (length(source_title) <= 200),
    ADD COLUMN source_url   text CHECK (length(source_url) <= 2000),
    ADD CONSTRAINT tickets_source_whole CHECK ((source_app IS NULL) = (source_path IS NULL) AND (source_app IS NULL) = (source_url IS NULL));
CREATE INDEX tickets_source_idx ON tickets (source_app, source_path) WHERE source_app IS NOT NULL;

COMMIT;
