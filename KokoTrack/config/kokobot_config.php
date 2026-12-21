<?php
/*
 * KokoBot settings (config/kokobot_config.php). The only file you need to edit.
 *
 * 1. Get a free key at https://aistudio.google.com/apikey (no credit card).
 * 2. Give the key to the server in ONE of these ways (this file never contains the key):
 *      a) environment variable GEMINI_API_KEY, or
 *      b) a file config/kokobot_key.php that you create on the server, containing:
 *             <?php return 'YOUR_KEY_HERE';
 * 3. Never put a real key in this file, never zip/upload/commit it, and never send it to the browser.
 *
 * The free tier limits are PER PROJECT (shared by all students), so the limits below keep
 * the whole school under the quota. Check the current numbers in AI Studio > Rate limits.
 */
$kcKey = (string)(getenv('GEMINI_API_KEY') ?: '');
$kcKeyFile = __DIR__ . '/kokobot_key.php';
if ($kcKey === '' && is_file($kcKeyFile)) {
    $kcKey = trim((string)(require $kcKeyFile));
}

// Certificate bundle for HTTPS calls to Google: auto-detected on WAMP, left empty everywhere else.
$kcCa = '';
foreach (array_merge(['C:/wamp64/bin/php/cacert.pem'], glob('C:/wamp64/bin/php/*/extras/ssl/cacert.pem') ?: []) as $kcPath) {
    if (is_file($kcPath)) { $kcCa = $kcPath; break; }
}

return [
    'api_key' => $kcKey,   // empty = KokoBot shows "not set up yet" instead of calling Google

    // Tried in this order. If one is rate-limited or busy, the next one answers.
    // Model names change; check https://ai.google.dev/gemini-api/docs/models
    // To use the stronger (but only ~20 requests/day free) model first, put 'gemini-3.8-flash' at the top.
   'models' => [
    'gemini-3.5-flash-lite',
    'gemini-3.8-flash',
    'gemini-3.1-flash-lite',
    ],

    'api_base' => 'https://generativelanguage.googleapis.com/v1beta',

    'debug' => false, //debug

    'daily_global_limit'  => 400,  // AI calls per day for the whole school (free quota is about 500)
    'daily_student_limit' => 20,   // AI questions per student per day
    'min_seconds_between' => 4,    // pause between two questions of one student
    'max_message_chars'   => 400,  // longest question a student can type
    'cache_minutes'       => 360,  // same question + same data = reuse the answer (saves quota)
    'timeout_seconds'     => 25,
    'ca_bundle' => $kcCa   // set automatically (see above); empty on web hosts, which already have certificates
];