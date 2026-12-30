# Increment 3.06 — versioned platform backup settings

GET/PUT /api/platform/backup-settings is restricted to an active, freshly checked
actual platform administrator. Approved defaults: daily 03:00 Africa/Casablanca,
30-day daily retention, last 3 successful weekly/monthly copies, 3 additional
retries 30 minutes apart. The administrator can save daily/weekly/monthly, local
time/IANA timezone, retention and retry settings. Complete typed input, current
version and reason are required; serialized writes reject stale updates and
persist the actor/time and activity history atomically. Last successful-copy and
retained-snapshot-file safeguards cannot be disabled through this interface.

The response explicitly says settings_only, destinationConnected=false and
schedulerConnected=false. These are configuration values, not a working remote
PC backup, scheduled execution, operational failure-alert delivery or a guarantee
that current backups are protected. No existing copy is removed by a settings
change. Weekly/monthly execution-day integration remains with the scheduler;
settings do not silently install cron or call the legacy database-only script.
Target paths/credentials and execution commands cannot be supplied through this
API. Migration Version20261230184717 seeds one default policy and refuses downgrade
after configuration changes. Only the dedicated test database was migrated.

Verification: 16 affected checks / 104 assertions, exit 0, zero failures/errors/
skips, schema and container lint passed. Covers defaults, weekly/monthly updates,
retention/retries/timezone, existing-token role revocation, tenant-owner denial,
unknown/path/malformed/partial/invalid input, stale version, rollback on failed
audit, downgrade protection and affected company/platform storage reads. No full
backend regression. Evidence: /workspace/phase-2-logs/backup-settings.*.

Actual PC destination, encrypted transfer, complete DB/media snapshot creation,
manifest retention, separate restore validation and scheduler/failure delivery
remain implementation/integration work. Legacy scripts/backup.sh is database-only
and has older retention defaults; do not treat it as a V3-complete backup.
