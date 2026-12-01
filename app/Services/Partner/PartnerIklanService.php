<?php
namespace App\Services\Partner;
use App\Http\Controllers\Api\V1\BoardController as ApiBoardController;
use App\Models\Board;
use App\Models\KampanyeIklan;
use App\Models\LokasiKampanyeIklan;
use App\Models\Partner;
use App\Models\Payment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
class PartnerIklanService
{
 public const MAX_DURATION_DAYS = 90;
 public function normalizeInput(array $input): array
 {
  $channels = $input['channels'] ?? ['board'];
  if (is_string($channels)) { $d=json_decode($channels,true); $channels=is_array($d)?$d:[$channels]; }
  if (!is_array($channels)) $channels=['board'];
  $channels=array_values(array_unique(array_intersect($channels,['board','web'])));
  if (empty($channels)) throw ValidationException::withMessages(['channels'=>'channels harus berisi board dan/atau web']);
  $boards=$input['boards'] ?? [];
  if (is_string($boards)) { $d=json_decode($boards,true); $boards=is_array($d)?$d:[]; }
  if (!is_array($boards)) $boards=[];
  $advertiser=$input['advertiser'] ?? [];
  if (is_string($advertiser)) $advertiser=json_decode($advertiser,true) ?: [];
  $payment=$input['payment'] ?? [];
  if (is_string($payment)) $payment=json_decode($payment,true) ?: [];
  $metadata=$input['metadata'] ?? null;
  if (is_string($metadata)) $metadata=json_decode($metadata,true);
  return ['partner_ref'=>trim((string)($input['partner_ref']??'')),'name'=>trim((string)($input['name']??'')),'description'=>isset($input['description'])?(string)$input['description']:null,'channels'=>$channels,'boards'=>array_values($boards),'web_price'=>$input['web_price']??0,'media_url'=>isset($input['media_url'])?trim((string)$input['media_url']):null,'advertiser'=>is_array($advertiser)?$advertiser:[],'payment'=>is_array($payment)?$payment:[],'metadata'=>$metadata];
 }
 public function canonicalPayload(array $n, ?string $mediaHash=null): array
 {
  $boards=collect($n['boards']??[])->map(fn($r)=>['board_id'=>(int)($r['board_id']??0),'tanggal_mulai'=>(string)($r['tanggal_mulai']??''),'tanggal_selesai'=>(string)($r['tanggal_selesai']??'')])->sortBy('board_id')->values()->all();
  $a=$n['advertiser']??[];
  return ['partner_ref'=>$n['partner_ref'],'name'=>$n['name'],'description'=>$n['description'],'channels'=>collect($n['channels'])->sort()->values()->all(),'boards'=>$boards,'web_price'=>(float)($n['web_price']??0),'media_url'=>$n['media_url'],'media_hash'=>$mediaHash,'advertiser'=>['name'=>(string)($a['name']??''),'email'=>strtolower(trim((string)($a['email']??''))),'phone'=>(string)($a['phone']??''),'company'=>(string)($a['company']??'')],'payment'=>['status'=>(string)($n['payment']['status']??''),'amount'=>(float)($n['payment']['amount']??0),'paid_at'=>(string)($n['payment']['paid_at']??''),'method'=>(string)($n['payment']['method']??''),'reference'=>(string)($n['payment']['reference']??''),'proof_url'=>(string)($n['payment']['proof_url']??''),'note'=>(string)($n['payment']['note']??'')],'metadata'=>$n['metadata']];
 }
 public function validateBusiness(array $n): array
 {
  if ($n['partner_ref']===''||strlen($n['partner_ref'])>100) throw ValidationException::withMessages(['partner_ref'=>'partner_ref wajib, maks 100 karakter']);
  if ($n['name']===''||strlen($n['name'])>255) throw ValidationException::withMessages(['name'=>'name wajib, maks 255 karakter']);
  if ($n['description']!==null&&strlen($n['description'])>2000) throw ValidationException::withMessages(['description'=>'description maks 2000 karakter']);
  $withBoard=in_array('board',$n['channels'],true); $withWeb=in_array('web',$n['channels'],true);
  $webPrice=(float)($n['web_price']??0);
  if ($withWeb&&!($webPrice>=1)) { $e=ValidationException::withMessages(['web_price'=>'web_price wajib >= 1 bila channels memuat web']); $e->status=422; throw $e; }
  if (!$withWeb) $webPrice=0;
  $adv=$n['advertiser'];
  if (empty($adv['name'])||strlen((string)$adv['name'])>150) throw ValidationException::withMessages(['advertiser.name'=>'advertiser.name wajib, maks 150 karakter']);
  if (empty($adv['email'])||!filter_var($adv['email'],FILTER_VALIDATE_EMAIL)) throw ValidationException::withMessages(['advertiser.email'=>'advertiser.email wajib email valid']);
  $pay=$n['payment'];
  if (($pay['status']??'')!=='paid') throw ValidationException::withMessages(['payment.status'=>'payment.status harus paid']);
  if (!isset($pay['amount'])||!is_numeric($pay['amount'])) throw ValidationException::withMessages(['payment.amount'=>'payment.amount wajib number']);
  if (empty($pay['paid_at'])) throw ValidationException::withMessages(['payment.paid_at'=>'payment.paid_at wajib ISO-8601']);
  try { $paidAt=Carbon::parse($pay['paid_at']); } catch (\Throwable $e) { throw ValidationException::withMessages(['payment.paid_at'=>'payment.paid_at tidak valid']); }
  if ($paidAt->greaterThan(now()->addMinutes(5))) throw ValidationException::withMessages(['payment.paid_at'=>'payment.paid_at tidak boleh lebih dari 5 menit di masa depan']);
  if (empty($pay['method'])) throw ValidationException::withMessages(['payment.method'=>'payment.method wajib']);
  if (empty($pay['reference'])) throw ValidationException::withMessages(['payment.reference'=>'payment.reference wajib']);
  $boards=$n['boards'];
  if ($withBoard&&count($boards)<1) throw ValidationException::withMessages(['boards'=>'boards wajib min 1 item bila channels memuat board']);
  if (!$withBoard) $boards=[];
  $computed=$this->computeBoardPrice($boards);
  $grand=$computed['board_total']+$webPrice;
  if (abs(((float)$pay['amount'])-$grand)>0.001) { $e=ValidationException::withMessages(['payment.amount'=>'Nominal tidak sesuai hasil hitung server']); $e->status=422; $e->errorBag=json_encode(['code'=>'amount_mismatch','expected_total'=>$grand]); throw $e; }
  return ['withBoard'=>$withBoard,'withWeb'=>$withWeb,'web_price'=>$webPrice,'board_total'=>$computed['board_total'],'grand_total'=>$grand,'slots'=>$computed['slots'],'paid_at'=>$paidAt,'boards'=>$boards];
 }
 public function computeBoardPrice(array $boards): array
 {
  $total=0; $slots=[];
  foreach ($boards as $row) {
   if (empty($row['board_id'])||empty($row['tanggal_mulai'])||empty($row['tanggal_selesai'])) throw ValidationException::withMessages(['boards'=>'Setiap item boards wajib berisi board_id, tanggal_mulai, tanggal_selesai']);
   $board=Board::where('status',1)->find($row['board_id']);
   if (!$board) { $e=ValidationException::withMessages(['boards'=>'Board '.$row['board_id'].' tidak ditemukan atau nonaktif']); $e->status=422; $e->errorBag=json_encode(['code'=>'board_not_found','board_id'=>$row['board_id']]); throw $e; }
   try { $start=Carbon::parse($row['tanggal_mulai'])->startOfDay(); $end=Carbon::parse($row['tanggal_selesai'])->endOfDay(); } catch (\Throwable $e) { throw ValidationException::withMessages(['boards'=>'Format tanggal boards tidak valid']); }
   if ($end->lt($start)) throw ValidationException::withMessages(['boards'=>'tanggal_selesai harus >= tanggal_mulai']);
   $days=$start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay())+1;
   if ($days>self::MAX_DURATION_DAYS) { $e=ValidationException::withMessages(['boards'=>'Durasi melebihi batas maksimum '.self::MAX_DURATION_DAYS.' hari']); $e->status=422; $e->errorBag=json_encode(['code'=>'duration_exceeded','max_days'=>self::MAX_DURATION_DAYS]); throw $e; }
   if ($start->greaterThan(now()->addYear())) { $e=ValidationException::withMessages(['boards'=>'tanggal_mulai tidak boleh lebih dari 1 tahun ke depan']); $e->status=422; $e->errorBag=json_encode(['code'=>'start_too_far']); throw $e; }
   $conf=ApiBoardController::overlappingBookingsStatic($board->id,$start->copy(),$end->copy());
   if ($conf->isNotEmpty()) { $e=ValidationException::withMessages(['boards'=>'Board '.$board->name.' sudah dibooking '.$start->toDateString().' - '.$end->toDateString()]); $e->status=422; $e->errorBag=json_encode(['code'=>'slot_conflict','conflicts'=>$conf->values()->all()]); throw $e; }
   $sub=$days*(float)$board->harga; $total+=$sub;
   $slots[]=['board'=>$board,'start'=>$start,'end'=>$end,'days'=>$days,'subtotal'=>$sub];
  }
  return ['board_total'=>$total,'slots'=>$slots];
 }
 public function resolveAdvertiserUser(array $a): User
 {
  $email=strtolower(trim((string)($a['email']??'')));
  $ex=User::where('email',$email)->first();
  if ($ex) return $ex;
  return User::create(['name'=>(string)($a['name']??$email),'email'=>$email,'password'=>Hash::make(Str::random(48)),'no_wa'=>isset($a['phone'])?substr((string)$a['phone'],0,30):null,'role'=>'user','status'=>1]);
 }
 public function checkDailyLimit(Partner $p, float $amount): void
 {
  if ($p->daily_amount_limit===null) return;
  $t=(float)KampanyeIklan::where('partner_id',$p->id)->where('source','partner')->where('payment_status','paid')->whereDate('partner_paid_at',now()->toDateString())->sum('total_price');
  if (($t+$amount)>(float)$p->daily_amount_limit) { $e=ValidationException::withMessages(['payment.amount'=>'Batas nilai klaim harian partner terlampaui']); $e->status=422; $e->errorBag=json_encode(['code'=>'daily_limit_exceeded','limit'=>(float)$p->daily_amount_limit,'today_total'=>$t]); throw $e; }
 }
 public function canonicalEquals($a,$b): bool
 {
  return json_encode($a,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)===json_encode($b,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
 }
 private function validateMediaFile(UploadedFile $f): void
 {
  $ext=strtolower($f->getClientOriginalExtension());
  if (!in_array($ext,['jpg','jpeg','png','mp4','mov','avi'],true)) throw ValidationException::withMessages(['media'=>'Format media tidak didukung']);
  if ($f->getSize()>40*1024*1024) throw ValidationException::withMessages(['media'=>'Ukuran media maks 40 MB']);
 }
 public function createPrepaid(Partner $partner, array $n, $mediaFile, array $meta): array
 {
  $mediaHash=null;
  if ($mediaFile) $mediaHash=hash_file('sha256',$mediaFile->getRealPath());
  elseif (!empty($n['media_url'])) $mediaHash=hash('sha256',(string)$n['media_url']);
  $canonical=$this->canonicalPayload($n,$mediaHash);
  $existing=KampanyeIklan::where('partner_id',$partner->id)->where('partner_ref',$n['partner_ref'])->with(['payments','boards'])->first();
  if ($existing) {
   $stored=is_array($existing->partner_payload)&&isset($existing->partner_payload['canonical'])?$existing->partner_payload['canonical']:$existing->partner_payload;
   if ($this->canonicalEquals($stored,$canonical)) return ['campaign'=>$existing->fresh(['lokasiKampanyeIklans.lokasi','payments','boards']),'payment'=>$existing->payments()->latest()->first(),'replayed'=>true];
   $e=ValidationException::withMessages(['partner_ref'=>'partner_ref sudah dipakai dengan payload berbeda']); $e->status=409; $e->errorBag=json_encode(['code'=>'partner_ref_conflict']); throw $e;
  }
  $ref=(string)($n['payment']['reference']??'');
  if ($ref!=='') { $dup=Payment::where('partner_id',$partner->id)->where('partner_payment_ref',$ref)->first(); if ($dup) { $e=ValidationException::withMessages(['payment.reference'=>'payment.reference sudah dipakai campaign lain']); $e->status=409; $e->errorBag=json_encode(['code'=>'partner_payment_conflict']); throw $e; } }
  $c=$this->validateBusiness($n);
  $this->checkDailyLimit($partner,(float)$c['grand_total']);
  if ($mediaFile) $this->validateMediaFile($mediaFile);
  if (!$mediaFile&&!empty($n['media_url'])&&!preg_match('#^https://#i',(string)$n['media_url'])) throw ValidationException::withMessages(['media_url'=>'media_url harus URL https']);
  return DB::transaction(function() use ($partner,$n,$c,$canonical,$mediaFile,$meta,$ref) {
   $locked=KampanyeIklan::where('partner_id',$partner->id)->where('partner_ref',$n['partner_ref'])->lockForUpdate()->first();
   if ($locked) {
    $stored=is_array($locked->partner_payload)&&isset($locked->partner_payload['canonical'])?$locked->partner_payload['canonical']:$locked->partner_payload;
    if ($this->canonicalEquals($stored,$canonical)) return ['campaign'=>$locked->fresh(['lokasiKampanyeIklans.lokasi','payments','boards']),'payment'=>$locked->payments()->latest()->first(),'replayed'=>true];
    $e=ValidationException::withMessages(['partner_ref'=>'partner_ref sudah dipakai dengan payload berbeda']); $e->status=409; $e->errorBag=json_encode(['code'=>'partner_ref_conflict']); throw $e;
   }
   foreach ($c['slots'] as $slot) { $b=$slot['board']; $conf=ApiBoardController::overlappingBookingsStatic($b->id,$slot['start']->copy(),$slot['end']->copy()); if ($conf->isNotEmpty()) { $e=ValidationException::withMessages(['boards'=>'Board '.$b->name.' sudah dibooking']); $e->status=422; $e->errorBag=json_encode(['code'=>'slot_conflict','conflicts'=>$conf->values()->all()]); throw $e; } }
   $user=$this->resolveAdvertiserUser($n['advertiser']);
   $mediaPath=null;
   if ($mediaFile) { $fn=time().'_'.preg_replace('/[^A-Za-z0-9._-]/','_',$mediaFile->getClientOriginalName()); $mediaPath=$mediaFile->storeAs('campaigns',$fn,'public'); }
   elseif (!empty($n['media_url'])) $mediaPath=(string)$n['media_url'];
   $campaign=KampanyeIklan::create(['user_id'=>$user->id,'name'=>$n['name'],'description'=>$n['description'],'media'=>$mediaPath,'channels'=>implode(',',$n['channels']),'board_price'=>$c['board_total'],'web_price'=>$c['web_price'],'total_price'=>$c['grand_total'],'partner_ref'=>$n['partner_ref'],'source'=>'partner','partner_id'=>$partner->id,'partner_payment_ref'=>$ref?:null,'partner_paid_at'=>$c['paid_at'],'partner_payload'=>['canonical'=>$canonical,'metadata'=>$n['metadata'],'ip'=>$meta['ip']??null,'user_agent'=>$meta['user_agent']??null],'payment_status'=>'paid','payment_method'=>(string)($n['payment']['method']??'partner'),'paid_at'=>$c['paid_at'],'is_active'=>false]);
   foreach ($c['slots'] as $i=>$slot) { $b=$slot['board']->fresh(); LokasiKampanyeIklan::create(['kampanye_iklan_id'=>$campaign->id,'lokasi_id'=>$b->lokasi_id,'tanggal_mulai'=>$slot['start']->toDateString(),'tanggal_selesai'=>$slot['end']->toDateString()]); DB::table('board_kampanye_iklans')->insert(['board_id'=>$b->id,'kampanye_iklan_id'=>$campaign->id,'start_at'=>$slot['start']->copy()->startOfDay(),'end_at'=>$slot['end']->copy()->endOfDay(),'urutan'=>$i,'created_at'=>now(),'updated_at'=>now()]); }
   $payment=Payment::create(['kampanye_iklan_id'=>$campaign->id,'invoice_number'=>'INV-PTR-'.strtoupper(Str::random(10)),'amount'=>$c['grand_total'],'status'=>'paid','channel'=>'partner','partner_id'=>$partner->id,'partner_payment_ref'=>$ref?:null,'partner_proof_url'=>$n['payment']['proof_url']??null,'partner_note'=>isset($n['payment']['note'])?substr((string)$n['payment']['note'],0,255):null,'snap_token'=>null,'paid_at'=>$c['paid_at']]);
   return ['campaign'=>$campaign->fresh(['lokasiKampanyeIklans.lokasi','payments','boards']),'payment'=>$payment,'replayed'=>false];
  });
 }
 public function cancelPrepaid(Partner $partner, KampanyeIklan $campaign, ?string $reason): KampanyeIklan
 {
  if ((int)$campaign->partner_id!==(int)$partner->id) abort(404,'Iklan tidak ditemukan');
  if ($campaign->is_active||$campaign->verificationLabel()==='tayang') { $e=ValidationException::withMessages(['campaign'=>'Iklan sudah tayang, tidak bisa dibatalkan']); $e->status=422; $e->errorBag=json_encode(['code'=>'sudah_tayang']); throw $e; }
  return DB::transaction(function() use ($campaign,$reason) {
   $campaign->update(['payment_status'=>'failed','partner_cancelled_at'=>now(),'partner_cancel_reason'=>$reason?substr($reason,0,255):null]);
   $p=$campaign->payments()->latest()->first(); if ($p) $p->update(['status'=>'failed']);
   DB::table('board_kampanye_iklans')->where('kampanye_iklan_id',$campaign->id)->delete();
   return $campaign->fresh(['lokasiKampanyeIklans.lokasi','payments','boards']);
  });
 }
}
