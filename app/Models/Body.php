<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Body extends Model
{
    protected $fillable = [
        'code', 'name', 'receipt_prefix', 'address', 'gateway_subaccount', 'last_receipt_no',
        'signatory_title', 'signatory_name', 'second_signatory_title', 'second_signatory_name',
    ];

    public function fees()
    {
        return $this->hasMany(Fee::class);
    }
}
