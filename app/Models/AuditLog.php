<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Append-only. The application only ever calls record(). */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['admin_id', 'action', 'details', 'ip_address'];

    protected function casts(): array
    {
        return ['details' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Audit log entries cannot be edited.'));
        static::deleting(fn () => throw new \LogicException('Audit log entries cannot be deleted.'));
    }

    public function admin()
    {
        return $this->belongsTo(Admin::class);
    }

    public static function record(string $action, array $details = [], ?int $adminId = null): self
    {
        return static::create([
            'admin_id' => $adminId ?? auth('admin')->id(),
            'action' => $action,
            'details' => $details ?: null,
            'ip_address' => request()?->ip(),
        ]);
    }
}
