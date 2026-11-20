<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Lokasi;
use Illuminate\Http\Request;

class LokasiController extends Controller
{
    /**
     * GET /api/v1/lokasi?q=&per_page=
     * Publik — katalog lokasi tayang.
     */
    public function index(Request $request)
    {
        $q = $request->get('q');
        $perPage = (int) $request->get('per_page', 15);
        $perPage = max(1, min($perPage, 100));

        $lokasi = Lokasi::query()
            ->where('status', 1)
            ->when($q, fn ($query) => $query->where(function ($w) use ($q) {
                $w->where('nama', 'like', "%{$q}%")
                    ->orWhere('alamat', 'like', "%{$q}%");
            }))
            ->withCount(['board as boards_count' => fn ($b) => $b->where('status', 1)])
            ->orderBy('nama')
            ->paginate($perPage);

        $lokasi->getCollection()->transform(fn ($l) => $this->shape($l));

        return response()->json([
            'success' => true,
            'data' => $lokasi->items(),
            'meta' => [
                'current_page' => $lokasi->currentPage(),
                'per_page' => $lokasi->perPage(),
                'total' => $lokasi->total(),
                'last_page' => $lokasi->lastPage(),
            ],
        ]);
    }

    /**
     * GET /api/v1/lokasi/{id}
     * Publik — detail lokasi + daftar board-nya.
     */
    public function show($id)
    {
        $lokasi = Lokasi::with(['board' => fn ($b) => $b->where('status', 1)->with('photos')])
            ->where('status', 1)
            ->find($id);

        if (! $lokasi) {
            return response()->json(['success' => false, 'message' => 'Lokasi tidak ditemukan'], 404);
        }

        $data = $this->shape($lokasi);
        $data['boards'] = $lokasi->board->map(fn ($b) => [
            'id' => $b->id,
            'name' => $b->name,
            'kode' => $b->kode,
            'harga_per_hari' => (float) $b->harga,
            'price_per_day' => (float) $b->harga, // alias kompatibilitas
            'is_online' => $b->isPlayerOnline(),
            'photos' => $b->photos->map(fn ($p) => [
                'id' => $p->id,
                'url' => $p->file ? url('storage/' . $p->file) : null,
            ])->values(),
        ])->values();

        return response()->json(['success' => true, 'data' => $data]);
    }

    private function shape(Lokasi $l): array
    {
        return [
            'id' => $l->id,
            'nama' => $l->nama,
            'alamat' => $l->alamat,
            'link_maps' => $l->link_maps,
            'gambar_url' => $l->gambar ? url('storage/' . $l->gambar) : null,
            'harga' => (float) $l->harga,
            'boards_count' => $l->boards_count ?? null,
        ];
    }
}
