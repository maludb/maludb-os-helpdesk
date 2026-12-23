# Test cases — design

2026-12-23 · for the owner's decision. **Nothing here is built.** It follows `docs/crp-proposal.md` (the conference
room pilot) and what is built of it: a ticket knows the module and screen it was reported from (db/017) and holds a
test case and a business process as typed words (db/018). This design makes the test case a record of its own, so a
ticket points at one instead of naming it in free text.

The owner's words: *create, track, and share test cases.*

## 1. What a test case is

A test case says **how to check one thing a business process must do**: where to go, what to do step by step, and
what should happen at each step. It belongs to a module (an application) and usually to one screen and one business
process. People run it during the pilot; each run records what happened; a step that fails becomes a ticket.

Three records carry this:

| Record | What it holds |
|---|---|
| **Test case** | Number (`TC-1001`), title, module, screen (optional), business process, objective, what must be in place first, the steps, its state, its owner |
| **Step** | Its order, what to do, what should happen |
| **Run** | Who ran which version of a test case, when, in which test set, the result of every step, the overall result, notes |

A fourth record groups them for sharing: the **test set** (section 4).

## 2. Create

- **From a screen.** The Helpdesk menu in an application gains **New Test Case** and **Test Cases** (for this screen),
  beside New Ticket and Existing Tickets. The module and screen are filled in the same way they are for a ticket.
- **From Help Desk.** A Test cases page in the menu, with New test case.
- **From a ticket.** "Make a test case from this ticket" copies the module, screen, business process and the
  description as a first step, so a defect found by hand becomes a repeatable check.
- **By an agent.** The Help Desk expert can draft a test case from a described process ("write a test for receiving
  a purchase order"). A draft is a draft: a person makes it ready.

**States:** Draft → Ready → Retired. Only a Ready test case can be run. A Retired one keeps its runs and its tickets
and can no longer be run or chosen on a new ticket. Nothing is deleted once it has a run.

**Versions.** Changing the steps of a Ready test case makes version 2; version 1 stays as it was. A run keeps the
version it ran, so an old result is never read against new steps.

**The steps** are edited on the test case's page: add, change, reorder, remove, each with "do this" and "this should
happen". Phone first, as the rest of Help Desk.

## 3. Track

**Running one.** Run opens the steps one at a time: Passed, Failed, Blocked or Skipped, with a note and a
screenshot per step. A phone at the conference table is the expected device.

- **A failed step offers "File a ticket".** The ticket form opens with the module, screen, test case, business
  process, the step, what was expected and what the person saw already filled in. The ticket points at the test case
  **and** at the run and step.
- **The overall result** is Passed when every step passed; Failed when any failed; Blocked when one could not be
  done and none failed. A run in progress can be left and resumed.

**What a test case shows:** its last result, when and by whom; every run; every ticket that points at it, with the
ticket's status.

**Needs retest.** When a ticket that points at a test case is solved, the test case is marked *Needs retest* and the
person who ran it is told. A passing run clears the mark and adds a note to the ticket. It does **not** close the
ticket: the reporter still confirms (decision 5).

**The ticket form.** Test case becomes a chooser (the existing record picker): the test cases of the ticket's module
first, searchable by number and title. The typed field goes away (section 7).

**Lists and reports.**

- Test cases: filter by module, business process, state, last result, needs retest, has open tickets.
- A test set's progress: how many passed, failed, blocked, not yet run, by module and by business process, and who
  still has cases to run.
- On a ticket and on the page "tickets for this screen": the test case, linked.

## 4. Share

"Share" can mean four things. The design covers the first three and names the fourth as a decision.

1. **With the people of the pilot — the test set.** A test set is a named list of test cases for one round of
   testing ("CRP 1 — purchasing"), with dates and the people assigned. Each person sees *My tests*: what they are
   assigned, in order, with Run. Adding someone to a set is how a test case is shared with them, and they are told.
2. **By link.** Every test case, run and test set has an address of its own that can be pasted into a message.
   A person who may not see it gets "not found", as with tickets.
3. **On paper or to a file.** Print a test case or a whole set (the steps with boxes to tick); export a set's
   results to CSV.
4. **Between installations.** Export a set of test cases to a file and import it into another customer's Help Desk,
   so a consultant carries a library from one implementation to the next. Recommended as the last slice (decision 3).

Not proposed: a link for people with no account. Testers in a pilot are members; a customer contact who only
receives results can be sent the print or the CSV.

**Agents** read test cases, runs and sets through the records MCP and act through the kernel like any other Help
Desk action. An agent can draft a test case, link a ticket to one, and report progress. An agent can never record a
run's result (decision 6): a result is a person's observation.

## 5. Who may do what

New rights, published with the existing roles:

| Right | What it allows | Roles that get it |
|---|---|---|
| `tests.read` | See Ready and Retired test cases, their runs and sets | everyone (Requester upward) |
| `tests.run` | Run a test case and record the result | everyone (Requester upward) |
| `tests.edit` | Create and change test cases and steps; see drafts | Support staff, Lead, admin |
| `tests.manage` | Make Ready, retire, keep test sets and assign people | Lead, admin |

Decision 2 asks whether a System Owner, process owner or SME (who hold the Requester role) should also write test
cases, not only run them.

## 6. Business process

Tracking "by business process" needs the same spelling every time, so the typed words become a short list kept with
the test cases (name, an optional parent: *Purchase to pay › Receiving*). Tickets and test cases both choose from it.
Lead and admin keep the list. Decision 4.

## 7. The schema (additive, one migration a slice)

| Table | Columns that matter |
|---|---|
| `business_processes` | name, parent, archived |
| `test_cases` | number (`TC-`), title, source_app, source_path, source_title, source_url (as db/017), business_process_id, objective, preconditions, state, version, owner, needs_retest, created from ticket |
| `test_case_steps` | test case, version, position, action, expected |
| `test_runs` | test case, version, test set, run by, started, finished, result, notes |
| `test_run_steps` | run, step position, the step's words as they were, result, note, attachment |
| `test_sets` | name, dates, state (open, closed), notes |
| `test_set_cases` | set, test case, position |
| `test_set_members` | set, member |
| `tickets` | `test_case_id`, `test_run_id`, `test_step` added; `business_process_id` added |

The two typed columns of db/018 (`tickets.test_case`, `tickets.business_process`) were added today and hold nothing
on the installed database. The first migration replaces them with the ids above. If a ticket holds words by then,
they are moved into a note on the ticket first.

The read views (`mcp_test_cases`, `mcp_test_runs`, `mcp_test_sets`) follow the rule of `mcp_tickets`: the caller
sees what the screens would show them. History is the activity log, as for tickets.

## 8. Screens and actions (names follow the manifest's conventions)

| Screen | Address |
|---|---|
| Test cases | `/tests/` (params: module, process, state, result, the source of a screen) |
| One test case | `/tests/{id}` |
| New / change | `/tests/new`, `/tests/{id}/edit` |
| Run | `/tests/runs/{id}` |
| My tests | `/tests/mine` |
| Test sets, one set | `/tests/sets/`, `/tests/sets/{id}` |
| Business processes | `/settings/processes/` |

Actions: `test_case_create`, `test_case_update`, `test_case_step_save`, `test_case_step_remove`,
`test_case_steps_reorder`, `test_case_ready`, `test_case_retire`, `test_case_from_ticket`, `test_run_start`,
`test_run_step_result`, `test_run_finish`, `test_set_save`, `test_set_add_cases`, `test_set_remove_case`,
`test_set_member_add`, `test_set_member_remove`, `test_set_close`, `test_cases_export`, `test_cases_import`,
`business_process_save`, `business_process_archive`. `ticket_create` and `ticket_update` take `test_case`,
`test_run`, `test_step` and `business_process` as ids.

Read tools: `find_test_cases`, `get_test_case`, `test_case_runs`, `test_case_tickets`, `my_tests`, `find_test_sets`,
`test_set_progress`, `find_business_processes`.

## 9. Order of building

Each is one slice with its own proof and an owner checkpoint. Help Desk's working tree is the installed application,
so each migration is applied before the code that needs it.

1. **Test cases.** The records, steps, versions, states; the list and the page; the chooser on the ticket form;
   business processes as a list; the two typed columns replaced. A ticket can point at a test case.
2. **Runs.** Running step by step on a phone; a failed step files a ticket; last result; needs retest.
3. **Test sets.** Sets, assigned people, My tests, progress, print and CSV.
4. **From the applications.** New Test Case and Test Cases in the Helpdesk menu (Cidery first); a test case from a
   ticket.
5. **Agents and MCP.** The read views and tools, the registry, the expert's skill for drafting a test case.
6. **Export and import** between installations.

Slices 1 and 2 are enough to log a failed test as a ticket that knows its test case, run and step.

## 10. Decisions asked of the owner (recommendation first)

1. **Where test cases live.** In Help Desk, as designed here (recommended: the ticket, the context and the people are
   already here), or in an application of their own.
2. **Who writes test cases.** Support staff, Lead and admin only (as section 5), or also every member, so a System
   Owner, process owner or SME writes their own. Recommended: also every member, as drafts that a Lead makes Ready.
3. **What "share" must cover first.** Recommended: test sets with assigned people, links, print and CSV; export and
   import between installations last.
4. **Business process as a list** kept by Lead and admin (recommended), or left as typed words.
5. **A passing retest.** Marks the test case and notes the ticket, and the reporter still confirms (recommended); or
   solves the ticket by itself.
6. **Agents and results.** An agent never records a run's result (recommended); or an agent may run tests it can
   check through an application's own tools.
7. **One screen or several.** A test case names at most one screen and each step may name another (recommended: the
   step's screen is words only in version 1); or steps carry real screen links.
8. **The Helpdesk menu.** Add New Test Case and Test Cases to it (recommended), or keep the menu to tickets and reach
   test cases from Help Desk only.

## 11. The owner's answers (2026-12-23 — rules, not questions)

1. **Who writes test cases** (decision 2): every member writes drafts; a Lead makes them Ready.
2. **Business process as a list** (decision 4): yes, and **Leads create and maintain it**.
3. **The two typed fields of db/018** are replaced by the choosers.
4. **Share** (decision 3): test sets with assigned people, links, print and CSV first; export and import between
   installations last.

Decisions 1 and 5 to 8 are not answered; slice 1 was built on their recommendations where it touches them.

## 12. As built — slice 1 (2026-12-23)

- **Schema:** db/019 (`business_processes`, `test_cases` with the `TC-` number, `test_case_steps`, `tickets.test_case_id`,
  `tickets.business_process_id`, the rights `tests.read`, `tests.write`, `tests.manage`) and db/020 (the typed columns of
  db/018 go; any words would have been kept in the ticket's custom values). Both are applied to the installed database.
- **Rights:** `tests.read` and `tests.write` for every role; `tests.manage` for Lead and admin. A draft is seen and changed
  by its owner and by `tests.manage`; a Ready one is changed by `tests.manage` alone; a Retired one by nobody. Making Ready
  and retiring are a person's, and a Lead's.
- **Versions, simpler than section 2 says:** the steps are one set; `version` goes up by one at each change to the steps
  of a Ready test case. Old steps are not kept. A run (slice 2) will copy the words of the steps it ran, which is what
  keeps an old result readable.
- **Files:** `app/features/tests/{handler,queries,write,present}.php`; `html/tests/{index,view,form,save,step,step-remove,
  step-move,ready,retire}.php`; `html/settings/processes/{index,save,archive}.php`; `app/views/tests/`, `app/views/processes/`;
  the picker sources `test_case` and `business_process` (`app/pickers.php`); `ticket_context_from_request()` in
  `app/features/tickets/source.php`.
- **Tickets:** the Context card chooses a Ready test case and a business process; a ticket filed with a test case and no
  process takes the test case's; "File a ticket about it" on a Ready test case opens the form with it; the ticket links to
  the test case and the test case lists the tickets the caller may see.
- **Also there, ahead of slice 4:** `/tests/?source_app=…&source_url=…` lists a screen's test cases, `/tests/new` takes the
  same parameters, and `/tests/new?from_ticket=` starts from a ticket. No application's menu sends them yet.
- **Proof:** `tests/tests/run.sh` — 81 checks and 16 in a browser at 1280 and 375 px.
- **Not built or not proven:** runs, sets, sharing, the MCP views and tools (slices 2 to 6); an agent drafting a test case
  through the Actions MCP (the handlers accept a run token, no proof); the chooser does not put the ticket's module first;
  db/020's move of typed words (no row held any); two people changing the same steps at once.
