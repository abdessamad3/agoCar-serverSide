# Backend verification cadence — user instruction

LIVE USER INSTRUCTION (reaffirmed explicitly; see ../AGENTS.md): continue
authorized V3 work until complete. Do not stop at 20 or after correcting a failed
test. Fix failures, verify affected paths, give concise updates and continue.
Only user stop/completion ends normal work. Routine increment completion and
progress reports are not stopping points; continue in the same active task.
Explain genuinely required user information/decision or an unavoidable blocker.
Full regression remains explicitly cancelled until newly requested; no automatic
full run, no successful-full-baseline or counter reset.

Historical pause after 2.78 (superseded by the live instruction above): complete the current fix with its tests, then
stop to discuss plans. Current fix is complete (5 / 137, exit 0; schema/lint pass).
No next fix or test run is authorized by the older continuous-work instruction.
Work batch paused at 7/20; no full-test restart or baseline/counter reset.

Historical cancellation context: the user cancelled the full regression after 2.71 and later
explicitly authorized focused financial work (2.72–2.75). Do not restart full
testing without a new explicit request; the historical cadence below does not
override that cancellation. Last full baseline remains 2.45. No counter reset.


Historical scheduling instruction after increment 2.51 (superseded):

- Run focused tests for each functional change and its affected connected paths.
- Run the full backend regression after every 20 functional changes. A functional
  increment counts once, regardless of files, fixes or focused runs it contains.
- The scheduling interval started at 0/20 after 2.51. Current counter: 20/20 after
  2.71, verified with focused/affected checks. The 20-change boundary is reached;
  the full regression is pending and the counter must not be reset before it.
- Documentation-only updates do not advance the functional-change counter.
- Do not describe focused verification or a partial run as a full regression.
- Keep the last successful full baseline and scheduling counter in
  /workspace/phase-2-status.md.

This explicit instruction supersedes the earlier six-change cadence and the
intermediate deferral until six further changes. Do not run a full suite now.
Focused failures are fixed and retested immediately; the batch schedule does not
defer a failing change's own verification. Development schema validation,
migration checks and container lint remain applicable per change.

Last successful full baseline: increment 2.45 / 7e09aad, 1628 tests / 10480
assertions, exit 0, zero errors/failures/skips. The six-change batch 2.40–2.45
received that full run. Previous full baseline: 2.39 / df9a36d,
1464 tests / 9449 assertions, exit 0.

The attempted 2.46–2.51 full run stopped with PHP's 128 MiB memory exhaustion
in PHPUnit's data-provider exporter, exit 255, and did not finish. Its oversized
attachment fixture was changed to generate bytes inside the test instead of
retaining/exporting them in provider metadata; upload size and rejection behavior
remain identical. Targeted attachment verification passed 31 tests / 187 assertions.
The scheduling restart is the user's deferral, not a new full baseline. Include
all changes since 2.45 in the eventual full regression, including 2.46–2.51.

## Cost-aware work style — user instruction after 2.55

Read the saved checkpoint and touched files instead of rereading the conversation
or entire project. Verify each functional change with focused and genuinely
affected paths; avoid repeating successful broad subsets without a new dependency,
source change, failure or unresolved concern. Full backend cadence stays 20 changes.
Keep progress/output concise, preserve reviewable checkpoints and GitHub backups,
and retain checks for money, authority and tenant isolation. Documentation-only
updates do not count as functional changes.

## Continuous work — explicit user instruction after 2.65

Do not end the work turn after each successful increment. Continue approved V3
work until a test fails or the current batch reaches 20 functional increments.
Keep concise progress updates while working. At 20, run the scheduled full backend
regression and report the result; do not automatically start another batch.
A test failure permits pausing to explain the failed check and current state;
do not claim the change passed. Preserve reviewable checkpoints and GitHub backups.
Documentation-only saves do not count toward the 20 functional increments.

Additional user instruction during 2.66: notify the user before any full backend
regression. Do not start a full run silently. Focused checks continue per change.
At the 20-change boundary, report/announce before the scheduled full run.

Boundary reached at 2.71: all focused checks for 2.66–2.71 passed; no full run
started in this turn. User notified that full regression is next. New functional
work stops here under the continuous-work instruction. Last successful full
baseline remains 2.45, not 2.71. Next continuation should address this pending
regression before another functional batch.

- Latest instruction: user explicitly stopped the full regression while running.
  Docker test container termination was verified. Exit 137 is user cancellation,
  not a completed regression or evidence of memory exhaustion. Last displayed
  progress: 61/2035 (2%). No complete JUnit result accepted. Counter remains
  20/20; successful full baseline remains 2.45. Do not restart full tests without
  a new user request. Log: /workspace/phase-2-logs/backend-2.71-full-stopped.log.

After cancellation, user explicitly continued remaining financial work. 2.72 is
one additional functional increment beyond the reached 20-change boundary
(21 since the 2.51 scheduling restart). This does not reset the pending full
regression or replace the successful 2.45 baseline. Full testing stays stopped
until newly requested; focused/affected checks continue.

2.73 completes a second explicitly authorized post-boundary increment (22 since
2.51), with 9 / 310 final focused checks. A new assertion failed on a wrong API
field name, was fixed and verified. Pause after that resolved failure under the
continuous-work stop condition. The user-cancelled full run remains incomplete;
do not restart without a new explicit request.

2.74 is a third explicitly authorized post-boundary increment (23 since 2.51).
All focused/affected checks passed. Prior cancelled full run remains incomplete;
no counter reset, new full baseline or automatic restart.

## Reaffirmed continuous work after 2.74 — explicit user correction

Do not end the turn at each successful increment. Continue approved work and
save checkpoints while giving short progress updates. Pause only for a failing
test or after 20 functional changes in the work batch. Treat 2.72–2.74 as the
first 3 of the current post-boundary work batch (2.72–2.91); this work counter
is separate from the unresolved full-regression backlog. Do not run full tests
at the boundary: the user explicitly stopped them. No full baseline reset.

2.75 passed focused checks; continuous work batch now 4/20. No final pause on
success. Full-test backlog is unchanged and full regression remains cancelled.

2.76 passed focused checks; continuous work batch 5/20, no success pause. Full
regression remains cancelled and the previous full baseline stays 2.45.

2.77 passed focused checks; continuous work batch 6/20. No successful-check pause
or full-regression restart. New schema was checked on the dedicated test DB only.

2.78 passed focused checks; work batch 7/20, continue on success. No full run.

## 2.79 checkpoint and current continuation rule

Latest explicit user instruction supersedes all historical twenty-change and
repaired-failure pause rules above: continue approved V3 work, fix and verify
failures without stopping, and give concise progress. Full regression remains
cancelled until explicitly requested. The 28 increments since 2.51 are tracking
only; no automatic counter reset or new full baseline.

2.79: 10 focused tests / 369 assertions and 22 final affected tests / 518
assertions passed (overlapping suites), exit 0, zero errors/failures/skips.
Dedicated-test migration/schema and final container lint passed. See
[execution proof](phase-2-pure-credit-fee-execution.md). Continue to partial fees.

2.80: 22 tests / 745 assertions initial and 19 tests / 546 assertions final affected checks
passed, exit 0, zero errors/failures/skips, schema/lint passed. Suites overlap.
No full run. Continue to mixed cash/credit; no count-based pause or baseline reset.

2.81: 32 tests / 1111 assertions affected checks passed, exit 0, zero errors/failures/
skips; schema and container lint passed. The new ledger-corruption test fixture
was corrected after an initial SQL column error and the case now passes. Continue
without a repaired-failure pause. Full regression remains cancelled, baseline 2.45.

2.82: 13 tests / 403 assertions passed, exit 0, zero errors/failures/skips; schema/lint passed.
Continue approved work; no full run, baseline reset or twenty-change pause.

2.83: 12 tests / 269 assertions passed, exit 0, zero errors/failures/skips; schema/lint pass.
Approved-cash test fixture corrected to owner authority, target-vehicle transfer
checks strengthened. Continue approved work, no full restart or new baseline.

2.84: 47 tests / 1256 assertions final plus 1 tests / 27 assertions additional checks passed,
exit 0, zero errors/failures/skips; dedicated-test migration/schema and lint pass.
Initial focused suite overlaps. Continue; full regression stays cancelled, no
count-based or repaired-failure pause and no full baseline reset.

2.85: 12 tests / 293 assertions focused/affected history checks passed, exit 0, zero errors/
failures/skips; dedicated-test schema preflight passed. No full run, DI/schema
change, count-based pause or new full baseline. Continue approved correction work.

## Productivity counter — new explicit user instruction

Track completed tasks per work/credit cycle and per ISO week in Africa/Casablanca.
Use scripts/work_counter.py with docs/work-counter.json; its Markdown companion
shows the same totals. Baseline is verified 2.85, current cycle starts at zero.
One completed, tested and saved functional increment counts once. Focused tests,
reruns, repaired failures and bookkeeping for that increment do not inflate the
count. Pending 2.86 is not complete yet. A stable task ID cannot be counted twice.
The counter stores successful JUnit/exit evidence and the saved Git commit.
It cannot read subscription credits or detect a reset: close/start credit cycles
only on user instruction; preserve cumulative and weekly history. This is a
productivity measure, not a pause or full-regression scheduling threshold.

2.86: 45 tests / 1158 assertions final and 12 tests / 336 assertions focused checks passed,
exit 0, zero errors/failures/skips; suites overlap. Schema/lint passed. Refund
fixture now has explicit refund authority; no production grant change. First
eligible completed task after counter baseline 2.85; record once with its commit.
No full restart, baseline reset or count-based pause.

2.87: 24 tests / 524 assertions connected and 5 tests / 119 assertions final live-history
checks passed, exit 0, zero errors/failures/skips; suites overlap. Schema/lint pass.
Initial permission key corrected to existing payment.cancel. Register this unit
once after its implementation commit; tests/retries do not add counter tasks.
Continue approved work, no full restart, count-based pause or full-baseline reset.

2.88: 9 tests / 164 assertions focused/affected export checks passed, exit 0, zero errors/
failures/skips; schema/lint passed. No full run. Register this implementation once
in the productivity counter; test reruns/docs do not add tasks or stop work.

2.89: 25 tests / 79 assertions focused/affected bank-preview and permission checks passed,
exit 0, zero errors/failures/skips; schema/lint pass. Inactive-member fixture now
expects established 404. No financial write, new schema or full regression run.
Record one completed preview task, without adding tests/docs or pausing at 20.

2.90: 8 tests / 153 assertions passed after reproducing the JSON-order retry bug,
exit 0, zero errors/failures/skips; schema/lint passed. Object order only is ignored;
values/types/list order remain strict. No full run/new baseline; count one task.
