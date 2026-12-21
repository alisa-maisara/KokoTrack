# KokoTrack: PAJSK Management System

A web system for Malaysian secondary schools to record and assess PAJSK (Pentaksiran Aktiviti Jasmani, Sukan dan Kokurikulum) activities. Students submit activity records, attendance and certificates. Teachers verify them. The system calculates PAJSK marks and grades and produces a printable result.

This is my final year project (Bachelor of Computer Science, UiTM). **Status: in progress.** All data in this repository is made up. No real students, teachers or schools are included.

## Features
- Student and teacher login (teachers log in with username or staff ID, students with username or matrix number)
- Students register for co-curricular activities, submit forms, attendance and certificates
- Teachers verify submissions, record commitment and service contribution marks, and view performance
- PAJSK scoring rules, grades and a printable result page
- **KokoBot**: an AI coach (Gemini API) that answers from the student's own scores. Limited to 20 questions per student per day

## Built with
PHP, MySQL, JavaScript, HTML/CSS, Google Gemini API

## Screenshots
_Add screenshots here (login page, student dashboard, result page, teacher verification, KokoBot)._

### Landing Page
![Landing Page](screenshot/landing page.png)

### student
![Student Page](screenshot/studentpage.png)

### Teacher 
![Payment page](screenshot/teacherdashbaord.png)


## Run it on your computer
You need PHP 8 with MySQL 8.0.16 or newer (Laragon or WAMP both work).

1. Put the project folder in your web root (for Laragon, `C:\laragon\www\KokoTrack`).
2. Create the database: open MySQL Workbench or phpMyAdmin, create an empty database called `kokotrack_new`, then run `database/kokotrack_new.sql`.
3. Copy `config/db_config.example.php` to `config/db_config.php` and enter your MySQL password. If your MySQL user has no password, leave it empty.
4. (Optional, for KokoBot) Copy `config/kokobot_key.example.php` to `config/kokobot_key.php` and enter your own Gemini API key. Without a key, KokoBot shows "not set up yet" and everything else still works.
5. Open `http://localhost/KokoTrack/landingPage.php`.

## Demo accounts (fake data)
All demo accounts use the password `KokoTrack@2026`.

| Role | Log in with | Example |
|---|---|---|
| Student | username or matrix number | `mohd.zikri2001` or `DS2022001` |
| Teacher | username or staff ID | `mohd.rizal` or `T001` |

Choose the matching role (Student or Teacher) on the login page. The database has 150 sample students and 10 sample teachers.

## Known limitations
- The system is still being finished and tested.
- Demo passwords are stored as plain text in the sample data, and the login checks them directly. A real deployment must store hashed passwords (`password_hash` and `password_verify`). This is on my to-do list.
- Uploaded files are not included in this repository.

## Project structure
- `*.php` in the root: pages (landing, login, student and teacher pages)
- `includes/`: shared code (PAJSK rules, calculator, chatbot library, sidebar)
- `api/`: chatbot and result recalculation endpoints
- `config/`: settings. Real passwords and keys go in files that Git ignores
- `database/`: SQL schema and sample data
