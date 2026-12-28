# Stakeholder questions — ask now, get the answer later

**Status: design, not built (2026-12-28). Nothing here is in the database or the code yet.**

The owner's words (2026-12-28): add "Stakeholder Questions" to the Projects menu; a question "can be linked to business
processes but doesn't have to". It "is for when a developer comes across a question they need to ask the system owner,
business process owner, or SME but does not want to stop what they are doing and instead wants to add the question to the
system to be answered later." The example: an invoice from a vendor referred to "dunnage", and the developer did not know
what it means or where it goes in the system. "We want to have a list of all open and answered questions along with open
and answered questions per business process."

## 1. The path

1. **A developer asks.** One field is required: the question. Everything else is optional and can be filled in later, so
   asking takes seconds: more detail (where it came up, what was on the screen), the business process, who should answer,
   and what the developer was working on (a ticket or a backlog item).
2. **The question waits, open.** It is on the list of open questions and on its business process's dashboard.
3. **A stakeholder answers.** The answer is kept with who gave it and when. A developer may also record an answer they were
   given in a meeting, naming who gave it.
4. **The asker reads the answer.** If it does not settle the matter, they reopen it with a follow-up; the earlier answer stays
   in the thread.
5. A question nobody needs any more is **withdrawn**, with the reason. Nothing is deleted.

States: **Open → Answered** (→ Open again, when reopened); **Withdrawn**.

## 2. The record (db/026, proposed)

`stakeholder_questions` — numbered `SQ-1001…` (a sequence and a trigger, as `BL-…`):

| Column | What |
| --- | --- |
| `question` | The question, one or two sentences (1–500 characters). Required. |
| `detail` | Where it came up and what is already known (up to 8,000 characters). |
| `business_process_id` | Optional. A process at any level of the tree. `ON DELETE SET NULL`. |
| `ask_kind` | Who it is for: `system_owner`, `process_owner`, `sme`, or empty ("anyone who knows"). |
| `ask_member_id` | Optional: the named person it is for. |
| `ticket_id`, `backlog_item_id` | Optional: what the asker was working on. |
| `state` | `open`, `answered`, `withdrawn`. |
| `asked_by`, `created_at`, `updated_at` | Who asked and when. |
| `answered_by`, `answered_at` | The standing answer's author and time (kept on the row for the lists). |

`stakeholder_question_entries` — the thread, added to and never changed: `kind` (`answer`, `follow_up`, `reopened`,
`withdrawn`), `body` (1–20,000 characters), `given_by_name` (for an answer recorded on someone's behalf), `created_by`,
`created_at`. The standing answer is the latest `answer` entry. The application's database role may add and read entries,
not change or remove them (as `backlog_decisions`).

Indexes: by state and age; by business process; by the person asked; a trigram index on the question for the find box.

## 3. Rights

No new rights in slice 1; Projects' three are reused.

| Act | Right | Roles today |
| --- | --- | --- |
| See the questions and their answers | `projects.read` | collaborator, support, lead, admin |
| Ask; change or withdraw one's own open question; reopen; add a follow-up | `projects.write` | support, lead, admin |
| Answer | `projects.read` | collaborator, support, lead, admin |
| Change or withdraw anyone's question | `projects.approve` | lead, admin |

- Answering is a person's act (`require_human`); an agent is refused. An agent **may ask**: the coding agent that meets
  "dunnage" files the question through the same action a person uses (`stakeholder_question_save`).
- A ticket a question names is shown only to those who may see that ticket (as on a backlog item).
- The stakeholder who is not in the project team — a requester with no Projects section — is slice 2 (§6).

## 4. Screens

Menu: **Projects → Stakeholder questions** (`/projects/questions/`), after Backlog.

**The list** `/projects/questions/` (screen `stakeholder-questions`)
- Tabs with counts: **Open**, **Answered**, **All** (Withdrawn only under All, greyed).
- Open sorts by longest waiting first; Answered by most recently answered.
- Filters: business process (counts everything under it), who it is for (a kind or a person), "asked by me",
  "for me", and a find box over the question.
- Each row: number, the question, its business process path (or "no process"), who it is for, who asked, how long it has
  waited or when it was answered.
- **Ask a question** at the top opens the short form in place: the question, and "more" to show the optional fields.

**The question** `/projects/questions/{id}` (screen `stakeholder-question-view`)
- The question and its detail; the facts (state, process, for whom, asked by, the ticket or backlog item it came from).
- The standing answer, set apart; below it the thread, oldest first.
- Answer (or "Record an answer given by…"), Reopen with a follow-up, Withdraw, Edit — each shown only to who may do it.

**Asking from where the work is** — the same form, prefilled:
- the business-process dashboard (`?process=`), a backlog item (`?item=`, takes the item's process), a ticket (`?ticket=`,
  takes the ticket's process). After saving, the asker lands back where they were.

**Per business process** — on the dashboard `/projects/processes/{id}`:
- a fifth tile, "Open questions";
- a card **Stakeholder questions** with Open and Answered lists (the process and everything under it), a link to the full
  list filtered to this process, and Ask a question;
- History gains: question asked, answered, reopened, withdrawn.
- The tree at `/projects/structure/` shows a small count of open questions beside a process that has any.

Also: a backlog item and a ticket list the questions asked from them.

## 5. Slices (each stops for the owner)

1. **The record and its screens** — everything in §2–§4: db/026, ask, answer, reopen, withdraw, the list, the question's
   page, the dashboard card and tile, the tree's count, history, the manifest and registry, proofs on a scratch database
   and in a browser at 1280 and 375 px.
2. **Stakeholders outside the team.** A named person who holds no Projects right sees and answers the questions put to
   them ("Questions for me" under Help); they are told when one arrives, and the asker is told when it is answered.
3. **Owners of business processes.** A process names its owner; "the process owner" on a question then resolves to a person
   (looking up the tree when the process has none).
4. **From the answer to the work.** "Create backlog item" from an answered question; "Add to the process description" for
   an answer that defines a term; a records view so agents read answered questions before they build.
5. **Asking from the other applications** (the Helpdesk menu in Cidery and the rest), with the screen's context.

## 6. For the owner to decide

1. **Who may answer?** *Proposed: anyone who sees Projects (collaborators and up), and from slice 2 the named person.* The
   alternative is a separate right held only by chosen stakeholders.
2. **Are your stakeholders Help Desk users today?** If the system owner and the SMEs sign in only as requesters, slice 2
   should come straight after slice 1 — or answers will be typed in by developers on their behalf.
3. **Does an open question hold up work?** *Proposed: no.* The alternative is a "blocks" mark that keeps a backlog item
   from being sent for approval while its questions are open.
4. **One process a question, or several?** *Proposed: one (or none).* "Dunnage" may touch purchasing and inventory; with one,
   the asker picks the process above both.
5. **A question with no process** — should it name a project or a module instead? *Proposed: not in slice 1; it is listed
   under "no process".*
6. **A due date** ("needed by")? *Proposed: not in slice 1; the list shows how long each has waited.*
