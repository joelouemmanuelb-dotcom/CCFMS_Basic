<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('private_account_change_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('user_snapshot');
            $table->string('event_type', 48);
            $table->json('before_values')->nullable();
            $table->json('after_values')->nullable();
            $table->timestampTz('occurred_at');
            $table->timestampTz('created_at');
            $table->index(['user_id', 'occurred_at']);
            $table->index(['event_type', 'occurred_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION public.prevent_private_account_history_mutation() RETURNS trigger
                LANGUAGE plpgsql AS $$
                BEGIN
                    IF (to_jsonb(NEW) - 'user_id') IS DISTINCT FROM (to_jsonb(OLD) - 'user_id')
                        OR (NEW.user_id IS DISTINCT FROM OLD.user_id AND (OLD.user_id IS NULL OR NEW.user_id IS NOT NULL))
                    THEN
                        RAISE EXCEPTION 'private_account_change_history is append-only' USING ERRCODE = '55000';
                    END IF;
                    RETURN NEW;
                END;
                $$;
            SQL);
            DB::unprepared('CREATE TRIGGER private_account_change_history_no_update BEFORE UPDATE ON public.private_account_change_history FOR EACH ROW EXECUTE FUNCTION public.prevent_private_account_history_mutation()');
            DB::unprepared("CREATE OR REPLACE FUNCTION public.prevent_private_account_history_delete() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN RAISE EXCEPTION 'private_account_change_history is append-only' USING ERRCODE = '55000'; END; \$\$");
            DB::unprepared('CREATE TRIGGER private_account_change_history_no_delete BEFORE DELETE ON public.private_account_change_history FOR EACH ROW EXECUTE FUNCTION public.prevent_private_account_history_delete()');
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::unprepared("CREATE TRIGGER private_account_change_history_no_update BEFORE UPDATE ON private_account_change_history
                WHEN (NEW.id IS NOT OLD.id OR NEW.user_snapshot IS NOT OLD.user_snapshot OR NEW.event_type IS NOT OLD.event_type OR NEW.before_values IS NOT OLD.before_values OR NEW.after_values IS NOT OLD.after_values OR NEW.occurred_at IS NOT OLD.occurred_at OR NEW.created_at IS NOT OLD.created_at
                    OR (NEW.user_id IS NOT OLD.user_id AND NOT (OLD.user_id IS NOT NULL AND NEW.user_id IS NULL)))
                BEGIN SELECT RAISE(ABORT, 'private_account_change_history is append-only'); END");
            DB::unprepared("CREATE TRIGGER private_account_change_history_no_delete BEFORE DELETE ON private_account_change_history BEGIN SELECT RAISE(ABORT, 'private_account_change_history is append-only'); END");
        } else {
            throw new RuntimeException('Private account history append-only triggers require PostgreSQL or SQLite.');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS private_account_change_history_no_update ON public.private_account_change_history');
            DB::unprepared('DROP TRIGGER IF EXISTS private_account_change_history_no_delete ON public.private_account_change_history');
            DB::unprepared('DROP FUNCTION IF EXISTS public.prevent_private_account_history_mutation()');
            DB::unprepared('DROP FUNCTION IF EXISTS public.prevent_private_account_history_delete()');
        }

        Schema::dropIfExists('private_account_change_history');
    }
};
