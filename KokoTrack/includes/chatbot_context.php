<?php
/*
 * Builds what the AI is told about ONE student, on the server, from the database.
 * The numbers come from includes/pajsk_summary.php, the same rules as the calculator, so the chatbot
 * and the dashboard agree on which record is used, which two domains count, and what can still be gained.
 *
 * Privacy: no name, matrix number, IC number, school or teacher name is ever put in the text.
 * Only scores and counts. (Free AI tiers may use what is sent to improve the provider's products.)
 *
 * chatbotLoadData()    finds the student and loads the summary   (needs includes/pajsk_summary.php)
 * chatbotBuildPrompt() turns that into text                      (pure function, easy to test)
 */

require_once __DIR__ . '/pajsk_summary.php';

function chatbotNum($v, int $dec = 2): string
{
    return number_format((float)$v, $dec, '.', '');
}

function chatbotLoadData(mysqli $conn, string $username, int $wantedYear = 0): ?array
{
    $stmt = $conn->prepare("SELECT matrix_number FROM STUDENT WHERE username = ?");
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $stu = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$stu) {
        return null;
    }
    $matrix  = (string)$stu['matrix_number'];
    $summary = pajskLoadSummary($conn, $matrix, $wantedYear);
    if (!$summary) {
        return null;
    }
    $summary['events'] = chatbotLoadEvents($conn, $matrix, $summary);
    $summary['matrix'] = $matrix;   // used only to rate-limit; never put into the prompt
    return $summary;
}

/**
 * Open events of the student's school, in an approved domain/activity, at a level
 * higher than the student's highest APPROVED participation level in that domain this year.
 * Returns null if the list could not be read, so the rest of KokoBot keeps working.
 */
function chatbotLoadEvents(mysqli $conn, string $matrix, array $summary): ?array
{
    $order = ['School' => 0, 'District/Zone' => 1, 'Division' => 2, 'State' => 3, 'National' => 4, 'International' => 5];
    $today = (new DateTime('now', new DateTimeZone('Asia/Kuala_Lumpur')))->format('Y-m-d');
    $year  = (int)$summary['year'];
    try {
        // highest approved level per domain
        $stmt = $conn->prepare("SELECT c.category, p.participation_level FROM COCURRICULUM c
                JOIN PARTICIPATION p ON p.cocurriculum_id = c.cocurriculum_id
                WHERE c.matrix_number = ? AND c.academic_year = ? AND p.verification_status = 'Approved'");
        $stmt->bind_param('si', $matrix, $year);
        $stmt->execute();
        $best = [];
        foreach ($stmt->get_result() as $row) {
            $cat = $row['category'];
            if (!isset($best[$cat]) || $order[$row['participation_level']] > $order[$best[$cat]]) {
                $best[$cat] = $row['participation_level'];
            }
        }
        $stmt->close();

        $stmt = $conn->prepare("SELECT o.category, o.activity_name, o.event_name, o.participation_level,
                       o.event_date, o.closing_date, o.details
                FROM ACTIVITY_OPPORTUNITY o
                JOIN STUDENT s ON s.school_code = o.school_code
                WHERE s.matrix_number = ? AND o.closing_date >= ?
                ORDER BY o.closing_date");
        $stmt->bind_param('ss', $matrix, $today);
        $stmt->execute();
        $events = [];
        foreach ($stmt->get_result() as $e) {
            $reg = $summary['registered'][$e['category']] ?? null;
            if (!$reg || $reg['status'] !== 'Approved') { continue; }
            if ($e['activity_name'] !== null && strcasecmp($e['activity_name'], $reg['activity']) !== 0) { continue; }
            $current = $best[$e['category']] ?? null;
            if ($current !== null && $order[$e['participation_level']] <= $order[$current]) { continue; }
            $e['current_level'] = $current ?? 'none approved yet';
            $events[] = $e;
        }
        $stmt->close();
        // nearest level first, so the next step up is suggested before a big jump
        usort($events, function ($a, $b) use ($order) {
            return [$order[$a['participation_level']], $a['closing_date']] <=> [$order[$b['participation_level']], $b['closing_date']];
        });
        return $events;
    } catch (Throwable $ex) {
        error_log('KokoBot events: ' . $ex->getMessage());
        return null;
    }
}

/** Turns the loaded data into the text the AI reads. No personal details. */
function chatbotBuildPrompt(array $d): string
{
    $n    = 'chatbotNum';
    $defs = pajskComponentDefs();
    $rank = $d['rank'];
    $L    = [];

    $L[] = "STUDENT DATA (academic year {$d['year']}" . ($d['form'] > 0 ? ", Form {$d['form']}" : '') . ")";

    if (!$d['has_result']) {
        $L[] = "No PAJSK result is saved yet. It is saved only when Club, Uniform Body and Sport are ALL approved by the teacher.";
    } else {
        $L[] = "Grade this year: {$d['grade']}. This year's score: " . $n($d['score']) . " / 100 (this decides the grade). Cumulative score (CGPA): " . $n($d['cgpa']) . " / 100.";
        $toA = max(0, 80 - $d['score']);
        $L[] = $toA > 0 ? "Points still needed for Grade A (80): " . $n($toA) . " on this year's score." : "Grade A level (80) is already reached.";
    }

    // domain scores
    $parts = [];
    foreach ($d['domains'] as $cat => $score) {
        $note = isset($d['registered'][$cat]) ? '' : ' (not registered)';
        $parts[] = "$cat " . $n($score) . "/100$note";
    }
    $parts[] = "Extra-Curricular " . $n($d['extra'], 1) . "/10";
    $L[] = ($d['provisional'] ? "Provisional domain scores (worked out from approved marks, no saved result yet): " : "Domain scores: ")
         . implode(' | ', $parts) . ".";

    // which domains count, and what to focus on (decided here, so the AI does not have to work it out)
    $a = $rank['counted'][0];
    $b = $rank['counted'][1];
    $c = $rank['left_out'];
    $cReady = ($c !== null && isset($d['registered'][$c]) && $d['registered'][$c]['status'] === 'Approved');
    if ($rank['all_zero']) {
        $L[] = "WHICH DOMAINS COUNT: not clear yet, because no domain has an approved score. Do not say which two domains count. "
             . "Explain that the total uses the best two of Club, Uniform Body and Sport, and that the first step is to get the registrations approved.";
    } else {
        $line = "WHICH DOMAINS COUNT: the best two main domains = $a and $b (average " . $n($rank['average']) . "/100), plus Extra-Curricular. ";
        if ($rank['tied'] && $c !== null) {
            $line .= "$b and $c have the same score, so a higher mark in either one raises the total. ";
        } elseif ($c !== null && !$cReady) {
            $line .= "$c has no approved marks yet, so it cannot count until it is registered and approved. ";
        } elseif ($c !== null) {
            $line .= "$c does not count for now; it must rise by more than " . $n($rank['gap']) . " points on its /100 score to overtake $b. ";
        }
        $line .= "Every mark gained in $a or $b raises the total, so when the student asks which domain to improve, answer with $b first (it has the most room), then $a";
        if ($c !== null && !$rank['tied']) {
            $line .= $cReady ? ", and say that $c matters only once it is close to $b." : ", and say that $c needs an approved registration first.";
        } else {
            $line .= ".";
        }
        if ($d['provisional']) {
            $line .= " This ranking is provisional until all three domains are approved.";
        }
        $L[] = $line;
    }

    // registered domains: six marks + attendance
    $L[] = "";
    $L[] = "REGISTERED DOMAINS (each out of 110 marks, converted to a score out of 100):";
    if (empty($d['registered'])) {
        $L[] = "- None registered for this year.";
    }
    foreach ($d['registered'] as $cat => $r) {
        $total = array_sum($r['comp']);
        $L[] = "- $cat: {$r['activity']} (registration {$r['status']}). Six marks add up to " . $n($total) . " out of 110, "
             . "which is a domain score of " . $n($d['domains'][$cat] ?? ($total * 100 / 110)) . " out of 100 (the two numbers are different; always give both with their own /110 or /100).";
        foreach ($defs as $key => $def) {
            $L[] = "    {$def[0]}: " . $n($r['comp'][$key]) . "/{$def[1]}";
        }
        $at = $r['attendance'];
        $L[] = "    Attendance detail: present {$at['present']} of {$at['recorded']} recorded meetings, absent {$at['absent']}, "
             . "{$at['remaining']} meetings not recorded yet (they only count if they are actually held). Attendance marks now " . $n($at['score_now']) . "/40; "
             . "best case if the student attends all of them: " . $n($at['score_if_all']) . "/40.";
        if ($r['status'] !== 'Approved') {
            $L[] = "    NOTE: registration is not approved yet, so these marks do not count until the teacher approves it.";
        }
    }

    // ranked opportunities
    $L[] = "";
    $L[] = "IMPROVEMENT OPPORTUNITIES (already ranked: domains that count first, then things the student can do themselves, then the biggest gain):";
    if (empty($d['opps']) && empty($d['reg_issues'])) {
        $L[] = "- None found. Either every mark is earned or no domain is registered.";
    }
    $num = 0;
    foreach ($d['reg_issues'] as $issue) {
        $L[] = (++$num) . ". " . $issue;
    }
    foreach (array_slice($d['opps'], 0, 8) as $o) {
        $L[] = (++$num) . ". {$o['cat']} / {$o['label']}: up to +" . $n($o['open']) . " marks possible (about +" . $n($o['equiv'], 1)
             . " on the domain score out of 100). "
             . ($o['you'] ? "Student can act: " : "Teacher decides: ") . $o['how'] . ". "
             . ($o['counts'] ? "This domain counts in the total." : "This domain is currently NOT in the best two, so it adds little to the total now.");
    }

    $L[] = "NOT IN THE LIST ON PURPOSE: Commitment (10) and Service contribution (10) are marked by the advisor teacher only. The dashboard shows them in grey. They still count in the /110 total, but never suggest the student can work on them or improve them; if asked, say the teacher decides them.";

    // history = the line chart / year comparison
    $L[] = "";
    $L[] = "RESULTS BY FORM:";
    if (empty($d['history'])) {
        $L[] = "- No earlier results.";
    }
    $prev = null;
    foreach ($d['history'] as $h) {
        $change = $prev === null ? '' : ' (' . ($h['score'] >= $prev ? '+' : '') . $n($h['score'] - $prev, 1) . ' vs previous year)';
        $L[] = "- Form {$h['form']} ({$h['year']}): score " . $n($h['score']) . ", CGPA " . $n($h['cgpa']) . ", grade {$h['grade']}$change";
        $prev = $h['score'];
    }

    $L[] = "";
    $L[] = "OPEN EVENTS ADDED BY TEACHERS (higher level than the student's current one; nearest step first):";
    if (($d['events'] ?? null) === null) {
        $L[] = "- The event list is not available right now.";
    } elseif (empty($d['events'])) {
        $L[] = "- None at the moment for this student's approved domains.";
    } else {
        foreach (array_slice($d['events'], 0, 10) as $e) {
            // one line each, so teacher text cannot look like a new section
            $text = function ($v) { return trim(preg_replace('/\s+/', ' ', (string)$v)); };
            $L[] = "- {$text($e['event_name'])} ({$e['category']}, {$e['participation_level']} level; student's current level: {$e['current_level']}). "
                 . "Register by {$e['closing_date']}, event on {$e['event_date']}."
                 . ($text($e['details']) !== '' ? " How to join: " . $text($e['details']) : '');
        }
    }

    if (($d['events'] ?? null) !== null) {
        $noEvent = [];
        $withEvent = array_column($d['events'], 'category');
        foreach ($d['registered'] as $cat => $r) {
            if ($r['status'] === 'Approved' && !in_array($cat, $withEvent, true)) {
                $noEvent[] = $cat;
            }
        }
        if ($noEvent) {
            $L[] = "Approved domains with NO open event at a higher level right now: " . implode(', ', $noEvent) . ".";
        }
    }

    $L[] = "";
    $L[] = "Records waiting for teacher verification: {$d['pending']}.";

    return implode("\n", $L);
}