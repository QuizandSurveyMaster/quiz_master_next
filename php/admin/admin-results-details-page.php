<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
* This function generates the results details that are shown the results page.
*
* @return type void
* @since 4.4.0
*/
function qsm_generate_result_details() {
	if ( ! current_user_can( 'view_qsm_quiz_result' ) ) {
		return;
	}
	global $mlwQuizMasterNext;
    $active_tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'results';
    $tab_array = $mlwQuizMasterNext->pluginHelper->get_results_tabs();
    ?>
	<style type="text/css">
		.prettyprint {width: 200px;}
		.result-tab-content p {font-size: 16px;}
		.qmn_question_answer b, .qmn_question_answer .mlw_qmn_question_number {font-size: 18px;margin-bottom: 0;}
		.qmn_question_answer {margin-bottom: 30px;font-size: 16px;line-height: 1.5;}
	</style>
	<div class="wrap qsm-ui-rd-wrap">
		<?php
		// Top bar shared by the QSM admin pages, with a way back to the results list.
		qsm_admin_render_page_topbar(
			array(
				'title'      => __( 'Result Details', 'quiz-master-next' ),
				'back_url'   => admin_url( 'admin.php?page=mlw_quiz_results' ),
				'back_label' => __( 'Quiz Results', 'quiz-master-next' ),
				'campaign'   => 'result_details',
			)
		);
		?>
		<hr class="wp-header-end">
		<?php
		// The tab bar shows once an add-on adds a tab (Proctor Results, Incomplete Attempts); with Results alone it is
		// left out. .nav-tab-wrapper stays on it: QSM Ultimate hides it on its Incomplete Attempts details.
		if ( count( $tab_array ) > 1 ) :
			?>
		<nav class="qsm-ui qsm-ui-quiz-tabs-nav qsm-ui-rd-tabs-nav nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Result sections', 'quiz-master-next' ); ?>">
			<div class="qsm-ui-tabs qsm-ui-quiz-tabs">
				<?php
				$result_id = isset( $_GET['result_id'] ) ? sanitize_text_field( wp_unslash( $_GET['result_id'] ) ) : '';
				foreach ( $tab_array as $tab ) {
					$link = esc_url(
						add_query_arg(
							array(
								'page'      => 'qsm_quiz_result_details',
								'result_id' => $result_id,
								'tab'       => isset( $tab['slug'] ) ? $tab['slug'] : '',
							),
							admin_url( 'admin.php' )
						)
					);
					$link = apply_filters( 'qsm_admin_before_results_details_page_link', $link, $tab['slug'] );
					?>
					<a href="<?php echo esc_url( $link ); ?>" class="qsm-ui-tab" data-tab="<?php echo esc_attr( $tab['slug'] ); ?>"<?php echo $active_tab === $tab['slug'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $tab['title'] ); ?></a>
					<?php
				}
				?>
			</div>
		</nav>
		<?php endif; ?>
		<div class="result-tab-content">
			<?php
			foreach ( $tab_array as $tab ) {
				if ( $active_tab === $tab['slug'] ) {
					call_user_func( $tab['function'] );
				}
			}
			?>
		</div>
	</div>
    <?php
}


/**
* This function generates the results details tab that shows the details of the quiz
*
* @param type description
* @return void
* @since 4.4.0
*/
function qsm_generate_results_details_tab() {
	global $wpdb;
	global $mlwQuizMasterNext;

	// Gets results data.
    $result_id    = isset( $_GET["result_id"] ) ? intval( $_GET["result_id"] ) : 0;
	$results_data = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mlw_results WHERE result_id = %d", $result_id ) );
    $results_data = apply_filters( 'qsm_admin_result_page_before', $results_data );

    if ( empty($results_data) ) {
        $resultpage_link = admin_url('admin.php?page=mlw_quiz_results');
		echo '<div class="qsm-ui qsm-ui-text qsm-ui-rd-empty">';
		echo QSM_Admin_UI::empty_state( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI.
			array(
				'icon'    => 'search',
				'title'   => __( 'Quiz Result Not Available', 'quiz-master-next' ),
				'text'    => __( 'The quiz result you are trying to view could not be found. Please return to the results page.', 'quiz-master-next' ),
				'actions' => QSM_Admin_UI::button(
					__( 'Back to All Results', 'quiz-master-next' ),
					array(
						'variant' => 'primary',
						'href'    => $resultpage_link,
					)
				),
			)
		);
		echo '</div>';
        return;
    }
	// Prepare plugin helper.
	$quiz_id = intval( $results_data->quiz_id );
	$mlwQuizMasterNext->pluginHelper->prepare_quiz( $quiz_id );

    $quiz_post_id = $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM $wpdb->postmeta WHERE meta_key = 'quiz_id' AND meta_value = %d", $quiz_id ) );
    $post_author = get_post_field( 'post_author', $quiz_post_id, true );
    if ( ( ! current_user_can( 'view_qsm_quiz_result' ) || intval($post_author) != get_current_user_id()) && ! current_user_can( 'delete_others_qsm_quizzes' ) ) {
        return;
    }

    //Get the data for comments
    $quiz_options = $mlwQuizMasterNext->quiz_settings->get_setting( 'quiz_options');
    $comments_enabled = $quiz_options['comment_section'];

    $previous_results = $wpdb->get_var( $wpdb->prepare("SELECT result_id FROM {$wpdb->prefix}mlw_results WHERE result_id = (SELECT MAX(result_id) FROM {$wpdb->prefix}mlw_results WHERE deleted = 0 AND result_id < %d)",  $result_id));
    $next_results     = $wpdb->get_var( $wpdb->prepare("SELECT result_id FROM {$wpdb->prefix}mlw_results WHERE result_id = (SELECT MIN(result_id) FROM {$wpdb->prefix}mlw_results WHERE deleted = 0 AND result_id > %d)", $result_id));

	// If there is previous or next results, show buttons.
	$disable_mathjax = isset( $quiz_options['disable_mathjax'] ) ? $quiz_options['disable_mathjax'] : '';
	if ( 1 != $disable_mathjax ) {
		wp_enqueue_script( 'math_jax', QSM_PLUGIN_JS_URL . '/mathjax/tex-mml-chtml.js', false, '3.2.0', true );
		wp_add_inline_script( 'math_jax', $mlwQuizMasterNext::$default_MathJax_script, 'before' );
	}
	qsm_result_details_header( $results_data, $result_id, $previous_results, $next_results );

    // Prepare responses array.
    $total_hidden_questions = 0;
    $is_new_format = $mlwQuizMasterNext->pluginHelper->is_new_format_result( $results_data );
    if ( $is_new_format ) {
        // Load new format result structure
        $mlw_qmn_results_array = $results = $mlwQuizMasterNext->pluginHelper->get_formated_result_data( $results_data->result_id );
    } else {
        $mlw_qmn_results_array = $results = maybe_unserialize( $results_data->quiz_results );
    }
    if ( is_array( $results ) ) {
        $total_hidden_questions = ! empty( $results['hidden_questions'] ) && is_array( $results['hidden_questions'] ) ? count( $results['hidden_questions'] ) : 0;
        if ( ! isset( $results["contact"] ) ) {
            $results["contact"] = array();
        }
    } else {
        $results = array(
            0,
            array(),
            '',
            'contact' => array(),
        );
    }

    // Prepare full results array.
    $results_array = apply_filters( 'mlw_qmn_template_variable_results_array', array(
        'quiz_id'                => $results_data->quiz_id,
        'quiz_name'              => $results_data->quiz_name,
        'quiz_system'            => $results_data->quiz_system,
        'form_type'              => $results_data->form_type,
        'user_name'              => $results_data->name,
        'user_business'          => $results_data->business,
        'user_email'             => $results_data->email,
        'user_phone'             => $results_data->phone,
        'user_id'                => $results_data->user,
        'timer'                  => isset($results[0]) ? $results[0] : 0,
        'time_taken'             => $results_data->time_taken,
        'total_points'           => $results_data->point_score,
        'total_score'            => $results_data->correct_score,
        'total_correct'          => $results_data->correct,
        'total_questions'        => $results_data->total - $total_hidden_questions,
        'comments'               => isset( $results[2] ) ? $results[2] : '',
        'question_answers_array' => isset( $results[1] ) ? $results[1] : array(),
        'contact'                => $results["contact"],
        'result_id'              => $result_id,
        'results'                => $results,
    ) );

    //convert to preferred date format
	$results_array = $mlwQuizMasterNext->pluginHelper->convert_to_preferred_date_format($results_array);

	// Get template for admin results.
    $settings = (array) get_option( 'qmn-settings' );
    $new_template_result_detail = '1';
    if ( isset($settings['new_template_result_detail']) ) {
        $new_template_result_detail = esc_attr( $settings['new_template_result_detail'] );
    }
    if ( 1 === intval( $new_template_result_detail ) ) {
        $template = qsm_result_details_template( $results_data, $results_array, $mlw_qmn_results_array, $comments_enabled );
    } else {
        //Old template design
        if ( isset( $settings['results_details_template'] ) ) {
            $template = htmlspecialchars_decode( $settings['results_details_template'], ENT_QUOTES );
        } else {
            $template = "<h2>".__('Quiz Results for','quiz-master-next')." %QUIZ_NAME%</h2>
            <p>%CONTACT_ALL%</p>
            <p>Name Provided: %USER_NAME%</p>
            <p>Business Provided: %USER_BUSINESS%</p>
            <p>Phone Provided: %USER_PHONE%</p>
            <p>Email Provided: %USER_EMAIL%</p>
            <p>Score Received: %AMOUNT_CORRECT%/%TOTAL_QUESTIONS% or %CORRECT_SCORE%% or %POINT_SCORE% points</p>
            <h2>Answers Provided:</h2>
            <p>The user took %TIMER% to complete quiz.</p>
            <p>Comments entered were: %COMMENT_SECTION%</p>
            <p>The answers were as follows:</p>
            %QUESTIONS_ANSWERS%";
        }
    }

    if ( ! is_array( maybe_unserialize( $results_data->quiz_results ) ) && '' != $results_data->quiz_results ) {
        $template = str_replace( "%QUESTIONS_ANSWERS%" , $results_data->quiz_results, $template );
        $template = str_replace( "%TIMER%" , '', $template );
        $template = str_replace( "%COMMENT_SECTION%" , '', $template );
    }

    // Pass through template variable filter
    $template = apply_filters( 'mlw_qmn_template_variable_results_page', $template, $results_array );
    $template = str_replace( "\n" , "<br>", $template );
    if ( 0 === intval( $new_template_result_detail ) ) {
        echo '<div class="qsm-ui"><div class="old_template_result_wrap qsm-ui-card qsm-ui-rd-legacy">';
    }

    $allowed_tags = wp_kses_allowed_html( 'post' );
    $is_allow_html = apply_filters('qsm_admin_results_details_page_allow_html', false);
    if ( $is_allow_html ) {
        $allowed_tags['script'] = array();
    }
    echo wp_kses( $template, $allowed_tags );

    if ( 0 === intval( $new_template_result_detail ) ) {
        echo '</div></div>';
    }
	// Hook for below admin results
    do_action( 'qsm_below_admin_results', $results_array );
}


/**
 * Prints the header of the Results tab: quiz name, result meta, the add-on slot and the
 * Back / Previous / Next buttons.
 *
 * @since 12.0.0
 * @param object     $results_data     The mlw_results row.
 * @param int        $result_id        This result.
 * @param int|string $previous_results The previous result id, or empty.
 * @param int|string $next_results     The next result id, or empty.
 * @return void
 */
function qsm_result_details_header( $results_data, $result_id, $previous_results, $next_results ) {
	$form_types = array(
		0 => array( __( 'Quiz', 'quiz-master-next' ), 'info' ),
		1 => array( __( 'Survey', 'quiz-master-next' ), 'success' ),
		2 => array( __( 'Simple Form', 'quiz-master-next' ), '' ),
	);
	$form_type  = isset( $form_types[ intval( $results_data->form_type ) ] ) ? $form_types[ intval( $results_data->form_type ) ] : $form_types[0];
	$details    = admin_url( 'admin.php?page=qsm_quiz_result_details' );
	$who        = array_filter( array( trim( (string) $results_data->name ), trim( (string) $results_data->email ) ) );
	?>
	<div class="qsm-ui qsm-ui-text qsm-ui-rd-head-wrap">
	<div class="qsm-ui-card qsm-ui-rd-head">
		<div class="qsm-ui-rd-head-main">
			<div class="qsm-ui-rd-eyebrow">
				<?php echo QSM_Admin_UI::badge( $form_type[0], $form_type[1], false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?>
				<span class="qsm-ui-rd-eyebrow-id">
					<?php
					/* translators: %d: result id */
					echo esc_html( sprintf( __( 'Result #%d', 'quiz-master-next' ), $result_id ) );
					?>
				</span>
			</div>
			<h2 class="result-page-title qsm-ui-rd-title"><?php echo esc_html( $results_data->quiz_name ); ?></h2>
			<div class="qsm-ui-rd-meta">
				<?php if ( $who ) { ?>
					<span class="qsm-ui-rd-meta-item"><?php echo QSM_Admin_UI::icon( 'users', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><?php echo esc_html( implode( ' · ', $who ) ); ?></span>
				<?php } ?>
				<?php if ( ! empty( $results_data->time_taken ) ) { ?>
					<span class="qsm-ui-rd-meta-item"><?php echo QSM_Admin_UI::icon( 'cal', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><?php echo esc_html( $results_data->time_taken ); ?></span>
				<?php } ?>
			</div>
		</div>
		<div class="qsm-ui-rd-head-actions">
			<?php
			// Add-ons print here (QSM Ultimate: the attempt revision picker).
			do_action( 'qsm_above_admin_results' );
			if ( current_user_can( 'edit_qsm_quizzes' ) ) {
				echo QSM_Admin_UI::button( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI.
					__( 'Edit Quiz', 'quiz-master-next' ),
					array(
						'icon' => 'edit',
						'href' => admin_url( 'admin.php?page=mlw_quiz_options&quiz_id=' . intval( $results_data->quiz_id ) ),
					)
				);
			}
			?>
			<div class="qsm-ui-rd-pager" role="group" aria-label="<?php esc_attr_e( 'Browse results', 'quiz-master-next' ); ?>">
				<?php
				$pager = array(
					array( $previous_results, __( 'Previous', 'quiz-master-next' ), __( 'View Previous Result', 'quiz-master-next' ), 'is-prev' ),
					array( $next_results, __( 'Next', 'quiz-master-next' ), __( 'View Next Result', 'quiz-master-next' ), 'is-next' ),
				);
				foreach ( $pager as $item ) {
					$icon = QSM_Admin_UI::icon( 'chev', 'qsm-ui-icon-sm qsm-ui-rd-pager-icon' );
					if ( ! empty( $item[0] ) ) {
						echo '<a class="qsm-ui-btn qsm-ui-rd-pager-btn ' . esc_attr( $item[3] ) . '" href="' . esc_url( add_query_arg( 'result_id', intval( $item[0] ), $details ) ) . '" title="' . esc_attr( $item[2] ) . '">' . $icon . '<span>' . esc_html( $item[1] ) . '</span></a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon escaped by QSM_Admin_UI.
					} else {
						echo '<span class="qsm-ui-btn qsm-ui-rd-pager-btn is-disabled ' . esc_attr( $item[3] ) . '" aria-disabled="true">' . $icon . '<span>' . esc_html( $item[1] ) . '</span></span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon escaped by QSM_Admin_UI.
					}
				}
				?>
			</div>
		</div>
	</div>
	</div>
	<?php
}

/**
 * Opens a card of the Results tab template. The template goes through wp_kses, so no SVG icons here.
 *
 * @since 12.0.0
 * @param string $title   Card title.
 * @param string $class   Extra classes.
 * @param string $actions HTML for the right side of the card header.
 * @return string
 */
function qsm_result_details_card_open( $title, $class = '', $actions = '' ) {
	return '<div class="qsm-ui-card qsm-ui-rd-card ' . esc_attr( $class ) . '"><div class="qsm-ui-card-head"><div><h3 class="qsm-ui-h3">' . esc_html( $title ) . '</h3></div>' . $actions . '</div><div class="qsm-ui-card-body">';
}

/**
 * Builds the Results tab template (the default "new" template): user details, scorecard, time taken,
 * comments and responses. Template variables (%AMOUNT_CORRECT%, %QUESTIONS_ANSWERS%, ...) are
 * replaced afterwards by mlw_qmn_template_variable_results_page, as before.
 *
 * The classes add-ons read stay: .qsm-scorecard-box, .qsm-correct-span .amount-correct, .qsm-total-point
 * and .qsm-total-percentage (QSM Ultimate updates them after a manual review), and the hours / minutes /
 * seconds .timer-span.
 *
 * @since 12.0.0
 * @param object $results_data          The mlw_results row.
 * @param array  $results_array         The results array for template variables.
 * @param mixed  $mlw_qmn_results_array The stored results (timer, answers, comments).
 * @param mixed  $comments_enabled      The quiz's comment_section setting (0 = on).
 * @return string
 */
function qsm_result_details_template( $results_data, $results_array, $mlw_qmn_results_array, $comments_enabled ) {
	if ( ! is_array( $mlw_qmn_results_array ) ) {
		return __( 'Data is missing.', 'quiz-master-next' );
	}
	// No line breaks in this markup: the caller turns "\n" into <br>.
	$template = '<div class="qsm-ui qsm-ui-text qsm-ui-rd">';
	$template .= '<div class="qsm-ui-rd-overview">';

	// User details (D-03).
	$rows = array();
	if ( isset( $results_array['contact'] ) && is_array( $results_array['contact'] ) && ! empty( $results_array['contact'] ) ) {
		foreach ( $results_array['contact'] as $contact ) {
			$rows[] = array( isset( $contact['label'] ) ? $contact['label'] : '', isset( $contact['value'] ) ? $contact['value'] : '' );
		}
	} else {
		$rows[] = array( __( 'Name', 'quiz-master-next' ), $results_data->name );
		$rows[] = array( __( 'Business', 'quiz-master-next' ), $results_data->business );
		$rows[] = array( __( 'Phone', 'quiz-master-next' ), $results_data->phone );
		$rows[] = array( __( 'Email', 'quiz-master-next' ), $results_data->email );
	}
	$template .= qsm_result_details_card_open( __( 'User Detail', 'quiz-master-next' ), 'qsm-ui-rd-user' );
	$template .= '<table class="qsm-ui-kv qsm-ui-rd-kv"><tbody>';
	foreach ( $rows as $row ) {
		// Same values as before; the whole template is passed through wp_kses below.
		$value     = is_array( $row[1] ) ? implode( ', ', $row[1] ) : (string) $row[1];
		$template .= '<tr><th scope="row">' . $row[0] . '</th><td>' . ( '' !== trim( $value ) ? $value : '<span class="qsm-ui-rd-none">&mdash;</span>' ) . '</td></tr>';
	}
	$template .= '</tbody></table>';
	// Add-on rows (CRM integrations) use the older span markup; they are laid out like the rows above.
	$extra = apply_filters( 'qsm_admin_results_details_contact', '', $results_array );
	if ( '' !== $extra ) {
		$template .= '<div class="qsm-ui-rd-contact-extra">' . $extra . '</div>';
	}
	$template .= '</div></div>';

	// Scorecard (quizzes only).
	if ( isset( $results_data->form_type ) && 0 === intval( $results_data->form_type ) ) {
		$systems = array(
			0 => __( 'Correct / incorrect', 'quiz-master-next' ),
			1 => __( 'Points', 'quiz-master-next' ),
			3 => __( 'Correct and points', 'quiz-master-next' ),
		);
		$system  = intval( $results_data->quiz_system );
		$badge   = isset( $systems[ $system ] ) ? QSM_Admin_UI::badge( $systems[ $system ], 'info', false ) : '';
		$template .= qsm_result_details_card_open( __( 'Scorecard', 'quiz-master-next' ), 'qsm-scorecard-box qsm-ui-rd-score', $badge );
		$template .= '<div class="qsm-ui-rd-stats">';
		$template .= '<div class="qsm-ui-rd-stat"><span class="qsm-ui-rd-stat-label">' . esc_html__( 'Correct Answers', 'quiz-master-next' ) . '</span><span class="qsm-correct-span qsm-ui-rd-stat-value"><span class="amount-correct">%AMOUNT_CORRECT%</span> <span class="qsm-ui-rd-stat-of">' . esc_html__( 'Out of', 'quiz-master-next' ) . ' %TOTAL_QUESTIONS%</span></span></div>';
		$template .= '<div class="qsm-ui-rd-stat"><span class="qsm-ui-rd-stat-label">' . esc_html__( 'Points', 'quiz-master-next' ) . '</span><span class="qsm-total-point qsm-ui-rd-stat-value">%POINT_SCORE%</span></div>';
		$template .= '<div class="qsm-ui-rd-stat"><span class="qsm-ui-rd-stat-label">' . esc_html__( 'Percentage', 'quiz-master-next' ) . '</span><span class="qsm-total-percentage qsm-ui-rd-stat-value">%CORRECT_SCORE%%</span></div>';
		$template .= '</div></div></div>';
	}

	// Time taken. Add-ons add to the header (Advanced Timer: overdue time).
	$timer_after = apply_filters( 'qsm_admin_results_details_timer_after', '', $mlw_qmn_results_array );
	$seconds     = isset( $mlw_qmn_results_array[0] ) ? intval( $mlw_qmn_results_array[0] ) : 0;
	$units       = array(
		array( 'hours', floor( $seconds / 3600 ), __( 'hour', 'quiz-master-next' ), __( 'hours', 'quiz-master-next' ) ),
		array( 'minutes', floor( ( $seconds % 3600 ) / 60 ), __( 'minute', 'quiz-master-next' ), __( 'minutes', 'quiz-master-next' ) ),
		array( 'seconds', $seconds % 60, __( 'second', 'quiz-master-next' ), __( 'seconds', 'quiz-master-next' ) ),
	);
	$template .= qsm_result_details_card_open( __( 'Time Taken', 'quiz-master-next' ), 'qsm-ui-rd-time', '' !== $timer_after ? '<div class="qsm-ui-rd-timer-after">' . $timer_after . '</div>' : '' );
	$template .= '<div class="timer-div-wrapper qsm-ui-rd-timer">';
	foreach ( $units as $unit ) {
		$template .= '<div class="qsm-ui-rd-timer-unit"><span class="' . esc_attr( $unit[0] ) . ' timer-span qsm-ui-rd-timer-num">' . esc_html( str_pad( (string) $unit[1], 2, '0', STR_PAD_LEFT ) ) . '</span><span class="timer-text qsm-ui-rd-timer-text">' . esc_html( 1 == $unit[1] ? $unit[2] : $unit[3] ) . '</span></div>'; // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- float from floor().
	}
	$template .= '</div></div></div>';
	$template .= '</div>';

	// Comments entered by the user.
	if ( 0 === intval( $comments_enabled ) ) {
		$template .= qsm_result_details_card_open( __( 'User Comments', 'quiz-master-next' ), 'qsm-ui-rd-comments' ) . '%COMMENT_SECTION%</div></div>';
	}

	// Responses: Core's %QUESTIONS_ANSWERS% output, styled through the qsm-ui-responses opt-in.
	/* translators: %s: number of questions */
	$count     = QSM_Admin_UI::badge( sprintf( __( '%s questions', 'quiz-master-next' ), '%TOTAL_QUESTIONS%' ), '', false );
	$template .= qsm_result_details_card_open( __( 'Responses', 'quiz-master-next' ), 'qsm-ui-rd-responses-card', $count );
	$template .= '<div class="qsm-ui-responses qsm-ui-rd-responses check">%QUESTIONS_ANSWERS% </div>';
	$template .= '</div></div>';

	return $template . '</div>';
}


/**
* Generates the results details tab in the quiz results page
*
* @return void
* @since 4.4.0
*/
function qsm_results_details_tab() {
	global $mlwQuizMasterNext;
	$mlwQuizMasterNext->pluginHelper->register_results_settings_tab( "Results", "qsm_generate_results_details_tab" );
}
add_action( "plugins_loaded", 'qsm_results_details_tab' );