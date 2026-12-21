<?php
/**
 * PAJSK Dual-Language Module (KokoTrack)
 * ---------------------------------------------------------------------------
 * ONE place for every English / Bahasa Malaysia label used on the PAJSK pages.
 * English is the MAIN language (first line, bold). Bahasa Malaysia is the
 * SECONDARY language (second line, small, blue).
 *
 * Terms follow the "Garis Panduan Pentaksiran Aktiviti Jasmani, Sukan dan
 * Kokurikulum Sekolah Menengah (PAJSK - SM)" and the keys of score_matrix.php.
 *
 * Used by: student-result.php, student-profile-teacher.php, teacher-assessment.php
 *
 * HOW TO ADD A NEW TERM
 *   Add one row to the right section inside pajskLangData():
 *       ['English', 'Bahasa Malaysia', ['other spellings stored in the database']]
 *   Nothing else has to change. Run pajsk_lang_check.php to confirm that every
 *   key in score_matrix.php still has a translation.
 *
 * Sections: label, domain, level, involvement_type, rank, position, commitment,
 *           service, extra_element, special_award, school_role, timss,
 *           special_task, community_service, status, activity
 * ---------------------------------------------------------------------------
 */

if (!defined('PAJSK_LANG_LOADED')) {
    define('PAJSK_LANG_LOADED', true);

    /* ==========================================================================
       1. DICTIONARY
       Row = [English, Malay, optional aliases, optional context overrides]
       The first row that owns a spelling wins, so put the most specific row first.
       ========================================================================== */
    function pajskLangData(): array
    {
        static $d = null;
        if ($d !== null) {
            return $d;
        }
        $d = [];
        /* ---------- Screen / slip labels ---------- */
        $d['label'] = [
            ['Student PAJSK Result', 'Keputusan PAJSK Murid'],
            ['View comprehensive co-curricular assessment performance and GPA summary.', 'Lihat prestasi pentaksiran kokurikulum dan ringkasan GPA secara menyeluruh.'],
            ['PAJSK Assessment Report', 'Pelaporan Pentaksiran Aktiviti Jasmani, Sukan dan Kokurikulum'],
            ['Ministry of Education Malaysia', 'Kementerian Pendidikan Malaysia'],
            ['Physical Activity, Sports and Co-curriculum Assessment Reporting', 'Pelaporan Pentaksiran Aktiviti Jasmani, Sukan dan Kokurikulum'],
            ['Academic Session', 'Sesi Akademik'],
            ['Print Result', 'Cetak Keputusan'],
            ['Print Date', 'Tarikh Cetak'],
            ['Date', 'Tarikh'],
            ['Principal / Headmaster', 'Pengetua / Guru Besar'],
            ['Year', 'Tahun'], 
            ['School Code', 'Kod Sekolah'],
            ['School Name', 'Nama Sekolah'],
            ['Student Name', 'Nama Murid'],
            ['IC Number', 'No. Kad Pengenalan', ['MyKad']],
            ['Matrix Number', 'Nombor Matrik'],
            ['Class', 'Kelas'],
            ['Form', 'Tingkatan'],
            ['Academic Year / Session', 'Tahun Akademik / Sesi'],
            ['Element', 'Elemen'],
            ['Aspect', 'Aspek'],
            ['Domain', 'Kategori'],
            ['Involvement', 'Penglibatan'],
            ['Participation', 'Penyertaan'],
            ['Performance', 'Prestasi'],
            ['Type', 'Jenis'],
            ['Position & Level', 'Jawatan & Peringkat'],
            ['Position', 'Jawatan'],
            ['Level', 'Peringkat'],
            ['Commitment', 'Komitmen'],
            ['Service Contribution', 'Khidmat Sumbangan'],
            ['Attendance', 'Kehadiran'],
            ['Achievement Level', 'Tahap Pencapaian'],
            ['Achievement', 'Pencapaian'],
            ['Activity', 'Aktiviti'],
            ['Category', 'Kategori'],
            ['Total Score (%)', 'Jumlah Markah (%)'],
            ['Total Marks (%)', 'Jumlah Markah (%)'],
            ['Overall Grade', 'Gred Keseluruhan'],
            ['Grade', 'Gred'],
            ['GPA / CGPA', 'Prestasi Tahun Semasa / Prestasi Kumulatif'],
            ['GPA', 'Prestasi Tahun Semasa (GPA)'],
            ['CGPA', 'Himpunan Prestasi (CGPA)'],
            ['10% Marks / Grade', 'Markah 10% / Gred'],
            ['Statement', 'Penyataan Laporan', ['Statement of Report']],
            ['No Results Found', 'Tiada Keputusan Dijumpai'],
            ['Registration', 'Pendaftaran'],
            ['Student name / matrix number', 'Nama murid / nombor matrik'],
            ['Filter', 'Tapis'],
            ['All activities', 'Semua aktiviti'],
            ['Save & Recalculate Score', 'Simpan & Kira Semula Markah'],
            ['Select up to 4', 'Pilih sehingga 4'],
            ['Select up to 2', 'Pilih sehingga 2'],
            ['Student Commitment & Service Contribution Assessment', 'Pentaksiran Komitmen & Khidmat Sumbangan Murid'],
            ['Commitment & Service Contribution', 'Komitmen & Khidmat Sumbangan'],
            ['Academic Year', 'Tahun Akademik'],
            ['Extra-Curricular', 'Ekstra Kurikulum', ['Extra-curricular Activities']],
        ];

        /* ---------- Domain (Club, Uniform Body, Sport) ---------- */
        $d['domain'] = [
            ['Sports / Games', 'Sukan / Permainan', ['Sport', 'Sports', 'Sports & Games', 'Sukan']],
            ['Club / Society', 'Kelab / Persatuan', ['Club', 'Club & Society', 'Clubs', 'Kelab']],
            ['Uniform Body', 'Badan Beruniform', ['Uniformed Body', 'Uniform Bodies', 'Unit Beruniform']],
        ];

        /* ---------- Level / Peringkat (participation + achievement) ---------- */
        $d['level'] = [
            ['International', 'Antarabangsa'],
            ['National', 'Kebangsaan'],
            ['State', 'Negeri'],
            ['District / Zone / Division', 'Zon / Daerah / Bahagian', ['Zone/District/Division', 'Zon/Daerah/Bahagian']],
            ['District / Zone', 'Zon / Daerah', ['Zone / District', 'Daerah / Zon']],
            ['Division', 'Bahagian'],
            ['District', 'Daerah'],
            ['Zone', 'Zon'],
            ['School', 'Sekolah'],
        ];

        /* ---------- Involvement type (Jadual 6) ---------- */
        $d['involvement_type'] = [
            ['Involvement I', 'Penglibatan I', ['I']],
            ['Involvement II', 'Penglibatan II', ['II']],
            ['Involvement III', 'Penglibatan III', ['III']],
        ];

        /* ---------- Achievement rank (Johan, Naib Johan, ...) ---------- */
        $d['rank'] = [
            ['1st Place', 'Johan', ['Champion', '1st', 'First Place']],
            ['2nd Place', 'Naib Johan', ['Runner-up', '2nd', 'Second Place']],
            ['3rd Place', 'Ketiga', ['2nd Runner-up', '3rd', 'Third Place', 'Tempat Ketiga']],
            ['4th Place', 'Keempat', ['4th', 'Fourth Place', 'Tempat Keempat']],
            ['5th Place', 'Kelima', ['5th', 'Fifth Place', 'Tempat Kelima']],
            ['Finalist', 'Finalis'],
        ];

        /* ---------- Positions / Jawatan (Jadual 3 to 6) ---------- */
        $d['position'] = [
            ['Chairman / Captain / House Leader', 'Pengerusi / Kapten / Ketua Rumah', ['Pengerusi / Kapten / Ketua Rumah (Chairman / Captain)']],
            ['Vice Chairman / Asst. Captain / Secretary / Treasurer', 'Naib Pengerusi / Penolong Kapten / Setiausaha / Bendahari'],
            ['Asst. Secretary / Asst. Treasurer / Committee Member', 'Penolong Setiausaha / Penolong Bendahari / AJK'],
            ['Chairman / President', 'Pengerusi / Presiden', ['Chairman/Presiden', 'Chairman/President', 'Presiden', 'President']],
            ['Deputy Chairman / Vice President', 'Naib Pengerusi / Naib Presiden', ['Deputy Chairman/Vise President', 'Deputy Chairman/Vice President', 'Vise President', 'Vice President', 'Naib Presiden']],
            ['Chairman', 'Pengerusi'],
            ['Deputy Chairman', 'Naib Pengerusi', ['Vice Chairman']],
            ['Chairperson', 'Pengerusi'],
            ['Vice Chairperson', 'Naib Pengerusi'],
            ['Team Captain', 'Kapten Pasukan'],
            ['Asst. Team Captain', 'Penolong Kapten Pasukan', ['Assistant Team Captain']],
            ['Captain', 'Kapten'],
            ['Asst. Captain', 'Penolong Kapten', ['Assistant Captain']],
            ['House Leader', 'Ketua Rumah'],
            ['Asst. House Leader', 'Penolong Ketua Rumah', ['Assistant House Leader']],
            ['Secretary / Treasurer', 'Setiausaha / Bendahari'],
            ['Asst. Secretary / Asst. Treasurer', 'Penolong Setiausaha / Penolong Bendahari', ['Assistant Secretary/Assistant Treasurer']],
            ['Secretary', 'Setiausaha'],
            ['Treasurer', 'Bendahari'],
            ['Asst. Secretary', 'Penolong Setiausaha', ['Assistant Secretary']],
            ['Asst. Treasurer', 'Penolong Bendahari', ['Assistant Treasurer']],
            ['Committee Member', 'Ahli Jawatankuasa', ['AJK']],
            ['Participant / Active Member', 'Peserta / Ahli Aktif'],
            ['Active Member', 'Ahli Aktif'],
            ['Registered Member', 'Ahli Berdaftar', ['Ahli Biasa'], ['Uniform Body' => 'Ahli Biasa']],
            ['Warrant Officer KRS I & II', 'Pegawai Waran I & II KRS'],
            ['Staff Sergeant KRS', 'Staf Sarjan KRS'],
            ['Sergeant KRS', 'Sarjan KRS'],
            ['Corporal KRS', 'Koperal KRS'],
            ['Lance Corporal KRS', 'Lans Koperal KRS'],
            ['Warrant II', 'Pegawai Waran II', ['Warrant Officer II']],
            ['Staff Sergeant', 'Staf Sarjan'],
            ['Sergeant', 'Sarjan'],
            ['Corporal', 'Koperal'],
            ['Lance Corporal', 'Lans Koperal'],
            ['Senior Petty Officer', 'Bintara Kanan'],
            ['Junior Petty Officer', 'Bintara Muda'],
            ['Leading Seaman', 'Laskar Senior'],
            ['Ordinary Seaman', 'Laskar Muda'],
            ['Flight Sergeant', 'Flai Sarjan'],
            ['Air Sergeant', 'Sarjan Udara'],
            ['Air Corporal', 'Koperal Udara'],
            ['Air Lance Corporal', 'Lans Koperal Udara'],
            ['Sub-Inspector', 'Sub-Inspektor'],
            ['Sergeant Major', 'Sarjan Mejar'],
            ['Cadet Officer', 'Ketua Kanan Bomba'],
            ['Senior Cadet Officer', 'Pegawai Kanan Kadet PA'],
            ['Cadet Warrant Officer', 'Pegawai Waran Kadet PA'],
            ['Cadet Sergeant', 'Sarjan Kadet', ['Sarjan Kadet PA']],
            ['Cadet Corporal', 'Koperal Kadet', ['Koperal Kadet PA']],
            ['Cadet Lance Corporal', 'Lans Koperal Kadet', ['Lans Koperal Kadet PA']],
            ['Correctional Cadet Inspector', 'Inspektor Kadet Koreksional'],
            ['Correctional Cadet Sergeant Major', 'Sarjan Mejar Koreksional'],
            ['Correctional Cadet Sergeant', 'Sarjan Koreksional'],
            ['Correctional Cadet Corporal', 'Koperal Koreksional'],
            ['Correctional Cadet Lance Corporal', 'Lans Koperal Koreksional'],
            ['JPJ Assistant Enforcement Cadet', 'Kadet Penolong Penguatkuasa JPJ'],
            ['JPJ Senior Assistant Enforcement Cadet', 'Kadet Ketua Pembantu Penguatkuasa Tertinggi JPJ', ['Kadet Ketua Pembantu Penguatkuasa Tertinggi']],
            ['JPJ Chief Assistant Enforcement Cadet', 'Kadet Ketua Pembantu Penguatkuasa JPJ', ['Kadet Ketua Pembantu Penguatkuasa']],
            ['JPJ Enforcement Cadet Corporal', 'Kadet Pembantu Penguatkuasa JPJ', ['Kadet Pembantu Penguatkuasa']],
            ['JPJ Enforcement Cadet Lance Corporal', 'Lans Koperal JPJ'],
            ['Troop Leader', 'Ketua Trup'],
            ['Assistant Troop Leader', 'Penolong Ketua Trup'],
            ['Patrol Leader', 'Ketua Patrol'],
            ['Assistant Patrol Leader', 'Penolong Ketua Patrol'],
            ['Quartermaster', 'Kuartermaster', ['Quarter Master']],
            ['Assistant Secretary / Assistant Treasurer', 'Penolong Setiausaha / Penolong Bendahari'],
            ['Mega Puteri', 'Ketua Puteri (Mega Puteri)', ['Ketua Puteri']],
            ['Puteri Megasari', 'Penolong Ketua Puteri (Puteri Megasari)', ['Penolong Ketua Puteri']],
            ['Puteri Bistaria', 'Setiausaha / Bendahari (Puteri Bistari)', ['Puteri Bistari']],
            ['Puteri Kejora', 'Penolong Setiausaha / Penolong Bendahari (Puteri Kejora)'],
            ['Puteri Saujana / Team Leader', 'Ketua Pasukan (Puteri Saujana)', ['Puteri Saujana']],
            ['Puteri Mestika / Active Member / Group Leader', 'Ketua Kumpulan (Puteri Mestika) / Ahli Aktif', ['Puteri Mestika']],
            ['Chief Section Leader / Chairperson', 'Ketua Utama Seksyen / Pengerusi', ['Ketua Utama Seksyen / Pengerusi (Chief Section Leader)']],
            ['Assistant Section Leader / Deputy Chairperson', 'Ketua Seksyen / Naib Pengerusi', ['Ketua Seksyen / Naib Pengerusi (Assistant Section Leader)']],
            ['Platoon Leader', 'Ketua Platun', ['Ketua Pasukan / Platoon Leader']],
            ['Assistant Platoon Leader', 'Penolong Ketua Platun', ['Penolong Ketua Pasukan / Assistant Platoon Leader']],
            ['Active Member (Passed First Aid Test)', 'Ahli Aktif (Lulus Ujian Pertolongan Cemas)', ['Active Member-Passed First Aid Test']],
            ['Adult Sergeant / Cadet Leader', 'Sarjan Dewasa / Ketua Kadet', ['Sarjan Dewasa / Ketua Kadet (Adult Sergeant / Cadet Leader)']],
            ['Adult Corporal / Cadet Sergeant', 'Koperal Dewasa / Sarjan Kadet', ['Koperal Dewasa / Sarjan Kadet (Cadet Sergeant)']],
            ['Adult Lance Corporal / Cadet Corporal', 'Lans Koperal Dewasa / Koperal Kadet', ['Lans Koperal Dewasa / Koperal Kadet (Cadet Corporal)']],
            ['Active Member (Passed Basic First Aid Course)', 'Ahli Aktif (Lulus Kursus Asas Pertolongan Cemas)'],
            ['Chairman / President - Red Sash / Black Belt', 'Pengerusi / Presiden - Bengkung Merah / Tali Pinggang Hitam', ['Pengerusi / Presiden / Bengkung Merah / Tali Pinggang Hitam']],
            ['Deputy Chairman - Green Sash 3 / Red Belt 2', 'Naib Pengerusi - Bengkung Hijau 3 / Tali Pinggang Merah 2', ['Naib Pengerusi / Bengkung Hijau 3 / Tali Pinggang Merah 2']],
            ['Secretary / Treasurer - Green Sash 2 / Red Belt 1', 'Setiausaha / Bendahari - Bengkung Hijau 2 / Tali Pinggang Merah 1', ['Setiausaha / Bendahari / Bengkung Hijau 2 / Tali Pinggang Merah 1']],
            ['Asst. Secretary / Asst. Treasurer - Green Sash 1 / Blue Belt 2', 'Penolong Setiausaha / Penolong Bendahari - Bengkung Hijau 1 / Tali Pinggang Biru 2', ['Penolong Setiausaha / Pen. Bendahari / Bengkung Hijau 1 / Tali Pinggang Biru 2']],
            ['Committee Member - Cula 3 / Blue Belt 1', 'AJK - Cula 3 / Tali Pinggang Biru 1', ['AJK / Cula 3 / Tali Pinggang Biru 1']],
            ['Active Member - Class 3 / Cula 2 / Green Belt 1 & 2', 'Ahli Aktif - Class 3 / Cula 2 / Tali Pinggang Hijau 1 & 2', ['Ahli Aktif / Class 3 / Cula 2 / Tali Pinggang Hijau 1 & 2']],
            ['Registered Member - Yellow Belt 1 & 2', 'Ahli Biasa - Tali Pinggang Kuning 1 & 2', ['Ahli Biasa / Tali Pinggang Kuning 1 & 2']],
            ['Green Belt 3', 'Bengkung Hijau 3'],
            ['Red Belt 2', 'Tali Pinggang Merah 2'],
            ['Member', 'Ahli'],
        ];

        /* ---------- Commitment / Komitmen (Jadual 8) ---------- */
        $d['commitment'] = [
            ['Showing Leadership', 'Menunjukkan Kepimpinan', ['Leadership']],
            ['Managing Activities', 'Mengurus Aktiviti', ['Menguruskan Aktiviti']],
            ['Helping teachers or peers', 'Membantu guru atau rakan', ['Assisting Teachers', 'Membantu Guru atau Rakan']],
            ['Preparing Equipment', 'Menyedia Peralatan'],
            ['Tidying Equipment', 'Mengemas Peralatan'],
            ['Cleaning the Area', 'Membersih Kawasan'],
            ['Punctuality', 'Menepati Waktu'],
            ['Showing Interest', 'Menunjukkan Minat'],
            ['Showing Earnestness', 'Menunjukkan Kesungguhan'],
            ['Following Instructions', 'Mengikut Arahan'],
            ['Trying / Making an Effort', 'Mencuba'],
            ['Giving Cooperation', 'Memberi Kerjasama'],
            ['Any Observable Good Values', 'Mana-mana Nilai Murni Yang Boleh Diperhatikan'],
        ];

        /* ---------- Service contribution / Khidmat Sumbangan (Jadual 9) ---------- */
        $d['service'] = [
            ['Registered athlete or participant', 'Atlet atau peserta berdaftar', ['Athlete/Participant', 'Atlet/Peserta']],
            ['Involves special skills / Technical aspects', 'Kemahiran khusus / Aspek teknikal', ['Special Skills', 'Kemahiran Khusus']],
            ['Interlude performances', 'Persembahan selingan', ['Performance', 'Persembahan']],
            ['Helping to ensure success of activities / Supporters', 'Membantu menjayakan aktiviti / Penyokong', ['Support', 'Sokongan']],
        ];

        /* ---------- Extra-curricular elements (Ekstra Kurikulum) ---------- */
        $d['extra_element'] = [
            ['Special Award', 'Anugerah Khas', ['Special Awards']],
            ['NILAM Reading Programme', 'Program NILAM (Nadi Ilmu Amalan Membaca)', ['NILAM']],
            ['TIMSS & PISA', 'TIMSS dan PISA', ['TIMMS dan PISA']],
            ['Special Tasks', 'Tugas-Tugas Khas', ['Special Duties', 'Tugas Khas']],
            ['Community Service', 'Khidmat Masyarakat'],
            ['School Service', 'Perkhidmatan', ['School Role', 'Service', 'Jawatan Sekolah']],
            ['Other Programmes', 'Lain-lain Program'],
        ];

        /* ---------- Special award / Anugerah Khas (Jadual 14) ---------- */
        $d['special_award'] = [
            ['National Youth Award - Gold', 'Anugerah Remaja Perdana (ARP) KBS - Emas'],
            ['National Youth Award - Silver', 'Anugerah Remaja Perdana (ARP) KBS - Perak'],
            ['National Youth Award - Bronze', 'Anugerah Remaja Perdana (ARP) KBS - Gangsa'],
            ['Malaysia Future Leaders School (MFLS) - Tier 3', 'Peserta Malaysia Future Leaders School (MFLS) - Tier 3'],
            ['Malaysia Future Leaders School (MFLS) - Tier 2', 'Peserta Malaysia Future Leaders School (MFLS) - Tier 2'],
            ['King\'s Scout', 'Pengakap Raja'],
            ['Queen\'s Guide', 'Pandu Puteri Raja'],
            ['Puteri Az-Zahraa (PPIM)', 'Puteri Az-Zahra - PPIM'],
            ['Grand Prior (SJAM)', 'Grand Prior - SJAM'],
            ['Special Co-Curricular & Sports Award - National', 'Anugerah Khas Kokurikulum dan Sukan - Peringkat Kebangsaan'],
            ['Special Co-Curricular & Sports Award - State', 'Anugerah Khas Kokurikulum dan Sukan - Peringkat Negeri'],
            ['Special Co-Curricular & Sports Award - District', 'Anugerah Khas Kokurikulum dan Sukan - Peringkat Zon/Daerah/Bahagian'],
            ['Special Co-Curricular & Sports Award - School', 'Anugerah Khas Kokurikulum dan Sukan - Peringkat Sekolah'],
            ['Non-MOE International Participation - Gold', 'Penyertaan Antarabangsa Bukan Anjuran KPM - Emas'],
            ['Non-MOE International Participation - Silver', 'Penyertaan Antarabangsa Bukan Anjuran KPM - Perak'],
            ['Non-MOE International Participation - Bronze', 'Penyertaan Antarabangsa Bukan Anjuran KPM - Gangsa'],
            ['Equivalent Special Recognition - National', 'Anugerah/Penghargaan Khas Yang Setara - Peringkat Kebangsaan'],
            ['Equivalent Special Recognition - State', 'Anugerah/Penghargaan Khas Yang Setara - Peringkat Negeri'],
            ['Equivalent Special Recognition - District', 'Anugerah/Penghargaan Khas Yang Setara - Peringkat Zon/Daerah/Bahagian'],
            ['Olympic / Commonwealth / Asian / SEA Games', 'Sukan Olimpik / Komanwel / Asia / Asia Tenggara'],
        ];

        /* ---------- School service / Perkhidmatan (Jadual 13) ---------- */
        $d['school_role'] = [
            ['Head Boy / Head Girl', 'Ketua Murid'],
            ['Deputy Head Boy / Head Girl', 'Timbalan / Penolong Ketua Murid'],
            ['Monitors / Main Committee Member', 'Pengawas / Ketua Asrama / Ketua PRS / Pengerusi Badan Perkhidmatan'],
            ['Assistant Monitors / Sub-Committee', 'Penolong Ketua Asrama / Pengawas Pusat Sumber'],
            ['Class Committee Member', 'AJK Utama Badan Perkhidmatan / Ketua Kelas / Ketua Tingkatan'],
            ['Assistant Class Committee Member', 'AJK Kecil Biro / Penolong Ketua Kelas / Penolong Ketua Bilik'],
            ['Prefect', 'Pengawas'],
            ['Head of Hostel', 'Ketua Asrama'],
            ['Head of Peer Support (PRS)', 'Ketua PRS', ['Head of Peer Support']],
            ['Peer Support (PRS)', 'PRS', ['Peer Support']],
            ['Volunteer', 'Sukarelawan'],
        ];

        /* ---------- TIMSS & PISA (Jadual 18) ---------- */
        $d['timss'] = [
            ['International Level - Excellent', 'Penyertaan peringkat Antarabangsa - tahap cemerlang'],
            ['International Level', 'Penyertaan peringkat Antarabangsa'],
            ['National Level', 'Penyertaan peringkat Kebangsaan'],
        ];

        /* ---------- Special tasks / Tugas-Tugas Khas (Jadual 19) ---------- */
        $d['special_task'] = [
            ['National Level Performance', 'Peserta/Atlet persembahan padang, perarakan, perbarisan peringkat Kebangsaan'],
            ['State Level Parade', 'Peserta persembahan padang, perarakan dan perbarisan peringkat Negeri'],
            ['Volunteer - Local International Event', 'Sukarelawan program peringkat antarabangsa yang dianjurkan dalam negara'],
            ['Audience/Supporters - Local International Event', 'Penyokong / kumpulan sorak program antarabangsa yang dianjurkan dalam negara'],
        ];

        /* ---------- Community service / Khidmat Masyarakat (Jadual 15) ---------- */
        $d['community_service'] = [
            ['Neighbourhood / Community Activity', 'Aktiviti Kejiranan/Komuniti'],
            ['Environmental Activity', 'Aktiviti Alam Sekitar'],
            ['Disaster Relief Activity', 'Aktiviti Bencana Alam'],
            ['Department / Agency Service Activity', 'Aktiviti Khidmat Jabatan/Agensi'],
            ['Culture / Arts / Integration Activity', 'Aktiviti Kebudayaan/Kesenian/Integrasi'],
            ['Spiritual Activity', 'Aktiviti Kerohanian'],
            ['Humanitarian Activity', 'Aktiviti Insaniah'],
        ];

        /* ---------- Status ---------- */
        $d['status'] = [
            ['Approved', 'Disahkan', ['Verified']],
            ['Pending', 'Menunggu pengesahan'],
            ['Rejected', 'Ditolak'],
            ['Present', 'Hadir'],
            ['Absent', 'Tidak hadir'],
             ['Complete', 'Lengkap'],
            ['Incomplete', 'Tidak Lengkap'],
            ['Not Registered', 'Tidak Berdaftar'],
        ];

        /* ---------- Activities: uniform bodies (Jadual 24), sports (Jadual 25), clubs (Jadual 23) ---------- */
        $d['activity'] = [
            ['United Cadet Force (Army) - PKBM (D)', 'Pasukan Kadet Bersatu (Darat) - PKBM (D)', ['PKBM Army', 'PKBM Darat', 'PKBM (D)']],
            ['United Cadet Force (Navy) - PKBM (L)', 'Pasukan Kadet Bersatu (Laut) - PKBM (L)', ['PKBM Navy', 'PKBM Laut', 'PKBM (L)']],
            ['United Cadet Force (Air) - PKBM (U)', 'Pasukan Kadet Bersatu (Udara) - PKBM (U)', ['PKBM Air', 'PKBM Udara', 'PKBM (U)']],
            ['Police Cadet Corps', 'Pasukan Kor Kadet Polis', ['Police Cadet', 'Kadet Polis']],
            ['Malaysian Fire and Rescue Cadet Force (JBPM)', 'Pasukan Kadet Bomba dan Penyelamat Malaysia', ['Fire and Rescue Cadet', 'Fire & Rescue Cadet', 'Kadet Bomba', 'JBPM']],
            ['School Civil Defence Cadet Force (KASPA)', 'Pasukan Kadet Sekolah Pertahanan Awam (KASPA)', ['Civil Defence Cadet', 'Kadet Pertahanan Awam', 'APM', 'KASPA']],
            ['Correctional Cadet Force', 'Pasukan Kadet Koreksional', ['Correctional Cadet', 'Kadet Koreksional']],
            ['School Youth Cadet Force (KRS)', 'Pasukan Kadet Remaja Sekolah', ['School Youth Cadet', 'Kadet Remaja Sekolah', 'KRS']],
            ['Road Transport Department Cadet Force (JPJ)', 'Pasukan Kadet Jabatan Pengangkutan Jalan', ['JPJ Cadet', 'Kadet JPJ', 'JPJ']],
            ['Brass Band', 'Pasukan Pancaragam Brass', ['Pancaragam Brass']],
            ['Malaysia Scout Association', 'Persekutuan Pengakap Malaysia', ['Scout', 'Scouts', 'Pengakap']],
            ['Girl Guides Association of Malaysia', 'Persatuan Pandu Puteri Malaysia', ['Girl Guides', 'Pandu Puteri']],
            ['Malaysian Islamic Girls Movement (PPIM)', 'Pergerakan Puteri Islam Malaysia (PPIM)', ['PPIM', 'Puteri Islam']],
            ['Malaysian Red Crescent Society (BSMM)', 'Bulan Sabit Merah Malaysia (BSMM)', ['BSMM', 'BSSM', 'Red Crescent', 'Bulan Sabit Merah']],
            ['St. John Ambulance of Malaysia (SJAM)', 'St. John Ambulans Malaysia', ['SJAM', 'St John Ambulance']],
            ['Boys\' Brigade Malaysia', 'Briged Putera Malaysia (Boys Brigade)', ['Boys Brigade', 'Briged Putera']],
            ['Girls\' Brigade Malaysia', 'Briged Puteri Malaysia (Girls Brigade)', ['Girls Brigade', 'Briged Puteri']],
            ['Joyful Vanguard', 'Joyful Vanguard'],
            ['RIMAP Malaysia Association', 'Persatuan RIMAP Malaysia', ['RIMAP']],
            ['Malaysia Bakti Brigade', 'Briged Bakti Malaysia', ['Briged Bakti']],
            ['Silat', 'Silat'],
            ['Taekwondo', 'Taekwondo'],
            ['Karate-do', 'Karate-do', ['Karate']],
            ['Silambam', 'Silambam'],
            ['Kalaripayat', 'Kalaripayat'],
            ['Wushu', 'Wusyu', ['Wusyu']],
            ['Tai Chi', 'Taici', ['Taichi']],
            ['Aikido', 'Aikido'],
            ['Muay Thai', 'Muaythai', ['Muaythai']],
            ['Ninjutsu', 'Ninjitsu', ['Ninjitsu']],
            ['Kendo', 'Kendo'],
            ['Kuntau', 'Kuntau'],
            ['Tang Soo Do', 'Tang Soo Do'],
            ['Kempo', 'Kempo'],
            ['Others approved by the Sports Commissioner', 'Lain-lain yang diluluskan oleh Pesuruhjaya Sukan'],
            ['Aquatics / Swimming / Diving', 'Akuatik/Renang/Terjun'],
            ['Weightlifting', 'Angkat Berat'],
            ['Boccia', 'Bocce', ['Bocce']],
            ['Badminton', 'Badminton'],
            ['Cycling', 'Basikal'],
            ['Handball', 'Bola Baling'],
            ['Netball', 'Bola Jaring'],
            ['Basketball', 'Bola Keranjang'],
            ['Football', 'Bola Sepak'],
            ['Volleyball', 'Bola Tampar'],
            ['Lawn Bowls', 'Boling Padang'],
            ['Chess', 'Catur'],
            ['Dodgeball', 'Dodgeball'],
            ['Floorball', 'Floorball'],
            ['Frisbee', 'Frisbee'],
            ['Futsal / Blind Futsal', 'Futsal/ Blindfutsal'],
            ['Gymnastics', 'Gimnastik'],
            ['Gimrama', 'Gimrama'],
            ['Goalball', 'Goalball'],
            ['Golf', 'Golf'],
            ['Hockey', 'Hoki'],
            ['Ice Hockey', 'Hoki Ais'],
            ['Kabaddi', 'Kabbadi', ['Kabaddi']],
            ['Cricket', 'Kriket'],
            ['Fencing', 'Lawan Pedang'],
            ['Rope Skipping', 'Lompat Tali'],
            ['Archery', 'Memanah'],
            ['Rowing / Kayak / Dragon Boat', 'Mendayung/ Kayak/ Perahu Naga'],
            ['Athletics', 'Olahraga'],
            ['Sailing', 'Perahu Layar'],
            ['Petanque', 'Petanque'],
            ['Table Tennis', 'Ping Pong', ['Ping Pong']],
            ['Rugby', 'Ragbi'],
            ['Sepak Takraw', 'Sepak Takraw'],
            ['Squash', 'Skuasy'],
            ['Softball', 'Sofbol'],
            ['Extreme Sports', 'Sukan Ekstrem'],
            ['Tennis', 'Tenis'],
            ['Tenpin Bowling', 'Tenpin Bowling'],
            ['Woodball', 'Woodball'],
            ['Electronic Sports (e-Sports)', 'Sukan Elektronik (e-sport)', ['E-sport', 'Esports', 'E-Sports']],
            ['Aero Modelling', 'Aero Modelling'],
            ['Buddhism', 'Agama Buddha'],
            ['Hinduism', 'Agama Hindu'],
            ['Islam', 'Agama Islam'],
            ['Christianity', 'Agama Kristian'],
            ['Accounting', 'Akaun'],
            ['Environment (Form 6)', 'Alam Sekitar T6'],
            ['Astronomy / Falak', 'Astronomi/Falaq'],
            ['Audio Visual (Form 6)', 'Audio Visual T6'],
            ['Avionics', 'Avionik'],
            ['International Languages', 'Bahasa Antarabangsa'],
            ['Arabic Language', 'Bahasa Arab'],
            ['Chinese Language', 'Bahasa Cina'],
            ['Iban Language', 'Bahasa Iban'],
            ['English Language', 'Bahasa Inggeris'],
            ['Japanese Language', 'Bahasa Jepun'],
            ['German Language', 'Bahasa Jerman'],
            ['Kadazan Language', 'Bahasa Kadazan'],
            ['Korean Language', 'Bahasa Korea'],
            ['Malay Language', 'Bahasa Melayu'],
            ['French Language', 'Bahasa Peranchis'],
            ['Tamil Language', 'Bahasa Tamil'],
            ['Language and Literature (Form 6)', 'Bahasa Dan Kesusateraan T6'],
            ['Equestrian', 'Berkuda'],
            ['River Brigade', 'Briged Sungai'],
            ['Cyber Kid', 'Cyber Kid'],
            ['Young Doctors', 'Doktor Muda'],
            ['Young Doctors (Special Education)', 'Doktor Muda Pendidikan Khas'],
            ['Economics', 'Ekonomi'],
            ['Home Economics', 'Ekonomi Rumah Tangga'],
            ['F1 in Schools', 'F1 In School'],
            ['Photography', 'Fotografi'],
            ['Photonics', 'Fotonik'],
            ['Geography', 'Geografi'],
            ['Quran Memorisation (KKQ)', 'Hafazan (Kkq)'],
            ['Innovation / Invention', 'Inovasi/ Rekacipta'],
            ['Interact / Lion / Leo / Rotary', 'Interact/ Lion/ Leo/ Rotary'],
            ['Surveying', 'Juru Ukur'],
            ['Pilot', 'Juruterbang'],
            ['Calligraphy', 'Kaligrafi'],
            ['Catering', 'Katering'],
            ['Culture (Theatre / Drama / Music / Singing)', 'Kebudayaan (Teater/ Drama/ Muzik/ Nyanyian)'],
            ['Beautification / Landscape', 'Kecerian/Landskap'],
            ['Leaderonomics Club', 'Kelab Leaderonomics'],
            ['Malaysiaku Club', 'Kelab Malaysiaku'],
            ['PNB Smart Investment Club', 'Kelab Pelaburan Bijak Pnb'],
            ['Air Youth Club', 'Kelab Remaja Udara'],
            ['Al-Quran Skills', 'Kemahiran Al-Quran'],
            ['Living Skills', 'Kemahiran Hidup'],
            ['Leadership', 'Kepimpinan'],
            ['Career', 'Kerjaya'],
            ['Road Safety', 'Keselamatan Jalanraya'],
            ['Arts and Culture (Form 6)', 'Kesenian Dan Kebudayaan T6'],
            ['Health', 'Kesihatan'],
            ['School Student Finance', 'Kewangan Pelajar Sekolah'],
            ['Recycling', 'Kitar Semula'],
            ['Kompang', 'Kompang'],
            ['Computer / ICT', 'Komputer/Ict'],
            ['School Cooperative', 'Koperasi Sekolah'],
            ['Engineering Drawing', 'Lukisan Kejuruteraan'],
            ['Archery', 'Memanah'],
            ['Fishing', 'Memancing'],
            ['Nadi Huffaz', 'Nadi Huffaz'],
            ['Nadi Qurra\'', 'Nadi Qurra\''],
            ['Numismatics (Coin Collecting)', 'Numesmatik (Mengumpul Syiling)'],
            ['Orchestra', 'Orkestra'],
            ['Chinese Orchestra', 'Orkestra Cina'],
            ['Tourism', 'Pelancongan'],
            ['CIDB Construction', 'Pembinaan Cidb'],
            ['Young Sports Leaders (QM)', 'Pemimpin Muda Sukan (Qm)'],
            ['Crime Prevention', 'Pencegahan Jenayah'],
            ['Nature / Environment Lovers', 'Pencinta Alam/Alam Sekitar'],
            ['Digital Movers - Photography', 'Penggerak Digital - Fotografi'],
            ['Digital Movers - Computer', 'Penggerak Digital - Komputer'],
            ['Digital Movers - Robotics', 'Penggerak Digital - Robotik'],
            ['Consumer', 'Pengguna'],
            ['Commerce', 'Perdagangan'],
            ['Unity', 'Perpaduan'],
            ['Form Six Association', 'Persatuan Tingkatan Enam'],
            ['Agriculture', 'Pertanian'],
            ['Recreation / Expedition', 'Rekreasi/Kembara'],
            ['Swimming', 'Renang'],
            ['Robotics', 'Robotik'],
            ['Rukun Negara', 'Rukun Negara'],
            ['Social Science', 'Sains Kemasyarakatan'],
            ['Science, Technology, Engineering and Mathematics (STEM)', 'Sains, Teknologi, Kejuruteraan Dan Matematik (Stem)'],
            ['History', 'Sejarah'],
            ['History and Patriotism (Form 6)', 'Sejarah Dan Patriotisme T6'],
            ['Visual Arts', 'Seni Visual'],
            ['Art and Khat', 'Seni Dan Khat'],
            ['Stamps and Philately (KESEF)', 'Setem Dan Filateli (Kesef)'],
            ['Civics / Moral', 'Sivik/Moral'],
            ['School Textbook Loan Scheme (SPBT)', 'Skim Pinjaman Buku Teks (Spbt) Sekolah'],
            ['Solar', 'Solar'],
            ['Tarannum and Qiraat', 'Tarannum Dan Qiraat'],
            ['Lion and Dragon Dance', 'Tarian Singa Dan Naga'],
            ['UNESCO', 'Unesco'],
            ['Ulul Albab', 'Ulul Albab'],
            ['Young Entrepreneurs / Business Sprouts', 'Usahawan Muda/Tunas Niaga'],
        ];

        return $d;
    }

    /** Words used to translate free text that has no exact row (e.g. a NILAM description). */
    function pajskLangGlossary(): array
    {
        return [
            ['International', 'Antarabangsa'],
            ['National', 'Kebangsaan'],
            ['State', 'Negeri'],
            ['District', 'Daerah'],
            ['Zone', 'Zon'],
            ['Division', 'Bahagian'],
            ['School', 'Sekolah'],
            ['Gold', 'Emas'],
            ['Silver', 'Perak'],
            ['Bronze', 'Gangsa'],
            ['Stars', 'Bintang'],
            ['Star', 'Bintang'],
            ['Books', 'Buku'],
            ['Book', 'Buku'],
            ['Level', 'Peringkat'],
            ['Champion', 'Johan'],
            ['Runner-up', 'Naib Johan'],
            ['Excellent', 'Cemerlang'],
            ['Participation', 'Penyertaan'],
            ['Hours', 'Jam'],
            ['Hour', 'Jam'],
        ];
    }

    /** Grade table: grade => [English label, Malay label, score range, English statement, Malay statement] */
    function pajskGradeData(): array
    {
        return [
            'A' => ['Excellent', 'Cemerlang', '80 - 100', 'Bravo! You are a highly active, committed individual who shows high personal potential in the activities joined. You should maintain excellent performance and increase effort to succeed in your chosen fields. May this excellence serve as an example to others.', 'Syabas. Anda Seorang Yang Sangat Aktif, Komited Dan Menunjukan Potensi Diri Yang Tinggi Dalam Aktiviti Yang Disertai. Anda Hendaklah Mengekalkan Kecemerlangan Prestasi Dan Mempertingkatkan Usaha Untuk Berjaya Dalam Bidang Yang Diceburi Dan Diminati. Semoga Kecemerlangan Ini Boleh Diteladani Oleh Yang Lain.'],
            'B' => ['Credit', 'Kepujian', '60 - 79.9', 'Congratulations. You are an active, committed individual who shows satisfactory interest in the activities joined. You can improve your personal potential and performance in chosen activities if you give more focus to those activities.', 'Tahniah. Anda Merupakan Seorang Yang Aktif, Komited Dan Menunjukkan Minat Yang Memuaskan Dalam Aktiviti Yang Disertai. Anda Boleh Mempertingkatkan Potensi Diri Dan Prestasi Dalam Aktiviti Yang Diceburi Sekiranya Memberi Lebih Penumpuan Dalam Aktiviti Tersebut.'],
            'C' => ['Good', 'Baik', '40 - 59.9', 'Your involvement and participation in the activities joined are satisfactory. You need and are capable of striving harder to increase your performance to a better achievement level in the activities joined.', 'Penglibatan Dan Penyertaan Anda Dalam Aktiviti Yang Disertai Adalah Memuaskan. Anda Perlu Dan Mampu Untuk Lebih Berusaha Bagi Meningkatkan Prestasi Ke Tahap Pencapaian Yang Lebih Baik Dalam Aktiviti Yang Disertai.'],
            'D' => ['Less Satisfactory', 'Kurang Memuaskan', '20 - 39.9', 'Your involvement is lacking and does not show earnestness in the activities joined. Increase your efforts in the activities joined so that you can achieve a better level of performance.', 'Penglibatan Anda Kurang Dan Tidak Menunjukkan Kesungguhan Dalam Aktiviti Yang Disertai. Tingkatkan Usaha Anda Dalam Aktiviti Yang Disertai Supaya Anda Dapat Mencapai Tahap Prestasi Yang Lebih Baik.'],
            'E' => ['Unsatisfactory', 'Tidak Memuaskan', '19.9 and below', 'Your involvement and achievement level are unsatisfactory in the activities joined. You need to improve your self-motivation to achieve a better level of performance.', 'Penglibatan Dan Tahap Pencapaian Anda Tidak Memuaskan Dalam Aktiviti Yang Disertai. Anda Perlu Mempertingkatkan Motivasi Diri Untuk Mencapai Tahap Prestasi Yang Lebih Baik.'],
            'TL' => ['Not Executed', 'Tidak Laksana', '-', 'Did not execute activities.', 'Tidak Laksana Aktiviti.'],
        ];
    }

    function pajskGradeNotAvailable(): array
    {
        return ['The result for this academic year is not available yet. It is calculated once your Club, Uniform Body and Sport are approved by your teacher.', 'Keputusan bagi tahun akademik ini belum tersedia. Ia dikira selepas Kelab, Badan Beruniform dan Sukan anda disahkan oleh guru.'];
    }

    /* ==========================================================================
       2. LOOK-UP ENGINE
       ========================================================================== */

    /** lower case, same dash, one space, no space around "/" so "A / B" equals "A/B". */
    function pajskLangNorm(string $text): string
    {
        $text = strtolower(trim($text));
        $text = str_replace(["\xE2\x80\x93", "\xE2\x80\x94"], '-', $text);
        $text = preg_replace('/\s*\/\s*/', '/', $text);
        $text = preg_replace('/\s+/', ' ', $text);
        return trim((string)$text);
    }

    /** Builds section => normalised spelling => entry (English and Malay spellings both point to the same entry). */
    function pajskLangIndex(): array
    {
        static $idx = null;
        if ($idx !== null) {
            return $idx;
        }
        $idx = [];
        foreach (pajskLangData() as $section => $rows) {
            $idx[$section] = [];
            foreach ($rows as $row) {
                $entry = ['en' => $row[0], 'ms' => $row[1], 'ctx' => $row[3] ?? []];
                $spellings = array_merge([$row[0], $row[1]], $row[2] ?? []);
                foreach ($spellings as $spelling) {
                    $n = pajskLangNorm((string)$spelling);
                    if ($n !== '' && !isset($idx[$section][$n])) {
                        $idx[$section][$n] = $entry;
                    }
                }
            }
        }
        return $idx;
    }

    /**
     * Finds an entry in one section map. Order: exact text, text without (brackets),
     * then each part of a "Malay / English" text (the longest matching part wins).
     */
    function pajskLangLookup(array $map, string $text): ?array
    {
        $n = pajskLangNorm($text);
        if ($n === '') {
            return null;
        }
        if (isset($map[$n])) {
            return $map[$n];
        }

        $plain = pajskLangNorm((string)preg_replace('/\s*\([^)]*\)/', '', $text));
        if ($plain !== '' && isset($map[$plain])) {
            return $map[$plain];
        }

        if (strpos($text, '/') !== false) {
            $best = null;
            $bestLen = 0;
            foreach (preg_split('/\s*\/\s*/', $text) as $part) {
                $candidates = [
                    pajskLangNorm($part),
                    pajskLangNorm((string)preg_replace('/\s*\([^)]*\)/', '', $part)),
                ];
                foreach ($candidates as $p) {
                    if ($p !== '' && isset($map[$p]) && strlen($p) > $bestLen) {
                        $best = $map[$p];
                        $bestLen = strlen($p);
                    }
                }
            }
            if ($best !== null) {
                return $best;
            }
        }
        return null;
    }

    /** Entry ['en','ms','ctx'] from ONE section, or null. $context lets a row change its Malay (e.g. Uniform Body). */
    function pajskFind(string $section, $text, string $context = ''): ?array
    {
        $text = trim((string)$text);
        if ($text === '' || $text === '-' || strtoupper($text) === 'N/A') {
            return null;
        }
        $idx = pajskLangIndex();
        if (!isset($idx[$section])) {
            return null;
        }
        $entry = pajskLangLookup($idx[$section], $text);
        if ($entry === null) {
            return null;
        }
        if ($context !== '' && !empty($entry['ctx'][$context])) {
            $entry['ms'] = $entry['ctx'][$context];
        }
        return $entry;
    }

    /** Looks through every section (used when the caller does not know the section). */
    function pajskFindAny($text, string $context = ''): ?array
    {
        static $order = ['label', 'domain', 'level', 'rank', 'position', 'commitment', 'service',
            'extra_element', 'special_award', 'school_role', 'timss', 'special_task',
            'community_service', 'involvement_type', 'status', 'activity'];
        foreach ($order as $section) {
            $entry = pajskFind($section, $text, $context);
            if ($entry !== null) {
                return $entry;
            }
        }
        return null;
    }

    /** Word-by-word fallback for free text. Returns null when no word could be translated. */
    function pajskFreeText($text): ?string
    {
        $text = trim((string)$text);
        if ($text === '' || $text === '-' || strtoupper($text) === 'N/A') {
            return null;
        }
        static $rows = null;
        if ($rows === null) {
            $rows = pajskLangGlossary();
            usort($rows, function ($a, $b) {
                return strlen($b[0]) <=> strlen($a[0]);
            });
        }
        $count = 0;
        $out = $text;
        foreach ($rows as $r) {
            $n = 0;
            $out = preg_replace('/\b' . preg_quote($r[0], '/') . '\b/i', $r[1], $out, -1, $n);
            $count += $n;
        }
        return $count > 0 ? $out : null;
    }

    /**
     * Main entry point. Returns ['en' => English (main), 'ms' => Malay (secondary) or null].
     * $section '' or '*' = search every section.
     * A value that is stored in Malay is shown with its English name as the main line.
     */
    function pajskPair(string $section, $text, string $context = ''): array
    {
        $raw = trim((string)$text);
        $entry = ($section === '' || $section === '*') ? pajskFindAny($raw, $context) : pajskFind($section, $raw, $context);
        if ($entry !== null) {
            return ['en' => $entry['en'], 'ms' => $entry['ms']];
        }
        return ['en' => $raw, 'ms' => pajskFreeText($raw)];
    }

    /** Malay only (kept for the old bm_translate() calls). */
    function bm_translate($text): ?string
    {
        $p = pajskPair('*', $text);
        if ($p['ms'] === null || pajskLangNorm($p['ms']) === pajskLangNorm($p['en'])) {
            return null;
        }
        return $p['ms'];
    }

    /* ==========================================================================
       3. HTML HELPERS  (English line = .bi-en, Malay line = .bi-ms)
       ========================================================================== */

    function pajskSameText(?string $a, ?string $b): bool
    {
        return pajskLangNorm((string)$a) === pajskLangNorm((string)$b);
    }

    /** English line (bold) + Malay line (small, blue). $suffix e.g. " (14)". */
    function pajskBiHtml(array $pair, string $suffix = '', bool $key = false): string
    {
        $en = trim((string)($pair['en'] ?? ''));
        if ($en === '' || $en === 'N/A') {
            return '<span>-</span>';
        }
        $ms = $pair['ms'] ?? null;
        $cls = $key ? 'bi-en bi-key' : 'bi-en';
        $html = '<span class="' . $cls . '">' . htmlspecialchars($en) . $suffix . '</span>';
        if ($ms !== null && $ms !== '' && !pajskSameText($ms, $en)) {
            $html .= '<small class="bi-ms">' . htmlspecialchars($ms) . $suffix . '</small>';
        }
        return $html;
    }

    /** Dual cell for one section. */
    function bi_in(string $section, $value, string $suffix = '', bool $key = false, string $context = ''): string
    {
        return pajskBiHtml(pajskPair($section, $value, $context), $suffix, $key);
    }

    /** Old name: searches every section. */
    function bi($en, string $suffix = '', bool $strongEn = false): string
    {
        return bi_in('*', $en, $suffix, $strongEn);
    }

    function bi_label($label, string $suffix = ''): string
    {
        return bi_in('label', $label, $suffix);
    }

    function bi_activity($name): string
    {
        return bi_in('activity', $name);
    }

    /** $category = 'Club' | 'Sport' | 'Uniform Body' (Registered Member is "Ahli Biasa" in uniform bodies). */
    function bi_position($title, string $category = ''): string
    {
        return bi_in('position', $title, '', false, $category);
    }

    /** Commitment / service items: "MANAGING ACTIVITIES (3), ..." and "Mengurus Aktiviti (3), ..." */
    function bi_list(array $items, string $section = '*'): string
    {
        if (empty($items)) {
            return '<span>-</span>';
        }
        $en = [];
        $ms = [];
        foreach ($items as $it) {
            $p = pajskPair($section, $it['label'] ?? '');
            $sc = ' (' . number_format((float)($it['score'] ?? 0), 0) . ')';
            $en[] = htmlspecialchars($p['en']) . $sc;
            $ms[] = htmlspecialchars($p['ms'] ?? $p['en']) . $sc;
        }
        return '<span class="bi-en">' . implode(', ', $en) . '</span><small class="bi-ms">' . implode(', ', $ms) . '</small>';
    }

    /** Participation level + score:  STATE (14)  /  Negeri (14) */
    function bi_level($level, $score): string
    {
        if ($level === null || $level === '') {
            return '';
        }
        $p = pajskPair('level', $level);
        $p['en'] = strtoupper($p['en']);
        return pajskBiHtml($p, ' (' . number_format((float)$score, 0) . ')', true);
    }

    /** Achievement:  1ST PLACE [STATE] (14)  /  Johan [Negeri] (14) */
    function bi_achievement($rank, $level, $score): string
    {
        if ($rank === null || $rank === '') {
            return '<span>-</span>';
        }
        $r = pajskPair('rank', $rank);
        $l = pajskPair('level', $level);
        $sc = ' (' . number_format((float)$score, 0) . ')';
        $en = strtoupper($r['en']) . ' [' . strtoupper($l['en']) . ']' . $sc;
        $ms = ($r['ms'] ?? $r['en']) . ' [' . ($l['ms'] ?? $l['en']) . ']' . $sc;
        return '<span class="bi-en bi-key">' . htmlspecialchars($en) . '</span><small class="bi-ms">' . htmlspecialchars($ms) . '</small>';
    }

    /** Which dictionary section describes an extra-curricular element. */
    function pajskExtraSection($elementType): string
    {
        $e = pajskFind('extra_element', $elementType);
        $en = $e !== null ? $e['en'] : '';
        switch ($en) {
            case 'Special Award':      return 'special_award';
            case 'TIMSS & PISA':       return 'timss';
            case 'Special Tasks':      return 'special_task';
            case 'Community Service':  return 'community_service';
            case 'School Service':     return 'school_role';
            default:                   return '*';
        }
    }

    /** Extra-curricular cell: element + description + score */
    function extra_cell($item): string
    {
        if (!$item) {
            return '<span>-</span>';
        }
        $type = trim((string)($item['element_type'] ?? ''));
        $html = bi_in('extra_element', $type);
        $desc = trim((string)($item['description'] ?? ''));
        if ($desc !== '') {
            $html .= bi_in(pajskExtraSection($type), $desc);
        }
        $html .= '<strong class="score-tag bi-key">(' . number_format((float)($item['extra_score'] ?? 0), 0) . ')</strong>';
        return $html;
    }

    /** Plain "English / Malay" text for form labels, e.g. "Commitment / Komitmen". */
    function pajskDual(string $label, string $section = 'label', string $sep = ' / '): string
    {
        $p = pajskPair($section, $label);
        $out = htmlspecialchars($p['en']);
        if ($p['ms'] !== null && $p['ms'] !== '' && !pajskSameText($p['ms'], $p['en'])) {
            $out .= $sep . htmlspecialchars($p['ms']);
        }
        return $out;
    }

    /** Table heading: English + <small>Malay</small> */
    function pajskHead(string $label, string $section = 'label'): string
    {
        $p = pajskPair($section, $label);
        $out = htmlspecialchars($p['en']);
        if ($p['ms'] !== null && $p['ms'] !== '' && !pajskSameText($p['ms'], $p['en'])) {
            $out .= '<small>' . htmlspecialchars($p['ms']) . '</small>';
        }
        return $out;
    }

    /** Inline "English <small>/ Malay</small>" for checkbox / option text. */
    function pajskInline(string $section, $text, string $context = ''): string
    {
        $p = pajskPair($section, $text, $context);
        $out = htmlspecialchars($p['en']);
        if ($p['ms'] !== null && $p['ms'] !== '' && !pajskSameText($p['ms'], $p['en'])) {
            $out .= ' <small style="color:#2861C9;font-weight:500;">/ ' . htmlspecialchars($p['ms']) . '</small>';
        }
        return $out;
    }

    /** Plain text (no HTML) "English / Malay" for <option> text. */
    function pajskPlain(string $section, $text, string $context = ''): string
    {
        $p = pajskPair($section, $text, $context);
        if ($p['ms'] !== null && $p['ms'] !== '' && !pajskSameText($p['ms'], $p['en'])) {
            return $p['en'] . ' / ' . $p['ms'];
        }
        return $p['en'];
    }

    /** Text for the CSS  content: "..."  of the printed slip header. */
    function pajskPrintHeaderCss($year): string
    {
        $one = function (string $key): string {
            $p = pajskPair('label', $key);
            return strtoupper($p['en']) . ' / ' . strtoupper((string)$p['ms']);
        };
        $session = pajskPair('label', 'Academic Session');
        $lines = [
            $one('Ministry of Education Malaysia'),
            $one('Physical Activity, Sports and Co-curriculum Assessment Reporting'),
            strtoupper($session['en']) . ' ' . (int)$year . ' / ' . strtoupper((string)$session['ms']) . ' ' . (int)$year,
        ];
        // strip quotes / backslashes from each line, then join with the CSS new-line escape
        $lines = array_map(function ($l) {
            return str_replace(['"', '\\'], '', $l);
        }, $lines);
        return implode('\A ', $lines);
    }

    /* ==========================================================================
       4. GRADE (Jadual 22 and "Huraian Gred")
       ========================================================================== */
    function pajskGradeInfo(string $grade): array
    {
        $g = strtoupper(trim($grade));
        if ($g === 'F') {
            $g = 'E';
        }
        $all = pajskGradeData();
        if (isset($all[$g])) {
            $r = $all[$g];
            return ['grade' => $g, 'label_en' => $r[0], 'label_ms' => $r[1], 'range' => $r[2],
                    'statement_en' => $r[3], 'statement_ms' => $r[4]];
        }
        $na = pajskGradeNotAvailable();
        return ['grade' => '-', 'label_en' => '', 'label_ms' => '', 'range' => '',
                'statement_en' => $na[0], 'statement_ms' => $na[1]];
    }

    /** [English statement, Malay statement] */
    function pajskGradeStatements(string $grade): array
    {
        $i = pajskGradeInfo($grade);
        return [$i['statement_en'], $i['statement_ms']];
    }

    /** "EXCELLENT / Cemerlang" or '' when there is no grade yet. */
    function pajskGradeLabel(string $grade): string
    {
        $i = pajskGradeInfo($grade);
        if ($i['label_en'] === '') {
            return '';
        }
        return htmlspecialchars($i['label_en']) . ' / ' . htmlspecialchars($i['label_ms']);
    }

    /* ==========================================================================
       5. COVERAGE CHECK  (see pajsk_lang_check.php)
       Returns every key of score_matrix.php that has no translation.
       ========================================================================== */
    function pajskLangAudit(): array
    {
        $missing = [];
        $check = function (string $section, array $keys) use (&$missing) {
            foreach ($keys as $k) {
                $e = pajskFind($section, (string)$k);
                if ($e === null || $e['ms'] === '') {
                    $missing[] = [$section, (string)$k];
                }
            }
        };
        $matrix = function (string $name): array {
            return defined($name) ? array_keys(constant($name)) : [];
        };

        $check('commitment', $matrix('PAJSK_COMMITMENT_MATRIX'));
        $check('service', $matrix('PAJSK_SERVICE_CONTRIBUTION_MATRIX'));
        $check('special_award', $matrix('PAJSK_SPECIAL_AWARDS_MATRIX'));
        $check('school_role', $matrix('PAJSK_EXTRACURRICULAR_SERVICE_MATRIX'));
        $check('timss', $matrix('PAJSK_TIMSS_PISA_MATRIX'));
        $check('special_task', $matrix('PAJSK_SPECIAL_TASKS_MATRIX'));
        $check('level', array_merge($matrix('PAJSK_INVOLVEMENT_MATRIX'), $matrix('PAJSK_ACHIEVEMENT_MATRIX')));
        if (defined('PAJSK_ACHIEVEMENT_MATRIX')) {
            $check('rank', array_keys(constant('PAJSK_ACHIEVEMENT_MATRIX')['International']));
        }
        if (function_exists('pajskUniformGroups')) {
            foreach (pajskUniformGroups() as $group) {
                $check('position', $group['teacher']);
                $check('position', $group['student']);
            }
        }
        return $missing;
    }
}