# Stakeholder questions — ask now, get the answer later

**Status: slice 1 built 2026-12-28 (db/026), with the named stakeholder's access from slice 2. §7 says what was built and what was not.**

**2026-12-31: widened into the question board for everyone (db/027) — §8, which replaces §3 and the single standing answer of §1.**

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

## 2. The record (db/026)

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

## 6. Decided by the owner (2026-12-28)

1. **Who may answer:** anyone who sees Projects (collaborators and up), and the person a question names.
2. **Stakeholders are Help Desk users.** The system owner and the SMEs sign in; a question put to one of them by name is
   theirs to see and answer whatever their role.
3. **An open question does not hold up work.** No "blocks" mark.
4. **One business process a question, or none.**
5. **A question with no process is listed under "No process"** — it names no project or module.
6. **No due date.** The list shows how long each has waited.

## 7. As built (2026-12-28)

- Everything in §2–§4. `follow-up.php` (`stakeholder_question_follow_up`) lets either side add to an open question.
- **The stakeholder outside the team** (from slice 2): the person a question names, and whoever asked it, open
  `/projects/questions/` and the question's page without `projects.read`. Their list holds only those questions; their menu
  gains **Questions for me** under Help once one exists. `question_may()` is the one place that says who may do what.
- An answered question may be given a better answer without reopening it; the earlier answer stays in the thread.
- Code: `app/features/projects/questions.php`, `html/projects/questions/`, `app/views/projects/question*.php`.
- Proof: `tests/projects/questions.php` (61 checks) and the browser proof, in `tests/projects/run.sh`.
- **Not built:** telling people (no notice or email when a question is put to someone or answered — the notification kinds
  are ticket-only today); owners of business processes; a backlog item or a process description made from an answer; a
  records view for agents; asking from the other applications.

## 8. The question board (the owner, 2026-12-31; db/027)

The owner's words: "a question bulletin board for open questions. We want users and the dev team to be able to post open
questions and then have anyone else respond to the question… when a developer sees something they have a question on,
they can just log it here and continue working."

**Decided by the owner (2026-12-31)**

1. **Stakeholder questions is widened** into the one board, named **Open questions**. Numbers stay `SQ-…`, addresses stay
   `/projects/questions/…`, action names stay `stakeholder_question_*`.
2. **Every Help Desk user** sees every question, posts and responds — requesters included. The menu item is under Help.
3. **Many responses.** A response closes nothing. The question stays open until its asker, or a lead, marks the response
   that settled it.
4. **Agents post and respond**; what an agent wrote is labelled as an agent's. Only a person marks a question answered.

**Rights** (replaces §3)

| Act | Who |
| --- | --- |
| See the board, post a question, respond | `questions.use` — all five roles (a new right, db/027) |
| Change or withdraw an open question | its asker; a lead (`projects.approve`) changes or withdraws anyone's |
| Mark the response that settled it; choose another | its asker or a lead — a person, never an agent |
| Ask it again | its asker, or `projects.write` |

- An **invited external** (a customer's person, `members.is_external`) has no board, though they hold the base role: the
  questions are the house's. My choice, not asked of the owner — one line in `question_board()` to change.
- The business process and the backlog item are named to everyone and are links only for those who see Projects; only the
  project team names a backlog item on a question. A ticket is named only to those who may see it (as before).

**The record** — `stakeholder_questions` gains `answer_entry_id` (the chosen response), `resolved_by` (who marked it),
`asked_agent_name`; `stakeholder_question_entries` gains `agent_name`. An entry of kind `answer` is a response.
`answered_by` is the author of the chosen response.

**Screens** — the question's page: the answer (when one is chosen) set apart; **Responses**, each with "This answers it"
for the asker or a lead; **Respond**, with "I am recording what someone else said" and, for the asker or a lead, "This
settles it". The list says how many responses each question has. The separate "Add to the question" box is gone (the
`stakeholder_question_follow_up` action remains).

**Actions** — `stakeholder_question_answer` is now a response (anyone on the board, agents too; `settles=yes` for the asker
or a lead); new `stakeholder_question_resolve` (**entry**), log `stakeholder_question.resolve`.

**From a terminal** — `bin/question` on the application's server:

```
bin/question ask "The invoice says dunnage. What is it?" [--detail=…] [--process=<id>] [--for=<member id>] [--agent[="Claude Code"]]
bin/question respond SQ-1001 "Packing material; it is an expense." [--agent[=…]]
bin/question list [--answered | --all] [--q=words]
bin/question show SQ-1001
```

It writes as a Help Desk person: `--as=<email or member id>`, else `$HELPDESK_AS`, else `git config user.email`. `--agent`
says a coding agent wrote the words for that person; the board shows "Claude Code (an agent, for …)". It needs read access
to `config/.env`, writes through the same functions as the screens, and logs each write (`via: terminal`).

**Proof** — `tests/projects/questions.php` (75 checks) and the browser proof, in `tests/projects/run.sh`.

**Not built** — (telling people: built, §9); a way for one of the OS's
hired agents to *read* the board (it posts and responds through the actions; there is no records view yet); owners of
business processes; a backlog item made from an answer; asking from the other applications' Helpdesk menu.

## 9. Telling people (the owner, 2027-01-01; db/029)

The owner's words: "add notifications when a question is posted or answered."

| When | Who is told | Kind | Email by default |
| --- | --- | --- | --- |
| A question is posted | everyone on the board except its asker | `question_posted` | no — in the application; a person turns the email on in My settings |
| …and it names a person | that person | `question_put_to_me` | yes |
| Someone responds | whoever asked (not for their own response) | `question_answered` | yes |
| A response is marked as the answer | the response's author; and the asker when a lead marked it | `question_answered` | yes |

- Every notice is in the bell and on `/notifications`, and its title opens the question (`notifications.stakeholder_question_id`).
  The email carries the question (or the response) and the question's address. The three kinds are in My settings.
- An agent is never mailed (as everywhere); an invited external is not told. A question from `bin/question` tells the board
  the same way, and a response from it tells the asker.
- Not told: reopening, withdrawing, a change to the question's words; responders are not told of later responses.
- These are my choices of who and which are on by default — the owner asked only for "posted or answered".
- Code: `question_notify_posted()`, `question_notify_response()`, `question_notify_resolved()` in
  `app/features/projects/questions.php`, through `notify_member()` (which gained a last argument, the question's id).
  Proof: section 12 of `tests/projects/questions.php` (85 checks in all).
