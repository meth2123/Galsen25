<?php

namespace App\Console\Commands;

use App\Services\Game\LeagueService;
use Illuminate\Console\Command;

class CloseLeagueWeekCommand extends Command
{
    protected $signature = 'leagues:close-week';
    protected $description = 'Clôture la semaine des ligues (promotions, relégations et remise à zéro des points)';

    public function handle(LeagueService $leagues): int
    {
        $res = $leagues->closeWeek();
        $this->info("Semaine clôturée : {$res['promoted']} promu(s), {$res['relegated']} relégué(s), {$res['champions']} champion(s).");

        return self::SUCCESS;
    }
}