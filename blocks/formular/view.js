/* HYPE:TECH Formular – Schritte, Bedingungen, Zusammenfassung und Absenden ohne Neuladen (Plan Formulare, Teil 3).
 * Ohne JS: alle Schritte untereinander, normales POST; der Server wertet die Bedingungen selbst aus.
 * Sichtbarkeit über window.hypetechFormLogik (assets/formular-logik.js, gleiche Regeln wie der Server).
 * Ausgeblendete Felder werden deaktiviert und deshalb nicht gesendet. Nichts wird im Browser gespeichert. */
( function () {
	'use strict';

	var L = window.hypetechFormLogik;
	var reduziert = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

	function liste( x ) {
		return Array.prototype.slice.call( x );
	}
	function json( s ) {
		try {
			return s ? JSON.parse( s ) : null;
		} catch ( e ) {
			return null;
		}
	}

	function init( form ) {
		var root = form.closest( '.ht-formular' );
		var T = form.dataset;
		var status = form.querySelector( '.ht-form__status' );
		var submit = form.querySelector( '.ht-form__submit' );
		var thanks = root.querySelector( '.ht-form__thanks' );
		var schritte = liste( form.querySelectorAll( '.ht-formular__schritt[data-schritt]' ) );
		var felder = liste( form.querySelectorAll( '[data-feld]' ) );
		var zusammenfassung = form.querySelector( '.ht-formular__zusammenfassung' );
		var abschluss = form.querySelector( '.ht-formular__abschluss' );
		var fortschritt = form.querySelector( '.ht-formular__fortschritt' );
		var zurueck = form.querySelector( '.ht-formular__zurueck' );
		var weiter = form.querySelector( '.ht-formular__weiter' );
		var def = {
			schritte: schritte.map( function ( s ) {
				return {
					wenn: json( s.dataset.wenn ),
					felder: liste( s.querySelectorAll( '[data-feld]' ) ).map( function ( f ) {
						return { name: f.dataset.feld, wenn: json( f.dataset.wenn ) };
					} ),
				};
			} ),
		};
		var sicht = { schritte: [], felder: {} };
		var aktuell = null;

		// ------------------------------------------------------------ Werte und Sichtbarkeit
		function steuer( feld ) {
			return liste( feld.querySelectorAll( 'input, select, textarea' ) );
		}
		function istGruppe( c ) {
			return c.length && c[ 0 ].type !== 'file' && ( c[ 0 ].type === 'radio' || /\[\]$/.test( c[ 0 ].name ) );
		}
		function wert( feld ) {
			var c = steuer( feld );
			if ( ! c.length ) {
				return null;
			}
			if ( c[ 0 ].type === 'file' ) {
				return liste( c[ 0 ].files || [] ).map( function ( d ) {
					return d.name;
				} );
			}
			if ( c[ 0 ].type === 'radio' ) {
				var x = c.filter( function ( i ) {
					return i.checked;
				} )[ 0 ];
				return x ? x.value : '';
			}
			if ( istGruppe( c ) ) {
				return c
					.filter( function ( i ) {
						return i.checked;
					} )
					.map( function ( i ) {
						return i.value;
					} );
			}
			if ( c[ 0 ].type === 'checkbox' ) {
				return c[ 0 ].checked ? '1' : '';
			}
			return c[ 0 ].value;
		}
		function werte() {
			var w = {};
			felder.forEach( function ( f ) {
				var v = wert( f );
				if ( v !== null ) {
					w[ f.dataset.feld ] = v;
				}
			} );
			return w;
		}
		function aktualisieren() {
			sicht = L.sichtbar( def, werte() );
			felder.forEach( function ( f ) {
				var an = sicht.felder[ f.dataset.feld ] !== false;
				f.hidden = ! an;
				steuer( f ).forEach( function ( c ) {
					c.disabled = ! an;
				} );
				if ( ! an ) {
					fehlerWeg( f.dataset.feld );
				}
			} );
			schritte.forEach( function ( s, i ) {
				s.disabled = ! sicht.schritte[ i ];
			} );
		}

		// ------------------------------------------------------------ Seiten (sichtbare Schritte + Zusammenfassung)
		function seiten() {
			var s = schritte.filter( function ( x, i ) {
				return sicht.schritte[ i ];
			} );
			return zusammenfassung ? s.concat( [ zusammenfassung ] ) : s;
		}
		function zeigen() {
			var alle = seiten();
			var mehrere = alle.length > 1;
			if ( alle.indexOf( aktuell ) === -1 ) {
				aktuell = alle[ 0 ];
			}
			var nr = alle.indexOf( aktuell );
			var letzte = nr === alle.length - 1;
			schritte.concat( zusammenfassung ? [ zusammenfassung ] : [] ).forEach( function ( s ) {
				s.hidden = alle.indexOf( s ) === -1 || ( mehrere && s !== aktuell );
			} );
			abschluss.hidden = mehrere && ! letzte;
			zurueck.hidden = ! mehrere || nr === 0;
			weiter.parentNode.hidden = ! mehrere || letzte;
			submit.parentNode.hidden = mehrere && ! letzte;
			fortschritt.hidden = ! mehrere;
			if ( mehrere ) {
				fortschritt.querySelector( '.ht-formular__fortschritt-text' ).textContent = ( T.textSchritt || '%1$s / %2$s' ).replace( '%1$s', nr + 1 ).replace( '%2$s', alle.length );
				fortschritt.querySelector( '.ht-formular__balken span' ).style.width = Math.round( ( ( nr + 1 ) / alle.length ) * 100 ) + '%';
			}
		}
		function gehe( ziel ) {
			aktuell = ziel;
			if ( ziel === zusammenfassung ) {
				zusammenfassen();
			}
			zeigen();
			var titel = ziel.querySelector( '.ht-formular__schritt-titel' );
			if ( titel ) {
				titel.focus( { preventScroll: true } );
			}
			if ( root.getBoundingClientRect().top < 0 ) {
				root.scrollIntoView( { block: 'start', behavior: reduziert ? 'auto' : 'smooth' } );
			}
		}

		// ------------------------------------------------------------ Prüfung im Browser (der Server prüft trotzdem)
		function feldFehler( f ) {
			var c = steuer( f ).filter( function ( x ) {
				return ! x.disabled;
			} );
			if ( ! c.length ) {
				return '';
			}
			var pflicht = f.dataset.pflicht === '1';
			if ( istGruppe( c ) ) {
				var gewaehlt = c.some( function ( i ) {
					return i.checked;
				} );
				return pflicht && ! gewaehlt ? T.textWahl : '';
			}
			var el = c[ 0 ];
			if ( el.type === 'file' ) {
				return dateiFehler( el, pflicht );
			}
			if ( el.type === 'checkbox' ) {
				return pflicht && ! el.checked ? T.textBestaetigen : '';
			}
			var v = el.value.trim();
			var val = el.validity || {};
			if ( v === '' ) {
				if ( val.badInput ) {
					return T.textFormat;
				}
				return pflicht ? ( el.tagName === 'SELECT' ? T.textWahl : T.textPflicht ) : '';
			}
			if ( val.typeMismatch ) {
				return el.type === 'email' ? T.textEmail : T.textFormat;
			}
			if ( val.badInput || ( el.type === 'tel' && ! /^[0-9 +()\/.\-]{3,}$/.test( v ) ) ) {
				return T.textFormat;
			}
			if ( val.rangeUnderflow || val.rangeOverflow ) {
				return T.textBereich;
			}
			var min = parseInt( el.getAttribute( 'minlength' ), 10 );
			if ( val.tooLong || ( min && v.length < min ) ) {
				return T.textLaenge;
			}
			return '';
		}
		function dateiFehler( el, pflicht ) {
			var dateien = liste( el.files || [] );
			if ( ! dateien.length ) {
				return pflicht ? T.textDatei : '';
			}
			if ( ! el.multiple && dateien.length > 1 ) {
				return T.textDateieins;
			}
			var erlaubt = ( el.accept || '' ).toLowerCase().split( ',' );
			var max = Number( el.dataset.max ) || 0;
			for ( var i = 0; i < dateien.length; i++ ) {
				var d = dateien[ i ];
				var ext = d.name.indexOf( '.' ) === -1 ? '' : '.' + d.name.split( '.' ).pop().toLowerCase();
				if ( erlaubt.indexOf( ext ) === -1 ) {
					return T.textDateityp.replace( '%s', d.name );
				}
				if ( max && d.size > max ) {
					return T.textDateigroesse.replace( '%s', d.name );
				}
			}
			// Gesamtgrenze (Mail-Anhang): alle Datei-Felder, die gesendet würden.
			var gesamt = 0;
			liste( form.querySelectorAll( 'input[type="file"]' ) ).forEach( function ( i ) {
				if ( ! i.matches( ':disabled' ) ) {
					liste( i.files || [] ).forEach( function ( x ) {
						gesamt += x.size;
					} );
				}
			} );
			return Number( T.maxGesamt ) && gesamt > Number( T.maxGesamt ) ? T.textDateigesamt : '';
		}
		function groesse( b ) {
			var lang = document.documentElement.lang || undefined;
			return b < 1048576 ? Math.max( 1, Math.round( b / 1024 ) ) + ' KB' : ( b / 1048576 ).toLocaleString( lang, { maximumFractionDigits: 1 } ) + ' MB';
		}
		/** Dateiliste mit „Entfernen“; bei mehreren Dateien ergänzt eine neue Auswahl die bisherige. */
		function dateiFeld( input ) {
			var ul = input.closest( '[data-feld]' ).querySelector( '.ht-form__dateien' );
			var gewaehlt = [];
			try {
				new window.DataTransfer(); // eslint-disable-line no-new
			} catch ( e ) {
				return; // Ohne DataTransfer: normale Dateiauswahl des Browsers.
			}
			function zeichnen() {
				var dt = new window.DataTransfer();
				gewaehlt.forEach( function ( d ) {
					dt.items.add( d );
				} );
				input.files = dt.files;
				ul.textContent = '';
				ul.hidden = ! gewaehlt.length;
				gewaehlt.forEach( function ( d, i ) {
					var li = document.createElement( 'li' );
					var name = document.createElement( 'span' );
					name.textContent = d.name + ' (' + groesse( d.size ) + ')';
					var knopf = document.createElement( 'button' );
					knopf.type = 'button';
					knopf.className = 'ht-form__datei-weg';
					knopf.textContent = T.textEntfernen;
					knopf.setAttribute( 'aria-label', T.textEntfernen + ': ' + d.name );
					knopf.addEventListener( 'click', function () {
						gewaehlt.splice( i, 1 );
						zeichnen();
						input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
						var naechster = ul.querySelectorAll( '.ht-form__datei-weg' )[ Math.min( i, gewaehlt.length - 1 ) ];
						( naechster || input ).focus();
					} );
					li.appendChild( name );
					li.appendChild( knopf );
					ul.appendChild( li );
				} );
			}
			input.addEventListener( 'change', function ( e ) {
				if ( ! e.isTrusted ) {
					return; // eigenes Ereignis aus „Entfernen“
				}
				var neu = liste( input.files || [] );
				gewaehlt = input.multiple
					? gewaehlt.concat(
							neu.filter( function ( d ) {
								return ! gewaehlt.some( function ( g ) {
									return g.name === d.name && g.size === d.size;
								} );
							} )
					  )
					: neu.slice( 0, 1 );
				zeichnen();
			} );
		}
		liste( form.querySelectorAll( 'input[type="file"]' ) ).forEach( dateiFeld );

		function fehlerSetzen( name, text ) {
			var slot = form.querySelector( '.ht-form__error[data-for="' + name + '"]' );
			var el = form.elements[ name ] || form.elements[ name + '[]' ];
			if ( el && ! el.tagName && el.length ) {
				el = el[ 0 ]; // Radio-/Checkbox-Gruppe
			}
			if ( slot ) {
				slot.textContent = text;
			}
			if ( el ) {
				el.setAttribute( 'aria-invalid', 'true' );
			}
			return el;
		}
		function fehlerWeg( name ) {
			var slot = form.querySelector( '.ht-form__error[data-for="' + name + '"]' );
			if ( slot ) {
				slot.textContent = '';
			}
			var f = form.querySelector( '[data-feld="' + name + '"]' ) || ( slot && slot.parentNode );
			liste( f ? f.querySelectorAll( '[aria-invalid]' ) : [] ).forEach( function ( el ) {
				el.removeAttribute( 'aria-invalid' );
			} );
		}
		/** Prüft die sichtbaren Felder eines Bereichs, gibt das erste fehlerhafte Element zurück. */
		function pruefe( bereich ) {
			var erstes = null;
			felder.forEach( function ( f ) {
				if ( f.hidden || ! bereich.contains( f ) ) {
					return;
				}
				fehlerWeg( f.dataset.feld );
				var text = feldFehler( f );
				if ( text ) {
					var el = fehlerSetzen( f.dataset.feld, text );
					erstes = erstes || el;
				}
			} );
			return erstes;
		}
		function pruefeAbschluss() {
			var e = form.elements._einwilligung;
			if ( ! e ) {
				return null;
			}
			fehlerWeg( '_einwilligung' );
			return e.checked ? null : fehlerSetzen( '_einwilligung', T.textBestaetigen );
		}

		// ------------------------------------------------------------ Zusammenfassung
		function anzeigeWert( f ) {
			var c = steuer( f );
			var w = wert( f );
			if ( Array.isArray( w ) ) {
				return w.join( ', ' );
			}
			if ( c[ 0 ].type === 'checkbox' ) {
				return w ? T.textJa : '';
			}
			if ( c[ 0 ].tagName === 'SELECT' ) {
				return c[ 0 ].value ? c[ 0 ].options[ c[ 0 ].selectedIndex ].text : '';
			}
			return ( w || '' ).trim();
		}
		function zusammenfassen() {
			var ziel = zusammenfassung.querySelector( '.ht-formular__liste' );
			ziel.textContent = '';
			schritte.forEach( function ( s, i ) {
				if ( ! sicht.schritte[ i ] ) {
					return;
				}
				var block = document.createElement( 'div' );
				block.className = 'ht-formular__block';
				var kopf = document.createElement( 'div' );
				kopf.className = 'ht-formular__block-kopf';
				var titel = s.querySelector( '.ht-formular__schritt-titel' );
				var h = document.createElement( 'strong' );
				h.textContent = titel ? titel.textContent : '';
				var knopf = document.createElement( 'button' );
				knopf.type = 'button';
				knopf.className = 'ht-formular__aendern';
				knopf.textContent = T.textAendern;
				if ( titel ) {
					knopf.setAttribute( 'aria-label', T.textAendern + ': ' + titel.textContent );
				}
				knopf.addEventListener( 'click', function () {
					gehe( s );
				} );
				kopf.appendChild( h );
				kopf.appendChild( knopf );
				var dl = document.createElement( 'dl' );
				liste( s.querySelectorAll( '[data-feld][data-label]' ) ).forEach( function ( f ) {
					if ( f.hidden ) {
						return;
					}
					var text = anzeigeWert( f );
					if ( ! text ) {
						return;
					}
					var dt = document.createElement( 'dt' );
					var dd = document.createElement( 'dd' );
					dt.textContent = f.dataset.label;
					dd.textContent = text;
					dl.appendChild( dt );
					dl.appendChild( dd );
				} );
				block.appendChild( kopf );
				block.appendChild( dl );
				ziel.appendChild( block );
			} );
		}

		// ------------------------------------------------------------ Ereignisse
		function weiterGehen() {
			var fehler = pruefe( aktuell );
			if ( fehler ) {
				status.textContent = T.textPruefen;
				fehler.focus();
				return;
			}
			status.textContent = '';
			var alle = seiten();
			gehe( alle[ alle.indexOf( aktuell ) + 1 ] );
		}
		weiter.addEventListener( 'click', weiterGehen );
		zurueck.addEventListener( 'click', function () {
			status.textContent = '';
			var alle = seiten();
			gehe( alle[ Math.max( 0, alle.indexOf( aktuell ) - 1 ) ] );
		} );
		form.addEventListener( 'change', function ( e ) {
			aktualisieren();
			zeigen();
			var f = e.target.closest( '[data-feld]' );
			if ( f ) {
				fehlerWeg( f.dataset.feld );
			}
			if ( e.target.name === '_einwilligung' ) {
				fehlerWeg( '_einwilligung' );
			}
		} );
		form.addEventListener( 'input', function ( e ) {
			aktualisieren();
			zeigen();
			var f = e.target.closest( '[data-feld]' );
			if ( f && f.querySelector( '[aria-invalid]' ) && ! feldFehler( f ) ) {
				fehlerWeg( f.dataset.feld );
			}
		} );

		/** Server-Fehler: zum Schritt des ersten fehlerhaften Felds springen. */
		function serverFehler( errors ) {
			var namen = Object.keys( errors || {} );
			if ( ! namen.length ) {
				return;
			}
			var erstes = null;
			var erstesFeld = null;
			namen.forEach( function ( n ) {
				var el = fehlerSetzen( n, errors[ n ] );
				var f = form.querySelector( '[data-feld="' + n + '"]' );
				if ( ! erstes ) {
					erstes = el;
					erstesFeld = f;
				}
			} );
			var alle = seiten();
			var ziel = erstesFeld ? erstesFeld.closest( '.ht-formular__schritt' ) : alle[ alle.length - 1 ];
			if ( ziel && ziel !== aktuell && alle.indexOf( ziel ) !== -1 ) {
				aktuell = ziel;
				zeigen();
			}
			if ( erstes ) {
				erstes.focus();
			}
		}

		form.addEventListener( 'submit', function ( event ) {
			var alle = seiten();
			if ( alle.length > 1 && aktuell !== alle[ alle.length - 1 ] ) {
				event.preventDefault(); // Enter in einem Feld = „Weiter“
				weiterGehen();
				return;
			}
			if ( ! window.fetch || ! window.FormData ) {
				return; // Fallback: normales Absenden.
			}
			event.preventDefault();
			// Alle sichtbaren Schritte prüfen; beim ersten Fehler dorthin springen.
			for ( var i = 0; i < alle.length; i++ ) {
				var fehler = alle[ i ] === zusammenfassung ? null : pruefe( alle[ i ] );
				if ( fehler ) {
					if ( alle[ i ] !== aktuell ) {
						aktuell = alle[ i ];
						zeigen();
					}
					status.textContent = T.textPruefen;
					fehler.focus();
					return;
				}
			}
			var e = pruefeAbschluss();
			if ( e ) {
				status.textContent = T.textPruefen;
				e.focus();
				return;
			}
			status.textContent = T.textSenden || 'Wird gesendet …';
			submit.disabled = true;

			fetch( form.dataset.endpoint, {
				method: 'POST',
				body: new FormData( form ),
				credentials: 'same-origin',
			} )
				.then( function ( response ) {
					return response.json();
				} )
				.then( function ( data ) {
					if ( data && data.ok ) {
						status.textContent = '';
						form.hidden = true;
						thanks.hidden = false;
						root.classList.add( 'is-sent' );
						thanks.focus();
						return;
					}
					status.textContent = ( data && data.message ) || T.textFehler || 'Es ist ein Fehler aufgetreten.';
					serverFehler( data && data.errors );
				} )
				.catch( function () {
					status.textContent = T.textVerbindung || 'Verbindung fehlgeschlagen. Bitte versuchen Sie es erneut.';
				} )
				.finally( function () {
					submit.disabled = false;
				} );
		} );

		root.classList.add( 'is-js' );
		aktualisieren();
		zeigen();
	}

	if ( L ) {
		document.querySelectorAll( '.ht-formular__form' ).forEach( init );
	}
} )();
