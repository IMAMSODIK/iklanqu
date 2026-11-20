<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    /** GET /api/v1/payments — history pembayaran milik user login. */
    public function index(Request $request)
    {
        $perPage = max(1, min((int) $request->get('per_page', 15), 100));

        $payments = Payment::with(['campaign' => fn ($q) => $q->select('id', 'name', 'total_price', 'payment_status', 'is_active')])
            ->whereHas('campaign', fn ($q) => $q->where('user_id', $request->user()->id))
            ->when($request->status, fn ($q) => $q->where('status', $request->status))
            ->latest()
            ->paginate($perPage);

        $payments->getCollection()->transform(fn ($p) => [
            'id' => $p->id,
            'invoice_number' => $p->invoice_number,
            'amount' => (float) $p->amount,
            'status' => $p->status,
            'transaction_id' => $p->transaction_id,
            'paid_at' => $p->paid_at,
            'created_at' => $p->created_at,
            'campaign' => $p->campaign ? [
                'id' => $p->campaign->id,
                'name' => $p->campaign->name,
            ] : null,
        ]);

        return response()->json([
            'success' => true,
            'data' => $payments->items(),
            'meta' => [
                'current_page' => $payments->currentPage(),
                'per_page' => $payments->perPage(),
                'total' => $payments->total(),
                'last_page' => $payments->lastPage(),
            ],
        ]);
    }

    /** GET /api/v1/payments/{invoice} — detail pembayaran + snap token. */
    public function show(Request $request, $invoice)
    {
        $payment = Payment::with('campaign')
            ->where('invoice_number', $invoice)
            ->whereHas('campaign', fn ($q) => $q->where('user_id', $request->user()->id))
            ->first();

        if (! $payment) {
            return response()->json(['success' => false, 'message' => 'Pembayaran tidak ditemukan'], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $payment->id,
                'invoice_number' => $payment->invoice_number,
                'amount' => (float) $payment->amount,
                'status' => $payment->status,
                'snap_token' => $payment->snap_token,
                'transaction_id' => $payment->transaction_id,
                'paid_at' => $payment->paid_at,
                'created_at' => $payment->created_at,
                'campaign' => $payment->campaign ? [
                    'id' => $payment->campaign->id,
                    'name' => $payment->campaign->name,
                    'payment_status' => $payment->campaign->payment_status,
                    'is_active' => (bool) $payment->campaign->is_active,
                ] : null,
            ],
        ]);
    }

    /**
     * POST /api/v1/iklan/{id}/pay — generate snap token baru untuk campaign pending.
     */
    public function repay(Request $request, $id)
    {
        $payment = Payment::with('campaign')
            ->where('kampanye_iklan_id', $id)
            ->whereHas('campaign', fn ($q) => $q->where('user_id', $request->user()->id))
            ->latest()
            ->first();

        if (! $payment || ! $payment->campaign) {
            return response()->json(['success' => false, 'message' => 'Pembayaran tidak ditemukan'], 404);
        }

        if ($payment->campaign->payment_status === 'paid') {
            return response()->json(['success' => false, 'message' => 'Campaign sudah dibayar'], 422);
        }

        try {
            \Midtrans\Config::$serverKey = config('midtrans.server_key');
            \Midtrans\Config::$isProduction = config('midtrans.is_production');
            \Midtrans\Config::$isSanitized = true;
            \Midtrans\Config::$is3ds = true;
            if (config('midtrans.notification_url')) {
                \Midtrans\Config::$appendNotifUrl = config('midtrans.notification_url');
            }

            $snapToken = \Midtrans\Snap::getSnapToken([
                'transaction_details' => [
                    'order_id' => $payment->invoice_number,
                    'gross_amount' => (int) $payment->amount,
                ],
                'customer_details' => [
                    'first_name' => $request->user()->name,
                    'email' => $request->user()->email,
                ],
            ]);
            $payment->update(['snap_token' => $snapToken]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Gagal membuat snap token: ' . $e->getMessage()], 500);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'invoice_number' => $payment->invoice_number,
                'amount' => (float) $payment->amount,
                'snap_token' => $snapToken,
            ],
        ]);
    }
}
