<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();
        if (! in_array($driver, ['pgsql', 'sqlite'], true)) {
            throw new RuntimeException('Ticket CR grants require PostgreSQL or SQLite.');
        }
        if ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TABLE ticket_cr_permission_grants (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    ticket_id INTEGER NOT NULL REFERENCES tickets(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
                    recipient_user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
                    permission VARCHAR(24) NOT NULL CHECK (permission IN ('review','lifecycle','assignment','follow_up','priority')),
                    issued_by_user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
                    issued_at TEXT NOT NULL,
                    expires_at TEXT NULL,
                    issuance_reason VARCHAR(500) NULL,
                    revoked_at TEXT NULL,
                    revoked_by_user_id INTEGER NULL REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
                    revocation_reason VARCHAR(500) NULL,
                    created_at TEXT NOT NULL,
                    updated_at TEXT NOT NULL
                )
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TABLE ticket_cr_permission_grant_events (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    ticket_cr_permission_grant_id INTEGER NOT NULL REFERENCES ticket_cr_permission_grants(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
                    ticket_id INTEGER NOT NULL REFERENCES tickets(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
                    recipient_user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
                    actor_user_id INTEGER NULL REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
                    event_type VARCHAR(24) NOT NULL CHECK (event_type IN ('issued','revoked','expired','extended')),
                    permission VARCHAR(24) NOT NULL CHECK (permission IN ('review','lifecycle','assignment','follow_up','priority')),
                    occurred_at TEXT NOT NULL,
                    safe_details TEXT NULL,
                    created_at TEXT NOT NULL
                )
            SQL);
            DB::statement('CREATE INDEX ticket_cr_permission_ticket_recipient_index ON ticket_cr_permission_grants (ticket_id, recipient_user_id)');
            DB::statement('CREATE INDEX ticket_cr_permission_event_ticket_index ON ticket_cr_permission_grant_events (ticket_id, occurred_at)');
        } else {
            Schema::create('ticket_cr_permission_grants', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('ticket_id')->constrained('tickets')->restrictOnDelete();
                $table->foreignId('recipient_user_id')->constrained('users')->restrictOnDelete();
                $table->string('permission', 24);
                $table->foreignId('issued_by_user_id')->constrained('users')->restrictOnDelete();
                $table->timestampTz('issued_at');
                $table->timestampTz('expires_at')->nullable();
                $table->string('issuance_reason', 500)->nullable();
                $table->timestampTz('revoked_at')->nullable();
                $table->foreignId('revoked_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
                $table->string('revocation_reason', 500)->nullable();
                $table->timestampsTz();
                $table->index(['ticket_id', 'recipient_user_id']);
            });
            Schema::create('ticket_cr_permission_grant_events', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('ticket_cr_permission_grant_id')->constrained('ticket_cr_permission_grants')->restrictOnDelete();
                $table->foreignId('ticket_id')->constrained('tickets')->restrictOnDelete();
                $table->foreignId('recipient_user_id')->constrained('users')->restrictOnDelete();
                $table->foreignId('actor_user_id')->nullable()->constrained('users')->restrictOnDelete();
                $table->string('event_type', 24);
                $table->string('permission', 24);
                $table->timestampTz('occurred_at');
                $table->json('safe_details')->nullable();
                $table->timestampTz('created_at');
                $table->index(['ticket_id', 'occurred_at']);
            });
            DB::statement("ALTER TABLE ticket_cr_permission_grants ADD CONSTRAINT ticket_cr_permission_valid CHECK (permission IN ('review','lifecycle','assignment','follow_up','priority'))");
            DB::statement("ALTER TABLE ticket_cr_permission_grant_events ADD CONSTRAINT ticket_cr_grant_event_type_valid CHECK (event_type IN ('issued','revoked','expired','extended'))");
            DB::statement("ALTER TABLE ticket_cr_permission_grant_events ADD CONSTRAINT ticket_cr_grant_event_permission_valid CHECK (permission IN ('review','lifecycle','assignment','follow_up','priority'))");
        }
        DB::statement('CREATE UNIQUE INDEX ticket_cr_permission_active_unique ON ticket_cr_permission_grants (ticket_id, recipient_user_id, permission) WHERE revoked_at IS NULL');

        if ($driver === 'sqlite') {
            DB::unprepared("CREATE TRIGGER ticket_cr_grants_identity_immutable BEFORE UPDATE ON ticket_cr_permission_grants WHEN NEW.ticket_id IS NOT OLD.ticket_id OR NEW.recipient_user_id IS NOT OLD.recipient_user_id OR NEW.permission IS NOT OLD.permission OR NEW.issued_by_user_id IS NOT OLD.issued_by_user_id OR NEW.issued_at IS NOT OLD.issued_at OR NEW.issuance_reason IS NOT OLD.issuance_reason BEGIN SELECT RAISE(ABORT, 'ticket CR grant identity is immutable'); END");
            DB::unprepared("CREATE TRIGGER ticket_cr_grants_no_delete BEFORE DELETE ON ticket_cr_permission_grants BEGIN SELECT RAISE(ABORT, 'ticket CR grant history cannot be deleted'); END");
            DB::unprepared("CREATE TRIGGER ticket_cr_grant_events_no_update BEFORE UPDATE ON ticket_cr_permission_grant_events BEGIN SELECT RAISE(ABORT, 'ticket CR grant events are append-only'); END");
            DB::unprepared("CREATE TRIGGER ticket_cr_grant_events_no_delete BEFORE DELETE ON ticket_cr_permission_grant_events BEGIN SELECT RAISE(ABORT, 'ticket CR grant events are append-only'); END");
        } else {
            DB::unprepared("CREATE OR REPLACE FUNCTION public.prevent_ticket_cr_grant_identity_mutation() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN IF (NEW.ticket_id, NEW.recipient_user_id, NEW.permission, NEW.issued_by_user_id, NEW.issued_at, NEW.issuance_reason) IS DISTINCT FROM (OLD.ticket_id, OLD.recipient_user_id, OLD.permission, OLD.issued_by_user_id, OLD.issued_at, OLD.issuance_reason) THEN RAISE EXCEPTION 'ticket CR grant identity is immutable' USING ERRCODE = '55000'; END IF; RETURN NEW; END; \$\$");
            DB::unprepared('CREATE TRIGGER ticket_cr_grants_identity_immutable BEFORE UPDATE ON public.ticket_cr_permission_grants FOR EACH ROW EXECUTE FUNCTION public.prevent_ticket_cr_grant_identity_mutation()');
            DB::unprepared("CREATE OR REPLACE FUNCTION public.prevent_ticket_cr_grant_delete() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN RAISE EXCEPTION 'ticket CR grant history cannot be deleted' USING ERRCODE = '55000'; END; \$\$");
            DB::unprepared('CREATE TRIGGER ticket_cr_grants_no_delete BEFORE DELETE ON public.ticket_cr_permission_grants FOR EACH ROW EXECUTE FUNCTION public.prevent_ticket_cr_grant_delete()');
            DB::unprepared("CREATE OR REPLACE FUNCTION public.prevent_ticket_cr_grant_event_mutation() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN RAISE EXCEPTION 'ticket CR grant events are append-only' USING ERRCODE = '55000'; END; \$\$");
            DB::unprepared('CREATE TRIGGER ticket_cr_grant_events_no_update BEFORE UPDATE OR DELETE ON public.ticket_cr_permission_grant_events FOR EACH ROW EXECUTE FUNCTION public.prevent_ticket_cr_grant_event_mutation()');
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();
        if ($driver === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS ticket_cr_grants_no_delete');
            DB::unprepared('DROP TRIGGER IF EXISTS ticket_cr_grants_identity_immutable');
            DB::unprepared('DROP TRIGGER IF EXISTS ticket_cr_grant_events_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS ticket_cr_grant_events_no_delete');
        } elseif ($driver === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS ticket_cr_grants_no_delete ON public.ticket_cr_permission_grants');
            DB::unprepared('DROP FUNCTION IF EXISTS public.prevent_ticket_cr_grant_delete()');
            DB::unprepared('DROP TRIGGER IF EXISTS ticket_cr_grants_identity_immutable ON public.ticket_cr_permission_grants');
            DB::unprepared('DROP FUNCTION IF EXISTS public.prevent_ticket_cr_grant_identity_mutation()');
            DB::unprepared('DROP TRIGGER IF EXISTS ticket_cr_grant_events_no_update ON public.ticket_cr_permission_grant_events');
            DB::unprepared('DROP FUNCTION IF EXISTS public.prevent_ticket_cr_grant_event_mutation()');
        }
        Schema::dropIfExists('ticket_cr_permission_grant_events');
        Schema::dropIfExists('ticket_cr_permission_grants');
    }
};
