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

Current batch: sixth functional change 2.51 has passed focused/affected checks;
full regression for 2.46–2.51 is now due and pending. Do not claim a new full
baseline or reset the counter until that run passes.
Last full baseline remains 2.45 / 7e09aad; no full run for 2.46 through 2.50 alone.
The next full regression is due after completing the six-change batch since
baseline 2.45: expected 2.51 if increments 2.46 through 2.51 remain six distinct
changes. The final full-run result and verified checkpoint are in /workspace/phase-2-status.md.

Focused failures are fixed and retested immediately; the batch schedule does not
defer a failing change's own verification. Development schema validation,
migration checks and container lint remain applicable per change. No full run was
performed for increments 2.40 through 2.44 alone.
