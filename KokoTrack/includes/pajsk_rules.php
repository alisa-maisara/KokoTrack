<?php
/*
 * Shared PAJSK submission rules (includes/pajsk_rules.php)
 *
 * One place for the rules that several pages must agree on:
 *   1. Each co-curricular activity has a fixed maximum student capacity.
 *   2. A domain must be registered with a position before a form or attendance
 *      can be submitted for it (registration & position only use Pending / Approved).
 *   3. Commitment and Service Contribution can never add up to more than 10 marks each.
 */

const PAJSK_TEACHER_MARK_MAX      = 10.0; // Commitment (max 10) and Service Contribution (max 10)
const PAJSK_ACTIVITY_MAX_CAPACITY = 40;   // Fixed maximum student quota per co-curricular activity

const PAJSK_REJECTION_TYPES = [
    'activity_name'       => 'Activity / Event Name',
    'participation_level' => 'Involvement / Participation Level or Type',
    'achievement_level'   => 'Achievement Level or Rank',
    'certificate'         => 'Certificate / Proof File',
    'other'               => 'Other / General Correction'
];

function pajskRejectionTypeLabel(?string $type): string
{
    $key = trim((string)$type);
    if ($key === '') {
        return '';
    }
    return PAJSK_REJECTION_TYPES[$key] ?? $key;
}

function pajskCertUrl(string $certName, string $defaultDir = 'uploads/certificates/'): string
{
    $clean = ltrim(str_replace('\\', '/', trim($certName)), '/');
    if ($clean === '') {
        return '';
    }
    if (strpos($clean, 'uploads/certificates/') === 0) {
        return $clean;
    }
    if (strpos($clean, '/') !== false) {
        return $clean;
    }
    return rtrim($defaultDir, '/') . '/' . basename($clean);
}

function pajskFormatFormLevel(?string $formLevel): string
{
    $val = trim((string)$formLevel);
    if ($val === '' || strcasecmp($val, 'N/A') === 0) {
        return 'N/A';
    }
    if (stripos($val, 'form') === 0 || stripos($val, 'tingkatan') === 0) {
        return $val;
    }
    return 'Form ' . $val;
}

/**
 * Why a domain cannot take a form or attendance yet, or null when it can.
 * $cocu is the COCURRICULUM row of that domain for the year (or null when not registered).
 */
function pajskDomainBlockReason(?array $cocu, string $domainLabel): ?string
{
    if (!$cocu) {
        return "{$domainLabel} is not registered yet.";
    }
    if (trim((string)($cocu['position_title'] ?? '')) === '') {
        return "No position is registered for {$domainLabel} yet.";
    }
    return null;
}

/** SQL (for a COCURRICULUM alias) that keeps only domains with an approved registration and a registered position. */
function pajskUsableDomainSql(string $alias = 'co'): string
{
    return "{$alias}.verification_status = 'Approved'
            AND TRIM(COALESCE({$alias}.position_title, '')) <> ''";
}

/**
 * Throws when the chosen commitment aspects or service items add up to more than 10 marks each.
 * Scores come from the matrices (never from the browser).
 *
 * @param string[] $commitments  keys of PAJSK_COMMITMENT_MATRIX
 * @param string[] $services     keys of PAJSK_SERVICE_CONTRIBUTION_MATRIX
 */
function pajskAssertTeacherMarksWithinMax(array $commitments, array $services): void
{
    $commitTotal = 0.0;
    foreach ($commitments as $aspect) {
        $commitTotal += (float)(PAJSK_COMMITMENT_MATRIX[$aspect] ?? 0);
    }
    if ($commitTotal > PAJSK_TEACHER_MARK_MAX) {
        throw new RuntimeException(
            "The selected commitment aspects add up to " . rtrim(rtrim(number_format($commitTotal, 2), '0'), '.')
            . " marks. Commitment cannot be more than " . (int)PAJSK_TEACHER_MARK_MAX . ". Please remove one."
        );
    }

    $serviceTotal = 0.0;
    foreach ($services as $item) {
        $serviceTotal += (float)getServiceContributionScore($item);
    }
    if ($serviceTotal > PAJSK_TEACHER_MARK_MAX) {
        throw new RuntimeException(
            "The selected service contribution items add up to " . rtrim(rtrim(number_format($serviceTotal, 2), '0'), '.')
            . " marks. Service Contribution cannot be more than " . (int)PAJSK_TEACHER_MARK_MAX . ". Please remove one."
        );
    }
}