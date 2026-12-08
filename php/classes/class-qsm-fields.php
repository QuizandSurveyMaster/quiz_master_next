<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * This class handles creating form fields based on supplied arrays
 *
 * @since 5.0.0
 */
class QSM_Fields {

	/**
	 * Whether the screen being rendered uses the admin UI kit layout.
	 *
	 * @var bool
	 * @since 12.0.0
	 */
	private static $ui_layout = false;

	/**
	 * Field keys that hold data rather than markup. An add-on may change them
	 * (add an option, a variable, a default) and the field still counts as Core's.
	 *
	 * @var array
	 * @since 12.0.0
	 */
	private static $ui_data_keys = array( 'options', 'variables', 'default', 'qsm_ui_core' );

	/**
	 * Turns the admin UI kit layout on or off for the screen being rendered.
	 *
	 * Only Core's own settings, unchanged by add-ons, use it, and only for field
	 * types that have a kit renderer (see `qsm_fields_ui_renderers`). Every other
	 * field keeps today's markup, even on the same tab.
	 *
	 * @since 12.0.0
	 * @param bool $enabled True to use the kit layout.
	 */
	public static function set_ui_layout( $enabled ) {
		self::$ui_layout = (bool) $enabled;
	}

	/**
	 * Fingerprint of a field's markup-relevant keys.
	 *
	 * @since 12.0.0
	 * @param array $field Field definition.
	 * @return string
	 */
	public static function ui_signature( $field ) {
		if ( ! is_array( $field ) ) {
			return '';
		}
		$field = array_diff_key( $field, array_flip( self::$ui_data_keys ) );
		if ( isset( $field['fields'] ) && is_array( $field['fields'] ) ) {
			foreach ( $field['fields'] as $key => $sub_field ) {
				$field['fields'][ $key ] = is_array( $sub_field ) ? array_diff_key( $sub_field, array_flip( self::$ui_data_keys ) ) : $sub_field;
			}
		}
		return md5( maybe_serialize( self::ui_signature_normalize( $field ) ) );
	}

	/**
	 * Replaces values serialize() can't handle (closures, objects) with their type.
	 *
	 * @since 12.0.0
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function ui_signature_normalize( $value ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				$value[ $key ] = self::ui_signature_normalize( $item );
			}
			return $value;
		}
		return is_object( $value ) ? 'object:' . get_class( $value ) : $value;
	}

	/**
	 * Whether a field is one of Core's settings that no add-on has changed.
	 *
	 * Core stamps its settings while it registers them (QSM_Install::register_default_settings).
	 * A field added by an add-on has no stamp. A Core field that an add-on changed
	 * through `qsm_register_settings_before` or `qsm_load_setting_fields_before`
	 * (new sub-fields, a different type, extra HTML) no longer matches its stamp.
	 *
	 * @since 12.0.0
	 * @param array $field Field definition.
	 * @return bool
	 */
	public static function is_core_field( $field ) {
		return is_array( $field ) && ! empty( $field['qsm_ui_core'] ) && self::ui_signature( $field ) === $field['qsm_ui_core'];
	}

	/**
	 * Returns the kit renderer for a field, or null when the field keeps today's markup.
	 *
	 * @since 12.0.0
	 * @param array $field   Field definition (defaults applied).
	 * @param bool  $is_core Result of is_core_field() on the field as registered, before defaults.
	 * @return callable|null
	 */
	private static function ui_renderer( $field, $is_core ) {
		if ( ! self::$ui_layout || ! $is_core ) {
			return null;
		}
		/**
		 * Kit renderers for QSM_Fields, keyed by field type.
		 *
		 * A renderer receives ( $field, $value ) and returns the field's kit HTML
		 * (for example a QSM_Admin_UI::field_row()). It must keep the field's
		 * name, id and saved value format, so saving and add-on JS work as today.
		 * Types without a renderer keep today's markup.
		 *
		 * @since 12.0.0
		 * @param array $renderers type => callable.
		 */
		$renderers = apply_filters( 'qsm_fields_ui_renderers', array() );
		if ( empty( $renderers[ $field['type'] ] ) || ! is_callable( $renderers[ $field['type'] ] ) ) {
			return null;
		}
		return $renderers[ $field['type'] ];
	}

	/**
	 * Cycles through the fields in the array and generates each field
	 *
	 * @since 5.0.0
	 * @param array $fields The array that contains the data for all fields
	 * @param array $settings The array that holds the settings for this section
	 */
	public static function generate_section( $fields, $section ) {
		global $mlwQuizMasterNext;
		global $wpdb;
		$result_page_fb_image = $mlwQuizMasterNext->pluginHelper->get_section_setting( 'quiz_text', 'result_page_fb_image' );
		// If nonce is correct, save settings
		if ( ( isset( $_POST['save_settings_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['save_settings_nonce'] ) ), 'save_settings' ) ) || ( isset( $_POST['set_global_default_settings_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['set_global_default_settings_nonce'] ) ), 'set_global_default_settings' ) ) ) {
			// Cycle through fields to retrieve all posted values
			$settings_array_before_update = $mlwQuizMasterNext->pluginHelper->get_quiz_setting( $section );
			$settings_array               = array();
			foreach ( $fields as $field ) {
				// Sanitize the values based on type
				$sanitized_value = '';
				if ( ( isset( $_POST[ $field['id'] ] ) && 'multiple_fields' !== $field['type'] ) || 'selectinput' == $field['type'] ) {
					switch ( $field['type'] ) {
						case 'text':
							$sanitized_value = esc_html( sanitize_text_field( wp_unslash( $_POST[ $field['id'] ] ) ) );
							break;

						case 'url':
							$sanitized_value = esc_url_raw( wp_unslash( $_POST[ $field['id'] ] ) );
							break;

						case 'checkbox':
							// Handle array values for randomness_order field (multiple checkboxes)
							if ( 'randomness_order' === $field['id'] && isset( $_POST[ $field['id'] ] ) && is_array( $_POST[ $field['id'] ] ) ) {
								$sanitized_array = array();
								$form_settings_array = qsm_sanitize_rec_array( wp_unslash( $_POST[ $field['id'] ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
								foreach ( $form_settings_array as $checkbox_value ) {
									// Sanitized each fields in loop
									$sanitized_array[] = sanitize_text_field( wp_unslash( $checkbox_value ) );
								}
								$sanitized_value = maybe_serialize( $sanitized_array );
							} else {
								$sanitized_value = isset( $_POST[ $field['id'] ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field['id'] ] ) ) : 0;
							}
							break;
						case 'date':
							$sanitized_value = sanitize_text_field( wp_unslash( $_POST[ $field['id'] ] ) );
							break;

						case 'number':
							$sanitized_value = intval( wp_unslash( $_POST[ $field['id'] ] ) );
							break;

						case 'editor':
							$sanitized_value = wp_kses_post( wp_unslash( $_POST[ $field['id'] ] ) );
							break;
						case 'selectinput':
							$sanitized_value                        = array();
							$category_select_key                    = isset( $_POST['category_select_key'] ) ? qsm_sanitize_rec_array( wp_unslash( $_POST['category_select_key'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
							$question_limit_key                     = isset( $_POST['question_limit_key'] ) ? qsm_sanitize_rec_array( wp_unslash( $_POST['question_limit_key'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
							$sanitized_value['category_select_key'] = $category_select_key;
							$sanitized_value['question_limit_key']  = $question_limit_key;
							$sanitized_value                        = maybe_serialize( $sanitized_value );
							break;
						default:
							$sanitized_value = sanitize_text_field( wp_unslash( $_POST[ $field['id'] ] ) );
							break;
					}
				}
				if ( 'multiple_fields' == $field['type'] ) {
					foreach ( $field['fields'] as $key => $value ) {
						switch ( $value['type'] ) {
							case 'url':
								$sanitized_value = isset( $_POST[ $key ] ) ? esc_url_raw( wp_unslash( $_POST[ $key ] ) ) : '';
								break;
							case 'checkbox':
								$sanitized_value = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : 0;
								break;
							case 'number':
								$sanitized_value = isset( $_POST[ $key ] ) ? intval( $_POST[ $key ] ) : '';
								break;
							case 'image':
								$sanitized_value = isset( $_POST[ $key ] ) ? esc_url_raw( wp_unslash( $_POST[ $key ] ) ) : '';
								break;
							default:
								$sanitized_value = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
								break;
						}
						$settings_array[ $key ] = $sanitized_value;
					}
				} else {
					$settings_array[ $field['id'] ] = $sanitized_value;
				}
			}

			$quiz_id = isset( $_GET['quiz_id'] ) ? intval( $_GET['quiz_id'] ) : 0;
			// Update the settings and show alert based on outcome
			$settings_array                             = wp_parse_args( $settings_array, $settings_array_before_update );
			$settings_array['contact_info_location']    = ! isset( $settings_array['contact_info_location'] ) || '' == $settings_array['contact_info_location'] ? $settings_array_before_update['contact_info_location'] : $settings_array['contact_info_location'];
			$settings_array['loggedin_user_contact']    = ! isset( $settings_array['loggedin_user_contact'] ) || '' == $settings_array['loggedin_user_contact'] ? $settings_array_before_update['loggedin_user_contact'] : $settings_array['loggedin_user_contact'];
			$settings_array['contact_disable_autofill'] = ! isset( $settings_array['contact_disable_autofill'] ) || '' == $settings_array['contact_disable_autofill'] ? $settings_array_before_update['contact_disable_autofill'] : $settings_array['contact_disable_autofill'];
			$settings_array['disable_first_page']       = ! isset( $settings_array['disable_first_page'] ) || '' == $settings_array['disable_first_page'] ? $settings_array_before_update['disable_first_page'] : $settings_array['disable_first_page'];
			$results                                    = $mlwQuizMasterNext->pluginHelper->update_quiz_setting( $section, $settings_array );
			if ( false !== $results ) {
				do_action( 'qsm_saved_quiz_settings', $quiz_id, $section, $settings_array );
				$get_updated_setting_data  = array_diff_assoc( $settings_array, $settings_array_before_update );
				$json_updated_setting_data = wp_json_encode( $get_updated_setting_data );
				$mlwQuizMasterNext->alertManager->newAlert( __( 'The settings has been updated successfully.', 'quiz-master-next' ), 'success' );
				$mlwQuizMasterNext->audit_manager->new_audit( 'Settings Have Been Edited', $quiz_id, $json_updated_setting_data );
				// update post_modified
				$datetime = current_time( 'Y-m-d H:i:s', 0 );
				$update   = array(
					'ID'            => get_the_ID(),
					'post_modified' => $datetime,
				);
				wp_update_post( $update );
			} else {
				$mlwQuizMasterNext->alertManager->newAlert( __( 'There was an error when updating the settings. Please try again.', 'quiz-master-next' ), 'error' );
			}
		}
		// Retrieve the settings for this section
		$settings = $mlwQuizMasterNext->pluginHelper->get_quiz_setting( $section );
		$settings = apply_filters( 'qsm_quiz_submission_section_before', $settings, $fields );

		if ( isset( $settings['form_type'] ) ) {
			$settings['form_type'] = 2 === intval( $settings['system'] ) ? 1 : $settings['form_type'];
		}
		if ( isset( $settings['result_page_fb_image'] ) && '' === $settings['result_page_fb_image'] ) {
			$settings['result_page_fb_image'] = '' !== $result_page_fb_image ? $result_page_fb_image : $settings['result_page_fb_image'];
		}
		?>
		<?php $current_tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : ''; ?>
		<form action="" method="post"<?php echo self::$ui_layout && 'text' === $current_tab ? ' class="qsm-ui-tt-labels-form"' : ''; ?><?php echo self::$ui_layout && 'options' === $current_tab ? ' class="qsm-ui-opt-form"' : ''; ?>>
			<?php
			wp_nonce_field( 'save_settings', 'save_settings_nonce' );
			if ( 'options' === $current_tab ) :
				// Kit classes only on the Options tab's kit layout; ids, classes and fields underneath stay the same.
				$kit      = self::$ui_layout;
				// Each row: section id, the fields' option_tab, tab label, intro headline, intro text.
				$sections = array();
				$rows     = array(
					array( 'qsm_general', 'general', __( 'General', 'quiz-master-next' ), __( 'Define the core behavior and rules of your quiz.', 'quiz-master-next' ), __( 'Choose the quiz type, grading method, answer logic, access rules, and overall experience settings.', 'quiz-master-next' ) ),
					array( 'quiz_submission', 'quiz_submission', __( 'Quiz submission', 'quiz-master-next' ), __( 'Control how and when users can submit their quiz.', 'quiz-master-next' ), __( 'Set time limits, response restrictions, attempt limits, retake rules, and what happens after submission.', 'quiz-master-next' ) ),
					array( 'display', 'display', __( 'Display', 'quiz-master-next' ), __( 'Customize how the quiz looks and behaves for users.', 'quiz-master-next' ), __( 'Control progress indicators, question layout, result visibility, page animations, and visual experience settings.', 'quiz-master-next' ) ),
					array( 'legacy', 'legacy', __( 'Legacy', 'quiz-master-next' ), __( 'Access legacy settings from older versions of QSM.', 'quiz-master-next' ), __( 'These options are deprecated and will be removed in a future update. Use newer settings available in other tabs.', 'quiz-master-next' ) ),
				);
				foreach ( $rows as $row ) {
					$sections[ $row[0] ] = array_combine( array( 'option_tab', 'label', 'headline', 'subheadline' ), array_slice( $row, 1 ) );
				}
				?>
				<div class="qsm-sub-tab-menu<?php echo $kit ? ' qsm-ui-opt-subtabs-bar' : ''; ?>"<?php echo $kit ? '' : ' style="display: inline-block;width: 100%;"'; ?>>
					<ul class="subsubsub<?php echo $kit ? ' qsm-ui-tabs qsm-ui-tabs-pill qsm-ui-opt-subtabs' : ''; ?>"<?php echo $kit ? ' role="tablist" aria-label="' . esc_attr__( 'Option sections', 'quiz-master-next' ) . '"' : ''; ?>>
						<?php
						$first = true;
						foreach ( $sections as $section_id => $section ) {
							$tab_attrs = '';
							if ( $kit ) {
								$tab_attrs = ' role="tab" id="' . esc_attr( 'qsm-opt-tab-' . $section_id ) . '" aria-controls="' . esc_attr( $section_id ) . '" aria-selected="' . ( $first ? 'true' : 'false' ) . '" tabindex="' . ( $first ? '0' : '-1' ) . '"';
							}
							?>
							<li<?php echo $kit ? ' class="qsm-ui-opt-subtab" role="presentation"' : ''; ?>>
								<a href="javascript:void(0)" data-id="<?php echo esc_attr( $section_id ); ?>" class="<?php echo $first ? 'current ' : ''; ?>quiz_style_tab<?php echo $kit ? ' qsm-ui-tab' : ''; ?>"<?php echo $tab_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>><?php echo esc_html( $section['label'] ); ?></a>
							</li>
							<?php
							$first = false;
						}
						?>
					</ul>
				</div>
				<?php
				$first = true;
				foreach ( $sections as $section_id => $section ) {
					?>
					<div id="<?php echo esc_attr( $section_id ); ?>" class="quiz_style_tab_content<?php echo $kit ? ' qsm-ui-opt-panel' : ''; ?>"<?php echo $first ? '' : ' style="display:none"'; ?><?php echo $kit ? ' role="tabpanel" aria-labelledby="' . esc_attr( 'qsm-opt-tab-' . $section_id ) . '"' : ''; ?>>
						<div class="qsm-tab-description<?php echo $kit ? ' qsm-ui-opt-intro' : ''; ?>">
							<p class="qsm-tab-description-headline<?php echo $kit ? ' qsm-ui-opt-intro-title' : ''; ?>">
								<?php echo esc_html( $section['headline'] ); ?>
							</p>
							<p class="qsm-tab-description-subheadline<?php echo $kit ? ' qsm-ui-opt-intro-text' : ''; ?>">
								<?php echo esc_html( $section['subheadline'] ); ?>
							</p>
						</div>
						<?php if ( 'legacy' === $section_id ) { ?>
							<p<?php echo $kit ? ' class="qsm-ui-opt-legacy-note"' : ''; ?>><?php esc_html_e( 'All the legacy options are deprecated and will be removed in upcoming version', 'quiz-master-next' ); ?></p>
						<?php } ?>
						<?php echo $kit ? '<div class="qsm-ui-card qsm-ui-opt-card">' : ''; ?>
						<table class="form-table<?php echo $kit ? ' qsm-ui-opt-table' : ''; ?>" style="width: 100%;"<?php echo $kit ? ' role="presentation"' : ''; ?>>
							<?php
							// Cycles through each field
							foreach ( $fields as $field ) {
								// Generate the field
								if ( isset( $field['option_tab'] ) && $section['option_tab'] === $field['option_tab'] ) {
									if ( 'legacy' !== $section_id && ! empty( $field['type'] ) && 'multiple_fields' === $field['type'] ) {
										self::generate_field( $field, $settings );
									} else {
										self::generate_field( $field, $settings[ $field['id'] ] );
									}
								}
							}
							?>
						</table>
						<?php echo $kit ? '</div>' : ''; ?>
					</div>
					<?php
					$first = false;
				}
				?>
				<?php
			elseif ( 'text' === $current_tab ) :
				// Kit classes only on the Text tab's kit layout; the markup, ids and classes underneath stay the same.
				$kit      = self::$ui_layout;
				$kit_cls  = function ( $class ) use ( $kit ) {
					return $kit ? ' ' . $class : '';
				};
				$sections = array(
					'text-button'              => __( 'Buttons', 'quiz-master-next' ),
					'text-validation-messages' => __( 'Validation Messages', 'quiz-master-next' ),
					'text-other'               => __( 'Other', 'quiz-master-next' ),
					'text-legacy'              => __( 'Legacy', 'quiz-master-next' ),
				);
				?>
				<div class="left-bar<?php echo esc_attr( $kit_cls( 'qsm-ui-tt-nav' ) ); ?>">
				<h2<?php echo $kit ? ' class="qsm-ui-tt-nav-title"' : ''; ?>><?php esc_html_e( 'Select Labels', 'quiz-master-next' ); ?></h2>
					<ul class="qsm-custom-label-left-menu-ul<?php echo esc_attr( $kit_cls( 'qsm-ui-tt-nav-list' ) ); ?>">
						<?php
						$first = true;
						foreach ( $sections as $section_id => $section_label ) {
							?>
							<li class="qsm-custom-label-left-menu<?php echo $first ? ' currentli' : ''; ?><?php echo esc_attr( $kit_cls( 'qsm-ui-tt-nav-item' ) ); ?>">
								<a href="javascript:void(0)" data-id="<?php echo esc_attr( $section_id ); ?>" class="<?php echo $first ? 'current ' : ''; ?>quiz_text_tab_custom<?php echo esc_attr( $kit_cls( 'qsm-ui-tt-nav-link' ) ); ?>">
									<?php echo esc_html( $section_label ); ?>
								</a>
							</li>
							<?php
							$first = false;
						}
						?>
					</ul>
				</div>
				<div class="right-bar<?php echo esc_attr( $kit_cls( 'qsm-ui-tt-editor qsm-ui-tt-labels-body' ) ); ?>">
					<?php
					$first = true;
					foreach ( $sections as $section_id => $section_label ) {
						?>
						<div id="<?php echo esc_attr( $section_id ); ?>" class="quiz_style_tab_content<?php echo $first ? ' qsm-text-content' : ''; ?><?php echo esc_attr( $kit_cls( 'qsm-ui-tt-label-section' ) ); ?>"<?php echo $first ? '' : ' style="display:none"'; ?>>
						<h2<?php echo $kit ? ' class="qsm-ui-tt-editor-title"' : ''; ?>><?php echo esc_html( $section_label ); ?></h2>
						<?php if ( 'text-legacy' === $section_id ) { ?>
							<p<?php echo $kit ? ' class="qsm-ui-tt-legacy-note"' : ''; ?>><?php esc_html_e( 'All the legacy options are deprecated and will be removed in upcoming version', 'quiz-master-next' ); ?></p>
						<?php } ?>
							<table class="form-table<?php echo esc_attr( $kit_cls( 'qsm-ui-tt-label-table' ) ); ?>"<?php echo $kit ? ' role="presentation"' : ''; ?>>
							<?php
							// Cycles through each field
							foreach ( $fields as $field ) {
								// Generate the field
								if ( isset( $field['option_tab'] ) && $section_id === $field['option_tab'] ) {
									self::generate_field( $field, $settings[ $field['id'] ] );
								}
							}
							?>
							</table>
						</div>
						<?php
						$first = false;
					}
					?>
				</div>
				<?php
			else :
				foreach ( $fields as  $field ) {
					self::generate_field( $field, $settings[ $field['id'] ] );
				}
			endif;
			?>
			<?php
			$kit_text    = self::$ui_layout && 'text' === $current_tab;
			$kit_options = self::$ui_layout && 'options' === $current_tab;
			?>
			<div class="option-page-option-tab-footer<?php echo $kit_text ? ' qsm-ui-tt-labels-foot' : ''; ?><?php echo $kit_options ? ' qsm-ui-opt-savebar' : ''; ?>">
				<div id="footer-bar-notice" class="footer-bar-notice">
					<?php $mlwQuizMasterNext->alertManager->showAlerts(); ?>
				</div>
				<div class="result-tab-footer-buttons">
					<?php if ( isset( $_GET['tab'], $_GET['page'] ) && 'options' == sanitize_text_field( wp_unslash( $_GET['tab'] ) ) && sanitize_text_field( wp_unslash( $_GET['page'] ) ) == 'mlw_quiz_options' ) { ?>
						<a class="<?php echo $kit_options ? 'qsm-ui-btn' : 'button-secondary qsm-common-button-styles'; ?>" id="qsm-blobal-settings" href="javascript:void(0)" ><?php esc_html_e( 'Reset to Defaults', 'quiz-master-next' ); ?></a>
					<?php } ?>
					<button class="<?php echo $kit_text || $kit_options ? 'qsm-ui-btn qsm-ui-btn-primary' : 'button-primary qsm-common-button-styles'; ?>" type="submit"> <?php esc_html_e( 'Save Changes', 'quiz-master-next' ); ?></button>
				</div>
			</div>
		</form>
		<?php
	}

	/**
	 * Prepares the field and calls the correct generate field function based on field's type
	 *
	 * @since 5.0.0
	 * @param array $field The array that contains the data for the input field
	 * @param mixed $value The current value of the setting
	 * @return bool False if the field is invalid, true if successful
	 */
	public static function generate_field( $field, $value ) {
		// Load default
		$defaults = array(
			'id'        => null,
			'label'     => '',
			'type'      => '',
			'options'   => array(),
			'variables' => array(),
		);
		$is_core  = self::$ui_layout && self::is_core_field( $field );
		$field    = wp_parse_args( $field, $defaults );

		// If id is not valid, return false
		if ( ( is_null( $field['id'] ) || empty( $field['id'] ) ) && 'multiple_fields' !== $field['type'] ) {
			return false;
		}
		// If type is empty, assume text
		if ( empty( $field['type'] ) ) {
			$field['type'] = 'text';
		}

		// Core's own settings on a kit screen. The row stays a <tr> of the same
		// form-table, so add-on rows on the same tab and `closest( 'tr' )` lookups keep working.
		$renderer = self::ui_renderer( $field, $is_core );
		if ( $renderer ) {
			self::render_ui_row( $renderer, $field, $value );
			return true;
		}

		// Prepare function to call for field type
		$method = "generate_{$field["type"]}_field";
		self::$method( $field, $value );

		return true;
	}

	/**
	 * Prints a kit renderer's output as a full-width row of the same form-table.
	 *
	 * A renderer returns the HTML, or array( 'html' => ..., 'row_class' => ..., 'row_style' => ... ) to keep
	 * the classes and the inline display of the row the legacy markup had (scripts toggle them).
	 *
	 * @param callable $renderer The renderer from the qsm_fields_ui_renderers filter.
	 * @param array    $field    The field, with defaults applied.
	 * @param mixed    $value    The current value of the setting.
	 */
	private static function render_ui_row( $renderer, $field, $value ) {
		$row_id    = 'multiple_fields' === $field['type'] ? '' : $field['id'];
		$output    = call_user_func( $renderer, $field, $value );
		$row_class = '';
		$row_style = '';
		if ( is_array( $output ) ) {
			$row_class = isset( $output['row_class'] ) ? (string) $output['row_class'] : '';
			$row_style = isset( $output['row_style'] ) ? (string) $output['row_style'] : '';
			$output    = isset( $output['html'] ) ? (string) $output['html'] : '';
		}
		$attrs = ' class="' . esc_attr( trim( 'qsm-ui qsm-ui-fields-tr ' . $row_class ) ) . '"';
		if ( $row_id ) {
			$attrs .= ' data-qsm-field="' . esc_attr( $row_id ) . '"';
		}
		if ( '' !== $row_style ) {
			$attrs .= ' style="' . esc_attr( $row_style ) . '"';
		}
		echo '<tr' . $attrs . '><td colspan="2">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		echo $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- kit renderers return escaped HTML
		echo '</td></tr>';
	}

	/**
	 * Generate multiple fields
	 *
	 * @since 8.1.17
	 * @param array $fields The array that contains the data for all fields
	 * @param array $settings The array that holds the settings for this section
	 */
	public static function generate_multiple_fields_field( $fields, $value ) {
		?>
		<tr valign="top" class="<?php echo ! empty( $fields['container_class'] ) ? esc_attr( $fields['container_class'] ) : ''; ?>">
			<th scope="row" class="qsm-opt-tr">
				<label><?php echo wp_kses_post( $fields['label'] ); ?></label>
				<?php if ( isset( $fields['tooltip'] ) && '' !== $fields['tooltip'] ) { ?>
				<span class="dashicons dashicons-editor-help qsm-tooltips-icon">
					<span class="qsm-tooltips"><?php echo wp_kses_post( $fields['tooltip'] ); ?></span>
				</span>
				<?php } ?>
			</th>
			<td>
				<?php
				foreach ( $fields['fields'] as $key => $field ) {
					if ( isset( $value[ $key ] ) ) {
						?>
						<fieldset class="buttonset buttonset-hide" data-hide='1' id="<?php echo esc_attr( $key ); ?>">
						<?php
						if ( ! empty( $field['prefix_text'] ) ) {
							echo wp_kses_post( $field['prefix_text'] );
						}
						switch ( $field['type'] ) {
							case 'checkbox':
								foreach ( $field['options'] as $option ) {
									?>
									<label class="qsm-option-label" for="<?php echo esc_attr( $key . '-' . $option['value'] ); ?>">
										<input type="checkbox" id="<?php echo esc_attr( $key . '-' . $option['value'] ); ?>"
											name="<?php echo esc_attr( $key ); ?>" <?php checked( $option['value'], $value[ $key ] ); ?>
											value="<?php echo esc_attr( $option['value'] ); ?>" />
										<?php echo isset( $option['label'] ) ? wp_kses_post( $option['label'] ) : ''; ?>
									</label>
									<?php
								}
								break;
							case 'radio':
								foreach ( $field['options'] as $option ) {
									$isDisabled = isset( $option['disable'] ) && 1 == $option['disable'] ? ' disabled ' : '';
									?>
									<label class="qsm-option-label" for="<?php echo esc_attr( $key . '-' . $option['value'] ); ?>">
										<input type="radio" id="<?php echo esc_attr( $key . '-' . $option['value'] ); ?>" name="<?php echo esc_attr( $key ); ?>" <?php echo esc_attr( $isDisabled ); ?> <?php checked( $option['value'], $value[ $key ] ); ?> value="<?php echo esc_attr( $option['value'] ); ?>" />
										<?php
										$allowed_tags          = wp_kses_allowed_html( 'post' );
										$allowed_tags['input'] = array(
											'class' => 1,
											'id'    => 1,
											'type'  => 1,
											'name'  => 1,
											'value' => 1,
										);
										echo isset( $option['label'] ) ? wp_kses( $option['label'], $allowed_tags ) : '';
										?>
									</label>
									<?php
								}
								break;
							case 'date':
								?>
								<input autocomplete="off" class="qsm-date-picker" type="text" placeholder="<?php echo ! empty( $field['placeholder'] ) ? esc_attr( $field['placeholder'] ) : ''; ?>" id="<?php echo esc_attr( $key ); ?>-input" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value[ $key ] ); ?>" />
								<?php
								break;
							case 'number':
								?>
								<input class="small-text" type="number" placeholder="<?php echo ! empty( $field['placeholder'] ) ? esc_attr( $field['placeholder'] ) : ''; ?>" step="1" min="<?php echo ! empty( $field['min'] ) ? esc_attr( $field['min'] ) : 0; ?>" id="<?php echo esc_attr( $key ); ?>-input" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value[ $key ] ); ?>" />
								<?php
								break;
							case 'textarea':
								?>
								<textarea placeholder="<?php echo ! empty( $field['placeholder'] ) ? esc_attr( $field['placeholder'] ) : ''; ?>" id="<?php echo esc_attr( $key ); ?>-input" name="<?php echo esc_attr( $key ); ?>"><?php echo esc_attr( $value[ $key ] ); ?></textarea>
								<?php
								break;
							case 'image':
								?>
								<div class="qsm-image-field">
									<input placeholder="<?php echo ! empty( $field['placeholder'] ) ? esc_attr( $field['placeholder'] ) : ''; ?>" type="text" class="qsm-image-input" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value[ $key ] ); ?>">
									<a class="qsm-image-btn button" class="button"><span class="dashicons dashicons-format-image"></span> <?php echo esc_html( $field['button_label'] ); ?></a>
								</div>
								<?php
								break;
							case 'select':
								?>
								<select name="<?php echo esc_attr( $key ); ?>" id="<?php echo esc_attr( $key ); ?>-select">
									<?php
									foreach ( $field['options'] as $option ) {
										?>
										<option <?php selected( $option['value'], $value[ $key ] ); ?> value="<?php echo esc_attr( $option['value'] ); ?>"><?php echo wp_kses_post( $option['label'] ); ?></option>
										<?php
									}
									?>
								</select>
								<?php
								break;
							default:
								?>
								<input type="text" placeholder="<?php echo ! empty( $field['placeholder'] ) ? esc_attr( $field['placeholder'] ) : ''; ?>" id="<?php echo esc_attr( $key ); ?>-input" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value[ $key ] ); ?>" />
								<?php
								break;
						}
						if ( ! empty( $field['suffix_text'] ) ) {
							echo wp_kses_post( $field['suffix_text'] );
						}
						?>
						</fieldset>
						<?php
					}
				}
				if ( isset( $fields['help'] ) && '' !== $fields['help'] ) {
					?>
				<span class="qsm-opt-desc"><?php echo wp_kses_post( $fields['help'] ); ?></span>
				<?php } ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Generates a text field
	 *
	 * @since 5.0.0
	 * @param array $field The array that contains the data for the input field
	 * @param mixed $value The current value of the setting
	 */
	public static function generate_text_field( $field, $value ) {
		?>
		<tr valign="top">
			<th scope="row" class="qsm-opt-tr">
				<label for="<?php echo esc_attr( $field['id'] ); ?>"><?php echo wp_kses_post( $field['label'] ); ?></label>
				<?php if ( isset( $field['tooltip'] ) && '' !== $field['tooltip'] ) { ?>
				<span class="dashicons dashicons-editor-help qsm-tooltips-icon">
					<span class="qsm-tooltips"><?php echo wp_kses_post( $field['tooltip'] ); ?></span>
				</span>
				<?php } ?>
			</th>
			<td>
				<input type="text" id="<?php echo esc_attr( $field['id'] ); ?>" name="<?php echo esc_attr( $field['id'] ); ?>" value="<?php echo esc_attr( $value ); ?>" />
				<?php if ( isset( $field['help'] ) && '' !== $field['help'] ) { ?>
				<span class="qsm-opt-desc"><?php echo wp_kses_post( $field['help'] ); ?></span>
				<?php } ?>
			</td>
		</tr>
		<?php
	}
	/**
	 * Generates a text field
	 *
	 * @since 5.0.0
	 * @param array $field The array that contains the data for the input field
	 * @param mixed $value The current value of the setting
	 */
	public static function generate_url_field( $field, $value ) {
		?>
		<tr valign="top">
			<th scope="row" class="qsm-opt-tr">
				<label for="<?php echo esc_attr( $field['id'] ); ?>"><?php echo wp_kses_post( $field['label'] ); ?></label>
				<?php if ( isset( $field['tooltip'] ) && '' !== $field['tooltip'] ) { ?>
				<span class="dashicons dashicons-editor-help qsm-tooltips-icon">
					<span class="qsm-tooltips"><?php echo wp_kses_post( $field['tooltip'] ); ?></span>
				</span>
				<?php } ?>
			</th>
			<td>
				<input type="url" id="<?php echo esc_attr( $field['id'] ); ?>" name="<?php echo esc_attr( $field['id'] ); ?>"
					value="<?php echo esc_url( $value ); ?>" />
				<?php if ( isset( $field['help'] ) && '' !== $field['help'] ) { ?>
				<span class="qsm-opt-desc"><?php echo wp_kses_post( $field['help'] ); ?></span>
				<?php } ?>
			</td>
		</tr>
		<?php
	}

	public static function generate_select_page_field( $field, $value ) {
		?>
		<tr valign="top">
			<th scope="row" class="qsm-opt-tr">
				<label for="<?php echo esc_attr( $field['id'] ); ?>"><?php echo wp_kses_post( $field['label'] ); ?></label>
				<?php if ( isset( $field['tooltip'] ) && '' !== $field['tooltip'] ) { ?>
				<span class="dashicons dashicons-editor-help qsm-tooltips-icon">
					<span class="qsm-tooltips"><?php echo wp_kses_post( $field['tooltip'] ); ?></span>
				</span>
				<?php } ?>
			</th>
			<td>
				<select id="<?php echo esc_attr( $field['id'] ); ?>" name="<?php echo esc_attr( $field['id'] ); ?>">
					<option value="">Select Page</option>
					<?php
					$pages = get_pages();
					foreach ( $pages as $page ) {
						?>
					<option value="<?php echo esc_url( get_page_link( $page->ID ) ); ?>"
						<?php selected( $value, get_page_link( $page->ID ) ); ?>><?php echo wp_kses_post( $page->post_title ); ?></option>;
					<?php } ?>
				</select>
				<?php if ( isset( $field['help'] ) && '' !== $field['help'] ) { ?>
				<span class="qsm-opt-desc"><?php echo wp_kses_post( $field['help'] ); ?></span>
				<?php } ?>
				<br />
				<strong style="color: red;">Note: </strong><?php echo isset( $field['note'] ) ? wp_kses_post( $field['note'] ) : ''; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Generates a textarea field using the WP Editor
	 *
	 * @since 5.0.0
	 * @param array $field The array that contains the data for the input field
	 * @param mixed $value The current value of the setting
	 */
	public static function generate_editor_field( $field, $value ) {
		?>
		<tr>
			<th scope="row">
				<label for="<?php echo esc_attr( $field['id'] ); ?>"><?php echo wp_kses_post( $field['label'] ); ?></label>
					<?php
					if ( is_array( $field['variables'] ) ) {
						?>
					<br>
					<p><?php esc_html_e( 'Allowed Variables:', 'quiz-master-next' ); ?></p>
						<?php
						foreach ( $field['variables'] as $variable ) {
							?>
					<p style="margin: 2px 0">- <?php echo wp_kses_post( $variable ); ?></p>
							<?php
						}
					}
					?>
				</label>
			</th>
			<td>
				<?php
				wp_editor(
					htmlspecialchars_decode( $value, ENT_QUOTES ),
					$field['id'],
					array(
						'tinymce' => true,
					)
				);
				?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Generates a date field
	 *
	 * @since 5.0.0
	 * @param array $field The array that contains the data for the input field
	 * @param mixed $value The current value of the setting
	 */
	public static function generate_date_field( $field, $value ) {
		?>
		<tr valign="top">
			<th scope="row" class="qsm-opt-tr">
				<label for="<?php echo esc_attr( $field['id'] ); ?>"><?php echo wp_kses_post( $field['label'] ); ?></label>
				<?php if ( isset( $field['tooltip'] ) && '' !== $field['tooltip'] ) { ?>
				<span class="dashicons dashicons-editor-help qsm-tooltips-icon">
					<span class="qsm-tooltips"><?php echo wp_kses_post( $field['tooltip'] ); ?></span>
				</span>
				<?php } ?>
			</th>
			<td class="<?php echo esc_attr( $field['id'] ); ?>">
				<?php if ( isset( $field['ph_text'] ) && '' !== $field['ph_text'] ) { ?>
				<span class="qsm-ph_text"><?php echo wp_kses_post( $field['ph_text'] ); ?></span>
				<?php } ?>
				<input class="qsm-date-picker" autocomplete="off" type="text" id="<?php echo esc_attr( $field['id'] ); ?>" name="<?php echo esc_attr( $field['id'] ); ?>" value="<?php echo esc_attr( $value ); ?>" />
				<?php if ( isset( $field['help'] ) && '' !== $field['help'] ) { ?>
				<span class="qsm-opt-desc"><?php echo wp_kses_post( $field['help'] ); ?></span>
				<?php } ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Generates a number field
	 *
	 * @since 5.0.0
	 * @param array $field The array that contains the data for the input field
	 * @param mixed $value The current value of the setting
	 */
	public static function generate_number_field( $field, $value ) {
		global $mlwQuizMasterNext;
		$limit_category_checkbox = $mlwQuizMasterNext->pluginHelper->get_section_setting( 'quiz_options', 'limit_category_checkbox' );
		$display                 = '';
		if ( ! empty( $limit_category_checkbox ) && 'question_per_category' == $field['id'] ) {
			$display = "style='display:none;'";
		}
		$prefix_text = isset( $field['prefix_text'] ) ? $field['prefix_text'] . ' ' : '';
		$suffix_text = isset( $field['suffix_text'] ) ? ' ' . $field['suffix_text'] : '';
		?>
		<tr class="<?php echo ! empty( $field['container_class'] ) ? esc_attr( $field['container_class'] ) : ''; ?>" <?php echo esc_html( $display ); ?>>
			<th scope="row" class="qsm-opt-tr">
				<label for="<?php echo esc_attr( $field['id'] ); ?>"><?php echo wp_kses_post( $field['label'] ); ?></label>
				<?php if ( isset( $field['tooltip'] ) && '' !== $field['tooltip'] ) { ?>
				<span class="dashicons dashicons-editor-help qsm-tooltips-icon">
					<span class="qsm-tooltips"><?php echo wp_kses_post( $field['tooltip'] ); ?></span>
				</span>
				<?php } ?>
			</th>
			<td>
				<?php echo wp_kses_post( $prefix_text ); ?><input class="small-text" type="number" step="1" min="<?php echo ! empty( $field['min'] ) ? esc_attr( $field['min'] ) : 0; ?>" id="<?php echo esc_attr( $field['id'] ); ?>" name="<?php echo esc_attr( $field['id'] ); ?>" value="<?php echo esc_attr( $value ); ?>" /><?php echo wp_kses_post( $suffix_text ); ?>
				<?php if ( isset( $field['help'] ) && '' !== $field['help'] ) { ?>
				<span class="qsm-opt-desc"><?php echo wp_kses_post( $field['help'] ); ?></span>
				<?php } ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Generates radio inputs
	 *
	 * @since 5.0.0
	 * @param array $field The array that contains the data for the input field
	 * @param mixed $value The current value of the setting
	 */
	public static function generate_radio_field( $field, $value ) {
		$show_option = isset( $field['show_option'] ) ? $field['show_option'] : '';
		$class       = $show_option ? $show_option . ' hidden qsm_hidden_tr' : '';
		if ( ! empty( $field['container_class'] ) ) {
			$class .= ' ' . $field['container_class'];
		}
		?>
		<tr valign="top" class="<?php echo esc_attr( $class ); ?>" >
			<th scope="row" class="qsm-opt-tr">
				<label for="<?php echo esc_attr( $field['id'] ); ?>"><?php echo wp_kses_post( $field['label'] ); ?></label>
				<?php if ( isset( $field['tooltip'] ) && '' !== $field['tooltip'] ) { ?>
				<span class="dashicons dashicons-editor-help qsm-tooltips-icon">
					<span class="qsm-tooltips"><?php echo wp_kses_post( $field['tooltip'] ); ?></span>
				</span>
				<?php } ?>
			</th>
			<td>
				<fieldset class="buttonset buttonset-hide" data-hide='1'>
					<?php
					foreach ( $field['options'] as $option ) {
						?>
						<label for="<?php echo esc_attr( $field['id'] . '-' . $option['value'] ); ?>">
						<input type="radio" id="<?php echo esc_attr( $field['id'] . '-' . $option['value'] ); ?>" name="<?php echo esc_attr( $field['id'] ); ?>" <?php checked( $option['value'], $value ); ?> value="<?php echo esc_attr( $option['value'] ); ?>" />
						<?php echo wp_kses_post( $option['label'] ); ?></label>
						<?php
					}
					?>
				</fieldset>
				<?php if ( isset( $field['help'] ) && '' !== $field['help'] ) { ?>
				<span class="qsm-opt-desc"><?php echo wp_kses_post( $field['help'] ); ?></span>
				<?php } ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Generates radio inputs
	 *
	 * @since 5.0.0
	 * @param array $field The array that contains the data for the input field
	 * @param mixed $value The current value of the setting
	 */
	public static function generate_select_field( $field, $value ) {
		$show_option = isset( $field['show_option'] ) ? $field['show_option'] : '';
		$class       = $show_option ? $show_option : '';
		?>
		<tr valign="top" class="<?php echo esc_attr( $class ); ?>">
			<th scope="row" class="qsm-opt-tr">
				<label for="<?php echo esc_attr( $field['id'] ); ?>"><?php echo wp_kses_post( $field['label'] ); ?></label>
				<?php if ( isset( $field['tooltip'] ) && '' !== $field['tooltip'] ) { ?>
				<span class="dashicons dashicons-editor-help qsm-tooltips-icon">
					<span class="qsm-tooltips"><?php echo wp_kses_post( $field['tooltip'] ); ?></span>
				</span>
				<?php } ?>
			</th>
			<td>
				<select name="<?php echo esc_attr( $field['id'] ); ?>">
					<?php
					foreach ( $field['options'] as $option ) {
						?>
						<option <?php selected( $option['value'], $value ); ?> value="<?php echo esc_attr( $option['value'] ); ?>"><?php echo wp_kses_post( $option['label'] ); ?></option>
						<?php
					}
					?>
				</select>
				<?php if ( isset( $field['help'] ) && '' !== $field['help'] ) { ?>
				<span class="qsm-opt-desc"><?php echo wp_kses_post( $field['help'] ); ?></span>
				<?php } ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Generates category checkbox
	 *
	 * @since 6.4.8
	 * @param array $field The array that contains the data for the input field
	 * @param mixed $value The current value of the setting
	 */
	public static function generate_category_field( $field, $value ) {
		global $wpdb, $mlwQuizMasterNext;
		$quiz_id                 = isset( $_GET['quiz_id'] ) ? sanitize_text_field( wp_unslash( $_GET['quiz_id'] ) ) : 0;
		$explode_cat             = explode( ',', $value );
		$limit_category_checkbox = $mlwQuizMasterNext->pluginHelper->get_section_setting( 'quiz_options', 'limit_category_checkbox' );
		$question_per_category   = $mlwQuizMasterNext->pluginHelper->get_section_setting( 'quiz_options', 'question_per_category' );
		?>
		<tr valign="top" <?php echo ! empty( $limit_category_checkbox ) || empty( $question_per_category ) ? 'style="display:none;"' : ''; ?> class="qsm-category-list-row">
			<th scope="row" class="qsm-opt-tr">

			</th>
			<td>
				<label for="qsm-option-<?php echo esc_attr( $field['id'] ); ?>"><strong><?php echo wp_kses_post( $field['label'] ); ?></strong></label>
				<?php
				$categories      = QSM_Questions::get_quiz_categories( $quiz_id );
				$categories_tree = ( isset( $categories['tree'] ) ? $categories['tree'] : array() );
				$questions       = QSM_Questions::load_questions_by_pages( $quiz_id );
				$cat_array       = array();
				if ( $questions ) {
					$multiple_category_system = false;
					// check if multiple category is enabled.
					$enabled = get_option( 'qsm_multiple_category_enabled' );
					if ( $enabled && 'cancelled' !== $enabled ) {
						$multiple_category_system = true;
					}
					foreach ( $questions as $single_question ) {
						if ( ! $multiple_category_system ) {
							$cat_array[] = $single_question['category'];
						}
					}
					$cat_array = array_unique( $cat_array );
					if ( $cat_array || $categories_tree ) {
						?>
						<select class="category_selection_random" multiple="" id="qsm-option-<?php echo esc_attr( $field['id'] ); ?>">
							<?php
							if ( $multiple_category_system ) {
								echo wp_kses(
									self::get_category_hierarchical_options( $categories_tree, $explode_cat ),
									array(
										'option' => array(
											'value'     => true,
											'selected'  => true,
											'aria-label' => true,
										),
									)
								);
							} else {
								foreach ( $cat_array as $single_cat ) {
									?>
									<option <?php echo in_array( $single_cat, $explode_cat, true ) ? 'selected' : ''; ?> value="<?php echo esc_attr( $single_cat ); ?>"><?php echo wp_kses_post( $single_cat ); ?></option>
									<?php
								}
							}
							?>
						</select>
						<?php
					} else {
						echo 'No category found.';
					}
				} else {
					echo 'No catergory found.';
				}
				?>
				<input type="hidden" class="catergory_comma_values" name="<?php echo esc_attr( $field['id'] ); ?>"
					value='<?php echo esc_attr( $value ); ?>'>
				<?php if ( isset( $field['help'] ) && '' !== $field['help'] ) { ?>
				<span class="qsm-opt-desc"><?php echo wp_kses_post( $field['help'] ); ?></span>
				<?php } ?>
			</td>
		</tr>
		<?php
	}

	public static function get_category_hierarchical_options( $categories = array(), $selected = array(), $depth = 0 ) {
		$options = '';
		if ( empty( $categories ) ) {
			return $options;
		}

		$selected_ints = array_map( 'intval', (array) $selected );
		$indent        = str_repeat( '&nbsp;', max( 0, intval( $depth ) ) * 3 );

		foreach ( $categories as $cat ) {
			$term_id      = isset( $cat->term_id ) ? intval( $cat->term_id ) : 0;
			$is_selected  = in_array( $term_id, $selected_ints, true );
			$selected_attr = selected( $is_selected, true, false );
			$label         = $indent . esc_html( $cat->name );
			$options      .= sprintf(
				'<option value="%1$s"%2$s>%3$s</option>',
				esc_attr( $term_id ),
				$selected_attr,
				$label
			);
			if ( ! empty( $cat->children ) ) {
				$options .= self::get_category_hierarchical_options( $cat->children, $selected_ints, $depth + 1 );
			}
		}

		return $options;
	}

	/**
	 * @since 7.0
	 * @param Array  $field
	 * @param String $value
	 *
	 * Generate the hide show div
	 */
	public static function generate_hide_show_field( $field, $value ) {
		?>
		<tr valign="top">
			<th scope="row" class="qsm-opt-tr">
				<a href="javascript:void(0)" id="<?php echo esc_attr( $field['id'] ); ?>"><?php echo esc_attr( $field['label'] ); ?></a>
				<?php if ( isset( $field['tooltip'] ) && '' !== $field['tooltip'] ) { ?>
				<span class="dashicons dashicons-editor-help qsm-tooltips-icon">
					<span class="qsm-tooltips"><?php echo wp_kses_post( $field['tooltip'] ); ?></span>
				</span>
				<?php } ?>
			</th>
			<td>
				<?php if ( isset( $field['help'] ) && '' !== $field['help'] ) { ?>
				<span class="qsm-opt-desc"><?php echo wp_kses_post( $field['help'] ); ?></span>
				<?php } ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Generates h2 tag for label
	 *
	 * @since 7.0.0
	 * @param array $field The array that contains the data for the input field
	 * @param mixed $value The current value of the setting
	 */
	public static function generate_section_heading_field( $field, $value ) {
		?>
		<tr valign="top">
			<th scope="row">
				<h2 class="section_heading"><?php echo wp_kses_post( $field['label'] ); ?></h2>
			</th>
			<td>
			</td>
		</tr>
		<?php
	}
	/**
	 * Generates checkbox inputs
	 *
	 * @since 7.1.10
	 * @param array $checkbox_field The array that contains the data for the input field
	 * @param mixed $value The current value of the setting
	 */
	public static function generate_checkbox_field( $checkbox_field, $value ) {
		$show_option = isset( $checkbox_field['show_option'] ) ? $checkbox_field['show_option'] : '';
		global $mlwQuizMasterNext;
		$score_roundoff = $mlwQuizMasterNext->pluginHelper->get_section_setting( 'quiz_options', $checkbox_field['id'] );

		// Handle randomness_order field with array values and backward compatibility
		if ( 'randomness_order' == $checkbox_field['id'] ) {
			$selected_values = $mlwQuizMasterNext->pluginHelper->qsm_get_randomization_modes( $value );
		}

		$class = '';
		if ( 'form_type_1' != $show_option ) {
			$class = $show_option ? $show_option . ' hidden qsm_hidden_tr qsm_hidden_tr_gradingsystem' : '';
		}
		$class .= isset( $checkbox_field['id'] ) ? ' ' . $checkbox_field['id'] : '';
		?>
		<tr class="<?php echo esc_attr( $class ); ?>">
			<th scope="row" class="qsm-opt-tr">
				<label for="<?php echo esc_attr( $checkbox_field['id'] ); ?>"><?php echo wp_kses_post( $checkbox_field['label'] ); ?></label>
				<?php if ( isset( $checkbox_field['tooltip'] ) && '' !== $checkbox_field['tooltip'] ) { ?>
				<span class="dashicons dashicons-editor-help qsm-tooltips-icon">
					<span class="qsm-tooltips"><?php echo wp_kses_post( $checkbox_field['tooltip'] ); ?></span>
				</span>
				<?php } ?>
			</th>
			<td>
				<fieldset class="buttonset buttonset-hide" data-hide='1'>
					<?php if ( isset( $checkbox_field['ph_text'] ) && '' !== $checkbox_field['ph_text'] ) { ?>
						<span><?php echo wp_kses_post( $checkbox_field['ph_text'] ); ?></span>
					<?php } ?>
					<?php
					foreach ( $checkbox_field['options'] as $option ) {
						// Determine if this option should be checked
						$is_checked = false;
						if ( 'randomness_order' == $checkbox_field['id'] ) {
							// For randomness_order, check against string values (new format)
							$is_checked = in_array( $option['value'], $selected_values, true );
						} else {
							$is_checked = ( $option['value'] == $score_roundoff );
						}

						// Set name attribute - only use array format for randomness_order
						$name_attr = ( 'randomness_order' == $checkbox_field['id'] ) ? $checkbox_field['id'] . '[]' : $checkbox_field['id'];
						?>
						<label for="<?php echo esc_attr( $checkbox_field['id'] . '-' . $option['value'] ); ?>">
							<input type="checkbox" id="<?php echo esc_attr( $checkbox_field['id'] . '-' . $option['value'] ); ?>"
								name="<?php echo esc_attr( $name_attr ); ?>" <?php checked( $is_checked ); ?>
								value="<?php echo esc_attr( $option['value'] ); ?>" />
							<?php echo isset( $option['label'] ) ? wp_kses_post( $option['label'] ) : ''; ?>
						</label>
						<?php
					}
					?>
				</fieldset>
				<?php if ( isset( $checkbox_field['help'] ) && '' !== $checkbox_field['help'] ) { ?>
				<span class="qsm-opt-desc"><?php echo wp_kses_post( $checkbox_field['help'] ); ?></span>
				<?php } ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Generates toggle inputs
	 *
	 * @since 10.0.0
	 * @param array $field The array that contains the data for the input field
	 * @param mixed $value The current value of the setting
	 */
	public static function generate_toggle_field( $field, $value ) {
		$show_option = isset( $field['show_option'] ) ? $field['show_option'] : '';
		global $mlwQuizMasterNext;
		$class = '';
		if ( 'form_type_1' != $show_option ) {
			$class = $show_option ? $show_option . ' hidden qsm_hidden_tr qsm_hidden_tr_gradingsystem' : '';
		}
		$class .= isset( $field['id'] ) ? ' ' . $field['id'] : '';
		?>
		<tr class="<?php echo esc_attr( $class ); ?>">
			<th scope="row" class="qsm-opt-tr">
				<label for="<?php echo esc_attr( $field['id'] ); ?>"><?php echo wp_kses_post( $field['label'] ); ?></label>
				<?php if ( isset( $field['tooltip'] ) && '' !== $field['tooltip'] ) { ?>
				<span class="dashicons dashicons-editor-help qsm-tooltips-icon">
					<span class="qsm-tooltips"><?php echo wp_kses_post( $field['tooltip'] ); ?></span>
				</span>
				<?php } ?>
			</th>
			<td>
				<fieldset class="buttonset buttonset-hide" data-hide='1'>
					<?php if ( isset( $field['ph_text'] ) && '' !== $field['ph_text'] ) { ?>
						<span><?php echo wp_kses_post( $field['ph_text'] ); ?></span>
					<?php } ?>
					<?php
					foreach ( $field['options'] as $option ) {
						?>
						<label for="<?php echo esc_attr( $field['id'] . '-' . $option['value'] ); ?>" class="qsm-create-quiz-switch-label">
							<input type="checkbox" id="<?php echo esc_attr( $field['id'] . '-' . $option['value'] ); ?>"
								name="<?php echo esc_attr( $field['id'] ); ?>" <?php checked( $value, 1 ); ?>
								value="<?php echo esc_attr( $option['value'] ); ?>" />
							<span class="qsm-create-quiz-slider"></span>
							<?php echo isset( $option['label'] ) ? wp_kses_post( $option['label'] ) : ''; ?>
						</label>
						<?php
					}
					?>
				</fieldset>
				<?php if ( isset( $field['help'] ) && '' !== $field['help'] ) { ?>
				<span class="qsm-opt-desc"><?php echo wp_kses_post( $field['help'] ); ?></span>
				<?php } ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Generates checkbox inputs
	 *
	 * @since 7.1.10
	 * @param array $field The array that contains the data for the input field
	 * @param mixed $value The current value of the setting
	 */
	public static function generate_selectinput_field( $field, $value ) {
		global $wpdb, $mlwQuizMasterNext;
		$show_option = isset( $field['show_option'] ) ? $field['show_option'] : '';

		// Security (PHP Object Injection): never instantiate objects from the stored value.
		$value                   = ! empty( $value ) ? qsm_unserialize_no_objects( $value ) : array();
		if ( ! is_array( $value ) || empty( $value ) ) {
			$value = array(
				'category_select_key'     => array(),
				'question_limit_category' => array(),
			);
		}
		$quiz_id                 = isset( $_GET['quiz_id'] ) ? sanitize_text_field( wp_unslash( $_GET['quiz_id'] ) ) : 0;
		$limit_category_checkbox = $mlwQuizMasterNext->pluginHelper->get_section_setting( 'quiz_options', 'limit_category_checkbox' );
		?>
		<tr valign="top" <?php echo empty( $limit_category_checkbox ) ? 'style="display:none;"' : ''; ?> class="qsm-category-list-row" >
			<th scope="row" class="qsm-opt-tr">

			</th>
			<td>
				<label for="<?php echo esc_attr( $field['id'] ); ?>"><strong><?php echo wp_kses_post( $field['label'] ); ?></strong></label>
				<div class="select-category-question-limit-maindiv">
				<?php
					$categories          = QSM_Questions::get_quiz_categories( $quiz_id );
					$category_select_key = ( ! empty( $value['category_select_key'] ) ) ? $value['category_select_key'] : array();
				if ( empty( $category_select_key ) && ! empty( $categories ) ) {
					?>
						<div class = "select-category-question-limit-subdiv">
							<select class="question_limit_category" name="category_select_key[]">
								<option value=""><?php esc_html_e( 'Select Category', 'quiz-master-next' ); ?></option>
								<?php
								if ( ! empty( $categories['list'] ) ) {
									foreach ( $categories['list'] as $key => $single_cat ) {
										?>
										<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_attr( $single_cat ); ?></option>
										<?php
									}
								}
								?>
							</select>
							<label>
								<input type="number" name="question_limit_key[]"  value=""  placeholder="Set Question Limit" >
							</label>
							<a href="javascript:void(0)" class="delete-category-button">
								<span class="dashicons dashicons-remove"></span>
							</a>
						</div>
					</div>
					<div class="add-more-link">
						<a href="javascript:void(0)" class="add-more-category" >+<?php esc_html_e( 'Add', 'quiz-master-next' ); ?></a>
					</div>
					<?php
				} elseif ( ! empty( $category_select_key ) ) {
					$i = 0;
					foreach ( $category_select_key as $categorylist ) {
						?>
					<div class = "select-category-question-limit-subdiv">
						<select class="question_limit_category" name="category_select_key[]">
							<option value=""><?php esc_html_e( 'Select Category', 'quiz-master-next' ); ?></option>
							<?php
							if ( ! empty( $categories['list'] ) ) {
								foreach ( $categories['list'] as $key => $single_cat ) {
									?>
									<option <?php echo ( isset( $category_select_key [ $i ] ) && ( $key == $category_select_key[ $i ] ) ) ? 'selected' : ''; ?> value="<?php echo esc_attr( $key ); ?>"><?php echo esc_attr( $single_cat ); ?></option>
									<?php
								}
							}
							?>
						</select>
						<label>
							<input type="number" name="question_limit_key[]"  value="<?php echo esc_attr( $value['question_limit_key'][ $i ] ); ?>"  placeholder="<?php esc_html_e( 'Set Question Limit', 'quiz-master-next' ); ?>" >
						</label>
						<a href="javascript:void(0)" class="delete-category-button">
							<span class="dashicons dashicons-remove"></span>
						</a>
					</div>
						<?php
						++$i;
					}
					?>
				</div>
				<div class="add-more-link">
					<a href="javascript:void(0)" class="add-more-category" >+<?php esc_html_e( 'Add', 'quiz-master-next' ); ?></a>
				</div>
					<?php
				} else {
					echo 'No category found.';
				}
				?>
				<span class="qsm-opt-desc"><?php echo wp_kses_post( $field['help'] ); ?></span>
			</td>
		</tr>
		<?php
	}
}
?>