<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class NMM_Settings {

    public static function register() {
        add_action( 'admin_menu', [ __CLASS__, 'add_menu' ] );
        add_action( 'admin_post_nmm_save_settings', [ __CLASS__, 'save_settings' ] );
        add_action( 'admin_post_nmm_create_page', [ __CLASS__, 'create_page' ] );
    }

    public static function add_menu() {
        add_submenu_page(
            'edit.php?post_type=nmm_mindmap',
            'Life Maps Settings',
            'Settings',
            'manage_options',
            'nmm-settings',
            [ __CLASS__, 'render_page' ]
        );
    }

    public static function get( $key, $default = '' ) {
        return get_option( 'nmm_setting_' . $key, $default );
    }

    public static function save_settings() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );
        check_admin_referer( 'nmm_settings' );
        $fields = [ 'default_bg_url', 'default_bg_mode', 'default_motif', 'default_quotes', 'editor_page_slug', 'share_page_slug', 'theme_css' ];
        // Cloudflare Turnstile keys
        if ( isset( $_POST['turnstile_site_key'] ) ) {
            update_option( 'nmm_turnstile_site_key', sanitize_text_field( wp_unslash( $_POST['turnstile_site_key'] ) ) );
        }
        // Blank means keep the saved key: the form never sends the real one back
        if ( ! empty( $_POST['turnstile_secret_key'] ) ) {
            update_option( 'nmm_turnstile_secret_key', sanitize_text_field( wp_unslash( $_POST['turnstile_secret_key'] ) ) );
        }
        // Invitation code for new accounts (blank = open signup). Stored only on the site.
        if ( isset( $_POST['invite_code'] ) ) {
            update_option( 'nmm_invite_code', sanitize_text_field( wp_unslash( $_POST['invite_code'] ) ) );
        }
        // Custom CSS saved separately
        if ( isset( $_POST['custom_css'] ) ) {
            update_option( 'nmm_custom_css', wp_strip_all_tags( wp_unslash( $_POST['custom_css'] ) ) );
        }
        // Anthropic API key
        if ( isset( $_POST['anthropic_key'] ) && ! empty( $_POST['anthropic_key'] ) ) {
            update_option( 'nmm_anthropic_key', sanitize_text_field( wp_unslash( $_POST['anthropic_key'] ) ) );
        }
        foreach ( $fields as $field ) {
            if ( isset( $_POST[ $field ] ) ) {
                update_option( 'nmm_setting_' . $field, sanitize_textarea_field( wp_unslash( $_POST[ $field ] ) ) );
            }
        }
        wp_redirect( admin_url( 'edit.php?post_type=nmm_mindmap&page=nmm-settings&saved=1' ) );
        exit;
    }

    public static function create_page() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Unauthorized' );
        check_admin_referer( 'nmm_create_page' );
        $type = sanitize_text_field( $_POST['page_type'] ?? '' );
        $pages = [
            'manager' => [ 'title' => 'Maps',       'slug' => 'maps',       'content' => '[navigator_maps]' ],
            'editor'  => [ 'title' => 'Map Editor',  'slug' => 'map-editor', 'content' => '[navigator_mindmap id="0"]' ],
            'share'   => [ 'title' => 'Map View',    'slug' => 'map-share',  'content' => '[navigator_mindmap id="0" readonly="true"]' ],
            'kanban'   => [ 'title' => 'Kanban',     'slug' => 'kanban',     'content' => '[navigator_kanban]' ],
            'timeline' => [ 'title' => 'Timeline',  'slug' => 'timeline',   'content' => '[navigator_timeline]' ],
            'roadmap'  => [ 'title' => 'Roadmap',   'slug' => 'roadmap',    'content' => '[navigator_roadmap]' ],
            'calendar' => [ 'title' => 'Calendar',  'slug' => 'calendar',   'content' => '[navigator_calendar]' ],
        ];
        if ( isset( $pages[ $type ] ) ) {
            $p = $pages[ $type ];
            $existing = get_page_by_path( $p['slug'] );
            if ( ! $existing ) {
                wp_insert_post([
                    'post_title'   => $p['title'],
                    'post_name'    => $p['slug'],
                    'post_content' => $p['content'],
                    'post_status'  => 'publish',
                    'post_type'    => 'page',
                ]);
            }
        }
        wp_redirect( admin_url( 'edit.php?post_type=nmm_mindmap&page=nmm-settings&created=1' ) );
        exit;
    }

    public static function check_page( $slug ) {
        $page = get_page_by_path( $slug );
        return $page && $page->post_status === 'publish';
    }

    public static function check_rest( $endpoint ) {
        $url = rest_url( 'nmm/v1/' . $endpoint );
        $response = wp_remote_get( $url, [ 'timeout' => 5, 'sslverify' => false ] );
        if ( is_wp_error( $response ) ) return 'error';
        $code = wp_remote_retrieve_response_code( $response );
        return $code === 200 ? 'ok' : 'error';
    }

    public static function render_page() {
        $saved   = isset( $_GET['saved'] );
        $created = isset( $_GET['created'] );

        $default_bg     = self::get( 'default_bg_url', '' );
        $default_bg_mode = self::get( 'default_bg_mode', 'repeat' );
        $default_motif  = self::get( 'default_motif', 'In the ocean of life, you are the navigator' );
        $default_quotes = self::get( 'default_quotes', 'Navigate by stars not by fear,Roots run deep branches reach far,What you tend to grows' );
        $theme_css      = self::get( 'theme_css', self::default_theme_css() );
        $custom_css     = get_option( 'nmm_custom_css', self::default_enfold_css() );
        $anthropic_key  = get_option( 'nmm_anthropic_key', '' );

        // Page status checks
        $pages = [
            'manager' => [ 'label' => 'Maps manager',  'slug' => 'maps',       'shortcode' => '[navigator_maps]',                          'type' => 'manager' ],
            'editor'  => [ 'label' => 'Map editor',    'slug' => 'map-editor', 'shortcode' => '[navigator_mindmap id="0"]',                'type' => 'editor' ],
            'share'   => [ 'label' => 'Public share',  'slug' => 'map-share',  'shortcode' => '[navigator_mindmap id="0" readonly="true"]', 'type' => 'share' ],
            'kanban'   => [ 'label' => 'Kanban board',  'slug' => 'kanban',     'shortcode' => '[navigator_kanban]',       'type' => 'kanban' ],
            'timeline' => [ 'label' => 'Timeline',      'slug' => 'timeline',   'shortcode' => '[navigator_timeline]',     'type' => 'timeline' ],
            'roadmap'  => [ 'label' => 'Roadmap',       'slug' => 'roadmap',    'shortcode' => '[navigator_roadmap]',      'type' => 'roadmap' ],
            'calendar' => [ 'label' => 'Calendar',      'slug' => 'calendar',   'shortcode' => '[navigator_calendar]',     'type' => 'calendar' ],
        ];

        // REST checks
        $rest_base = self::check_rest( '' ) === 'ok' ? 'ok' : 'error';
        $rest_maps = self::check_rest( 'maps' );
        ?>
        <div class="wrap" style="font-family:-apple-system,sans-serif">
        <h1 style="display:flex;align-items:center;gap:10px">
            <span style="font-size:22px">⬡</span> Navigator Life Maps — Settings
        </h1>

        <?php if ( $saved ) : ?><div class="notice notice-success"><p>Settings saved.</p></div><?php endif; ?>
        <?php if ( $created ) : ?><div class="notice notice-success"><p>Page created successfully.</p></div><?php endif; ?>

        <style>
        .nmm-settings-grid { display:grid; grid-template-columns:1fr 1fr; gap:24px; margin-top:24px; }
        .nmm-settings-card { background:#fff; border:1px solid #e0e0e0; border-radius:8px; padding:20px 24px; }
        .nmm-settings-card h2 { font-size:14px; font-weight:700; margin:0 0 16px; padding-bottom:10px; border-bottom:1px solid #f0f0f0; color:#1a2e4a; }
        .nmm-field { margin-bottom:14px; }
        .nmm-field label { display:block; font-size:12px; font-weight:600; color:#666; margin-bottom:4px; text-transform:uppercase; letter-spacing:0.05em; }
        .nmm-field input[type=text], .nmm-field textarea { width:100%; border:1px solid #ddd; border-radius:4px; padding:6px 8px; font-size:13px; }
        .nmm-field textarea { resize:vertical; font-family:monospace; font-size:12px; }
        .nmm-status { display:inline-flex; align-items:center; gap:6px; font-size:12px; font-weight:600; }
        .nmm-status.ok { color:#0f6e56; } .nmm-status.ok::before { content:"✓"; }
        .nmm-status.error { color:#cc3333; } .nmm-status.error::before { content:"✗"; }
        .nmm-status.missing { color:#cc3333; } .nmm-status.missing::before { content:"✗"; }
        .nmm-page-row { display:flex; align-items:center; justify-content:space-between; padding:8px 0; border-bottom:1px solid #f5f5f5; }
        .nmm-page-row:last-child { border-bottom:none; }
        .nmm-page-label { font-size:13px; font-weight:600; color:#333; }
        .nmm-page-slug { font-size:11px; color:#888; font-family:monospace; }
        .nmm-shortcode { font-family:monospace; font-size:11px; background:#f5f5f5; padding:2px 6px; border-radius:3px; color:#333; }
        .nmm-btn-small { padding:4px 10px; font-size:11px; border-radius:4px; border:1px solid #0BBFBF; background:#0BBFBF; color:white; cursor:pointer; text-decoration:none; }
        .nmm-btn-small:hover { background:#09aaaa; }
        .nmm-accordion { border:1px solid #e0e0e0; border-radius:6px; overflow:hidden; margin-top:8px; }
        .nmm-accordion-item { border-bottom:1px solid #e0e0e0; }
        .nmm-accordion-item:last-child { border-bottom:none; }
        .nmm-accordion-header { padding:10px 14px; font-size:13px; font-weight:600; cursor:pointer; background:#fafafa; display:flex; justify-content:space-between; }
        .nmm-accordion-header:hover { background:#f0f0f0; }
        .nmm-accordion-body { padding:12px 14px; font-size:12px; color:#555; line-height:1.7; display:none; }
        .nmm-accordion-body.open { display:block; }
        table.nmm-ref { width:100%; border-collapse:collapse; font-size:12px; }
        table.nmm-ref th { text-align:left; padding:6px 8px; background:#f5f5f5; border:1px solid #e0e0e0; font-weight:700; }
        table.nmm-ref td { padding:6px 8px; border:1px solid #e0e0e0; vertical-align:top; }
        table.nmm-ref code { background:#f0f0f0; padding:1px 4px; border-radius:2px; font-size:11px; }
        </style>

        <form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
        <?php wp_nonce_field('nmm_settings'); ?>
        <input type="hidden" name="action" value="nmm_save_settings" />

        <div class="nmm-settings-grid">

        <!-- LEFT COLUMN -->
        <div>

          <!-- Page Setup -->
          <div class="nmm-settings-card" style="margin-bottom:20px">
            <h2>📄 Page Setup</h2>
            <?php foreach ( $pages as $key => $page ) :
                $exists = self::check_page( $page['slug'] );
                $page_obj = get_page_by_path( $page['slug'] );
                $edit_url = $page_obj ? get_edit_post_link( $page_obj->ID ) : '';
            ?>
            <div class="nmm-page-row">
                <div>
                    <div class="nmm-page-label"><?php echo esc_html( $page['label'] ); ?></div>
                    <div class="nmm-page-slug">/<?php echo esc_html( $page['slug'] ); ?>/</div>
                    <div style="margin-top:3px"><span class="nmm-shortcode"><?php echo esc_html( $page['shortcode'] ); ?></span></div>
                </div>
                <div style="display:flex;align-items:center;gap:8px">
                    <?php if ( $exists ) : ?>
                        <span class="nmm-status ok">Active</span>
                        <a href="<?php echo esc_url( $edit_url ); ?>" class="nmm-btn-small" style="background:transparent;color:#0BBFBF">Edit</a>
                    <?php else : ?>
                        <span class="nmm-status missing">Missing</span>
                        <form method="post" action="<?php echo admin_url('admin-post.php'); ?>" style="display:inline">
                            <?php wp_nonce_field('nmm_create_page'); ?>
                            <input type="hidden" name="action" value="nmm_create_page" />
                            <input type="hidden" name="page_type" value="<?php echo esc_attr( $key ); ?>" />
                            <button type="submit" class="nmm-btn-small">Create</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
          </div>

          <!-- REST API Health -->
          <div class="nmm-settings-card" style="margin-bottom:20px">
            <h2>🔌 REST API Health</h2>
            <div class="nmm-page-row">
                <span style="font-size:13px">WordPress REST API</span>
                <span class="nmm-status <?php echo $rest_base; ?>"><?php echo $rest_base === 'ok' ? 'Responding' : 'Not responding'; ?></span>
            </div>
            <div class="nmm-page-row">
                <span style="font-size:13px">Life Maps endpoint <code style="font-size:11px">/nmm/v1/maps</code></span>
                <span class="nmm-status <?php echo $rest_maps; ?>"><?php echo $rest_maps === 'ok' ? 'Public' : 'Blocked'; ?></span>
            </div>
            <div style="margin-top:12px;display:flex;gap:8px;flex-wrap:wrap">
                <a href="<?php echo esc_url( rest_url('nmm/v1/maps') ); ?>" target="_blank" class="nmm-btn-small">Test /maps</a>
                <a href="<?php echo esc_url( rest_url() ); ?>" target="_blank" class="nmm-btn-small">Test wp-json/</a>
                <a href="<?php echo esc_url( admin_url('options-permalink.php') ); ?>" class="nmm-btn-small" style="background:transparent;color:#0BBFBF;border-color:#0BBFBF">Flush Permalinks</a>
            </div>
          </div>

          <!-- Theme CSS Override -->
          <div class="nmm-settings-card">
            <h2>🎨 Theme CSS Override</h2>
            <p style="font-size:12px;color:#666;margin-bottom:12px">Paste this into your theme's Quick CSS to fix layout issues. For Enfold: Theme Options → General Styling → Quick CSS.</p>
            <div class="nmm-field">
                <label>CSS override</label>
                <textarea name="theme_css" rows="12"><?php echo esc_textarea( $theme_css ); ?></textarea>
            </div>
            <button type="button" onclick="navigator.clipboard.writeText(document.querySelector('[name=theme_css]').value).then(function(){alert('CSS copied to clipboard!')})" class="nmm-btn-small">Copy CSS</button>
          </div>

        </div>

        <!-- RIGHT COLUMN -->
        <div>

          <!-- Default Map Settings -->
          <div class="nmm-settings-card" style="margin-bottom:20px">
            <h2>🗺 Default Map Settings</h2>
            <p style="font-size:11px;color:#888;margin-bottom:8px">Background uses the built-in topographic SVG pattern. Individual maps can set a custom background image in their Settings panel inside the editor.</p>
            <div class="nmm-field">
                <label>Default motif (always shown)</label>
                <input type="text" name="default_motif" value="<?php echo esc_attr( $default_motif ); ?>" />
            </div>
            <div class="nmm-field">
                <label>Default quotes (comma separated, shown when no motif)</label>
                <textarea name="default_quotes" rows="3"><?php echo esc_textarea( $default_quotes ); ?></textarea>
            </div>
          </div>

          <!-- Shortcode Reference -->
          <div class="nmm-settings-card" style="margin-bottom:20px">
            <h2>📋 Shortcode Reference</h2>
            <table class="nmm-ref">
                <tr><th>Shortcode</th><th>Description</th></tr>
                <tr><td><code>[navigator_maps]</code></td><td>Full maps manager dashboard. Requires login to create/edit.</td></tr>
                <tr><td><code>[navigator_mindmap id="123"]</code></td><td>Embed a specific map (editable if logged in).</td></tr>
                <tr><td><code>[navigator_mindmap id="123" readonly="true"]</code></td><td>Read-only embed for clients or public pages.</td></tr>
            </table>
            <p style="font-size:11px;color:#888;margin-top:8px">The <code>id</code> is the WordPress post ID of the Life Map. Find it in the URL when editing a map.</p>
          </div>

          <!-- Changelog -->
          <div class="nmm-settings-card">
            <h2>📝 Changelog</h2>
            <div class="nmm-accordion">
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.18.4 — Site header fixed, sign in page header in the site style <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        Fixed: on every Life Maps page the site header was stretched to the full window width (logo at the far left edge). The layout rules that let maps use the whole screen also caught the header's column; they now leave the header alone, as they already did the footer (in the plugin's styles and in the saved custom CSS as printed).<br>
                        The sign in page header now follows the site's standard page header, as on Tools: a light tan band in the site's 1180px column, a small SOFTWARE eyebrow, the LIFE MAPS title, the promise as the grey intro, the three points and the tagline, with the map picture on the right.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.18.3 — New sign in page <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        The Life Maps sign in page (/maps/ when signed out) is redesigned in the site's style, from mockup life-maps-landing-v1 (screen A): a solid navy hero with a LIFE MAPS headline, the promise (typo fixed), three short points, the tagline and a picture of a Bubble map; then Welcome back and Create your account cards with navy headings, white fields with a tan border and teal focus, and navy pill buttons. The old blue grey band and the small crosshair bar are gone.<br>
                        The Cloudflare check now runs invisibly and shows a box only when it needs a click; the form waits a few seconds for it after you press the button. The invitation code is folded behind "Have an invitation code?" and opens by itself, with a note, if you try to sign up without one. Enter submits either form. On phones the points and the picture are left out so the forms come up sooner.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.18.2 — Back link to the side, dialogs above the footer <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        The "Back to" circle on a linked map is now a small "← Back to (map)" link off to the upper left of the map, with no line, so it reads as a link and not a card. Arriving through a card link shows only the map you came from; opened from the maps list, it lists every map that links here.<br>
                        Dialogs (New map, Edit card, Share and the rest) now sit above the site footer. Before, on short pages the footer drew over them and its links covered the buttons, so Next on the New map window did nothing. The page behind a dialog is darker and slightly blurred.<br>
                        Bubble: Edit, + Child and Delete under a circle no longer vanish while the pointer moves down to them (the gap is bridged, and they stay a moment after the pointer leaves).
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.18.1 — Back to circles on linked maps <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        A map that another of your maps links to now shows a teal "Back to (that map)" circle beside its main card, joined to it by a dashed line, so the two feel connected. Clicking it opens that map. It sits in the widest clear gap around the main card, just past the cards that way, so its line never crosses a card; with several linking maps there is one circle each. It is not a card: not saved, not moved by Harmony, not printed, and shown only to people who can open the other map.<br>
                        The toolbar's "← Back to" button now also shows when the map is opened from the maps list (it points to the first map that links here).
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.18.0 — Card links, layouts on shared maps <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        New: a card can link to one place, set in the Link section of the Edit card window. My maps: another of your maps, or "Make a new linked map", which makes a map named after the card, saves the link and opens it. Navigator: search the site's courses, consults, communities and tools (Somatic Tools, Pattern Recognition and the rest). Web link: any http or https address, with an optional name.<br>
                        The link shows as a small chip on the card (Flow Chart, Mind Map, Kanban, Outline) and as a round icon just outside the circle, upper left, in Bubble: a teal mini map for a map, a gold compass for Navigator, a globe for the web. Clicking it opens the map here, or the page in a new tab. The hover card names the link with an Open button, and now stays open when you move onto it, so its links can be clicked. Web addresses typed into notes become clickable in the hover card.<br>
                        A map opened from a card link shows "← Back to (the first map)" in place of "← Maps".<br>
                        Links are cleaned when saved (only http and https web addresses) and checked each time a map is loaded: titles and page addresses come fresh from the site, and a link to a map or page someone can't open isn't shown to them.<br>
                        Shared maps (read only) now have a Layout button: Flow Chart, Mind Map, Bubble, Tree of Life or Outline. The map opens the way its owner left it; another choice rearranges it on that screen only and is never saved. The layouts moved into their own file (assets/js/layouts.js) so the editor and the shared view use the same ones.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.17.4 — Lighter background <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        The map background is lighter: #F2F1EC instead of the tan #E8E4DB, in the Mind Map, Kanban, Roadmap, Timeline and Calendar, with the same faint contour lines. The page behind the app follows it too; the rule in the saved custom CSS that set it tan is left as it is and simply overridden.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.17.3 — Bubble date badge outside the circle <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        The date badge moved just outside the circle, at about four o'clock, so it no longer covers the title. It is smaller (26px, 32px on the main card) with smaller month letters, and takes the circle's own outline colour: teal, or gold on the tan circles, with navy text. The day number now always shows (the site theme was colouring it the same as the badge). Dated circles get a little extra room in the Bubble layout so badges never touch a neighbour; press Harmony once to apply it.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.17.2 — Dates on Bubble circles <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        In the Bubble layout, a card with a date shows a small round badge on the upper right edge of its circle: the day over the short month (14 over DEC). Navy with a gold ring on light circles, gold on the navy ones. The full date and end date still show in the hover card.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.17.1 — Tighter Bubble maps, maps open to fit, room to scroll <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        Bubble spacing: each branch was given a whole circle of room around it, though its cards only grow outward, so big branches pushed everything far apart. Branches are now packed as closely as their actual circles allow, never closer than the gap between cards. A 33 card map went from about 2660 by 1830 pixels to 1030 by 910, with no overlaps.<br>
                        Maps now open zoomed to show the whole map when it fits at 50% or more (never above 100%), and do the same after Harmony, a layout change or an AI rewrite. The Center button still only centres.<br>
                        There is now half a screen of room around the map on every side, so a map near the edge can be dragged and centred properly (before, the left side stopped at the edge and Center could not centre).
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.17.0 — Bubble layout and Outline <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        New layout: Bubble, in the layout menu next to Harmony and in the new map creator. Every card is a circle showing only its title, smaller at each level (navy for the main card and its branches, white, then tan). The main card sits in the middle with its branches all the way around it, clockwise from the top; each card's own cards fan outward, and more than 6 end cards sit in two staggered rows. Each branch gets room for everything under it, so nothing overlaps. Notes, dates and stages show in the hover card; Edit, + Child and Delete sit under the circle on hover. Lines run straight from centre to centre. Shared maps show it too.<br>
                        New in the same menu: Outline. The map shows as a written outline in place of the canvas: each island is a heading, its cards are bullets with arrows to open and close branches. Click any line to type its title. Enter adds a card below, Tab moves a card in under the one above, Shift+Tab moves it back out, Backspace on an empty card removes it, and the arrow keys move between lines. Edit on each line opens notes, date and stage; "+ Add a card" adds one at the end. The chosen canvas layout is kept, and picking it again lays the map out in the outline's order (outline order is kept exactly through every layout). Undo covers typing and moves.<br>
                        Switching a map into Bubble, or an AI rewrite in Bubble, keeps the cards in their list order; pressing Harmony again changes nothing.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.16.0 — Clearer AI maps, long lists wrap, big maps not cut off <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        AI Organize and Reorganize now follow shape rules for a map that is clear and good to look at: 3 to 6 main branches of similar size, 2 to 4 themed sub-branches under each, 1 to 4 cards under each sub-branch, never more than 5 cards under one card, 20 to 40 cards in all (45 at most), no grouping by month or week (the dates say when), titles under 6 words and at most 2 lines under each card.<br>
                        Harmony wraps long lists: in Flow Chart and Mind Map, more than 5 end cards under one card now sit in side-by-side columns of up to 5 (growing outward in Mind Map) instead of one tall column.<br>
                        The map canvas was a fixed 3200 by 2800 pixels, so the far side of a big map (a full life map laid out as a Mind Map) was cut off. It now grows to hold the furthest card, with room to spare, in the editor and on shared maps.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.15.2 — Room for bigger AI maps <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        AI Organize can now write maps of 50 cards or more (a full life map across Self, Health, Love and Work). Its answer could run out of room at about 30 cards and come back as "The AI answer could not be read". It now has three times the room and up to three minutes, and writes only the fields the app needs. When an answer still can't be read, the message says whether it was too big, and the reason goes in the server's error log.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.15.1 — Named Life Maps <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        The plugin, the admin menu (All Life Maps, Add New Life Map), this settings page and the signup page now say Life Maps instead of Mind Maps. Mind Map stays as the name of the canvas view and its layout. Nothing else changes: maps, links and data are the same.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.15.0 — Calendar view <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        A fifth view, ▦ Calendar (page /calendar/, shortcode [navigator_calendar]). It shows every Kanban task with a date, by Month (the default), Week or List; cards without a date, or that are not tasks, stay off it. A card with an end date shows on each day it covers. Drag a card to another day to move it (the end moves with it); click it to edit its title, dates and stage. ‹ › and the arrow keys step a month or week; Today comes back. An older map opens on the month of its nearest card. Phones start on List, and the choice is remembered. View-only maps open read only, like the other views.<br>
                        The view tabs are now in the order Mind Map, Kanban, Roadmap, Timeline, Calendar.<br>
                        With only one map on screen, the map picker shows its name instead of All maps.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.14.0 — View-only maps in every view, footer fix <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        The view-only map page (featured maps and view links) now has the same toolbar as the editor: ← Maps, the map name, a View only badge, the Mind Map / Kanban / Timeline / Roadmap tabs, Center, Expand all, Collapse, Use this map and More. Every view opens the same map read only: cards open without Save, nothing can be dragged, and anything that would change the map (Settings, Import an outline, moving a card) explains that it is view only, with Use this map or Start fresh. View links work in every view when signed out too.<br>
                        Reminders leave out cards more than 10 days past their date (or end date), so old maps stop calling for attention. They also show above the site footer now.<br>
                        Export PNG is gone from the More menu: Export for print does the same job, easier to read.<br>
                        The site footer on Life Maps pages keeps its own padding (the app's layout fixes no longer reach it).<br>
                        An empty maps page now suggests copying a featured map too, with a Need help to get started? button that opens Help. A map that is missing (or needs a sign-in) now says so with a button to the maps page.<br>
                        Every signed-in member can now make maps, however they joined (Life Maps signup or My Navigator). Before, only Life Maps signups could, so members from My Navigator saw no New Map button. The map limit and AI allowance still apply.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.13.0 — Reorganize with AI, AI allowance <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        New: Reorganize with AI, in the Mind Map layout menu (the ▾ next to Harmony). The member says what they want changed, answers two or three questions, is told the whole map will be rewritten, and the AI rewrites it. Cards keep their ids, dates and stages unless asked otherwise. Undo works straight away, and the map from before the last Reorganize is kept on the server so the dialog can bring it back.<br>
                        AI allowance: building a map from notes and a Reorganize each count as one AI action. Members get 3 a month, Guides / Hosts (and editors) 3 a week, admins no limit. The question steps are capped at 15 a day per person. Notes over 30,000 characters and very large maps are refused before anything is sent.<br>
                        New AI use card in Settings: AI actions in the last 7 and 30 days, and who used them, so unusual use stands out.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.12.0 — More menu in every view, Export for print <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        The More menu is now on the Mind Map, Kanban, Timeline and Roadmap, and works in each: Animate reveals the cards one at a time, Export PNG saves the view as an image, Google Calendar and Export Prompt use the maps on screen (one section per map when there are several). Settings and Import an outline open the map in the Mind Map with that dialog showing.<br>
                        New: Export for print, the same image on a white background with outlined cards, easy to read on paper.<br>
                        Reminders (Next up, Needs attention) have a Don't remind me button that stops them pointing to that card on this device; a new date brings it back.<br>
                        Help opens on a short welcome with a few questions (the one for the page first) and all topics folded behind Browse all topics. It now sits above the site header, closes with ×, Esc or a click outside, and fills the screen on phones.
                    </div>
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.11.1 — Reminders and older timelines <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        Next up and Needs attention no longer point to cards in Review or Done.<br>
                        The timeline opens an older map on its own dates: when none of its cards fall between today and 30 days out, the range fits the cards instead (at least two weeks, cards centred). Show all dates now covers just the cards, and dates you choose with Apply stay while you switch maps.
                    </div>
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.11.0 — Invitations and branded emails <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        Sharing a map with someone who has no account now sends them an invitation to join, with a private link that works for 14 days. The link opens the signup page with a note about who invited them to which map, their email filled in and no invitation code needed; after signing up (or logging in, if they already had an account) they land in the map. Only the link grants access, so signing up with someone else's address gets nothing. The person sharing still sees the same reply either way, so the form never reveals who is a member.<br>
                        The share and invitation emails are now designed: Navigator logo, the map, a clear button, a short description of Life Maps and the motto, with a plain-text version for email apps that need one.<br>
                        Each member can share with up to 20 addresses a day (admins have no limit). Removing an address also cancels its invitation.<br>
                        Help: a ? button at the top right of the maps list and every view opens the Life Maps guide, a side panel that answers the key questions (how it works and why we made it, the four views, what you can map, Guides and clients, sharing, your account). Type a question or tap one; related questions follow each answer.<br>
                        The maps list now shows Next up too: the dated card most in need of a look across your own maps and the ones shared with you. Open card goes straight to it in the map.<br>
                        The maps list header now reads Life Maps.<br>
                        Export Prompt has a Send to Basecamp as a new project button; for now it says the direct link is coming soon.<br>
                        Roadmap: Lanes… now has ↺ Reset roadmap, which sends every card back to Unsorted and asks for the lanes again; dates and stages are kept.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.10.0 — Roadmap <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        A fourth view, ▤ Roadmap, next to Mind Map, Kanban and Timeline (page /roadmap/). Each dated card is a bar from its start to its end date, coloured by Kanban stage; a card with no end date gets a 3-week bar that fades out. Weeks, Months and Quarters scales, a Today line and button.<br>
                        Lanes are phases you name, starting from a preset (Project, Launch, Healing, Self-growth, Career path or Blank) and renamed, added, moved or removed from each lane's menu; or the map's own main branches. Drag a bar to move it (up or down to change its lane), drag its right edge to change the end, click it to edit. Cards without dates wait above the roadmap; drag one onto a lane to give it dates.<br>
                        Cards now have an End date in the mind map's edit window, shown on the card and in the hover card, the Export Prompt outline and the Google Calendar file.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.9.1 — Animate <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        ▶ Animate (after Collapse in the share view, and in More in the editor) reveals the map one card at a time: each top-level branch in turn, then its cards one by one, with their notes fading in line by line. The view follows the newest card. A bar at the bottom counts the cards and has 2×, Skip to end and Stop; Escape or a click on the map also ends it. In the editor, collapsed branches are put back as they were afterwards.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.9.0 — Hover cards, next up, sorting, featured maps <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        On a computer, resting the mouse on a card in the mind map, Kanban or timeline opens it in a larger, easy to read window: title, date, stage, every note and where it sits in the map.<br>
                        The mind map shows the dated card most in need of a look at the bottom right (overdue first, then the soonest); Open card shows it on the map and opens it. The Kanban board shows cards that need a decision: overdue, or due within two days and not started. Both can step through the list or be dismissed for the visit.<br>
                        Export AI is now called Export Prompt.<br>
                        The maps list can be sorted by Recently edited, Newest first, Oldest first, Title or Category, and remembers the choice.<br>
                        Admins can mark a map as Featured in its details. Every member then sees it under Featured maps, can view it, and can use it to make their own copy (which counts toward their map limit).
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.8.2 — One toolbar for every view <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        Every page now shares one toolbar laid out the same way. On the left, where you are: ← Maps and the map picker (in the editor it shows the map name, to rename it or open another map). Next, the view tabs, always Mind Map · Kanban · Timeline in the same order and place, with the current one highlighted; Mind Map greys out while several maps are selected. Then the tools for that view, with the less used editor tools (Settings, Import, Google Calendar, Export PNG, Export Prompt) in a More menu, and Save at the far right. On phones the view tabs get their own row, and the timeline dates and Apply no longer disappear.<br>
                        The site theme added bullet points and an indent to the phone list cards, and capitalised island headings; both are gone. On a phone the share view header wraps instead of running off the screen, and its canvas buttons hide while the list is showing.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.8.1 — Maps on phones <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        On a phone, a map now opens as a list: each island is a heading with its main branches as cards, and tapping a card opens the cards under it. Cards show their notes, date and Kanban stage, with Edit and + Card buttons. A List / Map switch shows the canvas instead, and the phone remembers the choice. The share view gets the same list, read only.<br>
                        Dialogs fill the screen on phones, with the title at the top and the buttons always at the bottom, so nothing is cut off and the page no longer shows through. Text boxes use larger type, so iPhones no longer zoom in when you tap one.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.8.0 — Share a map with other members <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        Share on a map card now opens a Share dialog: enter another member's email and they can open and edit the map too, as many people as you like (up to 25). The reply is the same whether or not the email has an account, so it can't be used to find out who is a member. A matching member gets an email with a link.<br>
                        Only the owner can delete a map or change who it is shared with; the others can leave it. Shared maps show who shared them and don't count toward anyone else's map limit. The view-only link moved into the same dialog.<br>
                        When two people save at the same time, the editor now merges card by card instead of asking whose version to keep, and an open shared map picks up the other person's saves while you're not editing.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.7.5 — A Kanban board that stays focused <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        AI Organize now puts at most 3 cards in Sprint and at most 5 each in Start, Doing and Review. The soonest cards keep their stage and other tasks wait in Triage. Headings stay off the board.<br>
                        Each Kanban column shows its count against its limit, and a warning appears when it goes over. The warning is only guidance: cards can still be moved anywhere.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.7.4 — Timeline that stays readable <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        Timeline cards are now real cards that never overlap: each takes the nearest free spot above or below the line, and a crowded range gets wider and slides sideways. Cards show their title, date and stage; click one for its notes.<br>
                        Dragging a card changes its date a day at a time. Cards outside the chosen dates are hidden instead of being pinned to the edge, with a note and a Show all dates button.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.7.3 — Pages left open keep working, compass while the AI works <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        After 10 minutes on any app page, the page's security token was replaced with one that didn't work for a logged-in person, so creating maps ended in "Cookie check failed" and saves in the editor kept failing. The token now refreshes correctly, and a rejected one is renewed and the action retried automatically.<br>
                        While AI Organize works, a compass finds its bearing as branches chart out to map cards.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.7.2 — New map dialog <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        Choose the layout when you create a map: Flow Chart (the default), Mind Map or Tree of Life. New maps open already arranged that way; before, AI maps always came out as Tree of Life.<br>
                        AI Organize asks its questions one at a time with Next and Back. Problems show inside the dialog and keep your notes and answers. The AI also has more time and room to answer, which should stop Create Map failing on longer notes.<br>
                        A New map card now follows your last map. It hides once you reach your map limit.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.7.1 — Settings no longer break the security check <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        Saving this settings page overwrote the Turnstile secret key with the row of dots shown in its box, so Cloudflare rejected every signup and login. The box now stays empty and a blank box keeps the saved key.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.7.0 — Invitations, Guides / Hosts, map limits, private maps <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        New accounts could not be created: the Cloudflare check never appeared on the signup form once the email popup added its own check to the page, so every attempt ended in "Security check required". The form now starts its own check and reads its own result, and it gets a fresh check after a failed attempt.<br>
                        Cloudflare's check now also protects login, and an attempt is refused if the check can't run.<br>
                        Signup needs an invitation code (set below).<br>
                        Two kinds of user: standard users can own up to 3 maps, Guides / Hosts up to 5. Nobody loses a map they already have. AI features stop for someone at their limit.<br>
                        Maps are now private: only their owner or an admin can open or change them, and share links still work for anyone who has one. Before this, maps could be read without logging in and any member could change another member's map.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.6.5 — Quote behind the map, dated timeline, fainter background, back button, grab to move, Export AI <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        The motif or quote now sits quietly at the top of the map area, behind the lines and cards, and stays in place while you scroll the map. It no longer floats over cards when the page scrolls.<br>
                        The timeline now shows only cards that have a date. Give a card a date in the mind map and it appears there.<br>
                        The watermap background is fainter and now also shows behind the mind map editor and shared maps.<br>
                        The "← Maps" button now sits first on the left of the Kanban and Timeline toolbars, as it does in the editor.<br>
                        Move around the map by grabbing empty space and dragging, or with the arrow keys (hold Shift for bigger steps). The + and − keys zoom.<br>
                        New "Export AI" button next to Export PNG: the map as a text outline with a description of how to read it, ready to copy into Basecamp, Claude or any AI to create a project, a document or a synthesis. Copy it or download it as a .md file. ("Import outline" is now just "Import" to keep the toolbar on one line.)
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.6.4 — Softer background <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        The watermap contour background is faded so it reads as a light texture behind the maps list, sign-in page and Kanban.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.6.3 — Zoom, new background <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        Zoom the map in and out with Ctrl + scroll (⌘ + scroll on a Mac), a trackpad pinch, or two fingers on a phone or tablet. The new buttons at the bottom left zoom out, back to 100%, in, or fit the whole map on screen. Works in the editor and on shared maps; dragging cards stays accurate at any zoom, and PNG export is always full size.<br>
                        The maps list, sign-in page and Kanban now use the watermap contour image from the media library as their background.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.6.2 — Navigator look, layout styles, Kanban tasks <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        The app now uses the site's font (Fira Sans) and navy, with larger, easier-to-read text and rounded buttons on the maps list, toolbars, Kanban, timeline and dialogs. Map cards keep their font so saved layouts don't shift.<br>
                        A layout menu next to Harmony picks the style: Flow Chart (top to bottom), Mind Map (from the centre out, branches left and right) or Tree of Life. The choice is saved with the map.<br>
                        New "Kanban task" checkbox on each card, off by default: only ticked cards appear on the Kanban board. Cards that already had a Kanban tag count as ticked.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.6.1 — Harmony that tidies instead of tangling <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        Harmony now lays the whole map out in one press with no overlapping cards: each card centred over its children, children kept in your left-to-right order, leaf cards stacked in a column. Pressing it again changes nothing.<br>
                        Tree of Life maps: each sefirot is a slot in the three-pillar shape, cards sharing a slot sit side by side with their branches beneath, and rows grow to fit.<br>
                        Collapsed branches keep their space, so expanding them later doesn't cause overlaps. Undo reverses a Harmony press.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.6.0 — Cleanup, map ↔ Kanban switching <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        Kanban and Timeline open on the map you came from, with a ◈ Mind Map button back to it. The URL keeps the selection (?map_id=…).<br>
                        Kanban cards show where they sit in the map (e.g. Work › Divination); click a card to edit it. Only the selected maps are loaded.<br>
                        Fixed: share links from the maps list showed "No map ID specified"; Outline mode ignored the outline; new Blank / Tree of Life maps opened empty; Edit on the maps list wiped the motif; tag badges disappeared after dragging; Undo wasn't saved; the Center button did nothing; the editor's category setting wasn't saved.<br>
                        Code: scripts moved out of the templates into assets/js (one per page plus shared core and canvas); PNG export library loads only when used.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.5.8 — Editor saves reliably <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        Autosave runs 2 seconds after a change (was 30), when you switch tabs, and when you leave the page.<br>
                        Unsaved work is kept in the browser until the server confirms it, and offered back if a save never arrived.<br>
                        The editor won't silently overwrite a map changed elsewhere (another tab, Kanban, the maps list); it asks first.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.5.7 — Clear AI error messages <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        AI organize and Analyze notes now show Anthropic's actual error (e.g. invalid API key, retired model) instead of a generic failure.<br>
                        Failed AI requests are written to the PHP error log.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.5.3 — Auth, Kanban, landing page <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        Two-column login/signup landing page with Cloudflare Turnstile support.<br>
                        nmm_edit_maps custom capability for subscriber users.<br>
                        Kanban multi-select map filter, right-click node edit, empty state.<br>
                        Edit map card (title, category, motif) on manager.<br>
                        Quote randomizer fixed — true random pool rotation.<br>
                        Recenter button in editor toolbar.<br>
                        Hide WP admin bar for non-admin users.<br>
                        Outline import moved to New Map modal on manager.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.5.0 — Tags, Kanban, Tree of Life, Auth <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        Node tags (Start/Doing/Sprint/Review/Done) with color badges.<br>
                        Sefirot (Tree of Life) positions on nodes.<br>
                        Kanban board view with drag-to-tag.<br>
                        Landing page with login/signup.<br>
                        WordPress user auth via REST API.<br>
                        Outline import with hierarchy detection.<br>
                        GCal export modal with multi-select.<br>
                        Custom CSS editor in Settings.<br>
                        Anthropic API key field in Settings.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.3.0 — Settings page, UI fixes <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        Settings page with page setup, REST health check, theme CSS helper, changelog, shortcode reference.<br>
                        Default background configurable globally and per-map.<br>
                        Canvas auto-centers on load.<br>
                        Motif fixed to top-center, white text.<br>
                        Editor toolbar admin bar offset fix.<br>
                        Enfold layout CSS baked into plugin.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.2.0 — Public access, April map seed <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        REST API GET endpoints made public (no login required to view maps).<br>
                        April 2026 map seeded automatically on activation.<br>
                        Topographic SVG background baked into CSS.<br>
                        Default motif: "In the ocean of life, you are the navigator".<br>
                        Nonce inline-injected via wp_head to fix Enfold/SG loading order.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.1.0 — jQuery removed <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        Rewrote manager script with vanilla JS fetch() — no jQuery dependency.<br>
                        Fixed "jQuery is not defined" error caused by Enfold loading jQuery in footer.<br>
                        Seed timing moved to wp_loaded for reliable post type registration.
                    </div>
                </div>
                <div class="nmm-accordion-item">
                    <div class="nmm-accordion-header" onclick="this.nextElementSibling.classList.toggle('open')">v1.0.0 — Initial release <span>▾</span></div>
                    <div class="nmm-accordion-body">
                        Mind Maps and Map Islands custom post types.<br>
                        REST API with full CRUD for maps and islands.<br>
                        Manager dashboard, editor, and public share view.<br>
                        Cross-map shared islands (read-only with source link).<br>
                        Google Calendar .ics export.<br>
                        PNG export via bundled html2canvas.<br>
                        Drag to move, drag to re-parent, collapse/expand nodes.<br>
                        Enfold theme + SG Optimizer compatibility.
                    </div>
                </div>
            </div>
          </div>

        </div>
        </div><!-- .nmm-settings-grid -->

        <!-- Custom CSS + API Key — full width below grid -->
        <div style="margin-top:20px">

          <div class="nmm-settings-card" style="margin-bottom:20px">
            <h2>✏️ Custom CSS Override</h2>
            <p style="font-size:12px;color:#666;margin-bottom:12px;">
              This CSS loads <strong>after</strong> the core plugin styles — use it for theme compatibility fixes and custom overrides.
              Pre-filled with the Enfold layout fix. Changes are saved to the database.
            </p>
            <div class="nmm-field">
              <label>mindmaps-custom.css</label>
              <textarea name="custom_css" rows="14" style="font-family:monospace;font-size:12px"><?php echo esc_textarea( $custom_css ); ?></textarea>
            </div>
          </div>

          <div class="nmm-settings-card" style="margin-bottom:20px">
            <h2>🤖 AI Integration (Anthropic)</h2>
            <p style="font-size:12px;color:#666;margin-bottom:12px;">
              Required for AI-powered features in v1.6.0 — auto Sefirot assignment, smart outline import.
              Your key is stored securely server-side and never exposed to the browser.
              Get your key at <a href="https://console.anthropic.com" target="_blank">console.anthropic.com</a>.
            </p>
            <div class="nmm-field">
              <label>Anthropic API Key</label>
              <input type="password" name="anthropic_key" value="" placeholder="<?php echo $anthropic_key ? 'Paste new key to replace' : 'sk-ant-...'; ?>" style="font-family:monospace" />
              <?php if ( $anthropic_key ) : ?>
                <p style="font-size:11px;color:#0f6e56;margin-top:4px">✓ API key is saved. Paste a new key above to replace it.</p>
              <?php else : ?>
                <p style="font-size:11px;color:#cc3333;margin-top:4px">No API key saved yet.</p>
              <?php endif; ?>
            </div>
            <div style="display:flex;align-items:center;gap:12px;margin-top:8px">
              <button type="button" id="nmm-test-api-btn" class="nmm-btn-small">Test API connection</button>
              <span id="nmm-test-api-result" style="font-size:12px"></span>
            </div>
          </div>

          <?php
          // AI use in the last 7 days, so unusual activity (a stolen login, a loop) stands out
          $week   = NMM_Auth::ai_usage( 7 );
          $month  = NMM_Auth::ai_usage( 30 );
          $counts = function ( $log ) { return count( array_filter( $log, function ( $e ) { return ( $e['k'] ?? '' ) !== 'questions'; } ) ); };
          $people = [];
          foreach ( $week as $e ) {
              $u = (int) ( $e['u'] ?? 0 );
              if ( ! isset( $people[ $u ] ) ) $people[ $u ] = [ 'new map' => 0, 'reorganize' => 0, 'questions' => 0, 'last' => 0 ];
              $k = $e['k'] ?? '';
              if ( isset( $people[ $u ][ $k ] ) ) $people[ $u ][ $k ]++;
              $people[ $u ]['last'] = max( $people[ $u ]['last'], (int) $e['t'] );
          }
          uasort( $people, function ( $a, $b ) { return ( $b['new map'] + $b['reorganize'] ) - ( $a['new map'] + $a['reorganize'] ) ?: $b['questions'] - $a['questions']; } );
          ?>
          <div class="nmm-settings-card" style="margin-bottom:20px">
            <h2>📈 AI use</h2>
            <p style="font-size:13px;margin:0 0 6px">
              <strong><?php echo (int) $counts( $week ); ?></strong> AI actions in the last 7 days
              (<?php echo (int) $counts( $month ); ?> in the last 30), plus <?php echo count( $week ) - (int) $counts( $week ); ?> question steps.
            </p>
            <p style="font-size:12px;color:#666;margin:0 0 10px">
              An AI action is a map built from notes or a Reorganize. Members get <?php echo NMM_Auth::AI_MEMBER['limit']; ?> a month, Guides / Hosts <?php echo NMM_Auth::AI_HOST['limit']; ?> a week, admins no limit.
              Question steps are capped at <?php echo NMM_Auth::AI_QUESTIONS_PER_DAY; ?> a day per person. A sudden jump here, or someone you don't know near the top, is worth a look.
            </p>
            <?php if ( $people ) : ?>
              <table class="widefat striped" style="font-size:12px">
                <thead><tr><th>Person</th><th>New maps</th><th>Reorganize</th><th>Questions</th><th>Last used</th></tr></thead>
                <tbody>
                <?php foreach ( $people as $uid => $p ) : $u = get_userdata( $uid ); ?>
                  <tr>
                    <td><?php echo $u ? esc_html( $u->display_name . ' (' . $u->user_login . ')' ) : 'Deleted user #' . (int) $uid; ?></td>
                    <td><?php echo (int) $p['new map']; ?></td>
                    <td><?php echo (int) $p['reorganize']; ?></td>
                    <td><?php echo (int) $p['questions']; ?></td>
                    <td><?php echo esc_html( wp_date( 'M j, g:i a', $p['last'] ) ); ?></td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            <?php else : ?>
              <p style="font-size:12px;color:#888">No AI use in the last 7 days.</p>
            <?php endif; ?>
          </div>

          <script>
          document.getElementById('nmm-test-api-btn').addEventListener('click', function() {
            var btn = this;
            var result = document.getElementById('nmm-test-api-result');
            btn.textContent = 'Testing...'; btn.disabled = true;
            result.textContent = ''; result.style.color = '#888';
            fetch('<?php echo esc_js( rest_url("nmm/v1/ai/test") ); ?>', {
              method: 'POST',
              headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': '<?php echo esc_js( wp_create_nonce("wp_rest") ); ?>' }
            }).then(function(r){ return r.json(); }).then(function(data) {
              btn.textContent = 'Test API connection'; btn.disabled = false;
              if (data.success) {
                result.textContent = '✓ Connected — ' + (data.model || 'API responding');
                result.style.color = '#0f6e56';
              } else {
                result.textContent = '✗ ' + (data.message || 'Connection failed');
                result.style.color = '#cc3333';
              }
            }).catch(function(e) {
              btn.textContent = 'Test API connection'; btn.disabled = false;
              result.textContent = '✗ Request error';
              result.style.color = '#cc3333';
            });
          });
          </script>

        </div>

        <!-- Turnstile + Registration -->
        <div style="margin-top:20px">
          <div class="nmm-settings-card" style="margin-bottom:20px">
            <h2>🔒 Security — Cloudflare Turnstile</h2>
            <p style="font-size:12px;color:#666;margin-bottom:12px">
              Protects the signup form from bots. You already have Turnstile set up on this site — reuse the same keys.
              Find them at <a href="https://dash.cloudflare.com/" target="_blank">dash.cloudflare.com</a> → Turnstile.
            </p>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px">
              <div class="nmm-field">
                <label>Site Key (public)</label>
                <input type="text" name="turnstile_site_key" value="<?php echo esc_attr( get_option('nmm_turnstile_site_key','') ); ?>" placeholder="0x4AAAAAAA..." style="font-family:monospace;font-size:12px" />
              </div>
              <div class="nmm-field">
                <label>Secret Key (private)</label>
                <input type="password" name="turnstile_secret_key" value="" autocomplete="new-password" placeholder="<?php echo get_option('nmm_turnstile_secret_key') ? 'Paste new key to replace' : '0x4AAAAAAA...'; ?>" style="font-family:monospace;font-size:12px" />
                <?php if ( get_option('nmm_turnstile_secret_key') ) : ?><p style="font-size:11px;color:#0f6e56;margin-top:4px">✓ Secret key is saved</p><?php endif; ?>
              </div>
            </div>
            <div style="background:#fff8e6;border:1px solid #fac775;border-radius:6px;padding:10px 14px;font-size:12px;color:#633806;margin-top:8px">
              <strong>WP Registration:</strong> Make sure "Anyone can register" is checked in 
              <a href="<?php echo admin_url('options-general.php'); ?>">Settings → General</a> 
              and New User Default Role is set to <strong>Subscriber</strong>. 
              The plugin automatically grants <code>nmm_edit_maps</code> capability to new users.
            </div>
          </div>
          <div class="nmm-settings-card" style="margin-bottom:20px">
            <h2>🧭 Signup and users</h2>
            <div class="nmm-field" style="max-width:320px">
              <label>Invitation code</label>
              <input type="text" name="invite_code" value="<?php echo esc_attr( get_option('nmm_invite_code','') ); ?>" autocomplete="off" style="width:100%" />
              <p style="font-size:11px;color:#666;margin-top:4px">New people need this code to create an account. Capital letters don't matter. Leave blank to open signup to anyone.</p>
            </div>
            <p style="font-size:12px;color:#666;margin-bottom:0">
              <strong>Standard users</strong> (everyone who signs up): up to <?php echo (int) NMM_Auth::LIMIT_USER; ?> maps.
              <strong>Guides / Hosts:</strong> up to <?php echo (int) NMM_Auth::LIMIT_HOST; ?> maps. To make someone a Guide / Host, set their role to <em>Guide / Host</em> in <a href="<?php echo esc_url( admin_url('users.php') ); ?>">Users</a> (WordPress Authors count as hosts too).
              Admins and editors have no limit.
            </p>
          </div>
        </div>

        <div style="margin-top:20px">
            <button type="submit" class="button button-primary" style="background:#0BBFBF;border-color:#0BBFBF;font-size:13px;height:36px;padding:0 20px">Save Settings</button>
        </div>
        </form>
        </div>
        <?php
    }

    public static function default_enfold_css() {
        return '/* ============================================
   Navigator Life Maps — Enfold Layout Fix
   Targets only pages containing .nmm-app
   so no other pages are affected.
   ============================================ */

/* Fix Enfold blank template display:table constraint */
body:has(.nmm-app) #top.avia-blank {
    display: block !important;
    table-layout: unset !important;
    width: 100% !important;
}

/* Remove padding/margin/max-width from Enfold wrappers */
body:has(.nmm-app) #wrap_all,
body:has(.nmm-app) #main,
body:has(.nmm-app) .container_wrap,
body:has(.nmm-app) .container_wrap.fullsize,
body:has(.nmm-app) .main_color,
body:has(.nmm-app) .container {
    max-width: 100% !important;
    width: 100% !important;
    padding-left: 0 !important;
    padding-right: 0 !important;
    margin-left: 0 !important;
    margin-right: 0 !important;
}

/* Remove entry-content padding on NMM pages */
body:has(.nmm-app) .entry-content {
    padding: 0 !important;
    margin: 0 !important;
}';
    }

    public static function default_theme_css() {
        return '/* ============================================
   Navigator Life Maps — Enfold Layout Fix
   Targets only pages containing .nmm-app
   so no other pages are affected.
   ============================================ */

/* Fix Enfold blank template display:table constraint */
body:has(.nmm-app) #top.avia-blank {
    display: block !important;
    table-layout: unset !important;
    width: 100% !important;
}

/* Remove padding/margin/max-width from Enfold wrappers */
body:has(.nmm-app) #wrap_all,
body:has(.nmm-app) #main,
body:has(.nmm-app) .container_wrap,
body:has(.nmm-app) .container_wrap.fullsize,
body:has(.nmm-app) .main_color,
body:has(.nmm-app) .container {
    max-width: 100% !important;
    width: 100% !important;
    padding-left: 0 !important;
    padding-right: 0 !important;
    margin-left: 0 !important;
    margin-right: 0 !important;
}

/* Remove entry-content padding on NMM pages */
body:has(.nmm-app) .entry-content {
    padding: 0 !important;
    margin: 0 !important;
}';
    }
}
