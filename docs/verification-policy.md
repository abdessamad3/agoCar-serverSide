# Backend verification cadence — user instruction

The user explicitly changed verification cadence during increment 2.40:

- Run focused tests for each functional change and the affected connected paths.
- Run the full backend regression only after six functional changes have been
  completed since the last full run. A functional increment counts once,
  regardless of how many files, fixes or focused runs it contains.
- Do not describe focused verification as a full regression run.
- Keep the last full baseline and the batch counter in /workspace/phase-2-status.md.

Last full baseline: increment 2.39, commit df9a36d, 1464 tests / 9449 assertions,
exit 0. Increment 2.40 is change 1; increment 2.41 is change 2;
increment 2.42 is change 3; increment 2.43 is change 4;
increment 2.44 is change 5.
The next full regression is due after completing increment 2.45 if increments
2.40 through 2.45 remain six distinct functional changes.

Focused failures are fixed and retested immediately; the batch schedule does not
defer a failing change's own verification. Development schema validation,
migration checks and container lint remain applicable per change. No full run is
performed for increments 2.40 through 2.44 alone.
