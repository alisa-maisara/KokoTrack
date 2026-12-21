<?php
session_start();

// If user is already logged in, redirect them to their respective dashboard
/*
if (isset($_SESSION['user_id']) && isset($_SESSION['role'])) {
    if ($_SESSION['role'] === 'teacher') {
        header("Location: teacher-dashboard.php");
        exit();
    } else if ($_SESSION['role'] === 'student') {
        header("Location: student-dashboard.php");
        exit();
    }
} */
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>KokoTrack · Home</title>
  <link rel="stylesheet" href="css/landingPage.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
</head>
<body class="landing-page">

  <!-- ===== NAVIGATION ===== -->
  <header class="navbar">
    <a href="#home" class="brand">
      <img src="images/kokotrack_navy_transparent.png" alt="KokoTrack logo" class="brand-logo-img">
      <span class="brand-name">KOKOTRACK</span>
    </a>
    <nav class="nav-links">
      <a href="#home" class="active">HOME</a>
      <a href="#pajsk">PAJSK</a>
      <a href="#scoring">SCORING</a>
      <a href="#about">ABOUT</a>
      <a href="#faq">FAQ</a>
      <a href="login.php" class="nav-login">LOGIN</a>
    </nav>
  </header>

  <main>

    <!-- ===== HERO ===== -->
    <section id="home" class="hero">
      <div class="hero-background"></div>
      <div class="hero-overlay"></div>
      <div class="hero-content">
        <img src="images/logo.png" alt="KokoTrack logo" class="malaysia-logo">
        <h1>Welcome to KokoTrack</h1>
        <p class="hero-subtitle">Management &amp; Analysis System for Physical, Sports &amp; Co-curricular Assessment (PAJSK) — Secondary School</p>
        <p class="hero-subtitle-bm">Sistem Pengurusan dan Analisis Pentaksiran Aktiviti Jasmani, Sukan dan Kokurikulum (PAJSK) — Sekolah Menengah</p>
        <p class="hero-description">A web-based platform for students, parents and teachers to record, verify and monitor co-curricular activities, attendance and results in Malaysian secondary schools.</p>
        <div class="hero-buttons">
          <a href="login.php" class="btn btn-primary">STUDENT / PARENT LOGIN</a>
          <a href="login.php?role=teacher" class="btn btn-secondary">TEACHER LOGIN</a>
        </div>

        <div class="hero-stats">
          <div><strong>6</strong><span>assessment elements per domain</span></div>
          <div><strong>10%</strong><span>UPU requirements</span></div>
          <div><strong>12</strong><span>meetings for full attendance marks</span></div>
          <div><strong>3</strong><span>domains: club, uniformed body, sport</span></div>
        </div>
      </div>
    </section>

    <!-- ===== PAJSK IN MALAYSIA ===== -->
    <section id="pajsk" class="pajsk-section">
      <div class="section-heading">
        <p class="section-label">PAJSK IN MALAYSIA</p>
        <h2>What is PAJSK?</h2>
        <p class="bm">Apakah PAJSK?</p>
        <p>PAJSK (Pentaksiran Aktiviti Jasmani, Sukan dan Kokurikulum) is the standard assessment used by the Ministry of Education Malaysia (KPM) in schools to record how students take part in physical, sports and co-curricular activities. It forms part of School-Based Assessment (Pentaksiran Berasaskan Sekolah).</p>
      </div>

      <div class="pajsk-grid">
        <div class="pajsk-card">
          <div class="card-number">01</div>
          <div class="pajsk-icon"><i class="fa-solid fa-person-running"></i></div>
          <h3>SEGAK</h3>
          <p class="bm">Standard Kecergasan Fizikal Kebangsaan</p>
          <p>The national physical fitness test. It is run by Physical Education teachers twice a year, in March and August.</p>
        </div>
        <div class="pajsk-card">
          <div class="card-number">02</div>
          <div class="pajsk-icon"><i class="fa-solid fa-people-group"></i></div>
          <h3>Co-curriculum</h3>
          <p class="bm">Kokurikulum</p>
          <p>Club or society, uniformed body, and sports or games. Students take part in all three, and the two highest marks count.</p>
        </div>
        <div class="pajsk-card">
          <div class="card-number">03</div>
          <div class="pajsk-icon"><i class="fa-solid fa-hand-holding-heart"></i></div>
          <h3>Extra-curriculum</h3>
          <p class="bm">Ekstra Kurikulum</p>
          <p>Voluntary school services, the NILAM reading programme and community service, worth up to 10 bonus marks.</p>
        </div>
      </div>

      <div class="why-grid">
        <div class="why-item">
          <h3>Fair and consistent</h3>
          <p>One national standard, so every school assesses non-academic activities in the same way.</p>
        </div>
        <div class="why-item">
          <h3>Whole-student development</h3>
          <p>It recognises what students contribute beyond their academic results.</p>
        </div>
        <div class="why-item">
          <h3>Higher education</h3>
          <p>PAJSK data is taken into account when students apply to higher-education institutions (IPT).</p>
        </div>
      </div>
    </section>

    <!-- ===== FEATURES ===== -->
    <section class="features-section">
      <div class="section-heading">
        <p class="section-label">KOKOTRACK FEATURES</p>
        <h2>Streamlined PAJSK management</h2>
        <p class="bm">Pengurusan PAJSK yang lebih teratur</p>
        <p>Designed to simplify co-curricular record keeping and performance tracking.</p>
      </div>
      <div class="feature-grid">
        <div class="feature-card">
          <div class="feature-icon"><i class="fa-solid fa-folder-open"></i></div>
          <div>
            <h3>Digital Record Management</h3>
            <p>Store and manage student co-curricular records in one organised digital system.</p>
          </div>
        </div>
        <div class="feature-card">
          <div class="feature-icon"><i class="fa-solid fa-calculator"></i></div>
          <div>
            <h3>Automated Score Calculation</h3>
            <p>Reduce manual work by automatically processing PAJSK-related marks.</p>
          </div>
        </div>
        <div class="feature-card">
          <div class="feature-icon"><i class="fa-solid fa-calendar-check"></i></div>
          <div>
            <h3>Attendance Records</h3>
            <p>Teachers record each meeting, and students can see every meeting marked present or absent.</p>
          </div>
        </div>
        <div class="feature-card">
          <div class="feature-icon"><i class="fa-solid fa-circle-check"></i></div>
          <div>
            <h3>Teacher Verification</h3>
            <p>Registrations, positions and certificates are checked by the advisor teacher before they count.</p>
          </div>
        </div>
        <div class="feature-card">
          <div class="feature-icon"><i class="fa-solid fa-chart-pie"></i></div>
          <div>
            <h3>Performance Visualisation</h3>
            <p>Understand student performance through clear charts and meaningful summaries.</p>
          </div>
        </div>
        <div class="feature-card">
          <div class="feature-icon"><i class="fa-solid fa-chart-line"></i></div>
          <div>
            <h3>Progress Monitoring</h3>
            <p>Track student development and identify performance patterns effectively.</p>
          </div>
        </div>
      </div>
    </section>

    <!-- ===== SCORING ===== -->
    <section id="scoring" class="scoring-section">
      <div class="section-heading">
        <p class="section-label">SCORING</p>
        <h2>How marks are calculated</h2>
        <p class="bm">Cara pengiraan markah</p>
        <p>Each co-curricular domain is marked out of 110 raw marks across six elements, then converted to 100%. Setiap domain kokurikulum dinilai daripada 110 markah mentah merentasi enam elemen, kemudian ditukar kepada 100%.</p>
      </div>

      <div class="scoring-grid">
        <div class="table-card">
          <table class="data-table">
            <thead>
              <tr>
                <th>Element</th>
                <th class="num">Max marks</th>
                <th>Based on</th>
              </tr>
            </thead>
            <tbody>
              <tr>
                <td><strong>Attendance</strong><small>Kehadiran</small></td>
                <td class="num">40</td>
                <td>At least 12 meetings totalling 36 hours a year</td>
              </tr>
              <tr>
                <td><strong>Involvement</strong><small>Penglibatan</small></td>
                <td class="num">20</td>
                <td>Level of participation, from school up to international</td>
              </tr>
              <tr>
                <td><strong>Achievement</strong><small>Pencapaian</small></td>
                <td class="num">20</td>
                <td>1st to 5th place in recognised competitions</td>
              </tr>
              <tr>
                <td><strong>Position</strong><small>Jawatan</small></td>
                <td class="num">10</td>
                <td>Role held, such as chairman, secretary, uniform rank or active member</td>
              </tr>
              <tr>
                <td><strong>Commitment</strong><small>Komitmen</small></td>
                <td class="num">10</td>
                <td>Teacher observation of leadership, punctuality and earnestness</td>
              </tr>
              <tr>
                <td><strong>Service Contribution</strong><small>Khidmat Sumbangan</small></td>
                <td class="num">10</td>
                <td>Technical assistance, performances or active team support</td>
              </tr>
            </tbody>
            <tfoot>
              <tr>
                <td>Total</td>
                <td class="num">110</td>
                <td>Converted to 100%</td>
              </tr>
            </tfoot>
          </table>
        </div>

        <div class="table-card">
          <table class="data-table">
            <thead>
              <tr>
                <th>Grade</th>
                <th>Percentage</th>
                <th>Level</th>
              </tr>
            </thead>
            <tbody>
              <tr><td><span class="grade grade-a">A</span></td><td>80.00 – 100.00</td><td>Excellent</td></tr>
              <tr><td><span class="grade grade-b">B</span></td><td>60.00 – 79.99</td><td>Credit</td></tr>
              <tr><td><span class="grade grade-c">C</span></td><td>40.00 – 59.99</td><td>Good</td></tr>
              <tr><td><span class="grade grade-d">D</span></td><td>20.00 – 39.99</td><td>Less Satisfactory</td></tr>
              <tr><td><span class="grade grade-e">E</span></td><td>Below 20.00</td><td>Weak</td></tr>
              <tr><td><span class="grade grade-tl">TL</span></td><td></td><td>Not Implement / Tidak Laksana</td></tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- ===== ABOUT ===== -->
    <section id="about" class="about-section">
      <div class="about-content">
        <div class="about-text">
          <p class="section-label">ABOUT KOKOTRACK</p>
          <h2>For students, parents and teachers</h2>
          <p class="bm">Untuk pelajar, ibu bapa dan guru</p>
          <p>KokoTrack is a web-based co-curricular management system designed for Malaysian secondary schools. It simplifies recording, calculating and monitoring students' co-curricular achievements, and gives clear access to performance data.</p>
          <p><strong>Parents and guardians</strong> can follow their child's progress by logging in with the student's account. They can see the dashboard, attendance for every meeting, submissions and results.</p>
          <div class="about-points">
            <div><i class="fa-solid fa-check"></i> Digital PAJSK Records</div>
            <div><i class="fa-solid fa-check"></i> Automated Score Calculation</div>
            <div><i class="fa-solid fa-check"></i> Student Performance Monitoring</div>
          </div>
        </div>
        <div class="about-box">
          <div class="about-box-title">KOKOTRACK</div>
          <div class="about-box-subtitle">CO-CURRICULAR MANAGEMENT SYSTEM</div>
          <div class="about-divider"></div>
          <p>Malaysian Secondary Schools</p>
          <p class="about-box-bm">Sekolah Menengah Malaysia</p>
        </div>
      </div>
    </section>

    <!-- ===== HOW IT WORKS ===== -->
    <section id="process" class="process-section">
      <div class="section-heading">
        <p class="section-label">HOW IT WORKS</p>
        <h2>From registration to results</h2>
        <p class="bm">Dari pendaftaran hingga keputusan</p>
      </div>

      <ol class="steps">
        <li>
          <span class="step-no">1</span>
          <h3>Register</h3>
          <p>Students register for a club, a uniformed body and a sport.</p>
        </li>
        <li>
          <span class="step-no">2</span>
          <h3>Record</h3>
          <p>Students record activities and achievements, and upload certificates.</p>
        </li>
        <li>
          <span class="step-no">3</span>
          <h3>Verify</h3>
          <p>Advisor teachers verify records and mark attendance for each meeting.</p>
        </li>
        <li>
          <span class="step-no">4</span>
          <h3>Results</h3>
          <p>Marks are calculated automatically and shown with grades and progress.</p>
        </li>
      </ol>
    </section>

    <!-- ===== FAQ ===== -->
    <section id="faq" class="faq-section">
      <div class="section-heading">
        <p class="section-label">FAQ</p>
        <h2>Frequently asked questions</h2>
        <p class="bm">Soalan lazim</p>
      </div>

      <div class="faq-wrap">

        <h3 class="faq-group">General</h3>
        <div class="faq-list">
          <details>
            <summary>Who can use KokoTrack?</summary>
            <p>Students, parents or guardians, and advisor teachers. Access is limited to registered users, and accounts are issued by the school.</p>
          </details>
          <details>
            <summary>How can parents use KokoTrack?</summary>
            <p>Parents and guardians log in with their child's student account. From there they can follow the dashboard, attendance for each meeting, submission status and results. Keep the password private and share it only with family.</p>
          </details>
          <details>
            <summary>What if I forget my password?</summary>
            <p>You can reset the password on the log in page by clicking the 'Forgot Password?'.</p>
          </details>
          <details>
            <summary>Is KokoTrack the official Ministry of Education system?</summary>
            <p>No. KokoTrack is a school-level system for recording and monitoring PAJSK activities, with scoring based on the PAJSK guidelines. Official PAJSK recording follows the instructions your school receives from the Ministry of Education.</p>
          </details>
        </div>

        <h3 class="faq-group">Scoring</h3>
        <div class="faq-list">
          <details>
            <summary>How is my PAJSK grade decided?</summary>
            <p>Each domain is marked out of 110 raw marks across six elements and converted to a percentage. A is 80% and above, B is 60% to 79.99%, C is 40% to 59.99%, D is 20% to 39.99%, and E is below 20%.</p>
          </details>
          <details>
            <summary>How many meetings give full attendance marks?</summary>
            <p>Twelve meetings in the year, totalling 36 hours, give the full 40 attendance marks for a domain.</p>
          </details>
          <details>
            <summary>Which domains count towards the final mark?</summary>
            <p>Students take part in a club, a uniformed body and a sport. The two highest marks among the three count.</p>
          </details>
          <details>
            <summary>What is SEGAK and when is it held?</summary>
            <p>SEGAK (Standard Kecergasan Fizikal Kebangsaan) is the national physical fitness test. Physical Education teachers run it twice a year, in March and August.</p>
          </details>
        </div>

        <h3 class="faq-group">Records</h3>
        <div class="faq-list">
          <details>
            <summary>Do competitions outside school count?</summary>
            <p>Competitions recognised by the Ministry of Education can be recorded under Involvement and Achievement, from school level up to international level. Ask your advisor teacher to confirm that an event is recognised.</p>
          </details>
          <details>
            <summary>Are Modular Mastery awards counted?</summary>
            <p>No. Modular Mastery awards in STEM or Arts programmes are excluded from PAJSK achievement scores.</p>
          </details>
          <details>
            <summary>Who verifies my records?</summary>
            <p>Your advisor teacher reviews registrations, positions and certificates, and records attendance for every meeting.</p>
          </details>
          <details>
            <summary>Where can I see my attendance?</summary>
            <p>Open Attendance in the student menu. It shows each of the 12 meetings as present, absent or not yet recorded, with the meeting date.</p>
          </details>
        </div>

      </div>
    </section>

    <!-- ===== CTA ===== -->
    <section class="cta-section">
      <p class="section-label">KOKOTRACK</p>
      <h2>Ready to get started?</h2>
      <p>Access KokoTrack to view and manage co-curricular performance records.</p>
      <div class="hero-buttons">
        <a href="login.php" class="btn btn-primary">STUDENT / PARENT LOGIN</a>
        <a href="login.php?role=teacher" class="btn btn-secondary">TEACHER LOGIN</a>
      </div>
    </section>
  </main>

  <!-- ===== FOOTER ===== -->
  <footer class="footer">
    <div class="footer-brand"><strong>KOKOTRACK</strong></div>
    <p>© 2026 KokoTrack · Co-curricular Management System</p>
    <p>Malaysian Secondary Schools</p>
  </footer>

  <script>
    // Highlight the nav link of the section currently in view
    const links = document.querySelectorAll('.nav-links a[href^="#"]');
    const sections = Array.from(links).map(a => document.querySelector(a.getAttribute('href'))).filter(Boolean);

    function setActive() {
      const y = window.scrollY + 120;
      let current = sections[0];
      sections.forEach(s => { if (s.offsetTop <= y) current = s; });
      links.forEach(a => a.classList.toggle('active', a.getAttribute('href') === '#' + current.id));
    }

    window.addEventListener('scroll', setActive, { passive: true });
    setActive();
  </script>
</body>
</html>