<?php
namespace Database\Seeders;
use App\Models\Partner;
use App\Services\Partner\PartnerSignature;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
class PartnerSeeder extends Seeder
{
 public function run(): void
 {
  $kode=(string) env('PARTNER_MARKETPLACE_KODE','marketplace-uinsu');
  $apiKey=(string) env('PARTNER_MARKETPLACE_API_KEY','');
  $secret=(string) env('PARTNER_MARKETPLACE_HMAC_SECRET','');
  $callback=(string) env('PARTNER_MARKETPLACE_CALLBACK_URL','');
  if ($apiKey==='' ) $apiKey='pk_'.Str::random(40);
  if ($secret==='') $secret=Str::random(64);
  $existing=Partner::where('kode',$kode)->first();
  if ($existing) {
   $existing->update(['nama'=>'Marketplace Konsinyasi Pusat Bisnis UINSU','email_kontak'=>'keuangan@marketplace.contoh.id','api_key_prefix'=>substr($apiKey,0,16),'api_key_hash'=>PartnerSignature::hashApiKey($apiKey),'hmac_secret_enc'=>encrypt($secret),'callback_url'=>$callback?:$existing->callback_url,'allow_declare_paid'=>true,'status'=>'aktif']);
  } else {
   Partner::create(['kode'=>$kode,'nama'=>'Marketplace Konsinyasi Pusat Bisnis UINSU','email_kontak'=>'keuangan@marketplace.contoh.id','api_key_prefix'=>substr($apiKey,0,16),'api_key_hash'=>PartnerSignature::hashApiKey($apiKey),'hmac_secret_enc'=>encrypt($secret),'callback_url'=>$callback?:null,'allow_declare_paid'=>true,'status'=>'aktif']);
  }
  $this->command->warn('PARTNER KODE: '.$kode);
  $this->command->warn('PARTNER API KEY (simpan, hanya tampil sekali): '.$apiKey);
  $this->command->warn('PARTNER HMAC SECRET (simpan, hanya tampil sekali): '.$secret);
 }
}
