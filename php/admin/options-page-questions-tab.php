<?php
/**
 * This file handles the "Questions" tab when editing a quiz/survey
 *
 * @package QSM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * Adds the settings for questions tab to the Quiz Settings page.
 *
 * @return void
 * @since  4.4.0
 */
function qsm_settings_questions_tab() {
	global $mlwQuizMasterNext;
	$mlwQuizMasterNext->pluginHelper->register_quiz_settings_tabs( __( 'Questions', 'quiz-master-next' ), 'qsm_options_questions_tab_content', 'questions' );
}
add_action( 'init', 'qsm_settings_questions_tab', 5 );

/**
 * Adds the content for the options for questions tab.
 *
 * @return void
 * @since  4.4.0
 */
function qsm_options_questions_tab_content() {
	global $wpdb, $mlwQuizMasterNext;
	// Scope the import-from-bank quiz picker to the quizzes the current user may
	// edit, so a Contributor is not shown (and cannot pull from) other authors'
	// quizzes. Users with edit_others_qsm_quizzes get the unfiltered list.
	$qb_access           = function_exists( 'qsm_quiz_access_sql' ) ? qsm_quiz_access_sql() : '';
	$quiz_data           = $wpdb->get_results( 'SELECT quiz_id, quiz_name FROM ' . $wpdb->prefix . 'mlw_quizzes WHERE deleted=0' . $qb_access . ' ORDER BY quiz_id DESC' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $qb_access is built from intval()ed ids in qsm_quiz_access_sql()
	$question_categories = $wpdb->get_results( "SELECT DISTINCT category FROM {$wpdb->prefix}mlw_questions", 'ARRAY_A' );
	$enabled             = get_option( 'qsm_multiple_category_enabled' );

	if ( $enabled && 'cancelled' !== $enabled ) {
		$question_categories = array();
		$terms               = get_terms(
			array(
				'taxonomy'   => 'qsm_category',
				'hide_empty' => false,
			)
		);
		foreach ( $terms as $term ) {
			$question_categories[] = array(
				'category' => $term->name,
				'cat_id'   => $term->term_id,
				'parent'   => $term->parent,
			);
		}
	}
	$quiz_id         = isset( $_GET['quiz_id'] ) ? intval( $_GET['quiz_id'] ) : 0;
	$user_id         = get_current_user_id();
	$form_type       = $mlwQuizMasterNext->pluginHelper->get_section_setting( 'quiz_options', 'form_type' );
	$quiz_system     = $mlwQuizMasterNext->pluginHelper->get_section_setting( 'quiz_options', 'system' );
	$default_answers = $mlwQuizMasterNext->pluginHelper->get_section_setting( 'quiz_options', 'default_answers' );
	$pages           = $mlwQuizMasterNext->pluginHelper->get_quiz_setting( 'pages', array(), 'admin' );
	$db_qpages       = $mlwQuizMasterNext->pluginHelper->get_quiz_setting( 'qpages', array(), 'admin' );
	$qpages          = array();
	if ( ! empty( $pages ) ) {
		$defaultQPage = array(
			'id'             => 1,
			'quizID'         => $quiz_id,
			'pagekey'        => '',
			'hide_prevbtn'   => 0,
			'question_limit' => 0,
			'questions'      => array(),
		);
		foreach ( $pages as $k => $val ) {
			$qpage                   = isset( $db_qpages[ $k ] ) ? $db_qpages[ $k ] : $defaultQPage;
			$qpage['id']             = $k + 1;
			$qpage['pagekey']        = ( isset( $qpage['pagekey'] ) && ! empty( $qpage['pagekey'] ) ) ? $qpage['pagekey'] : uniqid();
			$qpage['hide_prevbtn']   = ( isset( $qpage['hide_prevbtn'] ) && ! empty( $qpage['hide_prevbtn'] ) ) ? $qpage['hide_prevbtn'] : 0;
			$qpage['question_limit'] = ( isset( $qpage['question_limit'] ) && ! empty( $qpage['question_limit'] ) ) ? intval( $qpage['question_limit'] ) : 0;
			$pages[ $k ]             = array_values( $val );
			$qpage['questions']      = array_values( $val );
			$qpages[]                = $qpage;
		}
	} else {
		$defaultQPage = array(
			'id'             => 1,
			'quizID'         => $quiz_id,
			'pagekey'        => uniqid(),
			'hide_prevbtn'   => 0,
			'question_limit' => 0,
			'questions'      => array(),
		);
		$qpages[]     = $defaultQPage;
	}
	$qpages    = apply_filters( 'qsm_filter_quiz_page_attributes', $qpages, $pages );

	// TinyMCE settings for the JS-initialized question / rich-answer editors. See
	// qsm_get_question_editor_settings() for the shared defaults and the
	// `qsm_question_editor_settings` filter used to make them extensible.
	$qsm_editor_settings = qsm_get_question_editor_settings();

	// Default settings applied to newly added questions (per-quiz). See the
	// "Default Question Settings" popup on the Questions tab and QSMQuestion.createQuestion().
	$multiple_category_enabled = ( $enabled && 'cancelled' !== $enabled ) ? 1 : 0;
	$default_question_settings = $mlwQuizMasterNext->pluginHelper->get_quiz_setting( 'default_question_settings', array() );
	if ( ! is_array( $default_question_settings ) ) {
		$default_question_settings = array();
	}

	// Load Question Types.
	$question_types             = $mlwQuizMasterNext->pluginHelper->get_question_type_options();
	$question_types_categorized = $mlwQuizMasterNext->pluginHelper->categorize_question_types();
	$question_type_names        = array();
	foreach ( $question_types as $type ) {
		$question_type_names[ $type['slug'] ] = $type['name'];
	}

	$json_data = array(
		'quizID'                  => $quiz_id,
		'answerText'              => __( 'Answer', 'quiz-master-next' ),
		'linked_view'             => __( 'View', 'quiz-master-next' ),
		'linked_close'            => __( 'Close', 'quiz-master-next' ),
		'nonce'                   => wp_create_nonce( 'wp_rest' ),
		'pages'                   => $pages,
		'qpages'                  => $qpages,
		'qsm_user_ve'             => get_user_meta( $user_id, 'rich_editing', true ),
		'editor_settings'         => $qsm_editor_settings,
		'saveNonce'               => wp_create_nonce( 'ajax-nonce-sandy-page' ),
		'unlinkNonce'             => wp_create_nonce( 'ajax-nonce-unlink-question' ),
		'loadAllQuestionsNonce'   => wp_create_nonce( 'qsm_load_all_quiz_questions' ),
		'categories'              => $question_categories,
		'form_type'               => $form_type,
		'quiz_system'             => $quiz_system,
		'question_bank_nonce'     => wp_create_nonce( 'delete_question_question_bank_nonce' ),
		'single_question_nonce'   => wp_create_nonce( 'delete_question_from_database' ),
		'rest_user_nonce'         => wp_create_nonce( 'wp_rest_nonce_' . $quiz_id . '_' . get_current_user_id() ),
		'default_answers'         => $default_answers,
		'can_manage_categories'   => current_user_can( 'manage_qsm_quiz_categories' ) ? 'true' : 'false',
		'multiple_category_enabled'      => $multiple_category_enabled,
		'default_question_settings'      => $default_question_settings,
		'default_question_settings_nonce' => wp_create_nonce( 'qsm_default_question_settings_' . $quiz_id ),
		'question_type_names'     => $question_type_names,
		'board_i18n'              => array(
			'copyId'      => __( 'Copy question ID', 'quiz-master-next' ),
			'copied'      => __( 'Copied', 'quiz-master-next' ),
			/* translators: %d: page number */
			'page'        => __( 'Page %d', 'quiz-master-next' ),
			/* translators: %d: number of selected questions */
			'selected'    => __( '%d selected', 'quiz-master-next' ),
			/* translators: %d: page number */
			'moved'       => __( 'Moved to page %d', 'quiz-master-next' ),
			/* translators: %d: number of moved questions */
			'bulkMoved'   => __( '%d questions moved', 'quiz-master-next' ),
			/* translators: %d: number of questions listed */
			'shown'       => __( 'Showing %d', 'quiz-master-next' ),
			// Destructive confirms (O-02).
			'delOne'      => __( 'Delete this question?', 'quiz-master-next' ),
			/* translators: %d: number of selected questions */
			'delSelected' => __( 'Delete %d selected questions?', 'quiz-master-next' ),
			/* translators: %d: number of questions in the quiz */
			'delAll'      => __( 'Delete all %d questions in this quiz?', 'quiz-master-next' ),
			'delPage'     => __( 'Delete this page?', 'quiz-master-next' ),
			'delPageText' => __( 'The page and the questions on it are removed from this quiz.', 'quiz-master-next' ),
			'delPageBtn'  => __( 'Delete page', 'quiz-master-next' ),
			'delSelOne'   => __( 'Delete the selected question?', 'quiz-master-next' ),
			/* translators: %d: number of selected questions */
			'delBank'     => __( 'Delete %d questions from the question bank?', 'quiz-master-next' ),
			'delBankOne'  => __( 'Delete this question from the question bank?', 'quiz-master-next' ),
			// Category tree (F-25).
			'catAdded'    => __( 'Category added', 'quiz-master-next' ),
			'catError'    => __( 'Could not add the category. Please try again.', 'quiz-master-next' ),
			'catNoAccess' => __( 'You are not allowed to manage quiz categories.', 'quiz-master-next' ),
			/* translators: %s: category name */
			'catCollapse' => __( 'Collapse %s', 'quiz-master-next' ),
			'delBankText' => __( 'They no longer show in the question bank. Quizzes that use them keep them.', 'quiz-master-next' ),
			'delBankBtn'  => __( 'Delete from bank', 'quiz-master-next' ),
		),
	);
	wp_localize_script( 'qsm_admin_js', 'qsmQuestionSettings', $json_data );

	// Competing options: either one makes the quiz ignore the pages below, so one notice names whichever are on.
	$competing_options = array();
	if ( 0 != $mlwQuizMasterNext->pluginHelper->get_section_setting( 'quiz_options', 'pagination' ) ) {
		$competing_options[] = __( 'How many questions per page would you like?', 'quiz-master-next' );
	}
	if ( 0 != $mlwQuizMasterNext->pluginHelper->get_section_setting( 'quiz_options', 'question_from_total' ) ) {
		$competing_options[] = __( 'How many questions should be loaded for quiz?', 'quiz-master-next' );
	}
	if ( ! empty( $competing_options ) ) {
		$competing_list = '<span class="qsm-ui-q-notice-options">' . implode( ', ', array_map( function ( $option_label ) {
			return '<strong>&ldquo;' . esc_html( $option_label ) . '&rdquo;</strong>';
		}, $competing_options ) ) . '</span>';
		$competing_text = sprintf(
			/* translators: %s: the option name(s), each in quotes. */
			_n(
				'The pages below are not used while this option is set: %s Set it to 0 on the Options tab to use the pages.',
				'The pages below are not used while these options are set: %s Set them to 0 on the Options tab to use the pages.',
				count( $competing_options ),
				'quiz-master-next'
			),
			$competing_list
		);
		$competing_action = QSM_Admin_UI::button( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI.
			__( 'Go to Options', 'quiz-master-next' ),
			array(
				'size' => 'sm',
				'href' => admin_url( 'admin.php?page=mlw_quiz_options&quiz_id=' . intval( $quiz_id ) . '&tab=options' ),
			)
		);
		echo '<div class="qsm-ui qsm-ui-q-notices">' . QSM_Admin_UI::notice( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI.
			$competing_text,
			array(
				'type'    => 'warning',
				'title'   => __( 'Question pages are turned off', 'quiz-master-next' ),
				'actions' => $competing_action,
				'id'      => 'qsm-ui-q-competing-options',
			)
		) . '</div>';
	}

	$question_ids = $mlwQuizMasterNext->pluginHelper->get_questions_ids( $quiz_id );
	if ( ! empty( $question_ids ) ) {
		/**
		 * Check for invalid Questions.
		 * Cast every ID to int to prevent SQL injection (CVE-2026-13767).
		 */
		$question_ids       = array_map( 'intval', $question_ids );
		$question_ids       = array_filter( $question_ids, function( $id ) { return $id > 0; } );
		$q_types            = array();
		$invalid_types      = array();
		if ( ! empty( $question_ids ) ) {
			$placeholders       = implode( ',', array_fill( 0, count( $question_ids ), '%d' ) );
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			$question_types_new = $wpdb->get_results( $wpdb->prepare( "SELECT `question_type_new` as type FROM `{$wpdb->prefix}mlw_questions` WHERE `question_id` IN ({$placeholders})", $question_ids ) );
		} else {
			$question_types_new = array();
		}
		if ( ! empty( $question_types_new ) ) {
			foreach ( $question_types_new as $data ) {
				$q_types[] = $data->type;
			}
		}
		if ( ! class_exists( 'QSM_Advance_Question' ) ) {
			$invalid_types[] = 15;
			$invalid_types[] = 16;
			$invalid_types[] = 17;
		}
		if ( ! class_exists( 'QSM_Flashcards' ) ) {
			$invalid_types[] = 18;
		}
		if ( ! empty( array_intersect( $invalid_types, $q_types ) ) ) {
			?>
			<div class="notice notice-error notice-invalid-question-type">
				<p><?php esc_html_e( 'This quiz contains advance question types which will be skipped on quiz page as there are no active add-ons to support these questions.', 'quiz-master-next' ); ?></p>
				<p><?php esc_html_e( 'Please reactivate the related add-ons to make sure the quiz works as expected.', 'quiz-master-next' ); ?></p>
			</div>
			<?php
		}
	}
	$read_only       = '';
	$disable_class   = '';
	$background      = '#FFFFFF';
	$display_advance = 'yes';
	if ( ! class_exists( 'QSM_AdvancedTimer' ) ) {
		$read_only     = 'readonly';
		$disable_class = 'qsm-disabled-td';
		$background    = '#F0F0F0';
	} else {
		$date_now      = gmdate( 'd-m-Y' );
		$settings_data = get_option( 'qsm_addon_advanced_timer_settings', '' );
		$license       = isset( $settings_data['license_key'] ) ? trim( $settings_data['license_key'] ) : '';
		if ( version_compare( $mlwQuizMasterNext->version, '8.1.6', '<' ) && ( isset( $settings_data['expiry_date'] ) && '' != $settings_data['expiry_date'] ) && ( isset( $settings_data['last_validate'] ) && '' != $settings_data['last_validate'] ) && strtotime( $date_now ) > strtotime( $settings_data['expiry_date'] ) && strtotime( $date_now ) >= strtotime( $settings_data['last_validate'] ) ) {
			$item_url    = 'https://quizandsurveymaster.com/checkout/?edd_license_key=' . $license . '&download_id=109654';
			$target_text = __( 'License Key Expired. ', 'quiz-master-next' );
			$target_link = sprintf( '<div class="notice notice-error notice-advance-timer"><strong>' . __( 'Error! ', 'quiz-master-next' ) . '</strong>' . $target_text . '<a style="font-weight: bolder;" href="%s" target="_blank">%s</a></div>', esc_url( $item_url ), __( 'Click here to renew', 'quiz-master-next' ) );
			echo wp_kses_post( $target_link );
		}
		if ( ( isset( $settings_data['last_validate'] ) && 'invalid' == $settings_data['last_validate'] ) || empty( $settings_data ) ) {
			$read_only      = 'readonly';
			$disable_class  = 'qsm-disabled-td';
			$background     = '#F0F0F0';
			$admin_page_url = esc_url( admin_url( 'admin.php?page=qmn_addons&tab=advanced-timer' ) );
			$error_message  = sprintf(
				'<div class="notice notice-error notice-advance-timer">
					<strong>%s</strong> %s <a href="%s" target="_blank">%s</a> %s
				</div>',
				__( 'Error! ', 'quiz-master-next' ),
				__( 'Your Advanced Timer Settings are not saved successfully. ', 'quiz-master-next' ),
				$admin_page_url,
				__( 'Validate license', 'quiz-master-next' ),
				__( 'to save the settings. ', 'quiz-master-next' )
			);
			echo wp_kses_post( $error_message );
		}
		$advancetimer   = 'qsm-advanced-timer/qsm-advanced-timer.php';
		$plugin_data    = get_plugin_data( WP_PLUGIN_DIR . '/' . $advancetimer );
		$version_number = $plugin_data['Version'];
		if ( version_compare( $version_number, '2.0.0', '<' ) ) {
			$display_advance = 'no';
		}
	}
	?>
	<div class="qsm-ui qsm-ui-questions-tab">
	<div class="question-controls qsm-ui-q-controls">
		<?php // #total-questions is filled by QSMQuestion.countTotal(). ?>
		<span class="qsm-ui-q-total">
			<span class="qsm-ui-q-total-icon"><?php echo QSM_Admin_UI::icon( 'quiz', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></span>
			<span class="qsm-ui-q-total-label"><?php esc_html_e( 'Total questions', 'quiz-master-next' ); ?></span>
			<span class="qsm-ui-q-total-count" id="total-questions">0</span>
		</span>
		<p class="search-box">
			<label class="screen-reader-text" for="question_search"><?php esc_html_e( 'Search Questions:', 'quiz-master-next' ); ?></label>
			<span class="qsm-ui-input-icon qsm-ui-q-search">
				<?php echo QSM_Admin_UI::icon( 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?>
				<input type="search" class="qsm-ui-input" id="question_search" name="question_search" value="" placeholder="<?php esc_attr_e( 'Search Questions', 'quiz-master-next' ); ?>">
			</span>
			<button type="button" class="qsm-ui-btn qsm-default-question-settings-button qsm-ui-q-settings-btn">
				<?php echo QSM_Admin_UI::icon( 'settings', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?>
				<?php esc_html_e( 'Default Question Settings', 'quiz-master-next' ); ?>
			</button>
			<?php do_action( 'qsm_question_controls_head' ); ?>
		</p>
	</div>
	<?php
	/*
	 * Popup: Default Question Settings.
	 * Lets the quiz author configure the Question Type, Category and Required status
	 * that every newly added question will inherit (until the defaults are changed).
	 * The values are stored per-quiz via the `default_question_settings` quiz setting
	 * and applied in QSMQuestion.createQuestion(). See task CU-86d3t3jcn.
	 */
	?>
	<?php // Kit look on the same micromodal popup: ids and the handlers in qsm-admin.js are unchanged. ?>
	<div class="qsm-popup qsm-popup-slide qsm-standard-popup qsm-ui-popup" id="modal-default-question-settings" aria-hidden="true">
		<div class="qsm-popup__overlay" tabindex="-1" data-micromodal-close>
			<div class="qsm-popup__container qsm-default-question-settings-popup qsm-ui" role="dialog" aria-modal="true" aria-labelledby="modal-default-question-settings-title">
				<header class="qsm-popup__header qsm-ui-text">
					<div>
						<h2 class="qsm-popup__title" id="modal-default-question-settings-title"><?php esc_html_e( 'Default Question Settings', 'quiz-master-next' ); ?></h2>
						<p class="qsm-ui-small qsm-ui-popup-subtitle qsm-default-question-settings-desc"><?php esc_html_e( 'These settings will be applied automatically to all newly added questions. You can still change any of it per question.', 'quiz-master-next' ); ?></p>
					</div>
					<a class="qsm-popup__close" href="javascript:void(0)" aria-label="<?php esc_attr_e( 'Close', 'quiz-master-next' ); ?>" data-micromodal-close></a>
				</header>
				<main class="qsm-popup__content qsm-ui-text qsm-ui-popup-fields">
					<div class="qsm-default-question-settings-field">
						<label class="qsm-ui-field-label" for="qsm-default-question-type"><?php esc_html_e( 'Question Type', 'quiz-master-next' ); ?></label>
						<select class="qsm-ui-select" id="qsm-default-question-type">
							<?php
							foreach ( $question_types_categorized as $category_name => $category_items ) {
								?>
								<optgroup label="<?php echo esc_attr( $category_name ); ?>">
									<?php
									foreach ( $category_items as $type ) {
										if ( isset( $type['disabled'] ) && true === $type['disabled'] ) {
											echo '<option disabled value="' . esc_attr( $type['slug'] ) . '">' . esc_html( $type['name'] ) . '</option>';
										} else {
											echo '<option value="' . esc_attr( $type['slug'] ) . '">' . esc_html( $type['name'] ) . '</option>';
										}
									}
									?>
								</optgroup>
								<?php
							}
							?>
						</select>
					</div>
					<div class="qsm-default-question-settings-field">
						<label class="qsm-ui-field-label" for="qsm-default-question-category"><?php esc_html_e( 'Category', 'quiz-master-next' ); ?></label>
						<select class="qsm-ui-select" id="qsm-default-question-category">
							<option value=""><?php esc_html_e( 'None', 'quiz-master-next' ); ?></option>
							<?php
							if ( ! empty( $question_categories ) ) {
								foreach ( $question_categories as $cat ) {
									if ( empty( $cat['category'] ) ) {
										continue;
									}
									if ( $multiple_category_enabled ) {
										$cat_value = isset( $cat['cat_id'] ) ? $cat['cat_id'] : '';
									} else {
										$cat_value = $cat['category'];
									}
									if ( '' === (string) $cat_value ) {
										continue;
									}
									echo '<option value="' . esc_attr( $cat_value ) . '">' . esc_html( $cat['category'] ) . '</option>';
								}
							}
							?>
						</select>
					</div>
					<div class="qsm-default-question-settings-field qsm-default-question-settings-required">
						<label class="qsm-ui-check"><input type="checkbox" id="qsm-default-question-required"><span><?php esc_html_e( 'Mark new questions as required', 'quiz-master-next' ); ?></span></label>
					</div>
				</main>
				<footer class="qsm-popup__footer qsm-default-question-settings-footer">
					<button type="button" class="qsm-ui-btn qsm-ui-btn-quiet qsm-ui-foot-left" id="qsm-reset-default-question-settings"><?php esc_html_e( 'Reset', 'quiz-master-next' ); ?></button>
					<button type="button" class="qsm-ui-btn" data-micromodal-close><?php esc_html_e( 'Cancel', 'quiz-master-next' ); ?></button>
					<button type="button" class="qsm-ui-btn qsm-ui-btn-primary" id="qsm-save-default-question-settings"><?php esc_html_e( 'Save Settings', 'quiz-master-next' ); ?></button>
				</footer>
			</div>
		</div>
	</div>
	<?php // The outer div keeps the class add-ons and qsm-admin.js fade in/out; the inner one is the kit bar (G-02). ?>
	<div class="qsm-admin-bulk-actions">
		<div class="qsm-ui-board-bar qsm-ui-text">
			<span class="qsm-ui-board-count">
				<?php
				/* translators: %s: number of selected questions */
				printf( esc_html__( '%s selected', 'quiz-master-next' ), '<span class="qsm-selected-question-count">0</span>' );
				?>
			</span>
			<div class="qsm-ui-menu-wrap">
				<button type="button" class="qsm-ui-btn qsm-ui-bulk-move-toggle" data-qsm-ui-menu aria-haspopup="menu" aria-expanded="false"><?php echo QSM_Admin_UI::icon( 'move', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><?php esc_html_e( 'Move to page', 'quiz-master-next' ); ?><?php echo QSM_Admin_UI::icon( 'chev', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></button>
				<ul class="qsm-ui-menu qsm-ui-bulk-move-menu" role="menu" hidden></ul>
			</div>
			<button type="button" id="qsm-bulk-delete-question" class="qsm-ui-btn is-danger"><?php echo QSM_Admin_UI::icon( 'trash', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><?php esc_html_e( 'Delete', 'quiz-master-next' ); ?></button>
			<button type="button" id="qsm-bulk-delete-all-question" class="qsm-ui-btn is-danger"><?php esc_html_e( 'Delete All', 'quiz-master-next' ); ?></button>
			<button type="button" class="qsm-ui-btn qsm-ui-btn-quiet qsm-ui-board-clear"><?php esc_html_e( 'Clear', 'quiz-master-next' ); ?></button>
		</div>
	</div>
	<div class="questions qsm-ui-board quiz_form_type_<?php echo esc_attr( $form_type ); ?> quiz_quiz_systen_<?php echo esc_attr( $quiz_system ); ?>">
		<div class="qsm-showing-loader" style="text-align: center;margin-bottom: 20px;">
			<div class="qsm-spinner-loader"></div>
		</div>
	</div>
	<div class="question-create-page">
		<div>
			<button type="button" class="new-page-button qsm-ui-add-dashed"><?php echo QSM_Admin_UI::icon( 'plus', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?>
				<?php esc_html_e( 'Add page', 'quiz-master-next' ); ?></button>
			<button style="display: none;"
				class="save-page-button button button-primary"><?php esc_html_e( 'Save Questions and Pages', 'quiz-master-next' ); ?></button>
			<span class="spinner" id="save-edit-quiz-pages" style="float: none;"></span>
		</div>
	</div>
	<?php
	/*
	 * Small destructive confirm (O-02) for deleting a page and removing questions from the
	 * question bank: QSMQuestion.confirmDanger() fills it. A native <dialog>, so it opens
	 * above a micromodal popup (page settings, question bank) without closing it.
	 */
	?>
	<dialog class="qsm-ui-modal" id="qsm-ui-confirm-dialog" aria-labelledby="qsm-ui-confirm-dialog-title" aria-describedby="qsm-ui-confirm-dialog-text">
		<div class="qsm-ui-modal-head qsm-ui-text">
			<div class="qsm-ui-confirm-head">
				<div class="qsm-ui-modal-icon"><?php echo QSM_Admin_UI::icon( 'trash' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></div>
				<div>
					<h2 class="qsm-ui-h2" id="qsm-ui-confirm-dialog-title"></h2>
					<p class="qsm-ui-small" id="qsm-ui-confirm-dialog-text"></p>
				</div>
			</div>
			<button type="button" class="qsm-ui-btn qsm-ui-btn-icon" aria-label="<?php esc_attr_e( 'Close', 'quiz-master-next' ); ?>" data-qsm-ui-close><?php echo QSM_Admin_UI::icon( 'x' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></button>
		</div>
		<div class="qsm-ui-modal-foot qsm-ui-text">
			<button type="button" class="qsm-ui-btn qsm-ui-foot-left" data-qsm-ui-close autofocus><?php esc_html_e( 'Cancel', 'quiz-master-next' ); ?></button>
			<button type="button" class="qsm-ui-btn qsm-ui-btn-danger qsm-ui-confirm-ok"></button>
		</div>
	</dialog>
	</div><?php // .qsm-ui-questions-tab ?>
	<!-- Popup for question bank -->
	<?php // Kit look (O-01) on the same micromodal popup: ids, field names and events are unchanged. ?>
	<div class="qsm-popup qsm-popup-slide qsm-standard-popup qsm-popup-bank qsm-ui-popup is-lg" id="modal-2" aria-hidden="true">
		<div class="qsm-popup__overlay" tabindex="-1" data-micromodal-close>
			<div class="qsm-popup__container qsm-ui" role="dialog" aria-modal="true" aria-labelledby="modal-2-title">
				<header class="qsm-popup__header qsm-question-bank-header qsm-ui-text">
					<h2 class="qsm-popup__title" id="modal-2-title"><?php esc_html_e( 'Question Bank', 'quiz-master-next' ); ?></h2>
					<a class="qsm-popup__close" href="javascript:void(0)" aria-label="<?php esc_attr_e( 'Close', 'quiz-master-next' ); ?>" data-micromodal-close></a>
				</header>
				<main class="qsm-popup__content qsm-ui-text" id="modal-2-content">
					<?php do_action( 'qsm-question-categories-setting' ); ?>
					<input type="hidden" name="add-question-bank-page" id="add-question-bank-page" value="">
					<div class="qsm-question-bank-filters qsm-ui-qb-head">
						<?php // One row like the Question Bank page: search, the three selects, Apply filters and Reset. The list reloads on Apply. ?>
						<div class="qsm-ui-qb-toolbar">
							<form action="" method="post" id="question-bank-search-form" class="qsm-ui-input-icon">
								<?php echo QSM_Admin_UI::icon( 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?>
								<input type="search" class="qsm-ui-input" name="search" value="" id="question-bank-search-input" placeholder="<?php esc_attr_e( 'Search questions', 'quiz-master-next' ); ?>" aria-label="<?php esc_attr_e( 'Search questions', 'quiz-master-next' ); ?>">
							</form>
							<label class="screen-reader-text" for="question-bank-quiz"><?php esc_html_e( 'Quiz', 'quiz-master-next' ); ?></label>
							<select class="qsm-ui-select" name="question-bank-quiz" id="question-bank-quiz">
								<option value=""><?php esc_html_e( 'All quizzes', 'quiz-master-next' ); ?></option>
								<?php
									foreach ( $quiz_data as $quiz ) {
										echo '<option value="' . esc_attr( $quiz->quiz_id ) . '">' . esc_html( $quiz->quiz_name ) . '</option>';
									}
								?>
							</select>
							<label class="screen-reader-text" for="question-bank-cat"><?php esc_html_e( 'Category', 'quiz-master-next' ); ?></label>
							<select class="qsm-ui-select" name="question-bank-cat" id="question-bank-cat">
								<option value=""><?php esc_html_e( 'All categories', 'quiz-master-next' ); ?></option>
							</select>
							<label class="screen-reader-text" for="question-bank-type"><?php esc_html_e( 'Question type', 'quiz-master-next' ); ?></label>
							<select class="qsm-ui-select" name="question-bank-type" id="question-bank-type">
								<option value=""><?php esc_html_e( 'All question types', 'quiz-master-next' ); ?></option>
								<?php
									if ( ! empty( $question_types ) ) {
										foreach ( $question_types as $type ) {
											$slug = isset( $type['slug'] ) ? esc_attr( $type['slug'] ) : '';
											$name = isset( $type['name'] ) ? esc_html( $type['name'] ) : '';
											echo '<option value="' . esc_attr( $slug ) . '">' . esc_html( $name ) . '</option>';
										}
									}
								?>
							</select>
							<div class="qsm-ui-qb-filter-actions">
								<button type="button" class="qsm-ui-btn qsm-ui-qb-apply"><?php echo QSM_Admin_UI::icon( 'filter', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><?php esc_html_e( 'Apply filters', 'quiz-master-next' ); ?></button>
								<button type="button" class="qsm-ui-btn qsm-ui-btn-quiet qsm-ui-qb-clear"><?php esc_html_e( 'Reset', 'quiz-master-next' ); ?></button>
							</div>
						</div>
						<div class="qsm-question-bank-select qsm-ui-qb-meta">
							<label class="qsm-select-all-label qsm-ui-check"><input type="checkbox" id="qsm_select_all_question" /><span><?php esc_html_e( 'Select all shown', 'quiz-master-next' ); ?></span></label>
							<span class="qsm-ui-qb-shown"></span>
						</div>
					</div>
					<div id="question-bank" class="qsm-ui-qb-list"></div>
				</main>
				<footer class="qsm-popup__footer qsm-question-bank-footer">
					<?php // Disabled until a question is ticked (QSMQuestion.syncBankFooter). ?>
					<button type="button" class="qsm-action-link-delete qsm-ui-btn qsm-ui-btn-danger-ghost qsm-ui-foot-left" id="qsm-delete-selected-question" disabled><?php esc_html_e( 'Delete from Question Bank', 'quiz-master-next' ); ?></button>
					<button type="button" class="qsm-ui-btn" id="qsm-link-selected-question" disabled><?php echo QSM_Admin_UI::icon( 'link', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><?php esc_html_e( 'Link Questions', 'quiz-master-next' ); ?></button>
					<button type="button" class="qsm-ui-btn qsm-ui-btn-primary" id="qsm-import-selected-question" disabled><?php esc_html_e( 'Add Questions', 'quiz-master-next' ); ?></button>
				</footer>
			</div>
		</div>
	</div>

	<?php qsm_render_question_editor_popup(); ?>

	<!-- Popup for page settings -->
	<?php // Kit look on the same micromodal popup. #page-options keeps every field name: qsm-admin.js reads and writes the page by field.name. ?>
	<div class="qsm-popup qsm-popup-slide qsm-standard-popup qsm-ui-popup" id="modal-page-1" aria-hidden="true">
		<div class="qsm-popup__overlay" tabindex="-1" data-micromodal-close>
			<dialog open class="qsm-popup__container qsm-ui" aria-modal="true" aria-labelledby="modal-page-1-title">
				<header class="qsm-popup__header qsm-ui-text">
					<h2 class="qsm-popup__title" id="modal-page-1-title"><?php esc_html_e( 'Edit Page', 'quiz-master-next' ); ?> <span
							style="display: none;">[ ID: <span id="edit-page-id"></span> ]</span></h2>
					<a class="qsm-popup__close" href="javascript:void(0)" aria-label="<?php esc_attr_e( 'Close', 'quiz-master-next' ); ?>" data-micromodal-close></a>
				</header>
				<main class="qsm-popup__content qsm-ui-text" id="modal-page-1-content">
					<input type="hidden" name="edit_page_id" id="edit_page_id" value="">
					<div id="page-options" class="qsm-ui-popup-fields">
						<div class="qsm-ui-page-field">
							<label class="qsm-ui-field-label" for="pagekey"><?php esc_html_e( 'Page Name', 'quiz-master-next' ); ?></label>
							<input type="text" class="qsm-ui-input" id="pagekey" name="pagekey" value="">
						</div>
						<div class="qsm-ui-page-field">
							<span class="qsm-ui-field-label"><?php esc_html_e( 'Button Control', 'quiz-master-next' ); ?></span>
							<label class="qsm-ui-switch-line"><input class="qsm-ui-switch" name="hide_prevbtn" id="hide_prevbtn" type="checkbox" value="" /><span><?php esc_html_e( 'Hide Previous button', 'quiz-master-next' ); ?></span></label>
						</div>
						<div class="qsm-ui-page-field">
							<label class="qsm-ui-field-label" for="question_limit"><?php esc_html_e( 'Limit questions', 'quiz-master-next' ); ?></label>
							<input name="question_limit" id="question_limit" type="number" step="1" min="0" class="qsm-ui-input qsm-ui-page-limit" value="0" />
							<span class="qsm-ui-help"><?php esc_html_e( 'Set 0 to show all', 'quiz-master-next' ); ?></span>
						</div>
						<?php if ( 'yes' == $display_advance ) { ?>
						<div class="qsm-page-setting-container<?php echo $disable_class ? ' is-locked' : ''; ?>">
							<div class="qsm-page-setting-top ">
								<div class="qsm-page-setting-left">
									<span class="qsm-page-setting-label"><?php esc_html_e( 'Page Timer', 'quiz-master-next' ); ?></span>
								</div>
								<div class="qsm-page-setting-right">
									<div class="qsm-row <?php echo esc_attr( $disable_class ); ?>">
										<label><?php esc_html_e( 'How many minutes does the user have to finish the page?', 'quiz-master-next' ); ?></label>
										<span><?php esc_html_e( 'Set a time limit to complete this page in ', 'quiz-master-next' ); ?></span><input <?php echo esc_html( $read_only ); ?> type="number" step="1" class="small-text" min="0" id="pagetimer" name="pagetimer" value="0" placeholder="<?php esc_attr_e( 'MM', 'quiz-master-next' ); ?>"> : <input type="number" <?php echo esc_html( $read_only ); ?> step="1" class="small-text" min="0" id="pagetimer_second" name="pagetimer_second" value="0" placeholder="<?php esc_attr_e( 'SS', 'quiz-master-next' ); ?>">
									</div>
									<div class="qsm-row <?php echo esc_attr( $disable_class ); ?>">
										<input <?php echo esc_html( $read_only ); ?> name="warning_checkbox" type="checkbox" value="" /><span><?php esc_html_e( 'Show warning at', 'quiz-master-next' ); ?></span>
										<input <?php echo esc_html( $read_only ); ?> type="number" step="1" class="small-text" min="0" placeholder="<?php esc_html_e( 'MM', 'quiz-master-next' ); ?>" id="pagetimer_warning" name="pagetimer_warning" value="0"> :
										<input <?php echo esc_html( $read_only ); ?> type="number" step="1" class="small-text" min="0" placeholder="<?php esc_html_e( 'SS', 'quiz-master-next' ); ?>" id="pagetimer_warning_second" name="pagetimer_warning_second" value="0">
									</div>
								</div>
							</div>
							<div class="qsm-page-setting-bottom ">
								<?php if ( ! class_exists( 'QSM_AdvancedTimer' ) ) { ?>
								<div class="qsm-popup-upgrade-warning">
									<img src="<?php echo esc_url( QSM_PLUGIN_URL . 'php/images/info-yellow.png' ); ?>" alt="information">
									<span>
									<?php
									esc_html_e( 'You can set timer in each page using Advanced Timer Add-on. ', 'quiz-master-next' );
									printf( '<a style="margin-right: 5px;font-weight: bolder;" href="%s" target="_blank">%s</a>', esc_url( qsm_get_plugin_link( 'downloads/wordpress-quiz-timer-advanced', 'advanced-timer-popup', 'quiz_editor', 'get_addon', 'qsm_plugin_upsell' ) ), esc_html__( 'Get this add-on ', 'quiz-master-next' ) );
									esc_html_e( 'and extend your quiz features.', 'quiz-master-next' );
									?>
									</span>
								</div>
							<?php } ?>
							</div>
						</div>
						<?php } ?>
						<?php do_action( 'qsm_action_quiz_page_attributes_fields' ); ?>
					</div>
				</main>
				<footer class="qsm-popup__footer">
					<button type="button" id="delete-page-popup-button" class="delete-page-button qsm-ui-btn qsm-ui-btn-danger-ghost qsm-ui-foot-left"><?php echo QSM_Admin_UI::icon( 'trash', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><?php esc_html_e( 'Delete Page', 'quiz-master-next' ); ?></button>
					<button type="button" class="qsm-ui-btn" data-micromodal-close><?php esc_html_e( 'Cancel', 'quiz-master-next' ); ?></button>
					<button type="button" id="save-page-popup-button" class="qsm-ui-btn qsm-ui-btn-primary"><?php esc_html_e( 'Save Page', 'quiz-master-next' ); ?></button>
				</footer>
			</dialog>
		</div>
	</div>

	<?php add_action( 'admin_footer', 'qsm_options_questions_tab_template' ); ?>

	<?php // Small destructive confirm (O-02) on the same micromodal popup; the two actions keep their ids, classes and handlers. ?>
	<div class="qsm-popup qsm-popup-slide qsm-standard-popup qsm-ui-popup" id="modal-7" aria-hidden="false">
		<div class="qsm-popup__overlay" tabindex="-1" data-micromodal-close="">
			<div class="qsm-popup__container qsm-ui" role="dialog" aria-modal="true" aria-labelledby="modal-7-title" aria-describedby="modal-7-content">
				<header class="qsm-popup__header qsm-ui-text">
					<div class="qsm-ui-confirm-head">
						<div class="qsm-ui-modal-icon"><?php echo QSM_Admin_UI::icon( 'trash' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></div>
						<?php // qsm-admin.js sets the title for one, the selected or all questions (QSMQuestion.openDeleteOptions). ?>
						<h2 class="qsm-popup__title" id="modal-7-title"><?php esc_html_e( 'Delete this question?', 'quiz-master-next' ); ?></h2>
					</div>
					<a class="qsm-popup__close" href="javascript:void(0)" aria-label="<?php esc_attr_e( 'Close', 'quiz-master-next' ); ?>" data-micromodal-close=""></a>
				</header>
				<main class="qsm-popup__content qsm-ui-text" id="modal-7-content">
					<form action='' method='post' id="delete-question-form">
						<ul class="qsm-ui-confirm-options">
							<li><strong><?php esc_html_e( 'Unlink', 'quiz-master-next' ); ?></strong> <?php esc_html_e( 'Remove the question from this quiz only. It stays in the question bank.', 'quiz-master-next' ); ?></li>
							<li><strong><?php esc_html_e( 'Delete', 'quiz-master-next' ); ?></strong> <?php esc_html_e( 'Permanently remove the question from all quizzes and the database. This cannot be undone.', 'quiz-master-next' ); ?></li>
						</ul>
					</form>
				</main>
				<footer class="qsm-popup__footer">
					<button type="button" class="qsm-ui-btn qsm-ui-confirm-cancel qsm-ui-foot-left" data-micromodal-close=""><?php esc_html_e( 'Cancel', 'quiz-master-next' ); ?></button>
					<button type="button" id="unlink-question-button" class="qsm-ui-btn qsm-unlink-question-button-btn"><?php echo QSM_Admin_UI::icon( 'link', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><?php esc_html_e( 'Unlink', 'quiz-master-next' ); ?></button>
					<button type="button" id="delete-question-button" class="qsm-ui-btn qsm-ui-btn-danger qsm-delete-question-button-btn"><?php echo QSM_Admin_UI::icon( 'trash', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><?php esc_html_e( 'Delete', 'quiz-master-next' ); ?></button>
				</footer>
			</div>
		</div>
	</div>

	<?php // Validation alert (Fill In The Blank). qsm-admin.js writes the message into .modal-8-table. ?>
	<div class="qsm-popup qsm-popup-slide qsm-ui-popup" id="modal-8" aria-hidden="true">
		<div class="qsm-popup__overlay" tabindex="-1" data-micromodal-close="">
			<div class="qsm-popup__container qsm-ui" role="dialog" aria-modal="true" aria-labelledby="modal-8-title">
				<header class="qsm-popup__header qsm-ui-text">
					<div class="qsm-ui-confirm-head">
						<div class="qsm-ui-modal-icon is-warning"><?php echo QSM_Admin_UI::icon( 'alert' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></div>
						<h2 class="qsm-popup__title" id="modal-8-title"><?php esc_html_e( 'Alert', 'quiz-master-next' ); ?></h2>
					</div>
					<a class="qsm-popup__close" href="javascript:void(0)" aria-label="<?php esc_attr_e( 'Close', 'quiz-master-next' ); ?>" data-micromodal-close=""></a>
				</header>
				<main class="qsm-popup__content qsm-ui-text" id="modal-8-content">
					<div class="modal-8-table">
					</div>
				</main>
				<footer class="qsm-popup__footer">
					<button type="button" id="cancel-button" class="qsm-ui-btn" data-micromodal-close=""><?php esc_html_e( 'OK', 'quiz-master-next' ); ?></button>
				</footer>
			</div>
		</div>
	</div>

	<?php qsm_render_new_category_popup(); ?>

	<?php // Kit look on the same micromodal popup: ids and the click handlers in qsm-admin.js are unchanged. ?>
	<div class="qsm-popup qsm-popup-slide qsm-standard-popup qsm-ui-popup" id="modal-10" aria-hidden="true">
		<div class="qsm-popup__overlay" tabindex="-1" data-micromodal-close="">
			<div class="qsm-popup__container qsm-ui" role="dialog" aria-modal="true" aria-labelledby="modal-10-title">
				<header class="qsm-popup__header qsm-ui-text">
					<div>
						<h2 class="qsm-popup__title" id="modal-10-title"><?php esc_html_e( 'Move Question To', 'quiz-master-next' ); ?></h2>
						<p class="qsm-ui-small qsm-ui-move-subtitle"><?php esc_html_e( 'Choose a page and a position on that page.', 'quiz-master-next' ); ?></p>
					</div>
					<a class="qsm-popup__close" href="javascript:void(0)" aria-label="<?php esc_attr_e( 'Close', 'quiz-master-next' ); ?>" data-micromodal-close=""></a>
				</header>
				<main class="qsm-popup__content qsm-ui-text" id="modal-10-content">
					<form action='' method='post' id="move-question-form">
						<input type="hidden" id="current_question_page_no" />
						<input type="hidden" id="current_question_position" />
						<input type="hidden" id="current_question_id" />
						<div class="qsm-ui-move-fields">
							<div>
								<label class="qsm-ui-field-label" for="changed_question_page_no"><?php esc_html_e( 'Page', 'quiz-master-next' ); ?></label>
								<input type="number" min="1" class="qsm-ui-input page-no-text" id="changed_question_page_no" value="" placeholder="<?php esc_attr_e( 'Enter page no.', 'quiz-master-next' ); ?>"/>
							</div>
							<div>
								<label class="qsm-ui-field-label" for="changed_question_position"><?php esc_html_e( 'Position on the page', 'quiz-master-next' ); ?></label>
								<input type="number" min="1" class="qsm-ui-input question-position-text" id="changed_question_position" value="" placeholder="<?php esc_attr_e( 'Enter question position.', 'quiz-master-next' ); ?>"/>
							</div>
						</div>
						<p class="qsm-ui-help"><?php esc_html_e( 'Position 1 is the top of the page. A position past the last question puts it at the end.', 'quiz-master-next' ); ?></p>
						<p class="qsm-ui-move-error" id="move-question-error" role="alert"></p>
					</form>
				</main>
				<footer class="qsm-popup__footer">
					<button type="button" id="cancel-question-button" class="qsm-ui-btn qsm-ui-foot-left"><?php esc_html_e( 'Cancel', 'quiz-master-next' ); ?></button>
					<button type="button" id="move-question-button" class="qsm-ui-btn qsm-ui-btn-primary"><?php esc_html_e( 'Move question', 'quiz-master-next' ); ?></button>
				</footer>
			</div>
		</div>
	</div>
	<?php
}

/**
 * Unlinks a question from all quizzes it is associated with.
 * This function checks for a valid nonce, retrieves the question ID from the request.
 *
 * @since 9.1.3
 * @return void
 */
function qsm_ajax_unlink_question_from_list() {
	if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'ajax-nonce-unlink-question' ) ) {
		wp_send_json_error(
			array(
				'message' => __( 'Nonce verification failed.', 'quiz-master-next' ),
			)
		);
	}
	$question_id = isset( $_POST['question_id'] ) ? intval( $_POST['question_id'] ) : 0;
	if ( $question_id && ! qsm_user_can_modify_question_ids( array( $question_id ) ) ) {
		wp_send_json_error(
			array(
				'message' => __( 'You are not allowed to modify this question.', 'quiz-master-next' ),
			)
		);
	}
	if ( $question_id > 0 ) {
		qsm_process_unlink_question_from_list_by_question_id( $question_id );
		wp_send_json_success(
			array(
				'message' => __( 'Question is unlinked from all quizzes.', 'quiz-master-next' ),
			)
		);
	} else {
		wp_send_json_error(
			array(
				'message' => __( 'Invalid question ID.', 'quiz-master-next' ),
			)
		);
	}
}
add_action( 'wp_ajax_qsm_unlink_question_from_list', 'qsm_ajax_unlink_question_from_list' );

/**
 * Checks whether current user can modify given question IDs based on quiz ownership.
 *
 * @param array $question_ids Question IDs.
 *
 * @return bool
 */
function qsm_user_can_modify_question_ids( $question_ids ) {
	global $wpdb;

	$question_ids = array_filter( array_map( 'intval', (array) $question_ids ) );
	if ( empty( $question_ids ) ) {
		return false;
	}

	$placeholders = implode( ', ', array_fill( 0, count( $question_ids ), '%d' ) );
	$query_args   = array_merge(
		array( "SELECT DISTINCT quiz_id FROM {$wpdb->prefix}mlw_questions WHERE question_id IN ( $placeholders )" ),
		$question_ids
	);
	$prepared_query = call_user_func_array( array( $wpdb, 'prepare' ), $query_args );
	$quiz_ids       = $wpdb->get_col( $prepared_query );

	if ( ! function_exists( 'qsm_current_user_can_edit_quiz' ) ) {
		return false;
	}

	foreach ( $quiz_ids as $quiz_id ) {
		// Ownership is resolved centrally: deriving it here from the 'quiz_id'
		// post meta would reintroduce the forgeable mapping the helper avoids.
		if ( ! qsm_current_user_can_edit_quiz( intval( $quiz_id ) ) ) {
			return false;
		}
	}

	return true;
}

/**
 * Unlinks a question from all quizzes it is associated with.
 * @since 9.1.3
 * @param int $question_id The ID of the question to unlink.
 * @return void
 */
function qsm_process_unlink_question_from_list_by_question_id( $question_id ) {
	global $wpdb;
	$current_linked_questions = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT linked_question FROM {$wpdb->prefix}mlw_questions WHERE question_id = %d",
			$question_id
		)
	);

	if ( $current_linked_questions ) {
		$current_links       = explode( ',', $current_linked_questions );
		$current_links       = array_map( 'trim', $current_links );
		$current_links       = array_diff( $current_links, array( $question_id ) );
		$updated_linked_list = implode( ',', array_filter( $current_links ) );
		$linked_ids          = explode( ',', $updated_linked_list );
		foreach ( $linked_ids as $linked_id ) {
			$wpdb->update(
				$wpdb->prefix . 'mlw_questions',
				array( 'linked_question' => $updated_linked_list ),
				array( 'question_id' => intval( $linked_id ) ),
				array( '%s' ),
				array( '%d' )
			);
		}
		$wpdb->update(
			$wpdb->prefix . 'mlw_questions',
			array( 'linked_question' => '' ),
			array( 'question_id' => intval( $question_id ) ),
			array( '%s' ),
			array( '%d' )
		);
	}
}

add_action( 'wp_ajax_qsm_save_pages', 'qsm_ajax_save_pages' );

/**
 * Saves the pages and order from the Questions tab
 *
 * @since 5.2.0
 */
function qsm_ajax_save_pages() {
	if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'ajax-nonce-sandy-page' ) ) {
		die( 'Busted!' );
	}

	global $mlwQuizMasterNext;
	global $wpdb;
	$json    = array(
		'status' => 'error',
	);
	$quiz_id = isset( $_POST['quiz_id'] ) ? intval( $_POST['quiz_id'] ) : 0;
	$post_id    = $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM $wpdb->postmeta WHERE meta_key = 'quiz_id' AND meta_value = %d LIMIT 1", $quiz_id ) );
	// Enforce edit permission through the central ownership helper.
	if ( ! function_exists( 'qsm_current_user_can_edit_quiz' ) || ! qsm_current_user_can_edit_quiz( $quiz_id ) ) {
		wp_die( esc_html__( 'You are not allowed to edit this quiz, You need higher permission!', 'quiz-master-next' ) );
	}

	$mlwQuizMasterNext->pluginHelper->prepare_quiz( $quiz_id );
	$pages         = isset( $_POST['pages'] ) ? qsm_sanitize_rec_array( wp_unslash( $_POST['pages'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$qpages        = isset( $_POST['qpages'] ) ? qsm_sanitize_rec_array( wp_unslash( $_POST['qpages'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$all_questions = array();

	// Keep only question IDs the current user may edit; unknown IDs are dropped.
	$submitted_ids = array();
	foreach ( $pages as $page_questions_raw ) {
		foreach ( (array) $page_questions_raw as $id ) {
			$id = intval( $id );
			if ( $id > 0 ) {
				$submitted_ids[ $id ] = true;
			}
		}
	}
	$allowed_ids = array();
	if ( ! empty( $submitted_ids ) ) {
		$ids_list       = array_keys( $submitted_ids );
		$placeholders   = implode( ', ', array_fill( 0, count( $ids_list ), '%d' ) );
		$owning_rows    = $wpdb->get_results( $wpdb->prepare( "SELECT question_id, quiz_id FROM {$wpdb->prefix}mlw_questions WHERE question_id IN ( $placeholders )", $ids_list ) );
		$quiz_editable  = array();
		foreach ( $owning_rows as $owning_row ) {
			$owner_quiz = intval( $owning_row->quiz_id );
			if ( ! isset( $quiz_editable[ $owner_quiz ] ) ) {
				$quiz_editable[ $owner_quiz ] = ( function_exists( 'qsm_current_user_can_edit_quiz' ) && qsm_current_user_can_edit_quiz( $owner_quiz ) );
			}
			if ( $quiz_editable[ $owner_quiz ] ) {
				$allowed_ids[ intval( $owning_row->question_id ) ] = true;
			}
		}
	}

	// Validate & merge duplicate questions.
	// CVE-2026-13767: Cast every question ID to a positive integer before
	// storing so attacker-controlled strings can never be persisted and
	// later interpolated into SQL.
	foreach ( $pages as $page_key => $questions ) {
		$page_questions = array();
		$questions      = array_unique( $questions );
		foreach ( $questions as $id ) {
			$id = intval( $id );
			if ( $id > 0 && isset( $allowed_ids[ $id ] ) && ! in_array( $id, $all_questions, true ) ) {
				$page_questions[] = $id;
			}
		}
		$all_questions      = array_merge( $all_questions, array_values( $page_questions ) );
		$pages[ $page_key ] = $page_questions;
		if ( isset( $qpages[ $page_key ] ) ) {
			$qpages[ $page_key ]['questions'] = $page_questions;
		}
	}
	// CVE-2026-116509: the loop above only rewrites qpages entries whose key is
	// also in $pages, so an extra qpages[<n>] entry kept its raw 'questions' and
	// reached the front-end IN() query. Cast every entry's question IDs, and drop
	// entries that are not arrays.
	foreach ( $qpages as $page_key => $qpage ) {
		if ( ! is_array( $qpage ) ) {
			unset( $qpages[ $page_key ] );
			continue;
		}
		$qpage_questions = isset( $qpage['questions'] ) ? (array) $qpage['questions'] : array();
		// Apply the same allowlist to qpages.
		$qpages[ $page_key ]['questions'] = array_values( array_filter( array_map( 'intval', $qpage_questions ), function ( $id ) use ( $allowed_ids ) {
			return $id > 0 && isset( $allowed_ids[ $id ] );
		} ) );
	}

	$mlwQuizMasterNext->pluginHelper->update_quiz_setting( 'qpages', $qpages );
	$response = $mlwQuizMasterNext->pluginHelper->update_quiz_setting( 'pages', $pages );
	if ( $response ) {
		$json['status'] = 'success';
		// update post_modified
		$datetime = current_time( 'Y-m-d H:i:s', 0 );
		$update   = array(
			'ID'            => $post_id,
			'post_modified' => $datetime,
		);
		wp_update_post( $update );
	}
	if ( is_qsm_block_api_call( 'save_entire_quiz' ) ) {
		return true;
	}
	echo wp_json_encode( $json );
	wp_die();
}

add_action( 'wp_ajax_qsm_save_default_question_settings', 'qsm_ajax_save_default_question_settings' );

/**
 * Saves (or resets) the per-quiz Default Question Settings from the Questions tab.
 *
 * These defaults are applied to every newly created question. Existing questions
 * are never modified. See task CU-86d3t3jcn.
 *
 * @since 11.2.3
 */
function qsm_ajax_save_default_question_settings() {
	global $mlwQuizMasterNext;

	$json    = array( 'status' => 'error' );
	$quiz_id = isset( $_POST['quiz_id'] ) ? intval( $_POST['quiz_id'] ) : 0;

	if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'qsm_default_question_settings_' . $quiz_id ) ) {
		wp_send_json( $json );
	}

	// Enforce edit permission through the central ownership helper (mirrors qsm_ajax_save_pages).
	if ( ! function_exists( 'qsm_current_user_can_edit_quiz' ) || ! qsm_current_user_can_edit_quiz( $quiz_id ) ) {
		wp_send_json( $json );
	}

	$mlwQuizMasterNext->pluginHelper->prepare_quiz( $quiz_id );

	$reset    = isset( $_POST['reset'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['reset'] ) );
	$settings = array();
	if ( ! $reset ) {
		$settings = array(
			'type'     => isset( $_POST['type'] ) ? sanitize_text_field( wp_unslash( $_POST['type'] ) ) : '',
			'category' => isset( $_POST['category'] ) ? sanitize_text_field( wp_unslash( $_POST['category'] ) ) : '',
			// 0 = required, 1 = not required (matches QSM's inverted `required` question setting).
			'required' => ( isset( $_POST['required'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['required'] ) ) ) ? 0 : 1,
		);
	}

	$mlwQuizMasterNext->pluginHelper->update_quiz_setting( 'default_question_settings', $settings );

	$json['status']   = 'success';
	$json['settings'] = $settings;
	wp_send_json( $json );
}

add_action( 'wp_ajax_qsm_load_all_quiz_questions', 'qsm_load_all_quiz_questions_ajax' );

/**
 * Loads all the questions and echos out JSON
 *
 * @since  0.1.0
 * @return void
 */
function qsm_load_all_quiz_questions_ajax() {
	global $wpdb;

	if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'qsm_load_all_quiz_questions' ) ) {
		wp_send_json_error( __( 'Nonce verification failed.', 'quiz-master-next' ) );
	}

	if ( ! current_user_can( 'edit_qsm_quizzes' ) ) {
		wp_send_json_error( __( 'You do not have permission to view questions.', 'quiz-master-next' ) );
	}

	// Limit the list to questions from quizzes the current user may edit.
	// Users with edit_others_qsm_quizzes get the unfiltered list.
	$access_sql = qsm_quiz_access_sql( 'quiz_id' );

	// Loads questions.
	$questions = $wpdb->get_results( "SELECT question_id, question_name FROM {$wpdb->prefix}mlw_questions WHERE deleted = '0'{$access_sql} ORDER BY question_id DESC" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $access_sql is built from intval()ed ids in qsm_quiz_access_sql()

	// Creates question array.
	$question_json = array();
	foreach ( $questions as $question ) {
		$question_json[] = array(
			'id'       => $question->question_id,
			'question' => $question->question_name,
		);
	}

	// Echos JSON and dies.
	wp_send_json( $question_json );
}

add_action( 'wp_ajax_qsm_send_data_sendy', 'qsm_send_data_sendy' );

/**
 * @version 6.3.2
 * Send data to sendy
 */
function qsm_send_data_sendy() {
	if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'ajax-nonce-sendy-save' ) ) {
		die( 'Busted!' );
	}

	$sendy_url = 'http://sendy.expresstech.io';
	$list      = '4v8zvoyXyTHSS80jeavOpg';
	$name      = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
	$email     = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';

	// subscribe
	$postdata = http_build_query(
		array(
			'name'    => $name,
			'email'   => $email,
			'list'    => $list,
			'boolean' => 'true',
		)
	);
	$opts     = array(
		'http' => array(
			'method'  => 'POST',
			'header'  => 'Content-type: application/x-www-form-urlencoded',
			'content' => $postdata,
		),
	);
	$context  = stream_context_create( $opts );
	$result   = wp_remote_post(
		$sendy_url . '/subscribe',
		array(
			'body' => array(
				'name'    => $name,
				'email'   => $email,
				'list'    => $list,
				'boolean' => 'true',
			),
		)
	);

	if ( isset( $result['response'] ) && isset( $result['response']['code'] ) && 200 == $result['response']['code'] ) {
		$apiBody = json_decode( wp_remote_retrieve_body( $result ) );
		echo wp_json_encode( $apiBody );
	}
	exit;
}

// Kept for add-ons: QSM Analysis (Recent activity > Delete) still posts to this action.
add_action( 'wp_ajax_qsm_dashboard_delete_result', 'qsm_dashboard_delete_result' );
function qsm_dashboard_delete_result() {
	$result_id = isset( $_POST['result_id'] ) ? intval( $_POST['result_id'] ) : 0;
	if ( isset( $_POST['nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'wp_rest' ) && $result_id && current_user_can( 'administrator' ) ) {
		global $wpdb;
		QSM_File_Upload_Security::delete_files_for_result_ids( array( $result_id ) );
		$wpdb->update(
			$wpdb->prefix . 'mlw_results',
			array(
				'deleted' => 1,
			),
			array( 'result_id' => $result_id ),
			array(
				'%d',
			),
			array( '%d' )
		);
		wp_send_json_success();
	}
	wp_send_json_error();
}

/**
 * Delete question from question bank
 *
 * @since 7.1.3
 */
function qsm_delete_question_question_bank() {
	if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'delete_question_question_bank_nonce' ) ) {
		echo wp_json_encode(
			array(
				'success' => false,
				'message' => __(
					'Nonce verification failed.',
					'quiz-master-next'
				),
			)
		);
		wp_die();
	}
	$question_ids = isset( $_POST['question_ids'] ) ? sanitize_text_field( wp_unslash( $_POST['question_ids'] ) ) : '';
	$question_arr = explode( ',', $question_ids );
	if ( $question_arr && ! qsm_user_can_modify_question_ids( $question_arr ) ) {
		echo wp_json_encode(
			array(
				'success' => false,
				'message' => __(
					'You are not allowed to modify these questions.',
					'quiz-master-next'
				),
			)
		);
		wp_die();
	}
	$response     = array();
	if ( $question_arr ) {
		global $wpdb;
		foreach ( $question_arr as $key => $value ) {
			$wpdb->update(
				$wpdb->prefix . 'mlw_questions',
				array(
					'deleted_question_bank' => 1,
				),
				array( 'question_id' => $value ),
				array(
					'%d',
				),
				array( '%d' )
			);
		}
		echo wp_json_encode(
			array(
				'success' => true,
				'message' => __(
					'Selected Questions are removed from question bank.',
					'quiz-master-next'
				),
			)
		);
	}
	exit;
}
add_action( 'wp_ajax_qsm_delete_question_question_bank', 'qsm_delete_question_question_bank' );
/**
 * Delete quiz question from Database
 *
 * @since 7.1.11
 */
function qsm_delete_question_from_database() {
	if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'delete_question_from_database' ) ) {
		wp_send_json_error( __( 'Nonce verification failed.', 'quiz-master-next' ) );
	}
	$base_question_id = $question_id = isset( $_POST['question_id'] ) ? intval( $_POST['question_id'] ) : 0;
	if ( $question_id && ! qsm_user_can_modify_question_ids( array( $question_id ) ) ) {
		wp_send_json_error( __( 'You are not allowed to modify this question.', 'quiz-master-next' ) );
	}
	if ( $question_id ) {

		global $wpdb, $mlwQuizMasterNext;
		$update_qpages_after_delete = array();
		// Links stored before 11.2.8 may point into other authors' quizzes: only follow the ones this user may delete.
		$connected_question_ids     = qsm_filter_editable_question_ids( qsm_get_unique_linked_question_ids_to_remove( array( $question_id ) ), array( $question_id ) );
		$question_ids_to_delete     = array_merge( $connected_question_ids, array( $question_id ) );
		$question_ids_to_delete     = array_unique( $question_ids_to_delete );
		$placeholders               = array_fill( 0, count( $question_ids_to_delete ), '%d' );

		do_action( 'qsm_question_deleted', $question_id );

		if ( ! empty( $connected_question_ids ) ) {
			$connected_question_ids     = array_diff( $connected_question_ids, array( $base_question_id ) );
			$update_qpages_after_delete = qsm_process_to_update_qpages_after_unlink( $connected_question_ids );
		}

		// Construct the query with placeholders
		$query = sprintf(
			"DELETE FROM {$wpdb->prefix}mlw_questions WHERE question_id IN (%s)",
			implode( ', ', $placeholders )
		);

		// Prepare the query
		$query   = $wpdb->prepare( $query, $question_ids_to_delete );
		$results = $wpdb->query( $query );
		if ( $results ) {
			if ( ! empty( $update_qpages_after_delete ) ) {
				foreach ( $update_qpages_after_delete as $quiz_id => $aftervalue ) {
					$mlwQuizMasterNext->pluginHelper->prepare_quiz( $quiz_id );
					$mlwQuizMasterNext->pluginHelper->update_quiz_setting( 'qpages', $aftervalue['qpages'] );
					$mlwQuizMasterNext->pluginHelper->update_quiz_setting( 'pages', $aftervalue['pages'] );
				}
			}
			wp_send_json_success( __( 'Question removed Successfully.', 'quiz-master-next' ) );
		} else {
			wp_send_json_error( __( 'Question delete failed!', 'quiz-master-next' ) );
			$mlwQuizMasterNext->log_manager->add( __( 'Error 0001 delete questions failed - question ID:', 'quiz-master-next' ) . $question_id, '<br><b>Error:</b>' . $wpdb->last_error . ' from ' . $wpdb->last_query, 0, 'error' );
		}
	}
}
add_action( 'wp_ajax_qsm_delete_question_from_database', 'qsm_delete_question_from_database' );

function qsm_bulk_delete_question_from_database() {
	// Validate nonce.
	if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'delete_question_from_database' ) ) {
		wp_send_json_error( __( 'Nonce verification failed!', 'quiz-master-next' ) );
	}

	// check Quiestion ID.
	if ( empty( $_POST['question_id'] ) ) {
		wp_send_json_error( __( 'Missing question ID.', 'quiz-master-next' ) );
	}

	// Global variables
	global $wpdb, $mlwQuizMasterNext;

	// should have delete_published_posts capabilities.
	if ( ! $mlwQuizMasterNext->qsm_is_admin( 'delete_published_posts' ) ) {
		wp_send_json_error( __( 'You do not have permission to delete questions. Please contact the site administrator.', 'quiz-master-next' ) );
	}

	$question_id = sanitize_text_field( wp_unslash( $_POST['question_id'] ) );

	$question_id = explode( ',', $question_id );

	// filter question ids
	$question_id = array_filter(
		$question_id,
		function ( $questionID ) {
			return is_numeric( $questionID ) && 0 < intval( $questionID );
		}
	);

	// Sanitize and validate the IDs
	$base_question_ids = $question_id = array_map( 'intval', $question_id );

	if ( ! empty( $question_id ) ) {
		if ( ! qsm_user_can_modify_question_ids( $question_id ) ) {
			wp_send_json_error( __( 'You are not allowed to modify these questions.', 'quiz-master-next' ) );
		}

		$update_qpages_after_delete = array();
		// Links stored before 11.2.8 may point into other authors' quizzes: only follow the ones this user may delete.
		$connected_question_ids     = qsm_filter_editable_question_ids( qsm_get_unique_linked_question_ids_to_remove( $question_id ), $question_id );
		$question_ids_to_delete     = array_merge( $connected_question_ids, $question_id );
		$question_ids_to_delete     = array_unique( $question_ids_to_delete );
		$placeholders               = array_fill( 0, count( $question_ids_to_delete ), '%d' );

		do_action( 'qsm_question_deleted', $question_id );

		if ( ! empty( $connected_question_ids ) ) {
			$connected_question_ids     = array_diff( $connected_question_ids, $base_question_ids );
			$update_qpages_after_delete = qsm_process_to_update_qpages_after_unlink( $connected_question_ids );
		}

		// Construct the query with placeholders
		$query = sprintf(
			"DELETE FROM {$wpdb->prefix}mlw_questions WHERE question_id IN (%s)",
			implode( ', ', $placeholders )
		);

		// Prepare the query
		$query = $wpdb->prepare( $query, $question_ids_to_delete );

		$results = $wpdb->query( $query );
		if ( $results ) {
			if ( ! empty( $update_qpages_after_delete ) ) {
				foreach ( $update_qpages_after_delete as $quiz_id => $aftervalue ) {
					$mlwQuizMasterNext->pluginHelper->prepare_quiz( $quiz_id );
					$mlwQuizMasterNext->pluginHelper->update_quiz_setting( 'qpages', $aftervalue['qpages'] );
					$mlwQuizMasterNext->pluginHelper->update_quiz_setting( 'pages', $aftervalue['pages'] );
				}
			}
			wp_send_json_success( __( 'Questions removed Successfully.', 'quiz-master-next' ) );
		} else {
			$mlwQuizMasterNext->log_manager->add( __( 'Error 0001 delete questions failed - question IDs:', 'quiz-master-next' ) . $question_id, '<br><b>Error:</b>' . $wpdb->last_error . ' from ' . $wpdb->last_query, 0, 'error' );
			wp_send_json_error( __( 'Question delete failed!', 'quiz-master-next' ) );
		}
	} else {
		wp_send_json_error( __( 'Question delete failed! Invalid question ID.', 'quiz-master-next' ) );
	}
}
add_action( 'wp_ajax_qsm_bulk_delete_question_from_database', 'qsm_bulk_delete_question_from_database' );

/**
 * returns pages and qpages for dependent question ids for update after deleting questions
 *
 * @param array $connected_question_ids An array of question IDs.
 * @since 9.1.3
 */
function qsm_process_to_update_qpages_after_unlink( $connected_question_ids ) {
	// Linked IDs come from the stored linked_question column: cast before the raw IN().
	$comma_seprated_ids = implode( ',', array_unique( array_filter( array_map( 'intval', $connected_question_ids ) ) ) );
	$qpages_array       = array();
	if ( ! empty( $comma_seprated_ids ) ) {
		global $wpdb, $mlwQuizMasterNext;
		$quiz_results = $wpdb->get_results( "SELECT `quiz_id`, `question_id` FROM `{$wpdb->prefix}mlw_questions` WHERE `question_id` IN (" . $comma_seprated_ids . ')' );
		if ( ! empty( $quiz_results ) ) {
			foreach ( $quiz_results as $single_quiz ) {
				$quiz_id = $single_quiz->quiz_id;
				$mlwQuizMasterNext->pluginHelper->prepare_quiz( $quiz_id );
				$pages        = $mlwQuizMasterNext->pluginHelper->get_quiz_setting( 'pages', array() );
				$clone_qpages = $qpages = $mlwQuizMasterNext->pluginHelper->get_quiz_setting( 'qpages', array() );
				if ( ! empty( $clone_qpages ) ) {
					foreach ( $clone_qpages as $clonekey => $clonevalue ) {
						if ( ! empty( $clonevalue['questions'] ) && in_array( $single_quiz->question_id, $clonevalue['questions'], true ) ) {
							$clone_qpages[ $clonekey ]['questions'] = array_diff( $clonevalue['questions'], array( $single_quiz->question_id ) );
							$pages[ $clonekey ]                     = array_diff( $pages[ $clonekey ], array( $single_quiz->question_id ) );
						}
					}
					$qpages = $clone_qpages;
				}
				//merge duplicate questions
				$all_questions = array();
				foreach ( $pages as $page_key => $questions ) {
					$page_questions = array();
					$questions      = array_unique( $questions );
					foreach ( $questions as $id ) {
						if ( ! in_array( $id, $all_questions, true ) ) {
							$page_questions[] = $id;
						}
					}
					$all_questions      = array_merge( $all_questions, $questions );
					$pages[ $page_key ] = $page_questions;
					if ( isset( $qpages[ $page_key ] ) ) {
						$qpages[ $page_key ]['questions'] = $page_questions;
					}
				}
				$qpages_array[ $quiz_id ] = array(
					'pages'  => $pages,
					'qpages' => $qpages,
				);
			}
		}
	}
	return $qpages_array;
}

/**
 * Get Unique Linked Question IDs
 *
 * @param array $question_ids An array of question IDs to query for linked questions.
 * @return array $unique_ids An array of unique question IDs extracted from the linked questions.
 * @since 9.1.3
 */
function qsm_get_unique_linked_question_ids_to_remove( $question_ids ) {
	global $wpdb;
	$all_ids = array();
	foreach ( $question_ids as $id ) {
		$sql             = $wpdb->prepare(
			"SELECT linked_question FROM {$wpdb->prefix}mlw_questions WHERE question_id = %d",
			$id
		);
		$linked_question = $wpdb->get_var( $sql );
		if ( ! empty( $linked_question ) ) {
			$all_ids = array_merge( $all_ids, explode( ',', $linked_question ) );
		}
	}
	return $all_ids;
}

add_action( 'wp_ajax_save_new_category', 'qsm_save_new_category' );
function qsm_save_new_category() {
	$category = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
	$parent   = isset( $_POST['parent'] ) ? intval( $_POST['parent'] ) : '';
	$parent   = ( -1 == $parent ) ? 0 : $parent;
	if ( isset( $_POST['nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'ajax-nonce-sandy-page' ) ) {
		if ( ! current_user_can( 'manage_qsm_quiz_categories' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to manage quiz categories.', 'quiz-master-next' ) ) );
		}
		$term_array = wp_insert_term(
			$category,
			'qsm_category',
			array(
				'parent' => $parent,
			)
		);
		echo wp_json_encode( $term_array );
	}
	exit;
}

/**
 * Adds the templates for the options for questions tab.
 *
 * @since 7.3.5
 */
function qsm_options_questions_tab_template() {
	$grip = QSM_Admin_UI::icon( 'grip' );
	?>
	<!-- View for Page (kit G-02). Questions are direct children of .page, after these three blocks. -->
	<script type="text/template" id="tmpl-page">
		<div class="page page-new qsm-ui-page-block" data-page-id="{{data.id }}">
			<div class="qsm-ui-page-head qsm-ui-text">
				<button type="button" class="qsm-ui-handle qsm-ui-page-handle" aria-label="<?php esc_attr_e( 'Drag to reorder page', 'quiz-master-next' ); ?>"><?php echo $grip; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></button>
				<span class="qsm-ui-page-title page-number"></span>
				<label for="qsm-admin-select-page-question-{{data.id}}" class="qsm-ui-check qsm-ui-page-select-label"><input class="qsm-admin-select-page-question" id="qsm-admin-select-page-question-{{data.id}}" value="1" type="checkbox"/><span><?php esc_html_e( 'Select all', 'quiz-master-next' ); ?></span></label>
				<div class="qsm-ui-row">
					<button type="button" class="qsm-ui-btn qsm-ui-btn-icon qsm-admin-randomize-page-questions" id="qsm-admin-randomize-page-question-{{data.id}}" data-page-id="{{data.id}}" title="<?php esc_attr_e( 'Shuffle Questions', 'quiz-master-next' ); ?>" aria-label="<?php esc_attr_e( 'Shuffle Questions', 'quiz-master-next' ); ?>"><?php echo QSM_Admin_UI::icon( 'shuffle' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></button>
					<button type="button" class="qsm-ui-btn qsm-ui-btn-icon edit-page-button" title="<?php esc_attr_e( 'Edit Page', 'quiz-master-next' ); ?>" aria-label="<?php esc_attr_e( 'Edit Page', 'quiz-master-next' ); ?>"><?php echo QSM_Admin_UI::icon( 'settings' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></button>
				</div>
			</div>
			<div class="qsm-ui-page-empty qsm-ui-text"><?php esc_html_e( 'Drop questions here', 'quiz-master-next' ); ?></div>
			<div class="qsm-ui-add-row qsm-ui-text">
				<button type="button" class="qsm-ui-btn qsm-ui-btn-sm new-question-button"><?php echo QSM_Admin_UI::icon( 'plus', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><?php esc_html_e( 'New question', 'quiz-master-next' ); ?></button>
				<button type="button" class="qsm-ui-btn qsm-ui-btn-sm qsm-ui-btn-quiet add-question-bank-button"><?php echo QSM_Admin_UI::icon( 'list', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><?php esc_html_e( 'From question bank', 'quiz-master-next' ); ?></button>
			</div>
		</div>
	</script>

	<!-- View for Question -->
	<script type="text/template" id="tmpl-question">
		<div class="question question-new" data-question-id="{{data.id}}" data-question-type="{{data.type}}">
			<div class="qsm-question-container">
				<input type="checkbox" class="qsm-admin-select-question-input" value="{{data.id}}">
				<div class="question-content">
					<div><span class="dashicons dashicons-move"></span></div>
					<div class="question-content-title-box">
						<div class="question-content-text">
							{{data.question}}
						</div>
						<div class="question-category"><# if ( 0 !== data.category.length ) { #> <?php esc_html_e( 'Category:', 'quiz-master-next' ); ?> {{data.category}} <# } #></div>
					</div>
					<div class="form-actions">
						<div class="qsm-actions-link-box">
							<a href="#" title="Edit Question" class="edit-question-button"><img class="qsm-common-svg-image-class" src="<?php echo esc_url( QSM_PLUGIN_URL . 'assets/edit-pencil.svg' ); ?>" alt="edit-pencil.svg"/></a>
							<a href="#" title="Clone Question" class="duplicate-question-button"><img class="qsm-common-svg-image-class" src="<?php echo esc_url( QSM_PLUGIN_URL . 'assets/copy.svg' ); ?>" alt="copy.svg"/></a>
							<a href="javascript:void(0)" title="Move Question" class="move-question-button"><img class="qsm-common-svg-image-class" src="<?php echo esc_url( QSM_PLUGIN_URL . 'assets/arrow-up-down-fill.svg' ); ?>" alt="arrow-up-down-fill.svg"/></a>
							<a href="#" title="Delete Question" class="delete-question-button" data-question-iid="{{data.id }}"><img class="qsm-common-svg-image-class" src="<?php echo esc_url( QSM_PLUGIN_URL . 'assets/trash.svg' ); ?>" alt="trash.svg"/></a>
						</div>
					</div>
				</div>
			</div>
		</div>
	</script>

	<!-- View for Question on the Questions tab (kit G-02): type shown once, categories with full path. -->
	<script type="text/template" id="tmpl-qsm-ui-question">
		<div class="question question-new qsm-ui-sort-item qsm-ui-q-row qsm-ui-text" data-question-id="{{data.id}}" data-question-type="{{data.type}}">
			<label class="qsm-ui-check"><input type="checkbox" class="qsm-admin-select-question-input qsm-ui-q-select" value="{{data.id}}" aria-label="<?php esc_attr_e( 'Select question', 'quiz-master-next' ); ?>"></label>
			<button type="button" class="qsm-ui-handle qsm-ui-question-handle" aria-label="<?php esc_attr_e( 'Drag to reorder. Alt + Up or Down arrow moves the question.', 'quiz-master-next' ); ?>"><?php echo $grip; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></button>
			<div class="qsm-ui-grow">
				<strong class="question-content-text">{{data.question}}</strong>
				<div class="qsm-ui-q-meta">
					<?php // Click copies the ID; the copy icon shows on hover and focus. ?>
					<button type="button" class="qsm-ui-q-id qsm-ui-q-id-copy" data-copy="{{data.id}}" title="<?php esc_attr_e( 'Copy question ID', 'quiz-master-next' ); ?>"><span class="qsm-ui-q-id-text"><?php esc_html_e( 'ID:', 'quiz-master-next' ); ?> {{data.id}}</span><?php echo QSM_Admin_UI::icon( 'copy', 'qsm-ui-q-id-icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><?php echo QSM_Admin_UI::icon( 'check', 'qsm-ui-q-id-done' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></button>
					<# if ( data.typeName ) { #><span class="qsm-ui-type-tag">{{data.typeName}}</span><# } #>
					<# _.each( data.categories, function( category ) { #><span class="qsm-ui-cat-chip">{{category}}</span><# } ); #>
				</div>
			</div>
			<div class="qsm-ui-item-actions">
				<button type="button" class="qsm-ui-btn qsm-ui-btn-icon edit-question-button" title="<?php esc_attr_e( 'Edit', 'quiz-master-next' ); ?>" aria-label="<?php esc_attr_e( 'Edit question', 'quiz-master-next' ); ?>"><?php echo QSM_Admin_UI::icon( 'edit' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></button>
				<button type="button" class="qsm-ui-btn qsm-ui-btn-icon duplicate-question-button" title="<?php esc_attr_e( 'Duplicate', 'quiz-master-next' ); ?>" aria-label="<?php esc_attr_e( 'Duplicate question', 'quiz-master-next' ); ?>"><?php echo QSM_Admin_UI::icon( 'dup' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></button>
				<button type="button" class="qsm-ui-btn qsm-ui-btn-icon move-question-button" title="<?php esc_attr_e( 'Move', 'quiz-master-next' ); ?>" aria-label="<?php esc_attr_e( 'Move question to another page', 'quiz-master-next' ); ?>"><?php echo QSM_Admin_UI::icon( 'move' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></button>
				<button type="button" class="qsm-ui-btn qsm-ui-btn-icon is-danger delete-question-button" data-question-iid="{{data.id }}" title="<?php esc_attr_e( 'Delete', 'quiz-master-next' ); ?>" aria-label="<?php esc_attr_e( 'Delete question', 'quiz-master-next' ); ?>"><?php echo QSM_Admin_UI::icon( 'trash' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></button>
			</div>
		</div>
	</script>

	<!-- View for question in question bank -->
	<script type="text/template" id="tmpl-single-question-bank-question">
		<div class="question-bank-question qsm-ui-qb-row qsm-ui-text" data-question-id="{{data.id}}" data-category-name="{{data.category}}" data-question-type="{{data.type}}">
			<div class="question-bank-selection">
				<label class="qsm-ui-check"><input type="checkbox" name="qsm-question-checkbox[]" class="qsm-question-checkbox" aria-label="<?php esc_attr_e( 'Select question', 'quiz-master-next' ); ?>" /></label>
			</div>
			<div class="qsm-ui-grow">
				<strong>{{data.question}}</strong>
				<?php // Same three lines as the Question Bank page: title, quiz, then type and categories (no ID here). ?>
				<# if ( data.quiz_name ) { #><div class="qsm-ui-qb-quiz-line"><span class="qsm-ui-qb-quiz"><span class="screen-reader-text"><?php esc_html_e( 'Quiz:', 'quiz-master-next' ); ?></span>{{data.quiz_name}}</span></div><# } #>
				<# if ( data.typeName || ( data.categories && data.categories.length ) ) { #>
				<div class="qsm-ui-q-meta">
					<# if ( data.typeName ) { #><span class="qsm-ui-type-tag">{{data.typeName}}</span><# } #>
					<# _.each( data.categories, function( category ) { #><span class="qsm-ui-cat-chip">{{category}}</span><# } ); #>
				</div>
				<# } #>
			</div>
			<div class="qsm-ui-row">
				<a href="javascript:void(0)" class="import-button qsm-ui-btn qsm-ui-btn-sm" data-question-id="{{data.id}}"><?php esc_html_e( 'Add', 'quiz-master-next' ); ?></a>
				<a href="javascript:void(0)" data-questions="{{data.linked_question}}" class="link-question qsm-ui-btn qsm-ui-btn-sm qsm-ui-btn-quiet" data-question-id="{{data.id}}"><?php esc_html_e( 'Link', 'quiz-master-next' ); ?></a>
			</div>
		</div>
	</script>

	<!-- View for single category -->
	<script type="text/template" id="tmpl-single-category">
		<div class="category">
			<label><input type="radio" name="category" class="category-radio" value="{{data.category}}">{{data.category}}</label>
		</div>
	</script>

	<!-- View for single answer -->
	<script type="text/template" id="tmpl-single-answer">
		<div class="answers-single">
			<div class="remove-answer-icon qsm-ui-answer-actions">
				<a href="javascript:void(0)" class="delete-answer-button qsm-ui-answer-btn qsm-ui-answer-del" role="button" title="<?php esc_attr_e( 'Remove answer', 'quiz-master-next' ); ?>" aria-label="<?php esc_attr_e( 'Remove answer', 'quiz-master-next' ); ?>"><span class="dashicons dashicons-minus" aria-hidden="true"></span></a>
				<a href="javascript:void(0)" class="qsm-add-answer-button qsm-ui-answer-btn qsm-ui-answer-add" role="button" title="<?php esc_attr_e( 'Add answer below', 'quiz-master-next' ); ?>" aria-label="<?php esc_attr_e( 'Add answer below', 'quiz-master-next' ); ?>"><span class="dashicons dashicons-plus" aria-hidden="true"></span></a>
			</div>
			<?php do_action( 'qsm_admin_single_answer_option_fields_before' ); ?>
			<div class="answer-text-div qsm-editor-wrap">
				<# if ( 'rich' == data.answerType ) { #>
					<textarea id="answer-{{data.question_id}}-{{data.count}}"></textarea>
				<# } else if ( 'image' == data.answerType ) { #>
					<input type="text" class="answer-text" id="featured_image_textbox" value="{{data.answer}}" placeholder="<?php esc_attr_e( 'Insert image URL', 'quiz-master-next' ); ?>"/>
					<a href="javascript:void(0)" id="set_featured_image"><span class="dashicons dashicons-insert"></span></a>
					<input type="text" class="answer-caption" id="featured_image_caption" value="{{data.caption}}" placeholder="<?php esc_attr_e( 'Image Caption', 'quiz-master-next' ); ?>"/>
				<# } else { #>
					<input type="text" class="answer-text" value="{{data.answer}}" placeholder="<?php esc_attr_e( 'Your answer', 'quiz-master-next' ); ?>"/>
				<# } #>
			</div>
			<# if ( 0 == data.form_type ) { #>
				<# if ( 1 == data.quiz_system || 3 == data.quiz_system ) { #>
					<div class="answer-point-div"><input type="text" class="answer-points" value="{{data.points}}" placeholder="Points"/></div>
				<# } #>
				<# if ( 0 == data.quiz_system || 3 == data.quiz_system ) { #>
					<div class="answer-correct-div"><label class="correct-answer"><input type="checkbox" class="answer-correct" value="1" <# if ( 1 == data.correct ) { #> checked="checked" <# } #>/><?php esc_html_e( 'Correct', 'quiz-master-next' ); ?></label></div>
				<# } #>
			<# } else { #>
					<div class="answer-point-div"><input type="text" class="answer-points" value="{{data.points}}" placeholder="Points"/></div>
			<# } #>
			<?php do_action( 'qsm_admin_single_answer_option_fields' ); ?>
		</div>
	</script>
	<?php
	do_action( 'qsm_admin_after_single_answer_template' );
}

/**
 * Prints the question editor popup (#modal-1). The Questions tab and the Question Bank page share it:
 * qsm-admin-questions.js copies #modal-1-content into the inline editor card under the opened row.
 *
 * @since 11.2.9
 * @param array $args {
 *     @type bool $bank True on the Question Bank page: adds #edit_quiz_id and shows the status read-only.
 * }
 */
function qsm_render_question_editor_popup( $args = array() ) {
	global $mlwQuizMasterNext;
	$is_bank                    = ! empty( $args['bank'] );
	$doc_questions              = 'docs/creating-quizzes-and-surveys/adding-and-editing-questions/';
	$quiz_id                    = isset( $_GET['quiz_id'] ) ? intval( $_GET['quiz_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
	$form_type                  = $mlwQuizMasterNext->pluginHelper->get_section_setting( 'quiz_options', 'form_type' );
	$quiz_system                = $mlwQuizMasterNext->pluginHelper->get_section_setting( 'quiz_options', 'system' );
	$question_types             = $mlwQuizMasterNext->pluginHelper->get_question_type_options();
	$question_types_categorized = $mlwQuizMasterNext->pluginHelper->categorize_question_types();
	?>
	<?php // Kit popup (as the template preview): only #modal-1-content's children are copied into the inline editor. ?>
	<div class="qsm-popup qsm-popup-slide qsm-ui-popup qsm-ui-qe-popup" id="modal-1" aria-hidden="true">
		<div class="qsm-popup__overlay" tabindex="-1" data-micromodal-close>
			<dialog open class="qsm-popup__container qsm-ui" aria-modal="true" aria-labelledby="modal-1-title">
				<header class="qsm-popup__header qsm-ui-text">
					<h2 class="qsm-popup__title" id="modal-1-title">
						<?php esc_html_e( 'Edit Question', 'quiz-master-next' ); ?>
						<span class="qsm-ui-q-id"><?php esc_html_e( 'ID:', 'quiz-master-next' ); ?> <span id="edit-question-id"></span></span>
					</h2>
					<a class="qsm-popup__close" href="javascript:void(0)" aria-label="<?php esc_attr_e( 'Close', 'quiz-master-next' ); ?>" data-micromodal-close></a>
				</header>
				<main class="qsm-popup__content qsm-ui-qe-card<?php echo $is_bank ? ' questionElements' : ''; ?>" id="modal-1-content">
					<input type="hidden" name="edit_question_id" id="edit_question_id" value="">
					<?php if ( $is_bank ) : ?>
						<input type="hidden" name="edit_quiz_id" id="edit_quiz_id" value="">
					<?php endif; ?>
					<?php
					$show_change_answer_editor = '';
					foreach ( $question_types as $type ) {
						if ( isset( $type['options']['show_change_answer_editor'] ) && $type['options']['show_change_answer_editor'] ) {
							$show_change_answer_editor .= ',' . $type['slug'];
						}
					}
					$show_match_answer = '';
					foreach ( $question_types as $type ) {
						if ( isset( $type['options']['show_match_answer'] ) && $type['options']['show_match_answer'] ) {
							$show_match_answer .= ',' . $type['slug'];
						}
					}
					$simple_question_option = array(
						'change-answer-editor'   => array(
							'label'              => __( 'Answer Format', 'quiz-master-next' ),
							'type'               => 'select',
							'priority'           => '1',
							'options'            => array(
								'text'   => __( 'Text Answers', 'quiz-master-next' ),
								'rich'   => __( 'Rich Answers', 'quiz-master-next' ),
								'image'  => __( 'Image Answers', 'quiz-master-next' ),
							),
							'default'            => 'text',
							'show'               => '0,1,4,10,13' . $show_change_answer_editor,
							// 'tooltip' => __('You can use text and rich answer for question answers.', 'quiz-master-next'),.
							'quick_help'         => __( 'Show the answers as plain text, formatted (rich) text or images.', 'quiz-master-next' ),
							'documentation_link' => qsm_get_plugin_link( $doc_questions, 'quiz_editor', 'answer_type', 'answer_type_doc#Answer-Type' ),
						),
						'match-answer'           => array(
							'label'      => __( 'Match Answer', 'quiz-master-next' ),
							'type'       => 'select',
							'priority'   => '3',
							'options'    => array(
								'random'     => __( 'Randomly', 'quiz-master-next' ),
								'sequence'   => __( 'Sequentially', 'quiz-master-next' ),
							),
							'default'    => 'random',
							'show'       => '14' . $show_match_answer,
						),
						'required'               => array(
							'label'      => __( 'Required question', 'quiz-master-next' ),
							'description' => __( 'Requires a response to proceed.', 'quiz-master-next' ),
							'type'       => 'single_checkbox',
							'priority'   => '3',
							'options'    => array(
								'0' => __( 'Yes', 'quiz-master-next' ),
							),
							'default'    => '0',
						),
					);
					// Core's own options, before add-ons change them: only those get the kit look (P-06).
					$core_simple_question_option = $simple_question_option;
					$simple_question_option      = apply_filters( 'qsm_question_format_option', $simple_question_option );
					$keys                        = array_column( $simple_question_option, 'priority' );
					array_multisort( $keys, SORT_ASC, $simple_question_option );
					?>
					<div id="poststuff" class="qsm-ui-qe-wrap">
						<div class="qsm-ui-qe">
							<div class="qsm-ui-qe-main">
								<?php // Same classes as before (qsm-admin.js shows it, fills .qsm-linked-list-inside and toggles it with the View button). ?>
								<div class="qsm-linked-list-div-block qsm-ui-linked">
									<div class="qsm-ui-linked-row">
										<?php echo QSM_Admin_UI::icon( 'link', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?>
										<p class="qsm-ui-linked-text"><?php esc_html_e( 'This question is linked with other quizzes ', 'quiz-master-next' ); ?></p>
										<button type="button" class="qsm-linked-list-view-button qsm-ui-btn qsm-ui-btn-sm qsm-ui-btn-quiet" aria-expanded="false"><?php esc_html_e( 'View', 'quiz-master-next' ); ?></button>
									</div>
									<div class="qsm-linked-list-container qsm-ui-linked-panel">
										<div class="qsm-linked-list-inside qsm-ui-linked-list"></div>
									</div>
								</div>
								<div class="qsm-ui-qe-field qsm-ui-qe-title">
									<label class="qsm-ui-field-label" for="question_title"><?php esc_html_e( 'Question title', 'quiz-master-next' ); ?></label>
									<?php // The textarea stays alone in its .qsm-row, as before: add-ons (QSM AI) position buttons inside that row. ?>
									<div class="qsm-row qsm-ui-qe-title-row">
										<textarea id="question_title" rows="1" class="question-title qsm-ui-textarea" name="question-title" placeholder="<?php esc_attr_e( 'Type your question here', 'quiz-master-next' ); ?>"></textarea>
									</div>
								</div>
								<?php // The description row must stay right after this link: qsm-admin.js opens it with next( '.qsm-row' ). ?>
								<a href="javascript:void(0)" class="qsm-show-question-desc-box qsm-ui-btn qsm-ui-btn-link"><?php echo QSM_Admin_UI::icon( 'plus', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><?php esc_html_e( 'Edit description', 'quiz-master-next' ); ?></a>
								<div class="qsm-row qsm-editor-wrap qsm-ui-qe-field" style="display: none;">
									<div class="qsm-ui-label-line">
										<label class="qsm-ui-field-label" for="question-text"><?php esc_html_e( 'Description', 'quiz-master-next' ); ?></label>
										<a href="javascript:void(0)" class="qsm-hide-question-desc-box qsm-ui-btn qsm-ui-btn-link qsm-ui-small"><?php esc_html_e( 'Hide description', 'quiz-master-next' ); ?></a>
									</div>
									<?php // Same wp.editor as today (QSMQuestion.prepareEditor); the kit only draws the frame (F-24). ?>
									<div class="qsm-ui-editor">
										<textarea placeholder="<?php esc_attr_e( 'Add your description here', 'quiz-master-next' ); ?>" id="question-text"></textarea>
									</div>
								</div>
								<div class="qsm-row qsm-ui-qe-typedesc" style="margin-bottom: 0;">
									<?php
									$description_arr = $mlwQuizMasterNext->pluginHelper->description_array();
									foreach ( $question_types as $type ) {
										if ( isset( $type['options']['description'] ) && null !== $type['options']['description'] ) {
											$description = array(
												'question_type_id'   => $type['slug'],
												'description'        => $type['options']['description'],
											);
											array_push( $description_arr, $description );
										}
									}
									// disabling polar for form type quiz and system correct/incorrect
									if ( 0 === intval( $form_type ) && 0 === intval( $quiz_system ) ) {
										$polar_class       = $polar_question_use   = '';
										$description_arr[] = array(
											'question_type_id' => '13',
											'description' => __( 'Use points based grading system for Polar questions.', 'quiz-master-next' ),
										);
									} else {
										$polar_class        = 'qsm_show_question_type_13';
										$polar_question_use = ',13';
									}

									$show_answer_option = '';
									foreach ( $question_types as $type ) {
										if ( isset( $type['options']['show_answer_option'] ) && $type['options']['show_answer_option'] ) {
											$show_answer_option .= ' qsm_show_question_type_' . $type['slug'];
										}
									}

									$description_arr = apply_filters( 'qsm_question_type_description', $description_arr );
									if ( $description_arr ) {
										foreach ( $description_arr as $value ) {
											$question_type_id = $value['question_type_id'];
											?>
											<p id="question_type_<?php echo esc_attr( $question_type_id ); ?>_description" class="question-type-description"><?php echo esc_attr( $value['description'] ); ?></p>
											<?php
										}
									}
									?>
								</div>
								<div id="qsm_optoins_wrapper" class="qsm-row qsm_hide_for_other qsm_show_question_type_0 qsm_show_question_type_1 qsm_show_question_type_2 qsm_show_question_type_3 qsm_show_question_type_4 qsm_show_question_type_5 qsm_show_question_type_7 qsm_show_question_type_10 qsm_show_question_type_12 qsm_show_question_type_14 <?php echo esc_attr( apply_filters( 'qsm_polar_class', $polar_class . $show_answer_option ) ); ?>">
									<div class="qsm-ui-qe-head">
										<span class="qsm-ui-field-label"><?php esc_html_e( 'Answers', 'quiz-master-next' ); ?></span>
									</div>
									<div class="correct-header"><?php esc_html_e( 'Correct', 'quiz-master-next' ); ?></div>
									<div class="answers" id="answers">

									</div>
									<div class="qsm-wrap-add-new-answer qsm-ui-add-answer-row">
										<div class="new-answer-button qsm-ui-new-answer-wrap">
											<a href="javascript:void(0)" class="button-secondary qsm-ui-new-answer" id="new-answer-button"><span class="dashicons dashicons-plus"></span> <?php esc_html_e( 'Add answer', 'quiz-master-next' ); ?></a>
										</div>
										<?php do_action( 'qsm_question_editor_button_section_after' ); ?>
									</div>
									<?php do_action( 'qsm_after_options' ); ?>
								</div>
								<div class="qsm-question-misc-options advanced-content qsm-ui-qe-adv">
									<?php // Group titles are not .qsm-row: the save code and add-ons (Advance Question, Flashcards) read `.advanced-content > .qsm-row`, so the rows stay flat. qsm-admin.js marks each group's rows so CSS draws the boxes, and hides a group when none of its rows apply to the question type. ?>
									<h3 class="qsm-ui-qe-adv-title qsm-ui-qe-adv-group"><?php esc_html_e( 'Advanced options', 'quiz-master-next' ); ?></h3>
									<?php
									$show_correct_answer_info     = '';
									$show_autofill                = '';
									$show_case_sensitive          = '';
									$show_limit_text              = '';
									$show_limit_multiple_response = '';
									$show_file_upload_type        = '';
									$show_file_upload_limit       = '';
									$placeholder_text             = '';
									foreach ( $question_types as $type ) {
										if ( isset( $type['options']['show_correct_answer_info'] ) && $type['options']['show_correct_answer_info'] ) {
											$show_correct_answer_info .= ',' . $type['slug'];
										}
										if ( isset( $type['options']['show_autofill'] ) && $type['options']['show_autofill'] ) {
											$show_autofill .= ',' . $type['slug'];
										}
										if ( isset( $type['options']['show_case_sensitive'] ) && $type['options']['show_case_sensitive'] ) {
											$show_case_sensitive .= ',' . $type['slug'];
										}
										if ( isset( $type['options']['show_limit_text'] ) && $type['options']['show_limit_text'] ) {
											$show_limit_text .= ',' . $type['slug'];
										}
										if ( isset( $type['options']['show_limit_multiple_response'] ) && $type['options']['show_limit_multiple_response'] ) {
											$show_limit_multiple_response .= ',' . $type['slug'];
										}
										if ( isset( $type['options']['show_file_upload_type'] ) && $type['options']['show_file_upload_type'] ) {
											$show_file_upload_type .= ',' . $type['slug'];
										}
										if ( isset( $type['options']['show_file_upload_limit'] ) && $type['options']['show_file_upload_limit'] ) {
											$show_file_upload_limit .= ',' . $type['slug'];
										}
										if ( isset( $type['options']['placeholder_text'] ) && $type['options']['placeholder_text'] ) {
											$placeholder_text .= ',' . $type['slug'];
										}
									}
									$advanced_question_option = array(
										'correct_answer_info' => array(
											'heading'  => __( 'Correct Answer Info', 'quiz-master-next' ),
											'type'     => 'textarea',
											'default'  => '',
											'priority' => '2',
											'show'     => '0,1,2,3,4,5,7,10,12,14' . $polar_question_use . $show_correct_answer_info,
											'quick_help'         => __( 'Explanation shown with the answer, e.g. why the correct answer is right.', 'quiz-master-next' ),
											'documentation_link' => qsm_get_plugin_link( $doc_questions, 'quiz_editor', 'correct_answer_info', 'quizsurvey-correct_answer_info_doc' ),
										),
										'image_size'       => array(
											'heading'  => __( 'Set custom image size', 'quiz-master-next' ),
											'type'     => 'multi_text',
											'priority' => '2',
											'options'  => array(
												'width'  => __( 'Width ', 'quiz-master-next' ),
												'height' => __( 'Height', 'quiz-master-next' ),
											),
											'default'  => '',
											'show'     => '',
											'quick_help'         => __( 'Width and height of the answer images, in pixels.', 'quiz-master-next' ),
											'documentation_link' => 'https://quizandsurveymaster.com/docs/creating-quizzes-and-surveys/adding-and-editing-questions/#7-set-custom-image-size',
										),
										'comments'         => array(
											'heading'  => __( 'Comment Box', 'quiz-master-next' ),
											'label'    => __( 'Field Type', 'quiz-master-next' ),
											'type'     => 'select',
											'priority' => '3',
											'options'  => array(
												'0' => __( 'Small Text Field', 'quiz-master-next' ),
												'2' => __( 'Large Text Field', 'quiz-master-next' ),
												'1' => __( 'None', 'quiz-master-next' ),
											),
											'default'  => '1',
											'quick_help'         => __( 'Adds a field under the question where the user can leave a comment.', 'quiz-master-next' ),
											'documentation_link' => qsm_get_plugin_link( $doc_questions, 'quiz_editor', 'comment-box', 'quizsurvey-comment-box_doc' ),
										),
										'hint'             => array(
											'heading'  => __( 'Hint', 'quiz-master-next' ),
											'label'    => __( 'Hint Text', 'quiz-master-next' ),
											'type'     => 'text',
											'default'  => '',
											'priority' => '4',
											'quick_help'         => __( 'A hint the user can open while answering this question.', 'quiz-master-next' ),
											'documentation_link' => qsm_get_plugin_link( $doc_questions, 'quiz_editor', 'hints', 'quizsurvey-hints_doc' ),
										),
										'answer_limit'     => array(
											'heading'  => __( 'Answer Limit', 'quiz-master-next' ),
											'label'    => __( 'Answer Limit', 'quiz-master-next' ),
											'type'     => 'text',
											'default'  => '',
											'priority' => '1',
											'show'     => '0,1,2,4,10',
											'quick_help'         => __( 'Show only this many answers, picked at random. Correct answers are always shown.', 'quiz-master-next' ),
											'documentation_link' => qsm_get_plugin_link( $doc_questions, 'quiz_editor', 'answer_limit', 'quizsurvey-answer_limit_doc' ),
										),
										'autofill'         => array(
											'heading'  => __( 'Autofill', 'quiz-master-next' ),
											'label'    => __( 'Hide Autofill?', 'quiz-master-next' ),
											'type'     => 'single_checkbox',
											'priority' => '6',
											'options'  => array(
												'1' => __( 'Yes', 'quiz-master-next' ),
											),
											'default'  => '0',
											'show'     => '3, 14' . $show_autofill,
											'quick_help'         => __( 'Stops the browser from suggesting saved entries in this field.', 'quiz-master-next' ),
											'documentation_link' => qsm_get_plugin_link( $doc_questions, 'quiz_editor', 'autofill', 'quizsurvey-autofill_doc' ),
										),
										'case_sensitive'   => array(
											'heading'  => __( 'Case Sensitivity', 'quiz-master-next' ),
											'label'    => __( 'Require correct input of uppercase and lowercase letters', 'quiz-master-next' ),
											'type'     => 'single_checkbox',
											'priority' => '1',
											'options'  => array(
												'1' => __( 'Yes', 'quiz-master-next' ),
											),
											'default'  => '0',
											'show'     => '3, 5, 14' . $show_case_sensitive,
										),
										'limit_text'       => array(
											'heading'  => __( 'Limit Text', 'quiz-master-next' ),
											'label'    => __( 'Maximum number of characters allowed', 'quiz-master-next' ),
											'type'     => 'text',
											'priority' => '7',
											'default'  => '',
											'show'     => '3, 5, 7, 14' . $show_limit_text,
											'quick_help'         => __( 'The most characters the user can type.', 'quiz-master-next' ),
											'documentation_link' => qsm_get_plugin_link( $doc_questions, 'quiz_editor', 'limit_text', 'quizsurvey-limit_text_doc' ),
										),
										'min_text_length'  => array(
											'heading'  => __( 'Minimum Characters', 'quiz-master-next' ),
											'label'    => __( 'Minimum number of characters required', 'quiz-master-next' ),
											'type'     => 'text',
											'priority' => '11',
											'default'  => '',
											'show'     => '3, 5, 7, 14',
											'quick_help'         => __( 'The fewest characters the user must type.', 'quiz-master-next' ),
											'documentation_link' => qsm_get_plugin_link( $doc_questions, 'quiz_editor', 'min_text_length', 'quizsurvey-min_text_length_doc' ),
										),
										'limit_multiple_response' => array(
											'heading'  => __( 'Limit Multiple choice', 'quiz-master-next' ),
											'label'    => __( 'Maximum number of choice selection allowed', 'quiz-master-next' ),
											'type'     => 'text',
											'priority' => '8',
											'default'  => '',
											'show'     => '4,10' . $show_limit_multiple_response,
											'quick_help'         => __( 'The most answers the user can select.', 'quiz-master-next' ),
											'documentation_link' => qsm_get_plugin_link( $doc_questions, 'quiz_editor', 'limit_multiple_response', 'quizsurvey-limit_multiple_response_doc' ),
										),
										'file_upload_limit' => array(
											'heading'  => __( 'File upload limit ( in MB )', 'quiz-master-next' ),
											'type'     => 'number',
											'priority' => '9',
											'default'  => '4',
											'show'     => '11' . $show_file_upload_limit,
											'quick_help'         => __( 'Largest file the user can upload, in MB.', 'quiz-master-next' ),
											'documentation_link' => qsm_get_plugin_link( $doc_questions, 'quiz_editor', 'file_upload_limit', 'quizsurvey-file_upload_limit_doc' ),
										),
										'file_upload_type' => array(
											'heading'  => __( 'Allow File type', 'quiz-master-next' ),
											'type'     => 'multi_checkbox',
											'priority' => '10',
											'options'  => array(
												'text/plain' => __( 'Text File', 'quiz-master-next' ),
												'image' => __( 'Image', 'quiz-master-next' ),
												'application/pdf' => __( 'PDF File', 'quiz-master-next' ),
												'doc'   => __( 'Doc File', 'quiz-master-next' ),
												'excel' => __( 'Excel File', 'quiz-master-next' ),
												'video/mp4' => __( 'Video', 'quiz-master-next' ),
											),
											'default'  => 'image,application/pdf',
											'show'     => '11' . $show_file_upload_type,
											'quick_help'         => __( 'File types the user is allowed to upload.', 'quiz-master-next' ),
											'documentation_link' => qsm_get_plugin_link( $doc_questions, 'quiz_editor', 'file_upload_type', 'quizsurvey-file_upload_type_doc' ),
										),
										'placeholder_text' => array(
											'heading'  => __( 'Placeholder Text', 'quiz-master-next' ),
											'type'     => 'text',
											'default'  => '',
											'priority' => '1',
											'show'     => '3, 5, 7' . $placeholder_text,
										),
									);
									$core_advanced_question_option = $advanced_question_option;
									$advanced_question_option      = apply_filters( 'qsm_question_advanced_option', $advanced_question_option );
									$keys                          = array_column( $advanced_question_option, 'priority' );
									array_multisort( $keys, SORT_ASC, $advanced_question_option );
									// Core's options first (Correct Answer Info on top, as before), then one group per add-on that added options.
									$advanced_option_groups = qsm_group_question_options( 'qsm_question_advanced_option', $advanced_question_option, $core_advanced_question_option );
									foreach ( $advanced_option_groups as $group_name => $group_options ) {
										if ( '' !== $group_name ) {
											echo '<h4 class="qsm-ui-qe-adv-group">' . esc_html( $group_name ) . '</h4>';
										}
										foreach ( $group_options as $qo_key => $single_option ) {
											// Rows stay direct .qsm-row children of .advanced-content: saving and add-ons read them that way.
											if ( qsm_is_core_question_option( $qo_key, $single_option, $core_advanced_question_option ) ) {
												qsm_generate_question_option_ui( $qo_key, $single_option );
											} else {
												qsm_generate_question_option( $qo_key, $single_option );
											}
										}
									}

									ob_start();
									do_action( 'qsm_question_form_fields', $quiz_id );
									$extra_question_fields = ob_get_clean();
									if ( '' !== trim( $extra_question_fields ) ) {
										echo '<h4 class="qsm-ui-qe-adv-group">' . esc_html__( 'More options', 'quiz-master-next' ) . '</h4>';
										echo '<div class="qsm-ui-qe-adv-more">' . $extra_question_fields . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- printed by add-ons, unchanged.
									}
									?>
								</div>
							</div>
							<?php // Side groups keep their ids: the guided tour (qsm-admin-tour.js) points at #submitdiv, #categorydiv and #featureImagediv. ?>
							<div class="qsm-ui-qe-side postbox-container">
								<div class="qsm-ui-qe-groups">
									<div class="qsm-ui-qe-group qsm-ui-qe-config">
										<div class="submitbox" id="submitpost">
											<div id="minor-publishing">
												<div class="qsm-row qsm-ui-qe-field">
													<div class="qsm-ui-label-line">
														<label class="qsm-ui-field-label" for="question_type"><?php esc_html_e( 'Question Type', 'quiz-master-next' ); ?></label>
														<?php
														echo qsm_question_option_ui_doc_icon( qsm_get_plugin_link( 'docs/about-quiz-survey-master/question-types/', 'quiz_editor', 'question_type', 'quizsurvey-question-type_doc' ), __( 'How the user answers: choose one or many, type text, pick a date, upload a file, and more.', 'quiz-master-next' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in qsm_question_option_ui_doc_icon().
														?>
													</div>
													<select name="question_type" id="question_type" class="qsm-ui-select">
															<?php
															foreach ( $question_types_categorized as $category_name => $category_items ) {
																?>
																	<optgroup label="<?php echo esc_attr( $category_name ); ?>">
																	<?php
																	foreach ( $category_items as $type ) {
																		if ( isset( $type['disabled'] ) && true === $type['disabled'] ) {
																			echo '<option disabled value="' . esc_attr( $type['slug'] ) . '">' . esc_html( $type['name'] ) . '</option>';
																		} else {
																			echo '<option value="' . esc_attr( $type['slug'] ) . '">' . esc_html( $type['name'] ) . '</option>';
																		}
																	}
																	?>
																	</optgroup>
																<?php
															}
															?>
														</select>
														<p class="hidden" id="question_type_info"></p>
													</div>
													<?php
													$required_option = null;
													foreach ( $simple_question_option as $qo_key => $single_option ) {
														if ( qsm_is_core_question_option( $qo_key, $single_option, $core_simple_question_option ) ) {
															// Core's Required switch goes under Question settings, next to Publish.
															if ( 'required' === $qo_key ) {
																$required_option = $single_option;
																continue;
															}
															qsm_display_question_option_ui( $qo_key, $single_option );
														} elseif ( isset( $single_option['type'] ) && 'single_checkbox' === $single_option['type'] ) {
															// An add-on's on/off option (e.g. QSM Ultimate's User Response Mode) gets the same switch as
															// Publish and Required. Same row id, show/hide classes, name, id and value, so add-on scripts still find it.
															qsm_display_question_option_ui( $qo_key, $single_option );
														} else {
															qsm_display_question_option( $qo_key, $single_option );
														}
													}
													?>
															</div>
														</div>
													</div>
									<div id="submitdiv" class="qsm-ui-qe-group qsm-ui-qe-settings">
										<?php if ( $is_bank ) : ?>
											<?php // The Question Bank shows the status read-only; qsm-admin-questions.js writes Published or Draft here. ?>
											<p class="qsm-ui-qe-status"><span class="qsm-ui-field-label"><?php esc_html_e( 'Status', 'quiz-master-next' ); ?></span> <span id="qsm-question-status-text" class="qsm-ui-badge no-dot"><?php esc_html_e( 'Draft', 'quiz-master-next' ); ?></span></p>
										<?php else : ?>
										<?php // The title stays the same; qsm-admin.js used to swap it between Published and Draft. ?>
											<label class="qsm-ui-switch-line ui-sortable-handle">
												<input class="qsm-ui-switch" type="checkbox" name="question_status" id="qsm-question-status" value="1">
												<span class="qsm-ui-switch-copy"><strong><?php esc_html_e( 'Publish question', 'quiz-master-next' ); ?></strong><span><?php esc_html_e( 'Unpublished questions are skipped.', 'quiz-master-next' ); ?></span></span>
											</label>
										<?php endif; ?>
										<span id="qsm-question-id"></span>
										<?php
										if ( $required_option ) {
											qsm_display_question_option_ui( 'required', $required_option );
										}
										?>
									</div>
									<?php // Save and Cancel sit in the side column, above Category. Same ids as before (qsm-admin.js and the guided tour use #save-popup-button and #delete-action .deletion). ?>
									<div id="qsm-question-publishing-action" class="qsm-ui-qe-group qsm-ui-qe-actions">
										<div id="publishing-action" class="qsm-ui-row">
											<span class="spinner" id="save-edit-question-spinner" style="float: none;"></span>
											<button id="save-popup-button" class="qsm-ui-btn qsm-ui-btn-primary"><?php esc_html_e( 'Save Question', 'quiz-master-next' ); ?></button>
										</div>
										<div id="delete-action">
											<a class="submitdelete deletion qsm-ui-btn" href="javascript:void(0)" data-micromodal-close aria-label="<?php esc_attr_e( 'Close the question editor', 'quiz-master-next' ); ?>"><?php esc_html_e( 'Cancel', 'quiz-master-next' ); ?></a>
										</div>
									</div>
													<div id="categorydiv" class="qsm-ui-qe-group">
														<div class="qsm-ui-label-line">
															<span class="qsm-ui-field-label"><?php esc_html_e( 'Category', 'quiz-master-next' ); ?></span>
											<?php echo qsm_question_option_ui_doc_icon( qsm_get_plugin_link( $doc_questions, 'quiz_editor', 'category', 'quizsurvey-category_doc' ), __( 'Group questions by topic, e.g. to score by category or show category results.', 'quiz-master-next' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in qsm_question_option_ui_doc_icon(). ?>
										</div>
										<div class="inside">
											<?php
											$enabled_multiple_category = get_option( 'qsm_multiple_category_enabled' );
											if ( $enabled_multiple_category && 'cancelled' !== $enabled_multiple_category ) {
												$category_question_option = array(
													'categories' => array(
														'label'      => '',
														'type'       => 'multi_category',
														'priority'   => '5',
														'default'    => '',
													),
												);
											} else {
												$category_question_option = array(
													'categories' => array(
														'label'              => '',
														'type'               => 'category',
														'priority'           => '5',
														'default'            => '',
														'documentation_link' => qsm_get_plugin_link( $doc_questions, 'quiz_editor', 'category', 'quizsurvey-category_doc' ),
													),
												);
											}
											$core_category_question_option = $category_question_option;
											$category_question_option      = apply_filters( 'qsm_question_category_option', $category_question_option );
											$keys                          = array_column( $category_question_option, 'priority' );
											array_multisort( $keys, SORT_ASC, $category_question_option );
											foreach ( $category_question_option as $qo_key => $single_cat_option ) {
												// Core's multiple-category picker, unchanged by add-ons: the kit category tree (F-25).
												if ( 'categories' === $qo_key && 'multi_category' === $single_cat_option['type'] && qsm_is_core_question_option( $qo_key, $single_cat_option, $core_category_question_option ) ) {
													qsm_display_question_category_tree_ui();
												} else {
													qsm_display_question_option( $qo_key, $single_cat_option );
												}
											}
											?>
										</div>
									</div>
									<div id="featureImagediv" class="qsm-ui-qe-group">
										<span class="qsm-ui-field-label"><?php esc_html_e( 'Featured image', 'quiz-master-next' ); ?></span>
										<div class="inside">
											<?php
											// Keep the sibling order: qsm-admin.js finds the remove link and hidden fields with next().
											echo '<a href="javascript:void(0)" class="qsm-feature-image-upl qsm-ui-btn qsm-ui-btn-sm">' . QSM_Admin_UI::icon( 'image', 'qsm-ui-icon-sm' ) . esc_html__( 'Upload Image', 'quiz-master-next' ) . '</a>
                                            <a href="javascript:void(0)" class="qsm-feature-image-rmv qsm-ui-btn qsm-ui-btn-link is-danger" style="display:none">' . esc_html__( 'Remove Image', 'quiz-master-next' ) . '</a>'
											. '<input type="hidden" name="qsm-feature-image-id" class="qsm-feature-image-id" value="">'
											. '<input type="hidden" name="qsm-feature-image-src" class="qsm-feature-image-src" value="">';
											?>
										</div>
									</div>
									<?php do_action( 'qsm_question_form_fields_side', $quiz_id ); ?>
												</div>
											</div>
										</div>
									</div>
									</main>
			</dialog>
		</div>
	</div>
	<?php
}

/**
 * Prints the Add New Category popup (#modal-9), shared by the Questions tab and the Question Bank page.
 *
 * @since 11.2.9
 */
function qsm_render_new_category_popup() {
	?>
	<?php // Kit look on the same micromodal popup: ids and the handlers in qsm-admin.js are unchanged. ?>
	<div class="qsm-popup qsm-popup-slide qsm-standard-popup qsm-ui-popup" id="modal-9" aria-hidden="true">
		<div class="qsm-popup__overlay" tabindex="-1" data-micromodal-close="">
			<dialog open class="qsm-popup__container qsm-ui" aria-modal="true" aria-labelledby="modal-9-title">
				<header class="qsm-popup__header qsm-ui-text">
					<h2 class="qsm-popup__title" id="modal-9-title"><?php esc_html_e( 'Add New Category', 'quiz-master-next' ); ?></h2>
					<a class="qsm-popup__close" href="javascript:void(0)" aria-label="<?php esc_attr_e( 'Close', 'quiz-master-next' ); ?>" data-micromodal-close=""></a>
				</header>
				<main class="qsm-popup__content qsm-ui-text qsm-ui-popup-fields" id="modal-9-content">
						<div>
							<label class="qsm-ui-field-label" for="new-category-name"><?php esc_html_e( 'Category Name', 'quiz-master-next' ); ?></label>
							<input type="text" class="qsm-ui-input" id="new-category-name" />
						</div>
						<div>
							<label class="qsm-ui-field-label" for="qsm-parent-category"><?php esc_html_e( 'Parent Category', 'quiz-master-next' ); ?></label>
								<?php
								wp_dropdown_categories(
									array(
										'taxonomy'         => 'qsm_category',
										'descendants_and_self' => 0,
										'selected_cats'    => true,
										'echo'             => true,
										'id'               => 'qsm-parent-category',
										'hide_empty'       => false,
										'hirerichal'       => 1,
										'show_option_none' => 'None',
										'option_none_value' => -1,
										'orderby'          => 'name',
										'class'            => 'qsm-ui-select',
									)
								);
								?>
						</div>
					<output class="info qsm-ui-popup-info"></output>
				</main>
				<footer class="qsm-popup__footer">
					<button type="button" class="qsm-ui-btn qsm-ui-foot-left" data-micromodal-close=""><?php esc_html_e( 'Cancel', 'quiz-master-next' ); ?></button>
					<button type="button" id="save-multi-category-button" class="qsm-ui-btn qsm-ui-btn-primary"><?php esc_html_e( 'Save', 'quiz-master-next' ); ?></button>
				</footer>
			</dialog>
		</div>
	</div>
	<?php
}
