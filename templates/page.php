<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<title>LiveDesk</title>
<link rel="stylesheet" href="assets/app.css?v=<?php echo filemtime(APP_ROOT . '/assets/app.css'); ?>">
</head>
<body>

<!-- AUTH -->
<div id="auth" class="<?= !$me ? 'on' : '' ?>">
  <div class="acard">
    <div class="alogo">LiveDesk</div>
    <p class="asub">Private messaging, no noise.</p>
    <div class="atabs">
      <button class="atab on" id="tab-li" onclick="showTab('login')">Sign In</button>
      <button class="atab" id="tab-re" onclick="showTab('register')">Register</button>
    </div>
    <div id="fli">
      <div class="afield"><label>Username</label><input class="ainput" id="li-u" type="text" autocomplete="username" placeholder="username"></div>
      <div class="afield"><label>Password</label><input class="ainput" id="li-p" type="password" autocomplete="current-password" placeholder="••••••••"></div>
      <div class="aerr" id="li-err"></div>
      <button class="abtn" id="li-btn" onclick="doLogin()">Sign In</button>
    </div>
    <div id="fre" style="display:none">
      <div class="afield"><label>Username (a–z, 0–9, _)</label><input class="ainput" id="re-u" type="text" autocomplete="username" placeholder="cool_name"></div>
      <div class="afield"><label>Display Name</label><input class="ainput" id="re-d" placeholder="Your Name"></div>
      <div class="afield"><label>Password (min 6 chars)</label><input class="ainput" id="re-p" type="password" autocomplete="new-password" placeholder="••••••••"></div>
      <div class="aerr" id="re-err"></div>
      <button class="abtn" id="re-btn" onclick="doRegister()">Create Account</button>
    </div>
  </div>
</div>

<!-- APP -->
<div id="app" class="<?= $me ? 'on' : '' ?>">
  <div id="sboverlay" onclick="closeSb()"></div>

  <!-- SIDEBAR -->
  <div id="sb">
    <div class="sbh">
      <div class="cdot on" id="cdot"></div>
      <span class="sblogo">LiveDesk</span>
      <button class="ibtn" onclick="openProfModal()" title="Profile &amp; Settings">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
      </button>
    </div>
    <div class="sbsearch">
      <div class="swrap">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
        <input id="sinput" type="text" placeholder="Search people…" autocomplete="off">
      </div>
    </div>
    <div id="sres"></div>
    <div id="clist"><div class="noc">No conversations yet.<br>Search to start chatting.</div></div>
    <div class="sbfoot" onclick="openProfModal()">
      <div class="av av34" id="me-av"><?= $me ? h(mb_strtoupper(mb_substr($me['display'],0,1))) : '?' ?></div>
      <div style="flex:1;min-width:0">
        <div class="sfn" id="me-name"><?= $me ? h($me['display']) : '' ?></div>
        <div class="sfh" id="me-hand"><?= $me ? '@'.h($me['username']) : '' ?></div>
      </div>
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="color:var(--faint)"><path d="M9 18l6-6-6-6"/></svg>
    </div>
  </div>

  <!-- CHAT AREA -->
  <div id="ca">
    <!-- Empty state with hamburger for mobile -->
    <div id="es" style="position:relative">
      <button id="open-sb-btn" onclick="openSb()" title="Open contacts">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
      </button>
      <div><div class="es-ico">💬</div><div class="es-t">Select a conversation</div><div class="es-s">Search for a username or tap a contact to start chatting.</div></div>
    </div>

    <!-- Chat header -->
    <div id="ch">
      <button class="btn-back ibtn" onclick="closeChat()">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M19 12H5M12 5l-7 7 7 7"/></svg>
      </button>
      <div class="av av34" id="ch-av"></div>
      <div class="chinfo" id="ch-info">
        <div class="ch-name" id="ch-name"></div>
        <div class="ch-sub" id="ch-sub"></div>
      </div>
      <button class="ibtn" id="pins-btn" style="display:none" title="Pinned messages" onclick="viewPins()">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
      </button>
      <button class="ibtn" id="call-btn" style="display:none" title="Start voice talk" onclick="startTalk()">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.8 19.8 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.12.9.32 1.77.58 2.61a2 2 0 0 1-.45 2.11L8 9.67a16 16 0 0 0 6.33 6.33l1.23-1.23a2 2 0 0 1 2.11-.45c.84.26 1.72.46 2.61.58A2 2 0 0 1 22 16.92z"/></svg>
      </button>
    </div>

    <!-- Pin bar -->
    <div id="pinbar">
      <div class="pb-inner">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
        <span class="pb-text" id="pb-txt">Pinned message</span>
        <button class="pb-close" onclick="hidePinBar(event)">×</button>
      </div>
    </div>

    <div id="msgs" style="display:none"></div>

    <!-- Input bar -->
    <div id="ibar">
      <div id="fqueue"></div>
      <label class="once-toggle" id="once-lbl" style="display:none">
        <input type="checkbox" id="once-chk">
        <div class="once-toggle-track"></div>
        <span>View once (file deleted after viewed)</span>
      </label>
      <div id="uprog">
        <div class="uph"><span id="uplabel">Uploading…</span><span id="uppct">0%</span></div>
        <div class="upt"><div class="upbar" id="upbar"></div></div>
      </div>
      <div id="replybar">
        <div><div class="reply-k">Replying to <span id="reply-who"></span></div><div class="reply-t" id="reply-txt"></div></div>
        <button class="pb-close" onclick="clearReply()">×</button>
      </div>
      <div id="dropov">
        <div class="dropinn">
          <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
          Drop files here
        </div>
      </div>
      <div class="irow">
        <label class="attbtn" id="attlbl" title="Attach files">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/></svg>
          <input type="file" id="fileinp" multiple style="display:none">
        </label>
        <button class="attbtn" id="voicebtn" title="Record voice note" onclick="toggleVoiceRec()">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/><path d="M19 10v2a7 7 0 0 1-14 0v-2"/><line x1="12" y1="19" x2="12" y2="23"/><line x1="8" y1="23" x2="16" y2="23"/></svg>
        </button>
        <textarea id="msginput" rows="1" placeholder="Message…" autocomplete="off"></textarea>
        <button class="sndbtn" id="sndbtn" onclick="sendAll()">
          <svg viewBox="0 0 24 24"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg>
        </button>
      </div>
    </div>
  </div>
</div>

<!-- TALK MODAL -->
<div class="moverlay" id="talkmod">
  <div class="modal talk-card">
    <div class="mh"><span class="mh-title" id="talk-title">Voice Talk</span>
      <button class="ibtn" onclick="endTalk(true)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
    </div>
    <div class="mb">
      <div class="talk-status" id="talk-status">Connecting...</div>
      <audio id="remote-audio" autoplay playsinline></audio>
      <div class="talk-actions">
        <button class="mbtn sec" id="talk-accept" onclick="acceptTalk()" style="display:none">Accept</button>
        <button class="mbtn danger" onclick="endTalk(true)">End</button>
      </div>
    </div>
  </div>
</div>

<!-- PROFILE MODAL -->
<div class="moverlay" id="profmod">
  <div class="modal">
    <div class="mh"><span class="mh-title">Profile &amp; Settings</span>
      <button class="ibtn" onclick="closeModal('profmod')"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
    </div>
    <div class="mb">
      <div class="ph-wrap">
        <div class="av av46" id="prof-av"></div>
        <label class="ph-upload">Change photo<input type="file" id="ph-inp" accept="image/*" style="display:none" onchange="uploadPhoto(this)"></label>
      </div>
      <div class="msec"><div class="msec-title">Account</div>
        <input class="minput" id="pr-disp" placeholder="Display Name">
        <input class="minput" id="pr-user" placeholder="Username">
        <textarea class="minput" id="pr-bio" rows="2" placeholder="Bio"></textarea>
      </div>
      <div class="msec"><div class="msec-title">Change Password</div>
        <input class="minput" id="pr-pass" type="password" placeholder="New password (leave blank to keep)">
      </div>
      <div class="msec"><div class="msec-title">Preferences</div>
        <div class="tog-row">
          <div><div class="tog-label">Use local time</div><div class="tog-sub">Timestamps in your timezone</div></div>
          <label class="tog"><input type="checkbox" id="tog-lt" onchange="saveSets()"><div class="tog-track"></div></label>
        </div>
      </div>
      <div class="merr" id="pr-err"></div>
      <button class="mbtn" onclick="saveProf()">Save Changes</button>
      <button class="mbtn sec danger" style="margin-top:7px" onclick="doLogout()">Sign Out</button>
    </div>
  </div>
</div>

<!-- USER INFO MODAL -->
<div class="moverlay" id="uimod">
  <div class="modal">
    <div class="mh"><span class="mh-title">Profile</span>
      <button class="ibtn" onclick="closeModal('uimod')"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
    </div>
    <div class="mb">
      <div class="ph-wrap" style="margin-bottom:14px">
        <div class="av av46" id="ui-av"></div>
        <div><div style="font-size:.93rem;font-weight:700" id="ui-name"></div><div style="font-size:.77rem;color:var(--dim)" id="ui-hand"></div><div style="font-size:.76rem;margin-top:4px;color:var(--acc)" id="ui-online-badge"></div></div>
      </div>
      <div id="ui-bio" style="font-size:.84rem;color:var(--dim);line-height:1.6;margin-bottom:14px"></div>
      <button class="mbtn" id="ui-msgbtn" onclick="chatFromUi()">Send Message</button>
    </div>
  </div>
</div>

<!-- PINS MODAL -->
<div class="moverlay" id="pinsmod">
  <div class="modal">
    <div class="mh"><span class="mh-title">Pinned Messages</span>
      <button class="ibtn" onclick="closeModal('pinsmod')"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
    </div>
    <div class="mb" id="pins-list"></div>
  </div>
</div>

<!-- Lightbox -->
<div id="lb" onclick="closeLb()">
  <button id="lbx" onclick="closeLb()">&times;</button>
  <img id="lb-img" src="" alt="" hidden>
  <video id="lb-video" controls playsinline hidden></video>
</div>
<!-- Toast -->
<div id="toast">Connection lost, retrying...</div>
<audio id="bib-sound" src="assets/bib.wav" preload="auto"></audio>

<script>
window.LD_BOOT = <?= json_encode([
    'me' => $me ? [
        'username' => $me['username'],
        'display' => $me['display'],
        'bio' => $me['bio'] ?? '',
        'photo' => $me['photo'] ?? '',
    ] : null,
    'self' => $_SERVER['PHP_SELF'] ?? 'index.php',
]) ?>;
</script>
<script src="assets/app.js?v=<?php echo filemtime(APP_ROOT . '/assets/app.js'); ?>"></script>
</body>
</html>
