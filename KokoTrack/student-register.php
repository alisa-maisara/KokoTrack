<?php
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once 'db_conn.php';
require_once 'includes/student_data.php';
require_once 'config/score_matrix.php';
require_once 'includes/pajsk_rules.php';

$currentPage = basename($_SERVER['PHP_SELF']);
$pageTitle = 'REGISTRATION';

$message = '';
$messageType = '';

/*
|--------------------------------------------------------------------------
| Dynamic Role Mapping & Position Configuration (English Primary / Malay Secondary)
|--------------------------------------------------------------------------
*/
$ALLOWED_ROLES = [
    'ROLE_1' => [
        'description' => 'Head Boy / Head Girl <small style="display: block; color: #64748b; font-size: 11px; margin-top: 2px;">Ketua Murid</small>', 
        'score'       => 10
    ],
    'ROLE_2' => [
        'description' => 'Deputy Head Boy / Deputy Head Girl / Assistant Head Boy / Assistant Head Girl <small style="display: block; color: #64748b; font-size: 11px; margin-top: 2px;">Timbalan / Penolong Ketua Murid</small>', 
        'score'       => 8
    ],
    'ROLE_3' => [
        'description' => 'Main Management Committee / Prefects / Hostel Head / Peer Counselor Leader / BADAR / School Service Bodies Chairman <small style="display: block; color: #64748b; font-size: 11px; margin-top: 2px;">Pengurusan Utama / Pengawas / Ketua Asrama / Ketua PRS / BADAR / Pengerusi Badan-Badan Perkhidmatan Sekolah</small>', 
        'score'       => 7
    ],
    'ROLE_4' => [
        'description' => 'Assistant Hostel Head / Resource Centre Prefect / BADAR <small style="display: block; color: #64748b; font-size: 11px; margin-top: 2px;">Penolong Ketua Asrama / Pengawas Pusat Sumber / BADAR</small>', 
        'score'       => 6
    ],
    'ROLE_5' => [
        'description' => 'Main Committee Member / Treasurer / Secretary / Bureau Head / SLAD/PROSTAR Certificate & Badge Recipient / Cooperative Prefect / Class Monitor / Form Monitor <small style="display: block; color: #64748b; font-size: 11px; margin-top: 2px;">AJK Utama / Bendahari / Setiausaha / Ketua Biro / Penerima Sijil & Lencana SLAD/PROSTAR / Pegawai Koperasi / Ketua Kelas / Ketua Tingkatan</small>', 
        'score'       => 5
    ],
    'ROLE_6' => [
        'description' => 'Supporting Committee Member / Assistant Bureau Committee / Room Leader / Dorm Leader / BADAR / SLAD/PROSTAR Certificate Recipient / Assistant Class Monitor / Assistant Room Leader <small style="display: block; color: #64748b; font-size: 11px; margin-top: 2px;">Ahli Jawatankuasa Perkhidmatan & Sokongan / AJK Kecil Biro / Ketua Bilik / Ketua Dorm / Penerima Sijil SLAD/PROSTAR / Penolong Ketua Kelas / Penolong Ketua Bilik</small>', 
        'score'       => 3
    ]
];

// Uniformed Body Position Hierarchies (English / Malay)
$UNIFORM_BODY_CONFIG = [
    "Kadet Remaja Sekolah" => [
        "Warrant Officer I & II <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Pegawai Waran I & II KRS</small>", 
        "Staff Sergeant <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Staf Sarjan KRS</small>", 
        "Sergeant <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Sarjan KRS</small>", 
        "Corporal <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Koperal KRS</small>", 
        "Lance Corporal <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Lans Koperal KRS</small>", 
        "Active Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Aktif</small>", 
        "Registered Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Biasa</small>"
    ],
    "PKBM Darat" => [
        "Warrant Officer II <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Pegawai Waran II</small>", 
        "Staff Sergeant <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Staf Sarjan</small>", 
        "Sergeant <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Sarjan</small>", 
        "Corporal <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Koperal</small>", 
        "Lance Corporal <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Lans Koperal</small>", 
        "Active Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Aktif</small>", 
        "Registered Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Biasa</small>"
    ],
    "PKBM Laut" => [
        "Warrant Officer II <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Pegawai Waran II</small>", 
        "Senior Petty Officer <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Bintara Kanan</small>", 
        "Junior Petty Officer <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Bintara Muda</small>", 
        "Leading Seaman <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Laskar Senior</small>", 
        "Ordinary Seaman <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Laskar Muda</small>", 
        "Active Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Aktif</small>", 
        "Registered Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Biasa</small>"
    ],
    "PKBM Udara" => [
        "Warrant Officer II <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Pegawai Waran II</small>", 
        "Flight Sergeant <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Flai Sarjan</small>", 
        "Air Sergeant <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Sarjan Udara</small>", 
        "Air Corporal <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Koperal Udara</small>", 
        "Air Lance Corporal <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Lans Koperal Udara</small>", 
        "Active Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Aktif</small>", 
        "Registered Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Biasa</small>"
    ],
    "Polis Cadet" => [
        "Sub-Inspector <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Sub-Inspektor</small>", 
        "Sergeant Major <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Sarjan Mejar</small>", 
        "Sergeant <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Sarjan</small>", 
        "Corporal <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Koperal</small>", 
        "Lance Corporal <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Lans Koperal</small>", 
        "Active Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Aktif</small>", 
        "Registered Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Biasa</small>"
    ],
    "Kadet Bomba" => [
        "Cadet Officer / Senior Fire Officer <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ketua Kanan Bomba / Cadet Officer</small>", 
        "Staff Sergeant <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Staf Sarjan</small>", 
        "Sergeant <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Sarjan</small>", 
        "Corporal <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Koperal</small>", 
        "Lance Corporal <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Lans Koperal</small>", 
        "Active Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Aktif</small>", 
        "Registered Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Biasa</small>"
    ],
    "Kadet APM" => [
        "Senior Cadet Officer <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Pegawai Kanan Kadet PA</small>", 
        "Cadet Warrant Officer <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Pegawai Waran Kadet PA</small>", 
        "Cadet Sergeant <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Sarjan Kadet PA</small>", 
        "Cadet Corporal <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Koperal Kadet PA</small>", 
        "Cadet Lance Corporal <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Lans Koperal Kadet PA</small>", 
        "Active Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Aktif</small>", 
        "Registered Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Biasa</small>"
    ],
    "Kadet Koreksional" => [
        "Correctional Cadet Inspector <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Inspektor Kadet Koreksional</small>", 
        "Correctional Cadet Sergeant Major <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Sarjan Mejar Koreksional</small>", 
        "Correctional Cadet Sergeant <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Sarjan Koreksional</small>", 
        "Correctional Cadet Corporal <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Koperal Koreksional</small>", 
        "Correctional Cadet Lance Corporal <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Lans Koperal Koreksional</small>", 
        "Active Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Aktif</small>", 
        "Registered Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Biasa</small>"
    ],
    "Kadet JPJ" => [
        "Assistant Enforcement Cadet <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Kadet Penolong Penguatkuasa JPJ</small>", 
        "Senior Assistant Cadet <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Kadet Ketua Pembantu Penguatkuasa Tertinggi</small>", 
        "Chief Assistant Cadet <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Kadet Ketua Pembantu Penguatkuasa</small>", 
        "Assistant Enforcement Cadet <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Kadet Pembantu Penguatkuasa</small>", 
        "Cadet Lance Corporal <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Lans Koperal JPJ</small>", 
        "Active Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Aktif</small>", 
        "Registered Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Biasa</small>"
    ],
    "Pengakap" => [
        "Troop Leader <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ketua Trup</small>", 
        "Assistant Troop Leader <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Penolong Ketua Trup</small>", 
        "Patrol Leader <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ketua Patrol</small>", 
        "Assistant Patrol Leader <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Penolong Ketua Patrol</small>", 
        "Quartermaster <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Kuartermaster</small>", 
        "Active Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Aktif</small>", 
        "Registered Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Biasa</small>"
    ],
    "Pandu Puteri" => [
        "Chairperson <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Pengerusi</small>", 
        "Vice Chairperson <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Naib Pengerusi</small>", 
        "Secretary / Treasurer <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Setiausaha / Bendahari</small>", 
        "Assistant Secretary / Assistant Treasurer <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Penolong Setiausaha / Penolong Bendahari</small>", 
        "Committee Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Jawatankuasa</small>", 
        "Active Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Aktif</small>", 
        "Registered Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Biasa</small>"
    ],
    "PPIM" => [
        "Chief Puteri - Mega Puteri <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ketua Puteri</small>", 
        "Assistant Chief Puteri - Puteri Megasari <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Penolong Ketua Puteri</small>", 
        "Secretary / Treasurer - Puteri Bistari <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Setiausaha / Bendahari</small>", 
        "Assistant Secretary / Assistant Treasurer - Puteri Kejora <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Penolong Setiausaha / Pen. Bendahari</small>", 
        "Platoon Leader - Puteri Saujana <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ketua Pasukan</small>", 
        "Group Leader - Puteri Mestika / Active Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ketua Kumpulan / Ahli Aktif</small>", 
        "Registered Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Biasa</small>"
    ],
    "BSMM" => [
        "Chief Section Leader / Chairman <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ketua Utama Seksyen / Pengerusi</small>", 
        "Assistant Section Leader / Vice Chairman <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ketua Seksyen / Naib Pengerusi</small>", 
        "Platoon Leader <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ketua Pasukan</small>", 
        "Assistant Platoon Leader <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Penolong Ketua Pasukan</small>", 
        "Committee Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Jawatankuasa</small>", 
        "Active Member - Passed First Aid Test <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Aktif - Lulus Ujian Pertolongan Cemas</small>", 
        "Registered Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Biasa</small>"
    ],
    "SJAM" => [
        "Adult Sergeant / Cadet Leader <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Sarjan Dewasa / Ketua Kadet</small>", 
        "Cadet Sergeant / Adult Corporal <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Koperal Dewasa / Sarjan Kadet</small>", 
        "Cadet Corporal / Adult Lance Corporal <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Lans Koperal Dewasa / Koperal Kadet</small>", 
        "Cadet Lance Corporal <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Lans Koperal Kadet</small>", 
        "Committee Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Jawatankuasa</small>", 
        "Active Member - Passed Basic First Aid Course <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Aktif - Lulus Kursus Asas Pertolongan Cemas</small>", 
        "Registered Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Biasa</small>"
    ],
    "Seni Bela Diri" => [
        "Chairman / President / Red Sash / Black Belt <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Pengerusi / Presiden / Bengkung Merah / Tali Pinggang Hitam</small>", 
        "Vice Chairman / Green Sash 3 / Red Belt 2 <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Naib Pengerusi / Bengkung Hijau 3 / Tali Pinggang Merah 2</small>", 
        "Secretary / Treasurer / Green Sash 2 / Red Belt 1 <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Setiausaha / Bendahari / Bengkung Hijau 2 / Tali Pinggang Merah 1</small>", 
        "Assistant Secretary / Assistant Treasurer / Green Sash 1 / Blue Belt 2 <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Penolong Setiausaha / Pen. Bendahari / Bengkung Hijau 1 / Tali Pinggang Biru 2</small>", 
        "Committee Member / Stripe 3 / Blue Belt 1 <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>AJK / Cula 3 / Tali Pinggang Biru 1</small>", 
        "Active Member / Class 3 / Stripe 2 / Green Sash 1 & 2 <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Aktif / Class 3 / Cula 2 / Tali Pinggang Hijau 1 & 2</small>", 
        "Registered Member / Yellow Belt 1 & 2 <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Biasa / Tali Pinggang Kuning 1 & 2</small>"
    ]
];

// Default Club / Sport Positions (English / Malay)
$DEFAULT_CLUB_POSITIONS = [
    "Chairman / Captain / House Captain <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Pengerusi / Kapten / Ketua Rumah</small>",
    "Vice Chairman / Assistant Captain / Secretary / Treasurer <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Naib Pengerusi / Penolong Kapten / Setiausaha / Bendahari</small>",
    "Assistant Secretary / Assistant Treasurer / Committee Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Penolong Setiausaha / Penolong Bendahari / AJK</small>",
    "Active Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Aktif</small>",
    "Registered Member <small style='display: block; color: #64748b; font-size: 11px; margin-top: 2px;'>Ahli Berdaftar</small>"
];

/*
|--------------------------------------------------------------------------
| Helper Function to Render Status Badges (Pending / Approved only)
|--------------------------------------------------------------------------
*/
function renderStatusBadge(?string $status): string
{
    $status = $status ?: 'Pending';
    if ($status === 'Approved') {
        return '<span class="status-badge status-approved"><i class="fa-solid fa-circle-check"></i> Approved</span>';
    }
    return '<span class="status-badge status-pending"><i class="fa-solid fa-clock"></i> Pending Verification</span>';
}

/*
|--------------------------------------------------------------------------
| Fetch Student's School Code
|--------------------------------------------------------------------------
*/
$stmtSchool = $conn->prepare("SELECT school_code FROM STUDENT WHERE matrix_number = ? LIMIT 1");
$stmtSchool->bind_param("s", $matrixNumber);
$stmtSchool->execute();
$schoolCode = $stmtSchool->get_result()->fetch_assoc()['school_code'] ?? '';
$stmtSchool->close();

/*
|--------------------------------------------------------------------------
| Position options
|--------------------------------------------------------------------------
*/
$CLUB_POSITION_TITLES = [
    'Pengerusi / Kapten / Ketua Rumah (Chairman / Captain)',
    'Naib Pengerusi / Penolong Kapten / Setiausaha / Bendahari',
    'Penolong Setiausaha / Penolong Bendahari / AJK',
    'Ahli Aktif / Active Member',
    'Ahli Berdaftar / Registered Member'
];

/**
 * @return array<int, array{value: string, label: string}>
 */
function getPositionOptions(string $category, string $activityName, array $uniformConfig, array $defaultDisplay, array $clubTitles): array
{
    $titles  = $clubTitles;
    $display = $defaultDisplay;

    if ($category === 'Uniform Body') {
        $ranks = pajskUniformStudentRanks($activityName);
        if ($ranks !== null) {
            $titles  = $ranks;
            $display = array_map('htmlspecialchars', $ranks);

            $aliases = [
                'KRS'                 => 'Kadet Remaja Sekolah',
                'Kadet Polis'         => 'Polis Cadet',
                'Bulan Sabit Merah'   => 'BSMM',
                'St. John'            => 'SJAM',
                'St John'             => 'SJAM',
                'Puteri Islam'        => 'PPIM',
                'Silat'               => 'Seni Bela Diri',
                'Taekwondo'           => 'Seni Bela Diri',
                'Karate'              => 'Seni Bela Diri',
                'Wushu'               => 'Seni Bela Diri'
            ];

            $lookupName = $activityName;
            foreach ($aliases as $alias => $targetKey) {
                if (stripos($activityName, $alias) !== false) {
                    $lookupName = $targetKey;
                    break;
                }
            }

            foreach ($uniformConfig as $key => $list) {
                if ((stripos($activityName, $key) !== false || stripos($lookupName, $key) !== false) && count($list) === count($ranks)) {
                    $display = $list;
                    break;
                }
            }
        }
    }

    $options = [];
    foreach ($titles as $i => $title) {
        $options[] = ['value' => $title, 'label' => $display[$i] ?? htmlspecialchars($title)];
    }
    return $options;
}

/*
|--------------------------------------------------------------------------
| Fetch Current Registrations for the Student
|--------------------------------------------------------------------------
*/
$assigned = [];
$stmtCocu = $conn->prepare("
    SELECT cocurriculum_id, category, activity_name, position_title, verification_status, verification_note,
           position_verification_status, position_verification_note
    FROM COCURRICULUM 
    WHERE matrix_number = ? AND academic_year = ?
");
$stmtCocu->bind_param("si", $matrixNumber, $academicYear);
$stmtCocu->execute();
$resCocu = $stmtCocu->get_result();
while ($row = $resCocu->fetch_assoc()) {
    $assigned[$row['category']] = $row;
}
$stmtCocu->close();

/*
|--------------------------------------------------------------------------
| Fetch Available Activities and Capacity Per Domain
|--------------------------------------------------------------------------
*/
$defaultCap = PAJSK_ACTIVITY_MAX_CAPACITY;
$availableActivities = ['Club' => [], 'Uniform Body' => [], 'Sport' => []];
foreach (array_keys($availableActivities) as $cat) {
    $stmtAct = $conn->prepare("
        SELECT 
            a.activity_id,
            a.activity_name,
            COALESCE(NULLIF(a.max_capacity, 0), ?) AS max_capacity,
            GREATEST(0, COALESCE(NULLIF(a.max_capacity, 0), ?) - COUNT(c.cocurriculum_id)) AS remaining_slots
        FROM ACTIVITY a
        LEFT JOIN (
            SELECT co.cocurriculum_id, co.activity_name, co.academic_year, co.category, st.school_code
            FROM COCURRICULUM co
            INNER JOIN STUDENT st ON st.matrix_number = co.matrix_number
        ) c
            ON a.activity_name = c.activity_name 
           AND a.academic_year = c.academic_year 
           AND a.category = c.category
           AND a.school_code = c.school_code
        WHERE a.school_code = ? 
          AND a.academic_year = ? 
          AND a.category = ?
        GROUP BY a.activity_id, a.activity_name, a.max_capacity
        ORDER BY a.activity_name ASC
    ");
    $stmtAct->bind_param("iisis", $defaultCap, $defaultCap, $schoolCode, $academicYear, $cat);
    $stmtAct->execute();
    $availableActivities[$cat] = $stmtAct->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmtAct->close();
}

/*
|--------------------------------------------------------------------------
| Fetch Existing SERVICE Position (Extra-Curricular)
|--------------------------------------------------------------------------
*/
$stmtCheck = $conn->prepare("
    SELECT extra_score_id, description, extra_score, verification_status, verification_note 
    FROM EXTRACURRICULUM 
    WHERE matrix_number = ? 
      AND academic_year = ? 
      AND element_type IN ('SERVICE', 'School Role') 
    LIMIT 1
");
$stmtCheck->bind_param("si", $matrixNumber, $academicYear);
$stmtCheck->execute();
$existingService = $stmtCheck->get_result()->fetch_assoc();
$stmtCheck->close();

/*
|--------------------------------------------------------------------------
| Handle Submission
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $conn->begin_transaction();

        $registrations = $_POST['registration'] ?? [];
        if (!is_array($registrations)) {
            $registrations = [];
        }
        $categories = ['Club', 'Uniform Body', 'Sport'];
        $changes = 0;

        foreach ($categories as $category) {
            $hasActivity = isset($assigned[$category]);
            $hasPosition = !empty(trim($assigned[$category]['position_title'] ?? ''));

            // PHASE 1: Register Domain Activity if not enrolled yet
            if (!$hasActivity) {
                $selectedActivity = $registrations[$category]['activity_name'] ?? '';
                $selectedActivity = is_string($selectedActivity) ? trim($selectedActivity) : '';
                if ($selectedActivity !== '') {
                    // Lock the activity row so two students cannot take the last slot together
                    $stmtLock = $conn->prepare("
                        SELECT COALESCE(NULLIF(max_capacity, 0), ?) AS max_capacity
                        FROM ACTIVITY
                        WHERE school_code = ? AND academic_year = ? AND category = ? AND activity_name = ?
                        FOR UPDATE
                    ");
                    $stmtLock->bind_param("isiss", $defaultCap, $schoolCode, $academicYear, $category, $selectedActivity);
                    $stmtLock->execute();
                    $actRow = $stmtLock->get_result()->fetch_assoc();
                    $stmtLock->close();

                    if (!$actRow) {
                        throw new Exception("The selected {$category} activity does not exist.");
                    }

                    $stmtCap = $conn->prepare("
                        SELECT COUNT(*) AS taken
                        FROM COCURRICULUM co
                        INNER JOIN STUDENT st ON st.matrix_number = co.matrix_number
                        WHERE st.school_code = ?
                          AND co.academic_year = ?
                          AND co.category = ?
                          AND co.activity_name = ?
                    ");
                    $stmtCap->bind_param("siss", $schoolCode, $academicYear, $category, $selectedActivity);
                    $stmtCap->execute();
                    $taken = (int)($stmtCap->get_result()->fetch_assoc()['taken'] ?? 0);
                    $stmtCap->close();

                    if ($taken >= (int)$actRow['max_capacity']) {
                        throw new Exception("The selected activity '{$selectedActivity}' has reached its maximum capacity of {$actRow['max_capacity']} students.");
                    }

                    $stmtIns = $conn->prepare("
                        INSERT INTO COCURRICULUM (matrix_number, academic_year, category, activity_name, verification_status)
                        VALUES (?, ?, ?, ?, 'Pending')
                    ");
                    $stmtIns->bind_param("siss", $matrixNumber, $academicYear, $category, $selectedActivity);
                    $stmtIns->execute();
                    $stmtIns->close();
                    $changes++;
                }
            } 
            // PHASE 2: Register Position if Activity is assigned but Position is missing
            elseif ($hasActivity && !$hasPosition) {
                $cocuId = (int)$assigned[$category]['cocurriculum_id'];
                $positionIndex = $registrations[$category]['position'] ?? '';

                if (is_string($positionIndex) && $positionIndex !== '') {
                    $options = getPositionOptions(
                        $category,
                        (string)$assigned[$category]['activity_name'],
                        $UNIFORM_BODY_CONFIG,
                        $DEFAULT_CLUB_POSITIONS,
                        $CLUB_POSITION_TITLES
                    );

                    if (!ctype_digit($positionIndex) || !isset($options[(int)$positionIndex])) {
                        throw new Exception("Invalid position selected for {$category}.");
                    }
                    $position = $options[(int)$positionIndex]['value'];
                    $changes++;

                    $stmtUpd = $conn->prepare("
                        UPDATE COCURRICULUM
                        SET position_title = ?,
                            position_verification_status = 'Pending',
                            position_verification_note = NULL
                        WHERE cocurriculum_id = ? AND matrix_number = ?
                    ");
                    $stmtUpd->bind_param("sis", $position, $cocuId, $matrixNumber);
                    $stmtUpd->execute();
                    $stmtUpd->close();
                }
            }
        }

        // Process Extra-Curricular SERVICE Position (Optional)
        $serviceRoleCode = $_POST['service_role_code'] ?? '';
        if (is_string($serviceRoleCode) && $serviceRoleCode !== '' && empty($existingService['description'])) {
            if (!array_key_exists($serviceRoleCode, $ALLOWED_ROLES)) {
                throw new Exception("Please select a valid Service Position for Extra-Curricular.");
            }

            $stmtDup = $conn->prepare("
                SELECT extra_score_id FROM EXTRACURRICULUM
                WHERE matrix_number = ? AND academic_year = ? AND element_type IN ('SERVICE', 'School Role')
                LIMIT 1 FOR UPDATE
            ");
            $stmtDup->bind_param("si", $matrixNumber, $academicYear);
            $stmtDup->execute();
            $alreadyThere = $stmtDup->get_result()->fetch_assoc();
            $stmtDup->close();

            if (!$alreadyThere) {
                $role = $ALLOWED_ROLES[$serviceRoleCode];
                $roleText  = trim(strip_tags(explode('<small', $role['description'])[0]));
                $roleScore = (float)$role['score'];

                $stmtInsert = $conn->prepare("
                    INSERT INTO EXTRACURRICULUM (matrix_number, academic_year, element_type, description, extra_score, verification_status)
                    VALUES (?, ?, 'SERVICE', ?, ?, 'Pending')
                ");
                $stmtInsert->bind_param("sisd", $matrixNumber, $academicYear, $roleText, $roleScore);
                $stmtInsert->execute();
                $stmtInsert->close();
                $changes++;
            }
        }

        if ($changes === 0) {
            throw new Exception("Please choose an activity or position before registering.");
        }

        $conn->commit();
        $_SESSION['flash_message'] = "Registration details updated successfully.";
        $_SESSION['flash_type'] = "success";
        header("Location: student-register.php?year=" . urlencode($academicYear));
        exit;

    } catch (Throwable $e) {
        try { $conn->rollback(); } catch (Throwable $r) {}
        $message = $e->getMessage();
        $messageType = 'error';
    }
}

if (isset($_SESSION['flash_message'])) {
    $message = $_SESSION['flash_message'];
    $messageType = $_SESSION['flash_type'] ?? 'success';
    unset($_SESSION['flash_message'], $_SESSION['flash_type']);
}

// Global status check
$allThreeRegistered = true;
foreach (['Club', 'Uniform Body', 'Sport'] as $category) {
    if (empty(trim($assigned[$category]['position_title'] ?? ''))) {
        $allThreeRegistered = false;
        break;
    }
}
$isExtraRegistered = !empty($existingService['description']);
$fullyCompleted = $allThreeRegistered && $isExtraRegistered;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>KokoTrack - Registration</title>
    <link rel="stylesheet" href="css/student-register.css">
    <link rel="stylesheet" href="css/layout.css">
    <link rel="stylesheet" href="css/ui.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
</head>
<body>

<div class="dashboard-layout">
    <?php include 'includes/sidebar.php'; ?>
    <main class="main-content" id="mainContent">
        <?php include 'includes/topbar.php'; ?>

        <div class="register-content">
            <?php if (!empty($message)): ?>
                <div class="alert-box alert-<?= htmlspecialchars($messageType) ?>">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <div class="page-heading">
                <div>
                    <h1>PAJSK Registration</h1>
                    <p>Co-Curricular Registration / Pendaftaran Kokurikulum (Need a change? Please meet your advisor teacher to reassign.)</p>
                </div>
                <div class="academic-year">
                    Academic Year <strong><?= htmlspecialchars($academicYear) ?></strong>
                </div>
            </div>

            <?php if ($allThreeRegistered): ?>
                <div class="success-banner">
                    <div class="success-icon"><i class="fa-solid fa-circle-check"></i></div>
                    <div>
                        <h2><?= $fullyCompleted ? 'Registration Completed' : 'Core Co-Curricular Registration Completed' ?></h2>
                        <p>
                            <?= $fullyCompleted
                                ? 'All PAJSK positions and extra-curricular services have been recorded.'
                                : 'All 3 co-curricular domains are registered. You may optionally register a school service role below or proceed directly to the PAJSK Form.' ?>
                        </p>
                    </div>
                </div>
            <?php endif; ?>

            <form method="POST" action="student-register.php?year=<?= urlencode($academicYear) ?>" id="registrationForm">
                
                <!-- 1. CLUB, 2. UNIFORM BODY, 3. SPORT -->
                <?php
                $domainInfo = [
                    'Club'         => ['title' => 'Club & Society', 'malay' => 'Kelab & Persatuan', 'icon' => 'fa-users'],
                    'Uniform Body' => ['title' => 'Uniformed Body', 'malay' => 'Pasukan Badan Beruniform', 'icon' => 'fa-shield-halved'],
                    'Sport'        => ['title' => 'Sports & Games', 'malay' => 'Sukan & Permainan', 'icon' => 'fa-futbol']
                ];
                ?>

                <?php foreach ($domainInfo as $category => $info): ?>
                    <?php
                    $activity = $assigned[$category] ?? null;
                    $activityName = $activity['activity_name'] ?? '';
                    $existingPosition = trim($activity['position_title'] ?? '');
                    $isRegistered = !empty($existingPosition);

                    $positionList = getPositionOptions($category, $activityName, $UNIFORM_BODY_CONFIG, $DEFAULT_CLUB_POSITIONS, $CLUB_POSITION_TITLES);
                    ?>

                    <div class="registration-card">
                        <div class="registration-card-header">
                            <div class="domain-icon"><i class="fa-solid <?= $info['icon'] ?>"></i></div>
                            <div>
                                <h2><?= htmlspecialchars($info['title']) ?></h2>
                                <span><?= htmlspecialchars($info['malay']) ?></span>
                            </div>
                        </div>

                        <?php if ($activity): ?>
                            <!-- ACTIVITY ALREADY REGISTERED -->
                            <div class="activity-display">
                                <div class="display-header">
                                    <label>ASSIGNED ACTIVITY / AKTIVITI DIDAFTARKAN</label>
                                    <?= renderStatusBadge($activity['verification_status'] ?? 'Pending') ?>
                                </div>
                                <div class="activity-name"><?= htmlspecialchars($activityName) ?></div>
                            </div>

                            <?php if ($isRegistered): ?>
                                <!-- DISPLAY REGISTERED POSITION WITH VERIFICATION STATUS -->
                                <div class="activity-display" style="margin-top: 15px;">
                                    <div class="display-header">
                                        <label>REGISTERED POSITION / JAWATAN DIDAFTARKAN</label>
                                        <?= renderStatusBadge($activity['position_verification_status'] ?? 'Pending') ?>
                                    </div>
                                    <div class="activity-name"><?= htmlspecialchars($existingPosition) ?></div>
                                </div>
                            <?php else: ?>
                                <!-- DISPLAY POSITION RADIO SELECTION -->
                                <div class="position-section" style="margin-top: 15px;">
                                    <div class="section-label">
                                        <span>POSITION HELD / JAWATAN DISANDANG</span>
                                        <small>*</small>
                                    </div>
                                    <div class="position-grid">
                                        <?php foreach ($positionList as $i => $position): ?>
                                            <label class="position-tile">
                                                <input type="radio" name="registration[<?= htmlspecialchars($category) ?>][position]" value="<?= (int)$i ?>">
                                                <span class="position-radio"></span>
                                                <span class="position-text"><?= $position['label'] ?></span>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>

                        <?php else: ?>
                            <!-- PHASE 1: CHOOSE ACTIVITY WITH CAPACITY TRACKING -->
                            <div class="position-section">
                                <div class="section-label">
                                    <span>SELECT ACTIVITY / PILIH AKTIVITI</span>
                                    <small>*</small>
                                </div>
                                <select name="registration[<?= htmlspecialchars($category) ?>][activity_name]" class="form-control" style="width: 100%; padding: 10px; border-radius: 6px; border: 1px solid #ccc;">
                                    <option value="">-- Select <?= htmlspecialchars($info['title']) ?> --</option>
                                    <?php foreach ($availableActivities[$category] as $act): ?>
                                        <?php $slots = (int)$act['remaining_slots']; ?>
                                        <option value="<?= htmlspecialchars($act['activity_name']) ?>" 
                                                data-max="<?= (int)$act['max_capacity'] ?>" 
                                                <?= $slots <= 0 ? 'disabled' : '' ?>>
                                            <?= htmlspecialchars($act['activity_name']) ?> (<?= $slots <= 0 ? 'FULL' : $slots . ' slots left' ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>

                <!-- 4. EXTRA-CURRICULAR (OPTIONAL SERVICE POSITION) -->
                <div class="registration-card">
                    <div class="registration-card-header">
                        <div class="domain-icon"><i class="fa-solid fa-user-tie"></i></div>
                        <div>
                            <h2>Extra-Curricular <small style="font-weight: 500; color: #64748b;">(Optional)</small></h2>
                            <span>Extra-Curricular Service / Ekstra Kurikulum (Perkhidmatan)</span>
                        </div>
                    </div>

                    <?php if ($isExtraRegistered): ?>
                        <!-- DISPLAY REGISTERED SERVICE POSITION WITH VERIFICATION STATUS -->
                        <div class="activity-display">
                            <div class="display-header">
                                <label>REGISTERED SERVICE POSITION / JAWATAN PERKHIDMATAN</label>
                                <?= renderStatusBadge($existingService['verification_status'] ?? 'Pending') ?>
                            </div>
                            <div class="activity-name"><?= htmlspecialchars(trim(strip_tags($existingService['description']))) ?></div>
                        </div>
                    <?php else: ?>
                        <!-- DISPLAY RADIO SELECTION WITH IDENTICAL GRID -->
                        <div class="position-section">
                            <div class="section-label">
                                <span>SERVICE POSITION / JAWATAN PERKHIDMATAN (IF APPLICABLE)</span>
                            </div>
                            <div class="position-grid">
                                <?php foreach ($ALLOWED_ROLES as $code => $roleInfo): ?>
                                    <label class="position-tile">
                                        <input type="radio" name="service_role_code" value="<?= $code ?>">
                                        <span class="position-radio"></span>
                                        <span class="position-text">
                                            <?= $roleInfo['description'] ?> 
                                        </span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if (!$fullyCompleted): ?>
                    <div class="form-actions">
                        <button type="submit" class="btn-register">
                            REGISTER
                        </button>
                    </div>
                <?php endif; ?>

                <?php if ($allThreeRegistered): ?>
                    <div class="next-step-box" style="margin-top: 20px;">
                        <div class="next-step-icon"><i class="fa-solid fa-arrow-right"></i></div>
                        <div>
                            <h3>Next Step</h3>
                            <p>Proceed to the PAJSK Form to log your participation and achievements.</p>
                            <a href="student-form.php?year=<?= urlencode($academicYear) ?>" class="btn-next">
                                Go to PAJSK Form <i class="fa-solid fa-arrow-right"></i>
                            </a>
                        </div>
                    </div>
                <?php endif; ?>

            </form>

            <footer class="footer">
                © <?= date('Y') ?> KokoTrack | School Co-Curricular Management System
            </footer>
        </div>
    </main>
</div>

<script>
    const menuButton = document.getElementById("menuButton");
    const sidebar = document.getElementById("sidebar");
    const mainContent = document.getElementById("mainContent");

    if (menuButton) {
        menuButton.addEventListener("click", function () {
            sidebar.classList.toggle("collapsed");
            mainContent.classList.toggle("expanded");
        });
    }

    $('.form-control').select2({
        templateResult: function (data) {
            if (!data.id) return data.text;
            var max = $(data.element).data('max');
            if (max !== undefined) {
                return $('<span></span>').text(data.text).append($('<b style="color: red;"></b>').text(' (MAX: ' + max + ')'));
            }
            return data.text;
        }
    });
</script>
</body>
</html>