<?php
/**
 * BSV Niewerth – Website selbst bearbeiten
 *
 * Texte und Fotos werden direkt auf der Website geändert („Seite bearbeiten“ in der oberen Leiste).
 * Beim Theme-Bau bekommt jedes Textelement den Schlüssel data-t="STELLE~TEXT":
 *   STELLE gilt nur für genau diese Stelle, TEXT für alle Stellen mit genau diesem Inhalt.
 * Geänderte Texte stehen in der Option bsv_texte und werden beim Ausliefern eingesetzt (auch für Google sichtbar).
 * Theme-Updates und neue Seiteninhalte überschreiben sie nicht. Ausgetauschte Fotos stehen in bsv_fotos.
 */
defined('ABSPATH') || exit;

function bsv_texte() {
	$t = get_option('bsv_texte', []);
	return is_array($t) ? $t : [];
}
/* Eine Fassung: Text (h), neue Absätze dahinter (n), ausgeblendet (aus). null = Original */
function bsv_fassung($v) {
	if ($v === null || $v === false) return null;
	if (is_string($v)) return ['h' => $v, 'n' => [], 'aus' => false];
	if (!is_array($v)) return null;
	return ['h' => isset($v['h']) ? (string) $v['h'] : '', 'n' => array_values(array_filter(isset($v['n']) ? (array) $v['n'] : [], 'is_string')), 'aus' => !empty($v['aus'])];
}
function bsv_eintrag($f) {
	return ['h' => $f['h']] + ($f['n'] ? ['n' => $f['n']] : []) + ($f['aus'] ? ['aus' => true] : []);
}
function bsv_tnorm($h) {
	return trim(preg_replace('/[ \t\n\r\f]+/', ' ', str_replace(["\u{00AD}", '&shy;'], '', (string) $h)), " \t\n\r\f");
}
/* Schlüssel für Texte, die erst beim Ausliefern feststehen (Kontaktbereich unten, je nach Seite):
   gilt überall, wo genau dieser Text im Kontaktbereich steht */
function bsv_tkey($html) {
	$g = substr(sha1(bsv_tnorm($html)), 0, 10);
	return $g . '~' . $g;
}
/* Welche Schlüssel es gibt und wie oft ein Text vorkommt (erzeugt beim Theme-Bau) */
function bsv_texte_info() {
	static $i = null;
	if ($i === null) {
		$f = __DIR__ . '/inc/texte.json';
		$i = file_exists($f) ? (json_decode(file_get_contents($f), true) ?: []) : [];
		$i += ['g' => [], 'gall' => [], 'keys' => []];
	}
	return $i;
}
/* Alle Kennungen, die es auf der Website gibt (Stellen und Texte) */
function bsv_texte_bekannt() {
	static $b = null;
	if ($b !== null) return $b;
	$i = bsv_texte_info();
	$b = array_flip($i['gall']);
	foreach ($i['keys'] as $ks) foreach ((array) $ks as $pk) $b[$pk] = 1;
	return $b;
}
/* Einmalig aufräumen: Einträge ohne gültige Kennung und ohne ursprünglichen Text
   (können nicht aus dem Bearbeiten-Modus stammen) aus Texten und Verlauf entfernen */
add_action('init', function () {
	if ((int) get_option('bsv_texte_pflege', 0) >= 1) return;
	$b = bsv_texte_bekannt();
	if (!$b) return;
	$t = bsv_texte();
	$weg = [];
	foreach ($t as $k => $e) if (!isset($b[$k]) && (!isset($e['o']) || trim((string) $e['o']) === '')) $weg[$k] = 1;
	if ($weg) {
		update_option('bsv_texte', array_diff_key($t, $weg), true);
		$log = get_option('bsv_texte_verlauf', []);
		if (is_array($log)) update_option('bsv_texte_verlauf', array_values(array_filter($log, function ($e) use ($weg) { return !isset($e['k']) || !isset($weg[$e['k']]); })), false);
	}
	update_option('bsv_texte_pflege', 1, false);
});
function bsv_darf_bearbeiten() {
	return is_user_logged_in() && current_user_can('edit_pages');
}
function bsv_bearbeiten_aktiv() {
	static $a = null;
	if ($a === null) {
		$a = !is_admin() && bsv_darf_bearbeiten()
			&& (isset($_GET['bsv-bearbeiten']) ? $_GET['bsv-bearbeiten'] !== '0' : !empty($_COOKIE['bsv_bearbeiten']));
	}
	return $a;
}
function bsv_ist_eigene_seite($id) {
	$p = get_post($id);
	return $p && $p->post_type === 'page' && strpos($p->post_content, '<!-- bsv:seo ') !== false;
}

/* ---------- Ausliefern: geänderte Texte einsetzen ---------- */
add_action('template_redirect', function () {
	if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST) || is_feed() || is_robots() || is_trackback()) return;
	if (isset($_GET['bsv-bearbeiten']) && bsv_darf_bearbeiten()) {
		// Bearbeiten-Modus ein- oder ausschalten (gilt bis zum Schließen des Browsers), dann saubere Adresse
		$an = $_GET['bsv-bearbeiten'] !== '0';
		setcookie('bsv_bearbeiten', $an ? '1' : '', ['expires' => $an ? 0 : time() - 3600, 'path' => COOKIEPATH ?: '/', 'domain' => COOKIE_DOMAIN, 'secure' => is_ssl(), 'httponly' => false, 'samesite' => 'Lax']);
		wp_safe_redirect(remove_query_arg('bsv-bearbeiten'));
		exit;
	}
	if (bsv_bearbeiten_aktiv()) {
		if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
		nocache_headers();
	}
	ob_start('bsv_texte_einsetzen');
}, 5);

function bsv_texte_einsetzen($html) {
	$t = bsv_texte();
	$edit = bsv_bearbeiten_aktiv();
	if ((!$t && !$edit) || strpos($html, ' data-t="') === false) return $html;
	if (!preg_match_all('/<([a-z][a-z0-9]*) data-t="([0-9a-f]{10})~([0-9a-f]{10})"/', $html, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) return $html;
	$orig = [];
	for ($i = count($m) - 1; $i >= 0; $i--) {   // von hinten, damit die Positionen stimmen
		$tag = $m[$i][1][0];
		$p = $m[$i][2][0];
		$g = $m[$i][3][0];
		$k = isset($t[$p]) ? $p : (isset($t[$g]) ? $g : '');
		if ($k === '') continue;
		$r = bsv_element_bereich($html, $tag, $m[$i][0][1]);
		if (!$r) continue;
		if ($edit) $orig[$p . '~' . $g] = ['k' => $k === $p ? 'p' : 'g', 'o' => substr($html, $r[0], $r[1] - $r[0])];
		$f = bsv_fassung($t[$k]);
		$a = $m[$i][0][1];
		$auf = substr($html, $a, $r[0] - $a);   // öffnendes Tag
		if ($f['aus'] && !$edit) { $html = substr_replace($html, '', $a, $r[2] - $a); continue; }   // ausgeblendet
		if ($f['aus']) $auf = preg_replace('/^(<[a-z0-9]+ data-t="[^"]*")/', '$1 data-aus="1"', $auf);
		// neue Absätze bzw. Listenpunkte direkt dahinter, gleiche Gestaltung wie das Original
		$cls = preg_match('/\sclass="([^"]*)"/', $auf, $c) ? ' class="' . $c[1] . '"' : '';
		$dazu = '';
		foreach ($f['n'] as $x) $dazu .= '<' . $tag . $cls . ($edit ? ' data-tn="' . $p . '~' . $g . '"' . ($f['aus'] ? ' data-aus="1"' : '') : '') . '>' . $x . '</' . $tag . '>';
		$html = substr_replace($html, $auf . $f['h'] . '</' . $tag . '>' . $dazu, $a, $r[2] - $a);
	}
	if ($edit) {
		$html = str_replace('<script type="application/json" id="bsve-orig">{}</script>',
			'<script type="application/json" id="bsve-orig">' . wp_json_encode($orig ? $orig : new stdClass(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>', $html);
	}
	return $html;
}
/* Innenbereich [Anfang, Ende] des Elements, dessen Start-Tag bei $pos beginnt (gleichnamige Elemente darin werden mitgezählt) */
function bsv_element_bereich($html, $tag, $pos) {
	$n = strlen($html);
	$q = '';
	for ($i = $pos + 1 + strlen($tag); $i < $n; $i++) {
		$c = $html[$i];
		if ($q !== '') { if ($c === $q) $q = ''; }
		elseif ($c === '"' || $c === "'") $q = $c;
		elseif ($c === '>') break;
	}
	if ($i >= $n) return null;
	$start = $i + 1;
	$depth = 1;
	$off = $start;
	$re = '/<(\/?)' . preg_quote($tag, '/') . '(?=[\s>\/])[^>]*>/i';
	while (preg_match($re, $html, $mm, PREG_OFFSET_CAPTURE, $off)) {
		if ($mm[1][0] === '/') {
			if (--$depth === 0) return [$start, $mm[0][1], $mm[0][1] + strlen($mm[0][0])];
		} elseif (substr($mm[0][0], -2) !== '/>') {
			$depth++;
		}
		$off = $mm[0][1] + strlen($mm[0][0]);
	}
	return null;
}

/* ---------- Bearbeiten-Modus im Browser ---------- */
add_action('wp_enqueue_scripts', function () {
	if (!bsv_bearbeiten_aktiv()) return;
	wp_enqueue_media();
	$u = get_template_directory_uri();
	wp_enqueue_style('bsv-editor', $u . '/editor.css', [], BSV_VERSION);
	wp_enqueue_script('bsv-editor', $u . '/editor.js', ['bsv'], BSV_VERSION, true);
	wp_add_inline_script('bsv-editor', 'window.BSVE=' . wp_json_encode(bsv_editor_daten(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ';', 'before');
}, 30);
add_action('wp_footer', function () {
	if (bsv_bearbeiten_aktiv()) echo '<script type="application/json" id="bsve-orig">{}</script>' . "\n";
}, 1);
function bsv_editor_daten() {
	$ids = bsv_fotos_ids();
	$fotos = [];
	foreach (bsv_fotos_slots() as $s => $x) {
		$fotos[$s] = ['l' => $x['label'], 'h' => $x['hint'], 'frei' => !empty($x['alpha']), 'ar' => !empty($x['ar']), 'eigen' => !empty($ids[$s]), 'o' => home_url($x['src'])];
	}
	return [
		'rest' => rest_url('bsv/v1/bearbeiten'),
		'nonce' => wp_create_nonce('wp_rest'),
		'route' => bsv_route_key() ?: '',
		'g' => bsv_texte_info()['g'],
		'fotos' => $fotos,
		'ende' => add_query_arg('bsv-bearbeiten', '0'),
		'uebersicht' => admin_url('admin.php?page=bsv-website'),
		'seiten' => bsv_link_seiten(),
	];
}
/* Veröffentlichte Seiten für „Link einfügen“, nach Bereichen */
function bsv_link_seiten() {
	$o = [];
	foreach (bsv_seiten_gruppen() as $gruppe => $liste) {
		foreach ($liste as $x) {
			if ($x[1]['status'] !== 'publish') continue;
			$o[] = ['g' => $gruppe, 't' => $x[1]['titel'], 'u' => wp_make_link_relative($x[1]['url'])];
		}
	}
	return $o;
}

/* ---------- Speichern ---------- */
add_action('rest_api_init', function () {
	register_rest_route('bsv/v1', '/bearbeiten', [
		'methods' => 'POST',
		'permission_callback' => function () { return current_user_can('edit_pages'); },
		'callback' => 'bsv_bearbeiten_speichern',
	]);
	register_rest_route('bsv/v1', '/texte', [
		'methods' => 'GET',
		'permission_callback' => function () { return current_user_can('edit_pages'); },
		'callback' => function () {
			return ['texte' => bsv_texte(), 'verlauf' => get_option('bsv_texte_verlauf', []), 'fotos' => bsv_fotos_ids()];
		},
	]);
});
function bsv_texte_erlaubt() {
	$c = ['class' => true];
	$svg = ['class' => true, 'viewbox' => true, 'aria-hidden' => true, 'focusable' => true, 'width' => true, 'height' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true];
	$form = ['d' => true, 'cx' => true, 'cy' => true, 'r' => true, 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'class' => true, 'transform' => true];
	return [
		'a' => ['href' => true, 'target' => true, 'rel' => true, 'class' => true, 'aria-label' => true, 'data-*' => true],
		'b' => $c, 'strong' => $c, 'em' => $c, 'i' => $c, 'small' => $c, 'sup' => [], 'sub' => [], 'br' => [],
		'span' => ['class' => true, 'aria-hidden' => true], 'abbr' => ['title' => true], 'time' => ['datetime' => true],
		'svg' => $svg, 'use' => ['href' => true, 'xlink:href' => true], 'path' => $form, 'circle' => $form, 'rect' => $form, 'g' => $form,
	];
}
function bsv_texte_leer($h) {
	return trim(html_entity_decode(wp_strip_all_tags((string) $h), ENT_QUOTES, 'UTF-8'), " \t\n\r\0\x0B\u{00A0}") === '';
}
function bsv_texte_sauber($h) {
	$h = str_replace(["\u{00AD}", '&shy;', "\u{200B}"], '', (string) $h);
	$h = preg_replace('/<\/?(div|p)\b[^>]*>/i', ' ', $h);
	$h = wp_kses($h, bsv_texte_erlaubt());
	return trim(preg_replace('/(\s*<br\s*\/?>\s*)+$/i', '', $h));
}
function bsv_bearbeiten_speichern(WP_REST_Request $req) {
	$d = $req->get_json_params();
	if (!is_array($d)) $d = [];
	$route = isset($d['route']) ? sanitize_key($d['route']) : '';
	$t = bsv_texte();
	$log = get_option('bsv_texte_verlauf', []);
	if (!is_array($log)) $log = [];
	$u = wp_get_current_user();
	$wer = ($u && $u->exists()) ? ($u->display_name ?: $u->user_login) : '';
	$jetzt = time();

	// erst alles prüfen, dann speichern (nichts halb übernehmen)
	$bekannt = bsv_texte_bekannt();
	$aend = [];
	foreach ((isset($d['texte']) && is_array($d['texte'])) ? $d['texte'] : [] as $e) {
		if (!is_array($e) || !isset($e['k']) || !preg_match('/^[0-9a-f]{10}$/', (string) $e['k'])) continue;
		$k = $e['k'];
		if ($bekannt && !isset($bekannt[$k]) && !isset($t[$k])) continue;   // gibt es auf der Website nicht
		$o = isset($t[$k]['o']) ? $t[$k]['o'] : bsv_texte_sauber(isset($e['o']) ? $e['o'] : '');
		$neu = null;
		if (isset($e['h']) && $e['h'] !== null) {
			$h = bsv_texte_sauber($e['h']);
			if (bsv_texte_leer($h)) return new WP_Error('bsv_leer', 'Ein Text darf nicht ganz leer sein. Bitte schreiben Sie etwas hinein oder stellen Sie das Original wieder her.', ['status' => 400]);
			if (strlen($h) > 12000) return new WP_Error('bsv_lang', 'Ein Text ist zu lang (höchstens etwa 10.000 Zeichen).', ['status' => 400]);
			$nn = [];
			foreach ((isset($e['n']) && is_array($e['n'])) ? array_slice($e['n'], 0, 30) : [] as $x) {
				if (!is_string($x)) continue;
				$x = bsv_texte_sauber($x);
				if (bsv_texte_leer($x)) continue;
				if (strlen($x) > 12000) return new WP_Error('bsv_lang', 'Ein Absatz ist zu lang (höchstens etwa 10.000 Zeichen).', ['status' => 400]);
				$nn[] = $x;
			}
			$neu = ['h' => $h, 'n' => $nn, 'aus' => !empty($e['aus'])];
			if (bsv_tnorm($h) === bsv_tnorm($o) && !$nn && !$neu['aus']) $neu = null;   // wieder wie im Original
		}
		$aend[$k] = [$neu, $o];
	}
	$fotos = (isset($d['fotos']) && is_array($d['fotos'])) ? $d['fotos'] : [];
	$slots = bsv_fotos_slots();
	$ids = bsv_fotos_ids();
	$fneu = [];
	foreach ($fotos as $s => $id) {
		$s = sanitize_key($s);
		if (!isset($slots[$s])) continue;
		$id = absint($id);
		if ($id && !wp_attachment_is_image($id)) return new WP_Error('bsv_foto', 'Das gewählte Foto ist keine Bilddatei.', ['status' => 400]);
		$fneu[$s] = $id;
	}

	$n = 0;
	foreach ($aend as $k => list($neu, $o)) {
		$alt = isset($t[$k]) ? bsv_fassung($t[$k]) : null;
		if ($neu == $alt) continue;
		if ($neu === null) unset($t[$k]);
		else $t[$k] = bsv_eintrag($neu) + ['o' => $o, 'r' => $route, 'z' => $jetzt, 'u' => $wer];
		$log[] = ['z' => $jetzt, 'u' => $wer, 'k' => $k, 'r' => $route, 'alt' => $alt, 'neu' => $neu, 'o' => $o];
		$n++;
	}
	foreach ($fneu as $s => $id) {
		$alt = isset($ids[$s]) ? (int) $ids[$s] : 0;
		if ($id === $alt) continue;
		if ($id) $ids[$s] = $id; else unset($ids[$s]);
		$log[] = ['z' => $jetzt, 'u' => $wer, 'foto' => $s, 'r' => $route, 'alt' => $alt, 'neu' => $id];
		$n++;
	}
	if ($n) {
		update_option('bsv_texte', $t, true);
		update_option('bsv_fotos', $ids, true);
		update_option('bsv_texte_verlauf', array_slice($log, -300), false);
		bsv_cache_leeren();
	}
	return ['ok' => true, 'geaendert' => $n];
}
function bsv_cache_leeren() {
	if (function_exists('wp_cache_clear_cache')) wp_cache_clear_cache();
	do_action('bsv_cache_leeren');
}

/* ---------- Obere Leiste: „Seite bearbeiten“ statt des WordPress-Editors ---------- */
add_action('admin_bar_menu', function ($bar) {
	if (is_admin() || !bsv_darf_bearbeiten() || !bsv_route()) return;
	$bar->remove_node('edit');
	$an = bsv_bearbeiten_aktiv();
	$bar->add_node([
		'id' => 'bsv-bearbeiten',
		'title' => '<span class="ab-icon dashicons dashicons-' . ($an ? 'yes' : 'edit') . '" style="top:2px"></span><span class="ab-label">' . ($an ? 'Bearbeiten beenden' : 'Seite bearbeiten') . '</span>',
		'href' => add_query_arg('bsv-bearbeiten', $an ? '0' : '1'),
		'meta' => ['title' => $an ? 'Bearbeiten-Modus beenden' : 'Texte und Fotos dieser Seite direkt ändern'],
	]);
}, 82);
/* Menü „Website“ auch in der schwarzen Leiste (auf der Website und im Dashboard) */
add_action('admin_bar_menu', function ($bar) {
	if (!bsv_darf_bearbeiten()) return;
	$bar->add_node(['id' => 'bsv-website', 'title' => '<span class="ab-icon dashicons dashicons-admin-site-alt3" style="top:2px"></span><span class="ab-label">Website</span>',
		'href' => admin_url('admin.php?page=bsv-website'), 'meta' => ['title' => 'Alle Seiten, Fotos und geänderte Texte']]);
	$bar->add_node(['parent' => 'bsv-website', 'id' => 'bsv-website-seiten', 'title' => 'Alle Seiten bearbeiten', 'href' => admin_url('admin.php?page=bsv-website')]);
	$bar->add_node(['parent' => 'bsv-website', 'id' => 'bsv-website-fotos', 'title' => 'Fotos austauschen', 'href' => admin_url('admin.php?page=bsv-fotos')]);
	$bar->add_node(['parent' => 'bsv-website', 'id' => 'bsv-website-texte', 'title' => 'Geänderte Texte', 'href' => admin_url('admin.php?page=bsv-texte')]);
}, 83);

/* „Bearbeiten“ in der Seitenliste und im Block-Editor führt zum Bearbeiten-Modus auf der Website.
   Für Fachleute bleibt der Quelltext über &bsv-html=1 erreichbar. */
add_filter('get_edit_post_link', function ($link, $id) {
	if (!is_admin() || wp_doing_ajax() || isset($_GET['bsv-html']) || !bsv_ist_eigene_seite($id)) return $link;
	return add_query_arg('bsv-bearbeiten', '1', get_permalink($id));
}, 10, 2);
add_action('load-post.php', function () {
	if (isset($_GET['bsv-html']) || !isset($_GET['post']) || (isset($_GET['action']) && $_GET['action'] !== 'edit') || $_SERVER['REQUEST_METHOD'] !== 'GET') return;
	$id = (int) $_GET['post'];
	if (!$id || !bsv_ist_eigene_seite($id) || !current_user_can('edit_post', $id)) return;
	wp_safe_redirect(add_query_arg('bsv-bearbeiten', '1', get_permalink($id)));
	exit;
});

/* ---------- Menü „Website“ im Dashboard ---------- */
add_action('admin_menu', function () {
	add_menu_page('Website bearbeiten', 'Website', 'edit_pages', 'bsv-website', 'bsv_website_seite', 'dashicons-edit-page', 3);
	add_submenu_page('bsv-website', 'Website bearbeiten', 'Seiten bearbeiten', 'edit_pages', 'bsv-website', 'bsv_website_seite');
	add_submenu_page('bsv-website', 'Fotos der Website', 'Fotos', 'edit_pages', 'bsv-fotos', 'bsv_fotos_seite');
	add_submenu_page('bsv-website', 'Geänderte Texte', 'Geänderte Texte', 'edit_pages', 'bsv-texte', 'bsv_texte_seite');
});

/* Alle Seiten der Website mit Bereich, Titel und Links */
function bsv_eigene_seiten() {
	static $s = null;
	if ($s !== null) return $s;
	$s = [];
	// Hauptseiten heißen in WordPress wie ihre Überschrift; hier bekommen sie kurze, eindeutige Namen
	$namen = ['start' => 'Startseite', 'leistungen' => 'Leistungen (Übersicht)', 'ueber-mich' => 'Über mich', 'kontakt' => 'Kontakt',
		'ratgeber' => 'Ratgeber (Übersicht)', 'checklisten' => 'Checklisten (Übersicht)', 'schadens-check' => 'Schadens-Check',
		'impressum' => 'Impressum', 'datenschutz' => 'Datenschutz'];
	foreach (get_pages(['post_status' => 'publish,draft,private,pending', 'sort_column' => 'menu_order,post_title']) as $p) {
		if (!preg_match('/<!-- bsv:seo ([A-Za-z0-9+\/=]+) -->/', $p->post_content, $x)) continue;
		$d = json_decode(base64_decode($x[1]), true);
		if (!is_array($d) || empty($d['key'])) continue;
		$titel = isset($namen[$d['key']]) ? $namen[$d['key']] : trim(str_replace("\u{00AD}", '', wp_strip_all_tags(get_the_title($p))));
		$s[$d['key']] = ['id' => $p->ID, 'titel' => $titel, 'status' => $p->post_status, 'art' => isset($d['page']) ? $d['page'] : '',
			'url' => get_permalink($p), 'bearbeiten' => add_query_arg('bsv-bearbeiten', '1', get_permalink($p))];
	}
	return $s;
}
function bsv_seiten_gruppen() {
	$haupt = ['start', 'leistungen', 'ueber-mich', 'kontakt', 'ratgeber', 'checklisten', 'schadens-check'];
	$g = ['Hauptseiten' => [], 'Leistungen' => [], 'Regionen' => [], 'Ratgeber-Artikel' => [], 'Checklisten' => [], 'Rechtliches' => [], 'Weitere Seiten' => []];
	foreach (bsv_eigene_seiten() as $k => $p) {
		if (in_array($k, $haupt, true)) $g['Hauptseiten'][array_search($k, $haupt, true)] = [$k, $p];
		elseif ($p['art'] === 'leistung') $g['Leistungen'][] = [$k, $p];
		elseif (strpos($k, 'bausachverstaendiger-') === 0) $g['Regionen'][] = [$k, $p];
		elseif (strpos($k, 'ratgeber-') === 0) $g['Ratgeber-Artikel'][] = [$k, $p];
		elseif (strpos($k, 'checkliste-') === 0) $g['Checklisten'][] = [$k, $p];
		elseif (in_array($k, ['impressum', 'datenschutz'], true)) $g['Rechtliches'][] = [$k, $p];
		else $g['Weitere Seiten'][] = [$k, $p];
	}
	ksort($g['Hauptseiten']);
	return array_filter($g);
}
function bsv_admin_stil() {
	?>
	<style>
		.bsv-wb { max-width: 1100px; }
		.bsv-wb td .button { white-space: nowrap; }
		.bsv-wb .bsv-lead { font-size: 15px; max-width: 760px; }
		.bsv-steps { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; margin: 18px 0 26px; padding: 0; list-style: none; counter-reset: s; }
		.bsv-steps li { background: #fff; border: 1px solid #dcdcde; border-radius: 6px; padding: 14px 16px 14px 52px; position: relative; margin: 0; font-size: 14px; }
		.bsv-steps li::before { counter-increment: s; content: counter(s); position: absolute; left: 14px; top: 13px; width: 26px; height: 26px; border-radius: 50%; background: #2271b1; color: #fff; font-weight: 700; display: grid; place-items: center; }
		.bsv-steps b { display: block; margin-bottom: 2px; }
		.bsv-gruppe { margin: 22px 0 8px; font-size: 15px; }
		.bsv-seiten { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 10px; }
		.bsv-seite { background: #fff; border: 1px solid #dcdcde; border-radius: 6px; padding: 12px 14px; display: flex; align-items: center; justify-content: space-between; gap: 10px; }
		.bsv-seite span { font-weight: 600; } .bsv-seite small { display: block; color: #996800; font-weight: 400; }
		.bsv-box { background: #fff; border-left: 4px solid #72aee6; padding: 12px 16px; margin: 26px 0 0; max-width: 820px; }
		.bsv-box ul { list-style: disc; padding-left: 18px; }
		.bsv-tab td { vertical-align: top; } .bsv-tab .bsv-alt { color: #646970; }
		.bsv-tab .bsv-weg { color: #996800; font-weight: 600; }
	</style>
	<?php
}
function bsv_website_seite() {
	if (!current_user_can('edit_pages')) return;
	$n = count(bsv_texte());
	bsv_admin_stil();
	?>
	<div class="wrap bsv-wb">
		<h1>Website bearbeiten</h1>
		<p class="bsv-lead">Texte und Fotos ändern Sie direkt auf der Website, so wie Besucher sie sehen. Was Sie speichern, ist sofort online.</p>
		<ol class="bsv-steps">
			<li><b>Seite öffnen</b>Unten eine Seite wählen, oder auf der Website oben in der schwarzen Leiste auf „Seite bearbeiten“ klicken.</li>
			<li><b>Ändern</b>Auf einen Text klicken und tippen. Bei einem Foto auf „Foto austauschen“ klicken.</li>
			<li><b>Speichern</b>Unten in der blauen Leiste auf „Speichern“ klicken. Fertig.</li>
		</ol>
		<?php foreach (bsv_seiten_gruppen() as $name => $liste): ?>
			<h2 class="bsv-gruppe"><?php echo esc_html($name); ?></h2>
			<div class="bsv-seiten">
				<?php foreach ($liste as list($k, $p)): ?>
					<div class="bsv-seite"><span><?php echo esc_html($p['titel']); ?><?php if ($p['status'] !== 'publish') echo '<small>noch nicht veröffentlicht</small>'; ?></span>
						<a class="button button-primary" href="<?php echo esc_url($p['bearbeiten']); ?>">Bearbeiten</a></div>
				<?php endforeach; ?>
			</div>
		<?php endforeach; ?>
		<div class="bsv-box">
			<p><b>Fotos:</b> Alle Fotos auf einen Blick finden Sie unter <a href="<?php echo esc_url(admin_url('admin.php?page=bsv-fotos')); ?>">Website → Fotos</a>.
			<b>Geänderte Texte:</b> <?php echo $n ? (int) $n . ' Text' . ($n === 1 ? '' : 'e') . ' geändert' : 'noch keine'; ?> – Übersicht und Original wiederherstellen unter <a href="<?php echo esc_url(admin_url('admin.php?page=bsv-texte')); ?>">Website → Geänderte Texte</a>.</p>
			<p><b>Diese Inhalte lassen sich hier nicht ändern:</b></p>
			<ul>
				<li>die Punkte der Checklisten und die PDF-Dateien,</li>
				<li>Schadens-Check, Rechner, Kontaktformular und Menü,</li>
				<li>Telefonnummer und E-Mail-Adresse (stehen auch in Links und bei Google),</li>
				<li>Seitentitel und Beschreibungen für Google.</li>
			</ul>
		</div>
	</div>
	<?php
}
function bsv_texte_seite() {
	if (!current_user_can('edit_pages')) return;
	$t = bsv_texte();
	$log = get_option('bsv_texte_verlauf', []);
	if (!is_array($log)) $log = [];
	$meldung = '';
	if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bsv_aktion'])) {
		check_admin_referer('bsv_texte');
		$u = wp_get_current_user();
		$wer = $u->display_name ?: $u->user_login;
		$k = isset($_POST['bsv_k']) ? sanitize_key(wp_unslash($_POST['bsv_k'])) : '';
		if ($_POST['bsv_aktion'] === 'original' && isset($t[$k])) {
			$log[] = ['z' => time(), 'u' => $wer, 'k' => $k, 'r' => $t[$k]['r'], 'alt' => bsv_fassung($t[$k]), 'neu' => null, 'o' => $t[$k]['o']];
			unset($t[$k]);
			$meldung = 'Das Original ist wiederhergestellt und online.';
		} elseif ($_POST['bsv_aktion'] === 'fassung' && isset($_POST['bsv_i'], $log[(int) $_POST['bsv_i']])) {
			$e = $log[(int) $_POST['bsv_i']];
			if (!empty($e['k'])) {
				$k = $e['k'];
				$alt = isset($t[$k]) ? bsv_fassung($t[$k]) : null;
				$f = bsv_fassung($e['alt']);
				if ($f === null) unset($t[$k]);
				else $t[$k] = bsv_eintrag($f) + ['o' => $e['o'], 'r' => $e['r'], 'z' => time(), 'u' => $wer];
				$log[] = ['z' => time(), 'u' => $wer, 'k' => $k, 'r' => $e['r'], 'alt' => $alt, 'neu' => $f, 'o' => $e['o']];
				$meldung = 'Die frühere Fassung ist wiederhergestellt und online.';
			}
		}
		if ($meldung) {
			update_option('bsv_texte', $t, true);
			update_option('bsv_texte_verlauf', array_slice($log, -300), false);
			bsv_cache_leeren();
		}
	}
	$seiten = bsv_eigene_seiten();
	$info = bsv_texte_info();
	$alle_p = [];
	foreach ($info['keys'] as $bereich => $keys) foreach ($keys as $pk) $alle_p[$pk] = $bereich;
	$gall = array_flip($info['gall']);
	$wo = function ($k, $r) use ($seiten, $alle_p, $info) {
		if (isset($alle_p[$k])) {
			$b = $alle_p[$k];
			if ($b === 'chrome') return 'Unterer Bereich, auf allen Seiten';
			return isset($seiten[$b]) ? '<a href="' . esc_url($seiten[$b]['url']) . '" target="_blank">' . esc_html($seiten[$b]['titel']) . '</a>' : esc_html($b);
		}
		$n = isset($info['g'][$k]) ? $info['g'][$k] : null;
		$ort = isset($seiten[$r]) ? '<br><span class="description">geändert auf der Seite „<a href="' . esc_url($seiten[$r]['url']) . '" target="_blank">' . esc_html($seiten[$r]['titel']) . '</a>“</span>' : '';
		return 'Überall, wo dieser Text steht' . ($n && $n[0] > 1 ? ' (' . (int) $n[0] . ' Stellen)' : '') . $ort;
	};
	$kurz = function ($h, $w = 40) { return esc_html(wp_trim_words(html_entity_decode(wp_strip_all_tags(str_replace(["\u{00AD}", '<br>'], ['', ' '], (string) $h)), ENT_QUOTES, 'UTF-8'), $w, ' …')); };
	$zeige = function ($v) use ($kurz) {
		$f = bsv_fassung($v);
		if ($f === null) return '';
		$s = ($f['aus'] ? '<i class="bsv-weg">Ausgeblendet:</i> ' : '') . $kurz($f['h']);
		foreach ($f['n'] as $x) $s .= '<br><span class="description">+ neuer Absatz:</span> ' . $kurz($x, 25);
		return $s;
	};
	bsv_admin_stil();
	?>
	<div class="wrap bsv-wb">
		<h1>Geänderte Texte</h1>
		<?php if ($meldung) echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($meldung) . '</p></div>'; ?>
		<p class="bsv-lead">Hier sehen Sie alle Texte, die auf der Website geändert wurden. Mit „Original wiederherstellen“ gilt wieder der ursprüngliche Text.</p>
		<?php if (!$t): ?>
			<p><i>Bisher wurden keine Texte geändert.</i></p>
		<?php else: ?>
			<table class="widefat striped bsv-tab">
				<thead><tr><th style="width:18%">Wo</th><th>Vorher</th><th>Jetzt</th><th style="width:14%">Geändert</th><th style="width:150px"></th></tr></thead>
				<tbody>
				<?php uasort($t, function ($a, $b) { return $b['z'] - $a['z']; });
				foreach ($t as $k => $e):
					$sichtbar = isset($alle_p[$k]) || isset($gall[$k]); ?>
					<tr>
						<td><?php echo $wo($k, $e['r']); ?><?php if (!$sichtbar) echo '<br><span class="bsv-weg">Wird nicht mehr angezeigt: Der ursprüngliche Text steht so nicht mehr auf der Seite.</span>'; ?></td>
						<td class="bsv-alt"><?php echo $kurz($e['o']); ?></td>
						<td><?php echo $zeige($e); ?></td>
						<td><?php echo esc_html(wp_date('d.m.Y, H:i', $e['z'])); ?><?php if ($e['u']) echo '<br>' . esc_html($e['u']); ?></td>
						<td><form method="post"><?php wp_nonce_field('bsv_texte'); ?><input type="hidden" name="bsv_aktion" value="original"><input type="hidden" name="bsv_k" value="<?php echo esc_attr($k); ?>">
							<button class="button" onclick="return confirm('Den ursprünglichen Text wiederherstellen?')">Original wiederherstellen</button></form></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<?php if ($log): ?>
			<h2 style="margin-top:32px">Verlauf</h2>
			<p>Die letzten Änderungen, neueste zuerst. „Vorherige Fassung“ macht genau diese Änderung rückgängig.</p>
			<table class="widefat striped bsv-tab">
				<thead><tr><th style="width:14%">Wann</th><th style="width:18%">Wo</th><th>Vorher</th><th>Nachher</th><th style="width:150px"></th></tr></thead>
				<tbody>
				<?php $slots = bsv_fotos_slots();
				for ($i = count($log) - 1, $z = 0; $i >= 0 && $z < 60; $i--, $z++):
					$e = $log[$i]; ?>
					<tr>
						<td><?php echo esc_html(wp_date('d.m.Y, H:i', $e['z'])); ?><?php if (!empty($e['u'])) echo '<br>' . esc_html($e['u']); ?></td>
						<?php if (!empty($e['foto'])): ?>
							<td><?php echo isset($seiten[$e['r']]) ? esc_html($seiten[$e['r']]['titel']) : ''; ?></td>
							<td colspan="2">Foto <?php echo $e['neu'] ? 'ausgetauscht' : 'auf das Original zurückgesetzt'; ?>: <?php echo esc_html(isset($slots[$e['foto']]) ? $slots[$e['foto']]['label'] : $e['foto']); ?></td>
							<td><a class="button" href="<?php echo esc_url(admin_url('admin.php?page=bsv-fotos')); ?>">Zu den Fotos</a></td>
						<?php else: ?>
							<td><?php echo $wo($e['k'], $e['r']); ?></td>
							<td class="bsv-alt"><?php echo $e['alt'] === null ? '<i>Original:</i> ' . $kurz($e['o']) : $zeige($e['alt']); ?></td>
							<td><?php echo $e['neu'] === null ? '<i>Original wiederhergestellt</i>' : $zeige($e['neu']); ?></td>
							<td><form method="post"><?php wp_nonce_field('bsv_texte'); ?><input type="hidden" name="bsv_aktion" value="fassung"><input type="hidden" name="bsv_i" value="<?php echo (int) $i; ?>">
								<button class="button" onclick="return confirm('Die Fassung vor dieser Änderung wiederherstellen?')">Vorherige Fassung</button></form></td>
						<?php endif; ?>
					</tr>
				<?php endfor; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>
	<?php
}
