<?php
namespace App\Console\Commands;
use App\Services\Partner\SettlementService;
use Illuminate\Console\Command;
class SettlementsGenerate extends Command
{
 protected $signature='settlements:generate {--periode=} {--partner=} {--dry-run}';
 protected $description='Buat faktur settlement bulanan partner (idempotent)';
 public function handle(SettlementService $svc): int
 {
  try { $res=$svc->generate($this->option('periode')?:null,$this->option('partner')?:null,(bool)$this->option('dry-run'));
  } catch (\InvalidArgumentException $e) { $this->error($e->getMessage()); return 1; }
  $this->info('Periode: '.$res['periode']);
  foreach ($res['results'] as $r) $this->line(json_encode($r,JSON_UNESCAPED_SLASHES));
  return 0;
 }
}
