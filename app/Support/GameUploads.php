<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

class GameUploads
{
    public const EXT = ['html', 'htm', 'js', 'mjs', 'css', 'json', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'svg', 'ico', 'mp3', 'ogg', 'wav', 'm4a', 'woff', 'woff2', 'ttf', 'otf', 'wasm', 'txt'];
    public const MIME = [
        'html' => 'text/html; charset=utf-8', 'htm' => 'text/html; charset=utf-8', 'js' => 'text/javascript; charset=utf-8', 'mjs' => 'text/javascript; charset=utf-8',
        'css' => 'text/css; charset=utf-8', 'json' => 'application/json', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif',
        'webp' => 'image/webp', 'svg' => 'image/svg+xml', 'ico' => 'image/x-icon', 'mp3' => 'audio/mpeg', 'ogg' => 'audio/ogg', 'wav' => 'audio/wav', 'm4a' => 'audio/mp4',
        'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'otf' => 'font/otf', 'wasm' => 'application/wasm', 'txt' => 'text/plain; charset=utf-8',
    ];

    public static function dir(int $gameId): string { return storage_path('app/games/' . $gameId); }

    public static function extractZip(UploadedFile $f, int $gameId): void
    {
        $zip = new ZipArchive();
        if ($zip->open($f->getRealPath()) !== true) {
            throw new RuntimeException('Archive illisible.');
        }
        if ($zip->numFiles < 1 || $zip->numFiles > 2000) {
            throw new RuntimeException('L’archive doit contenir entre 1 et 2000 fichiers.');
        }

        $entries = [];
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $st = $zip->statIndex($i);
            $name = str_replace('\\', '/', $st['name']);
            if (str_ends_with($name, '/') || str_starts_with($name, '__MACOSX/') || basename($name) === '.DS_Store') {
                continue;
            }
            if (str_starts_with($name, '/') || str_contains($name, '../') || str_contains($name, "\0") || preg_match('#(^|/)\.#', $name)) {
                throw new RuntimeException('Chemin interdit dans l’archive : ' . $name);
            }
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (! in_array($ext, self::EXT, true)) {
                throw new RuntimeException('Type de fichier non autorisé : ' . $name);
            }
            $total += (int) $st['size'];
            if ($total > 300 * 1024 * 1024) {
                throw new RuntimeException('Archive trop volumineuse une fois décompressée (300 Mo maximum).');
            }
            $entries[] = [$i, $name];
        }

        $names = array_column($entries, 1);
        $prefix = '';
        if (! in_array('index.html', $names, true)) {
            $first = explode('/', $names[0] ?? '')[0] ?? '';
            $all = $first !== '' && count(array_filter($names, fn ($n) => str_starts_with($n, $first . '/'))) === count($names);
            if ($all && in_array($first . '/index.html', $names, true)) {
                $prefix = $first . '/';
            } else {
                throw new RuntimeException('index.html doit être à la racine de l’archive.');
            }
        }

        $base = self::dir($gameId);
        File::deleteDirectory($base);
        File::ensureDirectoryExists($base, 0755);

        foreach ($entries as [$i, $name]) {
            $rel = substr($name, strlen($prefix));
            $dest = $base . '/' . $rel;
            File::ensureDirectoryExists(dirname($dest), 0755);
            $in = $zip->getStream($zip->getNameIndex($i));
            $out = fopen($dest, 'wb');
            stream_copy_to_stream($in, $out);
            fclose($in);
            fclose($out);
        }
        $zip->close();
    }
}
