-- 018: A TICKET'S CONTEXT beside where it was reported from (db/017): the test case it is about, when it is about an
-- existing one, and the business process. Both are words a person types (docs/crp-proposal.md §4.2); no list of test
-- cases or processes exists in Help Desk yet. Additive; no view changes.
BEGIN;

ALTER TABLE tickets
    ADD COLUMN test_case        text CHECK (length(test_case) BETWEEN 1 AND 200),
    ADD COLUMN business_process text CHECK (length(business_process) BETWEEN 1 AND 200);

COMMIT;
