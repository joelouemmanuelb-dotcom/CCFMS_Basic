<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $crId = DB::table('departments')->where('is_customer_relations', true)->value('id');
        if (! $crId) {
            throw new RuntimeException('Staff department rules were not installed: run the Customer Relations provisioning migration first.');
        }

        $invalid = DB::table('users')->where(function ($query) use ($crId): void {
            $query->where(function ($q): void { $q->where('role', 'super_admin')->whereNotNull('department_id'); })
                ->orWhere(function ($q): void { $q->whereIn('role', ['admin', 'department_staff'])->whereNull('department_id'); })
                ->orWhere(function ($q) use ($crId): void { $q->where('role', 'cr')->where('department_id', '<>', $crId); });
        })->pluck('id')->all();
        if ($invalid !== []) {
            throw new RuntimeException('Staff department preflight failed for user IDs: '.implode(', ', $invalid).'. Manually assign Admin and Department Staff accounts to the correct active departments, then rerun this migration. No such assignments were made automatically.');
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_department_check');
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_department_check CHECK (role IN ('super_admin','admin','cr','department_staff') AND ((role = 'super_admin' AND department_id IS NULL) OR (role IN ('admin','department_staff') AND department_id IS NOT NULL) OR (role = 'cr' AND department_id IS NOT NULL)))");
            DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS departments_customer_relations_unique ON departments (is_customer_relations) WHERE is_customer_relations = TRUE');
            DB::statement('DROP TRIGGER IF EXISTS users_customer_relations_department ON users');
            DB::statement('DROP TRIGGER IF EXISTS departments_customer_relations_guard ON departments');
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION enforce_customer_relations_department() RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    IF NEW.role = 'cr' AND NOT EXISTS (SELECT 1 FROM departments WHERE id = NEW.department_id AND is_customer_relations = TRUE AND is_active = TRUE) THEN
                        RAISE EXCEPTION 'Customer Relations accounts must belong to the active Customer Relations department';
                    END IF;
                    IF NEW.role IN ('admin','department_staff') AND (TG_OP = 'INSERT' OR NEW.role IS DISTINCT FROM OLD.role OR NEW.department_id IS DISTINCT FROM OLD.department_id)
                        AND NOT EXISTS (SELECT 1 FROM departments WHERE id = NEW.department_id AND is_active = TRUE) THEN
                        RAISE EXCEPTION 'New staff assignments require an active department';
                    END IF;
                    RETURN NEW;
                END;
                $$;
                CREATE TRIGGER users_customer_relations_department BEFORE INSERT OR UPDATE OF role, department_id ON users FOR EACH ROW EXECUTE FUNCTION enforce_customer_relations_department();
                CREATE OR REPLACE FUNCTION protect_customer_relations_department() RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    IF TG_OP = 'DELETE' THEN
                        IF OLD.is_customer_relations = TRUE THEN
                            RAISE EXCEPTION 'The canonical Customer Relations department cannot be deleted';
                        END IF;
                        RETURN OLD;
                    END IF;
                    IF OLD.is_customer_relations = TRUE AND (NEW.is_active = FALSE OR NEW.is_customer_relations = FALSE OR LOWER(TRIM(NEW.name)) <> LOWER(TRIM(OLD.name)) OR LOWER(NEW.code) <> LOWER(OLD.code)) THEN
                        RAISE EXCEPTION 'The canonical Customer Relations department must remain active and keep its identity';
                    END IF;
                    RETURN NEW;
                END;
                $$;
                CREATE TRIGGER departments_customer_relations_guard BEFORE UPDATE OR DELETE ON departments FOR EACH ROW EXECUTE FUNCTION protect_customer_relations_department();
            SQL);
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::unprepared('CREATE UNIQUE INDEX IF NOT EXISTS departments_customer_relations_unique ON departments (is_customer_relations) WHERE is_customer_relations = 1');
            DB::unprepared('DROP TRIGGER IF EXISTS users_department_rules_insert');
            DB::unprepared('DROP TRIGGER IF EXISTS users_department_rules_update');
            DB::unprepared('DROP TRIGGER IF EXISTS departments_customer_relations_guard');
            DB::unprepared('DROP TRIGGER IF EXISTS departments_customer_relations_no_delete');
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER users_department_rules_insert BEFORE INSERT ON users
                BEGIN
                    SELECT CASE
                        WHEN NEW.role = 'super_admin' AND NEW.department_id IS NOT NULL THEN RAISE(ABORT, 'Super Admin accounts cannot have a department')
                        WHEN NEW.role IN ('admin','department_staff') AND NEW.department_id IS NULL THEN RAISE(ABORT, 'This staff role requires a department')
                        WHEN NEW.role IN ('admin','department_staff') AND (SELECT is_active FROM departments WHERE id = NEW.department_id) <> 1 THEN RAISE(ABORT, 'New staff assignments require an active department')
                        WHEN NEW.role = 'cr' AND NOT EXISTS (SELECT 1 FROM departments WHERE id = NEW.department_id AND is_customer_relations = 1 AND is_active = 1) THEN RAISE(ABORT, 'Customer Relations account requires the canonical department')
                    END;
                END;
                CREATE TRIGGER users_department_rules_update BEFORE UPDATE OF role, department_id ON users
                BEGIN
                    SELECT CASE
                        WHEN NEW.role = 'super_admin' AND NEW.department_id IS NOT NULL THEN RAISE(ABORT, 'Super Admin accounts cannot have a department')
                        WHEN NEW.role IN ('admin','department_staff') AND NEW.department_id IS NULL THEN RAISE(ABORT, 'This staff role requires a department')
                        WHEN NEW.role IN ('admin','department_staff') AND (NEW.role IS NOT OLD.role OR NEW.department_id IS NOT OLD.department_id) AND (SELECT is_active FROM departments WHERE id = NEW.department_id) <> 1 THEN RAISE(ABORT, 'New staff assignments require an active department')
                        WHEN NEW.role = 'cr' AND NOT EXISTS (SELECT 1 FROM departments WHERE id = NEW.department_id AND is_customer_relations = 1 AND is_active = 1) THEN RAISE(ABORT, 'Customer Relations account requires the canonical department')
                    END;
                END;
                CREATE TRIGGER departments_customer_relations_guard BEFORE UPDATE OF name, code, is_active, is_customer_relations ON departments
                WHEN OLD.is_customer_relations = 1 AND (NEW.is_active = 0 OR NEW.is_customer_relations = 0 OR LOWER(TRIM(NEW.name)) <> LOWER(TRIM(OLD.name)) OR LOWER(NEW.code) <> LOWER(OLD.code))
                BEGIN
                    SELECT RAISE(ABORT, 'The canonical Customer Relations department must remain active and keep its identity');
                END;
                CREATE TRIGGER departments_customer_relations_no_delete BEFORE DELETE ON departments
                WHEN OLD.is_customer_relations = 1
                BEGIN
                    SELECT RAISE(ABORT, 'The canonical Customer Relations department cannot be deleted');
                END;
            SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP TRIGGER IF EXISTS users_customer_relations_department ON users');
            DB::statement('DROP FUNCTION IF EXISTS enforce_customer_relations_department()');
            DB::statement('DROP TRIGGER IF EXISTS departments_customer_relations_guard ON departments');
            DB::statement('DROP FUNCTION IF EXISTS protect_customer_relations_department()');
            DB::statement('DROP INDEX IF EXISTS departments_customer_relations_unique');
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_department_check');
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS users_department_rules_insert');
            DB::unprepared('DROP TRIGGER IF EXISTS users_department_rules_update');
            DB::unprepared('DROP TRIGGER IF EXISTS departments_customer_relations_guard');
            DB::unprepared('DROP TRIGGER IF EXISTS departments_customer_relations_no_delete');
            DB::unprepared('DROP INDEX IF EXISTS departments_customer_relations_unique');
        }
    }
};
