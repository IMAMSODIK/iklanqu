<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\KampanyeIklan;
use App\Models\Partner;
use App\Models\PartnerSettlement;
use App\Services\Partner\PartnerSignature;
use App\Services\Partner\PartnerWebhookDispatcher;
use App\Services\Partner\SettlementPdf;
use App\Services\Partner\SettlementService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
class PartnerAdminController extends Controller
{
 public function partners()
 {
  return view('partner.index',['pageTitle'=>'Partner','partners'=>Partner::withCount(['campaigns','settlements'])->orderBy('id','desc')->get()]);
 }
 public function storePartner(Request $request)
 {
  $d=$request->validate(['nama'=>'required|string|max:150','kode'=>'required|string|max:50|unique:partners,kode','email_kontak'=>'nullable|email|max:150','callback_url'=>'nullable|url|max:255','allow_declare_paid'=>'nullable|boolean','allow_ip'=>'nullable|string','daily_amount_limit'=>'nullable|numeric|min:0']);
  [$key,$secret]=PartnerSignature::createCredentials();
  $allowIp=array_values(array_filter(array_map(fn($v)=>trim($v),preg_split('/[\n,]+/',(string)($d['allow_ip']??'')))));
  $p=Partner::create(['kode'=>$d['kode'],'nama'=>$d['nama'],'email_kontak'=>$d['email_kontak']??null,'api_key_prefix'=>substr($key,0,16),'api_key_hash'=>PartnerSignature::hashApiKey($key),'hmac_secret_enc'=>encrypt($secret),'callback_url'=>$d['callback_url']??null,'allow_declare_paid'=>(bool)($d['allow_declare_paid']??false),'allow_ip'=>$allowIp,'daily_amount_limit'=>$d['daily_amount_limit']??null,'status'=>'aktif']);
  return response()->json(['status'=>true,'message'=>'Partner dibuat','data'=>['id'=>$p->id,'kode'=>$p->kode,'api_key'=>$key,'hmac_secret'=>$secret]]);
 }
 public function updatePartner(Request $request)
 {
  $d=$request->validate(['id'=>'required|exists:partners,id','nama'=>'required|string|max:150','email_kontak'=>'nullable|email|max:150','callback_url'=>'nullable|url|max:255','allow_declare_paid'=>'nullable|boolean','allow_ip'=>'nullable|string','daily_amount_limit'=>'nullable|numeric|min:0','status'=>'required|in:aktif,nonaktif']);
  $p=Partner::findOrFail($d['id']);
  $allowIp=array_values(array_filter(array_map(fn($v)=>trim($v),preg_split('/[\n,]+/',(string)($d['allow_ip']??'')))));
  $p->update(['nama'=>$d['nama'],'email_kontak'=>$d['email_kontak']??null,'callback_url'=>$d['callback_url']??null,'allow_declare_paid'=>(bool)($d['allow_declare_paid']??false),'allow_ip'=>$allowIp,'daily_amount_limit'=>$d['daily_amount_limit']??null,'status'=>$d['status']]);
  return response()->json(['status'=>true,'message'=>'Partner diperbarui']);
 }
 public function togglePartner(Request $request)
 {
  $d=$request->validate(['id'=>'required|exists:partners,id']);
  $p=Partner::findOrFail($d['id']);
  $p->update(['status'=>$p->status==='aktif'?'nonaktif':'aktif']);
  return response()->json(['status'=>true,'message'=>'Status partner: '.$p->status]);
 }
 public function rotatePartner(Request $request)
 {
  $d=$request->validate(['id'=>'required|exists:partners,id','mode'=>'required|in:key,secret,all']);
  $p=Partner::findOrFail($d['id']);
  $out=['id'=>$p->id];
  if (in_array($d['mode'],['key','all'],true)) { $key='pk_'.Str::random(40); $p->api_key_prefix=substr($key,0,16); $p->api_key_hash=PartnerSignature::hashApiKey($key); $out['api_key']=$key; }
  if (in_array($d['mode'],['secret','all'],true)) { $secret=Str::random(64); $p->hmac_secret_enc=encrypt($secret); $out['hmac_secret']=$secret; }
  $p->save();
  return response()->json(['status'=>true,'message'=>'Kredensial dirotasi (tampil sekali)','data'=>$out]);
 }
 public function settlements(Request $request)
 {
  $q=PartnerSettlement::with('partner')->orderBy('periode','desc');
  if ($request->filled('partner_id')) $q->where('partner_id',$request->partner_id);
  if ($request->filled('periode')) $q->where('periode',$request->periode);
  if ($request->filled('status')) $q->where('status',$request->status);
  $items=$q->paginate(20)->withQueryString();
  return view('partner.settlements',['pageTitle'=>'Settlement Partner','items'=>$items,'partners'=>Partner::orderBy('kode')->get(),'filter'=>['partner_id'=>$request->partner_id,'periode'=>$request->periode,'status'=>$request->status]]);
 }
 public function settlementDetail($id)
 {
  $s=PartnerSettlement::with('partner')->findOrFail($id);
  [$st,$en]=app(SettlementService::class)->periodRange($s->periode);
  $campaigns=KampanyeIklan::with(['user','boards'])->where('partner_id',$s->partner_id)->where('source','partner')->where('payment_status','paid')->whereBetween('partner_paid_at',[$st,$en])->get();
  return view('partner.settlement_detail',['pageTitle'=>'Detail '.$s->invoice_number,'settlement'=>$s,'campaigns'=>$campaigns]);
 }
 public function settlementPdf($id)
 {
  $s=PartnerSettlement::with('partner')->findOrFail($id);
  return response(SettlementPdf::render($s),200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="'.($s->invoice_number??'faktur').'.pdf"']);
 }
 public function settlementCsv(Request $request)
 {
  $q=PartnerSettlement::with('partner')->orderBy('periode','desc');
  if ($request->filled('partner_id')) $q->where('partner_id',$request->partner_id);
  if ($request->filled('periode')) $q->where('periode',$request->periode);
  $rows=$q->get();
  $csv="invoice_number,partner,periode,jumlah_iklan,total_board_price,total_web_price,status,tanggal_tagih,jatuh_tempo\n";
  foreach ($rows as $s) $csv.='"'.$s->invoice_number.'","'.$s->partner->kode.'","'.$s->periode.'",'.$s->jumlah_iklan.','.$s->total_board_price.','.$s->total_web_price.',"'.$s->status.'","'.$s->tanggal_tagih?->toDateString().'","'.$s->jatuh_tempo?->toDateString().'"'."\n";
  return response($csv,200,['Content-Type'=>'text/csv','Content-Disposition'=>'attachment; filename="settlements.csv"']);
 }
 public function settlementResend($id)
 {
  $s=PartnerSettlement::with('partner')->findOrFail($id);
  app(SettlementService::class)->bill($s);
  return response()->json(['status'=>true,'message'=>'Faktur dikirim ulang','data'=>['status'=>$s->fresh()->status]]);
 }
 public function settlementGenerate(Request $request, SettlementService $svc)
 {
  $d=$request->validate(['periode'=>'nullable|regex:/^\d{4}-(0[1-9]|1[0-2])$/','partner'=>'nullable|string']);
  $res=$svc->generate($d['periode']??null,$d['partner']??null,false);
  return response()->json(['status'=>true,'message'=>'Settlement dijalankan','data'=>$res]);
 }
 public function verifySettlement(Request $request, $id)
 {
  $d=$request->validate(['action'=>'required|in:lunas,tolak','catatan'=>'nullable|string|max:2000']);
  $s=PartnerSettlement::with('partner')->findOrFail($id);
  if ($d['action']==='lunas') {
   $s->update(['status'=>'dibayar','dibayar_at'=>now(),'diverifikasi_oleh'=>$request->user()->id,'catatan'=>$d['catatan']??$s->catatan]);
   try { app(PartnerWebhookDispatcher::class)->dispatchSettlementEvent($s->partner,$s->fresh(),'settlement.dibayar'); } catch (\Throwable $e) { report($e); }
   return response()->json(['status'=>true,'message'=>'Settlement ditandai lunas']);
  }
  $s->update(['status'=>'ditagih','catatan'=>($s->catatan? $s->catatan."\n":'').'Bukti ditolak: '.($d['catatan']??'-')]);
  return response()->json(['status'=>true,'message'=>'Bukti bayar ditolak']);
 }
}
