<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * The subject categories an exam subject can carry - the same values the
 * subjects master uses (subjects.subject_type) and the front end offers:
 * Main, skill_based, Additional (Minor/Additional), co_scholastic,
 * extra_curricular_activities.
 *
 * Rows and report-card templates saved before this vocabulary used
 * "major" / "minor"; normalize() maps those to Main / Additional so old
 * data and templates keep working.
 */
final class ExamSubjectType
{
    public const MAIN = 'Main';
    public const SKILL_BASED = 'skill_based';
    public const ADDITIONAL = 'Additional';
    public const CO_SCHOLASTIC = 'co_scholastic';
    public const EXTRA_CURRICULAR = 'extra_curricular_activities';

    public const DEFAULT = self::MAIN;

    public const ALL = [
        self::MAIN,
        self::SKILL_BASED,
        self::ADDITIONAL,
        self::CO_SCHOLASTIC,
        self::EXTRA_CURRICULAR
    ];

    private const LEGACY = [
        'major' => self::MAIN,
        'minor' => self::ADDITIONAL
    ];

    /**
     * The canonical spelling of $value (case-insensitive, legacy
     * "major"/"minor" accepted), or null when it is not a known type.
     */
    public static function normalize($value): ?string
    {
        $key = strtolower(trim((string) $value));
        if ($key === '') {
            return null;
        }
        if (isset(self::LEGACY[$key])) {
            return self::LEGACY[$key];
        }
        foreach (self::ALL as $type) {
            if (strtolower($type) === $key) {
                return $type;
            }
        }

        return null;
    }

    /**
     * Like normalize(), but falls back to DEFAULT for empty or unknown values.
     */
    public static function orDefault($value): string
    {
        return self::normalize($value) ?? self::DEFAULT;
    }

    /**
     * Whether a subject of this type may count in a total. Additional
     * subjects print in their own grade table on the card, so they never
     * add to the marks total, whatever include_in_total says.
     */
    public static function countsInTotal($value): bool
    {
        return self::orDefault($value) !== self::ADDITIONAL;
    }

    public static function allowedList(): string
    {
        return '"' . implode('", "', self::ALL) . '"';
    }
}
