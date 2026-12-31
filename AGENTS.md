# Working rules — explicit user instructions

- Start every user-facing commentary/final message with `tach: <cycleCompleted> |
  lousbou3: <weeklyCompleted>`, using the live work counter. The first is completed
  tasks in the active credit cycle; the second is completed tasks in the current
  Africa/Casablanca ISO week. Never count work in progress, tests or docs as tasks.

- Continue authorized V3 tasks until they are all complete or the user explicitly
  asks to stop. Do not end work merely because one increment, a report, or twenty
  changes have been completed. Routine progress belongs in commentary, not a final
  response that stops the active task.
- Fix a failing focused test, verify the correction and continue. Report what
  changed without requiring the user to send another "continue".
- A genuinely missing required decision or an unavoidable environment/access
  blocker must be explained clearly; do not invent results or silently skip work.
- Run focused and affected checks for each functional change. Full regression is
  cancelled until the user explicitly requests it again; no count-based restart.
- Keep docs/work-counter.json and docs/work-counter.md current: one completed,
  tested, Git-saved logical functional increment counts once. Tests, retries and
  documentation are included, not extra tasks. Credit resets cannot be observed;
  close/start cycles only when the user reports/directs them.
- Stay within approved V3 scope. Tell the user before adding behavior outside the
  agreed specification. Keep concise Darija progress updates and preserve backups.

Read docs/current-checkpoint.md for the current state. Historical instructions
in older notes do not override these explicit current instructions.
