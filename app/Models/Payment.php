<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    /** @use HasFactory<\Database\Factories\PaymentFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    protected $casts = [
        'paid_at' => 'datetime',
    ];

    public function campaign()
    {
        return $this->belongsTo(KampanyeIklan::class, 'kampanye_iklan_id');
    }

    public function partner()
    {
        return $this->belongsTo(Partner::class);
    }
}

