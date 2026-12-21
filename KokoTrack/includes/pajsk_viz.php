<?php
/*
 * KPM rules for the charts (includes/pajsk_viz.php).
 * No database and no output. One place for the grade bands, the colours and the performance level
 * wording (tahap), so the student dashboard, teacher dashboard, performance page and student profile
 * all draw Grade A-E the same way.
 *
 * Source: KPM PAJSK scoring guide.
 *   Grade (score out of 100):  A 80-100 | B 60-79.9 | C 40-59.9 | D 20-39.9 | E 0-19.9 | TL = Tidak Laksana
 *   Merit / CGPA 10% (out of 10): A 8-10 Cemerlang | B 6-7.99 Kepujian | C 4-5.99 Baik
 *                                 D 2-3.99 Kurang Memuaskan | E 0-1.99 Tidak Memuaskan
 * The Malay level names are the official ones. The English words are only a plain-English help.
 */

/** Yearly score below this is treated as "needs attention" (Grade D or E). This is a SCHOOL choice,
 *  not a KPM rule: change the number here and every page follows. */
const KPM_AT_RISK_BELOW = 40.0;

/** The five grades, best first. Colours are always shown together with the letter (never colour alone). */
function kpmGradeBands(): array
{
    return [
        'A' => ['min' => 80.0, 'max' => 100.0, 'range' => '80 - 100',  'ms' => 'Cemerlang',        'en' => 'Excellent',         'color' => '#16A34A'],
        'B' => ['min' => 60.0, 'max' => 80.0,  'range' => '60 - 79.9', 'ms' => 'Kepujian',         'en' => 'Commendable',       'color' => '#2563EB'],
        'C' => ['min' => 40.0, 'max' => 60.0,  'range' => '40 - 59.9', 'ms' => 'Baik',             'en' => 'Good',              'color' => '#F97316'],
        'D' => ['min' => 20.0, 'max' => 40.0,  'range' => '20 - 39.9', 'ms' => 'Kurang Memuaskan', 'en' => 'Less satisfactory', 'color' => '#EF4444'],
        'E' => ['min' => 0.0,  'max' => 20.0,  'range' => '0 - 19.9',  'ms' => 'Tidak Memuaskan',  'en' => 'Not satisfactory',  'color' => '#B91C1C'],
    ];
}

/** Any stored grade -> A, B, C, D, E or TL (old rows with F become E, empty becomes TL). */
function kpmNormaliseGrade($grade): string
{
    $g = strtoupper(trim((string)$grade));
    if ($g === 'F') { $g = 'E'; }
    return isset(kpmGradeBands()[$g]) ? $g : 'TL';
}

/** Same rule as gradeFromMark() in pajsk_calculator.php; TL when nothing was assessed (score 0). */
function kpmGradeFromScore(float $score): string
{
    if ($score <= 0.0) { return 'TL'; }
    foreach (kpmGradeBands() as $g => $b) {
        if ($score >= $b['min']) { return $g; }
    }
    return 'E';
}

/** Words and colour of one grade, for A-E and TL. */
function kpmGradeInfo($grade): array
{
    $g = kpmNormaliseGrade($grade);
    if ($g === 'TL') {
        return ['grade' => 'TL', 'range' => '-', 'ms' => 'Tidak Laksana', 'en' => 'Not assessed', 'color' => '#64748B'];
    }
    return ['grade' => $g] + kpmGradeBands()[$g];
}

/** True when the yearly score is below the school's attention line (Grade D, E or TL). */
function kpmNeedsAttention(?float $score): bool
{
    return $score !== null && $score < KPM_AT_RISK_BELOW;
}
