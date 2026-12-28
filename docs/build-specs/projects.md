# Projects — the backlog, sprints and approvals

The owner's words (2026-12-24): the menu sections are HELP, WORK, SETTINGS, ME; add PROJECTS under Work. "This is the
Agile like functionality where we can manage all of the elements of the project with the most important being the approval
process for tickets created by users. We want the user to enter the ticket, then create the backlog item, then add the rest
of the artifacts including approving the prompt to be run by the agent to build the code from the ticket."

This follows `docs/crp-proposal.md` (issues found in a conference room pilot get logged, approved, coded and retested) and
replaces its "approval record" and "repair brief" with first-class records.

## 1. The path

1. **A user enters a ticket.** From an application's Helpdesk menu, with its module and screen. "Who is it for → Backlog"
   (db/021) marks it as work for the project team.
2. **The team creates the backlog item** from the ticket (`BL-1001`): a title, a description, a kind (story, defect, task),
   a priority, the sprint it is planned into. A ticket may have several items; an item may stand without a ticket.
3. **The team adds the artifacts**: the user story, the acceptance criteria, a design note, a test plan, anything else —
   and the **build prompt**: the instruction an agent will run to build the code. One build prompt an item.
4. **Submit for approval.** From here the item's artifacts, title and description are locked.
5. **A lead approves the build prompt, or sends it back** with the reason. Approval is a person's act; an agent is refused.
   An approved prompt cannot be changed; a lead sends the item back to change it, and the approval no longer stands.
6. **The agent builds from the approved prompt**, then the fix is retested. *Not built yet — slice 2 and 3.*

States of an item: Draft → Awaiting approval → Approved → In build → Done; Dropped.

## 2. What is kept

`backlog_decisions` holds every submission, approval, return and drop: who, when, the note, and **the build prompt as it
stood**, with its SHA-256. The application's database role can add lines and read them; it cannot change or remove one.
The activity log carries the same events with the prompt's fingerprint, never its words.

## 3. Rights (db/022)

| Right | What | Roles |
| --- | --- | --- |
| `projects.read` | See the backlog, the sprints, the approvals | collaborator, support, lead, admin |
| `projects.write` | Create items, write artifacts, submit, plan into a sprint | support, lead, admin |
| `projects.approve` | Approve or send back a build prompt, keep the sprints, drop items | lead, admin |

A requester has no Projects section, but whoever may see a ticket sees its backlog items on the ticket and can open them, read
only — the artifacts, the build prompt and what was decided (the owner, 2026-12-24). The ticket an item came from is named only
to those who may see that ticket.

## 4. As built — slice 1, the structure (2026-12-24)

- Menu section **Projects** (after Work): Backlog `/projects/backlog/`, Sprints `/projects/sprints/`, Approvals
  `/projects/approvals`.
- Backlog: counters by state, "Tickets waiting for a backlog item" (tickets entered for the backlog with none yet), filters.
- The item `/projects/backlog/{id}`: a strip of the five steps, the facts, the build prompt first among the artifacts, Send
  for approval, the Approval card, What was decided.
- A ticket's screen names its backlog items and has **Create backlog item**; an item made from a ticket puts that ticket on
  the backlog.
- Sprints: a lead adds and changes them; one is active at a time; nothing new goes into a closed one.
- Code: `app/features/projects/` (prelude `handler.php`), `html/projects/`, `app/views/projects/`. `backlog_may()` is the one
  place that says what the caller may do to an item; every state change locks the item's row first.
- Proof: `tests/projects/run.sh` (89 checks, 21 in a browser at 1280 and 375 px).

## 5. Next slices (each stops for the owner)

2. **Run the approved prompt.** "Build it" on an approved item hires the coding agent with exactly the approved words;
   the item goes In build; the run, its branch or change, and its result come back onto the item.
3. **Retest and close.** The item links test cases (db/019); the person who entered the ticket retests; Passed closes the
   item and the ticket, Failed reopens it.
4. **Agents draft.** An agent proposes the story, the criteria and the build prompt from the ticket and its screen.
5. **The board and the sprint view**; ordering the backlog by hand; a Backlog filter in the ticket lists.
6. **Records MCP views and tools** for the backlog, so agents read it.

## 6. For the owner to decide

1. May the person who submitted an item also approve it? *As built: yes, if they hold `projects.approve`.*
2. ~~Who else should see Projects?~~ Decided 2026-12-24: requesters see the backlog items of their own tickets, read only.
3. Should every backlog item need an approved prompt, or only those an agent builds? *As built: only submit needs one.*
4. Which agent builds, and where does its work land (a branch of the application's repository, a pull request)?
5. Is one approval enough, or two (the business process owner for the "what", a technical lead for the prompt)?

## 7. Projects, modules and business processes (db/023, 2026-12-24)

The owner: "under PROJECTS we need to be able to add and maintain projects, modules, and business processes in that hierarchy."

- **Project** — one implementation ("Cidery go-live"): a name, a description. **Module** — a part of the system inside a
  project, usually one application: a name and, optionally, the application it is (its catalog key, the same key a ticket
  carries as its module). **Business process** — db/019's list, now placed in a module (`business_processes.module_id`). A
  process keeps its one level of parts; a part is in its parent's module and follows it when it moves.
- One screen, **Projects** (`/projects/structure/`, the first item of the Projects section): the tree, with add, rename and
  archive at each level. "Business processes" left the Settings menu; its screen `/settings/processes/` still works.
- Who: `projects.read` sees the tree; `projects.approve` keeps projects and modules; `tests.manage` keeps the business
  processes (both are lead and admin today).
- A business process with no module stays valid and is listed as "not in a module" until it is placed. Archiving a module or a
  project takes it out of the lists; what names it keeps it, and it comes back whole when restored.
- Not built: a project on a sprint, a backlog item or a ticket; choosing the module of a ticket from this list (a ticket's
  module is still the application it was reported from); permissions per project.
- Proof: `tests/projects/structure.php` (39 checks) and the browser proof, in `tests/projects/run.sh`.

## 8. Business processes to any depth (db/024, 2026-12-24)

The owner's example, in the Cidery module: "Maintain Ingredient Inventory" includes "Maintain Item Class" (which includes "Add
Item Class", "Edit Item Class", "Delete Item Class"), "Maintain Items", "Maintain Vendors" and "Process Purchase Orders".

- A business process may sit under another to any depth (twenty at most). db/019's one-level rule is gone; the column never
  limited it. Three SQL helpers read the tree everywhere: `business_process_names()`, `business_process_path()` (the label:
  "A › B › C") and `business_process_tree_ids()` (a process and everything under it).
- A ticket or a test case may name a process at any level; it shows the whole path. The test-case filter by a process finds
  what is anywhere under it. The chooser searches the whole path.
- Moving a process takes everything under it; it cannot go under itself or under something beneath it. A process under another
  is in its parent's module; moving the top to another module moves the tree. Archiving takes everything under it.
- The Projects screen indents by depth and offers "Add under it" on every process. Proof: section 5 of
  `tests/projects/structure.php` (the owner's example).


## 9. The tree that opens and closes, and a dashboard for each business process (2026-12-24, db/025)

The owner: users found `/projects/structure/` hard to use, and there was no place to see one business process whole.

**The tree.** One card; projects, modules and business processes are nodes. A node with something under it is a
`<details>` — it opens and closes without script. The script in the view remembers what each person left open (their
browser's local storage, key `hd-project-tree`), offers Open all / Close all, and finds by name (what matches is opened to
view; the rest is hidden until the box is cleared). Projects and modules start open, processes closed. The forms left the
rows: a round **+** shows "add under it", a pencil shows rename/archive for a project or a module. A business process's
name opens its dashboard; rename, move and archive of a process live there.

**The dashboard** — `/projects/processes/{id}` (screen `business-process-view`, `projects.read`). Everything counts the
process and every process under it:

- where it sits: project › module › the processes above it; the processes under it (add one here);
- its **description** (`business_processes.description`, up to 4,000 characters; `business_process_save` takes it; `tests.manage`);
- the **tickets** that name it — as far as the reader may see tickets; the rest are counted as "in queues you do not see";
- the **test cases** that cover it (`tests.read`);
- the **backlog items** that change it: an item names a process (`backlog_items.business_process_id`, new on the item's
  form), or — with none of its own — counts for its ticket's process;
- the **sprints that updated it**: the sprints those items were planned into, each with its items for this process;
- its **history**, newest first: added, renamed, moved, described, archived, restored; tickets filed; test cases written
  and made ready; backlog items added, planned into a sprint, submitted, approved, sent back, dropped.

A ticket, a test case and a backlog item link their business process to its dashboard for those who hold `projects.read`.

Not built: "updated" is read from planning (an item in a sprint), not from what an agent's build changed — that comes with
running the approved prompt; a ticket list filtered by process; charts on the dashboard.

## 10. Stakeholder questions (2026-12-28, db/026)

Questions for the system owner, a business process owner or an expert, filed so the work does not stop and answered later;
listed open and answered, in all and per business process. Its own spec: `docs/build-specs/stakeholder-questions.md`.
