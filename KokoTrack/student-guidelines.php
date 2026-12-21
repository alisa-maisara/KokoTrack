<?php
session_start();
require_once 'db_conn.php';
require_once 'includes/student_data.php';

$currentPage = basename($_SERVER['PHP_SELF']);
$pageTitle = 'GUIDELINES';
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>KokoTrack - Student Guidelines & PAJSK Manual</title>
    <link rel="stylesheet" href="css/student-guidelines.css">
    <link rel="stylesheet" href="css/layout.css">
    <link rel="stylesheet" href="css/ui.css">
    <link rel="stylesheet" href="css/student-guidelines-improved.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
</head>

<body>

    <div class="dashboard-layout">
        <?php include 'includes/sidebar.php'; ?>

        <main class="main-content" id="mainContent">

            <?php include 'includes/topbar.php'; ?>

            <div class="dashboard-content">

                <!-- PAGE HEADER -->
                <div class="page-heading">
                    <div>
                        <h1>Official PAJSK Guidelines & Student Manual</h1>
                        <p class="sub-lang">Panduan Rasmi PAJSK & Manual Penggunaan Portal Murid</p>
                    </div>
                </div>

                <!-- 1. PORTAL NAVIGATION -->
                <div class="dashboard-card">
                    <div class="card-header">
                        <h2><i class="fa-solid fa-compass"></i> 1. Navigating Your KokoTrack Portal</h2>
                        <p class="sub-lang">Navigasi Portal Murid KokoTrack</p>
                    </div>
                    <div class="card-body">
                        <ul class="nav-guide-list">
                            <li>
                                <strong>Dashboard (Papan Pemuka):</strong> 
                                View your Overall Grade & CGPA progress bars, domain scores (Clubs, Uniform, Sports, Ekstra Kurikulum), and the Domain Performance Radar chart.
                                <span class="sub-lang">Lihat Gred Keseluruhan, PNGK (CGPA), markah setiap domain, dan carta radar prestasi.</span>
                            </li>
                            <li>
                                <strong>Forms & Submissions (Borang & Penghantaran):</strong> 
                                Submit activity records, certificates, and check whether your submissions are marked as <em>Pending</em> or <em>Approved</em> by teachers.
                                <span class="sub-lang">Hantar rekod aktiviti, sijil, dan semak status kelulusan guru.</span>
                            </li>
                            <li>
                                <strong>Attendance (Kehadiran):</strong> 
                                See each meeting your teachers recorded as Present or Absent, and your attendance marks out of 40.
                                <span class="sub-lang">Semak kehadiran perjumpaan dan markah kehadiran daripada 40 markah.</span>
                            </li>
                            <li>
                                <strong>My Results (Keputusan Saya):</strong> 
                                View detailed component breakdowns and official assessment transcripts.
                                <span class="sub-lang">Lihat pecahan komponen terperinci dan penyataan keputusan rasmi.</span>
                            </li>
                            <li>
                                <strong>Registration (Pendaftaran):</strong> 
                                Manage or view your active co-curricular domain enrollments.
                                <span class="sub-lang">Urus atau lihat pendaftaran domain kokurikulum yang aktif.</span>
                            </li>
                        </ul>
                    </div>
                </div>

                <!-- 2. PAJSK STRUCTURE & SEGAK -->
                <div class="dashboard-card">
                    <div class="card-header">
                        <h2><i class="fa-solid fa-layer-group"></i> 2. Core Components of PAJSK & SEGAK Assessment</h2>
                        <p class="sub-lang">Komponen Teras Pentaksiran PAJSK & Ujian SEGAK KPM</p>
                    </div>
                    <div class="card-body">
                        <div class="pajsk-components-grid">
                            <div class="component-card component-segak">
                                <div class="comp-header">
                                    <span class="comp-tag">Component 1</span>
                                    <h3>SEGAK Physical Test</h3>
                                    <span class="sub-lang">Ujian Kecergasan SEGAK</span>
                                </div>
                                <div class="comp-body">
                                    <p>SEGAK is a set of Standard Physical Fitness Tests to measure students' health-related physical fitness levels.The fitness components measured in SEGAK 
                                        are contained in the <strong>Primary and Secondary School Physical Education Syllabus.</strong> This test must be administered by Physical Education
                                        teachers and carried out in the months of <strong>March</strong> and <strong>August.</strong> Please refer to the 
                                        <strong>Ikhtisas Circular Letter No. 2/2016: National Physical Fitness Standard for School Students dated 17 February 2016.</strong>

                                    <p class="sub-lang">SEGAK adalah satu set Ujian Standard Kecergasan Fizikal untuk mengukur tahap kecergasan fizikal murid berasakan kesihatan. 
                                        Komponen kecergasan yang diukur dalam Segak terkandung dalam <strong>Sukatam Pelajaran Pendidikan Jasmani Sekolah Rendah dan Menengah</strong>. 
                                        Ujian ini hendaklah ditadbir urus oleh guru Pendidikan Jasmani dan dilaksanakan dalam bulan <strong>Mac</strong> dan <strong>Ogos.</strong> 
                                        Sila rujuk Surat Pekeliling Ikhtisas Bil.2/2016: Standard Kecergasan Fizikal Kebangsaan Untuk Murid Sekolah bertarikh 17 Februari 2016.</p>
                                </div>
                            </div>

                            <div class="component-card component-koko">
                                <div class="comp-header">
                                    <span class="comp-tag">Component 2</span>
                                    <h3>Co-Curriculum</h3>
                                    <span class="sub-lang">Aktiviti Kokurikulum</span>
                                </div>
                                <div class="comp-body">
                                    <p>Mandatory participation in 3 domains: Clubs/Associations, Uniform Bodies, and Sports/Games. Only the <strong>highest 2 domain</strong> count toward your final score (10% merit for IPTA/UA entry).</p>
                                    <p class="sub-lang">Wajib sertai Kelab, Badan Beruniform & Sukan. 2 markah tertinggi diambil kira untuk merit 10% kemasukan IPTA/UA.</p>
                                </div>
                            </div>

                            <div class="component-card component-extra">
                                <div class="comp-header">
                                    <span class="comp-tag">Component 3</span>
                                    <h3>Extra-Curriculum</h3>
                                    <span class="sub-lang">Ekstra Kurikulum</span>
                                </div>
                                <div class="comp-body">
                                    <p>Extra-curricular is a beneficial voluntary activity during or outside school hours, aimed at developing commendable personal character. 
                                    The marks obtained from this field will be added to the highest average mark of <strong>2 out of 3 co-curricular activities</strong>, 
                                    whether Clubs/Associations, Uniformed Bodies, or Sports/Games. Only the <strong>highest mark</strong> is taken from one of the <strong>six (6)</strong> elements (up to 10 bonus marks).</p>
</p>
                                    <p class="sub-lang">Ekstra kurikulum merupakan satu kegiatan sukarela yang bermanfaat pada atau di
                                    luar waktu persekolahan, ke arah pembentukan peribadi yang terpuji. Markah yang
                                    diperoleh daripada bidang ini akan dicampurkan dengan markah tertinggi purata <strong>2
                                    daripada 3 aktiviti</strong>kokurikulum sama ada Kelab/Persatuan, Pasukan Badan
                                    Beruniform atau Sukan/Permainan. Hanya <strong>markah tertinggi sahaja</strong> yang diambil
                                    daripada salah satu <strong>enam (6)</strong> elemen(sehingga 10 markah bonus).</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 3. SCORING BREAKDOWN & INVOLVEMENT LEVELS -->
                <div class="dashboard-card">
                    <div class="card-header">
                        <h2><i class="fa-solid fa-list-check"></i> 3. Co-Curricular Element Breakdown & Involvement Levels (I, II, III)</h2>
                        <p class="sub-lang">Pecahan Elemen Kokurikulum (Skala 110 Markah Tukar ke 100%) & Tahap Penglibatan</p>
                    </div>
                    <div class="card-body">
                        <div class="elements-grid">

                            <!-- Element 1: Attendance -->
                            <div class="element-box">
                                <div class="element-head">
                                    <div>
                                        <h3>1. Attendance / Kehadiran</h3>
                                        <span class="element-max">Max 40 Marks</span>
                                    </div>
                                    <span class="element-badge">12 Meetings / 36 Hrs</span>
                                </div>
                                <div class="element-body">
                                    <p>Requires at least 12 meetings per year (3 hours per meeting = 36 hours total) for maximum marks. Marks are calculated incrementally (3.33 marks per session up to 40 marks).</p>
                                    <p class="sub-lang">Memerlukan sekurang-kurangnya 12 perjumpaan setahun (36 jam) untuk 40 markah penuh (3.33 markah bagi setiap perjumpaan).</p>
                                </div>
                            </div>

                            <!-- Element 2: Involvement Levels (Full Width Grid Span) -->
                            <div class="element-box full-width">
                                <div class="element-head">
                                    <div>
                                        <h3>2. Involvement / Penglibatan</h3>
                                        <span class="element-max">Max 20 Marks</span>
                                    </div>
                                    <span class="element-badge badge-accent">Tiered Levels (I, II, III)</span>
                                </div>
                                <div class="element-body">
                                    <p style="margin-bottom: 12px;">Marks are allocated based on competition tier (International down to District level) and participation depth:</p>
                                    
 <div class="involvement-levels-wrapper">
                                        <!-- Level I -->
                                        <div class="level-card">
                                            <div class="level-header">
                                                <span class="level-pill pill-i">Level I</span>
                                                <h4>Participant / Athlete (Penglibatan I)</h4>
                                            </div>
                                            <p class="level-desc">Students registered as an athlete or participant in a camp, championship, course, carnival or competition programme.</p>
                                            <p class="level-desc" style="font-style: italic;">Murid yang didaftarkan sebagai atlet / peserta perkhemahan / kejohanan / kursus / karnival / program pertandingan.</p>
                                            <div class="level-scores">
                                                <span><strong>International</strong> (Antarabangsa): 20</span>
                                                <span><strong>National</strong> (Kebangsaan): 17</span>
                                                <span><strong>State</strong> (Negeri): 14</span>
                                                <span><strong>Division</strong> (Bahagian): 12</span>
                                                <span><strong>District</strong> (Daerah): 11</span>
                                            </div>
                                        </div>
 
                                        <!-- Level II -->
                                        <div class="level-card">
                                            <div class="level-header">
                                                <span class="level-pill pill-ii">Level II</span>
                                                <h4>Organizing Committee / Technical (Penglibatan II)</h4>
                                            </div>
                                            <p class="level-desc">Student involvement in activities such as the executive committee, technical staff and intermission performances.</p>
                                            <p class="level-desc" style="font-style: italic;">Penglibatan murid dalam aktiviti seperti: Jawatankuasa Pelaksana, Petugas Teknikal dan Persembahan Selingan.</p>
                                            <div class="level-scores">
                                                <span><strong>International</strong> (Antarabangsa): 15</span>
                                                <span><strong>National</strong> (Kebangsaan): 12</span>
                                                <span><strong>State</strong> (Negeri): 10</span>
                                                <span><strong>Division</strong> (Bahagian): 9</span>
                                                <span><strong>District</strong> (Daerah): 8</span>
                                            </div>
                                        </div>
 
                                        <!-- Level III -->
                                        <div class="level-card">
                                            <div class="level-header">
                                                <span class="level-pill pill-iii">Level III</span>
                                                <h4>Supporter / Crowd (Penglibatan III)</h4>
                                            </div>
                                            <p class="level-desc">Student involvement that helps fill and enliven an event, such as supporters, cheering groups and the like.</p>
                                            <p class="level-desc" style="font-style: italic;">Penglibatan murid yang bersifat meramaikan majlis seperti penyokong, kumpulan sorak dan sebagainya.</p>
                                            <div class="level-scores">
                                                <span><strong>International</strong> (Antarabangsa): 10</span>
                                                <span><strong>National</strong> (Kebangsaan): 8</span>
                                                <span><strong>State</strong> (Negeri): 6</span>
                                                <span><strong>Division</strong> (Bahagian): 5</span>
                                                <span><strong>District</strong> (Daerah): 4</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
 

                            <!-- Element 3: Achievement -->
                            <div class="element-box">
                                <div class="element-head">
                                    <div>
                                        <h3>3. Achievement / Pencapaian</h3>
                                        <span class="element-max">Max 20 Marks</span>
                                    </div>
                                    <span class="element-badge">Top 5 Places</span>
                                </div>
                                <div class="element-body">
                                    <p>Awarded for 1st to 5th place finishes (Johan, Naib Johan, Ketiga, Keempat, Kelima) across recognized competition tiers.</p>
                                    <p class="sub-lang">Nota: Anugerah Tahap Penguasaan Emas/Perak/Gangsa dalam STEM/Seni tidak dikira sebagai markah pencapaian kedudukan.</p>
                                </div>
                            </div>

                            <!-- Element 4: Position -->
                            <div class="element-box">
                                <div class="element-head">
                                    <div>
                                        <h3>4. Position / Jawatan</h3>
                                        <span class="element-max">Max 10 Marks</span>
                                    </div>
                                    <span class="element-badge">Leadership Role</span>
                                </div>
                                <div class="element-body">
                                    <p>Held continuously for at least 7 months. Includes positions like Chairman/Captain (10), Vice Chairman/Secretary (8-7), Committee (6-5), and Active Member (4). Uniform bodies are scored by rank.</p>
                                    <p class="sub-lang">Diberikan bagi jawatan yang disandang sekurang-kurangnya 7 bulan berterusan atau mengikut pangkat Badan Beruniform.</p>
                                </div>
                            </div>

                            <!-- Element 5: Commitment -->
                            <div class="element-box">
                                <div class="element-head">
                                    <div>
                                        <h3>5. Commitment / Komitmen</h3>
                                        <span class="element-max">Max 10 Marks</span>
                                    </div>
                                    <span class="element-badge">Teacher Observation</span>
                                </div>
                                <div class="element-body">
                                    <p>Assessed by advisor teachers across up to 4 selected attributes (e.g., leadership, managing activities, assisting peers, punctuality, earnestness, and teamwork).</p>
                                    <p class="sub-lang">Dinilai oleh Guru Penasihat berdasarkan maksima 4 aspek kepimpinan, sikap, dan kesungguhan murid.</p>
                                </div>
                            </div>

                            <!-- Element 6: Service Contribution -->
                            <div class="element-box">
                                <div class="element-head">
                                    <div>
                                        <h3>6. Service / Khidmat Sumbangan</h3>
                                        <span class="element-max">Max 10 Marks</span>
                                    </div>
                                    <span class="element-badge">School Support</span>
                                </div>
                                <div class="element-body">
                                    <p>Contributions to school activities via direct athletic participation (10 marks), technical assistance (10 marks), intermission performances (8 marks), or parade support (5 marks).</p>
                                    <p class="sub-lang">Sumbangan dalam menjayakan aktiviti atau program di peringkat sekolah.</p>
                                </div>
                            </div>

                        </div>
                    </div>
                </div>

                <!-- 4. EKSTRA KURIKULUM & BONUS CATEGORIES -->
                <div class="dashboard-card">
                    <div class="card-header">
                        <h2><i class="fa-solid fa-award"></i> 4. Extra-Curriculum Bonus Categories (Max 10 Marks)</h2>
                        <p class="sub-lang">Kategori Bonus Ekstra Kurikulum (Markah Tertinggi Daripada 1 Elemen Diambil Kira)</p>
                    </div>
                    <div class="card-body">
                        <div class="extra-categories-grid">
                            <div class="extra-item">
                                <div class="extra-icon"><i class="fa-solid fa-user-shield"></i></div>
                                <div class="extra-info">
                                    <h4>Perkhidmatan (School Services)</h4>
                                    <p>Leadership roles appointed to assist school management.</p>
                                    <p class="sub-lang">Ketua Murid (10) | Timbalan Ketua Murid (8) | Pengawas / Ketua Asrama / PRS / BADAR (7) | Penolong Pengawas / AJK Utama (6-5) | Penolong Ketua Kelas / AJK Kecil (3).</p>
                                </div>
                            </div>

                            <div class="extra-item">
                                <div class="extra-icon"><i class="fa-solid fa-trophy"></i></div>
                                <div class="extra-info">
                                    <h4>Anugerah Khas (Special Awards)</h4>
                                    <p>Recognitions awarded by government agencies or national associations.</p>
                                    <p class="sub-lang">Anugerah Remaja Perdana (Emas 10, Perak 7, Gangsa 5) | MFLS (Tier 3: 7, Tier 2: 4) | Pengakap Raja / Pandu Puteri Raja / Grand Prior (10).</p>
                                </div>
                            </div>

                            <div class="extra-item">
                                <div class="extra-icon"><i class="fa-solid fa-hand-holding-heart"></i></div>
                                <div class="extra-info">
                                    <h4>Khidmat Masyarakat (Community Service)</h4>
                                    <p>Voluntary community projects (Neighborhood, Environment, Disaster Relief, Spiritual).</p>
                                    <p class="sub-lang">Kerja kemasyarakatan sukarela. Setiap 3 jam perkhidmatan layak mendapat 1 markah (sehingga 4 markah).</p>
                                </div>
                            </div>

                            <div class="extra-item">
                                <div class="extra-icon"><i class="fa-solid fa-book-open"></i></div>
                                <div class="extra-info">
                                    <h4>NILAM Reading Program (Program NILAM)</h4>
                                    <p>Cumulative reading recognition mapped to national bonus marks.</p>
                                    <p class="sub-lang">5 Bintang / 600+ buku (Kebangsaan: 10, Negeri: 9, Daerah: 8, Sekolah: 7) hingga 1 Bintang / 120 buku (Daerah: 4, Sekolah: 3).</p>
                                </div>
                            </div>

                            <div class="extra-item">
                                <div class="extra-icon"><i class="fa-solid fa-globe"></i></div>
                                <div class="extra-info">
                                    <h4>TIMSS, PISA & Special Tasks (Tugas-Tugas Khas)</h4>
                                    <p>International benchmark assessments and special national/state performances.</p>
                                    <p class="sub-lang">Penyertaan ujian TIMSS/PISA serta persembahan padang/perbarisan Sambutan Hari Kebangsaan atau Hari Sukan Negara (3 hingga 10 markah).</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 5. GRADING BANDS -->
                <div class="dashboard-card">
                    <div class="card-header">
                        <h2><i class="fa-solid fa-chart-line"></i> 5. Official PAJSK Grading Tiers</h2>
                        <p class="sub-lang">Gred & Tahap Pencapaian PAJSK Kementerian Pendidikan Malaysia</p>
                    </div>
                    <div class="card-body">
                        <div class="grading-table-wrapper">
                            <table class="grading-table">
                                <thead>
                                    <tr>
                                        <th>Grade / Gred</th>
                                        <th>Score Range / Julat Markah</th>
                                        <th>Achievement Tier / Tahap</th>
                                        <th>Official Descriptor / Huraian Gred</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td><span class="grade-badge grade-a">Grade A</span></td>
                                        <td><strong>80.00% – 100.00%</strong></td>
                                        <td>Excellent / <em>Cemerlang</em></td>
                                        <td>
                                            Bravo! You are highly active, committed, and show outstanding personal potential in participated activities.
                                            <span class="sub-lang">Sangat aktif, komited, dan menunjukkan potensi diri yang tinggi dalam aktiviti yang disertai.</span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td><span class="grade-badge grade-b">Grade B</span></td>
                                        <td><strong>60.00% – 79.99%</strong></td>
                                        <td>Credit / <em>Kredit</em></td>
                                        <td>
                                            Congratulations! You are active, committed, and demonstrate satisfactory interest in participated activities.
                                            <span class="sub-lang">Tahniah! Anda aktif, komited, dan menunjukkan minat yang memuaskan dalam aktiviti yang disertai.</span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td><span class="grade-badge grade-c">Grade C</span></td>
                                        <td><strong>40.00% – 59.99%</strong></td>
                                        <td>Good / <em>Baik</em></td>
                                        <td>
                                            Participation is satisfactory. Continuous effort is encouraged to improve performance to a better tier.
                                            <span class="sub-lang">Penglibatan dan penyertaan adalah memuaskan. Perlu lebih berusaha untuk meningkatkan prestasi.</span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td><span class="grade-badge grade-d">Grade D</span></td>
                                        <td><strong>20.00% – 39.99%</strong></td>
                                        <td>Less Satisfactory / <em>Kurang Memuaskan</em></td>
                                        <td>
                                            Participation is lacking and shows a lack of earnestness in participated activities. Increase effort to achieve better results.
                                            <span class="sub-lang">Penglibatan kurang dan tidak menunjukkan kesungguhan dalam aktiviti yang disertai.</span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td><span class="grade-badge grade-e">Grade E</span></td>
                                        <td><strong>0.00% – 19.99%</strong></td>
                                        <td>Unsatisfactory / <em>Tidak Memuaskan</em></td>
                                        <td>
                                            Participation and achievement levels are unsatisfactory. Self-motivation needs improvement to reach better performance.
                                            <span class="sub-lang">Penglibatan dan tahap pencapaian tidak memuaskan. Perlu mempertingkatkan motivasi diri.</span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td><span class="grade-badge grade-tl">TL</span></td>
                                        <td></td>
                                        <td>Not Implement / <em>Tidak Laksana</em></td>
                                        <td>
                                            Exempted from co-curricular activities due to chronic medical conditions, long-term illness, or Special Educational Needs (MBK).
                                            <span class="sub-lang">Dikecualikan daripada aktiviti kerana sakit kronik, berpanjangan, atau Murid Berkeperluan Khas.</span>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            </div>

        </main>

    </div>

    <script>
        const menuButton = document.getElementById("menuButton");
        const sidebar = document.getElementById("sidebar");
        const mainContent = document.getElementById("mainContent");

        if (menuButton && sidebar && mainContent) {
            menuButton.addEventListener("click", function () {
                sidebar.classList.toggle("collapsed");
                mainContent.classList.toggle("expanded");
            });
        }
    </script>

</body>

</html>