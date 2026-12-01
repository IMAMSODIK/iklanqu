@extends('layouts.template')
@section('content')
<div class="container-fluid"><div class="page-title"><div class="row"><div class="col-8"><h4>{{ $pageTitle }}</h4><p class="text-muted">Partner {{ $settlement->partner->kode }} | Periode {{ $settlement->periode }} | Status {{ $settlement->status }} | Jatuh tempo {{ $settlement->jatuh_tempo?->toDateString() }}</p></div><div class="col-4 text-end"><a class="btn btn-secondary" href="/settlements/{{ $settlement->id }}/pdf">Unduh PDF</a></div></div></div></div>
<div class="container-fluid"><div class="card p-4">
 <div class="row mb-3">
  <div class="col-md-3"><strong>Total board:</strong> Rp {{ number_format($settlement->total_board_price,0,',','.') }}</div>
  <div class="col-md-3"><strong>Total web:</strong> Rp {{ number_format($settlement->total_web_price,0,',','.') }}</div>
  <div class="col-md-3"><strong>Bukti:</strong> @if($settlement->bukti_bayar_url)<a href="/storage/{{ $settlement->bukti_bayar_url }}" target="_blank">Lihat bukti</a> ({{ $settlement->transfer_at?->toDateString() }}, {{ $settlement->bank_pengirim }}, Rp {{ number_format($settlement->nominal_bayar??0,0,',','.') }})@else - @endif</div>
  <div class="col-md-3"><strong>Catatan:</strong> {{ $settlement->catatan ?? '-' }}</div>
 </div>
 <div class="mb-3">
  <button class="btn btn-success" id="btnLunas">Tandai lunas</button>
  <button class="btn btn-danger" id="btnTolakBukti">Tolak bukti</button>
 </div>
 <div class="table-responsive"><table class="table table-bordered">
  <thead class="table-light"><tr><th>ID</th><th>Nama</th><th>Ref</th><th>Pengiklan</th><th>Board</th><th>Web</th><th>Total</th><th>Paid at</th></tr></thead>
  <tbody>@foreach($campaigns as $c)<tr><td>{{ $c->id }}</td><td>{{ $c->name }}</td><td>{{ $c->partner_ref }}</td><td>{{ $c->user->email ?? '-' }}</td><td>{{ number_format($c->board_price,0,',','.') }}</td><td>{{ number_format($c->web_price,0,',','.') }}</td><td>{{ number_format($c->total_price,0,',','.') }}</td><td>{{ $c->partner_paid_at }}</td></tr>@endforeach</tbody>
 </table></div>
</div></div>
@endsection
@section('own_script')
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
const csrf3 = document.querySelector('meta[name="csrf-token"]')?.content;
async function verify(action, catatan) { const r = await fetch('/settlements/{{ $settlement->id }}/verify', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf3 }, body: JSON.stringify({ action, catatan }) }); return r.json(); }
document.getElementById('btnLunas').addEventListener('click', async () => { const j = await verify('lunas', ''); Swal.fire(j.status?'Berhasil':'Gagal', j.message, j.status?'success':'error').then(()=>location.reload()); });
document.getElementById('btnTolakBukti').addEventListener('click', async () => { const { value } = await Swal.fire({ title: 'Alasan penolakan', input: 'textarea', showCancelButton: true }); if (!value) return; const j = await verify('tolak', value); Swal.fire(j.status?'Berhasil':'Gagal', j.message, j.status?'success':'error').then(()=>location.reload()); });
</script>
@endsection
