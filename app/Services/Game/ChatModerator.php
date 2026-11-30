<?php

namespace App\Services\Game;

use Illuminate\Support\Str;

/** Filtre simple : longueur, liens, mots interdits (liste de base + mots ajoutés par l'administration). */
class ChatModerator
{
    /** @return array{0: ?string, 1: ?string} [message nettoyé, erreur] */
    public function check(string $raw): array
    {
        $body = strip_tags($raw);
        $body = (string) preg_replace('/[\x00-\x1F\x7F]/u', ' ', $body);
        $body = trim((string) preg_replace('/\s+/u', ' ', $body));

        if ($body === '') {
            return [null, 'Message vide.'];
        }

        $max = (int) config('galsen.chat.max_length', 200);

        if (mb_strlen($body) > $max) {
            return [null, "Message trop long ($max caractères maximum)."];
        }

        $plain = Str::lower(Str::ascii($body));

        if (preg_match('~(https?:|www\.|\b[a-z0-9-]+\.(com|net|org|sn|fr|io|me|ly|xyz|info)\b)~', $plain)) {
            return [null, 'Les liens ne sont pas autorisés.'];
        }

        foreach (app(AppSettings::class)->bannedWords() as $word) {
            if ($word !== '' && preg_match('/\b' . preg_quote((string) $word, '/') . '/', $plain)) {
                return [null, 'Message refusé : langage inapproprié.'];
            }
        }

        return [$body, null];
    }
}
