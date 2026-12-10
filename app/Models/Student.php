<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class Student extends Authenticatable
{
    use Notifiable;

    protected $fillable = [
        'reg_no', 'full_name', 'level', 'phone', 'email',
        'password', 'activated_at', 'is_active',
    ];

    /** New instances are active until someone deactivates them (matches the database default). */
    protected $attributes = ['is_active' => true];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'activated_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /** Upper-case and strip all whitespace so "cst/nd/26/0001 " matches "CST/ND/26/0001". */
    public static function normalizeRegNo(?string $value): string
    {
        return strtoupper(preg_replace('/\s+/', '', (string) $value));
    }

    public function isActivated(): bool
    {
        return $this->activated_at !== null;
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }
}
