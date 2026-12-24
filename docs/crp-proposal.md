# Help Desk for conference room pilot issues — a proposal

2026-12-23 · for the owner's decision. Nothing here is built. No schema, screen or kernel file has changed.

## 1. The goal, in the owner's words

Skilliks AI is set aside for now. The need it was meant to serve is met first in Help Desk:

- MaluOS applications are installed for a customer, and a **conference room pilot (CRP)** is run to find the gaps.
- A System Owner, a business process owner or an SME **logs an issue from the screen where they found it**.
- The issue is **reviewed, approved, coded and retested**, quickly, with AI and AI agents doing as much as they can.
- When the Helpdesk button is clicked inside a MaluOS application, **Help Desk knows where the person was**.

## 2. What Help Desk already gives us

Help Desk is built through Phase 4 and installed on this server (`helpdesk.subello.com`, no tickets yet).

| Need | Already there |
|---|---|
| Anyone logs an issue | Tickets from the application, by email, by a public form, by an agent |
| Someone looks at it first | The `triage` agent and queue leads; types, categories, priority, tags, custom fields |
| It moves through steps | Statuses an admin edits, with a table of allowed moves; a board; saved views |
| Agents work beside people | Agents hold the support role, read through the two MCP servers and act through the kernel |
| The reporter confirms | The requester confirms a resolution or reopens; `reopen_count` is kept |
| History | The activity log is the ticket's history |
| The button | Every application's header has a Helpdesk button (the application switcher) |

## 3. What is missing

1. **The button carries nothing.** It opens Help Desk through the kernel's launcher and lands on the home page. Help
   Desk does not know the application, the screen or the record. Sign-on today always ends at `/`.
2. **A ticket has no place for "where".** There is no application, screen or record on a ticket.
3. **No approval step.** Help Desk's design left approvals inside tickets out of version 1.
4. **Nothing connects a ticket to a code change.** No record of what was changed, in which application, in which
   version, or whether it is installed where the pilot runs.
5. **No retest step of its own.** "Solved" then "confirmed by the requester" is close, but nothing says the fix is
   installed and waiting for the reporter, and nothing takes them back to the screen.
6. **No pilot.** Nothing groups the issues of one pilot, or reports on them (open gaps by application, what blocks
   sign-off).

## 4. The proposal

### 4.1 Context from the button

When the button is clicked, the application sends four things: **its key, the address of the screen, the screen's
title, and the record on the screen** (kind and id) when the screen has one. A scoped application adds its scope.

- Help Desk opens **straight on the new-issue form**, with the application and screen already filled in and shown
  to the person ("Reported from Cidery · Batch 2026-014").
- The context is stored on the ticket and shown as a link back to that screen.
- The context is a hint from the person's browser, not proof. Help Desk accepts an application only if the person
  holds a grant on it, stores the address as text, and builds the link back from the application's own known address.

How it travels is a choice (decision 1):

- **A. Through the kernel (recommended).** The launcher passes one `context` value through to Help Desk's sign-on.
  One small kernel change; every application's button changes one line.
- **B. Without the kernel.** The button links to Help Desk directly; Help Desk keeps the context in a short cookie
  while the kernel signs the person in. No kernel change, but each application must know Help Desk's address, which
  the applications feed does not give today.

Either way the button's shared file is copied in every application, so each application gets the same small edit.

**As built (2026-12-23, the owner's request; Help Desk and Cidery only, no kernel change — route B).** Cidery's
Helpdesk button is a menu: **New Ticket** (`/tickets/new`), **Existing Tickets** (`/tickets/page`, screen
`tickets-for-page`) and **Dashboard** (`/`). The first two send `source_app`, `source_url` and `source_title` (the
page's heading), rebuilt in the browser each time the menu opens because Cidery's header outlives its pages. Help Desk
keeps them on the ticket (db/017: `source_app`, `source_path`, `source_title`, `source_url`), accepts an address only on
the installation's own domain and an application only if the kernel says the person may open it, and shows "Reported
from" on the form, the ticket and the list. Cidery finds Help Desk at its own address with the first label replaced by
`helpdesk` (or `HELPDESK_URL`). A person not yet signed in to Help Desk is sent to the launcher as before; the page
they asked for waits ten minutes in the cookie `hd_next` and `/sso` lands them on it. Not built: the record on the
screen as a kind and id (the address carries it), the context in the MCP read tools, the button in other applications.
The way back (same day): any whole-page GET naming a source (the Dashboard link sends it too) stores it in the session
(`remember_return()`), and the header of every page shows "Back to Cidery" linked to that screen for twelve hours or until
the person arrives from another screen; on a phone the arrow is in the header and the words in a strip above the page.
Proof: `tests/crp/run.sh` (51 checks).

### 4.2 The CRP issue

A CRP issue is a **ticket of a new type**, not a new kind of record. Everything Help Desk does with tickets keeps
working. It adds:

| Field | Filled by |
|---|---|
| Application, screen address, screen title, record | The button |
| Pilot | The pilot the person belongs to (4.6) |
| Kind: defect, gap (missing function), change, question, data, training | The reporter; the triage agent may correct it |
| Business process and step | The reporter |
| What I did, what I expected, what happened | The reporter |
| Severity: blocks the pilot, workaround exists, minor | The reporter; the reviewer confirms |

### 4.3 The steps

| Step | Who | What it means |
|---|---|---|
| **Logged** | Reporter | Filed from the screen |
| **In review** | Lead consultant, helped by the triage agent | Understood, reproduced, duplicates linked, kind and severity confirmed, a repair outline written |
| **Awaiting approval** | — | The outline is ready for the decision |
| **Approved** or **Not approved** | System Owner (or the process owner named for that application) | A named person's recorded decision with a reason. An agent can never give it |
| **In repair** | Developer | Being changed |
| **Ready to retest** | Developer | The change is installed where the pilot runs |
| **Passed** or **Failed retest** | The reporter | Passed closes it. Failed returns it to repair and counts the round |

These are Help Desk statuses in its existing categories, so the board, views and reports work unchanged. Questions
and training issues skip approval and repair: they are answered and closed.

### 4.4 Approval

One new record: a decision on a ticket (who, when, approved or not, the reason, the outline it approved). A changed
outline needs a new decision. This is the one idea carried over from Skilliks; the versions and gates of Skilliks
are not.

### 4.5 The repair ("coded")

No kernel agent can change code today, and Forge (the private git server with Claude Code CI) is a design, not built.
So in version 1:

- An approved issue produces a **repair brief**: the context, the steps, the approved outline, written so it can be
  handed to a Claude Code session in the application's repository as it stands.
- The developer records on the ticket **the application, the commit and the version**, and marks it installed where
  the pilot runs. That moves it to Ready to retest and tells the reporter.
- Later, when Forge exists, the brief is sent to it and the commit comes back by itself. Nothing in the ticket changes.

### 4.6 The pilot

A **pilot** is a small record: its name, the customer, the applications in it, the dates, and the people taking
part with their part (System Owner, process owner, SME, consultant, developer).

- An issue belongs to one pilot.
- A pilot page shows its issues by application, by step and by severity, what waits on whom, and what still blocks
  sign-off.
- Customers who are not kernel members can still take part through Help Desk's existing email and secure link, but
  the button only works for people signed in to the applications.

### 4.7 Agents

| Agent | New work |
|---|---|
| `triage` (exists) | For a CRP issue: check the fields, link likely duplicates, correct the kind, ask the reporter what is missing |
| `expert` (exists) | In the command bar: "what is open for Cidery", "what waits on me", "what blocks sign-off" |
| A repair analyst (new, later) | Draft the repair outline and the brief. Useful only once it can read the application's code, which needs Forge or similar |

## 5. What does not change

Sign-on, the mirror, roles and rights, queues, email, the knowledge base, service levels, the two MCP servers, the
rule that agents write only through the kernel. Ordinary tickets work as before; CRP issues are an addition.

## 6. Order of building

Each is one slice with its own proof and an owner checkpoint, as before. Help Desk's working tree is the installed
application, so each schema change is applied before the code that needs it.

1. **Context**: the button, the hand-off, the context on a ticket, the new-issue form opening on it. One application
   first (the one the first pilot uses), then the rest.
2. **The CRP issue**: the type, its fields, the statuses and allowed moves.
3. **Review and approval**: the outline, the decision, who may decide.
4. **Repair and retest**: the brief, the commit and version, installed, the reporter's pass or fail.
5. **The pilot**: the record, its people, its page and report.
6. **Agents and MCP**: the new fields and steps in the read tools and the action registry; the triage agent's new duty.

## 7. What is owed outside Help Desk

- **Kernel** (only with 4.1 route A): the launcher passes `context` through to the application's sign-on.
- **Every application**: one edit to the Helpdesk button; optionally each screen names its record.
- Not checked yet: whether Help Desk's three agents are hired on this server, and whether its mail is set up.

## 8. Decisions asked of the owner (recommendation first)

1. **How the context travels**: through the kernel (A), or without it (B)?
2. **Who approves**: the System Owner of the pilot, or a process owner named per application, or either?
3. **Do all kinds need approval**, or only gaps and changes, with defects going straight to repair? Recommended:
   defects go straight to repair; gaps and changes need approval.
4. **Who codes in version 1**: a developer with a Claude Code session, recording the commit by hand (recommended), or
   wait for Forge?
5. **One pilot at a time or several**: recommended several, each with its own people.
6. **Which application first** for the button.
7. **Where pilots run**: does "installed where the pilot runs" mean this server, or a customer's server Help Desk
   cannot see? That decides whether "installed" is typed in or checked.
8. **Skilliks**: its build stays installed and untouched until you return to it. Say if it should be taken down.

### As built: a ticket for the backlog (db/021, 2026-12-24)

"Who is it for" on the new-ticket form has a fourth choice, **Backlog**, right below "Me": the ticket was entered for the project
team's sprint or test, not as a request of the person typing. Everyone who can file a ticket sees it. The requester stays the
person who entered it; the ticket carries `tickets.backlog = true`, shows a "Backlog" badge on its screen, and `backlog` in its
JSON. `ticket_create` takes `for=backlog` (the form) or `backlog=yes`; `ticket_update` takes `backlog=yes|no`, and the change form
has a box for it. One flag only — it does not say which of sprint or test. Not built: a Backlog filter or badge in the lists.

