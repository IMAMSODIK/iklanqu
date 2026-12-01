<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Board;
use App\Models\KampanyeIklan;
use App\Models\LokasiKampanyeIklan;
use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class KampanyeController extends Controller
{
    public function index(Request $request)
    {
        $perPage = max(1, min((int) $request->get('per_page', 15), 100));
        $campaigns = KampanyeIklan::with(['lokasiKampanyeIklans.lokasi', 'payments', 'boards'])
            ->where('user_id', $request->user()->id)
            ->when($request->status, fn ($q) => $q->where('payment_status', $request->status))
            ->when($request->source, fn ($q) => $q->where('source', $request->source))
            ->latest()->paginate($perPage);
        $campaigns->getCollection()->transform(fn ($c) => $this->shape($c));
        return response()->json(['success' => true, 'data' => $campaigns->items(),
            'meta' => ['current_page' => $campaigns->currentPage(), 'per_page' => $campaigns->perPage(), 'total' => $campaigns->total(), 'last_page' => $campaigns->lastPage()]]);
    }

    public function show(Request $request, $id)
    {
        $c = KampanyeIklan::with(['lokasiKampanyeIklans.lokasi', 'payments', 'boards.lokasi'])
            ->where('user_id', $request->user()->id)->find($id);
        if (! $c) return response()->json(['success' => false, 'message' => 'Iklan tidak ditemukan'], 404);
        return response()->json(['success' => true, 'data' => $this->shape($c, true)]);
    }

    public function store(Request $request)
    {
        // channels: ["board"] default | ["web"] saja | ["board","web"] bundle.
        // web_price: harga tayang di web partner (ditentukan aplikasi partner).
        // partner_ref: ID iklan di sisi partner (opsional, untuk pencocokan).
        $channels = $request->input('channels', ['board']);
        if (is_string($channels)) $channels = json_decode($channels, true) ?: ['board'];
        if (! is_array($channels)) $channels = ['board'];
        $channels = array_values(array_unique(array_intersect($channels, ['board', 'web'])));
        if (empty($channels)) {
            return response()->json(['success' => false, 'message' => 'channels harus berisi board dan/atau web'], 422);
        }
        $withBoard = in_array('board', $channels);
        $withWeb = in_array('web', $channels);

        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'media' => 'nullable|file|mimes:jpg,jpeg,png,mp4,mov,avi|max:40960',
            'boards' => $withBoard ? 'required' : 'nullable',
            'web_price' => $withWeb ? 'required|numeric|min:1' : 'nullable|numeric|min:0',
            'partner_ref' => 'nullable|string|max:255',
        ]);
        $boards = $request->input('boards', []);
        if ($withBoard) {
            if (is_string($boards)) $boards = json_decode($boards, true);
            if (! is_array($boards) || count($boards) < 1) {
                return response()->json(['success' => false, 'message' => 'Board belum dipilih / format boards salah'], 422);
            }
        } else {
            $boards = [];
        }
        $webPrice = $withWeb ? (float) $request->web_price : 0;
        DB::beginTransaction();
        try {
            $mediaPath = null;
            if ($request->hasFile('media')) {
                $file = $request->file('media');
                $fn = time() . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', $file->getClientOriginalName());
                $mediaPath = $file->storeAs('campaigns', $fn, 'public');
            }
            $campaign = KampanyeIklan::create([
                'user_id' => $request->user()->id, 'name' => $request->name,
                'description' => $request->description, 'media' => $mediaPath,
                'channels' => implode(',', $channels), 'web_price' => $webPrice,
                'board_price' => 0, 'total_price' => $webPrice,
                'partner_ref' => $request->partner_ref,
                'payment_status' => 'pending', 'is_active' => false,
            ]);
            $boardTotal = 0;
            foreach ($boards as $i => $row) {
                if (empty($row['board_id']) || empty($row['tanggal_mulai']) || empty($row['tanggal_selesai'])) {
                    throw new \Exception('Setiap item boards wajib berisi board_id, tanggal_mulai, tanggal_selesai');
                }
                $board = Board::where('status', 1)->findOrFail($row['board_id']);
                $start = Carbon::parse($row['tanggal_mulai']);
                $end = Carbon::parse($row['tanggal_selesai']);
                if ($end->lt($start)) throw new \Exception('tanggal_selesai harus >= tanggal_mulai');
                $conf = BoardController::overlappingBookingsStatic($board->id, $start->copy()->startOfDay(), $end->copy()->endOfDay());
                if ($conf->isNotEmpty()) throw new \Exception("Board {$board->name} sudah dibooking {$start->toDateString()} - {$end->toDateString()}");
                $days = $start->diffInDays($end) + 1;
                $boardTotal += $days * (float) $board->harga;
                LokasiKampanyeIklan::create(['kampanye_iklan_id' => $campaign->id, 'lokasi_id' => $board->lokasi_id, 'tanggal_mulai' => $start->toDateString(), 'tanggal_selesai' => $end->toDateString()]);
                DB::table('board_kampanye_iklans')->insert(['board_id' => $board->id, 'kampanye_iklan_id' => $campaign->id, 'start_at' => $start->copy()->startOfDay(), 'end_at' => $end->copy()->endOfDay(), 'urutan' => $i, 'created_at' => now(), 'updated_at' => now()]);
            }
            // grand_total = board_total + web_price (harga web dari aplikasi partner).
            $grandTotal = $boardTotal + $webPrice;
            $campaign->update(['board_price' => $boardTotal, 'total_price' => $grandTotal]);
            $payment = Payment::create(['kampanye_iklan_id' => $campaign->id, 'invoice_number' => 'INV-' . strtoupper(Str::random(10)), 'amount' => $grandTotal, 'status' => 'pending']);
            $snapToken = null;
            try {
                \Midtrans\Config::$serverKey = config('midtrans.server_key');
                \Midtrans\Config::$isProduction = config('midtrans.is_production');
                \Midtrans\Config::$isSanitized = true;
                \Midtrans\Config::$is3ds = true;
                if (config('midtrans.notification_url')) {
                    \Midtrans\Config::$appendNotifUrl = config('midtrans.notification_url');
                }
                $snapToken = \Midtrans\Snap::getSnapToken(['transaction_details' => ['order_id' => $payment->invoice_number, 'gross_amount' => (int) $payment->amount], 'customer_details' => ['first_name' => $request->user()->name, 'email' => $request->user()->email]]);
                $payment->update(['snap_token' => $snapToken]);
            } catch (\Throwable $e) { report($e); }
            DB::commit();
            return response()->json(['success' => true, 'message' => 'Iklan berhasil dibuat, silakan lanjutkan pembayaran',
                'data' => ['campaign' => $this->shape($campaign->fresh(['lokasiKampanyeIklans.lokasi', 'payments', 'boards'])), 'payment' => ['invoice_number' => $payment->invoice_number, 'amount' => (float) $payment->amount, 'status' => $payment->status, 'snap_token' => $snapToken]]], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function verificationStatus(Request $request, $id)
    {
        $c = KampanyeIklan::where('user_id', $request->user()->id)->find($id);
        if (! $c) return response()->json(['success' => false, 'message' => 'Iklan tidak ditemukan'], 404);
        $status = $c->is_active ? 'tayang' : ($c->payment_status === 'paid' ? 'menunggu_verifikasi_admin' : ($c->payment_status === 'failed' ? 'pembayaran_gagal' : 'menunggu_pembayaran'));
        return response()->json(['success' => true, 'data' => ['campaign_id' => $c->id, 'name' => $c->name, 'payment_status' => $c->payment_status, 'is_active' => (bool) $c->is_active, 'verification_status' => $status,
            'timeline' => [['step' => 'iklan_dibuat', 'done' => true, 'at' => $c->created_at], ['step' => 'pembayaran', 'done' => $c->payment_status === 'paid', 'at' => $c->paid_at], ['step' => 'verifikasi_admin', 'done' => (bool) $c->is_active, 'at' => $c->is_active ? $c->updated_at : null]]]]);
    }

    public function stats(Request $request, $id)
    {
        $c = KampanyeIklan::where('user_id', $request->user()->id)->find($id);
        if (! $c) return response()->json(['success' => false, 'message' => 'Iklan tidak ditemukan'], 404);
        $agg = $c->impresions()->selectRaw('COALESCE(SUM(play_count),0) as play_count, COALESCE(SUM(people_count),0) as people_count')->first();
        $play = (int) ($agg->play_count ?? 0); $people = (int) ($agg->people_count ?? 0);
        return response()->json(['success' => true, 'data' => ['campaign_id' => $c->id, 'play_count' => $play, 'people_count' => $people, 'impression' => $play + $people]]);
    }

    private function shape(KampanyeIklan $c, bool $detail = false): array
    {
        $out = ['id' => $c->id, 'name' => $c->name, 'description' => $c->description, 'media' => $c->media,
            'media_url' => $c->media ? url('storage/' . $c->media) : null,
            'channels' => $c->channels ? explode(',', $c->channels) : ['board'],
            'board_price' => (float) ($c->board_price ?? 0),
            'web_price' => (float) ($c->web_price ?? 0),
            'total_price' => (float) $c->total_price,
            'grand_total' => (float) $c->total_price, // alias: board_price + web_price
            'partner_ref' => $c->partner_ref,
            'payment_status' => $c->payment_status,
            'payment_method' => $c->payment_method, 'paid_at' => $c->paid_at,
            'is_active' => (bool) $c->is_active,
            'verification_status' => $c->is_active ? 'tayang' : ($c->payment_status === 'paid' ? 'menunggu_verifikasi_admin' : ($c->payment_status === 'failed' ? 'pembayaran_gagal' : 'menunggu_pembayaran')),
            'created_at' => $c->created_at];
        $out['schedules'] = ($c->lokasiKampanyeIklans ?? collect())->map(fn ($s) => ['lokasi_id' => $s->lokasi_id, 'lokasi_nama' => $s->lokasi?->nama, 'tanggal_mulai' => $s->tanggal_mulai, 'tanggal_selesai' => $s->tanggal_selesai])->values();
        $out['boards'] = ($c->boards ?? collect())->map(fn ($b) => ['id' => $b->id, 'name' => $b->name, 'kode' => $b->kode, 'lokasi' => $b->lokasi?->nama, 'start_at' => $b->pivot?->start_at, 'end_at' => $b->pivot?->end_at])->values();
        if ($c->relationLoaded('payments')) {
            $out['payments'] = $c->payments->map(fn ($p) => ['id' => $p->id, 'invoice_number' => $p->invoice_number, 'amount' => (float) $p->amount, 'status' => $p->status, 'paid_at' => $p->paid_at, 'created_at' => $p->created_at])->values();
        }
        return $out;
    }
}
