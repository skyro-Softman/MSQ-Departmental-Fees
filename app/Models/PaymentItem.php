<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentItem extends Model
{
    protected $fillable = ['payment_id', 'fee_id', 'body_id', 'amount_kobo', 'paid_key'];

    /**
     * Body scoping (BR-08). Every admin-facing payment or report query goes through this:
     * a super admin sees everything, a body admin only their own body's lines.
     * Reports must query items, not payments: one payment can span several bodies and
     * its total would leak the other bodies' amounts.
     */
    public function scopeVisibleTo($query, Admin $admin)
    {
        if ($admin->isSuper()) {
            return $query;
        }

        return $admin->body_id
            ? $query->where($query->getModel()->getTable().'.body_id', $admin->body_id)
            : $query->whereRaw('1 = 0');
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }

    public function fee()
    {
        return $this->belongsTo(Fee::class);
    }

    public function body()
    {
        return $this->belongsTo(Body::class);
    }

    public function receipt()
    {
        return $this->hasOne(Receipt::class);
    }
}
