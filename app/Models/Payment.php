<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    public const PENDING = 'pending';
    public const SUCCESSFUL = 'successful';
    public const FAILED = 'failed';
    public const ABANDONED = 'abandoned';

    protected $fillable = [
        'student_id', 'session_id', 'reference', 'fee_amount_kobo', 'gateway_charge_kobo',
        'total_kobo', 'status', 'pending_key', 'checkout_url', 'flag', 'paid_at',
    ];

    protected function casts(): array
    {
        return ['paid_at' => 'datetime'];
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function session()
    {
        return $this->belongsTo(AcademicSession::class, 'session_id');
    }

    public function items()
    {
        return $this->hasMany(PaymentItem::class);
    }
}
