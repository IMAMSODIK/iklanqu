# PROMPT UNTUK PROJECT IKLANIN: JALUR PARTNER "SUDAH DIBAYAR" (PREPAID)

Copy seluruh isi file ini, lalu paste ke project `iklanin.eraciptadigital.com` (Claude/Cline/Cursor) sebagai instruksi pengembangan.

---

## 0. KEPUTUSAN FINAL (SUDAH DIPUTUSKAN, JANGAN DIUBAH)

- **Model pembayaran: Opsi A, satu kali bayar di marketplace.**
  Pengiklan membayar total (`biaya tayang aplikasi + sewa board`) di Midtrans milik marketplace. Marketplace lalu mengirim iklan ke IklanKu sebagai `paid`.
- **Model settlement: faktur bulanan otomatis dari IklanKu ke marketplace.**
  IklanKu menagih `board_price` (bagian IklanKu) ke marketplace setiap bulan, dibuat otomatis oleh scheduler, tanpa input manual.
- **Verifikasi admin IklanKu tetap wajib.** Yang otomatis hanya status pembayaran, bukan verifikasi konten.
- **Tanpa Snap dan tanpa Midtrans di jalur partner.** Semua nominal dihitung ulang di server IklanKu.

Aturan operasional settlement yang harus diimplementasikan:

1. Scheduler berjalan setiap hari pukul 01:00 lewat `settlements:generate`.
2. Pada tanggal 1, perintah membuat atau memperbarui faktur periode bulan sebelumnya (`YYYY-MM`), berisi semua campaign `source = partner` yang `payment_status = paid` pada periode tersebut. Pada hari lain, perintah hanya memeriksa periode yang belum punya faktur, sehingga aman jika tanggal 1 scheduler terlewat.
3. Nomor faktur: `SETTLE/<kode_partner>/<YYYYMM>/<urut>`, mis. `SETTLE/marketplace-uinsu/202612/0001`.
4. Jatuh tempo default 7 hari setelah tanggal faktur, bisa diatur lewat env `SETTLEMENT_DUE_DAYS`.
5. Perintah bersifat idempotent. Jika faktur periode itu sudah ada dan statusnya masih `terbuka`, hanya total yang diperbarui. Jika sudah `ditagih` atau `dibayar`, tidak boleh diubah otomatis, cukup dicatat selisihnya di `catatan`.
6. Pengingat otomatis: H-3, H, dan H+3 dari jatuh tempo. Kirim email ke `partners.email_kontak` dan webhook `settlement.jatuh_tempo` (atau `settlement.ditagih` untuk pengingat awal).
7. Jika lewat jatuh tempo, status tetap `ditagih` dan partner diberi badge menunggak. Penonaktifan partner **tidak otomatis** secara default, hanya tombol manual di UI admin, kecuali env `SETTLEMENT_AUTO_SUSPEND=true`.
8. Bukti bayar diunggah marketplace lewat endpoint partner, lalu admin IklanKu memverifikasi dan menandai `dibayar`. Setelah `dibayar`, webhook `settlement.dibayar` dikirim ke partner.

---


## 1. KONTEKS SISTEM

Project ini adalah IklanKu (iklanin.eraciptadigital.com): Laravel + Sanctum + Midtrans.

Alur yang berjalan sekarang:

1. User partner memanggil `POST /api/v1/iklan` dengan Bearer token Sanctum.
2. Sistem menghitung `board_price` + `web_price = total_price`, membuat invoice, dan mengembalikan `snap_token` Midtrans milik IklanKu.
3. User membayar lewat Midtrans IklanKu.
4. `POST /api/midtrans/callback` (server-to-server dari Midtrans) mengubah `payments.status` dan `kampanye_iklans.payment_status` menjadi `paid`.
5. `verification_status` menjadi `menunggu_verifikasi_admin`, lalu admin memverifikasi di dashboard dan `is_active = true`, `verification_status = tayang`.

Status yang dipakai: `payment_status` = `pending|paid|failed`, `is_active` = boolean, `verification_status` = `menunggu_pembayaran|menunggu_verifikasi_admin|tayang|pembayaran_gagal`.

## 2. MASALAH YANG HARUS DISELESAIKAN

Ada aplikasi partner bernama **Marketplace Konsinyasi Pusat Bisnis UINSU** (selanjutnya disebut "marketplace").

Marketplace menagih pembayaran iklan ke pengiklan di Midtrans milik marketplace lebih dulu (satu pembayaran, termasuk biaya tayang aplikasi dan sewa sign board). Setelah pembayaran di marketplace `settlement`, marketplace mengirim data iklan ke IklanKu lewat jalur server-to-server.

Karena uang sudah diterima marketplace, IklanKu **tidak boleh** membuat invoice/snap token baru dan iklan harus **langsung dianggap LUNAS**, lalu masuk antrean verifikasi admin IklanKu. Verifikasi admin **tidak boleh dilewati**, karena verifikasi adalah kontrol konten, bukan kontrol pembayaran.

Jalur lama berbasis token user (`/api/v1/iklan` + Snap + callback Midtrans) **harus tetap berjalan tanpa perubahan perilaku**.

## 3. TUJUAN

Membuat jalur khusus partner terpercaya (server-to-server) sehingga:

1. Partner mendeklarasikan iklan yang sudah dibayar di sisi partner.
2. IklanKu mencatat pembayaran sebagai `paid` dengan sumber `partner` (bukan Midtrans IklanKu).
3. `verification_status` langsung `menunggu_verifikasi_admin`, `is_active = false`, `snap_token = null`.
4. IklanKu mencatat piutang `board_price` ke partner untuk rekap settlement bulanan.
5. Admin IklanKu tetap memverifikasi manual sebelum `tayang`.
6. IklanKu menagih `board_price` ke marketplace lewat **faktur bulanan otomatis** (scheduler), lengkap dengan jatuh tempo, pengingat, unggah bukti bayar, dan webhook settlement.

## 4. RUANG LINGKUP PEKERJAAN

1. Migrasi DB (tabel partner, settlement, kolom baru campaign dan payments).
2. Model, relasi, scope.
3. Middleware autentikasi partner + signature HMAC + anti replay.
4. Endpoint partner: create, detail, batal, settlement, unggah bukti bayar.
5. Service pencatatan pembayaran partner yang idempotent.
6. Webhook keluar (IklanKu -> marketplace) untuk perubahan status iklan dan settlement.
7. Faktur settlement bulanan otomatis: command `settlements:generate`, `settlements:remind`, scheduler, PDF, pengingat.
8. UI admin: badge sumber, panel pembayaran partner, CRUD partner, faktur settlement, verifikasi bukti bayar.
9. Feature test, dokumentasi API, contoh signature, runbook settlement.

## 5. SKEMA DATABASE

Baca dulu migrasi dan model yang ada. Nama tabel campaign di project ini kemungkinan `kampanye_iklans` dan pembayaran `payments` (cek aktual). Jangan menebak, sesuaikan dengan nama kolom yang ada. Semua migrasi wajib punya `down()` dan tidak boleh menghapus kolom lama.

### 5.1 Tabel `partners`

| Kolom | Tipe | Catatan |
|---|---|---|
| id | bigIncrements | primary |
| kode | string(50) unique | mis. `marketplace-uinsu` |
| nama | string(150) | nama partner |
| email_kontak | string(150) nullable | untuk notifikasi |
| api_key_prefix | string(16) | 8 karakter awal, untuk ditampilkan di UI |
| api_key_hash | string(255) | `Hash::make(api_key)` |
| hmac_secret_enc | text | `Crypt::encryptString(secret)` |
| callback_url | string(255) nullable | tujuan webhook keluar |
| allow_declare_paid | boolean default false | hanya partner ini boleh klaim lunas |
| allow_ip | json nullable | daftar IP/CIDR yang diizinkan |
| daily_amount_limit | decimal(15,2) nullable | batas nilai klaim per hari |
| status | enum('aktif','nonaktif') default 'aktif' | |
| last_used_at | timestamp nullable | |
| timestamps, softDeletes | | |

### 5.2 Tabel `partner_settlements`

| Kolom | Tipe | Catatan |
|---|---|---|
| id | bigIncrements | |
| partner_id | foreignId | constrained partners |
| periode | string(7) | format `YYYY-MM` |
| total_board_price | decimal(15,2) default 0 | kewajiban partner ke IklanKu |
| total_web_price | decimal(15,2) default 0 | porsi web (informasi) |
| jumlah_iklan | integer default 0 | |
| status | enum('terbuka','ditagih','menunggu_verifikasi_bayar','dibayar','dibatalkan') default 'terbuka' | |
| invoice_number | string(50) nullable | |
| jatuh_tempo | date nullable | |
| tanggal_tagih | date nullable | tanggal faktur terbit |
| dikirim_at | timestamp nullable | kapan email/webhook tagihan dikirim |
| reminder_count | integer default 0 | jumlah pengingat terkirim |
| bukti_bayar_url | string(255) nullable | bukti transfer dari marketplace |
| diverifikasi_oleh | foreignId nullable | user admin yang menandai lunas |
| dibayar_at | timestamp nullable | |
| catatan | text nullable | alasan koreksi, selisih, atau catatan admin |
| timestamps | | unique(partner_id, periode), index(status, jatuh_tempo) |

### 5.3 Kolom baru pada tabel campaign

| Kolom | Tipe | Catatan |
|---|---|---|
| source | enum('midtrans','partner','admin') default 'midtrans' | `partner` = prepaid |
| partner_id | foreignId nullable | constrained partners, nullOnDelete |
| partner_ref | string(255) nullable | ID iklan dari marketplace, mis. `MKP-1a2b3c4d` |
| partner_payment_ref | string(255) nullable | referensi pembayaran, mis. order Midtrans marketplace |
| partner_paid_at | timestamp nullable | waktu bayar di sisi partner |
| partner_payload | json nullable | payload mentah untuk audit dan rekonsiliasi |
| partner_cancelled_at | timestamp nullable | |
| partner_cancel_reason | string(255) nullable | |

Wajib: **unique index (partner_id, partner_ref)** untuk idempotensi, plus index pada `partner_ref` dan `partner_payment_ref`.

### 5.4 Kolom baru pada tabel `payments`

| Kolom | Tipe | Catatan |
|---|---|---|
| channel | enum('midtrans','partner') default 'midtrans' | |
| partner_id | foreignId nullable | |
| partner_payment_ref | string(255) nullable | |
| partner_proof_url | string(255) nullable | opsional, bukti bayar dari partner |
| partner_note | string(255) nullable | |

Wajib: unique index (partner_id, partner_payment_ref) bila memungkinkan, atau cek duplikat di service.

### 5.5 Tabel `partner_webhook_deliveries` (disarankan)

id, partner_id, event_id (uuid), event (string), payload json, attempts int, last_status int nullable, last_error text nullable, delivered_at timestamp nullable, timestamps. Unique (partner_id, event_id).

## 6. MODEL DAN RELASI

- `App\Models\Partner` (SoftDeletes): casts `allow_declare_paid` boolean, `allow_ip` array, `daily_amount_limit` decimal, `last_used_at` datetime. Helper `isAktif()`, `bolehKlaimLunas()`, scope `aktif()`.
- `App\Models\PartnerSettlement`: relasi `partner()`, casts tanggal.
- `App\Models\PartnerWebhookDelivery` bila dibuat.
- Campaign: relasi `partner()` belongsTo, casts `partner_payload` array, `partner_paid_at` datetime, scope `milikPartner($id)`.
- Payment: relasi `partner()`.

## 7. AUTENTIKASI PARTNER (SERVER-TO-SERVER)

Buat middleware `partner.signed` dan service `PartnerSignature`.

Header wajib pada setiap request partner:

| Header | Isi |
|---|---|
| `X-Partner-Key` | `kode` partner, mis. `marketplace-uinsu` |
| `X-Partner-Timestamp` | unix timestamp detik |
| `X-Partner-Nonce` | UUID v4, unik per request |
| `X-Partner-Signature` | hex HMAC-SHA256 |

Rumus signature (kanonik, urutan wajib sama):

```
string_ke_sign = METHOD + "\n"
               + PATH + "\n"                     // path lengkap tanpa query, mis. /api/partner/v1/iklan
               + TIMESTAMP + "\n"
               + NONCE + "\n"
               + SHA256_HEX(RAW_BODY)            // body mentah, string kosong untuk GET
signature = hash_hmac('sha256', string_ke_sign, hmac_secret)
```

Verifikasi berurutan:

1. Partner ditemukan lewat `kode` dan `status = aktif`. Jika tidak, `401 partner_unknown`.
2. Selisih `abs(now - timestamp) <= 300` detik. Jika lebih, `401 timestamp_expired`.
3. Nonce belum pernah dipakai: `Cache::add('partner:nonce:'.$nonce, 1, 600)`. Jika gagal, `409 nonce_reused`.
4. `hash_equals()` signature. Jika salah, `401 signature_invalid`.
5. `allow_declare_paid = true` untuk endpoint tulis. Jika tidak, `403 declare_paid_disabled`.
6. Jika `allow_ip` terisi, cocokkan IP request. Jika tidak cocok, `403 ip_not_allowed`.
7. Rate limit `60` request per menit per partner, balas `429` + header `Retry-After`.
8. Update `last_used_at`.

Simpan `api_key` dan `secret` dalam bentuk hash/terenkripsi. Secret **hanya ditampilkan sekali** saat dibuat atau dirotasi di UI admin.


## 8. ENDPOINT PARTNER

Base path baru: `/api/partner/v1` (di luar `/api/v1` user agar tidak tertukar), middleware `partner.signed`.

| Method | Endpoint | Fungsi |
|---|---|---|
| POST | `/api/partner/v1/iklan` | Buat iklan prepaid dari partner (idempotent) |
| GET | `/api/partner/v1/iklan/{partner_ref}` | Cek status iklan berdasarkan `partner_ref` |
| POST | `/api/partner/v1/iklan/{partner_ref}/batal` | Batalkan iklan partner (hanya jika belum tayang) |
| GET | `/api/partner/v1/settlements?periode=YYYY-MM` | Daftar faktur settlement partner |
| GET | `/api/partner/v1/settlements/{invoice_number}` | Detail satu faktur settlement |
| POST | `/api/partner/v1/settlements/{invoice_number}/bukti-bayar` | Unggah bukti transfer oleh partner |
| GET | `/api/partner/v1/ping` | Health check + verifikasi signature |

### 8.1 POST /api/partner/v1/iklan

Content-Type `multipart/form-data` bila mengirim file media, boleh `application/json` bila memakai `media_url`.

| Field | Wajib | Aturan |
|---|---|---|
| `partner_ref` | Ya | string maks 100, unik per partner. Marketplace mengirim `MKP-<8 karakter id iklan>` |
| `name` | Ya | string maks 255 |
| `description` | Tidak | string maks 2000 |
| `channels` | Tidak | array isi `board`, `web`, atau keduanya. Default `["board"]` |
| `boards` | Ya bila `channels` memuat `board` | array min 1: `{board_id, tanggal_mulai, tanggal_selesai}` |
| `web_price` | Ya bila `channels` memuat `web` | number >= 1 (Rupiah) |
| `media` | Tidak | file `jpg,jpeg,png,mp4,mov,avi`, maks 40 MB |
| `media_url` | Tidak | URL https, dipakai bila `media` tidak dikirim |
| `advertiser.name` | Ya | string maks 150 |
| `advertiser.email` | Ya | email valid, dipakai untuk memetakan pemilik iklan |
| `advertiser.phone` | Tidak | string maks 30 |
| `advertiser.company` | Tidak | string maks 150 |
| `payment.status` | Ya | harus `paid` |
| `payment.amount` | Ya | number, harus sama dengan `total_price` hasil hitung server |
| `payment.paid_at` | Ya | ISO-8601, tidak boleh lebih dari 5 menit di masa depan |
| `payment.method` | Ya | string bebas, mis. `midtrans_partner`, `transfer_manual` |
| `payment.reference` | Ya | referensi pembayaran partner, mis. `IKL-1234567890` |
| `payment.proof_url` | Tidak | URL bukti bayar |
| `payment.note` | Tidak | string maks 255 |
| `metadata` | Tidak | object bebas, disimpan di `partner_payload` |

Contoh body (bentuk JSON, untuk multipart field `boards`/`advertiser`/`payment` dikirim sebagai string JSON):

```json
{
  "partner_ref": "MKP-1a2b3c4d",
  "name": "Promo Akhir Tahun",
  "description": "Diskon besar akhir tahun",
  "channels": ["board", "web"],
  "boards": [{ "board_id": 3, "tanggal_mulai": "2026-12-01", "tanggal_selesai": "2026-12-07" }],
  "web_price": 250000,
  "advertiser": { "name": "PT Mitra", "email": "mitra@contoh.id", "phone": "08123456789" },
  "payment": {
    "status": "paid",
    "amount": 1300000,
    "paid_at": "2026-12-01T10:15:00+07:00",
    "method": "midtrans_partner",
    "reference": "IKL-998877",
    "proof_url": "https://marketplace.contoh.id/bukti/998877.pdf"
  }
}
```

Catatan implementasi: untuk multipart, hash body dihitung dari body mentah yang benar-benar dikirim (`file_get_contents('php://input')`). Sediakan contoh signer PHP di dokumentasi agar partner tidak salah.

Respons `201` (baru) atau `200` (replay `partner_ref` yang sama dengan payload identik):

```json
{
  "success": true,
  "message": "Iklan partner tercatat lunas, menunggu verifikasi admin",
  "data": {
    "campaign": {
      "id": 41,
      "partner_ref": "MKP-1a2b3c4d",
      "name": "Promo Akhir Tahun",
      "channels": ["board", "web"],
      "board_price": 1050000,
      "web_price": 250000,
      "total_price": 1300000,
      "payment_status": "paid",
      "payment_channel": "partner",
      "paid_at": "2026-12-01T10:15:00+07:00",
      "is_active": false,
      "verification_status": "menunggu_verifikasi_admin"
    },
    "payment": {
      "invoice_number": "INV-PTR-000041",
      "amount": 1300000,
      "status": "paid",
      "snap_token": null
    },
    "settlement": { "periode": "2026-12", "board_price_terutang": 1050000 },
    "replayed": false
  }
}
```

### 8.2 GET /api/partner/v1/iklan/{partner_ref}

Mengembalikan objek campaign yang sama seperti respons create, plus `verification_status`, `is_active`, `partner_paid_at`, `partner_cancelled_at`, `updated_at`. Dipakai partner untuk polling bila webhook gagal.

### 8.3 POST /api/partner/v1/iklan/{partner_ref}/batal

Body: `{"reason":"..."}`.
Aturan: hanya boleh jika `verification_status` bukan `tayang` dan `is_active = false`. Set `payment_status = failed`, `verification_status = pembayaran_gagal`, isi `partner_cancelled_at`, bebaskan jadwal board. Jika sudah tayang, balas `422 sudah_tayang`.


### 8.4 Faktur settlement bulanan (otomatis)

Perintah artisan: `php artisan settlements:generate {--periode=YYYY-MM} {--partner=} {--dry-run}`.

Alur perintah:

1. Default periode = bulan lalu (`now()->subMonthNoOverflow()->format('Y-m')`).
2. Ambil semua campaign `source = partner`, `payment_status = paid`, `partner_paid_at` di dalam rentang periode, dikelompokkan per `partner_id`.
3. Hitung `total_board_price`, `total_web_price`, `jumlah_iklan`.
4. `updateOrCreate` pada `(partner_id, periode)`. Jika baris baru: isi `status = terbuka`, `tanggal_tagih`, `jatuh_tempo = tanggal_tagih + SETTLEMENT_DUE_DAYS` (default 7), dan nomor invoice baru.
5. Jika baris sudah ada dan `status = terbuka`, perbarui total dan `jumlah_iklan`, jangan ubah nomor invoice.
6. Jika `status` sudah `ditagih` atau `dibayar`, jangan ubah nominal. Bila total hasil hitung berbeda, tambahkan catatan selisih ke `catatan` dan kirim notifikasi internal ke admin.
7. Setelah baris baru atau perubahan total selesai, kirim email ke `partners.email_kontak` (lampirkan PDF faktur) dan webhook `settlement.ditagih`, lalu ubah `status = ditagih` dan isi `dikirim_at`. Jika pengiriman gagal, biarkan `terbuka` agar dicoba lagi pada run berikutnya.
8. Transaksi dibungkus `DB::transaction`, aman dijalankan berulang (`--dry-run` tidak menulis apa pun).
9. Daftarkan scheduler di `routes/console.php` atau `Kernel::schedule`: `$schedule->command('settlements:generate')->dailyAt('01:00');` dan `$schedule->command('settlements:remind')->dailyAt('08:00');`.

Format respons (endpoint `GET /api/partner/v1/settlements?periode=2026-12`):

```json
{
  "success": true,
  "data": [
    {
      "invoice_number": "SETTLE/marketplace-uinsu/202612/0001",
      "periode": "2026-12",
      "jumlah_iklan": 4,
      "total_board_price": 4200000,
      "total_web_price": 1000000,
      "status": "ditagih",
      "tanggal_tagih": "2027-01-01",
      "jatuh_tempo": "2027-01-08",
      "dibayar_at": null,
      "bukti_bayar_url": null,
      "jumlah_terlambat_hari": 0
    }
  ],
  "meta": { "current_page": 1, "per_page": 15, "total": 1, "last_page": 1 }
}
```

### 8.5 POST /api/partner/v1/settlements/{invoice_number}/bukti-bayar

Content-Type `multipart/form-data`.

| Field | Wajib | Aturan |
|---|---|---|
| `bukti` | Ya | file `jpg,jpeg,png,pdf`, maks 5 MB |
| `transfer_at` | Ya | tanggal transfer, tidak boleh masa depan |
| `bank_pengirim` | Tidak | string maks 100 |
| `nominal` | Ya | number, harus sama dengan `total_board_price` |
| `catatan` | Tidak | string maks 255 |

Respons `200`: status faktur berubah menjadi `menunggu_verifikasi_bayar` (status internal baru, tetap dihitung belum lunas), `bukti_bayar_url` terisi. Admin IklanKu memverifikasi lalu menandai `dibayar`.

Jika `nominal` tidak sama, balas `422 nominal_tidak_sesuai` dengan `expected_total`. Jika faktur sudah `dibayar`, balas `409 sudah_dibayar`.


## 9. ATURAN BISNIS WAJIB

1. **Hitung ulang harga di server.** `board_price` dihitung dari tarif board, `total_price = board_price + web_price`. Jangan percaya `total_price` kiriman partner.
2. **Cocokkan nominal.** `payment.amount` harus sama persis dengan `total_price`. Jika beda, `422` dengan `code: amount_mismatch` dan sertakan `expected_total`.
3. **Jangan buat Snap token.** `snap_token` harus `null`, `payments.channel = partner`, dan tidak boleh ada panggilan Midtrans pada jalur ini.
4. **Jangan lewati verifikasi.** `is_active = false`, `verification_status = menunggu_verifikasi_admin`. Hanya admin IklanKu yang boleh mengubah ke `tayang`.
5. **Idempotensi.** `partner_ref` unik per partner. Replay dengan payload sama: `200` dan `replayed: true`, tanpa membuat campaign, payment, atau mutasi data baru. Replay dengan payload berbeda untuk `partner_ref` yang sama: `409 partner_ref_conflict`.
6. **Validasi slot.** Board harus aktif, `tanggal_selesai >= tanggal_mulai`, dan tidak bentrok dengan campaign `paid` di board yang sama. Bentrok: `422 slot_conflict` + daftar konflik.
7. **Batas durasi dan tanggal.** Tolak jika durasi melebihi batas maksimum yang berlaku (mis. 90 hari) dan tanggal mulai lebih dari 1 tahun ke depan.
8. **Pemilik iklan.** Cari user IklanKu dengan email `advertiser.email`. Jika tidak ada, buat user role `user`, status aktif, password acak, lalu tautkan ke campaign agar pengiklan bisa melihat iklannya di dashboard IklanKu. Jangan pernah menampilkan atau mengirim password ke partner.
9. **Batas nilai harian.** Jika `daily_amount_limit` partner diisi dan total klaim `paid` hari itu akan melebihi batas, tolak `422 daily_limit_exceeded`.
10. **Audit.** Simpan payload mentah (tanpa header sensitif) ke `partner_payload` dan audit log (`partner_id`, `partner_ref`, `total_price`, IP, user agent).
11. **Konten.** Nama dan deskripsi tetap melewati validasi dasar. Verifikasi konten tetap dilakukan admin. Sediakan alasan penolakan yang bisa dibaca partner.
12. **Webhook.** Perubahan status wajib memicu webhook keluar dan tidak boleh memblokir respons utama (pakai queue atau `afterCommit`).

## 10. WEBHOOK KELUAR (IKLANIN -> MARKETPLACE)

Kirim `POST` ke `partners.callback_url` untuk event:

| Event | Kapan |
|---|---|
| `iklan.dibuat` | Setelah campaign partner berhasil dicatat lunas |
| `iklan.terverifikasi` | Admin memverifikasi, `is_active = true`, `verification_status = tayang` |
| `iklan.ditolak` | Admin menolak verifikasi, sertakan `reason` |
| `iklan.dibatalkan` | Partner membatalkan iklan |
| `iklan.selesai` | Masa tayang berakhir |
| `settlement.ditagih` | Faktur bulanan baru terbit, sertakan `invoice_number`, `periode`, `total_board_price`, `jatuh_tempo` |
| `settlement.jatuh_tempo` | Pengingat H-3, H, dan H+3, sertakan sisa hari |
| `settlement.dibayar` | Admin IklanKu memverifikasi bukti bayar dan menandai lunas |

Payload:

```json
{
  "event": "iklan.terverifikasi",
  "event_id": "8c1f2f3a-9d55-4f11-9d63-0b7c3f9b1e22",
  "occurred_at": "2026-12-01T12:00:00+07:00",
  "partner_ref": "MKP-1a2b3c4d",
  "campaign": {
    "id": 41,
    "name": "Promo Akhir Tahun",
    "payment_status": "paid",
    "is_active": true,
    "verification_status": "tayang",
    "paid_at": "2026-12-01T10:15:00+07:00",
    "tanggal_mulai": "2026-12-01",
    "tanggal_selesai": "2026-12-07",
    "boards": [{ "id": 3, "name": "Videotron Depan" }],
    "stats": { "play_count": 0, "people_count": 0, "impression": 0 }
  },
  "reason": null
}
```

Ketentuan:

- Header signature memakai rumus kanonik yang sama (bagian 7) dengan `PATH` = path callback di sisi partner tidak diketahui, jadi gunakan bentuk: `POST + "\n" + "iklan.terverifikasi" + "\n" + event_id + "\n" + timestamp + "\n" + sha256(body)`. Dokumentasikan rumus ini eksplisit ke partner.
- Kirim juga `X-Partner-Event`, `X-Partner-Timestamp`, `X-Partner-Signature`.
- Retry maksimal 5 kali dengan backoff 1, 5, 15, 60, 180 menit. Simpan hasil ke `partner_webhook_deliveries`.
- Partner wajib idempotent berdasarkan `event_id`. Jika partner membalas `2xx`, anggap selesai.
- Timeout 5 detik. Kegagalan tidak boleh mengubah status campaign.


## 11. UI ADMIN IKLANIN

1. **Daftar iklan**: tambah badge sumber (`Midtrans` / `Marketplace prepaid` / `Admin`), kolom `partner_ref`, dan filter sumber.
2. **Detail iklan**: panel pembayaran menampilkan channel partner, `paid_at`, `partner_ref`, `payment.reference`, `proof_url`. Tidak ada snap token pada sumber partner.
3. **Aksi verifikasi**: perilaku lama dipertahankan. Tombol verifikasi hanya aktif bila `payment_status = paid`. Sediakan tombol tolak dengan alasan wajib.
4. **Menu Partner**: CRUD partner, tampilkan `api_key_prefix`, tombol rotasi key dan secret (secret tampil sekali), toggle `allow_declare_paid`, isi `callback_url`, `allow_ip`, `daily_amount_limit`, status aktif/nonaktif.
5. **Menu Settlement**: daftar faktur per partner dan periode (`YYYY-MM`) berisi jumlah iklan, `total_board_price`, `total_web_price`, status, `tanggal_tagih`, `jatuh_tempo`, dan sisa hari. Aksi: lihat rincian iklan dalam faktur, unduh PDF, kirim ulang email, ekspor CSV.
6. **Pembuatan faktur otomatis**: tombol "Jalankan sekarang" yang memanggil `settlements:generate --periode=YYYY-MM`, plus tampilan status scheduler terakhir berjalan. Pembuatan rutin tetap otomatis pukul 01:00 setiap tanggal 1.
7. **Verifikasi bukti bayar**: admin melihat `bukti_bayar_url`, `transfer_at`, `nominal`, lalu menekan "Tandai lunas" (isi `dibayar_at`, `diverifikasi_oleh`) atau "Tolak bukti" dengan alasan. Aksi ini memicu webhook `settlement.dibayar`.
8. **Peringatan piutang**: badge menunggak untuk faktur `ditagih` atau `menunggu_verifikasi_bayar` yang lewat `jatuh_tempo`, daftar pengingat yang sudah terkirim (`reminder_count`), dan tombol manual "Nonaktifkan partner sementara" (default tidak otomatis).

## 12. FEATURE TEST WAJIB

Buat test dengan database bersih dan helper untuk menandatangani request.

1. `partner_can_create_prepaid_iklan`: signature valid, payload lengkap, respons 201, campaign `payment_status = paid`, `channel = partner`, `snap_token = null`, `is_active = false`, `verification_status = menunggu_verifikasi_admin`, user advertiser terbentuk.
2. `create_is_idempotent_by_partner_ref`: kirim dua kali payload sama, campaign tetap 1, payment tetap 1, respons kedua 200 dengan `replayed: true`.
3. `same_partner_ref_with_different_payload_returns_409`.
4. `invalid_signature_rejected_401`.
5. `expired_timestamp_rejected_401`.
6. `reused_nonce_rejected_409`.
7. `partner_without_allow_declare_paid_gets_403`.
8. `amount_mismatch_returns_422_with_expected_total`.
9. `slot_conflict_returns_422`.
10. `web_price_required_when_channel_web`.
11. `partner_can_cancel_before_tayang` dan `cancel_blocked_after_tayang`.
12. `admin_verification_turns_tayang_and_fires_webhook` (assert queue job atau fake HTTP call).
13. `get_prepaid_iklan_by_partner_ref_returns_status`.
14. `settlement_report_sums_board_price_per_period`.
15. `daily_limit_exceeded_returns_422` bila fitur limit dipakai.
16. `settlements_generate_creates_monthly_invoice`: dua campaign partner paid di bulan yang sama menghasilkan satu faktur dengan total benar.
17. `settlements_generate_is_idempotent`: jalankan dua kali, faktur dan nomor invoice tidak berubah, `jumlah_iklan` tidak dobel.
18. `settlements_generate_skips_paid_invoice`: faktur berstatus `dibayar` tidak diubah nominalnya, selisih dicatat di `catatan`.
19. `settlement_due_date_uses_env_days`: `jatuh_tempo = tanggal_tagih + SETTLEMENT_DUE_DAYS`.
20. `partner_can_upload_bukti_bayar`: status menjadi `menunggu_verifikasi_bayar`, nominal salah ditolak `422`, unggah ulang setelah `dibayar` ditolak `409`.
21. `admin_marks_settlement_paid_and_fires_webhook`: status `dibayar`, `dibayar_at` terisi, event `settlement.dibayar` masuk queue.
22. `settlement_reminder_sent_at_h3_h_h3`: command `settlements:remind` menaikkan `reminder_count` dan mengirim webhook `settlement.jatuh_tempo` sesuai jadwal.

Jalankan `php artisan test` sampai hijau. Jangan mengubah test lama.

## 13. KRITERIA SELESAI (ACCEPTANCE)

- [ ] Endpoint lama `/api/v1/iklan` + Snap + callback Midtrans tetap berjalan dan test lamanya tetap lulus.
- [ ] Endpoint partner baru bisa dipakai dengan signature valid dan menolak semua variasi signature salah.
- [ ] Iklan partner tercatat `paid` tanpa snap token dan tanpa memanggil Midtrans.
- [ ] Verifikasi admin tetap wajib sebelum `tayang`.
- [ ] Idempotensi terbukti lewat test replay.
- [ ] Piutang `board_price` per partner per bulan bisa dilihat dan diekspor.
- [ ] Faktur settlement bulanan dibuat otomatis oleh scheduler tanggal 1, idempotent, dan punya jatuh tempo yang bisa diatur.
- [ ] Marketplace bisa mengunduh faktur, mengunggah bukti bayar, dan menerima webhook `settlement.ditagih` serta `settlement.dibayar`.
- [ ] Pengingat H-3, H, dan H+3 berjalan lewat command `settlements:remind`.
- [ ] Webhook keluar terkirim, tercatat, dan bisa di-retry.
- [ ] Dokumentasi `API_PARTNER_V1.md` diperbarui (bagian baru: Jalur Partner Prepaid) dengan curl, contoh signature PHP, dan contoh respons.
- [ ] Tidak ada data lama yang rusak. Migrasi reversible.

## 14. LARANGAN

- Jangan set `is_active = true` otomatis pada jalur partner.
- Jangan melewati verifikasi admin.
- Jangan mempercayai `total_price` atau `payment.amount` tanpa hitung ulang.
- Jangan membuat snap token atau invoice Midtrans pada jalur partner.
- Jangan mengubah kontrak respons endpoint lama.
- Jangan memakai karakter em dash di kode, komentar, view, atau dokumentasi. Gunakan koma, titik dua, tanda hubung biasa, atau titik.
- Jangan menyimpan secret partner dalam plaintext.
- Jangan mengekspos `api_key_hash`, `hmac_secret_enc`, atau password user di response mana pun.

## 15. DEFINISI ENV (CONTOH)

```
PARTNER_MARKETPLACE_KODE=marketplace-uinsu
PARTNER_MARKETPLACE_API_KEY=<generate>
PARTNER_MARKETPLACE_HMAC_SECRET=<generate>
PARTNER_MARKETPLACE_CALLBACK_URL=https://marketplace.contoh.id/api/v1/partner/iklanin/webhook
SETTLEMENT_DUE_DAYS=7
SETTLEMENT_AUTO_SUSPEND=false
SETTLEMENT_REMIND_DAYS=3
SETTLEMENT_INVOICE_PREFIX=SETTLE
```

Nilai asli disimpan di tabel `partners`, env hanya untuk seeder atau pembuatan awal.


## 16. KONTEKS DATA YANG DIKIRIM MARKETPLACE (REFERENSI)

Marketplace sudah punya klien `IklaninService` dan mengirim bundle seperti ini (kode aktual):

```php
$iklanin->createIklan([
    'name' => $row->judul,
    'description' => $row->deskripsi ?: $row->judul,
    'channels' => ['board', 'web'],
    'web_price' => (int) round((float) $row->biaya),   // biaya tayang aplikasi
    'partner_ref' => 'MKP-' . substr((string) $row->id, 0, 8),
    'boards' => $items,                                 // [{board_id, tanggal_mulai, tanggal_selesai}]
], storage_path('app/public/' . $row->gambar), $userId);
```

Pada konsep prepaid, marketplace menambahkan:

```json
{
  "partner_ref": "MKP-1a2b3c4d",
  "payment": {
    "status": "paid",
    "amount": 1300000,
    "paid_at": "2026-12-01T10:15:00+07:00",
    "method": "midtrans_partner",
    "reference": "IKL-1234567890",
    "proof_url": "https://.../bukti.pdf"
  },
  "advertiser": { "name": "Nama Pengiklan", "email": "pengiklan@example.com", "phone": "0812..." }
}
```

`partner_ref` dibentuk dari ID iklan marketplace dan dipakai sebagai kunci idempotensi, jadi formatnya tidak boleh diubah sembarangan oleh IklanKu.

## 17. PERUBAHAN DI SISI MARKETPLACE (BUKAN TUGAS PROJECT INI, TAPI PERLU DISEPAKATI)

Supaya konsep konsisten, marketplace harus:

1. Tidak lagi memanggil `POST /iklan` saat user submit. Simpan dulu iklan di marketplace dengan status `menunggu` pembayaran.
2. Menagih satu kali di Midtrans marketplace: `biaya tayang aplikasi + estimasi board_price` (estimasi dari `POST /pricing/estimate`).
3. Saat callback Midtrans marketplace `settlement`, baru memanggil `POST /api/partner/v1/iklan` dengan `payment.status = paid`.
4. Menyimpan `signboard_invoice` dari respons IklanKu dan menampilkan status verifikasi dari webhook atau `GET /iklan/{partner_ref}`.
5. Menyediakan endpoint penerima webhook `POST /api/v1/partner/iklanin/webhook` untuk menyinkronkan `tayang` dan `ditolak`.
6. Menyelesaikan kewajiban `board_price` ke IklanKu sesuai faktur settlement bulanan. Alur yang harus disiapkan: terima webhook `settlement.ditagih`, simpan nomor faktur dan jatuh tempo, unduh PDF, transfer `total_board_price` ke rekening IklanKu, unggah bukti lewat `POST /api/partner/v1/settlements/{invoice}/bukti-bayar`, lalu simpan status sampai menerima webhook `settlement.dibayar`.
7. Menyimpan `payment.reference` = order Midtrans marketplace agar rekonsiliasi dua arah mudah.
8. Menampilkan menu Keuangan Iklan di admin marketplace: daftar faktur settlement, status, jatuh tempo, bukti bayar, dan total piutang ke IklanKu.
9. Menyediakan pengingat internal (email/notifikasi admin keuangan) saat faktur `settlement.ditagih` masuk atau mendekati jatuh tempo.

## 18. CONTOH SIGNER (PHP) UNTUK DOKUMENTASI

```php
function signPartnerRequest(
    string $method,
    string $path,
    string $rawBody,
    int $timestamp,
    string $nonce,
    string $secret
): string {
    $payload = strtoupper($method) . "\n"
        . $path . "\n"
        . $timestamp . "\n"
        . $nonce . "\n"
        . hash('sha256', $rawBody);

    return hash_hmac('sha256', $payload, $secret);
}
```

Contoh pemakaian:

```php
$ts = time();
$nonce = (string) Str::uuid();
$signature = signPartnerRequest('POST', '/api/partner/v1/iklan', $rawBody, $ts, $nonce, $secret);
```

## 19. RISIKO DAN MITIGASI

| Risiko | Mitigasi |
|---|---|
| Partner mengklaim lunas padahal tidak | Hanya partner whitelist (`allow_declare_paid`), signature HMAC, limit harian, audit, dan laporan piutang |
| Request diulang sehingga iklan dobel | Unique `(partner_id, partner_ref)` + respons replay 200 |
| Nominal tidak sesuai | Hitung ulang di server, tolak `amount_mismatch` |
| Piutang menumpuk | Faktur bulanan otomatis, jatuh tempo 7 hari, pengingat H-3/H/H+3, badge menunggak, nonaktifkan partner manual (otomatis hanya jika `SETTLEMENT_AUTO_SUSPEND=true`) |
| Faktur dobel saat scheduler dijalankan ulang | Unique `(partner_id, periode)` + perintah idempotent + `--dry-run` |
| Nominal faktur berubah setelah terbit | Faktur `ditagih`/`dibayar` tidak boleh diubah otomatis, selisih dicatat di `catatan` dan diberitahukan ke admin |
| Webhook hilang | Retry berjenjang + endpoint `GET` untuk polling |
| Verifikasi terlewat | `is_active` tetap false sampai admin verifikasi |
| Penyalahgunaan endpoint | Rate limit, IP allowlist opsional, log setiap request |

## 20. URUTAN PENGERJAAN YANG DISARANKAN

1. Migrasi dan model.
2. Seeder partner contoh (`marketplace-uinsu`) dengan key dan secret yang dicetak ke console sekali.
3. Middleware signature + test signature.
4. Service `PartnerIklanService` (hitung harga, validasi slot, idempotensi, pencatatan payment).
5. Controller dan route partner.
6. Service `SettlementService` + command `settlements:generate` dan `settlements:remind` + scheduler.
7. Endpoint settlement partner: daftar, detail, unggah bukti bayar.
8. Webhook keluar + job retry (iklan dan settlement).
9. UI admin (badge, partner, faktur settlement, verifikasi bukti bayar).
10. Test lengkap, lalu dokumentasi API dan runbook settlement bulanan.


## 21. RUNBOOK SETTLEMENT BULANAN (WAJIB DIBUAT DI DOKUMENTASI)

| Waktu | Aksi | Pelaksana |
|---|---|---|
| Tanggal 1, 01:00 | Scheduler `settlements:generate` membuat faktur periode bulan lalu, status `terbuka` lalu `ditagih`, email + webhook `settlement.ditagih` terkirim | Sistem |
| Tanggal 1, 08:00 | Admin memeriksa daftar faktur, memastikan total cocok dengan rekap campaign partner | Admin Keuangan IklanKu |
| H-3, H, H+3 | `settlements:remind` mengirim pengingat ke `email_kontak` dan webhook `settlement.jatuh_tempo` | Sistem |
| Setelah transfer | Marketplace mengunggah bukti bayar, status `menunggu_verifikasi_bayar` | Admin Marketplace |
| Verifikasi | Admin IklanKu mencocokkan nominal dan mutasi rekening, menandai `dibayar`, webhook `settlement.dibayar` terkirim | Admin Keuangan IklanKu |
| Lewat jatuh tempo | Badge menunggak, eskalasi ke Manajer, opsi nonaktifkan partner manual | Admin IklanKu |

Aturan rekonsiliasi:

1. Total `board_price` pada faktur harus sama dengan jumlah `board_price` semua campaign partner `paid` di periode tersebut.
2. `total_web_price` hanya informasi porsi web, tidak ditagihkan ke marketplace.
3. Selisih pembulatan maksimal Rp 1 dianggap cocok. Lebih dari itu, faktur ditolak verifikasinya dan admin menghubungi marketplace.
4. Semua bukti bayar disimpan minimal 5 tahun.


Setelah selesai, laporkan: file yang diubah, migrasi yang dibuat, cara membuat partner baru, contoh request yang sudah dites, hasil `php artisan test`, dan contoh keluaran `settlements:generate --dry-run`.

