<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('participant_one_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('participant_two_id')->constrained('users')->restrictOnDelete();
            $table->json('participant_one_snapshot');
            $table->json('participant_two_snapshot');
            $table->boolean('is_archived')->default(false);
            $table->boolean('is_restricted')->default(false);
            $table->foreignId('state_actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('state_reason')->nullable();
            $table->timestampTz('state_changed_at')->nullable();
            $table->timestampsTz();
            $table->unique(['participant_one_id', 'participant_two_id']);
            $table->index(['is_archived', 'is_restricted']);
        });

        Schema::create('conversation_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->restrictOnDelete();
            $table->foreignId('sender_id')->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->timestampsTz();
            $table->index(['conversation_id', 'created_at', 'id']);
            $table->unique(['conversation_id', 'id']);
            if (DB::getDriverName() === 'pgsql') $table->fullText('body');
        });

        Schema::create('conversation_reads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('last_read_message_id')->nullable();
            $table->timestampTz('read_at')->nullable();
            $table->timestampsTz();
            $table->unique(['conversation_id', 'user_id']);
            $table->foreign(['conversation_id', 'last_read_message_id'])->references(['conversation_id', 'id'])->on('conversation_messages')->restrictOnDelete();
        });

        Schema::create('conversation_oversight_reviews', function (Blueprint $table): void {
            $table->id();
            $table->string('action', 24)->default('review');
            $table->foreignId('conversation_id')->constrained()->restrictOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
            $table->text('reason');
            $table->timestampTz('reviewed_at');
            $table->index(['conversation_id', 'reviewed_at']);
            $table->index(['reviewer_id', 'reviewed_at']);
        });

        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            if (DB::getDriverName() === 'sqlite') {
                DB::unprepared("CREATE TRIGGER conversations_pair_insert BEFORE INSERT ON conversations WHEN NEW.participant_one_id >= NEW.participant_two_id BEGIN SELECT RAISE(ABORT, 'participant ids must be canonical'); END");
                DB::unprepared("CREATE TRIGGER conversations_pair_update BEFORE UPDATE OF participant_one_id, participant_two_id ON conversations WHEN NEW.participant_one_id >= NEW.participant_two_id BEGIN SELECT RAISE(ABORT, 'participant ids must be canonical'); END");
                foreach (['INSERT', 'UPDATE'] as $verb) DB::unprepared("CREATE TRIGGER oversight_action_{$verb} BEFORE {$verb} ON conversation_oversight_reviews WHEN NEW.action NOT IN ('review', 'archive', 'restrict') BEGIN SELECT RAISE(ABORT, 'invalid oversight action'); END");
                foreach (['conversation_messages', 'conversation_oversight_reviews'] as $table) {
                    DB::unprepared("CREATE TRIGGER {$table}_no_update BEFORE UPDATE ON {$table} BEGIN SELECT RAISE(ABORT, 'records are immutable'); END");
                    DB::unprepared("CREATE TRIGGER {$table}_no_delete BEFORE DELETE ON {$table} BEGIN SELECT RAISE(ABORT, 'records are preserved'); END");
                }
            } else {
                DB::statement('ALTER TABLE conversations ADD CONSTRAINT conversations_canonical_pair CHECK (participant_one_id < participant_two_id)');
                DB::statement("ALTER TABLE conversation_oversight_reviews ADD CONSTRAINT oversight_action_valid CHECK (action IN ('review', 'archive', 'restrict'))");
                DB::unprepared("CREATE OR REPLACE FUNCTION prevent_private_chat_mutation() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'records are immutable'; END; $$");
                DB::unprepared("CREATE OR REPLACE FUNCTION check_conversation_read_message() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN IF NEW.last_read_message_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM conversation_messages WHERE conversation_id = NEW.conversation_id AND id = NEW.last_read_message_id) THEN RAISE EXCEPTION 'read marker message must belong to conversation'; END IF; RETURN NEW; END; $$");
                foreach (['conversation_messages', 'conversation_oversight_reviews'] as $table) {
                    DB::unprepared("CREATE TRIGGER {$table}_no_update BEFORE UPDATE OR DELETE ON {$table} FOR EACH ROW EXECUTE FUNCTION prevent_private_chat_mutation()");
                }
                DB::unprepared("CREATE TRIGGER conversation_reads_message_insert BEFORE INSERT ON conversation_reads FOR EACH ROW EXECUTE FUNCTION check_conversation_read_message()");
                DB::unprepared("CREATE TRIGGER conversation_reads_message_update BEFORE UPDATE OF conversation_id, last_read_message_id ON conversation_reads FOR EACH ROW EXECUTE FUNCTION check_conversation_read_message()");
            }
            if (DB::getDriverName() === 'sqlite') {
                DB::unprepared("CREATE TRIGGER conversation_reads_message_insert BEFORE INSERT ON conversation_reads WHEN NEW.last_read_message_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM conversation_messages WHERE conversation_id = NEW.conversation_id AND id = NEW.last_read_message_id) BEGIN SELECT RAISE(ABORT, 'read marker message must belong to conversation'); END");
                DB::unprepared("CREATE TRIGGER conversation_reads_message_update BEFORE UPDATE OF conversation_id, last_read_message_id ON conversation_reads WHEN NEW.last_read_message_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM conversation_messages WHERE conversation_id = NEW.conversation_id AND id = NEW.last_read_message_id) BEGIN SELECT RAISE(ABORT, 'read marker message must belong to conversation'); END");
            }
        } else {
            throw new RuntimeException('Private chat immutability requires PostgreSQL or SQLite.');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            foreach (['conversations_pair_insert', 'conversations_pair_update', 'oversight_action_INSERT', 'oversight_action_UPDATE'] as $trigger) DB::unprepared("DROP TRIGGER IF EXISTS {$trigger}");
            foreach (['conversation_messages', 'conversation_oversight_reviews'] as $table) {
                DB::unprepared("DROP TRIGGER IF EXISTS {$table}_no_update");
                DB::unprepared("DROP TRIGGER IF EXISTS {$table}_no_delete");
            }
            DB::unprepared('DROP TRIGGER IF EXISTS conversation_reads_message_insert');
            DB::unprepared('DROP TRIGGER IF EXISTS conversation_reads_message_update');
        } elseif (DB::getDriverName() === 'pgsql') {
            foreach (['conversation_messages', 'conversation_oversight_reviews'] as $table) DB::unprepared("DROP TRIGGER IF EXISTS {$table}_no_update ON {$table}");
            DB::unprepared('DROP TRIGGER IF EXISTS conversation_reads_message_insert ON conversation_reads');
            DB::unprepared('DROP TRIGGER IF EXISTS conversation_reads_message_update ON conversation_reads');
            DB::unprepared('DROP FUNCTION IF EXISTS prevent_private_chat_mutation()');
            DB::unprepared('DROP FUNCTION IF EXISTS check_conversation_read_message()');
        }
        Schema::dropIfExists('conversation_oversight_reviews');
        Schema::dropIfExists('conversation_reads');
        Schema::dropIfExists('conversation_messages');
        Schema::dropIfExists('conversations');
    }
};
