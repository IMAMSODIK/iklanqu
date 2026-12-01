<?php
namespace App\Http\Controllers\Partner\V1;
use App\Http\Controllers\Controller;
use App\Models\PartnerSettlement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Carbon\Carbon;
class SettlementController extends Controller
{
 protected function shape(PartnerSettlement $s): array
 {
  $due=$s->jatuh_tempo?Carbon::parse($s->jatuh_tempo->toDateString())->startOfDay():null;
  $late=0;
  if ($due&&!in_array($s->status,['dibayar','dibatalkan'],true)) $late=max(0,(int)now()->startOfDay()->diffInDays($due,false)*-1*-1*-1);
  $late=$s->isTerlambat()?$s->jumlahTerlambatHari():0;
  return ['invoice_number'=>$s->invoice_number,'periode'=>$s->periode,'jumlah_iklan'=>(int)$s->jumlah_iklan,'total_board_price'=>(float)$s->total_board_price,'total_web_price'=>(float)$s->total_web_price,'status'=>$s->status,'tanggal_tagih'=>$s->tanggal_tagih?->toDateString(),'jatuh_tempo'=>$s->jatuh_tempo?->toDateString(),'dibayar_at'=>$s->dibayar_at?->toIso8601String(),'bukti_bayar_url'=>$s->bukti_bayar_url,'jumlah_terlambat_hari'=>$late];
 }
 public function index(Request $request)
 {
  $p=$request->attributes->get('partner');
  $q=PartnerSettlement::where('partner_id',$p->id)->orderBy('periode','desc');
  if ($request->filled('periode')) $q->where('periode',$request->periode);
  $per=max(1,min((int)$request->get('per_page',15),100));
  $pg=$q->paginate($per);
  $pg->getCollection()->transform(fn($s)=>$this->shape($s));
  return response()->json(['success'=>true,'data'=>$pg->items(),'meta'=>['current_page'=>$pg->currentPage(),'per_page'=>$pg->perPage(),'total'=>$pg->total(),'last_page'=>$pg->lastPage()]]);
 }
 public function show(Request $request, $invoice)
 {
  $p=$request->attributes->get('partner');
  $invoice=urldecode($invoice);
  if (str_ends_with($invoice, '/bukti-bayar')) $invoice=substr($invoice,0,-12);
  $s=PartnerSettlement::where('partner_id',$p->id)->where('invoice_number',$invoice)->first();
  if (!$s) return response()->json(['success'=>false,'code'=>'not_found','message'=>'Faktur tidak ditemukan'],404);
  return response()->json(['success'=>true,'data'=>$this->shape($s)]);
 }
 public function buktiBayar(Request $request, $invoice)
 {
  $p=$request->attributes->get('partner');
  $invoice=urldecode($invoice);
  if (str_ends_with($invoice, '/bukti-bayar')) $invoice=substr($invoice,0,-12);
  $s=PartnerSettlement::where('partner_id',$p->id)->where('invoice_number',$invoice)->first();
  if (!$s) return response()->json(['success'=>false,'code'=>'not_found','message'=>'Faktur tidak ditemukan'],404);
  if ($s->status==='dibayar') return response()->json(['success'=>false,'code'=>'sudah_dibayar','message'=>'Faktur sudah dibayar'],409);
  try {
   $data=$request->validate(['bukti'=>'required|file|mimes:jpg,jpeg,png,pdf|max:5120','transfer_at'=>'required|date','bank_pengirim'=>'nullable|string|max:100','nominal'=>'required|numeric|min:1','catatan'=>'nullable|string|max:255']);
  } catch (ValidationException $e) { return response()->json(['success'=>false,'code'=>'validation_error','message'=>$e->getMessage(),'errors'=>$e->errors()],422); }
  if (Carbon::parse($data['transfer_at'])->isFuture()) return response()->json(['success'=>false,'code'=>'validation_error','message'=>'transfer_at tidak boleh masa depan'],422);
  if (abs(((float)$data['nominal'])-(float)$s->total_board_price)>0.001) return response()->json(['success'=>false,'code'=>'nominal_tidak_sesuai','message'=>'Nominal tidak sesuai','expected_total'=>(float)$s->total_board_price],422);
  $path=$request->file('bukti')->storeAs('settlements/'.$s->id,time().'_'.preg_replace('/[^A-Za-z0-9._-]/','_',$request->file('bukti')->getClientOriginalName()),'public');
  $s->update(['bukti_bayar_url'=>$path,'transfer_at'=>Carbon::parse($data['transfer_at'])->toDateString(),'bank_pengirim'=>$data['bank_pengirim']??null,'nominal_bayar'=>$data['nominal'],'catatan'=>isset($data['catatan'])?substr((string)$data['catatan'],0,2000):$s->catatan,'status'=>'menunggu_verifikasi_bayar']);
  return response()->json(['success'=>true,'message'=>'Bukti bayar diterima, menunggu verifikasi admin','data'=>$this->shape($s->fresh())]);
 }
 public function ping(Request $request)
 {
  $p=$request->attributes->get('partner');
  return response()->json(['success'=>true,'message'=>'Signature valid','data'=>['kode'=>$p->kode,'nama'=>$p->nama,'now'=>now()->toIso8601String()]]);
 }
}
