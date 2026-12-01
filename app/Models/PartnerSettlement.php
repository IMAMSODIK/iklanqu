<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PartnerSettlement extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $casts = [
        'total_board_price' => 'decimal:2',
        'total_web_price' => 'decimal:2',
        'nominal_bayar' => 'decimal:2',
        'tanggal_tagih' => 'date',
        'jatuh_tempo' => 'date',
        'transfer_at' => 'date',
        'dikirim_at' => 'datetime',
        'dibayar_at' => 'datetime',
    ];

    public function partner()
    {
        return $this->belongsTo(Partner::class);
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'diverifikasi_oleh');
    }

    public function isTerlambat(): bool
    {
        if (! $this->jatuh_tempo) {
            return false;
        }
        if (in_array($this->status, ['dibayar', 'dibatalkan'], true)) {
            return false;
        }

        return now()->startOfDay()->greaterThan($this->jatuh_tempo->copy()->startOfDay());
    }

    public function jumlahTerlambatHari(): int
    {
        if (! $this->isTerlambat()) {
            return 0;
        }

        return (int) now()->startOfDay()->diffInDays($this->jatuh_tempo->copy()->startOfDay());
    }
}
