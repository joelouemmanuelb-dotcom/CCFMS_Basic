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
            throw new RuntimeException('Ticket foundation requires PostgreSQL or SQLite.');
        }

        if ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TABLE tickets (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    public_reference VARCHAR(40) NOT NULL UNIQUE,
                    category VARCHAR(24) NOT NULL CHECK (category IN ('complaint', 'concern', 'request', 'inquiry')),
                    priority VARCHAR(16) NOT NULL CHECK (priority IN ('low', 'normal', 'high', 'critical')),
                    intake_source VARCHAR(24) NOT NULL CHECK (intake_source IN ('customer_submitted', 'staff_encoded')),
                    intake_channel VARCHAR(24) NOT NULL CHECK (intake_channel IN ('public_web', 'staff_encoded')),
                    status VARCHAR(24) NOT NULL CHECK (status IN ('submitted', 'open', 'in_progress', 'awaiting_customer', 'resolved', 'closed')),
                    customer_name TEXT NOT NULL,
                    subject TEXT NOT NULL,
                    customer_email TEXT NULL,
                    customer_phone TEXT NULL,
                    customer_description TEXT NOT NULL,
                    privacy_acknowledged_at TEXT NULL,
                    submitted_at TEXT NOT NULL,
                    first_response_at TEXT NULL,
                    resolved_at TEXT NULL,
                    closed_at TEXT NULL,
                    customer_selected_department_id INTEGER NOT NULL,
                    customer_selected_department_name VARCHAR(255) NOT NULL,
                    customer_selected_department_code VARCHAR(255) NOT NULL,
                    assigned_department_id INTEGER NULL,
                    assigned_staff_id INTEGER NULL,
                    encoded_by_user_id INTEGER NULL,
                    encoded_by_snapshot TEXT NULL,
                    public_submission_key_hash VARCHAR(64) NULL UNIQUE,
                    created_at TEXT NOT NULL,
                    updated_at TEXT NOT NULL,
                    CONSTRAINT tickets_source_creator_check CHECK (
                        (intake_source = 'customer_submitted' AND intake_channel = 'public_web' AND encoded_by_user_id IS NULL AND encoded_by_snapshot IS NULL)
                        OR (intake_source = 'staff_encoded' AND intake_channel = 'staff_encoded' AND encoded_by_user_id IS NOT NULL AND encoded_by_snapshot IS NOT NULL)
                    ),
                    FOREIGN KEY (customer_selected_department_id) REFERENCES departments(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
                    FOREIGN KEY (assigned_department_id) REFERENCES departments(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
                    FOREIGN KEY (assigned_staff_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
                    FOREIGN KEY (encoded_by_user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
                )
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TABLE ticket_events (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    ticket_id INTEGER NOT NULL,
                    event_type VARCHAR(32) NOT NULL CHECK (event_type IN ('customer_submitted', 'staff_encoded')),
                    actor_type VARCHAR(16) NOT NULL CHECK (actor_type IN ('customer', 'staff', 'system')),
                    actor_user_id INTEGER NULL,
                    department_id INTEGER NOT NULL,
                    occurred_at TEXT NOT NULL,
                    safe_details TEXT NOT NULL,
                    created_at TEXT NOT NULL,
                    CONSTRAINT ticket_events_actor_check CHECK (
                        (actor_type = 'staff' AND actor_user_id IS NOT NULL)
                        OR (actor_type IN ('customer', 'system') AND actor_user_id IS NULL)
                    ),
                    FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
                    FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
                    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT ON UPDATE RESTRICT
                )
            SQL);
        } else {
            Schema::create('tickets', function (Blueprint $table): void {
                $table->id();
                $table->string('public_reference', 40)->unique();
                $table->string('category', 24);
                $table->string('priority', 16);
                $table->string('intake_source', 24);
                $table->string('intake_channel', 24);
                $table->string('status', 24);
                $table->text('customer_name');
                $table->text('subject');
                $table->text('customer_email')->nullable();
                $table->text('customer_phone')->nullable();
                $table->longText('customer_description');
                $table->timestampTz('privacy_acknowledged_at')->nullable();
                $table->timestampTz('submitted_at');
                $table->timestampTz('first_response_at')->nullable();
                $table->timestampTz('resolved_at')->nullable();
                $table->timestampTz('closed_at')->nullable();
                $table->foreignId('customer_selected_department_id')->constrained('departments')->restrictOnDelete()->restrictOnUpdate();
                $table->string('customer_selected_department_name');
                $table->string('customer_selected_department_code');
                $table->foreignId('assigned_department_id')->nullable()->constrained('departments')->restrictOnDelete()->restrictOnUpdate();
                $table->foreignId('assigned_staff_id')->nullable()->constrained('users')->restrictOnDelete()->restrictOnUpdate();
                $table->foreignId('encoded_by_user_id')->nullable()->constrained('users')->restrictOnDelete()->restrictOnUpdate();
                $table->json('encoded_by_snapshot')->nullable();
                $table->string('public_submission_key_hash', 64)->nullable()->unique();
                $table->timestampTz('created_at');
                $table->timestampTz('updated_at');
                $table->index(['status', 'customer_selected_department_id', 'created_at'], 'tickets_selected_queue_index');
                $table->index(['status', 'assigned_department_id', 'updated_at'], 'tickets_assigned_queue_index');
                $table->index(['assigned_staff_id', 'status', 'updated_at'], 'tickets_staff_queue_index');
                $table->index('customer_selected_department_id', 'tickets_selected_department_fk_index');
                $table->index('assigned_department_id', 'tickets_assigned_department_fk_index');
                $table->index('encoded_by_user_id', 'tickets_encoder_fk_index');
            });

            DB::statement("ALTER TABLE tickets ADD CONSTRAINT tickets_category_check CHECK (category IN ('complaint', 'concern', 'request', 'inquiry'))");
            DB::statement("ALTER TABLE tickets ADD CONSTRAINT tickets_priority_check CHECK (priority IN ('low', 'normal', 'high', 'critical'))");
            DB::statement("ALTER TABLE tickets ADD CONSTRAINT tickets_intake_source_check CHECK (intake_source IN ('customer_submitted', 'staff_encoded'))");
            DB::statement("ALTER TABLE tickets ADD CONSTRAINT tickets_intake_channel_check CHECK (intake_channel IN ('public_web', 'staff_encoded'))");
            DB::statement("ALTER TABLE tickets ADD CONSTRAINT tickets_status_check CHECK (status IN ('submitted', 'open', 'in_progress', 'awaiting_customer', 'resolved', 'closed'))");
            DB::statement("ALTER TABLE tickets ADD CONSTRAINT tickets_source_creator_check CHECK ((intake_source = 'customer_submitted' AND intake_channel = 'public_web' AND encoded_by_user_id IS NULL AND encoded_by_snapshot IS NULL) OR (intake_source = 'staff_encoded' AND intake_channel = 'staff_encoded' AND encoded_by_user_id IS NOT NULL AND encoded_by_snapshot IS NOT NULL))");

            Schema::create('ticket_events', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('ticket_id')->constrained('tickets')->restrictOnDelete()->restrictOnUpdate();
                $table->string('event_type', 32);
                $table->string('actor_type', 16);
                $table->foreignId('actor_user_id')->nullable()->constrained('users')->restrictOnDelete()->restrictOnUpdate();
                $table->foreignId('department_id')->constrained('departments')->restrictOnDelete()->restrictOnUpdate();
                $table->timestampTz('occurred_at');
                $table->json('safe_details');
                $table->timestampTz('created_at');
                $table->index(['ticket_id', 'occurred_at', 'id']);
                $table->index(['event_type', 'occurred_at']);
                $table->index('actor_user_id', 'ticket_events_actor_fk_index');
                $table->index('department_id', 'ticket_events_department_fk_index');
            });
            DB::statement("ALTER TABLE ticket_events ADD CONSTRAINT ticket_events_type_check CHECK (event_type IN ('customer_submitted', 'staff_encoded'))");
            DB::statement("ALTER TABLE ticket_events ADD CONSTRAINT ticket_events_actor_type_check CHECK (actor_type IN ('customer', 'staff', 'system'))");
            DB::statement("ALTER TABLE ticket_events ADD CONSTRAINT ticket_events_actor_check CHECK ((actor_type = 'staff' AND actor_user_id IS NOT NULL) OR (actor_type IN ('customer', 'system') AND actor_user_id IS NULL))");
        }

        if ($driver === 'sqlite') {
            DB::statement('CREATE INDEX tickets_selected_queue_index ON tickets (status, customer_selected_department_id, created_at)');
            DB::statement('CREATE INDEX tickets_assigned_queue_index ON tickets (status, assigned_department_id, updated_at)');
            DB::statement('CREATE INDEX tickets_staff_queue_index ON tickets (assigned_staff_id, status, updated_at)');
            DB::statement('CREATE INDEX tickets_selected_department_fk_index ON tickets (customer_selected_department_id)');
            DB::statement('CREATE INDEX tickets_assigned_department_fk_index ON tickets (assigned_department_id)');
            DB::statement('CREATE INDEX tickets_encoder_fk_index ON tickets (encoded_by_user_id)');
            DB::statement('CREATE INDEX ticket_events_ticket_time_index ON ticket_events (ticket_id, occurred_at, id)');
            DB::statement('CREATE INDEX ticket_events_type_time_index ON ticket_events (event_type, occurred_at)');
            DB::statement('CREATE INDEX ticket_events_actor_fk_index ON ticket_events (actor_user_id)');
            DB::statement('CREATE INDEX ticket_events_department_fk_index ON ticket_events (department_id)');

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tickets_immutable_fields BEFORE UPDATE ON tickets
                WHEN NEW.id IS NOT OLD.id
                    OR NEW.public_reference IS NOT OLD.public_reference
                    OR NEW.intake_source IS NOT OLD.intake_source
                    OR NEW.intake_channel IS NOT OLD.intake_channel
                    OR NEW.customer_name IS NOT OLD.customer_name
                    OR NEW.subject IS NOT OLD.subject
                    OR NEW.customer_email IS NOT OLD.customer_email
                    OR NEW.customer_phone IS NOT OLD.customer_phone
                    OR NEW.customer_description IS NOT OLD.customer_description
                    OR NEW.privacy_acknowledged_at IS NOT OLD.privacy_acknowledged_at
                    OR NEW.submitted_at IS NOT OLD.submitted_at
                    OR NEW.customer_selected_department_id IS NOT OLD.customer_selected_department_id
                    OR NEW.customer_selected_department_name IS NOT OLD.customer_selected_department_name
                    OR NEW.customer_selected_department_code IS NOT OLD.customer_selected_department_code
                    OR NEW.encoded_by_user_id IS NOT OLD.encoded_by_user_id
                    OR NEW.encoded_by_snapshot IS NOT OLD.encoded_by_snapshot
                    OR NEW.public_submission_key_hash IS NOT OLD.public_submission_key_hash
                    OR NEW.created_at IS NOT OLD.created_at
                BEGIN
                    SELECT RAISE(ABORT, 'ticket submission fields are immutable');
                END
            SQL);
            DB::unprepared("CREATE TRIGGER ticket_events_no_update BEFORE UPDATE ON ticket_events BEGIN SELECT RAISE(ABORT, 'ticket_events is append-only'); END");
            DB::unprepared("CREATE TRIGGER ticket_events_no_delete BEFORE DELETE ON ticket_events BEGIN SELECT RAISE(ABORT, 'ticket_events is append-only'); END");
        } else {
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION public.prevent_ticket_submission_mutation() RETURNS trigger
                LANGUAGE plpgsql AS $$
                BEGIN
                    IF (NEW.id, NEW.public_reference, NEW.intake_source, NEW.intake_channel, NEW.customer_name, NEW.subject,
                        NEW.customer_email, NEW.customer_phone, NEW.customer_description, NEW.privacy_acknowledged_at, NEW.submitted_at,
                        NEW.customer_selected_department_id, NEW.customer_selected_department_name,
                        NEW.customer_selected_department_code, NEW.encoded_by_user_id, NEW.public_submission_key_hash,
                        NEW.created_at)
                       IS DISTINCT FROM
                       (OLD.id, OLD.public_reference, OLD.intake_source, OLD.intake_channel, OLD.customer_name, OLD.subject,
                        OLD.customer_email, OLD.customer_phone, OLD.customer_description, OLD.privacy_acknowledged_at, OLD.submitted_at,
                        OLD.customer_selected_department_id, OLD.customer_selected_department_name,
                        OLD.customer_selected_department_code, OLD.encoded_by_user_id, OLD.public_submission_key_hash,
                        OLD.created_at)
                       OR NEW.encoded_by_snapshot::text IS DISTINCT FROM OLD.encoded_by_snapshot::text
                    THEN
                        RAISE EXCEPTION 'ticket submission fields are immutable' USING ERRCODE = '55000';
                    END IF;
                    RETURN NEW;
                END;
                $$;
            SQL);
            DB::unprepared('CREATE TRIGGER tickets_immutable_fields BEFORE UPDATE ON public.tickets FOR EACH ROW EXECUTE FUNCTION public.prevent_ticket_submission_mutation()');
            DB::unprepared("CREATE OR REPLACE FUNCTION public.prevent_ticket_event_mutation() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN RAISE EXCEPTION 'ticket_events is append-only' USING ERRCODE = '55000'; END; \$\$");
            DB::unprepared('CREATE TRIGGER ticket_events_no_update BEFORE UPDATE OR DELETE ON public.ticket_events FOR EACH ROW EXECUTE FUNCTION public.prevent_ticket_event_mutation()');
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();
        if ($driver === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS tickets_immutable_fields');
            DB::unprepared('DROP TRIGGER IF EXISTS ticket_events_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS ticket_events_no_delete');
        } elseif ($driver === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS tickets_immutable_fields ON public.tickets');
            DB::unprepared('DROP TRIGGER IF EXISTS ticket_events_no_update ON public.ticket_events');
            DB::unprepared('DROP FUNCTION IF EXISTS public.prevent_ticket_submission_mutation()');
            DB::unprepared('DROP FUNCTION IF EXISTS public.prevent_ticket_event_mutation()');
        }

        Schema::dropIfExists('ticket_events');
        Schema::dropIfExists('tickets');
    }
};
