<?php
/**
 * Question Categories screens (edit-tags.php and term.php for the qsm_category taxonomy), New UI.
 *
 * WordPress still renders the list, the Add form and the Edit form, so add-on fields
 * (qsm_category_add_form_fields, qsm_category_edit_form_fields) and columns keep working.
 * This file only adds the body class that scopes css/qsm-admin-ui-wp-list.css to these
 * screens; WordPress's own heading is kept.
 *
 * @package QSM
 * @since 12.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the current admin screen is the Question Categories list or a category's Edit screen.
 *
 * @since 12.0.0
 * @return bool
 */
function qsm_is_question_categories_screen() {
	global $pagenow;
	return in_array( $pagenow, array( 'edit-tags.php', 'term.php' ), true ) && isset( $_GET['taxonomy'] ) && 'qsm_category' === $_GET['taxonomy']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- screen check only.
}

/**
 * Adds the classes that scope the New UI list styles to the Question Categories screens.
 *
 * @since 12.0.0
 * @param string $classes Admin body classes.
 * @return string
 */
function qsm_question_categories_body_class( $classes ) {
	if ( qsm_is_question_categories_screen() && class_exists( 'QSM_Admin_UI' ) ) {
		$classes .= ' qsm-ui-wp-list qsm-ui-cat-list';
	}
	return $classes;
}
add_filter( 'admin_body_class', 'qsm_question_categories_body_class' );
