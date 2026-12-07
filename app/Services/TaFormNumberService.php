<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class TaFormNumberService
{
    // Shows the next number without consuming it (used for the form preview).
    public function peek(string $type = 'TA'): string
    {
        $period = now()->format('Y-m');

        $last = DB::table('ta_form_sequences')
            ->where('type', $type)
            ->where('period', $period)
            ->value('last_number') ?? 0;

        return sprintf('%s-%s-%04d', $type, $period, $last + 1);
    }

    // Consumes the next number. Must be called inside a DB transaction.
    public function next(string $type = 'TA'): string
    {
        $period = now()->format('Y-m');

        DB::table('ta_form_sequences')->insertOrIgnore(['type' => $type, 'period' => $period, 'last_number' => 0]);

        $row = DB::table('ta_form_sequences')
            ->where('type', $type)
            ->where('period', $period)
            ->lockForUpdate()
            ->first();

        $number = $row->last_number + 1;

        DB::table('ta_form_sequences')
            ->where('type', $type)
            ->where('period', $period)
            ->update(['last_number' => $number]);

        return sprintf('%s-%s-%04d', $type, $period, $number);
    }
}
