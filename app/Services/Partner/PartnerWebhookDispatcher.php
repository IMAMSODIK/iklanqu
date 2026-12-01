<?php
namespace App\Services\Partner;
use App\Jobs\SendPartnerWebhook;
use App\Models\KampanyeIklan;
use App\Models\Partner;
use App\Models\PartnerSettlement;
use App\Models\PartnerWebhookDelivery;
use Illuminate\Support\Str;
class PartnerWebhookDispatcher
{
 public function dispatchCampaignEvent(Partner $partner, KampanyeIklan $campaign, string $event, ?string $reason=null): ?PartnerWebhookDelivery
 {
  if (!$partner->callback_url) return null;
  $payload=$this->campaignPayload($campaign,$event,$reason);
  return $this->queue($partner,$event,$payload);
 }
 public function dispatchSettlementEvent(Partner $partner, PartnerSettlement $s, string $event, array $extra=[]): ?PartnerWebhookDelivery
 {
  if (!$partner->callback_url) return null;
  $payload=array_merge(['event'=>$event,'event_id'=>'','occurred_at'=>now()->toIso8601String(),'invoice_number'=>$s->invoice_number,'periode'=>$s->periode,'total_board_price'=>(float)$s->total_board_price,'total_web_price'=>(float)$s->total_web_price,'jumlah_iklan'=>(int)$s->jumlah_iklan,'status'=>$s->status,'tanggal_tagih'=>$s->tanggal_tagih?->toDateString(),'jatuh_tempo'=>$s->jatuh_tempo?->toDateString(),'dibayar_at'=>$s->dibayar_at?->toIso8601String(),'bukti_bayar_url'=>$s->bukti_bayar_url],$extra);
  return $this->queue($partner,$event,$payload);
 }
 public function campaignPayload(KampanyeIklan $c, string $event, ?string $reason=null): array
 {
  $boards=$c->boards ?? collect();
  $first=$c->lokasiKampanyeIklans->first();
  return ['event'=>$event,'event_id'=>'','occurred_at'=>now()->toIso8601String(),'partner_ref'=>$c->partner_ref,'campaign'=>['id'=>$c->id,'name'=>$c->name,'payment_status'=>$c->payment_status,'is_active'=>(bool)$c->is_active,'verification_status'=>$c->verificationLabel(),'paid_at'=>$c->partner_paid_at?->toIso8601String() ?? $c->paid_at?->toIso8601String(),'tanggal_mulai'=>$first?->tanggal_mulai,'tanggal_selesai'=>$first?->tanggal_selesai,'boards'=>$boards->map(fn($b)=>['id'=>$b->id,'name'=>$b->name])->values()->all(),'stats'=>['play_count'=>0,'people_count'=>0,'impression'=>0]],'reason'=>$reason];
 }
 protected function queue(Partner $partner, string $event, array $payload): PartnerWebhookDelivery
 {
  $eventId=(string)Str::uuid();
  $payload['event_id']=$eventId;
  $delivery=PartnerWebhookDelivery::create(['partner_id'=>$partner->id,'event_id'=>$eventId,'event'=>$event,'payload'=>$payload,'attempts'=>0]);
  try { SendPartnerWebhook::dispatch($delivery->id); } catch (\Throwable $e) { report($e); }
  return $delivery;
 }
}
