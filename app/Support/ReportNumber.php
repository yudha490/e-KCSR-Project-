<?php

namespace App\Support;

use App\Models\Plant;
use App\Models\Report;

/**
 * The report number, eight segments, built once on the first save.
 *
 *   EKCSR/0017/0023/00002/05/02/2026/4Z53A
 *    [1]  [2]  [3]   [4]  [5][6][7]  [8]
 *
 * The format is the product owner's, kept verbatim (K-07, 27 Nov 2026): the
 * date sits mid-number in DD/MM/YYYY because that is how the printed form has
 * always read, and the PRD's "six segments" is the part that was wrong. Do not
 * "fix" the date order.
 *
 * Segments 1–3, 5 and 6 never change for a given report. Segments 4 and 8 are
 * NOT fixed until the first save — before that the screen prints them as
 * pending, which is why `build()` takes them as arguments rather than making
 * them up.
 */
class ReportNumber
{
    /** Segment 1. Not configurable; the account prints it on every form. */
    public const PREFIX = 'EKCSR';

    /**
     * The eight segments as the header prints them while the report is unsaved:
     * `['v' => text, 'on' => bool, 'pending' => bool]`.
     *
     * A segment the reader has not earned yet reads as the placeholder the
     * form prints — `----` for a code, `--` for a date part — and the two that
     * are only assigned on the first save read as `00000` and `-----`
     * (new-report.html:1885). They are NOT the word "pending": the reader sees
     * the slot the digit will land in, not a status message.
     */
    public static function draftSegments(?Plant $plant, ?string $visitDate): array
    {
        $d = $visitDate ? strtotime($visitDate) : null;
        $valid = $d !== false && $visitDate !== null;

        return [
            ['v' => self::PREFIX, 'on' => true, 'pending' => false],
            ['v' => $plant ? self::code($plant->customer_id) : '----', 'on' => (bool) $plant, 'pending' => false],
            ['v' => $plant ? self::code($plant->id) : '----', 'on' => (bool) $plant, 'pending' => false],
            ['v' => '00000', 'on' => false, 'pending' => true],
            ['v' => $valid ? date('d', $d) : '--', 'on' => $valid, 'pending' => false],
            ['v' => $valid ? date('m', $d) : '--', 'on' => $valid, 'pending' => false],
            ['v' => $valid ? date('Y', $d) : '----', 'on' => $valid, 'pending' => false],
            ['v' => '-----', 'on' => false, 'pending' => true],
        ];
    }

    /** Everything the reader must have chosen before the number is complete. */
    public static function complete(?Plant $plant, ?string $visitDate): bool
    {
        return $plant !== null && $visitDate !== null && $visitDate !== '';
    }

    /**
     * The next sequence for one customer + plant, and the ten characters that
     * finish the number.
     *
     * The sequence is counted per customer+plant, not globally: `00002` is the
     * second report ever raised for that site, which is what the printed form
     * means by it.
     *
     * @return array{0:string, 1:string} [identifier, uniqueCode]
     */
    public static function assign(Plant $plant, string $visitDate): array
    {
        $seq = Report::query()
            ->where('customer_id', $plant->customer_id)
            ->where('plant_id', $plant->id)
            ->whereNotNull('report_identifier')
            ->count() + 1;

        $code = self::randomCode();
        $segments = [
            self::PREFIX,
            self::code($plant->customer_id),
            self::code($plant->id),
            str_pad((string) $seq, 5, '0', STR_PAD_LEFT),
            date('d', strtotime($visitDate)),
            date('m', strtotime($visitDate)),
            date('Y', strtotime($visitDate)),
            $code,
        ];

        return [implode('/', $segments), $code];
    }

    /** Zero-padded four digits, the width the live data uses (`0017`, `0023`). */
    public static function code(int|string $id): string
    {
        return str_pad((string) $id, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Five characters, no vowel-shaped words: the live data uses
     * `4Z53A`, `M9P4W`, so the alphabet excludes the characters that make a
     * code read as a word (O, 0, I, 1) rather than as an identifier.
     */
    private static function randomCode(): string
    {
        $alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        $out = '';
        for ($i = 0; $i < 5; $i++) {
            $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $out;
    }
}
