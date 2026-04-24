const POLL_MS = 2500;
const PING_MS = 10000;
const BOOT = window.LD_BOOT || {};
const SELF = BOOT.self || location.pathname;
const EMOJIS = ["👍","❤️","😂","😮","😢","🙏","🔥","🎉","😍","💯","✅","⭐","🤔","👀","💀","😭","🥹","😅","🤣","😡","🥰","💪","👏","🫡","🤯","😱","🤩","🫶","💔","🎯","🚀","💡","🤝","👋","😴","🙄","😒","🫠","💦","🫣"];

let ME = BOOT.me || null;
let chatWith = null;
let chatLastT = 0;
let clientServerOffset = 0;
let fileQueue = [];
let isSending = false;
let isOnline = true;
let isFetching = false;
let lastDay = "";
let settings = { localTime: false };
let onlineSet = new Set();
let usersCache = {};
let uiUsername = null;

const $ = id => document.getElementById(id);

const esc = s => String(s ?? "")
  .replace(/&/g, "&amp;")
  .replace(/</g, "&lt;")
  .replace(/>/g, "&gt;")
  .replace(/"/g, "&quot;")
  .replace(/'/g, "&#039;");

const uid = () => Math.random().toString(36).slice(2, 10);
const ini = s => (s || "?").charAt(0).toUpperCase();

function hsize(bytes) {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1048576) return `${(bytes / 1024).toFixed(1)} KB`;
  return `${(bytes / 1048576).toFixed(1)} MB`;
}

function ficon(mime) {
  if (!mime) return "📎";
  if (mime.startsWith("image/")) return "🖼️";
  if (mime.startsWith("video/")) return "🎬";
  if (mime.startsWith("audio/")) return "🎵";
  if (mime === "application/pdf") return "📄";
  if (mime.includes("zip")) return "🗜️";
  if (mime.includes("word")) return "📝";
  if (mime.includes("spreadsheet") || mime.includes("excel")) return "📊";
  return "📎";
}

function isRTL(text) {
  return /[\u0591-\u07FF\uFB1D-\uFDFD\uFE70-\uFEFC]/.test(text || "");
}

function serverNow() {
  return Math.floor(Date.now() / 1000) + clientServerOffset;
}

function fmtTime(ts) {
  const d = new Date(ts * 1000);
  if (settings.localTime) {
    return d.toLocaleTimeString([], { hour: "2-digit", minute: "2-digit" });
  }
  return `${d.getUTCHours().toString().padStart(2, "0")}:${d.getUTCMinutes().toString().padStart(2, "0")}`;
}

function fmtDay(ts) {
  const now = new Date(serverNow() * 1000);
  const d = new Date(ts * 1000);
  const nowDay = new Date(now.getUTCFullYear(), now.getUTCMonth(), now.getUTCDate());
  const msgDay = new Date(d.getUTCFullYear(), d.getUTCMonth(), d.getUTCDate());
  const diff = Math.round((nowDay - msgDay) / 86400000);
  if (diff === 0) return "Today";
  if (diff === 1) return "Yesterday";
  return d.toLocaleDateString([], { month: "short", day: "numeric", year: "numeric" });
}

function isAtBot(el) {
  return el.scrollTop + el.clientHeight >= el.scrollHeight - 110;
}

function scrollBot(el) {
  el.scrollTop = el.scrollHeight;
}

function avHtml(photo, display, cls, online = false) {
  const ring = online ? ` av-online${cls.includes("34") || cls.includes("28") ? " av-online-sm" : ""}` : "";
  if (photo) {
    return `<div class="av ${cls}${ring}"><img src="${SELF}?dl=${encodeURIComponent(photo)}&inline=1" alt="${esc(display)}" onerror="this.parentElement.innerHTML='${esc(ini(display))}'"></div>`;
  }
  return `<div class="av ${cls}${ring}">${esc(ini(display))}</div>`;
}

function setAv(el, photo, display, online = false) {
  const ring = online ? " av-online" : "";
  el.className = el.className.replace(/av-online[\w-]*/g, "").trim() + ring;
  if (photo) {
    el.innerHTML = `<img src="${SELF}?dl=${encodeURIComponent(photo)}&inline=1" alt="${esc(display)}" onerror="this.parentElement.innerHTML='${esc(ini(display))}'">`;
  } else {
    el.innerHTML = esc(ini(display));
  }
}

function isOnceMediaFile(file) {
  return !!file && (file.type.startsWith("image/") || file.type.startsWith("video/"));
}

function canUseOnceSelection() {
  return !!(chatWith && chatWith !== "__saved__" && fileQueue.length === 1 && isOnceMediaFile(fileQueue[0].file));
}

function syncOnceToggle() {
  const visible = canUseOnceSelection();
  $("once-lbl").style.display = visible ? "flex" : "none";
  if (!visible) $("once-chk").checked = false;
}

function setOnceBubbleState(row, viewed) {
  const bubble = row?.querySelector(".once-bub");
  if (!bubble) return;
  bubble.className = `once-bub${viewed ? " once-viewed" : ""}`;
  bubble.removeAttribute("onclick");
  bubble.innerHTML = '<span class="once-ico">🔒</span><div><div class="once-label">Hidden Media Removed</div><div class="once-sub">This one-time media is no longer available</div></div>';
}

function base64ToBlob(base64, mime) {
  const bin = atob(base64);
  const bytes = new Uint8Array(bin.length);
  for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
  return new Blob([bytes], { type: mime || "application/octet-stream" });
}

function loadSets() {
  try {
    const s = JSON.parse(localStorage.getItem("ld4") || "{}");
    settings.localTime = !!s.lt;
  } catch (_) {}
  $("tog-lt").checked = settings.localTime;
}

function saveSets() {
  settings.localTime = $("tog-lt").checked;
  localStorage.setItem("ld4", JSON.stringify({ lt: settings.localTime }));
}

function openModal(id) {
  $(id).classList.add("on");
}

function closeModal(id) {
  $(id).classList.remove("on");
}

function openSb() {
  $("sb").classList.add("on");
  $("sboverlay").classList.add("on");
}

function closeSb() {
  $("sb").classList.remove("on");
  $("sboverlay").classList.remove("on");
}

function showTab(tab) {
  $("fli").style.display = tab === "login" ? "block" : "none";
  $("fre").style.display = tab === "register" ? "block" : "none";
  $("tab-li").classList.toggle("on", tab === "login");
  $("tab-re").classList.toggle("on", tab === "register");
}

async function apiJson(url, options = {}) {
  const res = await fetch(url, { headers: { "X-Requested-With": "XMLHttpRequest" }, ...options });
  return res.json();
}

async function doLogin() {
  const btn = $("li-btn");
  const err = $("li-err");
  err.textContent = "";
  btn.disabled = true;
  try {
    const fd = new FormData();
    fd.append("action", "login");
    fd.append("username", $("li-u").value.trim());
    fd.append("password", $("li-p").value);
    const d = await apiJson(SELF, { method: "POST", body: fd });
    if (!d.ok) {
      err.textContent = d.error;
      btn.disabled = false;
      return;
    }
    ME = { username: d.username, display: d.display, bio: "", photo: d.photo || "" };
    enterApp();
  } catch (_) {
    err.textContent = "Network error.";
    btn.disabled = false;
  }
}

async function doRegister() {
  const btn = $("re-btn");
  const err = $("re-err");
  err.textContent = "";
  btn.disabled = true;
  try {
    const fd = new FormData();
    fd.append("action", "register");
    fd.append("username", $("re-u").value.trim());
    fd.append("display", $("re-d").value.trim());
    fd.append("password", $("re-p").value);
    const d = await apiJson(SELF, { method: "POST", body: fd });
    if (!d.ok) {
      err.textContent = d.error;
      btn.disabled = false;
      return;
    }
    ME = { username: d.username, display: d.display, bio: "", photo: "" };
    enterApp();
  } catch (_) {
    err.textContent = "Network error.";
    btn.disabled = false;
  }
}

async function doLogout() {
  const fd = new FormData();
  fd.append("action", "logout");
  await fetch(SELF, { method: "POST", body: fd, headers: { "X-Requested-With": "XMLHttpRequest" } }).catch(() => {});
  closeModal("profmod");
  ME = null;
  chatWith = null;
  $("app").classList.remove("on");
  $("auth").classList.add("on");
}

function enterApp() {
  $("auth").classList.remove("on");
  $("app").classList.add("on");
  $("me-name").textContent = ME.display;
  $("me-hand").textContent = `@${ME.username}`;
  setAv($("me-av"), ME.photo, ME.display);
  loadContacts();
  startPolling();
  startPing();
}

function setConn(v) {
  if (v === isOnline) return;
  isOnline = v;
  $("cdot").className = `cdot ${v ? "on" : "off"}`;
  $("toast").classList.toggle("on", !v);
}

async function pingServer() {
  try {
    const fd = new FormData();
    fd.append("action", "online_ping");
    const d = await apiJson(SELF, { method: "POST", body: fd });
    if (d.ok) clientServerOffset = d.server_time - Math.floor(Date.now() / 1000);
    setConn(true);
  } catch (_) {
    setConn(false);
  }
}

function startPing() {
  pingServer();
  setInterval(pingServer, PING_MS);
}

async function refreshOnline() {
  try {
    const d = await apiJson(`${SELF}?action=online_status`);
    if (d.ok) {
      onlineSet = new Set(d.online);
      updateContactOnlineRings();
    }
  } catch (_) {}
}

function updateContactOnlineRings() {
  document.querySelectorAll(".ci[data-user]").forEach(el => {
    const u = el.dataset.user;
    const av = el.querySelector(".av");
    if (!av) return;
    const isOn = onlineSet.has(u);
    av.classList.toggle("av-online", isOn);
    av.classList.toggle("av-online-sm", isOn);
  });
  if (chatWith && chatWith !== "__saved__") {
    $("ch-av").classList.toggle("av-online", onlineSet.has(chatWith));
    $("ch-sub").textContent = onlineSet.has(chatWith) ? "online" : `@${chatWith}`;
  }
}

function openProfModal() {
  if (!ME) return;
  $("pr-disp").value = ME.display;
  $("pr-user").value = ME.username;
  $("pr-bio").value = ME.bio || "";
  $("pr-pass").value = "";
  $("pr-err").textContent = "";
  setAv($("prof-av"), ME.photo, ME.display);
  openModal("profmod");
}

async function uploadPhoto(inp) {
  if (!inp.files[0]) return;
  const fd = new FormData();
  fd.append("action", "upload_photo");
  fd.append("photo", inp.files[0]);
  try {
    const d = await apiJson(SELF, { method: "POST", body: fd });
    if (d.ok) {
      ME.photo = d.photo;
      setAv($("prof-av"), ME.photo, ME.display);
      setAv($("me-av"), ME.photo, ME.display);
    }
  } catch (_) {}
}

async function saveProf() {
  $("pr-err").textContent = "";
  const fd = new FormData();
  fd.append("action", "update_profile");
  fd.append("display", $("pr-disp").value.trim());
  fd.append("username", $("pr-user").value.trim());
  fd.append("bio", $("pr-bio").value.trim());
  fd.append("password", $("pr-pass").value.trim());
  try {
    const d = await apiJson(SELF, { method: "POST", body: fd });
    if (!d.ok) {
      $("pr-err").textContent = d.error;
      return;
    }
    ME.username = d.username;
    ME.display = d.display;
    ME.bio = d.bio;
    $("me-name").textContent = ME.display;
    $("me-hand").textContent = `@${ME.username}`;
    setAv($("me-av"), ME.photo, ME.display);
    closeModal("profmod");
  } catch (_) {
    $("pr-err").textContent = "Network error.";
  }
}

function openUiModal(username, display, photo, bio) {
  uiUsername = username;
  $("ui-name").textContent = display;
  $("ui-hand").textContent = `@${username}`;
  $("ui-bio").textContent = bio || "";
  $("ui-online-badge").textContent = onlineSet.has(username) ? "Online" : "";
  setAv($("ui-av"), photo, display, onlineSet.has(username));
  $("ui-msgbtn").style.display = username === "__saved__" || username === ME.username ? "none" : "block";
  openModal("uimod");
}

function chatFromUi() {
  closeModal("uimod");
  if (uiUsername && uiUsername !== ME.username) {
    const u = usersCache[uiUsername] || {};
    openChat(uiUsername, u.display || uiUsername, u.photo || "");
  }
}

let stimer = null;
async function doSearch(q) {
  try {
    const d = await apiJson(`${SELF}?action=search&q=${encodeURIComponent(q)}`);
    const el = $("sres");
    if (!d.results.length) {
      el.classList.remove("on");
      return;
    }
    el.innerHTML = d.results.map(u => {
      usersCache[u.username] = { display: u.display, photo: u.photo, bio: u.bio };
      return `<div class="sri" onclick="openChat('${esc(u.username)}','${esc(u.display)}','${esc(u.photo || "")}');$('sinput').value='';$('sres').classList.remove('on');closeSb();">
        ${avHtml(u.photo, u.display, "av28", u.online)}
        <div><div style="font-size:.83rem;font-weight:600">${esc(u.display)}</div><div style="font-size:.69rem;color:var(--dim)">@${esc(u.username)}</div></div>
      </div>`;
    }).join("");
    el.classList.add("on");
  } catch (_) {}
}

async function loadContacts() {
  try {
    const d = await apiJson(`${SELF}?action=contacts`);
    if (!d.ok) return;
    setConn(true);
    d.contacts.forEach(c => {
      if (c.username !== "__saved__") usersCache[c.username] = { display: c.display, photo: c.photo || "", bio: "" };
    });
    renderContacts(d.contacts);
    refreshOnline();
  } catch (_) {
    setConn(false);
  }
}

function renderContacts(contacts) {
  const el = $("clist");
  if (!contacts.length) {
    el.innerHTML = '<div class="noc">No conversations yet.<br>Search to start chatting.</div>';
    return;
  }
  el.innerHTML = contacts.map(c => {
    const saved = c.username === "__saved__";
    const txt = c.last_msg ? contactPreview(c.last_msg) : "";
    const time = c.last_msg ? fmtDay(c.last_msg.time) : "";
    const badge = c.unread > 0 ? `<div class="badge">${c.unread > 99 ? "99+" : c.unread}</div>` : "";
    const av = saved ? '<div class="av av46 av-saved">🔖</div>' : avHtml(c.photo || "", c.display, "av46", c.online || onlineSet.has(c.username));
    return `<div class="ci${chatWith === c.username ? " on" : ""}" data-user="${esc(c.username)}" onclick="openChat('${esc(c.username)}','${esc(c.display)}','${esc(c.photo || "")}');closeSb();">
      ${av}
      <div class="cin"><div class="cin-name">${esc(c.display)}</div><div class="cin-prev">${esc(txt)}</div></div>
      <div class="cim"><div class="cit">${esc(time)}</div>${badge}</div>
    </div>`;
  }).join("");
}

function contactPreview(message) {
  if (message.type === "file") {
    if (message.once) {
      return message.viewed ? "🔒 Hidden media removed" : "🔒 Hidden media";
    }
    return `📎 ${message.origname || "File"}`;
  }
  return (message.text || "").slice(0, 48);
}

function openChat(username, display, photo) {
  if (chatWith === username) return;
  chatWith = username;
  chatLastT = 0;
  lastDay = "";
  isFetching = false;
  $("es").style.display = "none";
  $("ch").classList.add("on");
  $("msgs").style.display = "flex";
  $("msgs").style.flexDirection = "column";
  $("ibar").classList.add("on");
  if (username === "__saved__") {
    $("ch-av").className = "av av34 av-saved";
    $("ch-av").innerHTML = "🔖";
  } else {
    $("ch-av").className = "av av34";
    setAv($("ch-av"), photo, display, onlineSet.has(username));
  }
  $("ch-name").textContent = display;
  $("ch-sub").textContent = username === "__saved__" ? "Your private notes" : (onlineSet.has(username) ? "online" : `@${username}`);
  $("msgs").innerHTML = "";
  syncOnceToggle();
  document.querySelectorAll(".ci").forEach(el => el.classList.toggle("on", el.dataset.user === username));
  loadPinBar();
  fetchMessages(true);
}

function closeChat() {
  chatWith = null;
  $("ch").classList.remove("on");
  $("msgs").style.display = "none";
  $("ibar").classList.remove("on");
  $("pinbar").classList.remove("on");
  $("es").style.display = "";
  document.querySelectorAll(".ci").forEach(el => el.classList.remove("on"));
  syncOnceToggle();
  openSb();
}

async function fetchMessages(initial = false) {
  if (!chatWith || isFetching) return;
  isFetching = true;
  try {
    const d = await apiJson(`${SELF}?action=messages&with=${encodeURIComponent(chatWith)}&since=${chatLastT}`);
    if (!d.ok) {
      isFetching = false;
      return;
    }
    if (d.server_time) clientServerOffset = d.server_time - Math.floor(Date.now() / 1000);
    setConn(true);
    if (d.messages.length) {
      const msgsEl = $("msgs");
      const wasBot = isAtBot(msgsEl);
      appendMsgs(d.messages);
      if (initial || wasBot) scrollBot(msgsEl);
      d.messages.forEach(m => {
        chatLastT = Math.max(chatLastT, m.time);
      });
      loadContacts();
    }
    refreshTicks();
  } catch (_) {
    setConn(false);
  }
  isFetching = false;
}

async function refreshTicks() {
  if (!chatWith || chatWith === "__saved__") return;
  try {
    const d = await apiJson(`${SELF}?action=messages&with=${encodeURIComponent(chatWith)}&since=0`);
    if (!d.ok) return;
    d.messages.forEach(m => {
      const row = document.querySelector(`.mrow[data-mid="${CSS.escape(m.id)}"]`);
      if (!row) return;
      const tick = row.querySelector(".tick");
      if (tick) {
        if (m.read) {
          tick.className = "tick r";
          tick.textContent = "✓✓";
        } else if (m.delivered) {
          tick.className = "tick d";
          tick.textContent = "✓✓";
        } else {
          tick.className = "tick s";
          tick.textContent = "✓";
        }
      }
      if (m.once && m.viewed) setOnceBubbleState(row, true);
      const rbar = row.querySelector(".rbar");
      const newRHtml = buildRHtml(m);
      if (rbar) rbar.outerHTML = newRHtml || "";
      else if (newRHtml) row.insertAdjacentHTML("beforeend", newRHtml);
    });
    if (d.server_time) clientServerOffset = d.server_time - Math.floor(Date.now() / 1000);
  } catch (_) {}
}

function appendMsgs(msgs) {
  const el = $("msgs");
  msgs.forEach(m => {
    const day = fmtDay(m.time);
    if (day !== lastDay) {
      lastDay = day;
      const sep = document.createElement("div");
      sep.className = "dsep";
      sep.textContent = day;
      el.appendChild(sep);
    }
    if (document.querySelector(`.mrow[data-mid="${CSS.escape(m.id)}"]`)) return;
    el.appendChild(buildRow(m));
  });
}

function buildRow(m) {
  const isMe = m.from === ME.username;
  const row = document.createElement("div");
  row.className = `mrow ${isMe ? "me" : "ot"}`;
  row.dataset.mid = m.id;

  let tickHtml = "";
  if (isMe && chatWith !== "__saved__") {
    if (m.read) tickHtml = '<span class="tick r">✓✓</span>';
    else if (m.delivered) tickHtml = '<span class="tick d">✓✓</span>';
    else tickHtml = '<span class="tick s">✓</span>';
  }

  let content = "";
  if (m.type === "file") {
    const dlUrl = `${SELF}?dl=${encodeURIComponent(m.filename || "")}`;
    const isImg = (m.mime || "").startsWith("image/");
    if (m.once) {
      if (m.viewed) {
        content = '<div class="once-bub once-viewed"><span class="once-ico">🔒</span><div><div class="once-label">Hidden Media Removed</div><div class="once-sub">This one-time media is no longer available</div></div></div>';
      } else if (!isMe) {
        content = `<div class="once-bub" onclick="viewOnce('${esc(m.id)}',this)"><span class="once-ico">${isImg ? "📷" : "🎬"}</span><div><div class="once-label">Hidden Media</div><div class="once-sub">Open once • removed right after</div></div></div>`;
      } else {
        content = `<div class="once-bub"><span class="once-ico">${isImg ? "📷" : "🎬"}</span><div><div class="once-label">Hidden Media Sent</div><div class="once-sub">${m.viewed ? "Removed after opening" : "Waiting for receiver"}</div></div></div>`;
      }
    } else if (isImg) {
      content = `<img class="imgp" src="${dlUrl}&inline=1" alt="${esc(m.origname || "")}" loading="lazy" onclick="openLb('${dlUrl}&inline=1','image')">`;
    } else {
      content = `<a class="fbub" href="${dlUrl}" download><span class="fbi">${ficon(m.mime)}</span><div><span class="fbn">${esc(m.origname || "file")}</span><span class="fbs">${hsize(m.size || 0)} · download</span></div></a>`;
    }
  } else {
    content = `<div class="bub${isRTL(m.text) ? " rtl" : ""}">${esc(m.text || "")}</div>`;
  }

  row.innerHTML = `<button class="rbtn" onclick="toggleEp(event,this.closest('.mrow'))">😊</button><div class="epick"><div class="epg">${EMOJIS.map(e => `<button class="ep" onclick="sendReact('${esc(m.id)}','${esc(e)}')">${e}</button>`).join("")}</div></div>${content}<div class="mmeta"><span class="mtime">${fmtTime(m.time)}</span>${tickHtml}</div>${buildRHtml(m)}<div class="ctxm"></div>`;
  row.addEventListener("contextmenu", e => {
    e.preventDefault();
    showCtx(e, row, m);
  });
  let pt;
  row.addEventListener("touchstart", e => {
    pt = setTimeout(() => showCtx(e.touches[0], row, m), 500);
  }, { passive: true });
  row.addEventListener("touchend", () => clearTimeout(pt));
  row.addEventListener("touchmove", () => clearTimeout(pt));
  return row;
}

function buildRHtml(m) {
  const entries = Object.entries(m.reactions || {}).filter(([, users]) => users.length > 0);
  if (!entries.length) return "";
  return `<div class="rbar">${entries.map(([emoji, users]) => `<div class="rchip${users.includes(ME.username) ? " mine" : ""}" onclick="sendReact('${esc(m.id)}','${esc(emoji)}')">${emoji}<span class="rcount">${users.length}</span></div>`).join("")}</div>`;
}

async function viewOnce(mid, bubEl) {
  if (!chatWith) return;
  try {
    const fd = new FormData();
    fd.append("action", "view_once");
    fd.append("with", chatWith);
    fd.append("mid", mid);
    const d = await apiJson(SELF, { method: "POST", body: fd });
    if (!d.ok) throw new Error("view once failed");
    const blob = base64ToBlob(d.data || "", d.mime || "application/octet-stream");
    const url = URL.createObjectURL(blob);
    openLb(url, (d.mime || "").startsWith("video/") ? "video" : "image");
    setOnceBubbleState(bubEl.closest(".mrow"), true);
    await refreshTicks();
  } catch (_) {
    refreshTicks();
  }
}

function showCtx(e, row, m) {
  closeAllPop();
  const menu = row.querySelector(".ctxm");
  menu.innerHTML = `
    <div class="ctxi" onclick="toggleEp(null,this.closest('.mrow'))">React</div>
    <div class="ctxsep"></div>
    <div class="ctxi" onclick="pinMsg('${esc(m.id)}','me')">Pin for me</div>
    ${chatWith !== "__saved__" ? `<div class="ctxi" onclick="pinMsg('${esc(m.id)}','both')">Pin for everyone</div>` : ""}
  `;
  menu.classList.add("on");
  setTimeout(() => {
    const r = menu.getBoundingClientRect();
    if (r.right > window.innerWidth - 8) {
      menu.style.right = "auto";
      menu.style.left = "-160px";
    }
  }, 0);
}

function closeAllPop() {
  document.querySelectorAll(".ctxm.on").forEach(m => m.classList.remove("on"));
  document.querySelectorAll(".epick.on").forEach(p => p.classList.remove("on"));
}

function toggleEp(e, row) {
  if (e) e.stopPropagation();
  if (!row) return;
  const picker = row.querySelector(".epick");
  if (!picker) return;
  const wasOn = picker.classList.contains("on");
  closeAllPop();
  if (!wasOn) picker.classList.add("on");
}

async function sendReact(mid, emoji) {
  if (!chatWith) return;
  closeAllPop();
  const fd = new FormData();
  fd.append("action", "react");
  fd.append("to", chatWith);
  fd.append("mid", mid);
  fd.append("emoji", emoji);
  try {
    await fetch(SELF, { method: "POST", body: fd, headers: { "X-Requested-With": "XMLHttpRequest" } });
    await refreshTicks();
  } catch (_) {}
}

function convKey() {
  if (!chatWith) return "";
  if (chatWith === "__saved__") return `saved__${ME.username}`;
  return [ME.username, chatWith].sort().join("__");
}

async function pinMsg(mid, scope) {
  if (!chatWith) return;
  closeAllPop();
  const fd = new FormData();
  fd.append("action", "pin");
  fd.append("to", chatWith);
  fd.append("mid", mid);
  fd.append("scope", scope);
  try {
    await fetch(SELF, { method: "POST", body: fd, headers: { "X-Requested-With": "XMLHttpRequest" } });
    loadPinBar();
  } catch (_) {}
}

async function loadPinBar() {
  if (!chatWith) return;
  try {
    const d = await apiJson(`${SELF}?action=get_pins&conv=${encodeURIComponent(convKey())}`);
    if (d.ok && d.pins.length) {
      const last = d.pins[d.pins.length - 1];
      const txt = last.message.type === "file" ? `📎 ${last.message.origname || "File"}` : (last.message.text || "");
      $("pb-txt").textContent = txt;
      $("pinbar").classList.add("on");
      $("pins-btn").style.display = "grid";
    } else {
      $("pinbar").classList.remove("on");
      $("pins-btn").style.display = "none";
    }
  } catch (_) {}
}

function hidePinBar(e) {
  e.stopPropagation();
  $("pinbar").classList.remove("on");
}

async function viewPins() {
  if (!chatWith) return;
  try {
    const d = await apiJson(`${SELF}?action=get_pins&conv=${encodeURIComponent(convKey())}`);
    const el = $("pins-list");
    if (!d.ok || !d.pins.length) {
      el.innerHTML = '<div style="color:var(--faint);font-size:.84rem;text-align:center;padding:20px">No pinned messages.</div>';
      openModal("pinsmod");
      return;
    }
    el.innerHTML = d.pins.map(p => {
      const txt = p.message.type === "file" ? `📎 ${p.message.origname || "File"}` : (p.message.text || "");
      return `<div style="border:1px solid var(--border);border-radius:10px;padding:11px;margin-bottom:9px">
        <div style="font-size:.76rem;color:var(--dim);margin-bottom:4px">${fmtDay(p.pinned_at)} · ${p.scope === "both" ? "For everyone" : "For me only"}</div>
        <div style="font-size:.87rem;white-space:pre-wrap;word-break:break-word">${esc(txt)}</div>
        <button onclick="unpinMsg('${esc(p.mid)}')" style="font-size:.74rem;color:var(--red);margin-top:7px;background:none;border:none;cursor:pointer">Unpin</button>
      </div>`;
    }).join("");
    openModal("pinsmod");
  } catch (_) {}
}

async function unpinMsg(mid) {
  const fd = new FormData();
  fd.append("action", "unpin");
  fd.append("mid", mid);
  await fetch(SELF, { method: "POST", body: fd, headers: { "X-Requested-With": "XMLHttpRequest" } }).catch(() => {});
  viewPins();
  loadPinBar();
}

async function sendAll() {
  if (!chatWith || isSending) return;
  const ta = $("msginput");
  const text = ta.value.trim();
  const hasText = text !== "";
  const hasFiles = fileQueue.length > 0;
  if (!hasText && !hasFiles) return;

  isSending = true;
  $("sndbtn").disabled = true;
  const staged = [...fileQueue];
  const once = $("once-chk").checked && staged.length === 1 && isOnceMediaFile(staged[0].file);
  fileQueue = [];
  renderFQ();
  ta.value = "";
  ta.style.height = "auto";
  const newMsgs = [];

  try {
    if (hasText) {
      const fd = new FormData();
      fd.append("action", "send");
      fd.append("to", chatWith);
      fd.append("text", text);
      const d = await apiJson(SELF, { method: "POST", body: fd });
      if (d.ok && d.message) newMsgs.push(d.message);
    }

    if (staged.length) {
      showProg(staged.length === 1 ? `Uploading ${staged[0].file.name}` : `Uploading ${staged.length} files`);
      const fd = new FormData();
      fd.append("action", "file_upload");
      fd.append("to", chatWith);
      if (once) fd.append("once", "1");
      staged.forEach(e => fd.append("files[]", e.file, e.file.name));
      const d = await xhrUp(SELF, fd, p => setProg(p));
      doneProg();
      if (d.ok && d.messages) newMsgs.push(...d.messages);
    }

    if (newMsgs.length) {
      appendMsgs(newMsgs);
      scrollBot($("msgs"));
      newMsgs.forEach(m => {
        chatLastT = Math.max(chatLastT, m.time);
      });
      loadContacts();
    }
    setConn(true);
  } catch (_) {
    setConn(false);
    $("uprog").style.display = "none";
    fileQueue = [...staged, ...fileQueue];
    renderFQ();
  }

  isSending = false;
  $("sndbtn").disabled = false;
  $("msginput").focus();
}

function renderFQ() {
  const el = $("fqueue");
  $("attlbl").classList.toggle("has", fileQueue.length > 0);
  syncOnceToggle();
  el.innerHTML = "";
  fileQueue.forEach(entry => {
    const item = document.createElement("div");
    item.className = "fqi";
    if (entry.file.type.startsWith("image/")) {
      const img = document.createElement("img");
      img.className = "fqthumb";
      const rd = new FileReader();
      rd.onload = e => { img.src = e.target.result; };
      rd.readAsDataURL(entry.file);
      item.appendChild(img);
    } else {
      const ic = document.createElement("div");
      ic.className = "fqicon";
      ic.textContent = ficon(entry.file.type);
      item.appendChild(ic);
    }
    item.insertAdjacentHTML("beforeend", `<div style="min-width:0"><span class="fqname">${esc(entry.file.name)}</span><span class="fqsize">${hsize(entry.file.size)}</span></div><button class="fqrm" data-id="${entry.id}">&times;</button>`);
    item.querySelector(".fqrm").onclick = () => {
      fileQueue = fileQueue.filter(e => e.id !== entry.id);
      renderFQ();
    };
    el.appendChild(item);
  });
}

function addFiles(files) {
  Array.from(files).forEach(f => fileQueue.push({ file: f, id: uid() }));
  renderFQ();
}

function showProg(label) {
  $("uplabel").textContent = label;
  $("upbar").classList.remove("done");
  $("upbar").style.width = "0%";
  $("uppct").textContent = "0%";
  $("uprog").style.display = "block";
}

function setProg(pct) {
  const v = Math.round(pct);
  $("upbar").style.width = `${v}%`;
  $("uppct").textContent = `${v}%`;
}

function doneProg() {
  setProg(100);
  $("upbar").classList.add("done");
  setTimeout(() => {
    $("uprog").style.display = "none";
    $("upbar").style.width = "0%";
  }, 650);
}

function xhrUp(url, fd, onP) {
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    xhr.open("POST", url);
    xhr.setRequestHeader("X-Requested-With", "XMLHttpRequest");
    xhr.upload.onprogress = e => {
      if (e.lengthComputable) onP(e.loaded / e.total * 100);
    };
    xhr.onload = () => {
      try {
        resolve(JSON.parse(xhr.responseText));
      } catch (_) {
        reject(new Error("Bad JSON"));
      }
    };
    xhr.onerror = () => reject(new Error("Network error"));
    xhr.send(fd);
  });
}

function openLb(src, kind = "image") {
  const img = $("lb-img");
  const video = $("lb-video");
  if (kind === "video") {
    img.hidden = true;
    img.src = "";
    video.hidden = false;
    video.src = src;
    video.load();
  } else {
    video.hidden = true;
    video.pause();
    video.removeAttribute("src");
    video.load();
    img.hidden = false;
    img.src = src;
  }
  $("lb").classList.add("on");
}

function closeLb() {
  const img = $("lb-img");
  const video = $("lb-video");
  if (img.src.startsWith("blob:")) URL.revokeObjectURL(img.src);
  if (video.src.startsWith("blob:")) URL.revokeObjectURL(video.src);
  $("lb").classList.remove("on");
  img.src = "";
  img.hidden = true;
  video.pause();
  video.removeAttribute("src");
  video.hidden = true;
  video.load();
}

function startPolling() {
  async function tick() {
    await fetchMessages();
    await refreshOnline();
    await loadContacts();
    setTimeout(tick, POLL_MS);
  }
  tick();
}

document.querySelectorAll(".moverlay").forEach(el => el.addEventListener("click", e => {
  if (e.target === el) el.classList.remove("on");
}));

$("li-p").addEventListener("keydown", e => { if (e.key === "Enter") doLogin(); });
$("re-p").addEventListener("keydown", e => { if (e.key === "Enter") doRegister(); });
$("ch-info").addEventListener("click", () => {
  if (!chatWith || chatWith === "__saved__") return;
  const u = usersCache[chatWith] || {};
  openUiModal(chatWith, $("ch-name").textContent, u.photo || "", u.bio || "");
});
$("sinput").addEventListener("input", function () {
  clearTimeout(stimer);
  const q = this.value.trim();
  if (!q) {
    $("sres").classList.remove("on");
    return;
  }
  stimer = setTimeout(() => doSearch(q), 240);
});
$("fileinp").addEventListener("change", function () {
  addFiles(this.files);
  this.value = "";
});

const caEl = $("ca");
let dc = 0;
caEl.addEventListener("dragenter", e => { e.preventDefault(); dc++; $("dropov").classList.add("on"); });
caEl.addEventListener("dragleave", () => { dc--; if (dc <= 0) { dc = 0; $("dropov").classList.remove("on"); } });
caEl.addEventListener("dragover", e => e.preventDefault());
caEl.addEventListener("drop", e => {
  e.preventDefault();
  dc = 0;
  $("dropov").classList.remove("on");
  if (e.dataTransfer.files.length) addFiles(e.dataTransfer.files);
});

document.addEventListener("paste", e => {
  if (!chatWith) return;
  const files = Array.from(e.clipboardData?.items || []).filter(i => i.kind === "file").map(i => i.getAsFile()).filter(Boolean);
  if (files.length) addFiles(files);
});

document.addEventListener("click", e => {
  if (!$("sres").contains(e.target) && !$("sinput").contains(e.target)) $("sres").classList.remove("on");
  if (!e.target.closest(".ctxm") && !e.target.closest(".rbtn") && !e.target.closest(".epick")) closeAllPop();
});

document.addEventListener("keydown", e => {
  if (e.key === "Escape") {
    closeLb();
    closeAllPop();
  }
});

$("lb").addEventListener("click", e => {
  if (e.target === $("lb")) closeLb();
});

const ta = $("msginput");
ta.addEventListener("input", () => {
  ta.style.height = "auto";
  ta.style.height = `${Math.min(ta.scrollHeight, 108)}px`;
});
ta.addEventListener("keydown", e => {
  if (e.key === "Enter" && !e.shiftKey) {
    e.preventDefault();
    sendAll();
  }
});

loadSets();
if (ME) {
  $("me-name").textContent = ME.display;
  $("me-hand").textContent = `@${ME.username}`;
  setAv($("me-av"), ME.photo, ME.display);
  loadContacts();
  startPolling();
  startPing();
}
