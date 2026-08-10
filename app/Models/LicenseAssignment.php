<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LicenseAssignment extends Model
{
    protected $table = 'license_user';
    protected $fillable = ['license_id', 'user_id', 'status', 'activated_at', 'expires_at', 'revoked_at', 'assigned_by'];
    protected function casts(): array { return ['activated_at' => 'datetime', 'expires_at' => 'datetime', 'revoked_at' => 'datetime']; }
    public function license(): BelongsTo { return $this->belongsTo(License::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function assigner(): BelongsTo { return $this->belongsTo(User::class, 'assigned_by'); }
}
