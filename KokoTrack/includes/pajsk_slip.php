<?php
/**
 * PAJSK result slip, shared by student-result.php and student-profile-teacher.php.
 * Needs pajsk_lang.php (bi helpers, statements) and pajsk_viz.php (grade bands) to be loaded first.
 */

/** Every grade printed on a slip comes from the CGPA (out of 100). */
function pajskGradeFromCgpa(float $cgpa100): string
{
    return $cgpa100 > 0.0 ? kpmGradeFromScore($cgpa100) : 'TL';
}

/** Results from the first year up to $year only, so a slip never shows a later form. */
function pajskHistoryUpTo(array $rows, int $year): array
{
    return array_values(array_filter($rows, fn($r) => (int)$r['academic_year'] <= $year));
}

function slipH($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function slipTen($v): string
{
    return number_format((float)$v * 0.1, 2);
}

function slipTop(array $info, array $titleLines, array $details, string $boxLabel, string $boxValue, string $grade): void
{
    ?>
    <div class="slip-head paper-only">
        <?php foreach ($titleLines as $line): ?><div><?= slipH($line) ?></div><?php endforeach; ?>
    </div>
    <div class="slip-top">
        <div class="slip-info">
            <?php foreach ($details as $label => $value): ?>
                <div class="slip-detail"><span><?= slipH($label) ?></span><strong><?= slipH($value) ?></strong></div>
            <?php endforeach; ?>
        </div>
        <div class="slip-overall screen-only">
            <span><?= slipH($boxLabel) ?></span>
            <strong><?= slipH($boxValue) ?></strong>
            <small>out of 10</small>
            <span>Grade (based on CGPA)</span>
            <b><?= slipH($grade) ?></b>
            <small><?= slipH(kpmGradeInfo($grade)['en']) ?></small>
        </div>
    </div>
    <?php
}

/** GPA / CGPA history, grade and statement. Identical on yearly and overall slips. */
function slipSummary(array $history, float $cgpa100): void
{
    $grade = pajskGradeFromCgpa($cgpa100);
    [$en, $bm] = pajskGradeStatements($grade);
    ?>
    <table class="slip-table slip-summary">
        <tr>
            <th class="slip-label">GPA / CGPA</th>
            <td>
                <div class="slip-history">
                    <?php foreach ($history as $r): ?>
                        <div><?= slipH(strtoupper(pajskFormatFormLevel($r['form_level']))) ?> : <strong><?= slipTen($r['gpa']) ?> / <?= slipTen($r['cgpa']) ?></strong></div>
                    <?php endforeach; ?>
                    <?php if (!$history): ?><div>No results yet</div><?php endif; ?>
                </div>
            </td>
        </tr>
        <tr>
            <th class="slip-label">CGPA (10%) / GRADE<small>CGPA / Gred</small></th>
            <td><strong class="slip-grade"><?= slipTen($cgpa100) ?> / <?= slipH($grade) ?></strong></td>
        </tr>
        <tr>
            <th class="slip-label">STATEMENT<small>Penyataan Laporan</small></th>
            <td class="slip-statement"><?= slipH($en) ?><br><em><?= slipH($bm) ?></em></td>
        </tr>
    </table>
    <?php
}

function slipStamp(string $serial): void
{
    ?>
    <div class="slip-stamp">
        <div>Print Date / Tarikh Cetak: <strong><?= date('d M Y') ?></strong></div>
        <div class="slip-serial">
            Serial No. / No. Siri: <strong><?= slipH($serial) ?></strong><br>
            <small>This is a computer-generated document. No signature is required.<br><em>Ini adalah cetakan komputer. Tandatangan tidak diperlukan.</em></small>
        </div>
    </div>
    <?php
}

/**
 * $info    : school_code, school_name, student_name, student_ic, matrix, class, serial
 * $result  : RESULT row (or live calculation) for the year
 * $domains : ['Sport' => array|null, 'Club' => ..., 'Uniform Body' => ...], null = not registered
 */
function pajskRenderYearSlip(array $info, int $year, string $form, array $result, array $domains, array $extra, array $history): void
{
    $cgpa  = (float)($result['cgpa'] ?? 0);
    $blank = ['activity' => null, 'position' => null, 'part_level' => null, 'part_score' => 0,
              'commitments' => [], 'services' => [], 'attendance' => 0, 'attendance_score' => 0,
              'ach_rank' => null, 'ach_level' => null, 'ach_score' => 0];
    $cols = [];
    foreach (['Sport', 'Club', 'Uniform Body'] as $cat) {
        $cols[$cat] = $domains[$cat] ?? $blank;
    }
    ?>
    <div id="printArea" class="slip">
        <?php slipTop($info, [
            'KEMENTERIAN PENDIDIKAN MALAYSIA',
            'PELAPORAN PENTAKSIRAN AKTIVITI JASMANI, SUKAN DAN KOKURIKULUM',
            'SESI AKADEMIK ' . $year,
        ], [
            'School Code' => $info['school_code'], 'Student Name' => $info['student_name'],
            'School Name' => $info['school_name'], 'IC Number' => $info['student_ic'],
            'Class' => $info['class'],             'Matrix Number' => $info['matrix'],
            'Form' => $form,                       'Academic Year' => $year,
        ], 'CGPA / GPA', slipTen($cgpa) . ' / ' . slipTen($result['gpa'] ?? 0), pajskGradeFromCgpa($cgpa)); ?>

        <div class="slip-scroll">
        <table class="slip-table">
            <colgroup><col style="width:12%"><col style="width:14%"><col span="4" style="width:18.5%"></colgroup>
            <thead>
                <tr><th rowspan="2">ELEMENT</th><th rowspan="2">ASPECT</th><th colspan="4">DOMAIN</th></tr>
                <tr>
                    <th>SPORTS / GAMES<small>Sukan / Permainan</small></th>
                    <th>CLUB / SOCIETY<small>Kelab / Persatuan</small></th>
                    <th>UNIFORM BODY<small>Badan Beruniform</small></th>
                    <th>EXTRA-CURRICULAR<small>Ekstra Kurikulum</small></th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <th rowspan="3"><?= bi('INVOLVEMENT') ?></th><th><?= bi('TYPE') ?></th>
                    <?php foreach ($cols as $x): ?><td><?= bi_activity($x['activity']) ?></td><?php endforeach; ?>
                    <td><?= extra_cell($extra[0] ?? null) ?></td>
                </tr>
                <tr>
                    <th><?= bi('POSITION & LEVEL') ?></th>
                    <?php foreach ($cols as $cat => $x): ?><td><?= bi_position($x['position'], $cat) ?><?= bi_level($x['part_level'], $x['part_score']) ?></td><?php endforeach; ?>
                    <td><?= extra_cell($extra[1] ?? null) ?></td>
                </tr>
                <tr>
                    <th><?= bi('COMMITMENT') ?></th>
                    <?php foreach ($cols as $x): ?><td><?= bi_list($x['commitments'], 'commitment') ?></td><?php endforeach; ?>
                    <td><?= extra_cell($extra[2] ?? null) ?></td>
                </tr>
                <tr>
                    <th rowspan="2"><?= bi('PARTICIPATION') ?></th><th><?= bi('SERVICE CONTRIBUTION') ?></th>
                    <?php foreach ($cols as $x): ?><td><?= bi_list($x['services'], 'service') ?></td><?php endforeach; ?>
                    <td><?php
                        if (count($extra) <= 3) { echo extra_cell(null); }
                        foreach (array_slice($extra, 3) as $item) { echo extra_cell($item); }
                    ?></td>
                </tr>
                <tr>
                    <th><?= bi('ATTENDANCE') ?></th>
                    <?php foreach (['Sport', 'Club', 'Uniform Body'] as $cat): ?>
                        <td><?php if (!empty($domains[$cat])): ?><strong><?= (int)$domains[$cat]['attendance'] ?> (<?= number_format((float)$domains[$cat]['attendance_score'], 2) ?>)</strong><?php else: ?>-<?php endif; ?></td>
                    <?php endforeach; ?>
                    <td>-</td>
                </tr>
                <tr>
                    <th><?= bi('PERFORMANCE') ?></th><th><?= bi('ACHIEVEMENT LEVEL') ?></th>
                    <?php foreach ($cols as $x): ?><td><?= $x['ach_rank'] !== null ? bi_achievement($x['ach_rank'], $x['ach_level'], $x['ach_score']) : '-' ?></td><?php endforeach; ?>
                    <td>-</td>
                </tr>
                <tr class="slip-band"><th colspan="6">SCORE REPORT<small>Pelaporan Markah</small></th></tr>
                <tr class="slip-total">
                    <th colspan="2">TOTAL SCORE (%)<small>Jumlah Markah (%)</small></th>
                    <?php foreach (['sport_score', 'club_score', 'uniform_score', 'extra_score'] as $k):
                        $v     = (float)($result[$k] ?? 0);
                        $marks = $k === 'extra_score' ? $v : $v * 110 / 100;
                        $pct   = $k === 'extra_score' ? $v * 10 : $v; ?>
                        <td><strong><?= number_format($marks, 2) ?></strong> (<?= number_format($pct, 2) ?>%)</td>
                    <?php endforeach; ?>
                </tr>
            </tbody>
        </table>
        </div>

        <?php slipSummary($history, $cgpa); slipStamp($info['serial']); ?>
    </div>
    <?php
}

/**
 * $forms : [1..5 => RESULT row], $years : [1..5 => academic year]
 */
function pajskRenderOverallSlip(array $info, string $span, array $forms, array $years, array $history): void
{
    $latest = $history ? $history[count($history) - 1] : null;
    $cgpa   = (float)($latest['cgpa'] ?? 0);
    $grade  = pajskGradeFromCgpa($cgpa);
    ?>
    <div id="printArea" class="slip">
        <?php slipTop($info, [
            'KEMENTERIAN PENDIDIKAN MALAYSIA',
            'PELAPORAN KESELURUHAN PENTAKSIRAN AKTIVITI JASMANI, SUKAN DAN KOKURIKULUM (PAJSK)',
            'TINGKATAN 1 - TINGKATAN 5 (SESI ' . $span . ')',
        ], [
            'School Code' => $info['school_code'], 'Student Name' => $info['student_name'],
            'School Name' => $info['school_name'], 'IC Number' => $info['student_ic'],
            'Class' => $info['class'],             'Matrix Number' => $info['matrix'],
            'Form' => 'Form 1 - Form 5',           'Academic Session' => $span,
        ], 'OVERALL CGPA', slipTen($cgpa), $grade); ?>

        <div class="slip-scroll">
        <table class="slip-table">
            <thead>
                <tr>
                    <th>FORM<small>Tingkatan</small></th>
                    <th>YEAR<small>Tahun</small></th>
                    <th>SPORTS / GAMES<small>Sukan / Permainan (/100)</small></th>
                    <th>CLUB / SOCIETY<small>Kelab / Persatuan (/100)</small></th>
                    <th>UNIFORM BODY<small>Badan Beruniform (/100)</small></th>
                    <th>EXTRA-CURRICULAR<small>Ekstra Kurikulum (/10)</small></th>
                    <th>YEARLY GPA<small>GPA Tahunan (/10)</small></th>
                    <th>CGPA<small>CGPA Kumulatif (/10)</small></th>
                    <th>GRADE<small>Gred</small></th>
                </tr>
            </thead>
            <tbody>
                <?php for ($f = 1; $f <= 5; $f++): $r = $forms[$f] ?? null; ?>
                    <tr class="slip-formrow">
                        <th>Form <?= $f ?></th>
                        <td><?= slipH($years[$f] ?? '-') ?></td>
                        <?php if ($r): ?>
                            <td><?= number_format((float)$r['sport_score'], 2) ?></td>
                            <td><?= number_format((float)$r['club_score'], 2) ?></td>
                            <td><?= number_format((float)$r['uniform_score'], 2) ?></td>
                            <td><?= number_format((float)$r['extra_score'], 2) ?></td>
                            <td><?= slipTen($r['gpa']) ?></td>
                            <td><?= slipTen($r['cgpa']) ?></td>
                            <td><strong><?= slipH(pajskGradeFromCgpa((float)$r['cgpa'])) ?></strong></td>
                        <?php else: ?>
                            <td colspan="4">Pending verification / In progress</td><td>-</td><td>-</td><td>-</td>
                        <?php endif; ?>
                    </tr>
                <?php endfor; ?>
            </tbody>
        </table>
        </div>

        <?php slipSummary($history, $cgpa); slipStamp($info['serial']); ?>
    </div>
    <?php
}

/** Put inside <head>, after the other stylesheets. */
function pajskSlipStyles(): void
{
    ?>
<style>
.slip { background:#fff; color:#111; border:1px solid #D5DEE6; border-radius:8px; padding:24px; font-family:Arial, Helvetica, sans-serif; font-size:9pt; line-height:1.35; box-sizing:border-box; -webkit-print-color-adjust:exact; print-color-adjust:exact; }
.slip * { box-sizing:border-box; }
.slip .paper-only { display:none; }
.slip-head { text-align:center; font-weight:700; font-size:11pt; line-height:1.45; padding-bottom:8px; margin-bottom:10px; border-bottom:1.5px solid #111; }
.slip-top { display:flex; gap:24px; align-items:stretch; margin-bottom:12px; }
.slip-info { flex:1; display:grid; grid-template-columns:1fr 1fr; gap:5px 28px; align-content:center; }
.slip-detail { display:flex; gap:8px; min-width:0; }
.slip-detail span { flex:0 0 128px; font-weight:700; color:#47607A; }
.slip-detail span::after { content:" :"; }
.slip-detail strong { min-width:0; overflow-wrap:anywhere; font-weight:400; }
.slip-overall { min-width:170px; text-align:center; background:#173B57; color:#fff; border-radius:8px; padding:12px; }
.slip-overall span, .slip-overall small, .slip-overall strong, .slip-overall b { display:block; }
.slip-overall strong { font-size:22pt; }
.slip-overall b { font-size:18pt; }
.slip-scroll { overflow-x:auto; }
.slip .slip-table { width:100%; border-collapse:collapse; table-layout:fixed; margin:0; font-size:9pt; }
.slip .slip-table th, .slip .slip-table td { border:1px solid #7B8794; padding:6px 8px; text-align:center; vertical-align:middle; color:#111; background:#fff; overflow-wrap:break-word; text-transform:none; letter-spacing:0; }
.slip .slip-table th { background:#EEF2F6; font-weight:700; }
.slip .slip-table small { display:block; font-size:7.5pt; font-weight:400; font-style:italic; color:#47607A; }
.slip .slip-table .bi-en { display:block; margin:0; font-size:8.5pt; font-weight:700; line-height:1.3; color:#111; }
.slip .slip-table .bi-ms { display:block; margin:0 0 2px; font-size:7.5pt; font-weight:400; font-style:italic; line-height:1.3; color:#47607A; }
.slip .slip-formrow th, .slip .slip-formrow td { padding-top:9px; padding-bottom:9px; }
.slip .slip-summary { margin-top:10px; }
.slip .slip-summary .slip-label { width:26%; }
.slip-history { display:flex; flex-wrap:wrap; justify-content:space-around; gap:4px 22px; }
.slip-history div { white-space:nowrap; }
.slip-grade { font-size:12pt; }
.slip .slip-table td.slip-statement { text-align:left; line-height:1.45; }
.slip-stamp { display:flex; justify-content:space-between; align-items:flex-end; gap:20px; margin-top:12px; }
.slip-serial { text-align:right; }
.slip-serial small { font-size:7.5pt; color:#47607A; }

/* "slip--paper" is set by the script while it measures the printed height */
.slip.slip--paper { width:287mm; border:0; border-radius:0; padding:0; }
.slip.slip--paper .paper-only { display:block; }
.slip.slip--paper .screen-only { display:none; }
.slip.slip--paper .slip-scroll { overflow:visible; }

@media print {
    @page { size:A4 landscape; margin:5mm; }
    html, body { margin:0 !important; padding:0 !important; background:#fff !important; height:auto !important; }
    #sidebar, .sidebar, .topbar, .page-heading, .footer, .no-print, button { display:none !important; }
    .dashboard-layout, .main-content, .profile-content, .result-content { display:block !important; margin:0 !important; padding:0 !important; width:100% !important; max-width:none !important; min-height:0 !important; background:#fff !important; }
    .slip { width:100% !important; margin:0 !important; padding:0 !important; border:0 !important; }
    .slip .paper-only { display:block !important; }
    .slip .screen-only { display:none !important; }
    .slip-scroll { overflow:visible !important; }
    .slip, .slip table, .slip tr, .slip-stamp { break-inside:avoid; page-break-inside:avoid; }
}
</style>
    <?php
}

/** Put before </body>. Shrinks the slip only if it is taller than one A4 landscape page. */
function pajskSlipScript(): void
{
    ?>
<script>
(function () {
    var pageHeight = 198 * 96 / 25.4; // 210mm less margins and a small safety gap
    window.addEventListener('beforeprint', function () {
        var el = document.getElementById('printArea');
        if (!el) return;
        el.style.zoom = '';
        el.classList.add('slip--paper');
        var h = el.getBoundingClientRect().height;
        el.classList.remove('slip--paper');
        if (h > pageHeight) el.style.zoom = (pageHeight / h).toFixed(3);
    });
    window.addEventListener('afterprint', function () {
        var el = document.getElementById('printArea');
        if (el) el.style.zoom = '';
    });
})();
</script>
    <?php
}