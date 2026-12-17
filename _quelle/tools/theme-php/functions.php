<?php
/**
 * BSV Niewerth – Theme-Funktionen
 * Seitentitel, Beschreibungen und strukturierte Daten kommen aus inc/routes.json.
 */
defined('ABSPATH') || exit;
define('BSV_VERSION', '{{VERSION}}');

function bsv_data() {
	static $d = null;
	if ($d === null) $d = json_decode(file_get_contents(__DIR__ . '/inc/routes.json'), true);
	return $d;
}
/* SEO-Daten aus dem Seiteninhalt (Kommentar <!-- bsv:seo … -->); so brauchen neue Seiten kein Theme-Update */
function bsv_marker() {
	static $m = false;
	if ($m !== false) return $m;
	$m = null;
	if (is_singular()) {
		$c = get_post_field('post_content', get_queried_object_id());
		if ($c && preg_match('/<!-- bsv:seo ([A-Za-z0-9+\/=]+) -->/', $c, $x)) {
			$d = json_decode(base64_decode($x[1]), true);
			if (is_array($d) && !empty($d['key'])) $m = $d;
		}
	}
	return $m;
}
function bsv_route_key() {
	static $k = false;
	if ($k !== false) return $k;
	$k = null;
	if (bsv_marker()) return $k = bsv_marker()['key'];
	if (is_front_page()) {
		$k = 'start';
	} elseif (is_page()) {
		$p = get_queried_object();
		$parent = $p->post_parent ? get_post_field('post_name', $p->post_parent) : '';
		$cand = $parent === 'ratgeber' ? 'ratgeber-' . $p->post_name : ($parent === 'checklisten' ? 'checkliste-' . $p->post_name : $p->post_name);
		if (isset(bsv_data()['routes'][$cand])) $k = $cand;
	}
	return $k;
}
function bsv_route() {
	if (bsv_marker()) return bsv_marker();
	$k = bsv_route_key();
	return ($k && isset(bsv_data()['routes'][$k])) ? bsv_data()['routes'][$k] : null;
}

add_action('after_setup_theme', function () {
	add_theme_support('title-tag');
	add_theme_support('post-thumbnails');
	add_theme_support('responsive-embeds');
	add_theme_support('html5', ['search-form', 'gallery', 'caption', 'style', 'script']);
});

/* Aufräumen im Kopfbereich */
remove_action('wp_head', 'print_emoji_detection_script', 7);
remove_action('wp_print_styles', 'print_emoji_styles');
remove_action('wp_head', 'wp_generator');
remove_action('wp_head', 'rsd_link');
remove_action('wp_head', 'wlwmanifest_link');
remove_action('wp_head', 'wp_shortlink_wp_head');
remove_action('wp_head', 'feed_links_extra', 3);
remove_action('wp_head', 'feed_links', 2);
remove_action('wp_head', 'wp_oembed_add_discovery_links');
remove_action('wp_head', 'rest_output_link_wp_head');
remove_action('template_redirect', 'rest_output_link_header', 11);
add_filter('comments_open', '__return_false');
add_filter('pings_open', '__return_false');
/* WordPress-Standardstile, die das Theme nicht braucht (spart rund 10 KB je Seite) */
function bsv_stile_weg() {
	if (!bsv_route()) return;
	foreach (['global-styles', 'wp-block-library', 'wp-block-library-theme', 'classic-theme-styles', 'extendify-section-edges', 'extendify-theme-fixes'] as $h) wp_dequeue_style($h);
}
add_action('wp', function () {   // WordPress lädt die Stile sonst im Fußbereich nach und schiebt sie in den Kopf
	if (!bsv_route()) return;
	remove_action('wp_enqueue_scripts', 'wp_enqueue_global_styles');
	remove_action('wp_footer', 'wp_enqueue_global_styles', 1);
	remove_action('wp_enqueue_scripts', 'wp_enqueue_classic_theme_styles');
});
add_action('wp_print_styles', 'bsv_stile_weg', 1);
add_action('wp_footer', 'bsv_stile_weg', 2);
add_action('wp_print_footer_scripts', 'bsv_stile_weg', 1);

/* Seitentitel */
add_filter('pre_get_document_title', function ($t) {
	$r = bsv_route();
	return $r ? $r['title'] : $t;
});

/* Beschreibung, Social-Media-Vorschau, strukturierte Daten */
add_action('wp_head', function () {
	$r = bsv_route();
	$desc = $r ? $r['desc'] : (is_singular() ? wp_strip_all_tags(get_the_excerpt()) : get_bloginfo('description'));
	$title = $r ? $r['title'] : wp_get_document_title();
	$url = is_front_page() ? home_url('/') : (is_singular() ? get_permalink() : '');
	$img = bsv_og_image();
	$art = bsv_artikel_daten($r);
	foreach (['google-site-verification' => 'bsv_gsc', 'msvalidate.01' => 'bsv_bing'] as $name => $opt) {
		$code = (string) get_option($opt, '');
		if ($code !== '' && is_front_page()) echo '<meta name="' . $name . '" content="' . esc_attr($code) . "\">\n";
	}
	if ($desc) echo '<meta name="description" content="' . esc_attr($desc) . "\">\n";
	echo '<meta property="og:type" content="' . ($art ? 'article' : 'website') . '">' . "\n";
	if ($art) {
		if (!empty($art['datePublished'])) echo '<meta property="article:published_time" content="' . esc_attr($art['datePublished']) . "\">\n";
		if (!empty($art['dateModified'])) echo '<meta property="article:modified_time" content="' . esc_attr($art['dateModified']) . "\">\n";
		echo '<meta property="article:author" content="' . esc_url(home_url('/ueber-mich/')) . "\">\n";
	}
	echo '<meta property="og:locale" content="de_DE">' . "\n";
	echo '<meta property="og:site_name" content="BSV Niewerth">' . "\n";
	echo '<meta property="og:title" content="' . esc_attr($title) . "\">\n";
	if ($desc) echo '<meta property="og:description" content="' . esc_attr($desc) . "\">\n";
	if ($url) echo '<meta property="og:url" content="' . esc_url($url) . "\">\n";
	echo '<meta property="og:image" content="' . esc_url($img) . '"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630"><meta property="og:image:alt" content="' . esc_attr($title) . '">' . "\n";
	echo '<meta property="og:image:secure_url" content="' . esc_url($img) . '"><meta property="og:image:type" content="image/jpeg"><meta name="twitter:image" content="' . esc_url($img) . '"><meta name="twitter:title" content="' . esc_attr($title) . '">' . "\n";
	if ($desc) echo '<meta name="twitter:description" content="' . esc_attr($desc) . "\">\n";
	echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
	echo '<script type="application/ld+json">' . bsv_data()['ld'] . "</script>\n";
	if ($r && $r['ld'] && $r['ld'] !== '{}') echo '<script type="application/ld+json">' . $r['ld'] . "</script>\n";
	if (bsv_route_key() === 'start' && !empty(bsv_data()['hero']) && empty(bsv_fotos_overrides()['hero'])) echo '<link rel="preload" as="image" href="' . esc_url(bsv_data()['hero']) . '" fetchpriority="high">' . "\n";
}, 1);

/* Artikel-Daten (Ratgeber, Checklisten) aus den strukturierten Daten der Seite: Veröffentlichung und letzte Prüfung */
function bsv_artikel_daten($r) {
	if (!$r || empty($r['ld'])) return null;
	$ld = json_decode($r['ld'], true);
	foreach ((is_array($ld) && isset($ld['@graph'])) ? $ld['@graph'] : [] as $n) {
		if (is_array($n) && isset($n['@type']) && $n['@type'] === 'Article') return $n;
	}
	return null;
}

/* Gestaltung und Skript */
add_action('wp_enqueue_scripts', function () {
	$u = get_template_directory_uri() . '/assets/';
	wp_enqueue_style('bsv', $u . 'site.css', [], BSV_VERSION);
	wp_enqueue_script('bsv', $u . 'site.js', [], BSV_VERSION, true);
	$r = bsv_route();
	wp_add_inline_script('bsv', 'window.BSV=' . wp_json_encode([
		'route' => bsv_route_key() ?: 'seite',
		'nav' => $r ? $r['nav'] : '',
		'urls' => array_map('home_url', bsv_data()['urls']),
		'rest' => rest_url('bsv/v1/anfrage'),
	]) . ';', 'before');
	if ($r) {
		foreach (['wp-block-library', 'wp-block-library-theme', 'global-styles', 'classic-theme-styles'] as $h) wp_dequeue_style($h);
	}
}, 20);

/* Seiteninhalt ausgeben: eigene Seiten roh (HTML-Block), andere Seiten im normalen Layout */
function bsv_render_page() {
	$r = bsv_route();
	$post = get_post();
	if ($r && $post && strpos(ltrim($post->post_content), '<!-- wp:html -->') === 0) {
		$html = preg_replace(['/^\s*<!-- wp:html -->\s*/', '/\s*<!-- \/wp:html -->\s*$/', '/<!-- bsv:seo [A-Za-z0-9+\/=]+ -->\s*/'], '', $post->post_content);
		echo '<div data-page="' . esc_attr($r['page']) . '" class="is-active">' . $html . '</div>';
		return;
	}
	?>
	<div data-page="seite" class="is-active">
		<section class="page-hero page-hero--plain"><div class="wrap"><div class="page-hero-copy">
			<div class="crumbs"><a href="<?php echo esc_url(home_url('/')); ?>">Start</a><span>/</span><span><?php the_title(); ?></span></div>
			<h1><?php the_title(); ?></h1>
		</div></div></section>
		<section class="section"><div class="wrap wp-prose"><?php the_content(); ?></div></section>
	</div>
	<?php
}

/* Kontaktband vor der Fußzeile (auf der Kontaktseite ausgeblendet) */
function bsv_kontaktband() {
	if (bsv_route_key() === 'kontakt') return null;
	$r = bsv_route();
	if ($r && !empty($r['kb'])) return $r['kb'];
	return ['h' => 'Klarheit beginnt mit einem Gespräch.', 'p' => 'Schildern Sie mir Ihr Anliegen. Ich freue mich auf Ihre Anfrage.', 'b' => 'Anfrage senden', 's' => 'info@bsv-niewerth.de', 'thema' => ''];
}

/* Kontaktformular: Anfrage per E-Mail an das Büro (mit Fotos als Anhang) */
add_action('rest_api_init', function () {
	register_rest_route('bsv/v1', '/anfrage', [
		'methods' => 'POST',
		'permission_callback' => '__return_true',
		'callback' => 'bsv_anfrage',
	]);
});
function bsv_anfrage(WP_REST_Request $req) {
	$p = $req->get_body_params();
	$ok = new WP_REST_Response(['ok' => true], 200);
	if (!empty($p['website'])) return $ok;                                   // Spam-Falle
	$ts = isset($p['ts']) ? (int) $p['ts'] : 0;
	if ($ts && time() - $ts < 3) return $ok;                                 // zu schnell ausgefüllt
	$ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
	$key = 'bsv_rl_' . md5($ip);
	$n = (int) get_transient($key);
	if ($n >= 6) return new WP_Error('bsv_limit', 'Es wurden in kurzer Zeit zu viele Anfragen gesendet.', ['status' => 429]);

	$name = sanitize_text_field(isset($p['name']) ? $p['name'] : '');
	$email = sanitize_email(isset($p['email']) ? $p['email'] : '');
	$msg = sanitize_textarea_field(isset($p['nachricht']) ? $p['nachricht'] : '');
	$tel = sanitize_text_field(isset($p['telefon']) ? $p['telefon'] : '');
	$ort = sanitize_text_field(isset($p['ort']) ? $p['ort'] : '');
	$thema = sanitize_text_field(isset($p['thema']) ? $p['thema'] : 'Allgemein');
	if (!$name || !is_email($email) || !$msg) return new WP_Error('bsv_fields', 'Bitte füllen Sie Name, E-Mail und Nachricht aus.', ['status' => 400]);
	if (empty($p['einwilligung'])) return new WP_Error('bsv_consent', 'Bitte bestätigen Sie die Datenschutzerklärung.', ['status' => 400]);

	$att = [];
	$files = $req->get_file_params();
	if (!empty($files['fotos']['name']) && is_array($files['fotos']['name'])) {
		$total = 0;
		$tmpdir = trailingslashit(get_temp_dir());
		$types = ['jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp', 'heic' => 'image/heic', 'heif' => 'image/heif'];
		foreach ($files['fotos']['name'] as $i => $fn) {
			if ($files['fotos']['error'][$i] !== UPLOAD_ERR_OK || count($att) >= 10) continue;
			$size = (int) $files['fotos']['size'][$i];
			$total += $size;
			if ($size > 12 * MB_IN_BYTES || $total > 30 * MB_IN_BYTES) {
				foreach ($att as $f) @unlink($f);
				return new WP_Error('bsv_size', 'Die Fotos sind zusammen zu groß (höchstens 30 MB).', ['status' => 413]);
			}
			$chk = wp_check_filetype_and_ext($files['fotos']['tmp_name'][$i], $fn, $types);
			if (empty($chk['type'])) continue;
			$dest = $tmpdir . wp_unique_filename($tmpdir, sanitize_file_name($fn));
			if (move_uploaded_file($files['fotos']['tmp_name'][$i], $dest)) $att[] = $dest;
		}
	}

	$to = get_option('bsv_mail_to', 'info@bsv-niewerth.de');
	$subject = 'Website-Anfrage: ' . $thema . ' – ' . $name;
	$body = "Neue Anfrage über bsv-niewerth.de\n\n"
		. "Thema:    $thema\nName:     $name\nE-Mail:   $email\nTelefon:  " . ($tel ?: '–') . "\nObjekt:   " . ($ort ?: '–') . "\n"
		. 'Fotos:    ' . count($att) . "\n\nNachricht:\n$msg\n\n"
		. "Einwilligung Datenschutz: ja\nGesendet: " . wp_date('d.m.Y H:i') . " Uhr\n";
	$headers = ['Content-Type: text/plain; charset=UTF-8', 'Reply-To: ' . str_replace(['<', '>', '"', ',', "\n", "\r"], '', $name) . ' <' . $email . '>'];
	$sent = wp_mail($to, $subject, $body, $headers, $att);
	foreach ($att as $f) @unlink($f);
	set_transient($key, $n + 1, HOUR_IN_SECONDS);
	if (!$sent) return new WP_Error('bsv_mail', 'Die Anfrage konnte gerade nicht versendet werden.', ['status' => 500]);
	return $ok;
}

/* Beim Aktivieren: sprechende Adressen (/leistungen/…) und bis zur Freigabe für Suchmaschinen gesperrt */
add_action('after_switch_theme', function () {
	update_option('permalink_structure', '/%postname%/');
	if (!get_option('bsv_freigegeben')) update_option('blog_public', 0);
	flush_rewrite_rules();
});

/* Icons für Browser-Tab, Handy-Startbildschirm und Web-App (eigene Ausgabe statt WordPress-Website-Icon) */
remove_action('wp_head', 'wp_site_icon', 99);
add_action('wp_head', function () {
	$i = get_template_directory_uri() . '/assets/icons/';
	echo '<link rel="icon" href="' . esc_url($i . 'favicon.ico') . '" sizes="48x48">' . "\n";
	echo '<link rel="icon" href="' . esc_url($i . 'favicon.svg') . '" type="image/svg+xml">' . "\n";
	echo '<link rel="apple-touch-icon" href="' . esc_url($i . 'apple-touch-icon.png') . '">' . "\n";
	echo '<link rel="manifest" href="' . esc_url($i . 'site.webmanifest') . '">' . "\n";
	echo '<meta name="apple-mobile-web-app-title" content="BSV Niewerth">' . "\n";
}, 2);

/* Vorschaubild je Seite für WhatsApp, Facebook, LinkedIn … */
function bsv_og_image() {
	$k = bsv_route_key();
	if ($k && file_exists(__DIR__ . '/assets/og/' . $k . '.jpg')) return get_template_directory_uri() . '/assets/og/' . $k . '.jpg';
	return get_template_directory_uri() . '/assets/og/start.jpg';
}

/* Theme-Aktualisierung aus dem GitHub-Repository des Projekts (nur für Administratoren, mit Prüfsumme) */
add_action('rest_api_init', function () {
	register_rest_route('bsv/v1', '/update', [
		'methods' => 'POST',
		'permission_callback' => function () { return current_user_can('update_themes') && current_user_can('install_themes'); },
		'callback' => 'bsv_self_update',
	]);
});
function bsv_self_update(WP_REST_Request $req) {
	$sha = strtolower((string) $req->get_param('sha256'));
	if (!preg_match('/^[a-f0-9]{64}$/', $sha)) return new WP_Error('bsv_sha', 'Prüfsumme fehlt.', ['status' => 400]);
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/misc.php';
	require_once ABSPATH . 'wp-admin/includes/theme.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	$tmp = download_url('https://raw.githubusercontent.com/xcryzuz19/bsv-niewerth-entwurf/main/wp/bsv-niewerth.zip', 120);
	if (is_wp_error($tmp)) return $tmp;
	if (!hash_equals($sha, hash_file('sha256', $tmp))) { @unlink($tmp); return new WP_Error('bsv_sha', 'Prüfsumme stimmt nicht, Update abgebrochen.', ['status' => 409]); }
	$skin = new WP_Ajax_Upgrader_Skin();
	$up = new Theme_Upgrader($skin);
	$res = $up->install($tmp, ['overwrite_package' => true]);
	@unlink($tmp);
	if (is_wp_error($res)) return $res;
	if (!$res) return new WP_Error('bsv_update', implode(' ', $skin->get_error_messages()) ?: 'Update fehlgeschlagen.', ['status' => 500]);
	wp_clean_themes_cache();
	if (function_exists('wp_cache_clear_cache')) wp_cache_clear_cache();
	return ['ok' => true, 'version' => wp_get_theme('bsv-niewerth')->get('Version')];
}

/* ---------- Zugangsschutz „Im Aufbau“ ----------
   Ein-/ausschalten und Passwort ändern: Einstellungen → Lesen. Angemeldete Nutzer sehen die Seite immer. */
function bsv_zugang_hash($v) {
	$v = trim((string) $v);
	if ($v === '') return get_option('bsv_zugang_passwort', '');           // leer = unverändert
	if (strpos($v, '$2y$') === 0 || strpos($v, '$argon') === 0) return $v; // schon verschlüsselt
	return password_hash($v, PASSWORD_DEFAULT);
}
add_action('init', function () {
	register_setting('reading', 'bsv_zugang_aktiv', ['type' => 'boolean', 'default' => false, 'show_in_rest' => true, 'sanitize_callback' => 'rest_sanitize_boolean']);
	register_setting('reading', 'bsv_zugang_passwort', ['type' => 'string', 'default' => '', 'show_in_rest' => true, 'sanitize_callback' => 'bsv_zugang_hash']);
});
add_action('admin_init', function () {
	add_settings_section('bsv_zugang', 'Website im Aufbau', function () {
		echo '<p>Solange der Schutz aktiv ist, sehen Besucher nur die Seite „Im Aufbau“ mit Logo und Kontaktdaten. Mit dem Passwort ist die ganze Website sichtbar. Angemeldete Nutzer sehen sie immer.</p>';
	}, 'reading');
	add_settings_field('bsv_zugang_aktiv', 'Zugangsschutz', function () {
		echo '<label><input type="checkbox" name="bsv_zugang_aktiv" value="1" ' . checked(get_option('bsv_zugang_aktiv'), true, false) . '> Website ist im Aufbau und nur mit Passwort sichtbar</label>';
	}, 'reading', 'bsv_zugang');
	add_settings_field('bsv_zugang_passwort', 'Neues Passwort', function () {
		echo '<input type="text" name="bsv_zugang_passwort" value="" autocomplete="new-password" class="regular-text"><p class="description">Leer lassen, um das bisherige Passwort zu behalten.</p>';
	}, 'reading', 'bsv_zugang');
});
add_action('update_option_bsv_zugang_aktiv', function () { if (function_exists('wp_cache_clear_cache')) wp_cache_clear_cache(); });
add_action('update_option_bsv_zugang_passwort', function () { if (function_exists('wp_cache_clear_cache')) wp_cache_clear_cache(); });

function bsv_zugang_token() {
	return hash_hmac('sha256', (string) get_option('bsv_zugang_passwort', ''), wp_salt('auth'));
}
function bsv_zugang_ok() {
	if (!get_option('bsv_zugang_aktiv') || !get_option('bsv_zugang_passwort')) return true;
	if (is_user_logged_in()) return true;
	return isset($_COOKIE['bsv_zugang']) && hash_equals(bsv_zugang_token(), (string) $_COOKIE['bsv_zugang']);
}
add_action('template_redirect', function () {
	if (!get_option('bsv_zugang_aktiv') || !get_option('bsv_zugang_passwort')) return;
	if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);   // nichts zwischenspeichern, solange der Schutz aktiv ist
	nocache_headers();
	$fehler = '';
	if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bsv_zugang_pw'])) {
		$ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
		$key = 'bsv_zg_' . md5($ip);
		$n = (int) get_transient($key);
		if ($n >= 10) {
			$fehler = 'Zu viele Versuche. Bitte versuchen Sie es später noch einmal.';
		} elseif (password_verify(wp_unslash($_POST['bsv_zugang_pw']), get_option('bsv_zugang_passwort'))) {
			setcookie('bsv_zugang', bsv_zugang_token(), ['expires' => time() + 30 * DAY_IN_SECONDS, 'path' => COOKIEPATH ?: '/', 'domain' => COOKIE_DOMAIN, 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax']);
			wp_safe_redirect(remove_query_arg('zugang'));
			exit;
		} else {
			set_transient($key, $n + 1, HOUR_IN_SECONDS);
			$fehler = 'Das Passwort stimmt nicht.';
		}
	}
	if (bsv_zugang_ok()) return;
	header('X-Robots-Tag: noindex, nofollow');
	include __DIR__ . '/zugang.php';
	exit;
}, 0);

/* ---------- Suchmaschinen ---------- */

/* Eine einzige Adresse: http:// und www. leiten dauerhaft auf https://bsv-niewerth.de weiter */
add_action('template_redirect', function () {
	if (wp_parse_url(home_url('/'), PHP_URL_SCHEME) !== 'https') return;
	$haupt = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
	$host = strtolower(preg_replace('/:\d+$/', '', isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : ''));
	if ($haupt === '' || ($host !== $haupt && $host !== 'www.' . $haupt)) return;   // andere Adressen (z. B. Vorschau beim Hoster) nicht anfassen
	if ($host === $haupt && is_ssl()) return;
	wp_safe_redirect('https://' . $haupt . (isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/'), 301);
	exit;
}, -100);

/* Seiten ohne eigenen Suchwert: nicht in Google, aber Links darauf zählen weiter */
function bsv_noindex_slugs() { return ['datenschutz']; }
add_filter('wp_robots', function ($r) {
	if (!empty($r['noindex'])) return $r;   // z. B. solange Suchmaschinen gesperrt sind
	if (is_search() || (is_page() && in_array(get_post_field('post_name', get_queried_object_id()), bsv_noindex_slugs(), true))) {
		return array_merge($r, ['noindex' => true, 'follow' => true]);
	}
	$r['max-snippet'] = '-1';
	$r['max-video-preview'] = '-1';
	return $r;
});

/* Sitemap (/wp-sitemap.xml): nur die Seiten der Website, mit Datum der letzten Änderung */
add_filter('wp_sitemaps_add_provider', function ($provider, $name) { return $name === 'posts' ? $provider : false; }, 10, 2);
add_filter('wp_sitemaps_post_types', function ($types) { return isset($types['page']) ? ['page' => $types['page']] : []; });
add_filter('wp_sitemaps_posts_query_args', function ($args, $type) {
	if ($type !== 'page') return $args;
	$weg = [];
	foreach (bsv_noindex_slugs() as $s) { $p = get_page_by_path($s); if ($p) $weg[] = $p->ID; }
	if ($weg) $args['post__not_in'] = $weg;
	return $args;
}, 10, 2);
add_filter('wp_sitemaps_posts_entry', function ($entry, $post) {
	$entry['lastmod'] = get_post_modified_time('c', true, $post);
	return $entry;
}, 10, 2);
/* /sitemap.xml direkt ausliefern statt umzuleiten (manche Prüfprogramme folgen keiner Umleitung) */
function bsv_ist_sitemap_xml() {
	return strtolower((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH)) === '/sitemap.xml';
}
add_filter('request', function ($q) { return bsv_ist_sitemap_xml() ? ['sitemap' => 'index'] : $q; });
add_filter('redirect_canonical', function ($ziel) { return bsv_ist_sitemap_xml() ? false : $ziel; });

/* Zwischenspeicher vorwärmen: Nach dem Leeren baut die Website ihre Seiten im Hintergrund selbst neu auf,
   damit kein Besucher auf eine frisch erzeugte (langsame) Seite warten muss. Dazu einmal täglich. */
add_action('wp_cache_cleared', function () {
	if (!wp_next_scheduled('bsv_vorwaermen', [0])) wp_schedule_single_event(time(), 'bsv_vorwaermen', [0]);
	if (function_exists('spawn_cron')) spawn_cron();   // sofort im Hintergrund starten, nicht erst beim nächsten Besucher
});
add_action('init', function () {
	if (!wp_next_scheduled('bsv_vorwaermen_taeglich')) wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'bsv_vorwaermen_taeglich');
});
add_action('bsv_vorwaermen_taeglich', function () { do_action('bsv_vorwaermen', 0); });
add_action('bsv_vorwaermen', function ($ab = 0) {
	$urls = array_values(array_unique(array_merge([home_url('/')], bsv_alle_urls())));
	$ende = time() + 40;
	for ($i = (int) $ab; $i < count($urls); $i += 4) {   // je 4 Seiten gleichzeitig
		if (time() > $ende) { wp_schedule_single_event(time() + 5, 'bsv_vorwaermen', [$i]); return; }   // Rest im nächsten Durchgang
		$stapel = [];
		foreach (array_slice($urls, $i, 4) as $u) $stapel[] = ['url' => $u, 'type' => 'GET'];
		$opt = ['timeout' => 20, 'follow_redirects' => false, 'useragent' => 'BSV-Niewerth-Vorwaermen', 'verify' => ABSPATH . WPINC . '/certificates/ca-bundle.crt'];
		if (class_exists('\WpOrg\Requests\Requests')) \WpOrg\Requests\Requests::request_multiple($stapel, $opt);
		else foreach ($stapel as $r) wp_remote_get($r['url'], ['timeout' => 20, 'redirection' => 0, 'user-agent' => $opt['useragent']]);
	}
});

/* robots.txt als echte Datei im Hauptordner: Der Server liefert sie dann sofort aus, ohne WordPress zu starten
   (Googles Seitentest wartet nur etwa 2 Sekunden darauf). Inhalt wie von WordPress erzeugt, mit Kennzeile;
   eine fremde robots.txt ohne Kennzeile wird nie angefasst. Bleibt auch bei einem Theme-Wechsel unbedenklich stehen. */
const BSV_ROBOTS_KENNUNG = "# Erzeugt vom Theme bsv-niewerth\n";
function bsv_robots_schreiben() {
	if (untrailingslashit(home_url()) !== untrailingslashit(site_url()) || trim((string) parse_url(home_url(), PHP_URL_PATH), '/') !== '') return;
	$stand = wp_get_theme()->get('Version') . '|' . (int) get_option('blog_public');
	if (get_transient('bsv_robots_stand') === $stand) return;
	set_transient('bsv_robots_stand', $stand, 12 * HOUR_IN_SECONDS);
	$datei = ABSPATH . 'robots.txt';
	$alt = is_file($datei) ? (string) @file_get_contents($datei) : null;
	if ($alt !== null && strpos($alt, BSV_ROBOTS_KENNUNG) !== 0) return;
	$inhalt = "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n";
	$inhalt = BSV_ROBOTS_KENNUNG . (string) apply_filters('robots_txt', $inhalt, (bool) get_option('blog_public'));
	if ($alt === $inhalt) return;
	$tmp = $datei . '.' . wp_generate_password(8, false) . '.tmp';
	if (@file_put_contents($tmp, $inhalt) === strlen($inhalt) && @rename($tmp, $datei)) return;
	@unlink($tmp);
}
// nach dem Start der Sitemaps, die ihre Zeile anfügen; ändert sich „Suchmaschinen erlauben“, passt der Stand nicht mehr
// und der nächste Aufruf schreibt die Datei neu (erst dann hat WordPress die Sitemap passend an- oder abgemeldet)
add_action('wp_loaded', function () { bsv_robots_schreiben(); });

/* Leere WordPress-Archive (Autor, Feed, Anhangseiten, Kategorien, Schlagwörter, Datum) gibt es auf dieser Website nicht */
add_action('template_redirect', function () {
	if (is_attachment()) { $u = wp_get_attachment_url(get_queried_object_id()); wp_safe_redirect($u ?: home_url('/'), 301); exit; }
	if (is_author() || is_feed() || (!is_admin() && isset($_GET['author']))) { wp_safe_redirect(home_url('/'), 301); exit; }
	if (is_category() || is_tag() || is_tax() || is_date() || is_post_type_archive()) { wp_safe_redirect(home_url('/'), 301); exit; }
}, 2);

/* Jede Seite nur unter genau einer Adresse (wichtig für Google): Kleinbuchstaben, Schrägstrich am Ende,
   ohne angehängtes /page/2/ oder /2/. Andere Schreibweisen leiten dauerhaft um, Zusätze wie ?utm_… bleiben erhalten. */
add_action('template_redirect', function () {
	if (!in_array(isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET', ['GET', 'HEAD'], true)) return;
	if (!is_singular() || is_preview() || is_customize_preview()) return;
	foreach (['p', 'page_id', 'pagename', 'name', 'preview', 'page', 'paged', 'attachment_id'] as $k) if (isset($_GET[$k])) return;   // regelt WordPress selbst
	$soll = is_front_page() ? home_url('/') : get_permalink(get_queried_object_id());
	if (!$soll) return;
	$uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '/';
	if (rawurldecode((string) parse_url($uri, PHP_URL_PATH)) === rawurldecode((string) parse_url($soll, PHP_URL_PATH))) return;
	$q = (string) parse_url($uri, PHP_URL_QUERY);
	wp_safe_redirect($soll . ($q !== '' ? '?' . $q : ''), 301);
	exit;
}, 3);

/* WP Super Cache: Adressen ohne Schrägstrich am Ende nicht aus dem Zwischenspeicher bedienen, damit sie wie oben auf die
   richtige Adresse weiterleiten. Das Plugin setzt diesen Wert sonst nur beim Öffnen seiner Einstellungsseite; hier wird
   dafür seine eigene Funktion genutzt, höchstens ein Versuch je Theme-Fassung. */
add_action('wp_loaded', function () {
	if (!function_exists('wp_cache_setting') || !empty($GLOBALS['wp_cache_slash_check'])) return;
	if (substr((string) get_option('permalink_structure'), -1) !== '/') return;
	$v = (string) wp_get_theme()->get('Version');
	if (get_option('bsv_wpsc_slash') === $v) return;
	update_option('bsv_wpsc_slash', $v, false);
	wp_cache_setting('wp_cache_slash_check', 1);
});

/* ---------- Sicherheit ----------
   Einzeln schaltbar, damit die Anmeldung über IONOS („WordPress öffnen“) nach jedem Teil geprüft werden kann.
   Die Benutzerliste der Schnittstelle steht im Verdacht, die IONOS-Anmeldung zu stören: vorerst aus. */
const BSV_SCHUTZ_BENUTZERLISTE = false;
const BSV_SCHUTZ = true;
if (BSV_SCHUTZ_BENUTZERLISTE) {
	/* Benutzerkonten nicht öffentlich auflisten (WordPress zeigt sie sonst unter /wp-json/wp/v2/users) */
	add_filter('rest_endpoints', function ($e) {
		if (!is_user_logged_in()) foreach (array_keys($e) as $r) if (strpos($r, '/wp/v2/users') === 0) unset($e[$r]);
		return $e;
	});
}
if (BSV_SCHUTZ) {
	/* Kein Kontoname in eingebetteten Vorschauen (oEmbed) */
	add_filter('oembed_response_data', function ($d) { unset($d['author_name'], $d['author_url']); return $d; });

	/* Anmeldung mit Passwort: nach 5 Fehlversuchen mit demselben Namen von derselben Adresse 15 Minuten Pause.
	   Gilt nur für das normale Formular auf wp-login.php, nie für die IONOS-Anmeldung oder andere Wege.
	   Der Name gehört zum Schlüssel, damit Fremde mit Fantasienamen das echte Konto nicht aussperren. */
	function bsv_login_formular() {
		$a = isset($_REQUEST['action']) ? $_REQUEST['action'] : 'login';
		return ($GLOBALS['pagenow'] ?? '') === 'wp-login.php' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
			&& isset($_POST['log'], $_POST['pwd']) && $a === 'login';
	}
	function bsv_login_schluessel($name) {
		return 'bsv_anmeldung_' . md5(($_SERVER['REMOTE_ADDR'] ?? '') . '|' . strtolower(trim($name)));
	}
	add_filter('authenticate', function ($user, $name = '') {
		if (!is_string($name) || $name === '' || !bsv_login_formular()) return $user;
		if ((int) get_transient(bsv_login_schluessel($name)) >= 5) {
			return new WP_Error('bsv_gesperrt', '<strong>Zu viele Fehlversuche.</strong> Bitte in 15 Minuten erneut versuchen.');
		}
		return $user;
	}, 30, 2);
	add_action('wp_login_failed', function ($name = '', $fehler = null) {
		if (!is_string($name) || $name === '' || !bsv_login_formular()) return;
		if (is_wp_error($fehler) && $fehler->get_error_code() === 'bsv_gesperrt') return;   // Versuche während der Sperre verlängern sie nicht
		$k = bsv_login_schluessel($name);
		set_transient($k, (int) get_transient($k) + 1, 15 * MINUTE_IN_SECONDS);
	}, 10, 2);
	add_action('wp_login', function ($name = '') { if (is_string($name) && $name !== '') delete_transient(bsv_login_schluessel($name)); });

	/* Schutz-Kopfzeilen für die Seiten der Website */
	add_action('send_headers', function () {
		header('X-Content-Type-Options: nosniff');
		header('Referrer-Policy: strict-origin-when-cross-origin');
		header('X-Frame-Options: SAMEORIGIN');
		if (is_ssl()) header('Strict-Transport-Security: max-age=31536000');
	});
}

/* Bestätigung für Google Search Console und Bing Webmaster Tools (Einstellungen → Lesen) */
function bsv_bestaetigung($v) {
	$v = trim((string) $v);
	if (preg_match('/content\s*=\s*["\']([^"\']+)["\']/i', $v, $m)) $v = $m[1];   // ganzes Meta-Tag eingefügt
	return preg_replace('/[^A-Za-z0-9_\-]/', '', $v);
}
add_action('init', function () {
	register_setting('reading', 'bsv_gsc', ['type' => 'string', 'default' => '', 'sanitize_callback' => 'bsv_bestaetigung']);
	register_setting('reading', 'bsv_bing', ['type' => 'string', 'default' => '', 'sanitize_callback' => 'bsv_bestaetigung']);
});
add_action('admin_init', function () {
	add_settings_section('bsv_suche', 'Suchmaschinen', function () {
		$frei = get_option('blog_public') && !(get_option('bsv_zugang_aktiv') && get_option('bsv_zugang_passwort'));
		echo '<p>' . ($frei ? 'Die Website ist für Suchmaschinen freigegeben.' : 'Die Website ist für Suchmaschinen noch gesperrt.') . ' Sitemap zum Einreichen: <code>' . esc_html(home_url('/wp-sitemap.xml')) . '</code></p>';
		echo '<p>Für die Bestätigung als Inhaber das Meta-Tag (oder nur den Code daraus) hier einfügen und speichern.</p>';
	}, 'reading');
	add_settings_field('bsv_gsc', 'Google Search Console', function () {
		echo '<input type="text" name="bsv_gsc" value="' . esc_attr(get_option('bsv_gsc', '')) . '" class="regular-text" placeholder="&lt;meta name=&quot;google-site-verification&quot; content=&quot;…&quot;&gt;"><p class="description">Methode „HTML-Tag“ in der Search Console.</p>';
	}, 'reading', 'bsv_suche');
	add_settings_field('bsv_bing', 'Bing Webmaster Tools', function () {
		echo '<input type="text" name="bsv_bing" value="' . esc_attr(get_option('bsv_bing', '')) . '" class="regular-text" placeholder="&lt;meta name=&quot;msvalidate.01&quot; content=&quot;…&quot;&gt;"><p class="description">Nur nötig, wenn Sie die Website nicht einfach aus der Search Console übernehmen.</p>';
	}, 'reading', 'bsv_suche');
});
add_action('update_option_bsv_gsc', function () { if (function_exists('wp_cache_clear_cache')) wp_cache_clear_cache(); });
add_action('update_option_bsv_bing', function () { if (function_exists('wp_cache_clear_cache')) wp_cache_clear_cache(); });

/* IndexNow: neue und geänderte Seiten sofort an Bing (und damit an Suchdienste wie DuckDuckGo, Ecosia oder Copilot) melden */
function bsv_indexnow_key() {
	$k = (string) get_option('bsv_indexnow_key', '');
	if (!preg_match('/^[a-f0-9]{32}$/', $k)) { $k = bin2hex(random_bytes(16)); update_option('bsv_indexnow_key', $k, true); }
	return $k;
}
function bsv_oeffentlich() {
	return get_option('blog_public') && !(get_option('bsv_zugang_aktiv') && get_option('bsv_zugang_passwort'));
}
add_action('init', function () {   // Schlüsseldatei /<schlüssel>.txt
	$pfad = trim((string) parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '', PHP_URL_PATH), '/');
	if (!preg_match('/^([a-f0-9]{32})\.txt$/', $pfad, $m) || $m[1] !== get_option('bsv_indexnow_key')) return;
	header('Content-Type: text/plain; charset=utf-8');
	echo $m[1];
	exit;
}, 1);
function bsv_indexnow(array $urls, $warten = false) {
	$urls = array_values(array_unique(array_filter($urls)));
	if (!$urls || !bsv_oeffentlich() || wp_parse_url(home_url('/'), PHP_URL_SCHEME) !== 'https') return null;
	$key = bsv_indexnow_key();
	$res = wp_remote_post('https://api.indexnow.org/indexnow', [
		'timeout' => $warten ? 15 : 3, 'blocking' => $warten,
		'headers' => ['Content-Type' => 'application/json; charset=utf-8'],
		'body' => wp_json_encode(['host' => wp_parse_url(home_url('/'), PHP_URL_HOST), 'key' => $key, 'keyLocation' => home_url('/' . $key . '.txt'), 'urlList' => $urls]),
	]);
	return is_wp_error($res) ? $res->get_error_message() : wp_remote_retrieve_response_code($res);
}
add_action('transition_post_status', function ($neu, $alt, $post) {
	if ($neu !== 'publish' || $post->post_type !== 'page') return;
	$GLOBALS['bsv_indexnow_liste'][] = get_permalink($post);
}, 10, 3);
add_action('shutdown', function () {
	if (!empty($GLOBALS['bsv_indexnow_liste'])) bsv_indexnow($GLOBALS['bsv_indexnow_liste']);
});

/* Freigabe für Suchmaschinen (Website öffentlich): Zugangsschutz aus, Indexierung erlauben, alle Seiten melden */
function bsv_alle_urls() {
	$weg = [];
	foreach (bsv_noindex_slugs() as $s) { $p = get_page_by_path($s); if ($p) $weg[] = $p->ID; }
	$ids = get_posts(['post_type' => 'page', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids', 'post__not_in' => $weg, 'orderby' => 'menu_order title', 'order' => 'ASC']);
	return array_map('get_permalink', $ids);
}
function bsv_freigabe_status() {
	return ['oeffentlich' => (bool) bsv_oeffentlich(), 'suchmaschinen' => (bool) get_option('blog_public'), 'zugangsschutz' => (bool) (get_option('bsv_zugang_aktiv') && get_option('bsv_zugang_passwort')),
		'sitemap' => home_url('/wp-sitemap.xml'), 'seiten' => count(bsv_alle_urls()), 'indexnow' => get_option('bsv_indexnow_key') ? home_url('/' . get_option('bsv_indexnow_key') . '.txt') : null];
}
add_action('rest_api_init', function () {
	$admin = function () { return current_user_can('manage_options'); };
	register_rest_route('bsv/v1', '/freigabe', [
		['methods' => 'GET', 'permission_callback' => $admin, 'callback' => 'bsv_freigabe_status'],
		['methods' => 'POST', 'permission_callback' => $admin, 'callback' => function () {
			update_option('blog_public', 1);
			update_option('bsv_freigegeben', 1);
			update_option('bsv_zugang_aktiv', false);
			bsv_indexnow_key();
			if (function_exists('wp_cache_clear_cache')) wp_cache_clear_cache();
			return array_merge(bsv_freigabe_status(), ['indexnow_antwort' => bsv_indexnow(bsv_alle_urls(), true)]);
		}],
	]);
});

/* ---------- Entfernte Seiten dauerhaft weiterleiten (Lesezeichen, alte Suchergebnisse) ---------- */
add_action('template_redirect', function () {
	$weg = ['schadens-check' => '/leistungen/gebaeudeschaeden/'];
	$pfad = trim((string) parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '', PHP_URL_PATH), '/');
	if (isset($weg[$pfad])) { wp_safe_redirect(home_url($weg[$pfad]), 301); exit; }
}, 1);

/* ---------- Fotos austauschen: Menü „Fotos“ und Knopf „Fotos ändern“ in der oberen Leiste ----------
   Die Plätze (welches Foto wo erscheint) stehen in inc/fotos.json. Ausgetauschte Fotos werden als
   Mediathek-IDs in der Option bsv_fotos gespeichert und überstehen Theme-Updates. */
function bsv_fotos_slots() {
	static $s = null;
	if ($s === null) {
		$f = __DIR__ . '/inc/fotos.json';
		$s = file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : [];
	}
	return $s;
}
function bsv_fotos_ids() {
	$ids = get_option('bsv_fotos', []);
	return is_array($ids) ? $ids : [];
}
function bsv_fotos_overrides() {
	static $out = null;
	if ($out !== null) return $out;
	$out = [];
	$ids = bsv_fotos_ids();
	foreach (bsv_fotos_slots() as $k => $slot) {
		if (empty($ids[$k])) continue;
		$id = (int) $ids[$k];
		$img = wp_get_attachment_image_src($id, $k === 'hero' ? '2048x2048' : '1536x1536');
		if (!$img) continue;
		$alt = trim((string) get_post_meta($id, '_wp_attachment_image_alt', true));
		$out[$k] = ['src' => $img[0], 'alt' => $alt, 'ar' => ($img[1] && $img[2]) ? $img[1] . ' / ' . $img[2] : ''];
	}
	return $out;
}
add_action('wp_enqueue_scripts', function () {
	$o = bsv_fotos_overrides();
	if ($o) wp_add_inline_script('bsv', 'window.BSV=window.BSV||{};BSV.fotos=' . wp_json_encode($o) . ';', 'before');
}, 21);
/* Vorladen des Startbilds: ausgetauschtes Bild statt des mitgelieferten */
add_action('wp_head', function () {
	$o = bsv_fotos_overrides();
	if (bsv_route_key() === 'start' && !empty($o['hero'])) echo '<link rel="preload" as="image" href="' . esc_url($o['hero']['src']) . '" fetchpriority="high">' . "\n";
}, 2);

/* Seite „Fotos“ (im Menü „Website“, siehe texte.php) braucht die Mediathek */
add_action('admin_enqueue_scripts', function () {
	if (isset($_GET['page']) && $_GET['page'] === 'bsv-fotos') wp_enqueue_media();
});
function bsv_fotos_seite() {
	if (!current_user_can('edit_pages')) return;
	$slots = bsv_fotos_slots();
	$gespeichert = false;
	if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bsv_fotos'])) {
		check_admin_referer('bsv_fotos');
		$neu = array_intersect_key(bsv_fotos_ids(), $slots);
		foreach ((array) wp_unslash($_POST['bsv_fotos']) as $k => $id) {
			$k = sanitize_key($k);
			if (!isset($slots[$k])) continue;
			$id = absint($id);
			if ($id && wp_attachment_is_image($id)) $neu[$k] = $id; else unset($neu[$k]);
		}
		update_option('bsv_fotos', $neu, true);
		if (function_exists('wp_cache_clear_cache')) wp_cache_clear_cache();
		$gespeichert = true;
	}
	$ids = bsv_fotos_ids();
	$seite = isset($_GET['seite']) ? sanitize_key(wp_unslash($_GET['seite'])) : '';
	$zeige = $slots;
	$seitenname = '';
	if ($seite) {
		$zeige = array_filter($slots, function ($s) use ($seite) {
			foreach ($s['pages'] as $p) if ($p[0] === $seite) return true;
			return !empty($s['all']);
		});
		foreach ($slots as $s) foreach ($s['pages'] as $p) if ($p[0] === $seite) $seitenname = $p[1];
	}
	?>
	<div class="wrap bsv-fotos">
		<h1>Fotos der Website<?php if ($seitenname) echo ': ' . esc_html($seitenname); ?></h1>
		<?php if ($gespeichert) echo '<div class="notice notice-success is-dismissible"><p>Gespeichert. Die Fotos sind jetzt online.</p></div>'; ?>
		<p class="bsv-intro">Klicken Sie bei einem Foto auf <b>Foto ersetzen</b>, wählen Sie ein Bild aus der Mediathek oder laden Sie ein neues hoch, und speichern Sie danach. <b>Original</b> stellt das ursprüngliche Foto wieder her.<br>Tragen Sie in der Mediathek beim Bild einen <b>Alternativtext</b> ein (was auf dem Foto zu sehen ist). Das hilft blinden Besuchern und bei Google.</p>
		<?php if ($seite) echo '<p><a href="' . esc_url(admin_url('admin.php?page=bsv-fotos')) . '">Alle Fotos der Website anzeigen</a></p>'; ?>
		<form method="post">
			<?php wp_nonce_field('bsv_fotos'); ?>
			<div class="bsv-grid">
			<?php foreach ($zeige as $k => $s):
				$id = isset($ids[$k]) ? (int) $ids[$k] : 0;
				$neu = $id ? wp_get_attachment_image_url($id, 'medium_large') : '';
				$orig = home_url($s['src']);
				?>
				<div class="bsv-card<?php echo $id ? ' is-eigen' : ''; ?>" data-orig="<?php echo esc_url($orig); ?>">
					<div class="bsv-thumb<?php echo $s['alpha'] ? ' is-frei' : ''; ?>"><img src="<?php echo esc_url($neu ?: $orig); ?>" alt=""></div>
					<div class="bsv-body">
						<b><?php echo esc_html($s['label']); ?></b>
						<span class="bsv-wo"><?php
							if (!empty($s['all'])) echo 'Auf fast allen Seiten';
							else echo implode(', ', array_map(function ($p) { return '<a href="' . esc_url(home_url($p[2])) . '" target="_blank">' . esc_html($p[1]) . '</a>'; }, $s['pages']));
						?></span>
						<?php if ($s['hint']) echo '<span class="bsv-hint">' . esc_html($s['hint']) . '</span>'; ?>
						<span class="bsv-hint">Bisher: <?php echo (int) $s['w']; ?> × <?php echo (int) $s['h']; ?> Pixel</span>
						<span class="bsv-status"><?php echo $id ? 'Eigenes Foto' : 'Original'; ?></span>
						<input type="hidden" name="bsv_fotos[<?php echo esc_attr($k); ?>]" value="<?php echo $id ?: ''; ?>">
						<div class="bsv-btns">
							<button type="button" class="button button-primary bsv-pick" data-titel="<?php echo esc_attr($s['label']); ?>">Foto ersetzen</button>
							<button type="button" class="button bsv-reset"<?php echo $id ? '' : ' disabled'; ?>>Original</button>
						</div>
					</div>
				</div>
			<?php endforeach; ?>
			</div>
			<p class="bsv-save"><button type="submit" class="button button-primary button-hero">Änderungen speichern</button> <span class="bsv-dirty" hidden>Noch nicht gespeichert</span></p>
		</form>
	</div>
	<style>
		.bsv-fotos .bsv-intro { max-width: 760px; font-size: 14px; }
		.bsv-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 18px; margin-top: 16px; }
		.bsv-card { background: #fff; border: 1px solid #dcdcde; border-radius: 6px; overflow: hidden; display: flex; flex-direction: column; }
		.bsv-card.is-eigen { border-color: #2271b1; box-shadow: 0 0 0 1px #2271b1; }
		.bsv-card.is-dirty { border-color: #dba617; box-shadow: 0 0 0 1px #dba617; }
		.bsv-thumb { aspect-ratio: 4 / 3; background: #f0f0f1; position: relative; overflow: hidden; }
		.bsv-thumb.is-frei { background: #0f1d2e; }
		.bsv-thumb img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: contain; display: block; }
		.bsv-body { padding: 12px 14px 14px; display: grid; gap: 6px; flex: 1; align-content: start; }
		.bsv-body b { font-size: 14px; }
		.bsv-wo { color: #50575e; }
		.bsv-hint { color: #646970; font-size: 12px; }
		.bsv-status { font-size: 12px; font-weight: 600; color: #2271b1; }
		.bsv-btns { display: flex; gap: 8px; margin-top: 6px; }
		.bsv-save { position: sticky; bottom: 0; background: #f0f0f1; padding: 14px 0; margin: 18px 0 0; display: flex; align-items: center; gap: 12px; }
		.bsv-dirty { color: #996800; font-weight: 600; }
	</style>
	<script>
	(function () {
		var dirty = document.querySelector('.bsv-dirty');
		function mark(card, id, url, eigen) {
			card.querySelector('input').value = id;
			card.querySelector('.bsv-thumb img').src = url;
			card.querySelector('.bsv-status').textContent = eigen ? 'Eigenes Foto (noch speichern)' : 'Original (noch speichern)';
			card.querySelector('.bsv-reset').disabled = !eigen;
			card.classList.add('is-dirty'); dirty.hidden = false;
		}
		document.querySelectorAll('.bsv-card').forEach(function (card) {
			card.querySelector('.bsv-pick').addEventListener('click', function () {
				var frame = wp.media({ title: 'Foto wählen: ' + this.dataset.titel, button: { text: 'Dieses Foto verwenden' }, library: { type: 'image' }, multiple: false });
				frame.on('select', function () {
					var a = frame.state().get('selection').first().toJSON();
					var url = (a.sizes && (a.sizes.medium_large || a.sizes.large || a.sizes.medium) || a).url;
					mark(card, a.id, url, true);
				});
				frame.open();
			});
			card.querySelector('.bsv-reset').addEventListener('click', function () { mark(card, '', card.dataset.orig, false); });
		});
		window.addEventListener('beforeunload', function (e) { if (!dirty.hidden && !document.querySelector('form').dataset.sending) { e.preventDefault(); e.returnValue = ''; } });
		document.querySelector('.bsv-fotos form').addEventListener('submit', function () { this.dataset.sending = '1'; });
	})();
	</script>
	<?php
}

/* Hinweis im Seiten-Editor (nur über &bsv-html=1 erreichbar): besser direkt auf der Website bearbeiten */
add_action('enqueue_block_editor_assets', function () {
	$post = get_post();
	if (!$post || $post->post_type !== 'page' || !preg_match('/<!-- bsv:seo ([A-Za-z0-9+\/=]+) -->/', $post->post_content, $m)) return;
	$d = json_decode(base64_decode($m[1]), true);
	$k = is_array($d) && !empty($d['key']) ? $d['key'] : '';
	wp_register_script('bsv-quelltext', false, ['wp-data', 'wp-notices', 'wp-dom-ready'], BSV_VERSION, true);
	wp_enqueue_script('bsv-quelltext');
	wp_add_inline_script('bsv-quelltext', 'wp.domReady(function(){wp.data.dispatch("core/notices").createWarningNotice(' . wp_json_encode('Dies ist der Quelltext der Seite. Änderungen hier werden beim nächsten Website-Update überschrieben. Texte und Fotos ändern Sie dauerhaft direkt auf der Website.') . ',{isDismissible:false,actions:[{label:"Direkt auf der Website bearbeiten",url:' . wp_json_encode(add_query_arg('bsv-bearbeiten', '1', get_permalink($post))) . '}]});});');
});

/* Website selbst bearbeiten (Texte und Fotos direkt auf der Seite) */
require __DIR__ . '/texte.php';

/* Diagnose der Server-Auslastung (nur Administratoren, nur lesend) */
require __DIR__ . '/diagnose.php';
