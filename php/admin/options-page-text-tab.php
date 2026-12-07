<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds the Text tab to the Quiz Settings page.
 *
 * @return void
 * @since 4.4.0
 */
function qmn_settings_text_tab() {
	global $mlwQuizMasterNext;
	$mlwQuizMasterNext->pluginHelper->register_quiz_settings_tabs( __( 'Text', 'quiz-master-next' ), 'mlw_options_text_tab_content', 'text' );
}

add_action( "init", 'qmn_settings_text_tab', 5 );

/**
 * Adds the Text tab content to the tab.
 *
 * Kit layout: sub-tabs (L-03), message editor with its template variables
 * (F-24), and setting rows (L-06) for Core's own labels. Ids, field names,
 * hooks and AJAX actions are the same as before, so add-ons that add a
 * sub-tab, a label or a variable keep working; labels registered by add-ons
 * keep today's markup.
 *
 * @return void
 * @since 4.4.0
 * @since 7.0 changed the design
 * @since 11.3.0 admin UI kit layout
 */
function mlw_options_text_tab_content() {
	global $mlwQuizMasterNext;
	$variable_list   = qsm_text_template_variable_list();
	$quiz_text_arr   = $mlwQuizMasterNext->quiz_settings->load_setting_fields( 'quiz_text' );
	$editor_text_arr = array();
	$text_text_arr   = array();
	if ( $quiz_text_arr ) {
		foreach ( $quiz_text_arr as $single_text_arr ) {
			if ( 'editor' === $single_text_arr['type'] ) {
				$editor_text_arr[] = $single_text_arr;
			} else {
				$text_text_arr[] = $single_text_arr;
			}
		}
	}
	// A message whose label names a %VARIABLE% is that variable's template (QSM Variables); the rest are General messages.
	$general_keys  = array();
	$variable_keys = array();
	foreach ( $editor_text_arr as $key => $single_editor_arr ) {
		if ( strpos( $single_editor_arr['label'], '%', 1 ) ) {
			$variable_keys[] = $key;
		} else {
			$general_keys[] = $key;
		}
	}
	$general_current  = $general_keys ? $general_keys[0] : null;
	$variable_current = $variable_keys ? $variable_keys[0] : null;
	$sub_tabs         = array(
		'qsm_general_text'  => array(
			'label'       => __( 'General', 'quiz-master-next' ),
			'headline'    => __( 'Manage the text shown to users at different stages of the quiz.', 'quiz-master-next' ),
			'subheadline' => __( 'Customize welcome messages, instructions, system messages, and sharing text to guide users through the quiz experience.', 'quiz-master-next' ),
			'class'       => 'qsm-general-text-tab',
		),
		'qsm_variable_text' => array(
			'label'       => __( 'QSM Variables', 'quiz-master-next' ),
			'headline'    => __( 'Customize how quiz data is displayed using dynamic variables.', 'quiz-master-next' ),
			'subheadline' => __( 'Control the format and content of question, answer, score, and result variables used across emails and result pages.', 'quiz-master-next' ),
			'class'       => 'qsm-variable-text-tab',
		),
		'qsm_custom_label'  => array(
			'label'       => __( 'Labels', 'quiz-master-next' ),
			'headline'    => __( 'Customize the labels and system messages used across the quiz.', 'quiz-master-next' ),
			'subheadline' => __( 'Edit button text, validation messages, and other interface labels to match your tone and terminology.', 'quiz-master-next' ),
			'class'       => 'qsm-custom-label-tab',
		),
	);
	?>
	<div class="qsm-ui qsm-ui-text qsm-ui-text-tab">
	<div class="qsm-sub-text-tab-menu qsm-ui-tt-subtabs-bar">
		<ul class="subsubsub qsm-ui-tabs qsm-ui-tabs-pill qsm-ui-tt-subtabs" role="tablist" aria-label="<?php esc_attr_e( 'Text sections', 'quiz-master-next' ); ?>">
			<?php
			$first = true;
			foreach ( $sub_tabs as $tab_id => $sub_tab ) {
				?>
				<li class="qsm-ui-tt-subtab" role="presentation">
					<a href="javascript:void(0)" role="tab" id="<?php echo esc_attr( $tab_id . '-tab' ); ?>" aria-controls="<?php echo esc_attr( $tab_id ); ?>" aria-selected="<?php echo $first ? 'true' : 'false'; ?>" tabindex="<?php echo $first ? '0' : '-1'; ?>" data-id="<?php echo esc_attr( $tab_id ); ?>" class="<?php echo $first ? 'current ' : ''; ?>quiz_text_tab qsm-ui-tab"><?php echo esc_html( $sub_tab['label'] ); ?></a>
				</li>
				<?php
				$first = false;
			}
			do_action( 'qsm_add_list_menu_text_tab_after', $variable_list );
			?>
		</ul>
	</div>
	<div class="qsm-text-subtab-description qsm-ui-tt-intros">
		<?php
		$first = true;
		foreach ( $sub_tabs as $tab_id => $sub_tab ) {
			?>
			<div class="qsm-text-tab-description <?php echo esc_attr( $sub_tab['class'] ); ?> qsm-ui-tt-intro" data-id="<?php echo esc_attr( $tab_id ); ?>"<?php echo $first ? '' : ' style="display:none;"'; ?>>
				<p class="qsm-tab-description-headline qsm-ui-tt-intro-title"><?php echo esc_html( $sub_tab['headline'] ); ?></p>
				<p class="qsm-tab-description-subheadline qsm-ui-tt-intro-text"><?php echo esc_html( $sub_tab['subheadline'] ); ?></p>
			</div>
			<?php
			$first = false;
		}
		?>
	</div>
	<div class="qsm-text-main-wrap qsm-ui-tt-main">
		<div class="qsm-question-text-tab qsm-ui-tt-panels">
			<?php wp_nonce_field( 'qsm_save_text_message_nonce', 'qsm_save_text_message_nonce' ); ?>
			<!-- General text tab -->
			<div id="qsm_general_text" class="current quiz_text_tab_content qsm_general_text qsm-ui-tt-panel" role="tabpanel" aria-labelledby="qsm_general_text-tab">
				<?php
				qsm_text_tab_message_editor(
					array(
						'editor_arr'  => $editor_text_arr,
						'keys'        => $general_keys,
						'current'     => $general_current,
						'nav_title'   => __( 'Select Message', 'quiz-master-next' ),
						'title'       => __( 'Text Before Quiz', 'quiz-master-next' ),
						'link_class'  => 'quiz_text_tab_message',
						'current_cls' => 'general',
						'bar_class'   => 'qsm_general_text_editor',
						'title_class' => 'select_message',
						'editor_id'   => 'qsm_question_text_message',
						'save_id'     => 'qsm_save_text_message',
					)
				);
				?>
			</div>
			<!-- Custom label -->
			<div class="quiz_text_tab_content qsm_custom_label qsm-ui-tt-panel" style="display:none;" id="qsm_custom_label" role="tabpanel" aria-labelledby="qsm_custom_label-tab">
				<div class="qsm-text-label-wrapper qsm-ui-card qsm-ui-tt-card qsm-ui-tt-labels">
					<?php
					// Core's own labels use kit setting rows; labels added by add-ons keep today's markup (QSM_Fields::is_core_field()).
					add_filter( 'qsm_fields_ui_renderers', 'qsm_text_tab_ui_renderers' );
					QSM_Fields::set_ui_layout( true );
					$mlwQuizMasterNext->pluginHelper->generate_settings_section( 'quiz_text', $text_text_arr );
					QSM_Fields::set_ui_layout( false );
					remove_filter( 'qsm_fields_ui_renderers', 'qsm_text_tab_ui_renderers' );
					?>
				</div>
			</div>
			<?php do_action( 'qsm_add_list_menu_content_text_tab_after', array_merge( $editor_text_arr, $text_text_arr ) ); ?>
			<!-- Variable text -->
			<div class="quiz_text_tab_content qsm_variable_text qsm-ui-tt-panel" style="display:none;" id="qsm_variable_text" role="tabpanel" aria-labelledby="qsm_variable_text-tab">
				<?php
				qsm_text_tab_message_editor(
					array(
						'editor_arr'  => $editor_text_arr,
						'keys'        => $variable_keys,
						'current'     => $variable_current,
						'nav_title'   => __( 'Select Variable Text', 'quiz-master-next' ),
						'title'       => __( '%QUESTIONS_ANSWERS% Text', 'quiz-master-next' ),
						'link_class'  => 'quiz_text_tab_message_variable',
						'current_cls' => 'variable',
						'bar_class'   => 'qsm_variable_text_editor',
						'title_class' => 'select_message_variable',
						'editor_id'   => 'qsm_question_text_message_variable',
						'save_id'     => 'qsm_save_text_message_variable',
					)
				);
				?>
			</div>
		</div>
		<div id="postbox-container-1" class="qsm-ui-card qsm-ui-tt-vars" role="region" aria-labelledby="qsm-ui-tt-vars-title">
			<div class="qsm-text-header qsm-ui-tt-vars-head">
				<h3 class="qsm-ui-h3 qsm-ui-tt-vars-title" id="qsm-ui-tt-vars-title"><?php esc_html_e( 'Allowed Variables', 'quiz-master-next' ); ?></h3>
				<p class="qsm-ui-tt-vars-desc"><?php esc_html_e( 'Click a variable to insert it where the cursor is.', 'quiz-master-next' ); ?></p>
				<?php
				echo QSM_Admin_UI::input( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- kit helper escapes.
					array(
						'type'        => 'search',
						'id'          => 'qsm-ui-tt-vars-search',
						'icon'        => 'search',
						'size'        => 'sm',
						'placeholder' => __( 'Search variables', 'quiz-master-next' ),
						'class'       => 'qsm-ui-tt-vars-search',
						'attrs'       => array( 'aria-label' => __( 'Search variables', 'quiz-master-next' ) ),
					)
				);
				?>
			</div>
			<div class="qsm-text-conent qsm-text-allowed-variables qsm-ui-tt-vars-body">
				<div class="qsm-text-tab-message-loader qsm-ui-tt-vars-loader" style="display: none;"><div class="qsm-spinner-loader"></div></div>
				<div class="qsm-text-variable-wrap qsm-ui-tt-vars-list"><?php
					$first_key         = null !== $general_current ? array_search( $editor_text_arr[ $general_current ]['id'], array_column( $quiz_text_arr, 'id' ), true ) : false;
					$allowed_variables = false !== $first_key && isset( $quiz_text_arr[ $first_key ]['variables'] ) ? $quiz_text_arr[ $first_key ]['variables'] : array();
					/** This filter is documented in qsm_get_question_text_message(). */
					$allowed_variables = false !== $first_key ? apply_filters( 'qsm_text_allowed_variables', $allowed_variables, $first_key ) : $allowed_variables;
					echo qsm_text_tab_variable_chips( $allowed_variables, $variable_list ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper.
				?></div>
				<p class="qsm-ui-tt-vars-empty" hidden><?php esc_html_e( 'No variable matches your search.', 'quiz-master-next' ); ?></p>
			</div>
		</div>
	</div>
	</div>
	<?php
}

/**
 * Prints one message editor of the Text tab: the message list, the wp_editor and its Save button.
 *
 * The General and QSM Variables sub-tabs use it with the ids, classes and
 * data attributes the Text tab script reads (qsm-admin.js).
 *
 * @since 11.3.0
 * @param array $args See mlw_options_text_tab_content().
 * @return void
 */
function qsm_text_tab_message_editor( $args ) {
	global $mlwQuizMasterNext;
	$editor_arr = $args['editor_arr'];
	$current    = $args['current'];
	$value      = null !== $current ? $mlwQuizMasterNext->pluginHelper->get_section_setting( 'quiz_text', $editor_arr[ $current ]['id'] ) : '';
	$title      = null !== $current ? $editor_arr[ $current ]['label'] : $args['title'];
	?>
	<div class="qsm-ui-card qsm-ui-tt-card">
		<div class="qsm-ui-tt-layout">
			<div class="left-bar qsm-ui-tt-nav">
				<h2 class="qsm-ui-tt-nav-title"><?php echo esc_html( $args['nav_title'] ); ?></h2>
				<ul class="qsm-ui-tt-nav-list">
					<?php
					foreach ( $args['keys'] as $key ) {
						$single = $editor_arr[ $key ];
						$on     = $key === $current;
						?>
						<li class="qsm-custom-label-left-menu qsm-ui-tt-nav-item<?php echo $on ? ' currentli_' . esc_attr( $args['current_cls'] ) : ''; ?>">
							<a role="button" tabindex="0" data-id="<?php echo esc_attr( $single['id'] ); ?>" data-label="<?php echo esc_attr( $single['label'] ); ?>" class="<?php echo esc_attr( $args['link_class'] ); ?> qsm-ui-tt-nav-link<?php echo $on ? ' current_' . esc_attr( $args['current_cls'] ) : ''; ?>"<?php echo $on ? ' aria-current="true"' : ''; ?>><?php echo esc_html( $single['label'] ); ?></a>
						</li>
						<?php
					}
					?>
				</ul>
			</div>
			<div class="right-bar <?php echo esc_attr( $args['bar_class'] ); ?> qsm-ui-tt-editor">
				<h2 class="<?php echo esc_attr( $args['title_class'] ); ?> qsm-ui-tt-editor-title"><?php echo esc_html( $title ); ?></h2>
				<div class="qsm-text-content qsm-ui-editor qsm-ui-tt-editor-frame">
					<?php
					wp_editor(
						htmlspecialchars_decode( (string) $value, ENT_QUOTES ),
						$args['editor_id'],
						array(
							'editor_height' => 250,
							'textarea_rows' => 10,
							'tinymce'       => true,
						)
					);
					?>
				</div>
				<div class="save-text-changes qsm-ui-tt-editor-foot">
					<?php
					echo QSM_Admin_UI::button( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- kit helper escapes.
						__( 'Save Text Message', 'quiz-master-next' ),
						array(
							'variant' => 'primary',
							'attrs'   => array( 'id' => $args['save_id'] ),
						)
					);
					?>
				</div>
			</div>
		</div>
	</div>
	<?php
}

/**
 * Descriptions of the template variables, keyed by variable.
 *
 * qsm_text_variable_list is grouped ('Core' => array( '%VAR%' => description ), and one group per
 * add-on); an add-on may also add a variable at the top level. Both are read.
 *
 * @since 11.3.0
 * @param array $variable_list Result of qsm_text_template_variable_list().
 * @return array
 */
function qsm_text_tab_variable_descriptions( $variable_list ) {
	$descriptions = array();
	foreach ( (array) $variable_list as $key => $value ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $variable => $description ) {
				if ( is_string( $description ) && ! isset( $descriptions[ $variable ] ) ) {
					$descriptions[ $variable ] = $description;
				}
			}
		} elseif ( is_string( $value ) && ! isset( $descriptions[ $key ] ) ) {
			$descriptions[ $key ] = $value;
		}
	}
	return $descriptions;
}

/**
 * Markup of the Text tab's template variable list (F-24).
 *
 * @since 11.3.0
 * @param array $variables     Variables allowed in the message.
 * @param array $variable_list Result of qsm_text_template_variable_list().
 * @return string
 */
function qsm_text_tab_variable_chips( $variables, $variable_list ) {
	$descriptions = qsm_text_tab_variable_descriptions( $variable_list );
	$html         = '';
	foreach ( (array) $variables as $variable ) {
		if ( ! is_scalar( $variable ) || '' === (string) $variable ) {
			continue;
		}
		$variable = (string) $variable;
		// The description shows on hover and is read by the search, so every row is one line.
		$title = isset( $descriptions[ $variable ] ) ? wp_strip_all_tags( $descriptions[ $variable ] ) : '';
		$html .= '<div class="qsm-ui-tt-var"><button type="button" class="qsm-ui-tt-var-btn" data-variable="' . esc_attr( $variable ) . '"' . ( '' !== $title ? ' title="' . esc_attr( $title ) . '"' : '' ) . '>';
		$html .= '<code class="qsm-ui-tt-var-code">' . esc_html( $variable ) . '</code>';
		$html .= '</button></div>';
	}
	return $html;
}

/**
 * Kit renderers for the Text tab's labels (QSM_Fields, Core's own fields only).
 *
 * @since 11.3.0
 * @param array $renderers type => callable.
 * @return array
 */
function qsm_text_tab_ui_renderers( $renderers ) {
	$renderers['text'] = 'qsm_text_tab_ui_text_field';
	return $renderers;
}

/**
 * Kit setting row (L-06) for a text label. Same name, id and value as QSM_Fields::generate_text_field().
 *
 * @since 11.3.0
 * @param array $field Field definition.
 * @param mixed $value Saved value.
 * @return string
 */
function qsm_text_tab_ui_text_field( $field, $value ) {
	$help = array();
	foreach ( array( 'tooltip', 'help' ) as $key ) {
		if ( isset( $field[ $key ] ) && '' !== $field[ $key ] ) {
			$help[] = $field[ $key ];
		}
	}
	return QSM_Admin_UI::field_row(
		array(
			'label'   => wp_strip_all_tags( $field['label'] ),
			'for'     => $field['id'],
			'help'    => implode( ' ', $help ),
			'class'   => 'qsm-ui-tt-label-row',
			'control' => QSM_Admin_UI::input(
				array(
					'name'  => $field['id'],
					'id'    => $field['id'],
					'value' => is_scalar( $value ) ? (string) $value : '',
				)
			),
		)
	);
}

/**
 * Get the editor text string
 * @global object $mlwQuizMasterNext
 * @since 7.0
 */
function qsm_get_question_text_message() {
	global $mlwQuizMasterNext;
	$text_id = isset( $_POST['text_id'] ) ? sanitize_text_field( wp_unslash( $_POST['text_id'] ) ) : '';
	if ( '' === $text_id ) {
		echo wp_json_encode( array(
			'success' => false,
			'message' => __( 'Text id is missing.', 'quiz-master-next' ),
		) );
		exit;
	} else {
		$settings        = $mlwQuizMasterNext->pluginHelper->get_section_setting( 'quiz_text', $text_id );
		$settings        = ! empty( $settings ) ? $settings : '';
		$quiz_text_arr   = $mlwQuizMasterNext->quiz_settings->load_setting_fields( 'quiz_text' );
		$key             = array_search( $text_id, array_column( $quiz_text_arr, 'id' ), true );
		$allowed_text    = '';
		if ( isset( $quiz_text_arr[ $key ] ) ) {
			$variable_list               = qsm_text_template_variable_list();
			/**
			 * Filter allowed variables for Text Tab options.
			 */
			$quiz_text_allowed_variables = apply_filters( 'qsm_text_allowed_variables', $quiz_text_arr[ $key ]['variables'], $key );
			$allowed_text                = qsm_text_tab_variable_chips( $quiz_text_allowed_variables, $variable_list );
		}
		$return = array(
			'text_message'          => $settings,
			'allowed_variable_text' => $allowed_text,
			'success'               => true,
		);
		echo wp_json_encode( $return );
		exit;
	}
}

add_action( 'wp_ajax_qsm_get_question_text_message', 'qsm_get_question_text_message' );

/**
 * Update the text string in DB
 *
 * @since 7.0
 */
function qsm_update_text_message() {
	global $mlwQuizMasterNext;
	if ( isset( $_POST['nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'qsm_save_text_message_nonce' ) ) {
		$quiz_id             = isset( $_POST['quiz_id'] ) ? intval( $_POST['quiz_id'] ) : 0;
		// The nonce above is global (not bound to a quiz), so enforce a per-quiz
		// ownership check before writing to prevent a cross-quiz IDOR write.
		if ( ! function_exists( 'qsm_current_user_can_edit_quiz' ) || ! qsm_current_user_can_edit_quiz( $quiz_id ) ) {
			echo wp_json_encode(
				array(
					'success' => false,
					'message' => __( 'You are not allowed to edit this quiz.', 'quiz-master-next' ),
				)
			);
			exit;
		}
		$text_id             = isset( $_POST['text_id'] ) ? sanitize_text_field( wp_unslash( $_POST['text_id'] ) ) : '';
		$message             = isset( $_POST['message'] ) ? wp_kses_post( wp_unslash( $_POST['message'] ) ) : '';
		$settings            = $mlwQuizMasterNext->pluginHelper->get_quiz_setting( 'quiz_text' );
		$settings[ $text_id ]  = $message;
		$results             = $mlwQuizMasterNext->pluginHelper->update_quiz_setting( 'quiz_text', $settings );
		if ( false !== $results ) {
			do_action( 'qsm_saved_text_message', $quiz_id, $text_id, $message );
			$results = array(
				'success' => true,
			);
		} else {
			$results = array(
				'success' => false,
				'message' => __( 'There has been an error in this action. Please share this with the developer', 'quiz-master-next' ),
			);
		}
	}else {
		$results = array(
			'success' => false,
			'message' => __( 'Invalid request', 'quiz-master-next' ),
		);
	}
	echo wp_json_encode( $results );
	exit;
}

add_action( 'wp_ajax_qsm_update_text_message', 'qsm_update_text_message' );
