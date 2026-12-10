<?php

namespace App\Support;

use Carbon\CarbonInterface;

final class ReportSkills
{
    public const EIGHT = [
        'speaking' => 'Speaking',
        'listening' => 'Listening',
        'reading' => 'Reading',
        'writing' => 'Writing',
        'vocabulary' => 'Vocabulary',
        'grammar' => 'Grammar',
        'pronunciation' => 'Pronunciation',
        'confidence_participation' => 'Confidence/Participation',
    ];

    public const FOUR = [
        'speaking' => self::EIGHT['speaking'],
        'reading' => self::EIGHT['reading'],
        'listening' => self::EIGHT['listening'],
        'writing' => self::EIGHT['writing'],
    ];

    public const FOUR_SKILL_SNAPSHOT_VERSION = 3;

    private const FOUR_SKILL_START_MONTH = '2026-12-01';

    public static function forPeriod(CarbonInterface $startMonth): array
    {
        return $startMonth->toDateString() >= self::FOUR_SKILL_START_MONTH ? self::FOUR : self::EIGHT;
    }

    public static function forSnapshot(array $snapshot): array
    {
        return ($snapshot['snapshot_version'] ?? null) === self::FOUR_SKILL_SNAPSHOT_VERSION
            ? self::FOUR
            : self::EIGHT;
    }
}
