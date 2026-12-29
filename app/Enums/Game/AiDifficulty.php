<?php

namespace App\Enums\Game;

enum AiDifficulty: string
{
    case BEGINNER = 'beginner';
    case INTERMEDIATE = 'intermediate';
    case ADVANCED = 'advanced';
    case EXPERT = 'expert';

    public function label(): string
    {
        return match ($this) {
            self::BEGINNER => 'Débutant',
            self::INTERMEDIATE => 'Intermédiaire',
            self::ADVANCED => 'Avancé',
            self::EXPERT => 'Expert',
        };
    }

    /** Profondeur maximale de recherche (en coups, une chaîne de captures compte pour un seul). */
    public function maxDepth(): int
    {
        return match ($this) {
            self::BEGINNER => 1,
            self::INTERMEDIATE => 2,
            self::ADVANCED => 4,
            self::EXPERT => 8,
        };
    }

    /** Temps de réflexion maximal en millisecondes. */
    public function budgetMs(): int
    {
        return match ($this) {
            self::BEGINNER => 100,
            self::INTERMEDIATE => 300,
            self::ADVANCED => (int) env('AI_BUDGET_ADVANCED', 1000),
            self::EXPERT => (int) env('AI_BUDGET_EXPERT', 2000),
        };
    }

    /** Pourcentage de coups choisis au hasard (erreurs volontaires). */
    public function blunderPercent(): int
    {
        return match ($this) {
            self::BEGINNER => 40,
            self::INTERMEDIATE => 10,
            default => 0,
        };
    }
}
