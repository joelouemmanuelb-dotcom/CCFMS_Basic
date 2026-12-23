<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE ticket_events DROP CONSTRAINT ticket_events_type_check');
            DB::statement("ALTER TABLE ticket_events ADD CONSTRAINT ticket_events_type_check CHECK (event_type IN ('customer_submitted','staff_encoded','status_changed','ticket_reopened','assignment_changed','department_changed','priority_changed','follow_up_created','resolution_report_submitted','resolution_report_revised','resolution_evidence_uploaded','resolution_verification_decided','routing_warning_reviewed','department_transfer_completed'))");
        }
    }

    public function down(): void
    {
        if (DB::table('ticket_events')->whereIn('event_type', ['routing_warning_reviewed', 'department_transfer_completed'])->exists()) {
            throw new RuntimeException('Routing warning and department transfer history cannot be removed by rollback.');
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE ticket_events DROP CONSTRAINT ticket_events_type_check');
            DB::statement("ALTER TABLE ticket_events ADD CONSTRAINT ticket_events_type_check CHECK (event_type IN ('customer_submitted','staff_encoded','status_changed','ticket_reopened','assignment_changed','department_changed','priority_changed','follow_up_created','resolution_report_submitted','resolution_report_revised','resolution_evidence_uploaded','resolution_verification_decided'))");
        }
    }
};
