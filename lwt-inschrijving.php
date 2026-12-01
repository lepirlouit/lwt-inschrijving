<?php
/**
 * Plugin Name: LWT Inschrijving
 * Plugin URI: https://le.pirlou.it/wp_plugins
 * Description: Inschrijvingsformulier lidmaatschap. Vult de gegevens van het lid en zijn gezinsleden vooraf in vanuit de ledenlijst en mailt enkel de wijzigingen naar het secretariaat. Shortcode: [lwt_inschrijving]
 * Version: 1.1.0
 * Author: Benoît de Biolley
 * Author URI: https://le.pirlou.it/
 */

if (!defined('ABSPATH')) {
	exit;
}

define('LWTI_VERSION', '1.1.0');
define('LWTI_DB_VERSION', 2); // 2 = kolom volgnummer
define('LWTI_FILE', __FILE__);

/* -------------------------------------------------------------------------
 * Configuratie
 * ---------------------------------------------------------------------- */

function lwti_table() {
	global $wpdb;
	return $wpdb->prefix . 'inschrijvingen';
}

function lwti_default_settings() {
	$y = (int) current_time('Y');
	$m = (int) current_time('n');
	return [
		'jaar'         => $m >= 9 ? $y + 1 : $y,
		'secretariaat' => get_option('admin_email'),
		'kopie'        => '',
		'betaalinfo'   => 'Lidgeld over te schrijven op BE91 0015 9970 2576 (BNP Paribas Fortis).',
		'open'         => 1,
	];
}

function lwti_settings() {
	return wp_parse_args((array) get_option('lwti_settings', []), lwti_default_settings());
}

/** Ploegen met gemiddelde snelheid. Namen gelijk aan cfp_get_team_names() (aanwezigheden-1), zonder Volgwagen. */
function lwti_ploegen() {
	return [
		'A-ploeg'   => 34,
		'Tempo'     => 30,
		'Sportivo'  => 28,
		'Cyclo'     => 26,
		'Toeristen' => 24,
		'D-ploeg'   => 22,
		'Trappers'  => 20,
		'Moderato'  => 16,
	];
}

function lwti_burgstaten() {
	return ['Ongehuwd', 'Gehuwd', 'Wettelijk samenwonend', 'Gescheiden', 'Weduwe/weduwnaar'];
}

function lwti_labels() {
	return [
		'aanspreek' => 'Aanspreking',
		'voornaam'  => 'Voornaam',
		'naam'      => 'Naam',
		'geslacht'  => 'Geslacht',
		'gebdatum'  => 'Geboortedatum',
		'gebopla'   => 'Geboorteplaats',
		'burgstaat' => 'Burgerlijke staat',
		'rrn'       => 'Rijksregisternummer',
		'adres'     => 'Straat en nummer',
		'postcode'  => 'Postcode',
		'plaats'    => 'Gemeente',
		'gsm'       => 'GSM',
		'telefoon'  => 'Telefoon (vast)',
		'email'     => 'E-mail',
		'rijdend'   => 'Rijdend lid',
		'ploeg'     => 'Voorkeur ploeg',
		'ice_naam'  => 'Naam contactpersoon (ICE)',
		'ice_tel'   => 'Telefoon contactpersoon (ICE)',
	];
}

/** Formulierveld => kolom in ledenlijst. */
function lwti_columns() {
	return [
		'aanspreek' => 'aanspreek',
		'voornaam'  => 'voornaam',
		'naam'      => 'naam',
		'geslacht'  => 'geslacht',
		'gebdatum'  => 'gebdatum',
		'gebopla'   => 'gebopla',
		'burgstaat' => 'burgerlijke_staat',
		'rrn'       => 'rijksregisternummer',
		'adres'     => 'adres',
		'postcode'  => 'postcode',
		'plaats'    => 'plaats',
		'gsm'       => 'gsm',
		'telefoon'  => 'telefoon',
		'email'     => 'email',
		'rijdend'   => 'ploeg / soort',
		'ploeg'     => 'ploeg',
		'ice_naam'  => 'ice_naam',
		'ice_tel'   => 'ice_tel',
	];
}

function lwti_fields_for($role) {
	$gezin = ['voornaam', 'naam', 'geslacht', 'gebdatum', 'gebopla', 'burgstaat', 'rrn', 'rijdend', 'ploeg', 'gsm', 'email'];
	if ($role === 'hoofd') {
		return ['aanspreek', 'voornaam', 'naam', 'geslacht', 'gebdatum', 'gebopla', 'burgstaat', 'rrn', 'adres', 'postcode', 'plaats', 'gsm', 'telefoon', 'email', 'rijdend', 'ploeg', 'ice_naam', 'ice_tel'];
	}
	return $gezin;
}

/* -------------------------------------------------------------------------
 * Activatie: eigen tabel + kolom burgerlijke_staat in ledenlijst
 * ---------------------------------------------------------------------- */

register_activation_hook(__FILE__, 'lwti_activate');
function lwti_activate() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$t = lwti_table();
	$c = $wpdb->get_charset_collate();
	dbDelta("CREATE TABLE $t (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		created_at datetime NOT NULL,
		jaar smallint(5) unsigned NOT NULL,
		volgnummer int(10) unsigned NOT NULL DEFAULT 0,
		wp_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
		hoofd_id int(11) DEFAULT NULL,
		hoofd_naam varchar(150) NOT NULL DEFAULT '',
		email varchar(190) NOT NULL DEFAULT '',
		ip varchar(45) NOT NULL DEFAULT '',
		status varchar(20) NOT NULL DEFAULT 'nieuw',
		aantal_wijzigingen int(11) NOT NULL DEFAULT 0,
		payload longtext NOT NULL,
		samenvatting longtext NOT NULL,
		PRIMARY KEY  (id),
		KEY jaar (jaar),
		KEY jaar_volgnummer (jaar,volgnummer),
		KEY status (status)
	) $c;");
	lwti_backfill_volgnummers();
	update_option('lwti_db_version', LWTI_DB_VERSION);

	if (!lwti_has_burgstaat_column()) {
		$wpdb->query("ALTER TABLE ledenlijst ADD COLUMN burgerlijke_staat VARCHAR(30) NULL AFTER gebopla");
	}
	add_option('lwti_settings', lwti_default_settings());
}

/** Schema bijwerken na een update van de plugin (de activatiehook loopt dan niet opnieuw). */
add_action('plugins_loaded', function () {
	if ((int) get_option('lwti_db_version', 1) < LWTI_DB_VERSION) {
		lwti_activate();
	}
});

/** Geeft inschrijvingen zonder volgnummer een nummer, per jaar in volgorde van indiening. */
function lwti_backfill_volgnummers() {
	global $wpdb;
	$t = lwti_table();
	foreach ($wpdb->get_col("SELECT DISTINCT jaar FROM $t WHERE volgnummer = 0") as $jaar) {
		$next = (int) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(MAX(volgnummer), 0) FROM $t WHERE jaar = %d", $jaar));
		foreach ($wpdb->get_col($wpdb->prepare("SELECT id FROM $t WHERE jaar = %d AND volgnummer = 0 ORDER BY created_at, id", $jaar)) as $id) {
			$wpdb->update($t, ['volgnummer' => ++$next], ['id' => (int) $id]);
		}
	}
}

/** Volgnummer zoals getoond: 2027-001. Begint elk lidmaatschapsjaar opnieuw bij 1. */
function lwti_fmt_volgnummer($jaar, $nr) {
	return sprintf('%d-%03d', (int) $jaar, (int) $nr);
}

function lwti_has_burgstaat_column() {
	global $wpdb;
	static $has = null;
	if ($has === null) {
		$has = (bool) $wpdb->get_var("SHOW COLUMNS FROM ledenlijst LIKE 'burgerlijke_staat'");
	}
	return $has;
}

/* -------------------------------------------------------------------------
 * Hulpfuncties
 * ---------------------------------------------------------------------- */

/** Mod-97 controle; hergebruikt is_valid_niss() uit aanwezigheden-1 indien actief. */
function lwti_valid_niss($n) {
	$n = (string) $n;
	if (function_exists('is_valid_niss')) {
		return is_valid_niss($n);
	}
	if (!preg_match('/^\d{11}$/', $n)) {
		return false;
	}
	$base = substr($n, 0, 9);
	$chk  = (int) substr($n, 9, 2);
	return (97 - (intval($base) % 97)) === $chk || (97 - (intval('2' . $base) % 97)) === $chk;
}

/** Geboortedatum (dd/mm/jjjj) uit een geldig rrn, of null (ongeldig of bisnummer zonder datum). */
function lwti_rrn_birth($r) {
	$d = preg_replace('/\D/', '', (string) $r);
	if (strlen($d) !== 11 || !lwti_valid_niss($d)) {
		return null;
	}
	$yy = (int) substr($d, 0, 2);
	$mm = (int) substr($d, 2, 2);
	$dd = (int) substr($d, 4, 2);
	if ($mm > 40) {
		$mm -= 40;
	} elseif ($mm > 20) {
		$mm -= 20; // bisnummers
	}
	if (!$mm || !$dd || $mm > 12 || $dd > 31) {
		return null;
	}
	$before2000 = (97 - (intval(substr($d, 0, 9)) % 97)) === (int) substr($d, 9, 2);
	return sprintf('%02d/%02d/%04d', $dd, $mm, ($before2000 ? 1900 : 2000) + $yy);
}

function lwti_fmt_rrn($r) {
	$d = preg_replace('/\D/', '', (string) $r);
	if (strlen($d) !== 11) {
		return (string) $r;
	}
	return substr($d, 0, 2) . '.' . substr($d, 2, 2) . '.' . substr($d, 4, 2) . '-' . substr($d, 6, 3) . '.' . substr($d, 9, 2);
}

/** Normaliseert naar dd/mm/jjjj; geeft de invoer terug als die niet te herkennen is. */
function lwti_norm_date($d) {
	$d = trim((string) $d);
	if (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4}|\d{2})$#', $d, $m)) {
		$y = $m[3];
		if (strlen($y) === 2) {
			$y = ((int) $y > (int) current_time('y') ? '19' : '20') . $y;
		}
		if (checkdate((int) $m[2], (int) $m[1], (int) $y)) {
			return sprintf('%02d/%02d/%04d', $m[1], $m[2], $y);
		}
	}
	return $d;
}

function lwti_valid_date($d) {
	if (!preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', (string) $d, $m)) {
		return false;
	}
	$y = (int) $m[3];
	return checkdate((int) $m[2], (int) $m[1], $y) && $y >= 1900 && $y <= (int) current_time('Y');
}

function lwti_is_minor($d) {
	if (!lwti_valid_date($d)) {
		return false;
	}
	[$dd, $mm, $yy] = array_map('intval', explode('/', $d));
	$now = current_time('timestamp');
	$age = (int) date('Y', $now) - $yy;
	$mo  = (int) date('n', $now);
	$da  = (int) date('j', $now);
	if ($mo < $mm || ($mo === $mm && $da < $dd)) {
		$age--;
	}
	return $age < 18;
}

function lwti_norm_ploeg($p) {
	$k = strtolower(trim((string) $p));
	$k = str_replace("'s", '', $k);
	$map = [
		'a-ploeg' => 'A-ploeg', 'tempo' => 'Tempo', 'sportivo' => 'Sportivo', 'cyclo' => 'Cyclo',
		'toerist' => 'Toeristen', 'toeristen' => 'Toeristen', 'd-ploeg' => 'D-ploeg',
		'trapper' => 'Trappers', 'trappers' => 'Trappers', 'moderato' => 'Moderato',
	];
	return $map[$k] ?? '';
}

function lwti_norm_aanspreek($a) {
	$k = strtolower(trim((string) $a));
	if (in_array($k, ['dhr.', 'dhr', 'mr.', 'mr', 'meneer'], true)) {
		return 'Dhr.';
	}
	if (in_array($k, ['mevr.', 'mevr', 'mej.', 'mej', 'mevrouw'], true)) {
		return 'Mevr.';
	}
	return '';
}

/** Ledenlijst-rij => genormaliseerde waarden zoals het formulier ze gebruikt. */
function lwti_person_from_row($r) {
	$ploeg_raw = strtolower(trim((string) $r->ploeg));
	$rijdend   = ($ploeg_raw === 'niet-fietser' || strtoupper(trim((string) $r->soort)) === 'NRL-FAM') ? 'Nee' : 'Ja';
	$ploeg     = $rijdend === 'Ja' ? lwti_norm_ploeg($r->ploeg) : '';
	$g         = strtoupper(trim((string) $r->geslacht));
	$burg      = trim((string) $r->burgerlijke_staat);
	return [
		'aanspreek' => lwti_norm_aanspreek($r->aanspreek),
		'voornaam'  => trim((string) $r->voornaam),
		'naam'      => trim((string) $r->naam),
		'geslacht'  => in_array($g, ['M', 'V'], true) ? $g : '',
		'gebdatum'  => lwti_norm_date($r->gebdatum),
		'gebopla'   => trim((string) $r->gebopla),
		'burgstaat' => in_array($burg, lwti_burgstaten(), true) ? $burg : '',
		'rrn'       => preg_replace('/\D/', '', (string) $r->rijksregisternummer),
		'adres'     => trim((string) $r->adres),
		'postcode'  => trim((string) $r->postcode),
		'plaats'    => trim((string) $r->plaats),
		'gsm'       => trim((string) $r->gsm),
		'telefoon'  => trim((string) $r->telefoon),
		'email'     => trim((string) $r->email),
		'rijdend'   => $rijdend,
		'ploeg'     => $ploeg,
		'ice_naam'  => trim((string) $r->ice_naam),
		'ice_tel'   => trim((string) $r->ice_tel),
	];
}

function lwti_member_cols() {
	$burg = lwti_has_burgstaat_column() ? 'burgerlijke_staat' : "'' AS burgerlijke_staat";
	return "id, lidnummer, aanspreek, voornaam, naam, geslacht, gebdatum, gebopla, $burg, rijksregisternummer, adres, postcode, plaats, telefoon, gsm, email, ploeg, soort, lid, link_rrn, ice_naam, ice_tel";
}

function lwti_find_member_by_rrn($rrn) {
	global $wpdb;
	$rrn = trim((string) $rrn);
	if ($rrn === '') {
		return null;
	}
	$cols = lwti_member_cols();
	return $wpdb->get_row($wpdb->prepare(
		"SELECT $cols FROM ledenlijst WHERE rijksregisternummer = %s ORDER BY (LOWER(lid) = 'ja') DESC, id DESC LIMIT 1",
		$rrn
	));
}

/**
 * Gezin van een WP-gebruiker: hoofdlid (volgt link_rrn naar boven) + iedereen die
 * via link_rrn aan het hoofdlid hangt (twee niveaus). Null als niet gekoppeld.
 */
function lwti_household_for_user($user_id) {
	global $wpdb;
	if (!$user_id) {
		return null;
	}
	$rrn = $wpdb->get_var($wpdb->prepare("SELECT rijksregisternummer FROM {$wpdb->users} WHERE ID = %d", $user_id));
	$me  = lwti_find_member_by_rrn($rrn);
	if (!$me) {
		return null;
	}

	$root = $me;
	$seen = [(int) $me->id => true];
	for ($i = 0; $i < 3; $i++) {
		$l = trim((string) $root->link_rrn);
		if ($l === '' || $l === trim((string) $root->rijksregisternummer)) {
			break;
		}
		$p = lwti_find_member_by_rrn($l);
		if (!$p || isset($seen[(int) $p->id])) {
			break;
		}
		$seen[(int) $p->id] = true;
		$root = $p;
	}

	$rows  = [$root];
	$ids   = [(int) $root->id => true];
	$queue = array_filter([trim((string) $root->rijksregisternummer)], 'strlen');
	$cols  = lwti_member_cols();
	for ($lvl = 0; $lvl < 2 && $queue; $lvl++) {
		$ph    = implode(',', array_fill(0, count($queue), '%s'));
		$found = $wpdb->get_results($wpdb->prepare("SELECT $cols FROM ledenlijst WHERE link_rrn IN ($ph) ORDER BY id", $queue));
		$queue = [];
		foreach ($found as $f) {
			if (isset($ids[(int) $f->id])) {
				continue;
			}
			$ids[(int) $f->id] = true;
			$rows[] = $f;
			$r = trim((string) $f->rijksregisternummer);
			if ($r !== '') {
				$queue[] = $r;
			}
		}
	}

	$persons = [];
	foreach ($rows as $i => $r) {
		$persons[(int) $r->id] = [
			'id'        => (int) $r->id,
			'role'      => $i === 0 ? 'hoofd' : 'gezin',
			'lid'       => strtolower(trim((string) $r->lid)) === 'ja',
			'lidnummer' => trim((string) $r->lidnummer),
			'soort'     => trim((string) $r->soort),
			'orig'      => lwti_person_from_row($r),
		];
	}
	// Gezinsleden sorteren op geboortedatum (oudste eerst), hoofdlid blijft vooraan.
	$hoofd = $persons[(int) $root->id];
	unset($persons[(int) $root->id]);
	uasort($persons, function ($a, $b) {
		return lwti_date_sort_key($a['orig']['gebdatum']) <=> lwti_date_sort_key($b['orig']['gebdatum']);
	});
	$sorted = [$hoofd['id'] => $hoofd];
	foreach ($persons as $p) {
		$sorted[$p['id']] = $p;
	}
	return [
		'hoofd_id' => $hoofd['id'],
		'me_id'    => (int) $me->id,
		'persons'  => $sorted,
	];
}

function lwti_date_sort_key($d) {
	return lwti_valid_date($d) ? implode('', array_reverse(explode('/', $d))) : '99999999';
}

function lwti_client_ip() {
	return isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
}

/* -------------------------------------------------------------------------
 * Shortcode + assets
 * ---------------------------------------------------------------------- */

add_shortcode('lwt_inschrijving', 'lwti_shortcode');
function lwti_shortcode($atts = []) {
	$atts = shortcode_atts(['admin' => '0'], $atts, 'lwt_inschrijving');
	if ($atts['admin'] === '1' && !current_user_can('manage_options')) {
		return '<div class="lwti-closed"><p>Dit formulier is enkel zichtbaar voor beheerders.</p></div>';
	}
	$s = lwti_settings();
	if (empty($s['open'])) {
		return '<div class="lwti-closed"><p>De inschrijvingen zijn momenteel gesloten.</p></div>';
	}
	$base = plugin_dir_url(LWTI_FILE) . 'assets/';
	$ver  = LWTI_VERSION . '.' . max((int) @filemtime(plugin_dir_path(LWTI_FILE) . 'assets/inschrijving.js'), (int) @filemtime(plugin_dir_path(LWTI_FILE) . 'assets/inschrijving.css'));
	wp_enqueue_style('lwti', $base . 'inschrijving.css', [], $ver);
	wp_enqueue_script('lwti', $base . 'inschrijving.js', [], $ver, true);
	wp_add_inline_script('lwti', 'window.LWTI = ' . wp_json_encode([
		'ajaxUrl' => admin_url('admin-ajax.php'),
		'nonce'   => wp_create_nonce('lwti'),
	]) . ';', 'before');

	return '<div id="lwti-app" class="lwti"><p class="lwti-loading">Formulier wordt geladen…</p>'
		. '<noscript><p>Dit formulier heeft JavaScript nodig.</p></noscript></div>';
}

/* -------------------------------------------------------------------------
 * AJAX: gegevens laden
 * ---------------------------------------------------------------------- */

add_action('wp_ajax_lwti_load', 'lwti_ajax_load');
add_action('wp_ajax_nopriv_lwti_load', 'lwti_ajax_load');
function lwti_ajax_load() {
	nocache_headers();
	check_ajax_referer('lwti', 'nonce');
	$s    = lwti_settings();
	$uid  = get_current_user_id();
	$hh   = lwti_household_for_user($uid);
	$user = $uid ? wp_get_current_user() : null;

	$persons = [];
	if ($hh) {
		foreach ($hh['persons'] as $p) {
			$persons[] = [
				'id'   => $p['id'],
				'role' => $p['role'],
				'lid'  => $p['lid'],
				'orig' => array_intersect_key($p['orig'], array_flip(lwti_fields_for($p['role']))),
			];
		}
	}

	$ploegen = [];
	foreach (lwti_ploegen() as $naam => $kmh) {
		$ploegen[] = ['value' => $naam, 'label' => $naam . ' · ' . $kmh . ' km/u gem.'];
	}

	wp_send_json_success([
		'jaar'       => (int) $s['jaar'],
		'vorigJaar'  => (int) $s['jaar'] - 1,
		'mode'       => $hh ? 'leden' : 'nieuw',
		'ingelogd'   => (bool) $uid,
		'gebruiker'  => $user ? $user->display_name : '',
		'loginUrl'   => wp_login_url(wp_get_referer() ?: home_url('/')),
		'persons'    => $persons,
		'ploegen'    => $ploegen,
		'burgstaten' => lwti_burgstaten(),
		'labels'     => lwti_labels(),
		'betaalinfo' => (string) $s['betaalinfo'],
	]);
}

/* -------------------------------------------------------------------------
 * AJAX: versturen
 * ---------------------------------------------------------------------- */

add_action('wp_ajax_lwti_submit', 'lwti_ajax_submit');
add_action('wp_ajax_nopriv_lwti_submit', 'lwti_ajax_submit');
function lwti_ajax_submit() {
	global $wpdb;
	nocache_headers();
	check_ajax_referer('lwti', 'nonce');
	$s = lwti_settings();
	if (empty($s['open'])) {
		wp_send_json_error(['message' => 'De inschrijvingen zijn gesloten.'], 403);
	}
	// Honeypot
	if (!empty($_POST['website'])) {
		wp_send_json_error(['message' => 'Ongeldige aanvraag.'], 400);
	}
	// Eenvoudige rate limit: 5 inzendingen per 10 minuten per IP.
	$ip  = lwti_client_ip();
	$key = 'lwti_rl_' . md5($ip);
	$cnt = (int) get_transient($key);
	if ($cnt >= 5) {
		wp_send_json_error(['message' => 'Te veel inzendingen. Probeer het over enkele minuten opnieuw.'], 429);
	}

	$data = json_decode(wp_unslash($_POST['data'] ?? ''), true);
	if (!is_array($data) || empty($data['persons']) || !is_array($data['persons']) || count($data['persons']) > 15) {
		wp_send_json_error(['message' => 'Ongeldige gegevens.'], 400);
	}
	if (empty($data['consent'])) {
		wp_send_json_error(['message' => 'Gelieve akkoord te gaan met het gebruik van de persoonsgegevens.'], 400);
	}

	$uid = get_current_user_id();
	$hh  = lwti_household_for_user($uid);

	$result = lwti_build_submission($data['persons'], $hh);
	if (!empty($result['errors'])) {
		wp_send_json_error(['message' => 'Niet alle gegevens zijn correct ingevuld.', 'errors' => $result['errors']], 422);
	}

	$sum = $result['summary'];
	$sum['jaar']          = (int) $s['jaar'];
	$sum['datum']         = current_time('mysql');
	$sum['ingediend_door'] = $uid ? wp_get_current_user()->display_name : '(niet aangemeld)';
	$sum['consent']       = current_time('d/m/Y H:i');

	// Volgnummer per jaar: lock zodat twee gelijktijdige inzendingen niet hetzelfde nummer krijgen.
	$wpdb->get_var("SELECT GET_LOCK('lwti_volgnummer', 10)");
	$nr = 1 + (int) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(MAX(volgnummer), 0) FROM " . lwti_table() . " WHERE jaar = %d", (int) $s['jaar']));
	$sum['volgnummer'] = lwti_fmt_volgnummer($s['jaar'], $nr);
	$ok = $wpdb->insert(lwti_table(), [
		'created_at'         => current_time('mysql'),
		'jaar'               => (int) $s['jaar'],
		'volgnummer'         => $nr,
		'wp_user_id'         => $uid,
		'hoofd_id'           => $hh ? $hh['hoofd_id'] : null,
		'hoofd_naam'         => $sum['hoofd_naam'],
		'email'              => $sum['hoofd_email'],
		'ip'                 => $ip,
		'status'             => 'nieuw',
		'aantal_wijzigingen' => $sum['aantal'],
		'payload'            => wp_json_encode($result['persons']),
		'samenvatting'       => wp_json_encode($sum),
	]);
	$wpdb->get_var("SELECT RELEASE_LOCK('lwti_volgnummer')");
	if (!$ok) {
		wp_send_json_error(['message' => 'Opslaan mislukt. Probeer later opnieuw of contacteer het secretariaat.'], 500);
	}
	$sum['id'] = (int) $wpdb->insert_id;
	set_transient($key, $cnt + 1, 10 * MINUTE_IN_SECONDS);

	lwti_send_mails($sum, $s);

	wp_send_json_success([
		'volgnummer' => $sum['volgnummer'],
		'changes'    => $sum['changes'],
		'type'       => $sum['type'],
		'count'      => $sum['count_text'],
		'email'      => $sum['hoofd_email'],
		'betaalinfo' => (string) $s['betaalinfo'],
	]);
}

/** Saneert één veld volgens zijn type. */
function lwti_clean_value($key, $v) {
	$v = is_scalar($v) ? (string) $v : '';
	switch ($key) {
		case 'rrn':
			return substr(preg_replace('/\D/', '', $v), 0, 11);
		case 'geslacht':
			$v = strtoupper(trim($v));
			return in_array($v, ['M', 'V'], true) ? $v : '';
		case 'rijdend':
			return $v === 'Nee' ? 'Nee' : 'Ja';
		case 'ploeg':
			return array_key_exists($v, lwti_ploegen()) ? $v : '';
		case 'burgstaat':
			return in_array($v, lwti_burgstaten(), true) ? $v : '';
		case 'aanspreek':
			return in_array($v, ['Dhr.', 'Mevr.'], true) ? $v : '';
		case 'gebdatum':
			return lwti_norm_date(sanitize_text_field($v));
		case 'email':
			return mb_substr(trim(sanitize_text_field($v)), 0, 190);
		default:
			return mb_substr(trim(sanitize_text_field($v)), 0, 100);
	}
}

function lwti_validate($v, $role) {
	$e   = [];
	$req = ['voornaam', 'naam', 'geslacht', 'gebdatum', 'gebopla', 'burgstaat', 'rrn'];
	if ($role === 'hoofd') {
		$req = array_merge($req, ['adres', 'postcode', 'plaats', 'email']);
	}
	foreach ($req as $k) {
		if (($v[$k] ?? '') === '') {
			$e[$k] = 'Verplicht';
		}
	}
	if (!isset($e['rrn']) && !lwti_valid_niss($v['rrn'])) {
		$e['rrn'] = 'Ongeldig rijksregisternummer';
	}
	if (!isset($e['gebdatum']) && !lwti_valid_date($v['gebdatum'])) {
		$e['gebdatum'] = 'Ongeldige datum (dd/mm/jjjj)';
	}
	if (($v['email'] ?? '') !== '' && !is_email($v['email'])) {
		$e['email'] = 'Ongeldig e-mailadres';
	}
	if ($role === 'hoofd' && ($v['gsm'] ?? '') === '' && ($v['telefoon'] ?? '') === '') {
		$e['gsm'] = 'GSM of telefoon verplicht';
	}
	if (($v['rijdend'] ?? 'Ja') === 'Ja' && ($v['ploeg'] ?? '') === '') {
		$e['ploeg'] = 'Kies een ploeg';
	}
	return $e;
}

/**
 * Vergelijkt de inzending met de ledenlijst (server-side; de client levert enkel nieuwe waarden).
 * Geeft ['errors' => [...]] of ['persons' => [...], 'summary' => [...]].
 */
function lwti_build_submission($raw_persons, $hh) {
	global $wpdb;
	$labels  = lwti_labels();
	$cols    = lwti_columns();
	$known   = $hh ? $hh['persons'] : [];
	$persons = [];
	$errors  = [];
	$used    = [];
	$hoofd_n = 0;

	foreach ($raw_persons as $idx => $rp) {
		if (!is_array($rp)) {
			continue;
		}
		$client_key = isset($rp['key']) ? sanitize_key($rp['key']) : 'p' . $idx;
		$id         = isset($rp['id']) ? (int) $rp['id'] : 0;
		if ($id) {
			if (!isset($known[$id]) || isset($used[$id])) {
				return ['errors' => ['_' => 'Onbekend gezinslid.']];
			}
			$used[$id] = true;
			$base      = $known[$id];
			$role      = $base['role'];
			$orig      = $base['orig'];
			$lid       = $base['lid'];
		} else {
			$role = ($hh || $hoofd_n > 0) ? 'gezin' : 'hoofd';
			$orig = null;
			$lid  = false;
			$base = null;
		}
		if ($role === 'hoofd') {
			$hoofd_n++;
		}
		$stop = $role !== 'hoofd' && !empty($rp['stop']);

		$val = [];
		foreach (lwti_fields_for($role) as $k) {
			$val[$k] = lwti_clean_value($k, $rp['val'][$k] ?? '');
		}
		if ($val['rijdend'] === 'Nee') {
			$val['ploeg'] = '';
		}
		if (lwti_is_minor($val['gebdatum'])) {
			$val['burgstaat'] = 'Ongehuwd';
		}
		if ($orig !== null && $stop) {
			$val = $orig; // gestopte leden: niets wijzigen
		}

		if (!$stop) {
			$pe = lwti_validate($val, $role);
			if ($pe) {
				$errors[$client_key] = $pe;
			}
		}
		$persons[] = [
			'key'       => $client_key,
			'id'        => $id ?: null,
			'role'      => $role,
			'lid'       => $lid,
			'stop'      => $stop,
			'orig'      => $orig,
			'val'       => $val,
			'lidnummer' => $base['lidnummer'] ?? '',
			'soort'     => $base['soort'] ?? '',
		];
	}

	// Gezinsleden die niet in de inzending zitten: ongewijzigd laten.
	foreach ($known as $id => $k) {
		if (!isset($used[$id])) {
			$persons[] = ['key' => 'p' . $id, 'id' => $id, 'role' => $k['role'], 'lid' => $k['lid'], 'stop' => !$k['lid'], 'orig' => $k['orig'], 'val' => $k['orig'], 'lidnummer' => $k['lidnummer'], 'soort' => $k['soort']];
		}
	}

	if ($hoofd_n !== 1) {
		return ['errors' => ['_' => 'Er moet precies één hoofdlid zijn.']];
	}

	// Dubbele rijksregisternummers binnen het gezin.
	$seen_rrn = [];
	foreach ($persons as $p) {
		if ($p['stop'] || $p['val']['rrn'] === '') {
			continue;
		}
		if (isset($seen_rrn[$p['val']['rrn']])) {
			$errors[$p['key']]['rrn'] = 'Dit nummer komt meer dan eens voor';
		}
		$seen_rrn[$p['val']['rrn']] = true;
	}
	if ($errors) {
		return ['errors' => $errors];
	}

	// Hoofdlid vooraan.
	usort($persons, function ($a, $b) {
		return ($a['role'] === 'hoofd' ? 0 : 1) <=> ($b['role'] === 'hoofd' ? 0 : 1);
	});
	$hoofd  = $persons[0];
	$active = array_values(array_filter($persons, function ($p) { return !$p['stop']; }));
	$family = count($active) > 1;
	$riders = count(array_filter($active, function ($p) { return $p['val']['rijdend'] === 'Ja'; }));

	$changes   = [];
	$unchanged = [];
	$new       = [];
	foreach ($persons as $p) {
		$name = trim($p['val']['voornaam'] . ' ' . $p['val']['naam']);
		if ($p['orig'] === null) {
			$exists = lwti_find_member_by_rrn($p['val']['rrn']);
			$soort  = $p['role'] === 'hoofd' ? ($family ? 'HL-Fam' : 'IND') : ($p['val']['rijdend'] === 'Ja' ? 'RL-FAM' : 'NRL-FAM');
			$fields = [];
			foreach (lwti_fields_for($p['role']) as $k) {
				$fields[] = ['label' => $labels[$k], 'kolom' => $cols[$k], 'waarde' => lwti_display($k, $p['val'][$k], $p['val'])];
			}
			if ($p['role'] !== 'hoofd') {
				$fields[] = ['label' => 'Adres', 'kolom' => 'adres', 'waarde' => 'zoals hoofdlid'];
			}
			$new[] = [
				'naam'     => $name,
				'fields'   => $fields,
				'voorstel' => 'soort = ' . $soort . ($p['role'] !== 'hoofd' ? ' · link_rrn = ' . $hoofd['val']['rrn'] : ''),
				'bestaat'  => $exists ? sprintf('Rijksregisternummer bestaat al in de ledenlijst (id %d, %s %s, lid: %s)', $exists->id, $exists->voornaam, $exists->naam, $exists->lid) : '',
			];
			$changes[] = ['kind' => 'nieuw', 'who' => $name, 'text' => $p['role'] === 'hoofd' ? 'Nieuw lid' : 'Nieuw gezinslid toevoegen'];
			continue;
		}
		$pref = ['id' => $p['id'], 'lidnummer' => $p['lidnummer']];
		if ($p['stop']) {
			if ($p['lid']) {
				$changes[] = $pref + ['kind' => 'stop', 'who' => $name, 'kolom' => 'lid', 'label' => 'Lidmaatschap', 'oud' => 'Ja', 'nieuw' => 'Neen', 'text' => 'Lidmaatschap niet hernieuwen'];
			}
			continue;
		}
		$n_before = count($changes);
		if (!$p['lid']) {
			$changes[] = $pref + ['kind' => 'herinschrijving', 'who' => $name, 'kolom' => 'lid', 'label' => 'Lidmaatschap', 'oud' => 'Neen', 'nieuw' => 'Ja', 'text' => 'Opnieuw inschrijven'];
		}
		foreach (lwti_fields_for($p['role']) as $k) {
			$o = (string) ($p['orig'][$k] ?? '');
			$n = (string) $p['val'][$k];
			if ($o === $n) {
				continue;
			}
			$changes[] = $pref + [
				'kind'  => $k === 'rrn' ? 'rrn' : 'wijziging',
				'who'   => $name,
				'kolom' => $cols[$k],
				'label' => $labels[$k],
				'oud'   => lwti_display($k, $o, $p['orig']),
				'nieuw' => lwti_display($k, $n, $p['val']),
				'text'  => $labels[$k] . ': ' . lwti_display($k, $o, $p['orig']) . ' → ' . lwti_display($k, $n, $p['val']),
			];
		}
		if (count($changes) === $n_before) {
			$unchanged[] = ['naam' => $name, 'rol' => $p['role'] === 'hoofd' ? 'hoofdlid' : 'gezinslid', 'rijdend' => $p['val']['rijdend'] === 'Ja' ? ($p['val']['ploeg'] ?: 'rijdend') : 'steunend'];
		}
	}

	$addr_changed = false;
	foreach ($changes as $c) {
		if (($c['id'] ?? null) === $hoofd['id'] && in_array($c['kolom'] ?? '', ['adres', 'postcode', 'plaats'], true)) {
			$addr_changed = true;
		}
	}
	$gezin_ids = array_values(array_filter(array_map(function ($p) { return $p['role'] !== 'hoofd' && $p['id'] && !$p['stop'] ? $p['id'] : null; }, $persons)));

	// Waarschuwing (niet blokkerend): geboortedatum en rijksregisternummer verschillen.
	$warnings = [];
	foreach ($active as $p) {
		$rb = lwti_rrn_birth($p['val']['rrn']);
		if ($rb && lwti_valid_date($p['val']['gebdatum']) && $rb !== $p['val']['gebdatum']) {
			$warnings[] = [
				'who'  => trim($p['val']['voornaam'] . ' ' . $p['val']['naam']),
				'text' => sprintf('Geboortedatum %s komt niet overeen met het rijksregisternummer %s (%s).', $p['val']['gebdatum'], lwti_fmt_rrn($p['val']['rrn']), $rb),
			];
		}
	}

	$n_active = count($active);
	return [
		'persons' => $persons,
		'summary' => [
			'hoofd_id'      => $hoofd['id'],
			'hoofd_naam'    => trim($hoofd['val']['voornaam'] . ' ' . $hoofd['val']['naam']),
			'hoofd_email'   => $hoofd['val']['email'],
			'lidnummer'     => $hoofd['lidnummer'],
			'nieuw_lid'     => $hoofd['orig'] === null,
			'type'          => $family ? 'Familie-inschrijving' : 'Individuele inschrijving',
			'count_text'    => $n_active . ($n_active === 1 ? ' persoon' : ' personen') . ' · ' . $riders . ' rijdend',
			'changes'       => $changes,
			'nieuwe_leden'  => $new,
			'ongewijzigd'   => $unchanged,
			'adres_gezin'   => $addr_changed && $gezin_ids ? $gezin_ids : [],
			'waarschuwingen' => $warnings,
			'aantal'        => count($changes),
		],
	];
}

function lwti_display($k, $v, $all) {
	$v = (string) $v;
	if ($k === 'rrn') {
		return $v === '' ? '(leeg)' : lwti_fmt_rrn($v);
	}
	if ($k === 'ploeg' && $v === '' && ($all['rijdend'] ?? '') === 'Nee') {
		return 'niet-fietser';
	}
	if ($k === 'geslacht') {
		return $v === 'M' ? 'Man' : ($v === 'V' ? 'Vrouw' : '(leeg)');
	}
	return $v === '' ? '(leeg)' : $v;
}

/* -------------------------------------------------------------------------
 * Mails
 * ---------------------------------------------------------------------- */

/** Lijst geldige e-mailadressen uit een tekst gescheiden door komma's, puntkomma's of spaties. */
function lwti_parse_emails($txt) {
	$out = [];
	foreach (preg_split('/[\s,;]+/', (string) $txt, -1, PREG_SPLIT_NO_EMPTY) as $e) {
		$e = sanitize_email($e);
		if ($e && is_email($e)) {
			$out[] = $e;
		}
	}
	return array_values(array_unique($out));
}

function lwti_send_mails($sum, $s) {
	$to = sanitize_email($s['secretariaat']);
	if (!$to) {
		$to = get_option('admin_email');
	}
	$n       = (int) $sum['aantal'];
	$nr      = $sum['volgnummer'] ?? (string) $sum['jaar'];
	$subject = $sum['nieuw_lid']
		? sprintf('[Inschrijving %s] Nieuw lid: %s', $nr, $sum['hoofd_naam'])
		: sprintf('[Inschrijving %s] %s – %s', $nr, $sum['hoofd_naam'], $n ? $n . ($n === 1 ? ' wijziging' : ' wijzigingen') . ' te verwerken' : 'geen wijzigingen');
	$headers = ['Content-Type: text/html; charset=UTF-8'];
	foreach (lwti_parse_emails($s['kopie'] ?? '') as $cc) {
		if (strcasecmp($cc, $to) !== 0) {
			$headers[] = 'Cc: ' . $cc;
		}
	}
	if (is_email($sum['hoofd_email'])) {
		$headers[] = 'Reply-To: ' . str_replace(['<', '>', ','], '', $sum['hoofd_naam']) . ' <' . $sum['hoofd_email'] . '>';
	}
	wp_mail($to, $subject, lwti_render_summary_html($sum, true), $headers);

	if (is_email($sum['hoofd_email'])) {
		$body = '<div style="font-family:Arial,sans-serif;font-size:14px;color:#1f2328;max-width:640px">'
			. '<p>Beste ' . esc_html($sum['hoofd_naam']) . ',</p>'
			. '<p>Bedankt voor je inschrijving voor ' . (int) $sum['jaar'] . '. Het secretariaat verwerkt de onderstaande gegevens.</p>'
			. (!empty($sum['volgnummer']) ? '<p>Je inschrijvingsnummer: <strong>' . esc_html($sum['volgnummer']) . '</strong>. Vermeld het als je het secretariaat contacteert.</p>' : '')
			. lwti_render_summary_html($sum, false)
			. '<p><strong>Betaling</strong><br>' . esc_html($s['betaalinfo']) . '</p>'
			. '<p>Sportieve groeten,<br>Leeuwse Wieler Toeristen</p></div>';
		wp_mail($sum['hoofd_email'], sprintf('Je inschrijving %s bij LWT', $nr), $body, ['Content-Type: text/html; charset=UTF-8']);
	}
}

/** HTML-overzicht; $voor_secretariaat toont kolomnamen, koppelingsvoorstellen en checklist. */
function lwti_render_summary_html($sum, $voor_secretariaat) {
	$td  = 'style="padding:8px 10px;border-top:1px solid #e3e4e6;vertical-align:top"';
	$th  = 'style="padding:8px 10px;text-align:left;background:#f4f5f6;font-weight:bold"';
	$h2  = 'style="font-size:16px;margin:24px 0 8px"';
	$out = '<div style="font-family:Arial,sans-serif;font-size:14px;color:#1f2328;max-width:720px">';

	if ($voor_secretariaat) {
		$out .= '<div style="border-top:4px solid #eb0029;padding-top:12px">';
		$out .= '<div style="font-size:12px;font-weight:bold;letter-spacing:1px;text-transform:uppercase;color:#c4001f">Inschrijving lidmaatschap ' . (int) $sum['jaar']
			. (!empty($sum['volgnummer']) ? ' · nr. ' . esc_html($sum['volgnummer']) : '') . '</div>';
		$out .= '<h1 style="font-size:22px;margin:6px 0">' . esc_html($sum['hoofd_naam']) . ' · ' . esc_html($sum['type']) . '</h1>';
		$out .= '<p style="margin:0;color:#3d4248">'
			. ($sum['nieuw_lid'] ? 'Nieuwe inschrijving' : 'Hoofdlid' . ($sum['lidnummer'] ? ' (lidnr. ' . esc_html($sum['lidnummer']) . ', id ' . (int) $sum['hoofd_id'] . ')' : ' (id ' . (int) $sum['hoofd_id'] . ')'))
			. ' · ingediend door ' . esc_html($sum['ingediend_door']) . ' op ' . esc_html(mysql2date('d/m/Y H:i', $sum['datum'])) . '</p></div>';
	}

	if ($voor_secretariaat && !empty($sum['waarschuwingen'])) {
		foreach ($sum['waarschuwingen'] as $w) {
			$out .= '<p style="background:#fff1de;color:#7a4200;border-radius:6px;padding:10px 12px;margin:16px 0 0;font-size:13px"><strong>Na te kijken – ' . esc_html($w['who']) . ':</strong> ' . esc_html($w['text']) . '</p>';
		}
	}

	$rows = array_filter($sum['changes'], function ($c) { return in_array($c['kind'], ['wijziging', 'rrn', 'stop', 'herinschrijving'], true); });
	if ($rows) {
		$out .= '<h2 ' . $h2 . '>' . ($voor_secretariaat ? 'Te verwerken in de ledenlijst' : 'Doorgegeven wijzigingen') . '</h2>';
		$out .= '<table cellspacing="0" cellpadding="0" style="border-collapse:collapse;width:100%;border:1px solid #e3e4e6;font-size:13px"><tr>'
			. '<th ' . $th . '>Persoon</th><th ' . $th . '>' . ($voor_secretariaat ? 'Kolom' : 'Gegeven') . '</th><th ' . $th . '>Huidig</th><th ' . $th . '>Nieuw</th></tr>';
		foreach ($rows as $c) {
			$bg   = $c['kind'] === 'stop' ? '#f0f1f2' : ($c['kind'] === 'rrn' ? '#fde3e7' : '#fff7ea');
			$who  = esc_html($c['who']) . ($voor_secretariaat && !empty($c['id']) ? '<br><span style="color:#5b6169;font-size:12px">id ' . (int) $c['id'] . '</span>' : '');
			$col  = $voor_secretariaat ? '<code>' . esc_html($c['kolom']) . '</code>' : esc_html($c['label']);
			$out .= '<tr><td ' . $td . '><strong>' . $who . '</strong></td><td ' . $td . '>' . $col . '</td>'
				. '<td ' . $td . '><span style="color:#5b6169;text-decoration:line-through">' . esc_html($c['oud']) . '</span></td>'
				. '<td style="padding:8px 10px;border-top:1px solid #e3e4e6;vertical-align:top;background:' . $bg . ';font-weight:bold">' . esc_html($c['nieuw']) . '</td></tr>';
		}
		$out .= '</table>';
	}

	if ($voor_secretariaat) {
		foreach ($sum['changes'] as $c) {
			if ($c['kind'] === 'rrn') {
				$out .= '<p style="background:#fde3e7;border-radius:6px;padding:10px 12px;font-size:13px"><strong>Let op – rijksregisternummer gecorrigeerd voor ' . esc_html($c['who']) . '.</strong> '
					. 'Het oude nummer moet ook vervangen worden in <code>link_rrn</code> van de gezinsleden, <code>lwt_users</code>, <code>activiteiten</code>, <code>punten_gebruik</code>, <code>scannings</code> en de archieftabellen (<code>aanwezigheden20xx</code>, <code>historiek</code>).</p>';
			}
		}
		if (!empty($sum['adres_gezin'])) {
			$out .= '<p style="font-size:13px;color:#3d4248">De adreswijziging van het hoofdlid geldt ook voor de gezinsleden (id ' . esc_html(implode(', ', $sum['adres_gezin'])) . ').</p>';
		}
	}

	foreach ($sum['nieuwe_leden'] as $nl) {
		$out .= '<h2 ' . $h2 . '>Nieuw' . ($sum['nieuw_lid'] && $nl === reset($sum['nieuwe_leden']) ? ' lid' : ' gezinslid') . ': ' . esc_html($nl['naam']) . '</h2>';
		$out .= '<table cellspacing="0" cellpadding="0" style="border-collapse:collapse;width:100%;border:1px solid #b9cff3;background:#f5f8fe;font-size:13px">';
		foreach ($nl['fields'] as $f) {
			$out .= '<tr><td style="padding:6px 10px;color:#3d4248;width:200px">' . esc_html($f['label']) . '</td><td style="padding:6px 10px"><strong>' . esc_html($f['waarde']) . '</strong></td></tr>';
		}
		if ($voor_secretariaat) {
			$out .= '<tr><td style="padding:6px 10px;color:#3d4248">Voorstel</td><td style="padding:6px 10px"><code>' . esc_html($nl['voorstel']) . '</code></td></tr>';
			if ($nl['bestaat']) {
				$out .= '<tr><td colspan="2" style="padding:6px 10px;color:#a3001a"><strong>' . esc_html($nl['bestaat']) . '</strong></td></tr>';
			}
		}
		$out .= '</table>';
	}

	if ($sum['ongewijzigd']) {
		$out .= '<h2 ' . $h2 . '>Bevestigd zonder wijzigingen</h2><ul style="margin:0;padding-left:20px">';
		foreach ($sum['ongewijzigd'] as $u) {
			$out .= '<li>' . esc_html($u['naam']) . ' · ' . esc_html($u['rol']) . ' · ' . esc_html($u['rijdend']) . '</li>';
		}
		$out .= '</ul>';
	}

	$out .= '<h2 ' . $h2 . '>Lidmaatschap ' . (int) $sum['jaar'] . '</h2>';
	$out .= '<p style="margin:0">' . esc_html($sum['type']) . ' · ' . esc_html($sum['count_text']) . '</p>';
	if ($voor_secretariaat) {
		$out .= '<p style="margin:4px 0 0;color:#5b6169">Akkoord persoonsgegevens: ja, op ' . esc_html($sum['consent']) . '</p>';
		if (!empty($sum['id'])) {
			$out .= '<p style="margin:16px 0 0"><a href="' . esc_url(admin_url('admin.php?page=lwti&view=' . (int) $sum['id'])) . '">Inschrijving #' . (int) $sum['id'] . ' openen in WordPress</a></p>';
		}
	}
	return $out . '</div>';
}

/* -------------------------------------------------------------------------
 * Beheer
 * ---------------------------------------------------------------------- */

function lwti_cap() {
	return apply_filters('lwti_capability', 'edit_others_posts');
}

add_action('admin_menu', function () {
	add_menu_page('Inschrijvingen', 'Inschrijvingen', lwti_cap(), 'lwti', 'lwti_admin_page', 'dashicons-id-alt', 58);
});

add_action('admin_post_lwti_status', function () {
	if (!current_user_can(lwti_cap())) {
		wp_die('Geen toegang');
	}
	$id = (int) ($_POST['id'] ?? 0);
	check_admin_referer('lwti_status_' . $id);
	$status = ($_POST['status'] ?? '') === 'verwerkt' ? 'verwerkt' : 'nieuw';
	global $wpdb;
	$wpdb->update(lwti_table(), ['status' => $status], ['id' => $id]);
	wp_safe_redirect(admin_url('admin.php?page=lwti&view=' . $id));
	exit;
});

add_action('admin_post_lwti_settings', function () {
	if (!current_user_can('manage_options')) {
		wp_die('Geen toegang');
	}
	check_admin_referer('lwti_settings');
	update_option('lwti_settings', [
		'jaar'         => max(2020, min(2100, (int) ($_POST['jaar'] ?? 0))),
		'secretariaat' => sanitize_email(wp_unslash($_POST['secretariaat'] ?? '')),
		'kopie'        => implode(', ', lwti_parse_emails(wp_unslash($_POST['kopie'] ?? ''))),
		'betaalinfo'   => sanitize_textarea_field(wp_unslash($_POST['betaalinfo'] ?? '')),
		'open'         => empty($_POST['open']) ? 0 : 1,
	]);
	wp_safe_redirect(admin_url('admin.php?page=lwti&tab=instellingen&saved=1'));
	exit;
});

function lwti_admin_page() {
	global $wpdb;
	$t = lwti_table();
	echo '<div class="wrap"><h1>Inschrijvingen</h1>';

	if (!empty($_GET['view'])) {
		$row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE id = %d", (int) $_GET['view']));
		if (!$row) {
			echo '<p>Niet gevonden.</p></div>';
			return;
		}
		$sum = json_decode($row->samenvatting, true);
		if (is_array($sum) && $row->volgnummer) {
			$sum['volgnummer'] = lwti_fmt_volgnummer($row->jaar, $row->volgnummer);
		}
		echo '<p><a href="' . esc_url(admin_url('admin.php?page=lwti&jaar=' . (int) $row->jaar)) . '">&larr; Alle inschrijvingen</a></p>';
		echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin:12px 0">';
		wp_nonce_field('lwti_status_' . (int) $row->id);
		echo '<input type="hidden" name="action" value="lwti_status"><input type="hidden" name="id" value="' . (int) $row->id . '">';
		echo 'Status: <strong>' . esc_html($row->status) . '</strong> ';
		if ($row->status === 'verwerkt') {
			echo '<button class="button" name="status" value="nieuw">Terug op "nieuw" zetten</button>';
		} else {
			echo '<button class="button button-primary" name="status" value="verwerkt">Markeer als verwerkt</button>';
		}
		echo '</form><div style="background:#fff;padding:20px;max-width:760px;border:1px solid #dcdcde">';
		echo is_array($sum) ? lwti_render_summary_html($sum, true) : '<p>Geen samenvatting.</p>';
		echo '</div></div>';
		return;
	}

	$tab = sanitize_key($_GET['tab'] ?? '');
	echo '<nav class="nav-tab-wrapper"><a class="nav-tab' . ($tab === '' ? ' nav-tab-active' : '') . '" href="' . esc_url(admin_url('admin.php?page=lwti')) . '">Overzicht</a>';
	if (current_user_can('manage_options')) {
		echo '<a class="nav-tab' . ($tab === 'instellingen' ? ' nav-tab-active' : '') . '" href="' . esc_url(admin_url('admin.php?page=lwti&tab=instellingen')) . '">Instellingen</a>';
	}
	echo '</nav>';

	if ($tab === 'instellingen' && current_user_can('manage_options')) {
		$s = lwti_settings();
		if (!empty($_GET['saved'])) {
			echo '<div class="notice notice-success"><p>Opgeslagen.</p></div>';
		}
		echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="lwti_settings">';
		wp_nonce_field('lwti_settings');
		echo '<table class="form-table">'
			. '<tr><th><label for="lwti-open">Inschrijvingen open</label></th><td><input id="lwti-open" type="checkbox" name="open" value="1"' . checked($s['open'], 1, false) . '></td></tr>'
			. '<tr><th><label for="lwti-jaar">Lidmaatschapsjaar</label></th><td><input id="lwti-jaar" type="number" name="jaar" value="' . (int) $s['jaar'] . '" class="small-text"></td></tr>'
			. '<tr><th><label for="lwti-sec">E-mail secretariaat</label></th><td><input id="lwti-sec" type="email" name="secretariaat" value="' . esc_attr($s['secretariaat']) . '" class="regular-text"></td></tr>'
			. '<tr><th><label for="lwti-cc">In kopie (Cc)</label></th><td><input id="lwti-cc" type="text" name="kopie" value="' . esc_attr($s['kopie']) . '" class="regular-text"><p class="description">Eén of meer adressen, gescheiden door komma\'s. Krijgen elke mail aan het secretariaat in kopie.</p></td></tr>'
			. '<tr><th><label for="lwti-bet">Betaalinformatie</label></th><td><textarea id="lwti-bet" name="betaalinfo" rows="3" class="large-text">' . esc_textarea($s['betaalinfo']) . '</textarea></td></tr>'
			. '</table>';
		submit_button('Opslaan');
		echo '</form></div>';
		return;
	}

	$huidig = (int) lwti_settings()['jaar'];
	$jaren  = array_map('intval', $wpdb->get_col("SELECT DISTINCT jaar FROM $t ORDER BY jaar DESC"));
	if (!in_array($huidig, $jaren, true)) {
		array_unshift($jaren, $huidig);
	}
	$jaar = isset($_GET['jaar']) && in_array((int) $_GET['jaar'], $jaren, true) ? (int) $_GET['jaar'] : $huidig;
	$rows = $wpdb->get_results($wpdb->prepare("SELECT id, jaar, volgnummer, created_at, hoofd_naam, email, status, aantal_wijzigingen FROM $t WHERE jaar = %d ORDER BY volgnummer DESC, id DESC LIMIT 1000", $jaar));
	$open = count(array_filter($rows, function ($r) { return $r->status !== 'verwerkt'; }));

	echo '<form method="get" style="margin:12px 0"><input type="hidden" name="page" value="lwti"><label for="lwti-jaarfilter">Jaar </label><select id="lwti-jaarfilter" name="jaar" onchange="this.form.submit()">';
	foreach ($jaren as $j) {
		echo '<option value="' . $j . '"' . selected($j, $jaar, false) . '>' . $j . '</option>';
	}
	echo '</select> <noscript><button class="button">Toon</button></noscript></form>';
	echo '<p>Inschrijvingen ' . $jaar . ': <strong>' . count($rows) . '</strong> · nog te verwerken: <strong>' . $open . '</strong></p>';
	echo '<table class="widefat striped"><thead><tr><th>Nr.</th><th>Datum</th><th>Hoofdlid</th><th>E-mail</th><th>Wijzigingen</th><th>Status</th></tr></thead><tbody>';
	foreach ($rows as $r) {
		$url = admin_url('admin.php?page=lwti&view=' . (int) $r->id);
		echo '<tr><td><a href="' . esc_url($url) . '"><strong>' . esc_html(lwti_fmt_volgnummer($r->jaar, $r->volgnummer)) . '</strong></a></td><td>' . esc_html(mysql2date('d/m/Y H:i', $r->created_at)) . '</td>'
			. '<td><a href="' . esc_url($url) . '">' . esc_html($r->hoofd_naam) . '</a></td><td>' . esc_html($r->email) . '</td>'
			. '<td>' . (int) $r->aantal_wijzigingen . '</td><td>' . esc_html($r->status) . '</td></tr>';
	}
	if (!$rows) {
		echo '<tr><td colspan="6">Nog geen inschrijvingen.</td></tr>';
	}
	echo '</tbody></table></div>';
}
