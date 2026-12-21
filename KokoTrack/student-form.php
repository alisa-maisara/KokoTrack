<?php
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once 'db_conn.php';
require_once 'config/score_matrix.php';
require_once 'includes/student_data.php';

$currentPage = basename($_SERVER['PHP_SELF']);
$pageTitle = 'PAJSK FORM';

// Retrieve flash message from session, then immediately clear it
$message = $_SESSION['flash_message'] ?? '';
$messageType = $_SESSION['flash_type'] ?? '';

unset($_SESSION['flash_message'], $_SESSION['flash_type']);

require_once 'includes/pajsk_rules.php';
require_once 'includes/submit_pajsk.php';

// The form opens only when all 3 domains are registered with a position
$domainLabels = ['Club' => 'Club & Society', 'Uniform Body' => 'Uniformed Body', 'Sport' => 'Sports & Games'];
$blockReasons = [];
foreach ($domainLabels as $catKey => $catLabel) {
    $why = pajskDomainBlockReason(is_array($assigned[$catKey] ?? null) ? $assigned[$catKey] : null, $catLabel);
    if ($why !== null) {
        $blockReasons[] = $why;
    }
}
$formLocked = !empty($blockReasons);

function uploadCertificateIndexed(string $fileKey, string $matrixNumber, string $label = ''): string|false {
    if (!isset($_FILES[$fileKey]) || $_FILES[$fileKey]['error'] === UPLOAD_ERR_NO_FILE) {
        return false;
    }

    $file = $_FILES[$fileKey];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return false;
    }

    $allowedExtensions = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
    $fileName = basename($file['name']);
    $fileExt = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

    if (!in_array($fileExt, $allowedExtensions, true)) {
        throw new Exception("Invalid file type for certificate. Allowed types: PDF, JPG, JPEG, PNG, WEBP.");
    }

    $maxFileSize = 5 * 1024 * 1024; // 5MB limit
    if ($file['size'] > $maxFileSize) {
        throw new Exception("Certificate file size exceeds the 5MB limit.");
    }

    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? finfo_file($finfo, $file['tmp_name']) : '';
        if ($finfo) {
            finfo_close($finfo);
        }
        $allowedMimes = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];
        if ($mime !== '' && !in_array($mime, $allowedMimes, true)) {
            throw new Exception("Invalid certificate file format.");
        }
    }

    $uploadDir = 'uploads/certificates/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $safeMatrix = preg_replace('/[^a-zA-Z0-9_-]/', '_', $matrixNumber);
    $newFileName = $safeMatrix . '_' . time() . '_' . mt_rand(1000, 9999) . '.' . $fileExt;
    $destination = $uploadDir . $newFileName;

    if (move_uploaded_file($file['tmp_name'], $destination)) {
        return $destination;
    }

    return false;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KokoTrack - PAJSK Record Submission</title>
    <link rel="stylesheet" href="css/student-form.css">
    <link rel="stylesheet" href="css/layout.css">
    <link rel="stylesheet" href="css/ui.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
</head>
<body>

    <div class="dashboard-layout">

        <!-- SIDEBAR -->
        <?php include 'includes/sidebar.php'; ?>

        <!-- MAIN CONTENT -->
        <main class="main-content" id="mainContent">

            <!-- TOPBAR -->
            <?php include 'includes/topbar.php'; ?>
            
            <div class="form-content">

                <!-- PAGE HEADING -->
                <div class="page-heading">
                    <div>
                        <h1>Activity Records</h1>
                        <p>Record your co-curricular activities and achievements by category. / Rekod aktiviti dan pencapaian kokurikulum.</p>
                    </div>
                </div>

                <?php if (!empty($message)): ?>
                    <div class="alert-box alert-<?= htmlspecialchars($messageType) ?>">
                        <?= htmlspecialchars($message) ?>
                    </div>
                <?php endif; ?>

                <div class="container">

                <!-- FULL ACCESS (UNLOCKED AS LONG AS ALL 3 DOMAINS ARE REGISTERED) -->
                <?php if ($formLocked): ?>
                    <div class="empty-panel">
                        <i class="fa-solid fa-lock"></i>
                        <h3>Activity form is locked</h3>
                        <p>You can only submit activity records once all 3 domains are registered with a position.</p>
                        <ul style="text-align:left; display:inline-block; margin:10px 0 16px;">
                            <?php foreach ($blockReasons as $why): ?>
                                <li><?= htmlspecialchars($why) ?></li>
                            <?php endforeach; ?>
                        </ul>
                        <br>
                        <a href="student-register.php?year=<?= urlencode($academicYear) ?>" class="submit-button">Go to Registration</a>
                    </div>

                <?php else: ?>

                    <!-- NOTES -->
                    <details class="notes-panel" open>
                        <summary><i class="fa-regular fa-circle-question"></i> Before you start / Sebelum bermula</summary>
                        <ul>
                            <li>Use <strong>Add another activity</strong> to submit several records at once.</li>
                            <li><strong>Certificate / proof:</strong> a file is <strong>required for every record</strong>. A record without a file cannot be submitted.</li>
                            <li><strong>Individual vs group:</strong> 4th and 5th place apply to individual events only.</li>
                            <li><strong>Modular Mastery</strong> awards (Gold, Silver, Bronze in STEM or Arts programmes) are <strong>excluded</strong> from PAJSK achievement scores.</li>
                        </ul>
                    </details>

                    <!-- MAIN BATCH FORM -->
                    <form
                        id="pajskBatchForm"
                        method="POST"
                        action="student-form.php?year=<?= urlencode($academicYear) ?>"
                        enctype="multipart/form-data"
                    >

                        <div id="recordsContainer"></div>

                        <div class="form-actions">
                            <button type="button" class="btn-add-record" id="btnAddRecord">
                                <i class="fa-solid fa-plus"></i> Add another activity
                            </button>
                            <span class="record-count" id="recordCount"></span>
                            <button type="submit" class="submit-button" id="btnSubmitBatch">Submit all records</button>
                        </div>

                    </form>

                <?php endif; ?>

                </div>

                <footer class="footer">
                    © <?= date('Y') ?> KokoTrack | School Co-Curricular Management System
                </footer>
            </div> 
        </main>
    </div>

<script>
    /* =========================================================
       GLOBAL SPECIAL AWARD (ANUGERAH KHAS) 
       ========================================================= */
    function updateAnugerahRanks(index, category) {
        const rankGroup = document.getElementById(`ek-anugerah-rank-group-${index}`);
        const rankSelect = document.getElementById(`ek-anugerah-rank-${index}`);
        const card = document.querySelector(`[data-index="${index}"]`);
        const ekLevelInput = card ? card.querySelector(`.ek-level-hidden-${index}`) : null;

        if (!rankSelect || !rankGroup) return;

        rankSelect.innerHTML = '<option value="">-- Select Award Level / Rank --</option>';

        let options = [];

        switch(category) {
            case 'ARP':
                if (ekLevelInput) ekLevelInput.value = 'National';
                options = [
                    { value: 'National Youth Award - Gold', label: 'Gold / Emas' },
                    { value: 'National Youth Award - Silver', label: 'Silver / Perak' },
                    { value: 'National Youth Award - Bronze', label: 'Bronze / Gangsa' }
                ];
                break;

            case 'MFLS':
                if (ekLevelInput) ekLevelInput.value = 'National';
                options = [
                    { value: 'Malaysia Future Leaders School (MFLS) - Tier 3', label: 'Tier 3' },
                    { value: 'Malaysia Future Leaders School (MFLS) - Tier 2', label: 'Tier 2' }
                ];
                break;

            case 'UNIFORM':
                if (ekLevelInput) ekLevelInput.value = 'National';
                options = [
                    { value: "King's Scout", label: "King's Scout / Pengakap Raja" },
                    { value: "Queen's Guide", label: "Queen's Guide / Pandu Puteri Raja" },
                    { value: 'Puteri Az-Zahraa (PPIM)', label: 'Puteri Az-Zahraa - PPIM' },
                    { value: 'Grand Prior (SJAM)', label: 'Grand Prior - SJAM' }
                ];
                break;

            case 'SPECIAL_COCU':
                options = [
                    { value: 'Special Co-Curricular & Sports Award - National', level: 'National', label: 'National Level / Peringkat Kebangsaan' },
                    { value: 'Special Co-Curricular & Sports Award - State', level: 'State', label: 'State Level / Peringkat Negeri' },
                    { value: 'Special Co-Curricular & Sports Award - District', level: 'District/Zone', label: 'District/Zone Level / Peringkat Zon/Daerah/Bahagian' },
                    { value: 'Special Co-Curricular & Sports Award - School', level: 'School', label: 'School Level / Peringkat Sekolah' }
                ];
                break;

            case 'NON_MOE':
                if (ekLevelInput) ekLevelInput.value = 'International';
                options = [
                    { value: 'Non-MOE International Participation - Gold', label: 'Gold / Emas' },
                    { value: 'Non-MOE International Participation - Silver', label: 'Silver / Perak' },
                    { value: 'Non-MOE International Participation - Bronze', label: 'Bronze / Gangsa' }
                ];
                break;

            case 'OTHER_REC':
                options = [
                    { value: 'Equivalent Special Recognition - National', level: 'National', label: 'National Level / Peringkat Kebangsaan' },
                    { value: 'Equivalent Special Recognition - State', level: 'State', label: 'State Level / Peringkat Negeri' },
                    { value: 'Equivalent Special Recognition - District', level: 'District/Zone', label: 'District/Zone Level / Peringkat Zon/Daerah/Bahagian' }
                ];
                break;

            case 'TOP_SPORTS':
                if (ekLevelInput) ekLevelInput.value = 'International';
                options = [
                    { value: 'Olympic / Commonwealth / Asian / SEA Games', label: 'Olympic / Commonwealth / Asian / SEA Games' }
                ];
                break;

            default:
                rankGroup.style.display = 'none';
                return;
        }

        options.forEach(opt => {
            const el = document.createElement('option');
            el.value = opt.value;
            el.textContent = opt.label;
            if (opt.level) {
                el.dataset.level = opt.level;
            }
            rankSelect.appendChild(el);
        });

        rankSelect.onchange = function() {
            const selectedOpt = this.options[this.selectedIndex];
            if (selectedOpt && selectedOpt.dataset.level && ekLevelInput) {
                ekLevelInput.value = selectedOpt.dataset.level;
            }
        };

        rankGroup.style.display = 'block';
    }

    /* =========================================================
       SIDEBAR TOGGLE
       ========================================================= */
    const menuButton = document.getElementById("menuButton");
    const sidebar = document.getElementById("sidebar");
    const mainContent = document.getElementById("mainContent");

    if (menuButton) {
        menuButton.addEventListener("click", function () {
            sidebar.classList.toggle("collapsed");
            mainContent.classList.toggle("expanded");
        });
    }

    /* =========================================================
       PHP DATA
       ========================================================= */
    const assignedActivities = <?= json_encode($assigned) ?>;

    let recordCounter = 0;

    const container = document.getElementById("recordsContainer");
    const btnAddRecord = document.getElementById("btnAddRecord");

    if (container && btnAddRecord) {

        /* =========================================================
           TOGGLE EXTRA-CURRICULAR SUB-SECTIONS
           ========================================================= */
        function toggleExtraSubSections(index, selectedValue) {
            const card = container.querySelector(`[data-index="${index}"]`);
            if (!card) return;

            card.querySelectorAll('.ek-section').forEach(el => {
                el.style.display = 'none';
            });

            if (selectedValue === 'Anugerah Khas') {
                const sec = card.querySelector(`.ek-sub-anugerah-${index}`);
                if (sec) sec.style.display = 'block';
            } else if (selectedValue === 'NILAM') {
                const sec = card.querySelector(`.ek-sub-nilam-${index}`);
                if (sec) sec.style.display = 'block';
            } else if (selectedValue === 'TIMSS & PISA') {
                const sec = card.querySelector(`.ek-sub-timss-${index}`);
                if (sec) sec.style.display = 'block';
            } else if (selectedValue === 'Tugas-Tugas Khas') {
                const sec = card.querySelector(`.ek-sub-task-${index}`);
                if (sec) sec.style.display = 'block';
            }
        }

        /* =========================================================
           CREATE RECORD CARD
           ========================================================= */
        function updateRecordCount() {
            const n = container.querySelectorAll('.record-card').length;
            const el = document.getElementById('recordCount');
            if (el) el.textContent = n + (n === 1 ? ' activity record' : ' activity records');
        }

        function createRecordCard(index) {
            const card = document.createElement("div");
            card.className = "record-card";
            card.dataset.index = index;

            card.innerHTML = `
                <div class="record-card-header">
                    <div class="record-card-title">
                        <span class="record-number"></span>
                        Activity record
                        <span class="record-domain-badge"></span>
                    </div>
                    <button type="button" class="btn-remove-card" onclick="removeRecordCard(${index})">
                        <i class="fa-regular fa-trash-can"></i> Remove
                    </button>
                </div>

                <!-- HIDDEN COCURRICULUM ID INPUT -->
                <input type="hidden" name="records[${index}][cocurriculum_id]" class="cocurriculum-id-hidden">

                <!-- DOMAIN SELECTION -->
                <div class="form-section">
                    <div class="section-head">
                        <h3>Domain</h3>
                        <p>Choose which co-curricular domain this record belongs to.</p>
                    </div>
                    <div class="form-row">
                        <div class="form-group full-width">
                            <label>Domain category / Kategori domain</label>
                            <select name="records[${index}][category]" class="form-control category-select">
                                <option value="Club">Club & Society (RUMUS1 - KP)</option>
                                <option value="Uniform Body">Uniformed Body (RUMUS2 - PBB)</option>
                                <option value="Sport">Sports & Games (RUMUS3 - SP)</option>
                                <option value="Extra-Curricular">Extra-Curricular (RUMUS4 - EK)</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- STANDARD DOMAIN CONTAINER -->
                <div class="standard-container-${index}" style="display:block;">
                    <div class="form-section">
                        <div class="section-head">
                            <h3>Activity details</h3>
                            <p>Name the event or programme you took part in.</p>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Assigned activity / Aktiviti didaftarkan</label>
                                <input type="text" class="form-control assigned-activity-name" readonly>
                            </div>
                            <div class="form-group">
                                <label>Event name / Nama program *</label>
                                <input type="text" name="records[${index}][event_activity_name]" class="form-control event-activity-name" placeholder="e.g. MSSD Chess Championship 2026">
                            </div>
                        </div>
                    </div>

                    <!-- INVOLVEMENT LEVEL RECORD -->
                    <div class="form-section">
                        <div class="section-head">
                            <h3>Involvement level / Peringkat penglibatan *</h3>
                            <p>Click one box: the level of the event and your involvement (I, II or III).</p>
                        </div>
                        <div class="table-container">
                            <table class="pajsk-table involvement-table">
                                <thead>
                                    <tr>
                                        <th>LEVEL <small>Peringkat</small></th>
                                        <th>INVOLVEMENT I <small>Penglibatan I</small></th>
                                        <th>INVOLVEMENT II <small>Penglibatan II</small></th>
                                        <th>INVOLVEMENT III <small>Penglibatan III</small></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td><strong>International</strong> <small>Antarabangsa</small></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][involvement_level]" value="International" class="table-checkbox involvement-level-radio" data-type="I"></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][involvement_level]" value="International" class="table-checkbox involvement-level-radio" data-type="II"></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][involvement_level]" value="International" class="table-checkbox involvement-level-radio" data-type="III"></td>
                                    </tr>
                                    <tr>
                                        <td><strong>National</strong> <small>Kebangsaan</small></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][involvement_level]" value="National" class="table-checkbox involvement-level-radio" data-type="I"></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][involvement_level]" value="National" class="table-checkbox involvement-level-radio" data-type="II"></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][involvement_level]" value="National" class="table-checkbox involvement-level-radio" data-type="III"></td>
                                    </tr>
                                    <tr>
                                        <td><strong>State</strong> <small>Negeri</small></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][involvement_level]" value="State" class="table-checkbox involvement-level-radio" data-type="I"></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][involvement_level]" value="State" class="table-checkbox involvement-level-radio" data-type="II"></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][involvement_level]" value="State" class="table-checkbox involvement-level-radio" data-type="III"></td>
                                    </tr>
                                    <tr>
                                        <td><strong>Division</strong> <small>Bahagian (Sabah/Sarawak)</small></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][involvement_level]" value="Division" class="table-checkbox involvement-level-radio" data-type="I"></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][involvement_level]" value="Division" class="table-checkbox involvement-level-radio" data-type="II"></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][involvement_level]" value="Division" class="table-checkbox involvement-level-radio" data-type="III"></td>
                                    </tr>
                                    <tr>
                                        <td><strong>District / Zone</strong> <small>Daerah / Zon</small></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][involvement_level]" value="District/Zone" class="table-checkbox involvement-level-radio" data-type="I"></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][involvement_level]" value="District/Zone" class="table-checkbox involvement-level-radio" data-type="II"></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][involvement_level]" value="District/Zone" class="table-checkbox involvement-level-radio" data-type="III"></td>
                                    </tr>
                                    <tr>
                                        <td><strong>School</strong> <small>Sekolah</small></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][involvement_level]" value="School" class="table-checkbox involvement-level-radio" data-type="I"></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][involvement_level]" value="School" class="table-checkbox involvement-level-radio" data-type="II"></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][involvement_level]" value="School" class="table-checkbox involvement-level-radio" data-type="III"></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <input type="hidden" name="records[${index}][involvement_type]" class="involvement-type-hidden" value="I">
                    </div>

                    <!-- EVENT FORMAT -->
                    <div class="form-section">
                        <div class="section-head">
                            <h3>Event format / Kategori format</h3>
                            <p>Group events do not have 4th and 5th place.</p>
                        </div>
                        <div class="radio-cell-group">
                            <label class="radio-cell">
                                <input type="radio" name="records[${index}][kategori_penyerahan]" value="individual" class="event-format-radio" checked>
                                <span class="radio-cell-label">Individual<br><small>Individu</small></span>
                            </label>
                            <label class="radio-cell">
                                <input type="radio" name="records[${index}][kategori_penyerahan]" value="group" class="event-format-radio">
                                <span class="radio-cell-label">Group / Team<br><small>Berpasukan / Kumpulan</small></span>
                            </label>
                        </div>
                    </div>

                    <!-- ACHIEVEMENT LEVEL RECORD -->
                    <div class="form-section">
                        <div class="section-head">
                            <h3>Achievement / Pencapaian <span class="optional-tag">Optional</span></h3>
                            <p>Click the box for your result. Click it again to clear.</p>
                        </div>
                        <div class="table-container">
                            <table class="pajsk-table achievement-table">
                                <thead>
                                    <tr>
                                        <th>LEVEL <small>Peringkat</small></th>
                                        <th>1st Place <small>Johan</small></th>
                                        <th>2nd Place <small>Naib Johan</small></th>
                                        <th>3rd Place <small>Ketiga</small></th>
                                        <th class="individual-only-column">4th Place <small>Keempat</small></th>
                                        <th class="individual-only-column">5th Place <small>Kelima</small></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td><strong>International</strong> <small>Antarabangsa</small></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][achievement_selection]" value="International|1st Place" class="table-checkbox achievement-radio" data-level="International" data-rank="1st Place"></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][achievement_selection]" value="International|2nd Place" class="table-checkbox achievement-radio" data-level="International" data-rank="2nd Place"></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][achievement_selection]" value="International|3rd Place" class="table-checkbox achievement-radio" data-level="International" data-rank="3rd Place"></td>
                                        <td class="col-level individual-only-column"><input type="radio" name="records[${index}][achievement_selection]" value="International|4th Place" class="table-checkbox achievement-radio rank-indiv-only" data-level="International" data-rank="4th Place"></td>
                                        <td class="col-level individual-only-column"><input type="radio" name="records[${index}][achievement_selection]" value="International|5th Place" class="table-checkbox achievement-radio rank-indiv-only" data-level="International" data-rank="5th Place"></td>
                                    </tr>
                                    <tr>
                                        <td><strong>National</strong> <small>Kebangsaan</small></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][achievement_selection]" value="National|1st Place" class="table-checkbox achievement-radio" data-level="National" data-rank="1st Place"></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][achievement_selection]" value="National|2nd Place" class="table-checkbox achievement-radio" data-level="National" data-rank="2nd Place"></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][achievement_selection]" value="National|3rd Place" class="table-checkbox achievement-radio" data-level="National" data-rank="3rd Place"></td>
                                        <td class="col-level individual-only-column"><input type="radio" name="records[${index}][achievement_selection]" value="National|4th Place" class="table-checkbox achievement-radio rank-indiv-only" data-level="National" data-rank="4th Place"></td>
                                        <td class="col-level individual-only-column"><input type="radio" name="records[${index}][achievement_selection]" value="National|5th Place" class="table-checkbox achievement-radio rank-indiv-only" data-level="National" data-rank="5th Place"></td>
                                    </tr>
                                    <tr>
                                        <td><strong>State</strong> <small>Negeri</small></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][achievement_selection]" value="State|1st Place" class="table-checkbox achievement-radio" data-level="State" data-rank="1st Place"></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][achievement_selection]" value="State|2nd Place" class="table-checkbox achievement-radio" data-level="State" data-rank="2nd Place"></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][achievement_selection]" value="State|3rd Place" class="table-checkbox achievement-radio" data-level="State" data-rank="3rd Place"></td>
                                        <td class="col-level individual-only-column"><input type="radio" name="records[${index}][achievement_selection]" value="State|4th Place" class="table-checkbox achievement-radio rank-indiv-only" data-level="State" data-rank="4th Place"></td>
                                        <td class="col-level individual-only-column"><input type="radio" name="records[${index}][achievement_selection]" value="State|5th Place" class="table-checkbox achievement-radio rank-indiv-only" data-level="State" data-rank="5th Place"></td>
                                    </tr>
                                    <tr>
                                        <td><strong>District / Zone</strong> <small>Daerah / Zon</small></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][achievement_selection]" value="District/Zone|1st Place" class="table-checkbox achievement-radio" data-level="District/Zone" data-rank="1st Place"></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][achievement_selection]" value="District/Zone|2nd Place" class="table-checkbox achievement-radio" data-level="District/Zone" data-rank="2nd Place"></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][achievement_selection]" value="District/Zone|3rd Place" class="table-checkbox achievement-radio" data-level="District/Zone" data-rank="3rd Place"></td>
                                        <td class="col-level individual-only-column"><input type="radio" name="records[${index}][achievement_selection]" value="District/Zone|4th Place" class="table-checkbox achievement-radio rank-indiv-only" data-level="District/Zone" data-rank="4th Place"></td>
                                        <td class="col-level individual-only-column"><input type="radio" name="records[${index}][achievement_selection]" value="District/Zone|5th Place" class="table-checkbox achievement-radio rank-indiv-only" data-level="District/Zone" data-rank="5th Place"></td>
                                    </tr>
                                    <tr>
                                        <td><strong>School</strong> <small>Sekolah</small></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][achievement_selection]" value="School|1st Place" class="table-checkbox achievement-radio" data-level="School" data-rank="1st Place"></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][achievement_selection]" value="School|2nd Place" class="table-checkbox achievement-radio" data-level="School" data-rank="2nd Place"></td>
                                        <td class="col-level"><input type="radio" name="records[${index}][achievement_selection]" value="School|3rd Place" class="table-checkbox achievement-radio" data-level="School" data-rank="3rd Place"></td>
                                        <td class="col-level individual-only-column"><input type="radio" name="records[${index}][achievement_selection]" value="School|4th Place" class="table-checkbox achievement-radio rank-indiv-only" data-level="School" data-rank="4th Place"></td>
                                        <td class="col-level individual-only-column"><input type="radio" name="records[${index}][achievement_selection]" value="School|5th Place" class="table-checkbox achievement-radio rank-indiv-only" data-level="School" data-rank="5th Place"></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <input type="hidden" name="records[${index}][achievement_level]" class="achievement-level-hidden" value="">
                        <input type="hidden" name="records[${index}][achievement_rank]" class="achievement-rank-hidden" value="">
                    </div>
                </div>

                <!-- EXTRA-CURRICULAR CONTAINER -->
                <div class="ek-container-${index} form-section" style="display:none;">
                    <div class="section-head">
                        <h3>Extra-curricular details</h3>
                        <p>Choose the category, then fill in the fields that appear.</p>
                    </div>
                    <input type="hidden" name="records[${index}][ek_level]" class="ek-level-hidden-${index}" value="N/A">
                    <div class="form-group full-width" style="margin-top:10px;">
                        <label>Extra-Curricular Category / Kategori Ekstra Kurikulum *</label>
                        <select name="records[${index}][ek_element_type]" class="form-control ek-type-select">
                            <option value="">-- Select Category / Pilih Kategori --</option>
                            <option value="Anugerah Khas">1. Special Awards / Anugerah Khas</option>
                            <option value="NILAM">2. NILAM Reading Program / Program NILAM</option>
                            <option value="TIMSS & PISA">3. TIMSS & PISA Test / Ujian TIMSS & PISA</option>
                            <option value="Tugas-Tugas Khas">4. Special Tasks / Tugas-Tugas Khas</option>
                        </select>
                    </div>

                    <!-- 1. ANUGERAH KHAS -->
                    <div class="ek-sub-anugerah-${index} ek-section" style="display:none;">
                        <div class="form-group full-width" style="margin-bottom: 12px;">
                            <label>Special Award Category / Kategori Anugerah Khas *</label>
                            <select name="records[${index}][ek_anugerah_category]" class="form-control" onchange="updateAnugerahRanks(${index}, this.value)">
                                <option value="">-- Select Special Award Category --</option>
                                <option value="ARP">1. National Youth Award / Anugerah Remaja Perdana (ARP) - KBS</option>
                                <option value="MFLS">2. Malaysia Future Leaders School (MFLS) Participant</option>
                                <option value="UNIFORM">3. King's Scout / Queen's Guide / Grand Prior / Puteri Az-Zahraa</option>
                                <option value="SPECIAL_COCU">4. Special Co-Curricular & Sports Award / Anugerah Khas Kokurikulum & Sukan</option>
                                <option value="NON_MOE">5. Non-MOE International Participation / Penyertaan Antarabangsa Bukan KPM</option>
                                <option value="OTHER_REC">6. Other Equivalent Special Recognition / Lain-lain Anugerah Khas Setara</option>
                                <option value="TOP_SPORTS">7. Highest Level Sports Participation / Penyertaan Sukan Peringkat Tertinggi</option>
                            </select>
                        </div>
                        <div class="form-group full-width" id="ek-anugerah-rank-group-${index}" style="display:none;">
                            <label>Award Title / Rank / Nama Anugerah *</label>
                            <select name="records[${index}][ek_anugerah_code]" class="form-control" id="ek-anugerah-rank-${index}">
                                <option value="">-- Select Level / Rank --</option>
                            </select>
                        </div>
                    </div>

                    <!-- 2. NILAM -->
                    <div class="ek-sub-nilam-${index} ek-section" style="display:none;">
                        <div class="form-group full-width">
                            <label>Involvement Level / Peringkat Pelibatan *</label>
                            <select name="records[${index}][ek_nilam_peringkat]" class="form-control">
                                <option value="">-- Select Level --</option>
                                <option value="National / Kebangsaan">National Level / Peringkat Kebangsaan</option>
                                <option value="State / Negeri">State Level / Peringkat Negeri</option>
                                <option value="District/Zone / Daerah/Zon">District/Zone Level / Peringkat Zon/Daerah/Bahagian</option>
                                <option value="School / Sekolah">School Level / Peringkat Sekolah</option>
                            </select>
                        </div>
                        <div class="form-group full-width" style="margin-top:10px;">
                            <label>NILAM Star Rating / Pengiktirafan Bintang NILAM *</label>
                            <select name="records[${index}][ek_nilam_star]" class="form-control">
                                <option value="">-- Select Star Rating --</option>
                                <option value="1">1 Star / 1 Bintang</option>
                                <option value="2">2 Stars / 2 Bintang</option>
                                <option value="3">3 Stars / 3 Bintang</option>
                                <option value="4">4 Stars / 4 Bintang</option>
                                <option value="5">5 Stars / 5 Bintang</option>
                            </select>
                        </div>
                        <div class="form-group full-width" style="margin-top:10px;">
                            <label>Number of Books Read / Bilangan Buku Dibaca *</label>
                            <input type="number" name="records[${index}][ek_nilam_books]" class="form-control" placeholder="e.g. 250" min="0" step="1">
                        </div>
                    </div>

                    <!-- 3. TIMSS & PISA -->
                    <div class="ek-sub-timss-${index} ek-section" style="display:none;">
                        <div class="form-group full-width">
                            <label>TIMSS & PISA Participation Level / Peringkat Penyertaan *</label>
                            <select name="records[${index}][ek_timss_code]" class="form-control">
                                <option value="">-- Select Level --</option>
                                <option value="International Level - Excellent / Antarabangsa (Cemerlang)">International Level Participation - Excellent / Antarabangsa (Cemerlang)</option>
                                <option value="International Level / Antarabangsa">International Level Participation / Peringkat Antarabangsa</option>
                                <option value="National Level / Kebangsaan">National Level Participation / Peringkat Kebangsaan</option>
                            </select>
                        </div>
                    </div>

                    <!-- 4. TUGAS-TUGAS KHAS -->
                    <div class="ek-sub-task-${index} ek-section" style="display:none;">
                        <div class="form-group full-width">
                            <label>Special Task / Tugas-Tugas Khas *</label>
                            <select name="records[${index}][ek_task_code]" class="form-control">
                                <option value="">-- Select Task --</option>
                                <option value="National Level Performance / Persembahan Peringkat Kebangsaan">Participant/Athlete - National Level Performance / Persembahan Peringkat Kebangsaan</option>
                                <option value="State Level Parade / Perbarisan Peringkat Negeri">Participant - State Level Parade / Perbarisan Peringkat Negeri</option>
                                <option value="Volunteer - Local International Event / Sukarelawan Acara Antarabangsa">Volunteer - Local International Event / Sukarelawan Acara Antarabangsa</option>
                                <option value="Audience/Supporters - Local International Event">Audience/Supporters - Local International Event / Penonton Acara Antarabangsa</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- CERTIFICATE UPLOAD -->
                <div class="form-section">
                    <div class="section-head">
                        <h3>Certificate / Sijil lampiran</h3>
                        <p>Required. PDF, JPG, PNG or WEBP, up to 5MB.</p>
                    </div>
                    <div class="cert-upload-card">
                        <input type="file" name="cert_${index}" accept=".pdf,.jpg,.jpeg,.png,.webp" class="cert-input-file" required>
                        <div class="cert-hint">Required for every record: upload your certificate or proof.</div>
                    </div>
                </div>
            `;

            container.appendChild(card);
            setupCardEvents(index);
            updateRecordCount();
        }

        /* =========================================================
           SETUP CARD EVENTS
           ========================================================= */
        function setupCardEvents(index) {
            const card = container.querySelector(`[data-index="${index}"]`);
            const catSelect = card.querySelector('.category-select');
            const stdContainer = card.querySelector(`.standard-container-${index}`);
            const ekContainer = card.querySelector(`.ek-container-${index}`);
            const assignedName = card.querySelector('.assigned-activity-name');
            const eventInput = card.querySelector('.event-activity-name');
            const hiddenCocuId = card.querySelector('.cocurriculum-id-hidden');

            const involvementRadios = card.querySelectorAll('.involvement-level-radio');
            const involvementTypeHidden = card.querySelector('.involvement-type-hidden');

            involvementRadios.forEach(function(radio) {
                radio.addEventListener('change', function() {
                    involvementTypeHidden.value = this.dataset.type;
                });
            });

            const achievementRadios = card.querySelectorAll('.achievement-radio');
            const achievementLevelHidden = card.querySelector('.achievement-level-hidden');
            const achievementRankHidden = card.querySelector('.achievement-rank-hidden');

            achievementRadios.forEach(function(radio) {
                radio.addEventListener('click', function() {
                    if (this.dataset.wasChecked === 'true') {
                        this.checked = false;
                        this.dataset.wasChecked = 'false';
                        achievementLevelHidden.value = '';
                        achievementRankHidden.value = '';
                    } else {
                        achievementRadios.forEach(r => r.dataset.wasChecked = 'false');
                        this.dataset.wasChecked = 'true';
                        achievementLevelHidden.value = this.dataset.level;
                        achievementRankHidden.value = this.dataset.rank;
                    }
                });
            });

            const formatRadios = card.querySelectorAll('.event-format-radio');
            const indivOnlyColumns = card.querySelectorAll('.individual-only-column');
            const indivOnlyInputs = card.querySelectorAll('.rank-indiv-only');

            function updateAchievementByFormat() {
                let selectedFormat = 'individual';
                formatRadios.forEach(function(radio) {
                    if (radio.checked) selectedFormat = radio.value;
                });

                indivOnlyColumns.forEach(column => {
                    column.style.display = (selectedFormat === 'group') ? 'none' : '';
                });

                indivOnlyInputs.forEach(input => {
                    if (selectedFormat === 'group') {
                        if (input.checked) {
                            input.checked = false;
                            achievementLevelHidden.value = '';
                            achievementRankHidden.value = '';
                        }
                        input.disabled = true;
                    } else {
                        input.disabled = false;
                    }
                });
            }

            formatRadios.forEach(radio => radio.addEventListener('change', updateAchievementByFormat));
            updateAchievementByFormat();

            function updateDomain() {
                const category = catSelect.value;
                if (category === 'Extra-Curricular') {
                    stdContainer.style.display = 'none';
                    ekContainer.style.display = 'block';
                    if (eventInput) eventInput.required = false;
                    if (hiddenCocuId) hiddenCocuId.value = '';
                } else {
                    stdContainer.style.display = 'block';
                    ekContainer.style.display = 'none';
                    if (eventInput) eventInput.required = true;
                    const current = assignedActivities[category];
                    if (current) {
                        assignedName.value = current.activity_name || "Not Assigned / Belum Didaftarkan";
                        if (hiddenCocuId) {
                            hiddenCocuId.value = current.cocurriculum_id || current.id || '';
                        }
                    } else {
                        assignedName.value = "Not Assigned / Belum Didaftarkan";
                        if (hiddenCocuId) hiddenCocuId.value = '';
                    }
                }
            }

            catSelect.addEventListener('change', updateDomain);
            updateDomain();

            const domainBadge = card.querySelector('.record-domain-badge');
            function updateBadge() {
                domainBadge.textContent = catSelect.options[catSelect.selectedIndex].text.split(' (')[0];
            }
            catSelect.addEventListener('change', updateBadge);
            updateBadge();

            function updateCertHint() {
                const top = ['1st Place', '2nd Place', '3rd Place'].includes(achievementRankHidden.value);
                card.classList.toggle('cert-required', top);
            }
            achievementRadios.forEach(r => r.addEventListener('click', () => setTimeout(updateCertHint, 0)));
            formatRadios.forEach(r => r.addEventListener('change', () => setTimeout(updateCertHint, 0)));

            const ekTypeSelect = card.querySelector('.ek-type-select');
            ekTypeSelect.addEventListener('change', function() {
                toggleExtraSubSections(index, this.value);
            });
        }

        window.removeRecordCard = function(index) {
            const cards = container.querySelectorAll('.record-card');
            if (cards.length <= 1) {
                alert("You must keep at least one activity record.");
                return;
            }
            const card = container.querySelector(`[data-index="${index}"]`);
            if (card) card.remove();
            updateRecordCount();
        };

        btnAddRecord.addEventListener('click', function() {
            createRecordCard(recordCounter++);
        });

        // Initialize First Card
        createRecordCard(recordCounter++);

        /* =========================================================
           FORM SUBMIT VALIDATION
           ========================================================= */
        const batchForm = document.getElementById('pajskBatchForm');
        if (batchForm) {
            batchForm.addEventListener('submit', function(e) {
                const cards = container.querySelectorAll('.record-card');

                for (let position = 0; position < cards.length; position++) {
                    const card = cards[position];
                    const idx = card.dataset.index;
                    const recordNum = position + 1;
                    const category = card.querySelector('.category-select')?.value || '';

                    if (category === 'Extra-Curricular') {
                        const ekType = card.querySelector('.ek-type-select')?.value || '';
                        if (!ekType) {
                            e.preventDefault();
                            alert(`Activity Record #${recordNum}: Please select an Extra-Curricular category.`);
                            return;
                        }
                    } else {
                        const eventName = (card.querySelector('.event-activity-name')?.value || '').trim();
                        if (!eventName) {
                            e.preventDefault();
                            alert(`Activity Record #${recordNum}: Please enter the Event / Program Name.`);
                            return;
                        }
                        const hasInvolvement = card.querySelector(`input[name="records[${idx}][involvement_level]"]:checked`);
                        if (!hasInvolvement) {
                            e.preventDefault();
                            alert(`Activity Record #${recordNum}: Please select an Involvement Level (I, II, or III).`);
                            return;
                        }
                    }

                    const certInput = card.querySelector(`input[name="cert_${idx}"]`);
                    if (!certInput || !certInput.files || certInput.files.length === 0) {
                        e.preventDefault();
                        alert(`Certificate required\n\nActivity Record #${recordNum} has no certificate or proof file.\n\nEvery record needs a certificate or proof file before you can submit.`);
                        return;
                    }
                }
            });
        }
    }
</script>

</body>
</html>