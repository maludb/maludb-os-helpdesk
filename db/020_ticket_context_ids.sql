-- 020: the typed words of db/018 give way to the ids of db/019. A ticket that holds words keeps them, lossless, in its
-- custom values (`test_case_words`, `business_process_words`) before the two columns go.
BEGIN;

UPDATE tickets SET custom_values = custom_values
        || CASE WHEN test_case IS NULL THEN '{}'::jsonb ELSE jsonb_build_object('test_case_words', test_case) END
        || CASE WHEN business_process IS NULL THEN '{}'::jsonb ELSE jsonb_build_object('business_process_words', business_process) END
 WHERE test_case IS NOT NULL OR business_process IS NOT NULL;
ALTER TABLE tickets DROP COLUMN test_case, DROP COLUMN business_process;

COMMIT;
