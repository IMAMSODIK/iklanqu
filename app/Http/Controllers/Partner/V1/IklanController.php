<?php
namespace App\Http\Controllers\Partner\V1;
use App\Http\Controllers\Controller;
use App\Models\KampanyeIklan;
use App\Services\Partner\PartnerIklanService;
use App\Services\Partner\PartnerWebhookDispatcher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
class IklanController extends Controller
{
 public function __construct(protected PartnerIklanService $svc, protected PartnerWebhookDispatcher $webhooks) {}
 protected function err(ValidationException $e, int $fallback=422)
 {
  $extra=json_decode((string)$e->errorBag,true);
  $status=(int)($e->status??$fallback);
  return response()->json(['success'=>false,'code'=>is_array($extra)&&isset($extra['code'])?$extra['code']:'validation_error','message'=>$e->getMessage(),'errors'=>$e->errors()]+(is_array($extra)?$extra:[]),$status);
 }
 protected function shape(KampanyeIklan $c): array
 {
  $c->loadMissing(['lokasiKampanyeIklans.lokasi','payments','boards.lokasi']);
  $pay=$c->payments->sortByDesc('id')->first();
  $first=$c->lokasiKampanyeIklans->first();
  return ['id'=>$c->id,'partner_ref'=>$c->partner_ref,'name'=>$c->name,'description'=>$c->description,'channels'=>$c->channels?explode(',',$c->channels):['board'],'board_price'=>(float)($c->board_price??0),'web_price'=>(float)($c->web_price??0),'total_price'=>(float)$c->total_price,'payment_status'=>$c->payment_status,'payment_channel'=>$pay?->channel ?? ($c->source==='partner'?'partner':'midtrans'),'paid_at'=>$c->partner_paid_at?->toIso8601String() ?? $c->paid_at?->toIso8601String(),'is_active'=>(bool)$c->is_active,'verification_status'=>$c->verificationLabel(),'partner_paid_at'=>$c->partner_paid_at?->toIso8601String(),'partner_cancelled_at'=>$c->partner_cancelled_at?->toIso8601String(),'tanggal_mulai'=>$first?->tanggal_mulai,'tanggal_selesai'=>$first?->tanggal_selesai,'boards'=>$c->boards->map(fn($b)=>['id'=>$b->id,'name'=>$b->name])->values()->all(),'updated_at'=>$c->updated_at?->toIso8601String()];
 }
 public function store(Request $request)
 {
  $partner=$request->attributes->get('partner');
  $input=$request->all();
  $files=$request->allFiles();
  try {
   $n=$this->svc->normalizeInput($input);
   $media=$request->file('media');
   $res=$this->svc->createPrepaid($partner,$n,$media,['ip'=>$request->ip(),'user_agent'=>(string)$request->userAgent()]);
   $c=$res['campaign']; $p=$res['payment'];
   $periode=$c->partner_paid_at?->format('Y-m');
   if (!$res['replayed']) { $ev='iklan.dibuat'; $freshC=$c->fresh(['boards.lokasi','lokasiKampanyeIklans']); $freshP=$partner->fresh(); $fire=function() use ($freshP,$freshC,$ev) { try { app(PartnerWebhookDispatcher::class)->dispatchCampaignEvent($freshP,$freshC,$ev); } catch (\Throwable $e) { report($e); } }; if (DB::transactionLevel()>0) DB::afterCommit($fire); else $fire(); }
   return response()->json(['success'=>true,'message'=>'Iklan partner tercatat lunas, menunggu verifikasi admin','data'=>['campaign'=>$this->shape($c),'payment'=>['invoice_number'=>$p->invoice_number,'amount'=>(float)$p->amount,'status'=>$p->status,'snap_token'=>null],'settlement'=>['periode'=>$periode,'board_price_terutang'=>(float)($c->board_price??0)],'replayed'=>(bool)$res['replayed']]], $res['replayed']?200:201);
  } catch (ValidationException $e) { return $this->err($e); }
 }
 public function show(Request $request, $ref)
 {
  $partner=$request->attributes->get('partner');
  $c=KampanyeIklan::with(['lokasiKampanyeIklans.lokasi','payments','boards'])->where('partner_id',$partner->id)->where('partner_ref',$ref)->first();
  if (!$c) return response()->json(['success'=>false,'code'=>'not_found','message'=>'Iklan tidak ditemukan'],404);
  return response()->json(['success'=>true,'data'=>['campaign'=>$this->shape($c)]]);
 }
 public function cancel(Request $request, $ref)
 {
  $partner=$request->attributes->get('partner');
  $c=KampanyeIklan::with(['payments','boards'])->where('partner_id',$partner->id)->where('partner_ref',$ref)->first();
  if (!$c) return response()->json(['success'=>false,'code'=>'not_found','message'=>'Iklan tidak ditemukan'],404);
  try {
   $c=$this->svc->cancelPrepaid($partner,$c,(string)$request->input('reason'));
   $freshC2=$c->fresh(['boards.lokasi','lokasiKampanyeIklans']); $freshP2=$partner->fresh(); $fire2=function() use ($freshP2,$freshC2) { try { app(PartnerWebhookDispatcher::class)->dispatchCampaignEvent($freshP2,$freshC2,'iklan.dibatalkan'); } catch (\Throwable $e) { report($e); } }; if (DB::transactionLevel()>0) DB::afterCommit($fire2); else $fire2();
   return response()->json(['success'=>true,'message'=>'Iklan partner dibatalkan','data'=>['campaign'=>$this->shape($c)]]);
  } catch (ValidationException $e) { return $this->err($e); }
 }
}
