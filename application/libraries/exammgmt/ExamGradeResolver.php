<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Pure percentage -> grade lookup against an explicit set of bands. No
 * DB/CI dependency, so it is unit-testable and shared by the engine and
 * the report provider.
 *
 * A value takes the band with the greatest min_value that is still <=
 * the value. max_value is deliberately not used to reject a value: bands
 * are typically authored on whole numbers ("85-89", "90-95") while
 * percentages are decimals (89.5), so testing max_value would leave gaps
 * that resolve to no grade at all.
 */
class ExamGradeResolver
{
    /** @var array<int,array{grade_label:string,min_value:float}> sorted by min_value desc */
    private array $bands;

    /**
     * @param array<int,array<string,mixed>> $bands rows with grade_label, min_value (max_value ignored)
     */
    public function __construct(array $bands)
    {
        $normalized = array_map(static fn (array $band): array => [
            'grade_label' => (string) $band['grade_label'],
            'min_value' => (float) $band['min_value']
        ], $bands);

        usort($normalized, static fn (array $a, array $b): int => $b['min_value'] <=> $a['min_value']);

        $this->bands = $normalized;
    }

    public function resolve(float $value): string
    {
        foreach ($this->bands as $band) {
            if ($value >= $band['min_value']) {
                return $band['grade_label'];
            }
        }

        return '';
    }
}
