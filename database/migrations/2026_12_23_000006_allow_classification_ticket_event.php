<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const EVENT_TYPES = "'customer_submitted','staff_encoded','status_changed','ticket_reopened','assignment_changed','department_changed','priority_changed','follow_up_created','resolution_report_submitted','resolution_report_revised','resolution_evidence_uploaded','resolution_verification_decided','routing_warning_reviewed','department_transfer_completed','classification_changed'";

    private const PRE_CLASSIFICATION_EVENT_TYPES = "'customer_submitted','staff_encoded','status_changed','ticket_reopened','assignment_changed','department_changed','priority_changed','follow_up_created','resolution_report_submitted','resolution_report_revised','resolution_evidence_uploaded','resolution_verification_decided','routing_warning_reviewed','department_transfer_completed'";

    public function up(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE ticket_events DROP CONSTRAINT ticket_events_type_check');
            DB::statement('ALTER TABLE ticket_events ADD CONSTRAINT ticket_events_type_check CHECK (event_type IN ('.self::EVENT_TYPES.'))');

            return;
        }

        if ($driver === 'sqlite') {
            $this->rebuildSqliteTicketEvents(self::EVENT_TYPES);

            return;
        }

        throw new RuntimeException('Classification ticket events require PostgreSQL or SQLite.');
    }

    public function down(): void
    {
        if (DB::table('ticket_events')->where('event_type', 'classification_changed')->exists()) {
            throw new RuntimeException('Cannot remove classification_changed while classification event history exists.');
        }

        $driver = DB::getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE ticket_events DROP CONSTRAINT ticket_events_type_check');
            DB::statement('ALTER TABLE ticket_events ADD CONSTRAINT ticket_events_type_check CHECK (event_type IN ('.self::PRE_CLASSIFICATION_EVENT_TYPES.'))');

            return;
        }

        if ($driver === 'sqlite') {
            $this->rebuildSqliteTicketEvents(self::PRE_CLASSIFICATION_EVENT_TYPES);

            return;
        }

        throw new RuntimeException('Classification ticket events require PostgreSQL or SQLite.');
    }

    private function rebuildSqliteTicketEvents(string $eventTypes): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS ticket_events_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS ticket_events_no_delete');
        DB::unprepared('ALTER TABLE ticket_events RENAME TO ticket_events_before_classification');
        DB::unprepared('CREATE TABLE ticket_events (id INTEGER PRIMARY KEY AUTOINCREMENT,ticket_id INTEGER NOT NULL,event_type VARCHAR(40) NOT NULL CHECK (event_type IN ('.$eventTypes.')),actor_type VARCHAR(16) NOT NULL CHECK (actor_type IN (\'customer\',\'staff\',\'system\')),actor_user_id INTEGER NULL,department_id INTEGER NOT NULL,occurred_at TEXT NOT NULL,safe_details TEXT NOT NULL,created_at TEXT NOT NULL,CONSTRAINT ticket_events_actor_check CHECK ((actor_type = \'staff\' AND actor_user_id IS NOT NULL) OR (actor_type IN (\'customer\',\'system\') AND actor_user_id IS NULL)),FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE RESTRICT ON UPDATE RESTRICT,FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT ON UPDATE RESTRICT)');
        DB::unprepared('INSERT INTO ticket_events (id,ticket_id,event_type,actor_type,actor_user_id,department_id,occurred_at,safe_details,created_at) SELECT id,ticket_id,event_type,actor_type,actor_user_id,department_id,occurred_at,safe_details,created_at FROM ticket_events_before_classification');
        DB::unprepared('DROP TABLE ticket_events_before_classification');
        DB::statement('CREATE INDEX ticket_events_ticket_time_index ON ticket_events (ticket_id, occurred_at, id)');
        DB::statement('CREATE INDEX ticket_events_type_time_index ON ticket_events (event_type, occurred_at)');
        DB::statement('CREATE INDEX ticket_events_actor_fk_index ON ticket_events (actor_user_id)');
        DB::statement('CREATE INDEX ticket_events_department_fk_index ON ticket_events (department_id)');
        DB::unprepared("CREATE TRIGGER ticket_events_no_update BEFORE UPDATE ON ticket_events BEGIN SELECT RAISE(ABORT, 'ticket_events is append-only'); END");
        DB::unprepared("CREATE TRIGGER ticket_events_no_delete BEFORE DELETE ON ticket_events BEGIN SELECT RAISE(ABORT, 'ticket_events is append-only'); END");
    }
};
