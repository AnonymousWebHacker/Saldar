<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PDO;
use Pdo\Sqlite;
use PDOException;
use RuntimeException;

class CopySqliteToPostgres extends Command
{
    protected $signature = 'saldar:copy-sqlite-to-postgres
        {source : Path to a consistent SQLite backup}
        {--target=pgsql : Configured PostgreSQL connection}
        {--validate : Rehearse the entire copy and roll it back}
        {--execute : Copy into the empty destination, after a successful preflight}';

    protected $description = 'Validate and copy a Saldar SQLite backup into an empty PostgreSQL schema';

    public function handle(): int
    {
        $path = realpath($this->argument('source'));
        $target = $this->option('target');

        if (! $path || ! is_file($path) || ! is_readable($path)) {
            $this->error('Provide a readable SQLite backup file.');

            return self::FAILURE;
        }

        if (config("database.connections.$target.driver") !== 'pgsql') {
            $this->error('The target must be a configured PostgreSQL connection.');

            return self::FAILURE;
        }

        $validate = $this->option('validate');
        $execute = $this->option('execute');
        if ($validate && $execute) {
            $this->error('Choose either --validate or --execute.');

            return self::FAILURE;
        }

        $table = null;

        try {
            $sqlite = new PDO('sqlite:'.$path, options: [Sqlite::ATTR_OPEN_FLAGS => Sqlite::OPEN_READONLY]);
            $sqlite->beginTransaction();

            $postgres = DB::connection($target)->getPdo();
            $postgres->beginTransaction();
            $postgres->exec("SET LOCAL lock_timeout = '5s'");
            $postgres->exec('SET LOCAL search_path = public, pg_catalog');

            $tables = $this->matchingTables($sqlite, $postgres);

            if ($execute || $validate) {
                $locked = array_map(fn ($name) => 'public.'.$this->identifier($name), array_keys($tables));
                $postgres->exec('LOCK TABLE '.implode(', ', $locked).' IN ACCESS EXCLUSIVE MODE');
            }

            $counts = [];
            foreach ($tables as $table => $columns) {
                $name = $this->identifier($table);
                if ($postgres->query("SELECT EXISTS (SELECT FROM public.$name)")->fetchColumn()) {
                    throw new RuntimeException("Target table $table already contains data.");
                }
                $counts[$table] = (int) $sqlite->query("SELECT COUNT(*) FROM $name")->fetchColumn();
            }

            if (! $execute && ! $validate) {
                $postgres->rollBack();
                $this->info(sprintf('Preflight passed: %d tables, %d rows. Use --execute to copy.', count($tables), array_sum($counts)));

                return self::SUCCESS;
            }

            $constraints = $this->deferForeignKeys($postgres);
            foreach ($tables as $table => $columns) {
                $this->copyTable($sqlite, $postgres, $table, $columns);
                $name = $this->identifier($table);
                if ((int) $postgres->query("SELECT COUNT(*) FROM public.$name")->fetchColumn() !== $counts[$table]) {
                    throw new RuntimeException("Row count differs for $table.");
                }
            }
            $table = null;
            $postgres->exec('SET CONSTRAINTS ALL IMMEDIATE');
            foreach ($constraints as $constraint) {
                $postgres->exec("$constraint NOT DEFERRABLE");
            }
            $this->restartSequences($sqlite, $postgres);
            if ($validate) {
                $postgres->rollBack();
                $this->info(sprintf('Validated %d tables and %d rows. The destination is still empty.', count($tables), array_sum($counts)));

                return self::SUCCESS;
            }

            $postgres->commit();

            $this->info(sprintf('Copied %d tables and %d rows. The application connection was not changed.', count($tables), array_sum($counts)));

            return self::SUCCESS;
        } catch (RuntimeException $exception) {
            if (isset($postgres) && $postgres->inTransaction()) {
                $postgres->rollBack();
            }
            // PDO messages can include row values or connection details.
            $this->error($exception instanceof PDOException
                ? 'Database error'.($table ? " in $table" : '').' (SQLSTATE '.$exception->getCode().').'
                : $exception->getMessage());

            return self::FAILURE;
        }
    }

    private function matchingTables(PDO $sqlite, PDO $postgres): array
    {
        $source = $sqlite->query("SELECT name FROM sqlite_schema WHERE type = 'table' AND name NOT GLOB 'sqlite_*' ORDER BY name")
            ->fetchAll(PDO::FETCH_COLUMN);
        $target = $postgres->query(<<<'SQL'
            SELECT table_name, column_name, udt_name
            FROM information_schema.columns
            JOIN information_schema.tables USING (table_catalog, table_schema, table_name)
            WHERE table_schema = 'public' AND table_type = 'BASE TABLE'
            ORDER BY table_name, column_name
            SQL)->fetchAll(PDO::FETCH_ASSOC);

        $tables = [];
        foreach ($target as $column) {
            $tables[$column['table_name']][$column['column_name']] = $column['udt_name'];
        }

        $missing = array_diff($source, array_keys($tables));
        $extra = array_diff(array_keys($tables), $source);
        if (! in_array('migrations', $source, true) || $missing || $extra) {
            throw new RuntimeException('Schema mismatch. Missing in PostgreSQL: '.implode(', ', $missing)
                .'; missing in SQLite: '.implode(', ', $extra).'. Prepare the schema with the same Saldar and module versions.');
        }

        foreach ($tables as $table => $columns) {
            $name = $this->identifier($table);
            $sourceColumns = $sqlite->query("PRAGMA table_info($name)")->fetchAll(PDO::FETCH_ASSOC);
            $names = array_column($sourceColumns, 'name');
            if (array_diff($names, array_keys($columns)) || array_diff(array_keys($columns), $names)) {
                throw new RuntimeException("Columns differ for $table. Prepare matching schemas before copying.");
            }
        }

        return $tables;
    }

    private function copyTable(PDO $sqlite, PDO $postgres, string $table, array $columns): void
    {
        $name = $this->identifier($table);
        $fields = implode(', ', array_map($this->identifier(...), array_keys($columns)));
        $parameters = implode(', ', array_fill(0, count($columns), '?'));
        $insert = $postgres->prepare("INSERT INTO public.$name ($fields) OVERRIDING SYSTEM VALUE VALUES ($parameters)");
        $rows = $sqlite->query("SELECT $fields FROM $name");

        while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
            foreach ($columns as $column => $type) {
                if ($row[$column] !== null && $type === 'bytea') {
                    $row[$column] = '\\x'.bin2hex($row[$column]);
                }
            }
            $insert->execute(array_values($row));
        }
    }

    private function deferForeignKeys(PDO $postgres): array
    {
        $keys = $postgres->query(<<<'SQL'
            SELECT t.relname, c.conname
            FROM pg_constraint c
            JOIN pg_class t ON t.oid = c.conrelid
            JOIN pg_namespace n ON n.oid = t.relnamespace
            WHERE n.nspname = 'public' AND c.contype = 'f' AND NOT c.condeferrable
            SQL)->fetchAll(PDO::FETCH_ASSOC);

        $constraints = [];
        foreach ($keys as $key) {
            $table = $this->identifier($key['relname']);
            $name = $this->identifier($key['conname']);
            $constraint = "ALTER TABLE public.$table ALTER CONSTRAINT $name";
            $postgres->exec("$constraint DEFERRABLE");
            $constraints[] = $constraint;
        }
        $postgres->exec('SET CONSTRAINTS ALL DEFERRED');

        return $constraints;
    }

    private function restartSequences(PDO $sqlite, PDO $postgres): void
    {
        $highWaterMarks = [];
        if ($sqlite->query("SELECT 1 FROM sqlite_schema WHERE name = 'sqlite_sequence'")->fetchColumn()) {
            $highWaterMarks = $sqlite->query('SELECT name, seq FROM sqlite_sequence')->fetchAll(PDO::FETCH_KEY_PAIR);
        }

        $sequences = $postgres->query(<<<'SQL'
            SELECT t.relname AS table_name, a.attname AS column_name,
                   quote_ident(ns.nspname) || '.' || quote_ident(s.relname) AS sequence_name,
                   ps.seqstart
            FROM pg_class s
            JOIN pg_namespace ns ON ns.oid = s.relnamespace
            JOIN pg_sequence ps ON ps.seqrelid = s.oid
            JOIN pg_depend d ON d.objid = s.oid AND d.classid = 'pg_class'::regclass
                AND d.refclassid = 'pg_class'::regclass AND d.deptype IN ('a', 'i')
            JOIN pg_class t ON t.oid = d.refobjid
            JOIN pg_namespace nt ON nt.oid = t.relnamespace
            JOIN pg_attribute a ON a.attrelid = t.oid AND a.attnum = d.refobjsubid
            WHERE nt.nspname = 'public' AND s.relkind = 'S'
            SQL)->fetchAll(PDO::FETCH_ASSOC);

        foreach ($sequences as $sequence) {
            $table = $this->identifier($sequence['table_name']);
            $column = $this->identifier($sequence['column_name']);
            $max = $postgres->query("SELECT MAX($column) FROM public.$table")->fetchColumn();
            $highWaterMark = $column === '"id"' ? ($highWaterMarks[$sequence['table_name']] ?? 0) : 0;
            $next = max((int) $sequence['seqstart'], (int) $max + 1, (int) $highWaterMark + 1);
            $postgres->exec("ALTER SEQUENCE {$sequence['sequence_name']} RESTART WITH $next");
        }
    }

    private function identifier(string $identifier): string
    {
        return '"'.str_replace('"', '""', $identifier).'"';
    }
}
