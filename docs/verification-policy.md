# Backend verification cadence — user instruction

The user explicitly changed verification cadence during increment 2.40:

- Run focused tests for each functional change and the affected connected paths.
- Run the full backend regression only after six functional changes have been
  completed since the last full run. A functional increment counts once,
  regardless of how many files, fixes or focused runs it contains.
- Do not describe focused verification as a full regression run.
- Keep the last full baseline and the batch counter in /workspace/phase-2-status.md.

Last full baseline: increment 2.45, 1628 tests / 10480 assertions, exit 0,
zero errors/failures/skips. The verified local commit is recorded in
/workspace/phase-2-status.md. The six-change batch 2.40–2.45 is complete and
received this full run after focused/affected verification per increment.
Previous full baseline: 2.39 / df9a36d, 1464 tests / 9449 assertions, exit 0.

User override after increment 2.51: defer the next full backend run until six
further functional changes are completed (expected 2.52–2.57). Continue focused
and affected-path verification for every change. The scheduling counter for this
new interval starts at 0/6 after 2.51; this does NOT establish a new full baseline.
The attempted 2.46–2.51 full run stopped with PHP's 128 MiB memory exhaustion
in PHPUnit's data-provider exporter, exit 255, and did not finish. Its oversized
attachment fixture was changed to generate bytes inside the test instead of
retaining/exporting them in provider metadata; the rejection behavior and upload
size remain identical. Targeted verification is recorded in the increment doc.
Do not rerun the full suite now: the user's later explicit deferral supersedes
the earlier due-at-2.51 schedule. Carry those six changes into the eventual full
regression as well. Last successful full baseline remains 2.45 / 7e09aad,
1628 tests / 10480 assertions, exit 0. Do not describe the partial run or focused
checks as a completed full regression.

Focused failures are fixed and retested immediately; the batch schedule does not
defer a failing change's own verification. Development schema validation,
migration checks and container lint remain applicable per change. No full run was
performed for increments 2.40 through 2.44 alone.
