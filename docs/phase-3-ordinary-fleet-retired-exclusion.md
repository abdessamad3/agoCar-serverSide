#3.38 — Ordinary fleet excludes sold/archived records

V3§6.2 excludes sold/archived cars from the ordinary fleet. The scoped read query
now applies voitureStatus NOT IN (vendu,archive) and explicit deletedAt IS NULL
before search/date availability/count/pagination. An ordinary-list status/search
filter cannot reintroduce these records. Scoped historical detail and rental history
remain unchanged and retain their existing permissions. No lifecycle/status change,
financial record mutation or audit event is created by the read. Dedicated retired
listing/UI still belongs to the later fleet sale/archive destinations; no implicit
new archive permission or delete action was added.

41 focused aggregate/operational API cases239 assertions passed,0 errors/failures/
skips. Evidence /workspace/phase-2-logs/ordinary-fleet-retired.xml/log/exit.
Schema/mapping checks passed. First test fixture changed protected status through
a forbidden ORM setter; corrected only fixture seeding via test DB updates. Retained
failed evidence ordinary-fleet-before-fixture-lifecycle-fix.*. Production guard
was not weakened. No schema migration, frontend change, API restart/deploy or full
backend regression. Frontend3.37 customer forms52 Chrome + production build passed.

Superseded detail:3.39 restores the explicitly requested sold filter per V3§6.4;
ordinary defaults remain hidden. See phase-3-scoped-vehicle-profile-writes.md.
