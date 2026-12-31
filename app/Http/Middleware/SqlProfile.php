<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SqlProfile
{
    public function handle(Request $request, Closure $next)
    {
        if (! env('SQL_PROFILE')) {
            return $next($request);
        }
        $t = microtime(true);
        $n = 0;
        $ms = 0.0;
        $slow = [];
        DB::listen(function ($q) use (&$n, &$ms, &$slow) {
            $n++;
            $ms += $q->time;
            $slow[] = [round($q->time, 1), substr(preg_replace('/\s+/', ' ', $q->sql), 0, 90)];
        });
        $response = $next($request);
        usort($slow, fn ($a, $b) => $b[0] <=> $a[0]);
        Log::warning('SQLPROFILE ' . $request->method() . ' /' . $request->path()
            . ' requetes=' . $n . ' sql_ms=' . round($ms) . ' total_ms=' . round((microtime(true) - $t) * 1000)
            . ' lentes=' . json_encode(array_slice($slow, 0, 3), JSON_UNESCAPED_UNICODE));

        return $response;
    }
}
