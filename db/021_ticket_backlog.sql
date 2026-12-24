-- db/021: a ticket entered for the backlog — work for the project team's sprint or test, not a request of the person who typed it.
-- "Who is it for" on the ticket form: Me, Backlog, Someone else here, A customer or outside person. The requester of a backlog
-- ticket stays the person who entered it (they hear about it and can follow it); this flag says it belongs to the team's backlog.
-- Additive. On an installed database: sudo -n -u postgres psql -v ON_ERROR_STOP=1 -q -d <db> -f db/021_ticket_backlog.sql
ALTER TABLE tickets ADD COLUMN backlog boolean NOT NULL DEFAULT false;
CREATE INDEX tickets_backlog_idx ON tickets (queue_id) WHERE backlog;
