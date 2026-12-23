<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const EVENT_TYPES = "'customer_submitted','staff_encoded','status_changed','ticket_reopened','assignment_changed','department_changed','priority_changed','follow_up_created','resolution_report_submitted','resolution_report_revised','resolution_evidence_uploaded'";

    private const PRE_REPORT_EVENT_TYPES = "'customer_submitted','staff_encoded','status_changed','ticket_reopened','assignment_changed','department_changed','priority_changed','follow_up_created'";

    public function up(): void
    {
        $driver = DB::getDriverName();
        if (! in_array($driver, ['pgsql', 'sqlite'], true)) {
            throw new RuntimeException('Resolution reports require PostgreSQL or SQLite.');
        }

        if ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TABLE resolution_reports (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    ticket_id INTEGER NOT NULL,
                    version_number INTEGER NOT NULL CHECK (version_number > 0),
                    submitted_by_user_id INTEGER NOT NULL,
                    report_content TEXT NOT NULL,
                    state VARCHAR(24) NOT NULL CHECK (state IN ('submitted')),
                    character_count INTEGER NOT NULL CHECK (character_count > 0),
                    submitted_at TEXT NOT NULL,
                    created_at TEXT NOT NULL,
                    updated_at TEXT NOT NULL,
                    CONSTRAINT resolution_reports_ticket_version_unique UNIQUE (ticket_id, version_number),
                    FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
                    FOREIGN KEY (submitted_by_user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
                )
            SQL);
            DB::statement('CREATE INDEX resolution_reports_ticket_submitted_index ON resolution_reports (ticket_id, submitted_at, id)');
            DB::unprepared(<<<'SQL'
                CREATE TABLE resolution_report_evidence (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    resolution_report_id INTEGER NOT NULL,
                    uploader_user_id INTEGER NOT NULL,
                    storage_path VARCHAR(512) NOT NULL UNIQUE,
                    checksum_sha256 CHAR(64) NOT NULL CHECK (length(checksum_sha256) = 64),
                    mime_type VARCHAR(100) NOT NULL CHECK ((mime_type = 'application/pdf' AND file_extension = 'pdf') OR (mime_type = 'image/png' AND file_extension = 'png') OR (mime_type = 'image/jpeg' AND file_extension IN ('jpg','jpeg'))),
                    file_extension VARCHAR(8) NOT NULL CHECK (file_extension IN ('pdf','png','jpg','jpeg')),
                    byte_size INTEGER NOT NULL CHECK (byte_size > 0),
                    uploaded_at TEXT NOT NULL,
                    created_at TEXT NOT NULL,
                    updated_at TEXT NOT NULL,
                    FOREIGN KEY (resolution_report_id) REFERENCES resolution_reports(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
                    FOREIGN KEY (uploader_user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
                )
            SQL);
            DB::statement('CREATE INDEX resolution_report_evidence_report_uploaded_index ON resolution_report_evidence (resolution_report_id, uploaded_at, id)');
            DB::unprepared("CREATE TRIGGER resolution_reports_no_update BEFORE UPDATE ON resolution_reports BEGIN SELECT RAISE(ABORT, 'resolution reports are append-only'); END");
            DB::unprepared("CREATE TRIGGER resolution_reports_no_delete BEFORE DELETE ON resolution_reports BEGIN SELECT RAISE(ABORT, 'resolution reports are append-only'); END");
            DB::unprepared("CREATE TRIGGER resolution_report_evidence_no_update BEFORE UPDATE ON resolution_report_evidence BEGIN SELECT RAISE(ABORT, 'resolution report evidence is immutable'); END");
            DB::unprepared("CREATE TRIGGER resolution_report_evidence_no_delete BEFORE DELETE ON resolution_report_evidence BEGIN SELECT RAISE(ABORT, 'resolution report evidence is immutable'); END");
            $this->rebuildSqliteTicketEvents(self::EVENT_TYPES);
        } else {
            Schema::create('resolution_reports', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('ticket_id')->constrained('tickets')->restrictOnDelete()->restrictOnUpdate();
                $table->unsignedInteger('version_number');
                $table->foreignId('submitted_by_user_id')->constrained('users')->restrictOnDelete()->restrictOnUpdate();
                $table->text('report_content');
                $table->string('state', 24);
                $table->unsignedInteger('character_count');
                $table->timestampTz('submitted_at');
                $table->timestampsTz();
                $table->unique(['ticket_id', 'version_number'], 'resolution_reports_ticket_version_unique');
                $table->index(['ticket_id', 'submitted_at', 'id'], 'resolution_reports_ticket_submitted_index');
            });
            Schema::create('resolution_report_evidence', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('resolution_report_id')->constrained('resolution_reports')->restrictOnDelete()->restrictOnUpdate();
                $table->foreignId('uploader_user_id')->constrained('users')->restrictOnDelete()->restrictOnUpdate();
                $table->string('storage_path', 512)->unique();
                $table->char('checksum_sha256', 64);
                $table->string('mime_type', 100);
                $table->string('file_extension', 8);
                $table->unsignedBigInteger('byte_size');
                $table->timestampTz('uploaded_at');
                $table->timestampsTz();
                $table->index(['resolution_report_id', 'uploaded_at', 'id'], 'resolution_report_evidence_report_uploaded_index');
            });
            DB::statement('ALTER TABLE resolution_reports ADD CONSTRAINT resolution_reports_version_positive_check CHECK (version_number > 0)');
            DB::statement("ALTER TABLE resolution_reports ADD CONSTRAINT resolution_reports_state_check CHECK (state IN ('submitted'))");
            DB::statement('ALTER TABLE resolution_reports ADD CONSTRAINT resolution_reports_character_count_check CHECK (character_count > 0)');
            DB::statement("ALTER TABLE resolution_report_evidence ADD CONSTRAINT resolution_evidence_mime_extension_check CHECK ((mime_type = 'application/pdf' AND file_extension = 'pdf') OR (mime_type = 'image/png' AND file_extension = 'png') OR (mime_type = 'image/jpeg' AND file_extension IN ('jpg','jpeg')))");
            DB::statement('ALTER TABLE resolution_report_evidence ADD CONSTRAINT resolution_evidence_size_check CHECK (byte_size > 0)');
            DB::statement('ALTER TABLE ticket_events DROP CONSTRAINT ticket_events_type_check');
            DB::statement('ALTER TABLE ticket_events ADD CONSTRAINT ticket_events_type_check CHECK (event_type IN ('.self::EVENT_TYPES.'))');
            DB::unprepared("CREATE OR REPLACE FUNCTION public.prevent_resolution_record_mutation() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN RAISE EXCEPTION 'resolution report history is immutable' USING ERRCODE = '55000'; END; \$\$");
            DB::unprepared('CREATE TRIGGER resolution_reports_no_update BEFORE UPDATE OR DELETE ON public.resolution_reports FOR EACH ROW EXECUTE FUNCTION public.prevent_resolution_record_mutation()');
            DB::unprepared('CREATE TRIGGER resolution_report_evidence_no_update BEFORE UPDATE OR DELETE ON public.resolution_report_evidence FOR EACH ROW EXECUTE FUNCTION public.prevent_resolution_record_mutation()');
        }
    }

    public function down(): void
    {
        if (DB::table('resolution_reports')->exists()
            || DB::table('ticket_events')->whereIn('event_type', ['resolution_report_submitted', 'resolution_report_revised', 'resolution_evidence_uploaded'])->exists()) {
            throw new RuntimeException('Resolution report history is append-only and cannot be removed by rollback.');
        }

        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS resolution_reports_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS resolution_reports_no_delete');
            DB::unprepared('DROP TRIGGER IF EXISTS resolution_report_evidence_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS resolution_report_evidence_no_delete');
            DB::statement('DROP INDEX IF EXISTS resolution_report_evidence_report_uploaded_index');
            DB::statement('DROP INDEX IF EXISTS resolution_reports_ticket_submitted_index');
            Schema::dropIfExists('resolution_report_evidence');
            Schema::dropIfExists('resolution_reports');
            $this->rebuildSqliteTicketEvents(self::PRE_REPORT_EVENT_TYPES);
        } else {
            DB::unprepared('DROP TRIGGER IF EXISTS resolution_reports_no_update ON public.resolution_reports');
            DB::unprepared('DROP TRIGGER IF EXISTS resolution_report_evidence_no_update ON public.resolution_report_evidence');
            DB::unprepared('DROP FUNCTION IF EXISTS public.prevent_resolution_record_mutation()');
            DB::statement('ALTER TABLE ticket_events DROP CONSTRAINT ticket_events_type_check');
            DB::statement('ALTER TABLE ticket_events ADD CONSTRAINT ticket_events_type_check CHECK (event_type IN ('.self::PRE_REPORT_EVENT_TYPES.'))');
            Schema::dropIfExists('resolution_report_evidence');
            Schema::dropIfExists('resolution_reports');
        }
    }

    private function rebuildSqliteTicketEvents(string $eventTypes): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS ticket_events_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS ticket_events_no_delete');
        DB::unprepared('ALTER TABLE ticket_events RENAME TO ticket_events_before_resolution_reports');
        DB::unprepared('CREATE TABLE ticket_events (id INTEGER PRIMARY KEY AUTOINCREMENT,ticket_id INTEGER NOT NULL,event_type VARCHAR(40) NOT NULL CHECK (event_type IN ('.$eventTypes.')),actor_type VARCHAR(16) NOT NULL CHECK (actor_type IN (\'customer\',\'staff\',\'system\')),actor_user_id INTEGER NULL,department_id INTEGER NOT NULL,occurred_at TEXT NOT NULL,safe_details TEXT NOT NULL,created_at TEXT NOT NULL,CONSTRAINT ticket_events_actor_check CHECK ((actor_type = \'staff\' AND actor_user_id IS NOT NULL) OR (actor_type IN (\'customer\',\'system\') AND actor_user_id IS NULL)),FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE RESTRICT ON UPDATE RESTRICT,FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT ON UPDATE RESTRICT)');
        DB::unprepared('INSERT INTO ticket_events (id,ticket_id,event_type,actor_type,actor_user_id,department_id,occurred_at,safe_details,created_at) SELECT id,ticket_id,event_type,actor_type,actor_user_id,department_id,occurred_at,safe_details,created_at FROM ticket_events_before_resolution_reports');
        DB::unprepared('DROP TABLE ticket_events_before_resolution_reports');
        DB::statement('CREATE INDEX ticket_events_ticket_time_index ON ticket_events (ticket_id, occurred_at, id)');
        DB::statement('CREATE INDEX ticket_events_type_time_index ON ticket_events (event_type, occurred_at)');
        DB::statement('CREATE INDEX ticket_events_actor_fk_index ON ticket_events (actor_user_id)');
        DB::statement('CREATE INDEX ticket_events_department_fk_index ON ticket_events (department_id)');
        DB::unprepared("CREATE TRIGGER ticket_events_no_update BEFORE UPDATE ON ticket_events BEGIN SELECT RAISE(ABORT, 'ticket_events is append-only'); END");
        DB::unprepared("CREATE TRIGGER ticket_events_no_delete BEFORE DELETE ON ticket_events BEGIN SELECT RAISE(ABORT, 'ticket_events is append-only'); END");
    }
};
