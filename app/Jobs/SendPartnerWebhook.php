<?php
namespace App\Jobs;
use App\Models\PartnerWebhookDelivery;
use App\Services\Partner\PartnerSignature;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
class SendPartnerWebhook implements ShouldQueue
{
 use Queueable;
 public int $tries = 5;
 public function __construct(public int $deliveryId) {}
 public function backoff(): array { return [60, 300, 900, 3600, 10800]; }
 public function handle(): void
 {
  $d=PartnerWebhookDelivery::with('partner')->find($this->deliveryId);
  if (!$d||!$d->partner||!$d->partner->callback_url) return;
  if ($d->delivered_at) return;
  $secret='';
  try { $secret=decrypt($d->partner->hmac_secret_enc); } catch (\Throwable $e) { $d->update(['last_error'=>'secret tidak bisa didekripsi']); return; }
  $payload=$d->payload; $payload['event_id']=$d->event_id;
  $body=json_encode($payload,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
  $ts=(string)time();
  $sig=PartnerSignature::signWebhook($d->event,$d->event_id,$body,$ts,$secret);
  try {
   $res=Http::timeout(5)->withHeaders(['Content-Type'=>'application/json','X-Partner-Event'=>$d->event,'X-Partner-Timestamp'=>$ts,'X-Partner-Signature'=>$sig])->withBody($body,'application/json')->post($d->partner->callback_url);
   $d->increment('attempts');
   $d->update(['last_status'=>$res->status(),'last_error'=>$res->successful()?null:substr($res->body(),0,2000)]);
   if ($res->successful()) $d->update(['delivered_at'=>now()]);
   elseif ($d->attempts>=5) $d->update(['last_error'=>'gagal setelah 5 percobaan: '.substr($res->body(),0,1000)]);
   else $this->release($this->backoff()[min($d->attempts-1,4)]);
  } catch (\Throwable $e) {
   $d->increment('attempts');
   $d->update(['last_error'=>substr($e->getMessage(),0,2000)]);
   if ($d->attempts<5) $this->release($this->backoff()[min($d->attempts-1,4)]);
  }
 }
}
