<?php
/* Prüfstand: liefert das Theme mit nachgebildeten WordPress-Funktionen aus (nur zum Testen, kein WordPress).
   Start: BSV_THEME=<theme-ordner> BSV_PAGES=<wp/pages.json> BSV_OPTS=<optionen.json> php -S localhost:8899 router.php
   /pruef-login meldet als Redakteur an (Cookie), /pruef-logout ab. Optionen landen in BSV_OPTS. */
$THEME = getenv('BSV_THEME');
$PAGES = json_decode(file_get_contents(getenv('BSV_PAGES')), true);
$OPTS_FILE = getenv('BSV_OPTS') ?: sys_get_temp_dir() . '/bsv-pruef-optionen.json';
$OPTS = file_exists($OPTS_FILE) ? (json_decode(file_get_contents($OPTS_FILE), true) ?: []) : [];
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if (strpos($uri, '/wp-content/themes/bsv-niewerth/') === 0) {
	$f = $THEME . substr($uri, strlen('/wp-content/themes/bsv-niewerth'));
	if (is_file($f)) {
		$types = ['css' => 'text/css', 'js' => 'text/javascript', 'webp' => 'image/webp', 'woff2' => 'font/woff2', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'pdf' => 'application/pdf', 'svg' => 'image/svg+xml', 'json' => 'application/json'];
		header('Content-Type: ' . ($types[pathinfo($f, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
		readfile($f); return true;
	}
	http_response_code(404); return true;
}
if ($uri === '/pruef-media.js') {   // nachgebildete Mediathek: wählt sofort das Testbild (window.__pruefBild)
	header('Content-Type: text/javascript');
	echo 'window.wp=window.wp||{};wp.media=function(o){var h={};window.__mediaTitel=o&&o.title;return{on:function(e,f){h[e]=f},open:function(){window.__mediaOffen=(window.__mediaOffen||0)+1;setTimeout(function(){h.select&&h.select()},30)},state:function(){return{get:function(){return{first:function(){return{toJSON:function(){return window.__pruefBild||{id:99,url:"/wp-content/themes/bsv-niewerth/assets/og-image.jpg",width:1200,height:630,subtype:"jpeg",alt:"Testbild",sizes:{}}}}}}}}}}};';
	return true;
}
if ($uri === '/pruef-login' || $uri === '/pruef-logout') {
	setcookie('pruef_admin', $uri === '/pruef-login' ? '1' : '', ['expires' => $uri === '/pruef-login' ? 0 : 1, 'path' => '/']);
	header('Location: /'); http_response_code(302); return true;
}
if ($uri === '/wp-json/bsv/v1/anfrage') {
	header('Content-Type: application/json');
	file_put_contents(sys_get_temp_dir() . '/bsv-anfrage.json', json_encode(['post' => $_POST, 'files' => array_map(function ($f) { return $f['name']; }, $_FILES)]));
	echo '{"ok":true}'; return true;
}
$KEY = null; foreach ($PAGES as $k => $p) if ($p['url'] === $uri) $KEY = $k;
$IS_REST = strpos($uri, '/wp-json/') === 0;
$IS_ADMIN = strpos($uri, '/wp-admin/') === 0;   // /wp-admin/admin.php?page=… zeigt die Admin-Seiten des Themes

/* --- nachgebildete WordPress-Funktionen --- */
define('ABSPATH', '/'); define('MB_IN_BYTES', 1048576); define('HOUR_IN_SECONDS', 3600); define('DAY_IN_SECONDS', 86400);
define('COOKIEPATH', '/'); define('COOKIE_DOMAIN', '');
if ($IS_REST) define('REST_REQUEST', true);
$H = [];
function add_action($h, $f, $p = 10) { global $H; $H[$h][$p][] = $f; }
function add_filter($h, $f, $p = 10) { add_action($h, $f, $p); }
function remove_action() {} function remove_filter() {}
function do_action($h, ...$a) { global $H; if (empty($H[$h])) return; ksort($H[$h]); foreach ($H[$h] as $fs) foreach ($fs as $f) $f(...$a); }
function apply_filters($h, $v, ...$a) { global $H; if (empty($H[$h])) return $v; ksort($H[$h]); foreach ($H[$h] as $fs) foreach ($fs as $f) $v = $f($v, ...$a); return $v; }
function add_theme_support() {} function register_setting() {}
$ROUTES = [];
function register_rest_route($ns, $r, $o) { global $ROUTES; $ROUTES['/' . $ns . $r] = $o; }
function is_front_page() { global $KEY; return $KEY === 'start'; }
function is_page() { global $KEY; return $KEY !== null; }
function is_singular() { return is_page(); }
function is_admin() { global $IS_ADMIN; return $IS_ADMIN; } function wp_doing_ajax() { return false; }
function is_feed() { return false; } function is_robots() { return false; } function is_trackback() { return false; }
function is_search() { return false; } function is_attachment() { return false; } function is_author() { return false; }
function wp_parse_url($u, $c = -1) { return parse_url($u, $c); } function get_page_by_path($s) { return null; }
function get_posts($a = []) { return []; } function wp_get_attachment_url($id) { return ''; }
function get_queried_object() { global $KEY, $PAGES; $u = trim($PAGES[$KEY]['url'], '/'); $parts = explode('/', $u); return (object) ['post_name' => end($parts), 'post_parent' => count($parts) > 1 ? $parts[0] : 0]; }
function get_post_field($f, $id) { global $KEY, $PAGES; if ($f === 'post_content') return $KEY ? $PAGES[$KEY]['content'] : ''; return $id; }
function get_queried_object_id() { return 1; }
function get_post($id = null) { global $KEY, $PAGES; return (object) ['post_content' => $KEY ? $PAGES[$KEY]['content'] : '', 'post_type' => 'page', 'ID' => 1]; }
function have_posts() { static $n = 0; return $n++ === 0; } function the_post() {}
function the_title() { echo 'Titel'; } function the_content() { echo ''; }
function language_attributes() { echo 'lang="de-DE"'; } function bloginfo($k) { echo 'UTF-8'; }
function get_bloginfo() { return 'Bau-Sachverständigenbüro'; }
function get_template_directory_uri() { return 'http://' . $_SERVER['HTTP_HOST'] . '/wp-content/themes/bsv-niewerth'; }
function home_url($p = '/') { return 'http://' . $_SERVER['HTTP_HOST'] . $p; }
function rest_url($p) { return home_url('/wp-json/' . $p); }
function admin_url($p = '') { return home_url('/wp-admin/' . $p); }
function get_permalink($p = null) { global $KEY, $PAGES; if (is_object($p) && isset($p->url)) return home_url($p->url); return home_url($PAGES[$KEY]['url']); }
function get_pages() { global $PAGES; $o = []; $i = 0; foreach ($PAGES as $k => $p) $o[] = (object) ['ID' => ++$i, 'post_title' => $p['title'], 'post_content' => $p['content'], 'post_status' => strpos($k, 'checkliste-') === 0 ? 'draft' : 'publish', 'url' => $p['url']]; return $o; }
function get_the_title($p = null) { return is_object($p) ? $p->post_title : 'Titel'; }
$MENU = [];
function add_menu_page($t, $m, $c, $slug, $cb) { global $MENU; $MENU[$slug] = ['t' => $m, 'cb' => $cb]; }
function add_submenu_page($par, $t, $m, $c, $slug, $cb) { global $MENU; $MENU[$slug] = ['t' => $m, 'cb' => $cb]; }
function wp_nonce_field() { echo '<input type="hidden" name="_wpnonce" value="pruef-nonce">'; } function check_admin_referer() { return true; }
function wp_trim_words($t, $n = 55, $more = '…') { $w = preg_split('/\s+/', trim($t)); return count($w) > $n ? implode(' ', array_slice($w, 0, $n)) . $more : implode(' ', $w); }
function esc_attr($s) { return htmlspecialchars((string) $s, ENT_QUOTES); } function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES); } function esc_url($s) { return $s; }
function wp_strip_all_tags($s) { return trim(strip_tags((string) $s)); } function get_the_excerpt() { return ''; }
function wp_json_encode($v, $f = 0) { return json_encode($v, $f | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); }
function wp_get_document_title() { return apply_filters('pre_get_document_title', 'BSV Niewerth'); }
function sanitize_key($k) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $k)); }
function absint($v) { return abs((int) $v); }
function wp_unslash($v) { return $v; }
function is_ssl() { return false; }
function nocache_headers() { header('Cache-Control: no-cache, must-revalidate, max-age=0'); }
function wp_safe_redirect($u, $s = 302) { header('Location: ' . $u, true, $s); }
function add_query_arg($k, $v, $u = null) { $u = $u === null ? $_SERVER['REQUEST_URI'] : $u; $u = remove_query_arg($k, $u); return $u . (strpos($u, '?') === false ? '?' : '&') . rawurlencode($k) . '=' . rawurlencode($v); }
function remove_query_arg($k, $u = null) { $u = $u === null ? $_SERVER['REQUEST_URI'] : $u; $p = parse_url($u); $q = []; if (!empty($p['query'])) parse_str($p['query'], $q); unset($q[$k]); $base = (isset($p['scheme']) ? $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '') : '') . ($p['path'] ?? '/'); return $base . ($q ? '?' . http_build_query($q) : ''); }
function wp_kses($s, $allowed) { return strip_tags($s, array_map(function ($t) { return '<' . $t . '>'; }, array_keys($allowed))); }
function wp_attachment_is_image($id) { return (int) $id === 99; }
function wp_get_attachment_image_src($id) { return (int) $id === 99 ? [home_url('/wp-content/themes/bsv-niewerth/assets/og-image.jpg'), 1200, 630] : false; }
function wp_get_attachment_image_url($id) { $s = wp_get_attachment_image_src($id); return $s ? $s[0] : false; }
function wp_make_link_relative($u) { return preg_replace("#^https?://[^/]+#", "", $u); }
function get_post_meta() { return 'Testbild'; }
function wp_date($f, $t) { return date($f, $t); }

/* Anmeldung: Cookie pruef_admin; bei REST zusätzlich die Nonce wie in WordPress */
function is_user_logged_in() { global $IS_REST; if (empty($_COOKIE['pruef_admin'])) return false; return !$IS_REST || (($_SERVER['HTTP_X_WP_NONCE'] ?? '') === 'pruef-nonce'); }
function current_user_can() { return is_user_logged_in(); }
function wp_create_nonce() { return 'pruef-nonce'; }
function wp_get_current_user() { return new class { public $display_name = 'André Niewerth'; public $user_login = 'andre'; function exists() { return is_user_logged_in(); } }; }

$ST = []; $SC = []; $INL = [];
function wp_enqueue_style($h, $u, $d = [], $v = '') { global $ST; $ST[$h] = $u . '?ver=' . $v; }
function wp_enqueue_script($h, $u, $d = [], $v = '', $f = false) { global $SC; $SC[$h] = $u . '?ver=' . $v; }
function wp_add_inline_script($h, $c) { global $INL; $INL[$h][] = $c; } function wp_dequeue_style() {}
function wp_enqueue_media() { global $SC; $SC = ['media' => '/pruef-media.js'] + $SC; }
function wp_head() { global $ST; do_action('wp_enqueue_scripts'); echo '<title>' . esc_html(wp_get_document_title()) . "</title>\n"; do_action('wp_head'); foreach ($ST as $u) echo "<link rel='stylesheet' href='$u'>\n"; }
function wp_footer() { global $SC, $INL; do_action('wp_footer'); foreach ($SC as $h => $u) { foreach ($INL[$h] ?? [] as $c) echo "<script>{$c}</script>\n"; echo "<script src='$u'></script>\n"; } }
function body_class() { echo 'class="page"'; } function wp_body_open() {}
function get_header() { global $THEME; include $THEME . '/header.php'; }
function get_footer() { global $THEME; include $THEME . '/footer.php'; }
function get_option($k, $d = false) { global $OPTS; return array_key_exists($k, $OPTS) ? $OPTS[$k] : $d; }
function update_option($k, $v) { global $OPTS, $OPTS_FILE; $OPTS[$k] = $v; file_put_contents($OPTS_FILE, json_encode($OPTS, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); return true; }
function flush_rewrite_rules() {}
function get_transient() { return false; } function set_transient() {}

class WP_Error { public $code, $message, $data; function __construct($c = '', $m = '', $d = []) { $this->code = $c; $this->message = $m; $this->data = $d; } }
class WP_REST_Response { public $data, $status; function __construct($d = null, $s = 200) { $this->data = $d; $this->status = $s; } }
class WP_REST_Request { function get_json_params() { return json_decode(file_get_contents('php://input'), true); } function get_param($k) { $j = $this->get_json_params(); return $j[$k] ?? ($_REQUEST[$k] ?? null); } function get_body_params() { return $_POST; } function get_file_params() { return $_FILES; } }

require $THEME . '/functions.php';
do_action('after_setup_theme'); do_action('init');

if ($IS_REST) {
	do_action('rest_api_init');
	$r = substr($uri, strlen('/wp-json'));
	header('Content-Type: application/json');
	if (!isset($ROUTES[$r])) { http_response_code(404); echo '{"code":"rest_no_route"}'; return true; }
	$o = $ROUTES[$r];
	if ($_SERVER['REQUEST_METHOD'] !== $o['methods']) { http_response_code(405); echo '{}'; return true; }
	if (!call_user_func($o['permission_callback'])) { http_response_code(is_user_logged_in() ? 403 : 401); echo '{"code":"rest_forbidden","message":"Keine Berechtigung."}'; return true; }
	$res = call_user_func($o['callback'], new WP_REST_Request());
	if ($res instanceof WP_Error) { http_response_code($res->data['status'] ?? 500); echo json_encode(['code' => $res->code, 'message' => $res->message], JSON_UNESCAPED_UNICODE); return true; }
	if ($res instanceof WP_REST_Response) { http_response_code($res->status); $res = $res->data; }
	echo json_encode($res, JSON_UNESCAPED_UNICODE);
	return true;
}

if ($IS_ADMIN) {
	if (empty($_COOKIE['pruef_admin'])) { header('Location: /pruef-login'); http_response_code(302); return true; }
	do_action('admin_menu');
	$pg = $_GET['page'] ?? '';
	if (!isset($MENU[$pg])) { http_response_code(404); echo 'Keine Admin-Seite: ' . esc_html($pg); return true; }
	ob_start(); call_user_func($MENU[$pg]['cb']); $body = ob_get_clean();
	foreach (headers_list() as $h) if (stripos($h, 'Location:') === 0) return true;
	echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . esc_html($MENU[$pg]['t']) . '</title>'
		. '<style>body{font:13px/1.5 -apple-system,"Segoe UI",Roboto,sans-serif;background:#f0f0f1;color:#1d2327;margin:0}#adminmenu{position:fixed;left:0;top:0;bottom:0;width:160px;background:#1d2327;padding:12px;box-sizing:border-box}#adminmenu a{display:block;color:#f0f0f1;padding:4px 0}#wpbody{margin-left:160px;padding:10px 20px}.wrap h1{font-size:23px;font-weight:400}h2{font-size:1.3em}.button{display:inline-block;border:1px solid #2271b1;color:#2271b1;background:#f6f7f7;border-radius:3px;padding:0 10px;line-height:2.15;min-height:30px;text-decoration:none;font-size:13px;cursor:pointer;box-sizing:border-box}.button-primary{background:#2271b1;color:#fff}.widefat{border-collapse:collapse;width:100%;background:#fff;border:1px solid #c3c4c7}.widefat td,.widefat th{padding:8px 10px;text-align:left;vertical-align:top}.striped>tbody>:nth-child(odd){background:#f6f7f7}.notice{background:#fff;border-left:4px solid #72aee6;padding:1px 12px;margin:5px 0 15px;box-shadow:0 1px 1px rgba(0,0,0,.04)}.notice-success{border-left-color:#00a32a}.description{color:#646970}a{color:#2271b1}@media(max-width:782px){#adminmenu{display:none}#wpbody{margin:0}}</style>';
	do_action('admin_enqueue_scripts', 'admin.php'); do_action('admin_head');
	foreach ($ST as $u) echo "<link rel='stylesheet' href='$u'>\n";
	echo '</head><body class="wp-admin"><div id="adminmenu">';
	foreach ($MENU as $k => $m) echo '<a href="?page=' . $k . '">' . esc_html($m['t']) . '</a>';
	echo '</div><div id="wpbody">' . $body . '</div>';
	foreach ($SC as $h => $u) { foreach ($INL[$h] ?? [] as $c) echo "<script>{$c}</script>\n"; echo "<script src='$u'></script>\n"; }
	do_action('admin_footer');
	echo '</body></html>';
	return true;
}
do_action('template_redirect');
if (headers_sent() === false && in_array(302, [http_response_code()], true)) return true;
foreach (headers_list() as $h) if (stripos($h, 'Location:') === 0) return true;
if ($KEY === null) { http_response_code(404); include $THEME . '/404.php'; return true; }
include $THEME . ($KEY === 'start' ? '/front-page.php' : '/page.php');
return true;
