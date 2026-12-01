<?php
namespace App\Mail;
use App\Models\PartnerSettlement;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
class SettlementInvoiceMail extends Mailable
{
 use Queueable, SerializesModels;
 public function __construct(public PartnerSettlement $settlement, public string $pdf) {}
 public function build()
 {
  $s=$this->settlement->loadMissing('partner');
  return $this->subject('Faktur settlement '.$s->invoice_number.' periode '.$s->periode)->html('<p>Halo '.$s->partner->nama.',</p><p>Faktur settlement periode '.$s->periode.' telah terbit. Nomor: '.$s->invoice_number.'. Total board price: Rp '.number_format((float)$s->total_board_price,0,',','.').'. Jatuh tempo: '.($s->jatuh_tempo?->toDateString()??'-').'.</p><p>PDF faktur terlampir.</p>')->attachData($this->pdf, ($s->invoice_number??'faktur').'.pdf', ['mime'=>'application/pdf']);
 }
}
