<?php

namespace App\Console\Commands\Vera;

use App\Services\Vera\VeraCheck;
use Illuminate\Console\Command;

/** Compara 5 cifras de VERA con las de los indicadores (VeraCheck). Solo lee. */
class CheckCommand extends Command
{
    protected $signature = 'vera:check';

    protected $description = 'Comprueba que VERA y los indicadores dan las mismas cifras';

    public function handle(): int
    {
        $bad = 0;
        foreach (VeraCheck::compare() as $r) {
            $bad += $r['ok'] ? 0 : 1;
            $this->line(($r['ok'] ? '<info>CUADRA</info>  ' : '<error>DIFIERE</error> ') . $r['figure']);
            $this->line("   VERA:      {$r['vera']}");
            $this->line("   Indicador: {$r['indicator']}  ({$r['source']})");
        }
        $this->line(5 - $bad . ' de 5 cuadran.');

        return $bad ? self::FAILURE : self::SUCCESS;
    }
}
