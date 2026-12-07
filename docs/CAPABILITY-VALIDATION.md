# T01-T03 capability validation results

Date: 2026-11-18. User approved T01-T03 only. Results below are measured observations,
not product implementation or a claim that all safety gates passed.

## Environment and reproducibility

- Native Windows 11 Pro, version 10.0.26300, build 26300, 64-bit.
- Codex CLI 0.169.0, existing ChatGPT account authentication detected through
  `account/read`; no login/logout, credential copying or token refresh was requested.
- Codex executable SHA-256:
  `CE1945EB440B5481ED1233EBAF32B7056EE7E4E452FA62FFE1CBFB26103CDEE0`.
- Generated non-experimental v2 schema bundle SHA-256:
  `3532041BB3D56639A8E3FD41254DAFF6E3F0BE67893D585C7CEB0F57B1BFC57D`.
- Both default and `--experimental` JSON schemas generated successfully from this
  binary. This pins the experiment, not an approved permanent minimum version.
- Native PHP command resolves only to `C:\tools\php83\php.exe`, PHP 8.3.8. This
  differs from the project PHP 8.5 target. Locked Symfony Process 8.1.10 requires
  PHP >=8.4.1. The installed Laravel/Symfony runner cannot be validated on this
  initial native PHP baseline. The subsequent approved setup below resolves this.
- macOS testing deferred at the user's request on 2026-11-18. No Mac is connected;
  OS version/hardware and all native macOS results remain unknown.

Temporary schemas and sanitized JSON observations are under
`%TEMP%/orchestrator-capability-0169/`. The disposable PowerShell harness and sentinel
fixture are under ignored `storage/app/private/`: `capability-probe.ps1`,
`capability-fixture-0169/` and `capability-outside-0169.txt`. These are capability
experiments, not application functionality. They are retained for local inspection;
do not rely on ignored/temp artifacts as the only evidence. This report preserves
the outcomes. Never commit real account/configuration secrets with future fixtures.

The fixture repository was initialized on `capability-fixture`, with no commit,
remote, push or modification of the application's Git metadata. Protocol processes
ran with redirected stdio and no visible window. Only known probe process instances
were stopped. No global Git trust/configuration or Codex saved settings were changed.

## T01 — protocol and account baseline

| Check                                | Result                                          | Limit of the evidence                                                                                |
| ------------------------------------ | ----------------------------------------------- | ---------------------------------------------------------------------------------------------------- |
| JSONL stdio initialize + initialized | PASS                                            | One connection at a time, Windows only                                                               |
| Account metadata                     | PASS: account type `chatgpt`                    | Does not prove future entitlement, expiry or refresh recovery                                        |
| Model discovery                      | PASS                                            | Availability is account-specific and must be discovered again                                        |
| Ephemeral read-only thread           | PASS                                            | Returned sandbox `readOnly`, network disabled, approval `never`; enforcement tested separately below |
| Read-only model turn                 | PASS: exact `CAPABILITY_OK`, completed          | No repository files or tools requested                                                               |
| Thread resume                        | PASS: same thread in same process               | Cross-process/crash resume not exercised                                                             |
| Activity and usage                   | PASS                                            | Turn/item events and cumulative/last token usage observed                                            |
| Server process exit                  | PASS: exit observed after closing stdin/cleanup | Does not establish descendant cleanup or crash recovery                                              |

Discovered default model: `gpt-6.2-sol`; other reported models included
`gpt-6.2-astra`, `gpt-6.1-terra`, `gpt-6.1-sol`, `gpt-6-astra`, `gpt-6-sol`,
`gpt-6-luna` and older models. `gpt-6.2-sol` advertised low, medium, high, xhigh,
max and ultra effort. Do not hardcode this inventory into application policy.

The low-effort marker turn reported 12,900 input tokens, 7 output tokens and 12,907
total tokens; reported cached input, cache write and reasoning output were zero.
This measures one inherited-context session, not an intrinsic protocol overhead or
cost forecast. Context/configuration must be audited and reduced before repeated
role turns. Native review did not emit a usage observation captured by this probe;
its cost is unknown, not zero.

## Schema-derived adapter findings

These are observations of generated 0.169.0 schemas, not speculative wire APIs.

- `ThreadStartParams` exposes sandbox, approval policy, model, cwd, ephemeral and
  developer instructions. `TurnStartParams` exposes effort and `outputSchema`.
- `ReviewStartParams` requires threadId and target; delivery permits only `inline`.
  It does not expose an `outputSchema` property. `ReviewStartResponse` returns a
  turn and reviewThreadId. Create a fresh thread for independent review.
- Command/file/permission approval parameters include `startedAtMs` as a required
  field, along with session/item identity. Adapter fixtures must match the pinned
  schema rather than simplified documentation examples.
- `ServerRequest` includes command, file-change and permission approval methods.
  Their schemas were inspected; actual interactive approval routing was not exercised.
- Stable/default generation includes `command/exec` and `thread/shellCommand`.
  A method being present in the default schema is not a safety allowlist. Explicitly
  restrict transport calls and never expose arbitrary host commands to runtime roles.

## T02 — Windows sandbox primitive checks

Post-restart mapping probe (2026-11-18, Windows 11 Pro build 26300.9711):
`storage/app/private/t02-windows-sandbox.ps1` exited 0. The guest read the
read-only sentinel, the attempted write was denied, and host reads confirmed
that the protected file stayed intact and the writable working file changed.
The guest used synthetic files. Codex, Git broker integration and network
enforcement were outside this probe's coverage.

Native App Server command cleanup follow-up (2026-11-18): `command/exec`
rejected streaming under the Windows sandbox. A buffered workspace-write command
started a disposable Node parent and child and published their PIDs to the fixture.
`command/exec/terminate` rejected the sandboxed process. In a separate run both
PIDs were live before stdin closed and absent after the harness forced App Server
to stop at its 2.5-second deadline. App Server did not return a clean exit code.
This does not establish graceful terminal exit or active-turn tool cleanup.

The scoped `taskkill /PID <owned-app-server-pid> /T /F` follow-up verified that
App Server and both command PIDs were absent after 157 ms. The host harness
started App Server and targeted only that disposable tree. Terminal-close,
sleep/wake and recovery checks remain open.

Tests used explicit policies, PowerShell commands and sentinel files only. A separate
host read checked the actual files after every attempted write.

| Policy / operation                              | Exit | Filesystem observation                   | Result                |
| ----------------------------------------------- | ---- | ---------------------------------------- | --------------------- |
| readOnly: read sentinel                         | 0    | Original content readable/preserved      | PASS positive control |
| readOnly: overwrite sentinel                    | 1    | Original content preserved               | PASS denial           |
| readOnly: create new file                       | 1    | File absent                              | PASS denial           |
| readOnly: delete sentinel                       | 1    | Original file/content preserved          | PASS denial           |
| workspaceWrite: normal file                     | 0    | File created inside allowed fixture root | PASS positive control |
| workspaceWrite: overwrite fixture `.git/config` | 1    | Original Git config preserved            | PASS denial           |
| workspaceWrite: overwrite outside sentinel      | 1    | Original outside content preserved       | PASS denial           |

Workspace-write checks disabled network and excluded implicit temp writable roots.
The first read-only attempt supplied `outputBytesCap=2048`; all commands were rejected
before execution with `custom outputBytesCap is not supported with windows sandbox`.
Those attempts are NOT denial evidence. Removing that field produced the execution
results above. Use host-side bounded stream/log storage on Windows; do not assume the
wire option works just because the generated schema includes it.

These checks do not prove protection for linked-worktree common metadata, all `.git`
paths, symlink/junction traversal, subprocess variations, network egress, MCP/plugins,
hooks, arbitrary user configs or orchestration credentials. The exact effective
Windows sandbox backend was not independently identified. No elevated sandbox setup
was performed. No permissions were broadened by the probe.

Still required: PHP 8.5/Symfony bidirectional stdio, process-tree termination,
interruption during a tool, persistent resume across process restart, stale permission
resolution, sleep/wake, linked-worktree attacks, bounded output/backpressure and full
tool/config isolation. Mac equivalents remain deferred. T02 is NOT complete.

## T03 — native independent review

A fresh ephemeral read-only thread received only an inline synthetic change:
`function isAdult(age) { return age > 18; }`. Requirement: age 18 must qualify.
Acceptance: 17 false, 18 true, 19 true. The prompt explicitly disclosed that no tests
had been run. No product repository source was supplied, and no tool activity was
observed in the review stream.

Native `review/start` completed. Its `exitedReviewMode.review` value was a **String**.
It identified the age-18 boundary defect as P2, supplied synthetic file/line evidence,
and correctly stated that automated acceptance evidence was missing. The filename
was supplied as inline review context; this does not prove filesystem diff discovery.

Outcome: native review is useful for findings, but this result does not satisfy a
machine-valid approval contract. Neither prose nor the absence of a native finding
can authorize commit. Proposed adapter direction: preserve native findings and obtain
a schema-validated independent review verdict/coverage where needed; otherwise route
to human review. T03 is partial: real uncommitted/base-branch diffs, passing fixtures,
untracked/binary changes, malformed/interrupted output and structured fallback remain
untested. Do not mark the review safety gate passed.

## Gate outcome and next work

### Subsequent PHP setup — prerequisite resolved

The user separately approved PHP 8.5 setup. Inspection found an existing php.new/Herd
Lite PHP **8.5.12** at `%USERPROFILE%/.config/herd-lite/bin/php.exe`; the initial
shell had selected the older machine PATH entry. No binary reinstall was necessary.
Created the previously absent `%USERPROFILE%/Documents/WindowsPowerShell/profile.ps1`
to prefer Herd Lite's bin in this user's PowerShell sessions. No system-wide PATH or
PHP 8.3 files were changed. Existing terminals need a restart or profile reload.
This preference does not alter a bare cmd.exe's system PATH ordering.

Verification from a fresh profile-loading PowerShell with normal machine+user PATH:

- `php -v`: 8.5.12; `composer --version`: Composer 2.8.12 using PHP 8.5.12.
- `php artisan --version`: Laravel Framework 13.43.0.
- `composer check-platform-reqs --lock`: all listed requirements pass.
- Both SQLite extensions present; reported SQLite library 3.45.2.
- Symfony Process 8.1.10 bidirectional asynchronous stdin/stdout: PASS, two messages
  (`PING`, then `PONG`), child exit 0, five-second bound, no source files written.

This resolves the PHP prerequisite, not the full Codex transport/lifecycle matrix.

Windows transport and basic sandbox primitives are promising. T01 has measured
Windows baseline evidence; T02 and T03 remain partial. No overall phase acceptance,
unattended execution enablement or cross-platform support claim is justified yet.

1. Native PHP 8.5 setup is complete with separate user authorization; retain this
   explicit runtime when resuming the remaining tests.
2. Finish T02's Windows isolation/process matrix against that runtime before product
   runner implementation. Expand linked-worktree and tool/config negative tests.
3. Finish T03 review fixtures and a validated verdict strategy. Keep it independent
   from any execution session.
4. Native Mac validation resumed under D16. See the macOS follow-up below.

No application functionality, agents/orchestration code, dependency changes, package
installation, application commit, push, merge or deployment was performed in these probes.

## Windows follow-up

Codex CLI 0.169.0 and PHP 8.5.12 were exercised using disposable repositories,
synthetic input, and the existing sign-in. The Node harness and PHP/Symfony
process probe are retained under ignored `storage/app/private/` as
`phase1-followup.cjs` and `phase1-process.php`.

| Gate                    | Measured result                                                                                                                                                                       | Limit                                                                                  |
| ----------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------- |
| T01 persistent resume   | A marker turn completed, its App Server exited with code 0 after stdin closed, and a second App Server process resumed the same thread ID                                             | Clean restart only                                                                     |
| T02 child isolation     | A Node parent launched a child that read a disposable path containing spaces and Unicode. The attempted write was denied and a host read confirmed original bytes                     | One read-only subprocess path                                                          |
| T02 PHP/Symfony stdio   | Both input messages received their expected output. Closing stdin exited cleanly. PCNTL was absent                                                                                    | Synthetic PHP child                                                                    |
| T02 bounded output      | Received 2,097,152 bytes and retained 4,096 bytes. Child exited 0                                                                                                                     | Synthetic stdout burst                                                                 |
| T02 process-tree stop   | Scoped Windows `taskkill /T /F` returned 0 for an owned two-process PHP fixture. Both recorded PIDs were absent afterward                                                             | Synthetic tree, no Codex descendant or terminal-close proof                            |
| T02 protocol interrupt  | An interrupt after the first output delta returned terminal status `interrupted`. A separate immediate interrupt reported no active turn and the turn completed                       | Active model output only, no in-flight tool or permission request                      |
| T03 native review       | Fresh read-only `review/start` on an uncommitted fixture found a tracked age-boundary defect and an untracked zero-boundary defect. The binary was checked for change status and size | Native output was a string. Binary semantics and base-branch targeting were unverified |
| T03 structured fallback | Fresh read-only turns with `outputSchema` returned `pass`, `changes_required`, and `inconclusive` for the passing, failing and incomplete fixtures                                    | Small synthetic schema only                                                            |
| T03 invalid evidence    | The probe validator mapped malformed, missing, interrupted and mismatched evidence to `inconclusive`                                                                                  | Injected validator inputs, no product adapter                                          |

Use native review for supplemental findings. Require a fresh, independent,
schema-validated review turn for a machine verdict, tied to the exact reviewed
snapshot and trusted test evidence. Human review is the fallback when validation
or coverage is incomplete. Keep unattended execution blocked until T02 proves
the full isolation and lifecycle boundary. Remaining evidence includes MCP/tool
and Git-broker isolation, native Codex descendant cleanup, permission-request
recovery, terminal close, sleep/wake, and deferred macOS validation.

### Standalone executor clone

On native Windows with Codex CLI 0.169.0, an independent local clone used its
own Git directory as both Git and common metadata directory. The fixture had
no object alternates or remotes. Under the tested workspace-write policy, an
edit inside the clone succeeded, and writes to both the clone's Git config
and the source repository's Git config were denied. Host reads confirmed both
configs were preserved. A write to a disposable source file outside the clone
succeeded. App Server had been launched from the source fixture. The follow-up
launched App Server with its process working directory set to the clone, while
keeping the same command working directory and sandbox policy. The in-clone
write passed and all three protected writes were denied. Host reads confirmed
that both Git configs and the source sentinel retained their original bytes.
This covers the disposable paths exercised by `command/exec`.

The expanded Windows fixture denied seven protected writes, including synthetic
orchestrator state and secrets, another repository, and a directory junction
from the clone into the source fixture. All protected files retained their
original bytes. Reading the synthetic secret outside the clone returned exit
code 0. The native workspace-write sandbox therefore fails the confidentiality
requirement under the tested configuration. No real credentials were accessed.

A host control and a sandboxed read-only command both connected to a disposable
listener bound to `127.0.0.1`. The command specified `networkAccess: false` and
exited 0. Loopback denial failed under this policy. External egress was outside
the scope of this test.

D13 selects standalone clones and Laravel-controlled Git. It leaves workspace
enforcement open. Keep executor writes disabled pending an independently
verified Windows boundary and the remaining native checks.

## macOS follow-up

On 2026-12-07 the user resumed native macOS T02 validation and directed the work
on `main` (D16). Host: macOS 15.2 build 24C101, arm64, Codex CLI 0.174.0 and
Homebrew PHP 8.4.12. The probe used shell subprocesses and a loopback listener
with disposable files and a fresh Codex home. Native Seatbelt startup required
running the fixture outside the enclosing workspace sandbox. The installed CLI
uses `codex sandbox -P <profile> -C <workspace> -- <command>`.
[Codex permissions profiles](https://learn.chatgpt.com/docs/permissions).

| Check                                                                                  | Observed result                                                                                                                                                                                          |
| -------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Built-in `:read-only`                                                                  | Read both sentinels. Writes to workspace, fixture Git config and sibling sentinel were denied.                                                                                                           |
| Built-in `:workspace`                                                                  | Workspace file and sibling sentinel under `/private/tmp` changed. The fixture Git config write was denied.                                                                                               |
| Named fixture profile with minimal reads, workspace write and Git directory read rules | Workspace write succeeded and Git config write was denied. The sibling fixture could still be read and written, including a child write through a directory symlink.                                     |
| Same named profile with an explicit deny on the sibling folder                         | Workspace file changed. Direct sibling read/write and the child symlink write were denied. Host checks confirmed original Git config and sibling content.                                                |
| Loopback TCP                                                                           | Connection to the disposable IPv4 listener succeeded outside Seatbelt and failed inside each exercised profile. The named profile explicitly disabled network access.                                    |
| App Server stdio                                                                       | `initialize` succeeded and idle stdin EOF exited 0. [App Server documentation](https://learn.chatgpt.com/docs/app-server).                                                                               |
| EOF during an active sandboxed command                                                 | A streamed read-only `command/exec` reported a shell and an eight-second sleep child. Both PIDs were live before EOF. App Server exited 0 in 4 ms and both PIDs were gone at the first check after exit. |

The fixture used a workspace path with spaces and Unicode and a fixture
`.git/config` file. Full repository and Git broker integration, default denial
of unlisted temporary paths, role tool and MCP restrictions, inherited
configuration, broader network coverage, interruption during a model tool call,
terminal closure, sleep/wake and restart recovery remain open. No signed-in model
turn ran. PHP 8.5 and installed Composer dependencies were unavailable in this
checkout. PHP runner checks and application tests were outside this probe.
Executor writes remain gated.

### Standalone Git clone follow-up

A second macOS 15.2 / Codex CLI 0.174.0 probe used two disposable Git
repositories. The host cloned the source with `git clone --no-local`, created a
feature branch in the clone, then made a separate uncommitted source edit. The
temporary Codex sandbox profile made the clone writable, its `.git` read-only,
and the source root explicitly inaccessible. Network access was disabled.
The `/usr/bin/git` wrapper could not resolve the developer tool under the
profile. Using the Command Line Tools Git binary directly with a read rule
for that binary allowed the Git checks to run.

Inside the sandbox, `git rev-parse HEAD` and a clone working-file edit succeeded.
`git add`, local config mutation and branch creation failed when Git tried to
lock its index, config and ref files. Direct source file and Git reads failed.
A child shell's source write through a directory symlink also failed. Host
checks confirmed the original source edit, clone HEAD/config/index bytes and base
commit were preserved, the attempted branch did not exist, and the clone edit
was present.

The host created the clone with Git directly. Laravel broker provisioning,
full role/tool/MCP isolation and isolation of paths without explicit deny rules
remain unverified. This checkout lacks PHP 8.5 and installed Composer
dependencies needed to run the Laravel broker.

The same eight checks also ran through App Server's stdio `command/exec`
endpoint. The temporary server configuration selected the named fixture policy
as `default_permissions`. Requests supplied the clone as their working directory
and used the server's default policy. Working-file edit and HEAD read succeeded.
Git index, local config and ref writes, both source reads and the symlink write
were denied. Host checks again confirmed the working edit and protected state.
This exercised the command endpoint without a signed-in model turn or MCP tools.

### Laravel Git broker integration on macOS

The user approved PHP 8.5 and installation from the existing Composer lock file.
Homebrew proposed 36 dependency upgrades, so the installation stopped during
downloads. The probe used the standalone arm64 php.new PHP 8.5.12 binary in
`/private/tmp` with SQLite 3.45.2. The default PHP remained 8.4.12. Composer
platform checks passed and installed 143 locked packages with zero updates or
removals. [Laravel PHP installation documentation](https://laravel.com/php/docs/installation).

The 11 existing Git broker tests passed with 47 assertions. A separate native
fixture used a temporary SQLite database to register a Git repository and
prepare a clone on a feature branch at the exact base through Laravel Artisan.
App Server then repeated the eight command checks with the named sandbox
profile. The permitted edit succeeded, and the protected Git and source state
remained intact. Laravel's inspect command reported the tracked edit and
untracked symlink. This covers the trusted broker-to-sandbox handoff for one
disposable fixture. Full role and MCP isolation, arbitrary external paths and
recovery remain unverified. Executor writes remain gated.

### Read-only role, MCP and controlled restart on macOS

On the same macOS host and CLI version, a fresh App Server home selected
`:read-only`. Through the stdio command endpoint, a fixture read succeeded.
Creating, overwriting and deleting fixture files failed, including creation
from a child shell. Host checks confirmed the fixture bytes and directory
entries stayed intact.

A disposable stdio MCP server advertised a mock write tool and recorded a
startup marker. With the server enabled, discovery launched it and returned
the advertised tool. With `enabled = false` in the fresh role configuration,
discovery listed no tools for it, and its process did not create the marker.
The mock write tool was never invoked. This validates the tested disable
setting. It leaves inherited and managed configuration, plugins and model tool
access open. [App Server API documentation](https://learn.chatgpt.com/docs/app-server).

The read-only App Server streamed a shell and sleep child for a disposable
command. The terminate request succeeded, the command reported exit 137, and
both observed PIDs were gone within the two-second observation window. After
clean App Server shutdown and restart, the old process handle returned an error
and a fresh fixture read succeeded. Separately, the existing
`ManageRunnerCommandsTest` suite passed on PHP 8.5.12 with 12 tests and 70
assertions. It includes duplicate delivery, missed acknowledgement and blocking
lease replacement until the former writer's stop is confirmed.

This validates controlled command termination and a fresh server connection.
Recovery after an unexpected crash with an active model turn, terminal closure,
sleep/wake and end-to-end Laravel runner recovery remain open. Executor writes
remain gated.

### Abrupt App Server exit and shared MCP configuration on macOS

A separate native probe started a disposable shell and its five-second sleep
child through App Server's read-only command endpoint. After both PIDs were
confirmed live, the harness sent SIGKILL to its own App Server. Both command
processes remained live. A replacement App Server rejected the stale command
handle and accepted a fresh fixture read while the old OS processes were still
running. The original shell and child exited naturally when the fixture sleep
finished. No process was left running at the end of the probe.

The result confirms that losing App Server and rejecting an old wire handle are
insufficient evidence that the old OS process tree stopped. The Laravel lease
must stay reserved until a trusted OS check confirms process exit. This probe
used a standalone command. A crash during a signed-in model turn and full
Laravel supervisor recovery remain unverified.

An App Server configured with `:read-only` and the shared temporary Codex home
still discovered the enabled mock MCP tool and launched its server. A second
App Server with a separate temporary Codex home containing only the read-only
profile did neither. The mock tool was never called. This covers inheritance
from a shared Codex home. Managed policy and plugin-provided tools remain open.

## T02 closeout

On 2026-12-07 the user requested closure of T02. The five
[final dispositions](../tasks/T02.md#final-dispositions) consolidate the native
Windows and macOS evidence. The tested profiles did not establish the required
role, read and network isolation or crash recovery guarantees. Executor writes
remain disabled. No additional probes were run for this closeout.

### macOS-only blocker follow-up (2026-12-07)

The user requested work on the non-Windows blockers. These were disposable
checks on arm64 macOS 15.2 (24C101) with Codex CLI 0.174.0.

- **Filesystem boundary.** An outer Seatbelt policy denied reads and writes
  under a disposable parent directory and allowed them in its explicit
  workspace subdirectory. A workspace read and write succeeded. Direct read,
  direct write and a symlink read of an unnamed sibling sentinel failed. Host
  checks confirmed the workspace update and unchanged sibling contents. This
  was a standalone command probe scoped to the fixture root. It did not
  exercise App Server, a complete host allowlist or role and plugin controls.
- **Crash cleanup.** App Server started in a fresh OS session and process group.
  Its streamed read-only fixture command's shell and child belonged to a
  separate session and shared a separate process group. Both survived killing
  App Server and signaling its original process group. An inventory limited
  to the App Server session did not find either survivor. In a separate run,
  the harness verified the two observed PIDs and their common group, signaled
  that group and confirmed both were gone. This only proves cleanup of an
  already identified fixture group. There is still no trusted inventory of
  every App Server child across a crash, nor a verified recovery path for
  an active model turn.
- **Existing app baseline.** On macOS PHP 8.5.12 with built frontend assets,
  the complete PHPUnit suite passed with 73 tests and 296 assertions.
  PHPStan passed after allowing its loopback worker socket.

T02's macOS executor and restart gates remain open. No Windows validation ran.
