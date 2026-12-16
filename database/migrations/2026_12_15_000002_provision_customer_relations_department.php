<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $matches = DB::table('departments')->whereRaw('LOWER(TRIM(name)) = ?', ['customer relations'])->get();
        if ($matches->count() > 1) {
            throw new RuntimeException('Customer Relations provisioning stopped: multiple departments have the normalized name Customer Relations. Resolve the duplicate departments manually.');
        }
        $customerRelations = $matches->first();
        $alreadyMarked = DB::table('departments')->where('is_customer_relations', true)->first();
        if ($alreadyMarked && (! $customerRelations || (int) $alreadyMarked->id !== (int) $customerRelations->id)) {
            throw new RuntimeException('Customer Relations provisioning stopped: a different department is already marked as canonical. Resolve the department identity manually.');
        }
        if ($customerRelations && ! $customerRelations->is_active) {
            throw new RuntimeException('Customer Relations provisioning stopped: the matching department is inactive. Activate it manually before retrying.');
        }
        if (! $customerRelations) {
            if (DB::table('departments')->whereRaw('LOWER(code) = ?', ['cr'])->exists()) {
                throw new RuntimeException('Customer Relations provisioning stopped: department code CR is already used by another department. Resolve the code conflict manually.');
            }
            $id = DB::table('departments')->insertGetId([
                'name' => 'Customer Relations', 'code' => 'CR', 'is_active' => true,
                'is_customer_relations' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $customerRelations = (object) ['id' => $id];
        } else {
            DB::table('departments')->where('id', $customerRelations->id)->update(['is_customer_relations' => true]);
        }

        // Reassign only CR users, the one role whose department is canonical by policy.
        DB::table('users')->where('role', 'cr')->update(['department_id' => $customerRelations->id]);
    }

    public function down(): void
    {
        // Preserve the provisioned department and historical CR assignments.
        DB::table('departments')->where('is_customer_relations', true)->update(['is_customer_relations' => false]);
    }
};
