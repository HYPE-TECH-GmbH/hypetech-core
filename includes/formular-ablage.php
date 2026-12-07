<?php
/**
 * Befristete Ablage für Uploads im Modus „link“ (Plan 2026-12-07-formulare, Teil 5).
 *
 * - Ort: wp-content/uploads/hypetech-formulare/ (gesperrt per .htaccess, LiteSpeed/Apache) oder – für Server ohne
 *   .htaccess (nginx) bzw. außerhalb des Web-Roots – die Konstante HYPETECH_FORMULAR_ABLAGE in wp-config.php.
 * - Je Absendung ein Ordner mit 32 zufälligen Hex-Zeichen und einer Datei .ablauf (Unix-Zeit des Ablaufs).
 * - Abruf nur über den signierten Link GET /wp-json/hypetech/v1/datei/<ordner>/<datei>?e=<ablauf>&s=<signatur>.
 * - Löschen: täglich per WP-Cron und zusätzlich höchstens stündlich bei neuen Absendungen (falls Cron nicht läuft).
 *
 * @package HypetechCore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Basisordner der Ablage (ohne Schrägstrich am Ende).
 */
function hypetech_formular_ablage_basis(): string {
	if ( defined( 'HYPETECH_FORMULAR_ABLAGE' ) && '' !== (string) HYPETECH_FORMULAR_ABLAGE ) {
		return untrailingslashit( (string) HYPETECH_FORMULAR_ABLAGE );
	}
	$uploads = wp_upload_dir( null, false );
	return untrailingslashit( $uploads['basedir'] ) . '/hypetech-formulare';
}

/**
 * Basisordner anlegen und gegen direkten Abruf sperren.
 */
function hypetech_formular_ablage_schuetzen(): bool {
	$basis = hypetech_formular_ablage_basis();
	if ( ! wp_mkdir_p( $basis ) ) {
		return false;
	}
	$dateien = array(
		'.htaccess' => "# HYPE:TECH – Formular-Uploads nur über signierte Links\nRequire all denied\n<IfModule !mod_authz_core.c>\n\tDeny from all\n</IfModule>\nOptions -Indexes\n",
		'index.php' => "<?php\n// Stille ist Gold.\n",
	);
	foreach ( $dateien as $name => $inhalt ) {
		if ( ! is_file( $basis . '/' . $name ) && false === file_put_contents( $basis . '/' . $name, $inhalt ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			return false;
		}
	}
	return true;
}

/**
 * Neuen Ordner für eine Absendung anlegen.
 *
 * @param int $ablauf Unix-Zeit, ab der die Dateien gelöscht werden.
 * @return string|WP_Error Pfad des Ordners.
 */
function hypetech_formular_ablage_neu( int $ablauf ) {
	if ( ! hypetech_formular_ablage_schuetzen() ) {
		return new WP_Error( 'hypetech_upload', 'Ablage nicht beschreibbar' );
	}
	hypetech_formular_ablage_aufraeumen( true );
	if ( ! wp_next_scheduled( 'hypetech_formular_aufraeumen' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'hypetech_formular_aufraeumen' );
	}
	$ordner = hypetech_formular_ablage_basis() . '/' . bin2hex( random_bytes( 16 ) );
	if ( ! wp_mkdir_p( $ordner ) ) {
		return new WP_Error( 'hypetech_upload', 'Ablage-Ordner nicht anlegbar' );
	}
	chmod( $ordner, 0750 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	file_put_contents( $ordner . '/index.php', "<?php\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	file_put_contents( $ordner . '/.ablauf', (string) $ablauf ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	return $ordner;
}

/**
 * Signatur eines Download-Links (Ordner, Datei und Ablauf sind abgedeckt).
 */
function hypetech_formular_signatur( string $ordner, string $datei, int $ablauf ): string {
	return substr( hash_hmac( 'sha256', $ordner . '/' . $datei . '|' . $ablauf, wp_salt( 'auth' ) ), 0, 32 );
}

/**
 * Signierter Download-Link.
 */
function hypetech_formular_download_url( string $ordner, string $datei, int $ablauf ): string {
	return add_query_arg(
		array(
			'e' => $ablauf,
			's' => hypetech_formular_signatur( $ordner, $datei, $ablauf ),
		),
		rest_url( 'hypetech/v1/datei/' . $ordner . '/' . rawurlencode( $datei ) )
	);
}

/**
 * Abgelaufene Ordner löschen.
 *
 * @param bool $gedrosselt true = höchstens einmal pro Stunde (Aufruf bei neuen Absendungen).
 * @return int Anzahl gelöschter Ordner.
 */
function hypetech_formular_ablage_aufraeumen( bool $gedrosselt = false ): int {
	if ( $gedrosselt ) {
		if ( get_transient( 'hypetech_formular_aufgeraeumt' ) ) {
			return 0;
		}
		set_transient( 'hypetech_formular_aufgeraeumt', 1, HOUR_IN_SECONDS );
	}
	$geloescht = 0;
	foreach ( hypetech_formular_ablage_ordner() as $ordner => $ablauf ) {
		if ( $ablauf <= time() ) {
			hypetech_formular_ordner_loeschen( $ordner );
			++$geloescht;
		}
	}
	return $geloescht;
}
add_action( 'hypetech_formular_aufraeumen', 'hypetech_formular_ablage_aufraeumen' );

/**
 * Alle Ablage-Ordner mit Ablaufzeit (fehlende .ablauf-Datei = abgelaufen).
 *
 * @return array<string,int> Pfad => Ablauf.
 */
function hypetech_formular_ablage_ordner(): array {
	$basis = hypetech_formular_ablage_basis();
	if ( ! is_dir( $basis ) ) {
		return array();
	}
	$out = array();
	foreach ( (array) scandir( $basis ) as $name ) {
		if ( preg_match( '/^[a-f0-9]{32}$/', (string) $name ) && is_dir( $basis . '/' . $name ) ) {
			$datei              = $basis . '/' . $name . '/.ablauf';
			$out[ $basis . '/' . $name ] = is_file( $datei ) ? (int) file_get_contents( $datei ) : 0; // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
	}
	return $out;
}

/**
 * Für den Status-Endpunkt: nur Zahlen, keine Namen.
 *
 * @return array{ordner: int, abgelaufen: int, cron: bool}
 */
function hypetech_formular_ablage_stand(): array {
	$ordner = hypetech_formular_ablage_ordner();
	return array(
		'ordner'     => count( $ordner ),
		'abgelaufen' => count( array_filter( $ordner, static fn( $a ) => $a <= time() ) ),
		'cron'       => (bool) wp_next_scheduled( 'hypetech_formular_aufraeumen' ),
	);
}

/**
 * Download: GET /wp-json/hypetech/v1/datei/<ordner>/<datei>?e=<ablauf>&s=<signatur>.
 * Ungültige, manipulierte oder abgelaufene Links bekommen immer dieselbe 404-Antwort.
 */
add_action(
	'rest_api_init',
	static function (): void {
		register_rest_route(
			'hypetech/v1',
			'/datei/(?P<ordner>[a-f0-9]{32})/(?P<datei>[^/]+)',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => 'hypetech_formular_download',
			)
		);
	}
);

/**
 * Liefert die Datei aus oder einen 404-Fehler.
 *
 * @param WP_REST_Request $request Anfrage.
 * @return WP_Error|void
 */
function hypetech_formular_download( WP_REST_Request $request ) {
	$nicht = new WP_Error( 'hypetech_datei', hypetech_t( 'Der Link ist ungültig oder abgelaufen.', 'The link is invalid or has expired.' ), array( 'status' => 404 ) );
	if ( hypetech_rate_limited( 'datei', 60, HOUR_IN_SECONDS ) ) {
		return new WP_Error( 'hypetech_datei', hypetech_t( 'Zu viele Abrufe. Bitte später erneut versuchen.', 'Too many requests. Please try again later.' ), array( 'status' => 429 ) );
	}
	$ordner = (string) $request['ordner'];
	$datei  = (string) $request['datei'];
	$ablauf = (int) $request->get_param( 'e' );
	$sig    = (string) $request->get_param( 's' );

	if ( $ablauf < time() || ! hash_equals( hypetech_formular_signatur( $ordner, $datei, $ablauf ), $sig ) ) {
		return $nicht;
	}
	if ( '' === $datei || str_starts_with( $datei, '.' ) || preg_match( '#[/\\\\\x00]#', $datei ) || 'index.php' === $datei ) {
		return $nicht;
	}
	$basis = realpath( hypetech_formular_ablage_basis() . '/' . $ordner );
	$pfad  = $basis ? realpath( $basis . '/' . $datei ) : false;
	if ( ! $pfad || dirname( $pfad ) !== $basis || ! is_file( $pfad ) ) {
		return $nicht;
	}
	$gespeichert = (int) file_get_contents( $basis . '/.ablauf' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	if ( $gespeichert < time() ) {
		return $nicht;
	}

	$mime = class_exists( 'finfo' ) ? (string) ( new finfo( FILEINFO_MIME_TYPE ) )->file( $pfad ) : 'application/octet-stream';
	nocache_headers();
	header( 'Cache-Control: no-store, private, max-age=0' );
	header( 'X-LiteSpeed-Cache-Control: no-cache' );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'X-Robots-Tag: noindex, nofollow' );
	header( 'Content-Type: ' . ( '' !== $mime ? $mime : 'application/octet-stream' ) );
	header( 'Content-Length: ' . filesize( $pfad ) );
	header( sprintf( "Content-Disposition: attachment; filename=\"%s\"; filename*=UTF-8''%s", preg_replace( '/[^A-Za-z0-9._-]/', '_', $datei ), rawurlencode( $datei ) ) );
	readfile( $pfad ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	exit;
}
