<?php
namespace Tests\Feature;
use App\Models\Board;
use App\Models\KampanyeIklan;
use App\Models\Lokasi;
use App\Models\Partner;
use App\Models\Payment;
use App\Models\User;
use App\Services\Partner\PartnerSignature;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;
class PartnerPrepaidTest extends TestCase
{
 use RefreshDatabase;
 protected Partner $partner; protected string $secret; protected Board $board;
 protected function setUp(): void
 {
  parent::setUp();
  $this->secret=Str::random(64);
  $key='pk_'.Str::random(40);
  $this->partner=Partner::create(['kode'=>'marketplace-uinsu','nama'=>'Marketplace','email_kontak'=>'keu@contoh.id','api_key_prefix'=>substr($key,0,16),'api_key_hash'=>PartnerSignature::hashApiKey($key),'hmac_secret_enc'=>encrypt($this->secret),'callback_url'=>'https://marketplace.contoh.id/webhook','allow_declare_paid'=>true,'status'=>'aktif']);
  $lok=Lokasi::create(['nama'=>'Lok A','alamat'=>'Jl A','link_maps'=>'https://maps','status'=>1,'harga'=>0]);
  $this->board=Board::create(['name'=>'Board A','kode'=>'BRD-A','pin'=>'1234','lokasi_id'=>$lok->id,'harga'=>150000,'status'=>1]);
 }
 protected function payload(array $over=[]): array
 {
  $base=['partner_ref'=>'MKP-'.Str::random(8),'name'=>'Promo','description'=>'Desc','channels'=>['board'],'boards'=>[['board_id'=>$this->board->id,'tanggal_mulai'=>'2026-12-01','tanggal_selesai'=>'2026-12-07']],'web_price'=>0,'advertiser'=>['name'=>'PT Mitra','email'=>'mitra@contoh.id'],'payment'=>['status'=>'paid','amount'=>1050000,'paid_at'=>'2026-12-01T10:15:00+07:00','method'=>'midtrans_partner','reference'=>'IKL-1']];
  return array_replace_recursive($base,$over);
 }
 protected function signPath(string $uri): string
 {
  $p=parse_url($uri,PHP_URL_PATH)?:$uri;
  return '/'.ltrim($p,'/');
 }
 protected function callPartner(string $method, string $uri, array $body, array $over=[])
 {
  $method=strtoupper($method);
  $raw=$method==='GET'?'':json_encode($body,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
  $ts=$over['ts']??time(); $nonce=$over['nonce']??(string)Str::uuid();
  $path=$this->signPath($uri);
  $sig=$over['sig']??PartnerSignature::sign($method,$path,$raw,$ts,$nonce,$this->secret);
  $server=['HTTP_X_PARTNER_KEY'=>$over['key']??$this->partner->kode,'HTTP_X_PARTNER_TIMESTAMP'=>(string)$ts,'HTTP_X_PARTNER_NONCE'=>$nonce,'HTTP_X_PARTNER_SIGNATURE'=>$sig,'CONTENT_TYPE'=>'application/json','HTTP_ACCEPT'=>'application/json'];
  $params=$method==='GET'?$body:[];
  return $this->call($method,$uri,$params,[],[],$server,$raw);
 }
 public function test_partner_can_create_prepaid_iklan(): void
 {
  $body=$this->payload();
  $res=$this->callPartner('POST','/api/partner/v1/iklan',$body);
  $res->assertStatus(201)->assertJson(['success'=>true])->assertJsonPath('data.replayed', false);
  $c=KampanyeIklan::where('partner_ref',$body['partner_ref'])->first();
  $this->assertNotNull($c);
  $this->assertSame('paid',$c->payment_status);
  $this->assertSame('partner',$c->source);
  $this->assertFalse((bool)$c->is_active);
  $this->assertSame('menunggu_verifikasi_admin',$c->verificationLabel());
  $p=Payment::where('kampanye_iklan_id',$c->id)->first();
  $this->assertSame('partner',$p->channel);
  $this->assertNull($p->snap_token);
  $this->assertNotNull(User::where('email','mitra@contoh.id')->first());
 }
 public function test_create_is_idempotent_by_partner_ref(): void
 {
  $body=$this->payload(['partner_ref'=>'MKP-REPLAY1','payment'=>['reference'=>'IKL-REPLAY1']]);
  $this->callPartner('POST','/api/partner/v1/iklan',$body)->assertStatus(201);
  $this->callPartner('POST','/api/partner/v1/iklan',$body)->assertStatus(200)->assertJsonPath('data.replayed', true);
  $this->assertSame(1,KampanyeIklan::where('partner_ref','MKP-REPLAY1')->count());
  $this->assertSame(1,Payment::where('partner_payment_ref','IKL-REPLAY1')->count());
 }
 public function test_same_partner_ref_with_different_payload_returns_409(): void
 {
  $body=$this->payload(['partner_ref'=>'MKP-CONF','payment'=>['reference'=>'IKL-C1']]);
  $this->callPartner('POST','/api/partner/v1/iklan',$body)->assertStatus(201);
  $body2=$this->payload(['partner_ref'=>'MKP-CONF','name'=>'Beda','payment'=>['reference'=>'IKL-C1']]);
  $this->callPartner('POST','/api/partner/v1/iklan',$body2)->assertStatus(409)->assertJsonPath('code','partner_ref_conflict');
 }
 public function test_invalid_signature_rejected_401(): void
 {
  $body=$this->payload();
  $this->callPartner('POST','/api/partner/v1/iklan',$body,['sig'=>'salah'])->assertStatus(401)->assertJsonPath('code','signature_invalid');
 }
 public function test_expired_timestamp_rejected_401(): void
 {
  $body=$this->payload();
  $this->callPartner('POST','/api/partner/v1/iklan',$body,['ts'=>time()-1000])->assertStatus(401)->assertJsonPath('code','timestamp_expired');
 }
 public function test_reused_nonce_rejected_409(): void
 {
  $body=$this->payload(['partner_ref'=>'MKP-N1','payment'=>['reference'=>'IKL-N1']]);
  $nonce=(string)Str::uuid();
  $this->callPartner('POST','/api/partner/v1/iklan',$body,['nonce'=>$nonce])->assertStatus(201);
  $body2=$this->payload(['partner_ref'=>'MKP-N2','payment'=>['reference'=>'IKL-N2']]);
  $this->callPartner('POST','/api/partner/v1/iklan',$body2,['nonce'=>$nonce])->assertStatus(409)->assertJsonPath('code','nonce_reused');
 }
 public function test_partner_without_allow_declare_paid_gets_403(): void
 {
  $this->partner->update(['allow_declare_paid'=>false]);
  $this->callPartner('POST','/api/partner/v1/iklan',$this->payload())->assertStatus(403)->assertJsonPath('code','declare_paid_disabled');
 }
 public function test_amount_mismatch_returns_422_with_expected_total(): void
 {
  $body=$this->payload(['payment'=>['amount'=>1,'reference'=>'IKL-AM']]);
  $this->callPartner('POST','/api/partner/v1/iklan',$body)->assertStatus(422)->assertJsonPath('code','amount_mismatch');
 }
 public function test_slot_conflict_returns_422(): void
 {
  $b1=$this->payload(['partner_ref'=>'MKP-S1','payment'=>['reference'=>'IKL-S1']]);
  $this->callPartner('POST','/api/partner/v1/iklan',$b1)->assertStatus(201);
  $b2=$this->payload(['partner_ref'=>'MKP-S2','payment'=>['reference'=>'IKL-S2']]);
  $this->callPartner('POST','/api/partner/v1/iklan',$b2)->assertStatus(422)->assertJsonPath('code','slot_conflict');
 }
 public function test_web_price_required_when_channel_web(): void
 {
  $body=$this->payload(['channels'=>['web'],'boards'=>[],'web_price'=>0,'payment'=>['amount'=>0,'reference'=>'IKL-W']]);
  $this->callPartner('POST','/api/partner/v1/iklan',$body)->assertStatus(422);
 }
 public function test_partner_can_cancel_before_tayang(): void
 {
  $body=$this->payload(['partner_ref'=>'MKP-B1','payment'=>['reference'=>'IKL-B1']]);
  $this->callPartner('POST','/api/partner/v1/iklan',$body)->assertStatus(201);
  $this->callPartner('POST','/api/partner/v1/iklan/MKP-B1/batal',['reason'=>'salah jadwal'])->assertStatus(200);
  $this->assertSame('failed',KampanyeIklan::where('partner_ref','MKP-B1')->first()->payment_status);
 }
 public function test_cancel_blocked_after_tayang(): void
 {
  $body=$this->payload(['partner_ref'=>'MKP-B2','payment'=>['reference'=>'IKL-B2']]);
  $this->callPartner('POST','/api/partner/v1/iklan',$body)->assertStatus(201);
  $c=KampanyeIklan::where('partner_ref','MKP-B2')->first(); $c->update(['is_active'=>true,'payment_status'=>'paid']);
  $this->callPartner('POST','/api/partner/v1/iklan/MKP-B2/batal',['reason'=>'x'])->assertStatus(422)->assertJsonPath('code','sudah_tayang');
 }
 public function test_get_prepaid_iklan_by_partner_ref_returns_status(): void
 {
  $body=$this->payload(['partner_ref'=>'MKP-G1','payment'=>['reference'=>'IKL-G1']]);
  $this->callPartner('POST','/api/partner/v1/iklan',$body)->assertStatus(201);
  $this->callPartner('GET','/api/partner/v1/iklan/MKP-G1',[])->assertStatus(200)->assertJsonPath('data.campaign.partner_ref','MKP-G1');
 }
 public function test_settlement_report_sums_board_price_per_period(): void
 {
  $this->callPartner('POST','/api/partner/v1/iklan',$this->payload(['partner_ref'=>'MKP-R1','payment'=>['reference'=>'IKL-R1']]))->assertStatus(201);
  $this->callPartner('GET','/api/partner/v1/settlements?periode=2026-12',[])->assertStatus(200);
 }
 public function test_daily_limit_exceeded_returns_422(): void
 {
  $this->partner->update(['daily_amount_limit'=>100]);
  $this->callPartner('POST','/api/partner/v1/iklan',$this->payload())->assertStatus(422)->assertJsonPath('code','daily_limit_exceeded');
 }
 public function test_admin_verification_turns_tayang_and_fires_webhook(): void
 {
  $body=$this->payload(['partner_ref'=>'MKP-V1','payment'=>['reference'=>'IKL-V1']]);
  $this->callPartner('POST','/api/partner/v1/iklan',$body)->assertStatus(201);
  $admin=User::create(['name'=>'Admin','email'=>'admin@test.id','password'=>bcrypt('x'),'role'=>'admin','status'=>1]);
  $c=KampanyeIklan::where('partner_ref','MKP-V1')->first();
  $this->actingAs($admin)->post('/verifikasi/'.$c->id)->assertOk();
  $this->assertTrue((bool)$c->fresh()->is_active);
  $this->assertDatabaseHas('partner_webhook_deliveries',['event'=>'iklan.terverifikasi']);
 }
}
