<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Receipt extends Model
{
    protected $fillable = [
        'payment_item_id', 'body_id', 'receipt_no', 'receipt_code',
        'verify_token', 'pdf_path', 'issued_at',
    ];

    protected function casts(): array
    {
        return ['issued_at' => 'datetime'];
    }

    public function scopeVisibleTo($query, Admin $admin)
    {
        if ($admin->isSuper()) {
            return $query;
        }

        return $admin->body_id
            ? $query->where($query->getModel()->getTable().'.body_id', $admin->body_id)
            : $query->whereRaw('1 = 0');
    }

    public function item()
    {
        return $this->belongsTo(PaymentItem::class, 'payment_item_id');
    }

    public function body()
    {
        return $this->belongsTo(Body::class);
    }
}
