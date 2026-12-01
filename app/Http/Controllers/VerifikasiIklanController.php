<?php

namespace App\Http\Controllers;

use App\Models\KampanyeIklan;
use App\Services\Partner\PartnerWebhookDispatcher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VerifikasiIklanController extends Controller
{
    public function index()
    {
        try {
            $pendingCampaigns = KampanyeIklan::with('user')
                ->where('payment_status', 'paid')
                ->where('is_active', false)
                ->latest()
                ->get();

            $historyCampaigns = KampanyeIklan::with('user')
                ->where('is_active', true)
                ->latest()
                ->get();

            $data = [
                'pageTitle'        => 'Verifikasi Iklan',
                'pendingCampaigns' => $pendingCampaigns,
                'historyCampaigns' => $historyCampaigns,
                'pendingCount'     => $pendingCampaigns->count(),
            ];

            return view('verifikasi.index', $data);
        } catch (\Exception $e) {

            return redirect()
                ->back()
                ->with('error', 'Terjadi kesalahan saat memuat data.');
        }
    }

    public function verifikasi(Request $request, $id)
    {
        try {

            $campaign = KampanyeIklan::findOrFail($id);

            // Iklan hanya boleh diverifikasi setelah lunas.
            if ($campaign->payment_status !== 'paid') {
                return response()->json([
                    'success' => false,
                    'message' => 'Iklan belum lunas (payment_status: ' . $campaign->payment_status . '). Verifikasi ditolak.'
                ], 422);
            }

            $campaign->update([
                'is_active' => true
            ]);

            if (($campaign->source ?? 'midtrans') === 'partner' && $campaign->partner_id) {
                $fresh = $campaign->fresh(['boards.lokasi', 'lokasiKampanyeIklans', 'partner']);
                $fire = function () use ($fresh) {
                    try {
                        app(PartnerWebhookDispatcher::class)->dispatchCampaignEvent($fresh->partner, $fresh, 'iklan.terverifikasi');
                    } catch (\Throwable $e) {
                        report($e);
                    }
                };
                if (DB::transactionLevel() > 0) {
                    DB::afterCommit($fire);
                } else {
                    $fire();
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Iklan berhasil diverifikasi'
            ]);
        } catch (\Exception $e) {

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan'
            ], 500);
        }
    }

    public function tolak(Request $request, $id)
    {
        $request->validate(['reason' => 'required|string|max:500']);

        $campaign = KampanyeIklan::findOrFail($id);

        if ($campaign->is_active) {
            return response()->json(['success' => false, 'message' => 'Iklan sudah tayang'], 422);
        }

        $campaign->update(['payment_status' => 'failed']);
        $payment = $campaign->payments()->latest()->first();
        if ($payment) {
            $payment->update(['status' => 'failed']);
        }

        if (($campaign->source ?? 'midtrans') === 'partner' && $campaign->partner_id) {
            $fresh = $campaign->fresh(['boards.lokasi', 'lokasiKampanyeIklans', 'partner']);
            $reason = (string) $request->input('reason');
            $fire = function () use ($fresh, $reason) {
                try {
                    app(PartnerWebhookDispatcher::class)->dispatchCampaignEvent($fresh->partner, $fresh, 'iklan.ditolak', $reason);
                } catch (\Throwable $e) {
                    report($e);
                }
            };
            if (DB::transactionLevel() > 0) {
                DB::afterCommit($fire);
            } else {
                $fire();
            }
        }

        return response()->json(['success' => true, 'message' => 'Iklan ditolak']);
    }
}
