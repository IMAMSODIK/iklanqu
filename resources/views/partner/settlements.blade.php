@extends('layouts.template')
@section('content')
<div class="container-fluid"><div class="page-title"><div class="row"><div class="col-6"><h4>{{ $pageTitle }}</h4></div></div></div></div>
<div class="container-fluid"><div class="card p-4">
 <form method="GET" class="row g-2 mb-3">
  <div class="col-md-3"><select name="partner_id" class="form-control"><option value="">Semua partner</option>@foreach($partners as $p)<option value="{{ $p->id }}" {{ (string)($filter['partner_id']??'')===(string)$p->id?'selected':'' }}>{{ $p->kode }}</option>@endforeach</select></div>
  <div class="col-md-2"><input name="periode" class="form-control" placeholder="YYYY-MM" value="{{ $filter['periode']??'' }}"></div>
  <div class="col-md-2"><select name="status" class="form-control"><option value="">Semua status</option>@foreach(['terbuka','ditagih','menunggu_verifikasi_bayar','dibayar','dibatalkan'] as $st)<option {{ ($filter['status']??'')===$st?'selected':'' }}>{{ $st }}</option>@endforeach</select></div>
  <div class="col-md-2"><button class="btn btn-primary">Filter</button> <a href="/settlements/export/csv?partner_id={{ $filter['partner_id']??'' }}&periode={{ $filter['periode']??'' }}" class="btn btn-secondary">CSV</a></div>
  <div class="col-md-3 text-end"><button type="button" id="btnGenerate" class="btn btn-success">Jalankan sekarang</button></div>
 </form>
 <div class="table-responsive"><table class="table table-bordered align-middle">
  <thead class="table-light"><tr><th>Invoice</th><th>Partner</th><th>Periode</th><th>Iklan</th><th>Board (tagihan)</th><th>Web (info)</th><th>Status</th><th>Jatuh tempo</th><th>Reminder</th><th>Aksi</th></tr></thead>
  <tbody>
  @foreach($items as $s)
   @php $late = $s->isTerlambat() ? $s->jumlahTerlambatHari() : 0; @endphp
   <tr>
    <td><a href="/settlements/{{ $s->id }}"><strong>{{ $s->invoice_number }}</strong></a><br><small class="text-muted">{{ $s->tanggal_tagih?->toDateString() }}</small></td>
    <td>{{ $s->partner->kode }}</td>
    <td>{{ $s->periode }}</td>
    <td>{{ $s->jumlah_iklan }}</td>
    <td>Rp {{ number_format($s->total_board_price,0,',','.') }}</td>
    <td>Rp {{ number_format($s->total_web_price,0,',','.') }}</td>
    <td><span class="badge bg-secondary">{{ $s->status }}</span>@if($late>0)<br><span class="badge bg-danger">menunggak {{ $late }} hari</span>@endif</td>
    <td>{{ $s->jatuh_tempo?->toDateString() }}</td>
    <td>{{ $s->reminder_count }}</td>
    <td><a class="btn btn-sm btn-info" href="/settlements/{{ $s->id }}">Detail</a> <a class="btn btn-sm btn-secondary" href="/settlements/{{ $s->id }}/pdf">PDF</a> <button class="btn btn-sm btn-warning btn-resend" data-id="{{ $s->id }}">Kirim ulang</button></td>
   </tr>
  @endforeach
  </tbody>
 </table></div>
 {{ $items->links() }}
</div></div>
@endsection
@section('own_script')
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
const csrf2 = document.querySelector('meta[name="csrf-token"]')?.content;
document.getElementById('btnGenerate').addEventListener('click', async () => {
 const periode = prompt('Periode YYYY-MM (kosong = bulan lalu):', '');
 const r = await fetch('/settlements/generate', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf2 }, body: JSON.stringify({ periode: periode || null }) });
 const j = await r.json(); Swal.fire(j.status?'Berhasil':'Gagal', j.message, j.status?'success':'error').then(()=>location.reload());
});
document.querySelectorAll('.btn-resend').forEach(b=>b.addEventListener('click', async ()=>{ const r = await fetch('/settlements/'+b.dataset.id+'/resend', { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf2 } }); const j = await r.json(); Swal.fire(j.status?'Berhasil':'Gagal', j.message, j.status?'success':'error'); }));
</script>
@endsection
