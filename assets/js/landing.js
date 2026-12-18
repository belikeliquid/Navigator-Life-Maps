/* Navigator Life Maps — login / signup landing (/maps/ when logged out). Markup: templates/landing.php */
(function() {
if (!document.getElementById('nmm-login-btn')) return;
const REST  = NMM.restUrl;

function showError(el, msg) { el.textContent = msg; el.style.display = 'block'; }
function hideError(el) { el.style.display = 'none'; }

// Opened from an invitation email: /maps/?invite=TOKEN
const INVITE = new URLSearchParams(location.search).get('invite') || '';
let inviteOk = false;
async function afterAuth(data) {
  window.location.href = data && data.map_id ? NMM.editorUrl + '?map_id=' + data.map_id : NMM.homeUrl + '/maps/';
}
if (INVITE) {
  fetch(REST + 'invite/' + encodeURIComponent(INVITE)).then(function(r) { return r.json(); }).then(function(inv) {
    const banner = document.getElementById('nmm-invite-banner');
    banner.style.display = '';
    if (!inv || !inv.valid) {
      banner.classList.add('nmm-invite-expired');
      banner.textContent = 'This invitation has expired or was already used. Ask the person who invited you to share the map again.';
      return;
    }
    inviteOk = true;
    const esc = NMMCore.esc;
    banner.innerHTML = '<strong>' + esc(inv.by) + ' invited you to collaborate on “' + esc(inv.map_title) + '”.</strong>' +
      '<span>Create your free account to open it (no invitation code needed), or log in if you already have one.</span>';
    const email = document.getElementById('nmm-signup-email');
    if (email && !email.value) email.value = inv.email;
    const code = document.getElementById('nmm-signup-invite-field'), toggle = document.getElementById('nmm-signup-invite-toggle');
    if (code) code.hidden = true;
    if (toggle) toggle.hidden = true;
  }).catch(function() {});
}

// LOGIN
document.getElementById('nmm-login-btn').addEventListener('click', async function() {
  const user = document.getElementById('nmm-login-user').value.trim();
  const pass = document.getElementById('nmm-login-pass').value;
  const err  = document.getElementById('nmm-login-error');
  hideError(err);
  if (!user || !pass) { showError(err, 'Please enter your username and password.'); return; }
  const btn = this; btn.textContent = 'Logging in...'; btn.disabled = true;
  const tsToken = await waitTurnstile('login');
  if (tsEls.login && !tsToken) { showError(err, TS_WAIT); btn.textContent = 'Log in'; btn.disabled = false; return; }
  fetch(REST + 'auth/login', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' }, // no nonce: this page acts for nobody yet, and an old one would be refused
    body: JSON.stringify({ username: user, password: pass, turnstile_token: tsToken, invite: INVITE })
  }).then(function(r){ return r.json(); }).then(function(data) {
    if (data.success) { afterAuth(data); }
    else { showError(err, data.message || 'Login failed. Please check your details.'); btn.textContent = 'Log in'; btn.disabled = false; resetTurnstile('login'); }
  }).catch(function(){ showError(err, 'Connection error. Please try again.'); btn.textContent = 'Log in'; btn.disabled = false; resetTurnstile('login'); });
});

document.getElementById('nmm-login-pass').addEventListener('keydown', function(e) {
  if (e.key === 'Enter') document.getElementById('nmm-login-btn').click();
});

// Cloudflare Turnstile. Other forms on the page (the email popup) load the same script
// in explicit mode, which leaves a plain .cf-turnstile empty, so login and signup render
// their own widgets and read each token by widget id.
const tsEls = { login: document.getElementById('nmm-login-turnstile'), signup: document.getElementById('nmm-signup-turnstile') };
const tsWidgets = {};
function renderTurnstile() {
  if (!tsEls.login && !tsEls.signup) return;
  if (!window.turnstile) {
    if (!document.querySelector('script[src*="challenges.cloudflare.com/turnstile"]')) {
      const s = document.createElement('script');
      s.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit'; s.async = true;
      document.head.appendChild(s);
    }
    setTimeout(renderTurnstile, 200);
    return;
  }
  ['login', 'signup'].forEach(function(k) {
    // interaction-only: no box at all unless Cloudflare needs the person to click
    if (tsEls[k]) tsWidgets[k] = window.turnstile.render(tsEls[k], { sitekey: tsEls[k].dataset.sitekey, theme: 'light', appearance: 'interaction-only' });
  });
}
function turnstileToken(k) { return tsWidgets[k] !== undefined ? window.turnstile.getResponse(tsWidgets[k]) || '' : ''; }
// The check runs in the background, so give it up to a few seconds after a click
async function waitTurnstile(k) {
  if (!tsEls[k]) return '';
  for (let i = 0; i < 30; i++) {
    const t = turnstileToken(k);
    if (t) return t;
    await new Promise(function(r) { setTimeout(r, 200); });
  }
  return turnstileToken(k);
}
// A token works once, so a failed attempt needs a fresh one
function resetTurnstile(k) { if (tsWidgets[k] !== undefined) window.turnstile.reset(tsWidgets[k]); }
const TS_WAIT = 'The security check hasn\'t finished yet. If a box appeared, please complete it, then try again.';

// Invitation code: folded behind "Have an invitation code?"
const codeToggle = document.getElementById('nmm-signup-invite-toggle');
function openCode(focus) {
  const field = document.getElementById('nmm-signup-invite-field');
  if (!field) return;
  field.hidden = false;
  if (codeToggle) codeToggle.setAttribute('aria-expanded', 'true');
  if (focus) document.getElementById('nmm-signup-invite').focus();
}
if (codeToggle) codeToggle.addEventListener('click', function() {
  const field = document.getElementById('nmm-signup-invite-field');
  if (field.hidden) openCode(true);
  else { field.hidden = true; codeToggle.setAttribute('aria-expanded', 'false'); }
});

// SIGNUP
document.getElementById('nmm-signup-btn').addEventListener('click', async function() {
  const user  = document.getElementById('nmm-signup-user').value.trim();
  const email = document.getElementById('nmm-signup-email').value.trim();
  const pass  = document.getElementById('nmm-signup-pass').value;
  const err   = document.getElementById('nmm-signup-error');
  const inviteEl = document.getElementById('nmm-signup-invite');
  const invite   = inviteEl ? inviteEl.value.trim() : '';
  hideError(err);
  if (!user || !email || !pass) { showError(err, 'Please fill in your username, email and password.'); return; }
  if (inviteEl && !invite && !inviteOk) {
    openCode(true);
    showError(err, 'Please enter your invitation code. If you don\'t have one, ask the person who told you about Life Maps.');
    return;
  }

  const btn = this; btn.textContent = 'Creating...'; btn.disabled = true;
  const tsToken = await waitTurnstile('signup');
  if (tsEls.signup && !tsToken) { showError(err, TS_WAIT); btn.textContent = 'Create account'; btn.disabled = false; return; }

  fetch(REST + 'auth/register', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' }, // no nonce: this page acts for nobody yet, and an old one would be refused
    body: JSON.stringify({ username: user, email: email, password: pass, invite_code: invite, invite: INVITE, turnstile_token: tsToken })
  }).then(function(r){ return r.json(); }).then(function(data) {
    if (data.success) { afterAuth(data); }
    else { showError(err, data.message || 'Registration failed. Please try again.'); btn.textContent = 'Create account'; btn.disabled = false; resetTurnstile('signup'); }
  }).catch(function(){ showError(err, 'Connection error.'); btn.textContent = 'Create account'; btn.disabled = false; resetTurnstile('signup'); });
});

['nmm-signup-pass', 'nmm-signup-invite'].forEach(function(id) {
  const el = document.getElementById(id);
  if (el) el.addEventListener('keydown', function(e) { if (e.key === 'Enter') document.getElementById('nmm-signup-btn').click(); });
});

renderTurnstile();
})();
