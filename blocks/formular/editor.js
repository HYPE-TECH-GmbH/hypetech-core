/* HYPE:TECH Formular – Editor-Vorschau ohne Build-Schritt.
 * Aufbau kommt aus site.json → formulare (window.hypetechFormulare). Kunde ändert nur Button- und Danke-Text;
 * die Auswahl des Formulars sehen nur Admins. */
( function ( blocks, element, blockEditor, components ) {
	'use strict';
	var el = element.createElement;
	var RichText = blockEditor.RichText;
	var useBlockProps = blockEditor.useBlockProps;
	var InspectorControls = blockEditor.InspectorControls;
	var daten = window.hypetechFormulare || { formulare: {}, darfWaehlen: false };

	function Feld( f ) {
		var label = f.label + ( f.pflicht ? ' *' : '' ) + ( f.wenn ? ' (bedingt)' : '' );
		if ( f.typ === 'hinweis' ) {
			return el( 'p', { className: 'ht-form__field ht-form__hinweis' }, f.label );
		}
		if ( f.typ === 'datei' ) {
			return el( 'div', { className: 'ht-form__field' }, el( 'label', null, label ), el( 'input', { type: 'file', disabled: true } ) );
		}
		var feld = f.typ === 'textarea' ? el( 'textarea', { disabled: true, rows: 3 } ) : el( 'input', { disabled: true } );
		return el( 'div', { className: 'ht-form__field' }, el( 'label', null, label ), feld );
	}

	function Vorschau( form ) {
		var mehrere = form.schritte.length > 1;
		return form.schritte.map( function ( s, i ) {
			return el(
				'div',
				{ key: i, className: 'ht-formular__schritt' },
				mehrere ? el( 'p', { className: 'ht-formular__schritt-titel' }, ( i + 1 ) + '. ' + ( s.titel || 'Schritt' ) + ( s.wenn ? ' (bedingt)' : '' ) ) : null,
				s.felder.map( function ( f, j ) {
					return el( element.Fragment, { key: j }, Feld( f ) );
				} )
			);
		} );
	}

	blocks.registerBlockType( 'hypetech/formular', {
		edit: function ( props ) {
			var a = props.attributes;
			var form = daten.formulare[ a.formular ];
			var ids = Object.keys( daten.formulare );
			var auswahl = daten.darfWaehlen
				? el(
						InspectorControls,
						null,
						el(
							components.PanelBody,
							{ title: 'Formular' },
							el( components.SelectControl, {
								label: 'Formular aus site.json',
								value: a.formular,
								options: [ { label: '– wählen –', value: '' } ].concat(
									ids.map( function ( id ) {
										return { label: id + ( daten.formulare[ id ].betreff ? ' – ' + daten.formulare[ id ].betreff : '' ), value: id };
									} )
								),
								onChange: function ( v ) {
									props.setAttributes( { formular: v } );
								},
							} ),
							el( components.TextControl, {
								label: 'Link zur Datenschutzerklärung (leer = automatisch)',
								value: a.privacyUrl,
								onChange: function ( v ) {
									props.setAttributes( { privacyUrl: v } );
								},
							} )
						)
				  )
				: null;

			return el(
				'div',
				useBlockProps( { className: 'ht-form ht-form--editor ht-formular' } ),
				auswahl,
				form
					? Vorschau( form )
					: el( 'p', { className: 'ht-form__fehlt' }, a.formular ? 'Formular „' + a.formular + '“ fehlt in site.json → formulare.' : 'Kein Formular gewählt.' ),
				el(
					'div',
					{ className: 'wp-block-button' },
					el( RichText, {
						tagName: 'span',
						className: 'wp-block-button__link wp-element-button',
						value: a.buttonText,
						allowedFormats: [],
						withoutInteractiveFormatting: true,
						placeholder: 'Button-Text',
						onChange: function ( v ) {
							props.setAttributes( { buttonText: v } );
						},
					} )
				),
				el(
					'div',
					{ className: 'ht-form__editor-thanks' },
					el( 'strong', null, 'Text nach dem Absenden: ' ),
					el( RichText, {
						tagName: 'span',
						value: a.successText,
						allowedFormats: [],
						placeholder: 'Danke-Text',
						onChange: function ( v ) {
							props.setAttributes( { successText: v } );
						},
					} )
				)
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components );
