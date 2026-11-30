<?php

namespace App\Services\Game;

/**
 * Glicko-2 (Mark Glickman), calcul pur sans base de données.
 * $player  : ['rating' => float, 'rd' => float, 'vol' => float]
 * $results : liste de ['rating' => float, 'rd' => float, 'score' => 1.0|0.5|0.0]
 * Retourne : ['rating', 'rd', 'vol'] après la période.
 */
final class Glicko2
{
    private const SCALE = 173.7178;
    private const MAX_RD = 350.0;

    public function __construct(
        private float $tau = 0.5,
        private float $epsilon = 0.000001,
    ) {}

    public function update(array $player, array $results): array
    {
        $mu = ($player['rating'] - 1500.0) / self::SCALE;
        $phi = $player['rd'] / self::SCALE;
        $sigma = $player['vol'];

        // Aucune partie dans la période : seule l'incertitude augmente.
        if ($results === []) {
            $phiStar = sqrt($phi ** 2 + $sigma ** 2);

            return [
                'rating' => $player['rating'],
                'rd' => min(self::MAX_RD, $phiStar * self::SCALE),
                'vol' => $sigma,
            ];
        }

        $vInverse = 0.0;
        $sum = 0.0;

        foreach ($results as $r) {
            $muJ = ($r['rating'] - 1500.0) / self::SCALE;
            $phiJ = $r['rd'] / self::SCALE;
            $g = $this->g($phiJ);
            $e = $this->expected($mu, $muJ, $phiJ);

            $vInverse += $g ** 2 * $e * (1.0 - $e);
            $sum += $g * ($r['score'] - $e);
        }

        $v = 1.0 / $vInverse;
        $delta = $v * $sum;

        $newSigma = $this->newVolatility($phi, $sigma, $v, $delta);
        $phiStar = sqrt($phi ** 2 + $newSigma ** 2);
        $newPhi = 1.0 / sqrt(1.0 / ($phiStar ** 2) + 1.0 / $v);
        $newMu = $mu + ($newPhi ** 2) * $sum;

        return [
            'rating' => $newMu * self::SCALE + 1500.0,
            'rd' => min(self::MAX_RD, $newPhi * self::SCALE),
            'vol' => $newSigma,
        ];
    }

    private function g(float $phi): float
    {
        return 1.0 / sqrt(1.0 + 3.0 * $phi ** 2 / (M_PI ** 2));
    }

    private function expected(float $mu, float $muJ, float $phiJ): float
    {
        return 1.0 / (1.0 + exp(-$this->g($phiJ) * ($mu - $muJ)));
    }

    /** Algorithme d'Illinois (étape 5 de la spécification Glicko-2). */
    private function newVolatility(float $phi, float $sigma, float $v, float $delta): float
    {
        $a = log($sigma ** 2);
        $phi2 = $phi ** 2;
        $delta2 = $delta ** 2;
        $tau2 = $this->tau ** 2;

        $f = function (float $x) use ($a, $phi2, $delta2, $v, $tau2): float {
            $ex = exp($x);

            return $ex * ($delta2 - $phi2 - $v - $ex) / (2.0 * ($phi2 + $v + $ex) ** 2)
                - ($x - $a) / $tau2;
        };

        $A = $a;

        if ($delta2 > $phi2 + $v) {
            $B = log($delta2 - $phi2 - $v);
        } else {
            $k = 1;
            while ($k < 100 && $f($a - $k * $this->tau) < 0) {
                $k++;
            }
            $B = $a - $k * $this->tau;
        }

        $fA = $f($A);
        $fB = $f($B);

        for ($i = 0; $i < 200 && abs($B - $A) > $this->epsilon; $i++) {
            $C = $A + ($A - $B) * $fA / ($fB - $fA);
            $fC = $f($C);

            if ($fC * $fB <= 0) {
                $A = $B;
                $fA = $fB;
            } else {
                $fA = $fA / 2.0;
            }

            $B = $C;
            $fB = $fC;
        }

        return exp($A / 2.0);
    }
}
