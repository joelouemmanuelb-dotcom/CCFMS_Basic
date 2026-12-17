<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'department_id', 'scope', 'granted_by', 'grant_reason', 'granted_at', 'status', 'revoked_by', 'revocation_reason', 'revoked_at', 'expires_at'])]
class CustomerRelationsPermissionGrant extends Model
{
    protected function casts(): array { return ['granted_at' => 'datetime', 'revoked_at' => 'datetime', 'expires_at' => 'immutable_datetime']; }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function grantor(): BelongsTo { return $this->belongsTo(User::class, 'granted_by'); }
    public function revoker(): BelongsTo { return $this->belongsTo(User::class, 'revoked_by'); }
    public function department(): BelongsTo { return $this->belongsTo(Department::class); }
}
