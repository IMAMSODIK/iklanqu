@extends('layouts.template')
@section('content')
<div class="container-fluid">
 <div class="page-title"><div class="row"><div class="col-6"><h4>{{ $pageTitle }}</h4></div></div></div>
</div>
<div class="container-fluid">
 <div class="card p-4">
  <div class="alert alert-warning">Secret dan API key hanya tampil sekali setelah dibuat atau dirotasi. Simpan di tempat aman.</div>
  <form id="formPartner" class="row g-2 mb-4">
   <div class="col-md-2"><input class="form-control" name="kode" placeholder="kode, mis marketplace-uinsu" required></div>
   <div class="col-md-3"><input class="form-control" name="nama" placeholder="Nama partner" required></div>
   <div class="col-md-3"><input class="form-control" name="email_kontak" placeholder="Email kontak"></div>
   <div class="col-md-4"><input class="form-control" name="callback_url" placeholder="Callback URL webhook"></div>
   <div class="col-md-3"><input class="form-control" name="daily_amount_limit" type="number" placeholder="Limit harian (opsional)"></div>
   <div class="col-md-5"><input class="form-control" name="allow_ip" placeholder="Allow IP, pisah koma (opsional)"></div>
   <div class="col-md-2 form-check mt-2"><input class="form-check-input" type="checkbox" name="allow_declare_paid" value="1" checked><label class="form-check-label">Boleh klaim lunas</label></div>
   <div class="col-md-2"><button class="btn btn-primary">Buat partner</button></div>
  </form>
  <div id="kredensialBox" class="alert alert-info d-none"></div>
  <div class="table-responsive">
   <table class="table table-bordered align-middle">
    <thead class="table-light"><tr><th>Kode</th><th>Nama</th><th>Kontak</th><th>Prefix</th><th>Klaim lunas</th><th>Status</th><th>Terakhir dipakai</th><th>Aksi</th></tr></thead>
    <tbody>
    @foreach($partners as $p)
     <tr>
      <td><strong>{{ $p->kode }}</strong><br><small class="text-muted">{{ $p->callback_url }}</small></td>
      <td>{{ $p->nama }}</td>
      <td>{{ $p->email_kontak ?? '-' }}</td>
      <td><code>{{ $p->api_key_prefix }}</code></td>
      <td>{{ $p->allow_declare_paid ? 'Ya' : 'Tidak' }}</td>
      <td><span class="badge {{ $p->status==='aktif' ? 'bg-success' : 'bg-danger' }}">{{ $p->status }}</span></td>
      <td>{{ $p->last_used_at ?? '-' }}</td>
      <td>
       <button class="btn btn-sm btn-secondary btn-toggle" data-id="{{ $p->id }}">Aktif/Nonaktif</button>
       <button class="btn btn-sm btn-warning btn-rotate" data-id="{{ $p->id }}" data-mode="all">Rotasi key+secret</button>
      </td>
     </tr>
    @endforeach
    </tbody>
   </table>
  </div>
 </div>
</div>
@endsection
@section('own_script')
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
async function post(url, body) { const r = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(body) }); return r.json(); }
document.getElementById('formPartner').addEventListener('submit', async (e) => {
 e.preventDefault();
 const f = Object.fromEntries(new FormData(e.target).entries());
 f.allow_declare_paid = e.target.querySelector('[name=allow_declare_paid]').checked ? 1 : 0;
 const res = await post('/partner/store', f);
 if (res.status) { const box = document.getElementById('kredensialBox'); box.classList.remove('d-none'); box.innerHTML = 'API KEY: <code>' + res.data.api_key + '</code><br>SECRET: <code>' + res.data.hmac_secret + '</code>'; Swal.fire('Berhasil', res.message, 'success').then(()=>location.reload()); }
 else Swal.fire('Gagal', res.message || 'Gagal', 'error');
});
document.querySelectorAll('.btn-toggle').forEach(b=>b.addEventListener('click', async ()=>{ const res = await post('/partner/toggle', { id: b.dataset.id }); Swal.fire(res.status?'Berhasil':'Gagal', res.message, res.status?'success':'error').then(()=>location.reload()); }));
document.querySelectorAll('.btn-rotate').forEach(b=>b.addEventListener('click', async ()=>{ const res = await post('/partner/rotate', { id: b.dataset.id, mode: 'all' }); if (res.status) { const box = document.getElementById('kredensialBox'); box.classList.remove('d-none'); box.innerHTML = 'API KEY BARU: <code>' + (res.data.api_key||'-') + '</code><br>SECRET BARU: <code>' + (res.data.hmac_secret||'-') + '</code>'; } Swal.fire(res.status?'Berhasil':'Gagal', res.message, res.status?'success':'error'); }));
</script>
@endsection
