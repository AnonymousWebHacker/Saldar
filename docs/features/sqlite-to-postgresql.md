# Copying SQLite to PostgreSQL

`saldar:copy-sqlite-to-postgres` copies a consistent SQLite snapshot into a dedicated, empty PostgreSQL database. Running it without `--execute` checks that the tables and columns match and that the destination contains no rows. The copy preserves IDs and the migration history, verifies row counts and foreign keys, and advances owned PostgreSQL sequences past the imported IDs and SQLite high-water marks. It leaves the active connection and the source file alone.

## Administration → Settings → Database and backups

On a self-hosted SQLite installation, **Database migration** uses the operator's configured backup and destination. Set `SQLITE_MIGRATION_SNAPSHOT` to the absolute path of a standalone SQLite backup readable by PHP. Enter the PostgreSQL host, port, database name, username and password in the panel. The credentials are used for the request and are not saved by Saldar. Optionally set `SQLITE_MIGRATION_POSTGRES_URL` to offer a server-configured destination. For a private or loopback PostgreSQL host entered in the panel, list that host in `SQLITE_MIGRATION_ALLOWED_PRIVATE_HOSTS` (comma-separated). Refresh Laravel's configuration cache after changing these settings. Keep the backup fixed through validation and execution, and keep the destination dedicated to the migration. The PostgreSQL connection defaults to requiring TLS for TCP connections.

1. **Test connection** checks PostgreSQL connectivity.
2. **Validate migration** rehearses the full copy, checks the data and constraints, and rolls the transaction back. It authorizes the same administrator to copy that backup to that destination for 15 minutes.
3. **Copy to PostgreSQL** repeats the checks and commits the import. It leaves the running Saldar connection on SQLite.

The buttons run synchronously. For a database whose import can exceed HTTP or PHP request limits, use Artisan with `--validate` and then `--execute`.

## Prepare and rehearse

1. Back up the SQLite database using SQLite's backup facility. Keep the application key, storage, and module files and enablement configuration with the installation backup. Keep backups private.
2. In a scratch PostgreSQL database, run the migrations for the same Saldar revision and for each module represented in the snapshot. Use the PostgreSQL client tools to dump **only the schema** from that database into a separate empty target. This keeps application and migration seed rows out of the target. Use a role that owns the target tables and sequences.
3. Ensure legacy tables and columns are accounted for. If the command reports a mismatch, compare the snapshot to the expected schema and prepare a compatible destination before retrying. Verify the source migration ledger separately, especially for modules installed manually. A module table can exist even when its migration was never recorded. Correct such discrepancies in a working copy only after verifying the schema, and keep the original backup.
4. Configure an Artisan process with the dedicated PostgreSQL connection. Use protected environment configuration for credentials. With the default target name, the command uses the configured `pgsql` connection. Run the checks before opting into the copy.

```sh
php artisan saldar:copy-sqlite-to-postgres /path/to/snapshot.sqlite
php artisan saldar:copy-sqlite-to-postgres /path/to/snapshot.sqlite --execute
```

5. In a local instance pointing at the destination, compare per-company invoice totals, balances, payment amounts, and allocations. Verify existing public links, recurring invoices, and Yape reconciliation with a duplicate notice. With both engines loaded, a successful rehearsal should include the application's normal write paths to check that generated IDs work.

## Cutover

During an agreed window, pause application writes, queue workers, and recurring billing. Make sure payment notices can be held and replayed. Take a final SQLite backup and repeat the rehearsal steps against a new empty destination. Change the application's connection after verification. Keep the original SQLite database and take a PostgreSQL backup. If rollback is necessary after any PostgreSQL writes, reconcile those changes before reopening SQLite.

### Activate the new connection from Database and backups

On a self-hosted instance, set `DB_WEB_SWITCH_ENABLED=true` to enable **Change active connection** in **Database in use**. Use it during the cutover window after verifying the imported database. The target must contain the same super administrator (including their current password hash) and application migration history. Selecting **Activate PostgreSQL** repeats the checks and opens the new connection on the next request.

The override and the previous connection are encrypted with the application key in `storage/app/active-database.enc`. Keep this file with the instance backup. The screen can restore the previous connection while the current instance is reachable. If it cannot start, set `DB_WEB_SWITCH_ENABLED=false` and refresh configuration/restart the application to use the original environment connection. Restart long-lived workers after either change and reconcile any writes made after switching before reopening the old database. Use a single application instance for this web workflow.
