<?php
namespace App\Console\Commands;
use App\Services\Partner\PartnerWebhookDispatcher;
use App\Models\KampanyeIklan;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
class PartnerCampaignFinish extends Command
{
 protected $signature='partner:campaign-finish {--date=}';
 protected $description='Kirim webhook iklan.selesai untuk campaign partner yang masa tayangnya berakhir';
 public function handle(PartnerWebhookDispatcher $dispatcher): int
 {
  $date=$this->option('date')?:now()->toDateString();
  $ids=DB::table('board_kampanye_iklans as bki')->join('kampanye_iklans as k','k.id','=','bki.kampanye_iklan_id')->where('k.source','partner')->where('k.payment_status','paid')->whereDate('bki.end_at','<',$date)->distinct()->pluck('k.id');
  $n=0;
  foreach ($ids as $id) {
   $c=KampanyeIklan::with(['boards.lokasi','lokasiKampanyeIklans','partner'])->find($id);
   if (!$c||!$c->partner) continue;
   if ($c->partner->callback_url && !\App\Models\PartnerWebhookDelivery::where('partner_id',$c->partner->id)->where('event','iklan.selesai')->where('payload->campaign.id',$c->id)->exists()) {
    $dispatcher->dispatchCampaignEvent($c->partner,$c,'iklan.selesai');
    $n++;
   }
  }
  $this->info('Webhook iklan.selesai terkirim: '.$n);
  return 0;
 }
}
