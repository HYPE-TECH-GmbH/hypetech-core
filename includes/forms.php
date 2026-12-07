<?php
/**
 * Formulare mit Schritten, Bedingungen und Uploads (Entscheidung #29, Plan 2026-12-07-formulare).
 * Teil 1: Schema säubern (Importer → Option hypetech_formulare) und Bedingungen auswerten.
 *
 * Die Sichtbarkeitslogik (hypetech_form_bedingung, hypetech_form_sichtbar) muss exakt
 * assets/formular-logik.js entsprechen. Gemeinsame Testfälle: tests/formular-logik.json (`npm test`).
 * Diese beiden Funktionen und hypetech_form_liste() nutzen bewusst keine WordPress-Funktionen (testbar ohne WP).
 *
 * @package HypetechCore
 */

defined( 'ABSPATH' ) || exit;

/** Erlaubte Feldarten. Nie umbenennen – Kundenprojekte hängen daran. */
const HYPETECH_FORM_TYPEN = array( 'text', 'email', 'tel', 'zahl', 'datum', 'textarea', 'auswahl', 'radio', 'checkbox', 'checkboxen', 'datei', 'hinweis' );

/** Feldarten mit festen Antwortmöglichkeiten. */
const HYPETECH_FORM_MIT_OPTIONEN = array( 'auswahl', 'radio', 'checkboxen' );

/** Positivliste für Uploads (Endungen). MIME-Prüfung folgt in Teil 4. */
const HYPETECH_FORM_UPLOAD_TYPEN = array( 'pdf', 'jpg', 'jpeg', 'png', 'webp', 'heic', 'docx', 'xlsx', 'txt', 'zip' );

/** Standard, wenn ein Datei-Feld keine Typen nennt. */
const HYPETECH_FORM_UPLOAD_STANDARD = array( 'pdf', 'jpg', 'jpeg', 'png' );

/** Obergrenze je Datei in MB (Modus link). Im Modus anhang gilt zusätzlich die Gesamtgrenze. */
const HYPETECH_FORM_MAX_MB = 25;

/** Feldnamen, die das Formular selbst benutzt. */
const HYPETECH_FORM_RESERVIERT = array( '_ht', 'website', 'action', 'formular' );

// ------------------------------------------------------------------ Sichtbarkeit

/**
 * Einen Feldwert als Liste nicht-leerer Texte darstellen (Text, Auswahl, Checkboxen, Dateinamen).
 *
 * @param mixed $wert Wert aus dem Formular.
 * @return string[]
 */
function hypetech_form_liste( $wert ): array {
	if ( is_array( $wert ) ) {
		$out = array();
		foreach ( $wert as $x ) {
			if ( is_array( $x ) || is_object( $x ) || null === $x || false === $x ) {
				continue;
			}
			$s = trim( true === $x ? '1' : (string) $x );
			if ( '' !== $s ) {
				$out[] = $s;
			}
		}
		return $out;
	}
	if ( null === $wert || false === $wert || is_object( $wert ) ) {
		return array();
	}
	$s = trim( true === $wert ? '1' : (string) $wert );
	return '' === $s ? array() : array( $s );
}

/**
 * Wertet eine Bedingung aus: { feld, ist | nicht | enthaelt | gefuellt } oder { alle: [...] } / { eine: [...] }.
 * Keine oder unbekannte Bedingung = erfüllt (das Schema prüft npm run check).
 *
 * @param mixed $wenn  Bedingung.
 * @param array $werte Feldname => Wert.
 */
function hypetech_form_bedingung( $wenn, array $werte ): bool {
	if ( ! is_array( $wenn ) || ! $wenn ) {
		return true;
	}
	if ( isset( $wenn['alle'] ) && is_array( $wenn['alle'] ) ) {
		foreach ( $wenn['alle'] as $teil ) {
			if ( ! hypetech_form_bedingung( $teil, $werte ) ) {
				return false;
			}
		}
		return true;
	}
	if ( isset( $wenn['eine'] ) && is_array( $wenn['eine'] ) ) {
		foreach ( $wenn['eine'] as $teil ) {
			if ( hypetech_form_bedingung( $teil, $werte ) ) {
				return true;
			}
		}
		return false;
	}
	$feld = is_string( $wenn['feld'] ?? null ) ? $wenn['feld'] : '';
	$wert = hypetech_form_liste( array_key_exists( $feld, $werte ) ? $werte[ $feld ] : null );

	$treffer = static function ( $soll ) use ( $wert ): bool {
		$liste = hypetech_form_liste( is_array( $soll ) ? $soll : array( $soll ) );
		return (bool) array_intersect( $wert, $liste );
	};
	if ( array_key_exists( 'ist', $wenn ) ) {
		return $treffer( $wenn['ist'] );
	}
	if ( array_key_exists( 'nicht', $wenn ) ) {
		return ! $treffer( $wenn['nicht'] );
	}
	if ( array_key_exists( 'enthaelt', $wenn ) ) {
		$nadel = mb_strtolower( is_scalar( $wenn['enthaelt'] ) ? (string) $wenn['enthaelt'] : '' );
		foreach ( $wert as $x ) {
			if ( str_contains( mb_strtolower( $x ), $nadel ) ) {
				return true;
			}
		}
		return false;
	}
	if ( array_key_exists( 'gefuellt', $wenn ) ) {
		return ( count( $wert ) > 0 ) === ( false !== $wenn['gefuellt'] );
	}
	return true;
}

/**
 * Welche Schritte und Felder sind bei diesen Werten sichtbar?
 * Ausgeblendete Felder zählen für spätere Bedingungen als leer (auch wenn ein Wert mitgeschickt wurde).
 *
 * @param array $form  Normalisiertes Formular.
 * @param array $werte Feldname => Wert.
 * @return array{schritte: bool[], felder: array<string,bool>}
 */
function hypetech_form_sichtbar( array $form, array $werte ): array {
	$wirksam  = array();
	$schritte = array();
	$felder   = array();
	foreach ( (array) ( $form['schritte'] ?? array() ) as $schritt ) {
		$schritt_sichtbar = hypetech_form_bedingung( $schritt['wenn'] ?? null, $wirksam );
		$schritte[]       = $schritt_sichtbar;
		foreach ( (array) ( $schritt['felder'] ?? array() ) as $feld ) {
			$name = is_string( $feld['name'] ?? null ) ? $feld['name'] : '';
			if ( '' === $name ) {
				continue;
			}
			$sichtbar        = $schritt_sichtbar && hypetech_form_bedingung( $feld['wenn'] ?? null, $wirksam );
			$felder[ $name ] = $sichtbar;
			if ( $sichtbar && array_key_exists( $name, $werte ) ) {
				$wirksam[ $name ] = $werte[ $name ];
			}
		}
	}
	return array(
		'schritte' => $schritte,
		'felder'   => $felder,
	);
}

// ------------------------------------------------------------------ Schema säubern (Importer)

/**
 * Alle Formulare aus site.json → formulare säubern. Ungültiges wird verworfen und als Hinweis gemeldet.
 * Die strenge Prüfung (Tippfehler, Verweise) macht `npm run check` in der Vorlage.
 *
 * @param mixed $roh Inhalt von site.json → formulare.
 * @return array{formulare: array, hinweise: string[]}
 */
function hypetech_formulare_normalisieren( $roh ): array {
	$formulare = array();
	$hinweise  = array();
	if ( ! is_array( $roh ) ) {
		return array(
			'formulare' => array(),
			'hinweise'  => null === $roh ? array() : array( 'formulare ist kein Objekt – ignoriert.' ),
		);
	}
	foreach ( $roh as $id => $def ) {
		$id = (string) $id;
		if ( ! preg_match( '/^[a-z0-9-]{1,40}$/', $id ) || ! is_array( $def ) ) {
			$hinweise[] = "Formular „{$id}“: ungültige ID oder kein Objekt – ignoriert.";
			continue;
		}
		$form = hypetech_form_normalisieren( $id, $def, $hinweise );
		if ( $form ) {
			$formulare[ $id ] = $form;
		}
	}
	return array(
		'formulare' => $formulare,
		'hinweise'  => $hinweise,
	);
}

/**
 * Ein Formular säubern.
 *
 * @param string   $id       Formular-ID.
 * @param array    $def      Rohdaten.
 * @param string[] $hinweise Sammelt Hinweise.
 */
function hypetech_form_normalisieren( string $id, array $def, array &$hinweise ): ?array {
	$p       = "Formular „{$id}“";
	$uploads = in_array( $def['uploads'] ?? '', array( 'anhang', 'link' ), true ) ? $def['uploads'] : '';
	$email   = sanitize_email( (string) ( $def['empfaenger'] ?? '' ) );
	if ( ! empty( $def['empfaenger'] ) && ! is_email( $email ) ) {
		$hinweise[] = "{$p}: Empfänger ungültig – es gilt kontakt_empfaenger.";
		$email      = '';
	}
	$form = array(
		'betreff'         => sanitize_text_field( (string) ( $def['betreff'] ?? '' ) ),
		'empfaenger'      => $email,
		'uploads'         => $uploads,
		'link_tage'       => max( 1, min( 30, (int) ( $def['link_tage'] ?? 14 ) ) ),
		'zusammenfassung' => ! empty( $def['zusammenfassung'] ),
		'einwilligung'    => sanitize_text_field( (string) ( $def['einwilligung'] ?? '' ) ),
		'schritte'        => array(),
	);

	$namen = array();
	foreach ( array_values( (array) ( $def['schritte'] ?? array() ) ) as $i => $schritt ) {
		if ( ! is_array( $schritt ) ) {
			continue;
		}
		$s      = $p . ', Schritt ' . ( $i + 1 );
		$felder = array();
		foreach ( (array) ( $schritt['felder'] ?? array() ) as $roh ) {
			$feld = is_array( $roh ) ? hypetech_form_feld_normalisieren( $roh, $s, $namen, $uploads, $hinweise ) : null;
			if ( $feld ) {
				$felder[] = $feld;
				$namen[]  = $feld['name'];
			}
		}
		if ( ! $felder ) {
			$hinweise[] = "{$s}: keine gültigen Felder – Schritt ignoriert.";
			continue;
		}
		$neu = array(
			'titel'  => sanitize_text_field( (string) ( $schritt['titel'] ?? '' ) ),
			'felder' => $felder,
		);
		if ( isset( $schritt['wenn'] ) ) {
			$wenn = hypetech_form_wenn_normalisieren( $schritt['wenn'] );
			if ( null === $wenn ) {
				$hinweise[] = "{$s}: Bedingung ungültig – ignoriert.";
			} else {
				$neu['wenn'] = $wenn;
			}
		}
		$form['schritte'][] = $neu;
	}
	if ( ! $form['schritte'] ) {
		$hinweise[] = "{$p}: keine gültigen Schritte – Formular ignoriert.";
		return null;
	}
	return $form;
}

/**
 * Ein Feld säubern. Gibt null zurück, wenn es verworfen wird.
 *
 * @param array    $roh      Rohdaten des Felds.
 * @param string   $ort      Ort für Hinweise.
 * @param string[] $namen    Bereits vergebene Namen im Formular.
 * @param string   $uploads  Upload-Modus des Formulars.
 * @param string[] $hinweise Sammelt Hinweise.
 */
function hypetech_form_feld_normalisieren( array $roh, string $ort, array $namen, string $uploads, array &$hinweise ): ?array {
	$typ  = (string) ( $roh['typ'] ?? '' );
	$name = (string) ( $roh['name'] ?? '' );
	if ( ! in_array( $typ, HYPETECH_FORM_TYPEN, true ) ) {
		$hinweise[] = "{$ort}: Feld „{$name}“ hat unbekannten Typ „{$typ}“ – ignoriert.";
		return null;
	}
	if ( ! preg_match( '/^[a-z][a-z0-9_]{0,39}$/', $name ) || in_array( $name, HYPETECH_FORM_RESERVIERT, true ) || in_array( $name, $namen, true ) ) {
		$hinweise[] = "{$ort}: Feldname „{$name}“ ungültig, reserviert oder doppelt – ignoriert.";
		return null;
	}
	if ( 'datei' === $typ && '' === $uploads ) {
		$hinweise[] = "{$ort}: Datei-Feld „{$name}“ ohne uploads (anhang|link) am Formular – ignoriert.";
		return null;
	}

	$feld = array(
		'name'  => $name,
		'typ'   => $typ,
		'label' => sanitize_text_field( (string) ( $roh['label'] ?? '' ) ),
	);
	if ( 'hinweis' === $typ ) {
		$feld['text'] = sanitize_textarea_field( (string) ( $roh['text'] ?? '' ) );
	} else {
		$feld['pflicht'] = ! empty( $roh['pflicht'] );
		if ( '' === $feld['label'] ) {
			$hinweise[] = "{$ort}: Feld „{$name}“ ohne label.";
		}
	}
	foreach ( array( 'hilfe', 'platzhalter' ) as $k ) {
		if ( isset( $roh[ $k ] ) && '' !== (string) $roh[ $k ] ) {
			$feld[ $k ] = sanitize_text_field( (string) $roh[ $k ] );
		}
	}
	$feld['breite'] = 'halb' === ( $roh['breite'] ?? '' ) ? 'halb' : 'voll';
	if ( isset( $roh['auto'] ) && preg_match( '/^[a-z0-9 -]{1,60}$/', (string) $roh['auto'] ) ) {
		$feld['auto'] = (string) $roh['auto'];
	}

	// Grenzen: Datum als JJJJ-MM-TT, sonst Zahlen (Länge bzw. Wert).
	foreach ( array( 'min', 'max' ) as $k ) {
		if ( ! isset( $roh[ $k ] ) ) {
			continue;
		}
		if ( 'datum' === $typ ) {
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $roh[ $k ] ) ) {
				$feld[ $k ] = (string) $roh[ $k ];
			}
		} elseif ( is_numeric( $roh[ $k ] ) ) {
			$feld[ $k ] = 0 + $roh[ $k ];
		}
	}

	if ( in_array( $typ, HYPETECH_FORM_MIT_OPTIONEN, true ) ) {
		$optionen = array();
		foreach ( (array) ( $roh['optionen'] ?? array() ) as $o ) {
			$o = is_scalar( $o ) ? sanitize_text_field( (string) $o ) : '';
			if ( '' !== $o && ! in_array( $o, $optionen, true ) ) {
				$optionen[] = $o;
			}
		}
		if ( ! $optionen ) {
			$hinweise[] = "{$ort}: Feld „{$name}“ ({$typ}) ohne optionen – ignoriert.";
			return null;
		}
		$feld['optionen'] = $optionen;
	}
	if ( 'email' === $typ && ! empty( $roh['antwort_an'] ) ) {
		$feld['antwort_an'] = true;
	}
	if ( 'datei' === $typ ) {
		$typen = array_values( array_intersect( array_map( 'strtolower', array_filter( (array) ( $roh['typen'] ?? array() ), 'is_string' ) ), HYPETECH_FORM_UPLOAD_TYPEN ) );
		$feld['typen']   = $typen ? $typen : HYPETECH_FORM_UPLOAD_STANDARD;
		$feld['mehrere'] = ! empty( $roh['mehrere'] );
		$mb              = is_numeric( $roh['max_mb'] ?? null ) ? (float) $roh['max_mb'] : 10;
		$feld['max_mb']  = (float) max( 0.1, min( HYPETECH_FORM_MAX_MB, $mb ) );
	}
	if ( isset( $roh['wenn'] ) ) {
		$wenn = hypetech_form_wenn_normalisieren( $roh['wenn'] );
		if ( null === $wenn ) {
			$hinweise[] = "{$ort}: Bedingung an Feld „{$name}“ ungültig – ignoriert.";
		} else {
			$feld['wenn'] = $wenn;
		}
	}
	return $feld;
}

/**
 * Eine Bedingung säubern. null = ungültig.
 *
 * @param mixed $wenn Rohdaten.
 */
function hypetech_form_wenn_normalisieren( $wenn ): ?array {
	if ( ! is_array( $wenn ) ) {
		return null;
	}
	foreach ( array( 'alle', 'eine' ) as $k ) {
		if ( isset( $wenn[ $k ] ) ) {
			if ( ! is_array( $wenn[ $k ] ) || ! $wenn[ $k ] ) {
				return null;
			}
			$teile = array();
			foreach ( $wenn[ $k ] as $teil ) {
				$t = hypetech_form_wenn_normalisieren( $teil );
				if ( null === $t ) {
					return null;
				}
				$teile[] = $t;
			}
			return array( $k => $teile );
		}
	}
	$feld = (string) ( $wenn['feld'] ?? '' );
	if ( ! preg_match( '/^[a-z][a-z0-9_]{0,39}$/', $feld ) ) {
		return null;
	}
	$text = static fn( $v ) => is_scalar( $v ) ? sanitize_text_field( (string) $v ) : '';
	foreach ( array( 'ist', 'nicht' ) as $k ) {
		if ( array_key_exists( $k, $wenn ) ) {
			$v = is_array( $wenn[ $k ] ) ? array_values( array_map( $text, $wenn[ $k ] ) ) : $text( $wenn[ $k ] );
			return array( 'feld' => $feld, $k => $v );
		}
	}
	if ( array_key_exists( 'enthaelt', $wenn ) ) {
		return array( 'feld' => $feld, 'enthaelt' => $text( $wenn['enthaelt'] ) );
	}
	if ( array_key_exists( 'gefuellt', $wenn ) ) {
		return array( 'feld' => $feld, 'gefuellt' => false !== $wenn['gefuellt'] );
	}
	return null;
}

/**
 * Ein Formular aus der Option holen (gesetzt vom Importer aus site.json → formulare).
 * Filter `hypetech_formular` erlaubt dem Theme Anpassungen je Formular.
 */
function hypetech_form_get( string $id ): ?array {
	$alle = get_option( 'hypetech_formulare', array() );
	$form = is_array( $alle ) && isset( $alle[ $id ] ) && is_array( $alle[ $id ] ) ? $alle[ $id ] : null;
	$form = apply_filters( 'hypetech_formular', $form, $id );
	return is_array( $form ) ? $form : null;
}
