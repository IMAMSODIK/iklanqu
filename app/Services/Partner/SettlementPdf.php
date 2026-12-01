<?php
namespace App\Services\Partner;
use App\Models\PartnerSettlement;
class SettlementPdf
{
 public static function render(PartnerSettlement $s): string
 {
  $s->loadMissing('partner');
  $rows=[];
  $rows[]='FAKTUR SETTLEMENT IKLANIN';
  $rows[]='Nomor: '.($s->invoice_number??'-');
  $rows[]='Partner: '.($s->partner->nama??'-').' ('.($s->partner->kode??'-').')';
  $rows[]='Periode: '.$s->periode;
  $rows[]='Jumlah iklan: '.$s->jumlah_iklan;
  $rows[]='Total board price: Rp '.number_format((float)$s->total_board_price,0,',','.');
  $rows[]='Total web price (info): Rp '.number_format((float)$s->total_web_price,0,',','.');
  $rows[]='Status: '.$s->status;
  $rows[]='Tanggal tagih: '.($s->tanggal_tagih?->toDateString()??'-');
  $rows[]='Jatuh tempo: '.($s->jatuh_tempo?->toDateString()??'-');
  if ($s->catatan) $rows[]='Catatan: '.$s->catatan;
  $text=implode("\n",$rows)."\n";
  $escaped=self::escape($text);
  $content="BT /F1 12 Tf 50 770 Td 14 TL ".implode(' Tj T* ',array_map(fn($l)=>"(".$l.")",explode("\n",trim($escaped))))." Tj ET";
  $objects=[];
  $objects[1]='<< /Type /Catalog /Pages 2 0 R >>';
  $objects[2]='<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
  $objects[3]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>';
  $objects[4]='<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
  $objects[5]='<< /Length '.strlen($content).' >> stream\n'.$content.'\nendstream';
  $pdf="%PDF-1.4\n"; $offsets=[];
  foreach ($objects as $n=>$body) { $offsets[$n]=strlen($pdf); $pdf.=$n.' 0 obj\n'.$body."\nendobj\n"; }
  $xref=strlen($pdf);
  $pdf.='xref\n0 '.(count($objects)+1)."\n0000000000 65535 f \n";
  for ($i=1;$i<=count($objects);$i++) $pdf.=sprintf('%010d 00000 n ',$offsets[$i])."\n";
  $pdf.='trailer << /Size '.(count($objects)+1).' /Root 1 0 R >>\nstartxref\n'.$xref."\n%%EOF";
  return $pdf;
 }
 private static function escape(string $text): string
 {
  $out=''; $len=strlen($text);
  for ($i=0;$i<$len;$i++) { $c=$text[$i]; if ($c==='('||$c===')'||$c==='\\') $out.='\\'; if (ord($c)>126) { $out.='?'; continue; } if ($c==="\n") { $out.="\n"; continue; } $out.=$c; }
  return $out;
 }
}
