<?php
/*
 * KokoBot endpoint. The browser sends a question; this file loads the student's OWN data from the
 * database, asks the AI, and returns the answer. The API key and the student data never leave the server
 * except for the anonymous scores sent to the AI.
 *
 * It ALWAYS answers in JSON, even when PHP hits a warning or a fatal error (so the chat can show a
 * proper message). To find out what is wrong, set 'debug' => true in config/kokobot_config.php, log in
 * as a student and open  api/chatbot-api.php?check=1  in the browser.  Set debug back to false afterwards.
 */
ob_start();                       // catch stray output (warnings, notices) so it can never break the JSON
ini_set('display_errors', '0');
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$kcDebug = false;   // real value is set from config below (debug => false by default)

// A fatal error (for example a missing include) cannot be caught: turn it into JSON here
register_shutdown_function(function () {
    global $kcDebug;
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        while (ob_get_level() > 0) { ob_end_clean(); }
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
        }
        $out = ['error' => 'Something went wrong on the server. Please tell your teacher.'];
        if ($kcDebug) { $out['detail'] = basename($e['file']) . ':' . $e['line'] . ' ' . $e['message']; }
        echo json_encode($out, JSON_UNESCAPED_UNICODE);
    }
});

function chatbotReply(int $code, array $payload): void
{
    while (ob_get_level() > 0) { ob_end_clean(); }
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

$isCheck = ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['check']));

if (!$isCheck && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    chatbotReply(405, ['error' => 'Method not allowed.']);
}
if (!isset($_SESSION['username']) || ($_SESSION['role'] ?? '') !== 'student') {
    chatbotReply(401, ['error' => 'Please log in again.']);
}
if (!$isCheck) {
    $csrf = $_SESSION['chat_csrf'] ?? '';
    if ($csrf === '' || !hash_equals($csrf, (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) {
        chatbotReply(403, ['error' => 'Session expired. Please refresh the page.']);
    }
}

$root    = dirname(__DIR__);
// Looked for in this order: config/kokobot_config.php (preferred), includes/kokobot_config.php, and
// includes/chatbot_config.php (the name in the first zip). A file is used only if it really is a KokoBot
// config (has 'models' and 'api_key'), so another tool's file with the same name is never picked up.
$cfg = null;
$cfgUsed = '';
foreach (['config/kokobot_config.php', 'includes/kokobot_config.php', 'includes/chatbot_config.php'] as $name) {
    $f = $root . '/' . $name;
    if (is_file($f)) {
        $c = require $f;
        if (is_array($c) && isset($c['models'], $c['api_key'])) {
            $cfg = $c;
            $cfgUsed = $name;
            break;
        }
    }
}
if ($cfg === null) {
    chatbotReply(503, ['error' => 'KokoBot is not set up yet: config/kokobot_config.php was not found. Please tell your teacher.']);
}
$kcDebug = !empty($cfg['debug']);

/* ---------- Diagnostics: api/chatbot-api.php?check=1 (only when debug is true) ---------- */
if ($isCheck) {
    if (!$kcDebug) {
        chatbotReply(403, ['error' => "Diagnostics are off. Add  'debug' => true,  to config/kokobot_config.php, reload this page, then set it back to false."]);
    }
    $need = ['db_conn.php', 'includes/pajsk_calculator.php', 'includes/pajsk_faq.php',
             'includes/chatbot_lib.php', 'includes/chatbot_context.php'];
    $checks = [];
    $allThere = true;
    foreach ($need as $f) {
        $there = is_file($root . '/' . $f);
        $checks['file ' . $f] = $there ? 'ok' : 'MISSING (looked in ' . $root . ')';
        $allThere = $allThere && $there;
    }
    $checks['config file used']     = $cfgUsed;
    $checks['php version']          = PHP_VERSION;
    $checks['curl extension']       = function_exists('curl_init') ? 'ok' : 'MISSING: enable php_curl in php.ini';
    $key = (string)($cfg['api_key'] ?? '');
    $checks['api key']              = ($key !== '' && strpos($key, 'PASTE_YOUR') === false) ? 'set' : 'NOT SET in kokobot_config.php';
    $checks['models']               = implode(', ', (array)($cfg['models'] ?? []));
    $checks['temp folder writable'] = is_writable(sys_get_temp_dir()) ? 'ok' : 'NOT WRITABLE (limits and cache are skipped)';

    if ($allThere) {
        try {
            require_once $root . '/db_conn.php';
            require_once $root . '/includes/pajsk_calculator.php';
            require_once $root . '/includes/pajsk_faq.php';
            require_once $root . '/includes/chatbot_lib.php';
            require_once $root . '/includes/chatbot_context.php';
            $checks['function calculateCocurricularComponent'] = function_exists('calculateCocurricularComponent') ? 'ok' : 'MISSING';
            $checks['function calculateAttendanceScore']       = function_exists('calculateAttendanceScore') ? 'ok' : 'MISSING';
            $data = chatbotLoadData($conn, (string)$_SESSION['username'], 0);
            if ($data) {
                $checks['student data'] = 'ok: year ' . $data['year'] . ', ' . count($data['registered']) . ' registered domain(s), '
                                        . count($data['history']) . ' result(s), prompt ' . strlen(chatbotBuildPrompt($data)) . ' characters';
            } else {
                $checks['student data'] = 'ERROR: no STUDENT row for the logged-in username';
            }
        } catch (Throwable $e) {
            $checks['student data'] = 'ERROR: ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')';
        }
    }
    chatbotReply(200, ['checks' => $checks, 'note' => 'Set debug back to false when you are done.']);
}

/* ---------- Normal question ---------- */
require_once $root . '/db_conn.php';
require_once $root . '/includes/pajsk_calculator.php';
require_once $root . '/includes/pajsk_faq.php';
require_once $root . '/includes/chatbot_lib.php';
require_once $root . '/includes/chatbot_context.php';

try {
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in)) {
        chatbotReply(400, ['error' => 'Bad request.']);
    }

    $message = trim((string)($in['message'] ?? ''));
    $max     = (int)$cfg['max_message_chars'];
    $message = function_exists('mb_substr') ? mb_substr($message, 0, $max) : substr($message, 0, $max);
    if ($message === '') {
        chatbotReply(400, ['error' => 'Please type a question.']);
    }
    $history = chatbotSanitizeHistory($in['history'] ?? []);

    // 1. The student's own data, read on the server (never trusted from the browser)
    $data = chatbotLoadData($conn, (string)$_SESSION['username'], (int)($in['year'] ?? 0));
    if (!$data) {
        chatbotReply(404, ['error' => 'Student record not found.']);
    }
    $studentKey = md5($data['matrix']);

    $system = chatbotSystemPrompt() . "\n\n" . pajskFaqForPrompt() . "\n\n" . chatbotBuildPrompt($data);

    // 2. Same data + same first question: reuse the answer (saves the free quota)
    $cacheKey = null;
    if (empty($history)) {
        $cacheKey = md5($system . '|' . strtolower($message));
        $cached = chatbotCacheGet($cacheKey, (int)$cfg['cache_minutes']);
        if ($cached !== null) {
            chatbotReply(200, ['reply' => $cached, 'cached' => true]);
        }
    }

    // 3. Quota
    $blocked = chatbotReserveQuota($studentKey, $cfg);
    if ($blocked !== null) {
        chatbotReply(429, ['error' => $blocked]);
    }

    // 4. Ask the AI
    $turns   = $history;
    $turns[] = ['role' => 'user', 'text' => $message];
    $result  = chatbotCallGemini($cfg, $system, $turns);

    if (!$result['ok']) {
        chatbotRefundQuota($studentKey);
        if (($result['error'] ?? '') === 'not_configured') {
            chatbotReply(503, ['error' => 'KokoBot is not set up yet: the AI key has not been added to the config file. Please tell your teacher.']);
        }
        $out = ['error' => !empty($result['busy'])
            ? 'KokoBot is busy right now. Please try again in a minute, or use the ready-made PAJSK questions.'
            : 'KokoBot could not answer this time. Please try again later.'];
        if ($kcDebug) { $out['detail'] = implode(' | ', $result['log'] ?? []); }
        chatbotReply(503, $out);
    }

    if ($cacheKey !== null) {
        chatbotCacheSet($cacheKey, $result['text']);
    }
    chatbotReply(200, ['reply' => $result['text']]);

} catch (Throwable $e) {
    error_log('KokoBot error: ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
    $out = ['error' => 'Something went wrong. Please try again later.'];
    if ($kcDebug) { $out['detail'] = $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')'; }
    chatbotReply(500, $out);
}