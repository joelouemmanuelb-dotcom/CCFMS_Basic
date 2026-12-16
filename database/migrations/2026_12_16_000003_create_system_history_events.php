<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('system_history_events', function (Blueprint $table): void {
            $table->id();
            $table->string('event_type', 100);
            $table->string('event_domain', 48);
            $table->timestampTz('occurred_at');
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('actor_snapshot');
            $table->foreignId('subject_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('subject_snapshot')->nullable();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->json('department_snapshot')->nullable();
            $table->foreignId('previous_department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->json('previous_department_snapshot')->nullable();
            $table->foreignId('new_department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->json('new_department_snapshot')->nullable();
            $table->json('details');
            $table->string('source_type', 100)->nullable();
            $table->string('source_id', 100)->nullable();
            $table->string('correlation_id', 64)->nullable();
            $table->string('deduplication_key', 191)->nullable()->unique();
            $table->timestampTz('created_at');
            $table->index('occurred_at');
            $table->index(['event_domain', 'occurred_at']);
            $table->index(['actor_user_id', 'occurred_at']);
            $table->index(['subject_user_id', 'occurred_at']);
            $table->index(['department_id', 'occurred_at']);
            $table->index(['event_type', 'occurred_at']);
            $table->index(['source_type', 'source_id']);
            $table->index('correlation_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION public.prevent_system_history_event_mutation() RETURNS trigger
                LANGUAGE plpgsql AS $$
                BEGIN
                    IF (to_jsonb(NEW) - 'actor_user_id' - 'subject_user_id' - 'department_id' - 'previous_department_id' - 'new_department_id')
                        IS DISTINCT FROM
                       (to_jsonb(OLD) - 'actor_user_id' - 'subject_user_id' - 'department_id' - 'previous_department_id' - 'new_department_id')
                    THEN
                        RAISE EXCEPTION 'system_history_events is append-only' USING ERRCODE = '55000';
                    END IF;
                    IF (NEW.actor_user_id IS DISTINCT FROM OLD.actor_user_id AND (OLD.actor_user_id IS NULL OR NEW.actor_user_id IS NOT NULL))
                        OR (NEW.subject_user_id IS DISTINCT FROM OLD.subject_user_id AND (OLD.subject_user_id IS NULL OR NEW.subject_user_id IS NOT NULL))
                        OR (NEW.department_id IS DISTINCT FROM OLD.department_id AND (OLD.department_id IS NULL OR NEW.department_id IS NOT NULL))
                        OR (NEW.previous_department_id IS DISTINCT FROM OLD.previous_department_id AND (OLD.previous_department_id IS NULL OR NEW.previous_department_id IS NOT NULL))
                        OR (NEW.new_department_id IS DISTINCT FROM OLD.new_department_id AND (OLD.new_department_id IS NULL OR NEW.new_department_id IS NOT NULL))
                    THEN
                        RAISE EXCEPTION 'system history references may only be cleared by foreign-key deletion' USING ERRCODE = '55000';
                    END IF;
                    RETURN NEW;
                END;
                $$;
            SQL);
            DB::unprepared('CREATE TRIGGER system_history_events_no_update BEFORE UPDATE ON public.system_history_events FOR EACH ROW EXECUTE FUNCTION public.prevent_system_history_event_mutation()');
            DB::unprepared("CREATE OR REPLACE FUNCTION public.prevent_system_history_event_delete() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN RAISE EXCEPTION 'system_history_events is append-only' USING ERRCODE = '55000'; END; \$\$");
            DB::unprepared('CREATE TRIGGER system_history_events_no_delete BEFORE DELETE ON public.system_history_events FOR EACH ROW EXECUTE FUNCTION public.prevent_system_history_event_delete()');
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::unprepared("CREATE TRIGGER system_history_events_no_update BEFORE UPDATE ON system_history_events
                WHEN (NEW.id IS NOT OLD.id OR NEW.event_type IS NOT OLD.event_type OR NEW.event_domain IS NOT OLD.event_domain OR NEW.occurred_at IS NOT OLD.occurred_at OR NEW.actor_snapshot IS NOT OLD.actor_snapshot OR NEW.subject_snapshot IS NOT OLD.subject_snapshot OR NEW.department_snapshot IS NOT OLD.department_snapshot OR NEW.previous_department_snapshot IS NOT OLD.previous_department_snapshot OR NEW.new_department_snapshot IS NOT OLD.new_department_snapshot OR NEW.details IS NOT OLD.details OR NEW.source_type IS NOT OLD.source_type OR NEW.source_id IS NOT OLD.source_id OR NEW.correlation_id IS NOT OLD.correlation_id OR NEW.deduplication_key IS NOT OLD.deduplication_key OR NEW.created_at IS NOT OLD.created_at
                    OR (NEW.actor_user_id IS NOT OLD.actor_user_id AND NOT (OLD.actor_user_id IS NOT NULL AND NEW.actor_user_id IS NULL))
                    OR (NEW.subject_user_id IS NOT OLD.subject_user_id AND NOT (OLD.subject_user_id IS NOT NULL AND NEW.subject_user_id IS NULL))
                    OR (NEW.department_id IS NOT OLD.department_id AND NOT (OLD.department_id IS NOT NULL AND NEW.department_id IS NULL))
                    OR (NEW.previous_department_id IS NOT OLD.previous_department_id AND NOT (OLD.previous_department_id IS NOT NULL AND NEW.previous_department_id IS NULL))
                    OR (NEW.new_department_id IS NOT OLD.new_department_id AND NOT (OLD.new_department_id IS NOT NULL AND NEW.new_department_id IS NULL)))
                BEGIN SELECT RAISE(ABORT, 'system_history_events is append-only'); END");
            DB::unprepared("CREATE TRIGGER system_history_events_no_delete BEFORE DELETE ON system_history_events BEGIN SELECT RAISE(ABORT, 'system_history_events is append-only'); END");
        } else {
            throw new RuntimeException('System history append-only triggers require PostgreSQL or SQLite.');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS system_history_events_no_update ON public.system_history_events');
            DB::unprepared('DROP TRIGGER IF EXISTS system_history_events_no_delete ON public.system_history_events');
            DB::unprepared('DROP FUNCTION IF EXISTS public.prevent_system_history_event_mutation()');
            DB::unprepared('DROP FUNCTION IF EXISTS public.prevent_system_history_event_delete()');
        }

        Schema::dropIfExists('system_history_events');
    }
};
