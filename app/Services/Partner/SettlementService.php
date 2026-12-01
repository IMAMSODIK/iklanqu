<?php
namespace App\Services\Partner;
use App\Mail\SettlementInvoiceMail;
use App\Models\KampanyeIklan;
use App\Models\Partner;
use App\Models\PartnerSettlement;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
class SettlementService
{
 public function defaultPeriod(): string { return now()->subMonthNoOverflow()->format('Y-m'); }
 public function periodRange(string $periode): array
 {
  if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/',$periode)) throw new \InvalidArgumentException('Format periode harus YYYY-MM');
  $start=Carbon::createFromFormat('Y-m-d',$periode.'-01')->startOfDay();
  $end=$start->copy()->endOfMonth()->endOfDay();
  return [$start,$end];
 }
 public function invoiceNumber(Partner $p, string $periode): string
 {
  $prefix=config('settlement.invoice_prefix','SETTLE');
  $ym=str_replace('-','',$periode);
  $like=$prefix.'/'.$p->kode.'/'.$ym.'/%';
  $max=(int)PartnerSettlement::where('partner_id',$p->id)->where('invoice_number','like',$like)->get()->map(fn($s)=> (int) substr((string)$s->invoice_number,-4))->max();
  return sprintf('%s/%s/%s/%04d',$prefix,$p->kode,$ym,$max+1);
 }
 public function generate(?string $periode=null, ?string $kode=null, bool $dryRun=false): array
 {
  $periode=$periode?:$this->defaultPeriod();
  [$start,$end]=$this->periodRange($periode);
  $partners=Partner::when($kode,fn($q)=>$q->where('kode',$kode))->get();
  $out=[];
  foreach ($partners as $p) {
   $rows=KampanyeIklan::where('partner_id',$p->id)->where('source','partner')->where('payment_status','paid')->whereBetween('partner_paid_at',[$start,$end])->get();
   if ($rows->isEmpty()) { $out[]=['partner'=>$p->kode,'periode'=>$periode,'skipped'=>true]; continue; }
   $bt=(float)$rows->sum('board_price'); $wt=(float)$rows->sum('web_price'); $n=$rows->count();
   if ($dryRun) { $out[]=['partner'=>$p->kode,'periode'=>$periode,'dry_run'=>true,'jumlah_iklan'=>$n,'total_board_price'=>$bt,'total_web_price'=>$wt]; continue; }
   $out[]=DB::transaction(function() use ($p,$periode,$bt,$wt,$n,$start) {
    $ex=PartnerSettlement::where('partner_id',$p->id)->where('periode',$periode)->lockForUpdate()->first();
    if ($ex) {
     if (in_array($ex->status,['ditagih','dibayar','menunggu_verifikasi_bayar'],true)) {
      $same=abs((float)$ex->total_board_price-$bt)<0.01&&abs((float)$ex->total_web_price-$wt)<0.01&&(int)$ex->jumlah_iklan===$n;
      if (!$same) { $ex->update(['catatan'=>trim(($ex->catatan? $ex->catatan."\n":'').'Selisih otomatis '.now()->toDateTimeString().': hitung ulang board '.$bt.' vs faktur '.$ex->total_board_price.', web '.$wt.' vs '.$ex->total_web_price.', iklan '.$n.' vs '.$ex->jumlah_iklan)]); }
      return ['partner'=>$p->kode,'periode'=>$periode,'invoice'=>$ex->invoice_number,'status'=>$ex->status,'skipped_locked'=>true];
     }
     $ex->update(['total_board_price'=>$bt,'total_web_price'=>$wt,'jumlah_iklan'=>$n]);
     $this->bill($ex);
     return ['partner'=>$p->kode,'periode'=>$periode,'invoice'=>$ex->fresh()->invoice_number,'status'=>$ex->fresh()->status,'updated'=>true];
    }
    $due=(int)config('settlement.due_days',7);
    $tagih=$start->copy()->endOfMonth()->addMonthNoOverflow()->startOfDay();
    if ($tagih->greaterThan(now())) $tagih=now()->startOfDay();
    $s=PartnerSettlement::create(['partner_id'=>$p->id,'periode'=>$periode,'total_board_price'=>$bt,'total_web_price'=>$wt,'jumlah_iklan'=>$n,'status'=>'terbuka','invoice_number'=>$this->invoiceNumber($p,$periode),'tanggal_tagih'=>$tagih->toDateString(),'jatuh_tempo'=>$tagih->copy()->addDays($due)->toDateString()]);
    $this->bill($s);
    return ['partner'=>$p->kode,'periode'=>$periode,'invoice'=>$s->fresh()->invoice_number,'status'=>$s->fresh()->status,'created'=>true];
   });
  }
  return ['periode'=>$periode,'results'=>$out];
 }
 public function bill(PartnerSettlement $s): void
 {
  $s=$s->fresh('partner'); if (!$s) return;
  if (config('settlement.auto_suspend') && $this->hasOverdue($s->partner_id)) {
   $s->partner->update(['status'=>'nonaktif']);
  }
  $ok=false;
  try {
   $pdf=SettlementPdf::render($s);
   if ($s->partner->email_kontak) Mail::to($s->partner->email_kontak)->send(new SettlementInvoiceMail($s,$pdf));
   $ok=true;
  } catch (\Throwable $e) { report($e); $ok=false; }
  try { app(PartnerWebhookDispatcher::class)->dispatchSettlementEvent($s->partner,$s,'settlement.ditagih'); } catch (\Throwable $e) { report($e); }
  if ($ok) $s->update(['status'=>'ditagih','dikirim_at'=>now()]);
 }
 public function hasOverdue(int $partnerId): bool
 {
  return PartnerSettlement::where('partner_id',$partnerId)->whereIn('status',['ditagih','menunggu_verifikasi_bayar'])->whereNotNull('jatuh_tempo')->whereDate('jatuh_tempo','<',now()->toDateString())->exists();
 }
 public function remind(): array
 {
  $days=array_filter(array_map(fn($v)=> (int) trim($v), explode(',',(string)config('settlement.remind_days','3'))));
  if (empty($days)) $days=[3];
  $list=PartnerSettlement::with('partner')->whereIn('status',['ditagih','menunggu_verifikasi_bayar'])->whereNotNull('jatuh_tempo')->get();
  $sent=0;
  foreach ($list as $s) {
   $diff=(int) now()->startOfDay()->diffInDays($s->jatuh_tempo->copy()->startOfDay(),false);
   $need=($diff===0);
   foreach ($days as $d) { if ($diff===$d||$diff===-$d) $need=true; }
   if (!$need) continue;
   try { if ($s->partner->email_kontak) Mail::to($s->partner->email_kontak)->send(new SettlementInvoiceMail($s,SettlementPdf::render($s))); } catch (\Throwable $e) { report($e); }
   try { app(PartnerWebhookDispatcher::class)->dispatchSettlementEvent($s->partner,$s,'settlement.jatuh_tempo',['sisa_hari'=>$diff,'jatuh_tempo'=>$s->jatuh_tempo->toDateString()]); } catch (\Throwable $e) { report($e); }
   $s->increment('reminder_count'); $sent++;
  }
  return ['sent'=>$sent];
 }
}
