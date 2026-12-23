<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const EVENT_TYPES = "'customer_submitted','staff_encoded','status_changed','ticket_reopened','assignment_changed','department_changed','priority_changed','follow_up_created','resolution_report_submitted','resolution_report_revised','resolution_evidence_uploaded','resolution_verification_decided'";

    private const PRE_VERIFICATION_EVENT_TYPES = "'customer_submitted','staff_encoded','status_changed','ticket_reopened','assignment_changed','department_changed','priority_changed','follow_up_created','resolution_report_submitted','resolution_report_revised','resolution_evidence_uploaded'";

    private const PERMISSIONS = "'review','lifecycle','assignment','follow_up','priority','resolution_verify'";

    private const PRE_VERIFICATION_PERMISSIONS = "'review','lifecycle','assignment','follow_up','priority'";

    public function up(): void
    {
        $driver = DB::getDriverName();
        if (! in_array($driver, ['pgsql', 'sqlite'], true)) {
            throw new RuntimeException('Resolution verification requires PostgreSQL or SQLite.');
        }

        if ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TABLE resolution_verifications (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    resolution_report_id INTEGER NOT NULL REFERENCES resolution_reports(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
                    report_version_number INTEGER NOT NULL CHECK (report_version_number > 0),
                    decision_sequence INTEGER NOT NULL CHECK (decision_sequence > 0),
                    reopened_event_count INTEGER NOT NULL CHECK (reopened_event_count >= 0),
                    verifier_user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
                    decision VARCHAR(32) NOT NULL CHECK (decision IN ('verified','changes_requested','rejected')),
                    decision_reason TEXT NULL,
                    decided_at TEXT NOT NULL,
                    created_at TEXT NOT NULL,
                    updated_at TEXT NOT NULL,
                    CONSTRAINT resolution_verifications_report_sequence_unique UNIQUE (resolution_report_id, decision_sequence)
                )
            SQL);
            DB::statement('CREATE INDEX resolution_verifications_report_decided_index ON resolution_verifications (resolution_report_id, decided_at, id)');
            $this->rebuildSqliteTicketCrPermissionTables(self::PERMISSIONS);
            $this->rebuildSqliteTicketEvents(self::EVENT_TYPES);
            DB::unprepared("CREATE TRIGGER resolution_verifications_report_revision_insert BEFORE INSERT ON resolution_verifications WHEN NOT EXISTS (SELECT 1 FROM resolution_reports WHERE id = NEW.resolution_report_id AND version_number = NEW.report_version_number) BEGIN SELECT RAISE(ABORT, 'verification must match its report revision'); END");
            DB::unprepared("CREATE TRIGGER resolution_verifications_no_update BEFORE UPDATE ON resolution_verifications BEGIN SELECT RAISE(ABORT, 'resolution verification history is append-only'); END");
            DB::unprepared("CREATE TRIGGER resolution_verifications_no_delete BEFORE DELETE ON resolution_verifications BEGIN SELECT RAISE(ABORT, 'resolution verification history is append-only'); END");
        } else {
            Schema::create('resolution_verifications', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('resolution_report_id')->constrained('resolution_reports')->restrictOnDelete()->restrictOnUpdate();
                $table->unsignedInteger('report_version_number');
                $table->unsignedInteger('decision_sequence');
                $table->unsignedInteger('reopened_event_count');
                $table->foreignId('verifier_user_id')->constrained('users')->restrictOnDelete()->restrictOnUpdate();
                $table->string('decision', 32);
                $table->text('decision_reason')->nullable();
                $table->timestampTz('decided_at');
                $table->timestampsTz();
                $table->unique(['resolution_report_id', 'decision_sequence'], 'resolution_verifications_report_sequence_unique');
                $table->index(['resolution_report_id', 'decided_at', 'id'], 'resolution_verifications_report_decided_index');
            });
            DB::statement('ALTER TABLE resolution_verifications ADD CONSTRAINT resolution_verifications_version_positive_check CHECK (report_version_number > 0)');
            DB::statement('ALTER TABLE resolution_verifications ADD CONSTRAINT resolution_verifications_sequence_positive_check CHECK (decision_sequence > 0)');
            DB::statement('ALTER TABLE resolution_verifications ADD CONSTRAINT resolution_verifications_reopened_count_nonnegative_check CHECK (reopened_event_count >= 0)');
            DB::statement("ALTER TABLE resolution_verifications ADD CONSTRAINT resolution_verifications_decision_check CHECK (decision IN ('verified','changes_requested','rejected'))");
            DB::statement('ALTER TABLE ticket_cr_permission_grants DROP CONSTRAINT ticket_cr_permission_valid');
            DB::statement('ALTER TABLE ticket_cr_permission_grants ADD CONSTRAINT ticket_cr_permission_valid CHECK (permission IN ('.self::PERMISSIONS.'))');
            DB::statement('ALTER TABLE ticket_cr_permission_grant_events DROP CONSTRAINT ticket_cr_grant_event_permission_valid');
            DB::statement('ALTER TABLE ticket_cr_permission_grant_events ADD CONSTRAINT ticket_cr_grant_event_permission_valid CHECK (permission IN ('.self::PERMISSIONS.'))');
            DB::statement('ALTER TABLE ticket_events DROP CONSTRAINT ticket_events_type_check');
            DB::statement('ALTER TABLE ticket_events ADD CONSTRAINT ticket_events_type_check CHECK (event_type IN ('.self::EVENT_TYPES.'))');
            DB::unprepared("CREATE OR REPLACE FUNCTION public.validate_resolution_verification_report_revision() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN IF NOT EXISTS (SELECT 1 FROM public.resolution_reports WHERE id = NEW.resolution_report_id AND version_number = NEW.report_version_number) THEN RAISE EXCEPTION 'verification must match its report revision' USING ERRCODE = '23514'; END IF; RETURN NEW; END; \$\$");
            DB::unprepared('CREATE TRIGGER resolution_verifications_report_revision_insert BEFORE INSERT ON public.resolution_verifications FOR EACH ROW EXECUTE FUNCTION public.validate_resolution_verification_report_revision()');
            DB::unprepared('CREATE TRIGGER resolution_verifications_no_update BEFORE UPDATE OR DELETE ON public.resolution_verifications FOR EACH ROW EXECUTE FUNCTION public.prevent_resolution_record_mutation()');
        }
    }

    public function down(): void
    {
        if (DB::table('resolution_verifications')->exists()
            || DB::table('ticket_events')->where('event_type', 'resolution_verification_decided')->exists()
            || DB::table('ticket_cr_permission_grants')->where('permission', 'resolution_verify')->exists()
            || DB::table('ticket_cr_permission_grant_events')->where('permission', 'resolution_verify')->exists()) {
            throw new RuntimeException('Resolution verification decisions and grants are append-only and cannot be removed by rollback.');
        }

        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS resolution_verifications_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS resolution_verifications_no_delete');
            DB::unprepared('DROP TRIGGER IF EXISTS resolution_verifications_report_revision_insert');
            DB::statement('DROP INDEX IF EXISTS resolution_verifications_report_decided_index');
            Schema::dropIfExists('resolution_verifications');
            $this->rebuildSqliteTicketEvents(self::PRE_VERIFICATION_EVENT_TYPES);
            $this->rebuildSqliteTicketCrPermissionTables(self::PRE_VERIFICATION_PERMISSIONS);
        } else {
            DB::unprepared('DROP TRIGGER IF EXISTS resolution_verifications_no_update ON public.resolution_verifications');
            DB::unprepared('DROP TRIGGER IF EXISTS resolution_verifications_report_revision_insert ON public.resolution_verifications');
            DB::unprepared('DROP FUNCTION IF EXISTS public.validate_resolution_verification_report_revision()');
            Schema::dropIfExists('resolution_verifications');
            DB::statement('ALTER TABLE ticket_events DROP CONSTRAINT ticket_events_type_check');
            DB::statement('ALTER TABLE ticket_events ADD CONSTRAINT ticket_events_type_check CHECK (event_type IN ('.self::PRE_VERIFICATION_EVENT_TYPES.'))');
            DB::statement('ALTER TABLE ticket_cr_permission_grants DROP CONSTRAINT ticket_cr_permission_valid');
            DB::statement('ALTER TABLE ticket_cr_permission_grants ADD CONSTRAINT ticket_cr_permission_valid CHECK (permission IN ('.self::PRE_VERIFICATION_PERMISSIONS.'))');
            DB::statement('ALTER TABLE ticket_cr_permission_grant_events DROP CONSTRAINT ticket_cr_grant_event_permission_valid');
            DB::statement('ALTER TABLE ticket_cr_permission_grant_events ADD CONSTRAINT ticket_cr_grant_event_permission_valid CHECK (permission IN ('.self::PRE_VERIFICATION_PERMISSIONS.'))');
        }
    }

    private function rebuildSqliteTicketCrPermissionTables(string $permissions): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS ticket_cr_grants_identity_immutable');
        DB::unprepared('DROP TRIGGER IF EXISTS ticket_cr_grants_no_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS ticket_cr_grant_events_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS ticket_cr_grant_events_no_delete');
        DB::unprepared("CREATE TABLE ticket_cr_permission_grants_new (id INTEGER PRIMARY KEY AUTOINCREMENT,ticket_id INTEGER NOT NULL REFERENCES tickets(id) ON DELETE RESTRICT ON UPDATE RESTRICT,recipient_user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,permission VARCHAR(24) NOT NULL CHECK (permission IN ($permissions)),issued_by_user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,issued_at TEXT NOT NULL,expires_at TEXT NULL,issuance_reason VARCHAR(500) NULL,revoked_at TEXT NULL,revoked_by_user_id INTEGER NULL REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,revocation_reason VARCHAR(500) NULL,created_at TEXT NOT NULL,updated_at TEXT NOT NULL)");
        DB::unprepared("CREATE TABLE ticket_cr_permission_grant_events_new (id INTEGER PRIMARY KEY AUTOINCREMENT,ticket_cr_permission_grant_id INTEGER NOT NULL REFERENCES ticket_cr_permission_grants_new(id) ON DELETE RESTRICT ON UPDATE RESTRICT,ticket_id INTEGER NOT NULL REFERENCES tickets(id) ON DELETE RESTRICT ON UPDATE RESTRICT,recipient_user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,actor_user_id INTEGER NULL REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,event_type VARCHAR(24) NOT NULL CHECK (event_type IN ('issued','revoked','expired','extended')),permission VARCHAR(24) NOT NULL CHECK (permission IN ($permissions)),occurred_at TEXT NOT NULL,safe_details TEXT NULL,created_at TEXT NOT NULL)");
        DB::unprepared('INSERT INTO ticket_cr_permission_grants_new SELECT * FROM ticket_cr_permission_grants');
        DB::unprepared('INSERT INTO ticket_cr_permission_grant_events_new SELECT * FROM ticket_cr_permission_grant_events');
        DB::unprepared('DROP TABLE ticket_cr_permission_grant_events');
        DB::unprepared('DROP TABLE ticket_cr_permission_grants');
        DB::unprepared('ALTER TABLE ticket_cr_permission_grants_new RENAME TO ticket_cr_permission_grants');
        DB::unprepared('ALTER TABLE ticket_cr_permission_grant_events_new RENAME TO ticket_cr_permission_grant_events');
        DB::statement('CREATE INDEX ticket_cr_permission_ticket_recipient_index ON ticket_cr_permission_grants (ticket_id, recipient_user_id)');
        DB::statement('CREATE UNIQUE INDEX ticket_cr_permission_active_unique ON ticket_cr_permission_grants (ticket_id, recipient_user_id, permission) WHERE revoked_at IS NULL');
        DB::statement('CREATE INDEX ticket_cr_permission_event_ticket_index ON ticket_cr_permission_grant_events (ticket_id, occurred_at)');
        DB::unprepared("CREATE TRIGGER ticket_cr_grants_identity_immutable BEFORE UPDATE ON ticket_cr_permission_grants WHEN NEW.ticket_id IS NOT OLD.ticket_id OR NEW.recipient_user_id IS NOT OLD.recipient_user_id OR NEW.permission IS NOT OLD.permission OR NEW.issued_by_user_id IS NOT OLD.issued_by_user_id OR NEW.issued_at IS NOT OLD.issued_at OR NEW.issuance_reason IS NOT OLD.issuance_reason BEGIN SELECT RAISE(ABORT, 'ticket CR grant identity is immutable'); END");
        DB::unprepared("CREATE TRIGGER ticket_cr_grants_no_delete BEFORE DELETE ON ticket_cr_permission_grants BEGIN SELECT RAISE(ABORT, 'ticket CR grant history cannot be deleted'); END");
        DB::unprepared("CREATE TRIGGER ticket_cr_grant_events_no_update BEFORE UPDATE ON ticket_cr_permission_grant_events BEGIN SELECT RAISE(ABORT, 'ticket CR grant events are append-only'); END");
        DB::unprepared("CREATE TRIGGER ticket_cr_grant_events_no_delete BEFORE DELETE ON ticket_cr_permission_grant_events BEGIN SELECT RAISE(ABORT, 'ticket CR grant events are append-only'); END");
    }

    private function rebuildSqliteTicketEvents(string $eventTypes): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS ticket_events_no_update');
        DB::unprepared('DROP TRIGGER IF EXISTS ticket_events_no_delete');
        DB::unprepared('ALTER TABLE ticket_events RENAME TO ticket_events_before_resolution_verification');
        DB::unprepared('CREATE TABLE ticket_events (id INTEGER PRIMARY KEY AUTOINCREMENT,ticket_id INTEGER NOT NULL,event_type VARCHAR(40) NOT NULL CHECK (event_type IN ('.$eventTypes.')),actor_type VARCHAR(16) NOT NULL CHECK (actor_type IN (\'customer\',\'staff\',\'system\')),actor_user_id INTEGER NULL,department_id INTEGER NOT NULL,occurred_at TEXT NOT NULL,safe_details TEXT NOT NULL,created_at TEXT NOT NULL,CONSTRAINT ticket_events_actor_check CHECK ((actor_type = \'staff\' AND actor_user_id IS NOT NULL) OR (actor_type IN (\'customer\',\'system\') AND actor_user_id IS NULL)),FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE RESTRICT ON UPDATE RESTRICT,FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT ON UPDATE RESTRICT)');
        DB::unprepared('INSERT INTO ticket_events (id,ticket_id,event_type,actor_type,actor_user_id,department_id,occurred_at,safe_details,created_at) SELECT id,ticket_id,event_type,actor_type,actor_user_id,department_id,occurred_at,safe_details,created_at FROM ticket_events_before_resolution_verification');
        DB::unprepared('DROP TABLE ticket_events_before_resolution_verification');
        DB::statement('CREATE INDEX ticket_events_ticket_time_index ON ticket_events (ticket_id, occurred_at, id)');
        DB::statement('CREATE INDEX ticket_events_type_time_index ON ticket_events (event_type, occurred_at)');
        DB::statement('CREATE INDEX ticket_events_actor_fk_index ON ticket_events (actor_user_id)');
        DB::statement('CREATE INDEX ticket_events_department_fk_index ON ticket_events (department_id)');
        DB::unprepared("CREATE TRIGGER ticket_events_no_update BEFORE UPDATE ON ticket_events BEGIN SELECT RAISE(ABORT, 'ticket_events is append-only'); END");
        DB::unprepared("CREATE TRIGGER ticket_events_no_delete BEFORE DELETE ON ticket_events BEGIN SELECT RAISE(ABORT, 'ticket_events is append-only'); END");
    }
};
