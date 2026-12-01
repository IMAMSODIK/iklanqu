<?php
namespace App\Console\Commands;
use App\Services\Partner\SettlementService;
use Illuminate\Console\Command;
class SettlementsRemind extends Command
{
 protected $signature='settlements:remind';
 protected $description='Kirim pengingat jatuh tempo settlement H-3, H, H+3';
 public function handle(SettlementService $svc): int { $r=$svc->remind(); $this->info('Pengingat terkirim: '.($r['sent']??0)); return 0; }
}
