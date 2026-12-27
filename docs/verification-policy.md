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

Current batch counter: 3/6 after completing increments 2.46 through 2.48.
Last full baseline remains 2.45 / 7e09aad; no full run for 2.46 through 2.48 alone.
The next full regression is due after completing the six-change batch since
baseline 2.45: expected 2.51 if increments 2.46 through 2.51 remain six distinct
changes. Three changes remain after 2.48.

Focused failures are fixed and retested immediately; the batch schedule does not
defer a failing change's own verification. Development schema validation,
migration checks and container lint remain applicable per change. No full run was
performed for increments 2.40 through 2.44 alone.
