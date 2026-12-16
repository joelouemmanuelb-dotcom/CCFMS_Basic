<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            throw new RuntimeException('Staff login identifier registry requires PostgreSQL or SQLite trigger support.');
        }

        if (DB::getDriverName() === 'pgsql') {
            // Keep writes out of the collision-check/backfill window until the sync trigger is installed.
            DB::statement('LOCK TABLE public.users IN SHARE ROW EXCLUSIVE MODE');
        }

        $duplicates = DB::selectOne(<<<'SQL'
            SELECT normalized_identifier
            FROM (
                SELECT LOWER(employee_id) AS normalized_identifier FROM users WHERE employee_id IS NOT NULL AND employee_id <> ''
                UNION ALL
                SELECT LOWER(username) AS normalized_identifier FROM users WHERE username IS NOT NULL AND username <> ''
                UNION ALL
                SELECT LOWER(email) AS normalized_identifier FROM users WHERE email IS NOT NULL AND email <> ''
            ) AS existing_identifiers
            GROUP BY normalized_identifier
            HAVING COUNT(*) > 1
            LIMIT 1
        SQL);

        if ($duplicates !== null) {
            throw new RuntimeException('Cannot register staff login identifiers: existing case-insensitive cross-field collisions must be resolved first. No user rows were modified.');
        }

        Schema::create('staff_login_identifiers', function (Blueprint $table): void {
            $table->string('normalized_identifier')->primary();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('identifier_type');
            $table->unique(['user_id', 'identifier_type']);
        });

        DB::statement('CREATE UNIQUE INDEX staff_login_identifiers_lower_unique ON staff_login_identifiers (LOWER(normalized_identifier))');

        DB::statement(<<<'SQL'
            INSERT INTO staff_login_identifiers (normalized_identifier, user_id, identifier_type)
            SELECT LOWER(identifier_value), user_id, identifier_type
            FROM (
                SELECT id AS user_id, employee_id AS identifier_value, 'employee_id' AS identifier_type FROM users WHERE employee_id IS NOT NULL AND employee_id <> ''
                UNION ALL
                SELECT id AS user_id, username AS identifier_value, 'username' AS identifier_type FROM users WHERE username IS NOT NULL AND username <> ''
                UNION ALL
                SELECT id AS user_id, email AS identifier_value, 'email' AS identifier_type FROM users WHERE email IS NOT NULL AND email <> ''
            ) AS existing_identifiers
        SQL);

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION public.sync_staff_login_identifiers() RETURNS trigger
                LANGUAGE plpgsql
                AS $$
                BEGIN
                    IF TG_OP = 'DELETE' THEN
                        DELETE FROM public.staff_login_identifiers WHERE user_id = OLD.id;
                        RETURN OLD;
                    END IF;

                    DELETE FROM public.staff_login_identifiers WHERE user_id = NEW.id;
                    INSERT INTO public.staff_login_identifiers (normalized_identifier, user_id, identifier_type)
                    SELECT LOWER(identifier_value), NEW.id, identifier_type
                    FROM (VALUES
                        (NEW.employee_id, 'employee_id'),
                        (NEW.username, 'username'),
                        (NEW.email, 'email')
                    ) AS identifiers(identifier_value, identifier_type)
                    WHERE identifier_value IS NOT NULL AND identifier_value <> '';

                    RETURN NEW;
                END;
                $$;
            SQL);
            DB::unprepared('CREATE TRIGGER users_sync_staff_login_identifiers AFTER INSERT OR DELETE OR UPDATE OF employee_id, username, email ON public.users FOR EACH ROW EXECUTE FUNCTION public.sync_staff_login_identifiers()');
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER users_sync_staff_login_identifiers_insert
                AFTER INSERT ON users
                BEGIN
                    INSERT INTO staff_login_identifiers (normalized_identifier, user_id, identifier_type)
                    SELECT LOWER(NEW.employee_id), NEW.id, 'employee_id' WHERE NEW.employee_id IS NOT NULL AND NEW.employee_id <> '';
                    INSERT INTO staff_login_identifiers (normalized_identifier, user_id, identifier_type)
                    SELECT LOWER(NEW.username), NEW.id, 'username' WHERE NEW.username IS NOT NULL AND NEW.username <> '';
                    INSERT INTO staff_login_identifiers (normalized_identifier, user_id, identifier_type)
                    SELECT LOWER(NEW.email), NEW.id, 'email' WHERE NEW.email IS NOT NULL AND NEW.email <> '';
                END;
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER users_sync_staff_login_identifiers_update
                AFTER UPDATE OF employee_id, username, email ON users
                BEGIN
                    DELETE FROM staff_login_identifiers WHERE user_id = OLD.id;
                    INSERT INTO staff_login_identifiers (normalized_identifier, user_id, identifier_type)
                    SELECT LOWER(NEW.employee_id), NEW.id, 'employee_id' WHERE NEW.employee_id IS NOT NULL AND NEW.employee_id <> '';
                    INSERT INTO staff_login_identifiers (normalized_identifier, user_id, identifier_type)
                    SELECT LOWER(NEW.username), NEW.id, 'username' WHERE NEW.username IS NOT NULL AND NEW.username <> '';
                    INSERT INTO staff_login_identifiers (normalized_identifier, user_id, identifier_type)
                    SELECT LOWER(NEW.email), NEW.id, 'email' WHERE NEW.email IS NOT NULL AND NEW.email <> '';
                END;
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER users_sync_staff_login_identifiers_delete
                AFTER DELETE ON users
                BEGIN
                    DELETE FROM staff_login_identifiers WHERE user_id = OLD.id;
                END;
            SQL);
        }

        Schema::table('staff_governance_audits', function (Blueprint $table): void {
            $table->string('actor_type')->nullable();
            $table->string('actor_label')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS users_sync_staff_login_identifiers ON public.users');
            DB::unprepared('DROP FUNCTION IF EXISTS public.sync_staff_login_identifiers()');
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS users_sync_staff_login_identifiers_insert');
            DB::unprepared('DROP TRIGGER IF EXISTS users_sync_staff_login_identifiers_update');
            DB::unprepared('DROP TRIGGER IF EXISTS users_sync_staff_login_identifiers_delete');
        }

        Schema::dropIfExists('staff_login_identifiers');
        Schema::table('staff_governance_audits', function (Blueprint $table): void {
            $table->dropColumn(['actor_type', 'actor_label']);
        });
    }
};
