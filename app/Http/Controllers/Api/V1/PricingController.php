<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Board;
use Carbon\Carbon;
use Illuminate\Http\Request;

class PricingController extends Controller
{
    /**
     * POST /api/v1/pricing/estimate (publik)
     * Body JSON: { "items": [{ "board_id": 1, "tanggal_mulai": "YYYY-MM-DD", "tanggal_selesai": "YYYY-MM-DD" }] }
     * Menghitung rincian biaya sewa per board + grand total, tanpa membuat transaksi.
     */
    public function estimate(Request $request)
    {
        $request->validate([
            'items' => 'required|array|min:1',
            'items.*.board_id' => 'required|exists:boards,id',
            'items.*.tanggal_mulai' => 'required|date',
            'items.*.tanggal_selesai' => 'required|date|after_or_equal:items.*.tanggal_mulai',
        ]);

        $items = [];
        $grandTotal = 0;

        foreach ($request->items as $row) {
            $board = Board::with('lokasi')->findOrFail($row['board_id']);
            $start = Carbon::parse($row['tanggal_mulai']);
            $end = Carbon::parse($row['tanggal_selesai']);
            $days = $start->diffInDays($end) + 1;
            $subtotal = $days * (float) $board->harga;
            $grandTotal += $subtotal;

            $conflicts = BoardController::overlappingBookingsStatic(
                $board->id, $start->copy()->startOfDay(), $end->copy()->endOfDay()
            );

            $items[] = [
                'board_id' => $board->id,
                'board_name' => $board->name,
                'lokasi' => $board->lokasi?->nama,
                'tanggal_mulai' => $start->toDateString(),
                'tanggal_selesai' => $end->toDateString(),
                'hari' => $days,
                'harga_per_hari' => (float) $board->harga,
                'subtotal' => $subtotal,
                'available' => $conflicts->isEmpty(),
            ];
        }

        return response()->json([
            'success' => true,
            'data' => ['items' => $items, 'grand_total' => $grandTotal],
        ]);
    }
}
