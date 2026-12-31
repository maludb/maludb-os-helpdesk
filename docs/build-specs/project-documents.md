# Project documents (db/028)

The owner, 2026-12-31: stakeholders and developers upload documents that may be helpful to the project. Like a question,
a document may be linked to a business process. To start with every uploaded document is visible to everyone; later that
becomes the people with a specific role.

## 1. What it is

A **project document** (`DOC-1001`) is one uploaded file with a title, a few words on what it is, and — optionally — the
business process it is about. It is found in three places: **Documents** under Help in the menu (`/projects/documents/`),
the **Documents card** on a business process's dashboard (the process and everything under it), and that dashboard's
history ("Document DOC-1001 uploaded: …").

## 2. Who may do what

| Act | Who |
| --- | --- |
| See the list, open a document, download its file, upload one | `documents.use` — all five roles to start with (db/028); never an invited external |
| Change a document's title, description, business process | whoever uploaded it, or a lead (`projects.approve`) |
| Remove a document (the file is deleted) | the same people — a person only, never an agent |

`document_library()` (`app/features/projects/documents.php`) is THE rule of who sees the documents; `document_may()` says
what the caller may do to one. Every screen, both writers and the file itself (`get.php`) start at
`require_document_library()` / `document_from_request()`.

**Narrowing it to one role later** is a change of data, not of code: take the right from the other roles —

    DELETE FROM hd_role_rights WHERE right_key = 'documents.use' AND role_key NOT IN ('lead');

— and the menu item, the list, the dashboard's card, the upload and every file are closed to them at their next request
(the proof's last section does exactly this). If the people meant are not one of the five roles, that is the next slice:
a new role, or a per-project grant.

## 3. The file

- One file a document, at most `DOCUMENT_MAX_BYTES` (25 MB unless set) and never more than PHP lets through
  (`upload_max_filesize`, `post_max_size` — `document_max_bytes()` takes the smallest, and the form says it).
  `deploy/apache-helpdesk.conf` raises PHP's 2 MB to 26M/32M for the public vhost.
- Accepted: PDFs, office documents (Microsoft and OpenDocument), text, CSV, Markdown, JSON, XML, RTF, e-mail messages,
  PNG/JPEG/GIF/WebP, zip — by what the file IS (finfo), not by its name. Refused: programs, scripts, HTML, SVG, an empty file.
- Stored as `storage/documents/<id>-<first 12 of sha256>` (`document_store()`; `DOCUMENT_STORAGE_DIR` moves the store — the
  proofs use a scratch one). Never under `html/`: the file is served only by `/projects/documents/get.php?id=` after the
  gate, with `nosniff`; images and PDFs open in the browser, everything else downloads (`download=1` always downloads).
- The file of a document is never replaced. A newer one is a new document; the old one is removed.

## 4. Screens and actions

Screens `project-documents`, `project-document-view`, `project-document-add`, `project-document-edit`; actions
`project_document_add`, `project_document_update`, `project_document_delete` (the manifest has the rows). Log:
`project_document.add` (file name, size, kind), `.update` (what changed — never the words of the description),
`.delete` (number, title, file name), `.download`.

## 5. Not built

- Documents on a ticket, a backlog item or a question (a question's "see the attached invoice").
- A count of documents on the Projects tree; notifications; versions of a document; several files at once.
- The MCP read tools (no `mcp_*` view yet: an agent uploads through the action, and reads nothing).
- The role-specific visibility (§2) beyond taking the right from roles.

## Proof

`tests/projects/documents.php` (in `tests/projects/run.sh`): the menu, uploading by a requester, a developer, a
collaborator and an agent, what is refused, the list and its filters, the file through the gate, the process dashboard,
changing, removing, and the right narrowed to one role. Green 2026-12-31 with `tests/phase4/run.sh` (128 actions, 87
screens, 22 rights).
