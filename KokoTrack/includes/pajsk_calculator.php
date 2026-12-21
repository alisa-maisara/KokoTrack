<?php
/**
 * PAJSK Calculator Module (KokoTrack)
 * Uses the central rules in score_matrix.php.
 *
 * RULES
 * - Only APPROVED records are counted (co-curriculum record and each participation).
 * - Each domain (Club / Uniform Body / Sport) = max 110, converted to 100.
 * - The highest TWO domains are averaged, then Extra-Curricular (max 10) is added.
 * - A result is only stored when Club, Uniform Body and Sport are all approved.
 * - CGPA = (previous year's CGPA + this year's GPA) / 2; Form 1 CGPA = GPA (guideline Jadual 20).
 */

if (file_exists(__DIR__ . '/../config/score_matrix.php')) {
    require_once __DIR__ . '/../config/score_matrix.php';
} else {
    require_once __DIR__ . '/score_matrix.php';
}

function gradeFromMark(float $mark): string
{
    if ($mark >= 80.0) return 'A';
    if ($mark >= 60.0) return 'B';
    if ($mark >= 40.0) return 'C';
    if ($mark >= 20.0) return 'D';
    return 'E';
}

/**
 * Grade saved in RESULT.grade.
 * It is based on THIS YEAR's score (the GPA, out of 100), NOT on the CGPA.
 * Bands: A 80-100, B 60-79.9, C 40-59.9, D 20-39.9, E 0-19.9.
 * TL (Tidak Laksana) = nothing was assessed at all (score 0).
 */
function gradeForResult(float $gpa): string
{
    return $gpa > 0.0 ? gradeFromMark($gpa) : 'TL';
}

/**
 * Small helper: run a query with one integer parameter and return the first column as float.
 */
function pajskScalar(mysqli $conn, string $sql, int $id): float
{
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_row();
    $stmt->close();
    return $row ? (float)($row[0] ?? 0) : 0.0;
}

/**
 * Calculates ONE domain record (one COCURRICULUM row) out of 110, then converts to 100.
 * If the record is not Approved, everything counts as 0.
 */
function calculateCocurricularComponent(mysqli $conn, int $cocurriculumId): array
{
    $stmt = $conn->prepare("
        SELECT c.position_title, c.position_score, c.activity_name, c.category,
               c.verification_status, c.position_verification_status,
               (SELECT MAX(p.participation_score) FROM PARTICIPATION p
                 WHERE p.cocurriculum_id = c.cocurriculum_id AND p.verification_status = 'Approved') AS max_involvement,
               (SELECT SUM(cm.commitment_score) FROM COMMITMENT cm
                 WHERE cm.cocurriculum_id = c.cocurriculum_id) AS sum_commitment,
               (SELECT SUM(sc.contribution_score) FROM SERVICE_CONTRIBUTION sc
                 WHERE sc.cocurriculum_id = c.cocurriculum_id) AS sum_service,
               (SELECT MAX(a.participation_score) FROM ACHIEVEMENT a
                 WHERE a.cocurriculum_id = c.cocurriculum_id AND a.verification_status = 'Approved') AS max_achievement,
               (SELECT COUNT(*) FROM ATTENDANCE att
                 WHERE att.cocurriculum_id = c.cocurriculum_id
                   AND att.verification_status = 'Approved'
                   AND att.attendance_status = 'Present') AS att_count
        FROM COCURRICULUM c
        WHERE c.cocurriculum_id = ?
        LIMIT 1
    ");
    $stmt->bind_param("i", $cocurriculumId);
    $stmt->execute();
    $cocu = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$cocu) {
        throw new RuntimeException('Cocurriculum record not found.');
    }

    $isApproved = ($cocu['verification_status'] === 'Approved');
    // The position (Jawatan) has its own verification and only counts once approved.
    $isPositionApproved = ($cocu['position_verification_status'] === 'Approved');

    $position = 0.0;
    $involvement = 0.0;
    $commitment = 0.0;
    $service = 0.0;
    $attendanceCount = 0;
    $achievement = 0.0;

    if ($isApproved) {
        // Position / Jawatan (max 10). Counts only when the position itself is approved.
        // The lowest position (Registered Member) already scores 2, so a stored score of
        // 0 or NULL means "not set yet" and the score is worked out from the title.
        if ($isPositionApproved) {
            if ($cocu['position_score'] !== null && (float)$cocu['position_score'] > 0) {
                $position = (float)$cocu['position_score'];
            } else {
                $activityForRank = ($cocu['category'] === 'Uniform Body') ? (string)$cocu['activity_name'] : '';
                $position = getJawatanScore((string)$cocu['position_title'], $activityForRank);
            }
            $position = min(10.0, $position);
        }

        // Participation / Penglibatan (max 20) = highest record
        $involvement = min(20.0, (float)($cocu['max_involvement'] ?? 0));

        // Commitment / Komitmen (max 10) = sum of ticked aspects (up to 4), capped
        $commitment = min(10.0, (float)($cocu['sum_commitment'] ?? 0));

        // Service Contribution / Khidmat Sumbangan (max 10) = sum of selections (up to 2), capped
        $service = min(10.0, (float)($cocu['sum_service'] ?? 0));

        // Achievement / Pencapaian (max 20) = highest APPROVED record
        $achievement = min(20.0, (float)($cocu['max_achievement'] ?? 0));

        // Attendance / Kehadiran (max 40): approved + Present only
        $attendanceCount = (int)($cocu['att_count'] ?? 0);
    }

    $attendance = calculateAttendanceScore($attendanceCount, 12);

    $raw = round($position + $involvement + $commitment + $service + $attendance + $achievement, 2);
    $raw = min(110.0, $raw);
    $converted = convertScore110To100($raw);

    return [
        'cocurriculum_id'  => $cocurriculumId,
        'approved'         => $isApproved,
        'position_approved' => $isPositionApproved,
        'position'         => $position,
        'involvement'      => $involvement,
        'commitment'       => $commitment,
        'service'          => $service,
        'attendance_count' => $attendanceCount,
        'attendance'       => $attendance,
        'achievement'      => $achievement,
        'raw_110'          => $raw,
        'score_100'        => $converted
    ];
}

function getApprovedCoreCount(mysqli $conn, string $matrixNumber, int $academicYear): int
{
    $stmt = $conn->prepare("
        SELECT COUNT(DISTINCT category) AS approved_count
        FROM COCURRICULUM
        WHERE matrix_number = ?
          AND academic_year = ?
          AND category IN ('Club', 'Uniform Body', 'Sport')
          AND verification_status = 'Approved'
    ");
    $stmt->bind_param("si", $matrixNumber, $academicYear);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return (int)($row['approved_count'] ?? 0);
}

function isPAJSKReady(mysqli $conn, string $matrixNumber, int $academicYear): bool
{
    return getApprovedCoreCount($conn, $matrixNumber, $academicYear) === 3;
}

/**
 * Calculates the full yearly PAJSK result from APPROVED records only.
 */
function calculateStudentPAJSK(mysqli $conn, string $matrixNumber, int $academicYear): array
{
    $categories = ['Club', 'Uniform Body', 'Sport'];

    $componentScores = [];
    $componentDetails = [];

    foreach ($categories as $category) {
        // Newest APPROVED record for this domain
        $stmt = $conn->prepare("
            SELECT cocurriculum_id, activity_name, verification_status
            FROM COCURRICULUM
            WHERE matrix_number = ? AND academic_year = ? AND category = ?
              AND verification_status = 'Approved'
            ORDER BY cocurriculum_id DESC
            LIMIT 1
        ");
        $stmt->bind_param("sis", $matrixNumber, $academicYear, $category);
        $stmt->execute();
        $cocu = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($cocu) {
            $details = calculateCocurricularComponent($conn, (int)$cocu['cocurriculum_id']);
            $details['activity_name'] = $cocu['activity_name'];
            $details['verification_status'] = 'Approved';

            $componentDetails[$category] = [
                'score_100'  => $details['score_100'],
                'raw_110'    => $details['raw_110'],
                'components' => $details,
                'status'     => 'Approved'
            ];
            $componentScores[$category] = $details['score_100'];
            continue;
        }

        // Nothing approved: find out whether it is Pending / Rejected / not submitted (status text only)
        $stmt = $conn->prepare("
            SELECT verification_status
            FROM COCURRICULUM
            WHERE matrix_number = ? AND academic_year = ? AND category = ?
            ORDER BY cocurriculum_id DESC
            LIMIT 1
        ");
        $stmt->bind_param("sis", $matrixNumber, $academicYear, $category);
        $stmt->execute();
        $latest = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $componentDetails[$category] = [
            'score_100'  => 0.0,
            'raw_110'    => 0.0,
            'components' => null,
            'status'     => $latest ? $latest['verification_status'] : 'Not submitted'
        ];
        $componentScores[$category] = 0.0;
    }

    // Extra-Curricular: highest APPROVED record, max 10
    $stmt = $conn->prepare("
        SELECT extra_score_id, element_type, description, extra_score
        FROM EXTRACURRICULUM
        WHERE matrix_number = ?
          AND academic_year = ?
          AND verification_status = 'Approved'
        ORDER BY extra_score DESC, extra_score_id ASC
    ");
    $stmt->bind_param("si", $matrixNumber, $academicYear);
    $stmt->execute();
    $resExtra = $stmt->get_result();

    $extraScore = 0.0;
    $extraSelected = null;
    while ($row = $resExtra->fetch_assoc()) {
        $candidate = min(10.0, (float)$row['extra_score']);
        if ($candidate > $extraScore) {
            $extraScore = $candidate;
            $extraSelected = $row;
        }
    }
    $stmt->close();

    // Previous year's CGPA (latest earlier year that has a result)
    $stmt = $conn->prepare("
        SELECT cgpa FROM RESULT
        WHERE matrix_number = ? AND academic_year < ? AND cgpa IS NOT NULL
        ORDER BY academic_year DESC
        LIMIT 1
    ");
    $stmt->bind_param("si", $matrixNumber, $academicYear);
    $stmt->execute();
    $prev = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $previousCgpa = $prev ? (float)$prev['cgpa'] : null;

    // Highest two domains + extra, then CGPA (rules in score_matrix.php)
    $final = calculateFinalPAJSK(array_values($componentScores), $extraScore, $previousCgpa);

    $sorted = array_values($componentScores);
    rsort($sorted, SORT_NUMERIC);
    $averageTopTwo = round((($sorted[0] ?? 0.0) + ($sorted[1] ?? 0.0)) / 2.0, 2);

    return [
        'club_score'      => $componentScores['Club'],
        'uniform_score'   => $componentScores['Uniform Body'],
        'sport_score'     => $componentScores['Sport'],
        'extra_score'     => $extraScore,
        'extra_selected'  => $extraSelected,
        'top_two_average' => $averageTopTwo,
        'total_score'     => $final['gpa'],
        'gpa'             => $final['gpa'],
        'cgpa'            => $final['cgpa'],
        'grade'           => gradeForResult($final['gpa']), // this year's score, not the CGPA
        'components'      => $componentDetails
    ];
}

/**
 * Form level for a student in a given year.
 * Uses the class record; if none exists, works it out from the matrix number
 * (S2022001 -> enrolled 2022 -> 2022 = Form 1, 2023 = Form 2 ...).
 */
function getStudentFormLevel(mysqli $conn, string $matrixNumber, int $academicYear): string
{
    $stmt = $conn->prepare("
        SELECT c.form_level
        FROM STUDENT_CLASS sc
        INNER JOIN CLASS_ASSIGNED ca ON sc.assign_id = ca.assign_id
        INNER JOIN CLASS c ON ca.class_id = c.class_id
        WHERE sc.matrix_number = ? AND ca.academic_year = ?
        LIMIT 1
    ");
    $stmt->bind_param("si", $matrixNumber, $academicYear);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($row && !empty($row['form_level'])) {
        return $row['form_level'];
    }

    if (preg_match('/(\d{4})/', $matrixNumber, $m)) {
        $n = $academicYear - (int)$m[1] + 1;
        if ($n >= 1 && $n <= 5) {
            return 'Form ' . $n;
        }
    }
    return 'Form 1';
}

function upsertStudentResult(mysqli $conn, string $matrixNumber, string $formLevel, int $academicYear): array
{
    if (!isPAJSKReady($conn, $matrixNumber, $academicYear)) {
        throw new RuntimeException(
            'PAJSK result cannot be calculated until Club, Uniform Body and Sport are all approved.'
        );
    }

    $calculated = calculateStudentPAJSK($conn, $matrixNumber, $academicYear);

    $sql = "
        INSERT INTO RESULT (
            matrix_number, form_level, academic_year,
            club_score, uniform_score, sport_score, extra_score,
            total_score, gpa, cgpa, grade
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            form_level = VALUES(form_level),
            club_score = VALUES(club_score),
            uniform_score = VALUES(uniform_score),
            sport_score = VALUES(sport_score),
            extra_score = VALUES(extra_score),
            total_score = VALUES(total_score),
            gpa = VALUES(gpa),
            cgpa = VALUES(cgpa),
            grade = VALUES(grade)
    ";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param(
        "ssiddddddds",
        $matrixNumber,
        $formLevel,
        $academicYear,
        $calculated['club_score'],
        $calculated['uniform_score'],
        $calculated['sport_score'],
        $calculated['extra_score'],
        $calculated['total_score'],
        $calculated['gpa'],
        $calculated['cgpa'],
        $calculated['grade']
    );
    $stmt->execute();
    $stmt->close();

    return $calculated;
}

/**
 * Call this after ANY verification change.
 * - All 3 domains approved  -> RESULT is calculated / updated.
 * - Otherwise               -> any old RESULT row for that year is removed, so rejected or
 *                              unverified data is never shown as a final result.
 * Returns true if a result exists afterwards.
 */
function recalculateResultForStudent(mysqli $conn, string $matrixNumber, int $academicYear, bool $cascade = true): bool
{
    $exists = false;
    if (isPAJSKReady($conn, $matrixNumber, $academicYear)) {
        $formLevel = getStudentFormLevel($conn, $matrixNumber, $academicYear);
        upsertStudentResult($conn, $matrixNumber, $formLevel, $academicYear);
        $exists = true;
    } else {
        $stmt = $conn->prepare("DELETE FROM RESULT WHERE matrix_number = ? AND academic_year = ?");
        $stmt->bind_param("si", $matrixNumber, $academicYear);
        $stmt->execute();
        $stmt->close();
    }

    // Cascade CGPA recalculation to any subsequent years in RESULT so cumulative scores stay in sync
    if ($cascade) {
        $stmt = $conn->prepare("
            SELECT academic_year
            FROM RESULT
            WHERE matrix_number = ? AND academic_year > ?
            ORDER BY academic_year ASC
        ");
        $stmt->bind_param("si", $matrixNumber, $academicYear);
        $stmt->execute();
        $laterYears = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        foreach ($laterYears as $ly) {
            recalculateResultForStudent($conn, $matrixNumber, (int)$ly['academic_year'], false);
        }
    }

    return $exists;
}

/**
 * Computes a deterministic fingerprint of a student's results and live verification state
 * for fast real-time change detection on the student dashboard and result pages.
 */
function pajskLiveScoreSignature(mysqli $conn, string $matrixNumber, int $academicYear): string
{
    $parts = [];

    $stmt = $conn->prepare("
        SELECT academic_year, form_level, club_score, uniform_score, sport_score,
               extra_score, total_score, gpa, cgpa, grade
        FROM RESULT
        WHERE matrix_number = ?
        ORDER BY academic_year ASC
    ");
    $stmt->bind_param("s", $matrixNumber);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $parts['results'] = $rows;

    $stmt = $conn->prepare("
        SELECT
            (SELECT GROUP_CONCAT(CONCAT_WS(':', cocurriculum_id, category, activity_name, position_title, position_score, verification_status, position_verification_status) ORDER BY cocurriculum_id SEPARATOR '|')
             FROM COCURRICULUM WHERE matrix_number = ? AND academic_year = ?) AS cocu_state,
            (SELECT GROUP_CONCAT(CONCAT_WS(':', p.participation_id, p.verification_status, p.participation_score) ORDER BY p.participation_id SEPARATOR '|')
             FROM PARTICIPATION p JOIN COCURRICULUM co ON co.cocurriculum_id = p.cocurriculum_id
             WHERE co.matrix_number = ? AND co.academic_year = ?) AS part_state,
            (SELECT GROUP_CONCAT(CONCAT_WS(':', a.achievement_id, a.verification_status, a.participation_score) ORDER BY a.achievement_id SEPARATOR '|')
             FROM ACHIEVEMENT a JOIN COCURRICULUM co ON co.cocurriculum_id = a.cocurriculum_id
             WHERE co.matrix_number = ? AND co.academic_year = ?) AS ach_state,
            (SELECT GROUP_CONCAT(CONCAT_WS(':', att.attendance_id, att.attendance_status, att.verification_status) ORDER BY att.attendance_id SEPARATOR '|')
             FROM ATTENDANCE att JOIN COCURRICULUM co ON co.cocurriculum_id = att.cocurriculum_id
             WHERE co.matrix_number = ? AND co.academic_year = ?) AS att_state,
            (SELECT GROUP_CONCAT(CONCAT_WS(':', cm.commitment_id, cm.commitment_score) ORDER BY cm.commitment_id SEPARATOR '|')
             FROM COMMITMENT cm JOIN COCURRICULUM co ON co.cocurriculum_id = cm.cocurriculum_id
             WHERE co.matrix_number = ? AND co.academic_year = ?) AS cm_state,
            (SELECT GROUP_CONCAT(CONCAT_WS(':', sc.contribution_id, sc.contribution_score) ORDER BY sc.contribution_id SEPARATOR '|')
             FROM SERVICE_CONTRIBUTION sc JOIN COCURRICULUM co ON co.cocurriculum_id = sc.cocurriculum_id
             WHERE co.matrix_number = ? AND co.academic_year = ?) AS sc_state,
            (SELECT GROUP_CONCAT(CONCAT_WS(':', extra_score_id, verification_status, extra_score) ORDER BY extra_score_id SEPARATOR '|')
             FROM EXTRACURRICULUM WHERE matrix_number = ? AND academic_year = ?) AS extra_state
    ");
    $stmt->bind_param(
        "sisisisisisisi",
        $matrixNumber, $academicYear,
        $matrixNumber, $academicYear,
        $matrixNumber, $academicYear,
        $matrixNumber, $academicYear,
        $matrixNumber, $academicYear,
        $matrixNumber, $academicYear,
        $matrixNumber, $academicYear
    );
    $stmt->execute();
    $parts['live'] = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return sha1(json_encode($parts));
}