<?php
/**
 * Ausgabe des Formulars hypetech/formular (Plan 2026-12-07-formulare, Teil 2).
 * Ohne JavaScript stehen alle Schritte untereinander; Bedingungen (data-wenn) und Schritte steuert view.js (Teil 3).
 * Datei-Felder folgen in Teil 4.
 *
 * @var array $attributes Block-Attribute.
 * @package HypetechCore
 */

defined( 'ABSPATH' ) || exit;

$hypetech_fid  = sanitize_key( (string) ( $attributes['formular'] ?? '' ) );
$hypetech_form = '' !== $hypetech_fid ? hypetech_form_get( $hypetech_fid ) : null;
if ( ! $hypetech_form ) {
	// Für Besucher nichts ausgeben; Redakteure sehen den Hinweis im Editor bzw. hier.
	if ( current_user_can( 'edit_pages' ) ) {
		printf( '<p class="ht-form__fehlt"><strong>%s</strong></p>', esc_html( sprintf( 'Formular „%s“ ist nicht in site.json → formulare definiert (npm run import).', $hypetech_fid ) ) );
	}
	return;
}

$hypetech_form_nr = hypetech_formular_nr();
$hypetech_id = 'hf-' . $hypetech_fid . ( $hypetech_form_nr > 1 ? '-' . $hypetech_form_nr : '' );

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- nur Anzeige des Ergebnisses nach dem Fallback-POST.
$hypetech_dieses = isset( $_GET['ht_formular'] ) && sanitize_key( wp_unslash( $_GET['ht_formular'] ) ) === $hypetech_fid;
$hypetech_status = $hypetech_dieses && isset( $_GET['ht_status'] ) ? sanitize_key( wp_unslash( $_GET['ht_status'] ) ) : '';
$hypetech_msg    = $hypetech_dieses && isset( $_GET['ht_msg'] ) ? sanitize_text_field( rawurldecode( wp_unslash( $_GET['ht_msg'] ) ) ) : '';
// phpcs:enable
$hypetech_ok = 'ok' === $hypetech_status;
$hypetech_de = str_starts_with( get_locale(), 'de' );

$hypetech_button = wp_strip_all_tags( (string) ( $attributes['buttonText'] ?? '' ) );
$hypetech_thanks = wp_strip_all_tags( (string) ( $attributes['successText'] ?? '' ) );
if ( ! $hypetech_de && ( '' === $hypetech_button || 'Absenden' === $hypetech_button ) ) {
	$hypetech_button = 'Send';
}
if ( ! $hypetech_de && ( '' === $hypetech_thanks || str_starts_with( $hypetech_thanks, 'Vielen Dank! Ihre Anfrage' ) ) ) {
	$hypetech_thanks = 'Thank you! Your request has arrived – we will get back to you shortly.';
}
if ( '' === $hypetech_button ) {
	$hypetech_button = 'Absenden';
}
$hypetech_priv_pfad = (string) ( $attributes['privacyUrl'] ?? '' );
if ( '' === $hypetech_priv_pfad ) {
	$hypetech_priv_pfad = get_privacy_policy_url() ? wp_make_link_relative( get_privacy_policy_url() ) : ( $hypetech_de ? '/datenschutz/' : '/privacy-policy/' );
}
$hypetech_priv     = home_url( $hypetech_priv_pfad );
$hypetech_optional = hypetech_t( '(optional)', '(optional)' );
$hypetech_mehrere  = count( $hypetech_form['schritte'] ) > 1;
$hypetech_uploads  = hypetech_formular_hat_uploads( $hypetech_form );

/**
 * data-wenn-Attribut für view.js.
 */
$hypetech_wenn = static function ( array $def ): string {
	return empty( $def['wenn'] ) ? '' : ' data-wenn="' . esc_attr( wp_json_encode( $def['wenn'] ) ) . '"';
};

/**
 * Beschriftung mit Pflicht-Stern bzw. „(optional)“.
 */
$hypetech_beschriftung = static function ( array $feld ) use ( $hypetech_optional ): void {
	echo esc_html( $feld['label'] );
	if ( ! empty( $feld['pflicht'] ) ) {
		echo ' <span aria-hidden="true">*</span>';
	} else {
		echo ' <span class="ht-form__optional">' . esc_html( $hypetech_optional ) . '</span>';
	}
};

/**
 * Ein Feld ausgeben.
 */
$hypetech_feld = static function ( array $feld ) use ( $hypetech_id, $hypetech_wenn, $hypetech_beschriftung, $hypetech_uploads ): void {
	$typ   = $feld['typ'];
	$name  = $feld['name'];
	$fid   = $hypetech_id . '-' . $name;
	$klass = 'ht-form__field ht-form__field--' . $typ . ( 'halb' === ( $feld['breite'] ?? 'voll' ) ? ' is-halb' : '' );
	$attr  = ' data-feld="' . esc_attr( $name ) . '"' . $hypetech_wenn( $feld )
		. ( 'hinweis' !== $typ ? ' data-label="' . esc_attr( $feld['label'] ) . '"' : '' )
		. ( ! empty( $feld['pflicht'] ) ? ' data-pflicht="1"' : '' );

	if ( 'datei' === $typ && ! $hypetech_uploads ) {
		return; // Modus „link“ folgt in Teil 5.
	}
	if ( 'hinweis' === $typ ) {
		printf( '<div class="%s"%s>', esc_attr( $klass ), $attr ); // phpcs:ignore WordPress.Security.EscapeOutput -- $attr ist escaped.
		if ( '' !== $feld['label'] ) {
			printf( '<p class="ht-form__hinweis-titel"><strong>%s</strong></p>', esc_html( $feld['label'] ) );
		}
		echo wpautop( esc_html( $feld['text'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- Text ist escaped.
		echo '</div>';
		return;
	}

	$pflicht = ! empty( $feld['pflicht'] );
	$hilfe   = $feld['hilfe'] ?? '';
	$beschr  = trim( ( '' !== $hilfe ? $fid . '-hilfe ' : '' ) . $fid . '-err' );
	$gemeins = ' aria-describedby="' . esc_attr( $beschr ) . '"' . ( $pflicht ? ' required aria-required="true"' : '' );
	$gruppe  = in_array( $typ, array( 'radio', 'checkboxen' ), true );

	printf( '<%s class="%s"%s>', $gruppe ? 'fieldset' : 'div', esc_attr( $klass ), $attr ); // phpcs:ignore WordPress.Security.EscapeOutput -- $attr ist escaped.

	if ( $gruppe ) {
		echo '<legend>';
		$hypetech_beschriftung( $feld );
		echo '</legend>';
		$art = 'radio' === $typ ? 'radio' : 'checkbox';
		$nam = 'radio' === $typ ? $name : $name . '[]';
		echo '<div class="ht-form__optionen">';
		foreach ( $feld['optionen'] as $i => $option ) {
			$oid = $fid . '-' . $i;
			printf(
				'<label class="ht-form__option" for="%1$s"><input type="%2$s" id="%1$s" name="%3$s" value="%4$s"%5$s> <span>%6$s</span></label>',
				esc_attr( $oid ),
				esc_attr( $art ),
				esc_attr( $nam ),
				esc_attr( $option ),
				// required nur bei Radios (Gruppe); bei Checkboxen hieße es „genau diese Option“ → prüft view.js/Server.
				0 === $i && 'radio' === $typ ? $gemeins : ' aria-describedby="' . esc_attr( $beschr ) . '"', // phpcs:ignore WordPress.Security.EscapeOutput -- escaped.
				esc_html( $option )
			);
		}
		echo '</div>';
	} elseif ( 'checkbox' === $typ ) {
		printf(
			'<label class="ht-form__option" for="%1$s"><input type="checkbox" id="%1$s" name="%2$s" value="1"%3$s> <span>',
			esc_attr( $fid ),
			esc_attr( $name ),
			$gemeins // phpcs:ignore WordPress.Security.EscapeOutput -- escaped.
		);
		$hypetech_beschriftung( $feld );
		echo '</span></label>';
	} elseif ( 'datei' === $typ ) {
		echo '<label for="' . esc_attr( $fid ) . '">';
		$hypetech_beschriftung( $feld );
		echo '</label>';
		$max  = hypetech_formular_max_bytes( $feld );
		$info = hypetech_formular_typen_text( $feld ) . ' · '
			/* translators: %s: Größe */
			. sprintf( hypetech_t( 'bis %s je Datei', 'up to %s per file' ), size_format( $max, 0 ) )
			. ( ! empty( $feld['mehrere'] ) ? ' · ' . hypetech_t( 'mehrere Dateien möglich', 'several files allowed' ) : '' );
		printf(
			'<input type="file" id="%1$s" name="%2$s[]" accept="%3$s" data-max="%4$d"%5$s aria-describedby="%1$s-info %6$s"%7$s>',
			esc_attr( $fid ),
			esc_attr( $name ),
			esc_attr( implode( ',', array_map( static fn( $x ) => '.' . $x, $feld['typen'] ) ) ),
			(int) $max,
			! empty( $feld['mehrere'] ) ? ' multiple' : '',
			esc_attr( $beschr ),
			$pflicht ? ' required aria-required="true"' : ''
		);
		printf( '<span class="ht-form__hilfe" id="%s-info">%s</span>', esc_attr( $fid ), esc_html( $info ) );
		echo '<ul class="ht-form__dateien" hidden></ul>';
	} else {
		echo '<label for="' . esc_attr( $fid ) . '">';
		$hypetech_beschriftung( $feld );
		echo '</label>';
		$extra = '';
		if ( isset( $feld['platzhalter'] ) ) {
			$extra .= ' placeholder="' . esc_attr( $feld['platzhalter'] ) . '"';
		}
		if ( isset( $feld['auto'] ) ) {
			$extra .= ' autocomplete="' . esc_attr( $feld['auto'] ) . '"';
		}
		if ( 'zahl' === $typ || 'datum' === $typ ) {
			foreach ( array( 'min', 'max' ) as $k ) {
				if ( isset( $feld[ $k ] ) ) {
					$extra .= ' ' . $k . '="' . esc_attr( (string) $feld[ $k ] ) . '"';
				}
			}
			if ( 'zahl' === $typ ) {
				$extra .= ' step="any" inputmode="decimal"';
			}
		} else {
			$max    = min( HYPETECH_FORMULAR_LAENGE_MAX, (int) ( $feld['max'] ?? HYPETECH_FORMULAR_LAENGE[ $typ ] ?? 200 ) );
			$extra .= ' maxlength="' . $max . '"' . ( isset( $feld['min'] ) ? ' minlength="' . (int) $feld['min'] . '"' : '' );
		}

		if ( 'textarea' === $typ ) {
			printf( '<textarea id="%s" name="%s" rows="6"%s%s></textarea>', esc_attr( $fid ), esc_attr( $name ), $gemeins, $extra ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped.
		} elseif ( 'auswahl' === $typ ) {
			printf( '<select id="%s" name="%s"%s>', esc_attr( $fid ), esc_attr( $name ), $gemeins ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped.
			printf( '<option value="">%s</option>', esc_html( hypetech_t( 'Bitte wählen …', 'Please choose …' ) ) );
			foreach ( $feld['optionen'] as $option ) {
				printf( '<option value="%1$s">%2$s</option>', esc_attr( $option ), esc_html( $option ) );
			}
			echo '</select>';
		} else {
			$html_typ = array(
				'text'  => 'text',
				'email' => 'email',
				'tel'   => 'tel',
				'zahl'  => 'number',
				'datum' => 'date',
			)[ $typ ];
			printf( '<input type="%s" id="%s" name="%s"%s%s>', esc_attr( $html_typ ), esc_attr( $fid ), esc_attr( $name ), $gemeins, $extra ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped.
		}
	}
	if ( '' !== $hilfe ) {
		printf( '<span class="ht-form__hilfe" id="%s-hilfe">%s</span>', esc_attr( $fid ), esc_html( $hilfe ) );
	}
	printf( '<span class="ht-form__error" id="%s-err" data-for="%s"></span>', esc_attr( $fid ), esc_attr( $name ) );
	echo $gruppe ? '</fieldset>' : '</div>';
};

$hypetech_wrapper = get_block_wrapper_attributes(
	array(
		'class' => 'ht-form ht-formular' . ( $hypetech_mehrere ? ' ht-formular--schritte' : '' ) . ( $hypetech_ok ? ' is-sent' : '' ),
		'id'    => 'formular-' . $hypetech_fid . ( $hypetech_form_nr > 1 ? '-' . $hypetech_form_nr : '' ),
	)
);
?>
<div <?php echo $hypetech_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput ?>>
	<form class="ht-formular__form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
		data-endpoint="<?php echo esc_url( rest_url( 'hypetech/v1/formular/' . $hypetech_fid ) ); ?>"
		data-text-senden="<?php echo esc_attr( hypetech_t( 'Wird gesendet …', 'Sending …' ) ); ?>"
		data-text-fehler="<?php echo esc_attr( hypetech_t( 'Es ist ein Fehler aufgetreten.', 'Something went wrong.' ) ); ?>"
		data-text-verbindung="<?php echo esc_attr( hypetech_t( 'Verbindung fehlgeschlagen. Bitte versuchen Sie es erneut.', 'Connection failed. Please try again.' ) ); ?>"
		data-text-pflicht="<?php echo esc_attr( hypetech_t( 'Bitte füllen Sie dieses Feld aus.', 'Please fill in this field.' ) ); ?>"
		data-text-wahl="<?php echo esc_attr( hypetech_t( 'Bitte wählen Sie aus.', 'Please make a selection.' ) ); ?>"
		data-text-bestaetigen="<?php echo esc_attr( hypetech_t( 'Bitte bestätigen Sie dieses Feld.', 'Please confirm this field.' ) ); ?>"
		data-text-email="<?php echo esc_attr( hypetech_t( 'Bitte geben Sie eine gültige E-Mail-Adresse an.', 'Please enter a valid email address.' ) ); ?>"
		data-text-format="<?php echo esc_attr( hypetech_t( 'Bitte prüfen Sie diese Angabe.', 'Please check this entry.' ) ); ?>"
		data-text-bereich="<?php echo esc_attr( hypetech_t( 'Dieser Wert ist nicht möglich.', 'This value is not possible.' ) ); ?>"
		data-text-laenge="<?php echo esc_attr( hypetech_t( 'Bitte prüfen Sie die Länge der Eingabe.', 'Please check the length of your entry.' ) ); ?>"
		data-text-pruefen="<?php echo esc_attr( hypetech_t( 'Bitte prüfen Sie die markierten Felder.', 'Please check the highlighted fields.' ) ); ?>"
		data-text-schritt="<?php echo esc_attr( hypetech_t( 'Schritt %1$s von %2$s', 'Step %1$s of %2$s' ) ); ?>"
		data-text-ja="<?php echo esc_attr( hypetech_t( 'ja', 'yes' ) ); ?>"
		data-text-aendern="<?php echo esc_attr( hypetech_t( 'Ändern', 'Edit' ) ); ?>"
		<?php if ( $hypetech_uploads ) : ?>
			enctype="multipart/form-data"
			data-max-gesamt="<?php echo (int) hypetech_formular_max_gesamt( $hypetech_form ); ?>"
			data-text-datei="<?php echo esc_attr( hypetech_t( 'Bitte wählen Sie eine Datei aus.', 'Please choose a file.' ) ); ?>"
			data-text-dateityp="<?php echo esc_attr( hypetech_t( 'Die Datei „%s“ hat ein nicht erlaubtes Format.', 'The file “%s” has a format that is not allowed.' ) ); ?>"
			data-text-dateigroesse="<?php echo esc_attr( hypetech_t( 'Die Datei „%s“ ist zu groß.', 'The file “%s” is too large.' ) ); ?>"
			data-text-dateigesamt="<?php echo esc_attr( sprintf( hypetech_t( 'Die Dateien sind zusammen zu groß (höchstens %s).', 'The files are too large in total (at most %s).' ), size_format( hypetech_formular_max_gesamt( $hypetech_form ), 0 ) ) ); ?>"
			data-text-dateieins="<?php echo esc_attr( hypetech_t( 'Bitte wählen Sie nur eine Datei aus.', 'Please choose only one file.' ) ); ?>"
			data-text-entfernen="<?php echo esc_attr( hypetech_t( 'Entfernen', 'Remove' ) ); ?>"
		<?php endif; ?>
		novalidate <?php echo $hypetech_ok ? 'hidden' : ''; ?>>
		<input type="hidden" name="action" value="hypetech_formular">
		<input type="hidden" name="formular" value="<?php echo esc_attr( $hypetech_fid ); ?>">
		<input type="hidden" name="_ht" value="<?php echo esc_attr( hypetech_contact_token() ); ?>">
		<input type="hidden" name="_seite" value="<?php echo esc_url( get_permalink() ? get_permalink() : home_url( '/' ) ); ?>">
		<div class="ht-form__hp" aria-hidden="true">
			<label for="<?php echo esc_attr( $hypetech_id ); ?>-website"><?php echo esc_html( hypetech_t( 'Website (bitte leer lassen)', 'Website (please leave empty)' ) ); ?></label>
			<input type="text" id="<?php echo esc_attr( $hypetech_id ); ?>-website" name="website" tabindex="-1" autocomplete="off">
		</div>

		<div class="ht-formular__fortschritt" hidden>
			<p class="ht-formular__fortschritt-text" aria-live="polite"></p>
			<div class="ht-formular__balken" aria-hidden="true"><span></span></div>
		</div>

		<?php foreach ( $hypetech_form['schritte'] as $hypetech_i => $hypetech_schritt ) : ?>
			<fieldset class="ht-formular__schritt" data-schritt="<?php echo (int) $hypetech_i; ?>"<?php echo $hypetech_wenn( $hypetech_schritt ); // phpcs:ignore WordPress.Security.EscapeOutput ?>>
				<?php if ( $hypetech_mehrere && '' !== $hypetech_schritt['titel'] ) : ?>
					<legend class="ht-formular__schritt-titel" tabindex="-1"><?php echo esc_html( $hypetech_schritt['titel'] ); ?></legend>
				<?php endif; ?>
				<div class="ht-formular__felder">
					<?php
					foreach ( $hypetech_schritt['felder'] as $hypetech_f ) {
						$hypetech_feld( $hypetech_f );
					}
					?>
				</div>
			</fieldset>
		<?php endforeach; ?>

		<?php if ( ! empty( $hypetech_form['zusammenfassung'] ) ) : ?>
			<div class="ht-formular__zusammenfassung" hidden>
				<p class="ht-formular__schritt-titel" tabindex="-1"><?php echo esc_html( hypetech_t( 'Ihre Angaben prüfen', 'Check your details' ) ); ?></p>
				<div class="ht-formular__liste"></div>
			</div>
		<?php endif; ?>

		<div class="ht-formular__abschluss">
		<?php if ( '' !== $hypetech_form['einwilligung'] ) : ?>
			<div class="ht-form__field ht-form__field--checkbox ht-formular__einwilligung">
				<label class="ht-form__option" for="<?php echo esc_attr( $hypetech_id ); ?>-einwilligung">
					<input type="checkbox" id="<?php echo esc_attr( $hypetech_id ); ?>-einwilligung" name="_einwilligung" value="1" required aria-required="true" aria-describedby="<?php echo esc_attr( $hypetech_id ); ?>-einwilligung-err">
					<span><?php echo esc_html( $hypetech_form['einwilligung'] ); ?> <span aria-hidden="true">*</span></span>
				</label>
				<span class="ht-form__error" id="<?php echo esc_attr( $hypetech_id ); ?>-einwilligung-err" data-for="_einwilligung"></span>
			</div>
		<?php endif; ?>

		<p class="ht-form__privacy">
			<?php if ( 'link' === $hypetech_form['uploads'] && $hypetech_uploads ) : ?>
				<?php
				$hypetech_tage = (int) $hypetech_form['link_tage'];
				if ( $hypetech_de ) {
					printf( 'Mit dem Absenden werden Ihre Angaben zur Bearbeitung Ihrer Anfrage per E-Mail an uns übermittelt. Hochgeladene Dateien werden dafür bis zu %d Tage geschützt auf dieser Website gespeichert und danach automatisch gelöscht. Mehr in der <a href="%s">Datenschutzerklärung</a>.', (int) $hypetech_tage, esc_url( $hypetech_priv ) );
				} else {
					printf( 'We use your details only to answer your request; they are sent to us by email. Uploaded files are stored securely on this website for up to %d days and then deleted automatically. See the <a href="%s">privacy policy</a>.', (int) $hypetech_tage, esc_url( $hypetech_priv ) );
				}
				?>
			<?php elseif ( $hypetech_de ) : ?>
				Mit dem Absenden werden Ihre Angaben zur Bearbeitung Ihrer Anfrage per E-Mail an uns übermittelt und nicht auf dieser Website gespeichert. Mehr in der <a href="<?php echo esc_url( $hypetech_priv ); ?>">Datenschutzerklärung</a>.
			<?php else : ?>
				We use your details only to answer your request. They are sent to us by email and not stored on this website. See the <a href="<?php echo esc_url( $hypetech_priv ); ?>">privacy policy</a>.
			<?php endif; ?>
		</p>
		</div>

		<p class="ht-form__status" role="status" aria-live="polite"><?php echo 'fehler' === $hypetech_status ? esc_html( $hypetech_msg ) : ''; ?></p>

		<div class="ht-formular__aktionen">
			<button type="button" class="ht-formular__zurueck" hidden><?php echo esc_html( hypetech_t( 'Zurück', 'Back' ) ); ?></button>
			<div class="wp-block-button ht-formular__weiter-knopf" hidden>
				<button type="button" class="wp-block-button__link wp-element-button ht-formular__weiter"><?php echo esc_html( hypetech_t( 'Weiter', 'Next' ) ); ?></button>
			</div>
			<div class="wp-block-button ht-formular__senden-knopf">
				<button type="submit" class="wp-block-button__link wp-element-button ht-form__submit"><?php echo esc_html( $hypetech_button ); ?></button>
			</div>
		</div>
	</form>
	<div class="ht-form__thanks" role="status" aria-live="polite" tabindex="-1" <?php echo $hypetech_ok ? '' : 'hidden'; ?>>
		<p><?php echo esc_html( $hypetech_thanks ); ?></p>
	</div>
</div>
