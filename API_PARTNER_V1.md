# IklanKu — Dokumentasi Partner REST API v1

> **PENTING — dibaca dulu oleh tim aplikasi partner:**
> **User TIDAK PERLU memasukkan kredensial IklanKu (email/password IklanKu) ke dalam aplikasi partner.**
> User hanya daftar/login **satu kali di aplikasi partner** dengan akun partner-nya.
> Aplikasi partner yang **otomatis membuatkan akun IklanKu di balik layar** (diam-diam, tanpa
> sepengetahuan user) lalu menyimpan tokennya — lihat bagian
> [5.6 Auto-Provisioning](#56-auto-provisioning-user-tanpa-kredensial-iklanku-opsi-1).
> Tidak ada form "hubungkan akun IklanKu", tidak ada password IklanKu yang ditampilkan ke user.

> Satu-satunya file dokumentasi resmi untuk aplikasi pihak ketiga yang terhubung ke IklanKu.
> Mencakup: autentikasi, katalog lokasi & board, estimasi bundle, pembuatan iklan,
> status verifikasi, history pembayaran, rate limit, auto-provisioning, dan flow end-to-end.

## Base URL

| Lingkungan | Base URL API |
|---|---|
| **Production (hosting)** | `https://iklanin.eraciptadigital.com/api/v1` |
| Lokal (development) | `http://localhost:8000/api/v1` |

> Seluruh path di dokumen ini relatif terhadap Base URL.
> Contoh: `POST /auth/login` = `POST https://iklanin.eraciptadigital.com/api/v1/auth/login`.
> Di contoh curl bawah, ganti `BASE` sesuai lingkungan:
> `BASE=https://iklanin.eraciptadigital.com/api/v1` (hosting)
> atau `BASE=http://localhost:8000/api/v1` (lokal).

- Format request/response: JSON (`Content-Type: application/json`, `Accept: application/json`).
- Upload media memakai `multipart/form-data`.
- Versi: `v1` | Status: `stable` | Auth: Laravel Sanctum Bearer Token (30 hari).

---

## Daftar Isi

1. [Alur Integrasi](#1-alur-integrasi)
2. [Autentikasi](#2-autentikasi)
3. [Konvensi Umum](#3-konvensi-umum)
4. [Ringkasan Endpoint](#4-ringkasan-endpoint)
5. [Auth & Rate Limit](#5-auth--rate-limit)
   - [5.6 Auto-Provisioning: User Tanpa Kredensial IklanKu](#56-auto-provisioning-user-tanpa-kredensial-iklanku-opsi-1)
6. [Lokasi](#6-lokasi-publik)
7. [Board & Biaya](#7-board--biaya-publik)
8. [Estimasi Harga Bundle](#8-estimasi-harga-bundle-publik)
9. [Iklan](#9-iklan--)
10. [Pembayaran](#10-pembayaran--)
11. [Status & Lifecycle](#11-status--lifecycle)
12. [Error Handling](#12-error-handling)
13. [Contoh End-to-End](#13-contoh-end-to-end-curl)
14. [Lampiran](#14-lampiran)

---

## 1. Alur Integrasi

```
1. Register/Login      -> POST /auth/register atau /auth/login  -> simpan token (30 hari)
2. Lihat katalog       -> GET /lokasi, GET /boards (PUBLIK, tanpa token)
3. Hitung bundle       -> POST /pricing/estimate {channels, items, web_price}
                         -> board_total (dari IklanKu) + web_price (dari partner) = grand_total
4. Buat iklan bundle   -> POST /iklan {channels:["board","web"], boards, web_price, partner_ref}
                         -> dapat invoice + snap_token (1x bayar Midtrans IklanKu, sandbox)
5. Bayar               -> tampilkan Midtrans Snap pakai snap_token di aplikasi partner
6. Callback Midtrans   -> otomatis via POST /api/midtrans/callback (server-to-server, bukan oleh partner)
7. Verifikasi admin    -> cek GET /iklan/{id}/verifikasi (menunggu_verifikasi_admin -> tayang)
8. Pantau              -> GET /payments (history), GET /iklan/{id}/stats (impresi)
```

Iklan **tayang (board + web)** hanya jika `payment_status = paid` **DAN** `is_active = true` (diverifikasi admin IklanKu).
Satu status berlaku untuk kedua media (bundle).

---

## 2. Autentikasi

- Type: **Bearer Token (Laravel Sanctum)**.
- Token milik **user aplikasi partner (end user)**, bukan milik aplikasi partner.
  Aplikasi partner hanya menyimpan & meneruskan token tiap user.
- **User TIDAK memasukkan kredensial IklanKu ke aplikasi partner.** Akun IklanKu dibuatkan
  otomatis oleh aplikasi partner (lihat 5.6) — user hanya tahu akun partner-nya.
- Cara dapat: `POST /auth/register` atau `POST /auth/login` -> ambil `data.token`.
- Cara pakai: header `Authorization: Bearer <token>` pada setiap endpoint bertanda 🔒.
- **Masa berlaku token: 30 hari** sejak diterbitkan (`data.expires_at`, ISO-8601).
  Setelah lewat, API menjawab `401 Unauthenticated` — aplikasi partner **wajib login ulang**
  (simpan email+password dengan aman / minta user login lagi, lalu ganti token lama dengan yang baru).
- `logout` menghapus token saat ini (langsung tidak bisa dipakai lagi).
- Akun yang `status = 0` (dinonaktifkan admin) tidak bisa login (403).

```http
Authorization: Bearer 2|uP1w00tbzJcdnG0EuKkCKjAwyeSYKVhvMzcdyjBQ804630e6
Accept: application/json
```

---

## 3. Konvensi Umum

### 3.1 Format sukses

```json
{ "success": true, "data": {}, "message": "..." }
```

List memakai paginasi:

```json
{
  "success": true,
  "data": [ {"id": 1} ],
  "meta": { "current_page": 1, "per_page": 15, "total": 42, "last_page": 3 }
}
```

### 3.2 Format error

| HTTP | Arti | Bentuk body |
|---|---|---|
| 401 | Tanpa token / token salah / **token kedaluwarsa (lewat 30 hari)** | `{"message": "Unauthenticated."}` → **login ulang** via `POST /auth/login` (lihat 5.5) |
| 403 | Token valid tapi dilarang / akun nonaktif | `{"success": false, "message": "..."}` |
| 404 | Data tidak ditemukan | `{"success": false, "message": "..."}` |
| 422 | Validasi gagal | `{"message": "...", "errors": {"field": ["..."]}}` atau `{"success": false, "message": "..."}` |
| 429 | **Rate limit terlampaui** (login 10x/mnt, lainnya 120x/mnt) | Header `Retry-After: <detik>` → tunggu lalu ulangi (lihat 5.5) |
| 500 | Error server | `{"success": false, "message": "..."}` |

### 3.3 Aturan umum

- Tanggal: `YYYY-MM-DD` (contoh `2026-12-01`). Datetime dibalas ISO-8601.
- Uang dalam **Rupiah (number, tanpa titik)**, contoh `100000`.
- `per_page` default `15`, maksimal `100`.
- Harga board: API menampilkan **dua field identik**: `harga_per_hari` dan `price_per_day` (alias kompatibilitas).
- Booking yang bertabrakan tanggal pada board yang sama **ditolak** (hanya booking `paid` yang mengunci slot).
- Rumus bundle: `grand_total (= total_price) = board_price + web_price`.
  `board_price` dihitung server IklanKu, `web_price` ditentukan aplikasi partner.

---

## 4. Ringkasan Endpoint

| # | Method | Endpoint | Auth | Fungsi |
|---|---|---|---|---|
| 1 | POST | `/auth/register` | — | Daftar akun partner, langsung dapat token |
| 2 | POST | `/auth/login` | — | Login, dapat token 30 hari |
| 3 | GET | `/auth/me` | 🔒 | Profil user login |
| 4 | POST | `/auth/logout` | 🔒 | Hapus token saat ini |
| 5 | GET | `/lokasi` | — | Daftar lokasi board |
| 6 | GET | `/lokasi/{id}` | — | Detail lokasi + board-nya |
| 7 | GET | `/boards` | — | Daftar board + biaya sewa harian |
| 8 | GET | `/boards/{id}` | — | Detail board + jadwal booking |
| 9 | GET | `/boards/{id}/availability` | — | Cek ketersediaan + estimasi biaya |
| 10 | POST | `/pricing/estimate` | — | Estimasi bundle board + web |
| 11 | GET | `/iklan` | 🔒 | List iklan milik user |
| 12 | POST | `/iklan` | 🔒 | Buat iklan bundle + invoice + snap |
| 13 | GET | `/iklan/{id}` | 🔒 | Detail iklan |
| 14 | GET | `/iklan/{id}/verifikasi` | 🔒 | Status verifikasi + timeline |
| 15 | GET | `/iklan/{id}/stats` | 🔒 | Statistik tayang (impresi) |
| 16 | GET | `/payments` | 🔒 | History pembayaran |
| 17 | GET | `/payments/{invoice}` | 🔒 | Detail pembayaran + snap token |
| 18 | POST | `/iklan/{id}/pay` | 🔒 | Generate ulang snap token |

Rate limit: login/register 10x/mnt, katalog publik 120x/mnt, endpoint login 120x/mnt (detail: 5.5).
Webhook `POST /api/midtrans/callback` (di luar prefix v1, 60x/mnt) hanya untuk server Midtrans.
## 5. Auth & Rate Limit

### 5.1 POST /auth/register

Mendaftarkan akun partner baru (role otomatis `user`, status aktif). Langsung dapat token.

**Request — JSON:**

| Field | Wajib | Aturan |
|---|---|---|
| `name` | Ya | string, maks 255 |
| `email` | Ya | email valid, unik |
| `password` | Ya | min 8 karakter |
| `password_confirmation` | Ya | harus sama dengan `password` |
| `no_wa` | Tidak | string, maks 30 |

```bash
BASE=https://iklanin.eraciptadigital.com/api/v1
curl -X POST $BASE/auth/register \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"name":"PT Mitra","email":"mitra@contoh.id","password":"rahasia123","password_confirmation":"rahasia123","no_wa":"081234567890"}'
```

**Response `201`:**

```json
{
  "success": true,
  "message": "Registrasi berhasil",
  "data": {
    "user": { "id": 5, "name": "PT Mitra", "email": "mitra@contoh.id", "role": "user", "no_wa": "081234567890", "foto": null },
    "token": "5|abc...xyz",
    "token_type": "Bearer",
    "expires_at": "2026-12-21T03:47:25+07:00",
    "expires_in_days": 30
  }
}
```

> `expires_at` = token tidak berlaku lagi setelah tanggal itu. `expires_in_days` = 30.
> Pola yang disarankan: simpan `token` + `expires_at`; sebelum request, jika `now() >= expires_at - 1 hari`, panggil `/auth/login` dulu untuk dapat token baru.

Email sudah terdaftar -> `422 {"message": ..., "errors": {"email": ["The email field is required..."]}}`.

### 5.2 POST /auth/login

**Request — JSON:** `{ "email": "mitra@contoh.id", "password": "rahasia123" }`

```bash
BASE=https://iklanin.eraciptadigital.com/api/v1
curl -X POST $BASE/auth/login \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"email":"mitra@contoh.id","password":"rahasia123"}'
```

**Response `200`:** sama seperti register (`Login berhasil` + `data.token` + `data.expires_at` + `data.expires_in_days = 30`).
Setiap login menerbitkan **token baru yang berlaku 30 hari** (token lama tetap berlaku sampai masa berlakunya habis / di-logout).
Kredensial salah -> `422 {"message":"...","errors":{"email":["Email atau password salah."]}}`.
Akun nonaktif -> `403 {"success":false,"message":"Akun dinonaktifkan. Hubungi admin."}`.
Token kedaluwarsa dipakai -> `401 {"message":"Unauthenticated."}` → solusinya: **login ulang**.

### 5.3 GET /auth/me 🔒

```bash
BASE=https://iklanin.eraciptadigital.com/api/v1
curl $BASE/auth/me -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

**Response `200`:**

```json
{ "success": true, "data": { "id": 5, "name": "PT Mitra", "email": "mitra@contoh.id", "role": "user", "no_wa": "081234567890", "foto": null } }
```

### 5.4 POST /auth/logout 🔒

```bash
BASE=https://iklanin.eraciptadigital.com/api/v1
curl -X POST $BASE/auth/logout -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

**Response `200`:** `{ "success": true, "message": "Logout berhasil" }`

### 5.5 Rate Limit & Cara Akses yang Benar

Semua endpoint v1 dibatasi per IP (HTTP `429 Too Many Requests` + header `Retry-After` bila lewat):

| Grup | Batas | Berlaku untuk |
|---|---|---|
| Login & register | **10x/menit** | `POST /auth/login`, `POST /auth/register` |
| Katalog publik | **120x/menit** | `GET /lokasi*`, `GET /boards*`, `POST /pricing/estimate` |
| Endpoint login (🔒) | **120x/menit** | semua endpoint Bearer token |
| Webhook Midtrans | **60x/menit** | `POST /api/midtrans/callback` (khusus server Midtrans) |

**Cara akses yang benar dari aplikasi partner:**

1. **Simpan token sekali** — login satu kali saat user aplikasi partner masuk, simpan `token` + `expires_at` di session/DB. Jangan panggil `/auth/login` setiap request.
2. **Satu header untuk semua request login:** `Authorization: Bearer <token>` + `Accept: application/json`.
3. **Hadapi 401 dengan login ulang** — 401 berarti token hilang/kedaluwarsa (30 hari). Alurnya: coba request → jika 401 → panggil `/auth/login` → ulangi request sekali → jika masih 401, arahkan user login ulang di aplikasi partner.
4. **Hadapi 429 dengan backoff** — tunggu sesuai header `Retry-After` (detik), lalu ulangi. Jangan retry membabi-buta.
5. **Jangan panggil endpoint web dashboard** (`/dashboard/*`, `/board/store`, `/verifikasi/*`, …) dari aplikasi partner — itu halaman web ber-CSRF/session, bukan API, dan dikunci role `admin,verifikator`. Gunakan selalu base path `/api/v1`.
6. **Keamanan transport** — selalu pakai `https://` production. Token + `snap_token` tidak boleh lewat `http://` polos.
7. Contoh pola aman (pseudo-code JS):

```js
const BASE = 'https://iklanin.eraciptadigital.com/api/v1';
async function api(path, opts = {}) {
  const headers = { 'Accept': 'application/json', 'Authorization': 'Bearer ' + getToken(), ...(opts.headers || {}) };
  let res = await fetch(BASE + path, { ...opts, headers });
  if (res.status === 401 && !opts._retried) {           // token mati → login ulang sekali
    await refreshToken();                               // POST /auth/login, simpan token baru
    return api(path, { ...opts, _retried: true });
  }
  if (res.status === 429) {                             // rate limit → tunggu lalu ulangi
    const wait = (+res.headers.get('Retry-After') || 60) * 1000;
    await new Promise(r => setTimeout(r, wait));
    return api(path, { ...opts, _retried: true });
  }
  return res.json();
}
```

### 5.6 Auto-Provisioning: User Tanpa Kredensial IklanKu (Opsi 1)

> **Prinsip: user TIDAK PERLU memasukkan kredensial IklanKu ke aplikasi partner.**
> User hanya daftar/login di aplikasi partner. Aplikasi partner yang diam-diam
> (tanpa sepengetahuan user) membuatkan akun IklanKu + login + menyimpan token.
> Tidak ada form "hubungkan akun IklanKu" dan tidak ada password IklanKu yang tampil ke user.

**Aturan main:**

| # | Aturan | Alasan |
|---|---|---|
| 1 | 1 user partner = 1 akun IklanKu (email **sama** di dua sistem) | Email adalah kunci penghubung + rekonsiliasi |
| 2 | Password IklanKu = **string acak 32+ karakter**, dibuat & disimpan aplikasi partner (terenkripsi), **JANGAN tampilkan ke user**, JANGAN samakan dengan password akun partner | Kalau user ganti password partner, token IklanKu tidak boleh ikut mati |
| 3 | JANGAN hardcode 1 token untuk semua user | History, verifikasi, dan stats tercampur + tidak bisa audit per user |
| 4 | Simpan `token` + `expires_at` per user; refresh otomatis saat 401 (lihat 5.5) | Token berlaku 30 hari |
| 5 | Register sekali per user; kalau `422 email taken` → langsung `login` | User mungkin sudah terprovisioning sebelumnya |

**Alur (dijalankan server aplikasi partner, bukan browser user):**

```
User daftar / pertama kali buka fitur iklan di aplikasi partner
  │
  ├─► POST /auth/register {name, email, password_acak, password_confirmation, no_wa?}
  │     ├─ 201 → simpan iklanku_user_id + token + expires_at → SELESAI
  │     └─ 422 (email taken) → POST /auth/login {email, password_acak}
  │            ├─ 200 → simpan token baru + expires_at → SELESAI
  │            └─ 422 → email dipakai pihak lain di luar provisioning
  │                     → hubungi admin IklanKu / paksa email unik sejak awal
  │
Setiap request API IklanKu → header Authorization: Bearer <token user itu>
  ├─ 200/201 → pakai data seperti biasa
  └─ 401 → POST /auth/login diam-diam → ganti token → ulangi request sekali
           └─ masih 401 → tandai butuh re-provisioning, log untuk admin partner
```

**Skema penyimpanan di DB aplikasi partner (saran kolom di tabel users / tabel relasi):**

| Kolom | Isi | Contoh |
|---|---|---|
| `iklanku_user_id` | `data.user.id` dari register/login | `128` |
| `iklanku_password_enc` | password acak 32+ char, **terenkripsi** (bukan plain, bukan hash satu arah — harus bisa dibaca balik untuk login ulang) | `enc:...` |
| `iklanku_token` | `data.token` terakhir | `12\|Abc...` |
| `iklanku_expires_at` | `data.expires_at` terakhir | `2026-12-21T03:47:25+07:00` |
| `iklanku_partner_ref_prefix` | (opsional) prefix `partner_ref` per user, mis. `PTR-<id>-` | `PTR-77-` |
**Contoh implementasi — Node.js (server partner):**

```js
const crypto = require('crypto');
const BASE = 'https://iklanin.eraciptadigital.com/api/v1';

async function iklanku(path, body) {
  const r = await fetch(BASE + path, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
    body: JSON.stringify(body)
  });
  return { status: r.status, json: await r.json() };
}

// Dipanggil sekali saat user partner terdaftar / pertama buka fitur iklan.
async function provisionIklanku(user) {
  if (user.iklanku_token && new Date(user.iklanku_expires_at) > new Date(Date.now() + 864e5)) return user;
  if (!user.iklanku_password_enc) {
    user.iklanku_password_enc = encrypt(crypto.randomBytes(32).toString('hex')); // simpan terenkripsi
  }
  const pw = decrypt(user.iklanku_password_enc);
  let r = await iklanku('/auth/register', { name: user.name, email: user.email, password: pw, password_confirmation: pw, no_wa: user.phone });
  if (r.status === 422) r = await iklanku('/auth/login', { email: user.email, password: pw }); // email taken → login diam-diam
  if (!r.json.data?.token) throw new Error('Provisioning IklanKu gagal: ' + JSON.stringify(r.json).slice(0, 200));
  user.iklanku_user_id = r.json.data.user.id;
  user.iklanku_token = r.json.data.token;
  user.iklanku_expires_at = r.json.data.expires_at;
  await user.save();
  return user;
}

// Wrapper request dengan refresh otomatis (tanpa campur tangan user).
async function iklankuApi(user, path, opts = {}) {
  user = await provisionIklanku(user);
  let res = await fetch(BASE + path, { ...opts, headers: { 'Accept': 'application/json', 'Authorization': 'Bearer ' + user.iklanku_token, ...(opts.headers || {}) } });
  if (res.status === 401 && !opts._retried) {
    user.iklanku_token = null;
    user = await provisionIklanku(user);
    return iklankuApi(user, path, { ...opts, _retried: true });
  }
  return res.json();
}
```

**Contoh implementasi — PHP/Laravel (server partner):**

```php
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class IklankuService
{
    const BASE = 'https://iklanin.eraciptadigital.com/api/v1';

    // Diam-diam daftarkan user partner ke IklanKu (sekali saja per user).
    public static function provision($user): void
    {
        if ($user->iklanku_token && now()->lt(Carbon\Carbon::parse($user->iklanku_expires_at)->subDay())) return;
        if (! $user->iklanku_password_enc) {
            $user->iklanku_password_enc = encrypt(Str::random(48));
            $user->save();
        }
        $pw = decrypt($user->iklanku_password_enc);
        $r = Http::acceptJson()->post(self::BASE.'/auth/register', [
            'name' => $user->name, 'email' => $user->email,
            'password' => $pw, 'password_confirmation' => $pw, 'no_wa' => $user->phone ?? null,
        ]);
        if ($r->status() === 422) { // email taken → login diam-diam
            $r = Http::acceptJson()->post(self::BASE.'/auth/login', ['email' => $user->email, 'password' => $pw]);
        }
        $r->throw();
        $user->iklanku_user_id = $r['data']['user']['id'];
        $user->iklanku_token = $r['data']['token'];
        $user->iklanku_expires_at = $r['data']['expires_at'];
        $user->save();
    }

    public static function api($user, string $method, string $path, array $data = [])
    {
        self::provision($user->fresh());
        $res = Http::acceptJson()->withToken($user->iklanku_token)->$method(self::BASE.$path, $data);
        if ($res->status() === 401) { // token mati → login ulang sekali → ulangi
            $user->iklanku_token = null; $user->save();
            self::provision($user->fresh());
            $res = Http::acceptJson()->withToken($user->fresh()->iklanku_token)->$method(self::BASE.$path, $data);
        }
        return $res;
    }
}
```

**Edge case yang harus dihandle tim partner:**

| Kasus | Penanganan |
|---|---|
| User ganti email di aplikasi partner | Perlakukan sebagai akun IklanKu baru (provision ulang) ATAU kunci email sejak awal |
| User hapus akun di partner | Akun IklanKu tetap ada (riwayat utuh untuk audit); opsional: panggil `POST /auth/logout` + hapus kredensial di DB partner |
| `422 email taken` tapi password acak tidak cocok | Email dipakai di luar provisioning → jangan timpa; eskalasi ke admin IklanKu |
| Register kena 429 (10x/mnt) | Provisioning massal (import user) harus antre ≤10/mnt; user baru per-user tidak akan kena |
| Token/kredensial bocor | User tidak tahu passwordnya → cukup generate ulang: hapus token via `logout` + provision ulang dengan password acak baru |
| Butuh bukti user sudah setuju | Tampilkan 1 baris persetujuan di form pendaftaran partner ("akun iklan otomatis dibuatkan"), bukan form kredensial baru |

---

## 6. Lokasi (Publik)

### 6.1 GET /lokasi

Daftar lokasi tayang yang aktif (`status = 1`), beserta jumlah board aktif.

| Query | Default | Keterangan |
|---|---|---|
| `q` | — | cari `nama` / `alamat` |
| `per_page` | 15 | 1–100 |

```bash
BASE=https://iklanin.eraciptadigital.com/api/v1
curl "$BASE/lokasi?q=helvetia&per_page=5" -H 'Accept: application/json'
```

**Response `200`:**

```json
{
  "success": true,
  "data": [
    {
      "id": 2, "nama": "Candu Kuphi",
      "alamat": "Jl. T. Amir Hamzah No.216, Medan",
      "link_maps": "https://maps.app.goo.gl/n4UpdoEdVomNRMmV7",
      "gambar_url": null, "harga": 100000, "boards_count": 0
    }
  ],
  "meta": { "current_page": 1, "per_page": 5, "total": 1, "last_page": 1 }
}
```

### 6.2 GET /lokasi/{id}

Detail satu lokasi + daftar board aktif di dalamnya (termasuk foto & harga harian).

```bash
BASE=https://iklanin.eraciptadigital.com/api/v1
curl $BASE/lokasi/2 -H 'Accept: application/json'
```

**Response `200`:**

```json
{
  "success": true,
  "data": {
    "id": 2, "nama": "Candu Kuphi", "alamat": "Jl. T. Amir Hamzah No.216, Medan",
    "link_maps": "https://maps...", "gambar_url": null, "harga": 100000,
    "boards": [
      { "id": 3, "name": "Videotron Depan", "kode": "BRD-003",
        "harga_per_hari": 150000, "price_per_day": 150000, "is_online": true,
        "photos": [{ "id": 7, "url": "https://iklanin.eraciptadigital.com/storage/boards/abc.jpg" }] }
    ]
  }
}
```

Tidak ketemu -> `404 {"success":false,"message":"Lokasi tidak ditemukan"}`.
---

## 7. Board & Biaya (Publik)

### 7.1 GET /boards

Katalog board/videotron aktif + **biaya sewa harian** (`harga_per_hari` = `price_per_day`, Rupiah/hari).

| Query | Keterangan |
|---|---|
| `lokasi_id` | filter lokasi |
| `q` | cari `name` / `kode` |
| `per_page` | 1–100, default 15 |

```bash
BASE=https://iklanin.eraciptadigital.com/api/v1
curl "$BASE/boards?lokasi_id=2&per_page=10" -H 'Accept: application/json'
```

**Response `200`:**

```json
{
  "success": true,
  "data": [
    {
      "id": 3, "name": "Videotron Depan", "kode": "BRD-003",
      "harga_per_hari": 150000, "price_per_day": 150000,
      "is_online": true, "player_state": "online",
      "lokasi": { "id": 2, "nama": "Candu Kuphi", "alamat": "...", "link_maps": "..." },
      "photos": [{ "id": 7, "url": "https://iklanin.eraciptadigital.com/storage/boards/abc.jpg" }]
    }
  ],
  "meta": { "current_page": 1, "per_page": 10, "total": 1, "last_page": 1 }
}
```

`player_state`: `online` (heartbeat ≤150 dtk) | `offline` | `never` (belum pernah connect).

### 7.2 GET /boards/{id}

Sama seperti di atas + `bookings` (jadwal campaign **berbayar** yang masih/future berjalan di board ini).

```bash
BASE=https://iklanin.eraciptadigital.com/api/v1
curl $BASE/boards/3 -H 'Accept: application/json'
```

```json
{
  "success": true,
  "data": {
    "id": 3, "name": "Videotron Depan", "kode": "BRD-003",
    "harga_per_hari": 150000, "price_per_day": 150000,
    "is_online": true, "player_state": "online",
    "lokasi": { "id": 2, "nama": "Candu Kuphi", "alamat": "...", "link_maps": "..." },
    "photos": [],
    "bookings": [{ "start_at": "2026-12-01 00:00:00", "end_at": "2026-12-07 23:59:59" }]
  }
}
```

Board tidak ada/nonaktif -> `404 {"success":false,"message":"Board tidak ditemukan"}`.

### 7.3 GET /boards/{id}/availability

Cek apakah board tersedia pada rentang tanggal + hitung estimasi biaya.
Rumus: `estimated_cost = harga_per_hari × hari (inklusif)`.

| Query | Wajib | Format |
|---|---|---|
| `start_date` | Ya | `YYYY-MM-DD` |
| `end_date` | Ya | `YYYY-MM-DD`, ≥ `start_date` |

```bash
BASE=https://iklanin.eraciptadigital.com/api/v1
curl "$BASE/boards/3/availability?start_date=2026-12-01&end_date=2026-12-07" -H 'Accept: application/json'
```

**Response `200`:**

```json
{
  "success": true,
  "data": {
    "board_id": 3, "board_name": "Videotron Depan",
    "available": true, "days": 7,
    "harga_per_hari": 150000, "estimated_cost": 1050000,
    "conflicts": []
  }
}
```

Jika `available: false`, `conflicts` berisi jadwal yang bertabrakan — pilih tanggal/board lain.

---

## 8. Estimasi Harga Bundle (Publik)

### POST /pricing/estimate

Hitung rincian biaya **bundle board + web** tanpa membuat transaksi.
Rumus: `grand_total = board_total + web_price`, dengan `web_price` = harga tayang
**di web aplikasi partner (ditentukan aplikasi partner, bukan IklanKu)**.

**Request — JSON:**

| Field | Wajib | Aturan |
|---|---|---|
| `channels` | Tidak (default `["board"]`) | array/JSON string berisi `board` dan/atau `web` |
| `items` | Ya bila `channels` berisi `board` | array min 1: `{board_id, tanggal_mulai, tanggal_selesai}` |
| `web_price` | Ya bila `channels` berisi `web` | number ≥ 1 (Rupiah, flat per campaign) |

```json
{
  "channels": ["board", "web"],
  "items": [{ "board_id": 3, "tanggal_mulai": "2026-12-01", "tanggal_selesai": "2026-12-07" }],
  "web_price": 250000
}
```

```bash
BASE=https://iklanin.eraciptadigital.com/api/v1
# Bundle board + web
curl -X POST $BASE/pricing/estimate \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"channels":["board","web"],"items":[{"board_id":3,"tanggal_mulai":"2026-12-01","tanggal_selesai":"2026-12-07"}],"web_price":250000}'
# Board saja (tanpa channels)
curl -X POST $BASE/pricing/estimate \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"items":[{"board_id":3,"tanggal_mulai":"2026-12-01","tanggal_selesai":"2026-12-07"}]}'
```

**Response `200` (bundle, 7 hari × 150rb + 250rb):**

```json
{
  "success": true,
  "data": {
    "channels": ["board", "web"],
    "items": [
      { "board_id": 3, "board_name": "Videotron Depan", "lokasi": "Candu Kuphi",
        "tanggal_mulai": "2026-12-01", "tanggal_selesai": "2026-12-07",
        "hari": 7, "harga_per_hari": 150000, "subtotal": 1050000, "available": true }
    ],
    "board_total": 1050000,
    "web_price": 250000,
    "grand_total": 1300000
  }
}
```
---

## 9. Iklan 🔒

Semua endpoint bagian ini wajib header `Authorization: Bearer <token>` dan hanya mengembalikan/mengubah iklan milik user login.

### 9.1 GET /iklan

List iklan milik user (terbaru dulu), lengkap dengan rincian bundle, jadwal, board, dan pembayaran.

| Query | Keterangan |
|---|---|
| `status` | filter `payment_status`: `pending` / `paid` / `failed` |
| `per_page` | 1–100, default 15 |

```bash
BASE=https://iklanin.eraciptadigital.com/api/v1
curl "$BASE/iklan?status=pending&per_page=10" \
  -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

**Response `200`:**

```json
{
  "success": true,
  "data": [
    {
      "id": 12, "name": "Promo Bundle Akhir Tahun", "description": "Diskon besar",
      "media": "campaigns/123_iklan.mp4",
      "media_url": "https://iklanin.eraciptadigital.com/storage/campaigns/123_iklan.mp4",
      "channels": ["board", "web"],
      "board_price": 1050000, "web_price": 250000,
      "total_price": 1300000, "grand_total": 1300000,
      "partner_ref": "PTR-2026-001",
      "payment_status": "pending",
      "payment_method": null, "paid_at": null, "is_active": false,
      "verification_status": "menunggu_pembayaran",
      "created_at": "2026-11-20T10:00:00.000000Z",
      "schedules": [{ "lokasi_id": 2, "lokasi_nama": "Candu Kuphi", "tanggal_mulai": "2026-12-01", "tanggal_selesai": "2026-12-07" }],
      "boards": [{ "id": 3, "name": "Videotron Depan", "kode": "BRD-003", "lokasi": "Candu Kuphi", "start_at": "2026-12-01 00:00:00", "end_at": "2026-12-07 23:59:59" }],
      "payments": [{ "id": 9, "invoice_number": "INV-ABC123", "amount": 1300000, "status": "pending", "paid_at": null, "created_at": "2026-11-20T10:00:00.000000Z" }]
    }
  ],
  "meta": { "current_page": 1, "per_page": 10, "total": 1, "last_page": 1 }
}
```

### 9.2 POST /iklan

**Membuat & mendaftarkan iklan baru (mendukung bundle board + web).**
Content-Type `multipart/form-data` (wajib bila ada file `media`; tanpa file boleh JSON biasa dengan `boards`/`channels` berupa array).

| Field | Wajib | Aturan |
|---|---|---|
| `name` | Ya | string, maks 255 |
| `description` | Tidak | string |
| `media` | Tidak | file `jpg,jpeg,png,mp4,mov,avi`, maks 40 MB |
| `channels` | Tidak (default `["board"]`) | array/JSON string: `["board"]` saja, `["web"]` saja, atau `["board","web"]` bundle |
| `boards` | Ya bila `channels` berisi `board` | **JSON string atau array**: `[{board_id, tanggal_mulai, tanggal_selesai}, ...]` min 1 item; board harus aktif; `tanggal_selesai >= tanggal_mulai`; slot yang sudah dibooking campaign `paid` **ditolak** |
| `web_price` | Ya bila `channels` berisi `web` | number ≥ 1 = **harga tayang di web aplikasi partner** (ditentukan aplikasi partner) |
| `partner_ref` | Tidak | string maks 255 = ID iklan di sisi aplikasi partner (untuk pencocokan/rekonsiliasi) |

Rumus harga: `total_price (grand_total) = board_price + web_price`, dengan
`board_price` = Σ(harga_per_hari × hari) dari API IklanKu dan `web_price` = angka dari aplikasi partner.
1 invoice + 1 `snap_token` untuk seluruh bundle (satu pembayaran Midtrans IklanKu, sandbox).
Server otomatis: hitung rincian harga, simpan jadwal board (bila ada), buat invoice `INV-XXXXXXXXXX`, dan generate `snap_token` Midtrans.

```bash
BASE=https://iklanin.eraciptadigital.com/api/v1
# Bundle: tayang di board + web partner
curl -X POST $BASE/iklan \
  -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
  -F "name=Promo Bundle Akhir Tahun" \
  -F "description=Diskon besar" \
  -F "media=@/path/iklan.mp4" \
  -F 'channels=["board","web"]' \
  -F "web_price=250000" \
  -F "partner_ref=PTR-2026-001" \
  -F 'boards=[{"board_id":3,"tanggal_mulai":"2026-12-01","tanggal_selesai":"2026-12-07"}]'
# Board saja
curl -X POST $BASE/iklan \
  -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
  -F "name=Promo Akhir Tahun" \
  -F 'boards=[{"board_id":3,"tanggal_mulai":"2026-12-01","tanggal_selesai":"2026-12-07"}]'
# Web saja (tanpa boards)
curl -X POST $BASE/iklan \
  -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"name":"Banner Web Saja","channels":["web"],"web_price":250000,"partner_ref":"PTR-2026-002"}'
```

**Response `201` (bundle):**

```json
{
  "success": true,
  "message": "Iklan berhasil dibuat, silakan lanjutkan pembayaran",
  "data": {
    "campaign": {
      "id": 12, "name": "Promo Bundle Akhir Tahun",
      "channels": ["board", "web"],
      "board_price": 1050000, "web_price": 250000,
      "total_price": 1300000, "grand_total": 1300000,
      "partner_ref": "PTR-2026-001",
      "payment_status": "pending", "is_active": false,
      "verification_status": "menunggu_pembayaran",
      "schedules": [], "boards": [], "payments": []
    },
    "payment": { "invoice_number": "INV-ABC123", "amount": 1300000, "status": "pending", "snap_token": "xxxx-snap-token-xxxx" }
  }
}
```

> `snap_token` dipakai di aplikasi partner dengan Midtrans Snap JS sandbox
> (`https://app.sandbox.midtrans.com/snap/snap.js` + client key sandbox) untuk popup pembayaran.
> Jika Midtrans sedang down, iklan tetap dibuat dan `snap_token = null` — panggil `POST /iklan/{id}/pay` lagi nanti.

Gagal (contoh slot bentrok) -> `422 {"success":false,"message":"Board Videotron Depan sudah dibooking 2026-12-01 - 2026-12-07"}`.

### 9.3 GET /iklan/{id}

Detail satu iklan milik user: rincian bundle, jadwal, board, semua pembayaran.

```bash
BASE=https://iklanin.eraciptadigital.com/api/v1
curl $BASE/iklan/12 -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

Response `200`: objek campaign seperti item di 9.1 (dengan `payments[]`).
Bukan milik user -> `404 {"success":false,"message":"Iklan tidak ditemukan"}`.

### 9.4 GET /iklan/{id}/verifikasi

**Status verifikasi iklan + timeline.** Satu status berlaku untuk board + web sekaligus.

```bash
BASE=https://iklanin.eraciptadigital.com/api/v1
curl $BASE/iklan/12/verifikasi -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

**Response `200`:**

```json
{
  "success": true,
  "data": {
    "campaign_id": 12, "name": "Promo Bundle Akhir Tahun",
    "payment_status": "paid", "is_active": false,
    "verification_status": "menunggu_verifikasi_admin",
    "timeline": [
      { "step": "iklan_dibuat", "done": true, "at": "2026-11-20T10:00:00.000000Z" },
      { "step": "pembayaran", "done": true, "at": "2026-11-20T10:05:00.000000Z" },
      { "step": "verifikasi_admin", "done": false, "at": null }
    ]
  }
}
```

Nilai `verification_status`: `menunggu_pembayaran` | `menunggu_verifikasi_admin` | `tayang` | `pembayaran_gagal`.
Aplikasi partner dianjurkan polling endpoint ini lalu ikut menayangkan/menurunkan iklan di web sesuai status.

### 9.5 GET /iklan/{id}/stats

Ringkasan impresi tayang board (diakumulasi dari laporan player: `play_count` + `people_count`).

```bash
BASE=https://iklanin.eraciptadigital.com/api/v1
curl $BASE/iklan/12/stats -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

**Response `200`:**

```json
{ "success": true, "data": { "campaign_id": 12, "play_count": 1250, "people_count": 860, "impression": 2110 } }
```
---

## 10. Pembayaran 🔒

Midtrans yang dipakai adalah **milik IklanKu (sandbox saat ini)** — 1 invoice + 1 snap_token
untuk seluruh bundle. Uang masuk ke IklanKu, porsi web (`web_price`) direkap per invoice
untuk bagi hasil ke partner.

### 10.1 GET /payments

**History pembayaran** milik user (terbaru dulu), terhubung ke campaign-nya.

| Query | Keterangan |
|---|---|
| `status` | filter: `pending` / `paid` / `failed` |
| `per_page` | 1–100, default 15 |

```bash
BASE=https://iklanin.eraciptadigital.com/api/v1
curl "$BASE/payments?status=paid&per_page=10" \
  -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

**Response `200`:**

```json
{
  "success": true,
  "data": [
    {
      "id": 9, "invoice_number": "INV-ABC123", "amount": 1300000,
      "status": "paid", "transaction_id": "trx-midtrans-1",
      "paid_at": "2026-11-20T10:05:00.000000Z",
      "created_at": "2026-11-20T10:00:00.000000Z",
      "campaign": { "id": 12, "name": "Promo Bundle Akhir Tahun" }
    }
  ],
  "meta": { "current_page": 1, "per_page": 10, "total": 1, "last_page": 1 }
}
```

> Untuk rekap bagi hasil, cocokkan `invoice_number` → `GET /iklan/{id}` → ambil `web_price`.

### 10.2 GET /payments/{invoice}

Detail satu pembayaran berdasarkan nomor invoice + `snap_token` (untuk lanjutkan bayar).

```bash
BASE=https://iklanin.eraciptadigital.com/api/v1
curl $BASE/payments/INV-ABC123 \
  -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

**Response `200`:**

```json
{
  "success": true,
  "data": {
    "id": 9, "invoice_number": "INV-ABC123", "amount": 1300000,
    "status": "pending", "snap_token": "xxxx-snap-token-xxxx",
    "transaction_id": null, "paid_at": null,
    "created_at": "2026-11-20T10:00:00.000000Z",
    "campaign": { "id": 12, "name": "Promo Bundle Akhir Tahun", "payment_status": "pending", "is_active": false }
  }
}
```

Invoice bukan milik user -> `404 {"success":false,"message":"Pembayaran tidak ditemukan"}`.

### 10.3 POST /iklan/{id}/pay

Generate **ulang** `snap_token` Midtrans untuk campaign yang masih `pending` (misal token lama kedaluwarsa ±1 jam / gagal saat create).

```bash
BASE=https://iklanin.eraciptadigital.com/api/v1
curl -X POST $BASE/iklan/12/pay \
  -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

**Response `200`:**

```json
{ "success": true, "data": { "invoice_number": "INV-ABC123", "amount": 1300000, "snap_token": "xxxx-new-snap-token-xxxx" } }
```

Sudah lunas -> `422 {"success":false,"message":"Campaign sudah dibayar"}`.

> Pembayaran aktual dilakukan user di aplikasi partner via Midtrans Snap (pakai `snap_token`).
> Status lunas dicatat otomatis oleh server lewat `POST /api/midtrans/callback` (notifikasi server-to-server Midtrans) — aplikasi partner **tidak perlu** memanggil callback ini.

### 10.4 Mode Sandbox & Notification URL (kondisi saat ini)

> **Status production saat ini: SANDBOX** (`MIDTRANS_IS_PRODUCTION=false`).
> Cocok untuk tahap integrasi aplikasi partner — tidak ada uang asli yang bergerak.

| Item | Nilai / lokasi | Keterangan |
|---|---|---|
| Server key | `MIDTRANS_SERVER_KEY` di `.env` IklanKu | dipakai backend untuk Snap + verifikasi signature callback |
| Client key | `MIDTRANS_CLIENT_KEY` di `.env` IklanKu | dipakai Snap JS di aplikasi partner (`https://app.sandbox.midtrans.com/snap/snap.js`) |
| Env | `MIDTRANS_IS_PRODUCTION=false` | semua transaksi = simulasi sandbox |
| Notification URL | `MIDTRANS_NOTIFICATION_URL` di `.env` IklanKu | diteruskan ke Midtrans via `appendNotifUrl` setiap `Snap::getSnapToken` (web, `POST /iklan`, `POST /iklan/{id}/pay`) — harus sama dengan URL yang terdaftar di dashboard Sandbox Midtrans: `Settings → Configuration → Payment Notification URL` |
| Endpoint callback | `POST https://iklanin.eraciptadigital.com/api/midtrans/callback` (di luar prefix v1, rate-limit 60x/mnt) | hanya dipanggil Midtrans (server-to-server), **bukan oleh aplikasi partner**; verifikasi signature SHA512 `order_id+status_code+gross_amount+serverKey` |
| Finish redirect web | `/dashboard/riwayat` | setelah bayar di Snap, user web diarahkan ke riwayat (bukan callback notifikasi) |

**Cara test bayar sandbox (sudah diverifikasi end-to-end 21 Nov 2026):**

1. Buat iklan via `POST /api/v1/iklan` → dapat `payment.invoice_number` + `snap_token`.
2. Buka Snap sandbox di aplikasi partner dengan client key sandbox, atau pakai kartu test Midtrans
   (`4811 1111 1111 1114`, CVV `123`, exp jauh ke depan, OTP `112233`).
3. Setelah `settlement`, Midtrans POST ke `/api/midtrans/callback` → `payments.status` + `kampanye_iklans.payment_status`
   otomatis jadi `paid` (+ `paid_at`, `payment_method`).
4. Cek dari aplikasi partner:
   - `GET /payments/{invoice}` → `status: "paid"`.
   - `GET /iklan/{id}/verifikasi` → `verification_status: "menunggu_verifikasi_admin"`.
   - Setelah admin klik verifikasi di dashboard web (hanya jika `paid`) →
     `verification_status: "tayang"`, `is_active: true`.

**Catatan saat naik ke production nanti:**

- Di `.env` IklanKu: `MIDTRANS_IS_PRODUCTION=true` + ganti kedua key ke production + pastikan
  `MIDTRANS_NOTIFICATION_URL` = URL production, lalu `php artisan config:clear`.
- Daftarkan notification URL production di dashboard Production Midtrans.
- Snap JS di aplikasi partner ganti ke `https://app.midtrans.com/snap/snap.js` + client key production.
- Tidak ada perubahan kode/response API — aplikasi partner tidak perlu diubah selain key & URL Snap.
---

## 11. Status & Lifecycle

Satu status berlaku untuk board + web sekaligus (bundle konsisten).

```
                        ┌──────────────┐
                        │ POST /iklan  │
                        │ board/web/   │
                        │   bundle     │
                        └──────┬───────┘
                               ▼
                 payment_status = pending
            verification_status = menunggu_pembayaran
                               │
              ┌────────────────┴────────────────┐
              │ Bayar via Snap (snap_token)     │
              ▼                                 ▼ (gagal/expired)
     payment_status = paid            payment_status = failed
     verification =                     verification =
     menunggu_verifikasi_admin           pembayaran_gagal
              │
              │ Admin verifikasi di dashboard web
              │ (wajib paid — belum lunas ditolak 422)
              ▼
        is_active = true
        verification = tayang  →  TAYANG board + web
```

| `payment_status` | `is_active` | `verification_status` | Arti |
|---|---|---|---|
| `pending` | false | `menunggu_pembayaran` | Iklan dibuat, belum bayar |
| `paid` | false | `menunggu_verifikasi_admin` | Sudah bayar, antre verifikasi admin |
| `paid` | true | `tayang` | Lolos verifikasi, tayang sesuai jadwal (board + web) |
| `failed` | false | `pembayaran_gagal` | Pembayaran gagal |

Aplikasi partner: tampilkan iklan di web hanya saat `verification_status = tayang` (opsional: tampilkan badge status lain saat menunggu).

---

## 12. Error Handling

Contoh respons error yang mungkin diterima aplikasi partner:

```json
// 401 — lupa / salah token / token kedaluwarsa (lewat 30 hari)
{ "message": "Unauthenticated." }
// → aplikasi partner wajib login ulang: POST /auth/login lalu pakai token baru

// 429 — rate limit (kebanyakan request)
// → baca header Retry-After (detik), tunggu, lalu ulangi request

// 404 — ID bukan milik user / tidak ada
{ "success": false, "message": "Iklan tidak ditemukan" }
// { "success": false, "message": "Pembayaran tidak ditemukan" }
// { "success": false, "message": "Board tidak ditemukan" }
// { "success": false, "message": "Lokasi tidak ditemukan" }

// 422 — validasi Laravel (register/login/estimate/create)
{ "message": "The email field is required.", "errors": { "email": ["The email field is required."] } }

// 422 — error bisnis (slot bentrok / sudah lunas / web_price kurang / iklan belum lunas)
{ "success": false, "message": "Board Videotron Depan sudah dibooking 2026-12-01 - 2026-12-07" }
{ "success": false, "message": "Campaign sudah dibayar" }
```

Tips:

- Selalu cek `success === true` sebelum membaca `data`.
- Siapkan fallback untuk `snap_token: null` (panggil `POST /iklan/{id}/pay`).
- Untuk 401: refresh token sekali lalu ulangi request (lihat 5.5). Untuk 429: backoff sesuai `Retry-After`.

---

## 13. Contoh End-to-End (curl, hosting)

```bash
BASE=https://iklanin.eraciptadigital.com/api/v1

# 1. Register (sekali saja)
curl -X POST $BASE/auth/register -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"name":"PT Mitra","email":"mitra@contoh.id","password":"rahasia123","password_confirmation":"rahasia123"}'

# 2. Login -> token (berlaku 30 hari; ulangi kapan pun butuh token baru / token lama 401)
#    Catatan: login dibatasi 10x/menit per IP — JANGAN panggil tiap request, simpan tokennya!
TOKEN=$(curl -s -X POST $BASE/auth/login -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"email":"mitra@contoh.id","password":"rahasia123"}' \
  | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo $d["data"]["token"];')

# 3. Katalog lokasi & board (publik)
curl "$BASE/lokasi?per_page=5" -H 'Accept: application/json'
curl "$BASE/boards?lokasi_id=1&per_page=10" -H 'Accept: application/json'

# 4. Estimasi bundle + cek slot
curl -X POST $BASE/pricing/estimate -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"channels":["board","web"],"items":[{"board_id":1,"tanggal_mulai":"2026-12-01","tanggal_selesai":"2026-12-07"}],"web_price":250000}'
curl "$BASE/boards/1/availability?start_date=2026-12-01&end_date=2026-12-07" -H 'Accept: application/json'

# 5. Buat iklan bundle (+upload media, multipart) — web_price ditentukan aplikasi partner
curl -X POST $BASE/iklan -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
  -F "name=Promo Bundle Akhir Tahun" -F "description=Diskon besar" \
  -F "media=@/path/iklan.mp4" \
  -F 'channels=["board","web"]' -F "web_price=250000" -F "partner_ref=PTR-2026-001" \
  -F 'boards=[{"board_id":1,"tanggal_mulai":"2026-12-01","tanggal_selesai":"2026-12-07"}]'
# → dapat payment.invoice_number + snap_token → bayar via Snap sandbox

# 6. Pantau verifikasi, history bayar, statistik
curl -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' $BASE/iklan/1/verifikasi
curl -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' "$BASE/payments?per_page=10"
curl -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' $BASE/iklan/1/stats
```

Setara JavaScript (fetch) untuk aplikasi partner:

```js
const BASE = 'https://iklanin.eraciptadigital.com/api/v1';
let token = null, expiresAt = null;

async function login(email, password) {
  const r = await fetch(BASE + '/auth/login', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
    body: JSON.stringify({ email, password })
  });
  const j = await r.json();
  token = j.data.token; expiresAt = j.data.expires_at;
  return j;
}

async function api(path, opts = {}) {
  const headers = { 'Accept': 'application/json', ...(token ? { 'Authorization': 'Bearer ' + token } : {}), ...(opts.headers || {}) };
  let res = await fetch(BASE + path, { ...opts, headers });
  if (res.status === 401 && !opts._retried) { await login(savedEmail, savedPassword); return api(path, { ...opts, _retried: true }); }
  if (res.status === 429) {
    const wait = (+res.headers.get('Retry-After') || 60) * 1000;
    await new Promise(r => setTimeout(r, wait));
    return api(path, { ...opts, _retried: true });
  }
  return res.json();
}

// Contoh: estimasi bundle lalu buat iklan
const est = await api('/pricing/estimate', {
  method: 'POST', headers: { 'Content-Type': 'application/json' },
  body: JSON.stringify({ channels: ['board', 'web'],
    items: [{ board_id: 1, tanggal_mulai: '2026-12-01', tanggal_selesai: '2026-12-07' }],
    web_price: 250000 })
});
console.log(est.data.grand_total); // 1300000 (contoh)
```

---

## 14. Lampiran

### A. Base URL & environment

| Item | Nilai |
|---|---|
| Base URL production | `https://iklanin.eraciptadigital.com/api/v1` |
| Base URL lokal | `http://localhost:8000/api/v1` |
| Callback Midtrans | `POST https://iklanin.eraciptadigital.com/api/midtrans/callback` (server-to-server, bukan oleh partner) |
| Snap JS sandbox | `https://app.sandbox.midtrans.com/snap/snap.js` |
| Snap JS production | `https://app.midtrans.com/snap/snap.js` |

Variabel `.env` IklanKu yang relevan:

| Key | Contoh | Keterangan |
|---|---|---|
| `APP_URL` | `https://iklanin.eraciptadigital.com` | dipakai untuk `media_url`, `gambar_url`, callback |
| `MIDTRANS_SERVER_KEY` | `SB-Mid-server-xxx` | dari dashboard Midtrans (sandbox saat ini) |
| `MIDTRANS_CLIENT_KEY` | `SB-Mid-client-xxx` | dipakai Snap JS di aplikasi partner |
| `MIDTRANS_IS_PRODUCTION` | `false` | `false` = sandbox, `true` = production (lihat 10.4) |
| `MIDTRANS_NOTIFICATION_URL` | `https://iklanin.eraciptadigital.com/api/midtrans/callback` | webhook Midtrans; diteruskan via `appendNotifUrl`; harus sama dengan di dashboard Midtrans (lihat 10.4) |
| `SANCTUM_EXPIRATION` | `43200` | **masa berlaku token (menit)** = 30 hari; default 43200 bila tidak diisi |

### B. Skema harga bundle (keputusan)

- **Harga bundle = harga board (API IklanKu) + harga tayang web (aplikasi partner).**
- `board_price` = Σ(`harga_per_hari` × hari inklusif) — dihitung server, tidak bisa dimanipulasi partner.
- `web_price` = angka dari aplikasi partner per campaign (flat, Rupiah) — dipercaya apa adanya.
- `grand_total` (`total_price`) = jumlah keduanya → **1 invoice + 1 snap_token + 1x bayar** (Midtrans IklanKu, sandbox).
- Uang masuk ke IklanKu; porsi web direkap dari kolom `web_price` per invoice (`GET /payments` → `GET /iklan/{id}`) untuk bagi hasil.
- Verifikasi tunggal di IklanKu; satu status berlaku untuk board + web.

### C. Catatan file & storage

- `media` iklan tersimpan di disk `public/campaigns`, diakses via `media_url`.
- Foto board di `public/boards`, gambar lokasi di `public/lokasi` — pastikan `php artisan storage:link` sudah dijalankan di hosting.
- Batas upload `media`: 40 MB (`jpg,jpeg,png,mp4,mov,avi`).

### D. File implementasi di repo ini (rujukan developer IklanKu)

- `routes/api.php` — 18 route `v1` (+ route device & Midtrans). Rate limit: login/register `throttle:10,1`; katalog + endpoint login `throttle:120,1`; webhook Midtrans `throttle:60,1`.
- `app/Http/Controllers/Api/V1/AuthController.php` — register/login/me/logout, token 30 hari (`expires_at`, `expires_in_days`).
- `app/Http/Controllers/Api/V1/LokasiController.php` — katalog lokasi.
- `app/Http/Controllers/Api/V1/BoardController.php` — katalog board + availability (tolak slot bentrok `paid`).
- `app/Http/Controllers/Api/V1/PricingController.php` — estimasi bundle (`channels`, `web_price`, `board_total`, `grand_total`).
- `app/Http/Controllers/Api/V1/KampanyeController.php` — CRUD iklan bundle (`channels`, `board_price`, `web_price`, `partner_ref`), verifikasi status, stats.
- `app/Http/Controllers/Api/V1/PaymentController.php` — history, detail, generate ulang snap.
- `database/migrations/2026_11_21_000001_add_bundle_columns_to_kampanye_iklans_table.php` — kolom `channels`, `board_price`, `web_price`, `partner_ref`.
- `app/Models/User.php` (`HasApiTokens`), `app/Models/Board.php` (alias `price` → `harga` + fix pivot `board_kampanye_iklans`), `app/Models/KampanyeIklan.php` (fix pivot).
- `config/sanctum.php` — `'expiration' => env('SANCTUM_EXPIRATION', 43200)` (30 hari).
- Keamanan web — `app/Http/Middleware/EnsureRole.php` (`role:admin,verifikator`) membatasi halaman/aksi admin; `UserController@update` validasi role + tolak ubah diri sendiri; `VerifikasiIklanController@verifikasi` wajib `paid`.
- Test: `tests/Feature/SecurityRoleTest.php` (8 test, 43 assertions).
- Token kedaluwarsa disaring Sanctum Guard (`expires_at` per-token); bersihkan berkala: `php artisan sanctum:prune-expired --hours=24`.

---

## 15. Jalur Partner Prepaid (server-to-server, tanpa Midtrans IklanKu)

> Jalur khusus partner tepercaya yang sudah menagih di Midtrans milik partner.
> Iklan dicatat langsung `paid`, `snap_token = null`, `is_active = false`,
> `verification_status = menunggu_verifikasi_admin`. Verifikasi admin tetap wajib.
> Base URL: `{APP_URL}/api/partner/v1`. Auth: HMAC-SHA256 + nonce + timestamp.

### 15.1 Autentikasi signature

Header wajib tiap request:

| Header | Isi |
|---|---|
| `X-Partner-Key` | `kode` partner, mis. `marketplace-uinsu` |
| `X-Partner-Timestamp` | unix timestamp detik, toleransi 300 detik |
| `X-Partner-Nonce` | UUID v4 unik per request |
| `X-Partner-Signature` | hex HMAC-SHA256 |

Rumus kanonik (urutan wajib sama):

```
string_ke_sign = METHOD + "\n"
               + PATH + "\n"
               + TIMESTAMP + "\n"
               + NONCE + "\n"
               + SHA256_HEX(RAW_BODY)
```

`PATH` = path lengkap tanpa query, mis. `/api/partner/v1/iklan`.
Untuk `GET` tanpa body, `RAW_BODY = ""`.
Untuk `multipart/form-data`, gunakan body mentah yang dikirim.
Di test/implementasi Laravel, bila framework mengubah body multipart,
server juga menerima hash `""` atau hash JSON field non-file (tanpa file).

Contoh signer PHP:

```php
function signPartnerRequest(string $method, string $path, string $rawBody, int $timestamp, string $nonce, string $secret): string
{
    $payload = strtoupper($method) . "\n"
        . $path . "\n"
        . $timestamp . "\n"
        . $nonce . "\n"
        . hash('sha256', $rawBody);
    return hash_hmac('sha256', $payload, $secret);
}
$ts = time();
$nonce = (string) Str::uuid();
$signature = signPartnerRequest('POST', '/api/partner/v1/iklan', $rawBody, $ts, $nonce, $secret);
```

Contoh curl JSON (buat `raw.json` dulu):

```bash
PBASE=https://iklanin.eraciptadigital.com/api/partner/v1
TS=$(date +%s); NONCE=$(cat /proc/sys/kernel/random/uuid 2>/dev/null || uuidgen)
BODY=$(cat raw.json)
SIG=$(php -r '$m="POST"; $p="/api/partner/v1/iklan"; $b=file_get_contents("php://stdin"); parse_str(getenv("Q"), $q); echo hash_hmac("sha256", strtoupper($m)."\n".$p."\n".getenv("TS")."\n".getenv("NONCE")."\n".hash("sha256", $b), getenv("SECRET"));' <<< "$BODY")
curl -X POST $PBASE/iklan -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -H "X-Partner-Key: marketplace-uinsu" -H "X-Partner-Timestamp: $TS" -H "X-Partner-Nonce: $NONCE" -H "X-Partner-Signature: $SIG" \
  -d "$BODY"
```

### 15.2 Endpoint prepaid

| Method | Endpoint | Fungsi |
|---|---|---|
| POST | `/api/partner/v1/iklan` | Buat iklan prepaid (idempotent) |
| GET | `/api/partner/v1/iklan/{partner_ref}` | Cek status |
| POST | `/api/partner/v1/iklan/{partner_ref}/batal` | Batalkan sebelum tayang |
| GET | `/api/partner/v1/settlements?periode=YYYY-MM` | Daftar faktur |
| GET | `/api/partner/v1/settlements/{invoice_number}` | Detail faktur |
| POST | `/api/partner/v1/settlements/{invoice_number}/bukti-bayar` | Unggah bukti (multipart) |
| GET | `/api/partner/v1/ping` | Health check signature |

`{invoice_number}` mengandung slash, mis. `SETTLE/marketplace-uinsu/202611/0001`.
Gunakan URL-encode (`%2F`) atau biarkan slash, server menerima keduanya.

Contoh respons create `201` (baru) atau `200` (`replayed: true`):

```json
{
  "success": true,
  "message": "Iklan partner tercatat lunas, menunggu verifikasi admin",
  "data": {
    "campaign": { "id": 41, "partner_ref": "MKP-1a2b3c4d", "board_price": 1050000, "web_price": 250000, "total_price": 1300000, "payment_status": "paid", "is_active": false, "verification_status": "menunggu_verifikasi_admin" },
    "payment": { "invoice_number": "INV-PTR-000041", "amount": 1300000, "status": "paid", "snap_token": null },
    "settlement": { "periode": "2026-12", "board_price_terutang": 1050000 },
    "replayed": false
  }
}
```

Kode error penting: `partner_unknown` 401, `timestamp_expired` 401,
`nonce_reused` 409, `signature_invalid` 401, `declare_paid_disabled` 403,
`ip_not_allowed` 403, `amount_mismatch` 422 (+`expected_total`),
`slot_conflict` 422, `partner_ref_conflict` 409, `sudah_tayang` 422,
`daily_limit_exceeded` 422, `nominal_tidak_sesuai` 422, `sudah_dibayar` 409.

### 15.3 Webhook keluar (IklanKu ke marketplace)

Header: `X-Partner-Event`, `X-Partner-Timestamp`, `X-Partner-Signature`.
Rumus signature webhook: `POST + "\\n" + event + "\\n" + event_id + "\\n" + timestamp + "\\n" + sha256(body)`.
Event: `iklan.dibuat`, `iklan.terverifikasi`, `iklan.ditolak`,
`iklan.dibatalkan`, `iklan.selesai`, `settlement.ditagih`,
`settlement.jatuh_tempo`, `settlement.dibayar`. Retry 5x (1, 5, 15, 60, 180 menit).
Marketplace wajib idempotent berdasarkan `event_id`.

### 15.4 Settlement bulanan (runbook)

| Waktu | Aksi | Pelaksana |
|---|---|---|
| Tanggal 1, 01:00 | `settlements:generate` membuat faktur bulan lalu, status `terbuka` lalu `ditagih`, email + webhook `settlement.ditagih` | Sistem |
| Tanggal 1, 08:00 | Admin memeriksa daftar faktur, memastikan total cocok | Admin Keuangan IklanKu |
| H-3, H, H+3 | `settlements:remind` mengirim pengingat ke `email_kontak` dan webhook `settlement.jatuh_tempo` | Sistem |
| Setelah transfer | Marketplace mengunggah bukti bayar, status `menunggu_verifikasi_bayar` | Admin Marketplace |
| Verifikasi | Admin IklanKu mencocokkan nominal dan mutasi, menandai `dibayar`, webhook `settlement.dibayar` | Admin Keuangan IklanKu |
| Lewat jatuh tempo | Badge menunggak, eskalasi, opsi nonaktifkan partner manual | Admin IklanKu |

Perintah:

```bash
php artisan settlements:generate --periode=2026-11 --dry-run
php artisan settlements:generate --periode=2026-11
php artisan settlements:remind
php artisan db:seed --class=PartnerSeeder
```

Rekonsiliasi: total `board_price` faktur harus sama dengan jumlah
`board_price` campaign partner `paid` di periode itu. `web_price` hanya info.
Faktur `ditagih`/`dibayar` tidak diubah otomatis, selisih dicatat di `catatan`.
