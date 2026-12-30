<?php

namespace App\Services\Game;

use Illuminate\Support\Facades\DB;
use Throwable;

/** Réglages enregistrés en base (modifiables par les administrateurs), avec repli sur config/galsen.php. */
class AppSettings
{
    private array $cache = [];

    public function get(string $key, ?string $default = null): ?string
    {
        if (! array_key_exists($key, $this->cache)) {
            try {
                $this->cache[$key] = DB::table('settings')->where('key', $key)->value('value');
            } catch (Throwable) {
                $this->cache[$key] = null;
            }
        }

        return $this->cache[$key] ?? $default;
    }

    public function set(string $key, ?string $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => now()]);
        $this->cache[$key] = $value;
    }

    public function reconnectSeconds(): int
    {
        $stored = $this->get('reconnect_seconds');

        return $stored !== null
            ? max(10, min(600, (int) $stored))
            : max(10, (int) config('galsen.reconnect_seconds', 60));
    }

    /** Mots ajoutés par les administrateurs (en plus de la liste de base). */
    public function extraBannedWords(): array
    {
        $stored = $this->get('banned_words');
        $decoded = $stored ? json_decode($stored, true) : [];

        return is_array($decoded) ? array_values($decoded) : [];
    }

    public function bannedWords(): array
    {
        return array_values(array_unique(array_merge((array) config('galsen.chat.banned', []), $this->extraBannedWords())));
    }

    public function announcement(): ?string
    {
        $text = trim((string) $this->get('announcement', ''));

        return $text === '' ? null : $text;
    }
}
