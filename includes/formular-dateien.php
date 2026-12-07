<?php
/**
 * Datei-Uploads für hypetech/formular (Plan 2026-12-07-formulare, Teile 4 und 5).
 * Modus „anhang“: Dateien werden geprüft (Endung + Inhalt), in einen privaten Temp-Ordner verschoben, an die Mail
 * gehängt und direkt danach gelöscht – auch wenn der Versand scheitert. Nichts bleibt auf dem Server.
 * Modus „link“: Dateien liegen befristet in einer geschützten Ablage (includes/formular-ablage.php), die Mail enthält
 * signierte Download-Links; nach link_tage werden sie automatisch gelöscht.
 *
 * @package HypetechCore
 */

defined( 'ABSPATH' ) || exit;

/** Gesamtgrenze im Modus „anhang“ (Mailgröße). */
const HYPETECH_FORM_MAX_MB_ANHANG = 10;

/** Höchstzahl Dateien je Feld. */
const HYPETECH_FORM_MAX_DATEIEN = 10;

/** Erlaubte Inhalte (MIME laut finfo) je Endung. */
const HYPETECH_FORM_MIME = array(
	'pdf'  => array( 'application/pdf' ),
	'jpg'  => array( 'image/jpeg' ),
	'jpeg' => array( 'image/jpeg' ),
	'png'  => array( 'image/png' ),
	'webp' => array( 'image/webp' ),
	'heic' => array( 'image/heic', 'image/heif', 'image/heic-sequence', 'image/heif-sequence' ),
	'docx' => array( 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip' ),
	'xlsx' => array( 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip' ),
	'txt'  => array( 'text/plain' ),
	'zip'  => array( 'application/zip', 'application/x-zip-compressed' ),
);

/**
 * Hat das Formular Datei-Felder, die verarbeitet werden?
 */
function hypetech_formular_hat_uploads( array $form ): bool {
	if ( ! in_array( $form['uploads'] ?? '', array( 'anhang', 'link' ), true ) ) {
		return false;
	}
	foreach ( $form['schritte'] as $schritt ) {
		foreach ( $schritt['felder'] as $feld ) {
			if ( 'datei' === $feld['typ'] ) {
				return true;
			}
		}
	}
	return false;
}

/**
 * Höchstgröße je Datei in Bytes: Feld-Grenze, aber nie mehr als das Hosting annimmt.
 */
function hypetech_formular_max_bytes( array $feld ): int {
	return (int) min( (float) $feld['max_mb'] * MB_IN_BYTES, wp_max_upload_size() );
}

/**
 * Gesamtgrenze aller Dateien einer Absendung in Bytes: „anhang“ = Mailgröße, „link“ = was das Hosting je Anfrage annimmt.
 */
function hypetech_formular_max_gesamt( array $form ): int {
	$post = wp_convert_hr_to_bytes( (string) ini_get( 'post_max_size' ) );
	$post = $post > 0 ? $post : wp_max_upload_size();
	return 'link' === ( $form['uploads'] ?? '' ) ? (int) $post : (int) min( HYPETECH_FORM_MAX_MB_ANHANG * MB_IN_BYTES, $post );
}

/**
 * Dateien eines Felds aus $_FILES bzw. get_file_params() als Liste holen. Leere Auswahl wird übersprungen.
 *
 * @param array  $files $_FILES-artige Struktur.
 * @param string $name  Feldname (Formularfeld heißt name[]).
 * @return array<int, array{name: string, tmp: string, size: int, error: int}>
 */
function hypetech_formular_dateien_liste( array $files, string $name ): array {
	$f = $files[ $name ] ?? null;
	if ( ! is_array( $f ) || ! isset( $f['name'], $f['tmp_name'], $f['error'], $f['size'] ) ) {
		return array();
	}
	$out = array();
	foreach ( (array) $f['name'] as $i => $original ) {
		$fehler = (int) ( is_array( $f['error'] ) ? ( $f['error'][ $i ] ?? UPLOAD_ERR_NO_FILE ) : $f['error'] );
		if ( UPLOAD_ERR_NO_FILE === $fehler || is_array( $original ) ) {
			continue;
		}
		$out[] = array(
			'name'  => (string) $original,
			'tmp'   => (string) ( is_array( $f['tmp_name'] ) ? ( $f['tmp_name'][ $i ] ?? '' ) : $f['tmp_name'] ),
			'size'  => (int) ( is_array( $f['size'] ) ? ( $f['size'][ $i ] ?? 0 ) : $f['size'] ),
			'error' => $fehler,
		);
	}
	return $out;
}

/**
 * Sauberer Dateiname mit kleingeschriebener Endung (für Mail-Anhang und Prüfung).
 */
function hypetech_formular_dateiname( string $original ): string {
	$name = sanitize_file_name( wp_basename( $original ) );
	$ext  = strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) );
	$basis = (string) pathinfo( $name, PATHINFO_FILENAME );
	$basis = '' !== $basis ? mb_substr( $basis, 0, 80 ) : 'datei';
	return '' !== $ext ? $basis . '.' . $ext : $basis;
}

/**
 * Passt der Inhalt zur Endung? Prüft den tatsächlichen Dateiinhalt (finfo), nicht die Angabe des Browsers.
 */
function hypetech_formular_inhalt_ok( string $pfad, string $ext ): bool {
	if ( ! class_exists( 'finfo' ) || ! isset( HYPETECH_FORM_MIME[ $ext ] ) ) {
		return false;
	}
	$mime = ( new finfo( FILEINFO_MIME_TYPE ) )->file( $pfad );
	if ( in_array( $mime, HYPETECH_FORM_MIME[ $ext ], true ) ) {
		return true;
	}
	// Ältere libmagic kennt HEIC nicht: Kopf „ftyp“ + Marke prüfen.
	if ( 'heic' === $ext && 'application/octet-stream' === $mime ) {
		$kopf = (string) file_get_contents( $pfad, false, null, 4, 8 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return (bool) preg_match( '/^ftyp(heic|heix|hevc|hevx|mif1|msf1)$/', $kopf );
	}
	return false;
}

/**
 * Dateien eines sichtbaren Felds prüfen. Gibt die Fehlermeldung zurück oder ''.
 *
 * @param array $feld    Feld-Definition.
 * @param array $dateien Liste aus hypetech_formular_dateien_liste().
 */
function hypetech_formular_dateien_fehler( array $feld, array $dateien ): string {
	if ( ! $dateien ) {
		return empty( $feld['pflicht'] ) ? '' : hypetech_t( 'Bitte wählen Sie eine Datei aus.', 'Please choose a file.' );
	}
	if ( empty( $feld['mehrere'] ) && count( $dateien ) > 1 ) {
		return hypetech_t( 'Bitte wählen Sie nur eine Datei aus.', 'Please choose only one file.' );
	}
	if ( count( $dateien ) > HYPETECH_FORM_MAX_DATEIEN ) {
		/* translators: %d: Anzahl */
		return sprintf( hypetech_t( 'Bitte höchstens %d Dateien.', 'Please choose at most %d files.' ), HYPETECH_FORM_MAX_DATEIEN );
	}
	$max = hypetech_formular_max_bytes( $feld );
	foreach ( $dateien as $d ) {
		$name = hypetech_formular_dateiname( $d['name'] );
		if ( in_array( $d['error'], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) || $d['size'] > $max ) {
			/* translators: 1: Dateiname, 2: Größe */
			return sprintf( hypetech_t( 'Die Datei „%1$s“ ist zu groß (höchstens %2$s).', 'The file “%1$s” is too large (at most %2$s).' ), $name, size_format( $max, 0 ) );
		}
		if ( UPLOAD_ERR_OK !== $d['error'] || ! is_uploaded_file( $d['tmp'] ) ) {
			/* translators: %s: Dateiname */
			return sprintf( hypetech_t( 'Die Datei „%s“ konnte nicht hochgeladen werden. Bitte versuchen Sie es erneut.', 'The file “%s” could not be uploaded. Please try again.' ), $name );
		}
		$ext = strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, $feld['typen'], true ) || ! hypetech_formular_inhalt_ok( $d['tmp'], $ext ) ) {
			/* translators: 1: Dateiname, 2: erlaubte Typen */
			return sprintf( hypetech_t( 'Die Datei „%1$s“ hat ein nicht erlaubtes Format. Erlaubt: %2$s.', 'The file “%1$s” has a format that is not allowed. Allowed: %2$s.' ), $name, hypetech_formular_typen_text( $feld ) );
		}
	}
	return '';
}

/**
 * Erlaubte Typen als lesbarer Text („PDF, JPG, PNG“).
 */
function hypetech_formular_typen_text( array $feld ): string {
	return implode( ', ', array_unique( array_map( static fn( $t ) => 'jpeg' === $t ? 'JPG' : strtoupper( $t ), $feld['typen'] ) ) );
}

/**
 * Dateien der sichtbaren Felder ablegen: „anhang“ → privater Temp-Ordner (immer löschen),
 * „link“ → Ordner in der Ablage (nur löschen, wenn der Versand scheitert).
 *
 * @param array $form     Formular.
 * @param array $sichtbar Ergebnis von hypetech_form_sichtbar().
 * @param array $dateien  Feldname => Liste.
 * @return array{ordner: string, ablage: string, pfade: string[], texte: array<string,string>}|WP_Error
 */
function hypetech_formular_anhaenge( array $form, array $sichtbar, array $dateien ) {
	$link   = 'link' === $form['uploads'];
	$leer   = array(
		'ordner' => '',
		'ablage' => '',
		'pfade'  => array(),
		'texte'  => array(),
	);
	$hat    = false;
	foreach ( $dateien as $name => $liste ) {
		$hat = $hat || ( $liste && ! empty( $sichtbar['felder'][ $name ] ) );
	}
	if ( ! $hat ) {
		return $leer;
	}
	if ( $link ) {
		$ablauf = time() + (int) $form['link_tage'] * DAY_IN_SECONDS;
		$ordner = hypetech_formular_ablage_neu( $ablauf );
		if ( is_wp_error( $ordner ) ) {
			return $ordner;
		}
		$ergebnis = array_merge( $leer, array( 'ablage' => $ordner ) );
	} else {
		$ordner = trailingslashit( get_temp_dir() ) . 'hypetech-formular-' . wp_generate_password( 20, false );
		if ( ! wp_mkdir_p( $ordner ) ) {
			return new WP_Error( 'hypetech_upload', 'Temp-Ordner nicht beschreibbar' );
		}
		chmod( $ordner, 0700 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$ergebnis = array_merge( $leer, array( 'ordner' => $ordner ) );
	}
	$vergeben = array();
	foreach ( $form['schritte'] as $schritt ) {
		foreach ( $schritt['felder'] as $feld ) {
			$n = $feld['name'];
			if ( 'datei' !== $feld['typ'] || empty( $sichtbar['felder'][ $n ] ) || empty( $dateien[ $n ] ) ) {
				continue;
			}
			$texte = array();
			foreach ( $dateien[ $n ] as $d ) {
				$datei = hypetech_formular_dateiname( $d['name'] );
				$ziel  = $datei;
				for ( $i = 2; isset( $vergeben[ strtolower( $ziel ) ] ); $i++ ) {
					$ziel = pathinfo( $datei, PATHINFO_FILENAME ) . '-' . $i . '.' . pathinfo( $datei, PATHINFO_EXTENSION );
				}
				$vergeben[ strtolower( $ziel ) ] = true;
				$pfad                            = $ordner . '/' . $ziel;
				if ( ! move_uploaded_file( $d['tmp'], $pfad ) ) {
					hypetech_formular_ordner_loeschen( $ordner );
					return new WP_Error( 'hypetech_upload', 'Datei konnte nicht verschoben werden' );
				}
				$groesse = $ziel . ' (' . size_format( $d['size'], $d['size'] < MB_IN_BYTES ? 0 : 1 ) . ')';
				if ( $link ) {
					$texte[] = '- ' . $groesse . ': ' . hypetech_formular_download_url( wp_basename( $ordner ), $ziel, $ablauf );
				} else {
					$ergebnis['pfade'][] = $pfad;
					$texte[]             = $groesse;
				}
			}
			$ergebnis['texte'][ $n ] = $link
				? 'Download bis ' . wp_date( 'd.m.Y', $ablauf ) . ":\n" . implode( "\n", $texte )
				: implode( ', ', $texte ) . ' – im Anhang';
		}
	}
	return $ergebnis;
}

/**
 * Temp-Ordner bzw. Ablage-Ordner samt Dateien (auch .ablauf) löschen. Löscht nur Ordner, die von hier stammen.
 */
function hypetech_formular_ordner_loeschen( string $ordner ): void {
	if ( '' === $ordner || ! is_dir( $ordner ) ) {
		return;
	}
	$temp   = str_starts_with( wp_basename( $ordner ), 'hypetech-formular-' );
	$ablage = (bool) preg_match( '/^[a-f0-9]{32}$/', wp_basename( $ordner ) ) && realpath( dirname( $ordner ) ) === realpath( hypetech_formular_ablage_basis() );
	if ( ! $temp && ! $ablage ) {
		return;
	}
	foreach ( (array) scandir( $ordner ) as $datei ) {
		if ( is_file( $ordner . '/' . $datei ) ) {
			wp_delete_file( $ordner . '/' . $datei );
		}
	}
	rmdir( $ordner ); // phpcs:ignore WordPress.WP.AlternativeFunctions
}
