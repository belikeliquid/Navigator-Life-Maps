<?php if ( ! defined( 'ABSPATH' ) ) exit;
// Life Maps sign in (/maps/ when signed out). Navy hero with the promise and a picture of a map,
// then two cards: log in, and create an account. Script: assets/js/landing.js.
// Styles: "LANDING v2" in mindmaps.css (the older .nmm-landing-* rules no longer apply here).
$ts_site_key = get_option( 'nmm_turnstile_site_key', '' );
?>
<div id="nmm-landing" class="nmm-landing-page nmm-landing-v2">

  <section class="nmm-lh-hero">
    <div class="nmm-lh-hero-in">
      <div class="nmm-lh-copy">
        <p class="nmm-lh-eyebrow">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="4" fill="currentColor"/><circle cx="4.5" cy="5" r="2.4"/><circle cx="19.5" cy="5" r="2.4"/><circle cx="12" cy="20.5" r="2.4"/><path d="M9.3 9.4 6.3 6.7M14.7 9.4l3-2.7M12 16v2"/></svg>
          Navigator Tools · Software
        </p>
        <h1 class="nmm-lh-title">Life Maps</h1>
        <p class="nmm-lh-lead">Where vision meets action, ideas find structure and goals find ground. Start with a list, build a map, set your compass.</p>
        <ul class="nmm-lh-points">
          <li>Turn your notes into a clear map, by hand or with AI</li>
          <li>See the same cards as a map, a board, a roadmap and a calendar</li>
          <li>Link maps to each other and to Navigator's courses and practices</li>
        </ul>
        <p class="nmm-lh-motif">In the ocean of life, you are the navigator.</p>
      </div>

      <figure class="nmm-lh-preview" aria-label="A life map in the Bubble layout">
        <div class="nmm-lh-chrome" aria-hidden="true"><i></i><i></i><i></i><span>LIFE MAP · BUBBLE</span></div>
        <svg class="nmm-lh-map" viewBox="0 0 560 380" xmlns="http://www.w3.org/2000/svg" font-family="Barlow Condensed, Fira Sans, sans-serif" font-weight="700" text-anchor="middle" role="img" aria-label="Example map: Your Life Map 2027 with Self, Health, Work and Love">
          <g stroke="#0BBFBF" stroke-width="1.6">
            <line x1="280" y1="190" x2="150" y2="105"/><line x1="280" y1="190" x2="410" y2="100"/><line x1="280" y1="190" x2="420" y2="275"/><line x1="280" y1="190" x2="150" y2="285"/>
            <line x1="150" y1="105" x2="70" y2="60"/><line x1="150" y1="105" x2="160" y2="30"/><line x1="410" y1="100" x2="500" y2="60"/><line x1="410" y1="100" x2="500" y2="145"/>
            <line x1="150" y1="285" x2="60" y2="300"/><line x1="150" y1="285" x2="150" y2="355"/>
          </g>
          <g stroke="#C9A45C" stroke-width="1.4"><line x1="420" y1="275" x2="510" y2="250"/><line x1="420" y1="275" x2="480" y2="345"/></g>
          <circle cx="280" cy="190" r="56" fill="#011C2F" stroke="#0BBFBF" stroke-width="3"/>
          <text x="280" y="186" fill="#fff" font-size="18">Your Life</text><text x="280" y="206" fill="#fff" font-size="18">Map 2027</text>
          <g fill="#0A2D47" stroke="#0BBFBF" stroke-width="2.5"><circle cx="150" cy="105" r="38"/><circle cx="410" cy="100" r="38"/><circle cx="420" cy="275" r="38"/><circle cx="150" cy="285" r="38"/></g>
          <g fill="#fff" font-size="15"><text x="150" y="110">Self</text><text x="410" y="105">Health</text><text x="420" y="280">Work</text><text x="150" y="290">Love</text></g>
          <g fill="#fff" stroke="#0BBFBF" stroke-width="2"><circle cx="70" cy="60" r="27"/><circle cx="160" cy="30" r="24"/><circle cx="500" cy="60" r="27"/><circle cx="500" cy="145" r="27"/><circle cx="60" cy="300" r="27"/><circle cx="150" cy="355" r="22"/></g>
          <g fill="#1F2933" font-size="11"><text x="70" y="58">Morning</text><text x="70" y="70">practice</text><text x="160" y="34">Journal</text><text x="500" y="58">Move</text><text x="500" y="70">daily</text><text x="500" y="143">Sleep</text><text x="500" y="155">routine</text><text x="60" y="298">Date</text><text x="60" y="310">night</text><text x="150" y="359">Call mom</text></g>
          <g fill="#F4F1EA" stroke="#C9A45C" stroke-width="2"><circle cx="510" cy="250" r="25"/><circle cx="480" cy="345" r="25"/></g>
          <g fill="#1F2933" font-size="11"><text x="510" y="248">Focus</text><text x="510" y="260">block</text><text x="480" y="343">Weekly</text><text x="480" y="355">review</text></g>
          <g font-family="Fira Sans, sans-serif" font-weight="700">
            <circle cx="93" cy="82" r="11" fill="#0BBFBF" stroke="#fff" stroke-width="1.5"/><text x="93" y="81" font-size="8" fill="#011C2F">3</text><text x="93" y="88" font-size="4.5" fill="#011C2F">JAN</text>
            <circle cx="524" cy="122" r="11" fill="#0BBFBF" stroke="#fff" stroke-width="1.5"/><text x="524" y="121" font-size="8" fill="#011C2F">12</text><text x="524" y="128" font-size="4.5" fill="#011C2F">JAN</text>
          </g>
        </svg>
      </figure>
    </div>
  </section>

  <!-- Shown when the page is opened from an invitation email (landing.js) -->
  <div id="nmm-invite-banner" class="nmm-invite-banner" role="status" style="display:none"></div>

  <div class="nmm-lh-auth">

    <!-- Log in -->
    <form class="nmm-lh-card" onsubmit="return false" novalidate>
      <h2 class="nmm-lh-card-title">Welcome back</h2>
      <p class="nmm-lh-card-sub">Pick up where you left off.</p>
      <div id="nmm-login-error" class="nmm-login-error" style="display:none"></div>
      <div class="nmm-lh-field">
        <label for="nmm-login-user">Username or email</label>
        <input type="text" id="nmm-login-user" class="nmm-lh-input" autocomplete="username" />
      </div>
      <div class="nmm-lh-field">
        <label for="nmm-login-pass">Password</label>
        <input type="password" id="nmm-login-pass" class="nmm-lh-input" autocomplete="current-password" />
      </div>
      <?php if ( $ts_site_key ) : ?>
      <div id="nmm-login-turnstile" class="nmm-turnstile" data-sitekey="<?php echo esc_attr( $ts_site_key ); ?>"></div>
      <?php endif; ?>
      <button type="button" class="nmm-lh-btn" id="nmm-login-btn">Log in</button>
      <p class="nmm-lh-small"><a href="<?php echo esc_url( wp_lostpassword_url() ); ?>">Forgot your password?</a></p>
    </form>

    <!-- Create an account -->
    <form class="nmm-lh-card nmm-lh-card-gold" onsubmit="return false" novalidate>
      <h2 class="nmm-lh-card-title">Create your account</h2>
      <p class="nmm-lh-card-sub">Free to start. No card needed.</p>
      <div id="nmm-signup-error" class="nmm-login-error" style="display:none"></div>
      <div class="nmm-lh-field">
        <label for="nmm-signup-user">Username</label>
        <input type="text" id="nmm-signup-user" class="nmm-lh-input" autocomplete="username" placeholder="Choose a username" />
      </div>
      <div class="nmm-lh-field">
        <label for="nmm-signup-email">Email</label>
        <input type="email" id="nmm-signup-email" class="nmm-lh-input" autocomplete="email" placeholder="you@example.com" />
      </div>
      <div class="nmm-lh-field">
        <label for="nmm-signup-pass">Password</label>
        <input type="password" id="nmm-signup-pass" class="nmm-lh-input" autocomplete="new-password" />
      </div>
      <?php if ( get_option( 'nmm_invite_code' ) ) : ?>
      <!-- Folded away: most people come without a code. landing.js opens it from the link, or when it is needed -->
      <button type="button" class="nmm-lh-code-toggle" id="nmm-signup-invite-toggle" aria-expanded="false" aria-controls="nmm-signup-invite-field">Have an invitation code?</button>
      <div class="nmm-lh-field" id="nmm-signup-invite-field" hidden>
        <label for="nmm-signup-invite">Invitation code</label>
        <input type="text" id="nmm-signup-invite" class="nmm-lh-input" autocomplete="off" autocapitalize="none" spellcheck="false" />
      </div>
      <?php endif; ?>
      <?php if ( $ts_site_key ) : ?>
      <div id="nmm-signup-turnstile" class="nmm-turnstile" data-sitekey="<?php echo esc_attr( $ts_site_key ); ?>"></div>
      <?php endif; ?>
      <button type="button" class="nmm-lh-btn" id="nmm-signup-btn">Create account</button>
      <?php if ( $ts_site_key ) : ?>
      <p class="nmm-lh-secure"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>Protected by Cloudflare. No puzzle unless something looks off.</p>
      <?php endif; ?>
    </form>

  </div>
</div>
