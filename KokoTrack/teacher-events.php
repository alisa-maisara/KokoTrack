<?php
session_start();

if (!isset($_SESSION['username']) || ($_SESSION['role'] ?? '') !== 'teacher') {
    header("Location: login.php");
    exit();
}
require_once 'db_conn.php';

$stmt = $conn->prepare("SELECT t.staff_id, t.teacher_name, t.position, t.school_code, s.school_name
                        FROM TEACHER t JOIN SCHOOL s ON s.school_code = t.school_code WHERE t.username = ?");
$stmt->bind_param('s', $_SESSION['username']);
$stmt->execute();
$teacher = $stmt->get_result()->fetch_assoc();
if (!$teacher) { die("Teacher record not found."); }

$staffId         = $teacher['staff_id'];
$schoolCode      = $teacher['school_code'];
$teacherName     = $teacher['teacher_name'];
$teacherPosition = $teacher['position'];
$pageTitle       = 'EVENTS';
$today           = (new DateTime('now', new DateTimeZone('Asia/Kuala_Lumpur')))->format('Y-m-d');
$domains         = ['Club', 'Uniform Body', 'Sport'];
$levels          = ['International', 'National', 'State', 'Division', 'District/Zone'];

if (empty($_SESSION['event_token'])) { $_SESSION['event_token'] = bin2hex(random_bytes(16)); }
$errors = [];
$form   = ['opportunity_id' => 0, 'target' => '', 'event_name' => '', 'participation_level' => '',
           'event_date' => '', 'closing_date' => '', 'details' => ''];

/* ---------- SAVE / DELETE ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['event_token'], (string)($_POST['token'] ?? ''))) {
        die("Your session expired. Please reload the page.");
    }
    if (isset($_POST['delete_id'])) {
        $id = (int)$_POST['delete_id'];
        $stmt = $conn->prepare("DELETE FROM ACTIVITY_OPPORTUNITY WHERE opportunity_id = ? AND school_code = ?");
        $stmt->bind_param('is', $id, $schoolCode);
        $stmt->execute();
        $_SESSION['event_flash'] = 'Event deleted.';
        header("Location: teacher-events.php");
        exit();
    }

    foreach ($form as $key => $value) { $form[$key] = trim((string)($_POST[$key] ?? '')); }
    $form['opportunity_id'] = (int)$form['opportunity_id'];
    [$category, $activity] = array_pad(explode('|', $form['target'], 2), 2, '');
    $activity = $activity === '' ? null : $activity;
    $isDate = function ($d) {
        $x = DateTime::createFromFormat('Y-m-d', $d);
        return $x && $x->format('Y-m-d') === $d;
    };

    if (!in_array($category, $domains, true)) { $errors[] = 'Choose who the event is for.'; }
    if ($form['event_name'] === '' || mb_strlen($form['event_name']) > 150) { $errors[] = 'Enter an event name (up to 150 characters).'; }
    if (!in_array($form['participation_level'], $levels, true)) { $errors[] = 'Choose a level.'; }
    if (!$isDate($form['event_date']) || !$isDate($form['closing_date'])) { $errors[] = 'Enter both dates.'; }
    elseif ($form['closing_date'] > $form['event_date']) { $errors[] = 'The closing date cannot be after the event date.'; }
    if (mb_strlen($form['details']) > 500) { $errors[] = 'Details can be up to 500 characters.'; }

    if (!$errors) {
        if ($form['opportunity_id'] > 0) {
            $stmt = $conn->prepare("UPDATE ACTIVITY_OPPORTUNITY SET category = ?, activity_name = ?, event_name = ?,
                    participation_level = ?, event_date = ?, closing_date = ?, details = ?
                    WHERE opportunity_id = ? AND school_code = ?");
            $stmt->bind_param('sssssssis', $category, $activity, $form['event_name'], $form['participation_level'],
                    $form['event_date'], $form['closing_date'], $form['details'], $form['opportunity_id'], $schoolCode);
        } else {
            $stmt = $conn->prepare("INSERT INTO ACTIVITY_OPPORTUNITY (school_code, category, activity_name, event_name,
                    participation_level, event_date, closing_date, details, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param('sssssssss', $schoolCode, $category, $activity, $form['event_name'],
                    $form['participation_level'], $form['event_date'], $form['closing_date'], $form['details'], $staffId);
        }
        $stmt->execute();
        $_SESSION['event_flash'] = 'Event saved.';
        header("Location: teacher-events.php");
        exit();
    }
}

/* ---------- LOAD ---------- */
$stmt = $conn->prepare("SELECT * FROM ACTIVITY_OPPORTUNITY WHERE school_code = ? ORDER BY closing_date DESC, event_name");
$stmt->bind_param('s', $schoolCode);
$stmt->execute();
$events = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' && isset($_GET['edit'])) {
    foreach ($events as $e) {
        if ((int)$e['opportunity_id'] === (int)$_GET['edit']) {
            $form = $e;
            $form['target'] = $e['category'] . '|' . $e['activity_name'];
        }
    }
}

$targets = array_fill_keys($domains, []);
$stmt = $conn->prepare("SELECT DISTINCT category, activity_name FROM ACTIVITY WHERE school_code = ? ORDER BY activity_name");
$stmt->bind_param('s', $schoolCode);
$stmt->execute();
foreach ($stmt->get_result() as $a) { $targets[$a['category']][] = $a['activity_name']; }

$flash = $_SESSION['event_flash'] ?? '';
unset($_SESSION['event_flash']);
$h = function ($v) { return htmlspecialchars((string)$v); };
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Events - KokoTrack</title>
    <link rel="stylesheet" href="css/teacher-verification.css">
    <link rel="stylesheet" href="css/layout.css">
    <link rel="stylesheet" href="css/ui.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <style>
        .event-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 14px; }
        .event-grid label { display: block; margin-bottom: 6px; color: var(--muted); font-size: 11px; font-weight: 700; text-transform: uppercase; }
        .event-grid input, .event-grid select, .event-grid textarea { width: 100%; padding: 8px 10px; border: 1px solid #CBD5DE; border-radius: 6px; font: inherit; font-size: 13px; }
        .event-grid .wide { grid-column: 1 / -1; }
        .event-actions { display: flex; justify-content: flex-end; gap: 10px; margin-top: 14px; }
        .sp-btn { box-sizing: border-box; width: 110px; height: 38px; padding: 0; white-space: nowrap; border: none; border-radius: 6px; background: #173B57; color: #FFFFFF;
                  font-family: inherit; font-size: 12px; font-weight: 700; letter-spacing: 0.4px; cursor: pointer; text-decoration: none;
                  display: inline-flex; align-items: center; justify-content: center; gap: 6px; transition: background 0.2s ease; }
        .sp-btn:hover { background: #2A9D8F; }
        .sp-btn.light { background: #EAF2FF; color: #173B57; }
        .sp-btn.light:hover { background: #DCE9FF; }
        .sp-btn.red { background: #FEE2E2; color: #B91C1C; }
        .sp-btn.red:hover { background: #FCA5A5; }
        .row-actions { display: flex; gap: 8px; }
        .row-actions form { margin: 0; }
        .event-table { width: 100%; min-width: 880px; table-layout: fixed; border-collapse: collapse; font-size: 13px; }
        .event-table th, .event-table td { padding: 10px 8px; border-bottom: 1px solid #E3E9ED; text-align: left; vertical-align: middle; overflow-wrap: break-word; }
        .event-table .date { white-space: nowrap; }
        .event-table small { display: block; color: #B91C1C; font-weight: 700; }
        .event-scroll { overflow-x: auto; }
        @media (max-width: 768px) { .event-grid { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<div class="dashboard-layout">
    <?php include "includes/teacher-sidebar.php"; ?>
    <main class="main-content" id="mainContent">
        <?php include "includes/teacher-topbar.php"; ?>
        <div class="form-content">
            <div class="page-heading">
                <div>
                    <h1>Activity Events</h1>
                    <p>Add upcoming events so KokoBot can suggest them to students.</p>
                </div>
            </div>

            <?php if ($flash): ?><div class="alert alert-success"><?= $h($flash) ?></div><?php endif; ?>
            <?php if ($errors): ?><div class="alert alert-error"><?= $h(implode(' ', $errors)) ?></div><?php endif; ?>

            <div class="card">
                <form method="POST" action="teacher-events.php">
                    <input type="hidden" name="token" value="<?= $h($_SESSION['event_token']) ?>">
                    <input type="hidden" name="opportunity_id" value="<?= (int)$form['opportunity_id'] ?>">
                    <div class="event-grid">
                        <div class="wide">
                            <label for="event_name">Event Name</label>
                            <input type="text" id="event_name" name="event_name" maxlength="150" required value="<?= $h($form['event_name']) ?>">
                        </div>
                        <div>
                            <label for="target">Domain / Activity</label>
                            <select id="target" name="target" required>
                                <option value="">-- Select --</option>
                                <?php foreach ($targets as $cat => $names): ?>
                                    <optgroup label="<?= $h($cat) ?>">
                                        <?php foreach (array_merge([''], $names) as $name): $v = "$cat|$name"; ?>
                                            <option value="<?= $h($v) ?>" <?= $form['target'] === $v ? 'selected' : '' ?>><?= $h($name === '' ? "All $cat students" : $name) ?></option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="participation_level">Level</label>
                            <select id="participation_level" name="participation_level" required>
                                <option value="">-- Select --</option>
                                <?php foreach ($levels as $level): ?>
                                    <option value="<?= $h($level) ?>" <?= $form['participation_level'] === $level ? 'selected' : '' ?>><?= $h($level) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="closing_date">Registration Closing Date</label>
                            <input type="date" id="closing_date" name="closing_date" required value="<?= $h($form['closing_date']) ?>">
                        </div>
                        <div>
                            <label for="event_date">Event Date</label>
                            <input type="date" id="event_date" name="event_date" required value="<?= $h($form['event_date']) ?>">
                        </div>
                        <div class="wide">
                            <label for="details">How to Join / Approval Reference</label>
                            <textarea id="details" name="details" rows="3" maxlength="500"><?= $h($form['details']) ?></textarea>
                        </div>
                    </div>
                    <div class="event-actions">
                        <?php if ($form['opportunity_id']): ?><a class="sp-btn light" href="teacher-events.php">Cancel</a><?php endif; ?>
                        <button type="submit" class="sp-btn"><i class="fa-solid <?= $form['opportunity_id'] ? 'fa-floppy-disk' : 'fa-plus' ?>"></i><?= $form['opportunity_id'] ? 'Update Event' : 'Add Event' ?></button>
                    </div>
                </form>
            </div>

            <div class="card event-scroll">
                <table class="event-table">
                    <colgroup><col><col style="width:140px"><col style="width:105px"><col style="width:100px"><col style="width:100px"><col style="width:244px"></colgroup>
                    <tr><th>Event</th><th>For</th><th>Level</th><th>Closes</th><th>Event Date</th><th>Action</th></tr>
                    <?php if (!$events): ?><tr><td colspan="6">No events added yet.</td></tr><?php endif; ?>
                    <?php foreach ($events as $e): ?>
                        <tr>
                            <td><?= $h($e['event_name']) ?></td>
                            <td><?= $h($e['category'] . ' - ' . ($e['activity_name'] ?? 'All')) ?></td>
                            <td><?= $h($e['participation_level']) ?></td>
                            <td class="date"><?= date('d M Y', strtotime($e['closing_date'])) ?><?= $e['closing_date'] < $today ? '<small>Closed</small>' : '' ?></td>
                            <td class="date"><?= date('d M Y', strtotime($e['event_date'])) ?></td>
                            <td>
                                <div class="row-actions">
                                <a class="sp-btn" href="teacher-events.php?edit=<?= (int)$e['opportunity_id'] ?>"><i class="fa-solid fa-pen"></i> Edit</a>
                                <form method="POST" action="teacher-events.php" onsubmit="return confirm('Delete this event?')">
                                    <input type="hidden" name="token" value="<?= $h($_SESSION['event_token']) ?>">
                                    <input type="hidden" name="delete_id" value="<?= (int)$e['opportunity_id'] ?>">
                                    <button type="submit" class="sp-btn red"><i class="fa-solid fa-trash"></i> Delete</button>
                                </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        </div>
    </main>
</div>
</body>
</html>