# IklanKu — Dokumentasi Partner REST API v1

> Satu file dokumentasi resmi untuk aplikasi pihak ketiga yang terhubung ke IklanKu.
> Base URL: `https://<host-iklanku>/api/v1` — contoh lokal: `http://localhost:8000/api/v1`
> Format request/response: JSON (`Content-Type: application/json`, `Accept: application/json`).
> Upload media memakai `multipart/form-data`.
> Versi: `v1` | Status: `stable` | Auth: Laravel Sanctum Bearer Token.

---

## Daftar Isi

1. [Alur Integrasi](#1-alur-integrasi)
2. [Autentikasi](#2-autentikasi)
3. [Konvensi Umum](#3-konvensi-umum)
4. [Ringkasan Endpoint](#4-ringkasan-endpoint)
5. [Auth](#5-auth)
   - [5.1 Register](#51-post-authregister)
   - [5.2 Login](#52-post-authlogin)
   - [5.3 Profil Saya](#53-get-authme--)
   - [5.4 Logout](#54-post-authlogout--)
6. [Lokasi](#6-lokasi-publik)
7. [Board & Biaya](#7-board--biaya-publik)
8. [Estimasi Harga](#8-estimasi-harga-publik)
9. [Iklan](#9-iklan--)
10. [Pembayaran](#10-pembayaran--)
11. [Status & Lifecycle](#11-status--lifecycle)
12. [Error Handling](#12-error-handling)
13. [Contoh End-to-End](#13-contoh-end-to-end-curl)
14. [Lampiran](#14-lampiran)

---

## 1. Alur Integrasi

```
1. Register/Login      -> POST /auth/register atau /auth/login  -> simpan `token`
2. Lihat katalog       -> GET /lokasi, GET /boards (PUBLIK, tanpa token)
3. Hitung biaya        -> POST /pricing/estimate atau GET /boards/{id}/availability
4. Buat iklan          -> POST /iklan (multipart, Bearer) -> dapat invoice + snap_token
5. Bayar               -> tampilkan Midtrans Snap pakai `snap_token` di aplikasi partner
6. Callback Midtrans   -> otomatis via POST /api/midtrans/callback (server-to-server)
7. Verifikasi admin    -> cek GET /iklan/{id}/verifikasi (menunggu_verifikasi_admin -> tayang)
8. Pantau              -> GET /payments (history), GET /iklan/{id}/stats (impresi)
```

Iklan **tayang di player** hanya jika `payment_status = paid` **DAN** `is_active = true` (diverifikasi admin).

---

## 2. Autentikasi

- Type: **Bearer Token (Laravel Sanctum)**.
- Cara dapat: `POST /auth/register` atau `POST /auth/login` -> ambil `data.token`.
- Cara pakai: header `Authorization: Bearer <token>` pada setiap endpoint bertanda 🔒.
- Token tidak kedaluwarsa secara default; `logout` menghapus token saat ini.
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
| 401 | Tanpa token / token salah | `{"message": "Unauthenticated."}` |
| 403 | Token valid tapi dilarang / akun nonaktif | `{"success": false, "message": "..."}` |
| 404 | Data tidak ditemukan | `{"success": false, "message": "..."}` |
| 422 | Validasi gagal | `{"message": "...", "errors": {"field": ["..."]}}` atau `{"success": false, "message": "..."}` |
| 500 | Error server | `{"success": false, "message": "..."}` |

### 3.3 Aturan umum

- Tanggal: `YYYY-MM-DD` (contoh `2026-12-01`). Datetime dibalas ISO-8601.
- Uang dalam **Rupiah (number, tanpa titik)**, contoh `100000`.
- `per_page` default `15`, maksimal `100`.
- Harga board: kolom DB `harga`; API menampilkan **dua field identik**: `harga_per_hari` dan `price_per_day` (alias kompatibilitas).
- Booking yang bertabrakan tanggal pada board yang sama **ditolak** (hanya booking `paid` yang mengunci slot).

---

## 4. Ringkasan Endpoint

| # | Method | Endpoint | Auth | Fungsi |
|---|---|---|---|---|
| 1 | POST | `/auth/register` | — | Daftar akun partner |
| 2 | POST | `/auth/login` | — | Login, dapat token |
| 3 | GET | `/auth/me` | 🔒 | Profil user login |
| 4 | POST | `/auth/logout` | 🔒 | Hapus token saat ini |
| 5 | GET | `/lokasi` | — | Daftar lokasi board |
| 6 | GET | `/lokasi/{id}` | — | Detail lokasi + board-nya |
| 7 | GET | `/boards` | — | Daftar board + biaya sewa harian |
| 8 | GET | `/boards/{id}` | — | Detail board + jadwal booking |
| 9 | GET | `/boards/{id}/availability` | — | Cek ketersediaan + estimasi biaya |
| 10 | POST | `/pricing/estimate` | — | Estimasi biaya multi-board |
| 11 | GET | `/iklan` | 🔒 | List iklan milik user |
| 12 | POST | `/iklan` | 🔒 | Buat/daftarkan iklan + invoice + snap |
| 13 | GET | `/iklan/{id}` | 🔒 | Detail iklan |
| 14 | GET | `/iklan/{id}/verifikasi` | 🔒 | Status verifikasi + timeline |
| 15 | GET | `/iklan/{id}/stats` | 🔒 | Statistik tayang (impresi) |
| 16 | GET | `/payments` | 🔒 | History pembayaran |
| 17 | GET | `/payments/{invoice}` | 🔒 | Detail pembayaran |
| 18 | POST | `/iklan/{id}/pay` | 🔒 | Generate ulang snap token |

## 5. Auth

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
curl -X POST http://localhost:8000/api/v1/auth/register \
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
    "token_type": "Bearer"
  }
}
```

### 5.2 POST /auth/login

**Request — JSON:** `{ "email": "mitra@contoh.id", "password": "rahasia123" }`

```bash
curl -X POST http://localhost:8000/api/v1/auth/login \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"email":"mitra@contoh.id","password":"rahasia123"}'
```

**Response `200`:** sama seperti register (`Login berhasil` + `data.token`).
Kredensial salah -> `422 {"message":"...","errors":{"email":["Email atau password salah."]}}`.
Akun nonaktif -> `403 {"success":false,"message":"Akun dinonaktifkan. Hubungi admin."}`.

### 5.3 GET /auth/me 🔒

```bash
curl http://localhost:8000/api/v1/auth/me -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

**Response `200`:**

```json
{ "success": true, "data": { "id": 5, "name": "PT Mitra", "email": "mitra@contoh.id", "role": "user", "no_wa": "081234567890", "foto": null } }
```

### 5.4 POST /auth/logout 🔒

```bash
curl -X POST http://localhost:8000/api/v1/auth/logout -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

**Response `200`:** `{ "success": true, "message": "Logout berhasil" }`

---

## 6. Lokasi (Publik)

### 6.1 GET /lokasi

Daftar lokasi tayang yang aktif (`status = 1`), beserta jumlah board aktif.

| Query | Default | Keterangan |
|---|---|---|
| `q` | — | cari `nama` / `alamat` |
| `per_page` | 15 | 1–100 |

```bash
curl "http://localhost:8000/api/v1/lokasi?q=helvetia&per_page=5" -H 'Accept: application/json'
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
curl http://localhost:8000/api/v1/lokasi/2 -H 'Accept: application/json'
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
        "photos": [{ "id": 7, "url": "http://localhost:8000/storage/boards/abc.jpg" }] }
    ]
  }
}
```

Tidak ketemu -> `404 {"success":false,"message":"Lokasi tidak ditemukan"}`.

---

## 7. Board / Biaya (Publik)

### 7.1 GET /boards

Katalog board/videotron aktif + **biaya sewa harian** (`harga_per_hari` = `price_per_day`, Rupiah/hari).

| Query | Keterangan |
|---|---|
| `lokasi_id` | filter lokasi |
| `q` | cari `name` / `kode` |
| `per_page` | 1–100, default 15 |

```bash
curl "http://localhost:8000/api/v1/boards?lokasi_id=2&per_page=10" -H 'Accept: application/json'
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
      "photos": [{ "id": 7, "url": "http://localhost:8000/storage/boards/abc.jpg" }]
    }
  ],
  "meta": { "current_page": 1, "per_page": 10, "total": 1, "last_page": 1 }
}
```

`player_state`: `online` (heartbeat ≤150 dtk) | `offline` | `never` (belum pernah connect).

### 7.2 GET /boards/{id}

Sama seperti di atas + `bookings` (jadwal campaign **berbayar** yang masih/future berjalan di board ini).

```bash
curl http://localhost:8000/api/v1/boards/3 -H 'Accept: application/json'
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

### 7.3 GET /boards/{id}/availability

Cek apakah board tersedia pada rentang tanggal + hitung estimasi biaya. Rumus: `estimated_cost = harga_per_hari × hari (inklusif)`.

| Query | Wajib | Format |
|---|---|---|
| `start_date` | Ya | `YYYY-MM-DD` |
| `end_date` | Ya | `YYYY-MM-DD`, ≥ `start_date` |

```bash
curl "http://localhost:8000/api/v1/boards/3/availability?start_date=2026-12-01&end_date=2026-12-07" -H 'Accept: application/json'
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

## 8. Estimasi Harga (Publik)

### POST /pricing/estimate

Hitung rincian biaya sewa multi-board **tanpa membuat transaksi**.

**Request — JSON:**

```json
{ "items": [
  { "board_id": 3, "tanggal_mulai": "2026-12-01", "tanggal_selesai": "2026-12-07" },
  { "board_id": 4, "tanggal_mulai": "2026-12-01", "tanggal_selesai": "2026-12-03" }
]}
```

```bash
curl -X POST http://localhost:8000/api/v1/pricing/estimate \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"items":[{"board_id":3,"tanggal_mulai":"2026-12-01","tanggal_selesai":"2026-12-07"}]}'
```

**Response `200`:**

```json
{
  "success": true,
  "data": {
    "items": [
      { "board_id": 3, "board_name": "Videotron Depan", "lokasi": "Candu Kuphi",
        "tanggal_mulai": "2026-12-01", "tanggal_selesai": "2026-12-07",
        "hari": 7, "harga_per_hari": 150000, "subtotal": 1050000, "available": true }
    ],
    "grand_total": 1050000
  }
}
```

## 9. Iklan 🔒

Semua endpoint bagian ini wajib header `Authorization: Bearer <token>` dan hanya mengembalikan/mengubah iklan milik user login.

### 9.1 GET /iklan

List iklan milik user (terbaru dulu), lengkap dengan jadwal, board, dan pembayaran.

| Query | Keterangan |
|---|---|
| `status` | filter `payment_status`: `pending` / `paid` / `failed` |
| `per_page` | 1–100, default 15 |

```bash
curl "http://localhost:8000/api/v1/iklan?status=pending&per_page=10" \
  -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

**Response `200`:**

```json
{
  "success": true,
  "data": [
    {
      "id": 12, "name": "Promo Akhir Tahun", "description": "Diskon besar",
      "media": "campaigns/123_iklan.mp4",
      "media_url": "http://localhost:8000/storage/campaigns/123_iklan.mp4",
      "total_price": 1050000, "payment_status": "pending",
      "payment_method": null, "paid_at": null, "is_active": false,
      "verification_status": "menunggu_pembayaran",
      "created_at": "2026-11-20T10:00:00.000000Z",
      "schedules": [{ "lokasi_id": 2, "lokasi_nama": "Candu Kuphi", "tanggal_mulai": "2026-12-01", "tanggal_selesai": "2026-12-07" }],
      "boards": [{ "id": 3, "name": "Videotron Depan", "kode": "BRD-003", "lokasi": "Candu Kuphi", "start_at": "2026-12-01 00:00:00", "end_at": "2026-12-07 23:59:59" }],
      "payments": [{ "id": 9, "invoice_number": "INV-ABC123", "amount": 1050000, "status": "pending", "paid_at": null, "created_at": "2026-11-20T10:00:00.000000Z" }]
    }
  ],
  "meta": { "current_page": 1, "per_page": 10, "total": 1, "last_page": 1 }
}
```

### 9.2 POST /iklan

**Membuat & mendaftarkan iklan baru.** Content-Type `multipart/form-data` (wajib bila ada file `media`; tanpa file boleh JSON biasa dengan `boards` berupa array).

| Field | Wajib | Aturan |
|---|---|---|
| `name` | Ya | string, maks 255 |
| `description` | Tidak | string |
| `media` | Tidak | file `jpg,jpeg,png,mp4,mov,avi`, maks 40 MB |
| `boards` | Ya | **JSON string atau array**: `[{board_id, tanggal_mulai, tanggal_selesai}, ...]` min 1 item; board harus aktif; `tanggal_selesai >= tanggal_mulai`; slot yang sudah dibooking campaign `paid` **ditolak** |

Server otomatis: hitung `total_price` (harga_per_hari × hari per board), simpan jadwal, buat invoice `INV-XXXXXXXXXX`, dan generate `snap_token` Midtrans.

```bash
curl -X POST http://localhost:8000/api/v1/iklan \
  -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
  -F "name=Promo Akhir Tahun" \
  -F "description=Diskon besar-besaran" \
  -F "media=@/path/iklan.mp4" \
  -F 'boards=[{"board_id":3,"tanggal_mulai":"2026-12-01","tanggal_selesai":"2026-12-07"}]'
```

Tanpa file media (JSON murni juga bisa):

```bash
curl -X POST http://localhost:8000/api/v1/iklan \
  -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"name":"Banner Static","boards":[{"board_id":3,"tanggal_mulai":"2026-12-01","tanggal_selesai":"2026-12-07"}]}'
```

**Response `201`:**

```json
{
  "success": true,
  "message": "Iklan berhasil dibuat, silakan lanjutkan pembayaran",
  "data": {
    "campaign": { "id": 12, "name": "Promo Akhir Tahun", "total_price": 1050000, "payment_status": "pending", "is_active": false, "verification_status": "menunggu_pembayaran", "schedules": [], "boards": [], "payments": [] },
    "payment": { "invoice_number": "INV-ABC123", "amount": 1050000, "status": "pending", "snap_token": "xxxx-snap-token-xxxx" }
  }
}
```

> `snap_token` dipakai di aplikasi partner dengan Midtrans Snap JS untuk memunculkan popup pembayaran. Jika Midtrans sedang down, iklan tetap dibuat dan `snap_token = null` — panggil `POST /iklan/{id}/pay` lagi nanti.

Gagal (contoh slot bentrok) -> `422 {"success":false,"message":"Board Videotron Depan sudah dibooking 2026-12-01 - 2026-12-07"}`.

### 9.3 GET /iklan/{id}

Detail satu iklan milik user: jadwal, board, semua pembayaran.

```bash
curl http://localhost:8000/api/v1/iklan/12 -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

Response `200`: objek campaign seperti item di 9.1 (dengan `payments[]`). Bukan milik user -> `404 {"success":false,"message":"Iklan tidak ditemukan"}`.

### 9.4 GET /iklan/{id}/verifikasi

**Status verifikasi iklan + timeline.** Inilah endpoint yang ditanya: user aplikasi lain bisa memantau verifikasi dari sini.

```bash
curl http://localhost:8000/api/v1/iklan/12/verifikasi -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

**Response `200`:**

```json
{
  "success": true,
  "data": {
    "campaign_id": 12, "name": "Promo Akhir Tahun",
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

### 9.5 GET /iklan/{id}/stats

Ringkasan impresi tayang (diakumulasi dari laporan player: `play_count` + `people_count`).

```bash
curl http://localhost:8000/api/v1/iklan/12/stats -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

**Response `200`:**

```json
{ "success": true, "data": { "campaign_id": 12, "play_count": 1250, "people_count": 860, "impression": 2110 } }
```

## 10. Pembayaran 🔒

### 10.1 GET /payments

**History pembayaran** milik user (terbaru dulu), terhubung ke campaign-nya.

| Query | Keterangan |
|---|---|
| `status` | filter: `pending` / `paid` / `failed` |
| `per_page` | 1–100, default 15 |

```bash
curl "http://localhost:8000/api/v1/payments?status=paid&per_page=10" \
  -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

**Response `200`:**

```json
{
  "success": true,
  "data": [
    {
      "id": 9, "invoice_number": "INV-ABC123", "amount": 1050000,
      "status": "paid", "transaction_id": "trx-midtrans-1",
      "paid_at": "2026-11-20T10:05:00.000000Z",
      "created_at": "2026-11-20T10:00:00.000000Z",
      "campaign": { "id": 12, "name": "Promo Akhir Tahun" }
    }
  ],
  "meta": { "current_page": 1, "per_page": 10, "total": 1, "last_page": 1 }
}
```

### 10.2 GET /payments/{invoice}

Detail satu pembayaran berdasarkan nomor invoice + `snap_token` (untuk lanjutkan bayar).

```bash
curl http://localhost:8000/api/v1/payments/INV-ABC123 \
  -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

**Response `200`:**

```json
{
  "success": true,
  "data": {
    "id": 9, "invoice_number": "INV-ABC123", "amount": 1050000,
    "status": "pending", "snap_token": "xxxx-snap-token-xxxx",
    "transaction_id": null, "paid_at": null,
    "created_at": "2026-11-20T10:00:00.000000Z",
    "campaign": { "id": 12, "name": "Promo Akhir Tahun", "payment_status": "pending", "is_active": false }
  }
}
```

### 10.3 POST /iklan/{id}/pay

Generate **ulang** `snap_token` Midtrans untuk campaign yang masih `pending` (misal token lama kedaluwarsa ±1 jam / gagal saat create).

```bash
curl -X POST http://localhost:8000/api/v1/iklan/12/pay \
  -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json'
```

**Response `200`:**

```json
{ "success": true, "data": { "invoice_number": "INV-ABC123", "amount": 1050000, "snap_token": "xxxx-new-snap-token-xxxx" } }
```

Sudah lunas -> `422 {"success":false,"message":"Campaign sudah dibayar"}`.

> Pembayaran aktual dilakukan user di aplikasi partner via Midtrans Snap (pakai `snap_token`).
> Status lunas dicatat otomatis oleh server lewat `POST /api/midtrans/callback` (notifikasi server-to-server Midtrans) — aplikasi partner **tidak perlu** memanggil callback ini.

---

## 11. Status & Lifecycle

```
                        ┌──────────────┐
                        │ POST /iklan  │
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
              ▼
        is_active = true
        verification = tayang  →  tayang di player
```

| `payment_status` | `is_active` | `verification_status` | Arti |
|---|---|---|---|
| `pending` | false | `menunggu_pembayaran` | Iklan dibuat, belum bayar |
| `paid` | false | `menunggu_verifikasi_admin` | Sudah bayar, antre verifikasi admin |
| `paid` | true | `tayang` | Lolos verifikasi, tayang sesuai jadwal |
| `failed` | false | `pembayaran_gagal` | Pembayaran gagal |

---

## 12. Error Handling

Contoh respons error yang mungkin diterima aplikasi partner:

```json
// 401 — lupa / salah token
{ "message": "Unauthenticated." }

// 404 — ID bukan milik user / tidak ada
{ "success": false, "message": "Iklan tidak ditemukan" }

// 422 — validasi Laravel (register/login/estimate)
{ "message": "The email field is required.", "errors": { "email": ["The email field is required."] } }

// 422 — error bisnis (slot bentrok / sudah lunas)
{ "success": false, "message": "Board Videotron Depan sudah dibooking 2026-12-01 - 2026-12-07" }
```

Tips: selalu cek `success === true` dan siapkan fallback untuk `snap_token: null` (panggil `/iklan/{id}/pay`).

---

## 13. Contoh End-to-End (curl)

```bash
BASE=http://localhost:8000/api/v1

# 1. Register (sekali saja)
curl -X POST $BASE/auth/register -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"name":"PT Mitra","email":"mitra@contoh.id","password":"rahasia123","password_confirmation":"rahasia123"}'

# 2. Login -> token
TOKEN=$(curl -s -X POST $BASE/auth/login -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"email":"mitra@contoh.id","password":"rahasia123"}' \
  | php -r '$d=json_decode(stream_get_contents(STDIN),true); echo $d["data"]["token"];')

# 3. Katalog lokasi & board (publik)
curl "$BASE/lokasi?per_page=5" -H 'Accept: application/json'
curl "$BASE/boards?lokasi_id=1&per_page=10" -H 'Accept: application/json'

# 4. Estimasi + cek slot
curl -X POST $BASE/pricing/estimate -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"items":[{"board_id":1,"tanggal_mulai":"2026-12-01","tanggal_selesai":"2026-12-07"}]}'
curl "$BASE/boards/1/availability?start_date=2026-12-01&end_date=2026-12-07" -H 'Accept: application/json'

# 5. Buat iklan (+upload media, multipart)
curl -X POST $BASE/iklan -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' \
  -F "name=Promo Akhir Tahun" -F "description=Diskon besar" \
  -F "media=@/path/iklan.mp4" \
  -F 'boards=[{"board_id":1,"tanggal_mulai":"2026-12-01","tanggal_selesai":"2026-12-07"}]'

# 6. Pantau verifikasi, history bayar, statistik
curl -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' $BASE/iklan/1/verifikasi
curl -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' "$BASE/payments?per_page=10"
curl -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' $BASE/iklan/1/stats
```

---

## 14. Lampiran

### A. Variabel environment yang wajib terisi (file `.env` IklanKu)

| Key | Contoh | Keterangan |
|---|---|---|
| `APP_URL` | `https://iklan.example.com` | dipakai untuk `media_url`, `gambar_url`, callback |
| `MIDTRANS_SERVER_KEY` | `SB-Mid-server-xxx` | dari dashboard Midtrans |
| `MIDTRANS_CLIENT_KEY` | `SB-Mid-client-xxx` | dipakai Snap JS di aplikasi partner |
| `MIDTRANS_IS_PRODUCTION` | `false` | `false` = sandbox |

### B. Catatan file & storage

- `media` iklan tersimpan di disk `public/campaigns`, diakses via `media_url`.
- Foto board di `public/boards`, gambar lokasi di `public/lokasi` — pastikan `php artisan storage:link` sudah dijalankan.
- Batas upload `media`: 40 MB (`jpg,jpeg,png,mp4,mov,avi`).

### C. File implementasi di repo ini (rujukan developer IklanKu)

- `routes/api.php` — definisi 18 route `v1` (+ route device & Midtrans lama).
- `app/Http/Controllers/Api/V1/AuthController.php`
- `app/Http/Controllers/Api/V1/LokasiController.php`
- `app/Http/Controllers/Api/V1/BoardController.php`
- `app/Http/Controllers/Api/V1/PricingController.php`
- `app/Http/Controllers/Api/V1/KampanyeController.php`
- `app/Http/Controllers/Api/V1/PaymentController.php`
- `app/Models/User.php` (`HasApiTokens`), `app/Models/Board.php` (alias `price` → `harga`).
