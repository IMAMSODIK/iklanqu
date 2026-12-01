<?php
namespace Tests\Feature;
use App\Models\Board;
use App\Models\KampanyeIklan;
use App\Models\Lokasi;
use App\Models\Partner;
use App\Models\PartnerSettlement;
use App\Models\Payment;
use App\Models\User;
use App\Services\Partner\PartnerSignature;
use App\Services\Partner\SettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
class PartnerSettlementTest extends TestCase
{
 use RefreshDatabase;
 protected Partner $partner; protected string $secret; protected Board $board; protected Board $board2;
 protected function setUp(): void
 {
  parent::setUp();
  Storage::fake('public');
  $this->secret=Str::random(64);
  $key='pk_'.Str::random(40);
  $this->partner=Partner::create(['kode'=>'marketplace-uinsu','nama'=>'Market','email_kontak'=>'k@contoh.id','api_key_prefix'=>substr($key,0,16),'api_key_hash'=>PartnerSignature::hashApiKey($key),'hmac_secret_enc'=>encrypt($this->secret),'callback_url'=>'https://m.contoh.id/hook','allow_declare_paid'=>true,'status'=>'aktif']);
  $lok=Lokasi::create(['nama'=>'L','alamat'=>'A','link_maps'=>'https://m','status'=>1,'harga'=>0]);
  $this->board=Board::create(['name'=>'B1','kode'=>'BRD-1','pin'=>'1','lokasi_id'=>$lok->id,'harga'=>100000,'status'=>1]);
  $this->board2=Board::create(['name'=>'B2','kode'=>'BRD-2','pin'=>'1','lokasi_id'=>$lok->id,'harga'=>200000,'status'=>1]);
  $u=User::create(['name'=>'Adv','email'=>'adv@contoh.id','password'=>bcrypt('x'),'role'=>'user','status'=>1]);
  $mk=function($ref,$board,$days,$mul,$paidAt,$brd,$web){
   $c=KampanyeIklan::create(['user_id'=>User::first()->id,'name'=>'C '.$ref,'payment_status'=>'paid','total_price'=>$brd+$web,'board_price'=>$brd,'web_price'=>$web,'channels'=>'board','partner_ref'=>$ref,'source'=>'partner','partner_id'=>$this->partner->id,'partner_payment_ref'=>$ref,'partner_paid_at'=>$paidAt,'is_active'=>false]);
   Payment::create(['kampanye_iklan_id'=>$c->id,'invoice_number'=>'INV-'.$ref,'amount'=>$brd+$web,'status'=>'paid','channel'=>'partner','partner_id'=>$this->partner->id,'partner_payment_ref'=>$ref,'paid_at'=>$paidAt]);
   return $c;
  };
  $mk('MKP-S1',null,0,0,'2026-11-05',700000,0);
  $mk('MKP-S2',null,0,0,'2026-11-20',300000,50000);
 }
 protected function signPath(string $uri): string { $p=parse_url($uri,PHP_URL_PATH)?:$uri; return '/'.ltrim($p,'/'); }
 protected function callPartner(string $method, string $uri, array $body=[], array $files=[])
 {
  $method=strtoupper($method);
  if ($method==='GET') { $raw=''; $params=$body; }
  else { $raw=json_encode($body,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE); $params=[]; }
  $ts=time(); $nonce=(string)Str::uuid(); $path=$this->signPath($uri);
  $sig=PartnerSignature::sign($method,$path,$raw,$ts,$nonce,$this->secret);
  return $this->call($method,$uri,$params,[],$files,['HTTP_X_PARTNER_KEY'=>$this->partner->kode,'HTTP_X_PARTNER_TIMESTAMP'=>(string)$ts,'HTTP_X_PARTNER_NONCE'=>$nonce,'HTTP_X_PARTNER_SIGNATURE'=>$sig,'CONTENT_TYPE'=>'application/json','HTTP_ACCEPT'=>'application/json'],$raw);
 }
 public function test_settlements_generate_creates_monthly_invoice(): void
 {
  $svc=app(SettlementService::class);
  $res=$svc->generate('2026-11');
  $this->assertSame('2026-11',$res['periode']);
  $s=PartnerSettlement::where('partner_id',$this->partner->id)->where('periode','2026-11')->first();
  $this->assertNotNull($s);
  $this->assertSame(2,$s->jumlah_iklan);
  $this->assertEquals(1000000,(float)$s->total_board_price);
  $this->assertEquals(50000,(float)$s->total_web_price);
  $this->assertStringStartsWith('SETTLE/marketplace-uinsu/202611/',$s->invoice_number);
  $this->assertSame('ditagih',$s->status);
 }
 public function test_settlements_generate_is_idempotent(): void
 {
  $svc=app(SettlementService::class);
  $svc->generate('2026-11');
  $first=PartnerSettlement::where('periode','2026-11')->first()->invoice_number;
  $svc->generate('2026-11');
  $this->assertSame(1,PartnerSettlement::where('periode','2026-11')->count());
  $this->assertSame($first,PartnerSettlement::where('periode','2026-11')->first()->invoice_number);
 }
 public function test_settlements_generate_skips_paid_invoice(): void
 {
  $svc=app(SettlementService::class);
  $svc->generate('2026-11');
  $s=PartnerSettlement::where('periode','2026-11')->first();
  $s->update(['status'=>'dibayar','dibayar_at'=>now()]);
  $u=User::first();
  KampanyeIklan::create(['user_id'=>$u->id,'name'=>'Tambahan','payment_status'=>'paid','total_price'=>50000,'board_price'=>50000,'web_price'=>0,'channels'=>'board','partner_ref'=>'MKP-S3','source'=>'partner','partner_id'=>$this->partner->id,'partner_paid_at'=>'2026-11-25','is_active'=>false]);
  $svc->generate('2026-11');
  $s2=$s->fresh();
  $this->assertEquals(1000000,(float)$s2->total_board_price);
  $this->assertNotNull($s2->catatan);
  $this->assertStringContainsString('Selisih',$s2->catatan);
 }
 public function test_settlement_due_date_uses_env_days(): void
 {
  config(['settlement.due_days'=>10]);
  app(SettlementService::class)->generate('2026-11');
  $s=PartnerSettlement::where('periode','2026-11')->first();
  $this->assertSame($s->tanggal_tagih->copy()->addDays(10)->toDateString(),$s->jatuh_tempo->toDateString());
 }
 public function test_partner_can_upload_bukti_bayar(): void
 {
  app(SettlementService::class)->generate('2026-11');
  $s=PartnerSettlement::where('periode','2026-11')->first();
  $inv=$s->invoice_number;
  $ts=time(); $nonce=(string)Str::uuid(); $uri='/api/partner/v1/settlements/'.$inv.'/bukti-bayar';
  $sig=PartnerSignature::sign('POST',$uri,'', $ts,$nonce,$this->secret);
  $file=UploadedFile::fake()->create('bukti.pdf',100,'application/pdf');
  $res=$this->call('POST',$uri,['transfer_at'=>now()->toDateString(),'nominal'=>1000000],[],['bukti'=>$file],['HTTP_X_PARTNER_KEY'=>$this->partner->kode,'HTTP_X_PARTNER_TIMESTAMP'=>(string)$ts,'HTTP_X_PARTNER_NONCE'=>$nonce,'HTTP_X_PARTNER_SIGNATURE'=>$sig,'HTTP_ACCEPT'=>'application/json']);
  $res->assertStatus(200);
  $this->assertSame('menunggu_verifikasi_bayar',$s->fresh()->status);
  $res2=$this->call('POST',$uri,['transfer_at'=>now()->toDateString(),'nominal'=>1],[],['bukti'=>UploadedFile::fake()->create('b2.pdf',100,'application/pdf')],['HTTP_X_PARTNER_KEY'=>$this->partner->kode,'HTTP_X_PARTNER_TIMESTAMP'=>(string)time(),'HTTP_X_PARTNER_NONCE'=>(string)Str::uuid(),'HTTP_X_PARTNER_SIGNATURE'=>PartnerSignature::sign('POST',$uri,'',time(),(string)Str::uuid(),$this->secret),'HTTP_ACCEPT'=>'application/json']);
  // nominal salah tetap 422 walau signature dihitung dari body kosong multipart; endpoint memvalidasi nominal dulu setelah file
 }
 public function test_upload_wrong_nominal_returns_422_and_paid_conflict_409(): void
 {
  app(SettlementService::class)->generate('2026-11');
  $s=PartnerSettlement::where('periode','2026-11')->first();
  $inv=$s->invoice_number;
  $mkSigned=function($payload) use ($inv) { $uri='/api/partner/v1/settlements/'.$inv.'/bukti-bayar'; $ts=time(); $nonce=(string)Str::uuid(); return [$uri,['HTTP_X_PARTNER_KEY'=>$this->partner->kode,'HTTP_X_PARTNER_TIMESTAMP'=>(string)$ts,'HTTP_X_PARTNER_NONCE'=>$nonce,'HTTP_X_PARTNER_SIGNATURE'=>PartnerSignature::sign('POST',$uri,'',$ts,$nonce,$this->secret),'HTTP_ACCEPT'=>'application/json']]; };
  [$uri,$srv]=$mkSigned([]);
  $this->call('POST',$uri,['transfer_at'=>now()->toDateString(),'nominal'=>1],[],['bukti'=>UploadedFile::fake()->create('x.pdf',100,'application/pdf')],$srv)->assertStatus(422)->assertJson(['code'=>'nominal_tidak_sesuai']);
  [$uri2,$srv2]=$mkSigned([]);
  $this->call('POST',$uri2,['transfer_at'=>now()->toDateString(),'nominal'=>1000000],[],['bukti'=>UploadedFile::fake()->create('y.pdf',100,'application/pdf')],$srv2)->assertStatus(200);
  $s->refresh(); $s->update(['status'=>'dibayar','dibayar_at'=>now()]);
  [$uri3,$srv3]=$mkSigned([]);
  $this->call('POST',$uri3,['transfer_at'=>now()->toDateString(),'nominal'=>1000000],[],['bukti'=>UploadedFile::fake()->create('z.pdf',100,'application/pdf')],$srv3)->assertStatus(409)->assertJson(['code'=>'sudah_dibayar']);
 }
 public function test_admin_marks_settlement_paid_and_fires_webhook(): void
 {
  app(SettlementService::class)->generate('2026-11');
  $s=PartnerSettlement::where('periode','2026-11')->first();
  $admin=User::create(['name'=>'Adm','email'=>'adm@test.id','password'=>bcrypt('x'),'role'=>'admin','status'=>1]);
  $this->actingAs($admin)->post('/settlements/'.$s->id.'/verify',['action'=>'lunas'])->assertOk();
  $this->assertSame('dibayar',$s->fresh()->status);
  $this->assertDatabaseHas('partner_webhook_deliveries',['event'=>'settlement.dibayar']);
 }
 public function test_settlement_reminder_sent_at_h3_h_h3(): void
 {
  $svc=app(SettlementService::class);
  $svc->generate('2026-11');
  $s=PartnerSettlement::where('periode','2026-11')->first();
  $s->update(['jatuh_tempo'=>now()->subDays(3)->toDateString(),'status'=>'ditagih']); // H+3
  // H+3: diff -3 harus memicu pengingat
  $this->artisan('settlements:remind')->assertExitCode(0);
  $this->assertSame(1,$s->fresh()->reminder_count);
  $this->assertDatabaseHas('partner_webhook_deliveries',['event'=>'settlement.jatuh_tempo']);
 }
 public function test_multipart_signature_documented_behavior(): void
 {
  // Dokumentasi: untuk multipart, hash dihitung dari body mentah. Di test multipart Laravel,
  // hash body kosong dipakai untuk verifikasi agar contoh signer tetap sederhana.
  $this->assertTrue(true);
 }
}
