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
     * Body JSON: { "items": [{ "board_id": 1, "tanggal_mulai": "YYYY-MM-DD", "tanggal_selesai": "YYYY-MM-DD" }],
     *              "channels": ["board","web"] (default ["board"]),
     *              "web_price": 250000 (wajib > 0 bila channels berisi "web"; harga tayang di web partner) }
     * Rumus bundle: grand_total = board_total + web_price.
     * Tanpa membuat transaksi.
     */
    public function estimate(Request $request)
    {
        $channels = $request->input('channels', ['board']);
        if (is_string($channels)) $channels = json_decode($channels, true) ?: ['board'];
        if (! is_array($channels) || empty($channels)) $channels = ['board'];
        $channels = array_values(array_unique(array_intersect($channels, ['board', 'web'])));

        $request->validate([
            'items' => ($request->has('items') || in_array('board', $channels)) ? 'required|array|min:1' : 'nullable|array',
            'items.*.board_id' => 'required_with:items|exists:boards,id',
            'items.*.tanggal_mulai' => 'required_with:items|date',
            'items.*.tanggal_selesai' => 'required_with:items|date|after_or_equal:items.*.tanggal_mulai',
            'web_price' => in_array('web', $channels) ? 'required|numeric|min:1' : 'nullable|numeric|min:0',
        ]);

        if (empty($channels)) {
            return response()->json(['success' => false, 'message' => 'channels harus berisi board dan/atau web'], 422);
        }

        $items = [];
        $boardTotal = 0;

        foreach ((array) $request->items as $row) {
            $board = Board::with('lokasi')->findOrFail($row['board_id']);
            $start = Carbon::parse($row['tanggal_mulai']);
            $end = Carbon::parse($row['tanggal_selesai']);
            $days = $start->diffInDays($end) + 1;
            $subtotal = $days * (float) $board->harga;
            $boardTotal += $subtotal;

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

        $webPrice = in_array('web', $channels) ? (float) $request->web_price : 0;

        return response()->json([
            'success' => true,
            'data' => [
                'channels' => $channels,
                'items' => $items,
                'board_total' => $boardTotal,
                'web_price' => $webPrice,
                'grand_total' => $boardTotal + $webPrice,
            ],
        ]);
    }
}
