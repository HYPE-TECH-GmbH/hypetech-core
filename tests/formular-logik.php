<?php
/**
 * PHP-Seite der gemeinsamen Formular-Tests. Läuft ohne WordPress (Stubs unten).
 * Start über `npm test` (Docker, php:8.2-cli-alpine) oder direkt: php tests/formular-logik.php
 *
 * @package HypetechCore
 */

// phpcs:disable -- Testskript, kein Plugin-Code.

define( 'ABSPATH', __DIR__ . '/' );

// Minimale Stubs der WordPress-Funktionen, die die Normalisierung nutzt.
function sanitize_text_field( $s ) { return trim( preg_replace( '/\s+/', ' ', strip_tags( (string) $s ) ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_email( $s ) { return trim( (string) $s ); }
function is_email( $s ) { return false !== filter_var( $s, FILTER_VALIDATE_EMAIL ); }

require __DIR__ . '/../includes/forms.php';

$daten  = json_decode( file_get_contents( __DIR__ . '/formular-logik.json' ), true );
$fehler = 0;
$anzahl = 0;
$pruefe = static function ( bool $ok, string $titel, $ist, $soll ) use ( &$fehler, &$anzahl ): void {
	$anzahl++;
	if ( ! $ok ) {
		$fehler++;
		echo "FEHLER {$titel}: ist " . json_encode( $ist, JSON_UNESCAPED_UNICODE ) . ', erwartet ' . json_encode( $soll, JSON_UNESCAPED_UNICODE ) . "\n";
	}
};

foreach ( $daten['liste'] as $i => $f ) {
	$ist = hypetech_form_liste( $f['wert'] );
	$pruefe( $ist === $f['erwartet'], "liste #{$i}", $ist, $f['erwartet'] );
}
foreach ( $daten['bedingungen'] as $f ) {
	$ist = hypetech_form_bedingung( $f['wenn'], $f['werte'] );
	$pruefe( $ist === $f['erwartet'], "bedingung „{$f['titel']}“", $ist, $f['erwartet'] );
}
foreach ( $daten['sichtbar'] as $f ) {
	$ist = hypetech_form_sichtbar( $daten['formular'], $f['werte'] );
	$pruefe( $ist['schritte'] === $f['schritte'], "sichtbar „{$f['titel']}“ Schritte", $ist['schritte'], $f['schritte'] );
	$pruefe( $ist['felder'] === $f['felder'], "sichtbar „{$f['titel']}“ Felder", $ist['felder'], $f['felder'] );
}

// ------------------------------------------------------------ Normalisierung (nur PHP)
$roh = array(
	'anfrage'   => array(
		'betreff'    => ' Projekt<b>anfrage</b> ',
		'empfaenger' => 'kaputt',
		'link_tage'  => 99,
		'schritte'   => array(
			array(
				'titel'  => 'Eins',
				'felder' => array(
					array( 'name' => 'art', 'typ' => 'radio', 'label' => 'Art', 'optionen' => array( 'A', 'A', '', 'B' ) ),
					array( 'name' => 'art', 'typ' => 'text', 'label' => 'doppelt' ),
					array( 'name' => 'x', 'typ' => 'farbe', 'label' => 'unbekannt' ),
					array( 'name' => 'website', 'typ' => 'text', 'label' => 'reserviert' ),
					array( 'name' => 'leer', 'typ' => 'auswahl', 'label' => 'ohne Optionen' ),
					array( 'name' => 'plan', 'typ' => 'datei', 'label' => 'ohne uploads' ),
					array( 'name' => 'mail', 'typ' => 'email', 'label' => 'E-Mail', 'pflicht' => 1, 'antwort_an' => true, 'wenn' => array( 'feld' => 'art', 'ist' => array( 'A', 3 ) ) ),
					array( 'name' => 'n', 'typ' => 'zahl', 'label' => 'N', 'min' => '2', 'max' => 'viel' ),
					array( 'name' => 'd', 'typ' => 'datum', 'label' => 'D', 'min' => '2026-01-01', 'max' => 5 ),
					array( 'name' => 't', 'typ' => 'text', 'label' => 'T', 'wenn' => array( 'feld' => 'art' ) ),
				),
			),
			array( 'titel' => 'leer', 'felder' => array() ),
		),
	),
	'Böse ID'   => array( 'schritte' => array() ),
	'ohne'      => array( 'schritte' => array( array( 'felder' => array( array( 'name' => 'x', 'typ' => 'nix' ) ) ) ) ),
	'upload'    => array(
		'uploads'  => 'link',
		'schritte' => array(
			array(
				'felder' => array(
					array( 'name' => 'plan', 'typ' => 'datei', 'label' => 'Plan', 'typen' => array( 'PDF', 'exe', 'png' ), 'max_mb' => 200, 'mehrere' => true ),
					array( 'name' => 'foto', 'typ' => 'datei', 'label' => 'Foto' ),
				),
			),
		),
	),
);
$n     = hypetech_formulare_normalisieren( $roh );
$a     = $n['formulare']['anfrage'] ?? array();
$f     = array_column( $a['schritte'][0]['felder'] ?? array(), null, 'name' );
$up    = array_column( $n['formulare']['upload']['schritte'][0]['felder'] ?? array(), null, 'name' );
$fall  = static function ( string $titel, $ist, $soll ) use ( $pruefe ): void {
	$pruefe( $ist === $soll, "normalisieren: {$titel}", $ist, $soll );
};
$fall( 'nur gültige Formulare', array_keys( $n['formulare'] ), array( 'anfrage', 'upload' ) );
$fall( 'Betreff gesäubert', $a['betreff'] ?? null, 'Projektanfrage' );
$fall( 'Empfänger ungültig → leer', $a['empfaenger'] ?? null, '' );
$fall( 'link_tage begrenzt', $a['link_tage'] ?? null, 30 );
$fall( 'leerer Schritt entfernt', count( $a['schritte'] ?? array() ), 1 );
$fall( 'Felder gefiltert', array_keys( $f ), array( 'art', 'mail', 'n', 'd', 't' ) );
$fall( 'ungültige Bedingung entfernt, Feld bleibt', isset( $f['t']['wenn'] ), false );
$fall( 'Optionen eindeutig', $f['art']['optionen'] ?? null, array( 'A', 'B' ) );
$fall( 'Bedingung als Texte', $f['mail']['wenn'] ?? null, array( 'feld' => 'art', 'ist' => array( 'A', '3' ) ) );
$fall( 'pflicht/antwort_an', array( $f['mail']['pflicht'] ?? null, $f['mail']['antwort_an'] ?? null ), array( true, true ) );
$fall( 'Zahl-Grenzen', array( $f['n']['min'] ?? null, isset( $f['n']['max'] ) ), array( 2, false ) );
$fall( 'Datum-Grenzen', array( $f['d']['min'] ?? null, isset( $f['d']['max'] ) ), array( '2026-01-01', false ) );
$fall( 'Upload-Typen Positivliste', $up['plan']['typen'] ?? null, array( 'pdf', 'png' ) );
$fall( 'Upload max_mb begrenzt', $up['plan']['max_mb'] ?? null, 25.0 );
$fall( 'Upload Standardtypen', $up['foto']['typen'] ?? null, HYPETECH_FORM_UPLOAD_STANDARD );
$fall( 'Hinweise vorhanden', count( $n['hinweise'] ) >= 9, true );
$fall( 'kein Objekt', hypetech_formulare_normalisieren( 'x' )['hinweise'] !== array(), true );
$fall( 'fehlt ganz', hypetech_formulare_normalisieren( null ), array( 'formulare' => array(), 'hinweise' => array() ) );

echo $fehler ? "{$fehler} von {$anzahl} PHP-Prüfungen fehlgeschlagen\n" : "OK: {$anzahl} PHP-Prüfungen\n";
exit( $fehler ? 1 : 0 );
