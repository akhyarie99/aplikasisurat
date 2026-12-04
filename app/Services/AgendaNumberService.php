<?php

namespace App\Services;

use App\Models\AgendaSequence;
use App\Models\SystemSetting;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AgendaNumberService
{
    public function nextIncomingNumber(?Carbon $date = null): string
    {
        $format = SystemSetting::getValue(
            'agenda_format_incoming',
            config('correspondence.agenda_formats.incoming', 'AG-SM/{YYYY}/{MM}/{SEQ}')
        );

        return $this->generate('incoming', (string) $format, $date ?? now());
    }

    public function nextOutgoingNumber(?Carbon $date = null): string
    {
        $format = SystemSetting::getValue(
            'agenda_format_outgoing',
            config('correspondence.agenda_formats.outgoing', 'SK/{YYYY}/{MM}/{SEQ}')
        );

        return $this->generate('outgoing', (string) $format, $date ?? now());
    }

    protected function generate(string $prefix, string $format, Carbon $date): string
    {
        $year = $date->format('Y');
        $month = $date->format('m');
        $sequenceKey = "{$prefix}:{$year}:{$month}";

        $nextSeq = DB::transaction(function () use ($sequenceKey) {
            $sequence = AgendaSequence::where('sequence_key', $sequenceKey)
                ->lockForUpdate()
                ->first();

            if (! $sequence) {
                $sequence = AgendaSequence::create([
                    'sequence_key' => $sequenceKey,
                    'last_number' => 0,
                ]);
                $sequence = AgendaSequence::whereKey($sequence->id)->lockForUpdate()->first();
            }

            $sequence->last_number = $sequence->last_number + 1;
            $sequence->save();

            return $sequence->last_number;
        });

        $seqPadded = str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);

        return str_replace(
            ['{YYYY}', '{MM}', '{SEQ}'],
            [$year, $month, $seqPadded],
            $format
        );
    }
}
