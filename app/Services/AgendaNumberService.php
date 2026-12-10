<?php

namespace App\Services;

use App\Models\AgendaSequence;
use App\Models\Correspondence;
use App\Models\SystemSetting;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AgendaNumberService
{
    public function nextIncomingNumber(?Carbon $date = null): string
    {
        $format = $this->getFormat('incoming');

        return $this->generate('incoming', $format, $date ?? now());
    }

    public function nextOutgoingNumber(?Carbon $date = null): string
    {
        $format = $this->getFormat('outgoing');

        return $this->generate('outgoing', $format, $date ?? now());
    }

    public function getMode(string $prefix): string
    {
        $key = $prefix === 'outgoing' ? 'agenda_mode_outgoing' : 'agenda_mode_incoming';
        $mode = (string) SystemSetting::getValue($key, 'auto');

        return $mode === 'manual' ? 'manual' : 'auto';
    }

    public function getFormat(string $prefix): string
    {
        if ($prefix === 'outgoing') {
            return (string) SystemSetting::getValue(
                'agenda_format_outgoing',
                config('correspondence.agenda_formats.outgoing', 'SK/{YYYY}/{MM}/{SEQ}')
            );
        }

        return (string) SystemSetting::getValue(
            'agenda_format_incoming',
            config('correspondence.agenda_formats.incoming', 'AG-SM/{YYYY}/{MM}/{SEQ}')
        );
    }

    public function formatNumber(string $format, int $seq, Carbon $date): string
    {
        $year = $date->format('Y');
        $shortYear = $date->format('y');
        $month = $date->format('m');
        $roman = $this->romanMonth((int) $date->format('n'));
        $seqPadded = str_pad((string) max(1, $seq), 4, '0', STR_PAD_LEFT);

        return str_replace(
            ['{YYYY}', '{YY}', '{MM_ROMAN}', '{MM}', '{SEQ}'],
            [$year, $shortYear, $roman, $month, $seqPadded],
            $format
        );
    }

    public function getSequenceStatus(?Carbon $date = null): array
    {
        $targetDate = $date ?? now();

        return [
            'incoming' => $this->buildPrefixStatus('incoming', $targetDate),
            'outgoing' => $this->buildPrefixStatus('outgoing', $targetDate),
        ];
    }

    public function setCounter(string $prefix, int $lastNumber, ?Carbon $date = null): array
    {
        $targetDate = $date ?? now();
        $sequenceKey = $this->getSequenceKey($prefix, $targetDate);

        DB::transaction(function () use ($sequenceKey, $lastNumber) {
            AgendaSequence::updateOrCreate(
                ['sequence_key' => $sequenceKey],
                ['last_number' => max(0, $lastNumber)]
            );
        });

        return $this->buildPrefixStatus($prefix, $targetDate);
    }

    protected function buildPrefixStatus(string $prefix, Carbon $date): array
    {
        $sequenceKey = $this->getSequenceKey($prefix, $date);
        $format = $this->getFormat($prefix);
        $seq = AgendaSequence::where('sequence_key', $sequenceKey)->first();
        $lastNumber = (int) ($seq?->last_number ?? 0);

        $latestQuery = Correspondence::with('contact:id,name,organization')
            ->where('type', $prefix)
            ->orderByDesc('id');

        if ($prefix === Correspondence::TYPE_OUTGOING) {
            $latestQuery->whereNotNull('letter_number');
        } else {
            $latestQuery->whereNotNull('agenda_number');
        }

        $latest = $latestQuery->first();

        return [
            'sequence_key' => $sequenceKey,
            'mode' => $this->getMode($prefix),
            'format' => $format,
            'last_number' => $lastNumber,
            'last_formatted' => $lastNumber > 0 ? $this->formatNumber($format, $lastNumber, $date) : null,
            'next_number' => $lastNumber + 1,
            'next_preview' => $this->formatNumber($format, $lastNumber + 1, $date),
            'latest_letter' => $latest ? [
                'id' => $latest->id,
                'number' => $prefix === Correspondence::TYPE_OUTGOING ? $latest->letter_number : $latest->agenda_number,
                'letter_number' => $latest->letter_number,
                'subject' => $latest->subject,
                'priority' => $latest->priority,
                'recipient' => $latest->contact?->organization ?: ($latest->contact?->name ?: '-'),
                'status' => $latest->status,
                'created_at' => $latest->created_at?->toIso8601String(),
            ] : null,
        ];
    }

    protected function getSequenceKey(string $prefix, Carbon $date): string
    {
        return "{$prefix}:{$date->format('Y')}:{$date->format('m')}";
    }

    protected function romanMonth(int $month): string
    {
        return [
            1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV',
            5 => 'V', 6 => 'VI', 7 => 'VII', 8 => 'VIII',
            9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII',
        ][$month] ?? 'I';
    }

    protected function generate(string $prefix, string $format, Carbon $date): string
    {
        $sequenceKey = $this->getSequenceKey($prefix, $date);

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

        return $this->formatNumber($format, $nextSeq, $date);
    }
}
