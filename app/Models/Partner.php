<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Partner extends Model
{
    use HasFactory, SoftDeletes;

    protected $guarded = ['id'];

    protected $hidden = ['api_key_hash', 'hmac_secret_enc'];

    protected $casts = [
        'allow_declare_paid' => 'boolean',
        'allow_ip' => 'array',
        'daily_amount_limit' => 'decimal:2',
        'last_used_at' => 'datetime',
    ];

    public function scopeAktif($query)
    {
        return $query->where('status', 'aktif');
    }

    public function isAktif(): bool
    {
        return $this->status === 'aktif';
    }

    public function bolehKlaimLunas(): bool
    {
        return (bool) $this->allow_declare_paid;
    }

    public function settlements()
    {
        return $this->hasMany(PartnerSettlement::class);
    }

    public function campaigns()
    {
        return $this->hasMany(KampanyeIklan::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function webhookDeliveries()
    {
        return $this->hasMany(PartnerWebhookDelivery::class);
    }

    public function revealSecret(): string
    {
        return decrypt($this->hmac_secret_enc);
    }
}
