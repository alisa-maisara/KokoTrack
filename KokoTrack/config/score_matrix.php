<?php
/**
 * PAJSK Score Matrix Module (KokoTrack)
 * Aligned with PAJSK Secondary School Guidelines (Tingkatan 1-5 & STAM),
 * student-attendance.php, student-form.php, and student-registration.php.
 */

if (!defined('PAJSK_SCORE_MATRIX_LOADED')) {
    define('PAJSK_SCORE_MATRIX_LOADED', true);

    /* ==========================================================================
       1. INVOLVEMENT SCORE MATRIX (SKOR PENGLIBATAN)
       ========================================================================== */
    define('PAJSK_INVOLVEMENT_MATRIX', [
        'International' => ['I' => 20, 'II' => 15, 'III' => 10],
        'National'      => ['I' => 17, 'II' => 12, 'III' => 8],
        'State'         => ['I' => 14, 'II' => 10, 'III' => 6],
        'Division'      => ['I' => 12, 'II' => 9,  'III' => 5],   
        'District/Zone' => ['I' => 11, 'II' => 8,  'III' => 4],
        'School'        => ['I' => 0,  'II' => 0,  'III' => 0]
    ]);

    /* ==========================================================================
       2. ACHIEVEMENT SCORE MATRIX (SKOR PENCAPAIAN)
       ========================================================================== */
    define('PAJSK_ACHIEVEMENT_MATRIX', [
        'International' => ['1st Place' => 20, '2nd Place' => 19, '3rd Place' => 18, '4th Place' => 17, '5th Place' => 16],
        'National'      => ['1st Place' => 17, '2nd Place' => 16, '3rd Place' => 15, '4th Place' => 14, '5th Place' => 13],
        'State'         => ['1st Place' => 14, '2nd Place' => 13, '3rd Place' => 12, '4th Place' => 11, '5th Place' => 10],
        'District/Zone' => ['1st Place' => 11, '2nd Place' => 10, '3rd Place' => 9,  '4th Place' => 8,  '5th Place' => 7],
        'School'        => ['1st Place' => 8,  '2nd Place' => 7,  '3rd Place' => 6,  '4th Place' => 5,  '5th Place' => 4]
    ]);

    /* ==========================================================================
       3. SPECIAL AWARDS MATRIX (EKSTRA KURIKULUM - ANUGERAH KHAS)
       ========================================================================== */
    define('PAJSK_SPECIAL_AWARDS_MATRIX', [
        'National Youth Award - Gold'                    => 10,
        'National Youth Award - Silver'                  => 7,
        'National Youth Award - Bronze'                  => 5,
        'Malaysia Future Leaders School (MFLS) - Tier 3' => 7,
        'Malaysia Future Leaders School (MFLS) - Tier 2' => 4,
        "King's Scout"                                   => 10,
        "Queen's Guide"                                  => 10,
        'Puteri Az-Zahraa (PPIM)'                        => 10,
        'Grand Prior (SJAM)'                             => 10,
        'Special Co-Curricular & Sports Award - National' => 10,
        'Special Co-Curricular & Sports Award - State'    => 8,
        'Special Co-Curricular & Sports Award - District' => 6,
        'Special Co-Curricular & Sports Award - School'   => 4,
        'Non-MOE International Participation - Gold'     => 5,
        'Non-MOE International Participation - Silver'   => 4,
        'Non-MOE International Participation - Bronze'   => 3,
        'Equivalent Special Recognition - National'      => 10,
        'Equivalent Special Recognition - State'         => 7,
        'Equivalent Special Recognition - District'      => 5,
        'Olympic / Commonwealth / Asian / SEA Games'     => 10
    ]);

    /* ==========================================================================
       4. COMMITMENT MATRIX (SKOR KOMITMEN) - MAX 10 MARKS
       ========================================================================== */
    define('PAJSK_COMMITMENT_MATRIX', [
        'Showing Leadership'          => 3,
        'Managing Activities'         => 3,
        'Helping teachers or peers'   => 2,
        'Preparing Equipment'         => 2,
        'Tidying Equipment'           => 2,
        'Cleaning the Area'           => 2,
        'Punctuality'                 => 2,
        'Showing Interest'            => 2,
        'Showing Earnestness'         => 2,
        'Following Instructions'      => 2,
        'Trying / Making an Effort'   => 2,
        'Giving Cooperation'          => 2,
        'Any Observable Good Values'  => 2
    ]);

    /* ==========================================================================
       5. SERVICE CONTRIBUTION MATRIX (KHIDMAT SUMBANGAN) - MAX 10 MARKS
       ========================================================================== */
    define('PAJSK_SERVICE_CONTRIBUTION_MATRIX', [
        'Registered athlete or participant'                   => 10,
        'Involves special skills / Technical aspects'         => 10,
        'Interlude performances'                              => 8,
        'Helping to ensure success of activities / Supporters'=> 5
    ]);

    /* ==========================================================================
       6. EXTRACURRICULAR MAIN SCHOOL SERVICE / ROLES (JADUAL 13)
       ========================================================================== */
    define('PAJSK_EXTRACURRICULAR_SERVICE_MATRIX', [
        'Head Boy / Head Girl'               => 10,
        'Deputy Head Boy / Head Girl'        => 8,
        'Monitors / Main Committee Member'   => 7,
        'Assistant Monitors / Sub-Committee' => 6,
        'Class Committee Member'             => 5,
        'Assistant Class Committee Member'   => 3
    ]);

    /* ==========================================================================
       7. TIMSS & PISA MATRIX
       ========================================================================== */
    define('PAJSK_TIMSS_PISA_MATRIX', [
        'International Level - Excellent' => 10,
        'International Level'             => 8,
        'National Level'                  => 6
    ]);

    /* ==========================================================================
       8. SPECIAL TASKS MATRIX (TUGAS-TUGAS KHAS)
       ========================================================================== */
    define('PAJSK_SPECIAL_TASKS_MATRIX', [
        'National Level Performance'             => 7,
        'State Level Parade'                      => 6,
        'Volunteer - Local International Event'   => 5,
        'Audience/Supporters - Local International Event' => 3
    ]);

    /* ==========================================================================
       9. POSITION SCORES (CLUBS, SPORTS & UNIFORM BODIES)
       ========================================================================== */

    /**
     * Normalises text for matching: lower case, one space, same dash.
     */
    function pajskNormalize(string $text): string {
        $text = strtolower(trim($text));
        $text = str_replace(["\xE2\x80\x93", "\xE2\x80\x94"], '-', $text);
        return preg_replace('/\s+/', ' ', $text);
    }

    /**
     * Finds a value in a code => score matrix. The form may send the English
     * label only ("Gold") or a bilingual label ("International Level / Antarabangsa"),
     * so an exact match is tried first, then the part before " / ".
     */
    function pajskLookupCode(array $matrix, string $code): ?int {
        if ($code === '') return null;
        if (isset($matrix[$code])) return (int)$matrix[$code];

        $wanted = pajskNormalize($code);
        $parts  = array_map('trim', explode('/', $code));
        $first  = pajskNormalize($parts[0] ?? '');

        foreach ($matrix as $key => $score) {
            $k = pajskNormalize((string)$key);
            if ($k === $wanted || ($first !== '' && $k === $first)) {
                return (int)$score;
            }
        }
        return null;
    }

    /* Club / Sport position scores (Jadual 3): 10 / 8 / 6 / 4 / 2 */
    function getDefaultPositionScore(string $positionTitle): float {
        $defaultMap = [
            'Chairman/Presiden'               => 10.00,
            'Team Captain'                    => 10.00,
            'House Leader'                    => 10.00,
            'Pengerusi / Kapten / Ketua Rumah (Chairman / Captain)' => 10.00,
            'Deputy Chairman/Vise President'  => 8.00,
            'Deputy Chairman/Vice President'  => 8.00,
            'Asst. Team Captain'              => 8.00,
            'Asst. House Leader'              => 8.00,
            'Secretary'                       => 8.00,
            'Treasurer'                       => 8.00,
            'Naib Pengerusi / Penolong Kapten / Setiausaha / Bendahari' => 8.00,
            'Asst. Secretary'                 => 6.00,
            'Asst. Treasurer'                 => 6.00,
            'Committee Member'                => 6.00,
            'Penolong Setiausaha / Penolong Bendahari / AJK' => 6.00,
            'Participant/Active Member'       => 4.00,
            'Active Member'                   => 4.00,
            'Ahli Aktif / Active Member'      => 4.00,
            'Registered Member'               => 2.00,
            'Ahli Berdaftar / Registered Member' => 2.00
        ];

        if (isset($defaultMap[$positionTitle])) {
            return $defaultMap[$positionTitle];
        }
        $wanted = pajskNormalize($positionTitle);
        foreach ($defaultMap as $key => $score) {
            if (pajskNormalize($key) === $wanted) return $score;
        }
        return 2.00;
    }

    /* Every uniform-body table in the guideline (Jadual 4A to 6) scores the seven
       ranks, from highest to lowest, as 10 / 8 / 7 / 6 / 5 / 4 / 2. */
    define('PAJSK_UNIFORM_RANK_SCORES', [10.00, 8.00, 7.00, 6.00, 5.00, 4.00, 2.00]);

    /**
     * Uniform groups. 'keywords' are matched against the activity name (regex, upper case).
     * 'teacher' = rank names used by the teacher forms, 'student' = rank names used by
     * student-register.php. Both lists are in order from highest to lowest rank.
     */
    function pajskUniformGroups(): array {
        $tail = ['Active Member', 'Registered Member'];
        $reg  = ['Ahli Aktif / Active Member', 'Ahli Biasa / Registered Member'];

        return [
            ['keywords' => ['SCHOOL YOUTH CADET', 'KADET REMAJA SEKOLAH', '\bKRS\b'],
             'teacher'  => array_merge(['Warrant Officer KRS I & II', 'Staff Sergeant KRS', 'Sergeant KRS', 'Corporal KRS', 'Lance Corporal KRS'], $tail),
             'student'  => array_merge(['Pegawai Waran I & II KRS / Warrant Officer I & II', 'Staf Sarjan KRS / Staff Sergeant', 'Sarjan KRS / Sergeant', 'Koperal KRS / Corporal', 'Lans Koperal KRS / Lance Corporal'], $reg)],
            ['keywords' => ['PKBM ARMY', 'PKBM DARAT'],
             'teacher'  => array_merge(['Warrant II', 'Staff Sergeant', 'Sergeant', 'Corporal', 'Lance Corporal'], $tail),
             'student'  => array_merge(['Pegawai Waran II / Warrant Officer II', 'Staf Sarjan / Staff Sergeant', 'Sarjan / Sergeant', 'Koperal / Corporal', 'Lans Koperal / Lance Corporal'], $reg)],
            ['keywords' => ['PKBM NAVY', 'PKBM LAUT'],
             'teacher'  => array_merge(['Warrant II', 'Senior Petty Officer', 'Junior Petty Officer', 'Leading Seaman', 'Ordinary Seaman'], $tail),
             'student'  => array_merge(['Pegawai Waran II / Warrant Officer II', 'Bintara Kanan / Senior Petty Officer', 'Bintara Muda / Junior Petty Officer', 'Laskar Senior / Leading Seaman', 'Laskar Muda / Ordinary Seaman'], $reg)],
            ['keywords' => ['PKBM AIR', 'PKBM UDARA'],
             'teacher'  => array_merge(['Warrant II', 'Flight Sergeant', 'Air Sergeant', 'Air Corporal', 'Lance Corporal'], $tail),
             'student'  => array_merge(['Pegawai Waran II / Warrant Officer II', 'Flai Sarjan / Flight Sergeant', 'Sarjan Udara / Air Sergeant', 'Koperal Udara / Air Corporal', 'Lans Koperal Udara / Air Lance Corporal'], $reg)],
            ['keywords' => ['POLICE CADET', 'POLIS'],
             'teacher'  => array_merge(['Sub-Inspector', 'Sergeant Major', 'Sergeant', 'Corporal', 'Lance Corporal'], $tail),
             'student'  => array_merge(['Sub-Inspektor / Sub-Inspector', 'Sarjan Mejar / Sergeant Major', 'Sarjan / Sergeant', 'Koperal / Corporal', 'Lans Koperal / Lance Corporal'], $reg)],
            ['keywords' => ['JBPM', 'BOMBA'],
             'teacher'  => array_merge(['Cadet Officer', 'Staff Sergeant', 'Sergeant', 'Corporal', 'Lance Corporal'], $tail),
             'student'  => array_merge(['Ketua Kanan Bomba / Cadet Officer', 'Staf Sarjan / Staff Sergeant', 'Sarjan / Sergeant', 'Koperal / Corporal', 'Lans Koperal / Lance Corporal'], $reg)],
            ['keywords' => ['\bAPM\b', 'KADET PA\b', 'PERTAHANAN AWAM'],
             'teacher'  => array_merge(['Senior Cadet Officer', 'Cadet Warrant Officer', 'Cadet Sergeant', 'Cadet Corporal', 'Cadet Lance Corporal'], $tail),
             'student'  => array_merge(['Pegawai Kanan Kadet PA / Senior Cadet Officer', 'Pegawai Waran Kadet PA / Cadet Warrant Officer', 'Sarjan Kadet PA / Cadet Sergeant', 'Koperal Kadet PA / Cadet Corporal', 'Lans Koperal Kadet PA / Cadet Lance Corporal'], $reg)],
            ['keywords' => ['CADET CORR', 'KOREKSIONAL'],
             'teacher'  => array_merge(['Correctional Cadet Inspector', 'Correctional Cadet Sergeant Major', 'Correctional Cadet Sergeant', 'Correctional Cadet Corporal', 'Correctional Cadet Lance Corporal'], $tail),
             'student'  => array_merge(['Inspektor Kadet Koreksional / Correctional Cadet Inspector', 'Sarjan Mejar Koreksional / Correctional Cadet Sergeant Major', 'Sarjan Koreksional / Correctional Cadet Sergeant', 'Koperal Koreksional / Correctional Cadet Corporal', 'Lans Koperal Koreksional / Correctional Cadet Lance Corporal'], $reg)],
            ['keywords' => ['\bJPJ\b'],
             'teacher'  => array_merge(['JPJ Assistant Enforcement Cadet', 'JPJ Senior Assistant Enforcement Cadet', 'JPJ Chief Assistant Enforcement Cadet', 'JPJ Enforcement Cadet Corporal', 'JPJ Enforcement Cadet Lance Corporal'], $tail),
             'student'  => array_merge(['Kadet Penolong Penguatkuasa JPJ / Assistant Enforcement Cadet', 'Kadet Ketua Pembantu Penguatkuasa Tertinggi / Senior Assistant Cadet', 'Kadet Ketua Pembantu Penguatkuasa / Chief Assistant Cadet', 'Kadet Pembantu Penguatkuasa / Assistant Enforcement Cadet', 'Lans Koperal JPJ / Cadet Lance Corporal'], $reg)],
            ['keywords' => ['SCOUT', 'PENGAKAP'],
             'teacher'  => array_merge(['Troop Leader', 'Assistant Troop Leader', 'Patrol Leader', 'Assistant Patrol Leader', 'Quartermaster'], $tail),
             'student'  => array_merge(['Ketua Trup / Troop Leader', 'Penolong Ketua Trup / Assistant Troop Leader', 'Ketua Patrol / Patrol Leader', 'Penolong Ketua Patrol / Assistant Patrol Leader', 'Kuartermaster / Quartermaster'], $reg)],
            ['keywords' => ['GIRL GUIDES', 'PANDU PUTERI'],
             'teacher'  => ['Chairperson', 'Vice Chairperson', 'Secretary/Treasurer', 'Assistant Secretary/Assistant Treasurer', 'Committee Member', 'Active Member', 'Registered Member'],
             'student'  => ['Pengerusi / Chairperson', 'Naib Pengerusi / Vice Chairperson', 'Setiausaha / Bendahari (Secretary / Treasurer)', 'Penolong Setiausaha / Penolong Bendahari', 'Ahli Jawatankuasa / Committee Member', 'Ahli Aktif / Active Member', 'Ahli Biasa / Registered Member']],
            ['keywords' => ['\bPPIM\b', 'PUTERI ISLAM'],
             'teacher'  => ['Mega Puteri', 'Puteri Megasari', 'Puteri Bistaria', 'Puteri Kejora', 'Puteri Saujana/Team Leader', 'Puteri Mestika/Active Member / Group Leader', 'Registered Member'],
             'student'  => ['Ketua Puteri (Mega Puteri)', 'Penolong Ketua Puteri (Puteri Megasari)', 'Setiausaha / Bendahari (Puteri Bistari)', 'Penolong Setiausaha / Penolong Bendahari (Puteri Kejora)', 'Ketua Pasukan (Puteri Saujana)', 'Ketua Kumpulan (Puteri Mestika) / Ahli Aktif', 'Ahli Biasa / Registered Member']],
            ['keywords' => ['\bBSSM\b', '\bBSMM\b', 'BULAN SABIT'],
             'teacher'  => ['Chief Section Leader/Chairperson', 'Assistant Section Leader/Deputy Chairperson', 'Platoon Leader', 'Assistant Platoon Leader', 'Committee Member', 'Active Member–Passed First Aid Test', 'Registered Member'],
             'student'  => ['Ketua Utama Seksyen / Pengerusi (Chief Section Leader)', 'Ketua Seksyen / Naib Pengerusi (Assistant Section Leader)', 'Ketua Pasukan / Platoon Leader', 'Penolong Ketua Pasukan / Assistant Platoon Leader', 'Ahli Jawatankuasa / Committee Member', 'Ahli Aktif (Lulus Ujian Pertolongan Cemas)', 'Ahli Biasa / Registered Member']],
            ['keywords' => ['\bSJAM\b', 'ST\. JOHN'],
             'teacher'  => ['Adult Sergeant/Cadet Leader', 'Adult Corporal/Cadet Sergeant', 'Adult Lance Corporal/Cadet Corporal', 'Cadet Lance Corporal', 'Committee Member', 'Active Member (Passed Basic First Aid Course)', 'Registered Member'],
             'student'  => ['Sarjan Dewasa / Ketua Kadet (Adult Sergeant / Cadet Leader)', 'Koperal Dewasa / Sarjan Kadet (Cadet Sergeant)', 'Lans Koperal Dewasa / Koperal Kadet (Cadet Corporal)', 'Lans Koperal Kadet (Cadet Lance Corporal)', 'Ahli Jawatankuasa / Committee Member', 'Ahli Aktif (Lulus Kursus Asas Pertolongan Cemas)', 'Ahli Biasa / Registered Member']],
            ['keywords' => ['SENI BELA DIRI', 'MARTIAL'],
             'teacher'  => ['Chairman', 'Deputy Chairman', 'Secretary/Treasurer', 'Assistant Secretary/Assistant Treasurer', 'Committee Member', 'Active Member', 'Registered Member'],
             'student'  => ['Pengerusi / Presiden / Bengkung Merah / Tali Pinggang Hitam', 'Naib Pengerusi / Bengkung Hijau 3 / Tali Pinggang Merah 2', 'Setiausaha / Bendahari / Bengkung Hijau 2 / Tali Pinggang Merah 1', 'Penolong Setiausaha / Pen. Bendahari / Bengkung Hijau 1 / Tali Pinggang Biru 2', 'AJK / Cula 3 / Tali Pinggang Biru 1', 'Ahli Aktif / Class 3 / Cula 2 / Tali Pinggang Hijau 1 & 2', 'Ahli Biasa / Tali Pinggang Kuning 1 & 2']],
        ];
    }

    /**
     * Returns the rank titles (highest to lowest) that student-register.php stores for a
     * uniform body, or null when the activity is not a known uniform body. The stored
     * title is exactly what getUniformBodyPositionScore() looks up, so scores always match.
     */
    function pajskUniformStudentRanks(string $activityName): ?array {
        $activity = strtoupper(trim($activityName));
        foreach (pajskUniformGroups() as $group) {
            foreach ($group['keywords'] as $kw) {
                if (preg_match('/' . $kw . '/', $activity)) {
                    return $group['student'];
                }
            }
        }
        return null;
    }

    function getUniformBodyPositionScore(string $activityName, string $positionTitle): float {
        $activity = strtoupper(trim($activityName));
        $wanted   = pajskNormalize($positionTitle);

        foreach (pajskUniformGroups() as $group) {
            $matched = false;
            foreach ($group['keywords'] as $kw) {
                if (preg_match('/' . $kw . '/', $activity)) { $matched = true; break; }
            }
            if (!$matched) continue;

            foreach (['student', 'teacher'] as $listName) {
                foreach ($group[$listName] as $i => $rankName) {
                    if (pajskNormalize($rankName) === $wanted) {
                        return PAJSK_UNIFORM_RANK_SCORES[$i];
                    }
                }
            }

            // Title not in either list: fall back to the member levels only
            if (preg_match('/ahli aktif|active member/', $wanted))   return 4.00;
            return 2.00;
        }

        // Not a uniform body (Club / Sport): Jadual 3
        return getDefaultPositionScore($positionTitle);
    }

    /**
     * Map Position/Rank Strings to Scores (Max 10 Points)
     */
    function getJawatanScore(string $position, string $activityName = ''): float {
        if (!empty($activityName)) {
            return getUniformBodyPositionScore($activityName, $position);
        }
        return getDefaultPositionScore($position);
    }

    /* ==========================================================================
       10. CORE SCORING FUNCTIONS
       ========================================================================== */

    /* Attendance / Kehadiran (Jadual 10A): fixed marks per session, 12 sessions = 40.
       NOTE: the printed guideline shows 23.21 for 7 sessions, which breaks the 3.33 pattern
       (7 x 3.33 = 23.31). It is kept exactly as printed; change it here if it is a typo. */
    define('PAJSK_ATTENDANCE_TABLE', [
        0  => 0.00,
        1  => 3.33,  2  => 6.66,  3  => 9.99,  4  => 13.32,
        5  => 16.65, 6  => 19.98, 7  => 23.21, 8  => 26.64,
        9  => 29.97, 10 => 33.30, 11 => 36.63, 12 => 40.00
    ]);

    function calculateAttendanceScore(int $attendedSessions, int $requiredSessions = 12): float {
        // $requiredSessions is kept for compatibility; the guideline fixes it at 12.
        $n = max(0, min(12, $attendedSessions));
        return (float)PAJSK_ATTENDANCE_TABLE[$n];
    }

    function getCommitmentScore(array $selectedAspects): int {
        $total = 0;
        $count = 0;
        foreach ($selectedAspects as $aspect) {
            if ($count >= 4) break;
            if (isset(PAJSK_COMMITMENT_MATRIX[$aspect])) {
                $total += PAJSK_COMMITMENT_MATRIX[$aspect];
                $count++;
            }
        }
        return min(10, $total);
    }

    function getServiceContributionScore(string $serviceType): int {
        return PAJSK_SERVICE_CONTRIBUTION_MATRIX[$serviceType] ?? 0;
    }

    function getParticipationScore(string $level, string $type = 'I'): int {
        return PAJSK_INVOLVEMENT_MATRIX[$level][$type] ?? 0;
    }

    function getAchievementScore(string $level, string $rank, string $categoryFormat = 'individual'): int {
        // Achievement table has no separate Division row: it is scored as Zon/Daerah/Bahagian
        if ($level === 'Division') {
            $level = 'District/Zone';
        }
        if (strtolower($categoryFormat) === 'group' && in_array($rank, ['4th Place', '5th Place', 'Keempat', 'Kelima'])) {
            return 0;
        }
        return PAJSK_ACHIEVEMENT_MATRIX[$level][$rank] ?? 0;
    }

    function getEkstraKurikulumScore(array $ekData): int {
        $elementType = $ekData['ek_element_type'] ?? '';

        switch ($elementType) {
            case 'Anugerah Khas':
                $code = (string)($ekData['ek_anugerah_code'] ?? '');
                return pajskLookupCode(PAJSK_SPECIAL_AWARDS_MATRIX, $code) ?? 0;

            case 'NILAM':
                // Jadual 16 (books -> stars) and Jadual 17 (level + stars -> score)
                $peringkat = (string)($ekData['ek_nilam_peringkat'] ?? '');
                $books = (int)($ekData['ek_nilam_books'] ?? 0);

                $stars = 0;
                if ($books >= 600)     $stars = 5;
                elseif ($books >= 480) $stars = 4;
                elseif ($books >= 360) $stars = 3;
                elseif ($books >= 240) $stars = 2;
                elseif ($books >= 120) $stars = 1;
                if ($stars === 0) return 0;

                // National and State levels only apply to the 5-star award
                if (strpos($peringkat, 'National') !== false) return $stars === 5 ? 10 : 0;
                if (strpos($peringkat, 'State') !== false)    return $stars === 5 ? 9 : 0;
                if (strpos($peringkat, 'District') !== false || strpos($peringkat, 'Zone') !== false || strpos($peringkat, 'Division') !== false) {
                    return [5 => 8, 4 => 7, 3 => 6, 2 => 5, 1 => 4][$stars];
                }
                if (strpos($peringkat, 'School') !== false) {
                    return [5 => 7, 4 => 6, 3 => 5, 2 => 4, 1 => 3][$stars];
                }
                return 0;

            case 'TIMSS & PISA':
                $code = (string)($ekData['ek_timss_code'] ?? '');
                return pajskLookupCode(PAJSK_TIMSS_PISA_MATRIX, $code) ?? 0;

            case 'Tugas-Tugas Khas':
                $code = (string)($ekData['ek_task_code'] ?? '');
                return pajskLookupCode(PAJSK_SPECIAL_TASKS_MATRIX, $code) ?? 0;

            case 'Khidmat Masyarakat':
                // Jadual 15: every community-service element is worth 1 mark
                return 1;

            case 'School Role':
            case 'SERVICE':
                $roleCode = (string)($ekData['role_code'] ?? $ekData['description'] ?? '');
                return pajskLookupCode(PAJSK_EXTRACURRICULAR_SERVICE_MATRIX, $roleCode) ?? 0;

            default:
                return 0;
        }
    }

    function convertScore110To100(float $rawScore): float {
        if ($rawScore <= 0) return 0.00;
        if ($rawScore >= 110) return 100.00;
        return round(($rawScore / 110) * 100, 2);
    }

    function computeActivityScore(
        float $attendanceScore,
        float $jawatanScore,
        float $penglibatanScore,
        float $pencapaianScore,
        float $komitmenScore = 10,
        float $khidmatSumbanganScore = 10
    ): array {
        $rawTotal = $attendanceScore + $jawatanScore + $penglibatanScore + $pencapaianScore + $komitmenScore + $khidmatSumbanganScore;
        $rawTotal = min(110.0, max(0.0, $rawTotal));
        $score100 = convertScore110To100($rawTotal);

        return [
            'raw_total'  => $rawTotal,
            'score_100'  => $score100
        ];
    }

    /**
     * Final yearly PAJSK result (Jadual 20 of the guideline).
     * GPA  = average of the highest two activities + extra-curricular (max 100).
     * CGPA = Form 1: same as GPA. Later years: (previous year's CGPA + this year's GPA) / 2.
     * 10%  = 10% of the CGPA, to two decimals.
     */
    function calculateFinalPAJSK(array $activityScores100, float $extraCurricularScore, ?float $previousCgpa = null): array {
        rsort($activityScores100);
        $top2 = array_slice($activityScores100, 0, 2);

        $averageTop2 = count($top2) > 0 ? (array_sum($top2) / count($top2)) : 0.0;
        $gpa = min(100.0, round($averageTop2 + $extraCurricularScore, 2));

        $cgpa = ($previousCgpa === null) ? $gpa : round(($previousCgpa + $gpa) / 2, 2);

        $mark10Percent = round($cgpa * 0.10, 2);

        return [
            'gpa'             => $gpa,
            'cgpa'            => $cgpa,
            'mark_10_percent' => $mark10Percent
        ];
    }
}