/* HYPE:TECH Formulare – Sichtbarkeitslogik (Entscheidung #29).
 * Muss exakt hypetech_form_liste/_bedingung/_sichtbar in includes/forms.php entsprechen.
 * Gemeinsame Testfälle: tests/formular-logik.json (`npm test` im Kern-Repo). */
( function ( global ) {
	'use strict';

	var eigen = Object.prototype.hasOwnProperty;

	function leer( x ) {
		return x === null || x === undefined || x === false || typeof x === 'object';
	}

	/** Wert als Liste nicht-leerer Texte. */
	function liste( wert ) {
		var quelle = Array.isArray( wert ) ? wert : [ wert ];
		if ( ! Array.isArray( wert ) && leer( wert ) ) {
			return [];
		}
		var out = [];
		quelle.forEach( function ( x ) {
			if ( Array.isArray( x ) || leer( x ) ) {
				return;
			}
			var s = ( x === true ? '1' : String( x ) ).trim();
			if ( s !== '' ) {
				out.push( s );
			}
		} );
		return out;
	}

	function holen( werte, feld ) {
		return eigen.call( werte, feld ) ? werte[ feld ] : null;
	}

	/** { feld, ist | nicht | enthaelt | gefuellt } oder { alle: [] } / { eine: [] }. */
	function bedingung( wenn, werte ) {
		if ( ! wenn || typeof wenn !== 'object' || Array.isArray( wenn ) || ! Object.keys( wenn ).length ) {
			return true;
		}
		if ( Array.isArray( wenn.alle ) ) {
			return wenn.alle.every( function ( t ) {
				return bedingung( t, werte );
			} );
		}
		if ( Array.isArray( wenn.eine ) ) {
			return wenn.eine.some( function ( t ) {
				return bedingung( t, werte );
			} );
		}
		var feld = typeof wenn.feld === 'string' ? wenn.feld : '';
		var wert = liste( holen( werte, feld ) );
		function treffer( soll ) {
			var l = liste( Array.isArray( soll ) ? soll : [ soll ] );
			return wert.some( function ( x ) {
				return l.indexOf( x ) !== -1;
			} );
		}
		if ( eigen.call( wenn, 'ist' ) ) {
			return treffer( wenn.ist );
		}
		if ( eigen.call( wenn, 'nicht' ) ) {
			return ! treffer( wenn.nicht );
		}
		if ( eigen.call( wenn, 'enthaelt' ) ) {
			var e = wenn.enthaelt;
			var nadel = ( e === true ? '1' : typeof e === 'string' || typeof e === 'number' ? String( e ) : '' ).toLowerCase();
			return wert.some( function ( x ) {
				return x.toLowerCase().indexOf( nadel ) !== -1;
			} );
		}
		if ( eigen.call( wenn, 'gefuellt' ) ) {
			return ( wert.length > 0 ) === ( wenn.gefuellt !== false );
		}
		return true;
	}

	/** Sichtbare Schritte und Felder; ausgeblendete Felder zählen für spätere Bedingungen als leer. */
	function sichtbar( form, werte ) {
		var wirksam = Object.create( null );
		var schritte = [];
		var felder = Object.create( null );
		( form.schritte || [] ).forEach( function ( schritt ) {
			var s = bedingung( schritt.wenn, wirksam );
			schritte.push( s );
			( schritt.felder || [] ).forEach( function ( feld ) {
				var name = typeof feld.name === 'string' ? feld.name : '';
				if ( name === '' ) {
					return;
				}
				var f = s && bedingung( feld.wenn, wirksam );
				felder[ name ] = f;
				if ( f && eigen.call( werte, name ) ) {
					wirksam[ name ] = werte[ name ];
				}
			} );
		} );
		return { schritte: schritte, felder: felder };
	}

	global.hypetechFormLogik = { liste: liste, bedingung: bedingung, sichtbar: sichtbar };
} )( typeof window !== 'undefined' ? window : globalThis );
