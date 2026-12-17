<?php
/* Diagnose der Server-Auslastung (nur für Administratoren, nur lesend):
   GET /wp-json/bsv/v1/diagnose
   Wertet das Zugriffsprotokoll des Webspace zusammengefasst aus (Adressen nur gekürzt, keine einzelnen Zeilen),
   dazu geplante Hintergrundaufgaben und die Einstellungen des Zwischenspeichers. Ändert nichts. */
if (!defined('ABSPATH')) exit;

add_action('rest_api_init', function () {
	register_rest_route('bsv/v1', '/diagnose', [
		'methods' => 'GET',
		'permission_callback' => function () { return current_user_can('manage_options'); },
		'callback' => 'bsv_diagnose',
	]);
});

function bsv_diagnose_logordner() {
	$kandidaten = [];
	$d = rtrim(ABSPATH, '/');
	for ($i = 0; $i < 6 && $d && $d !== '/'; $i++) {
		$kandidaten[] = $d . '/logs';
		$d = dirname($d);
	}
	foreach ($kandidaten as $k) if (@is_dir($k) && @is_readable($k)) return $k;
	return null;
}

function bsv_diagnose_zeilen($datei, $max_bytes) {
	$gz = substr($datei, -3) === '.gz';
	if ($gz) {
		$h = @gzopen($datei, 'rb');
		if (!$h) return [];
		$puffer = '';
		while (!gzeof($h)) {
			$puffer .= gzread($h, 1 << 20);
			if (strlen($puffer) > $max_bytes) $puffer = substr($puffer, -$max_bytes);
		}
		gzclose($h);
	} else {
		$groesse = @filesize($datei);
		$h = @fopen($datei, 'rb');
		if (!$h) return [];
		if ($groesse > $max_bytes) fseek($h, -$max_bytes, SEEK_END);
		$puffer = (string) stream_get_contents($h);
		fclose($h);
	}
	$zeilen = explode("\n", $puffer);
	array_shift($zeilen);   // erste Zeile kann angeschnitten sein
	return $zeilen;
}

function bsv_diagnose(WP_REST_Request $req) {
	$out = [];
	$out['php'] = [
		'version' => PHP_VERSION, 'sapi' => php_sapi_name(),
		'memory_limit' => ini_get('memory_limit'), 'max_execution_time' => ini_get('max_execution_time'),
		'opcache' => function_exists('opcache_get_status') ? (bool) @opcache_get_status(false) : null,
		'last' => function_exists('sys_getloadavg') ? @sys_getloadavg() : null,
		'zeit_server' => gmdate('c'),
	];

	/* Geplante Aufgaben */
	$cron = [];
	foreach ((array) _get_cron_array() as $ts => $hooks) {
		foreach ((array) $hooks as $hook => $eintraege) {
			foreach ((array) $eintraege as $e) {
				$cron[] = ['hook' => $hook, 'faellig_in_s' => (int) $ts - time(), 'intervall' => isset($e['schedule']) ? $e['schedule'] : 'einmalig', 'args' => isset($e['args']) ? $e['args'] : []];
			}
		}
	}
	$out['cron'] = ['deaktiviert' => defined('DISABLE_WP_CRON') && DISABLE_WP_CRON, 'laeuft_gerade' => get_transient('doing_cron') ? 'ja' : 'nein', 'anzahl' => count($cron), 'ueberfaellig' => count(array_filter($cron, function ($c) { return $c['faellig_in_s'] < -300; })), 'aufgaben' => array_slice($cron, 0, 60)];

	/* Zwischenspeicher */
	$g = $GLOBALS;
	$out['cache'] = [];
	foreach (['cache_enabled', 'super_cache_enabled', 'wp_cache_mod_rewrite', 'wp_cache_clear_on_post_edit', 'cache_max_time', 'wp_cache_slash_check', 'wp_cache_preload_on', 'wp_cache_preload_interval', 'cache_schedule_type', 'cache_scheduled_time', 'cache_gc_email_me', 'wp_cache_not_logged_in', 'wp_supercache_cache_list'] as $k) {
		if (array_key_exists($k, $g)) $out['cache'][$k] = $g[$k];
	}
	if (function_exists('get_supercache_dir')) {
		$n = 0; $neu = 0; $alt = PHP_INT_MAX;
		$it = @new RecursiveIteratorIterator(new RecursiveDirectoryIterator(get_supercache_dir(), FilesystemIterator::SKIP_DOTS));
		if ($it) foreach ($it as $f) { if ($f->isFile() && substr($f->getFilename(), -5) === '.html') { $n++; $neu = max($neu, $f->getMTime()); $alt = min($alt, $f->getMTime()); } }
		$out['cache']['dateien'] = $n;
		$out['cache']['juengste'] = $neu ? gmdate('c', $neu) : null;
		$out['cache']['aelteste'] = $alt < PHP_INT_MAX ? gmdate('c', $alt) : null;
	}

	/* Zugriffsprotokoll */
	$ordner = bsv_diagnose_logordner();
	$out['protokoll'] = ['ordner_gefunden' => (bool) $ordner];
	if ($ordner) {
		$dateien = [];
		foreach ((array) @scandir($ordner) as $f) {
			if ($f === '.' || $f === '..') continue;
			$p = $ordner . '/' . $f;
			if (@is_file($p)) $dateien[] = ['name' => $f, 'groesse' => (int) @filesize($p), 'geaendert' => gmdate('c', (int) @filemtime($p))];
		}
		usort($dateien, function ($a, $b) { return strcmp($b['geaendert'], $a['geaendert']); });
		$out['protokoll']['dateien'] = array_slice($dateien, 0, 15);
		$zugriff = null;
		foreach ($dateien as $d) if (stripos($d['name'], 'access') !== false) { $zugriff = $d['name']; break; }
		if ($zugriff) {
			$zeilen = bsv_diagnose_zeilen($ordner . '/' . $zugriff, 8 << 20);
			$minuten = $pfade = $ua = $status = $netze = $arten = [];
			$gelesen = 0; $erste = $letzte = null; $beispiel = null;
			foreach ($zeilen as $z) {
				if (!preg_match('/^(\S+) .*?\[([^\]]+)\] "(\S+) (\S+)[^"]*" (\d{3}) \S+(?: "[^"]*" "([^"]*)")?/', $z, $m)) continue;
				if ($beispiel === null) $beispiel = preg_replace('/^\S+/', '<adresse>', substr($z, 0, 300));
				$gelesen++;
				$t = DateTime::createFromFormat('d/M/Y:H:i:s O', $m[2]);
				$ts = $t ? $t->getTimestamp() : 0;
				if ($ts) { $erste = $erste === null ? $ts : min($erste, $ts); $letzte = max((int) $letzte, $ts); }
				$min = $ts ? gmdate('Y-m-d H:i', $ts) : '?';
				$minuten[$min] = (isset($minuten[$min]) ? $minuten[$min] : 0) + 1;
				$pfad = strtok($m[4], '?');
				$pfade[$m[3] . ' ' . $pfad] = (isset($pfade[$m[3] . ' ' . $pfad]) ? $pfade[$m[3] . ' ' . $pfad] : 0) + 1;
				$u = isset($m[6]) ? substr($m[6], 0, 120) : '-';
				$ua[$u] = (isset($ua[$u]) ? $ua[$u] : 0) + 1;
				$status[$m[5]] = (isset($status[$m[5]]) ? $status[$m[5]] : 0) + 1;
				$ip = $m[1];
				$netz = strpos($ip, ':') !== false ? implode(':', array_slice(explode(':', $ip), 0, 3)) . '::/48' : preg_replace('/\.\d+$/', '.0/24', $ip);
				$netze[$netz] = (isset($netze[$netz]) ? $netze[$netz] : 0) + 1;
				$art = preg_match('#^/wp-content/|^/wp-includes/|\.(css|js|webp|png|jpe?g|svg|woff2?|ico|pdf|txt|xml)$#i', $pfad) ? 'datei'
					: (preg_match('#^/wp-login\.php#', $pfad) ? 'anmeldung' : (preg_match('#^/xmlrpc\.php#', $pfad) ? 'xmlrpc'
					: (preg_match('#^/wp-cron\.php#', $pfad) ? 'cron' : (preg_match('#^/wp-admin/admin-ajax\.php#', $pfad) ? 'ajax'
					: (preg_match('#^/wp-json/#', $pfad) ? 'schnittstelle' : (preg_match('#^/wp-admin#', $pfad) ? 'verwaltung' : 'seite'))))));
				$arten[$art] = (isset($arten[$art]) ? $arten[$art] : 0) + 1;
			}
			arsort($pfade); arsort($ua); arsort($netze); ksort($minuten);
			$out['protokoll'] += [
				'datei' => $zugriff, 'zeilen_ausgewertet' => $gelesen,
				'von' => $erste ? gmdate('c', $erste) : null, 'bis' => $letzte ? gmdate('c', $letzte) : null,
				'beispielzeile' => $beispiel,
				'arten' => $arten, 'status' => $status,
				'pro_minute_letzte_90' => array_slice($minuten, -90, null, true),
				'ziele' => array_slice($pfade, 0, 25, true),
				'programme' => array_slice($ua, 0, 20, true),
				'netze' => array_slice($netze, 0, 12, true),
			];
		}
	}
	return rest_ensure_response($out);
}
