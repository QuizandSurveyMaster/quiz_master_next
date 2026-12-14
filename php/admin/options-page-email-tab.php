<?php
/**
 * Creates the emails page tab when editing quizzes.
 *
 * @package QSM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates the email tab in the Quiz Settings Page
 *
 * @return void
 * @since 6.1.0
 */
function qsm_settings_email_tab() {
	global $mlwQuizMasterNext;
	$mlwQuizMasterNext->pluginHelper->register_quiz_settings_tabs( __( 'Emails', 'quiz-master-next' ), 'qsm_options_emails_tab_content', 'emails' );
}
add_action( 'init', 'qsm_settings_email_tab', 5 );

/**
 * Creates the email content that is displayed on the email tab.
 *
 * @return void
 * @since 4.4.0
 */
function qsm_options_emails_tab_content() {
	global $mlwQuizMasterNext, $wpdb;
	$quiz_id = isset( $_GET['quiz_id'] ) ? intval( $_GET['quiz_id'] ) : 0;
	$user_id = get_current_user_id();
	$template_from_script = qsm_get_parsing_script_data( 'templates.json' );
	$template_from_script = apply_filters( 'qsm_email_templates_list_before', $template_from_script, $quiz_id );
	$table_name = $wpdb->prefix . 'mlw_quiz_output_templates';
	$temlpate_sql = "SELECT * FROM {$table_name} WHERE template_type='email'";
	$my_email_templates = $wpdb->get_results($temlpate_sql);
	$qsm_dependency_list = qsm_get_dependency_plugin_list();
	
	// Get default email template from global settings
	$default_templates = (array) get_option( 'qsm-quiz-default-template' );
	$default_email_template = isset( $default_templates['default_email_template'] ) ? htmlspecialchars_decode( $default_templates['default_email_template'], ENT_QUOTES ) : '%QUESTIONS_ANSWERS_EMAIL%';
	
	$js_data = array(
		'quizID'                 => $quiz_id,
		'nonce'                  => wp_create_nonce( 'wp_rest' ),
		'qsm_user_ve'            => get_user_meta( $user_id, 'rich_editing', true ),
		'rest_user_nonce'        => wp_create_nonce( 'wp_rest_nonce_' . $quiz_id . '_' . $user_id ),
		'my_tmpl_data'           => $my_email_templates,
		'script_tmpl'            => $template_from_script,
		'add_tmpl_nonce'         => wp_create_nonce( 'qsm_add_template' ),
		'remove_tmpl_nonce'      => wp_create_nonce( 'qsm_remove_template' ),
		'dependency'             => $qsm_dependency_list,
		'required_addons'        => __('Required Add-ons', 'quiz-master-next'),
		'used_addons'            => __('Addons :', 'quiz-master-next'),
		'default_email_template' => $default_email_template,
	);
	wp_localize_script( 'qsm_admin_js', 'qsmEmailsObject', $js_data );
	do_action( 'qsm_options_email_tab_content_before' );
	$quiz_options    = $mlwQuizMasterNext->pluginHelper->get_quiz_setting( 'quiz_options' );
	$emails_disabled = isset( $quiz_options['send_email'] ) && 1 != $quiz_options['send_email'];
	?>
<div class="qsm-ui qsm-ui-text qsm-ui-cp-tab qsm-ui-email-tab">
	<?php
	if ( $emails_disabled ) {
		echo QSM_Admin_UI::notice( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the kit helper escapes its parts.
			esc_html__( 'Emails are turned off. Please update ', 'quiz-master-next' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=mlw_quiz_options&quiz_id=' . $quiz_id . '&tab=options' ) ) . '">' . esc_html__( 'this setting', 'quiz-master-next' ) . '</a>' . esc_html__( ' for the emails to work properly.', 'quiz-master-next' ),
			array( 'type' => 'warning' )
		);
	}
	?>
<!-- Emails Section -->
<section class="qsm-quiz-email-tab qsm-ui-em">
	<div class="qsm-tab-description qsm-ui-cp-intro">
		<h2 class="qsm-tab-description-headline qsm-ui-h3 qsm-ui-cp-intro-title">
			<?php esc_html_e( 'Automate emails based on quiz behavior and results.', 'quiz-master-next' ); ?>
		</h2>
		<p class="qsm-tab-description-subheadline qsm-ui-cp-intro-text">
			<?php esc_html_e( 'Set conditions for when an email should be sent and define who receives it and what it contains.', 'quiz-master-next' ); ?>
		</p>
	</div>
	<div id="qsm_emails" class="qsm-ui-cp-list">
		<div style="margin-bottom: 30px;margin-top: 35px;" class="qsm-spinner-loader"></div>
	</div>
	<button type="button" class="add-new-email qsm-ui-add-dashed qsm-ui-cp-add"><?php echo QSM_Admin_UI::icon( 'plus', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Add New Email', 'quiz-master-next' ); ?></button>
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
				__( 'Save Emails', 'quiz-master-next' ),
				array(
					'variant' => 'primary',
					'class'   => 'save-emails',
				)
			);
			?>
		</div>
	</div>
</section>
<!-- Templates -->
	<?php add_action( 'admin_footer', 'qsm_options_emails_tab_template' ); ?>
<?php
	// Template variables popup and delete confirm (shared with the Results Pages tab), inside the kit wrapper.
	$variable_list = qsm_text_template_variable_list();
	$variable_list = qsm_extra_template_and_leaderboard( $variable_list );
	// filter to add or remove variables from variable list for email tab
	$variable_list = apply_filters( 'qsm_text_variable_list_email', $variable_list );
	$pro           = array();
	if ( ! class_exists( 'QSM_Extra_Variables' ) ) {
		$pro['Extra Template Variables'] = qsm_get_plugin_link( 'extra-template-variables' );
	}
	if ( ! class_exists( 'Mlw_Qmn_Al_Widget' ) ) {
		$pro['Advanced Leaderboard'] = qsm_get_plugin_link( 'downloads/advanced-leaderboard/' );
	}
	if ( ! class_exists( 'QSM_Analysis' ) ) {
		$pro['Analysis'] = qsm_get_plugin_link( 'downloads/results-analysis/' );
	}
	if ( ! class_exists( 'QSM_Advanced_Assessment' ) ) {
		$pro['Advanced Assessment'] = qsm_get_plugin_link( 'downloads/advanced-assessment/' );
	}
	qsm_admin_ui_template_variables_popup(
		$variable_list,
		$pro,
		__( 'Use these dynamic variables to personalize your quiz or survey. Simply copy and paste one or more variables into your content templates—they’ll be automatically replaced with real values when a user takes the quiz.', 'quiz-master-next' ),
		__( 'Always use uppercase when inserting these variables.', 'quiz-master-next' )
	);
	qsm_admin_ui_conditional_confirm_popup();
	// Template library popup in the kit look (same popup as Global Settings > Default Templates).
	qsm_result_and_email_popups_for_templates( $template_from_script, $my_email_templates, 'email', true );
	?>
</div>
	<?php
}

/**
 * Adds the email templates that is displayed on the email tab..
 *
 * @since 7.3.5
 */
function qsm_options_emails_tab_template() {
	global $wpdb;
	$quiz_id    = isset( $_GET['quiz_id'] ) ? intval( $_GET['quiz_id'] ) : 0;
	$categories = array();
	$enabled    = get_option( 'qsm_multiple_category_enabled' );
	if ( $enabled && 'cancelled' !== $enabled ) {
		$query = $wpdb->prepare( "SELECT name, term_id FROM {$wpdb->prefix}terms WHERE term_id IN ( SELECT DISTINCT term_id FROM {$wpdb->prefix}mlw_question_terms WHERE quiz_id = %d ) ORDER BY name ASC", $quiz_id );
	} else {
		$query = $wpdb->prepare( "SELECT DISTINCT category FROM {$wpdb->prefix}mlw_questions WHERE category <> '' AND quiz_id = %d", $quiz_id );
	}
	$categories = $wpdb->get_results( $query, ARRAY_N );
	?>
<script type="text/template" id="tmpl-email">
	<div class="qsm-email qsm-ui-card qsm-ui-cp-card">
		<header class="qsm-email-header qsm-ui-cp-head">
			<div class="qsm-ui-cp-title">
				<span class="qsm-ui-cp-num" aria-hidden="true">{{data.id}}</span>
				<strong class="qsm-ui-cp-name"><?php esc_html_e( 'Email Template ', 'quiz-master-next' ); ?> {{data.id}}</strong>
				<span class="qsm-ui-em-to" data-prefix="<?php esc_attr_e( 'to', 'quiz-master-next' ); ?>"><# if ( data.to ) { #><?php esc_html_e( 'to', 'quiz-master-next' ); ?> {{ data.to }}<# } #></span>
			</div>
			<div class="qsm-template-btn-group qsm-ui-cp-actions">
				<div class="qsm-actions-link-box qsm-ui-cp-action-box">
					<a href="javascript:void(0)" role="button" class="qsm-settings-box-email-button qsm-ui-btn qsm-ui-btn-icon" title="<?php esc_attr_e( 'Quick Settings', 'quiz-master-next' ); ?>" aria-label="<?php esc_attr_e( 'Quick Settings', 'quiz-master-next' ); ?>">
						<?php echo QSM_Admin_UI::icon( 'settings' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</a>
					<a href="javascript:void(0)" role="button" class="qsm-duplicate-email-template-button qsm-ui-btn qsm-ui-btn-icon" title="<?php esc_attr_e( 'Duplicate Page', 'quiz-master-next' ); ?>" aria-label="<?php esc_attr_e( 'Duplicate Page', 'quiz-master-next' ); ?>">
						<?php echo QSM_Admin_UI::icon( 'dup' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</a>
					<div data-template-type="email" class="qsm-insert-page-template-anchor qsm-ui-cp-save-tmpl">
						<button type="button" class="qsm-ui-btn qsm-ui-btn-icon qsm-ui-tmpl-save" title="<?php esc_attr_e( 'Save as Template', 'quiz-master-next' ); ?>" aria-label="<?php esc_attr_e( 'Save as Template', 'quiz-master-next' ); ?>">
							<?php echo QSM_Admin_UI::icon( 'download' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</button>
						<fieldset class="qsm-insert-template-wrap qsm-ui-tmpl-pop" aria-labelledby="qsm-ui-tmpl-pop-title-email-{{data.id}}">
							<div class="qsm-ui-tmpl-pop-head">
								<p class="qsm-ui-tmpl-pop-title" id="qsm-ui-tmpl-pop-title-email-{{data.id}}"><?php esc_html_e( 'Save as template', 'quiz-master-next' ); ?></p>
								<p class="qsm-ui-tmpl-pop-sub"><?php esc_html_e( 'Keep this content in My Templates to reuse it later.', 'quiz-master-next' ); ?></p>
							</div>
							<div class="qsm-ui-tmpl-pop-body">
								<div class="qsm-insert-template-options qsm-ui-segmented qsm-ui-tmpl-pop-opts">
									<label>
										<input type="radio" name="qsm-template-action" value="new" class="qsm-insert-template-action" checked="checked">
										<span><?php echo QSM_Admin_UI::icon( 'plus', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'New template', 'quiz-master-next' ); ?></span>
									</label>
									<label>
										<input type="radio" name="qsm-template-action" value="replace" class="qsm-insert-template-action">
										<span><?php echo QSM_Admin_UI::icon( 'copy', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( 'Replace existing', 'quiz-master-next' ); ?></span>
									</label>
								</div>
								<div class="qsm-insert-template-container qsm-ui-tmpl-pop-row">
									<div class="qsm-insert-template-left qsm-ui-tmpl-pop-field">
										<label class="qsm-ui-field-label qsm-ui-tmpl-pop-label" for="qsm-insert-page-template-title-{{data.id}}" data-new="<?php esc_attr_e( 'Template name', 'quiz-master-next' ); ?>" data-replace="<?php esc_attr_e( 'Template to replace', 'quiz-master-next' ); ?>"><?php esc_html_e( 'Template name', 'quiz-master-next' ); ?></label>
										<input placeholder="<?php esc_attr_e( 'Type Template name here ', 'quiz-master-next' ); ?>" type="text" id="qsm-insert-page-template-title-{{data.id}}" class="qsm-insert-page-template-title qsm-ui-input">
										<div style="display: none;" class="qsm-to-replace-page-template-wrap">
											<select class="qsm-to-replace-page-template qsm-ui-tmpl-pop-select" aria-labelledby="qsm-ui-tmpl-pop-title-email-{{data.id}}"></select>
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
					<a href="javascript:void(0)" role="button" class="qsm-more-settings-box-email-button qsm-ui-btn qsm-ui-btn-icon" title="<?php esc_attr_e( 'More Options', 'quiz-master-next' ); ?>" aria-label="<?php esc_attr_e( 'More Options', 'quiz-master-next' ); ?>">
						<?php echo QSM_Admin_UI::icon( 'more' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</a>
				</div>
				<div class="qsm-actions-link-box qsm-toggle-action-wrapper qsm-ui-cp-action-box">
					<a href="javascript:void(0)" role="button" class="qsm-toggle-email-template-button qsm-ui-btn qsm-ui-btn-icon qsm-ui-cp-toggle" aria-expanded="true" title="<?php esc_attr_e( 'Collapse', 'quiz-master-next' ); ?>" aria-label="<?php esc_attr_e( 'Collapse', 'quiz-master-next' ); ?>">
						<?php echo QSM_Admin_UI::icon( 'chev' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</a>
				</div>
				<div class="qsm-more-settings-box-details qsm-ui-cp-pop qsm-ui-cp-menu">
					<?php do_action( 'qsm_email_page_more_settings_box_before' ); ?>
					<a href="javascript:void(0)" data-type="email" class="qsm-view-templates-list qsm-ui-cp-menu-item" title="<?php esc_attr_e( 'Change Template', 'quiz-master-next' ); ?>" >
						<?php echo QSM_Admin_UI::icon( 'shuffle', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span><?php esc_html_e( 'Change Template', 'quiz-master-next' ); ?></span>
					</a>
					<a href="javascript:void(0)" class="qsm-delete-email-button qsm-ui-cp-menu-item is-danger" title="<?php esc_attr_e( 'Delete Page', 'quiz-master-next' ); ?>" >
						<?php echo QSM_Admin_UI::icon( 'trash', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php esc_html_e( 'Delete Page ', 'quiz-master-next' ); ?></span>
					</a>
					<?php do_action( 'qsm_email_page_more_settings_box_after' ); ?>
				</div>
				<div class="qsm-settings-box-details qsm-ui-cp-pop">
					<?php do_action( 'qsm_email_page_settings_box_before' ); ?>
					<label class="qsm-template-mark-as-default qsm-ui-cp-default-line">
						<input type="checkbox" name="qsm_mark_as_default" value="{{data.id}}" <# if( undefined != data.default_mark && data.default_mark == data.id ) { #> checked <# } #> class="qsm-mark-as-default qsm-ui-switch qsm-ui-switch-sm"/>
						<span><?php esc_html_e( 'Mark as default', 'quiz-master-next' ); ?></span>
					</label>
					<?php do_action( 'qsm_email_page_settings_box_after' ); ?>
				</div> <!-- Closing qsm-settings-box-details -->
			</div>
		</header>
		<main class="qsm-email-content qsm-ui-cp-body">
			<div class="qsm-email-when qsm-ui-cp-when">
				<div class="email-content-header qsm-ui-cp-section-head">
					<h4 class="qsm-ui-cp-section-title"><?php esc_html_e( 'When..', 'quiz-master-next' ); ?></h4>
					<p class="qsm-ui-cp-section-desc"><?php esc_html_e( 'Condition for sending email', 'quiz-master-next' ); ?></p>
				</div>
				<div class="qsm-email-when-conditions qsm-ui-cp-conds">
					<!-- Conditions go here. Review template below. -->
				</div>
				<a class="qsm-new-condition qsm-block-btn qsm-ui-btn qsm-ui-btn-sm qsm-ui-btn-quiet qsm-ui-cp-add-cond" href="javascript:void(0);" role="button"><?php echo QSM_Admin_UI::icon( 'plus', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e( ' Add Condition', 'quiz-master-next' ); ?></a>
			</div>
			<div class="email-show qsm-ui-cp-then" data-email-page="{{ data.id }}">
				<div class="email-content-header qsm-ui-cp-section-head">
					<h4 class="qsm-ui-cp-section-title"><?php esc_html_e( '..Then', 'quiz-master-next' ); ?></h4>
				</div>
				<div class="qsm-email-page-template-options qsm-email-page-then-box-styles qsm-ui-cp-start">
					<div class="qsm-email-page-template-buttons qsm-ui-cp-start-buttons">
						<button type="button" class="qsm-ui-cp-start-choice qsm-start-with-template is-primary" data-email-page="{{ data.id }}"><span class="qsm-ui-cp-start-icon"><?php echo QSM_Admin_UI::icon( 'palette' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></span><span class="qsm-ui-cp-start-label"><strong><?php esc_html_e( 'Start With a Template', 'quiz-master-next' ); ?></strong><span><?php esc_html_e( 'Pick a ready-made design from the template library.', 'quiz-master-next' ); ?></span></span></button>
						<button type="button" class="qsm-ui-cp-start-choice qsm-start-with-canvas"><span class="qsm-ui-cp-start-icon"><?php echo QSM_Admin_UI::icon( 'edit' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></span><span class="qsm-ui-cp-start-label"><strong><?php esc_html_e( 'Default Template', 'quiz-master-next' ); ?></strong><span><?php esc_html_e( 'Start from the standard layout and edit it.', 'quiz-master-next' ); ?></span></span></button>
					</div>
					<div class="qsm-email-page-template-learn-more qsm-ui-cp-start-more">
						<p><a href="<?php echo esc_url( qsm_get_plugin_link('docs/advanced-topics/template-library', 'quiz-options-email-page') );?>" target="_blank" rel="noopener"><?php esc_html_e( "Learn More About Templates", 'quiz-master-next' ); ?></a></p>
					</div>
				</div>
				<div class="qsm-email-page-then-box-styles-wrap qsm-ui-cp-then-wrap">
					<div class="qsm-email-page-common-section qsm-email-page-then-box-styles qsm-ui-cp-section qsm-ui-em-fields">
						<label class="qsm-ui-field-label" for="qsm-ui-cp-to-{{ data.id }}"><?php esc_html_e( 'Send to: Use %USER_EMAIL% for the user or %QSM_ADMIN_EMAIL% for the admin. Separate multiple emails with commas.', 'quiz-master-next' ); ?></label>
						<?php do_action( 'qsm_after_send_email_label' ); ?>
						<input type="email" id="qsm-ui-cp-to-{{ data.id }}" class="qsm-to-email qsm-ui-input" value="{{ data.to }}">
						<label class="qsm-email-reply-to qsm-ui-switch-line qsm-ui-em-reply">
							<input type="checkbox" class="reply-to qsm-ui-switch qsm-ui-switch-sm" <# if ( "true" == data.replyTo || true == data.replyTo ) { #>checked<# } #>>
							<span class="qsm-ui-cp-reply-text"><?php esc_html_e( 'Add user email as Reply-To', 'quiz-master-next' ); ?></span>
						</label>
						<label class="qsm-ui-field-label" for="qsm-ui-cp-subject-{{ data.id }}"><?php esc_html_e( 'Email Subject', 'quiz-master-next' ); ?></label>
						<input type="text" id="qsm-ui-cp-subject-{{ data.id }}" class="qsm-email-subject qsm-ui-input" value="{{ data.subject }}">
					</div>
					<div class="qsm-email-page-editor-options qsm-email-page-then-box-styles qsm-ui-cp-section qsm-ui-cp-editor-box" >
						<label class="qsm-ui-field-label" for="email-template-{{ data.id }}"><?php esc_html_e( 'Email Content', 'quiz-master-next' ); ?></label>
						<?php
						do_action( 'qsm_email_page_content_before',  $quiz_id, $categories );
						qsm_extra_shortcode_popup_window_button( $quiz_id, $categories ); ?>
						<div class="qsm-ui-editor qsm-ui-cp-editor">
						<textarea id="email-template-{{ data.id }}" class="email-template">
						{{{ data.content.replace(/%([^%]+)%|\[qsm[^\]]*\](.*?)\[\/qsm[^\]]*\]/gs, function(match, capturedValue) {
							let qsm_varaible_list = qsm_admin_messages.qsm_variables_name;
							for (let qsm_variable in qsm_admin_messages.qsm_variables_name) {
								variable_name = qsm_admin_messages.qsm_variables_name[qsm_variable];
								if( variable_name.includes('%%') ){
									var arrayValues = variable_name.split("%%");
									qsm_varaible_list = jQuery.merge(jQuery.merge([], arrayValues), qsm_varaible_list);
								};
								if( variable_name.includes('_X%') ){
									qsm_varaible_list[qsm_variable] = variable_name.slice(0, -2);
								}
							}
							if (/\[qsm[^\]]*\](.*?)\[\/qsm[^\]]*\]/gs.test(match)) {
								return match.replace(/\[qsm[^\]]*\](.*?)\[\/qsm[^\]]*\]/gs, function(innerMatch, emailcontent) {
									const openingTag = innerMatch.match(/\[qsm[^\]]*\]/)[0];
									const closingTag = innerMatch.match(/\[\/qsm[^\]]*\]/)[0];
									const processedContent = emailcontent.replace(/%([^%]+)%/g, function(varMatch, varName) {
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
						<div class="qsm-email-page-content-buttons qsm-ui-cp-editor-foot">
							<button type="button" class="qsm-slashcommand-variables-button qsm-email-editor-custom-button qsm-ui-btn qsm-ui-btn-sm"><?php echo QSM_Admin_UI::icon( 'var', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php esc_html_e('Add Variables', 'quiz-master-next'); ?></button>
							<span class="qsm-insert-template-variable-text qsm-ui-cp-editor-hint"><?php esc_html_e( 'Or, Type', 'quiz-master-next' );?> <kbd>/</kbd> <?php esc_html_e( ' to insert template variables', 'quiz-master-next' ); ?></span>
						</div>
						<?php do_action( 'qsm_email_page_content_buttons_after',  $quiz_id, $categories ); ?>
					</div>
					<div class="qsm-email-page-common-section qsm-email-page-then-box-styles qsm-ui-cp-section qsm-ui-cp-after"><?php do_action( 'qsm_email_page_after',  $quiz_id, $categories ); ?></div>
				</div>
			</div>
		</main>
	</div>
</script>

<script type="text/template" id="tmpl-email-condition">
	<div class="email-condition qsm-ui-cp-cond">
		<div class="qsm-condition-collection-wrap qsm-ui-cp-cond-label">
			<p><span class="qsm-ui-cp-cond-join" data-if="<?php esc_attr_e( 'If', 'quiz-master-next' ); ?>" data-and="<?php esc_attr_e( 'And', 'quiz-master-next' ); ?>"></span><span class="qsm-ui-sr"><?php echo esc_html__( 'Condition ', 'quiz-master-next' ); ?> <span class="qsm-condition-collection-count"></span></span></p>
		</div>
		<div class="qsm-email-condition-mode qsm-ui-cp-cond-row qsm-ui-cp-cond-mode">
			<div class="email-condition-category-container qsm-email-condition-container-inner qsm-ui-cp-cond-field">
				<label class="qsm-email-condition-title"><?php esc_html_e( 'Select Mode', 'quiz-master-next' ); ?></label>
				<select class="email-condition-category qsm-ui-select qsm-ui-input-sm" aria-label="<?php esc_attr_e( 'Select Mode', 'quiz-master-next' ); ?>">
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
						do_action( 'qsm_email_page_condition_category' ); ?>
				</select>
			</div>
			<div class="email-extra-condition-category-container qsm-email-condition-container-inner qsm-ui-cp-cond-field">
				<label class="qsm-email-condition-title"><?php esc_html_e( 'Select', 'quiz-master-next' ); ?> <span class="qsm-extra-condition-label"><?php esc_html_e( 'Category', 'quiz-master-next' ); ?></span></label>
				<select class="email-extra-condition-category qsm-ui-select qsm-ui-input-sm" aria-label="<?php esc_attr_e( 'Category', 'quiz-master-next' ); ?>">
					<?php if ( ! empty( $categories ) ) { ?>
						<?php qsm_condition_category_options( $categories ); ?>
					<?php } else { ?>
						<option class="qsm-condition-category" value="" disabled><?php esc_html_e( 'No Categories Available', 'quiz-master-next' ); ?></option>
					<?php } ?>
					<?php do_action( 'qsm_email_extra_condition_category' ); ?>
				</select>
			</div>
			<button type="button" class="delete-condition-button qsm-ui-btn qsm-ui-btn-icon is-danger qsm-ui-cp-cond-del" aria-label="<?php esc_attr_e( 'Remove condition', 'quiz-master-next' ); ?>" title="<?php esc_attr_e( 'Remove condition', 'quiz-master-next' ); ?>">
				<?php echo QSM_Admin_UI::icon( 'trash' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</button>
		</div>
		<div class="qsm-email-condition-container qsm-ui-cp-cond-row">
			<div class="email-condition-criteria-container qsm-email-condition-container-inner qsm-ui-cp-cond-field">
				<label class="qsm-email-condition-title"><?php esc_html_e( 'Calculation Type', 'quiz-master-next' ); ?></label>
				<select class="email-condition-criteria qsm-ui-select qsm-ui-input-sm" aria-label="<?php esc_attr_e( 'Calculation Type', 'quiz-master-next' ); ?>">
					<option value="points" class="qsm-points-criteria" <# if (data.criteria == 'points') { #>selected<# } #>><?php esc_html_e( 'Total points', 'quiz-master-next' ); ?></option>
					<option value="score" class="qsm-score-criteria" <# if (data.criteria == 'score') { #>selected<# } #>><?php esc_html_e( 'Correct percentage', 'quiz-master-next' ); ?></option>
					<?php do_action( 'qsm_email_condition_criteria' ); ?>
				</select>
			</div>
			<?php do_action( 'qsm_email_extra_condition_fields' ); ?>
			<div class="email-condition-operator-container qsm-email-condition-container-inner qsm-ui-cp-cond-field">
				<label class="qsm-email-condition-title"><?php esc_html_e( 'Select Condition', 'quiz-master-next' ); ?></label>
				<select class="email-condition-operator qsm-ui-select qsm-ui-input-sm" aria-label="<?php esc_attr_e( 'Select Condition', 'quiz-master-next' ); ?>">
					<option class="default_operator" value="equal" <# if (data.operator == 'equal') { #>selected<# } #>><?php esc_html_e( 'is equal to', 'quiz-master-next' ); ?></option>
					<option class="default_operator" value="not-equal" <# if (data.operator == 'not-equal') { #>selected<# } #>><?php esc_html_e( 'is not equal to', 'quiz-master-next' ); ?></option>
					<option class="default_operator" value="greater-equal" <# if (data.operator == 'greater-equal') { #>selected<# } #>><?php esc_html_e( 'is greater than or equal to', 'quiz-master-next' ); ?></option>
					<option class="default_operator" value="greater" <# if (data.operator == 'greater') { #>selected<# } #>><?php esc_html_e( 'is greater than', 'quiz-master-next' ); ?></option>
					<option class="default_operator" value="less-equal" <# if (data.operator == 'less-equal') { #>selected<# } #>><?php esc_html_e( 'is less than or equal to', 'quiz-master-next' ); ?></option>
					<option class="default_operator" value="less" <# if (data.operator == 'less') { #>selected<# } #>><?php esc_html_e( 'is less than', 'quiz-master-next' ); ?></option>
					<?php do_action( 'qsm_email_condition_operator' ); ?>
				</select>
			</div>
			<div class="condition-default-value-container qsm-email-condition-container-inner qsm-ui-cp-cond-field">
				<label class="qsm-email-condition-title"><?php esc_html_e( 'Value', 'quiz-master-next' ); ?></label>
				<input type="text" class="email-condition-value condition-default-value qsm-ui-input qsm-ui-input-sm" value="{{ data.value }}" aria-label="<?php esc_attr_e( 'Value', 'quiz-master-next' ); ?>">
			</div>
			<?php do_action( 'qsm_email_condition_value' ); ?>
		</div>
	</div>
</script>

	<?php
	qsm_result_and_email_row_templates();
}
?>
