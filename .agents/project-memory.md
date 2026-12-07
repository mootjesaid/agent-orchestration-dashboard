# Project memory

Updated: 2026-12-07. T02 investigation closed on main with five final dispositions. Native isolation exit remains blocked. T06 is implemented, independently reviewed and verified.

## Product

AI Development Orchestrator: a local Laravel-controlled development workflow engine
with a React/TypeScript/Inertia dashboard. Natural-language request -> clarification
-> read-only planning -> explicit plan approval -> execution -> independent review
-> optional local commit. Dashboard business decisions belong in Laravel.

## User-confirmed decisions

- Native Windows and native macOS in the first release; WSL is not a prerequisite.
- Existing ChatGPT sign-in for Codex first; API keys deferred.
- Single local user, multiple registered repositories.
- Automatic commits OFF by default; task-level human review always wins.
- User approved T01-T03 capability validation on 2026-11-18 after the planning handoff.
  Disposable protocol/isolation/review experiments are authorized; product functionality,
  dependency changes and later tasks require separate approval. The user subsequently approved T05 and deferred T04 for it. The user separately approved
  PHP 8.5 setup on 2026-11-18; the existing installation was configured successfully.

## Repository facts

An existing Laravel React starter is present. `composer show --direct` reports
Laravel 13.43.0, Inertia Laravel 3.7.0, Boost 2.10.4, Wayfinder 0.1.23 and PHPUnit
12.5.44. Symfony Process is 8.1.10. JS declarations include React 19, Inertia 3,
Tailwind 4, TypeScript 5 and shadcn configuration. No dependency changes were made.
There was no `.ai/rules` directory during investigation. Existing Boost instructions
and `.agents/skills` were preserved. Docker setup exists, but it is not the proposed
native host runtime for Codex. Reverb is not installed yet.

## Architecture direction (proposed, not implementation approval)

Laravel policy/state engine + short durable queue jobs + a long-lived PHP runner
owning Codex stdio + SQLite + Reverb read models. Separate read-only Orchestrator,
Planner and Reviewer sessions; executor writes only to its task workspace. Native
review first, subject to validation. Native subagents deferred until policy and
concurrency accounting are proven. Independent top-level sessions remain available.

## Important limitations

Initial documentation research has now been supplemented by approved Windows probes;
see docs/CAPABILITY-VALIDATION.md. Codex CLI 0.169.0 and generated schemas were measured.
Basic sandbox and native review checks passed within their limited scope. Full role
isolation, process recovery and PHP runner checks remain incomplete. The user lifted the Mac deferral on
2026-12-07. See the macOS follow-up in docs/CAPABILITY-VALIDATION.md. Worktrees are not security sandboxes.
Subscription usage is not an exact dollar bill.

## Navigation and next action

- Requirements: `docs/PRD.md`
- Evidence and risks: `docs/FEASIBILITY.md`
- Design: `docs/ARCHITECTURE.md`, `docs/ORCHESTRATION.md`
- Decisions requiring input: `docs/DECISIONS.md`
- Gates and task index: `docs/ROADMAP.md`, `tasks/README.md`

The Phase 1 Windows follow-up verified persistent thread resume across App Server
processes, active-turn interrupt, a read-only subprocess write denial, PHP 8.5.12
stdio and bounded output, and stop of a synthetic process tree. Native review
found tracked and untracked fixture defects. Structured reviews returned the
expected passing, failing and incomplete verdicts. T02 still blocks unattended
execution pending Windows role/Git isolation and native Codex lifecycle proof.
The user approved finishing the Windows milestone with macOS deferred to release
validation, and continuing T08. See docs/CAPABILITY-VALIDATION.md for exact limits.
T04 is deferred for T05.

The user selected standalone executor clones and Laravel-controlled Git (D13).
The first Windows clone probe allowed a write to the source fixture. Starting
App Server inside the executor clone made the same protected write fail, while
the in-clone write still passed. Expanded fixture writes, including a junction
redirect, were denied. A synthetic secret outside the clone was readable, and
a sandboxed read-only command reached host loopback with network disabled in
its policy. The executor boundary remains open.

After the host restart, the T02 Windows Sandbox mapping probe passed on
Windows 11 Pro build 26300.9711. The guest could read the protected sentinel,
its write was denied, and host checks confirmed that the working file changed
while the protected file stayed intact. Executor writes remain gated pending
full role, Git broker and native Codex lifecycle validation. Native App Server
rejected streamed `command/exec` and termination of a sandboxed command. Both
fixture processes exited after forced shutdown. A scoped Windows process-tree
stop later removed App Server and both fixture processes in 157 ms. Clean exit
with an active command remains unproven.

On `feature/t08-git-broker`, Artisan can prepare a standalone local clone at an
exact commit and inspect its tracked diff and untracked paths. Durable
registration records a canonical repository, common Git directory and trusted
workspace root. Registered prepare verifies their filesystem identities under
the broker lock. Both prepare commands check registered boundaries under the
same lock as registration. The broker retains task clones. Q04 removal approval
and T02 executor isolation remain open. See tasks/T08.md for verification.
T05 is committed on `main`. The user approved T06 and directed work on `main`.

## Completed planning deliverables

AGENTS.md and .agents memory; PRD, FEASIBILITY, ARCHITECTURE, ORCHESTRATION,
DECISIONS and ROADMAP documents; tasks/README.md and T01-T23 task specifications.
The roadmap separates capability gates, durable foundation, planning/approval,
single-agent delivery, observable/recoverable MVP and optional parallelism.
Every task includes dependencies, scope, acceptance criteria and validation evidence.
T21 is explicitly split into smaller UI/release units before implementation approval.
Open user decisions Q01-Q08 are in docs/DECISIONS.md; the three earlier user choices
remain confirmed. No installation, functionality or executable agent config was added.

Documentation checks: all local Markdown links resolve; 23 task files are present;
all task dependency IDs exist; tracked diff whitespace check passes. Generated skills
remain ignored while AGENTS.md and the two memory files are eligible for versioning.
No application tests were run. Approved disposable probes now exist in ignored
storage/app/private/capability-probe.ps1; no product functionality was added.

## Measured capability update (2026-11-18)

Codex 0.169.0 on native Windows 11 Pro 26300: generated stable/experimental schemas,
initialized stdio, detected ChatGPT account, discovered models (default gpt-6.2-sol),
completed no-tools marker turn and same-process resume. Marker usage: 12,900 input,
7 output tokens; inherited context needs reduction. Read-only read/create/overwrite/
delete and workspace-write normal/Git-config/outside sentinel operations were tested.
Reads/normal writes passed; protected writes denied and original files preserved.
Custom outputBytesCap is unsupported with Windows sandbox; retries omitted it.
Fresh native review identified an inline boundary bug, returned a prose String and
noted missing tests. It is not a structured commit verdict or full diff-review proof.
Full process/isolation/review matrices and PHP runner remain unverified. Sanitized
results/schema bundles: %TEMP%/orchestrator-capability-0169/. Durable report contains
environment, binary/schema hashes and result limitations.

## PHP 8.5 setup (2026-11-18)

The user explicitly approved PHP 8.5 setup. Re-fetched Laravel's agent instructions
and inspected the php.new Windows 8.5 installer, but did not need to execute it:
PHP 8.5.12 already existed at
C:/Users/MohamedSaidFactifBV/.config/herd-lite/bin/php.exe. Machine PATH placed
C:/tools/php83 first. Created the previously absent user all-hosts PowerShell profile
at C:/Users/MohamedSaidFactifBV/Documents/WindowsPowerShell/profile.ps1 to prepend
Herd Lite's bin for this account's PowerShell sessions. Machine PATH and PHP 8.3
files were preserved; no runtime binary, Composer package or Laravel app was installed.
User should reopen PowerShell (or dot-source the profile) for an existing terminal.
This is PowerShell configuration, not a system-wide cmd.exe PATH change.

Verified from a fresh profile-loading PowerShell with reconstructed machine+user PATH:
php resolves to 8.5.12; Composer 2.8.12 uses it; php artisan --version reports Laravel
13.43.0; composer check-platform-reqs --lock passes. pdo_sqlite/sqlite3 are available;
reported SQLite is 3.45.2. A bounded no-file-write Symfony Process 8.1.10 probe passed
two-way asynchronous stdin/stdout (PING then PONG, exit 0). This is not full Codex
runner, process-tree cleanup, sandbox or recovery validation. No PHP source file was
modified, and no application tests/migrations/dependency installation were run.

## T05 workflow state (2026-11-18)

The user approved T05 and deferred its T04 dependency. Implemented the SQLite
workflow, immutable request revision and audit tables, plus a version-guarded Laravel
action for creation, clarification, amendments and entry into planning. Approval
and execution belong to later tasks. On Windows PHP 8.5.12, Pint and eight focused
PHPUnit tests passed (32 assertions), including rollback and a two-connection SQLite
version race. Native read-only Codex follow-up review reported no remaining
findings. macOS validation remains deferred.

## T06 command journal, outbox and leases

Entering planning now stores command intent and outbox publication state in the
workflow transaction. A bounded SQLite sweep publishes commands and flags expired
or superseded commands for reconciliation. A generation can be replaced only
after trusted process-stop confirmation. T07 owns native process verification and
wire dispatch. Windows PHP 8.5.12 verification passed Pint, PHPStan and all 62
Laravel tests with 249 assertions. See tasks/T06.md for review and limitations.

## macOS T02 follow-up (2026-12-07)

The user lifted the macOS deferral and requested this work on main. On arm64
macOS 15.2 build 24C101 with Codex CLI 0.174.0, the built-in workspace profile
could write a sibling fixture under the system temp directory. A temporary
profile with an explicit deny protected that fixture from direct reads and
writes and a child write through a symlink. Workspace write succeeded, the
fixture Git config stayed intact, and the tested loopback connection failed
under Seatbelt. App Server initialized over stdio and exited 0 after idle EOF.
Full role/tool/MCP coverage, broker integration, broad isolation and active
lifecycle/recovery remain open. Local PHP is 8.4.12 and Composer dependencies
are absent. Executor writes remain gated. See docs/CAPABILITY-VALIDATION.md.

## T02 closeout (2026-12-07)

The user directed closure of T02. On main, the investigation is closed with
failed and inconclusive results. See tasks/T02.md for the five dispositions.
The trusted Laravel broker and its disposable clone handoff passed on macOS
PHP 8.5.12. The default macOS PHP remains 8.4.12. Existing Composer dependencies
were installed from the lock file. The decisive failures were outside-secret
read and loopback access on Windows, inherited MCP exposure under a shared
macOS Codex home, and surviving subprocesses after macOS App Server was
abruptly stopped. The executor gate and native release acceptance remain
blocked. Later implementation or remediation needs separate scope approval.

## T04 native starter baseline (2026-12-07)

The user approved existing-starter baseline checks and documentation while the T02
gates remain in place. See tasks/T04.md for native startup and shutdown. On macOS,
locked PHP platform requirements passed and an HTTP-only smoke check passed.
The user then approved npm ci and Q08. The locked install, frontend build and
TypeScript check passed. All 40 focused Auth, Settings and Dashboard tests passed
with 145 assertions after building assets on macOS. Combined development startup
and shutdown were verified with PHP 8.5.12 and disposable SQLite. The repository
formatting check initially flagged 31 Markdown files and passed after formatting.
Independent native review found a missing PATH verification step, which the T04
startup instructions now include. Windows acceptance remains open. Q08 uses
starter sign-in with one explicitly provisioned local account. Registration changes belong in a separate auth task (D18).
No application code, manifests, lockfiles or auth configuration changed.

## T09 design follow-up (2026-12-07)

On docs/t09-context-design, tasks/T09.md records a proposed pinned-source
snapshot, scoped discovery and exclusions, manifest revalidation and selective
research reuse. This is design only. Q07 remains open and native integration
depends on T07 and the gated T08 workspace handoff. The branch starts from the
local T04 commit, which has not been pushed because GitHub authentication failed.

## Non-Windows blocker follow-up (2026-12-07)

On macOS, the full PHPUnit suite passed (73 tests, 296 assertions), as did
PHPStan. Disposable probes showed that an outer Seatbelt policy protected an
unlisted sibling in a bounded fixture root, and that App Server command
processes escaped the launcher's group and session. The separately identified
fixture command group could be stopped, but no complete inventory was proven.
Keep T02 executor and T07 lifecycle gates closed. See the macOS-only blocker
follow-up in docs/CAPABILITY-VALIDATION.md. Windows work was deferred by the user.

## T07 and T09 standalone code (2026-12-07)

The user approved implementing the T07 transport adapter and the T09 context
collector and research cache, in that order. The adapter handles one caller-owned
connection and preserves its outstanding request on disconnect. The collector
reads pinned Git objects and exposes a metadata-only context:snapshot Artisan
command. Research results have immutable database references and per-lookup
freshness. Native process supervision, live role dispatch, workspace revalidation
and Q07 retention remain outside these slices. On macOS, 86 PHPUnit tests
passed with 342 assertions. PHPStan, Pint, formatting and lint passed.
Independent review findings received focused regression coverage. No package
changes or Windows work. See tasks/T07.md and tasks/T09.md.

## T21 request intake and history slice (2026-12-08)

The user approved bringing forward the standalone dashboard slice. The
authenticated dashboard saves requests through T05 and lists workflows
owned by the signed-in user. Detail pages expose immutable revisions and
audit history. The SQLite ownership migration preserves ownerless legacy
rows. Cached workflow history is encrypted and cleared on logout. The
macOS full suite passed (89 tests, 408 assertions), as did PHPStan, Pint,
frontend build, TypeScript, formatting and lint. Firefox smoke and a
populated SQLite upgrade and rollback passed. Submission stops at inspecting
and enqueues no runner work. Full T21 and native release gates remain open.
