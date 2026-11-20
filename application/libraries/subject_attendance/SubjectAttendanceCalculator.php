<?php

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Lecture attendance arithmetic, shared by the subject-wise attendance
 * service, its exports and the exam report card (attendance_mode =
 * 'lecture'), so every screen counts the same way.
 *
 * Statuses come from config/subject_attendance.php:
 *   counts_as present  -> held and attended
 *   counts_as absent   -> held, not attended
 *   counts_as excluded -> not counted
 * An unknown code counts as absent.
 */
class SubjectAttendanceCalculator
{
    /** @var array<string,array{label:string,counts_as:string}> */
    private array $statuses;

    /**
     * @param array<string,array{label:string,counts_as:string}> $statuses
     */
    public function __construct(array $statuses)
    {
        $this->statuses = $statuses;
    }

    /**
     * @param array<string,int> $counts status => number of lectures
     * @return array{held:int,attended:int}
     */
    public function totals(array $counts): array
    {
        $held = 0;
        $attended = 0;
        foreach ($counts as $status => $number) {
            $countsAs = $this->statuses[$status]['counts_as'] ?? 'absent';
            if ($countsAs === 'excluded') {
                continue;
            }
            $held += $number;
            if ($countsAs === 'present') {
                $attended += $number;
            }
        }

        return ['held' => $held, 'attended' => $attended];
    }

    /**
     * @param list<string> $statuses one entry per lecture
     * @return array{held:int,attended:int}
     */
    public function totalsOfList(array $statuses): array
    {
        $counts = [];
        foreach ($statuses as $status) {
            $counts[$status] = ($counts[$status] ?? 0) + 1;
        }

        return $this->totals($counts);
    }

    public function percent(int $attended, int $held): ?float
    {
        return $held > 0 ? round($attended * 100 / $held, 2) : null;
    }

    /**
     * Percentage plus what the student has to do about it.
     *
     * lectures_needed: lectures to attend in a row to reach the minimum.
     * can_miss: lectures that can still be missed while staying at it.
     *
     * @param array{held:int,attended:int} $total
     * @return array{
     *     held:int, attended:int, absent:int, percent:?float, is_short:bool,
     *     lectures_needed:int, can_miss:int
     * }
     */
    public function percentBlock(array $total, float $minPercent): array
    {
        $percent = $this->percent($total['attended'], $total['held']);
        $isShort = $percent !== null && $percent < $minPercent;
        $needed = 0;
        $canMiss = 0;
        if ($total['held'] > 0 && $minPercent > 0 && $minPercent < 100) {
            if ($isShort) {
                $needed = (int) ceil(($minPercent * $total['held'] - 100 * $total['attended']) / (100 - $minPercent));
            } else {
                $canMiss = (int) floor((100 * $total['attended'] - $minPercent * $total['held']) / $minPercent);
            }
        }

        return [
            'held'            => $total['held'],
            'attended'        => $total['attended'],
            'absent'          => $total['held'] - $total['attended'],
            'percent'         => $percent,
            'is_short'        => $isShort,
            'lectures_needed' => max(0, $needed),
            'can_miss'        => max(0, $canMiss),
        ];
    }

    /**
     * @return list<array{code:string,label:string,counts_as:string}>
     */
    public function statusList(): array
    {
        $list = [];
        foreach ($this->statuses as $code => $definition) {
            $list[] = [
                'code'      => (string) $code,
                'label'     => (string) $definition['label'],
                'counts_as' => (string) $definition['counts_as'],
            ];
        }

        return $list;
    }

    public function label(string $code): string
    {
        return (string) ($this->statuses[$code]['label'] ?? $code);
    }

    public function isKnown(string $code): bool
    {
        return isset($this->statuses[$code]);
    }

    public function codesText(): string
    {
        return implode(', ', array_keys($this->statuses));
    }
}
