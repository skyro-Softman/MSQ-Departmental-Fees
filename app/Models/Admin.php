<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class Admin extends Authenticatable
{
    use Notifiable;

    protected $fillable = ['body_id', 'name', 'email', 'password', 'role', 'is_active'];

    /** New instances are active until someone deactivates them (matches the database default). */
    protected $attributes = ['is_active' => true];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function isSuper(): bool
    {
        return $this->role === 'super';
    }

    public function body()
    {
        return $this->belongsTo(Body::class);
    }
}
