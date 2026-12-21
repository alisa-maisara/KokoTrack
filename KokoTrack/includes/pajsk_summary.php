<?php
/*
 * Shared PAJSK summary (includes/pajsk_summary.php)
 *
 * ONE place that decides, for one student and one year:
 *   - which record is used for each domain (newest APPROVED one, same rule as pajsk_calculator.php)
 *   - the domain scores, and which two domains count in the total
 *   - the ranked list of marks the student can still gain
 *
 * Used by the chatbot (chatbot_context.php). The dashboard can use pajskRankDomains() too, so both
 * pages always give the same answer to "which domain should I work on?".
 *
 * Privacy: no name, school, IC or teacher is read here. Only the matrix number is used as a key
 * and it is never returned inside any text.
 * Needs: db_conn.php ($conn) loaded by the caller.
 */

require_once __DIR__ . '/pajsk_calculator.php';

const PAJSK_MEETINGS = 12;

/** key => [label, maximum, can the student act on it?, what the student can do] */
function pajskComponentDefs(): array
{
    return [
        'attendance'  => ['Attendance', 40, true,  'attend every remaining meeting'],
        'involvement' => ['Involvement', 20, true, 'submit the events and activities you took part in (higher levels such as district, state or national are usually worth more)'],
        'achievement' => ['Achievement', 20, true, 'submit certificates of competitions where you placed (a higher level and a better rank are usually worth more)'],
        'position'    => ['Position', 10, false,   'your position comes from your registration, ask your advisor teacher about it'],
        'commitment'  => ['Commitment', 10, false, 'marked by your advisor teacher only, nothing for the student to submit'],
        'service'     => ['Service contribution', 10, false, 'marked by your advisor teacher only, nothing for the student to submit'],
    ];
}

/**
 * Ranks the main domains. $scores = ['Club' => 61.2, 'Sport' => 40.0, ...] (each out of 100).
 * The best TWO count in the total (they are averaged); the third does not.
 * Ties keep the original order, so the answer never changes between page loads.
 */
function pajskRankDomains(array $scores): array
{
    $idx   = array_flip(array_keys($scores));
    $names = array_keys($scores);
    usort($names, function ($a, $b) use ($scores, $idx) {
        $c = round((float)$scores[$b], 2) <=> round((float)$scores[$a], 2);
        return $c !== 0 ? $c : $idx[$a] <=> $idx[$b];
    });

    $second = $names[1] ?? $names[0];
    $third  = $names[2] ?? null;
    $s2     = round((float)($scores[$second] ?? 0), 2);
    $s3     = $third !== null ? round((float)$scores[$third], 2) : 0.0;

    return [
        'order'    => $names,
        'counted'  => array_slice($names, 0, 2),
        'left_out' => $third,
        'average'  => round(((float)$scores[$names[0]] + (float)$scores[$second]) / 2, 2),
        // how far the left-out domain must rise before it replaces the second one
        'gap'      => max(0.0, round($s2 - $s3, 2)),
        // second and third have the same score: either one can be "the" counted domain
        'tied'     => ($third !== null && $s2 === $s3),
        'all_zero' => ($s2 <= 0.0 && round((float)$scores[$names[0]], 2) <= 0.0),
    ];
}

/**
 * Loads everything the chatbot needs for one student. Returns null when the matrix number is unknown.
 * $wantedYear = 0 means "newest year that has a result".
 */
function pajskLoadSummary(mysqli $conn, string $matrix, int $wantedYear = 0): ?array
{
    if ($matrix === '') {
        return null;
    }
    $enrolYear = preg_match('/(\d{4})/', $matrix, $em) ? (int)$em[1] : 0;

    // ----- results of every year (same form rule as the dashboard) -----
    $stmt = $conn->prepare("
        SELECT form_level, academic_year, club_score, uniform_score, sport_score,
               extra_score, total_score, gpa, cgpa, grade
        FROM RESULT WHERE matrix_number = ? ORDER BY academic_year ASC
    ");
    $stmt->bind_param('s', $matrix);
    $stmt->execute();
    $rs = $stmt->get_result();
    $byYear = [];
    while ($row = $rs->fetch_assoc()) {
        $yr = (int)$row['academic_year'];
        $n  = 0;
        if ($enrolYear > 0) {
            $calc = $yr - $enrolYear + 1;
            if ($calc >= 1 && $calc <= 5) { $n = $calc; }
        }
        if ($n === 0 && preg_match('/[1-5]/', (string)$row['form_level'], $m)) { $n = (int)$m[0]; }
        if ($n === 0) { continue; }          // same as the dashboard: a result with no form is ignored
        $row['form_no'] = $n;
        $byYear[$yr] = $row;
    }
    $stmt->close();

    $latest = null;
    if (!empty($byYear)) {
        $latest = $byYear[$wantedYear] ?? $byYear[max(array_keys($byYear))];
    }
    $year = $latest ? (int)$latest['academic_year'] : ($wantedYear > 0 ? $wantedYear : (int)date('Y'));

    $history = [];
    foreach ($byYear as $yr => $row) {
        $g = strtoupper(trim((string)$row['grade']));
        if ($g === 'F') { $g = 'E'; }
        $history[] = [
            'form'  => (int)$row['form_no'],
            'year'  => $yr,
            'score' => (float)$row['gpa'],
            'cgpa'  => (float)$row['cgpa'],
            'grade' => $g !== '' ? $g : 'TL',
        ];
    }

    $grade = 'TL';
    if ($latest) {
        $grade = strtoupper(trim((string)$latest['grade']));
        if ($grade === 'F') { $grade = 'E'; }
        if ($grade === '')  { $grade = 'TL'; }
    }

    // ----- the three main domains: ONE record each = newest APPROVED, else newest of any status -----
    $stmt = $conn->prepare("
        SELECT cocurriculum_id, category, activity_name, verification_status,
               position_title, position_verification_status
        FROM COCURRICULUM WHERE matrix_number = ? AND academic_year = ?
        ORDER BY (verification_status = 'Approved') DESC, cocurriculum_id DESC
    ");
    $stmt->bind_param('si', $matrix, $year);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $registered = [];
    foreach ($rows as $r) {
        $cat = $r['category'];
        if (!in_array($cat, ['Club', 'Uniform Body', 'Sport'], true) || isset($registered[$cat])) {
            continue;
        }
        $cid  = (int)$r['cocurriculum_id'];
        $comp = calculateCocurricularComponent($conn, $cid);

        // present = teacher-recorded Present that counts, recorded = meetings saved so far
        $q = $conn->prepare("
            SELECT COUNT(*) AS recorded,
                   COALESCE(SUM(attendance_status = 'Present' AND verification_status = 'Approved'), 0) AS present
            FROM ATTENDANCE WHERE cocurriculum_id = ? AND activity_name LIKE 'Meeting %'
        ");
        $q->bind_param('i', $cid);
        $q->execute();
        $a = $q->get_result()->fetch_assoc();
        $q->close();

        $recorded  = min(PAJSK_MEETINGS, (int)$a['recorded']);
        $present   = min($recorded, (int)$a['present']);
        $remaining = max(0, PAJSK_MEETINGS - $recorded);

        $hasPosition = trim((string)($r['position_title'] ?? '')) !== '';

        $registered[$cat] = [
            'activity'        => (string)$r['activity_name'],
            'status'          => (string)$r['verification_status'],
            // the position has its own approval; its 10 marks count only when that is Approved
            'position_status' => $hasPosition ? (string)($r['position_verification_status'] ?: 'Pending') : 'None',
            'comp'            => [
                'attendance'  => (float)$comp['attendance'],
                'involvement' => (float)$comp['involvement'],
                'achievement' => (float)$comp['achievement'],
                'position'    => (float)$comp['position'],
                'commitment'  => (float)$comp['commitment'],
                'service'     => (float)$comp['service'],
            ],
            'attendance' => [
                'recorded'     => $recorded,
                'present'      => $present,
                'absent'       => $recorded - $present,
                'remaining'    => $remaining,
                'score_now'    => (float)calculateAttendanceScore($present, PAJSK_MEETINGS),
                'score_if_all' => (float)calculateAttendanceScore(min(PAJSK_MEETINGS, $present + $remaining), PAJSK_MEETINGS),
            ],
        ];
    }

    // ----- domain scores: the saved result, or (no result yet) a provisional score from approved marks -----
    $provisional = !$latest;
    $domains = [];
    if ($latest) {
        $domains = [
            'Club'         => (float)$latest['club_score'],
            'Uniform Body' => (float)$latest['uniform_score'],
            'Sport'        => (float)$latest['sport_score'],
        ];
    } else {
        foreach (['Club', 'Uniform Body', 'Sport'] as $cat) {
            $raw = (isset($registered[$cat]) && $registered[$cat]['status'] === 'Approved')
                 ? min(110.0, array_sum($registered[$cat]['comp'])) : 0.0;
            $domains[$cat] = function_exists('convertScore110To100') ? (float)convertScore110To100($raw) : round($raw * 100 / 110, 2);
        }
    }
    $rank = pajskRankDomains($domains);

    // ----- ranked opportunities (done here so the AI does no arithmetic) -----
    $defs = pajskComponentDefs();
    $second = $rank['order'][1];
    $opps = [];
    $regIssues = [];
    foreach ($registered as $cat => $r) {
        if ($r['status'] !== 'Approved') {
            $regIssues[] = "$cat: the registration is {$r['status']}, so none of its marks count yet. First step: ask the advisor teacher to approve it"
                         . ($r['status'] === 'Rejected' ? ' or to explain what must be fixed.' : '.');
            continue;
        }
        if ($r['position_status'] !== 'None' && $r['position_status'] !== 'Approved') {
            $regIssues[] = "$cat: the position is {$r['position_status']}, so its Position marks (0/10 for now) do not count yet. Ask the advisor teacher to approve it.";
        }
        $counts = in_array($cat, $rank['counted'], true)
               || round($domains[$cat], 2) === round($domains[$second], 2);
        foreach ($defs as $key => $def) {
            // Commitment and Service contribution are given by the teacher only. They are not something
            // the student can work on, so they are never offered as an improvement (the dashboard shows them in grey).
            if (in_array($key, ['commitment', 'service'], true)) { continue; }
            $earned = $r['comp'][$key];
            if ($key === 'attendance') {
                $open = ($r['attendance']['remaining'] === 0) ? 0 : max(0, $r['attendance']['score_if_all'] - $earned);
            } else {
                $open = max(0, $def[1] - $earned);
            }
            if ($open <= 0.004) { continue; }
            $opps[] = [
                'cat'    => $cat,
                'label'  => $def[0],
                'open'   => $open,
                'equiv'  => $open * 100 / 110,
                'you'    => $def[2],
                'how'    => $key === 'attendance'
                              ? 'attend all ' . $r['attendance']['remaining'] . ' remaining meetings, if they are held'
                              : $def[3],
                'counts' => $counts,
            ];
        }
    }
    usort($opps, function ($x, $y) {
        if ($x['counts'] !== $y['counts']) { return $x['counts'] ? -1 : 1; }
        if ($x['you'] !== $y['you'])       { return $x['you'] ? -1 : 1; }
        return $y['equiv'] <=> $x['equiv'];
    });

    // ----- records waiting for the teacher -----
    $stmt = $conn->prepare("
        SELECT (SELECT COUNT(*) FROM COCURRICULUM WHERE matrix_number = ? AND verification_status = 'Pending')
             + (SELECT COUNT(*) FROM EXTRACURRICULUM WHERE matrix_number = ? AND verification_status = 'Pending') AS c
    ");
    $stmt->bind_param('ss', $matrix, $matrix);
    $stmt->execute();
    $pending = (int)($stmt->get_result()->fetch_assoc()['c'] ?? 0);
    $stmt->close();

    return [
        'year'        => $year,
        'form'        => $latest ? (int)$latest['form_no'] : 0,
        'has_result'  => (bool)$latest,
        'provisional' => $provisional,
        'grade'       => $grade,
        'score'       => $latest ? (float)$latest['gpa'] : 0.0,
        'cgpa'        => $latest ? (float)$latest['cgpa'] : 0.0,
        'domains'     => $domains,
        'rank'        => $rank,
        'extra'       => $latest ? (float)$latest['extra_score'] : 0.0,
        'registered'  => $registered,
        'opps'        => $opps,
        'reg_issues'  => $regIssues,
        'history'     => $history,
        'pending'     => $pending,
    ];
}