<?php
/**
 * Formular-Block hypetech/formular: Registrierung, Prüfung der Eingaben, Versand per Mail, REST + Fallback ohne JS.
 * Schema und Sichtbarkeit: includes/forms.php. Plan 2026-12-07-formulare, Teil 2.
 * Speichert NICHTS in der Datenbank. Keine Logs mit personenbezogenen Daten.
 * Datei-Uploads: includes/formular-dateien.php.
 *
 * @package HypetechCore
 */

defined( 'ABSPATH' ) || exit;

/** Standard-Höchstlängen je Feldart (Zeichen), wenn das Feld kein max nennt. */
const HYPETECH_FORMULAR_LAENGE = array(
	'text'     => 200,
	'email'    => 200,
	'tel'      => 50,
	'textarea' => 5000,
);

/** Harte Obergrenze für jedes Textfeld. */
const HYPETECH_FORMULAR_LAENGE_MAX = 10000;

add_action(
	'init',
	static function (): void {
		// Sichtbarkeitslogik (gleiche Regeln wie hypetech_form_sichtbar), Abhängigkeit von blocks/formular/view.js.
		wp_register_script( 'hypetech-formular-logik', plugins_url( 'assets/formular-logik.js', HYPETECH_CORE_FILE ), array(), HYPETECH_CORE_VERSION, array( 'in_footer' => true ) );
		register_block_type( HYPETECH_CORE_DIR . '/blocks/formular' );
	}
);

/**
 * Editor: Formular-Definitionen (nur Aufbau und Beschriftungen) für die Vorschau im Block.
 */
add_action(
	'enqueue_block_editor_assets',
	static function (): void {
		$handle = generate_block_asset_handle( 'hypetech/formular', 'editorScript' );
		$liste  = array();
		foreach ( (array) get_option( 'hypetech_formulare', array() ) as $id => $form ) {
			$schritte = array();
			foreach ( (array) ( $form['schritte'] ?? array() ) as $s ) {
				$schritte[] = array(
					'titel'  => (string) ( $s['titel'] ?? '' ),
					'wenn'   => ! empty( $s['wenn'] ),
					'felder' => array_map(
						static fn( $f ) => array(
							'label'   => (string) ( 'hinweis' === $f['typ'] ? ( $f['text'] ?? '' ) : ( $f['label'] ?? '' ) ),
							'typ'     => (string) $f['typ'],
							'pflicht' => ! empty( $f['pflicht'] ),
							'wenn'    => ! empty( $f['wenn'] ),
						),
						(array) ( $s['felder'] ?? array() )
					),
				);
			}
			$liste[ $id ] = array(
				'betreff'  => (string) ( $form['betreff'] ?? '' ),
				'schritte' => $schritte,
			);
		}
		$daten = array(
			'formulare'   => (object) $liste,
			'darfWaehlen' => current_user_can( 'manage_options' ),
		);
		wp_add_inline_script( $handle, 'window.hypetechFormulare = ' . wp_json_encode( $daten ) . ';', 'before' );
	}
);

/**
 * Werte aus der Anfrage holen und säubern (nur Felder des Formulars).
 * Datei-Felder: Liste der Dateinamen (für Bedingungen wie gefuellt), die Dateien selbst in $dateien.
 *
 * @param array $form    Formular.
 * @param array $input   POST-Daten.
 * @param array $dateien Feldname => Liste aus hypetech_formular_dateien_liste().
 * @return array<string, string|string[]>
 */
function hypetech_formular_werte( array $form, array $input, array $dateien = array() ): array {
	$werte = array();
	foreach ( $form['schritte'] as $schritt ) {
		foreach ( $schritt['felder'] as $feld ) {
			$name = $feld['name'];
			$roh  = $input[ $name ] ?? '';
			switch ( $feld['typ'] ) {
				case 'hinweis':
					break;
				case 'datei':
					if ( isset( $dateien[ $name ] ) ) {
						$werte[ $name ] = array_map( static fn( $d ) => hypetech_formular_dateiname( $d['name'] ), $dateien[ $name ] );
					}
					break;
				case 'checkboxen':
					$werte[ $name ] = is_array( $roh ) ? array_values( array_filter( array_map( static fn( $v ) => is_scalar( $v ) ? sanitize_text_field( (string) $v ) : '', $roh ), 'strlen' ) ) : array();
					break;
				case 'checkbox':
					$werte[ $name ] = ! is_array( $roh ) && '' !== trim( (string) $roh ) ? '1' : '';
					break;
				case 'textarea':
					$werte[ $name ] = is_scalar( $roh ) ? sanitize_textarea_field( (string) $roh ) : '';
					break;
				default:
					$werte[ $name ] = is_scalar( $roh ) ? sanitize_text_field( (string) $roh ) : '';
			}
		}
	}
	return $werte;
}

/**
 * Ein sichtbares Feld prüfen. Gibt die Fehlermeldung zurück oder ''.
 *
 * @param array           $feld Feld-Definition.
 * @param string|string[] $wert Gesäuberter Wert.
 */
function hypetech_formular_feld_fehler( array $feld, $wert ): string {
	$typ  = $feld['typ'];
	$leer = array() === hypetech_form_liste( $wert );
	if ( $leer ) {
		if ( empty( $feld['pflicht'] ) ) {
			return '';
		}
		if ( in_array( $typ, array( 'auswahl', 'radio', 'checkboxen' ), true ) ) {
			return hypetech_t( 'Bitte wählen Sie aus.', 'Please make a selection.' );
		}
		if ( 'checkbox' === $typ ) {
			return hypetech_t( 'Bitte bestätigen Sie dieses Feld.', 'Please confirm this field.' );
		}
		return hypetech_t( 'Bitte füllen Sie dieses Feld aus.', 'Please fill in this field.' );
	}

	switch ( $typ ) {
		case 'email':
			if ( ! is_email( $wert ) ) {
				return hypetech_t( 'Bitte geben Sie eine gültige E-Mail-Adresse an.', 'Please enter a valid email address.' );
			}
			break;
		case 'tel':
			if ( ! preg_match( '/^[0-9 +()\/.\-]{3,}$/', $wert ) ) {
				return hypetech_t( 'Bitte geben Sie eine gültige Telefonnummer an.', 'Please enter a valid phone number.' );
			}
			break;
		case 'zahl':
			$zahl = str_replace( ',', '.', $wert );
			if ( ! is_numeric( $zahl ) ) {
				return hypetech_t( 'Bitte geben Sie eine Zahl an.', 'Please enter a number.' );
			}
			if ( isset( $feld['min'] ) && (float) $zahl < $feld['min'] ) {
				/* translators: %s: Mindestwert */
				return sprintf( hypetech_t( 'Bitte mindestens %s angeben.', 'Please enter at least %s.' ), $feld['min'] );
			}
			if ( isset( $feld['max'] ) && (float) $zahl > $feld['max'] ) {
				/* translators: %s: Höchstwert */
				return sprintf( hypetech_t( 'Bitte höchstens %s angeben.', 'Please enter at most %s.' ), $feld['max'] );
			}
			return '';
		case 'datum':
			$teile = preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $wert, $m ) ? $m : null;
			if ( ! $teile || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
				return hypetech_t( 'Bitte geben Sie ein gültiges Datum an.', 'Please enter a valid date.' );
			}
			if ( ( isset( $feld['min'] ) && $wert < $feld['min'] ) || ( isset( $feld['max'] ) && $wert > $feld['max'] ) ) {
				return hypetech_t( 'Dieses Datum ist nicht möglich.', 'This date is not available.' );
			}
			return '';
		case 'auswahl':
		case 'radio':
			return in_array( $wert, $feld['optionen'], true ) ? '' : hypetech_t( 'Bitte wählen Sie eine der Möglichkeiten.', 'Please choose one of the options.' );
		case 'checkboxen':
			return array_diff( $wert, $feld['optionen'] ) ? hypetech_t( 'Bitte wählen Sie nur aus den Möglichkeiten.', 'Please choose only from the options.' ) : '';
		case 'checkbox':
			return '';
	}

	// Textlängen (text, email, tel, textarea).
	$laenge = mb_strlen( $wert );
	$max    = min( HYPETECH_FORMULAR_LAENGE_MAX, (int) ( $feld['max'] ?? HYPETECH_FORMULAR_LAENGE[ $typ ] ?? 200 ) );
	if ( $laenge > $max ) {
		/* translators: %s: Zeichenzahl */
		return sprintf( hypetech_t( 'Bitte höchstens %s Zeichen.', 'Please use at most %s characters.' ), number_format_i18n( $max ) );
	}
	if ( isset( $feld['min'] ) && $laenge < (int) $feld['min'] ) {
		/* translators: %s: Zeichenzahl */
		return sprintf( hypetech_t( 'Bitte mindestens %s Zeichen.', 'Please use at least %s characters.' ), number_format_i18n( (int) $feld['min'] ) );
	}
	return '';
}

/**
 * Verarbeitet eine Absendung. Gibt ['ok' => bool, 'message' => string, 'errors' => [feld => text]] zurück.
 */
function hypetech_formular_process( string $id, array $input, array $files = array() ): array {
	$fail = static fn( string $msg, array $errors = array() ) => array( 'ok' => false, 'message' => $msg, 'errors' => $errors );

	if ( ! empty( $input['website'] ) ) {
		return array( 'ok' => true, 'message' => '', 'errors' => array() ); // Honeypot.
	}
	if ( ! hypetech_contact_token_ok( (string) ( $input['_ht'] ?? '' ) ) ) {
		return $fail( hypetech_t( 'Das Formular wurde zu schnell abgeschickt. Bitte versuchen Sie es in ein paar Sekunden erneut.', 'The form was sent too quickly. Please try again in a few seconds.' ) );
	}
	// Mehr Spielraum als beim Kontaktformular: bei mehreren Schritten sind Korrekturen häufiger.
	if ( hypetech_rate_limited( 'formular', 10, 10 * MINUTE_IN_SECONDS ) ) {
		return $fail( hypetech_t( 'Zu viele Anfragen in kurzer Zeit. Bitte versuchen Sie es später erneut oder rufen Sie uns an.', 'Too many requests in a short time. Please try again later or give us a call.' ) );
	}
	$form = hypetech_form_get( $id );
	if ( ! $form ) {
		return $fail( hypetech_t( 'Dieses Formular gibt es nicht mehr. Bitte laden Sie die Seite neu.', 'This form no longer exists. Please reload the page.' ) );
	}

	// Dateien nur für Datei-Felder eines Formulars mit Uploads; alles andere in $_FILES wird ignoriert.
	$dateien = array();
	if ( hypetech_formular_hat_uploads( $form ) ) {
		foreach ( $form['schritte'] as $schritt ) {
			foreach ( $schritt['felder'] as $feld ) {
				if ( 'datei' === $feld['typ'] ) {
					$dateien[ $feld['name'] ] = hypetech_formular_dateien_liste( $files, $feld['name'] );
				}
			}
		}
	}

	$werte    = hypetech_formular_werte( $form, $input, $dateien );
	$sichtbar = hypetech_form_sichtbar( $form, $werte );
	$errors   = array();
	$gesamt   = 0;
	$erstes   = '';
	foreach ( $form['schritte'] as $schritt ) {
		foreach ( $schritt['felder'] as $feld ) {
			$name = $feld['name'];
			if ( empty( $sichtbar['felder'][ $name ] ) || ! array_key_exists( $name, $werte ) ) {
				continue;
			}
			if ( 'datei' === $feld['typ'] ) {
				$fehler  = hypetech_formular_dateien_fehler( $feld, $dateien[ $name ] );
				$gesamt += array_sum( array_column( $dateien[ $name ], 'size' ) );
				$erstes  = '' === $erstes && $dateien[ $name ] ? $name : $erstes;
			} else {
				$fehler = hypetech_formular_feld_fehler( $feld, $werte[ $name ] );
			}
			if ( '' !== $fehler ) {
				$errors[ $name ] = $fehler;
			}
		}
	}
	if ( '' !== $erstes && ! isset( $errors[ $erstes ] ) && $gesamt > hypetech_formular_max_gesamt( $form ) ) {
		/* translators: %s: Größe */
		$errors[ $erstes ] = sprintf( hypetech_t( 'Die Dateien sind zusammen zu groß (höchstens %s).', 'The files are too large in total (at most %s).' ), size_format( hypetech_formular_max_gesamt( $form ), 0 ) );
	}
	if ( '' !== $form['einwilligung'] && empty( $input['_einwilligung'] ) ) {
		$errors['_einwilligung'] = hypetech_t( 'Bitte stimmen Sie zu, damit wir Ihre Anfrage bearbeiten können.', 'Please give your consent so we can process your request.' );
	}
	if ( $errors ) {
		return $fail( hypetech_t( 'Bitte prüfen Sie die markierten Felder.', 'Please check the highlighted fields.' ), $errors );
	}

	$nicht_gesendet = hypetech_t( 'Die Anfrage konnte gerade nicht versendet werden. Bitte rufen Sie uns an oder schreiben Sie uns direkt eine E-Mail.', 'Your request could not be sent right now. Please call us or email us directly.' );
	$anhaenge       = hypetech_formular_anhaenge( $form, $sichtbar, $dateien );
	if ( is_wp_error( $anhaenge ) ) {
		return $fail( $nicht_gesendet );
	}
	$ok = false;
	try {
		$mail = hypetech_formular_mail( $id, $form, $werte, $sichtbar, (string) ( $input['_seite'] ?? '' ), $anhaenge['texte'] );
		$ok   = wp_mail( $mail['an'], $mail['betreff'], $mail['text'], $mail['header'], $anhaenge['pfade'] );
	} finally {
		// Mail-Anhänge nie auf dem Server lassen – auch nicht, wenn der Versand scheitert.
		hypetech_formular_ordner_loeschen( $anhaenge['ordner'] );
		// Modus „link“: ohne Mail kennt niemand den Link → Dateien sofort löschen.
		if ( ! $ok ) {
			hypetech_formular_ordner_loeschen( $anhaenge['ablage'] );
		}
	}
	return $ok ? array( 'ok' => true, 'message' => '', 'errors' => array() ) : $fail( $nicht_gesendet );
}

/**
 * Mail zusammenbauen: nur sichtbare, ausgefüllte Felder in Formular-Reihenfolge.
 *
 * @return array{an: string, betreff: string, text: string, header: string[]}
 */
function hypetech_formular_mail( string $id, array $form, array $werte, array $sichtbar, string $seite, array $anhaenge = array() ): array {
	$an = is_email( $form['empfaenger'] ) ? $form['empfaenger'] : sanitize_email( (string) get_option( 'hypetech_contact_recipient', '' ) );
	if ( ! is_email( $an ) ) {
		$an = get_option( 'admin_email' );
	}
	$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$titel   = '' !== $form['betreff'] ? $form['betreff'] : 'Neue Anfrage';
	$name    = isset( $werte['name'] ) && ! empty( $sichtbar['felder']['name'] ) && is_string( $werte['name'] ) ? $werte['name'] : '';
	$betreff = sprintf( '%s über %s', $titel, $site ) . ( '' !== $name ? ' von ' . $name : '' );

	$mehrere    = count( $form['schritte'] ) > 1;
	$abschnitte = array();
	$antwort    = '';
	foreach ( $form['schritte'] as $i => $schritt ) {
		if ( empty( $sichtbar['schritte'][ $i ] ) ) {
			continue;
		}
		$zeilen = array();
		foreach ( $schritt['felder'] as $feld ) {
			$n = $feld['name'];
			if ( empty( $sichtbar['felder'][ $n ] ) || ! array_key_exists( $n, $werte ) ) {
				continue;
			}
			$liste = hypetech_form_liste( $werte[ $n ] );
			if ( ! $liste ) {
				continue;
			}
			if ( 'datei' === $feld['typ'] ) {
				if ( empty( $anhaenge[ $n ] ) ) {
					continue;
				}
				$wert = $anhaenge[ $n ];
			} elseif ( 'checkbox' === $feld['typ'] ) {
				$wert = 'ja';
			} elseif ( 'checkboxen' === $feld['typ'] ) {
				$wert = implode( ', ', $liste );
			} else {
				$wert = (string) $werte[ $n ];
			}
			if ( ! empty( $feld['antwort_an'] ) && is_email( $wert ) ) {
				$antwort = $wert;
			}
			$label    = '' !== $feld['label'] ? $feld['label'] : $n;
			// Mehrzeilige Texte mit Leerzeile davor und danach (am Abschnittsrand entfernt).
			$zeilen[] = 'textarea' === $feld['typ'] || str_contains( $wert, "\n" ) ? "\n{$label}:\n{$wert}\n" : "{$label}: {$wert}";
		}
		if ( $zeilen ) {
			$kopf         = $mehrere && '' !== $schritt['titel'] ? '== ' . $schritt['titel'] . " ==\n" : '';
			$abschnitte[] = $kopf . preg_replace( "/\n{3,}/", "\n\n", trim( implode( "\n", $zeilen ), "\n" ) );
		}
	}
	if ( '' !== $form['einwilligung'] ) {
		$abschnitte[] = 'Einwilligung: erteilt („' . $form['einwilligung'] . '“)';
	}

	$seite = hypetech_formular_seite( $seite );
	$text  = "Neue Anfrage über das Formular „{$titel}“\n\n"
		. implode( "\n\n", $abschnitte )
		. "\n\n—\nGesendet von {$seite}"
		. ( '' !== $antwort ? "\nAntworten Sie direkt auf diese Mail, um dem Absender zu antworten." : '' );

	$header = array( 'Content-Type: text/plain; charset=UTF-8' );
	if ( '' !== $antwort ) {
		$header[] = '' !== $name
			? sprintf( 'Reply-To: %s <%s>', str_replace( array( "\r", "\n", '<', '>', '"', ',' ), '', $name ), $antwort )
			: 'Reply-To: ' . $antwort;
	}
	$header = array_merge( $header, hypetech_formular_bcc_header( (string) $an ) );
	return array(
		'an'      => $an,
		'betreff' => $betreff,
		'text'    => $text,
		'header'  => $header,
	);
}

/**
 * REST: POST /wp-json/hypetech/v1/formular/<id> (Absenden ohne Neuladen).
 */
add_action(
	'rest_api_init',
	static function (): void {
		register_rest_route(
			'hypetech/v1',
			'/formular/(?P<id>[a-z0-9-]{1,40})',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => static function ( WP_REST_Request $request ) {
					$result = hypetech_formular_process( (string) $request['id'], (array) $request->get_body_params(), (array) $request->get_file_params() );
					return new WP_REST_Response( $result, $result['ok'] ? 200 : 422 );
				},
			)
		);
	}
);

/**
 * Fallback ohne JavaScript: normales POST an admin-post.php, danach Weiterleitung zurück zum Formular.
 */
function hypetech_formular_admin_post(): void {
	$input  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- öffentliches Formular, eigener Spamschutz.
	$id     = sanitize_key( (string) ( $input['formular'] ?? '' ) );
	$result = hypetech_formular_process( $id, $input, $_FILES ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	// Zurück zur Formularseite: Referer, sonst das versteckte Feld _seite (Browser ohne Referer), sonst Startseite.
	$seite  = hypetech_formular_seite( (string) ( $input['_seite'] ?? '' ) );
	$back   = wp_get_referer() ? wp_get_referer() : $seite;
	$back   = remove_query_arg( array( 'ht_formular', 'ht_status', 'ht_msg' ), $back );
	$args   = array(
		'ht_formular' => $id,
		'ht_status'   => $result['ok'] ? 'ok' : 'fehler',
	);
	if ( ! $result['ok'] ) {
		$args['ht_msg'] = rawurlencode( mb_substr( $result['message'] . ' ' . implode( ' ', $result['errors'] ), 0, 600 ) );
	}
	wp_safe_redirect( add_query_arg( $args, $back ) . '#formular-' . $id, 303 );
	exit;
}
add_action( 'admin_post_nopriv_hypetech_formular', 'hypetech_formular_admin_post' );
add_action( 'admin_post_hypetech_formular', 'hypetech_formular_admin_post' );

/**
 * Laufende Nummer der Formular-Blöcke auf einer Seite (eindeutige IDs bei mehreren Formularen).
 */
function hypetech_formular_nr(): int {
	static $nr = 0;
	return ++$nr;
}

/**
 * Adresse der Formularseite aus dem versteckten Feld _seite: nur Adressen dieser Website, sonst die Startseite.
 */
function hypetech_formular_seite( string $url ): string {
	$url = wp_validate_redirect( esc_url_raw( $url ), '' );
	return '' !== $url ? $url : home_url( '/' );
}
