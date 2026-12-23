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
            throw new RuntimeException('Ticket lifecycle requires PostgreSQL or SQLite.');
        }

        if ($driver === 'sqlite') {
            DB::statement('ALTER TABLE tickets ADD COLUMN follow_up_of_ticket_id INTEGER NULL REFERENCES tickets(id) ON DELETE RESTRICT ON UPDATE RESTRICT');
            DB::statement('ALTER TABLE tickets ADD COLUMN follow_up_is_unresolved INTEGER NULL');
            DB::statement('CREATE INDEX tickets_previous_ticket_index ON tickets (follow_up_of_ticket_id)');
            DB::unprepared("CREATE TRIGGER tickets_follow_up_valid_insert BEFORE INSERT ON tickets WHEN NEW.follow_up_of_ticket_id = NEW.id OR (NEW.follow_up_of_ticket_id IS NULL AND NEW.follow_up_is_unresolved IS NOT NULL) BEGIN SELECT RAISE(ABORT, 'invalid ticket follow-up relationship'); END");
            DB::unprepared("CREATE TRIGGER tickets_follow_up_valid_update BEFORE UPDATE OF follow_up_of_ticket_id, follow_up_is_unresolved ON tickets WHEN NEW.follow_up_of_ticket_id = NEW.id OR (NEW.follow_up_of_ticket_id IS NULL AND NEW.follow_up_is_unresolved IS NOT NULL) BEGIN SELECT RAISE(ABORT, 'invalid ticket follow-up relationship'); END");
            DB::unprepared("CREATE TRIGGER tickets_follow_up_immutable BEFORE UPDATE OF follow_up_of_ticket_id, follow_up_is_unresolved ON tickets WHEN OLD.follow_up_of_ticket_id IS NOT NULL AND (NEW.follow_up_of_ticket_id IS NOT OLD.follow_up_of_ticket_id OR NEW.follow_up_is_unresolved IS NOT OLD.follow_up_is_unresolved) BEGIN SELECT RAISE(ABORT, 'ticket follow-up relationship is immutable'); END");
        } else {
            Schema::table('tickets', function (Blueprint $table): void {
                $table->foreignId('follow_up_of_ticket_id')->nullable()->constrained('tickets')->restrictOnDelete()->restrictOnUpdate();
                $table->boolean('follow_up_is_unresolved')->nullable();
                $table->index('follow_up_of_ticket_id', 'tickets_previous_ticket_index');
            });
            DB::statement('ALTER TABLE tickets ADD CONSTRAINT tickets_no_self_follow_up CHECK (follow_up_of_ticket_id IS NULL OR follow_up_of_ticket_id <> id)');
            DB::statement('ALTER TABLE tickets ADD CONSTRAINT tickets_follow_up_answer_check CHECK ((follow_up_of_ticket_id IS NULL AND follow_up_is_unresolved IS NULL) OR (follow_up_of_ticket_id IS NOT NULL))');
            DB::unprepared("CREATE OR REPLACE FUNCTION public.prevent_ticket_follow_up_mutation() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN IF OLD.follow_up_of_ticket_id IS NOT NULL AND (NEW.follow_up_of_ticket_id, NEW.follow_up_is_unresolved) IS DISTINCT FROM (OLD.follow_up_of_ticket_id, OLD.follow_up_is_unresolved) THEN RAISE EXCEPTION 'ticket follow-up relationship is immutable' USING ERRCODE = '55000'; END IF; RETURN NEW; END; \$\$");
            DB::unprepared('CREATE TRIGGER tickets_follow_up_immutable BEFORE UPDATE ON public.tickets FOR EACH ROW EXECUTE FUNCTION public.prevent_ticket_follow_up_mutation()');
        }

        if ($driver === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS ticket_events_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS ticket_events_no_delete');
            DB::unprepared('ALTER TABLE ticket_events RENAME TO ticket_events_old');
            DB::unprepared(<<<'SQL'
                CREATE TABLE ticket_events (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    ticket_id INTEGER NOT NULL,
                    event_type VARCHAR(32) NOT NULL CHECK (event_type IN ('customer_submitted','staff_encoded','status_changed','ticket_reopened','assignment_changed','department_changed','priority_changed','follow_up_created')),
                    actor_type VARCHAR(16) NOT NULL CHECK (actor_type IN ('customer','staff','system')),
                    actor_user_id INTEGER NULL,
                    department_id INTEGER NOT NULL,
                    occurred_at TEXT NOT NULL,
                    safe_details TEXT NOT NULL,
                    created_at TEXT NOT NULL,
                    CONSTRAINT ticket_events_actor_check CHECK ((actor_type = 'staff' AND actor_user_id IS NOT NULL) OR (actor_type IN ('customer','system') AND actor_user_id IS NULL)),
                    FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
                    FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
                    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT ON UPDATE RESTRICT
                )
            SQL);
            DB::unprepared('INSERT INTO ticket_events (id,ticket_id,event_type,actor_type,actor_user_id,department_id,occurred_at,safe_details,created_at) SELECT id,ticket_id,event_type,actor_type,actor_user_id,department_id,occurred_at,safe_details,created_at FROM ticket_events_old');
            DB::unprepared('DROP TABLE ticket_events_old');
            DB::statement('CREATE INDEX ticket_events_ticket_time_index ON ticket_events (ticket_id, occurred_at, id)');
            DB::statement('CREATE INDEX ticket_events_type_time_index ON ticket_events (event_type, occurred_at)');
            DB::statement('CREATE INDEX ticket_events_actor_fk_index ON ticket_events (actor_user_id)');
            DB::statement('CREATE INDEX ticket_events_department_fk_index ON ticket_events (department_id)');
            DB::unprepared("CREATE TRIGGER ticket_events_no_update BEFORE UPDATE ON ticket_events BEGIN SELECT RAISE(ABORT, 'ticket_events is append-only'); END");
            DB::unprepared("CREATE TRIGGER ticket_events_no_delete BEFORE DELETE ON ticket_events BEGIN SELECT RAISE(ABORT, 'ticket_events is append-only'); END");
        } else {
            DB::statement('ALTER TABLE ticket_events DROP CONSTRAINT ticket_events_type_check');
            DB::statement("ALTER TABLE ticket_events ADD CONSTRAINT ticket_events_type_check CHECK (event_type IN ('customer_submitted','staff_encoded','status_changed','ticket_reopened','assignment_changed','department_changed','priority_changed','follow_up_created'))");
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();
        if ($driver === 'sqlite') {
            $unsupported = DB::table('ticket_events')->whereNotIn('event_type', ['customer_submitted', 'staff_encoded'])->exists();
            if ($unsupported) {
                throw new RuntimeException('Cannot roll back ticket activity events after lifecycle activity has been recorded.');
            }
            DB::unprepared('DROP TRIGGER IF EXISTS ticket_events_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS ticket_events_no_delete');
            DB::unprepared('ALTER TABLE ticket_events RENAME TO ticket_events_old');
            DB::unprepared("CREATE TABLE ticket_events (id INTEGER PRIMARY KEY AUTOINCREMENT,ticket_id INTEGER NOT NULL,event_type VARCHAR(32) NOT NULL CHECK (event_type IN ('customer_submitted','staff_encoded')),actor_type VARCHAR(16) NOT NULL CHECK (actor_type IN ('customer','staff','system')),actor_user_id INTEGER NULL,department_id INTEGER NOT NULL,occurred_at TEXT NOT NULL,safe_details TEXT NOT NULL,created_at TEXT NOT NULL,CONSTRAINT ticket_events_actor_check CHECK ((actor_type = 'staff' AND actor_user_id IS NOT NULL) OR (actor_type IN ('customer','system') AND actor_user_id IS NULL)),FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE RESTRICT ON UPDATE RESTRICT,FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT ON UPDATE RESTRICT)");
            DB::unprepared('INSERT INTO ticket_events SELECT * FROM ticket_events_old');
            DB::unprepared('DROP TABLE ticket_events_old');
            DB::statement('CREATE INDEX ticket_events_ticket_time_index ON ticket_events (ticket_id, occurred_at, id)');
            DB::statement('CREATE INDEX ticket_events_type_time_index ON ticket_events (event_type, occurred_at)');
            DB::statement('CREATE INDEX ticket_events_actor_fk_index ON ticket_events (actor_user_id)');
            DB::statement('CREATE INDEX ticket_events_department_fk_index ON ticket_events (department_id)');
            DB::unprepared("CREATE TRIGGER ticket_events_no_update BEFORE UPDATE ON ticket_events BEGIN SELECT RAISE(ABORT, 'ticket_events is append-only'); END");
            DB::unprepared("CREATE TRIGGER ticket_events_no_delete BEFORE DELETE ON ticket_events BEGIN SELECT RAISE(ABORT, 'ticket_events is append-only'); END");
        } else {
            DB::statement('ALTER TABLE ticket_events DROP CONSTRAINT ticket_events_type_check');
            DB::statement("ALTER TABLE ticket_events ADD CONSTRAINT ticket_events_type_check CHECK (event_type IN ('customer_submitted','staff_encoded'))");
        }
        if ($driver === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS tickets_follow_up_valid_insert');
            DB::unprepared('DROP TRIGGER IF EXISTS tickets_follow_up_valid_update');
            DB::unprepared('DROP TRIGGER IF EXISTS tickets_follow_up_immutable');
            DB::statement('DROP INDEX IF EXISTS tickets_previous_ticket_index');
            DB::statement('ALTER TABLE tickets DROP COLUMN follow_up_of_ticket_id');
            DB::statement('ALTER TABLE tickets DROP COLUMN follow_up_is_unresolved');
        } else {
            DB::unprepared('DROP TRIGGER IF EXISTS tickets_follow_up_immutable ON public.tickets');
            DB::unprepared('DROP FUNCTION IF EXISTS public.prevent_ticket_follow_up_mutation()');
            Schema::table('tickets', function (Blueprint $table): void {
                $table->dropForeign(['follow_up_of_ticket_id']);
                $table->dropIndex('tickets_previous_ticket_index');
                $table->dropColumn(['follow_up_of_ticket_id', 'follow_up_is_unresolved']);
            });
        }
    }
};
