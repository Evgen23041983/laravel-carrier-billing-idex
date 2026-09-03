<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;

trait NormalizesMsisdn
{
    protected function normalizeMsisdn(Request $request): void
    {
        $msisdn = $request->input('number') ?? $request->input('msisdn');

        $request->merge([
            'msisdn' => $msisdn ? ltrim($msisdn, '0') : null,
        ]);
    }
}
