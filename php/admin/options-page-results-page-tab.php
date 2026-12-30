<?php
/**
 * Creates the results page tab when editing quizzes.
 *
 * @package QSM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds the Results Page tab to the Quiz Settings page.
 *
 * @since 6.1.0
 */
function qsm_options_results_tab() {
	global $mlwQuizMasterNext;
	$mlwQuizMasterNext->pluginHelper->register_quiz_settings_tabs( __( 'Results Pages', 'quiz-master-next' ), 'qsm_options_results_tab_content', 'results-pages' );
}
add_action( 'init', 'qsm_options_results_tab', 5 );

/**
 * Adds the Results page content to the Results tab.
 *
 * @since 6.1.0
 */
function qsm_options_results_tab_content() {
	global $wpdb;
	global $mlwQuizMasterNext;
	$quiz_id = isset( $_GET['quiz_id'] ) ? intval( $_GET['quiz_id'] ) : '';
	$user_id = get_current_user_id();
	$template_from_script = qsm_get_parsing_script_data( 'templates.json' );
	$template_from_script = apply_filters( 'qsm_result_templates_list_before', $template_from_script, $quiz_id );
	$table_name = $wpdb->prefix . 'mlw_quiz_output_templates';
	$temlpate_sql = "SELECT * FROM {$table_name} WHERE template_type='result'";
	$my_result_templates = $wpdb->get_results($temlpate_sql);

	$qsm_dependency_list = qsm_get_dependency_plugin_list();

	// Get default result template from global settings
	$default_templates = (array) get_option( 'qsm-quiz-default-template' );
	$default_result_template = isset( $default_templates['default_result_template'] ) ? $default_templates['default_result_template'] : __( 'Thanks for submitting your response! Here are your quiz results. <br>%QUESTIONS_ANSWERS%', 'quiz-master-next' );

	$js_data = array(
		'quizID'                  => $quiz_id,
		'nonce'                   => wp_create_nonce( 'wp_rest' ),
		'rest_user_nonce'         => wp_create_nonce( 'wp_rest_nonce_' . $quiz_id . '_' . $user_id ),
		'my_tmpl_data'            => $my_result_templates,
		'script_tmpl'             => $template_from_script,
		'add_tmpl_nonce'          => wp_create_nonce( 'qsm_add_template' ),
		'remove_tmpl_nonce'       => wp_create_nonce( 'qsm_remove_template' ),
		'dependency'              => $qsm_dependency_list,
		'required_addons'         => __('Required Add-ons', 'quiz-master-next'),
		'used_addons'             => __('Addons :', 'quiz-master-next'),
		'default_result_template' => $default_result_template,
	);
	wp_localize_script( 'qsm_admin_js', 'qsmResultsObject', $js_data );
	do_action( 'qsm_options_results_tab_content_before' );
	?>
<div class="qsm-ui qsm-ui-text qsm-ui-cp-tab qsm-ui-results-tab">
<!-- Results Page Section -->
<section class="qsm-quiz-result-tab qsm-ui-rs">
	<div class="qsm-tab-description qsm-ui-cp-intro">
		<h2 class="qsm-tab-description-headline qsm-ui-h3 qsm-ui-cp-intro-title">
			<?php esc_html_e( 'Define what users see after completing the quiz.', 'quiz-master-next' ); ?>
		</h2>
		<p class="qsm-tab-description-subheadline qsm-ui-cp-intro-text">
			<?php esc_html_e( 'Show different result pages or redirect users based on their answers, scores, or conditions.', 'quiz-master-next' ); ?>
		</p>
	</div>
	<div id="results-pages" class="qsm-ui-cp-list">
		<div style="margin-bottom: 30px;margin-top: 35px;" class="qsm-spinner-loader"></div>
	</div>
	<button type="button" class="add-new-page qsm-ui-add-dashed qsm-ui-cp-add"><?php echo QSM_Admin_UI::icon( 'plus', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><?php esc_html_e( 'Add New Results Page', 'quiz-master-next' ); ?></button>
	<div class="option-page-result-page-tab-footer qsm-ui-cp-savebar">
		<div id="footer-bar-notice" class="footer-bar-notice"></div>
		<div class="result-tab-footer-buttons qsm-ui-cp-savebar-buttons">
			<?php
			echo QSM_Admin_UI::button( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the kit helper escapes its parts.
				__( 'Insert Template Variables', 'quiz-master-next' ),
				array(
					'href'  => 'javascript:void(0)',
					'class' => 'qsm-show-all-variable-text',
				)
			);
			echo QSM_Admin_UI::button( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the kit helper escapes its parts.
				__( 'Save Results Pages', 'quiz-master-next' ),
				array(
					'variant' => 'primary',
					'class'   => 'save-pages',
				)
			);
			?>
		</div>
	</div>
</section>
<!-- Templates -->
<?php add_action( 'admin_footer', 'qsm_options_results_tab_template' ); ?>
<?php
	// Template variables popup and delete confirm (shared with the Emails tab), inside the kit wrapper.
	$variable_list                             = qsm_text_template_variable_list();
	$variable_list['Core']['%POLL_RESULTS_X%'] = __( 'X = Question ID Note: only supported for multiple choice answers', 'quiz-master-next' );
	$variable_list['Core']['%RESULT_ID%']      = __( 'Show result id', 'quiz-master-next' );
	$variable_list                             = qsm_extra_template_and_leaderboard( $variable_list );
	if ( ! class_exists( 'QSM_Analysis' ) ) {
		$variable_list['Analysis'] = array(
			'%QSM_PIECHART_RESULT_X%'    => __( 'X: Question ID, Display the answers piechart.', 'quiz-master-next' ),
			'%QSM_BARCHART_RESULT_X%'    => __( 'X: Question ID, Display the answers barchart.', 'quiz-master-next' ),
			'%CATEGORY_POINTS_PIECHART%' => __( 'Display the point based category piechart.', 'quiz-master-next' ),
			'%CATEGORY_POINTS_BARCHART%' => __( 'Display the point based category barchart.', 'quiz-master-next' ),
		);
	}
	if ( ! class_exists( 'QSM_Advanced_Assessment' ) ) {
		$template_array = array(
			'%ANSWER_LABEL_POINTS%'       => __( 'The amount of points of all labels earned.', 'quiz-master-next' ),
			'%ANSWER_LABEL_POINTS_X%'     => __( 'X: Answer label slug - The amount of points a specific label earned.', 'quiz-master-next' ),
			'%ANSWER_LABEL_COUNTS%'       => __( 'The amount of counts of all labels earned.', 'quiz-master-next' ),
			'%ANSWER_LABEL_COUNTS_X%'     => __( 'X: Answer label slug - The amount of counts a specific label earned.', 'quiz-master-next' ),
			'%ANSWER_LABEL_PERCENTAGE%'   => __( 'The amount of percentage of all labels earned.', 'quiz-master-next' ),
			'%ANSWER_LABEL_PERCENTAGE_X%' => __( 'X: Answer label slug - The amount of percentage a specific label earned.', 'quiz-master-next' ),
			'%MOST_SELECTED_LABEL%'       => __( 'Shows the most frequently chosen label(s).', 'quiz-master-next' ),
			'%HIGHEST_SCORING_LABEL%'     => __( 'Shows the label(s) with highest points earned.', 'quiz-master-next' ),
			'%LOWEST_SCORING_LABEL%'      => __( 'Shows the label(s) with lowest points earned.', 'quiz-master-next' ),
			'%LEAST_SELECTED_LABEL%'      => __( 'Shows the label(s) least frequently chosen.', 'quiz-master-next' ),
		);
		if ( ! empty( $_GET['tab'] ) && 'results-pages' === $_GET['tab'] ) {
			$template_array['%ANSWER_LABEL_POINTS_PIE_CHART%'] = __( 'Display piechart based on points.', 'quiz-master-next' );
			$template_array['%ANSWER_LABEL_COUNTS_PIE_CHART%'] = __( 'Display piechart based on counts.', 'quiz-master-next' );
		}
		$variable_list['Advanced Assessment'] = $template_array;
	}
	if ( ! class_exists( 'QSM_Exporting' ) ) {
		$variable_list['Export Results'] = array(
			'%PDF_BUTTON%' => __( 'Displays download button on the results page.', 'quiz-master-next' ),
		);
	}
	if ( ! class_exists( 'QSM_AdvancedTimer' ) ) {
		$variable_list['Advance Timer'] = array(
			'%TIME_PER_PAGE%'   => __( 'Display time taken by user per page.', 'quiz-master-next' ),
			'%TIME_PER_PAGE_X%' => __( 'X: Page name, Display time taken by user.', 'quiz-master-next' ),
		);
	}
	//filter to add or remove variables from variable list for pdf tab
	$variable_list = apply_filters( 'qsm_text_variable_list_result', $variable_list );
	$pro           = array();
	if ( ! class_exists( 'QSM_Extra_Variables' ) ) {
		$pro['Extra Template Variables'] = qsm_get_plugin_link( 'extra-template-variables' );
	}
	if ( ! class_exists( 'Mlw_Qmn_Al_Widget' ) ) {
		$pro['Advanced Leaderboard'] = qsm_get_plugin_link( 'downloads/advanced-leaderboard/' );
	}
	if ( ! class_exists( 'QSM_Exporting' ) ) {
		$pro['Export Results'] = qsm_get_plugin_link( 'downloads/export-results/' );
	}
	if ( ! class_exists( 'QSM_Analysis' ) ) {
		$pro['Analysis'] = qsm_get_plugin_link( 'downloads/results-analysis/' );
	}
	if ( ! class_exists( 'QSM_Advanced_Assessment' ) ) {
		$pro['Advanced Assessment'] = qsm_get_plugin_link( 'downloads/advanced-assessment/' );
	}
	if ( ! class_exists( 'QSM_AdvancedTimer' ) ) {
		$pro['Advance Timer'] = qsm_get_plugin_link( 'downloads/advanced-timer/' );
	}
	qsm_admin_ui_template_variables_popup(
		$variable_list,
		$pro,
		__( 'Use these dynamic variables to customize your quiz or survey. Just copy and paste one or more variables into the content templates and these will be replaced by actual values when user takes a quiz.', 'quiz-master-next' ),
		__( 'Always use uppercase while using these variables.', 'quiz-master-next' )
	);
	qsm_admin_ui_conditional_confirm_popup();
	// Template library popup in the kit look (same popup as the Emails tab and Global Settings > Default Templates).
	qsm_result_and_email_popups_for_templates( $template_from_script, $my_result_templates, 'result', true );
	?>
</div>
<?php
}
/**
 * Adds the Results page templates to the Results tab.
 *
 * @since 7.3.5
 */
function qsm_options_results_tab_template(){
	global $wpdb;
	$quiz_id = isset( $_GET['quiz_id'] ) ? intval( $_GET['quiz_id'] ) : '';
	$categories = array();
	$enabled    = get_option( 'qsm_multiple_category_enabled' );
	if ( $enabled && 'cancelled' !== $enabled ) {
		$query = $wpdb->prepare( "SELECT name, term_id FROM {$wpdb->prefix}terms WHERE term_id IN ( SELECT DISTINCT term_id FROM {$wpdb->prefix}mlw_question_terms WHERE quiz_id = %d ) ORDER BY name ASC", $quiz_id );
	} else {
		$query = $wpdb->prepare( "SELECT DISTINCT category FROM {$wpdb->prefix}mlw_questions WHERE category <> '' AND quiz_id = %d", $quiz_id );
	}
	$categories = $wpdb->get_results( $query, ARRAY_N );
	qsm_webhooks_popup_window_section();
	?>
	<script type="text/template" id="tmpl-results-page">
		<div class="results-page qsm-ui-card qsm-ui-cp-card qsm-ui-rs-card">
				<header class="results-page-header qsm-ui-cp-head">
					<div class="qsm-ui-cp-title">
						<span class="qsm-ui-cp-num" aria-hidden="true">{{data.id}}</span>
						<strong class="qsm-ui-cp-name"><?php esc_html_e( 'Result Page ', 'quiz-master-next' ); ?> {{data.id}}</strong>
					</div>
					<div class="qsm-template-btn-group qsm-ui-cp-actions">
						<div class="qsm-actions-link-box qsm-ui-cp-action-box">
							<?php do_action( 'qsm_add_action_links_before' ); ?>
							<a href="javascript:void(0)" role="button" class="qsm-settings-box-result-button qsm-ui-btn qsm-ui-btn-icon" title="<?php esc_attr_e( 'Quick Settings', 'quiz-master-next' ); ?>" aria-label="<?php esc_attr_e( 'Quick Settings', 'quiz-master-next' ); ?>">
								<?php echo QSM_Admin_UI::icon( 'settings' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?>
							</a>
							<a href="javascript:void(0)" role="button" class="qsm-duplicate-result-page-button qsm-ui-btn qsm-ui-btn-icon" title="<?php esc_attr_e( 'Duplicate Page', 'quiz-master-next' ); ?>" aria-label="<?php esc_attr_e( 'Duplicate Page', 'quiz-master-next' ); ?>">
								<?php echo QSM_Admin_UI::icon( 'dup' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?>
							</a>
							<div data-template-type="result" class="qsm-insert-page-template-anchor qsm-ui-cp-save-tmpl">
								<button type="button" class="qsm-ui-btn qsm-ui-btn-icon qsm-ui-tmpl-save" title="<?php esc_attr_e( 'Save as Template', 'quiz-master-next' ); ?>" aria-label="<?php esc_attr_e( 'Save as Template', 'quiz-master-next' ); ?>">
									<?php echo QSM_Admin_UI::icon( 'download' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?>
								</button>
								<fieldset class="qsm-insert-template-wrap qsm-ui-tmpl-pop" aria-labelledby="qsm-ui-tmpl-pop-title-result-{{data.id}}">
									<div class="qsm-ui-tmpl-pop-head">
										<p class="qsm-ui-tmpl-pop-title" id="qsm-ui-tmpl-pop-title-result-{{data.id}}"><?php esc_html_e( 'Save as template', 'quiz-master-next' ); ?></p>
										<p class="qsm-ui-tmpl-pop-sub"><?php esc_html_e( 'Keep this content in My Templates to reuse it later.', 'quiz-master-next' ); ?></p>
									</div>
									<div class="qsm-ui-tmpl-pop-body">
										<div class="qsm-insert-template-options qsm-ui-segmented qsm-ui-tmpl-pop-opts">
											<label>
												<input type="radio" name="qsm-template-action" value="new" class="qsm-insert-template-action" checked="checked">
												<span><?php echo QSM_Admin_UI::icon( 'plus', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><?php esc_html_e( 'New template', 'quiz-master-next' ); ?></span>
											</label>
											<label>
												<input type="radio" name="qsm-template-action" value="replace" class="qsm-insert-template-action">
												<span><?php echo QSM_Admin_UI::icon( 'copy', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><?php esc_html_e( 'Replace existing', 'quiz-master-next' ); ?></span>
											</label>
										</div>
										<div class="qsm-insert-template-container qsm-ui-tmpl-pop-row">
											<div class="qsm-insert-template-left qsm-ui-tmpl-pop-field">
												<label class="qsm-ui-field-label qsm-ui-tmpl-pop-label" for="qsm-insert-page-template-title-{{data.id}}" data-new="<?php esc_attr_e( 'Template name', 'quiz-master-next' ); ?>" data-replace="<?php esc_attr_e( 'Template to replace', 'quiz-master-next' ); ?>"><?php esc_html_e( 'Template name', 'quiz-master-next' ); ?></label>
												<input placeholder="<?php esc_attr_e( 'Type Template name here ', 'quiz-master-next' ); ?>" type="text" id="qsm-insert-page-template-title-{{data.id}}" class="qsm-insert-page-template-title qsm-ui-input">
												<div style="display: none;" class="qsm-to-replace-page-template-wrap">
													<select class="qsm-to-replace-page-template qsm-ui-tmpl-pop-select" aria-labelledby="qsm-ui-tmpl-pop-title-result-{{data.id}}"></select>
												</div>
												<p class="qsm-insert-template-response qsm-ui-tmpl-pop-msg" aria-live="polite"></p>
											</div>
										</div>
									</div>
									<div class="qsm-insert-template-right qsm-ui-tmpl-pop-foot">
										<button type="button" class="qsm-ui-btn qsm-ui-btn-sm qsm-ui-btn-quiet qsm-ui-tmpl-pop-cancel"><?php esc_html_e( 'Cancel', 'quiz-master-next' ); ?></button>
										<button type="button" data-id="{{data.id}}" class="qsm-save-page-template-button qsm-ui-btn qsm-ui-btn-sm qsm-ui-btn-primary"><?php esc_html_e( 'Save', 'quiz-master-next' ); ?></button>
									</div>
								</fieldset>
							</div>
							<a href="javascript:void(0)" role="button" class="qsm-more-settings-box-result-button qsm-ui-btn qsm-ui-btn-icon" title="<?php esc_attr_e( 'More Options', 'quiz-master-next' ); ?>" aria-label="<?php esc_attr_e( 'More Options', 'quiz-master-next' ); ?>">
								<?php echo QSM_Admin_UI::icon( 'more' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?>
							</a>
						</div> <!-- Closing qsm-actions-link-box -->
						<div class="qsm-actions-link-box qsm-toggle-action-wrapper qsm-ui-cp-action-box">
							<a href="javascript:void(0)" role="button" class="qsm-toggle-result-page-button qsm-ui-btn qsm-ui-btn-icon qsm-ui-cp-toggle" aria-expanded="true" title="<?php esc_attr_e( 'Collapse', 'quiz-master-next' ); ?>" aria-label="<?php esc_attr_e( 'Collapse', 'quiz-master-next' ); ?>">
								<?php echo QSM_Admin_UI::icon( 'chev' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?>
							</a>
						</div>
						<div class="qsm-more-settings-box-details qsm-ui-cp-pop qsm-ui-cp-menu">
							<?php do_action( 'qsm_result_page_more_settings_box_before' ); ?>
							<a href="javascript:void(0)" data-type="result" class="qsm-view-templates-list qsm-ui-cp-menu-item" title="<?php esc_attr_e( 'Change Template', 'quiz-master-next' ); ?>" >
								<?php echo QSM_Admin_UI::icon( 'shuffle', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?>
								<span><?php esc_html_e( 'Change Template', 'quiz-master-next' ); ?></span>
							</a>
							<a href="javascript:void(0)" class="qsm-delete-result-button qsm-ui-cp-menu-item is-danger" title="<?php esc_attr_e( 'Delete Page', 'quiz-master-next' ); ?>" >
								<?php echo QSM_Admin_UI::icon( 'trash', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><span><?php esc_html_e( 'Delete Page ', 'quiz-master-next' ); ?></span>
							</a>
							<?php do_action( 'qsm_result_page_more_settings_box_after' ); ?>
						</div>
						<div class="qsm-settings-box-details qsm-ui-cp-pop">
							<?php do_action( 'qsm_result_page_settings_box_before' ); ?>
							<label class="qsm-template-mark-as-default qsm-ui-cp-default-line">
								<input type="checkbox" name="qsm_mark_as_default" value="{{data.id}}" <# if( undefined != data.default_mark && data.default_mark == data.id ) { #> checked <# } #> class="qsm-mark-as-default qsm-ui-switch qsm-ui-switch-sm"/>
								<span><?php esc_html_e( 'Mark as default', 'quiz-master-next' ); ?></span>
							</label>
							<?php do_action( 'qsm_result_page_settings_box_after' ); ?>
						</div> <!-- Closing qsm-settings-box-details -->
					</div> <!-- Closing qsm-template-btn-group -->
				</header>
				<main class="results-page-content qsm-ui-cp-body">
					<div class="results-page-when qsm-ui-cp-when">
						<div class="results-page-content-header qsm-ui-cp-section-head">
							<h4 class="qsm-ui-cp-section-title"><?php esc_html_e( 'When..', 'quiz-master-next' ); ?></h4>
							<p class="qsm-ui-cp-section-desc"><?php esc_html_e( 'Following conditions are met', 'quiz-master-next' ); ?></p>
						</div>
						<div class="results-page-when-conditions qsm-ui-cp-conds">
							<!-- Conditions go here. Review template below. -->
						</div>
						<a class="qsm-new-condition qsm-block-btn qsm-ui-btn qsm-ui-btn-sm qsm-ui-btn-quiet qsm-ui-cp-add-cond" href="javascript:void(0);" role="button"><?php echo QSM_Admin_UI::icon( 'plus', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><?php esc_html_e( ' Add Condition', 'quiz-master-next' ); ?></a>
						<?php do_action( 'qsm_result_page_condition_after',  $quiz_id, $categories ); ?>
					</div>
					<div class="results-page-show qsm-ui-cp-then" data-result-page="{{ data.id }}">
						<div class="results-page-content-header qsm-ui-cp-section-head">
							<h4 class="qsm-ui-cp-section-title"><?php esc_html_e( '..Then', 'quiz-master-next' ); ?></h4>
						</div>
						<?php do_action( 'qsm_result_page_view_options_before',  $quiz_id, $categories ); ?>
						<div class="qsm-edit-result-view-options qsm-ui-segmented qsm-ui-rs-view" role="radiogroup" aria-label="<?php esc_attr_e( 'After the quiz', 'quiz-master-next' ); ?>">
							<label class="qsm-edit-result-input-option qsm-ui-rs-view-option" for="qsm-then-show-result-{{ data.id }}">
								<input type="radio" name="qsm_then_show_result_option_{{ data.id }}" id="qsm-then-show-result-{{ data.id }}" class="qsm-then-show-result" value="1" checked>
								<span><?php echo QSM_Admin_UI::icon( 'file', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><?php esc_html_e( 'Show following page', 'quiz-master-next' ); ?></span>
							</label>
							<label class="qsm-edit-result-input-option qsm-ui-rs-view-option" for="qsm-then-redirect-to-url-{{ data.id }}">
								<input type="radio" name="qsm_then_show_result_option_{{ data.id }}" id="qsm-then-redirect-to-url-{{ data.id }}" class="qsm-then-redirect-to-url" value="2">
								<span><?php echo QSM_Admin_UI::icon( 'link', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><?php esc_html_e( 'Redirect URL', 'quiz-master-next' ); ?></span>
							</label>
						</div>
						<div class="qsm-result-page-then-box-styles-wrap qsm-ui-cp-then-wrap">
							<div class="qsm-result-page-template-options qsm-result-page-then-box-styles qsm-ui-cp-start" >
								<div class="qsm-result-page-template-buttons qsm-ui-cp-start-buttons">
									<button type="button" class="qsm-ui-cp-start-choice qsm-start-with-template is-primary"><span class="qsm-ui-cp-start-icon"><?php echo QSM_Admin_UI::icon( 'palette' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></span><span class="qsm-ui-cp-start-label"><strong><?php esc_html_e( 'Start With a Template', 'quiz-master-next' ); ?></strong><span><?php esc_html_e( 'Pick a ready-made design from the template library.', 'quiz-master-next' ); ?></span></span></button>
									<button type="button" class="qsm-ui-cp-start-choice qsm-start-with-canvas"><span class="qsm-ui-cp-start-icon"><?php echo QSM_Admin_UI::icon( 'edit' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></span><span class="qsm-ui-cp-start-label"><strong><?php esc_html_e( 'Default Template', 'quiz-master-next' ); ?></strong><span><?php esc_html_e( 'Start from the standard layout and edit it.', 'quiz-master-next' ); ?></span></span></button>
								</div>
								<div class="qsm-result-page-template-learn-more qsm-ui-cp-start-more">
									<p><a href="<?php echo esc_url( qsm_get_plugin_link('docs/advanced-topics/template-library', 'quiz-options-result-page') );?>" target="_blank" rel="noopener"><?php esc_html_e( "Learn More About Templates", 'quiz-master-next' ); ?></a></p>
								</div>
							</div>
							<div class="qsm-result-page-editor-options qsm-result-page-then-box-styles qsm-ui-cp-section qsm-ui-cp-editor-box">
								<label class="qsm-ui-field-label" for="results-page-{{ data.id }}"><?php esc_html_e( 'Results Page Content', 'quiz-master-next' ); ?></label>
								<?php
									do_action( 'qsm_result_page_content_before',  $quiz_id, $categories );
									qsm_extra_shortcode_popup_window_button( $quiz_id, $categories );
								?>
								<div class="qsm-ui-editor qsm-ui-cp-editor">
								<textarea id="results-page-{{ data.id }}" class="results-page-template">
								{{{ data.page.replace(/%([^%]+)%|\[qsm[^\]]*\](.*?)\[\/qsm[^\]]*\]/gs, function(match, capturedValue) {
									let qsm_varaible_list = qsm_admin_messages.qsm_variables_name;
									for (let qsm_variable in qsm_varaible_list) {
										variable_name = qsm_varaible_list[qsm_variable];
										if( variable_name.includes('%%') ){
											var arrayValues = variable_name.split("%%");
											qsm_varaible_list = jQuery.merge(jQuery.merge([], arrayValues), qsm_varaible_list);
										}
										if( variable_name.includes('_X%') ){
											qsm_varaible_list[qsm_variable] = variable_name.slice(0, -2);
										}
									}
									if (/\[qsm[^\]]*\](.*?)\[\/qsm[^\]]*\]/gs.test(match)) {
										return match.replace(/\[qsm[^\]]*\](.*?)\[\/qsm[^\]]*\]/gs, function(innerMatch, content) {
											const openingTag = innerMatch.match(/\[qsm[^\]]*\]/)[0];
											const closingTag = innerMatch.match(/\[\/qsm[^\]]*\]/)[0];
											const processedContent = content.replace(/%([^%]+)%/g, function(varMatch, varName) {
												if (qsm_is_substring_in_array(varMatch, qsm_varaible_list)) {
													return '<qsmvariabletag>' + varName + '</qsmvariabletag>';
												}
												return varMatch; // Return unchanged if not a valid variable
											});
											return `<qsmextrashortcodetag>${openingTag}</qsmextrashortcodetag>${processedContent}<qsmextrashortcodetag>${closingTag}</qsmextrashortcodetag>`;
										});
									} else if (qsm_is_substring_in_array(match, qsm_varaible_list)) {
										return '<qsmvariabletag>' + capturedValue + '</qsmvariabletag>';
									} else {
										return match;
									}
								}) }}}
								</textarea>
								</div>
								<div class="qsm-result-page-content-buttons qsm-ui-cp-editor-foot">
									<button type="button" class="qsm-slashcommand-variables-button qsm-result-editor-custom-button qsm-ui-btn qsm-ui-btn-sm"><?php echo QSM_Admin_UI::icon( 'var', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><?php esc_html_e('Add Variables', 'quiz-master-next'); ?></button>
									<span class="qsm-insert-template-variable-text qsm-ui-cp-editor-hint"><?php esc_html_e( 'Or, Type', 'quiz-master-next' );?> <kbd>/</kbd> <?php esc_html_e( ' to insert template variables', 'quiz-master-next' ); ?></span>
								</div>
								<?php do_action( 'qsm_result_page_content_buttons_after',  $quiz_id, $categories ); ?>
							</div>
							<div class="qsm-result-page-redirect-options qsm-result-page-then-box-styles qsm-ui-cp-section qsm-ui-rs-redirect">
								<label class="qsm-result-redirect-text qsm-ui-field-label" for="qsm-ui-rs-redirect-{{ data.id }}"><?php esc_html_e( 'Redirecting the user by entering the URL below:', 'quiz-master-next' ); ?></label>
								<input type="text" id="qsm-ui-rs-redirect-{{ data.id }}" placeholder="<?php esc_attr_e( 'http://example.com/', 'quiz-master-next' ); ?>" class="results-page-redirect qsm-ui-input" value="<# if ( data.redirect && 'undefined' !==  data.redirect && 'false' !== data.redirect ) { #>{{ data.redirect }}<# } #>">
							</div>
							<div class="qsm-result-page-common-section qsm-result-page-then-box-styles qsm-ui-cp-section qsm-ui-cp-after">
								<?php do_action( 'qsm_result_page_before_redirect_input',  $quiz_id, $categories ); ?>
								<!-- NOTE: Previously redirect input displayed here -->
								<?php do_action( 'qsm_result_page_after',  $quiz_id, $categories );
									if ( ! class_exists('QSM_Webhooks') ) { ?>
										<div class="qsm-webhooks-pricing-popup qsm-webhooks-upgrade-button qsm-ui-rs-upsell">
											<div class="qsm-webhooks-upgrade-upper qsm-ui-rs-upsell-field">
												<label class="qsm-webhooks-label qsm-ui-field-label"><?php esc_html_e( 'Assign Webhook', 'quiz-master-next' ); ?></label>
												<select class="qsm-webhooks-select qsm-ui-select" disabled aria-disabled="true">
													<option><?php esc_html_e('Select Webhook', 'quiz-master-next'); ?></option>
												</select>
											</div>
											<a href="javascript:void(0)" class="qsm-webhooks-upgrade-link qsm-ui-btn qsm-ui-btn-sm qsm-ui-rs-upsell-btn">
												<?php echo QSM_Admin_UI::icon( 'lock', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><span class="qsm-webhooks-anchor-text"><?php esc_html_e( 'Upgrade', 'quiz-master-next' ); ?></span>
											</a>
										</div>
									<?php }
								?>
							</div>
						</div>
					</div>
				</main>
			</div>
		</script>

	<script type="text/template" id="tmpl-results-page-condition">
		<div class="results-page-condition qsm-ui-cp-cond">
			<div class="qsm-condition-collection-wrap qsm-ui-cp-cond-label">
				<p><span class="qsm-ui-cp-cond-join" data-if="<?php esc_attr_e( 'If', 'quiz-master-next' ); ?>" data-and="<?php esc_attr_e( 'And', 'quiz-master-next' ); ?>"></span><span class="qsm-ui-sr"><?php echo esc_html__( 'Condition ', 'quiz-master-next' ); ?> <span class="qsm-condition-collection-count"></span></span></p>
			</div>
			<div class="qsm-result-condition-mode qsm-result-condition-container qsm-ui-cp-cond-row qsm-ui-cp-cond-mode">
				<div class="results-page-condition-category-container qsm-result-condition-container-inner qsm-ui-cp-cond-field">
					<label class="qsm-result-condition-title"><?php esc_html_e( 'Select Mode', 'quiz-master-next' ); ?></label>
					<select class="results-page-condition-category qsm-ui-select qsm-ui-input-sm" aria-label="<?php esc_attr_e( 'Select Mode', 'quiz-master-next' ); ?>">
						<option value="quiz" <# if (data.category == 'quiz' || data.category == '') { #>selected<# } #>><?php esc_html_e( 'Quiz', 'quiz-master-next' ); ?></option>
						<?php if ( ! empty( $categories ) ) {
						?>
							<option value="category" <# if (data.category == 'category') { #>selected<# } #>><?php esc_html_e( 'Category', 'quiz-master-next' ); ?></option>
						<?php } else { ?>
							<option disabled value=""><?php esc_html_e( 'No Categories Available', 'quiz-master-next' ); ?></option>
						<?php }
						if ( ! class_exists( 'QSM_Advanced_Assessment' ) ) { ?>
							<option value="option-pro"><?php esc_html_e( 'Option (pro)', 'quiz-master-next' ); ?></option>
							<option value="label-pro"><?php esc_html_e( 'Label (pro)', 'quiz-master-next' ); ?></option>
						<?php }
						do_action( 'qsm_results_page_condition_category' ); ?>
					</select>
				</div>
				<div class="results-page-extra-condition-category-container qsm-result-condition-container-inner qsm-ui-cp-cond-field">
					<label class="qsm-result-condition-title"><?php esc_html_e( 'Select', 'quiz-master-next' ); ?> <span class="qsm-extra-condition-label"><?php esc_html_e( 'Category', 'quiz-master-next' ); ?></span></label>
					<select class="results-page-extra-condition-category qsm-ui-select qsm-ui-input-sm" aria-label="<?php esc_attr_e( 'Category', 'quiz-master-next' ); ?>">
						<?php if ( ! empty( $categories ) ) { ?>
							<?php qsm_condition_category_options( $categories ); ?>
						<?php } else { ?>
							<option class="qsm-condition-category" value="" disabled><?php esc_html_e( 'No Categories Available', 'quiz-master-next' ); ?></option>
						<?php } ?>
						<?php do_action( 'qsm_results_page_extra_condition_category' ); ?>
					</select>
				</div>
				<button type="button" class="delete-condition-button qsm-ui-btn qsm-ui-btn-icon is-danger qsm-ui-cp-cond-del" aria-label="<?php esc_attr_e( 'Remove condition', 'quiz-master-next' ); ?>" title="<?php esc_attr_e( 'Remove condition', 'quiz-master-next' ); ?>">
					<?php echo QSM_Admin_UI::icon( 'trash' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?>
				</button>
			</div>
			<div class="qsm-result-condition-container qsm-ui-cp-cond-row">
				<div class="results-page-condition-criteria-container qsm-result-condition-container-inner qsm-ui-cp-cond-field">
					<label class="qsm-result-condition-title"><?php esc_html_e( 'Calculation Type', 'quiz-master-next' ); ?></label>
					<select class="results-page-condition-criteria qsm-ui-select qsm-ui-input-sm" aria-label="<?php esc_attr_e( 'Calculation Type', 'quiz-master-next' ); ?>">
						<option value="points" class="qsm-points-criteria" <# if (data.criteria == 'points' || data.category == 'points') { #>selected<# } #>><?php esc_html_e( 'Total points', 'quiz-master-next' ); ?></option>
						<option value="score" class="qsm-score-criteria" <# if (data.criteria == 'score' || data.category == 'score') { #>selected<# } #>><?php esc_html_e( 'Correct percentage', 'quiz-master-next' ); ?></option>
						<?php do_action( 'qsm_results_page_condition_criteria' ); ?>
					</select>
				</div>
				<?php do_action( 'qsm_results_page_extra_condition_fields' ); ?>
				<div class="results-page-condition-operator-container qsm-result-condition-container-inner qsm-ui-cp-cond-field">
					<label class="qsm-result-condition-title"><?php esc_html_e( 'Select Condition', 'quiz-master-next' ); ?></label>
					<select class="results-page-condition-operator qsm-ui-select qsm-ui-input-sm" aria-label="<?php esc_attr_e( 'Select Condition', 'quiz-master-next' ); ?>">
						<option class="default_operator" value="equal" <# if (data.operator == 'equal') { #>selected<# } #>><?php esc_html_e( 'is equal to', 'quiz-master-next' ); ?></option>
						<option class="default_operator" value="not-equal" <# if (data.operator == 'not-equal') { #>selected<# } #>><?php esc_html_e( 'is not equal to', 'quiz-master-next' ); ?></option>
						<option class="default_operator" value="greater-equal" <# if (data.operator == 'greater-equal') { #>selected<# } #>><?php esc_html_e( 'is greater than or equal to', 'quiz-master-next' ); ?></option>
						<option class="default_operator" value="greater" <# if (data.operator == 'greater') { #>selected<# } #>><?php esc_html_e( 'is greater than', 'quiz-master-next' ); ?></option>
						<option class="default_operator" value="less-equal" <# if (data.operator == 'less-equal') { #>selected<# } #>><?php esc_html_e( 'is less than or equal to', 'quiz-master-next' ); ?></option>
						<option class="default_operator" value="less" <# if (data.operator == 'less') { #>selected<# } #>><?php esc_html_e( 'is less than', 'quiz-master-next' ); ?></option>
						<?php do_action( 'qsm_results_page_condition_operator' ); ?>
					</select>
				</div>
				<div class="condition-default-value-container qsm-result-condition-container-inner qsm-ui-cp-cond-field">
					<label class="qsm-result-condition-title"><?php esc_html_e( 'Value', 'quiz-master-next' ); ?></label>
					<input type="text" class="results-page-condition-value condition-default-value qsm-ui-input qsm-ui-input-sm" value="{{ data.value }}" aria-label="<?php esc_attr_e( 'Value', 'quiz-master-next' ); ?>">
				</div>
				<?php do_action( 'qsm_results_page_condition_value' ); ?>
			</div>
		</div>
	</script>

<?php
qsm_result_and_email_row_templates();
} ?>