<?php

namespace Tests\Unit\Game;

use App\Services\Game\Glicko2;
use PHPUnit\Framework\TestCase;

class Glicko2Test extends TestCase
{
    public function test_reference_example_from_the_glicko2_paper(): void
    {
        // Exemple publié par Glickman : tau = 0.5.
        $new = (new Glicko2(0.5))->update(
            ['rating' => 1500.0, 'rd' => 200.0, 'vol' => 0.06],
            [
                ['rating' => 1400.0, 'rd' => 30.0, 'score' => 1.0],
                ['rating' => 1550.0, 'rd' => 100.0, 'score' => 0.0],
                ['rating' => 1700.0, 'rd' => 300.0, 'score' => 0.0],
            ],
        );

        $this->assertEqualsWithDelta(1464.06, $new['rating'], 0.05);
        $this->assertEqualsWithDelta(151.52, $new['rd'], 0.05);
        $this->assertEqualsWithDelta(0.05999, $new['vol'], 0.0001);
    }

    public function test_win_raises_and_loss_lowers_the_rating(): void
    {
        $g = new Glicko2();
        $me = ['rating' => 1500.0, 'rd' => 200.0, 'vol' => 0.06];
        $opp = ['rating' => 1500.0, 'rd' => 200.0, 'score' => 1.0];

        $win = $g->update($me, [$opp]);
        $loss = $g->update($me, [['score' => 0.0] + $opp]);

        $this->assertGreaterThan(1500.0, $win['rating']);
        $this->assertLessThan(1500.0, $loss['rating']);
        $this->assertLessThan(200.0, $win['rd']); // une partie jouée réduit l'incertitude
    }

    public function test_equal_new_players_gain_and_lose_the_same_amount(): void
    {
        $g = new Glicko2();
        $p = ['rating' => 1500.0, 'rd' => 350.0, 'vol' => 0.06];

        $winner = $g->update($p, [['rating' => 1500.0, 'rd' => 350.0, 'score' => 1.0]]);
        $loser = $g->update($p, [['rating' => 1500.0, 'rd' => 350.0, 'score' => 0.0]]);

        $this->assertEqualsWithDelta($winner['rating'] - 1500.0, 1500.0 - $loser['rating'], 0.001);
    }

    public function test_draw_between_equals_keeps_the_rating(): void
    {
        $new = (new Glicko2())->update(
            ['rating' => 1500.0, 'rd' => 350.0, 'vol' => 0.06],
            [['rating' => 1500.0, 'rd' => 350.0, 'score' => 0.5]],
        );

        $this->assertEqualsWithDelta(1500.0, $new['rating'], 0.0001);
        $this->assertLessThan(350.0, $new['rd']);
    }

    public function test_no_games_only_increases_uncertainty(): void
    {
        $new = (new Glicko2())->update(['rating' => 1620.0, 'rd' => 100.0, 'vol' => 0.06], []);

        $this->assertSame(1620.0, $new['rating']);
        $this->assertGreaterThan(100.0, $new['rd']);
    }
}
