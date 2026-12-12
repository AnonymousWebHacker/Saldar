# Copying SQLite to PostgreSQL

`saldar:copy-sqlite-to-postgres` copies a consistent SQLite snapshot into a dedicated, empty PostgreSQL database. Running it without `--execute` checks that the tables and columns match and that the destination contains no rows. The copy preserves IDs and the migration history, verifies row counts and foreign keys, and advances owned PostgreSQL sequences past the imported IDs and SQLite high-water marks. It leaves the active connection and the source file alone.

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
