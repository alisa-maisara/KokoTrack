<?php

require_once __DIR__ . '/pajsk_rules.php'; // registration / position rules shared with the other pages

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

        /*
        |--------------------------------------------------------------------------
        | Get submitted records
        |--------------------------------------------------------------------------
        */
        $records = $_POST['records'] ?? [];

        if (empty($records) || !is_array($records)) {
            throw new Exception("Please add at least one activity record to submit.");
        }

        /*
        |--------------------------------------------------------------------------
        | Start transaction
        |--------------------------------------------------------------------------
        */
        $conn->begin_transaction();
        $today = date('Y-m-d');

        /*
        |--------------------------------------------------------------------------
        | Lookup Map for Anugerah Khas
        |--------------------------------------------------------------------------
        */
        $anugerahCodeMap = [
            'ARP_EMAS'      => ['level' => 'National / Kebangsaan', 'rank' => 'Anugerah Remaja Perdana - Emas', 'score' => 10.00],
            'ARP_PERAK'     => ['level' => 'National / Kebangsaan', 'rank' => 'Anugerah Remaja Perdana - Perak', 'score' => 7.00],
            'ARP_GANGSA'    => ['level' => 'National / Kebangsaan', 'rank' => 'Anugerah Remaja Perdana - Gangsa', 'score' => 5.00],
            'MFLS_T3'       => ['level' => 'National / Kebangsaan', 'rank' => 'Malaysian Future Leaders School T3', 'score' => 7.00],
            'MFLS_T2'       => ['level' => 'National / Kebangsaan', 'rank' => 'Malaysian Future Leaders School T2', 'score' => 4.00],
            'RAJA_PENGAKAP' => ['level' => 'National / Kebangsaan', 'rank' => 'Raja Pengakap', 'score' => 10.00],
            'PPR'           => ['level' => 'National / Kebangsaan', 'rank' => 'Pandu Puteri Raja', 'score' => 10.00],
            'AK_KEBANGSAAN' => ['level' => 'National / Kebangsaan', 'rank' => 'Anugerah Khas Kebangsaan', 'score' => 10.00],
            'AK_NEGERI'     => ['level' => 'State / Negeri', 'rank' => 'Anugerah Khas Negeri', 'score' => 8.00],
            'AK_DAERAH'     => ['level' => 'District / Daerah', 'rank' => 'Anugerah Khas Daerah', 'score' => 6.00],
            'AK_SEKOLAH'    => ['level' => 'School / Sekolah', 'rank' => 'Anugerah Khas Sekolah', 'score' => 4.00]
        ];

        /*
        |--------------------------------------------------------------------------
        | Process every submitted record
        |--------------------------------------------------------------------------
        */
        foreach ($records as $index => $rec) {
            if (!is_array($rec)) {
                continue;
            }

            $recordNumber = $index + 1;
            $category = trim($rec['category'] ?? '');

            if ($category === '') {
                throw new Exception("Record #{$recordNumber}: Please select a category.");
            }

            /*
            |--------------------------------------------------------------------------
            | Certificate file validation (required for every record)
            |--------------------------------------------------------------------------
            */
            $certificateKey = "cert_" . $index;
            $hasCertificate = (
                isset($_FILES[$certificateKey]) &&
                isset($_FILES[$certificateKey]['error']) &&
                $_FILES[$certificateKey]['error'] !== UPLOAD_ERR_NO_FILE
            );

            if (!$hasCertificate) {
                throw new Exception("Record #{$recordNumber}: A certificate or proof file must be uploaded.");
            }
            if ($_FILES[$certificateKey]['error'] !== UPLOAD_ERR_OK) {
                throw new Exception("Record #{$recordNumber}: The certificate could not be uploaded (maximum 5MB). Please try again.");
            }

            /*
            |--------------------------------------------------------------------------
            | EXTRA-CURRICULAR
            |--------------------------------------------------------------------------
            */
            if ($category === 'Extra-Curricular') {
                $elementType = trim($rec['ek_element_type'] ?? '');

                if ($elementType === '') {
                    throw new Exception("Record #{$recordNumber}: Please select an Extra-Curricular element.");
                }

                if ($elementType === 'Perkhidmatan') {
                    throw new Exception("Record #{$recordNumber}: Perkhidmatan position must be registered through the Student Registration page.");
                }

                $extraLevel       = null;
                $extraRank        = null;
                $extraDescription = '';
                $extraScore       = 0.00;

                if ($elementType === 'Anugerah Khas') {
                    $awardCode = trim($rec['ek_anugerah_code'] ?? '');
                    if ($awardCode === '') {
                        throw new Exception("Record #{$recordNumber}: Please select the Anugerah Khas.");
                    }

                    if (isset($anugerahCodeMap[$awardCode])) {
                        $extraLevel = $anugerahCodeMap[$awardCode]['level'];
                        $extraRank  = $anugerahCodeMap[$awardCode]['rank'];
                        $extraScore = $anugerahCodeMap[$awardCode]['score'];
                    } else {
                        $extraLevel = trim($rec['ek_level'] ?? '') !== '' ? trim($rec['ek_level']) : 'N/A';
                        $extraRank  = $awardCode;
                        $extraScore = (float)getEkstraKurikulumScore([
                            'ek_element_type'  => 'Anugerah Khas',
                            'ek_anugerah_code' => $awardCode
                        ]);
                    }
                    $extraDescription = $extraRank;

                } elseif ($elementType === 'Khidmat Masyarakat') {
                    $serviceType        = trim($rec['ek_service_type_name'] ?? '');
                    $serviceDescription = trim($rec['ek_service_desc'] ?? '');

                    if ($serviceType === '') {
                        throw new Exception("Record #{$recordNumber}: Please enter the service type.");
                    }

                    $extraLevel       = 'Community';
                    $extraRank        = $serviceType;
                    $extraDescription = $serviceType . ($serviceDescription !== '' ? " - " . $serviceDescription : '');
                    $extraScore       = (float)getEkstraKurikulumScore(['ek_element_type' => 'Khidmat Masyarakat']);

                } elseif ($elementType === 'NILAM') {
                    $nilamLevel = trim($rec['ek_nilam_peringkat'] ?? '');
                    $nilamStar  = trim($rec['ek_nilam_star'] ?? '');
                    $nilamBooksRaw = trim($rec['ek_nilam_books'] ?? '');

                    if ($nilamBooksRaw === '' || !ctype_digit($nilamBooksRaw)) {
                        throw new Exception("Record #{$recordNumber}: Please enter a valid number of NILAM books.");
                    }

                    $nilamBooks       = (int)$nilamBooksRaw;
                    $extraLevel       = $nilamLevel !== '' ? $nilamLevel : 'School';
                    $extraRank        = "{$nilamStar} Star";
                    $extraDescription = "Level: {$extraLevel}; Star: {$nilamStar}; Books: {$nilamBooks}";

                    $extraScore = (float)getEkstraKurikulumScore([
                        'ek_element_type'    => 'NILAM',
                        'ek_nilam_peringkat' => $extraLevel,
                        'ek_nilam_books'     => $nilamBooks
                    ]);

                } elseif ($elementType === 'TIMSS & PISA') {
                    $timssCode = trim($rec['ek_timss_code'] ?? '');
                    if ($timssCode === '') {
                        throw new Exception("Record #{$recordNumber}: Please select the TIMSS / PISA result.");
                    }

                    $extraLevel       = ($timssCode === 'National Level') ? 'National' : 'International';
                    $extraRank        = $timssCode;
                    $extraDescription = $timssCode;
                    $extraScore       = (float)getEkstraKurikulumScore([
                        'ek_element_type' => 'TIMSS & PISA',
                        'ek_timss_code'   => $timssCode
                    ]);

                } elseif ($elementType === 'Tugas-Tugas Khas') {
                    $taskCode = trim($rec['ek_task_code'] ?? '');
                    if ($taskCode === '') {
                        throw new Exception("Record #{$recordNumber}: Please select the special task.");
                    }

                    $extraLevel       = 'School';
                    $extraRank        = $taskCode;
                    $extraDescription = $taskCode;
                    $extraScore       = (float)getEkstraKurikulumScore([
                        'ek_element_type' => 'Tugas-Tugas Khas',
                        'ek_task_code'    => $taskCode
                    ]);

                } else {
                    throw new Exception("Record #{$recordNumber}: Invalid Extra-Curricular element selected.");
                }

                $stmtExtra = $conn->prepare("
                    INSERT INTO EXTRACURRICULUM
                    (
                        matrix_number,
                        academic_year,
                        element_type,
                        extra_level,
                        extra_rank,
                        description,
                        extra_score,
                        verification_status
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'Pending')
                ");
                $stmtExtra->bind_param(
                    "sissssd",
                    $matrixNumber,
                    $academicYear,
                    $elementType,
                    $extraLevel,
                    $extraRank,
                    $extraDescription,
                    $extraScore
                );
                $stmtExtra->execute();
                $extraId = (int)$conn->insert_id;
                $stmtExtra->close();

                $uploadedCertPath = uploadCertificateIndexed(
                    $certificateKey,
                    $matrixNumber,
                    $extraDescription ?: $elementType
                );

                if (!$uploadedCertPath) {
                    throw new Exception("Record #{$recordNumber}: Certificate upload failed.");
                }

                $stmtCert = $conn->prepare("
                    INSERT INTO CERTIFICATE
                    (
                        extra_score_id,
                        uploaded_by,
                        uploaded_date,
                        cert_name,
                        verification_status
                    )
                    VALUES (?, ?, ?, ?, 'Pending')
                ");
                $stmtCert->bind_param(
                    "isss",
                    $extraId,
                    $matrixNumber,
                    $today,
                    $uploadedCertPath
                );
                $stmtCert->execute();
                $stmtCert->close();

                continue;
            }

            /*
            |--------------------------------------------------------------------------
            | CO-CURRICULAR DOMAINS (Club, Uniform Body, Sport)
            |--------------------------------------------------------------------------
            */
            if (!isset($assigned[$category]) || !$assigned[$category]) {
                throw new Exception(
                    "Record #{$recordNumber}: No {$category} activity is assigned to your profile for academic year {$academicYear}."
                );
            }

            $blockReason = pajskDomainBlockReason(
                is_array($assigned[$category]) ? $assigned[$category] : null,
                $category
            );
            if ($blockReason !== null) {
                throw new Exception(
                    "Record #{$recordNumber}: {$blockReason} A form cannot be submitted for this domain."
                );
            }

            $cocuId = null;
            if (!empty($rec['cocurriculum_id'])) {
                $cocuId = intval($rec['cocurriculum_id']);
            } elseif (is_array($assigned[$category])) {
                $cocuId = intval($assigned[$category]['cocurriculum_id'] ?? $assigned[$category]['id'] ?? 0);
            }

            if (!$cocuId) {
                $stmtFindCocu = $conn->prepare("
                    SELECT cocurriculum_id
                    FROM COCURRICULUM
                    WHERE matrix_number = ? AND academic_year = ? AND category = ?
                    LIMIT 1
                ");
                $stmtFindCocu->bind_param("sis", $matrixNumber, $academicYear, $category);
                $stmtFindCocu->execute();
                $rowCocu = $stmtFindCocu->get_result()->fetch_assoc();
                $stmtFindCocu->close();

                if ($rowCocu) {
                    $cocuId = intval($rowCocu['cocurriculum_id']);
                }
            }

            if (!$cocuId) {
                throw new Exception(
                    "Record #{$recordNumber}: Could not find a registered co-curriculum activity ID for category {$category}."
                );
            }

            $eventActivityName = trim($rec['event_activity_name'] ?? '');
            if ($eventActivityName === '') {
                throw new Exception("Record #{$recordNumber}: Please enter the Event / Activity Name.");
            }

            $invLevel = trim($rec['involvement_level'] ?? '');
            $invType  = trim($rec['involvement_type'] ?? '');
            if ($invLevel === '' || $invType === '') {
                throw new Exception("Record #{$recordNumber}: Involvement Level and Involvement Type are required.");
            }

            $invScore = (float)getParticipationScore($invLevel, $invType);

            $stmtPart = $conn->prepare("
                INSERT INTO PARTICIPATION
                (
                    cocurriculum_id,
                    activity_name,
                    participation_date,
                    participation_level,
                    participation_type,
                    participation_score,
                    verification_status
                )
                VALUES (?, ?, CURDATE(), ?, ?, ?, 'Pending')
            ");
            $stmtPart->bind_param(
                "isssd",
                $cocuId,
                $eventActivityName,
                $invLevel,
                $invType,
                $invScore
            );
            $stmtPart->execute();
            $partId = (int)$conn->insert_id;
            $stmtPart->close();

            $uploadedCertPath = uploadCertificateIndexed(
                $certificateKey,
                $matrixNumber,
                $eventActivityName
            );

            if (!$uploadedCertPath) {
                throw new Exception("Record #{$recordNumber}: Certificate upload failed.");
            }

            $stmtCert = $conn->prepare("
                INSERT INTO CERTIFICATE
                (cocu_id, participation_id, uploaded_by, uploaded_date, cert_name, verification_status)
                VALUES (?, ?, ?, ?, ?, 'Pending')
            ");
            $stmtCert->bind_param(
                "iisss",
                $cocuId,
                $partId,
                $matrixNumber,
                $today,
                $uploadedCertPath
            );
            $stmtCert->execute();
            $stmtCert->close();

            $achievementRank = trim($rec['achievement_rank'] ?? '');
            $format = ucfirst(strtolower(trim($rec['kategori_penyerahan'] ?? 'individual')));

            if ($achievementRank !== '') {
                $achLevel = $invLevel;
                $achRank  = $achievementRank;

                if ($format === 'Group' && in_array($achRank, ['4th Place', '5th Place'], true)) {
                    throw new Exception(
                        "Record #{$recordNumber}: 4th and 5th Place are not applicable to Group / Team events."
                    );
                }

                if ($achLevel === 'Division') {
                    $achLevel = 'District/Zone';
                }

                $achScore = (float)getAchievementScore($achLevel, $achRank, strtolower($format));

                $stmtAch = $conn->prepare("
                    INSERT INTO ACHIEVEMENT
                    (
                        cocurriculum_id,
                        participation_id,
                        participation_level,
                        participation_rank,
                        participation_score,
                        verification_status
                    )
                    VALUES (?, ?, ?, ?, ?, 'Pending')
                ");
                $stmtAch->bind_param(
                    "iissd",
                    $cocuId,
                    $partId,
                    $achLevel,
                    $achRank,
                    $achScore
                );
                $stmtAch->execute();
                $stmtAch->close();
            }
        }

        $conn->commit();

        $_SESSION['flash_message'] = "All activity records submitted successfully! Pending teacher verification.";
        $_SESSION['flash_type'] = "success";

        header("Location: student-form.php?year=" . urlencode($academicYear));
        exit;

    } catch (Throwable $e) {
        try {
            $conn->rollback();
        } catch (Throwable $rollbackError) {
            // Ignore rollback error
        }

        $_SESSION['flash_message'] = "Batch submission error: " . $e->getMessage();
        $_SESSION['flash_type'] = "error";

        $redirectYear = isset($academicYear) ? urlencode($academicYear) : date('Y');
        header("Location: student-form.php?year=" . $redirectYear);
        exit;
    }
}