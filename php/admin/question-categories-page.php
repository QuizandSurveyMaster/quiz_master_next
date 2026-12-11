<?php
/**
 * Question Categories screens (edit-tags.php and term.php for the qsm_category taxonomy), New UI.
 *
 * WordPress still renders the list, the Add form and the Edit form, so add-on fields
 * (qsm_category_add_form_fields, qsm_category_edit_form_fields) and columns keep working.
 * This file only adds the shared QSM top bar and the body class that scopes
 * css/qsm-admin-ui-wp-list.css to these screens.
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

/**
 * Prints the QSM top bar above the WordPress screen (WordPress's own heading is hidden by the list styles).
 *
 * @since 12.0.0
 * @return void
 */
function qsm_question_categories_header() {
	if ( ! qsm_is_question_categories_screen() || ! class_exists( 'QSM_Admin_UI' ) || ! function_exists( 'qsm_admin_render_page_topbar' ) ) {
		return;
	}
	global $pagenow;
	$is_edit = 'term.php' === $pagenow;
	$actions = QSM_Admin_UI::button(
		__( 'Question Bank', 'quiz-master-next' ),
		array(
			'icon' => 'list',
			'href' => admin_url( 'admin.php?page=qsm_question_bank' ),
		)
	);
	echo '<div class="wrap qsm-ui-cat-header">';
	qsm_admin_render_page_topbar(
		array(
			'title'      => $is_edit ? __( 'Edit Category', 'quiz-master-next' ) : __( 'Question Categories', 'quiz-master-next' ),
			'subtitle'   => $is_edit ? '' : __( 'Group questions by topic to filter the Question Bank, pick random questions per category and score results by category.', 'quiz-master-next' ),
			'back_url'   => $is_edit ? admin_url( 'edit-tags.php?taxonomy=qsm_category' ) : '',
			'back_label' => $is_edit ? __( 'Question Categories', 'quiz-master-next' ) : '',
			'actions'    => $actions,
			'campaign'   => 'question_categories',
			'class'      => 'qsm-ui-cat-topbar',
		)
	);
	// WordPress moves admin notices below the first .wp-header-end (else into the first heading, which is the top bar's).
	echo '<hr class="wp-header-end">';
	echo '</div>';
}
add_action( 'admin_notices', 'qsm_question_categories_header', 0 );
