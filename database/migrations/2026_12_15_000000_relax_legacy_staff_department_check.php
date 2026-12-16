<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_department_check');
        } elseif (DB::getDriverName() === 'sqlite') {
            $usersSql = DB::table('sqlite_master')->where('type', 'table')->where('name', 'users')->value('sql') ?? '';
            if (preg_match('/["`]?role["`]?\s*<>\s*\'department_staff\'/i', $usersSql) === 1
                && preg_match('/["`]?department_id["`]?\s+IS\s+NULL/i', $usersSql) === 1) {
                $this->rebuildLegacySqliteUsersTable();
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $invalid = DB::table('users')->where(function ($query): void {
                $query->whereIn('role', ['admin','department_staff'])->whereNull('department_id');
            })->orWhere(function ($query): void {
                $query->where('role', 'super_admin')->whereNotNull('department_id');
            })->exists();
            if ($invalid) {
                throw new RuntimeException('Cannot restore the legacy staff department check while staff records use the revised role rules.');
            }
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_department_check CHECK (role IN ('super_admin','admin','cr','department_staff') AND ((role = 'department_staff' AND department_id IS NOT NULL) OR (role <> 'department_staff' AND department_id IS NULL)))");
        }
    }

    private function rebuildLegacySqliteUsersTable(): void
    {
        $usersSql = DB::table('sqlite_master')->where('type', 'table')->where('name', 'users')->value('sql');
        $indexesAndTriggers = DB::table('sqlite_master')
            ->whereIn('type', ['index', 'trigger'])
            ->where('tbl_name', 'users')
            ->whereNotNull('sql')
            ->pluck('sql')
            ->all();

        $relaxedSql = preg_replace(
            '/CHECK\s*\(\s*\(\s*["`]?role["`]?\s*=\s*\'department_staff\'\s+AND\s+["`]?department_id["`]?\s+IS\s+NOT\s+NULL\s*\)\s+OR\s+\(\s*["`]?role["`]?\s*<>\s*\'department_staff\'\s+AND\s+["`]?department_id["`]?\s+IS\s+NULL\s*\)\s*\)/i',
            '',
            (string) $usersSql,
            1,
            $constraintCount,
        );
        if ($constraintCount !== 1) {
            throw new RuntimeException('SQLite staff department migration could not safely identify the legacy role/department check. No user rows were modified.');
        }
        $relaxedSql = preg_replace('/^CREATE TABLE\s+(?:IF NOT EXISTS\s+)?(?:"users"|`users`|\[users\]|users)/i', 'CREATE TABLE users_revised', $relaxedSql, 1, $tableNameCount);
        if ($tableNameCount !== 1) {
            throw new RuntimeException('SQLite staff department migration could not safely rebuild the users table definition. No user rows were modified.');
        }
        $columns = array_map(static fn (object $column): string => '"'.str_replace('"', '""', $column->name).'"', DB::select('PRAGMA table_info(users)'));
        if ($columns === []) {
            throw new RuntimeException('SQLite staff department migration found no user columns. No user rows were modified.');
        }
        $columnList = implode(', ', $columns);

        DB::statement('PRAGMA foreign_keys = OFF');
        DB::beginTransaction();

        try {
            DB::statement($relaxedSql);
            DB::statement("INSERT INTO users_revised ($columnList) SELECT $columnList FROM users");
            DB::statement('DROP TABLE users');
            DB::statement('ALTER TABLE users_revised RENAME TO users');

            foreach ($indexesAndTriggers as $sql) {
                DB::unprepared($sql);
            }

            $violations = DB::select('PRAGMA foreign_key_check');
            if ($violations !== []) {
                throw new RuntimeException('SQLite user table migration found foreign key violations. The transaction was rolled back.');
            }
            DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        } finally {
            DB::statement('PRAGMA foreign_keys = ON');
        }
    }
};
