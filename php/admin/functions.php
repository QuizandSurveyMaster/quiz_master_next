<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
$themes_data = array();
global $pro_themes;
$pro_themes  = array( 'qsm-theme-pool', 'qsm-theme-breeze', 'qsm-theme-fragrance', 'qsm-theme-ivory', 'qsm-theme-sigma', 'qsm-theme-fortune', 'qsm-theme-pixel', 'qsm-theme-sapience', 'Breeze', 'Fragrance', 'Pool', 'Ivory', 'Sigma', 'Fortune', 'Pixel', 'Sapience' );

if ( ! function_exists( 'qsm_get_question_editor_settings' ) ) {
	/**
	 * Returns the TinyMCE settings passed to wp.editor.initialize() for the QSM
	 * question and rich-answer editors.
	 *
	 * These editors are initialized client-side ( via wp.editor.initialize ), so the
	 * standard WordPress editor filters ( tiny_mce_before_init, mce_buttons,
	 * mce_external_plugins, etc. ) do not apply to them. This helper is the single
	 * source of truth for their toolbars and exposes the `qsm_question_editor_settings`
	 * filter so integrations ( e.g. Advanced Editor Tools ) can add external_plugins,
	 * extend toolbar1/toolbar2, or register buttons without editing plugin core.
	 *
	 * The defaults mirror the toolbars previously hard-coded in js/qsm-admin.js, so an
	 * install with no filter hooked behaves identically to before.
	 *
	 * @since 11.2.0
	 * @param string $context Editor context. 'question' ( default ) or 'answer'.
	 * @return array Settings array for wp.editor.initialize().
	 */
	function qsm_get_question_editor_settings( $context = 'question' ) {
		$settings = array(
			'mediaButtons' => true,
			'tinymce'      => array(
				'forced_root_block' => '',
				'toolbar1'          => 'formatselect,bold,italic,underline,bullist,numlist,blockquote,alignleft,aligncenter,alignright,alignjustify,link,wp_more,fullscreen,wp_adv',
				'toolbar2'          => 'strikethrough,hr,forecolor,pastetext,removeformat,charmap,outdent,indent,undo,redo,wp_help,wp_code',
			),
			'quicktags'    => true,
		);

		/**
		 * Filter the TinyMCE settings for the QSM question / rich-answer editors.
		 *
		 * @since 11.2.0
		 * @param array  $settings Settings passed to wp.editor.initialize().
		 * @param string $context  'question' or 'answer'.
		 */
		return apply_filters( 'qsm_question_editor_settings', $settings, $context );
	}
}

/**
 * @since 6.4.5
 * @param
 */
function qsm_fetch_data_from_xml() {
	$file        = esc_url( 'https://quizandsurveymaster.com/addons.xml' );
	$response    = wp_remote_post( $file, array( 'sslverify' => false ) );

	if ( is_wp_error( $response ) || 404 === $response['response']['code'] ) {
		return '<p>' . __( 'Something went wrong', 'quiz-master-next' ) . '</p>';
	} else {
		$body    = wp_remote_retrieve_body( $response );
		return $xml  = simplexml_load_string( $body );
	}
}

add_action( 'qmn_quiz_created', 'qsm_redirect_to_edit_page', 10, 1 );

/**
 * @since 6.4.5
 * @param int $quiz_id Quiz id.
 */
function qsm_redirect_to_edit_page( $quiz_id ) {
	if ( ! is_qsm_block_api_call() ) {
		link_featured_image( $quiz_id );
		$url = admin_url( 'admin.php?page=mlw_quiz_options&quiz_id=' . $quiz_id );
		wp_safe_redirect( $url );
		exit;
	}
}

/**
 * Links quiz featured image if exists
 *
 * @param int $quiz_id
 * @return void
 */
function link_featured_image( $quiz_id ) {
	$url = isset( $_POST['quiz_featured_image'] ) ? esc_url_raw( wp_unslash( $_POST['quiz_featured_image'] ) ) : '';
	if ( ! empty( $url ) ) {
		update_option( "quiz_featured_image_$quiz_id", $url );
	}
}

add_action( 'admin_init', 'qsm_add_author_column_in_db' );

/**
 * @since 6.4.6
 * Insert new column in quiz table
 */
function qsm_add_author_column_in_db() {
	global $mlwQuizMasterNext;
	if ( 1 !== intval( get_option( 'qsm_update_db_column', '' ) ) ) {

		global $wpdb;

		/*
		 * Array of table and its column mapping.
		 * Each array's item key refers to the table to be altered and its value refers
		 * to the array of column and its definition to be added.
		 */
		$table_column_arr = array(
			$wpdb->prefix . 'mlw_quizzes' => array( 'quiz_author_id' => 'INT NOT NULL' ),
			$wpdb->prefix . 'mlw_results' => array( 'unique_id' => 'VARCHAR(255) NOT NULL' ),
		);

		foreach ( $table_column_arr as $table => $column_def ) {
			foreach ( $column_def as $col_name => $col_def ) {
				$table_col_obj = $wpdb->get_results(
					$wpdb->prepare(
						'SELECT * FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND COLUMN_NAME = %s ', $wpdb->dbname, $table, $col_name
					)
				);

				if ( empty( $table_col_obj ) ) {
					$mlwQuizMasterNext->wpdb_alter_table_query( 'ALTER TABLE ' . $table . ' ADD ' . $col_name . ' ' . $col_def );
				}
			}
		}

		update_option( 'qsm_update_db_column', 1 );
	}

	// Update result db
	if ( 1 !== intval( get_option( 'qsm_update_result_db_column', '' ) ) ) {
		global $wpdb;
		$result_table_name       = $wpdb->prefix . 'mlw_results';
		$table_result_col_obj    = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND COLUMN_NAME = %s ', $wpdb->dbname, $result_table_name, 'form_type'
			)
		);
		if ( empty( $table_result_col_obj ) ) {
			if ( $mlwQuizMasterNext->wpdb_alter_table_query( "ALTER TABLE $result_table_name ADD form_type INT NOT NULL" ) ) {
				update_option( 'qsm_update_result_db_column', 1 );
			} else {
				$mlwQuizMasterNext->log_manager->add( 'Error Creating Column form_type in' . $result_table_name, "Tried {$wpdb->last_query} but got {$wpdb->last_error}.", 0, 'error' );
			}
		}else {
			update_option( 'qsm_update_result_db_column', 1 );
		}
	}

	/**
	 * Changed the system word to quiz_system in quiz table
	 *
	 * @since 7.0.0
	 */
	if ( 1 !== intval( get_option( 'qsm_update_quiz_db_column', '' ) ) ) {
		global $wpdb;
		$quiz_table_name     = $wpdb->prefix . 'mlw_quizzes';
		$table_quiz_col_obj  = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND COLUMN_NAME = %s ', $wpdb->dbname, $quiz_table_name, 'system'
			)
		);
		if ( ! empty( $table_quiz_col_obj ) ) {
			if ( $mlwQuizMasterNext->wpdb_alter_table_query( "ALTER TABLE $quiz_table_name CHANGE `system` `quiz_system` INT(11) NOT NULL;" ) ) {
				update_option( 'qsm_update_quiz_db_column', 1 );
			} else {
				$mlwQuizMasterNext->log_manager->add( 'Error Changing Columns system,quiz_system in' . $quiz_table_name, "Tried {$wpdb->last_query} but got {$wpdb->last_error}.", 0, 'error' );
			}
		}else {
			update_option( 'qsm_update_quiz_db_column', 1 );
		}
	}

	/**
	 * Changed result table column data type
	 *
	 * @since 7.0.1
	 */
	if ( 1 !== intval( get_option( 'qsm_update_result_db_column_datatype', '' ) ) ) {
		global $wpdb;
		$result_table_name       = $wpdb->prefix . 'mlw_results';
		$table_quiz_result_obj   = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT DATA_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND COLUMN_NAME = %s ', $wpdb->dbname, $result_table_name, 'quiz_results'
			), ARRAY_A
		);
		if ( isset( $table_quiz_result_obj['DATA_TYPE'] ) && 'text' === $table_quiz_result_obj['DATA_TYPE'] ) {
			if ( $mlwQuizMasterNext->wpdb_alter_table_query( "ALTER TABLE $result_table_name CHANGE `quiz_results` `quiz_results` LONGTEXT;" ) ) {
				update_option( 'qsm_update_result_db_column_datatype', 1 );
			} else {
				$mlwQuizMasterNext->log_manager->add( 'Error Changing Columns quiz_results in' . $result_table_name, "Tried {$wpdb->last_query} but got {$wpdb->last_error}.", 0, 'error' );
			}
		}else {
			update_option( 'qsm_update_result_db_column_datatype', 1 );
		}
	}

	/**
	 * Add new column in question table
	 *
	 * @since 7.0.3
	 */
	if ( 1 !== intval( get_option( 'qsm_add_new_column_question_table_table', '' ) ) ) {
		global $wpdb;
		$question_table_name     = $wpdb->prefix . 'mlw_questions';
		$table_result_col_obj    = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND COLUMN_NAME = %s ', $wpdb->dbname, $question_table_name, 'deleted_question_bank'
			)
		);
		if ( empty( $table_result_col_obj ) ) {
			if ( $mlwQuizMasterNext->wpdb_alter_table_query( "ALTER TABLE $question_table_name ADD deleted_question_bank INT NOT NULL" ) ) {
				update_option( 'qsm_add_new_column_question_table_table', 1);
			} else {
				$mlwQuizMasterNext->log_manager->add( 'Error Creating Columns deleted_question_bank in' . $question_table_name, "Tried {$wpdb->last_query} but got {$wpdb->last_error}.", 0, 'error' );
			}
		}else {
			update_option( 'qsm_add_new_column_question_table_table', 1);
		}
	}
	/**
	 * Add new column in the results table
	 *
	 * @since 7.3.7
	 */
	if ( 1 !== intval( get_option( 'qsm_update_result_db_column_page_url', '' ) ) ) {
		global $wpdb;
		$result_table_name       = $wpdb->prefix . 'mlw_results';
		$table_result_col_obj    = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND COLUMN_NAME = %s ', $wpdb->dbname, $result_table_name, 'page_url'
			)
		);
		if ( empty( $table_result_col_obj ) ) {
			if ( $mlwQuizMasterNext->wpdb_alter_table_query( "ALTER TABLE $result_table_name ADD page_url varchar(255) NOT NULL" ) ) {
				update_option( 'qsm_update_result_db_column_page_url', 1 );
			} else {
				$error = $wpdb->last_error;
				$mlwQuizMasterNext->log_manager->add( "Error Creating Column page_url in {$result_table_name}", "Tried {$wpdb->last_query} but got {$error}.", 0, 'error' );
			}
		}else {
			update_option( 'qsm_update_result_db_column_page_url', 1 );
		}
	}

	/**
	 * Add new column in the results table
	 *
	 * @since 7.3.7
	 */
	if ( 1 !== intval( get_option( 'qsm_update_result_db_column_page_name', '' ) ) ) {
		global $wpdb;
		$result_table_name       = $wpdb->prefix . 'mlw_results';
		$table_result_col_obj    = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND COLUMN_NAME = %s ', $wpdb->dbname, $result_table_name, 'page_name'
			)
		);
		if ( empty( $table_result_col_obj ) ) {
			if ( $mlwQuizMasterNext->wpdb_alter_table_query( "ALTER TABLE $result_table_name ADD page_name varchar(255) NOT NULL" ) ) {
				update_option( 'qsm_update_result_db_column_page_name', 1 );
			} else {
				$mlwQuizMasterNext->log_manager->add( 'Error Creating Column page_name in' . $result_table_name, "Tried {$wpdb->last_query} but got {$wpdb->last_error}.", 0, 'error' );
			}
		}else {
			update_option( 'qsm_update_result_db_column_page_name', 1 );
		}
	}

	/**
	 * Add new column in the results table
	 *
	 * @since 9.0.1
	 */
	if ( 1 !== intval( get_option( 'qsm_update_db_column_charset_utf8mb4_unicode_ci', '' ) ) ) {
		global $wpdb;

		$tables_to_convert = array(
			"{$wpdb->prefix}mlw_qm_audit_trail",
			"{$wpdb->prefix}mlw_questions",
			"{$wpdb->prefix}mlw_quizzes",
			"{$wpdb->prefix}mlw_results",
		);

		$success = true;

		foreach ( $tables_to_convert as $table ) {
			$query = "ALTER TABLE $table CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;";
			$result = $mlwQuizMasterNext->wpdb_alter_table_query($query);

			if ( ! $result ) {
				$success = false;
				$mlwQuizMasterNext->log_manager->add( 'Error updating column charset utf8mb4_unicode_ci', "Tried $query but got {$wpdb->last_error}.", 0, 'error' );
			}
			update_option( 'qsm_update_db_column_charset_utf8mb4_unicode_ci', 1 );
		}
	}
}

add_action( 'admin_init', 'qsm_change_the_post_type' );

/**
 * @since version 6.4.8
 * Transfer all quiz post to new cpt 'qsm_quiz'
 */
function qsm_change_the_post_type() {
	$all_plugins = get_plugins();
	if ( empty( $all_plugins['sensei-lms/sensei-lms.php'] ) && 1 !== intval( get_option( 'qsm_change_the_post_type', '' ) ) ) {
		$post_arr    = array(
			'post_type'      => 'quiz',
			'posts_per_page' => -1,
			'post_status'    => array( 'publish', 'pending', 'draft', 'auto-draft', 'future', 'private', 'trash' ),
		);
		$my_query    = new WP_Query( $post_arr );

		if ( $my_query->have_posts() ) {
			while ( $my_query->have_posts() ) {
				$my_query->the_post();

				$post_id     = get_the_ID();
				$post_obj    = get_post( $post_id );
				if ( 'trash' === $post_obj->post_status ) {
					$post_obj->post_status = 'draft';
				}
				$post_obj->post_type = 'qsm_quiz';
				wp_update_post( $post_obj );
			}
			wp_reset_postdata();
		}
		update_option( 'qsm_change_the_post_type', '1' );
		flush_rewrite_rules();
	}
}

/**
 * @since  7.0.0
 * @param arr $single_option
 */
function qsm_display_question_option( $key, $single_option ) {
	$type        = isset( $single_option['type'] ) ? $single_option['type'] : 'text';
	$show        = isset( $single_option['show'] ) ? explode( ',', $single_option['show'] ) : array();
	$show_class  = '';
	if ( $show ) {
		foreach ( $show as $show_value ) {
			$show_class .= 'qsm_show_question_type_' . trim( $show_value ) . ' ';
		}
		$show_class .= ' qsm_hide_for_other';
	}
	$tooltip         = '';
	$document_text   = '';
	if ( isset( $single_option['tooltip'] ) && '' !== $single_option['tooltip'] ) {
		$tooltip .= '<span class="dashicons dashicons-editor-help qsm-tooltips-icon">';
		$tooltip .= '<span class="qsm-tooltips qsm-ui-tip-bubble">' . esc_html( $single_option['tooltip'] ) . '</span>';
		$tooltip .= '</span>';
	}
	if ( isset( $single_option['documentation_link'] ) && '' !== $single_option['documentation_link'] ) {
		$document_text   .= '<a class="qsm-question-doc" href="' . esc_url( $single_option['documentation_link'] ) . '" target="_blank" title="' . __( 'View Documentation', 'quiz-master-next' ) . '">';
		$document_text   .= '<span class="dashicons dashicons-editor-help"></span>';
		$document_text   .= '</a>';
	}
	switch ( $type ) {
		case 'text':
			?>
			<div id="<?php echo esc_attr( $key ); ?>_area" class="qsm-row <?php echo esc_attr( $show_class ); ?>">
				<label>
					<?php echo isset( $single_option['label'] ) ? wp_kses_post( $single_option['label'] ) : ''; ?>
					<?php echo wp_kses_post( $tooltip ); ?>
					<?php echo wp_kses_post( $document_text ); ?>
				</label>
				<input type="text" name="<?php echo esc_attr( $key ); ?>" value="<?php echo isset( $single_option['default'] ) ? esc_html( $single_option['default'] ) : ''; ?>" id="<?php echo esc_attr( $key ); ?>" />
			</div>
			<?php
			break;

		case 'number':
			?>
			<div id="<?php echo esc_attr( $key ); ?>_area" class="qsm-row <?php echo esc_attr( $show_class ); ?>">
				<label>
					<?php echo isset( $single_option['label'] ) ? wp_kses_post( $single_option['label'] ) : ''; ?>
					<?php echo wp_kses_post( $tooltip ); ?>
					<?php echo wp_kses_post( $document_text ); ?>
				</label>
				<input type="number" name="<?php echo esc_attr( $key ); ?>" value="<?php echo isset( $single_option['default'] ) ? esc_html( $single_option['default'] ) : ''; ?>" id="<?php echo esc_attr( $key ); ?>" />
			</div>
			<?php
			break;

		case 'select':
			?>
			<div id="<?php echo esc_attr( $key ); ?>_area" class="qsm-row <?php echo esc_attr( $show_class ); ?>">
				<label>
					<?php echo isset( $single_option['label'] ) ? wp_kses_post( $single_option['label'] ) : ''; ?>
					<?php echo wp_kses_post( $tooltip ); ?>
					<?php echo wp_kses_post( $document_text ); ?>
				</label>
				<select name="<?php echo esc_attr( $key ); ?>" id="<?php echo esc_attr( $key ); ?>">
					<?php
					$default = isset( $single_option['default'] ) ? $single_option['default'] : '';
					if ( isset( $single_option['options'] ) && is_array( $single_option['options'] ) ) {
						foreach ( $single_option['options'] as $okey => $value ) {
							?>
							<option value="<?php echo esc_attr( $okey ); ?>" <?php echo ( $okey === $default ) ? 'selected="selected"' : ''; ?>><?php echo esc_attr( $value ); ?></option>
							<?php
						}
					}
					?>
				</select>
			</div>
			<?php
			break;

		case 'textarea':
			?>
			<div id="<?php echo esc_attr( $key ); ?>_area" class="qsm-row <?php echo esc_attr( $show_class ); ?>">
				<label>
					<?php echo isset( $single_option['label'] ) ? wp_kses_post( $single_option['label'] ) : ''; ?>
					<?php echo wp_kses_post( $tooltip ); ?>
					<?php echo wp_kses_post( $document_text ); ?>
				</label>
				<textarea id="<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>"><?php echo isset( $single_option['default'] ) ? esc_html( $single_option['default'] ) : ''; ?></textarea>
			</div>
			<?php
			break;

		case 'category':
			?>
			<div id="category_area" class="qsm-row <?php echo esc_attr( $show_class ); ?>">
				<label>
					<?php echo isset( $single_option['label'] ) ? wp_kses_post( $single_option['label'] ) : ''; ?>
					<?php echo wp_kses_post( $tooltip ); ?>
					<?php echo wp_kses_post( $document_text ); ?>
				</label>
				<div id="categories">
					<a id="qsm-category-add-toggle" class="hide-if-no-js">
						<?php esc_html_e( '+ Add New Category', 'quiz-master-next' ); ?>
					</a>
					<p id="qsm-category-add" style="display: none;">
						<input type="radio" style="display: none;" name="category" class="category-radio" id="new_category_new" value="new_category"><label for="new_category_new"><input type='text' id='new_category' value='' placeholder="Add new category" /></label>
					</p>
				</div>
			</div>
			<?php
			break;

		case 'multi_category':
			?>
			<div id="multi_category_area" class="qsm-row multi_category_area <?php echo esc_attr( $show_class ); ?>">
				<label>
					<?php echo isset( $single_option['label'] ) ? wp_kses_post( $single_option['label'] ) : ''; ?>
					<?php echo wp_kses_post( $tooltip ); ?>
					<?php echo wp_kses_post( $document_text ); ?>
				</label>
				<input type='text' class='qsm-category-filter' placeholder=' <?php esc_html_e( ' Search', 'quiz-master-next' ); ?> '>
				<div id="multi_categories_wrapper" class="categorydiv qsm_categories_list">
					<ul id=" multicategories_checklist" class="qsm_category_checklist categorychecklist form-no-clear">
						<?php
						wp_terms_checklist(
							0, array(
								'taxonomy'             => 'qsm_category',
								'descendants_and_self' => 0,
								'selected_cats'        => false,
								'echo'                 => true,
							)
						);
						?>
					</ul>
				</div>
				<?php if ( current_user_can( 'manage_qsm_quiz_categories' ) ) : ?>
			<a href='javascript:void(0)' class='add-multiple-category'><?php esc_html_e( '+ Add New Category ', 'quiz-master-next' ); ?></a>
			<?php endif; ?>

			</div>
			<?php
			break;

		case 'multi_checkbox':
			?>
			<div id="<?php echo esc_attr( $key ); ?>_area" class="qsm-row <?php echo esc_attr( $show_class ); ?>">
				<label>
					<?php echo isset( $single_option['label'] ) ? wp_kses_post( $single_option['label'] ) : ''; ?>
					<?php echo wp_kses_post( $tooltip ); ?>
					<?php echo wp_kses_post( $document_text ); ?>
				</label>
				<?php
				$parent_key  = $key;
				$default     = isset( $single_option['default'] ) ? $single_option['default'] : '';
				if ( isset( $single_option['options'] ) && is_array( $single_option['options'] ) ) {
					foreach ( $single_option['options'] as $key => $value ) {
						?>
						<input name="<?php echo esc_attr( $parent_key ); ?>[]" type="checkbox" value="<?php echo esc_attr( $key ); ?>" <?php echo ( $key === $default ) ? 'checked' : ''; ?> />
						<?php echo esc_attr( $value ); ?><br />
						<?php
					}
				}
				?>
			</div>
			<?php
			break;

		case 'single_checkbox':
			?>
			<div id="<?php echo esc_attr( $key ); ?>_area" class="qsm-row <?php echo esc_attr( $show_class ); ?>">
				<label>
					<?php
					$parent_key  = $key;
					$default     = isset( $single_option['default'] ) ? $single_option['default'] : '';
					if ( isset( $single_option['options'] ) && is_array( $single_option['options'] ) ) {
						foreach ( $single_option['options'] as $key => $value ) {
							?>
							<input name="<?php echo esc_attr( $parent_key ); ?>" id="<?php echo esc_attr( $parent_key ); ?>" type="checkbox"value="<?php echo esc_attr( $key ); ?>" <?php echo ( $key === $default ) ? 'checked' : ''; ?> />
							<?php
						}
					}
					?>
					<?php echo isset( $single_option['label'] ) ? wp_kses_post( $single_option['label'] ) : ''; ?>
					<?php echo wp_kses_post( $tooltip ); ?>
					<?php echo wp_kses_post( $document_text ); ?>
				</label>
			</div>
			<?php
			break;

		default:
		// Do nothing
	}
}

/**
 * Generate Question Options
 * @since  8.0
 * @param arr $single_option
 */
function qsm_generate_question_option( $key, $single_option ) {
	$type        = isset( $single_option['type'] ) ? $single_option['type'] : 'text';
	$show        = isset( $single_option['show'] ) ? explode( ',', $single_option['show'] ) : array();
	$show_class  = '';
	if ( in_array( $key, array( 'correct_answer_info', 'comments', 'hint' ), true ) ) {
		$show_class .= 'core-option ';
	}
	if ( $show ) {
		$show_class .= 'qsm_hide_for_other ';
		foreach ( $show as $show_value ) {
			$show_class .= 'qsm_show_question_type_' . trim( $show_value ) . ' ';
		}
	}
	$tooltip = '';
	if ( isset( $single_option['tooltip'] ) && '' !== $single_option['tooltip'] ) {
		$tooltip .= '<span class="dashicons dashicons-editor-help qsm-tooltips-icon qsm-ui-qe-opt-tip">';
		$tooltip .= '<span class="qsm-tooltips qsm-ui-tip-bubble">' . esc_html( $single_option['tooltip'] ) . '</span>';
		$tooltip .= '</span>';
	}
	?>
	<div id="<?php echo esc_attr( $key ); ?>_area" class="qsm-row qsm-toggle-box qsm-ui-qe-opt <?php echo esc_attr( $show_class ); ?>">
		<label class="qsm-toggle-box-handle qsm-ui-qe-opt-head">
			<?php echo isset( $single_option['heading'] ) ? wp_kses_post( $single_option['heading'] ) : ''; ?>
			<?php echo wp_kses_post( $tooltip ); ?>
			<span class="toggle-indicator" aria-hidden="true"></span>
		</label>
		<div class="qsm-toggle-box-content qsm-editor-wrap qsm-ui-qe-opt-body">
			<?php
			switch ( $type ) {
				case 'text':
					if ( isset( $single_option['label'] ) ) {
						?><label><?php echo wp_kses_post( $single_option['label'] ); ?></label><?php
					}
					?>
					<input type="text" name="<?php echo esc_attr( $key ); ?>" value="<?php echo isset( $single_option['default'] ) ? esc_html( $single_option['default'] ) : ''; ?>" id="<?php echo esc_attr( $key ); ?>" />
					<?php
					break;
				case 'multi_text':
					$parent_key = $key;
					if ( isset( $single_option['options'] ) && is_array( $single_option['options'] ) ) {
						foreach ( $single_option['options'] as $key => $value ) {
							?>
							<label><?php echo wp_kses_post( $value ); ?>
								<input name="<?php echo esc_attr( $parent_key ); ?>[<?php echo esc_attr( $key ); ?>]" type="text" id="<?php echo esc_attr( $parent_key . '-' . $key ); ?>" />
							</label>
							<br />
							<?php
						}
					}
					break;
				case 'number':
					if ( isset( $single_option['label'] ) ) {
						?><label><?php echo wp_kses_post( $single_option['label'] ); ?></label><?php
					}
					?>
					<input type="number" name="<?php echo esc_attr( $key ); ?>" value="<?php echo isset( $single_option['default'] ) ? esc_html( $single_option['default'] ) : ''; ?>" id="<?php echo esc_attr( $key ); ?>" />
					<?php
					break;

				case 'select':
					if ( isset( $single_option['label'] ) ) {
						?><label><?php echo wp_kses_post( $single_option['label'] ); ?></label><?php
					}
					?>
					<select name="<?php echo esc_attr( $key ); ?>" id="<?php echo esc_attr( $key ); ?>">
						<?php
						$default = isset( $single_option['default'] ) ? $single_option['default'] : '';
						if ( isset( $single_option['options'] ) && is_array( $single_option['options'] ) ) {
							foreach ( $single_option['options'] as $okey => $value ) {
								?>
								<option value="<?php echo esc_attr( $okey ); ?>" <?php echo ( $okey === $default ) ? 'selected="selected"' : ''; ?>><?php echo esc_attr( $value ); ?></option>
								<?php
							}
						}
						?>
					</select>
					<?php
					break;

				case 'textarea':
					if ( isset( $single_option['label'] ) ) {
						?><label><?php echo wp_kses_post( $single_option['label'] ); ?></label><?php
					}
					?>
					<textarea id="<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>"><?php echo isset( $single_option['default'] ) ? esc_html( $single_option['default'] ) : ''; ?></textarea>
					<?php
					break;

				case 'multi_checkbox':
					$parent_key  = $key;
					$default     = isset( $single_option['default'] ) ? explode( ',', $single_option['default'] ) : '';
					if ( isset( $single_option['options'] ) && is_array( $single_option['options'] ) ) {
						foreach ( $single_option['options'] as $key => $value ) {
							?>
							<label>
								<input name="<?php echo esc_attr( $parent_key ); ?>[]" type="checkbox" value="<?php echo esc_attr( $key ); ?>" <?php echo in_array( $key, $default, true ) ? 'checked' : ''; ?> />
								<?php echo esc_attr( $value ); ?>
							</label>
							<br />
							<?php
						}
					}
					break;

				case 'single_checkbox':
					$parent_key  = $key;
					$default     = isset( $single_option['default'] ) ? $single_option['default'] : '';
					if ( isset( $single_option['options'] ) && is_array( $single_option['options'] ) ) {
						?>
						<label>
							<?php
							foreach ( $single_option['options'] as $key => $value ) {
								?>
								<input name="<?php echo esc_attr( $parent_key ); ?>" id="<?php echo esc_attr( $parent_key ); ?>" type="checkbox"value="<?php echo esc_attr( $key ); ?>" <?php echo ( $key === $default ) ? 'checked' : ''; ?> />
								<?php
							}
							echo isset( $single_option['label'] ) ? wp_kses_post( $single_option['label'] ) : '';
							?>
						</label>
						<?php
					}
					break;

				default:
				do_action( 'qsm_generate_question_option_after', $key, $single_option );
				// Do nothing
			}
			?>
		</div>
	</div>
	<?php
}

/**
 * Whether a question editor option is Core's own and no add-on changed it.
 *
 * Only those options use the admin UI kit markup on the Questions tab (P-06).
 * An option an add-on added, or changed through `qsm_question_advanced_option`
 * / `qsm_question_format_option`, keeps today's markup.
 *
 * @since 12.0.0
 * @param string $key           Option key.
 * @param array  $single_option Option after the filters ran.
 * @param array  $core_options  Core's options before the filters ran.
 * @return bool
 */
function qsm_is_core_question_option( $key, $single_option, $core_options ) {
	return isset( $core_options[ $key ] ) && $core_options[ $key ] == $single_option; // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- array comparison ignores key order.
}

/**
 * Splits the question editor options into Core's group and one group per add-on (P-06).
 *
 * Core's options come first (Correct Answer Info on top), in the priority order the caller sorted them in.
 * An option Core doesn't define is grouped under the name of the plugin whose filter callback added it.
 * To find that plugin, the filter's callbacks run once more, one at a time, on a copy of Core's options;
 * the options themselves still come from the caller's apply_filters() run. Options it can't attribute go
 * under "Add-ons".
 *
 * @since 12.0.0
 * @param string $hook         Filter that added the options, e.g. `qsm_question_advanced_option`.
 * @param array  $options      Options after the filter ran, sorted.
 * @param array  $core_options Core's options before the filter ran.
 * @return array Group name ('' for Core) => options.
 */
function qsm_group_question_options( $hook, $options, $core_options ) {
	$groups = array( '' => array() );
	if ( isset( $options['correct_answer_info'], $core_options['correct_answer_info'] ) ) {
		$groups[''] = array( 'correct_answer_info' => $options['correct_answer_info'] );
	}
	$sources = qsm_question_option_sources( $hook, $core_options );
	foreach ( $options as $key => $single_option ) {
		if ( isset( $core_options[ $key ] ) ) {
			$groups[''][ $key ] = $single_option;
			continue;
		}
		$group                    = isset( $sources[ $key ] ) ? $sources[ $key ] : __( 'Add-ons', 'quiz-master-next' );
		$groups[ $group ][ $key ] = $single_option;
	}
	return $groups;
}

/**
 * Name of the plugin that added each non-Core option through a filter.
 *
 * @since 12.0.0
 * @param string $hook         Filter name.
 * @param array  $core_options Core's options before the filter ran.
 * @return array Option key => plugin name.
 */
function qsm_question_option_sources( $hook, $core_options ) {
	global $wp_filter;
	$sources = array();
	if ( empty( $wp_filter[ $hook ] ) || ! $wp_filter[ $hook ] instanceof WP_Hook ) {
		return $sources;
	}
	$options = $core_options;
	ob_start();
	try {
		foreach ( $wp_filter[ $hook ]->callbacks as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$before  = array_keys( (array) $options );
				$options = call_user_func( $callback['function'], $options );
				$name    = qsm_callback_plugin_name( $callback['function'] );
				if ( $name ) {
					foreach ( array_diff( array_keys( (array) $options ), $before ) as $key ) {
						$sources[ $key ] = $name;
					}
				}
			}
		}
	} catch ( \Throwable $e ) {
		// Attribution is cosmetic: the options still render, under "Add-ons".
		unset( $e );
	}
	ob_end_clean();
	return $sources;
}

/**
 * Name of the plugin a callback is defined in, or '' for Core and anything outside a plugin.
 *
 * @since 12.0.0
 * @param callable $callback Hook callback.
 * @return string
 */
function qsm_callback_plugin_name( $callback ) {
	static $plugins = null;
	try {
		if ( is_string( $callback ) && false !== strpos( $callback, '::' ) ) {
			$callback = explode( '::', $callback, 2 );
		}
		$reflection = is_array( $callback ) ? new ReflectionMethod( $callback[0], $callback[1] ) : new ReflectionFunction( $callback );
		$file       = wp_normalize_path( (string) $reflection->getFileName() );
	} catch ( \Throwable $e ) {
		return '';
	}
	$plugin_dir = wp_normalize_path( WP_PLUGIN_DIR ) . '/';
	if ( 0 !== strpos( $file, $plugin_dir ) || 0 === strpos( $file, wp_normalize_path( QSM_PLUGIN_PATH ) ) ) {
		return '';
	}
	$folder = strtok( substr( $file, strlen( $plugin_dir ) ), '/' );
	if ( null === $plugins ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$plugins = get_plugins();
	}
	foreach ( $plugins as $basename => $data ) {
		if ( 0 === strpos( $basename, $folder . '/' ) && ! empty( $data['Name'] ) ) {
			return $data['Name'];
		}
	}
	return '';
}

/**
 * Field label line with the documentation link (kit look) for a question option.
 *
 * @since 12.0.0
 * @param string $for           Id of the control the label is for ('' for none).
 * @param string $text          Label text (HTML allowed).
 * @param array  $single_option Option definition.
 * @return string
 */
function qsm_question_option_ui_label( $for, $text, $single_option ) {
	$html  = '<div class="qsm-ui-label-line">';
	$html .= $for ? '<label class="qsm-ui-field-label" for="' . esc_attr( $for ) . '">' . wp_kses_post( $text ) . '</label>' : '<span class="qsm-ui-field-label">' . wp_kses_post( $text ) . '</span>';
	if ( ! empty( $single_option['documentation_link'] ) ) {
		// Same URL and new tab as today (qsm-question-doc); only the icon is the kit's.
		$html .= qsm_question_option_ui_doc_icon( $single_option['documentation_link'], qsm_question_option_quick_help( $single_option ) );
	} elseif ( '' !== qsm_question_option_quick_help( $single_option ) ) {
		$html .= QSM_Admin_UI::tip( qsm_question_option_quick_help( $single_option ) );
	}
	return $html . '</div>';
}

/**
 * Short help text for a question option's info icon: 'quick_help' (Core options) or 'tooltip' (add-ons).
 *
 * @since 12.0.0
 * @param array $single_option Option definition.
 * @return string Plain text, '' when the option has none.
 */
function qsm_question_option_quick_help( $single_option ) {
	foreach ( array( 'quick_help', 'tooltip' ) as $key ) {
		if ( ! empty( $single_option[ $key ] ) && is_string( $single_option[ $key ] ) ) {
			return wp_strip_all_tags( $single_option[ $key ] );
		}
	}
	return '';
}

/**
 * The info icon next to a question editor label. Hovering it shows what the option does; clicking it
 * still opens the documentation in a new tab. Without help text the tooltip stays "View Documentation".
 *
 * @since 12.0.0
 * @param string $url  Documentation URL.
 * @param string $help Short help text ('' for none).
 * @return string
 */
function qsm_question_option_ui_doc_icon( $url, $help = '' ) {
	$tip   = '' !== $help ? $help : __( 'View Documentation', 'quiz-master-next' );
	/* translators: %s: short description of a question option. */
	$label = '' !== $help ? sprintf( __( '%s Opens the documentation in a new tab.', 'quiz-master-next' ), $help ) : __( 'View Documentation', 'quiz-master-next' );
	return '<a class="qsm-question-doc qsm-ui-doc" href="' . esc_url( $url ) . '" target="_blank" rel="noopener" title="' . esc_attr( $tip ) . '" aria-label="' . esc_attr( $label ) . '">' . QSM_Admin_UI::icon( 'info' ) . '</a>';
}

/**
 * Generates a Core advanced question option with the admin UI kit look (P-06).
 *
 * Same row id, show/hide classes, field names and ids as qsm_generate_question_option(),
 * and the row is still a direct `.qsm-row` child of `.advanced-content`, so saving,
 * the type switch and add-ons that read these rows work as today.
 *
 * @since 12.0.0
 * @param string $key           Option key.
 * @param array  $single_option Option definition.
 */
function qsm_generate_question_option_ui( $key, $single_option ) {
	$type       = isset( $single_option['type'] ) ? $single_option['type'] : 'text';
	$show       = isset( $single_option['show'] ) ? explode( ',', $single_option['show'] ) : array();
	$show_class = '';
	if ( in_array( $key, array( 'correct_answer_info', 'comments', 'hint' ), true ) ) {
		$show_class .= 'core-option ';
	}
	if ( $show ) {
		$show_class .= 'qsm_hide_for_other ';
		foreach ( $show as $show_value ) {
			$show_class .= 'qsm_show_question_type_' . trim( $show_value ) . ' ';
		}
	}
	$heading = isset( $single_option['heading'] ) ? $single_option['heading'] : '';
	$label   = isset( $single_option['label'] ) ? $single_option['label'] : '';
	$default = isset( $single_option['default'] ) ? $single_option['default'] : '';
	// The old toggle box showed `label` under the heading. Keep it as help text where it says more than the heading
	// (e.g. "Maximum number of characters allowed"); "Hint Text" and "Field Type" only repeat it.
	$help    = ( '' !== $label && $label !== $heading && ! in_array( $key, array( 'hint', 'comments' ), true ) ) ? '<span class="qsm-ui-help">' . wp_kses_post( $label ) . '</span>' : '';
	?>
	<div id="<?php echo esc_attr( $key ); ?>_area" class="qsm-row qsm-ui-qe-field qsm-ui-qe-field-<?php echo esc_attr( $type ); ?> <?php echo esc_attr( $show_class ); ?>">
		<?php
		echo qsm_question_option_ui_label( in_array( $type, array( 'multi_text', 'multi_checkbox' ), true ) ? '' : $key, $heading, $single_option ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in qsm_question_option_ui_label().
		?>
		<div class="qsm-toggle-box-content qsm-ui-qe-control qsm-editor-wrap">
			<?php
			switch ( $type ) {
				case 'text':
				case 'number':
					?>
					<input type="<?php echo esc_attr( $type ); ?>" class="qsm-ui-input" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $default ); ?>" id="<?php echo esc_attr( $key ); ?>" />
					<?php
					echo $help; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with wp_kses_post() above.
					break;
				case 'multi_text':
					?>
					<div class="qsm-ui-row">
						<?php foreach ( (array) $single_option['options'] as $okey => $value ) : ?>
							<label class="qsm-ui-small"><?php echo wp_kses_post( $value ); ?>
								<input class="qsm-ui-input qsm-ui-input-sm" name="<?php echo esc_attr( $key ); ?>[<?php echo esc_attr( $okey ); ?>]" type="text" id="<?php echo esc_attr( $key . '-' . $okey ); ?>" />
							</label>
						<?php endforeach; ?>
					</div>
					<?php
					break;
				case 'select':
					?>
					<select class="qsm-ui-select" name="<?php echo esc_attr( $key ); ?>" id="<?php echo esc_attr( $key ); ?>">
						<?php foreach ( (array) $single_option['options'] as $okey => $value ) : ?>
							<option value="<?php echo esc_attr( $okey ); ?>" <?php echo ( $okey === $default ) ? 'selected="selected"' : ''; ?>><?php echo esc_html( $value ); ?></option>
						<?php endforeach; ?>
					</select>
					<?php
					echo $help; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with wp_kses_post() above.
					break;
				case 'textarea':
					// Core's textarea option is Correct Answer Info, a wp.editor (F-24 frame).
					?>
					<div class="qsm-ui-editor">
						<textarea id="<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $default ); ?></textarea>
					</div>
					<?php
					break;
				case 'multi_checkbox':
					$defaults = explode( ',', $default );
					?>
					<div class="qsm-ui-inline-choices">
						<?php foreach ( (array) $single_option['options'] as $okey => $value ) : ?>
							<label class="qsm-ui-check"><input name="<?php echo esc_attr( $key ); ?>[]" type="checkbox" value="<?php echo esc_attr( $okey ); ?>" <?php checked( in_array( (string) $okey, $defaults, true ) ); ?> /><span><?php echo esc_html( $value ); ?></span></label>
						<?php endforeach; ?>
					</div>
					<?php
					break;
				case 'single_checkbox':
					foreach ( (array) $single_option['options'] as $okey => $value ) {
						?>
						<label class="qsm-ui-check"><input name="<?php echo esc_attr( $key ); ?>" id="<?php echo esc_attr( $key ); ?>" type="checkbox" value="<?php echo esc_attr( $okey ); ?>" <?php checked( $okey === $default ); // Strict like qsm_generate_question_option(): int keys never match a string default. ?> />
							<span><?php echo wp_kses_post( '' !== $label ? $label : $heading ); // The heading is the field label; the checkbox says what it does. ?></span>
						</label>
						<?php
					}
					break;
			}
			?>
		</div>
	</div>
	<?php
}

/**
 * Displays a Core side-panel question option (Answers type, Match answer, Required)
 * with the admin UI kit look (P-06). Same row id, show/hide classes, names and ids
 * as qsm_display_question_option().
 *
 * @since 12.0.0
 * @param string $key           Option key.
 * @param array  $single_option Option definition.
 */
function qsm_display_question_option_ui( $key, $single_option ) {
	$type       = isset( $single_option['type'] ) ? $single_option['type'] : 'text';
	$show       = isset( $single_option['show'] ) ? explode( ',', $single_option['show'] ) : array();
	$show_class = '';
	if ( $show ) {
		foreach ( $show as $show_value ) {
			$show_class .= 'qsm_show_question_type_' . trim( $show_value ) . ' ';
		}
		$show_class .= ' qsm_hide_for_other';
	}
	$label   = isset( $single_option['label'] ) ? $single_option['label'] : '';
	$default = isset( $single_option['default'] ) ? $single_option['default'] : '';
	?>
	<div id="<?php echo esc_attr( $key ); ?>_area" class="qsm-row qsm-ui-qe-field qsm-ui-qe-field-<?php echo esc_attr( $type ); ?> <?php echo esc_attr( $show_class ); ?>">
		<?php
		if ( 'single_checkbox' === $type ) {
			foreach ( (array) ( isset( $single_option['options'] ) ? $single_option['options'] : array() ) as $okey => $value ) {
				// Required: the kit switch; checked still saves as today (value 0 = required).
				?>
				<label class="qsm-ui-switch-line"><input class="qsm-ui-switch" name="<?php echo esc_attr( $key ); ?>" id="<?php echo esc_attr( $key ); ?>" type="checkbox" value="<?php echo esc_attr( $okey ); ?>" <?php checked( $okey === $default ); // Strict like qsm_generate_question_option(): int keys never match a string default. ?> />
					<?php
					// Add-on options may only have a tooltip: it becomes the line under the label.
					$description = '';
					if ( ! empty( $single_option['description'] ) ) {
						$description = $single_option['description'];
					} elseif ( isset( $single_option['tooltip'] ) ) {
						$description = $single_option['tooltip'];
					}
					?>
					<span class="qsm-ui-switch-copy"><strong><?php echo wp_kses_post( rtrim( $label, '?' ) ); ?></strong><?php echo '' !== $description ? '<span>' . wp_kses_post( $description ) . '</span>' : ''; ?></span>
				</label>
				<?php
			}
		} else {
			echo qsm_question_option_ui_label( $key, $label, $single_option ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in qsm_question_option_ui_label().
			?>
			<select class="qsm-ui-select" name="<?php echo esc_attr( $key ); ?>" id="<?php echo esc_attr( $key ); ?>">
				<?php foreach ( (array) $single_option['options'] as $okey => $value ) : ?>
					<option value="<?php echo esc_attr( $okey ); ?>" <?php echo ( $okey === $default ) ? 'selected="selected"' : ''; ?>><?php echo esc_html( $value ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php
		}
		?>
	</div>
	<?php
}

/**
 * Number of questions (not deleted) in each question category.
 *
 * Questions are linked to qsm_category terms in mlw_question_terms, not through
 * term relationships, so WordPress term counts are always 0.
 *
 * @since 12.0.0
 * @return array term_id => count
 */
function qsm_question_category_counts() {
	global $wpdb;
	$rows   = $wpdb->get_results( "SELECT qt.term_id, COUNT( DISTINCT qt.question_id ) AS total FROM {$wpdb->prefix}mlw_question_terms AS qt INNER JOIN {$wpdb->prefix}mlw_questions AS q ON q.question_id = qt.question_id AND q.deleted = 0 WHERE qt.taxonomy = 'qsm_category' GROUP BY qt.term_id" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$counts = array();
	foreach ( (array) $rows as $row ) {
		$counts[ (int) $row->term_id ] = (int) $row->total;
	}
	return $counts;
}

/**
 * Prints the items of the category tree (F-25) for one parent, then their children.
 *
 * Same markup contract as wp_terms_checklist(), which qsm-admin.js and add-ons rely on:
 * li#qsm_category-{id} > label > input[name="tax_input[qsm_category][]"]#in-qsm_category-{id},
 * children in ul.children. The kit adds a collapse toggle and the question count beside the label.
 *
 * @since 12.0.0
 * @param array $by_parent Terms grouped by parent id.
 * @param int   $parent    Parent term id.
 * @param array $counts    term_id => number of questions.
 */
function qsm_question_category_tree_items( $by_parent, $parent, $counts ) {
	if ( empty( $by_parent[ $parent ] ) ) {
		return;
	}
	foreach ( $by_parent[ $parent ] as $term ) {
		$has_children = ! empty( $by_parent[ $term->term_id ] );
		?>
		<li id="qsm_category-<?php echo esc_attr( $term->term_id ); ?>">
			<?php if ( $has_children ) : ?>
				<button type="button" class="qsm-ui-tree-toggle" aria-expanded="true" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: category name */ __( 'Collapse %s', 'quiz-master-next' ), $term->name ) ); ?>"><?php echo QSM_Admin_UI::icon( 'chev' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></button>
			<?php else : ?>
				<span class="qsm-ui-tree-spacer"></span>
			<?php endif; ?>
			<label class="selectit qsm-ui-check"><input value="<?php echo esc_attr( $term->term_id ); ?>" type="checkbox" name="tax_input[qsm_category][]" id="in-qsm_category-<?php echo esc_attr( $term->term_id ); ?>"><span><?php echo esc_html( $term->name ); ?></span></label>
			<span class="qsm-ui-tree-count"><?php echo esc_html( isset( $counts[ $term->term_id ] ) ? $counts[ $term->term_id ] : 0 ); ?></span>
			<?php if ( $has_children ) : ?>
				<ul class="children">
					<?php qsm_question_category_tree_items( $by_parent, $term->term_id, $counts ); ?>
				</ul>
			<?php endif; ?>
		</li>
		<?php
	}
}

/**
 * Parent options for the "Add category" form, indented by depth.
 *
 * @since 12.0.0
 * @param array $by_parent Terms grouped by parent id.
 * @param int   $parent    Parent term id.
 * @param int   $depth     Depth.
 */
function qsm_question_category_parent_options( $by_parent, $parent = 0, $depth = 0 ) {
	if ( empty( $by_parent[ $parent ] ) ) {
		return;
	}
	foreach ( $by_parent[ $parent ] as $term ) {
		echo '<option value="' . esc_attr( $term->term_id ) . '">' . esc_html( str_repeat( '— ', $depth ) . $term->name ) . '</option>';
		qsm_question_category_parent_options( $by_parent, $term->term_id, $depth + 1 );
	}
}

/**
 * The question editor's category picker with the admin UI kit look (F-25), for
 * multiple categories. Same field names and ids as the multi_category option of
 * qsm_display_question_option(), so loading, saving and add-ons work as today.
 *
 * @since 12.0.0
 */
function qsm_display_question_category_tree_ui() {
	$terms = get_terms(
		array(
			'taxonomy'   => 'qsm_category',
			'hide_empty' => false,
			'orderby'    => 'name',
		)
	);
	$by_parent = array();
	if ( ! is_wp_error( $terms ) ) {
		foreach ( $terms as $term ) {
			$by_parent[ (int) $term->parent ][] = $term;
		}
	}
	$counts = qsm_question_category_counts();
	?>
	<div id="multi_category_area" class="qsm-row multi_category_area qsm-ui-qe-field">
		<div class="qsm-ui-tree-picker qsm-ui-cat-tree">
			<div class="qsm-ui-input-icon">
				<?php echo QSM_Admin_UI::icon( 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?>
				<?php // Today's search box: qsm-admin.js filters the list and keeps the parents of matches visible. ?>
				<input type="text" class="qsm-category-filter qsm-ui-input qsm-ui-input-sm" placeholder="<?php esc_attr_e( 'Search categories', 'quiz-master-next' ); ?>" aria-label="<?php esc_attr_e( 'Search categories', 'quiz-master-next' ); ?>">
			</div>
			<div id="multi_categories_wrapper" class="categorydiv qsm_categories_list qsm-ui-cat-tree-list">
				<ul id="multicategories_checklist" class="qsm_category_checklist categorychecklist form-no-clear qsm-ui-tree" aria-label="<?php esc_attr_e( 'Categories', 'quiz-master-next' ); ?>">
					<?php qsm_question_category_tree_items( $by_parent, 0, $counts ); ?>
				</ul>
				<p class="qsm-ui-caption qsm-ui-cat-tree-empty"><?php esc_html_e( 'No categories yet.', 'quiz-master-next' ); ?></p>
			</div>
			<?php if ( current_user_can( 'manage_qsm_quiz_categories' ) ) : ?>
				<div class="qsm-ui-tree-foot">
					<button type="button" class="qsm-ui-btn qsm-ui-btn-link qsm-ui-cat-add-toggle" aria-expanded="false"><?php echo QSM_Admin_UI::icon( 'plus', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><?php esc_html_e( 'Add category', 'quiz-master-next' ); ?></button>
					<div class="qsm-ui-tree-add qsm-ui-cat-add" hidden>
						<input type="text" class="qsm-ui-input qsm-ui-input-sm qsm-ui-cat-add-name" placeholder="<?php esc_attr_e( 'Category name', 'quiz-master-next' ); ?>" aria-label="<?php esc_attr_e( 'New category name', 'quiz-master-next' ); ?>">
						<select class="qsm-ui-select qsm-ui-input-sm qsm-ui-cat-add-parent" aria-label="<?php esc_attr_e( 'Parent category', 'quiz-master-next' ); ?>">
							<option value="-1"><?php esc_html_e( 'No parent', 'quiz-master-next' ); ?></option>
							<?php qsm_question_category_parent_options( $by_parent ); ?>
						</select>
						<button type="button" class="qsm-ui-btn qsm-ui-btn-sm qsm-ui-btn-primary qsm-ui-cat-add-save"><?php esc_html_e( 'Add', 'quiz-master-next' ); ?></button>
						<p class="qsm-ui-field-msg qsm-ui-cat-add-msg" role="status"></p>
					</div>
				</div>
			<?php endif; ?>
		</div>
	</div>
	<?php
}

/**
 * @since 8.2.3
 * Settings to create Quiz
 */
if ( ! function_exists( 'qsm_settings_to_create_quiz' ) ) {
	function qsm_settings_to_create_quiz( $require_field = false ) {
		global $globalQuizsetting, $mlwQuizMasterNext, $themes_data;

		$quiz_setting_option = array(
			'form_type'                              => array(
				'label'   => __( 'Form Type', 'quiz-master-next' ),
				'value'   => $globalQuizsetting['form_type'],
				'default' => 0,
				'type'    => 'select',
				'options' => array(
					array(
						'label' => __( 'Quiz', 'quiz-master-next' ),
						'value' => 0,
					),
					array(
						'label' => __( 'Survey', 'quiz-master-next' ),
						'value' => 1,
					),
					array(
						'label' => __( 'Simple Form', 'quiz-master-next' ),
						'value' => 2,
					),
				),
			),
			'system'                                 => array(
				'label'   => __( 'Grading System', 'quiz-master-next' ),
				'value'   => $globalQuizsetting['system'],
				'default' => 0,
				'type'    => 'radio',
				'options' => array(
					array(
						'label' => __( 'Correct/Incorrect', 'quiz-master-next' ),
						'value' => 0,
					),
					array(
						'label' => __( 'Points', 'quiz-master-next' ),
						'value' => 1,
					),
					array(
						'label' => __( 'Both', 'quiz-master-next' ),
						'value' => 3,
					),
				),
				'help'    => __( 'Select the system for grading the quiz.', 'quiz-master-next' ),
			),
			'show_question_featured_image_in_result' => array(
				'label'   => __( 'Show question featured image in results page', 'quiz-master-next' ),
				'value'   => $globalQuizsetting['show_question_featured_image_in_result'],
				'type'    => 'toggle',
				'options' => array(
					array(
						'value' => 1,
					),
				),
				'default' => 0,
			),
			'enable_pagination_quiz'                 => array(
				'label'   => __( 'Show current page number', 'quiz-master-next' ),
				'value'   => $globalQuizsetting['enable_pagination_quiz'],
				'type'    => 'toggle',
				'options' => array(
					array(
						'value' => 1,
					),
				),
				'default' => 0,
			),
			'progress_bar'                           => array(
				'label'   => __( 'Show progress bar', 'quiz-master-next' ),
				'value'   => $globalQuizsetting['progress_bar'],
				'type'    => 'toggle',
				'options' => array(
					array(
						'value' => 1,
					),
				),
				'default' => 0,
			),
			'require_log_in'                         => array(
				'label'   => __( 'Require User Login', 'quiz-master-next' ),
				'value'   => $globalQuizsetting['require_log_in'],
				'type'    => 'toggle',
				'options' => array(
					array(
						'value' => 1,
					),
				),
				'default' => 0,
				'help'    => __( 'Enabling this allows only logged in users to take the quiz', 'quiz-master-next' ),
			),
			'timer_limit'                            => array(
				'label'   => __( 'Time Limit (in Minute)', 'quiz-master-next' ),
				'value'   => $globalQuizsetting['timer_limit'],
				'type'    => 'number',
				'default' => 0,
				'help'    => __( 'Leave 0 for no time limit', 'quiz-master-next' ),
			),
			'pagination'                             => array(
				'label'   => __( 'Questions Per Page', 'quiz-master-next' ),
				'value'   => $globalQuizsetting['pagination'],
				'type'    => 'number',
				'default' => 0,
				'help'    => __( 'Override the default pagination created on questions tab', 'quiz-master-next' ),
			),
			'enable_contact_form'                    => array(
				'label'   => __( 'Display a contact form after quiz', 'quiz-master-next' ),
				'value'   => $globalQuizsetting['contact_info_location'],
				'type'    => 'toggle',
				'options' => array(
					array(
						'value' => 1,
					),
				),
			),
			'disable_first_page'                     => array(
				'label'   => __( 'Disable first page on quiz', 'quiz-master-next' ),
				'value'   => $globalQuizsetting['disable_first_page'],
				'type'    => 'toggle',
				'options' => array(
					array(
						'value' => 1,
					),
				),
				'default' => 0,
			),
		);
		$quiz_setting_option = apply_filters( 'qsm_quiz_wizard_settings_option', $quiz_setting_option );
		$fields = array();
		foreach ( $quiz_setting_option as $key => $single_setting ) {
			$single_setting['id'] = $key;
			if ( ! $require_field ) {
				echo '<div class="input-group" id="qsm-quiz-options-' . esc_html( $key ) . '">';
				QSM_Fields::generate_field( $single_setting, $single_setting['value'] );
				echo '</div>';
			} else {
				$fields[] = $single_setting;
			}
		}
		if ( $require_field ) {
			return $fields;
		}
	}
}

/**
 * @since 7.0
 * @return array Template Variable
 */
function qsm_text_template_variable_list() {
	$variable_list   = array(
		'Core' => array(
			'%POINT_SCORE%'               => __( 'Score for the quiz when using points', 'quiz-master-next' ),
			'%MAXIMUM_POINTS%'            => __( 'Maximum possible points one can score', 'quiz-master-next' ),
			'%MINIMUM_POINTS%'            => __( 'Minimum possible points one can score', 'quiz-master-next' ),
			'%AVERAGE_POINT%'             => __( 'The average amount of points user had per question', 'quiz-master-next' ),
			'%AMOUNT_CORRECT%'            => __( 'The number of correct answers the user had', 'quiz-master-next' ),
			'%AMOUNT_INCORRECT%'          => __( 'The number of incorrect answers the user had', 'quiz-master-next' ),
			'%AMOUNT_ATTEMPTED%'          => __( 'The number of questions are attempted', 'quiz-master-next' ),
			'%TOTAL_QUESTIONS%'           => __( 'The total number of questions in the quiz', 'quiz-master-next' ),
			'%CORRECT_SCORE%'             => __( 'Score for the quiz when using correct answers', 'quiz-master-next' ),
			'%USER_NAME%'                 => __( 'The name the user entered before the quiz', 'quiz-master-next' ),
			'%FULL_NAME%'                 => __( 'The full name of user with first name and last name', 'quiz-master-next' ),
			'%USER_BUSINESS%'             => __( 'The business the user entered before the quiz', 'quiz-master-next' ),
			'%USER_PHONE%'                => __( 'The phone number the user entered before the quiz', 'quiz-master-next' ),
			'%USER_EMAIL%'                => __( 'The email the user entered before the quiz', 'quiz-master-next' ),
			'%QUIZ_NAME%'                 => __( 'The name of the quiz', 'quiz-master-next' ),
			'%QUIZ_LINK%'                 => __( 'The link of the quiz', 'quiz-master-next' ),
			'%QUESTIONS_ANSWERS%'         => __( 'Shows the question, the answer the user provided, and the correct answer', 'quiz-master-next' ),
			'%COMMENT_SECTION%'           => __( 'The comments the user entered into comment box if enabled', 'quiz-master-next' ),
			'%TIMER%'                     => __( 'The amount of time user spent on quiz in seconds', 'quiz-master-next' ),
			'%TIMER_MINUTES%'             => __( 'The amount of time user spent on quiz in minutes i.e. If total time is 3 minutes 38 seconds. This will output 3', 'quiz-master-next' ),
			'%TIMER_SECONDS%'             => __( 'The left over seconds user spent on quiz. i.e. If total time is 3 minutes 38 seconds. This will output 38', 'quiz-master-next' ),
			'%CATEGORY_POINTS_X%'         => __( 'X: Category name - The amount of points a specific category earned.', 'quiz-master-next' ),
			'%CATEGORY_SCORE_X%'          => __( 'X: Category name - This variable displays the percentage achieved in the selected category.', 'quiz-master-next' ),
			'%CATEGORY_AVERAGE_POINTS%'   => __( 'The average points from all categories.', 'quiz-master-next' ),
			'%CATEGORY_AVERAGE_SCORE%'    => __( 'The average score from all categories.', 'quiz-master-next' ),
			'%QUESTION_MAX_POINTS%'       => __( 'Maximum points of the question', 'quiz-master-next' ),
			'%RESULT_LINK%'               => __( 'The link of the result page.', 'quiz-master-next' ),
			'%CONTACT_X%'                 => __( 'Value user entered into contact field. X is # of contact field. For example, first contact field would be %CONTACT_1%', 'quiz-master-next' ),
			'%CONTACT_ALL%'               => __( 'Value user entered into contact field. X is # of contact field. For example, first contact field would be %CONTACT_1%', 'quiz-master-next' ),
			'%AVERAGE_CATEGORY_POINTS_X%' => __( 'X: Category name - The average amount of points a specific category earned.', 'quiz-master-next' ),
			'%QUESTION_ANSWER_X%'         => __( 'X = Question ID. It will show result of particular question.', 'quiz-master-next' ),
			'%ANSWER_X%'                  => __( 'X = Question ID. It will show result of particular question.', 'quiz-master-next' ),
			'%TIME_FINISHED%'             => __( 'Display time after quiz submission.', 'quiz-master-next' ),
			'%QUESTIONS_ANSWERS_EMAIL%'   => __( 'Shows the question, the answer provided by user, and the correct answer.', 'quiz-master-next' ),
			'%QSM_START_QUIZ_DATE%'       => __( 'The scheduled start date/time of the quiz.', 'quiz-master-next' ),
			'%QSM_END_QUIZ_DATE%'         => __( 'The scheduled end date/time of the quiz.', 'quiz-master-next' ),

		),
	);
	$variable_list   = apply_filters( 'qsm_text_variable_list', $variable_list );
	return $variable_list;
}

add_action( 'admin_init', 'qsm_update_question_type_col_val' );

/**
 * Replace `fill-in-the-blank` value in question_type_column for Fill
 * In The Blank question types.
 *
 * @since version 6.4.12
 */
function qsm_update_question_type_col_val() {
	global $wpdb;
	global $mlwQuizMasterNext;

	if ( version_compare( $mlwQuizMasterNext->version, '6.4.12', '<' ) ) {
		if ( 1 !== intval( get_option( 'qsm_upated_question_type_val' ) ) ) {
			$table_name  = $wpdb->prefix . 'mlw_questions';
			$status      = $wpdb->query(
				$wpdb->prepare(
					'UPDATE ' . $table_name . " SET `question_type_new` = REPLACE( `question_type_new`, 'fill-in-the-blank', %d )", 14
				)
			);

			if ( $status ) {
				update_option( 'qsm_upated_question_type_val', '1' );
			}
		}
	}
}

/**
 * Check and create table if not present
 *
 * @since 7.0.0
 */
function qsm_check_create_tables() {
	global $wpdb;
	$install = false;

	$quiz_table_name = $wpdb->prefix . 'mlw_quizzes';
	if ( $wpdb->get_var( "SHOW TABLES LIKE '$quiz_table_name'" ) !== $quiz_table_name ) {
		$install = true;
	}

	$quiz_theme_table_name = $wpdb->prefix . 'mlw_themes';
	if ( $wpdb->get_var( "SHOW TABLES LIKE '$quiz_theme_table_name'" ) !== $quiz_theme_table_name ) {
		$install = true;
	}

	$question_terms_table_name = $wpdb->prefix . 'mlw_question_terms';
	if ( $wpdb->get_var( "SHOW TABLES LIKE '$question_terms_table_name'" ) !== $question_terms_table_name ) {
		$install = true;
	}

	if ( $install ) {
		QSM_Install::install();
	}
}

add_action( 'admin_init', 'qsm_check_create_tables' );

/**
 * Redirect the admin old slug to new slug
 *
 * @since 7.0.0
 */
function qsm_admin_page_access_func() {
	if ( isset( $_GET['page'] ) && sanitize_text_field( wp_unslash( $_GET['page'] ) ) == 'quiz-master-next/mlw_quizmaster2.php' ) {
		wp_safe_redirect( admin_url( 'admin.php?page=qsm_dashboard' ) );
		exit;
	}
}

add_action( 'admin_page_access_denied', 'qsm_admin_page_access_func' );

function qsm_fetch_theme_data() {
	global $themes_data;
	$themes_data = qsm_get_widget_data( 'themes' );
}

function qsm_get_installed_theme( $saved_quiz_theme, $wizard_theme_list = '', $caller = '' ) {
	global $mlwQuizMasterNext;
	global $pro_themes;
	$active_themes   = $mlwQuizMasterNext->theme_settings->get_active_themes();
	$theme_folders   = array();
	if ( ! empty( $active_themes ) ) {
		foreach ( $active_themes as $dir ) {
			$theme_dir = WP_PLUGIN_DIR . '/' . $dir['theme'];
			if ( is_dir( $theme_dir ) ) {
				$theme_folders[] = $dir;
			}
		}
	}
	if ( 'qsm_theme_defaults' !== $caller ) {
	?>
	<div class="theme-wrapper qsm-default-theme theme <?php echo '' == $saved_quiz_theme || 0 == $saved_quiz_theme ? 'active' : ''; ?>">
		<input style="display: none" type="radio" name="quiz_theme_id" value="0" <?php checked( $saved_quiz_theme, '0', true ); ?>>
		<div class="theme-screenshot" id="qsm-theme-screenshot">
			<img alt="" src="<?php echo esc_url( QSM_PLUGIN_URL ) . '/assets/screenshot-default-theme.png'; ?>">
			<div class="downloaded-theme-button">
				<span class="button button-primary"><?php esc_html_e( 'Select', 'quiz-master-next' ); ?></span>
			</div>
		</div>
		<div class="theme-id-container">
			<h2 class="theme-name" id="emarket-name"><?php esc_html_e( 'Default Theme', 'quiz-master-next' ); ?></h2>
			<div class="theme-actions">
				<?php if ( 0 !== $saved_quiz_theme && '' !== $saved_quiz_theme ) { ?>
					<button class="button qsm-activate-theme"><?php esc_html_e( 'Activate', 'quiz-master-next' ); ?></button>
				<?php } ?>
			</div>
		</div>
	</div>
	<?php } do_action( 'qsm_add_after_default_theme' ); ?>
	<?php
	if ( $theme_folders ) {
		$default_themes = 'qsm_theme_defaults' === $caller ? qsm_get_theme_defaults_themes() : array();
		foreach ( $theme_folders as $key => $theme ) {
			$theme_name  = $theme['theme'];
			$theme_id    = $theme['id'];
			if ( 'qsm_theme_defaults' === $caller && ! in_array( $theme['theme_name'], $default_themes, true ) ) {
				continue;
			}
			?>
			<div class="theme-wrapper <?php echo esc_attr( $theme_name ); ?> theme <?php echo $theme_id == $saved_quiz_theme ? 'active' : ''; ?>">
				<input style="display: none" type="radio" name="quiz_theme_id" value="<?php echo intval( $theme_id ); ?>" <?php checked( $saved_quiz_theme, $theme_id, true ); ?>>
				<div class="theme-screenshot" id="qsm-theme-screenshot">
					<img alt="" src="<?php echo esc_url( WP_PLUGIN_URL . '/' . $theme_name . '/screenshot.png' ); ?>" />
					<div class="downloaded-theme-button">
						<span class="button button-primary"><?php esc_html_e( 'Select', 'quiz-master-next' ); ?></span>
					</div>
				</div>
				<span class="more-details" style="display: none;"><?php esc_html_e( 'Templates', 'quiz-master-next' ); ?></span>
				<div class="theme-id-container">
					<h2 class="theme-name" id="emarket-name"><?php echo esc_attr( $theme['theme_name'] ); ?></h2>
					<div class="theme-actions">
						<?php
						$button = "";
						if ( $saved_quiz_theme === $theme_id || 'qsm_theme_defaults' === $caller ) {
							if ( 'qsm_theme_defaults' === $caller ) {
								$button = '<a class="button button-primary qsm-customize-color-settings" data-modal-id="' . esc_attr( $theme_id ) . '" href="javascript:void(0)">' . esc_html__( 'Customize', 'quiz-master-next' ) .' </a>';
							} else {
								$button = '<a class="button button-primary qsm-customize-color-settings" href="javascript:void(0)">' . esc_html__( 'Customize', 'quiz-master-next' ) .' </a>';
							}
						}elseif ( 'wizard_theme_list' !== $wizard_theme_list ) {
							$button = '<button class="button qsm-activate-theme"> ' . esc_html__( 'Activate', 'quiz-master-next' ) . '</button>';
						}
						$button = apply_filters( 'qsm_themes_action_button', $button, $theme, $active_themes );
						echo wp_kses_post($button);
						?>
					</div>
				</div>
			</div>
			<?php
			do_action( 'qsm_add_after_themes' );
		}
	}
}

/**
 * Badge and buy link for a theme that is not installed: paid themes are sold through the
 * bundles, so the badge names the cheapest bundle that includes the theme and the link goes
 * to the bundle pricing. All Access holders already own every theme, so they get the
 * theme's download page instead.
 *
 * @since 12.0.0
 * @param string $theme_name Theme name as listed in parsing_script.json, e.g. 'Fortune'.
 * @param string $theme_url  The theme's own page (UTM already added).
 * @param bool   $is_paid    Whether the theme is a paid theme.
 * @return array { badge, text, url }
 */
function qsm_get_theme_bundle_cta( $theme_name, $theme_url, $is_paid ) {
	/**
	 * Filters the badge, button text and link on a theme card for a theme that is not installed
	 * (Style tab and new-quiz wizard). Return an array with 'badge', 'text' and 'url'.
	 *
	 * @since 12.0.0
	 * @param array  $cta        Default call to action.
	 * @param string $theme_name Theme name.
	 * @param string $theme_url  Theme page URL.
	 * @param bool   $is_paid    Whether the theme is paid.
	 */
	$cta = qsm_get_default_theme_bundle_cta( $theme_name, $theme_url, $is_paid );
	return wp_parse_args( (array) apply_filters( 'qsm_theme_bundle_cta', $cta, $theme_name, $theme_url, $is_paid ), $cta );
}

/**
 * The default call to action for qsm_get_theme_bundle_cta().
 *
 * @since 12.0.0
 * @param string $theme_name Theme name.
 * @param string $theme_url  Theme page URL.
 * @param bool   $is_paid    Whether the theme is paid.
 * @return array 'badge', 'text' and 'url'.
 */
function qsm_get_default_theme_bundle_cta( $theme_name, $theme_url, $is_paid ) {
	if ( ! $is_paid ) {
		return array(
			'badge' => '',
			'text'  => __( 'Download', 'quiz-master-next' ),
			'url'   => $theme_url,
		);
	}
	$bundle = qsm_get_addon_entry_bundle( $theme_name );
	if ( function_exists( 'qsm_has_active_all_access' ) && qsm_has_active_all_access() ) {
		return array(
			'badge' => '' !== $bundle ? $bundle : __( 'Paid', 'quiz-master-next' ),
			'text'  => __( 'Download', 'quiz-master-next' ),
			'url'   => $theme_url,
		);
	}
	return array(
		'badge' => '' !== $bundle ? $bundle : __( 'Paid', 'quiz-master-next' ),
		/* translators: %s: bundle name, e.g. All Access. */
		'text'  => '' !== $bundle ? sprintf( __( 'Get %s', 'quiz-master-next' ), $bundle ) : __( 'Buy Now', 'quiz-master-next' ),
		'url'   => add_query_arg( 'utm_term', sanitize_title( '' !== $bundle ? $bundle : 'bundles' ), qsm_get_plugin_link( 'pricing', 'style_tab', 'themes', 'theme_' . sanitize_title( $theme_name ), 'qsm_plugin_upsell' ) ),
	);
}

function qsm_get_default_wizard_themes() {
	global $mlwQuizMasterNext;
	global $themes_data;
	global $pro_themes;
	$installed_themes    = $mlwQuizMasterNext->theme_settings->get_installed_themes();
	/**
	 * Filters the themes offered (when not installed) on the Style tab and in the new-quiz
	 * wizard, in display order. Names as listed in the themes feed, e.g. 'Fortune'.
	 *
	 * @since 12.0.0
	 * @param string[] $default_themes Theme names.
	 */
	$default_themes      = (array) apply_filters( 'qsm_wizard_default_themes', array( 'Fortune', 'Sigma', 'Pixel', 'Sapience', 'Breeze', 'Fragrance', 'Pool', 'Ivory', 'Companion', 'Serene' ) );
	$default_themes_data = array();
	$keys_to_unset       = array();
	if ( ! empty( $themes_data ) ) {
		foreach ( $default_themes as $theme ) {
			$key = array_search( $theme, array_column( $installed_themes, 'theme_name' ), true );
			if ( false !== $key && $installed_themes[ $key ]['theme_active'] && file_exists( WP_PLUGIN_DIR . '/' . $installed_themes[ $key ]['theme'] ) ) { // installed themes to be removed
				$key_to_unset = array_search( $theme, array_column( $themes_data, 'name' ), true );
				if ( false !== $key_to_unset ) {
					$keys_to_unset[] = $key_to_unset;
				}
			} else {
				$key_to_move = array_search( $theme, array_column( $themes_data, 'name' ), true );
				if ( false !== $key_to_move ) {
					array_push( $default_themes_data, $themes_data[ $key_to_move ] );
					// $keys_to_unset[] = $key_to_move;
				}
			}
		}
		foreach ( $installed_themes as $theme ) {
			$key = array_search( $theme['theme_name'], array_column( $themes_data, 'name' ), true );
			if ( false !== $key ) { // installed themes to be removed
				$keys_to_unset[] = $key;
			}
		}
	}
	$keys_to_unset = array_unique( $keys_to_unset );
	rsort( $keys_to_unset );
	foreach ( $keys_to_unset as $key ) {
		unset( $themes_data[ $key ] );
	}
	if ( ! empty( $default_themes_data ) ) {
		?><div class="themes-container"><?php
		foreach ( $default_themes_data as $key => $theme ) {
			$theme_name          = $theme['name'];
			$theme_screenshot    = $theme['img'];
			$theme_url           = qsm_get_utm_link( $theme['link'], 'new_quiz', 'themes', 'quizsurvey_buy_' . sanitize_title( $theme_name ) );
			$theme_demo          = qsm_get_utm_link( $theme['demo'], 'new_quiz', 'themes', 'quizsurvey_preview_' . sanitize_title( $theme_name ) );
			$is_paid_theme       = in_array( $theme_name, $pro_themes, true );
			$theme_cta           = qsm_get_theme_bundle_cta( $theme_name, $theme_url, $is_paid_theme );
			?>
			<div class="theme-wrapper theme market-theme">
				<div class="theme-screenshot" id="qsm-theme-screenshot">
					<img alt="" src="<?php echo esc_url( $theme_screenshot ); ?>" />
					<div class="market-theme-url">
						<a class="button button-primary" target="_blank" rel="noopener" href="<?php echo esc_url( $theme_demo ); ?>"><?php esc_html_e( 'Live Preview', 'quiz-master-next' ); ?></a>
						<a class="button qsm-theme-buynow-btn" target="_blank" rel="noopener" href="<?php echo esc_url( $theme_cta['url'] ); ?>"><?php echo esc_html( $theme_cta['text'] ); ?>
						</a>
					</div>
				</div>
				<div class="theme-id-container">
					<h2 class="theme-name" id="emarket-name"><?php echo esc_attr( $theme_name ); ?></h2>
					<?php if ( $is_paid_theme && '' !== $theme_cta['badge'] ) : ?>
						<?php // Which bundle includes the theme: a quiet tag next to the name (it was a bright badge over the screenshot). ?>
						<span class="qsm-ui-st-theme-tier"><?php echo QSM_Admin_UI::icon( 'lock', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><?php echo esc_html( $theme_cta['badge'] ); ?></span>
					<?php endif; ?>
				</div>
			</div>
			<?php
		}
		?></div><?php
	}
}

function qsm_get_market_themes() {
	global $themes_data, $pro_themes;
	if ( ! empty( $themes_data ) ) {
		?><div class="themes-container"><?php
		foreach ( $themes_data as $key => $theme ) {
			$theme_name          = $theme['name'];
			$theme_screenshot    = $theme['img'];
			$theme_url           = qsm_get_utm_link( $theme['link'], 'new_quiz', 'themes', 'quizsurvey_buy_' . sanitize_title( $theme_name ) );
			$theme_demo          = qsm_get_utm_link( $theme['demo'], 'new_quiz', 'themes', 'quizsurvey_preview_' . sanitize_title( $theme_name ) );
			?>
			<div class="theme-wrapper theme market-theme">
				<div class="theme-screenshot" id="qsm-theme-screenshot">
					<?php if ( in_array( $theme_name, $pro_themes, true ) ) { ?>
						<span class="qsm-badge"><?php esc_html_e( 'Paid', 'quiz-master-next' ); ?></span>
					<?php } ?>
					<img alt="" src="<?php echo esc_url( $theme_screenshot ); ?>" />
					<div class="market-theme-url">
						<a class="button button-primary" target="_blank" rel="noopener"	href="<?php echo esc_url( $theme_demo ); ?>"><?php esc_html_e( 'Live Preview', 'quiz-master-next' ); ?></a>
						<a class="button" target="_blank" rel="noopener" href="<?php echo esc_url( $theme_url ); ?>">
							<?php echo in_array( $theme_name, $pro_themes, true ) ? esc_html__( 'Buy Now', 'quiz-master-next' ) : esc_html__( 'Download', 'quiz-master-next' ); ?>
						</a>
					</div>
				</div>
				<div class="theme-id-container">
					<h2 class="theme-name" id="emarket-name"><?php echo esc_html( $theme_name ); ?></h2>
				</div>
			</div>
			<?php
		}
		?></div><?php
	} else {
		?>
		<div class="empty-market-place">
			<span class="dashicons dashicons-welcome-widgets-menus"></span><br />
			<span class="no-themes-message"><?php esc_html_e( 'No more themes found.', 'quiz-master-next' ); ?></span>
		</div>
		<?php
	}
}

/**
 * Sanitizes multi-dimentional array
 *
 * @since 7.3.5
 */
function qsm_sanitize_rec_array( $array, $textarea = false ) {
	if ( ! is_array( $array ) ) {
        return $textarea ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
    }
    foreach ( $array as $key => $value ) {
        if ( is_array( $value ) ) {
            $array[ $key ] = qsm_sanitize_rec_array( $value, $textarea );
        } else {
			$array[ $key ] = $textarea ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
        }
    }
	return $array;
}

function qsm_advance_question_type_upgrade_popup() {
	$qsm_pop_up_arguments = array(
		"id"           => 'modal-advanced-question-type',
		"addon"        => 'Advanced Question Types',
		"title"        => __('Go Beyond Standard Questions', 'quiz-master-next'),
		"description"  => __('Make your quizzes more engaging with the Advanced Question Types Addon.', 'quiz-master-next'),
		"chart_image"  => plugins_url('', __DIR__) . '/images/advanced_question_type.png',
		"information"  => __('QSM Addon Bundle is the best way to get all our add-ons at a discount. Upgrade to save 95% today OR you can buy Advanced Question Addon separately.', 'quiz-master-next'),
		"buy_btn_text" => __('Buy Advanced Questions Addon', 'quiz-master-next'),
		"doc_link"     => qsm_get_plugin_link( 'docs/question-types', 'qsm_list', 'advance-question_type', 'advance-question-upsell_read_documentation', 'qsm_plugin_upsell' ),
		"upgrade_link" => qsm_get_plugin_link( 'pricing', 'qsm_list', 'advance-question_type', 'advance-question-upsell_upgrade', 'qsm_plugin_upsell' ),
		"addon_link"   => qsm_get_plugin_link( 'downloads/advanced-question-types', 'qsm_list', 'advance-question_type', 'advance-question-upsell_buy_addon', 'qsm_plugin_upsell' ),
		"list_items"   => array(
			__("Use Matching Pairs for interactive learning", "quiz-master-next"),
			__("Add Radio Grid & Checkbox Grid for structured responses", "quiz-master-next"),
			__("Enhance user experience with flexible question formats", "quiz-master-next"),
		),
	);
	qsm_admin_upgrade_popup($qsm_pop_up_arguments);
}

function qsm_admin_upgrade_popup( $args = array(), $type = 'popup' ) {
	if ( 'page' == $type ) {
		// Shown in place of a locked tab or section (Export, Reporting, Proctoring, ...).
		echo '<div class="qsm-upgrade-page-content qsm-upsell-page">';
		qsm_admin_upgrade_content( $args, 'page' );
		echo '</div>';
	}
	?>
	<div class="qsm-popup qsm-popup-slide qsm-standard-popup qsm-popup-upgrade qsm-updated-upgrade-popup" id="<?php echo esc_attr( $args['id'] ); ?>" aria-hidden="false"  style="display:none">
		<div class="qsm-popup__overlay" tabindex="-1" data-micromodal-close>
			<div class="qsm-popup__container" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr( isset( $args['title'] ) ? $args['title'] : '' ); ?>">
				<a class="qsm-popup__close qsm-popup-upgrade-close qsm-upsell-close" aria-label="<?php esc_attr_e( 'Close', 'quiz-master-next' ); ?>" data-micromodal-close></a>
				<main class="qsm-popup__content" id="modal-2-content">
					<?php qsm_admin_upgrade_content( $args ); ?>
				</main>
			</div>
		</div>
	</div>
	<?php
}

/**
 * Whether the site has an active All Access license: the QSM Installer holds a valid
 * All Access key whose expiry date (if any) has not passed. Such sites own every add-on
 * and theme, so bundle offers are not shown to them.
 *
 * @since 12.0.0
 * @return bool
 */
function qsm_has_active_all_access() {
	if ( ! class_exists( 'QSM_Installer' ) || ! method_exists( 'QSM_Installer', 'get_installer_option' ) ) {
		return false;
	}
	$settings = QSM_Installer::get_installer_option();
	$bundle   = isset( $settings['bundle'] ) ? strtolower( trim( $settings['bundle'] ) ) : '';
	if ( 'allaccess' !== $bundle ) {
		// Older installs keep only the product name ("All Access").
		$name   = isset( $settings['current_bundle'] ) ? strtolower( preg_replace( '/[^A-Za-z]/', '', $settings['current_bundle'] ) ) : '';
		$bundle = $name;
	}
	if ( 'allaccess' !== $bundle || empty( $settings['license_key'] ) || 'valid' !== ( isset( $settings['license_status'] ) ? $settings['license_status'] : '' ) ) {
		return false;
	}
	$expiry = isset( $settings['expiry_date'] ) ? trim( (string) $settings['expiry_date'] ) : '';
	if ( '' === $expiry || 'lifetime' === strtolower( $expiry ) ) {
		return true;
	}
	$expires_at = strtotime( $expiry );
	return false === $expires_at || $expires_at >= strtotime( gmdate( 'Y-m-d' ) );
}

/**
 * Returns the "Grab the Bundle & Save 90%" link to the pricing page with UTM parameters,
 * or an empty string when the site already has an active All Access license.
 *
 * @since 12.0.0
 * @param string $source  utm_source, e.g. 'create_quiz' or 'templates'.
 * @param string $medium  utm_medium, e.g. 'bundles'.
 * @param string $content utm_content, where the button sits.
 * @param array  $args    class (CSS class), text (button label), title (tooltip), icon (QSM_Admin_UI icon or ''),
 *                        url (a ready pricing link with its own UTM; replaces the one built from the first three arguments).
 * @return string Escaped HTML.
 */
function qsm_get_bundle_button( $source = 'qsm', $medium = 'bundles', $content = '', $args = array() ) {
	if ( qsm_has_active_all_access() ) {
		return '';
	}
	$args = wp_parse_args(
		$args,
		array(
			'class' => 'qsm-bundle-link',
			'text'  => __( 'Grab the Bundle & Save 90%', 'quiz-master-next' ),
			'title' => __( 'The bundle includes every theme and add-on.', 'quiz-master-next' ),
			'icon'  => 'star',
			'url'   => '',
		)
	);
	$url  = '' !== $args['url'] ? $args['url'] : qsm_get_plugin_link( 'pricing', $source, $medium, $content, 'qsm_plugin_upsell' );
	$icon = ( '' !== $args['icon'] && class_exists( 'QSM_Admin_UI' ) ) ? QSM_Admin_UI::icon( $args['icon'], 'qsm-ui-icon-sm' ) : '';
	$title = '' !== $args['title'] ? ' title="' . esc_attr( $args['title'] ) . '"' : '';
	return '<a class="' . esc_attr( $args['class'] ) . '" href="' . esc_url( $url ) . '" target="_blank" rel="noopener"' . $title . '>' . $icon . esc_html( $args['text'] ) . '</a>';
}

/**
 * Where an All Access holder installs a missing add-on: the QSM Installer's Extensions page
 * when the installer is active and the user can install plugins, otherwise the account
 * downloads on quizandsurveymaster.com.
 *
 * @since 12.0.0
 * @return string
 */
function qsm_get_addon_install_url() {
	if ( class_exists( 'QSM_Installer' ) && current_user_can( 'activate_plugins' ) ) {
		return admin_url( 'admin.php?page=qsm_addons' );
	}
	return qsm_get_utm_link( 'https://quizandsurveymaster.com/account', 'qsm', 'upgrade-box', 'install_addon' );
}

/**
 * The cheapest QSM bundle that includes an add-on or theme, read from the bundle tags of the
 * add-on and theme lists shipped in data/parsing_script.json.
 *
 * @since 12.0.0
 * @param string $addon_name Add-on name as listed in parsing_script.json, e.g. 'Webhooks'.
 * @return string Bundle name ('Basic Bundle', 'Plus Bundle', 'Pro Bundle' or 'All Access'), or '' when unknown.
 */
function qsm_get_addon_entry_bundle( $addon_name ) {
	static $addons = null;
	if ( '' === trim( (string) $addon_name ) ) {
		return '';
	}
	if ( null === $addons ) {
		$data   = qsm_get_parsing_script_data();
		$addons = ( is_array( $data ) && ! empty( $data['all_addons'] ) && is_array( $data['all_addons'] ) ) ? $data['all_addons'] : array();
		// Themes carry the same bundle tags; they are matched by name like add-ons.
		if ( is_array( $data ) && ! empty( $data['themes'] ) && is_array( $data['themes'] ) ) {
			$addons = array_merge( $addons, $data['themes'] );
		}
	}
	$tiers = array( 'Basic Bundle', 'Plus Bundle', 'Pro Bundle', 'All Access' );
	foreach ( $addons as $addon ) {
		if ( ! isset( $addon['name'] ) || 0 !== strcasecmp( trim( $addon['name'] ), trim( $addon_name ) ) || empty( $addon['tags'] ) || ! is_array( $addon['tags'] ) ) {
			continue;
		}
		$tags = wp_list_pluck( $addon['tags'], 'name' );
		foreach ( $tiers as $tier ) {
			if ( in_array( $tier, $tags, true ) ) {
				return $tier;
			}
		}
	}
	return '';
}

/**
 * Prints the upsell box for a premium add-on: what it does, then the bundle offer
 * (every add-on and theme in one license). The single add-on is not sold here, so
 * buy_btn_text and addon_link are accepted for backward compatibility but unused.
 *
 * Used inside the upgrade popups and, with $type 'page', in place of a locked tab.
 *
 * @param array  $args title, description, list_items, upgrade_link, doc_link, addon (add-on name in parsing_script.json,
 *                     used to name the cheapest bundle that includes it). buy_btn_text and addon_link are ignored.
 * @param string $type 'popup' or 'page'.
 */
function qsm_admin_upgrade_content( $args = array(), $type = 'popup' ) {
	$defaults = array(
		'id'           => '',
		'title'        => '',
		'description'  => '',
		'list_items'   => array(),
		'buy_btn_text' => __( 'Buy Addon', 'quiz-master-next' ),
		'doc_link'     => qsm_get_plugin_link( 'docs/add-ons', 'qsm', 'upgrade-box', 'read_documentation', 'qsm_plugin_upsell' ),
		'upgrade_link' => qsm_get_plugin_link( 'pricing', 'qsm', 'upgrade-box', 'upgrade', 'qsm_plugin_upsell' ),
		'addon_link'   => qsm_get_plugin_link( 'addons', 'qsm', 'upgrade-box', 'buy_addon', 'qsm_plugin_upsell' ),
		'addon'        => '',
	);
	$args     = wp_parse_args( $args, $defaults );
	$bundle   = qsm_get_addon_entry_bundle( $args['addon'] );
	if ( '' !== $bundle ) {
		// Lets the pricing page and analytics see which bundle the upsell pointed at.
		$args['upgrade_link'] = add_query_arg( 'utm_term', sanitize_title( $bundle ), $args['upgrade_link'] );
		/* translators: %s: bundle name, e.g. "Pro Bundle" or "All Access". */
		$bundle_btn = sprintf( __( 'Get the %s & Save 90%%', 'quiz-master-next' ), $bundle );
	} else {
		$bundle_btn = __( 'Get the Bundle & Save 90%', 'quiz-master-next' );
	}
	// All Access already includes every add-on: point to installing it instead of selling a bundle.
	$owned = function_exists( 'qsm_has_active_all_access' ) && qsm_has_active_all_access();
	$check    = '<svg class="qsm-upsell-tick" viewBox="0 0 20 20" aria-hidden="true" focusable="false"><path d="M16.7 5.3a1 1 0 0 1 0 1.4l-8 8a1 1 0 0 1-1.4 0l-4-4a1 1 0 1 1 1.4-1.4L8 12.6l7.3-7.3a1 1 0 0 1 1.4 0z" fill="currentColor"/></svg>';
	?>
	<div class="qsm-upgrade-box qsm-upsell qsm-upsell-<?php echo esc_attr( $type ); ?>">
		<div class="qsm-upsell-head">
			<span class="qsm-upsell-icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="M7 10V7a5 5 0 0 1 10 0v3" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><rect x="4" y="10" width="16" height="11" rx="2.5" fill="currentColor"/></svg></span>
			<div class="qsm-upsell-heading">
				<h2 class="qsm-upsell-title"><?php echo esc_html( $args['title'] ); ?></h2>
				<?php if ( '' !== $args['description'] ) : ?>
					<p class="qsm-upsell-text"><?php echo esc_html( $args['description'] ); ?></p>
				<?php endif; ?>
			</div>
		</div>
		<?php if ( ! empty( $args['list_items'] ) ) : ?>
			<ul class="qsm-upsell-list">
				<?php foreach ( $args['list_items'] as $item_description ) : ?>
					<li><?php echo $check; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?><span><?php echo esc_html( $item_description ); ?></span></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<div class="qsm-upsell-bundle">
			<span class="qsm-upsell-bundle-star" aria-hidden="true">&#9733;</span>
			<?php if ( $owned ) : ?>
				<p><strong><?php esc_html_e( 'Included in your All Access license.', 'quiz-master-next' ); ?></strong> <?php esc_html_e( 'Install and activate the add-on to use it here.', 'quiz-master-next' ); ?></p>
			<?php elseif ( 'All Access' === $bundle ) : ?>
				<p><strong><?php esc_html_e( 'Included in the All Access bundle.', 'quiz-master-next' ); ?></strong> <?php esc_html_e( 'Get every add-on and premium theme with one license and save up to 90%.', 'quiz-master-next' ); ?></p>
			<?php elseif ( '' !== $bundle ) : ?>
				<?php /* translators: %s: bundle name, e.g. "Plus Bundle". */ ?>
				<p><strong><?php echo esc_html( sprintf( __( 'Included in the %s and higher.', 'quiz-master-next' ), $bundle ) ); ?></strong> <?php esc_html_e( 'One license unlocks every add-on in the bundle plus premium themes. Save up to 90%.', 'quiz-master-next' ); ?></p>
			<?php else : ?>
				<p><strong><?php esc_html_e( 'Included in QSM bundles.', 'quiz-master-next' ); ?></strong> <?php esc_html_e( 'Get add-ons and premium themes with one license and save up to 90%.', 'quiz-master-next' ); ?></p>
			<?php endif; ?>
		</div>
		<div class="qsm-upsell-actions qsm-<?php echo esc_attr( $type ); ?>-upgrade-buttons">
			<?php if ( $owned ) : ?>
				<a href="<?php echo esc_url( qsm_get_addon_install_url() ); ?>" class="qsm-upsell-btn qsm-upsell-btn-primary qsm_install_addon"><?php esc_html_e( 'Install the add-on', 'quiz-master-next' ); ?></a>
			<?php else : ?>
				<?php
				// The shared bundle button, in the upgrade box's primary style.
				echo qsm_get_bundle_button( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in qsm_get_bundle_button().
					'qsm',
					'upgrade-box',
					'upgrade',
					array(
						'url'   => $args['upgrade_link'],
						'text'  => $bundle_btn,
						'class' => 'qsm-upsell-btn qsm-upsell-btn-primary qsm_bundle',
						'title' => '',
						'icon'  => '',
					)
				);
				?>
			<?php endif; ?>
		</div>
		<?php if ( ! empty( $args['doc_link'] ) ) : ?>
			<div class="qsm-upsell-links qsm-upgrade-buttons-links">
				<a href="<?php echo esc_url( $args['doc_link'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'How it works', 'quiz-master-next' ); ?></a>
				<?php if ( ! $owned ) : ?>
					<a href="<?php echo esc_url( $args['upgrade_link'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Compare plans', 'quiz-master-next' ); ?></a>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Prints one theme option row in the Theme Settings popup (quiz Style tab) and in
 * Global Settings > Theme Defaults. Themes call it from their qsm_theme_option_* hooks.
 *
 * The input names and the classes qsm-admin.js uses (qsm-color-field, the
 * quiz-theme-option-image-* set) are unchanged; the kit classes only restyle the controls.
 *
 * @since 8.0.5
 * @since 12.0.0 New UI controls, the help text shows as a tooltip, and the
 *               'qsm_theme_setting_field_html' filter.
 * @param string $type          'color', 'hover_color', 'image', 'checkbox', 'input_control', 'dropdown',
 *                              or '' for a text field. Any other type prints a text field unless the
 *                              filter returns a control for it.
 * @param string $label         Row label.
 * @param string $name          Setting key, posted as settings[ $name ].
 * @param mixed  $value         Saved value. For 'dropdown', the list of choices.
 * @param mixed  $default_value Default value. For 'dropdown', the selected choice.
 * @param array  $options       button_text, helper_text, hover_* (hover_color), unit_* (input_control).
 * @return void
 */
function qsm_quiz_theme_settings( $type, $label, $name, $value, $default_value, $options = array( 'button_text' => '' ) ) {
	$options = wp_parse_args(
		is_array( $options ) ? $options : array(),
		array(
			'button_text'         => '',
			'helper_text'         => '',
			'hover_name'          => '',
			'hover_value'         => '',
			'hover_default_value' => '',
			'hover_button_text'   => '',
			'unit_name'           => '',
			'unit_value'          => '',
		)
	);
	// Unique per call: Theme Defaults prints one popup per theme on the same page, and themes share setting keys.
	$field_id = wp_unique_id( 'qsm-theme-opt-' . sanitize_html_class( $name ) . '-' );
	/**
	 * Filters the control of one theme option row. Return HTML to print instead of
	 * Core's control, for example a setting type Core does not know. Return null to
	 * keep Core's control. The HTML is printed as is.
	 *
	 * @since 12.0.0
	 * @param string|null $html          Control HTML, or null.
	 * @param string      $type          Setting type.
	 * @param string      $name          Setting key (posted as settings[ $name ]).
	 * @param mixed       $value         Saved value.
	 * @param mixed       $default_value Default value.
	 * @param array       $options       Row options.
	 * @param string      $field_id      Id the row's label points to; give it to the control.
	 */
	$custom_control = apply_filters( 'qsm_theme_setting_field_html', null, $type, $name, $value, $default_value, $options, $field_id );
	$button_text    = $options['button_text'];
	?>
	<tr class="qsm-ui-st-opt-row qsm-ui-st-opt-<?php echo esc_attr( $type ? sanitize_html_class( $type ) : 'text' ); ?>">
		<th scope="row" class="qsm-opt-tr qsm-ui-st-opt-label">
			<label for="<?php echo esc_attr( $field_id ); ?>"><?php echo esc_html( $label ); ?></label>
			<?php
			if ( '' !== $options['helper_text'] ) {
				// The kit's fixed tooltip (qsm-admin-ui.js), so the popup's scroll area does not clip it.
				printf( '<button type="button" class="qsm-ui-st-opt-help" data-qsm-ui-tip="%1$s" aria-label="%1$s">?</button>', esc_attr( $options['helper_text'] ) );
			}
			?>
		</th>
		<td class="qsm-ui-st-opt-control">
			<?php
			if ( null !== $custom_control ) {
				echo $custom_control; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- control HTML from the theme, see the filter above.
			} else {
				switch ( $type ) {
					case 'image':
						// qsm-admin.js finds these by sibling order: input, Select button, preview, Default button.
						?>
						<div class="qsm-ui-st-image">
						<input class="quiz-theme-option-image-input" name="settings[<?php echo esc_attr( $name ); ?>]" type="hidden" value="<?php echo esc_attr( $value ); ?>" >
						<a id="<?php echo esc_attr( $field_id ); ?>" class="quiz-theme-option-image-button qsm-ui-btn qsm-ui-btn-sm" <?php echo ! empty( $value ) ? 'style="display:none"' : ''; ?> href="javascript:void(0);"><?php echo QSM_Admin_UI::icon( 'image' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?> <?php esc_html_e( 'Select Image', 'quiz-master-next' ); ?></a>
						<div class="qsm-theme-option-image qsm-ui-st-image-preview <?php echo empty( $value ) ? 'qsm-d-none' : ''; ?>">
							<img src="<?php echo esc_attr( $value ); ?>" alt="<?php echo esc_attr( $label ); ?>" class="quiz-theme-option-image-thumbnail">
							<a class="qsm-ui-btn qsm-ui-btn-sm qsm-theme-option-image-remove" href="javascript:void(0)"><?php echo QSM_Admin_UI::icon( 'trash' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?> <?php esc_html_e( 'Remove', 'quiz-master-next' ); ?></a>
						</div>
						<a class="qsm-ui-btn qsm-ui-btn-sm qsm-ui-btn-quiet <?php echo empty( $default_value != $value ) ? 'qsm-d-none' : ''; ?> qsm-theme-option-image-default" href="javascript:void(0)" data-default="<?php echo esc_attr( $default_value ); ?>" ><?php esc_html_e( 'Default', 'quiz-master-next' ); ?></a>
						</div>
						<?php
						break;
					case 'color':
						?>
						<span class="qsm-ui-color"><input id="<?php echo esc_attr( $field_id ); ?>" name="settings[<?php echo esc_attr( $name ); ?>]" type="text" value="<?php echo esc_attr( $value ); ?>" data-default-color="<?php echo esc_attr( $default_value ); ?>" class="qsm-color-field" data-alpha-enabled="true" data-label="<?php echo esc_attr( $button_text ); ?>" /></span>
						<?php
						break;
					case 'hover_color':
						?>
						<span class="qsm-ui-st-color-pair">
							<span class="qsm-ui-color"><input id="<?php echo esc_attr( $field_id ); ?>" name="settings[<?php echo esc_attr( $name ); ?>]" type="text" value="<?php echo esc_attr( $value ); ?>" data-default-color="<?php echo esc_attr( $default_value ); ?>" class="qsm-color-field" data-label="<?php echo esc_attr( $button_text ); ?>" /></span>
							<?php if ( '' !== $options['hover_name'] ) : ?>
							<label class="screen-reader-text" for="<?php echo esc_attr( $field_id . '-hover' ); ?>"><?php echo esc_html( '' !== $options['hover_button_text'] ? $options['hover_button_text'] : $label ); ?></label>
							<span class="qsm-ui-color"><input id="<?php echo esc_attr( $field_id . '-hover' ); ?>" name="settings[<?php echo esc_attr( $options['hover_name'] ); ?>]" type="text" value="<?php echo esc_attr( $options['hover_value'] ); ?>" data-default-color="<?php echo esc_attr( $options['hover_default_value'] ); ?>" class="qsm-color-field" data-label="<?php echo esc_attr( $options['hover_button_text'] ); ?>" /></span>
							<?php endif; ?>
						</span>
						<?php
						break;
					case 'checkbox':
						?>
						<input id="<?php echo esc_attr( $field_id ); ?>" name="settings[<?php echo esc_attr( $name ); ?>]" type="checkbox" class="qsm-ui-switch" value="<?php echo esc_attr( $value ); ?>" <?php echo $value ? 'checked' : ''; ?> />
						<?php
						break;
					case 'input_control':
						?>
						<span class="qsm-ui-st-unit-row">
						<input id="<?php echo esc_attr( $field_id ); ?>" name="settings[<?php echo esc_attr( $name ); ?>]" type="number" value="<?php echo esc_attr( $value ); ?>" class="qsm-number-field qsm-ui-input" />
						<?php
						if ( '' !== $options['unit_name'] ) {
							qsm_get_input_control_unit(
								array(
									'name'  => 'settings[' . $options['unit_name'] . ']',
									'value' => $options['unit_value'],
								)
							);
						}
						?>
						</span>
						<?php
						break;
					case 'dropdown':
						qsm_get_input_label_selected(
							array(
								'name'          => 'settings[' . $name . ']',
								'value'         => $value,
								'default_value' => $default_value,
								'id'            => $field_id,
							)
						);
						break;
					default:
						?>
						<input id="<?php echo esc_attr( $field_id ); ?>" name="settings[<?php echo esc_attr( $name ); ?>]" type="text" class="qsm-ui-input" value="<?php echo esc_attr( $value ); ?>"/>
						<?php
						break;
				}
			}
			?>
		</td>
	</tr>
	<?php
}

/**
 * Prints a section title (and an optional line under it) between theme option tables in the
 * Theme Settings popup. Close the open table before calling it and open a new one after.
 *
 * @since 12.0.0
 * @param string $title       Section title.
 * @param string $description Optional text under the title.
 * @param string $level       'section' (default) or 'group' for a smaller heading inside a section.
 * @return void
 */
function qsm_quiz_theme_settings_section( $title, $description = '', $level = 'section' ) {
	$tag = 'group' === $level ? 'h4' : 'h3';
	printf(
		'<%1$s class="qsm-quiz-theme-option-subheading qsm-ui-st-opt-%2$s">%3$s</%1$s>',
		esc_attr( $tag ),
		'group' === $level ? 'group' : 'section',
		esc_html( $title )
	);
	if ( '' !== $description ) {
		echo '<p class="qsm-ui-st-opt-section-desc">' . esc_html( $description ) . '</p>';
	}
}

function qsm_extra_template_and_leaderboard( $variable_list ) {
	if ( ! class_exists( 'QSM_Extra_Variables' ) ) {
		global $mlwQuizMasterNext;
		$template_array = array(
			'%QUESTION_ANSWER_CORRECT%'    => __('This variable shows all questions and answers for questions the user got correct.', 'quiz-master-next'),
			'%QUESTION_ANSWER_INCORRECT%'  => __('This variable shows all questions and answers for questions the user got incorrect.', 'quiz-master-next'),
			'%QUESTION_ANSWER_GROUP_X%'    => __('X: Answer value - This variable shows all questions and answers for questions where the user selected the matching answer.', 'quiz-master-next'),
    		'%CUSTOM_MESSAGE_POINTS_X%'    => __('X: Points range and message e.g. ( CUSTOM_MESSAGE_POINTS_loser:0-49;winner:50-100; ) - Shows a custom message based on the amount of points a user has earned.', 'quiz-master-next'),
    		'%CUSTOM_MESSAGE_CORRECT_X%'   => __('X: Score range and message e.g. ( CUSTOM_MESSAGE_POINTS_loser:0-49;winner:50-100; ) - Shows a custom message based on the score a user has earned.', 'quiz-master-next'),
			'%QUIZ_TIME%'                  => __('This variable displays the total time of quiz.', 'quiz-master-next'),
			'%QUIZ_PERCENTAGE%'            => __('This variable displays the obtained percentage of quiz.', 'quiz-master-next'),
			'%CATEGORY_PERCENTAGE_X%'      => __('X:Category Name - This variable displays the percentage of any selected category out of the total quiz score.', 'quiz-master-next'),
			'%COUNT_UNATTEMPTED%'          => __('This variable displays the total number of questions not attempted or not counted by the user.', 'quiz-master-next'),
			'%QUESTION_ANSWER_ATTEMPTED%'  => __('This variable displays only attempted questions answers on the result page.', 'quiz-master-next'),
			'%SUBMISSION_DATE%'            => __('This variable displays the quiz submission date.', 'quiz-master-next'),
			'%RETAKE_QUIZ_BUTTON%'         => __('This variable displays the quiz retake button.', 'quiz-master-next'),
		  	'%REMAINING_QUIZ_ATTEMPTS%'    => __('This variable displays the quiz remaining attempts.', 'quiz-master-next'),
		    '%CATEGORY_MAX_POINTS_X%'      => __('X:Category Name - This variable displays the max points of any selected category can earn in the total quiz score.', 'quiz-master-next'),
		    '%CATEGORY_WISE_PERCENTAGE_X%' => __('X:Category Name - This variable displays the percentage of points that earned for that category.', 'quiz-master-next'),
		);
		$extra_variables = array(
			'Extra Template Variables' => $template_array,
		);
		$variable_list = array_merge($variable_list, $extra_variables);
	}
	if ( ! class_exists('Mlw_Qmn_Al_Widget') ) {
		global $mlwQuizMasterNext;
		$template_array = array(
			'%LEADERBOARD_POSITION%'     => __('Display User Position out of total results (ie. 15 out of 52)', 'quiz-master-next' ),
			'%LEADERBOARD_POSITION_URL%' => __('Display Leaderboard URL to check position.', 'quiz-master-next'  ),
		);

		$leaderboard = array(
			'Advanced Leaderboard' => $template_array,
		);
		$variable_list = array_merge($variable_list, $leaderboard );
	}
	if ( ! class_exists('QSM_Advanced_Assessment') ) {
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
		$advanced_assessment = array(
			'Advanced Assessment' => $template_array,
		);
		$variable_list = array_merge( $variable_list, $advanced_assessment );
	}
	return $variable_list;
}
/**
 * This function prepare input unit options.
 *
 * @version 8.0.9
 * @param array $param  List of attributes for a input control
 *
 * @return HTML
 */
function qsm_get_input_control_unit( $param ) {

	if ( empty( $param['name'] ) ) {
		return;
	}

	$value = '';

	if ( ! empty( $param['value'] ) ) {
		$value = $param['value'];
	}


	$unit_options = array( 'px', '%', 'em', 'rem', 'vw', 'vh' );

	/**
	 * Filters the input units.
	 *
	 * @param array $unit_options List of units.
	 */
	$unit_options = apply_filters( 'qsm_input_units', $unit_options );

	$options = '';
	foreach ( $unit_options as $unit ) {

		$is_selected = '';
		if ( $value === $unit ) {
			$is_selected = 'selected';
		}

		$options .= sprintf(
			'<option value="%1$s" %2$s >%1$s</option>',
			esc_attr( $unit ),
			esc_attr( $is_selected )
		);
	}
	$allowed_tags = array(
		'option' => array(
			'value'    => array(),
			'selected' => array(),
		),
	);
	printf(
		'<select name="%1$s" class="qsm-theme-option-unit qsm-ui-select"> %2$s </select>',
		esc_attr( $param['name'] ),
		wp_kses( $options, $allowed_tags )
	);
}

function qsm_get_input_label_selected( $param ) {
    if ( empty( $param['name'] ) ) {
        return;
    }
    $value = '';

    if ( ! empty( $param['value'] ) ) {
        $value = $param['value'];
    }

    $options = '';
    foreach ( $value as $key => $val ) {
        $is_selected = '';
        if ( $key == $param['default_value'] ) {
            $is_selected = 'selected';
        }
        $options .= sprintf(
            '<option value="%1$s" %2$s >%3$s</option>',
            esc_attr( $key ),
            esc_attr( $is_selected ),
            esc_attr( $val )
        );
    }
    $allowed_tags = array(
        'option' => array(
            'value'    => array(),
            'selected' => array(),
        ),
    );
    printf(
        '<select name="%1$s" class="qsm-ui-select"%3$s> %2$s </select>',
        esc_attr( $param['name'] ),
        wp_kses( $options ,$allowed_tags),
        ! empty( $param['id'] ) ? ' id="' . esc_attr( $param['id'] ) . '"' : ''
    );
}
function qsm_advanced_assessment_quiz_page_content() {
	?>
	<div class="wrap qsm-answer-labels-page">
		<h1>
			<?php esc_html_e( 'Answer Labels', 'quiz-master-next' ); ?>
		</h1>
		<?php
			$args = array(
				"id"           => 'advanced-assessment',
				"addon"        => 'Advanced Assessment',
				"title"        => __( 'Advanced Assessment, Smarter Results', 'quiz-master-next' ),
				"description"  => __( 'Unlock Personalized Quiz Experiences with the Advanced Assessment Addon.', 'quiz-master-next' ),
				"chart_image"  => plugins_url( '', __DIR__ ) . '/images/advance-assessment-chart.png',
				"warning"      => __( 'Missing Feature - Advanced Assessment Add-on required', 'quiz-master-next' ),
				"information"  => __( 'Get all our add-ons at a discounted rate with the QSM Addon Bundle and save up to 95% today! Alternatively, you can also purchase the Advanced Assessment Addon separately.', 'quiz-master-next' ),
				"buy_btn_text" => __( 'Buy Quiz Advanced Assessment', 'quiz-master-next' ),
				"doc_link"     => qsm_get_plugin_link( 'docs/add-ons/advanced-assessment', 'quiz-documentation', 'plugin', 'advanced-assessment', 'qsm_plugin_upsell' ),
				"upgrade_link" => qsm_get_plugin_link( 'pricing', 'quiz-documentation', 'plugin', 'advanced-assessment', 'qsm_plugin_upsell' ),
				"addon_link"   => qsm_get_plugin_link( 'downloads/advanced-assessment', 'quiz-documentation', 'plugin', 'advanced-assessment', 'qsm_plugin_upsell' ),
				"list_items"   => array(
					__("Assign custom labels to answers", "quiz-master-next"),
					__("Customize result pages based on quiz performance", "quiz-master-next"),
					__("Analyse quiz results using charts and tables", "quiz-master-next"),
				),
			);
			qsm_admin_upgrade_popup( $args, 'page' );
		?>
	</div>
	<?php
}

/**
 * Prints the category <option>s of a results-page or email condition.
 *
 * The options are printed inside an Underscore (wp.template) template, so a category
 * name is never compared or interpolated there: WordPress stores term names with
 * &, < and > as entities ("A &amp; B") while the browser submits the decoded value
 * ("A & B"), and a name with a quote, a backslash or "{{" breaks the template itself.
 * Instead each option carries the decoded name in data-name, and the saved condition
 * is selected in JavaScript (qsmSelectConditionCategory() in js/qsm-admin.js).
 *
 * @since 11.3.4
 * @param array $categories Rows of array( name, term_id ) or array( name ) for legacy categories.
 */
function qsm_condition_category_options( $categories ) {
	foreach ( (array) $categories as $cat ) {
		$name  = isset( $cat[0] ) ? (string) $cat[0] : '';
		$value = ! empty( $cat[1] ) ? 'qsm-cat-' . intval( $cat[1] ) : $name;
		$label = html_entity_decode( $name, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		printf(
			'<option class="qsm-condition-category" value="%1$s" data-name="%2$s">%3$s</option>',
			qsm_escape_for_underscore_template( esc_attr( $value ) ),
			qsm_escape_for_underscore_template( esc_attr( $label ) ),
			qsm_escape_for_underscore_template( esc_html( $label ) )
		);
	}
}

function qsm_extra_shortcode_popup_window_button( $quiz_id, $categories ) {
	if ( ! class_exists('QSM_Extra_Shortcodes') ) {
		$qsm_pop_up_arguments = array(
			"id"           => 'modal-extra-shortcodes',
			"addon"        => 'Extra Shortcodes',
			"title"        => __('Unlock More Customization with Extra Shortcodes', 'quiz-master-next'),
			"description"  => __('Enhance quiz display and functionality with the Extra Shortcodes Addon.', 'quiz-master-next'),
			"chart_image"  => plugins_url('', __DIR__) . '/images/extra-shortcodes.png',
			"information"  => __('QSM Addon Bundle is the best way to get all our add-ons at a discount. Upgrade to save 95% today OR you can buy QSM Extra Shortodes Addon separately.', 'quiz-master-next'),
			"buy_btn_text" => __('Buy QSM Extra Shortodes Addon', 'quiz-master-next'),
			"doc_link"     => qsm_get_plugin_link( 'docs/add-ons/extra-shortcodes/', 'qsm_list', 'extrashortcodea_button', 'extra-shortcodes-upsell_read_documentation', 'qsm_plugin_upsell' ),
			"upgrade_link" => qsm_get_plugin_link( 'pricing', 'qsm_list', 'extrashortcodea_button', 'extra-shortcodes-upsell_upgrade', 'qsm_plugin_upsell' ),
			"addon_link"   => qsm_get_plugin_link( 'downloads/extra-shortcodes', 'qsm_list', 'extrashortcodea_button', 'extra-shortcodes-upsell_buy_addon', 'qsm_plugin_upsell' ),
			"list_items"   => array(
				__("Show user scores dynamically anywhere", "quiz-master-next"),
				__("Display quiz rankings, leaderboards & results", "quiz-master-next"),
				__("Personalize quiz pages with flexible shortcode options", "quiz-master-next"),
			),
		);
		qsm_admin_upgrade_popup($qsm_pop_up_arguments);
		?>
		<button type="button" class="button qsm-extra-shortcode-popup qsm-extra-shortcode-conditional-button">
			<img class="qsm-common-svg-image-class" src="<?php echo esc_url(QSM_PLUGIN_URL . 'assets/flow-chart.svg'); ?>" alt="flow-chart.svg"/>
			<?php esc_html_e('Output Rules', 'quiz-master-next'); ?>
		</button>
	<?php }
}

function qsm_webhooks_popup_window_section() {
	if ( ! class_exists('QSM_Webhooks') ) {
		$args = array(
			"id"           => 'modal-qsm-webhooks',
			"addon"        => 'Webhooks',
			"title"        => __( 'Automate Your Workflow with QSM Webhooks', 'quiz-master-next' ),
			"description"  => __( 'Enhance your quizzes with seamless integrations using the QSM Webhooks Addon.', 'quiz-master-next' ),
			"chart_image"  => plugins_url( '', __DIR__ ) . '/images/proctor_quiz_chart.png',
			"warning"      => __( 'Missing Feature - webhook Add-On required', 'quiz-master-next' ),
			"information"  => __( 'QSM Addon Bundle is the best way to get all our add-ons at a discount. Upgrade to save 95% today. OR you can buy Webhooks Addon separately.', 'quiz-master-next' ),
			"buy_btn_text" => __( 'Buy Webhooks Addon', 'quiz-master-next' ),
			"doc_link"     => qsm_get_plugin_link( 'docs/add-ons/qsm-webhooks', 'qsm_list', 'webhooks_button', 'webhooks_read_documentation', 'qsm_plugin_upsell' ),
			"upgrade_link" => qsm_get_plugin_link( 'pricing', 'qsm_list', 'webhooks_button', 'webhooks_upgrade', 'qsm_plugin_upsell' ),
			"addon_link"   => qsm_get_plugin_link( 'downloads/webhooks', 'qsm_list', 'webhooks_button', 'webhooks_buy_addon', 'qsm_plugin_upsell' ),
			"list_items"   => array(
				__("Automatically send quiz results to any system in real-time.", "quiz-master-next"),
				__("Format data as JSON, XML, or Form Data to fit your needs.", "quiz-master-next"),
				__("Connect effortlessly with CRMs, email platforms, analytics tools, and more.", "quiz-master-next"),
			),
		);
		qsm_admin_upgrade_popup( $args );
	}
}


// Hook into WordPress' AJAX action
add_action('wp_ajax_qsm_insert_quiz_template', 'qsm_insert_quiz_template_callback');
/**
 * Handles the AJAX request to insert or update a QSM quiz template.
 *
 * @return void Sends a JSON response and exits the script.
 */
function qsm_insert_quiz_template_callback() {
    global $wpdb;

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'You do not have permission to manage quiz templates.', 'quiz-master-next' ) ) );
		wp_die();
	}

	// validate nonce
	if ( isset( $_POST['nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'qsm_add_template' ) && is_user_logged_in() ) {

		// Sanitize the incoming data
		$template_id = isset($_POST['template_id']) ? intval($_POST['template_id']) : null;
		$template_name = isset($_POST['template_name']) ? sanitize_text_field(wp_unslash($_POST['template_name'])) : "";
		$template_type = isset($_POST['template_type']) ? sanitize_text_field(wp_unslash($_POST['template_type'])) : "";
		$template_content = isset($_POST['template_content']) ? wp_unslash($_POST['template_content']) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$filtered_content = preg_replace_callback(
			'/<qsmvariabletag>([^<]+)<\/qsmvariabletag>/u',
			function ( $matches ) {
				return '%' . wp_strip_all_tags(preg_replace('/^\s+|\s+$/u', '', $matches[1])) . '%';
			},
			$template_content
		);
		$filtered_content = preg_replace_callback(
			'/<qsmextrashortcodetag>([^<]+)<\/qsmextrashortcodetag>/u',
			function ( $matches ) {
				return wp_strip_all_tags(preg_replace('/^\s+|\s+$/u', '', $matches[1]));
			},
			$filtered_content
		);
		// Strip executable HTML (e.g. <script>, on* handlers) before persisting.
		// Runs after the custom-tag passes above so %VARIABLE% / shortcode text are preserved.
		$filtered_content = wp_kses_post( $filtered_content );

		$table_name = $wpdb->prefix . 'mlw_quiz_output_templates';

		if ( $template_id ) {
			// Replace (Update) existing template
			$update_data = array(
				'template_content' => $filtered_content,
			);
			$where = array( 'id' => $template_id );

			$updated = $wpdb->update(
				$table_name,
				$update_data,
				$where,
				array( '%s' ),
				array( '%d' )
			);

			if ( false !== $updated ) {
				$template_data = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table_name WHERE id = %d", $template_id), ARRAY_A);
				wp_send_json_success($template_data);
			} else {
				wp_send_json_error(array( 'message' => __('Failed to update template.', 'quiz-master-next') ));
			}
		} else {
			// Insert new template
			$template_data = array(
				'template_name'    => $template_name,
				'template_type'    => $template_type,
				'template_content' => $filtered_content,
				'created_at'       => current_time('mysql'),
			);

			$wpdb->insert(
				$table_name,
				$template_data,
				array( '%s', '%s', '%s', '%s' ) // Format of the inserted data
			);

			$template_data['id'] = $wpdb->insert_id;

			if ( $template_data['id'] ) {
				wp_send_json_success($template_data);
			} else {
				wp_send_json_error(array( 'message' => __('Failed to insert template.', 'quiz-master-next') ));
			}
		}
	} else {
		wp_send_json_error( array( 'message' => __( 'Invalid nonce. Busted.', 'quiz-master-next' ) ) );
        wp_die();
	}
}

add_action( 'wp_ajax_qsm_remove_my_templates', 'qsm_remove_my_templates_handler' );
/**
 * Handles the AJAX request to remove a template.
 * template ID, then attempts to remove the specified template from the database.
 *
 * @return void Sends a JSON response and exits the script.
 */
function qsm_remove_my_templates_handler() {
    global $wpdb;

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'You do not have permission to manage quiz templates.', 'quiz-master-next' ) ) );
		wp_die();
	}

	if ( ! isset( $_POST['nonce'] ) ||
        ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'qsm_remove_template' )
    ) {
        wp_send_json_error( array( 'message' => __( 'Invalid nonce. Action not authorized.', 'quiz-master-next' ) ) );
        wp_die();
    }

    if ( ! isset( $_POST['id'] ) || ! absint( wp_unslash( $_POST['id'] ) ) ) {
        wp_send_json_error( array( 'message' => __( 'Invalid template ID.', 'quiz-master-next' ) ) );
        wp_die();
    }

    $template_id = absint( wp_unslash( $_POST['id'] ) );
    $table_name = $wpdb->prefix . 'mlw_quiz_output_templates';
    $result = $wpdb->delete( $table_name, array( 'id' => $template_id ), array( '%d' ) );
    if ( $result ) {
        wp_send_json_success( array( 'message' => __( 'Template removed successfully.', 'quiz-master-next' ) ) );
    } else {
        wp_send_json_error( array( 'message' => __( 'Failed to remove the template.', 'quiz-master-next' ) ) );
    }
    wp_die();
}

/**
 * Displays popups for managing and previewing QSM templates.
 *
 * @param array  $template_from_script Array of pre-defined templates.
 * @param array  $my_templates         Array of user-created templates.
 * @param string $type                 The template type to manage (e.g., "result", "email").
 *
 * @return void
 */
function qsm_result_and_email_popups_for_templates( $template_from_script, $my_templates, $type, $kit = false ) {
	// $kit: the admin UI kit look (Global Settings > Quiz Default Template). Same classes and data for the JS either way.
	$btn_class     = $kit ? 'qsm-ui-btn qsm-ui-btn-sm' : 'button button-secondary';
	$use_btn_class = $kit ? 'qsm-ui-btn qsm-ui-btn-sm qsm-ui-btn-primary' : 'button button-secondary';
	?>
	<div class="qsm-popup qsm-popup-slide<?php echo $kit ? ' qsm-ui-popup qsm-ui-tmpl-popup' : ''; ?>" id="qsm-<?php echo esc_attr( $type ); ?>-page-templates" aria-hidden="true" style="display:none;">
		<div class="qsm-popup__overlay" tabindex="-1" data-micromodal-close>
			<div class="qsm-popup__container<?php echo $kit ? ' qsm-ui' : ''; ?>" role="dialog" aria-modal="true" aria-labelledby="qsm-<?php echo esc_attr( $type ); ?>-page-templates-title">
				<header class="qsm-popup__header">
					<div class="qsm-<?php echo esc_attr( $type ); ?>-page-template-header-left">
						<?php if ( ! $kit ) { ?>
							<img class="qsm-<?php echo esc_attr( $type ); ?>-page-template-header-image" src="<?php echo esc_url(QSM_PLUGIN_URL . 'assets/icon-200x200.png'); ?>" alt="icon-200x200.png"/>
						<?php } ?>
						<h2 class="qsm-popup__title" id="qsm-<?php echo esc_attr( $type ); ?>-page-templates-title">
							<?php
							if ( $kit ) {
								echo 'email' === $type ? esc_html__( 'Email Templates', 'quiz-master-next' ) : esc_html__( 'Result Page Templates', 'quiz-master-next' );
							} else {
								echo esc_html( ucfirst( $type ) ) . esc_html__( ' Templates', 'quiz-master-next' );
							}
							?>
						</h2>
						<?php if ( $kit ) { ?>
							<?php // Preview view: the template's add-ons, filled by qsm-admin.js. ?>
							<div class="qsm-ui-tmpl-preview-meta" data-label="<?php esc_attr_e( 'Requires:', 'quiz-master-next' ); ?>" data-none="<?php esc_attr_e( 'No add-ons needed', 'quiz-master-next' ); ?>" hidden></div>
							<span class="qsm-ui-tmpl-req-icon" hidden><?php echo QSM_Admin_UI::icon( 'bolt', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></span>
							<span class="qsm-ui-tmpl-req-check" hidden><?php echo QSM_Admin_UI::icon( 'check', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></span>
						<?php } ?>
					</div>
					<div class="qsm-<?php echo esc_attr( $type ); ?>-page-template-header-right">
						<div class="qsm-<?php echo esc_attr( $type ); ?>-page-template-header">
							<div class="qsm-<?php echo esc_attr( $type ); ?>-page-template-header-tabs<?php echo $kit ? ' qsm-ui-tmpl-tabs' : ''; ?>">
								<a class="qsm-<?php echo esc_attr( $type ); ?>-page-tmpl-header-links active" data-tab="page" href="javascript:void(0)"><?php esc_html_e( 'QSM Templates', 'quiz-master-next' ); ?></a>
								<a class="qsm-<?php echo esc_attr( $type ); ?>-page-tmpl-header-links" data-tab="my" href="javascript:void(0)"><?php esc_html_e( 'My Templates', 'quiz-master-next' ); ?></a>
							</div>
						</div>
						<div class="qsm-<?php echo esc_attr( $type ); ?>-page-template-header-close">
							<?php if ( $kit ) { ?>
								<a class="qsm-popup__close" href="javascript:void(0)" aria-label="<?php esc_attr_e( 'Close', 'quiz-master-next' ); ?>" data-micromodal-close></a>
							<?php } else { ?>
								<a style="display: none;" class="qsm-preview-template-image-close button button-secondary" data-type="<?php echo esc_attr( $type ); ?>" href="javascript:void(0)"><img class="qsm-dashboard-help-image" src="<?php echo esc_url(QSM_PLUGIN_URL . 'assets/left-arrow.png'); ?>" alt="left-arrow.png"/><?php esc_html_e( 'Back', 'quiz-master-next' ); ?></a>
								<a class="qsm-popup__close" aria-label="Close modal" data-micromodal-close></a>
							<?php } ?>
						</div>
					</div>
				</header>
				<main class="qsm-popup__content" id="qsm-<?php echo esc_attr( $type ); ?>-page-templates-content" data-type="<?php echo esc_attr( $type ); ?>" data-<?php echo esc_attr( $type ); ?>-page="">
				<div class="qsm-<?php echo esc_attr( $type ); ?>-page-template-container qsm-<?php echo esc_attr( $type ); ?>-page-template-common<?php echo $kit ? ' qsm-ui-tmpl-grid' : ''; ?>">
					<?php
					if ( ! empty($template_from_script) ) {
						foreach ( $template_from_script as $key => $single_template ) {
							if ( $type == $single_template['template_type'] || 'both' == $single_template['template_type'] ) {
								$image_url = QSM_PLUGIN_URL . 'assets/screenshot-default-theme.png';
								if ( '' != $single_template['template_preview'] ) {
									$image_url = QSM_PLUGIN_URL . 'assets/'.$single_template['template_preview'];
								}
								?>
								<div class="qsm-<?php echo esc_attr( $type ); ?>-page-template-card<?php echo $kit ? ' qsm-ui-tmpl-card' : ''; ?>" data-url="<?php echo esc_url( $image_url ); ?>" >
									<div class="qsm-<?php echo esc_attr( $type ); ?>-page-template-card-content<?php echo $kit ? ' qsm-ui-tmpl-thumb' : ''; ?>" data-indexid="<?php echo esc_html($key); ?>">
										<img class="qsm-<?php echo esc_attr( $type ); ?>-page-template-card-image<?php echo $kit ? ' qsm-ui-tmpl-thumb-img' : ''; ?>" src="<?php echo esc_url( $image_url ); ?>" alt="page-template-card">
										<?php if ( $kit ) { ?>
											<span class="qsm-ui-tmpl-hover"><?php echo QSM_Admin_UI::icon( 'eye' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><?php esc_html_e( 'Preview', 'quiz-master-next' ); ?></span>
										<?php } ?>
									</div>
									<div class="qsm-<?php echo esc_attr( $type ); ?>-page-template-card-buttons<?php echo $kit ? ' qsm-ui-tmpl-card-foot' : ''; ?>">
										<button class="qsm-<?php echo esc_attr( $type ); ?>-page-template-preview-button <?php echo esc_attr( $btn_class ); ?>" data-indexid="<?php echo esc_html($key); ?>"><?php echo $kit ? QSM_Admin_UI::icon( 'eye', 'qsm-ui-icon-sm' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><?php esc_html_e( 'Preview', 'quiz-master-next' ); ?></button>
										<button class="qsm-<?php echo esc_attr( $type ); ?>-page-template-use-button <?php echo esc_attr( $use_btn_class ); ?>" data-structure="default" data-indexid="<?php echo esc_html($key); ?>"><?php if ( $kit ) { echo QSM_Admin_UI::icon( 'download', 'qsm-ui-icon-sm' ); /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. */ } else { ?><img class="qsm-common-svg-image-class" src="<?php echo esc_url(QSM_PLUGIN_URL . 'assets/download-line-blue.svg'); ?>" alt="download-line-blue.svg" /><?php } ?><?php esc_html_e( 'Insert', 'quiz-master-next' ); ?></button>
									</div>
								</div>
								<?php
							}
						}
					} else {
						qsm_display_fullscreen_error();
					}
					?>
				</div>
				<div class="qsm-<?php echo esc_attr( $type ); ?>-my-template-container qsm-<?php echo esc_attr( $type ); ?>-page-template-common<?php echo $kit ? ' qsm-ui-tmpl-mine' : ''; ?>">
				<table class="qsm-my-templates-table <?php echo $kit ? 'qsm-ui-table' : 'wp-list-table widefat fixed striped'; ?>">
					<tbody class="qsm-my-templates-table-body">
					<?php if ( ! empty($my_templates) ) { ?>
						<tr>
						<th width="60%"><?php echo esc_html__( 'Template Name', 'quiz-master-next' ); ?></th>
						<th><?php echo esc_html__( 'Created At', 'quiz-master-next' ); ?></th>
						<th><?php echo esc_html__( 'Actions', 'quiz-master-next' ); ?></th>
						</tr>
					<?php } else {
							// translators: %s is the template type.
							$no_templates_message = sprintf( __( 'No %s templates found.', 'quiz-master-next' ), esc_html( $type ) );?>
						<tr class="qsm-no-templates-row">
							<td colspan="3" class="qsm-no-templates-message<?php echo $kit ? ' qsm-ui-tmpl-empty' : ''; ?>">
								<?php echo esc_html( $no_templates_message ); ?>
							</td>
						</tr>
						<?php } ?>
					</tbody></table>
				</div>
				<div class="qsm-preview-<?php echo esc_attr( $type ); ?>-page-template-container<?php echo $kit ? ' qsm-ui-tmpl-preview' : ''; ?>" style="display: none;">
					<div class="qsm-<?php echo esc_attr( $type ); ?>-template-dependency-addons<?php echo $kit ? ' qsm-ui-tmpl-addons' : ''; ?>">
					</div>
					<div class="qsm-preview-template-image-wrapper<?php echo $kit ? ' qsm-ui-tmpl-stage' : ''; ?>">
						<img class="qsm-preview-template-image<?php echo $kit ? ' qsm-ui-tmpl-stage-img' : ''; ?>" src="<?php echo esc_url(QSM_PLUGIN_URL . 'assets/screenshot-default-theme.png'); ?>" alt="screenshot-default-theme.png"/>
					</div>
				</div>
				</main>
				<?php if ( $kit ) { ?>
					<footer class="qsm-popup__footer qsm-ui-tmpl-preview-foot">
						<button type="button" class="qsm-preview-template-image-close qsm-ui-btn qsm-ui-foot-left" data-type="<?php echo esc_attr( $type ); ?>"><?php echo QSM_Admin_UI::icon( 'chev', 'qsm-ui-icon-sm qsm-ui-tmpl-back-icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><?php esc_html_e( 'Back to templates', 'quiz-master-next' ); ?></button>
						<button type="button" class="qsm-<?php echo esc_attr( $type ); ?>-page-template-use-button qsm-ui-btn qsm-ui-btn-primary" data-structure="default" data-indexid="" data-qsm-tmpl-preview-use><?php echo QSM_Admin_UI::icon( 'download', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><?php esc_html_e( 'Use this template', 'quiz-master-next' ); ?></button>
					</footer>
				<?php } ?>
			</div>
		</div>
	</div>
	<?php
}
/**
 * Prints the kit Template Variables popup (#show-all-variable) of the quiz Emails and Results Pages tabs.
 *
 * Each variable is a card with its description; clicking copies it (qsm-admin.js, by the same classes as before).
 * Print it inside the tab's .qsm-ui wrapper.
 *
 * @since 12.0.0
 * @param array  $variable_list Category => array( variable => description ). Plain entries go to "Other Variables".
 * @param array  $pro           Category => upgrade URL, for categories whose add-on is not active.
 * @param string $intro         Description under the title.
 * @param string $note          Note after the description.
 * @return void
 */
function qsm_admin_ui_template_variables_popup( $variable_list, $pro, $intro, $note ) {
	?>
	<div class="qsm-popup qsm-popup-slide qsm-ui-popup is-lg qsm-ui-cp-vars" id="show-all-variable" aria-hidden="false">
		<div class="qsm-popup__overlay" tabindex="-1" data-micromodal-close="">
			<div class="qsm-popup__container qsm-ui-cp-vars-box" role="dialog" aria-modal="true" aria-labelledby="qsm-ui-cp-vars-title">
				<header class="qsm-popup__header qsm-ui-cp-vars-head">
					<h2 class="qsm-popup__title qsm-ui-cp-vars-title" id="qsm-ui-cp-vars-title"><?php esc_html_e( 'Template Variables', 'quiz-master-next' ); ?></h2>
					<span class="description qsm-ui-cp-vars-desc">
						<?php echo esc_html( $intro ); ?>
						<br /><strong><?php esc_html_e( 'Note: ', 'quiz-master-next' ); ?></strong>
						<?php echo esc_html( $note ); ?>
						<a class="qsm-ui-cp-vars-doc" href="<?php echo esc_url( 'https://quizandsurveymaster.com/docs/about-quiz-survey-master/intro-to-template-variables/' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View Documentation', 'quiz-master-next' ); ?><?php echo QSM_Admin_UI::icon( 'ext', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></a>
					</span>
					<button type="button" class="qsm-ui-btn qsm-ui-btn-icon qsm-ui-cp-vars-close" data-micromodal-close="" aria-label="<?php esc_attr_e( 'Close this dialog window', 'quiz-master-next' ); ?>"><?php echo QSM_Admin_UI::icon( 'x' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></button>
					<?php // Filters the cards below as you type (qsm-admin.js). ?>
					<div class="qsm-ui-input-icon qsm-ui-cp-vars-search">
						<?php echo QSM_Admin_UI::icon( 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?>
						<label for="qsm-ui-cp-vars-search-input" class="screen-reader-text"><?php esc_html_e( 'Search variables', 'quiz-master-next' ); ?></label>
						<input type="search" class="qsm-ui-input" id="qsm-ui-cp-vars-search-input" placeholder="<?php esc_attr_e( 'Search variables, e.g. score, name, date', 'quiz-master-next' ); ?>" autocomplete="off" />
					</div>
				</header>
				<main class="qsm-popup__content qsm-ui-cp-vars-body" id="show-all-variable-content">
					<?php
					if ( $variable_list ) {
						// Sort the variable list for backward compatibility: plain entries go to "Other Variables".
						foreach ( $variable_list as $variable_name => $variable_value ) {
							if ( ! is_array( $variable_value ) ) {
								$variable_list['Other Variables'][ $variable_name ] = $variable_value;
							}
						}
						foreach ( $variable_list as $category_name => $category_variables ) {
							if ( ! is_array( $category_variables ) ) {
								continue;
							}
							$is_pro    = isset( $pro[ $category_name ] );
							$classname = '';
							if ( $is_pro ) {
								$classname = 'Advanced Assessment' === $category_name ? 'qsm-upgrade-popup-variable qsm-upgrade-popup-advanced-assessment-variable' : 'qsm-upgrade-popup-variable';
							}
							?>
							<div class="qsm-ui-cp-vars-group-head" data-qsm-vars-group="<?php echo esc_attr( sanitize_title( $category_name ) ); ?>">
								<h3 class="qsm-upgrade-popup-category-name qsm-ui-cp-vars-group"><?php echo esc_html( $category_name ); ?></h3>
								<?php if ( $is_pro ) { ?>
									<a href="<?php echo esc_url( $pro[ $category_name ] ); ?>" target="_blank" class="qsm-upgrade-popup-badge qsm-ui-badge is-pro no-dot qsm-ui-cp-pro"><?php esc_html_e( 'PRO', 'quiz-master-next' ); ?></a>
								<?php } ?>
							</div>
							<div class="qsm-ui-cp-vars-grid" data-qsm-vars-group="<?php echo esc_attr( sanitize_title( $category_name ) ); ?>">
								<?php foreach ( $category_variables as $variable_key => $variable ) { ?>
									<div class="popup-template-span-wrap qsm-ui-cp-var">
										<?php if ( $is_pro ) { ?>
											<span class="qsm-text-template-span <?php echo esc_attr( $classname ); ?> qsm-ui-cp-var-item is-pro" title="<?php esc_attr_e( 'Available in pro', 'quiz-master-next' ); ?>">
												<code class="template-variable qsm-ui-cp-var-code"><?php echo esc_html( $variable_key ); ?></code>
												<span class="qsm-ui-cp-var-desc"><?php esc_html_e( 'Available in pro', 'quiz-master-next' ); ?></span>
											</span>
										<?php } else { ?>
											<span class="qsm-text-template-span qsm-ui-cp-var-item" role="button" tabindex="0" title="<?php esc_attr_e( 'Click to Copy', 'quiz-master-next' ); ?>">
												<code class="template-variable qsm-ui-cp-var-code"><?php echo esc_html( $variable_key ); ?></code>
												<span class="qsm-ui-cp-var-desc"><?php echo esc_html( $variable ); ?></span>
												<?php echo QSM_Admin_UI::icon( 'copy', 'qsm-ui-icon-sm qsm-ui-cp-var-copy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?>
											</span>
										<?php } ?>
									</div>
								<?php } ?>
							</div>
							<?php
						}
					}
					?>
					<p class="qsm-ui-cp-vars-none" hidden><?php esc_html_e( 'No variables match your search.', 'quiz-master-next' ); ?></p>
				</main>
			</div>
		</div>
	</div>
	<?php
}

/**
 * Prints the kit delete confirm (O-02) of the quiz Emails and Results Pages tabs (#qsm-ui-cp-confirm).
 * qsmKitConfirm() in qsm-admin.js fills the title, message and button text.
 *
 * @since 12.0.0
 * @return void
 */
function qsm_admin_ui_conditional_confirm_popup() {
	?>
	<div class="qsm-popup qsm-popup-slide qsm-standard-popup qsm-ui-popup qsm-ui-cp-confirm" id="qsm-ui-cp-confirm" aria-hidden="true">
		<div class="qsm-popup__overlay" tabindex="-1" data-micromodal-close>
			<dialog open class="qsm-popup__container qsm-ui" aria-modal="true" aria-labelledby="qsm-ui-cp-confirm-title">
				<header class="qsm-popup__header qsm-ui-text">
					<div class="qsm-ui-confirm-head">
						<div class="qsm-ui-modal-icon"><?php echo QSM_Admin_UI::icon( 'trash' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></div>
						<h2 class="qsm-popup__title" id="qsm-ui-cp-confirm-title"></h2>
					</div>
					<a class="qsm-popup__close" href="javascript:void(0)" aria-label="<?php esc_attr_e( 'Close', 'quiz-master-next' ); ?>" data-micromodal-close></a>
				</header>
				<main class="qsm-popup__content qsm-ui-text">
					<p class="qsm-ui-cp-confirm-message"></p>
				</main>
				<footer class="qsm-popup__footer">
					<button type="button" class="qsm-ui-btn qsm-ui-foot-left" data-micromodal-close><?php esc_html_e( 'Cancel', 'quiz-master-next' ); ?></button>
					<button type="button" class="qsm-ui-btn qsm-ui-btn-danger qsm-ui-cp-confirm-ok"><?php echo QSM_Admin_UI::icon( 'trash', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><span></span></button>
				</footer>
			</dialog>
		</div>
	</div>
	<?php
}
/**
 * Outputs a JavaScript template for rendering rows in the QSM Result and Email template table.
 * This function generates an HTML `<script>` tag containing a Handlebars-style template
 *
 * @return void
 */
function qsm_result_and_email_row_templates(){
	?>
	<script type="text/template" id="tmpl-qsm-my-template-rows">
		<tr>
			<td>{{data.template_name}}</td>
			<td>{{data.created_at}}</td>
			<td class="qsm-my-template-rows-actions">
				<a title="<?php esc_attr_e( 'Use Template', 'quiz-master-next' ); ?>" class="qsm-{{data.template_type}}-page-template-use-button" data-structure="custom" data-indexid="{{data.indexid}}"><?php echo esc_html__( 'Use Template', 'quiz-master-next' ); ?></a>
				<a class="qsm-{{data.template_type}}-page-template-remove-button" data-type="{{data.template_type}}" data-id="{{data.id}}"><img class="qsm-common-svg-image-class" src="<?php echo esc_url(QSM_PLUGIN_URL . 'assets/trash-light.svg'); ?>" alt="trash-light.svg"/></a>
				<span class="qsm-my-template-action-response"></span>
			</td>
		</tr>
	</script>
	<?php
}

function qsm_get_plugin_status_by_path( $path ) {
	if ( is_plugin_active( $path ) ) {
		return 'activated';
	} elseif ( ! empty( $path ) && file_exists( WP_PLUGIN_DIR . '/' . $path ) ) {
		return 'installed';
	} else {
		return 'not_installed';
	}
}


/**
 * Retrieve the QSM dependency plugin list option.
 *
 * @return array|null Returns the plugin list array if the option exists, or null if not.
 */
function qsm_get_dependency_plugin_list() {
	$qsm_admin_dd = qsm_get_parsing_script_data();
	$all_addons   = isset( $qsm_admin_dd['all_addons'] ) ? $qsm_admin_dd['all_addons'] : array();

	$dependency_array = array();

	foreach ( $all_addons as $key => $addon ) {
		$path       = isset( $addon['path'] ) ? $addon['path'] : '';
		$addon_link = qsm_get_utm_link( $addon['link'], 'result_or_email', 'templates', 'template_preview_' . sanitize_title( $addon['name'] ) );
		$dependency_array[] = array(
			'id'     => $addon['id'],
			'name'   => $addon['name'],
			'link'   => $addon_link,
			'status' => qsm_get_plugin_status_by_path( $path ), // Use the common function
		);
	}

	return $dependency_array;
}
/**
 * Themes that have a Global Settings > Theme Defaults popup, i.e. that print their options
 * on the qsm_theme_option_{lowercase theme name} hook.
 *
 * @since 12.0.0
 * @return string[] Theme names as stored in the themes table, e.g. 'Fortune'.
 */
function qsm_get_theme_defaults_themes() {
	$themes = array( 'Fortune', 'Sigma', 'Pixel', 'Sapience', 'Breeze', 'Fragrance', 'Pool', 'Ivory', 'Spotlight' );
	/**
	 * Filters the themes listed under Global Settings > Theme Defaults. A theme added here
	 * must print its options on the qsm_theme_option_{lowercase theme name} action.
	 *
	 * @since 12.0.0
	 * @param string[] $themes Theme names.
	 */
	return array_values( (array) apply_filters( 'qsm_theme_defaults_themes', $themes ) );
}

function qsm_create_theme_defaults_tab() {
	global $mlwQuizMasterNext, $wpdb;
	$themes = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}mlw_themes", ARRAY_A );
	if ( empty( $themes ) ) {
		return;
	}
	$active_themes   = $mlwQuizMasterNext->theme_settings->get_active_themes();

	if ( empty( $active_themes ) ) {
		return;
	}
	$pro_themes = qsm_get_theme_defaults_themes();

	$has_pro_theme = false;
	foreach ( $active_themes as $theme ) {
		if ( in_array( $theme['theme_name'], $pro_themes, true ) ) {
			$has_pro_theme = true;
			break;
		}
	}

	if ( ! $has_pro_theme ) {
		return;
	}
	?>
	<a href="?page=qmn_global_settings&tab=qsm-theme-defaults" class="nav-tab <?php echo ! empty( $_GET['tab'] ) && 'qsm-theme-defaults' === $_GET['tab'] ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Theme Defaults', 'quiz-master-next' ); ?></a>
    <?php
}
add_action( 'qsm_global_settings_page_add_tab_after', 'qsm_create_theme_defaults_tab' );

/**
 * Generates the content for the theme defaults tab in the global settings page.
 *
 * This function handles the saving of theme default settings and displays the theme settings form popup.
 * If the save settings form is submitted, it updates the theme default settings in the database.
 * It also displays a list of installed themes with their default settings, allowing the admin to modify them.
 */
function qsm_create_theme_defaults_tab_content() {
    global $mlwQuizMasterNext, $wpdb;

    wp_enqueue_style( 'wp-color-picker' );
    wp_enqueue_script( 'wp-color-picker' );

    $defaults_saved = false;
    if ( isset( $_POST['save_theme_default_settings_nonce'], $_POST['settings'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['save_theme_default_settings_nonce'] ) ), 'save_theme_default_settings' ) ) {
        unset( $_POST['save_theme_default_settings_nonce'] );
        unset( $_POST['_wp_http_referer'] );
        $settings_array = qsm_sanitize_rec_array( wp_unslash( $_POST['settings'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $theme_id = isset( $_POST['qsm_theme_id'] ) ? sanitize_text_field( wp_unslash( $_POST['qsm_theme_id'] ) ) : 0;
        $results = $wpdb->update(
            $wpdb->prefix . 'mlw_themes',
            array(
                'default_settings' => maybe_serialize( $settings_array ),
            ),
            array(
                'id' => $theme_id,
            ),
            array( '%s' ),
            array( '%d' )
        );
        /**
         * Fires after a theme's defaults are saved in Global Settings > Theme Defaults.
         *
         * @since 12.0.0
         * @param int   $theme_id       Theme ID (themes table).
         * @param array $settings_array Saved default settings.
         */
        if ( false !== $results ) {
            do_action( 'qsm_theme_defaults_saved', (int) $theme_id, $settings_array );
        }
        $mlwQuizMasterNext->alertManager->newAlert(
            __( 'The theme default settings saved successfully.', 'quiz-master-next' ),
            'success'
        );
        $mlwQuizMasterNext->audit_manager->new_audit( "Default theme settings have been saved", '', '' );
        $defaults_saved = false !== $results;
    }

    if ( ! empty( $_GET['tab'] ) && 'qsm-theme-defaults' === $_GET['tab'] ) {
        $themes = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}mlw_themes", ARRAY_A );
        if ( $defaults_saved && class_exists( 'QSM_Admin_UI' ) ) {
            // Global Settings does not print the alert queue, so the result shows here.
            echo '<div class="qsm-ui-gs-notices">' . QSM_Admin_UI::notice( esc_html__( 'The theme default settings saved successfully.', 'quiz-master-next' ), array( 'type' => 'success', 'dismissible' => true ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI.
        }
        ?>
        <div class="theme-browser qsm-global-settings-theme-browser">
            <div class="themes wp-clearfix qsm-ui-st-themes">
                <?php
                qsm_get_installed_theme( 0, '', 'qsm_theme_defaults' );
                ?>
            </div>
        </div>
        <?php
        if ( ! empty( $themes ) ) {
            $default_themes = qsm_get_theme_defaults_themes();
            foreach ( $themes as $theme ) {
				if ( ! in_array( $theme['theme_name'], $default_themes, true ) ) {
					continue;
				}
                ?>
                <div class="qsm-popup qsm-popup-slide qsm-theme-color-settings qsm-ui-popup is-lg qsm-ui-ts-popup qsm-theme-color-settings-<?php echo esc_attr( $theme['id'] ); ?>" id="qsm-theme-color-settings-<?php echo esc_attr( $theme['id'] ); ?>" aria-hidden="true">
                    <div class="qsm-popup__overlay" tabindex="-1" data-micromodal-close>
                        <div class="qsm-popup__container" role="dialog" aria-modal="true" aria-labelledby="qsm-theme-defaults-title-<?php echo esc_attr( $theme['id'] ); ?>">
                            <form action="" method="post" class="qsm-theme-settings-frm">
                                <header class="qsm-popup__header">
                                    <div class="qsm-ui-ts-head">
                                        <h2 class="qsm-popup__title" id="qsm-theme-defaults-title-<?php echo esc_attr( $theme['id'] ); ?>">
                                            <?php
                                            /* translators: %s: theme name, e.g. Fortune. */
                                            echo esc_html( sprintf( __( '%s defaults', 'quiz-master-next' ), $theme['theme_name'] ) );
                                            ?>
                                        </h2>
                                        <p class="qsm-ui-ts-subtitle"><?php esc_html_e( 'New quizzes that use this theme start with these settings.', 'quiz-master-next' ); ?></p>
                                    </div>
                                    <a class="qsm-popup__close" aria-label="<?php esc_attr_e( 'Close', 'quiz-master-next' ); ?>" data-micromodal-close></a>
                                </header>
                                <main class="qsm-popup__content" id="theme-color-settings-content">
                                    <?php wp_nonce_field( 'save_theme_default_settings', 'save_theme_default_settings_nonce' ); ?>
                                    <?php $get_theme_default_settings = maybe_unserialize( $theme['default_settings'] ); ?>
                                	<?php do_action( 'qsm_theme_option_' . strtolower( $theme['theme_name'] ), '', '', $get_theme_default_settings, $get_theme_default_settings ); ?>
                                    <input type="hidden" name="qsm_theme_id" value="<?php echo esc_attr( $theme['id'] ); ?>">
                                </main>
                                <footer class="qsm-popup__footer">
                                    <?php
                                    /**
                                     * Fires at the start of the Theme Defaults popup footer, e.g. for a reset button. The output
                                     * sits on the left, before Cancel; Save stays on the right.
                                     *
                                     * @since 12.0.0
                                     * @param int   $theme_id Theme ID (themes table).
                                     * @param array $theme    The theme's row from the themes table.
                                     */
                                    do_action( 'qsm_theme_defaults_popup_footer', (int) $theme['id'], $theme );
                                    ?>
                                    <button type="button" class="qsm-ui-btn qsm-ui-foot-left" data-micromodal-close><?php esc_html_e( 'Cancel', 'quiz-master-next' ); ?></button>
                                    <button type="submit" id="qsm-save-theme-settings"
                                        class="qsm-ui-btn qsm-ui-btn-primary"><?php esc_html_e( 'Save Settings', 'quiz-master-next' ); ?></button>
                                </footer>
                            </form>
                        </div>
                    </div>
                </div>
                <?php
            }
        }
        ?>
        <?php
    }
}
add_action( 'qsm_global_settings_page_added_tab_content', 'qsm_create_theme_defaults_tab_content' );

function qsm_display_header_section_links(){
	global $mlwQuizMasterNext;
	?>
		<div id="welcome_panel" class=" <?php qsm_check_close_hidden_box( 'welcome_panel' ); ?>">
			<div class="qsm-dashboard-welcome-panel-wrap">
				<div class="qsm-welcome-panel-content">
					<img src="<?php echo esc_url( QSM_PLUGIN_URL . 'assets/logo-blue.svg' ); ?>" alt="logo-blue.svg">
					<p class="current_version">
						<?php
						/* translators: %1$s: The current version of the Quiz Master Next plugin. */
						echo esc_html( sprintf( __( 'Version: %1$s', 'quiz-master-next' ), $mlwQuizMasterNext->version ) );
						?>
					</p>
				</div>
				<ul class="qsm-welcome-panel-menu">
					<li><a target="_blank" rel="noopener" href="<?php echo esc_url( qsm_get_plugin_link('contact-support', 'dashboard', 'useful_links', 'dashboard_support') )?>" class="welcome-icon"><img class="qsm-help-tab-icon" alt="" src="<?php echo esc_url( QSM_PLUGIN_URL . 'assets/Support.svg' ) ?>"><?php esc_html_e( 'Support', 'quiz-master-next' ); ?></a></li>
					<li><a target="_blank" rel="noopener" href="<?php echo esc_url( qsm_get_plugin_link('docs', 'dashboard', 'next_steps', 'dashboard_read_document') )?>" class="welcome-icon"><span class="dashicons dashicons-media-document"></span><?php esc_html_e( 'Docs', 'quiz-master-next' ); ?></a></li>
					<?php do_action( 'qsm_welcome_panel_links' ); ?>
				</ul>
			</div>
		</div>
	<?php
}


function qsm_display_promotion_links_section() {
	?>
		<ul class="qsm-display-footer-promotion-links">
			<li><a target="_blank" rel="noopener" href="https://github.com/QuizandSurveyMaster/quiz_master_next" class="welcome-icon"><?php esc_html_e( 'Github', 'quiz-master-next' ); ?></a><span>/</span></li>
			<li><a target="_blank" rel="noopener" href="https://www.facebook.com/groups/516958552587745" class="welcome-icon"><?php esc_html_e( 'Facebook', 'quiz-master-next' ); ?></a><span>/</span></li>
			<li><a target="_blank" rel="noopener" href="<?php echo esc_url( qsm_get_utm_link('https://next.expresstech.io/qsm', 'dashboard', 'next_steps', 'dashboard_roadmap') )?>" class="welcome-icon"><?php esc_html_e( 'Roadmap', 'quiz-master-next' ); ?></a></li>
		</ul>
	<?php
}

/**
 * The installer release that first knew how to check for its own updates.
 *
 * A floor, not a pointer at the current release - it records a fact about the
 * past and never needs moving. Anything at or above it reports what the store
 * publishes for itself (see qsm_installer_update_is_due()), so shipping a new
 * installer does not mean editing QSM.
 */
if ( ! defined( 'QSM_INSTALLER_SELF_CHECK_VERSION' ) ) {
	define( 'QSM_INSTALLER_SELF_CHECK_VERSION', '2.1' );
}

/**
 * Pad a version to at least three segments.
 *
 * version_compare() reads a missing trailing segment as SMALLER, so
 * version_compare( '2.1', '2.1.0', '<' ) is true - and "2.1" and "2.1.0" are
 * the same release to everyone who writes them. Padding makes them compare
 * equal. Anything that is not plain dotted numbers is handed back untouched
 * for version_compare() to judge on its own terms.
 *
 * @since 10.3.1
 * @param  string $version A version string.
 * @return string
 */
function qsm_normalize_version( $version ) {
	$version = trim( (string) $version );

	if ( ! preg_match( '/^\d+(\.\d+)*$/', $version ) ) {
		return $version;
	}

	$parts = explode( '.', $version );
	while ( count( $parts ) < 3 ) {
		$parts[] = '0';
	}

	return implode( '.', $parts );
}

/**
 * The newest QSM Installer the store has published, as the installer knows it.
 *
 * The number deliberately does not live in QSM. The installer asks the store
 * what the newest release is and caches the answer for a day, so this reads
 * that answer rather than keeping a second copy that would need a QSM release
 * every time the installer ships one.
 *
 * @since 10.3.1
 * @return string Empty when the installer cannot say - too old to have the
 *                check at all, or it has not asked yet.
 */
function qsm_installer_published_version() {
	if ( ! class_exists( 'QSM_Installer_Update_Check' ) || ! method_exists( 'QSM_Installer_Update_Check', 'cached' ) ) {
		return '';
	}

	$published = QSM_Installer_Update_Check::cached();

	return ! empty( $published['latest_version'] ) ? (string) $published['latest_version'] : '';
}

/**
 * Whether the installed QSM Installer is behind the published one.
 *
 * @since 10.3.1
 * @param  string $installed The version from the installer's plugin header.
 * @return bool True when the customer should be told to update.
 */
function qsm_installer_update_is_due( $installed ) {
	if ( class_exists( 'QSM_Installer_Update_Check' ) && method_exists( 'QSM_Installer_Update_Check', 'cached' ) ) {
		$published = qsm_installer_published_version();

		// It can answer but has not asked the store yet - its own page-load
		// check fills this in. Claiming nothing beats guessing.
		if ( '' === $published ) {
			return false;
		}

		return version_compare(
			qsm_normalize_version( $installed ),
			qsm_normalize_version( $published ),
			'<'
		);
	}

	return qsm_installer_is_below_floor( $installed );
}

/**
 * Whether the installed QSM Installer is older than the floor release.
 *
 * Needs nothing but the version string - no cached store answer, no visit to
 * the Extensions page first - so an installer this old is flagged on the very
 * first dashboard load.
 *
 * @since 10.3.1
 * @param  string $installed The version from the installer's plugin header.
 * @return bool
 */
function qsm_installer_is_below_floor( $installed ) {
	return version_compare(
		qsm_normalize_version( $installed ),
		qsm_normalize_version( QSM_INSTALLER_SELF_CHECK_VERSION ),
		'<'
	);
}

function qsm_get_parsing_script_data( $file_name = 'parsing_script.json' ) {
    global $wp_filesystem;
    if ( empty($wp_filesystem) ) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        WP_Filesystem();
    }
    $file_path = QSM_PLUGIN_PATH . 'data/'.$file_name;
    if ( ! $wp_filesystem->exists($file_path) ) {
        return false; // File not found
    }
    $json_data = $wp_filesystem->get_contents($file_path);
    $decoded_data = json_decode($json_data, true);
    return isset($decoded_data) ? $decoded_data : false;
}

function qsm_display_fullscreen_error() {
    $support_link = qsm_get_plugin_link('contact-support', 'dashboard-error', 'useful_links', 'dashboard_support');
    ?>
    <div id="qsm-dashboard-error-container">
        <div class="qsm-dashboard-error-content">
            <h3><?php esc_html_e('Unable To Load Required Data', 'quiz-master-next'); ?></h3>
            <p><?php esc_html_e('We couldn\'t load the required data, contact our support team for assistance, or you can still create a quiz.', 'quiz-master-next'); ?></p>
            <ul>
                <li><?php esc_html_e('Check if any security plugins or firewalls are blocking connections.', 'quiz-master-next'); ?></li>
                <li><?php esc_html_e('If the issue persists, contact our support team for assistance.', 'quiz-master-next'); ?></li>
            </ul>
            <a href="<?php echo esc_url($support_link); ?>" class="qsm-dashboard-error-btn" target="_blank">
                <?php esc_html_e('Troubleshoot Now', 'quiz-master-next'); ?>
            </a>
        </div>
    </div>
    <?php
}

/**
 * Display admin warning if QSM results migration is not completed.
 */
function qsm_show_results_migration_warning() {

    // Do not show if migration already processed
    if ( 1 == get_option( 'qsm_migration_results_processed' ) ) {
        return;
    }

    // Migration page URL
    $migrate_url = admin_url( 'admin.php?page=qsm_quiz_tools&tab=qsm_tools_page_migration' );
    if ( class_exists( 'QSM_Admin_UI' ) ) {
        // New UI: the kit's warning notice (quiz list and Results).
        $migrate_action = QSM_Admin_UI::button(
            __( 'Go To Migration', 'quiz-master-next' ),
            array(
                'variant' => 'primary',
                'size'    => 'sm',
                'href'    => $migrate_url,
            )
        );
        echo '<div class="qsm-ui qsm-ui-migration-notice qsm-display-database-migration-message">' . QSM_Admin_UI::notice( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI.
            esc_html__( 'Complete a one-time database migration to ensure your quizzes and results work smoothly with the new version and its improved rendering experience. After migration, new quiz results will not be compatible with older versions of QSM. If you downgrade later, these results may not be accessible.', 'quiz-master-next' ),
            array(
                'type'    => 'warning',
                'title'   => __( 'Action Required', 'quiz-master-next' ),
                'actions' => $migrate_action,
                'id'      => 'qsm-ui-migration-notice',
            )
        ) . '</div>';
        return;
    }
    ?>
    <div class="notice notice-warning qsm-display-database-migration-message">
        <p><strong><?php esc_html_e( 'Action Required', 'quiz-master-next' ); ?></strong></p>
        <p><?php esc_html_e( 'Complete a one-time database migration to ensure your quizzes and results work smoothly with the new version and its improved rendering experience. After migration, new quiz results will not be compatible with older versions of QSM. If you downgrade later, these results may not be accessible.', 'quiz-master-next' ); ?> </p>
		<p><a href="<?php echo esc_url( $migrate_url ); ?>" class="button button-primary">
			<?php esc_html_e( 'Go To Migration', 'quiz-master-next' ); ?>
		</a></p>
    </div>
    <?php
}

/**
 * Handle legacy fallback notice dismissal.
 */
function qsm_handle_legacy_fallback_dismiss() {

    if (
        isset( $_GET['qsm_dismiss_legacy_fallback'] ) &&
        wp_verify_nonce( sanitize_text_field ( wp_unslash( $_GET['qsm_dismiss_legacy_fallback'] ) ), 'qsm_dismiss_legacy_fallback' )
    ) {

        set_transient( 'qsm_legacy_fallback_notice_shown', true, 7 * DAY_IN_SECONDS );

        wp_safe_redirect( remove_query_arg( 'qsm_dismiss_legacy_fallback' ) );
        exit;
    }
}
add_action( 'admin_init', 'qsm_handle_legacy_fallback_dismiss' );

/**
 * Display dismissible admin notice when results fall back to legacy format.
 */
function qsm_show_legacy_fallback_notice() {

    // If notice already dismissed
    if ( get_transient( 'qsm_legacy_fallback_notice_shown' ) ) {
        return;
    }

    // Check fallback count
    $fallback_count = get_transient( 'qsm_legacy_fallback_count' );
    if ( ! $fallback_count || $fallback_count <= 0 ) {
        return;
    }

    // Migration page URL
    $migrate_url = admin_url( 'admin.php?page=qsm_quiz_tools&tab=qsm_tools_page_migration' );

    // Dismiss URL with nonce
    $dismiss_url = add_query_arg(
        array(
            'qsm_dismiss_legacy_fallback' => wp_create_nonce( 'qsm_dismiss_legacy_fallback' ),
        )
    );
    ?>

    <div class="notice notice-warning is-dismissible qsm-legacy-fallback-notice">
        <p>
            <strong><?php esc_html_e( 'Migration Notice:', 'quiz-master-next' ); ?></strong>
            <?php
            printf(
				esc_html(
					/* translators: %d: Number of results that fell back to legacy format during database migration. */
					_n(
						'We detected %d result that has fallen back to legacy format during database migration. Running the migration again may resolve this issue.',
						'We detected %d results that have fallen back to legacy format during database migration. Running the migration again may resolve this issue.',
						$fallback_count,
						'quiz-master-next'
					)
				),
				(int) $fallback_count
			);
            ?>
        </p>

        <p>
            <a href="<?php echo esc_url( $migrate_url ); ?>" class="button button-primary">
                <?php esc_html_e( 'Run Migration Again', 'quiz-master-next' ); ?>
            </a>

            <a href="<?php echo esc_url( $dismiss_url ); ?>" class="button" style="margin-left:10px;">
                <?php esc_html_e( 'Dismiss', 'quiz-master-next' ); ?>
            </a>
        </p>
    </div>

    <?php
}
add_action( 'admin_notices', 'qsm_show_legacy_fallback_notice' );

/**
 * Top bar of a QSM admin page (New UI), the same as the Dashboard's: QSM logo, page title, version,
 * the page's own buttons and the Help menu. A full-width white bar at the top of the page.
 *
 * Its styles are in qsm-admin-ui.css, so any page that loads the kit can use it.
 *
 * @since 12.0.0
 *
 * @param array $args {
 *     @type string $title      Page title (the page's h1).
 *     @type string $title_id   Optional id for the h1, for pages whose heading has one.
 *     @type string $subtitle   Optional line under the bar describing the page.
 *     @type string $back_url   Optional link above the title back to a parent page.
 *     @type string $back_label Its text.
 *     @type string $actions    Buttons for the right side (escaped HTML, e.g. from QSM_Admin_UI::button()).
 *     @type string $campaign   UTM source for the Help links.
 *     @type string $class      Extra classes for the bar.
 *     @type bool   $links      Print the qsm_welcome_panel_links add-on links (Dashboard).
 * }
 * @return void
 */
function qsm_admin_render_page_topbar( $args = array() ) {
	global $mlwQuizMasterNext;
	$args = wp_parse_args(
		$args,
		array(
			'title'      => '',
			'title_id'   => '',
			'subtitle'   => '',
			'back_url'   => '',
			'back_label' => '',
			'actions'    => '',
			'campaign'   => 'admin_page',
			'class'      => '',
			'links'      => false,
		)
	);
	?>
	<div class="qsm-ui qsm-ui-quiz-frame-header qsm-ui-topbar <?php echo esc_attr( $args['class'] ); ?>">
		<div class="qsm-ui-page-header qsm-ui-text">
			<div class="qsm-ui-quiz-frame-heading qsm-ui-topbar-heading">
				<img class="qsm-ui-topbar-logo" src="<?php echo esc_url( QSM_PLUGIN_URL . 'assets/logo-blue.svg' ); ?>" alt="<?php esc_attr_e( 'Quiz and Survey Master', 'quiz-master-next' ); ?>">
				<span class="qsm-ui-topbar-sep" aria-hidden="true"></span>
				<?php if ( $args['back_url'] ) { ?>
					<a class="qsm-ui-topbar-back" href="<?php echo esc_url( $args['back_url'] ); ?>"><?php echo esc_html( $args['back_label'] ); ?></a>
					<span class="qsm-ui-topbar-crumb" aria-hidden="true">/</span>
				<?php } ?>
				<h1 class="qsm-ui-h2 qsm-ui-topbar-title"<?php echo $args['title_id'] ? ' id="' . esc_attr( $args['title_id'] ) . '"' : ''; ?>><?php echo esc_html( $args['title'] ); ?></h1>
			</div>
			<div class="qsm-ui-page-actions">
				<?php if ( $args['links'] ) { ?>
					<ul class="qsm-db-header-links"><?php do_action( 'qsm_welcome_panel_links' ); ?></ul>
				<?php } ?>
				<?php echo $args['actions']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller (QSM_Admin_UI). ?>
				<?php if ( function_exists( 'qsm_admin_render_help_menu' ) ) { ?>
					<div class="qsm-ui-quiz-frame-tools">
						<?php qsm_admin_render_help_menu( $args['campaign'] ); ?>
					</div>
				<?php } ?>
			</div>
		</div>
	</div>
	<?php if ( $args['subtitle'] ) { ?>
		<p class="qsm-ui qsm-ui-topbar-intro"><?php echo esc_html( $args['subtitle'] ); ?></p>
	<?php } ?>
	<?php
}
