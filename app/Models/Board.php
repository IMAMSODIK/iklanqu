<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Carbon\Carbon;

class Board extends Model
{
    /** @use HasFactory<\Database\Factories\BoardFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    protected $casts = [
        'last_seen_at' => 'datetime',
    ];

    protected $appends = ['price'];

    /** Batas heartbeat dianggap online (detik). Player kirim tiap 60 detik. */
    public const ONLINE_THRESHOLD_SEC = 150;

    protected static function booted()
    {
        static::creating(function ($board) {

            if (!$board->device_token) {
                $board->device_token = Str::random(64);
            }
        });
    }

    /** Alias: kode lama memakai ->price, kolom DB = harga. */
    public function getPriceAttribute()
    {
        return $this->attributes['harga'] ?? null;
    }

    public function setPriceAttribute($value)
    {
        $this->attributes['harga'] = $value;
    }

    public function photos()
    {
        return $this->hasMany(BoardPhoto::class);
    }

    public function lokasi()
    {
        return $this->belongsTo(Lokasi::class);
    }

    public function kampanyes()
    {
        return $this->belongsToMany(KampanyeIklan::class, 'board_kampanye_iklans')
            ->withPivot(['urutan', 'start_at', 'end_at']);
    }

    public function playlistItems()
    {
        return $this->hasMany(BoardKampanyeIklan::class);
    }

    /**
     * Status koneksi player: online jika heartbeat <= 150 detik lalu.
     * Mati dan tidak ada jaringan disamakan → offline.
     * Kembalikan: online | offline | never (belum pernah connect).
     */
    public function playerState(): string
    {
        if (!$this->last_seen_at) {
            return 'never';
        }
        // diff absolut: tangani beda timezone/server clock yang bikin negatif.
        $diff = Carbon::now()->diffInSeconds($this->last_seen_at, true);
        return $diff <= static::ONLINE_THRESHOLD_SEC ? 'online' : 'offline';
    }

    public function isPlayerOnline(): bool
    {
        return $this->playerState() === 'online';
    }

    public function lastSeenDiffForHumans(): ?string
    {
        if (!$this->last_seen_at) {
            return null;
        }
        return $this->last_seen_at->diffForHumans();
    }
}
