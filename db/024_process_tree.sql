-- 024: BUSINESS PROCESSES TO ANY DEPTH (the owner, 2026-12-24: "Maintain Ingredient Inventory" includes "Maintain Item
-- Class", which includes "Add Item Class", "Edit Item Class", "Delete Item Class"). db/019 allowed one level of parts; the
-- column (parent_id) never limited it — the application did. Three helpers so every list, label and filter reads the tree
-- the same way. No table changes. On an installed database:
--   sudo -n -u postgres psql -v ON_ERROR_STOP=1 -q -d <db> -f db/024_process_tree.sql
BEGIN;

-- The names from the top of the tree down to this process. Stops after 50 levels, so a loop made by hand cannot hang a page.
CREATE FUNCTION business_process_names(p_id bigint) RETURNS text[] LANGUAGE sql STABLE AS $$
    WITH RECURSIVE up AS (
        SELECT id, parent_id, name, 1 AS n FROM business_processes WHERE id = p_id
        UNION ALL
        SELECT b.id, b.parent_id, b.name, up.n + 1 FROM business_processes b JOIN up ON b.id = up.parent_id WHERE up.n < 50
    )
    SELECT array_agg(name ORDER BY n DESC) FROM up
$$;

-- "Maintain Ingredient Inventory › Maintain Item Class › Add Item Class"
CREATE FUNCTION business_process_path(p_id bigint) RETURNS text LANGUAGE sql STABLE AS $$
    SELECT array_to_string(business_process_names(p_id), ' › ')
$$;

-- This process and every process under it, at any depth.
CREATE FUNCTION business_process_tree_ids(p_id bigint) RETURNS SETOF bigint LANGUAGE sql STABLE AS $$
    WITH RECURSIVE down AS (
        SELECT id, 1 AS n FROM business_processes WHERE id = p_id
        UNION ALL
        SELECT b.id, down.n + 1 FROM business_processes b JOIN down ON b.parent_id = down.id WHERE down.n < 50
    )
    SELECT DISTINCT id FROM down
$$;

GRANT EXECUTE ON FUNCTION business_process_names(bigint), business_process_path(bigint), business_process_tree_ids(bigint) TO helpdesk_rw;

COMMIT;
