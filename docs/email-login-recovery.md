# Email login and 24-hour programme recovery

This branch targets the PHP/MySQL application and its existing Angular client.
No Docker/Jenkins configuration is changed. No deployment or production migration
is performed by this branch's test workflow. Do not merge to main casually:
the existing main workflow can deploy to EC2.

## Email rollout

- Both PHP registration paths require a unique, valid email and retain the username
  as a display name. New users still receive only the viewer role.
- PHP and Angular login accept email or username during enrollment. This is a
  compatibility phase, NOT strict email-only login yet. Existing API clients can
  continue sending `username`; new clients send `identifier`.
- Known email and username aliases resolve to the same existing failure counter:
  five failures block both for 15 minutes. Unknown emails are also rate limited.
- Existing users can use `account_email.php` (Login email in the sidebar) to add
  an email after current-password and CSRF verification. Enrollment cannot replace
  an already saved email. This is not an email ownership-verification service;
  no verification messages or automated password-reset emails are sent.
- Do not invent email addresses for existing users. Collect real addresses before
  a later email-only cutover. This branch intentionally does not lock out users
  whose email is still NULL.
- Angular links to the PHP account tools; its bearer-token login does not create
  a PHP session. A separate PHP sign-in may be required.

## Recovery

- PHP delete remains a scheduler/admin-only POST with CSRF. It now sets
  `deleted_at` and `deleted_by`, retaining all fields including `description`.
- Deleted records are hidden from the PHP list and API list and cannot be edited
  or deleted again through a stale link.
- `recycle_bin.php` is admin-only on the server, not merely hidden in navigation.
  Restore requires POST+CSRF and is accepted only when database NOW() is strictly
  before deleted_at + 24 hours. Exactly 24 hours is expired.
- Restore takes a row lock; the update and restore audit entry share a transaction.
  Audit failure rolls back restoration. Duplicate restores do not create extra logs.
- Already permanently deleted records cannot be recovered by this feature.
- Expired items remain hidden and unrestorable until optional cleanup. Nothing
  automatically purges data. `cleanup_deleted_programs.php` previews the eligible
  count; `--purge` explicitly permanently removes expired rows, preserving audit logs.
  Do not schedule it until the retention policy and backups are agreed.

## Local setup (Windows/XAMPP)

1. Export a private SQL backup. Keep it out of Git. Preserve config.php.
2. Use a separate local checkout/branch; do not discard uncommitted local work.
3. Confirm config.php points at the LOCAL program_manager database, not production.
4. Existing baseline tables users/programs/api_tokens/login_attempts/audit_logs are
   required. For older databases missing audit_logs, apply 002_audit_logs.sql first.
5. Preview the migration:

   `C:\xampp1\php\php.exe migrations\003_email_recovery.php`

6. Review the selected database and statements, then apply:

   `C:\xampp1\php\php.exe migrations\003_email_recovery.php --apply`

   The script skips already-added email/deletion columns and named indexes, so it
   handles the partial migration already performed in phpMyAdmin. It widens the
   existing login_attempts.username column without renaming or deleting counters,
   and extends the audit action enum. It does not fill or alter users' email values.
   MySQL DDL commits implicitly; a backup is required. On error stop and investigate.
7. Test on PHP first, then build Angular with the existing production command.
   Do not change API_BASE unless you intend to change the backend target.

## Checks before merge or deployment

- Existing username and saved email both log in; wrong passwords and five-failure
  lockout behave identically through PHP and API, including mixed alias attempts.
- Both registration screens save valid unique emails; duplicate/invalid emails fail.
- Email enrollment requires current password, rejects a missing CSRF token, and
  cannot overwrite an existing email or change role.
- Delete a disposable programme, check it disappears from PHP and Angular lists.
  A stale edit/delete link must fail. Restore it as admin; all fields must survive.
- Viewer/scheduler cannot open or POST to recycle_bin.php. Invalid CSRF is rejected.
- Test expired/24-hour-boundary and duplicate restores on disposable test records.
- Audit log includes a single restore event. Existing add/edit/delete history stays.
- Run the feature branch's CI: PHP syntax and disposable-MySQL integration tests,
  plus Angular production build. CI must pass before merge.
- Source review is not a substitute for browser/manual tests. Confirm mobile layout
  and keyboard accessibility of the extra registration field and new pages.

## Deployment/rollback

Back up production files AND its database. Migrate the intended production database
before publishing code that references the new columns. Neither GitHub nor a PHP
file upload automatically migrates MySQL. Existing deployment excludes SQL files;
run migration manually via CLI with the correct protected config.

Do not roll back to the old code while soft-deleted records remain: old queries
would display them, and old delete.php would permanently delete records. Disable
access during rollback and use a reviewed restore plan/backup. Retain the new
columns and audit entries unless a separate reviewed rollback requires otherwise.
