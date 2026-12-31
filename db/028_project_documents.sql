-- 028: PROJECT DOCUMENTS (docs/build-specs/project-documents.md; the owner, 2026-12-31). A stakeholder or a developer uploads a
-- document that may help the project — a vendor's invoice, a procedure, a spreadsheet, a screenshot — and, as a question may
-- (db/026), it may name the business process it is about.
--   documents.use       the right to see the documents, upload one and download: every role, to start with. The owner narrows
--                       it to one role later by taking it from the others (DELETE FROM hd_role_rights …): nothing else changes.
--   project_documents   DOC-1001…: the title, what it is, its business process, and the stored file
-- One file a document. The file lives under storage/documents/ and is served only through the gate (/projects/documents/get.php).
-- Additive. On an installed database:
--   sudo -n -u postgres psql -v ON_ERROR_STOP=1 -q -d <db> -f db/028_project_documents.sql
BEGIN;

INSERT INTO hd_rights (right_key, description, sort_order) VALUES
 ('documents.use', 'See the project''s documents, upload one and download them', 22);
INSERT INTO hd_role_rights (role_key, right_key)
SELECT r, 'documents.use' FROM unnest(ARRAY['user', 'collaborator', 'support', 'lead', 'admin']) r;

CREATE SEQUENCE project_document_number_seq START 1001;

CREATE TABLE project_documents (
    id                  bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    number              text NOT NULL UNIQUE,                       -- DOC-1001, set by trigger; never reused
    title               text NOT NULL CHECK (length(title) BETWEEN 1 AND 200),
    description         text CHECK (description IS NULL OR length(description) BETWEEN 1 AND 4000),
    business_process_id bigint REFERENCES business_processes(id) ON DELETE SET NULL,
    filename            text NOT NULL CHECK (length(filename) BETWEEN 1 AND 255),
    mime_type           text NOT NULL,
    byte_size           bigint NOT NULL CHECK (byte_size >= 0),
    sha256              text NOT NULL,
    storage_path        text NOT NULL,                              -- under storage/, served through the gate
    uploaded_by         bigint REFERENCES members(id) ON DELETE SET NULL,
    created_at          timestamptz NOT NULL DEFAULT now(),
    updated_at          timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX project_documents_process_idx ON project_documents (business_process_id) WHERE business_process_id IS NOT NULL;
CREATE INDEX project_documents_uploaded_by_idx ON project_documents (uploaded_by) WHERE uploaded_by IS NOT NULL;
CREATE INDEX project_documents_trgm_idx ON project_documents USING gin (title gin_trgm_ops);

CREATE FUNCTION project_document_number() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    NEW.number := 'DOC-' || nextval('project_document_number_seq');
    RETURN NEW;
END$$;
CREATE TRIGGER project_documents_number BEFORE INSERT ON project_documents FOR EACH ROW EXECUTE FUNCTION project_document_number();

GRANT SELECT, INSERT, UPDATE, DELETE ON project_documents TO helpdesk_rw;
GRANT USAGE, SELECT ON SEQUENCE project_document_number_seq TO helpdesk_rw;

COMMIT;
