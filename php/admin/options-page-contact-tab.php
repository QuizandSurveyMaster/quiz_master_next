<?php

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) )
	exit;

/**
 * This function adds the contact tab using our API.
 *
 * @return type description
 * @since 4.7.0
 */
function qsm_settings_contact_tab() {
	global $mlwQuizMasterNext;
	$mlwQuizMasterNext->pluginHelper->register_quiz_settings_tabs( __( "Contact", 'quiz-master-next' ), 'qsm_options_contact_tab_content', 'contact' );
}

add_action( "init", 'qsm_settings_contact_tab', 5 );

/**
 * Adds the content for the options for contact tab.
 *
 * @return void
 * @since 4.7.0
 */
function qsm_options_contact_tab_content() {
	global $wpdb, $mlwQuizMasterNext;
	$quiz_id         = isset( $_GET["quiz_id"] ) ? intval( $_GET["quiz_id"] ) : 0;
	$user_id         = get_current_user_id();
	$show_fields     = get_user_meta( $user_id, 'qsm_show_disabled_contact_fields', true );
	$show_fields     = empty( $show_fields ) ? true : $show_fields;
	$contact_form    = QSM_Contact_Manager::load_fields( 'edit' );
	$quiz_options    = $mlwQuizMasterNext->pluginHelper->get_quiz_setting( 'quiz_options' );
	wp_localize_script( 'qsm_admin_js', 'qsmContactObject', array(
		'contactForm' => $contact_form,
		'quizID'      => $quiz_id,
		'saveNonce'   => wp_create_nonce( 'ajax-nonce-contact-save-' . $quiz_id . '-' . $user_id ),
	) );
	?>
	<div class="qsm-ui qsm-ui-text qsm-ui-contact-tab">
	<div class="contact-message"></div>
	<?php // qsm-admin.js switches the panels on .quiz_style_tab (data-id = panel id, .current = selected). ?>
	<div class="qsm-sub-tab-menu qsm-ui-tabs qsm-ui-tabs-pill qsm-ui-cf-subtabs" role="tablist" aria-label="<?php esc_attr_e( 'Contact form', 'quiz-master-next' ); ?>">
		<a href="javascript:void(0)" role="tab" id="qsm-cf-tab-setup" aria-controls="contact_form_setup" aria-selected="true" tabindex="0" data-id="contact_form_setup" class="qsm-ui-tab current quiz_style_tab"><?php esc_html_e( 'Setup', 'quiz-master-next' ); ?></a>
		<a href="javascript:void(0)" role="tab" id="qsm-cf-tab-options" aria-controls="contact_form_option" aria-selected="false" tabindex="-1" data-id="contact_form_option" class="qsm-ui-tab quiz_style_tab"><?php esc_html_e( 'Options', 'quiz-master-next' ); ?></a>
	</div>
	<div id="contact_form_setup" class="quiz_style_tab_content qsm-ui-cf-panel" role="tabpanel" aria-labelledby="qsm-cf-tab-setup">
		<?php
		$show_disabled = QSM_Admin_UI::toggle(
			array(
				'id'      => 'qsm-cf-show-disabled',
				'label'   => __( 'Show Disabled Fields', 'quiz-master-next' ),
				'small'   => true,
				'checked' => ( 'true' == $show_fields && true == $show_fields ), // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- same check as before; the user meta holds 'true' / 'false'.
				'attrs'   => array( 'class' => 'qsm-ui-switch qsm-ui-switch-sm show-disabled-fields' ),
			)
		);
		echo QSM_Admin_UI::card_open( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI.
			array(
				'title'       => __( 'Contact form fields', 'quiz-master-next' ),
				'description' => __( 'Add, reorder, enable, or disable fields like name, email, phone, or business to customize your contact form.', 'quiz-master-next' ),
				'actions'     => '<div class="hide-control qsm-ui-cf-show-disabled">' . $show_disabled . '</div>',
				'class'       => 'qsm-ui-cf-card',
			)
		);
		?>
		<div id="poststuff" class="qsm-contact-form-builder-wrap qsm-ui-cf-builder">
			<div class="contact-tab-content qsm-ui-cf-content">
				<div class="qsm-ui-cf-head" aria-hidden="true">
					<span></span>
					<span><?php esc_html_e( 'Type', 'quiz-master-next' ); ?></span>
					<span><?php esc_html_e( 'Label', 'quiz-master-next' ); ?></span>
					<span><?php esc_html_e( 'Enabled', 'quiz-master-next' ); ?></span>
					<span></span>
				</div>
				<div class="contact-form qsm-ui-cf-list"></div>
				<button type="button" class="add-contact-field qsm-ui-btn qsm-ui-cf-add"><?php echo QSM_Admin_UI::icon( 'plus', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><?php esc_html_e( 'Add New Field', 'quiz-master-next' ); ?></button>
			</div>
		</div>
		<?php echo QSM_Admin_UI::card_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?>
	</div>
	<div id="contact_form_option" class="quiz_style_tab_content qsm-ui-cf-panel" role="tabpanel" aria-labelledby="qsm-cf-tab-options" style="display:none">
		<?php
		// Yes / No settings are switches: QSMContact.save() sends a checked box as '1' and an
		// unchecked one as '0', the same values the radios saved.
		$qsm_cf_switches = array(
			'loggedin_user_contact'         => array(
				'label' => __( 'Hide contact form to logged in users', 'quiz-master-next' ),
				'help'  => __( 'Logged in users can edit their contact information. The information will still get saved if this option is disabled.', 'quiz-master-next' ),
			),
			'contact_disable_autofill'      => array(
				'label' => __( 'Disable auto fill for contact input', 'quiz-master-next' ),
				'help'  => '',
			),
			'disable_first_page'            => array(
				'label' => __( 'Disable first page on quiz', 'quiz-master-next' ),
				'help'  => '',
			),
			'enable_server_side_validation' => array(
				'label' => __( 'Enable server side validation', 'quiz-master-next' ),
				'help'  => '',
			),
		);
		$qsm_cf_messages = array(
			'contact_field_required_error_text' => array(
				'label'   => __( 'Required field error message', 'quiz-master-next' ),
				'help'    => __( 'Custom error message displayed when a required contact field is left empty', 'quiz-master-next' ),
				'default' => __( 'Please complete all required fields!', 'quiz-master-next' ),
			),
			'email_error_text'                  => array(
				'label'   => __( 'Invalid email error message', 'quiz-master-next' ),
				'help'    => __( 'Custom error message displayed when an invalid email is entered in contact field', 'quiz-master-next' ),
				'default' => __( 'Not a valid e-mail address!', 'quiz-master-next' ),
			),
			'number_error_text'                 => array(
				'label'   => __( 'Invalid number error message', 'quiz-master-next' ),
				'help'    => __( 'Custom error message displayed when an invalid number is entered in contact field', 'quiz-master-next' ),
				'default' => __( 'This field must be a number!', 'quiz-master-next' ),
			),
			'url_error_text'                    => array(
				'label'   => __( 'Invalid URL error message', 'quiz-master-next' ),
				'help'    => __( 'Custom error message displayed when an invalid URL is entered in contact field', 'quiz-master-next' ),
				'default' => __( 'The entered URL is not valid!', 'quiz-master-next' ),
			),
			'minlength_error_text'              => array(
				'label'   => __( 'Minimum length error message', 'quiz-master-next' ),
				'help'    => __( 'Custom error message for minimum length validation. Use %minlength% for the number.', 'quiz-master-next' ),
				'default' => __( 'Required atleast %minlength% characters.', 'quiz-master-next' ),
			),
			'maxlength_error_text'              => array(
				'label'   => __( 'Maximum length error message', 'quiz-master-next' ),
				'help'    => __( 'Custom error message for maximum length validation. Use %maxlength% for the number.', 'quiz-master-next' ),
				'default' => __( 'Maximum %maxlength% characters allowed.', 'quiz-master-next' ),
			),
		);
		?>
		<?php // #contactformsettings: QSMContact.save() reads every input in it, and QSM Ultimate looks its location radios up here. ?>
		<div id="contactformsettings" class="qsm-ui-cf-settings-wrap">
			<?php
			echo QSM_Admin_UI::card_open( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI.
				array(
					'title'       => __( 'Display', 'quiz-master-next' ),
					'description' => __( 'Choose where the form appears in the quiz flow and manage its behavior for logged-in users and autofill.', 'quiz-master-next' ),
					'class'       => 'qsm-ui-cf-card',
				)
			);
			$location = isset( $quiz_options['contact_info_location'] ) ? (string) $quiz_options['contact_info_location'] : '0';
			ob_start();
			?>
			<fieldset class="qsm-ui-cf-location">
				<legend class="qsm-ui-sr"><?php esc_html_e( 'Contact form position', 'quiz-master-next' ); ?></legend>
				<label class="qsm-ui-check" for="contact_info_location-0">
					<input type="radio" id="contact_info_location-0" name="contact_info_location" value="0" <?php checked( $location, '0', true ); ?>>
					<span><?php esc_html_e( 'Show before quiz begins', 'quiz-master-next' ); ?></span>
				</label>
				<label class="qsm-ui-check" for="contact_info_location-1">
					<input type="radio" id="contact_info_location-1" name="contact_info_location" value="1" <?php checked( $location, '1', true ); ?>>
					<span><?php esc_html_e( 'Show after the quiz ends', 'quiz-master-next' ); ?></span>
				</label>
				<?php do_action( 'qsm_contact_form_location_after', $quiz_options ); ?>
			</fieldset>
			<?php
			echo QSM_Admin_UI::field_row( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI.
				array(
					'label'   => __( 'Contact form position', 'quiz-master-next' ),
					'help'    => __( 'Select where to display the contact form', 'quiz-master-next' ),
					'control' => ob_get_clean(),
					'top'     => true,
				)
			);
			foreach ( $qsm_cf_switches as $key => $setting ) {
				echo QSM_Admin_UI::field_row( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI.
					array(
						'label'   => $setting['label'],
						'for'     => $key,
						'help'    => $setting['help'],
						'control' => QSM_Admin_UI::toggle(
							array(
								'name'    => $key,
								'id'      => $key,
								'checked' => isset( $quiz_options[ $key ] ) && '1' === (string) $quiz_options[ $key ],
							)
						),
					)
				);
			}
			echo QSM_Admin_UI::card_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI.

			echo QSM_Admin_UI::card_open( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI.
				array(
					'title'       => __( 'Validation messages', 'quiz-master-next' ),
					'description' => __( 'Messages shown when a contact field fails validation.', 'quiz-master-next' ),
					'class'       => 'qsm-ui-cf-card',
				)
			);
			foreach ( $qsm_cf_messages as $key => $setting ) {
				echo QSM_Admin_UI::field_row( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI.
					array(
						'label'   => $setting['label'],
						'for'     => $key,
						'help'    => $setting['help'],
						'control' => QSM_Admin_UI::input(
							array(
								'name'  => $key,
								'id'    => $key,
								'value' => ! empty( $quiz_options[ $key ] ) ? $quiz_options[ $key ] : $setting['default'],
								'width' => 'lg',
							)
						),
					)
				);
			}
			echo QSM_Admin_UI::card_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI.
			?>
		</div>
	</div>
	<div class="contact-page-tab-footer qsm-ui-cf-savebar">
		<div id="footer-bar-notice" class="footer-bar-notice"></div>
		<button type="button" class="save-contact qsm-ui-btn qsm-ui-btn-primary"><?php esc_html_e( 'Save Contact Form', 'quiz-master-next' ); ?></button>
	</div>
	</div>
	<?php
	do_action( 'qsm_contact_form_settings_after' );
	add_action( 'admin_footer', 'qsm_options_contact_tab_template' );
}

/**
 * Quiz options the Contact tab is allowed to save through qsm_save_contact.
 *
 * Add-ons that add their own inputs to the Contact tab settings table can
 * register the extra keys with the `qsm_contact_tab_allowed_settings` filter.
 *
 * @since 11.2.9
 * @return array
 */
function qsm_contact_tab_allowed_settings() {
	$allowed_keys = array(
		'contact_info_location',
		'loggedin_user_contact',
		'contact_disable_autofill',
		'disable_first_page',
		'enable_server_side_validation',
		'contact_field_required_error_text',
		'email_error_text',
		'number_error_text',
		'url_error_text',
		'minlength_error_text',
		'maxlength_error_text',
		// Added to this tab by the QSM Ultimate add-on.
		'ultimate_shortcode_button_text',
	);
	return (array) apply_filters( 'qsm_contact_tab_allowed_settings', $allowed_keys );
}

add_action( 'wp_ajax_qsm_save_contact', 'qsm_contact_form_admin_ajax' );
/**
 * Saves the contact form from the quiz settings tab
 *
 * @since 0.1.0
 * @return void
 */
function qsm_contact_form_admin_ajax() {
	global $wpdb, $mlwQuizMasterNext;
	$quiz_id = isset( $_POST['quiz_id'] ) ? intval( $_POST['quiz_id'] ) : 0;
	$mlwQuizMasterNext->pluginHelper->prepare_quiz( intval( $quiz_id ) );
	$user_id = get_current_user_id();
	if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'ajax-nonce-contact-save-' . $quiz_id . '-' . $user_id ) ) {
		die( 'Busted!' );
	}
	// The nonce only proves the request came from this user's Contact tab, so
	// also enforce the per-quiz edit/ownership check before writing anything.
	if ( ! function_exists( 'qsm_current_user_can_edit_quiz' ) || ! qsm_current_user_can_edit_quiz( $quiz_id ) ) {
		echo wp_json_encode( array( 'status' => false ) );
		die();
	}

	$results = $data     = array();
	if ( isset( $_POST['contact_form'] ) ) {
		$data = qsm_sanitize_rec_array( wp_unslash( $_POST['contact_form'] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	}
	/**
	 * Store contact form related quiz options.
	 */
	if ( isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) ) {
		$quiz_options    = $mlwQuizMasterNext->pluginHelper->get_quiz_setting( 'quiz_options' );
		$settings        = qsm_sanitize_rec_array( wp_unslash( $_POST['settings'] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$allowed_keys    = qsm_contact_tab_allowed_settings();
		foreach ( $settings as $key => $val ) {
			// Security (PHP Object Injection): this tab may only write its own
			// options, and none of them is ever a serialized value. Without this,
			// any quiz option (e.g. select_category_question, which is later
			// unserialized) could be overwritten with an object payload.
			if ( ! in_array( $key, $allowed_keys, true ) || ! is_scalar( $val ) || is_serialized( $val ) ) {
				continue;
			}
			$quiz_options[ $key ] = $val;
		}
		$mlwQuizMasterNext->pluginHelper->update_quiz_setting( 'quiz_options', $quiz_options );
	}

	// Sends posted form data to Contact Manager to sanitize and save.
	$results['status'] = QSM_Contact_Manager::save_fields( $quiz_id, $data );
	echo wp_json_encode( $results );
	die();
}

add_action( 'wp_ajax_qsm_show_disabled_contact_fields', 'qsm_show_disabled_contact_fields' );
function qsm_show_disabled_contact_fields() {
	global $wpdb, $mlwQuizMasterNext;
	$user_id = get_current_user_id();
	$quiz_id = isset( $_POST['quiz_id'] ) ? intval( $_POST['quiz_id'] ) : 0;
	if ( isset( $_POST['nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'ajax-nonce-contact-save-' . $quiz_id . '-' . $user_id ) && isset( $_POST['show'] ) ) {
		update_user_meta( $user_id, 'qsm_show_disabled_contact_fields', sanitize_text_field( wp_unslash( $_POST['show'] ) ) );
	}
	// Sends posted form data to Contact Manager to sanitize and save.
	wp_send_json_success();
}

function qsm_options_contact_tab_template() {
	// Class names QSMContact (qsm-admin.js) reads stay on the same elements: .qsm-contact-form-field, .type-control,
	// .label-control, .use-control, .enable-control, .settings-field, .copy-field, .delete-field, .field-required-flag,
	// .qsm-contact-form-field-settings and its .qsm-contact-form-group / .qsm-*-option groups and input names.
	// QSMContact.prepareFieldData() saves every named :input in .qsm-contact-form-field-settings, so controls there keep their names.
	?>
	<!-- View for question in question bank -->
	<script type="text/template" id="tmpl-qsm-contact-form-field">
		<div class="qsm-contact-form-field qsm-ui-cf-row new">
			<div class="qsm-ui-cf-cell qsm-ui-cf-handle-cell">
				<button type="button" class="qsm-ui-handle move-field" title="<?php esc_attr_e( 'Move', 'quiz-master-next' ); ?>" aria-label="<?php esc_attr_e( 'Reorder field. Alt plus arrow keys to move.', 'quiz-master-next' ); ?>"><?php echo QSM_Admin_UI::icon( 'grip' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></button>
			</div>
			<div class="qsm-ui-cf-cell">
				<select class="qsm-ui-select qsm-ui-input-sm type-control" aria-label="<?php esc_attr_e( 'Type', 'quiz-master-next' ); ?>" <# if ( "true" == data.is_default || true == data.is_default ) { #>disabled<# } #>>
					<option value="none" <# if (data.type == '') { #>selected<# } #> ><?php esc_html_e( 'Select a type...', 'quiz-master-next' ); ?></option>
					<option value="text" <# if (data.type == 'text') { #>selected<# } #> ><?php esc_html_e( 'Text', 'quiz-master-next' ); ?></option>
					<option value="email" <# if (data.type == 'email') { #>selected<# } #> ><?php esc_html_e( 'Email', 'quiz-master-next' ); ?></option>
					<option value="url" <# if (data.type == 'url') { #>selected<# } #> ><?php esc_html_e( 'URL', 'quiz-master-next' ); ?></option>
					<option value="number" <# if (data.type == 'number') { #>selected<# } #> ><?php esc_html_e( 'Number', 'quiz-master-next' ); ?></option>
					<option value="date" <# if (data.type == 'date') { #>selected<# } #> ><?php esc_html_e( 'Date', 'quiz-master-next' ); ?></option>
					<option value="checkbox" <# if (data.type == 'checkbox') { #>selected<# } #> ><?php esc_html_e( 'Checkbox', 'quiz-master-next' ); ?></option>
					<option value="radio" <# if (data.type == 'radio') { #>selected<# } #> ><?php esc_html_e( 'Radio', 'quiz-master-next' ); ?></option>
					<option value="select" <# if (data.type == 'select') { #>selected<# } #> ><?php esc_html_e( 'Select', 'quiz-master-next' ); ?></option>
					<?php do_action( 'qsm_extra_contact_form_field_type' ); ?>
				</select>
			</div>
			<div class="qsm-ui-cf-cell qsm-ui-cf-label-cell">
				<input type="text" class="qsm-ui-input qsm-ui-input-sm label-control" aria-label="<?php esc_attr_e( 'Label', 'quiz-master-next' ); ?>" value="{{data.label}}">
				<span class="field-required-flag qsm-ui-cf-req" title="<?php esc_attr_e( 'Required', 'quiz-master-next' ); ?>">*</span>
				<input type="hidden" class="use-control" value="{{data.use}}">
			</div>
			<div class="qsm-ui-cf-cell qsm-ui-cf-switch-cell">
				<input type="checkbox" class="qsm-ui-switch qsm-ui-switch-sm enable-control" title="<?php esc_attr_e( 'Enable / Disable Field', 'quiz-master-next' ); ?>" aria-label="<?php esc_attr_e( 'Enable / Disable Field', 'quiz-master-next' ); ?>" <# if ( "true" == data.enable || true == data.enable ) { #>checked<# } #> >
			</div>
			<div class="qsm-ui-cf-cell qsm-ui-cf-actions">
				<button type="button" class="qsm-ui-btn qsm-ui-btn-icon settings-field qsm-ui-cf-settings-btn" title="<?php esc_attr_e( 'Settings', 'quiz-master-next' ); ?>" aria-label="<?php esc_attr_e( 'Settings', 'quiz-master-next' ); ?>" aria-expanded="false"><?php echo QSM_Admin_UI::icon( 'settings' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><span class="qsm-ui-filter-count qsm-ui-cf-settings-count" hidden>0</span></button>
				<button type="button" class="qsm-ui-btn qsm-ui-btn-icon copy-field" title="<?php esc_attr_e( 'Duplicate', 'quiz-master-next' ); ?>" aria-label="<?php esc_attr_e( 'Duplicate', 'quiz-master-next' ); ?>"><?php echo QSM_Admin_UI::icon( 'copy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></button>
				<button type="button" class="qsm-ui-btn qsm-ui-btn-icon is-danger delete-field <# if ( "true" == data.is_default || true == data.is_default ) { #>disabled<# } #>" title="<?php esc_attr_e( 'Delete', 'quiz-master-next' ); ?>" aria-label="<?php esc_attr_e( 'Delete', 'quiz-master-next' ); ?>" <# if ( "true" == data.is_default || true == data.is_default ) { #>aria-disabled="true"<# } #>><?php echo QSM_Admin_UI::icon( 'trash' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></button>
			</div>
			<div class="qsm-contact-form-field-settings qsm-ui-cf-settings" role="group" aria-label="<?php esc_attr_e( 'Field settings', 'quiz-master-next' ); ?>" style="display:none;">
				<div class="qsm-ui-cf-settings-head">
					<h3 class="qsm-ui-cf-settings-title"><?php esc_html_e( 'Field settings', 'quiz-master-next' ); ?></h3>
					<p class="qsm-ui-cf-settings-desc"><?php esc_html_e( 'Options shown depend on the field type.', 'quiz-master-next' ); ?></p>
				</div>
				<div class="qsm-ui-cf-settings-checks">
					<div class="qsm-contact-form-group qsm-required-option qsm-ui-cf-opt">
						<label class="qsm-ui-switch-line"><input type="checkbox" name="required" class="qsm-ui-switch qsm-ui-switch-sm qsm-required-control" <# if ( "true" == data.required || true == data.required ) { #>checked<# } #> ><span class="qsm-ui-switch-copy"><strong><?php esc_html_e( 'Required', 'quiz-master-next' ); ?></strong><span><?php esc_html_e( 'The quiz can\'t be submitted without it.', 'quiz-master-next' ); ?></span></span></label>
					</div>
					<div class="qsm-contact-form-group qsm-hide-label-option qsm-ui-cf-opt">
						<label class="qsm-ui-switch-line"><input type="checkbox" name="hide_label" class="qsm-ui-switch qsm-ui-switch-sm qsm-hide-label-control" <# if ( "true" == data.hide_label || true == data.hide_label ) { #>checked<# } #> ><span class="qsm-ui-switch-copy"><strong><?php esc_html_e( 'Hide label', 'quiz-master-next' ); ?></strong><span><?php esc_html_e( 'Show only the input on the form.', 'quiz-master-next' ); ?></span></span></label>
					</div>
					<div class="qsm-contact-form-group qsm-use-default-option qsm-ui-cf-opt">
						<label class="qsm-ui-switch-line"><input type="checkbox" name="use_default_option" class="qsm-ui-switch qsm-ui-switch-sm qsm-use-default-control" <# if ( "true" == data.use_default_option || true == data.use_default_option ) { #>checked<# } #> ><span class="qsm-ui-switch-copy"><strong><?php esc_html_e( 'Select first option', 'quiz-master-next' ); ?></strong><span><?php esc_html_e( 'Make the first option default selection?', 'quiz-master-next' ); ?></span></span></label>
					</div>
				</div>
				<div class="qsm-ui-cf-settings-fields">
					<div class="qsm-contact-form-group qsm-placeholder-option qsm-ui-cf-opt qsm-ui-field is-wide">
						<label class="qsm-ui-field-label"><?php esc_html_e( 'Placeholder', 'quiz-master-next' ); ?></label>
						<input type="text" class="qsm-ui-input qsm-ui-input-sm" name="placeholder" value="{{data.placeholder}}">
					</div>
					<div class="qsm-contact-form-group qsm-field-options qsm-ui-cf-opt qsm-ui-field is-wide">
						<label class="qsm-ui-field-label"><?php esc_html_e( 'Options', 'quiz-master-next' ); ?></label>
						<textarea title="<?php esc_attr_e( 'Use comma seperated values.', 'quiz-master-next' ); ?>" class="qsm-ui-textarea" placeholder="<?php esc_attr_e( 'Option-1, Option-2, Option-3', 'quiz-master-next' ); ?>" name="options" cols="30" rows="3">{{data.options}}</textarea>
						<span class="qsm-ui-help"><?php esc_html_e( 'Use comma seperated values.', 'quiz-master-next' ); ?></span>
					</div>
					<div class="qsm-contact-form-group qsm-min-max-option qsm-ui-cf-opt qsm-ui-field">
						<label class="qsm-ui-field-label"><?php esc_html_e( 'Min Length', 'quiz-master-next' ); ?></label>
						<input type="number" min="0" class="qsm-ui-input qsm-ui-input-sm" name="minlength" value="{{data.minlength}}">
					</div>
					<div class="qsm-contact-form-group qsm-min-max-option qsm-ui-cf-opt qsm-ui-field">
						<label class="qsm-ui-field-label"><?php esc_html_e( 'Max Length', 'quiz-master-next' ); ?></label>
						<input type="number" min="0" class="qsm-ui-input qsm-ui-input-sm" name="maxlength" value="{{data.maxlength}}">
					</div>
					<div class="qsm-contact-form-group qsm-email-option qsm-ui-cf-opt qsm-ui-field">
						<label class="qsm-ui-field-label"><?php esc_html_e( 'Allow Domains', 'quiz-master-next' ); ?></label>
						<textarea class="qsm-ui-textarea" name="allowdomains" rows="3" placeholder="example.com, abc.com">{{data.allowdomains}}</textarea>
						<span class="qsm-ui-help"><?php esc_html_e( 'Leave blank to allow all domains. ', 'quiz-master-next' ); ?></span>
					</div>
					<div class="qsm-contact-form-group qsm-email-option qsm-ui-cf-opt qsm-ui-field">
						<label class="qsm-ui-field-label"><?php esc_html_e( 'Block Domains', 'quiz-master-next' ); ?></label>
						<textarea class="qsm-ui-textarea" name="blockdomains" rows="3" placeholder="example.com, abc.com">{{data.blockdomains}}</textarea>
						<span class="qsm-ui-help"><?php esc_html_e( 'Comma separated list of domains. (i.e. example.com,abc.com)', 'quiz-master-next' ); ?></span>
					</div>
					<div class="qsm-contact-form-group qsm-phone-option qsm-ui-cf-opt qsm-ui-field is-wide">
						<label class="qsm-ui-field-label"><?php esc_html_e( 'Phone Pattern', 'quiz-master-next' ); ?></label>
						<input type="text" class="qsm-ui-input qsm-ui-input-sm" name="phone_pattern" value="{{data.phone_pattern}}" placeholder="E.g. [0-9]{5} [0-9]{5}">
						<span class="qsm-ui-help"><?php esc_html_e( 'Setup pattern for phone format. Examples: +1 [0-9]{5} [0-9]{5} for with country code, [0-9]{5} [0-9]{5} for without country code', 'quiz-master-next' ); ?></span>
					</div>
				</div>
				<?php // Nameless button: QSMContact.prepareFieldData() skips inputs without a name. ?>
				<div class="qsm-ui-cf-settings-foot">
					<button type="button" class="qsm-ui-btn qsm-ui-btn-sm qsm-ui-btn-primary qsm-ui-cf-settings-done"><?php esc_html_e( 'Done', 'quiz-master-next' ); ?></button>
				</div>
			</div>
		</div>
	</script>
	<?php
}
