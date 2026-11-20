<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Board;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BoardController extends Controller
{
    /**
     * GET /api/v1/boards?lokasi_id=&q=&per_page=
     * Publik — katalog board/videotron + biaya sewa harian.
     */
    public function index(Request $request)
    {
        $perPage = max(1, min((int) $request->get('per_page', 15), 100));

        $boards = Board::query()
            ->where('status', 1)
            ->when($request->lokasi_id, fn ($q) => $q->where('lokasi_id', $request->lokasi_id))
            ->when($request->q, fn ($q) => $q->where(function ($w) use ($request) {
                $w->where('name', 'like', "%{$request->q}%")
                    ->orWhere('kode', 'like', "%{$request->q}%");
            }))
            ->with(['lokasi', 'photos'])
            ->orderBy('id', 'desc')
            ->paginate($perPage);

        $boards->getCollection()->transform(fn ($b) => $this->shape($b));

        return response()->json([
            'success' => true,
            'data' => $boards->items(),
            'meta' => [
                'current_page' => $boards->currentPage(),
                'per_page' => $boards->perPage(),
                'total' => $boards->total(),
                'last_page' => $boards->lastPage(),
            ],
        ]);
    }

    /** GET /api/v1/boards/{id} — detail board + jadwal booking aktif. */
    public function show($id)
    {
        $board = Board::with(['lokasi', 'photos'])->where('status', 1)->find($id);

        if (! $board) {
            return response()->json(['success' => false, 'message' => 'Board tidak ditemukan'], 404);
        }

        $data = $this->shape($board);
        $data['bookings'] = $this->paidBookings($board->id);

        return response()->json(['success' => true, 'data' => $data]);
    }

    /**
     * GET /api/v1/boards/{id}/availability?start_date=YYYY-MM-DD&end_date=YYYY-MM-DD
     * Cek apakah board tersedia (belum dibooking campaign berbayar) di rentang tanggal.
     */
    public function availability(Request $request, $id)
    {
        $request->validate([
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
        ]);

        $board = Board::where('status', 1)->find($id);
        if (! $board) {
            return response()->json(['success' => false, 'message' => 'Board tidak ditemukan'], 404);
        }

        $start = Carbon::parse($request->start_date)->startOfDay();
        $end = Carbon::parse($request->end_date)->endOfDay();

        $conflicts = $this->overlappingBookings($board->id, $start, $end);
        $days = Carbon::parse($request->start_date)->diffInDays(Carbon::parse($request->end_date)) + 1;

        return response()->json([
            'success' => true,
            'data' => [
                'board_id' => $board->id,
                'board_name' => $board->name,
                'available' => $conflicts->isEmpty(),
                'days' => $days,
                'harga_per_hari' => (float) $board->harga,
                'estimated_cost' => (float) $board->harga * $days,
                'conflicts' => $conflicts->values(),
            ],
        ]);
    }

    private function shape(Board $b): array
    {
        return [
            'id' => $b->id,
            'name' => $b->name,
            'kode' => $b->kode,
            'harga_per_hari' => (float) $b->harga,
            'price_per_day' => (float) $b->harga, // alias kompatibilitas
            'is_online' => $b->isPlayerOnline(),
            'player_state' => $b->playerState(),
            'lokasi' => $b->lokasi ? [
                'id' => $b->lokasi->id,
                'nama' => $b->lokasi->nama,
                'alamat' => $b->lokasi->alamat,
                'link_maps' => $b->lokasi->link_maps,
            ] : null,
            'photos' => $b->photos->map(fn ($p) => [
                'id' => $p->id,
                'url' => $p->file ? url('storage/' . $p->file) : null,
            ])->values(),
        ];
    }

    private function paidBookings(int $boardId)
    {
        return DB::table('board_kampanye_iklans as bki')
            ->join('kampanye_iklans as k', 'k.id', '=', 'bki.kampanye_iklan_id')
            ->where('bki.board_id', $boardId)
            ->where('k.payment_status', 'paid')
            ->where('bki.end_at', '>=', now())
            ->orderBy('bki.start_at')
            ->select('bki.start_at', 'bki.end_at')
            ->get();
    }

    public static function overlappingBookingsStatic(int $boardId, Carbon $start, Carbon $end)
    {
        return DB::table('board_kampanye_iklans as bki')
            ->join('kampanye_iklans as k', 'k.id', '=', 'bki.kampanye_iklan_id')
            ->where('bki.board_id', $boardId)
            ->where('k.payment_status', 'paid')
            ->where('bki.start_at', '<=', $end)
            ->where('bki.end_at', '>=', $start)
            ->select('bki.start_at', 'bki.end_at')
            ->get();
    }

    private function overlappingBookings(int $boardId, Carbon $start, Carbon $end)
    {
        return self::overlappingBookingsStatic($boardId, $start, $end);
    }
}
