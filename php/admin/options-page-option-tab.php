<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds the Options tab to the Quiz Settings page.
 *
 * @return void
 * @since 6.2.0
 */
function qsm_settings_options_tab() {
	global $mlwQuizMasterNext;
	$mlwQuizMasterNext->pluginHelper->register_quiz_settings_tabs( __( 'Options', 'quiz-master-next' ), 'qsm_options_option_tab_content', 'options');
}
add_action( 'init', 'qsm_settings_options_tab', 5 );

/**
 * Adds the options content to the Quiz Settings page.
 *
 * Kit layout (11.3.0): sub-tabs (L-03) and setting rows (L-06) for Core's own
 * settings. Each Core row keeps the control markup QSM_Fields printed before
 * (same ids, names, classes and saved values), so the show / hide and grey-out
 * rules in qsm-admin.js and add-on scripts work as before. Settings registered
 * or changed by add-ons keep today's markup (QSM_Fields::is_core_field()).
 *
 * @return void
 * @since 6.2.0
 * @since 11.3.0 admin UI kit layout
 */
function qsm_options_option_tab_content() {
	global $mlwQuizMasterNext;
	add_filter( 'qsm_fields_ui_renderers', 'qsm_options_tab_ui_renderers' );
	QSM_Fields::set_ui_layout( true );
	echo '<div class="qsm-ui qsm-ui-text qsm-ui-options-tab">';
	$mlwQuizMasterNext->pluginHelper->generate_settings_section( 'quiz_options' );
	echo '</div>';
	QSM_Fields::set_ui_layout( false );
	remove_filter( 'qsm_fields_ui_renderers', 'qsm_options_tab_ui_renderers' );
}

/**
 * Kit renderers for the Options tab (QSM_Fields, Core's own fields only).
 *
 * @since 11.3.0
 * @param array $renderers type => callable.
 * @return array
 */
function qsm_options_tab_ui_renderers( $renderers ) {
	foreach ( array( 'radio', 'checkbox', 'number', 'multiple_fields', 'category', 'selectinput' ) as $type ) {
		$renderers[ $type ] = 'qsm_options_tab_ui_row';
	}
	return $renderers;
}

/**
 * Kit setting row (L-06) for a Core option.
 *
 * The control is the legacy generator's own cell markup, unchanged: the show / hide
 * rules find their fieldsets, inputs and help text by the same ids and classes, and
 * the row keeps the legacy row's classes and inline display.
 *
 * @since 11.3.0
 * @param array $field Field definition (defaults applied).
 * @param mixed $value Saved value (the whole section for multiple_fields).
 * @return array|string array( 'html', 'row_class', 'row_style' ).
 */
function qsm_options_tab_ui_row( $field, $value ) {
	$method = 'generate_' . $field['type'] . '_field';
	if ( ! method_exists( 'QSM_Fields', $method ) ) {
		return '';
	}
	ob_start();
	QSM_Fields::$method( $field, $value );
	$legacy = ob_get_clean();

	$td_open  = stripos( $legacy, '<td' );
	$td_start = false !== $td_open ? strpos( $legacy, '>', $td_open ) : false;
	$td_end   = strripos( $legacy, '</td>' );
	if ( ! preg_match( '#^\s*<tr\b([^>]*)>#i', $legacy, $tr ) || false === $td_start || false === $td_end || $td_end <= $td_start ) {
		// Not the markup we expect: print the legacy row as it is.
		return '<table class="form-table">' . $legacy . '</table>';
	}
	$control   = substr( $legacy, $td_start + 1, $td_end - $td_start - 1 );
	$row_class = preg_match( '#\bclass\s*=\s*"([^"]*)"#i', $tr[1], $m ) ? $m[1] : '';
	$row_style = preg_match( '#\bstyle\s*=\s*"([^"]*)"#i', $tr[1], $m ) ? $m[1] : '';

	// Category pickers print their label inside the cell, like before.
	$label = '';
	if ( ! in_array( $field['type'], array( 'category', 'selectinput' ), true ) ) {
		$text  = wp_kses_post( $field['label'] );
		$label = 'number' === $field['type'] && ! empty( $field['id'] ) ? '<label for="' . esc_attr( $field['id'] ) . '">' . $text . '</label>' : '<span class="qsm-ui-opt-label-text">' . $text . '</span>';
		if ( isset( $field['tooltip'] ) && '' !== $field['tooltip'] ) {
			$label .= '<span class="qsm-ui-help">' . wp_kses_post( $field['tooltip'] ) . '</span>';
		}
	}
	$row_classes = array( 'qsm-ui-setting-row', 'qsm-ui-opt-row', 'qsm-ui-opt-' . sanitize_html_class( $field['type'] ) );
	if ( '' === $label ) {
		$row_classes[] = 'is-sub';
	}
	$html  = '<div class="' . esc_attr( implode( ' ', $row_classes ) ) . '">';
	$html .= '<div class="qsm-ui-setting-label' . ( 'number' === $field['type'] ? '' : ' is-top' ) . '">' . $label . '</div>';
	$html .= '<div class="qsm-ui-opt-control">' . $control . '</div>';
	$html .= '</div>';
	return array(
		'html'      => $html,
		'row_class' => trim( $row_class ),
		'row_style' => trim( $row_style ),
	);
}
