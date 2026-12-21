<?php
/*
 * KokoBot chat widget for student pages.
 * Add ONE line near the end of a student page (before the closing </body>):
 *     <?php include 'includes/chatbot_widget.php'; ?>
 * The page must already have called session_start().
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/pajsk_faq.php';

if (empty($_SESSION['chat_csrf'])) {
    $_SESSION['chat_csrf'] = bin2hex(random_bytes(16));
}
$kcYear = isset($academicYear) ? (int)$academicYear : 0;
$kcEndpoint = 'api/chatbot-api.php'; // path from the student pages to the endpoint

// AI questions: they use the student's own data
$kcAsk = [
    'What should I improve first to raise my score?',
    'How can I reach Grade A?',
    'Where am I losing the most marks?',
    'Which domain should I focus on, and why?',
    'Make me a simple 4-week plan to improve.',
    'How has my score changed over the years?',
    'Explain my attendance marks.',
    'What higher-level events can I join?',
];
$kcJson = function ($v) {
    return json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
};
?>
<style>
    .kc-fab { position: fixed; right: 22px; bottom: 22px; z-index: 1000; display: inline-flex; align-items: center; gap: 8px; height: 52px; padding: 0 18px; border: none; border-radius: 26px; background: #173B57; color: #FFFFFF; font: 700 13px/1 inherit; cursor: pointer; box-shadow: 0 6px 20px rgba(23, 59, 87, 0.35); }
    .kc-fab:hover { background: #2A9D8F; }
    .kc-fab i { font-size: 18px; }
    .kc-panel { position: fixed; right: 22px; bottom: 86px; z-index: 1001; display: none; flex-direction: column; width: 390px; max-width: calc(100vw - 24px); height: 590px; max-height: calc(100vh - 110px); background: #FFFFFF; border: 1px solid #E3E9ED; border-radius: 14px; box-shadow: 0 14px 44px rgba(15, 23, 42, 0.28); overflow: hidden; font-size: 13px; color: #0F172A; }
    .kc-panel.open { display: flex; }
    .kc-head { display: flex; align-items: center; gap: 10px; padding: 12px 14px; background: #173B57; color: #FFFFFF; }
    .kc-head .kc-title { flex: 1; line-height: 1.25; }
    .kc-head strong { display: block; font-size: 14px; }
    .kc-head span { font-size: 11px; opacity: 0.8; }
    .kc-head button { border: none; background: transparent; color: #FFFFFF; font-size: 18px; cursor: pointer; padding: 4px 6px; }
    .kc-note { padding: 8px 14px; background: #F8FAFC; border-bottom: 1px solid #E3E9ED; font-size: 11px; color: #64748B; line-height: 1.45; }
    .kc-msgs { flex: 1; overflow-y: auto; padding: 14px; display: flex; flex-direction: column; gap: 10px; background: #FFFFFF; }
    .kc-msg { max-width: 88%; padding: 9px 12px; border-radius: 12px; line-height: 1.5; word-wrap: break-word; }
    .kc-msg p { margin: 0 0 6px; }
    .kc-msg p:last-child { margin-bottom: 0; }
    .kc-msg ul { margin: 4px 0 6px; padding-left: 18px; }
    .kc-msg.user { align-self: flex-end; background: #173B57; color: #FFFFFF; border-bottom-right-radius: 3px; }
    .kc-msg.bot { align-self: flex-start; background: #EEF2F6; color: #0F172A; border-bottom-left-radius: 3px; }
    .kc-msg.err { align-self: flex-start; background: #FEF2F2; color: #991B1B; border: 1px solid #FECACA; }
    .kc-tag { display: block; margin-top: 6px; font-size: 10px; font-weight: 700; color: #64748B; }
    .kc-typing { align-self: flex-start; color: #64748B; font-size: 12px; font-style: italic; }
    .kc-chips-wrap { border-top: 1px solid #E3E9ED; background: #F8FAFC; }
    .kc-chips-toggle { width: 100%; padding: 7px 14px; border: none; background: transparent; text-align: left; font-size: 11px; font-weight: 800; color: #173B57; cursor: pointer; }
    .kc-chips { display: none; max-height: 170px; overflow-y: auto; padding: 0 12px 10px; }
    .kc-chips.open { display: block; }
    .kc-chips h4 { margin: 8px 0 5px; font-size: 10px; font-weight: 800; letter-spacing: 0.4px; text-transform: uppercase; color: #64748B; }
    .kc-chip { display: inline-block; margin: 0 5px 5px 0; padding: 6px 10px; border: 1px solid #CBD5DE; border-radius: 14px; background: #FFFFFF; color: #173B57; font-size: 12px; font-weight: 600; text-align: left; cursor: pointer; }
    .kc-chip:hover { border-color: #2A9D8F; color: #2A9D8F; }
    .kc-chip.ai { border-color: #93C5FD; background: #EFF6FF; }
    .kc-form { display: flex; gap: 8px; padding: 10px 12px; border-top: 1px solid #E3E9ED; background: #FFFFFF; }
    .kc-form input { flex: 1; min-width: 0; height: 38px; padding: 0 12px; border: 1px solid #CBD5DE; border-radius: 8px; font-size: 13px; color: #0F172A; outline: none; }
    .kc-form input:focus { border-color: #173B57; box-shadow: 0 0 0 3px rgba(23, 59, 87, 0.14); }
    .kc-form button { height: 38px; padding: 0 14px; border: none; border-radius: 8px; background: #173B57; color: #FFFFFF; font-weight: 700; cursor: pointer; }
    .kc-form button:hover { background: #2A9D8F; }
    .kc-form button:disabled, .kc-form input:disabled { opacity: 0.6; cursor: not-allowed; }
    @media (max-width: 520px) { .kc-fab span { display: none; } .kc-fab { width: 52px; padding: 0; justify-content: center; } .kc-panel { right: 12px; bottom: 80px; height: calc(100vh - 100px); } }
    @media print { .kc-fab, .kc-panel { display: none !important; } }
</style>

<button type="button" class="kc-fab" id="kcFab" aria-label="Open KokoBot, the PAJSK coach" aria-expanded="false">
    <i class="fa-solid fa-robot"></i><span>Ask KokoBot</span>
</button>

<section class="kc-panel" id="kcPanel" role="dialog" aria-label="KokoBot PAJSK coach">
    <div class="kc-head">
        <i class="fa-solid fa-robot"></i>
        <div class="kc-title"><strong>KokoBot</strong><span>Your PAJSK coach</span></div>
        <button type="button" id="kcClose" aria-label="Close chat"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <div class="kc-note">KokoBot reads your scores to suggest what to improve. Your name and ID are not sent. Please do not type personal details. Marks are always decided by your teachers.</div>

    <div class="kc-msgs" id="kcMsgs" role="log" aria-live="polite"></div>

    <div class="kc-chips-wrap">
        <button type="button" class="kc-chips-toggle" id="kcChipsToggle" aria-expanded="true">&#9662; Ready-made questions</button>
        <div class="kc-chips open" id="kcChips">
            <h4>About my scores (KokoBot thinks)</h4>
            <div id="kcAskChips"></div>
            <h4>About PAJSK (instant answer)</h4>
            <div id="kcFaqChips"></div>
        </div>
    </div>

    <form class="kc-form" id="kcForm" autocomplete="off">
        <input type="text" id="kcInput" maxlength="400" placeholder="Ask about your PAJSK score..." aria-label="Type your question">
        <button type="submit" id="kcSend">Send</button>
    </form>
</section>

<script>
(function () {
    var CSRF = <?= $kcJson($_SESSION['chat_csrf']) ?>;
    var YEAR = <?= (int)$kcYear ?>;
    var ASK  = <?= $kcJson($kcAsk) ?>;
    var FAQ  = <?= $kcJson(pajskFaq()) ?>;

    var fab = document.getElementById('kcFab'), panel = document.getElementById('kcPanel');
    var msgs = document.getElementById('kcMsgs'), form = document.getElementById('kcForm');
    var input = document.getElementById('kcInput'), send = document.getElementById('kcSend');
    var chips = document.getElementById('kcChips'), chipsToggle = document.getElementById('kcChipsToggle');
    var history = [], busy = false, greeted = false;

    // Small, safe formatter: escape everything first, then allow **bold** and "- " lists
    function fmt(text) {
        var s = String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        s = s.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
        var out = '', inList = false;
        s.split('\n').forEach(function (line) {
            var m = line.match(/^\s*(?:[-*•]|\d+\.)\s+(.*)$/);
            if (m) {
                if (!inList) { out += '<ul>'; inList = true; }
                out += '<li>' + m[1] + '</li>';
            } else {
                if (inList) { out += '</ul>'; inList = false; }
                if (line.trim() !== '') { out += '<p>' + line + '</p>'; }
            }
        });
        if (inList) { out += '</ul>'; }
        return out;
    }

    function add(kind, text, tag) {
        var d = document.createElement('div');
        d.className = 'kc-msg ' + kind;
        if (kind === 'user') { d.textContent = text; } else { d.innerHTML = fmt(text); }
        if (tag) { var t = document.createElement('span'); t.className = 'kc-tag'; t.textContent = tag; d.appendChild(t); }
        msgs.appendChild(d);
        msgs.scrollTop = msgs.scrollHeight;
        return d;
    }

    function setBusy(b) { busy = b; send.disabled = b; input.disabled = b; if (!b) { input.focus(); } }

    function collapseChips() { chips.classList.remove('open'); chipsToggle.innerHTML = '&#9656; Ready-made questions'; chipsToggle.setAttribute('aria-expanded', 'false'); }

    function ask(text) {
        text = String(text || '').trim();
        if (!text || busy) { return; }
        add('user', text);
        input.value = '';
        collapseChips();
        setBusy(true);
        var typing = document.createElement('div');
        typing.className = 'kc-typing'; typing.textContent = 'KokoBot is thinking...';
        msgs.appendChild(typing); msgs.scrollTop = msgs.scrollHeight;

        fetch(<?= $kcJson($kcEndpoint) ?>, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
            body: JSON.stringify({ message: text, history: history.slice(-6), year: YEAR })
        }).then(function (r) {
            return r.text().then(function (t) {
                try { return JSON.parse(t); }
                catch (e) {
                    // The server answered with something that is not JSON (wrong path, PHP error page...)
                    if (window.console) { console.error('KokoBot: HTTP ' + r.status + ', not JSON:', t.slice(0, 600)); }
                    return { error: 'KokoBot could not be reached (error ' + r.status + '). Please tell your teacher.' };
                }
            });
        }).then(function (j) {
            typing.remove();
            if (j && j.reply) {
                add('bot', j.reply);
                history.push({ role: 'user', text: text }, { role: 'model', text: j.reply });
                history = history.slice(-6);
            } else {
                add('err', ((j && j.error) || 'Something went wrong. Please try again.') + ((j && j.detail) ? '\n\nDetail: ' + j.detail : ''));
            }
        }).catch(function () {
            typing.remove();
            add('err', 'Could not reach KokoBot. Check your connection and try again.');
        }).then(function () { setBusy(false); });
    }

    // Instant answer, no AI call
    function faq(item) {
        if (busy) { return; }
        add('user', item.q);
        add('bot', item.a, 'Instant answer');
        collapseChips();
    }

    function chip(parent, label, cls, fn) {
        var b = document.createElement('button');
        b.type = 'button'; b.className = 'kc-chip ' + cls; b.textContent = label;
        b.addEventListener('click', fn);
        parent.appendChild(b);
    }
    ASK.forEach(function (q) { chip(document.getElementById('kcAskChips'), q, 'ai', function () { ask(q); }); });
    FAQ.forEach(function (it) { chip(document.getElementById('kcFaqChips'), it.q, '', function () { faq(it); }); });

    function toggle(open) {
        var show = (typeof open === 'boolean') ? open : !panel.classList.contains('open');
        panel.classList.toggle('open', show);
        fab.setAttribute('aria-expanded', show ? 'true' : 'false');
        if (show) {
            if (!greeted) {
                greeted = true;
                add('bot', "Hi! I'm KokoBot. I can look at your PAJSK scores and tell you **what to improve first**, or answer questions about how PAJSK works. Pick a question below or type your own.");
            }
            input.focus();
        }
    }
    fab.addEventListener('click', function () { toggle(); });
    document.getElementById('kcClose').addEventListener('click', function () { toggle(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { toggle(false); } });
    chipsToggle.addEventListener('click', function () {
        var open = !chips.classList.contains('open');
        chips.classList.toggle('open', open);
        chipsToggle.innerHTML = (open ? '&#9662;' : '&#9656;') + ' Ready-made questions';
        chipsToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    form.addEventListener('submit', function (e) { e.preventDefault(); ask(input.value); });
})();
</script>