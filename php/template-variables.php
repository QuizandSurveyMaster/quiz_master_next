<?php
/**
 * This file contains all the variables that are in the plugin. It registers them and then makes them available for use.
 *
 * This plugin also contains the social media variables and all of there uses.
 *
 * @since 4.4.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'qsm_get_condition_category_name' ) ) {
	/**
	 * Resolves the category of a results-page or email condition to the stored term name
	 * that %CATEGORY_POINTS_x% / %CATEGORY_SCORE_x% compare against.
	 *
	 * Conditions store "qsm-cat-<term_id>". Conditions saved before that (and every email
	 * condition up to 11.3.3) store the category name as the browser submitted it, i.e.
	 * with entities decoded ("A & B"), while WordPress stores term names with &, < and >
	 * encoded ("A &amp; B"), so the name is looked up to get the stored form.
	 *
	 * @since 11.3.4
	 * @param string $category The condition's extra_condition value.
	 * @return string The category name to use in the category template variables.
	 */
	function qsm_get_condition_category_name( $category ) {
		$category = (string) $category;
		if ( 0 === strpos( $category, 'qsm-cat-' ) ) {
			$term = get_term( intval( substr( $category, strlen( 'qsm-cat-' ) ) ), 'qsm_category' );
			return ( $term && ! is_wp_error( $term ) ) ? $term->name : $category;
		}
		$enabled = get_option( 'qsm_multiple_category_enabled' );
		if ( $enabled && 'cancelled' !== $enabled && '' !== $category ) {
			// Try the stored (entity-encoded) form first: get_term_by() sanitizes the name it is
			// given, which would strip "<B>" from a decoded "A <B> C" as if it were a tag.
			foreach ( array( htmlspecialchars( $category, ENT_NOQUOTES, 'UTF-8', false ), $category ) as $name ) {
				$term = get_term_by( 'name', $name, 'qsm_category' );
				if ( $term && ! is_wp_error( $term ) ) {
					return $term->name;
				}
			}
		}
		return $category;
	}
}

if ( ! function_exists( 'qsm_neutralize_shortcode_brackets' ) ) {
	/**
	 * Neutralise square brackets in submitter-supplied values.
	 *
	 * Quiz answers, contact fields and comments are stored from unauthenticated
	 * input and later interpolated into the results-page output buffer, which is
	 * run through do_shortcode(). strip_shortcodes() alone is not enough: WordPress
	 * core treats the escaped form [[tag]] as an escaped shortcode and returns the
	 * literal [tag], so a double-bracketed shortcode survives sanitisation and then
	 * executes on the results page. Encoding the brackets to their HTML entities
	 * keeps the value readable (browsers render &#91;/&#93; as [ / ]) while ensuring
	 * do_shortcode() can never match it. htmlspecialchars_decode(), used on several
	 * render paths, does not decode numeric entities, so the encoding survives to the
	 * shortcode pass.
	 *
	 * @param string $value Raw submitter-supplied value.
	 * @return string Value with [ and ] encoded as &#91; and &#93;.
	 */
	function qsm_neutralize_shortcode_brackets( $value ) {
		if ( ! is_string( $value ) ) {
			return $value;
		}
		return str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), $value );
	}
}

if ( ! function_exists( 'qsm_encode_url_brackets' ) ) {
	/**
	 * Percent-encode square brackets in a URL before it is printed in markup.
	 *
	 * %5B / %5D resolve to the same request as [ / ], so the URL keeps working.
	 *
	 * @since 11.3.6
	 * @param string $url URL to encode.
	 * @return string URL with [ and ] encoded as %5B and %5D.
	 */
	function qsm_encode_url_brackets( $url ) {
		if ( ! is_string( $url ) ) {
			return $url;
		}
		return str_replace( array( '[', ']' ), array( '%5B', '%5D' ), $url );
	}
}

if ( ! function_exists( 'qsm_escape_submitted_answer' ) ) {
	/**
	 * Render a submitter-supplied value (a typed answer, a comment or a contact
	 * field) as inert HTML text for the results page, the admin result view and
	 * the results emails.
	 *
	 * The value is shown exactly as the submitter typed it, square brackets
	 * included, but it can never become markup, a shortcode or a template variable:
	 *
	 * - Every storage encoding (htmlspecialchars(), htmlentities(), the &#91;/&#93;
	 *   bracket encoding applied on save) is decoded first, so the text displays
	 *   once-escaped and never as a visible "&#91;" or "&amp;#91;".
	 * - The text is then HTML-escaped, so it cannot form a tag or attribute that
	 *   kses could rebuild.
	 * - "<", "[" and "%" are written as entities followed by an invisible word
	 *   joiner (U+2060). The entity stops kses, do_shortcode() and the %VARIABLE%
	 *   filters from matching; the word joiner keeps them from matching even after a
	 *   later layer decodes entities (kses decodes them inside attribute values on
	 *   WordPress 7.x, and the results email runs html_entity_decode()), because
	 *   "<" + U+2060 cannot open a tag and "[" + U+2060 cannot open a shortcode.
	 *
	 * @param mixed $value Stored submitter value.
	 * @return string HTML-safe text.
	 */
	function qsm_escape_submitted_answer( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = (string) $value;
		// Older rows can be encoded more than once (e.g. htmlentities() over &#91;).
		for ( $i = 0; $i < 3; $i++ ) {
			$decoded = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			if ( $decoded === $value ) {
				break;
			}
			$value = $decoded;
		}
		$value = htmlspecialchars( $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
		return str_replace( array( '&lt;', '[', ']', '%' ), array( '&lt;&#8288;', '&#91;&#8288;', '&#93;', '&#37;&#8288;' ), $value );
	}
}

if ( ! function_exists( 'qsm_is_submitter_text_question_type' ) ) {
	/**
	 * Whether a question type stores text the submitter typed (rather than an
	 * admin-authored option they picked).
	 *
	 * 3 Short Answer, 5 Paragraph, 7 Number, 12 Date, 13 Polar (the stored text is
	 * whatever was posted), 14 Fill in the Blank.
	 *
	 * @param int|string $question_type Question type id.
	 * @return bool
	 */
	function qsm_is_submitter_text_question_type( $question_type ) {
		$types = apply_filters( 'qsm_submitter_text_question_types', array( 3, 5, 7, 12, 13, 14 ) );
		return in_array( intval( $question_type ), array_map( 'intval', (array) $types ), true );
	}
}

if ( ! function_exists( 'qsm_strip_and_neutralize_shortcodes' ) ) {
	/**
	 * Prepare a submitter value (contact field, quiz comment) for storage.
	 *
	 * Kept for backward compatibility. It used to strip_shortcodes() as well, which
	 * deleted any bracketed text that matched a registered shortcode (e.g. a name
	 * like "[gallery]"). Submitter text is now kept as typed and made inert where it
	 * is rendered (qsm_escape_submitted_answer()), so this only encodes the brackets.
	 *
	 * @param string $value Already-sanitised submitter value.
	 * @return string Value with [ and ] encoded.
	 */
	function qsm_strip_and_neutralize_shortcodes( $value ) {
		return qsm_neutralize_shortcode_brackets( $value );
	}
}

if ( ! function_exists( 'qsm_sanitize_submitted_comment' ) ) {
	/**
	 * Sanitise an unauthenticated quiz/question comment for storage.
	 *
	 * Mirrors the historical comment handling (textarea sanitise + htmlspecialchars)
	 * and adds bracket neutralisation on the outside so the encoded entities are not
	 * themselves re-encoded by htmlspecialchars(). Bracketed text is kept, not
	 * stripped; it is made inert on output by qsm_escape_submitted_answer().
	 *
	 * @param string $value Raw (unslashed) comment value.
	 * @return string Value safe to store.
	 */
	function qsm_sanitize_submitted_comment( $value ) {
		return qsm_neutralize_shortcode_brackets( htmlspecialchars( sanitize_textarea_field( $value ), ENT_QUOTES ) );
	}
}

// Template variable files
require 'template-variables/qsm-tempvar-question-answers.php';
// Template variable files for backward compatibility ( @since QSM 7.3.8 )
require 'backward-compatibility/qsm-backward-compatibility-template-variables.php';

if ( ! function_exists( 'qsm_answer_status_describedby' ) ) {
	/**
	 * Returns an ` answerstatus="..."` attribute string that marks a results-page answer span with
	 * its correct/incorrect status.
	 *
	 * The status is resolved server-side because the same CSS class can mean different things
	 * depending on the grading mode.
	 *
	 * @since 11.2.0
	 * @param string $status One of: correct, your-correct, your-incorrect, your-answer.
	 * @return string The attribute string ( leading space included ), or '' for an unknown/neutral status.
	 */
	function qsm_answer_status_describedby( $status ) {
		$map = array(
			'correct'        => 'correct',
			'your-correct'   => 'your-correct',
			'your-incorrect' => 'your-incorrect',
			'your-answer'    => 'your',
		);
		if ( empty( $status ) || ! isset( $map[ $status ] ) ) {
			return '';
		}
		return ' answerstatus="' . esc_attr( $map[ $status ] ) . '"';
	}
}

if ( ! function_exists( 'qsm_answer_status_add_describedby' ) ) {
	/**
	 * Post-processes a rendered question's answer HTML and adds aria-describedby to any answer
	 * status span that does not already have one.
	 *
	 * The core renderer tags its own spans at emission time ( including the one grading-mode
	 * ambiguous case ), so this only fills the gaps left by add-on question types ( advanced
	 * question types, ultimate, flashcards, etc. ) which reuse the same status CSS classes but
	 * do not add the attribute themselves. Those add-on spans consistently use graded semantics,
	 * so the mapping below is correct for them; spans already labelled are left untouched.
	 *
	 * Hooked on `qmn_variable_question_answers`, this covers every question type from every
	 * add-on ( installed now or later ) without editing each add-on plugin.
	 *
	 * @since 11.2.0
	 * @param string $html The rendered answer HTML for a single question.
	 * @return string
	 */
	function qsm_answer_status_add_describedby( $html, $mlw_quiz_array = null, $question_obj = null ) {
		if ( '' === $html || ! is_string( $html ) ) {
			return $html;
		}
		if ( false === strpos( $html, 'qsm-text-' ) && false === strpos( $html, 'qmn_user_' ) ) {
			return $html;
		}
		return preg_replace_callback(
			'/<span\b([^>]*)>/i',
			function ( $m ) {
				$attrs = $m[1];
				// Leave spans that are already labelled ( e.g. by the core renderer ) untouched.
				if ( false !== stripos( $attrs, 'answerstatus' ) ) {
					return $m[0];
				}
				$status = '';
				if ( preg_match( '/\bqsm-text-user-correct-answer\b/', $attrs ) || preg_match( '/\bqmn_user_correct_answer\b/', $attrs ) ) {
					$status = 'your-correct';
				} elseif ( preg_match( '/\bqsm-text-wrong-option\b/', $attrs ) || preg_match( '/\bqmn_user_incorrect_answer\b/', $attrs ) ) {
					$status = 'your-incorrect';
				} elseif ( preg_match( '/\bqsm-text-correct-option\b/', $attrs ) ) {
					$status = 'correct';
				}
				if ( '' === $status ) {
					return $m[0];
				}
				return '<span' . $attrs . qsm_answer_status_describedby( $status ) . '>';
			},
			$html
		);
	}
	add_filter( 'qmn_variable_question_answers', 'qsm_answer_status_add_describedby', 20, 3 );
}

if ( ! function_exists( 'qsm_allow_answerstatus_attribute' ) ) {
	/**
	 * Permit the custom `answerstatus` attribute through wp_kses_post so the results-page answer
	 * status markers survive sanitisation. KSES strips unknown attributes by default, which would
	 * otherwise remove `answerstatus` from every answer span.
	 *
	 * @since 11.2.0
	 * @param array  $tags    Allowed tags and their attributes.
	 * @param string $context The KSES context.
	 * @return array
	 */
	function qsm_allow_answerstatus_attribute( $tags, $context ) {
		if ( 'post' !== $context ) {
			return $tags;
		}
		foreach ( array( 'span', 'div', 'p', 'li', 'img' ) as $tag ) {
			if ( isset( $tags[ $tag ] ) && is_array( $tags[ $tag ] ) ) {
				$tags[ $tag ]['answerstatus'] = true;
			}
		}
		return $tags;
	}
	add_filter( 'wp_kses_allowed_html', 'qsm_allow_answerstatus_attribute', 10, 2 );
}

add_filter( 'mlw_qmn_template_variable_results_page', 'qsm_all_contact_fields_variable', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'qsm_contact_field_variable', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'qmn_variable_category_points', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'qmn_variable_average_category_points', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'qmn_variable_category_score', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'qmn_variable_category_average_score', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'qmn_variable_category_average_points', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'mlw_qmn_variable_point_score', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'mlw_qmn_variable_average_point', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'mlw_qmn_variable_amount_correct', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'mlw_qmn_variable_amount_incorrect', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'mlw_qmn_variable_total_questions', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'mlw_qmn_variable_correct_score', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'mlw_qmn_variable_quiz_name', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'mlw_qmn_variable_quiz_links', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'mlw_qmn_variable_user_name', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'mlw_qmn_variable_user_business', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'mlw_qmn_variable_user_phone', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'mlw_qmn_variable_user_email', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'mlw_qmn_variable_question_answers', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'mlw_qmn_variable_comments', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'mlw_qmn_variable_timer', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'mlw_qmn_variable_timer_minutes', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'mlw_qmn_variable_timer_seconds', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'mlw_qmn_variable_date', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'mlw_qmn_variable_finished_time', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'mlw_qmn_variable_date_taken', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'mlw_qmn_variable_social_share', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'qsm_variable_result_id', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'qsm_variable_single_question_answer', 20, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'qsm_variable_single_answer', 20, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'qsm_variable_total_possible_points', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'qsm_variable_total_attempted_questions', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'mlw_qmn_variable_user_full_name', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'qsm_variable_poll_result', 10, 3 );
add_filter( 'qmn_end_results', 'qsm_variable_poll_result', 10, 3 );
add_filter( 'mlw_qmn_template_variable_quiz_page', 'mlw_qmn_variable_quiz_name', 10, 2 );
add_filter( 'mlw_qmn_template_variable_quiz_page', 'mlw_qmn_variable_quiz_links', 10, 2 );
add_filter( 'mlw_qmn_template_variable_quiz_page', 'mlw_qmn_variable_date', 10, 2 );
add_filter( 'mlw_qmn_template_variable_quiz_page', 'mlw_qmn_variable_current_user', 10, 2 );
add_filter( 'mlw_qmn_template_variable_quiz_page', 'mlw_qmn_variable_social_share', 10, 2 );
add_filter( 'mlw_qmn_template_variable_quiz_page', 'mlw_qmn_variable_total_questions', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'qsm_variable_minimum_points', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'qsm_variable_start_end_quiz_time', 10, 2 );
add_filter( 'mlw_qmn_template_variable_quiz_page', 'qsm_variable_start_end_quiz_time', 10, 2 );
add_filter( 'mlw_qmn_template_variable_results_page', 'qsm_variable_admin_email', 10, 2 );
add_filter( 'mlw_qmn_template_variable_quiz_page', 'qsm_variable_last_result', 10, 2 );

/**
 * Changed the display structure to new structure.
 *
 * @since 6.4.11
 * @param string $content
 * @param array  $mlw_quiz_array
 * Show particular question answer.
 */
function qsm_variable_single_question_answer( $content, $mlw_quiz_array ) {
	$quiz_id = is_object( $mlw_quiz_array ) ? $mlw_quiz_array->quiz_id : $mlw_quiz_array['quiz_id'];
	while ( false !== strpos( $content, '%QUESTION_ANSWER_' ) ) {
		$content_before = $content;
		$question_id = mlw_qmn_get_string_between( $content, '%QUESTION_ANSWER_', '%' );
		if ( 'X' === $question_id ) {
			$content = str_replace( '%QUESTION_ANSWER_' . $question_id . '%', '', $content );
			return $content;
		} elseif ( 'CORRECT' === $question_id || 'INCORRECT' === $question_id || 'GROUP' === $question_id ) {
			return $content;
		}
		$question_answers_array = isset( $mlw_quiz_array['question_answers_array'] ) ? $mlw_quiz_array['question_answers_array'] : array();
		$key                    = array_search( $question_id, array_column( $question_answers_array, 'id' ), true );
		if ( isset( $question_answers_array[ $key ] ) ) {
			global $mlwQuizMasterNext;
			$answer = $question_answers_array[ $key ];
			if ( isset( $mlw_quiz_array['email_processed'] ) && 'yes' === $mlw_quiz_array['email_processed'] ) {
				$qmn_question_answer_template = $mlwQuizMasterNext->pluginHelper->get_section_setting( 'quiz_text', 'question_answer_email_template', '%QUESTION%<br/>Answer Provided: %USER_ANSWER%<br/>Correct Answer: %CORRECT_ANSWER%<br/>Comments Entered: %USER_COMMENTS%' );
				if ( isset( $mlw_quiz_array['quiz_settings'] ) && ! empty( $mlw_quiz_array['quiz_settings'] ) ) {
					$quiz_text_settings           = isset( $mlw_quiz_array['quiz_settings']['quiz_text'] ) ? qmn_sanitize_input_data( $mlw_quiz_array['quiz_settings']['quiz_text'], true ) : array();
					$qmn_question_answer_template = isset( $quiz_text_settings['question_answer_email_template'] ) ? apply_filters( 'qsm_section_setting_text', $quiz_text_settings['question_answer_email_template'] ) : $qmn_question_answer_template;
				}
				$qmn_question_answer_template = $mlwQuizMasterNext->pluginHelper->qsm_language_support( $qmn_question_answer_template, "quiz_question_answer_email_template-{$quiz_id}" );
			} else {
				$qmn_question_answer_template = $mlwQuizMasterNext->pluginHelper->get_section_setting( 'quiz_text', 'question_answer_template', '%QUESTION%<br/>%USER_ANSWERS_DEFAULT%' );
				if ( isset( $mlw_quiz_array['quiz_settings'] ) && ! empty( $mlw_quiz_array['quiz_settings'] ) ) {
					$quiz_text_settings           = isset( $mlw_quiz_array['quiz_settings']['quiz_text'] ) ? qmn_sanitize_input_data( $mlw_quiz_array['quiz_settings']['quiz_text'], true ) : array();
					$qmn_question_answer_template = isset( $quiz_text_settings['question_answer_template'] ) ? apply_filters( 'qsm_section_setting_text', $quiz_text_settings['question_answer_template'] ) : $qmn_question_answer_template;
				}
				$qmn_question_answer_template = $mlwQuizMasterNext->pluginHelper->qsm_language_support( $qmn_question_answer_template, "quiz_question_answer_template-{$quiz_id}" );
			}
			$mlw_question_answer_display = htmlspecialchars_decode( $qmn_question_answer_template, ENT_QUOTES );
			$questions                   = QSM_Questions::load_questions_by_pages( $mlw_quiz_array['quiz_id'] );
			$qmn_questions               = array();
			foreach ( $questions as $question ) {
				$qmn_questions[ $question['question_id'] ] = $question['question_answer_info'];
			}
			$total_question_cnt = 2;
			$qsm_question_cnt   = 1;
			$display            = qsm_questions_answers_shortcode_to_text( $mlw_quiz_array, $mlw_question_answer_display, $questions, $qmn_questions, $answer, $qsm_question_cnt, $total_question_cnt );
			$content            = str_replace( '%QUESTION_ANSWER_' . $question_id . '%', $display, $content );
		}
		if ( $content === $content_before ) {
			// Nothing was replaced (unclosed or unknown variable): stop instead of looping forever.
			break;
		}
	}
	return $content;
}
/**
 * Changed the display structure to new structure.
 *
 * @since 8.0.3
 * @param string $content
 * @param array  $mlw_quiz_array
 * Show particular  answer.
 */

function qsm_variable_single_answer( $content, $mlw_quiz_array ) {
	global $mlwQuizMasterNext, $wpdb;
	$quiz_options        = $mlwQuizMasterNext->quiz_settings->get_quiz_options();
	$quiz_id = is_object( $mlw_quiz_array ) ? $mlw_quiz_array->quiz_id : $mlw_quiz_array['quiz_id'];
	while ( false !== strpos( $content, '%ANSWER_' ) ) {
		$content_before = $content;
		$question_id = mlw_qmn_get_string_between( $content, '%ANSWER_', '%' );
		$question_answers_array = isset( $mlw_quiz_array['question_answers_array'] ) ? $mlw_quiz_array['question_answers_array'] : array();
		$key                    = array_search( $question_id, array_column( $question_answers_array, 'id' ), true );
		$answerstr              = "";
		if ( isset( $question_answers_array[ $key ] ) ) {
			$answers = $question_answers_array[ $key ];
			$ser_answer             = $wpdb->get_row( $wpdb->prepare( "SELECT question_settings FROM {$wpdb->prefix}mlw_questions WHERE question_id = %d", $question_id ), ARRAY_A );
		    $question_settings      = qmn_sanitize_input_data( $ser_answer['question_settings'] );
			if ( isset( $answers['user_answer'] ) && is_array( $answers['user_answer'] ) ) {
				if ( 13 === intval( $answers['question_type'] ) ) {
					$answerstr .= $answers['points'];
				}elseif ( 12 === intval( $answers['question_type'] ) ) {
					$preferred_date_format = isset($quiz_options->preferred_date_format) ? $quiz_options->preferred_date_format : get_option('date_format');
					foreach ( $answers['user_answer'] as $answer ) {
						$answerstr = ! empty( $answer ) && strtotime( $answer ) ? date_i18n( $preferred_date_format, strtotime( $answer ) ) : qsm_escape_submitted_answer( $answer );
					}
				}elseif ( qsm_is_submitter_text_question_type( $answers['question_type'] ) ) {
					// Typed text: escape regardless of answerEditor so it can never become markup.
					$answerstr .= implode( ', ', array_map( 'qsm_escape_submitted_answer', $answers['user_answer'] ) );
				}elseif ( 'rich' === $question_settings['answerEditor'] ) {
					foreach ( $answers['user_answer'] as $answer ) {
						$answerstr .= wp_kses_post( htmlspecialchars_decode($answer) );
					}
				}elseif ( 'image' === $question_settings['answerEditor'] ) {
					foreach ( $answers['user_answer'] as $answer ) {
						$answerstr .= '<span class="qmn_image_option" ><img src="' . esc_url( htmlspecialchars_decode($answer, ENT_QUOTES ) ) . '"/></span>';
					}
				}else {
					$answerstr .= implode(", ",$answers['user_answer']);
				}
			}
		}
		$content = str_replace( '%ANSWER_' . $question_id . '%',$answerstr , $content );
		if ( $content === $content_before ) {
			// Nothing was replaced (unclosed or unknown variable): stop instead of looping forever.
			break;
		}
	}
	while ( false !== strpos( $content, '%USER_ANSWER_' ) ) {
		$question_id = mlw_qmn_get_string_between( $content, '%USER_ANSWER_', '%' );
		$question_answers_array = $mlw_quiz_array['question_answers_array'] ?? array();
		$key = array_search( $question_id, array_column( $question_answers_array, 'id' ), true );

		if ( false !== $key && isset( $question_answers_array[ $key ] ) ) {
			$answer = $question_answers_array[ $key ]['user_answer'] ?? '';
			if ( qsm_is_submitter_text_question_type( $question_answers_array[ $key ]['question_type'] ?? 0 ) ) {
				$answer = is_array( $answer ) ? array_map( 'qsm_escape_submitted_answer', $answer ) : qsm_escape_submitted_answer( $answer );
			}
			$user_answer = is_array( $answer ) ? implode( ', ', $answer ) : $answer;
			$content = str_replace( '%USER_ANSWER_' . $question_id . '%', $user_answer, $content );
		} else {
			break;
		}
	}

	return $content;
}
/**
 * Replace total_possible_points variable with actual points
 *
 * @since 7.0.2
 *
 * @param  string $content
 * @param  array  $mlw_quiz_array
 * @return string $content
 */
function qsm_variable_total_possible_points( $content, $mlw_quiz_array ) {
	if ( isset($mlw_quiz_array['total_possible_points']) && is_numeric($mlw_quiz_array['total_possible_points']) ) {
		$points = floatval($mlw_quiz_array['total_possible_points']);
		$rounded = qsm_is_allow_score_roundoff() ? round($points) : round($points, 2);
		$content = str_replace('%MAXIMUM_POINTS%', $rounded, $content);
	} else {
		$content = str_replace('%MAXIMUM_POINTS%', '0', $content);
	}
	return $content;
}

/**
 * Replace total_possible_points variable with actual points
 *
 * @since 7.0.2
 *
 * @param  string $content
 * @param  array  $mlw_quiz_array
 * @return string $content
 */
function qsm_variable_total_attempted_questions( $content, $mlw_quiz_array ) {
	$total_attempted_questions = isset( $mlw_quiz_array['total_attempted_questions'] ) ? $mlw_quiz_array['total_attempted_questions'] : 0;
	$content                   = str_replace( '%AMOUNT_ATTEMPTED%', $total_attempted_questions, $content );
	return $content;
}
/**
 * Show poll result
 *
 * @param string $content
 * @param array  $mlw_quiz_array
 */
function qsm_variable_poll_result( $content, $mlw_quiz_array ) {
	$quiz_id = is_object( $mlw_quiz_array ) ? $mlw_quiz_array->quiz_id : $mlw_quiz_array['quiz_id'];
	while ( false !== strpos( $content, '%POLL_RESULTS_' ) ) {
		$content_before = $content;
		$question_id = mlw_qmn_get_string_between( $content, '%POLL_RESULTS_', '%' );
		if ( 'X' === $question_id ) {
			$content = str_replace( '%POLL_RESULTS_' . $question_id . '%', '', $content );
			return $content;
		}
		if ( '' === $question_id && false === strpos( $content, '%POLL_RESULTS_%' ) ) {
			// Unclosed %POLL_RESULTS_ with no closing %: nothing to replace, stop looping.
			break;
		}
		if ( ! preg_match( '/^\d+\z/', (string) $question_id ) ) {
			// Closed but non-numeric id, including an empty %POLL_RESULTS_% (admin typo):
			// drop the token and carry on so the rest of the template still renders,
			// instead of running the result queries.
			$content = str_replace( '%POLL_RESULTS_' . $question_id . '%', '', $content );
			continue;
		}
		global $wpdb, $mlwQuizMasterNext;
		$total_query            = $wpdb->get_row( $wpdb->prepare( "SELECT count(*) AS total_count FROM {$wpdb->prefix}mlw_results WHERE quiz_id = %d", $quiz_id ), ARRAY_A );
		$total_result           = $total_query['total_count'];
		$ser_answer             = $wpdb->get_row( $wpdb->prepare( "SELECT answer_array,question_settings FROM {$wpdb->prefix}mlw_questions WHERE question_id = %d", $question_id ), ARRAY_A );
		$ser_answer_arry        = qmn_sanitize_input_data( $ser_answer['answer_array'] );
		$question_settings      = qmn_sanitize_input_data( $ser_answer['question_settings'] );
		$ser_answer_arry_change = array_filter( array_merge( array( 0 ), $ser_answer_arry ) );
		$total_quiz_results     = $wpdb->get_results( $wpdb->prepare( "SELECT result_id, quiz_results FROM {$wpdb->prefix}mlw_results WHERE quiz_id = %d", $quiz_id ), ARRAY_A );
		$answer_array           = array();
		if ( $total_quiz_results ) {
			foreach ( $total_quiz_results as $key => $row ) {
        		$result_id      = intval( $row['result_id'] );
				$is_new_format = $mlwQuizMasterNext->pluginHelper->is_new_format_result( $row );
				if ( $is_new_format ) {
					// Load new format result structure
					$userdb = $mlwQuizMasterNext->pluginHelper->get_formated_result_data( $result_id );
				} else {
					$userdb = qmn_sanitize_input_data( $row['quiz_results'] );
				}
				if ( ! empty( $userdb ) ) {
					$key            = array_search( $question_id, array_column( $userdb[1], 'id' ), true );
					$answer_array[] = isset( $userdb[1][ $key ] ) ? $userdb[1][ $key ][1] : '';
				}
			}
		}
		$vals = array_count_values( $answer_array );
		$str  = '';
		if ( $vals ) {
			$str .= '<h4>' . __( 'Poll Result', 'quiz-master-next' ) . ':</h4>';
			foreach ( $vals as $answer_str => $answer_count ) {
				if ( '' !== $answer_str && qsm_find_key_from_array( $answer_str, $ser_answer_arry_change ) ) {
					$percentage = number_format( $answer_count / $total_result * 100, 2 );
					$answer_str = qsm_answers_type_evaluated( $answer_str, $question_settings );
					$str       .= $answer_str . ' : ' . $percentage . '%<br/>';
					$str       .= '<progress value="' . $percentage . '" max="100">' . $percentage . ' %</progress><br/>';
				}
			}
		}
		$content = str_replace( '%POLL_RESULTS_' . $question_id . '%', $str, $content );
		if ( $content === $content_before ) {
			// Nothing was replaced (unclosed or unknown variable): stop instead of looping forever.
			break;
		}
	}
	return $content;
}
/**
 * Show Answer type evaluated
 *
 * @param string $answer
 * @param array  $question_settings
 */
function qsm_answers_type_evaluated( $answer, $question_settings ) {
	if ( 'rich' === $question_settings['answerEditor'] ) {
		$answer = wp_kses_post( htmlspecialchars_decode( $answer ) );
	} elseif ( 'image' === $question_settings['answerEditor'] ) {
		$answer = '<span class="qmn_image_option" ><img src="' . esc_url( htmlspecialchars_decode( $answer, ENT_QUOTES ) ) . '"/></span>';
	}
	return $answer;
}
function mlw_qmn_get_string_between( $string, $start, $end ) {
	$string = ' ' . $string;
	$ini    = strpos( $string, $start );
	if ( 0 == $ini ) {
		return '';
	}

	$ini += strlen( $start );
	$end_pos = strpos( $string, $end, $ini );
	if ( false === $end_pos ) {
		return '';
	}
	return substr( $string, $ini, $end_pos - $ini );
}

function qsm_find_key_from_array( $search_value, $array ) {
	if ( $array ) {
		$search_value = htmlspecialchars_decode( $search_value, ENT_QUOTES );
		foreach ( $array as $key => $value ) {
			if ( isset( $value[0] ) && $value[0] == $search_value ) {
				return true;
			}
		}
	}
	return false;
}

if ( ! function_exists( 'qsm_fill_blank_prepare_for_matching' ) ) {
	function qsm_fill_blank_prepare_for_matching( $value, $case_sensitive = 0 ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$decoded   = html_entity_decode( $value, ENT_QUOTES, get_bloginfo( 'charset' ) );
		$sanitized = trim( sanitize_text_field( $decoded ) );
		if ( '' === $sanitized ) {
			return '';
		}
		return ( 1 === intval( $case_sensitive ) ) ? $sanitized : mb_strtoupper( $sanitized );
	}
}
 
if ( ! function_exists( 'qsm_fill_blank_get_possible_answers' ) ) {
	function qsm_fill_blank_get_possible_answers( $correct_answer ) {
		if ( ! is_string( $correct_answer ) || '' === trim( $correct_answer ) ) {
			return array();
		}
		$decoded       = html_entity_decode( $correct_answer, ENT_QUOTES, get_bloginfo( 'charset' ) );
		$raw_answers   = explode( ',', $decoded );
		$clean_answers = array();
		foreach ( $raw_answers as $raw_answer ) {
			$sanitized = trim( sanitize_text_field( $raw_answer ) );
			if ( '' !== $sanitized ) {
				$clean_answers[] = $sanitized;
			}
		}
		return $clean_answers;
	}
}

if ( ! function_exists( 'qsm_fill_blank_is_correct_response' ) ) {
	function qsm_fill_blank_is_correct_response( $user_answer, $correct_answer, $case_sensitive = 0 ) {
		$possible_answers = qsm_fill_blank_get_possible_answers( $correct_answer );
		if ( empty( $possible_answers ) ) {
			return false;
		}
		$prepared_user_answer = qsm_fill_blank_prepare_for_matching( $user_answer, $case_sensitive );
		if ( '' === $prepared_user_answer ) {
			return false;
		}
		foreach ( $possible_answers as $possible_answer ) {
			if ( $prepared_user_answer === qsm_fill_blank_prepare_for_matching( $possible_answer, $case_sensitive ) ) {
				return true;
			}
		}
		return false;
	}
}

/**
 * Builds the escaped value of an inline onclick that calls qmnSocialShare().
 *
 * Each argument is decoded to plain text and encoded as a JSON string
 * literal, and the whole call is then HTML-escaped for the attribute (with
 * double encoding forced), so the values are always passed as data.
 * "%", "[" and "]" are written as JavaScript unicode escapes so template
 * variables and shortcodes expanded later on the page cannot change the
 * finished attribute. Only the %FB_RESULT_ID% token is kept as is.
 *
 * @since 11.3.6
 * @param array $args Arguments for qmnSocialShare(), in order.
 * @return string Value safe to print inside a double-quoted onclick attribute.
 */
function qsm_social_share_onclick( $args ) {
	$params = array();
	foreach ( $args as $arg ) {
		$encoded  = wp_json_encode( html_entity_decode( (string) $arg, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( false === $encoded ) {
			$encoded = '""';
		}
		$encoded  = str_replace( array( '%', '[', ']' ), array( '\u0025', '\u005b', '\u005d' ), $encoded );
		$params[] = str_replace( '\u0025FB_RESULT_ID\u0025', '%FB_RESULT_ID%', $encoded );
	}
	return htmlspecialchars( 'qmnSocialShare(' . implode( ', ', $params ) . ');', ENT_QUOTES, 'UTF-8', true );
}

/**
 * Adds Social sharing links
 */
function mlw_qmn_variable_social_share( $content, $mlw_quiz_array ) {
	global $wpdb, $mlwQuizMasterNext;
	$page_link = qsm_get_post_id_from_quiz_id( $mlw_quiz_array['quiz_id'] );

	if ( false !== strpos( $content, '%FACEBOOK_SHARE%' ) ) {
		$settings        = (array) get_option( 'qmn-settings' );
		$facebook_app_id = '594986844960937';
		if ( isset( $settings['facebook_app_id'] ) ) {
			$facebook_app_id = $settings['facebook_app_id'];
		}
		$url            = qsm_get_post_id_from_quiz_id( $mlw_quiz_array['quiz_id'] );
		$page_link      = $url . '?result_id=' . '%FB_RESULT_ID%';
		$sharing        = $mlwQuizMasterNext->pluginHelper->get_section_setting( 'quiz_text', 'facebook_sharing_text', '%QUIZ_NAME%' );
		$sharing        = $mlwQuizMasterNext->pluginHelper->qsm_language_support( $sharing, "quiz_facebook_sharing_text-{$mlw_quiz_array['quiz_id']}" );
		$sharing        = apply_filters( 'mlw_qmn_template_variable_results_page', $sharing, $mlw_quiz_array );
		$fb_image       = plugins_url( '', __DIR__ ) . '/assets/facebook.png';
		$social_display = "<a class=\"mlw_qmn_quiz_link\" onclick=\"" . qsm_social_share_onclick( array( 'facebook', $sharing, $mlw_quiz_array['quiz_name'], $facebook_app_id, $page_link ) ) . "\"><img src='" . $fb_image . "' alt='" . __( 'Facebbok Share', 'quiz-master-next' ) . "' /></a>";
		$content        = str_replace( '%FACEBOOK_SHARE%', $social_display, $content );
	}
	if ( false !== strpos( $content, '%TWITTER_SHARE%' ) ) {
		$tw_image       = plugins_url( '', __DIR__ ) . '/assets/twitter.png';
		$sharing        = $mlwQuizMasterNext->pluginHelper->get_section_setting( 'quiz_text', 'twitter_sharing_text', '%QUIZ_NAME%' );
		$sharing        = $mlwQuizMasterNext->pluginHelper->qsm_language_support( $sharing, "quiz_twitter_sharing_text-{$mlw_quiz_array['quiz_id']}" );
		$sharing        = apply_filters( 'mlw_qmn_template_variable_results_page', $sharing, $mlw_quiz_array );
		$social_display = "<a class=\"mlw_qmn_quiz_link\" onclick=\"" . qsm_social_share_onclick( array( 'twitter', $sharing, $mlw_quiz_array['quiz_name'] ) ) . "\"><img src='" . $tw_image . "' alt='" . __( 'Twitter Share', 'quiz-master-next' ) . "' /></a>";
		$content        = str_replace( '%TWITTER_SHARE%', $social_display, $content );
	}
	if ( false !== strpos( $content, '%LINKEDIN_SHARE%' ) ) {
		$ln_image       = plugins_url( '', __DIR__ ) . '/assets/linkedin.png';
		$sharing        = $mlwQuizMasterNext->pluginHelper->get_section_setting( 'quiz_text', 'linkedin_sharing_text', '%QUIZ_NAME%' );
		$sharing        = $mlwQuizMasterNext->pluginHelper->qsm_language_support( $sharing, "quiz_linkedin_sharing_text-{$mlw_quiz_array['quiz_id']}" );
		$sharing        = apply_filters( 'mlw_qmn_template_variable_results_page', $sharing, $mlw_quiz_array );
		$social_display = "<a class=\"mlw_qmn_quiz_link\" onclick=\"" . qsm_social_share_onclick( array( 'linkedin', $sharing, $mlw_quiz_array['quiz_name'], '', $page_link ) ) . "\"><img src='" . $ln_image . "' alt='" . __( 'Linkedin Share', 'quiz-master-next' ) . "' /></a>";
		$content        = str_replace( '%LINKEDIN_SHARE%', $social_display, $content );
	}
	return $content;
}

/**
 * Adds result id using the %RESULT_ID% variable
 */
function qsm_variable_result_id( $content, $mlw_quiz_array ) {
	while ( false !== strpos( $content, '%RESULT_ID%' ) ) {
		global $wpdb;
		$get_last_id = $wpdb->get_row( "SELECT result_id FROM {$wpdb->prefix}mlw_results ORDER BY result_id DESC", ARRAY_A );
		$content     = str_replace( '%RESULT_ID%', $get_last_id['result_id'], $content );
	}
	return $content;
}

function mlw_qmn_variable_point_score( $content, $mlw_quiz_array ) {
	global $mlwQuizMasterNext;
	$score_roundoff = $mlwQuizMasterNext->pluginHelper->get_section_setting('quiz_options', 'score_roundoff' );
	if ( $score_roundoff && isset( $mlw_quiz_array['total_points'] ) ) {
		$mlw_quiz_array['total_points'] = round( $mlw_quiz_array['total_points'] );
	} elseif ( isset( $mlw_quiz_array['total_points'] ) ) {
		$mlw_quiz_array['total_points'] = round( $mlw_quiz_array['total_points'], 2 );
	}
	$content = str_replace( '%POINT_SCORE%', ( isset( $mlw_quiz_array['total_points'] ) ? $mlw_quiz_array['total_points'] : '' ), $content );
	return $content;
}

function mlw_qmn_variable_average_point( $content, $mlw_quiz_array ) {
	$question_total = 0;
	if ( isset( $mlw_quiz_array['question_answers_array'] ) ) {
		foreach ( $mlw_quiz_array['question_answers_array'] as $single_question ) {
			if ( '11' !== $single_question['question_type'] ) {
				++$question_total;
			}
		}
	}
	if ( isset( $mlw_quiz_array['total_questions'] ) && 0 != $mlw_quiz_array['total_questions'] && 0 != $question_total ) {
		if ( qsm_is_allow_score_roundoff() ) {
			$mlw_average_points = round( $mlw_quiz_array['total_points'] / $question_total );
		} else {
			$mlw_average_points = round( $mlw_quiz_array['total_points'] / $question_total, 2 );
		}
	} else {
		$mlw_average_points = 0;
	}
	$content = str_replace( '%AVERAGE_POINT%', $mlw_average_points, $content );
	return $content;
}

function mlw_qmn_variable_amount_correct( $content, $mlw_quiz_array ) {
	$content = str_replace( '%AMOUNT_CORRECT%', ( isset( $mlw_quiz_array['total_correct'] ) ? $mlw_quiz_array['total_correct'] : '' ), $content );
	return $content;
}

/**
 * Return total incorrect amount
 *
 * @since  7.0.3
 * @param  string $content
 * @param  array  $mlw_quiz_array
 * @return string
 */
function mlw_qmn_variable_amount_incorrect( $content, $mlw_quiz_array ) {
	if ( false !== strpos( $content, '%AMOUNT_INCORRECT%' ) ) {
		$total_attempted_question = $mlw_quiz_array['total_attempted_questions'];
		$total_correct            = $mlw_quiz_array['total_correct'];
		$total_incorrect          = $total_attempted_question - $total_correct;
		$content                  = str_replace( '%AMOUNT_INCORRECT%', max( $total_incorrect, 0 ), $content );
	}
	return $content;
}

function mlw_qmn_variable_total_questions( $content, $mlw_quiz_array ) {
	global $wp_current_filter;
	if ( is_array( $wp_current_filter ) && ! empty( $wp_current_filter ) && in_array( 'mlw_qmn_template_variable_quiz_page', $wp_current_filter, true ) ) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'mlw_quizzes';
		$quiz_data = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_name WHERE quiz_id=%d", $mlw_quiz_array['quiz_id'] ) );
		$quiz_settings = maybe_unserialize($quiz_data->quiz_settings);
		$quiz_questions = ! empty( $quiz_settings['pages'] ) ? maybe_unserialize( $quiz_settings['pages'] ) : array();
		$total_questions = 0;
		if ( ! empty( $quiz_questions ) && isset( $quiz_questions[0] ) ) {
			foreach ( $quiz_questions as $sub_questions ) {
				if ( is_array( $sub_questions ) ) {
					$total_questions += count( $sub_questions );
				}
			}
		}
		$content = str_replace( '%TOTAL_QUESTIONS%', $total_questions, $content );
		return $content;
	}
	$content = str_replace( '%TOTAL_QUESTIONS%', ( isset( $mlw_quiz_array['total_questions'] ) ? $mlw_quiz_array['total_questions'] : '' ), $content );
	return $content;
}

function mlw_qmn_variable_correct_score( $content, $mlw_quiz_array ) {
	$correct_score = isset( $mlw_quiz_array['total_score'] ) ? $mlw_quiz_array['total_score'] : 0;
	$correct_score = qsm_is_allow_score_roundoff() ? round( $correct_score ) : round( $correct_score, 2 );
	$content = str_replace( '%CORRECT_SCORE%', $correct_score, $content );
	return $content;
}

function mlw_qmn_variable_quiz_name( $content, $mlw_quiz_array ) {
	// The quiz name is user-editable (Contributor+) and is inserted after the template text was kses-filtered,
	// so escape it for the HTML context it lands in. esc_html() does not double-encode names stored HTML-encoded.
	$quiz_name = isset( $mlw_quiz_array['quiz_name'] ) ? esc_html( $mlw_quiz_array['quiz_name'] ) : '';
	$content   = str_replace( '%QUIZ_NAME%', $quiz_name, $content );
	return $content;
}

function mlw_qmn_variable_quiz_links( $content, $mlw_quiz_array ) {
	global $wpdb;
	$quiz_link = qsm_get_post_id_from_quiz_id( $mlw_quiz_array['quiz_id'] );
	if ( false !== strpos( $content, '%QUIZ_LINK%' ) ) {
		$content = str_replace( '%QUIZ_LINK%', $quiz_link, $content );
	}
	if ( false !== strpos( $content, '<qsmvariabletag>QUIZ_LINK</qsmvariabletag>' ) ) {
		$content = str_replace( '<qsmvariabletag>QUIZ_LINK</qsmvariabletag>', $quiz_link, $content );
	}
	if ( false !== strpos( $content, '%RESULT_LINK%' ) ) {
		$result_link = $quiz_link;
		if ( isset( $mlw_quiz_array['result_id'] ) ) {
			$unique_id   = $wpdb->get_var( $wpdb->prepare( "SELECT unique_id FROM {$wpdb->prefix}mlw_results WHERE quiz_id=%d AND result_id=%d", $mlw_quiz_array['quiz_id'], $mlw_quiz_array['result_id'] ) );
			$result_link = add_query_arg( 'result_id', $unique_id, $quiz_link );
		}
		$content = str_replace( '%RESULT_LINK%', $result_link, $content );
	}
	return $content;
}

/**
 * Fetches the current quiz taker's most recent, non-deleted result for a quiz.
 *
 * Uses the same identity logic as the attempts-limit check: match by user id when
 * logged in, otherwise fall back to the IP address recorded on the submission.
 *
 * @since 10.2.1
 * @param int    $quiz_id The quiz id.
 * @param string $user_ip The visitor IP (used only for guests).
 * @return object|null Row exposing result_id and unique_id, or null when none is found.
 */
function qsm_get_last_result_for_current_user( $quiz_id, $user_ip = '' ) {
	global $wpdb;
	$quiz_id = intval( $quiz_id );
	if ( ! $quiz_id ) {
		return null;
	}
	if ( is_user_logged_in() ) {
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT result_id, unique_id FROM {$wpdb->prefix}mlw_results WHERE user = %d AND deleted = 0 AND quiz_id = %d ORDER BY result_id DESC LIMIT 1",
				get_current_user_id(),
				$quiz_id
			)
		);
	}
	if ( '' === $user_ip ) {
		return null;
	}
	return $wpdb->get_row(
		$wpdb->prepare(
			"SELECT result_id, unique_id FROM {$wpdb->prefix}mlw_results WHERE user_ip = %s AND deleted = 0 AND quiz_id = %d ORDER BY result_id DESC LIMIT 1",
			$user_ip,
			$quiz_id
		)
	);
}

/**
 * Replaces %LAST_RESULT% with the taker's last submitted results page.
 *
 * Lets a taker who has used up their attempts keep viewing their most recent
 * result inline instead of only seeing the "limited attempts" message. We render
 * the results-page template whose conditions match the stored result; when no
 * template matches (or the quiz has none), we fall back to the full [qsm_result]
 * view. The result was matched to the current user/IP, so in that fallback we
 * temporarily allow it to be viewed regardless of the global result-link
 * visibility setting.
 *
 * @since 10.2.1
 * @param string       $content        The text being processed.
 * @param array|object $mlw_quiz_array The quiz variable data (expects quiz_id, user_ip).
 * @return string The content with %LAST_RESULT% replaced.
 */
function qsm_variable_last_result( $content, $mlw_quiz_array ) {
	if ( false === strpos( $content, '%LAST_RESULT%' ) ) {
		return $content;
	}
	if ( is_object( $mlw_quiz_array ) ) {
		$quiz_id = $mlw_quiz_array->quiz_id;
	} else {
		$quiz_id = isset( $mlw_quiz_array['quiz_id'] ) ? $mlw_quiz_array['quiz_id'] : 0;
	}
	$user_ip = ( is_array( $mlw_quiz_array ) && isset( $mlw_quiz_array['user_ip'] ) ) ? $mlw_quiz_array['user_ip'] : '';
	$last    = qsm_get_last_result_for_current_user( $quiz_id, $user_ip );
	$display = '';
	if ( $last && ! empty( $last->result_id ) ) {
		$result_id = intval( $last->result_id );

		// Prefer the results-page template whose conditions match this stored result.
		$response_data = class_exists( 'QMNQuizManager' ) ? QMNQuizManager::build_response_data_from_result( $result_id ) : false;
		$matched       = ( $response_data && class_exists( 'QSM_Results_Pages' ) ) ? QSM_Results_Pages::get_matched_page( $response_data ) : false;

		if ( $matched ) {
			$pages   = QSM_Results_Pages::generate_pages( $response_data );
			$display = is_array( $pages ) && isset( $pages['display'] ) ? $pages['display'] : '';
		} else {
			// No matching results template (or none configured): fall back to the full result view.
			add_filter( 'qsm_can_view_result', '__return_true', 999 );
			$display = do_shortcode( '[qsm_result id="' . $result_id . '"]' );
			remove_filter( 'qsm_can_view_result', '__return_true', 999 );
		}
	}
	// Handle the wpautop-wrapped token first so the results markup isn't nested inside a <p>.
	return str_replace( array( '<p>%LAST_RESULT%</p>', '%LAST_RESULT%' ), $display, $content );
}

function mlw_qmn_variable_user_name( $content, $mlw_quiz_array ) {
	$user_name = '';
	if ( isset( $mlw_quiz_array['user_name'] ) ) {
		$user_name = qsm_escape_submitted_answer( $mlw_quiz_array['user_name'] );
	}
	$content = str_replace( '%USER_NAME%', $user_name, $content );
	return $content;
}

function mlw_qmn_variable_current_user( $content, $mlw_quiz_array ) {
	$current_user = wp_get_current_user();
	// display_name is user-editable profile data and WordPress keeps square brackets on save.
	// The quiz page runs do_shortcode() after this, so neutralise brackets to stop a user
	// from embedding e.g. [qsm_result id=1] in their own display name.
	$content      = str_replace( '%USER_NAME%', qsm_neutralize_shortcode_brackets( $current_user->display_name ), $content );
	return $content;
}
/**
 * Returns full name of user
 *
 * @since  7.1.11
 * @param  string $content
 * @param  array  $mlw_quiz_array
 * @return string
 */
function mlw_qmn_variable_user_full_name( $content, $mlw_quiz_array ) {
	if ( false !== strpos( $content, '%FULL_NAME%' ) ) {
		$full_name       = '';
		$user_id         = isset( $mlw_quiz_array['user_id'] ) ? $mlw_quiz_array['user_id'] : 0;
		$current_user_id = get_current_user_id();
		if ( is_admin() && $user_id != $current_user_id ) {
			$current_user_id = $user_id;
		}

		$user = get_user_by( 'ID', $current_user_id );
		if ( $user ) {
			$firstname   = get_user_meta( $user->ID, 'first_name', true );
			$lastname    = get_user_meta( $user->ID, 'last_name', true );
			if ( ! empty( $firstname ) && ! empty( $lastname ) ) {
				$full_name = $firstname . ' ' . $lastname;
			} else {
				$full_name = $user->display_name;
			}
		}

		// first_name/last_name/display_name are user-editable profile data and WordPress keeps
		// square brackets on save. The results page runs do_shortcode() after this, so neutralise
		// brackets to stop a user from embedding e.g. [qsm_result id=1] in their own name.
		$content = str_replace( '%FULL_NAME%', qsm_neutralize_shortcode_brackets( $full_name ), $content );
	}
	return $content;
}

function mlw_qmn_variable_user_business( $content, $mlw_quiz_array ) {
	$user_business = isset( $mlw_quiz_array['user_business'] ) ? qsm_escape_submitted_answer( $mlw_quiz_array['user_business'] ) : '';
	$content = str_replace( '%USER_BUSINESS%', $user_business, $content );
	return $content;
}

function mlw_qmn_variable_user_phone( $content, $mlw_quiz_array ) {
	$user_phone = isset( $mlw_quiz_array['user_phone'] ) ? qsm_escape_submitted_answer( $mlw_quiz_array['user_phone'] ) : '';
	$content = str_replace( '%USER_PHONE%', $user_phone, $content );
	return $content;
}

function mlw_qmn_variable_user_email( $content, $mlw_quiz_array ) {
	// Escape like the other contact values so a submitted "%" cannot form a template variable.
	$user_email = isset( $mlw_quiz_array['user_email'] ) ? qsm_escape_submitted_answer( $mlw_quiz_array['user_email'] ) : '';
	$content = str_replace( '%USER_EMAIL%', $user_email, $content );
	return $content;
}

/**
 * Returns user value for supplied contact field
 *
 * @since  5.0.0
 * @return string The HTML for the content
 */
function qsm_contact_field_variable( $content, $results_array ) {
	preg_match_all( '~%CONTACT_(.*?)%~i', $content, $matches );
	for ( $i = 0; $i < count( $matches[0] ); $i++ ) {
		$contact_key = $matches[1][ $i ];
		if ( is_numeric( $contact_key ) && intval( $contact_key ) > 0 ) {
			$contact_index = intval( $contact_key ) - 1;

			if ( isset( $results_array['contact'][ $contact_index ]['value'] ) ) {
				$contact_value = qsm_escape_submitted_answer( $results_array['contact'][ $contact_index ]['value'] );
				$content = str_replace( '%CONTACT_' . $contact_key . '%', $contact_value, $content );
			} else {
				$content = str_replace( '%CONTACT_' . $contact_key . '%', '', $content );
			}
		} else {
			$content = str_replace( '%CONTACT_' . $contact_key . '%', '', $content );
		}
	}
	return $content;
}

/**
 * Returns user values for all contact fields
 *
 * @since  5.0.0
 * @return string The HTML for the content
 */
function qsm_all_contact_fields_variable( $content, $results ) {
	global $mlwQuizMasterNext;
	$contact_form      = $mlwQuizMasterNext->pluginHelper->get_quiz_setting( 'contact_form' );

	$return = '';
	if ( isset( $results['contact'] ) && ( is_array( $results['contact'] ) || is_object( $results['contact'] ) ) ) {
		foreach ( $results['contact'] as $results_contact ) {
			if ( isset( $results_contact['label'] ) && isset( $results_contact['type'] ) && isset( $results_contact['value'] ) ) {
				$options = qsm_get_options_of_contact_fields($contact_form, $results_contact['label'], $results_contact['type'] );
				$isRadioOrSelect = in_array($results_contact['type'], array( 'radio', 'select' ), true);
				$hasOptions = ! empty($options) ? trim($options) : "";

				if ( ($isRadioOrSelect && $hasOptions) || ! $isRadioOrSelect ) {
					$return .= $results_contact['label'] . ': ' . qsm_escape_submitted_answer( $results_contact['value'] ) . '<br>';
				}
			}
		}
	}
	$content = str_replace( '%CONTACT_ALL%', $return, $content );
	return $content;
}
function qsm_get_options_of_contact_fields( $data, $label, $type ) {
	if ( is_array( $data ) ) {
		foreach ( $data as $item ) {
			if ( $item['label'] === $label && $item['type'] === $type ) {
				return isset( $item['options'] ) ? $item['options'] : array();
			}
	  	}
	}
	return null; // Option not found
}
/**
 * Converts the %QUESTIONS_ANSWERS% into the template
 *
 * @param string $content        The content to be checked for the template
 * @param array  $mlw_quiz_array The array for the response data
 */
function mlw_qmn_variable_question_answers( $content, $mlw_quiz_array ) {
	global $mlwQuizMasterNext, $qmn_total_questions;
	$quiz_id = is_object( $mlw_quiz_array ) ? $mlw_quiz_array->quiz_id : $mlw_quiz_array['quiz_id'];
	$mlwQuizMasterNext->pluginHelper->prepare_quiz( $quiz_id );
	$logic_rules      = $mlwQuizMasterNext->pluginHelper->get_quiz_setting( 'logic_rules' );
	$logic_rules      = qmn_sanitize_input_data( $logic_rules );
	$hidden_questions = isset( $mlw_quiz_array['hidden_questions'] ) ? $mlw_quiz_array['hidden_questions'] : array();
	if ( empty( $hidden_questions ) ) {
		$hidden_questions = isset( $mlw_quiz_array['results']['hidden_questions'] ) ? $mlw_quiz_array['results']['hidden_questions'] : array();
	}
	// Checks if the variable is present in the content.
	while ( strpos( $content, '%QUESTIONS_ANSWERS%' ) !== false || strpos( $content, '%QUESTIONS_ANSWERS_EMAIL%' ) !== false ) {
		global $wpdb;
		$display = '';
		if ( strpos( $content, '%QUESTIONS_ANSWERS_EMAIL%' ) !== false ) {
			$qmn_question_answer_template = $mlwQuizMasterNext->pluginHelper->get_section_setting( 'quiz_text', 'question_answer_email_template', '%QUESTION%<br/>Answer Provided: %USER_ANSWER%<br/>Correct Answer: %CORRECT_ANSWER%<br/>Comments Entered: %USER_COMMENTS%' );
			if ( isset( $mlw_quiz_array['quiz_settings'] ) && ! empty( $mlw_quiz_array['quiz_settings'] ) ) {
				$quiz_text_settings           = isset( $mlw_quiz_array['quiz_settings']['quiz_text'] ) ? qmn_sanitize_input_data( $mlw_quiz_array['quiz_settings']['quiz_text'], true ) : array();
				$qmn_question_answer_template = isset( $quiz_text_settings['question_answer_email_template'] ) ? apply_filters( 'qsm_section_setting_text', $quiz_text_settings['question_answer_email_template'] ) : $qmn_question_answer_template;
			}
			$qmn_question_answer_template = $mlwQuizMasterNext->pluginHelper->qsm_language_support( $qmn_question_answer_template, "quiz_question_answer_email_template-{$quiz_id}" );
		} else {
			$qmn_question_answer_template = $mlwQuizMasterNext->pluginHelper->get_section_setting( 'quiz_text', 'question_answer_template', '%QUESTION%<br/>%USER_ANSWERS_DEFAULT%' );
			if ( isset( $mlw_quiz_array['quiz_settings'] ) && ! empty( $mlw_quiz_array['quiz_settings'] ) ) {
				$quiz_text_settings           = isset( $mlw_quiz_array['quiz_settings']['quiz_text'] ) ? qmn_sanitize_input_data( $mlw_quiz_array['quiz_settings']['quiz_text'], true ) : array();
				$qmn_question_answer_template = isset( $quiz_text_settings['question_answer_template'] ) ? apply_filters( 'qsm_section_setting_text', $quiz_text_settings['question_answer_template'] ) : $qmn_question_answer_template;
			}
			$qmn_question_answer_template = $mlwQuizMasterNext->pluginHelper->qsm_language_support( $qmn_question_answer_template, "quiz_question_answer_template-{$quiz_id}" );
		}
		$questions     = QSM_Questions::load_questions_by_pages( $mlw_quiz_array['quiz_id'] );
		$qmn_questions = array();
		foreach ( $questions as $question ) {
			$qmn_questions[ $question['question_id'] ] = $question['question_answer_info'];
		}

		// Cycles through each answer in the responses.
		$total_question_cnt = count( $mlw_quiz_array['question_answers_array'] );
		$qsm_question_cnt   = 1;
		$qmn_total_questions = 0;
		foreach ( $mlw_quiz_array['question_answers_array'] as $answer ) {
			if ( ! empty( $hidden_questions ) && is_array( $hidden_questions ) && in_array( $answer['id'], $hidden_questions, true ) ) {
				continue;
			}
			$question_display = '';
			$display .= qsm_questions_answers_shortcode_to_text( $mlw_quiz_array, $qmn_question_answer_template, $questions, $qmn_questions, $answer, $qsm_question_cnt, $total_question_cnt );
			$question_display = apply_filters( 'qsm_result_page_data_template', $question_display, $questions, $qmn_questions, $answer, $qsm_question_cnt, $total_question_cnt );
			$display .= $question_display;
			++$qsm_question_cnt;
		}
		$display = "<div class='qsm_questions_answers_section'>{$display}</div>";
		$content = str_replace( '%QUESTIONS_ANSWERS%', $display, $content );
		$content = str_replace( '%QUESTIONS_ANSWERS_EMAIL%', $display, $content );
	}
	return $content;
}

function mlw_qmn_variable_comments( $content, $mlw_quiz_array ) {
	$content = str_replace( '%COMMENT_SECTION%', ( isset( $mlw_quiz_array['comments'] ) ? qsm_escape_submitted_answer( $mlw_quiz_array['comments'] ) : '' ), $content );
	return $content;
}

function mlw_qmn_variable_timer( $content, $mlw_quiz_array ) {
	$content = str_replace( '%TIMER%', ( isset( $mlw_quiz_array['timer'] ) ? $mlw_quiz_array['timer'] : '' ), $content );
	return $content;
}

function mlw_qmn_variable_timer_minutes( $content, $mlw_quiz_array ) {
	$mlw_minutes = ( isset( $mlw_quiz_array['timer'] ) ? floor( $mlw_quiz_array['timer'] / 60 ) : '' );
	$content     = str_replace( '%TIMER_MINUTES%', $mlw_minutes, $content );
	return $content;
}

function mlw_qmn_variable_timer_seconds( $content, $mlw_quiz_array ) {
	$mlw_minutes = ( isset( $mlw_quiz_array['timer'] ) ? (int) ( $mlw_quiz_array['timer'] % 60 ) : '' );
	$content     = str_replace( '%TIMER_SECONDS%', $mlw_minutes, $content );
	return $content;
}

/**
 * Replaces the variable %CURRENT_DATE% and displays the current date
 *
 * @param  string $content The contents of the results page
 * @param  array  $results The array of all the results from user taking the quiz
 * @return string Returns the contents for the results page
 */
function mlw_qmn_variable_date( $content, $results ) {
	$date    = date_i18n( get_option( 'date_format' ), current_time( 'h:i:s A m/d/Y' ) );
	$content = str_replace( '%CURRENT_DATE%', $date, $content );
	return $content;
}

/**
 * Replaces the variable %FINISHED_TAKEN% and displays the current date
 *
 * @param  string $content The contents of the results page
 * @param  array  $results The array of all the results from user taking the quiz
 * @return string Returns the contents for the results page
 */
function mlw_qmn_variable_finished_time( $content, $mlw_quiz_array ) {
	$date = isset( $mlw_quiz_array['time_taken'] ) ? date_i18n( get_option( 'time_format' ), $mlw_quiz_array['time_taken'] ) : '';
	$content = str_replace( '%TIME_FINISHED%', $date, $content );
	return $content;
}

/**
 * Replaces the variable %DATE_TAKEN% and returns the date the user submitted his or her responses
 *
 * @param  string $content The contents of the results page
 * @param  array  $results The array of all the results from user taking the quiz
 * @return string Returns the contents for the results page
 */
function mlw_qmn_variable_date_taken( $content, $mlw_quiz_array ) {
	global $mlwQuizMasterNext;

	$date                = '';
	$quiz_options        = $mlwQuizMasterNext->quiz_settings->get_quiz_options();
	$qsm_quiz_settings   = maybe_unserialize( $quiz_options->quiz_settings );
	$qsm_quiz_options    = maybe_unserialize( $qsm_quiz_settings['quiz_options'] );
	$qsm_global_settings = get_option( 'qsm-quiz-settings' );

	// check if preferred date format is set at quiz level or plugin level. Default to WP date format otherwise
	if ( isset( $qsm_quiz_options['preferred_date_format'] ) ) {
		$preferred_date_format = $qsm_quiz_options['preferred_date_format'];
	} elseif ( isset( $qsm_global_settings['preferred_date_format'] ) ) {
		$preferred_date_format = isset( $qsm_global_settings['preferred_date_format'] );
	} else {
		$preferred_date_format = get_option( 'date_format' );
	}
	// filter date format
	if ( isset( $mlw_quiz_array['time_taken'] ) ) {
		$date = date_i18n( $preferred_date_format, strtotime( $mlw_quiz_array['time_taken'] ) );
	}
	$content = str_replace( '%DATE_TAKEN%', $date, $content );

	return $content;
}

/*
 *    Replaces variable %CATEGORY_POINTS% with the points for that category
 *
 * Filter function that replaces variable %CATEGORY_POINTS% with the points from the category inside the variable tags. i.e. %CATEGORY_POINTS%category 1%/CATEGORY_POINTS%
 *
 * @since 4.0.0
 * @param string $content The contents of the results page
 * @param array $mlw_quiz_array The array of all the results from user taking the quiz
 * @return string Returns the contents for the results page
 */
function qmn_variable_category_points( $content, $mlw_quiz_array ) {
	$return_points = 0;
	while ( false !== strpos( $content, '%CATEGORY_POINTS_' ) ) {
		$content_before = $content;
		$total_questions = 0;
		$return_points   = 0;
		$category_name   = mlw_qmn_get_string_between( $content, '%CATEGORY_POINTS_', '%' );
		foreach ( $mlw_quiz_array['question_answers_array'] as $answer ) {
			if ( is_array( $answer['multicategories'] ) ) {
				foreach ( $answer['multicategories'] as $category ) {
					$category_name_object = get_term_by( 'id', $category, 'qsm_category' );
					if ( $category_name_object->name == $category_name && '11' !== $answer['question_type'] ) {
						$total_questions += 1;
						$return_points   += $answer['points'];
					}
				}
			}
		}
		if ( 0 != $total_questions ) {
			$return_points = strval( $return_points );
		} else {
			$return_points = 0;
		}
		$return_points = apply_filters( 'qsm_category_points', $return_points, $category_name, $mlw_quiz_array );
		$return_points = qsm_is_allow_score_roundoff() ? round( $return_points ) : round( $return_points, 2 );
		$content       = str_replace( '%CATEGORY_POINTS_' . $category_name . '%', $return_points, $content );
		if ( $content === $content_before ) {
			// Nothing was replaced (unclosed or unknown variable): stop instead of looping forever.
			break;
		}
	}
	return $content;
}

/*
 *    Replaces variable %CATEGORY_POINTS% with the average points for that category
 *
 * Filter function that replaces variable %CATEGORY_POINTS% with the average points from the category inside the variable tags. i.e. %CATEGORY_POINTS%category 1%/CATEGORY_POINTS%
 *
 * @since 4.0.0
 * @param string $content The contents of the results page
 * @param array $mlw_quiz_array The array of all the results from user taking the quiz
 * @return string Returns the contents for the results page
 */
function qmn_variable_average_category_points( $content, $mlw_quiz_array ) {
	$return_points = 0;
	while ( false !== strpos( $content, '%AVERAGE_CATEGORY_POINTS_' ) ) {
		$content_before = $content;
		$return_points   = 0;
		$total_questions = 0;
		$category_name   = mlw_qmn_get_string_between( $content, '%AVERAGE_CATEGORY_POINTS_', '%' );
		foreach ( $mlw_quiz_array['question_answers_array'] as $answer ) {
			if ( is_array( $answer['multicategories'] ) ) {
				foreach ( $answer['multicategories'] as $category ) {
					$category_name_object      = get_term_by( 'id', $category, 'qsm_category' );
					$category_name_of_question = ( ! empty( $category_name_object->name ) ? $category_name_object->name : '' );
					if ( $category_name_object->name == $category_name && '11' !== $answer['question_type'] ) {
						$total_questions += 1;
						$return_points   += $answer['points'];
					}
				}
			}
		}
		if ( 0 != $total_questions ) {
			if ( qsm_is_allow_score_roundoff() ) {
				$return_points = round( $return_points / $total_questions );
			} else {
				$return_points = round( $return_points / $total_questions, 2 );
			}
		} else {
			$return_points = 0;
		}
		$content = str_replace( '%AVERAGE_CATEGORY_POINTS_' . $category_name . '%', $return_points, $content );
		if ( $content === $content_before ) {
			// Nothing was replaced (unclosed or unknown variable): stop instead of looping forever.
			break;
		}
	}
	return $content;
}

/*
 *    Replaces variable %CATEGORY_SCORE% with the score for that category
 *
 * Filter function that replaces variable %CATEGORY_SCORE% with the score from the category inside the variable tags. i.e. %CATEGORY_SCORE%category 1%/CATEGORY_SCORE%
 *
 * @since 4.0.0
 * @param string $content The contents of the results page
 * @param array $mlw_quiz_array The array of all the results from user taking the quiz
 * @return string Returns the contents for the results page
 */
function qmn_variable_category_score( $content, $mlw_quiz_array ) {
	global $mlwQuizMasterNext;
	$return_score    = 0;
	$total_questions = 0;
	$amount_correct  = 0;

	while ( false !== strpos( $content, '%CATEGORY_SCORE_' ) ) {
		$content_before = $content;
		$return_score    = 0;
		$total_questions = 0;
		$amount_correct  = 0;
		$category_name   = mlw_qmn_get_string_between( $content, '%CATEGORY_SCORE_', '%' );
		$category_data   = $mlwQuizMasterNext->migrationHelper->get_category_data( $category_name );

		foreach ( $mlw_quiz_array['question_answers_array'] as $answer ) {
			if ( $category_data['migrated'] ) {
				if ( is_array( $answer['multicategories'] ) ) {
					foreach ( $answer['multicategories'] as $category ) {
						$category_name_object = get_term_by( 'id', $category, 'qsm_category' );
						if ( $category_name_object->name == $category_name && '11' !== $answer['question_type'] ) {
							$total_questions += 1;
							if ( 'correct' == $answer['correct'] ) {
								$amount_correct += 1;
							}
						}
					}
				}
			} elseif ( $answer['category'] == $category_name ) {
					$total_questions += 1;
					if ( 'correct' == $answer['correct'] ) {
						$amount_correct += 1;
					}
			}
		}

		if ( 0 != $total_questions ) {
			if ( qsm_is_allow_score_roundoff() ) {
				$return_score = round( ( ( $amount_correct / $total_questions ) * 100 ) );
			} else {
				$return_score = round( ( ( $amount_correct / $total_questions ) * 100 ), 2 );
			}
		} else {
			$return_score = 0;
		}

		$content = str_replace( '%CATEGORY_SCORE_' . $category_name . '%', $return_score, $content );
		if ( $content === $content_before ) {
			// Nothing was replaced (unclosed or unknown variable): stop instead of looping forever.
			break;
		}
	}
	return $content;
}

/*
 *    Replaces variable %CATEGORY_AVERAGE_SCORE% with the average score for all categories
 *
 * Filter function that replaces variable %CATEGORY_AVERAGE_SCORE% with the score from all categories.
 *
 * @since 4.0.0
 * @param string $content The contents of the results page
 * @param array $mlw_quiz_array The array of all the results from user taking the quiz
 * @return string Returns the contents for the results page
 */
function qmn_variable_category_average_score( $content, $mlw_quiz_array ) {
	$return_score     = 0;
	$total_categories = 0;
	$total_score      = 0;
	$category_scores  = array();
	while ( strpos( $content, '%CATEGORY_AVERAGE_SCORE%' ) !== false ) {
		foreach ( $mlw_quiz_array['question_answers_array'] as $answer ) {
			if ( ! isset( $category_scores[ $answer['category'] ]['total_questions'] ) ) {
				$category_scores[ $answer['category'] ]['total_questions'] = 0;
			}
			if ( ! isset( $category_scores[ $answer['category'] ]['amount_correct'] ) ) {
				$category_scores[ $answer['category'] ]['amount_correct'] = 0;
			}
			$category_scores[ $answer['category'] ]['total_questions'] += 1;
			if ( 'correct' === $answer['correct'] ) {
				$category_scores[ $answer['category'] ]['amount_correct'] += 1;
			}
		}
		foreach ( $category_scores as $category ) {
			$total_score      += $category['amount_correct'] / $category['total_questions'];
			$total_categories += 1;
		}
		if ( 0 != $total_categories ) {
			if ( qsm_is_allow_score_roundoff() ) {
				$return_score = round( ( ( $total_score / $total_categories ) * 100 ) );
			} else {
				$return_score = round( ( ( $total_score / $total_categories ) * 100 ), 2 );
			}
		} else {
			$return_score = 0;
		}
		$content = str_replace( '%CATEGORY_AVERAGE_SCORE%', $return_score, $content );
	}
	return $content;
}

/*
 *    Replaces variable %CATEGORY_AVERAGE_POINTS% with the average points for all categories
 *
 * Filter function that replaces variable %CATEGORY_AVERAGE_POINTS% with the points from all categories.
 *
 * @since 4.0.0
 * @param string $content The contents of the results page
 * @param array $mlw_quiz_array The array of all the results from user taking the quiz
 * @return string Returns the contents for the results page
 */
function qmn_variable_category_average_points( $content, $mlw_quiz_array ) {
	$return_score     = 0;
	$total_categories = 0;
	$total_points     = 0;
	$category_scores  = array();
	while ( strpos( $content, '%CATEGORY_AVERAGE_POINTS%' ) !== false ) {
		foreach ( $mlw_quiz_array['question_answers_array'] as $answer ) {
			if ( ! isset( $category_scores[ $answer['category'] ]['points'] ) ) {
				$category_scores[ $answer['category'] ]['points'] = 0;
			}
			$category_scores[ $answer['category'] ]['points'] += $answer['points'];
		}
		foreach ( $category_scores as $category ) {
			$total_points     += $category['points'];
			$total_categories += 1;
		}
		$return_score = $total_points / $total_categories;
		$return_score = qsm_is_allow_score_roundoff() ? round( $return_score ) : round( $return_score, 2 );
		$content      = str_replace( '%CATEGORY_AVERAGE_POINTS%', $return_score, $content );
	}
	return $content;
}

add_filter( 'qmn_end_results', 'qsm_end_results_rank', 9999, 3 );
function qsm_end_results_rank( $result_display, $qmn_quiz_options, $qmn_array_for_variables ) {
	while ( strpos( $result_display, '%RANK%' ) !== false ) {
		global $wpdb, $mlwQuizMasterNext;
		$mlw_quiz_id     = $qmn_array_for_variables['quiz_id'];
		$mlw_result_id   = $wpdb->get_var( $wpdb->prepare( "SELECT MAX(result_id) FROM {$wpdb->prefix}mlw_results WHERE quiz_id=%d AND deleted=0", $mlw_quiz_id ) );
		$mlw_result_data = $wpdb->get_results( $wpdb->prepare( "SELECT result_id, correct_score, point_score, quiz_results FROM {$wpdb->prefix}mlw_results WHERE quiz_id=%d AND deleted=0", $mlw_quiz_id ) );
		if ( ! empty( $mlw_result_data ) ) {
			foreach ( $mlw_result_data as $key => $mlw_eaches ) {
				$time_taken            = 0;
				$is_new_format = $mlwQuizMasterNext->pluginHelper->is_new_format_result( $mlw_eaches );
				if ( $is_new_format ) {
					// Load new format result structure
					$mlw_qmn_results_array = $mlwQuizMasterNext->pluginHelper->get_formated_result_data( $mlw_eaches->result_id );
				} else {
					$mlw_qmn_results_array = qmn_sanitize_input_data( $mlw_eaches->quiz_results );
				}
				if ( is_array( $mlw_qmn_results_array ) ) {
					$time_taken = $mlw_qmn_results_array[0];
					if ( isset( $mlw_qmn_results_array['timer_ms'] ) && $mlw_qmn_results_array['timer_ms'] > 0 ) {
						$time_taken = $mlw_qmn_results_array['timer_ms'];
					} else {
						$time_taken = ( $time_taken * 1000 );
					}
				}
				$mlw_result_data[ $key ]->total_time_taken = $time_taken;
			}
			array_multisort( array_column( $mlw_result_data, 'correct_score' ), SORT_DESC, array_column( $mlw_result_data, 'total_time_taken' ), SORT_ASC, $mlw_result_data );
			/**
			 * Find Rank
			 */
			$rank = 0;
			foreach ( $mlw_result_data as $mlw_eaches ) {
				++$rank;
				if ( $mlw_eaches->result_id == $mlw_result_id ) {
					$mlw_rank = $rank;
				}
			}
		}
		$result_display = str_replace( '%RANK%', $mlw_rank, $result_display );
	}
	return $result_display;
}

/**
 * Add iFrame to allowed wp_kses_post tags
 *
 * @since 7.0.0
 *
 * @param array  $tags    Allowed tags, attributes, and/or entities.
 * @param string $context Context to judge allowed tags by. Allowed values are 'post'.
 *
 * @return array
 */
function qsm_custom_wpkses_post_tags( $tags, $context ) {
	if ( 'post' === $context ) {
		$tags['iframe'] = array(
			'src'             => true,
			'height'          => true,
			'width'           => true,
			'frameborder'     => true,
			'allowfullscreen' => true,
		);
		$tags['video']  = array(
			'width'    => true,
			'height'   => true,
			'src'      => true,
			'controls' => true,
			'autoplay' => true,
			'preload'  => true,
		);
		$tags['source'] = array(
			'src'  => true,
			'type' => true,
		);
	}

	return $tags;
}

add_filter( 'wp_kses_allowed_html', 'qsm_custom_wpkses_post_tags', 10, 2 );

/**
 * Function will convert all the QUESIONS_ANSWERS variable into appropriate data
 *
 * @since 7.1.3
 *
 * @param  array  $mlw_quiz_array
 * @param  string $qmn_question_answer_template
 * @param  string $answer
 * @param  int    $qsm_question_cnt
 * @param  int    $total_question_cnt
 * @return string
 */
function qsm_questions_answers_shortcode_to_text( $mlw_quiz_array, $qmn_question_answer_template, $questions, $qmn_questions, $answer, $qsm_question_cnt, $total_question_cnt ) {
	global $mlwQuizMasterNext, $qmn_total_questions;
	$question_types = $mlwQuizMasterNext->pluginHelper->get_question_type_options();
	$quiz_options  = $mlwQuizMasterNext->quiz_settings->get_quiz_options();
	if ( isset($answer['question_type']) && ( ( 0 == $quiz_options->show_optin && 8 == $answer['question_type'] ) || ( 0 == $quiz_options->show_text_html && 6 == $answer['question_type'] ) ) ) {
		return '';
	}
	$questions = apply_filters( 'qsm_questions_answers_shortcode_to_text_question', $questions,$mlw_quiz_array,$answer,$qsm_question_cnt, $total_question_cnt );
	$use_custom_default_template = array();
	foreach ( $question_types as $type ) {
		if ( isset( $type['options']['use_custom_default_template'] ) && $type['options']['use_custom_default_template'] ) {
			$use_custom_default_template[] = $type['slug'];
		}
	}
	$use_custom_user_answer_template = array();
	foreach ( $question_types as $type ) {
		if ( isset( $type['options']['use_custom_user_answer_template'] ) && $type['options']['use_custom_user_answer_template'] ) {
			$use_custom_user_answer_template[] = $type['slug'];
		}
	}
	$use_custom_correct_answer_template = array();
	foreach ( $question_types as $type ) {
		if ( isset( $type['options']['use_custom_correct_answer_template'] ) && $type['options']['use_custom_correct_answer_template'] ) {
			$use_custom_correct_answer_template[] = $type['slug'];
		}
	}

	$user_answer_status = '';
	if ( is_admin() && isset( $_GET['page'] ) && sanitize_text_field( wp_unslash( $_GET['page'] ) ) == 'qsm_quiz_result_details' ) {
		$user_answer_class     = '';
		$question_answer_class = '';
		if ( isset( $mlw_quiz_array['form_type'] ) && 0 == $mlw_quiz_array['form_type'] ) {
			if ( 0 == $mlw_quiz_array['quiz_system'] || 3 == $mlw_quiz_array['quiz_system'] ) {
				if ( 'correct' === $answer['correct'] ) {
					$user_answer_class     = 'qmn_user_correct_answer';
					$question_answer_class = 'qmn_question_answer_correct';
					$user_answer_status    = 'your-correct';
				} else {
					$user_answer_class     = 'qmn_user_incorrect_answer';
					$question_answer_class = 'qmn_question_answer_incorrect';
					$user_answer_status    = 'your-incorrect';
				}
			}
		}
	} elseif ( isset( $mlw_quiz_array['form_type'] ) && '1' === $mlw_quiz_array['form_type'] || '2' === $mlw_quiz_array['form_type'] ) {
			$user_answer_class     = 'qmn_user_correct_answer';
			$question_answer_class = 'qmn_question_answer_correct';
			$user_answer_status    = 'your-answer';
		} elseif ( 'correct' === $answer['correct'] ) {
				$user_answer_class     = 'qmn_user_correct_answer qsm-text-correct-option qsm-text-user-correct-answer';
				$question_answer_class = 'qmn_question_answer_correct';
				$user_answer_status    = 'your-correct';
			} else {
				$user_answer_class     = 'qmn_user_incorrect_answer';
				$question_answer_class = 'qmn_question_answer_incorrect';
				$user_answer_status    = 'your-incorrect';
	}
	$user_answer_class = 11 != $answer['question_type'] ? $user_answer_class : '';
	$open_span_tag                 = '<span class="' . $user_answer_class . '"' . qsm_answer_status_describedby( $user_answer_status ) . '>';
	$mlw_question_answer_display   = htmlspecialchars_decode( $qmn_question_answer_template, ENT_QUOTES );
	$disable_description_on_result = $mlwQuizMasterNext->pluginHelper->get_section_setting( 'quiz_options', 'disable_description_on_result' );
	// Get question setting
	$question_settings    = isset( $questions[ $answer['id'] ]['settings'] ) ? $questions[ $answer['id'] ]['settings'] : array();
	$question_title = isset($answer['question_title'])
    ? $mlwQuizMasterNext->pluginHelper->qsm_language_support($answer['question_title'], "Question-{$answer['id']}", 'QSM Questions')
    : '';
	$question_description = '';
	if ( 14 == $answer['question_type'] ) {
		$question_description = ! empty($answer[0]) ? $answer[0] : '';
	} elseif ( ! empty( $answer[0] ) ) {
		$question_description = $mlwQuizMasterNext->pluginHelper->qsm_language_support( $answer[0], "question-description-{$answer['id']}", 'QSM Questions' );
	}
	$question_description = ! empty( $question_description ) ? '<span class="qsm-result-question-description">' . htmlspecialchars_decode(  $question_description, ENT_QUOTES ) . '</span>' : $question_description;
	$question_numbering   = '';
	if ( isset( $quiz_options->question_numbering ) && 1 == $quiz_options->question_numbering && 6 != $answer['question_type'] ) {
		$qmn_total_questions += 1;
		$question_numbering = '<span class="mlw_qmn_question_number">' . esc_html( $qmn_total_questions ) . '.&nbsp;</span>';
	}

	if ( isset( $answer['question_title'] ) && '' !== $answer['question_title'] ) {
		if ( 1 == $disable_description_on_result ) {
			$mlw_question_answer_display = str_replace( '%QUESTION%', '<div class="qsm-question-title-description">' . $question_numbering .'<span class="qsm-result-question-title"><b>' . $question_title . '</b></span></div>', $mlw_question_answer_display );
		} else {
			if ( isset( $_GET['page'] ) && 'qsm_quiz_result_details' == sanitize_text_field( wp_unslash( $_GET['page'] ) ) ) {
				$question_description = htmlspecialchars_decode(  $question_description, ENT_QUOTES ) ;
			}
			$mlw_question_answer_display = str_replace( '%QUESTION%', '<div class="qsm-question-title-description">' . $question_numbering .'<span class="qsm-result-question-title"><b>' . $question_title . '</b></span><br/>' . $question_description . '</div>', $mlw_question_answer_display );
		}
	} else {
		$mlw_question_answer_display = str_replace( '%QUESTION%', '<div class="qsm-question-title-description">' . $question_numbering .'<b>' . $question_description . '</b></div>', $mlw_question_answer_display );
	}
	$mlw_question_answer_display = qsm_varibale_question_title_func( $mlw_question_answer_display, $answer['question_type'], "", $answer['id'] );
	$extra_border_bottom_class   = '';
	$remove_border               = true;
	if ( 6 == $answer['question_type'] ) {
		$mlw_question_answer_display = str_replace( '%USER_ANSWERS_DEFAULT%', '', $mlw_question_answer_display );
		$mlw_question_answer_display = str_replace( '%USER_ANSWER%', '', $mlw_question_answer_display );
		$mlw_question_answer_display = str_replace( '%CORRECT_ANSWER%', '', $mlw_question_answer_display );
		$mlw_question_answer_display = str_replace( '%USER_COMMENTS%', '', $mlw_question_answer_display );
		$mlw_question_answer_display = str_replace( '%CORRECT_ANSWER_INFO%', '', $mlw_question_answer_display );
		$mlw_question_answer_display = str_replace( '%QUESTION_POINT_SCORE%', '', $mlw_question_answer_display );
		$mlw_question_answer_display = str_replace( '%QUESTION_MAX_POINTS%', '', $mlw_question_answer_display );
	}
	if ( strpos( $mlw_question_answer_display, '%USER_ANSWERS_DEFAULT%' ) !== false ) {
		$remove_border             = false;
		$question_with_answer_text = '';
		$extra_border_bottom_class = 'qsm-add-border-bottom';
		$question_with_text_input  = array(
			3,
			12,
			5,
			7,
		);
		$form_type   = isset( $mlw_quiz_array['form_type'] ) ? $mlw_quiz_array['form_type'] : 0;
		$quiz_system = isset( $mlw_quiz_array['quiz_system'] ) ? $mlw_quiz_array['quiz_system'] : 0;
		if ( isset( $answer['id'] ) && isset( $questions[ $answer['id'] ] ) && ! empty( $questions[ $answer['id'] ] ) ) {
			$total_answers = isset( $questions[ $answer['id'] ]['answers'] ) ? $questions[ $answer['id'] ]['answers'] : array();
			$total_answers = ! empty( $answer['answer_limit_keys'] ) ? $mlwQuizMasterNext->pluginHelper->qsm_get_limited_options_by_keys( $total_answers, $answer['answer_limit_keys'] ) : $total_answers;
			$random_ids_for_question = array();
			if ( ! empty( $_POST['quiz_answer_random_ids'] ) ) {
				$quiz_answer_random_ids_raw = sanitize_text_field( wp_unslash( $_POST['quiz_answer_random_ids'] ) );
				$quiz_answer_random_ids     = qsm_safe_unserialize( $quiz_answer_random_ids_raw );
				if ( ! empty( $quiz_answer_random_ids[ $answer['id'] ] ) && is_array( $quiz_answer_random_ids[ $answer['id'] ] ) ) {
					$random_ids_for_question = $quiz_answer_random_ids[ $answer['id'] ];
				}
			}
			// Lazy-loaded pages append their shuffled order here so the result
			// page can render answers in the order the user saw.
			if ( empty( $random_ids_for_question ) && ! empty( $_POST['qsm_lazy_answer_random_ids'][ $answer['id'] ] ) && is_array( $_POST['qsm_lazy_answer_random_ids'][ $answer['id'] ] ) ) {
				// Sanitize on access: ids are cast to int via array_map( 'intval', ... ).
				$random_ids_for_question = array_map( 'intval', wp_unslash( $_POST['qsm_lazy_answer_random_ids'][ $answer['id'] ] ) );
			}
			if ( ! empty( $random_ids_for_question ) ) {
				$answers_random = array();
				foreach ( $random_ids_for_question as $key ) {
					if ( isset( $total_answers[ $key ] ) ) {
						$answers_random[ $key ] = $total_answers[ $key ];
					}
				}
				if ( ! empty( $answers_random ) ) {
					$total_answers = $answers_random;
				}
			}
			if ( $total_answers ) {
				if ( isset( $answer['question_type'] ) && in_array( intval( $answer['question_type'] ), $question_with_text_input, true ) ) {
					$do_show_wrong       = true;
					if ( '' === $answer[1] ) {
						$user_given_answer = $quiz_options->no_answer_text;
					} elseif ( 12 == $answer['question_type'] && strtotime( $answer[1] ) ) {
						$preferred_date_format = isset($quiz_options->preferred_date_format) ? $quiz_options->preferred_date_format : get_option('date_format');
						$user_given_answer     = date_i18n( $preferred_date_format, strtotime( $answer[1] ) );
					} else {
						$user_given_answer = str_replace( "\n", '<br>', qsm_escape_submitted_answer( $answer[1] ) );
					}
					foreach ( $total_answers as $single_answer_key => $single_answer ) {
						$current_answer_zero = trim( $mlwQuizMasterNext->pluginHelper->qsm_language_support( $single_answer[0], 'answer-' . $single_answer[0], 'QSM Answers' ) );
						if ( 0 == $form_type && ( 0 == $quiz_system || 3 == $quiz_system ) ) {
							if ( isset( $single_answer[2] ) && 1 == $single_answer[2] ) {
								if ( 5 == $answer['question_type'] ) {
									$current_answer_zero = trim( str_replace( ' ', '', preg_replace( '/\s\s+/', '', $current_answer_zero ) ) );
								}

								if ( 'correct' === $answer['correct'] ) {
									$question_with_answer_text .= '<span class="qsm-text-correct-option qsm-text-user-correct-answer"' . qsm_answer_status_describedby( 'your-correct' ) . '>' . $user_given_answer . '</span>';
									$do_show_wrong              = false;
									break;
								}
							}
						} elseif ( isset( $single_answer[2] ) && 'correct' === $answer['correct'] ) {
								$question_with_answer_text .= '<span class="qsm-text-correct-option"' . qsm_answer_status_describedby( 'correct' ) . '>' . $mlwQuizMasterNext->pluginHelper->qsm_language_support( $single_answer[0], 'answer-' . $single_answer[0], 'QSM Answers' ) . '</span>';
								$do_show_wrong              = false;
								break;
						}
					}
					if ( $do_show_wrong ) {
						if ( 0 == $form_type && ( 0 == $quiz_system || 3 == $quiz_system ) ) {
							$question_with_answer_text .= '<span class="qsm-text-wrong-option"' . qsm_answer_status_describedby( 'your-incorrect' ) . '>' . $user_given_answer . '</span>';
							foreach ( $total_answers as $single_answer_key => $single_answer ) {
								$questionid                 = $questions[ $answer['id'] ]['question_id'];
								$hide_correct_answer = $mlwQuizMasterNext->pluginHelper->get_section_setting( 'quiz_options', 'hide_correct_answer' );
								if ( isset( $single_answer[2] ) && 1 == $single_answer[2] && 1 != $hide_correct_answer ) {
									$question_with_answer_text .= '<span class="qsm-text-correct-option"' . qsm_answer_status_describedby( 'correct' ) . '>' . $mlwQuizMasterNext->pluginHelper->qsm_language_support( $single_answer[0], 'answer-' . $questionid . '-' . $single_answer_key, 'QSM Answers' ) . '</span>';
									break;
								}
							}
						} else {
							$question_with_answer_text .= '<span class="qsm-text-simple-option"' . qsm_answer_status_describedby( 'your-answer' ) . '>' . $user_given_answer . '</span>';
						}
					}
				} elseif ( isset( $answer['question_type'] ) && 11 == $answer['question_type'] ) {
					$file_extension = substr( $answer[1], -4 );
					if ( '.jpg' === $file_extension || '.jpeg' === $file_extension || '.png' === $file_extension || '.gif' === $file_extension ) {
						$question_with_answer_text .= "$open_span_tag<img src='$answer[1]'/></span>";
					} else {
						$question_with_answer_text .= "$open_span_tag" . trim( htmlspecialchars_decode( $answer[1], ENT_QUOTES ) ) . '</span>';
					}
				} elseif ( isset( $answer['question_type'] ) && 14 == $answer['question_type'] ) {
					$match_answer          = $mlwQuizMasterNext->pluginHelper->get_question_setting( $answer['id'], 'matchAnswer' );
					$new_array_user_answer = isset( $answer['user_compare_text'] ) ? explode( '=====', $answer['user_compare_text'] ) : array();
					$case_sensitive = isset( $answer['case_sensitive'] ) ? intval( $answer['case_sensitive'] ) : 0;
					$qsm_norm       = function( $v ) use ( $case_sensitive ) {
						// Stored user answers have [ ] encoded; encode both sides so they compare equal.
						$v = qsm_neutralize_shortcode_brackets( htmlspecialchars_decode( (string) $v, ENT_QUOTES ) );
						return 1 === $case_sensitive ? $v : mb_strtoupper( $v );
					};
					$qsm_split      = function( $v ) use ( $qsm_norm ) {
						$parts = array_map( 'trim', explode( ',', (string) $v ) );
						$parts = array_values( array_filter( $parts, function( $p ) {
							return '' !== $p;
						} ) );
						$parts = empty( $parts ) ? array( '' ) : $parts;
						return array_map( $qsm_norm, $parts );
					};

					if ( 'sequence' === $match_answer ) {
						foreach ( $total_answers as $key => $single_answer ) {
							$show_user_answer   = isset( $new_array_user_answer[ $key ] ) ? $new_array_user_answer[ $key ] : '';
							$case_sensitive_flag = isset( $answer['case_sensitive'] ) ? intval( $answer['case_sensitive'] ) : 0;
							$localized_answer   = $mlwQuizMasterNext->pluginHelper->qsm_language_support( $single_answer[0], 'answer-' . $answer['id'] . '-' . $key, 'QSM Answers' );
							$is_answer_correct  = qsm_fill_blank_is_correct_response( $show_user_answer, $localized_answer, $case_sensitive_flag );
							$index              = $key + 1;
							if ( $is_answer_correct ) {
								$question_with_answer_text .= '<span class="qsm-text-correct-option qsm-text-user-correct-answer"' . qsm_answer_status_describedby( 'your-correct' ) . '>(' . $index . ') ' . qsm_escape_submitted_answer( $show_user_answer ) . '</span>';
							} else {
								// Escape the submitter's text; the no-answer fallback is admin-authored.
								$show_user_answer = '' === $show_user_answer ? $quiz_options->no_answer_text : qsm_escape_submitted_answer( $show_user_answer );

								$question_with_answer_text .= '<span class="qsm-text-wrong-option"' . qsm_answer_status_describedby( 'your-incorrect' ) . '>(' . $index . ') ' . $show_user_answer . '</span>';
								$question_with_answer_text .= '<span class="qsm-text-correct-option"' . qsm_answer_status_describedby( 'correct' ) . '>(' . $index . ') ' . strval( $localized_answer ) . '</span>';
							}
						}
					} else {
						$options        = array();
						$question_correct_fill_answer_text = '';
						foreach ( $total_answers as $key => $single_answer ) {
							$single_correct_answer = $mlwQuizMasterNext->pluginHelper->qsm_language_support( $single_answer[0], 'answer-' . $answer['id'] . '-' . $key, 'QSM Answers' );
							$options              = array_merge( $options, $qsm_split( $single_correct_answer ) );
							$question_correct_fill_answer_text .= '<span class="qsm-text-correct-option"' . qsm_answer_status_describedby( 'correct' ) . '>(' . ($key + 1) . ') ' . strval( $mlwQuizMasterNext->pluginHelper->qsm_language_support( $single_answer[0], 'answer-' . $answer['id'] . '-' . $key, 'QSM Answers' ) ) . '</span>';
						}
						$is_any_incorrect = false;
						if ( sizeof( $new_array_user_answer ) < sizeof( $total_answers ) ) {
							foreach ( $new_array_user_answer as $show_user_answer ) {
								$key = array_search( $qsm_norm( $show_user_answer ), $options, true );
								if ( false !== $key ) {
									$question_with_answer_text .= '<span class="qsm-text-correct-option qsm-text-user-correct-answer"' . qsm_answer_status_describedby( 'your-correct' ) . '>' . qsm_escape_submitted_answer( $show_user_answer ) . '</span>';
								} else {
									$is_any_incorrect = true;
									$show_user_answer = '' === $show_user_answer ? $quiz_options->no_answer_text : qsm_escape_submitted_answer( $show_user_answer );
									$question_with_answer_text .= '<span class="qsm-text-wrong-option"' . qsm_answer_status_describedby( 'your-incorrect' ) . '>' . $show_user_answer . '</span>';
								}
							}
						} else {
							foreach ( $new_array_user_answer as $show_user_answer ) {
								$key = array_search( $qsm_norm( $show_user_answer ), $options, true );

								if ( false !== $key ) {
									$question_with_answer_text .= '<span class="qsm-text-correct-option qsm-text-user-correct-answer"' . qsm_answer_status_describedby( 'your-correct' ) . '>' . qsm_escape_submitted_answer( $show_user_answer ) . '</span>';
								} else {
									$is_any_incorrect = true;
									$show_user_answer = '' === $show_user_answer ? $quiz_options->no_answer_text : qsm_escape_submitted_answer( $show_user_answer );
									$question_with_answer_text .= '<span class="qsm-text-wrong-option"' . qsm_answer_status_describedby( 'your-incorrect' ) . '>' . $show_user_answer . '</span>';
								}
							}
						}
						$question_with_answer_text = $is_any_incorrect ? $question_with_answer_text . $question_correct_fill_answer_text : $question_with_answer_text;
					}
				} elseif ( 0 == $form_type && ( 0 == $quiz_system || 3 == $quiz_system ) ) {
						if ( in_array( $answer['question_type'], $use_custom_default_template, true ) ) {
							$result_page_default_template = "";
							$result_page_default_template = apply_filters( 'qsm_result_page_custom_default_template', $result_page_default_template, $total_answers, $questions, $answer );
							$question_with_answer_text .= $result_page_default_template;
						} elseif ( isset( $answer['question_type'] ) && ( 4 == $answer['question_type'] || 10 == $answer['question_type'] ) ) {
							if ( isset( $answer['user_answer'] ) && isset( $answer['correct_answer'] ) ) {
								$question_with_answer_text .= qsm_tempvar_qa_text_qt_choice( $total_answers, $answer, $quiz_system, $question_settings, $form_type );
							} else {
								$question_with_answer_text .= qsm_bckcmp_tempvar_qa_text_qt_multi_choice_correct( $total_answers, $answer, $question_settings );
							}
						} elseif ( 13 == $answer['question_type'] ) {
							$questionid                 = $questions[ $answer['id'] ]['question_id'];
							$question_with_answer_text .= qmn_polar_display_on_resultspage( $questionid, $questions, $total_answers, $answer );
							$mlw_question_answer_display = str_replace( '%CORRECT_ANSWER%', '', $mlw_question_answer_display );
							$mlw_question_answer_display = str_replace( '%USER_ANSWER%', $answer['points'], $mlw_question_answer_display );
						} elseif ( isset( $answer['user_answer'] ) && isset( $answer['correct_answer'] ) ) {
								$question_with_answer_text .= qsm_tempvar_qa_text_qt_choice( $total_answers, $answer, $quiz_system, $question_settings, $form_type );
							} else {
								$question_with_answer_text .= qsm_bckcmp_tempvar_qa_text_qt_single_choice_correct( $total_answers, $answer, $question_settings );
						}
					} elseif ( in_array( $answer['question_type'], $use_custom_default_template, true ) ) {
							$question_type              = $answer['question_type'];
							$result_page_default_template = "";
							$result_page_default_template = apply_filters( 'qsm_result_page_custom_default_template', $result_page_default_template, $total_answers, $questions, $answer );
							$question_with_answer_text .= $result_page_default_template;
						} elseif ( isset( $answer['question_type'] ) && ( 4 == $answer['question_type'] || 10 == $answer['question_type'] ) ) {
							if ( isset( $answer['user_answer'] ) && isset( $answer['correct_answer'] ) ) {
								$question_with_answer_text .= qsm_tempvar_qa_text_qt_choice( $total_answers, $answer, $quiz_system, $question_settings, $form_type );
							} else {
								$question_with_answer_text .= qsm_bckcmp_tempvar_qa_text_qt_multi_choice_points( $total_answers, $answer, $question_settings );
							}
						} elseif ( 13 == $answer['question_type'] ) {
							$questionid                 = $questions[ $answer['id'] ]['question_id'];
							$question_with_answer_text .= qmn_polar_display_on_resultspage( $questionid, $questions, $total_answers, $answer );
							$mlw_question_answer_display = str_replace( '%CORRECT_ANSWER%', '', $mlw_question_answer_display );
							$mlw_question_answer_display = str_replace( '%USER_ANSWER%', $answer['points'], $mlw_question_answer_display );
						} elseif ( isset( $answer['user_answer'] ) && isset( $answer['correct_answer'] ) ) {
								$question_with_answer_text .= qsm_tempvar_qa_text_qt_choice( $total_answers, $answer, $quiz_system, $question_settings, $form_type );
							} else {
								$question_with_answer_text .= qsm_bckcmp_tempvar_qa_text_qt_single_choice_points( $total_answers, $answer, $question_settings );
				}
			} elseif ( isset( $answer['question_type'] ) && 11 == $answer['question_type'] ) {
					$file_extension = substr( $answer[1], -4 );
					if ( '.jpg' === $file_extension || '.jpeg' === $file_extension || '.png' === $file_extension || '.gif' === $file_extension ) {
						$question_with_answer_text .= "$open_span_tag<img src='$answer[1]'/></span>";
					} else {
						$question_with_answer_text .= "$open_span_tag" . trim( htmlspecialchars_decode( $answer[1], ENT_QUOTES ) ) . '</span>';
					}
				} elseif ( isset( $answer['question_type'] ) && 12 == $answer['question_type'] && ! empty( $answer[1] ) && strtotime( $answer[1] ) ) {
					$preferred_date_format = isset($quiz_options->preferred_date_format) ? $quiz_options->preferred_date_format : get_option('date_format');
					$user_given_answer = date_i18n($preferred_date_format, strtotime($answer[1]));
					$question_with_answer_text .= '<span class="qsm-user-answer-text">' . $user_given_answer . '</span>';
				} else {
					$qsm_answer_text = qsm_is_submitter_text_question_type( $answer['question_type'] ?? 0 ) ? qsm_escape_submitted_answer( $answer[1] ) : htmlspecialchars_decode( $answer[1], ENT_QUOTES );
					$question_with_answer_text .= '<span class="qsm-user-answer-text">' . preg_replace( "/[\n\r]+/", '', nl2br( $qsm_answer_text ) ) . '</span>';
					$question_with_answer_text = apply_filters( 'qsm_result_page_answer_text_with_no_answer', $question_with_answer_text, $total_answers, $questions, $answer );
			}
		}
		$mlw_question_answer_display = str_replace( '%USER_ANSWERS_DEFAULT%', do_shortcode( $question_with_answer_text ), $mlw_question_answer_display );
		$mlw_question_answer_display = str_replace( '%USER_ANSWER%', do_shortcode( $question_with_answer_text ), $mlw_question_answer_display );
	}
	$close_span_with_br = '</span><br/>';
	if ( isset( $answer['question_type'] ) && 11 == $answer['question_type'] ) {
		$file_extension = substr( $answer[1], -4 );
		if ( '.jpg' === $file_extension || '.jpeg' === $file_extension || '.png' === $file_extension || '.gif' === $file_extension ) {
			$mlw_question_answer_display = str_replace( '%USER_ANSWER%', "$open_span_tag<img src='$answer[1]'/>$close_span_with_br", $mlw_question_answer_display );
		} else {
			$mlw_question_answer_display = str_replace( '%USER_ANSWER%', "$open_span_tag" . trim( htmlspecialchars_decode( $answer[1], ENT_QUOTES ) ) . $close_span_with_br, $mlw_question_answer_display );
		}
	} elseif ( 13 == $answer['question_type'] ) {
		$mlw_question_answer_display = str_replace( '%USER_ANSWER%', $answer['points'], $mlw_question_answer_display );
		$mlw_question_answer_display = str_replace( '%CORRECT_ANSWER%', '', $mlw_question_answer_display );
	} elseif ( in_array( $answer['question_type'], $use_custom_user_answer_template, true ) ) {
		$result_page_user_answer_template  = "";
		$result_page_user_answer_template  .= apply_filters( 'qsm_result_page_custom_user_answer_template', $result_page_user_answer_template, $questions, $answer );
		$mlw_question_answer_display = str_replace( '%USER_ANSWER%', $result_page_user_answer_template, $mlw_question_answer_display );
	} else {
		$total_answers           = isset( $questions[ $answer['id'] ]['answers'] ) ? $questions[ $answer['id'] ]['answers'] : array();
		foreach ( $total_answers as $key => $single_answer ) {
			if ( ! empty($single_answer[3]) ) {
				$image_list[ $single_answer[3] ] = $single_answer[0];
			}
		}
		$user_answer_new         = $answer[1];
		$no_answer_question_type = array( 0, 1, 2, 3, 4, 5, 7, 10, 12, 14 );
		$user_answer_is_typed    = qsm_is_submitter_text_question_type( $answer['question_type'] );
		if ( in_array( intval( $answer['question_type'] ), $no_answer_question_type, true) && "" == str_replace( ', ','',$user_answer_new ) ) {
			$user_answer_new      = $quiz_options->no_answer_text;
			$user_answer_is_typed = false;
		}
		if ( ! $user_answer_is_typed && isset( $question_settings['answerEditor'] ) && 'image' === $question_settings['answerEditor'] && '' !== $user_answer_new ) {
			$size_style = '';

			if ( ! empty($question_settings['image_size-width']) ) {
				$size_style .= 'width:'.$question_settings['image_size-width'].'px !important;';
			}
			if ( ! empty($question_settings['image_size-height']) ) {
				$size_style .= ' height:'.$question_settings['image_size-height'].'px !important;';
			}
			$image_url                   = htmlspecialchars_decode( $user_answer_new, ENT_QUOTES );
			$caption = "";
			if ( ! empty($single_answer[3]) ) {
				$caption_name = array_search($image_url, $image_list, true);
				$caption = '<span class="qsm_image_result_caption">' . esc_html( $caption_name ) . '</span>';
			}
			if ( 4 == $answer['question_type'] || 10 == $answer['question_type'] ) {
				$close_span_without_br = '</span>';
				foreach ( $total_answers as $key => $single_answer ) {
					if ( empty($single_answer[3]) ) {
						$image_list[] = $single_answer[0];
					} else {
						$image_list[ $single_answer[3] ] = $single_answer[0];
					}
				}
				$user_answer_multiple_response = htmlspecialchars_decode( $user_answer_new, ENT_QUOTES );
				$user_text_array_multiple_response = explode(', ',$user_answer_multiple_response);
				$images_answer = "";
				foreach ( $image_list as $key => $value ) {
					if ( in_array( $value , $user_text_array_multiple_response, true ) ) {
						if ( is_numeric( $key ) ) { $key = ""; }
							$caption_name = '<span class="qsm_image_result_caption">' .  esc_html( $key ) . '</span>';
							$images_answer .= $open_span_tag . '<img src="'. esc_url( $value ) . '"  style="' . esc_attr( $size_style ) . '"/>' . $caption_name . $close_span_without_br;
						}
				}
				$mlw_question_answer_display = str_replace( '%USER_ANSWER%', $images_answer, $mlw_question_answer_display );
			} else {
				$mlw_question_answer_display = str_replace( '%USER_ANSWER%', $open_span_tag . '<img src="' . esc_url( $image_url ) . '"  style="' . esc_attr( $size_style ) . '"/>' . $close_span_with_br . $caption, $mlw_question_answer_display );
			}
		} elseif ( $user_answer_is_typed ) {
			// Submitter-typed text is rendered inert and never passed to do_shortcode().
			$mlw_question_answer_display = str_replace( '%USER_ANSWER%', "$open_span_tag" . nl2br( qsm_escape_submitted_answer( $user_answer_new ) ) . $close_span_with_br, $mlw_question_answer_display );
		} elseif ( qsm_is_submitter_text_question_type( $answer['question_type'] ) ) {
			// Typed question left unanswered: admin-authored "no answer" text.
			$mlw_question_answer_display = str_replace( '%USER_ANSWER%', "$open_span_tag" . nl2br( htmlspecialchars_decode( $user_answer_new, ENT_QUOTES ) ) . $close_span_with_br, $mlw_question_answer_display );
		} else {
			$mlw_question_answer_display = str_replace( '%USER_ANSWER%', "$open_span_tag" . do_shortcode( $user_answer_new ) . $close_span_with_br, $mlw_question_answer_display );
		}
}
	$answer_2 = isset( $answer[2] ) && '' !== $answer[2] ? $mlwQuizMasterNext->pluginHelper->qsm_language_support( $answer[2], 'answer-' . $answer[2], 'QSM Answers' ) : 'NA';
	if ( in_array( $answer['question_type'], $use_custom_correct_answer_template, true ) ) {
		$result_page_user_answer_template  = "";
		$result_page_user_answer_template .= apply_filters( 'qsm_result_page_custom_correct_answer_template', $result_page_user_answer_template, $questions, $answer );
		$qsm_correct_ans                  = $mlwQuizMasterNext->pluginHelper->qsm_language_support( $result_page_user_answer_template, 'answer-' . $result_page_user_answer_template, 'QSM Answers' );
		$mlw_question_answer_display = str_replace( '%CORRECT_ANSWER%', $qsm_correct_ans, $mlw_question_answer_display );
	} elseif ( isset( $question_settings['answerEditor'] ) && 'image' === $question_settings['answerEditor'] && 'NA' !== $answer_2 ) {
		$total_answers             = isset( $questions[ $answer['id'] ]['answers'] ) ? $questions[ $answer['id'] ]['answers'] : array();
		foreach ( $total_answers as $key => $single_answer ) {
			$image_list[ $single_answer[3] ] = $single_answer[0];
		}

		$image_url                   = htmlspecialchars_decode( $answer_2, ENT_QUOTES );
		$caption = "";
		if ( ! empty($single_answer[3]) ) {
			$caption_name = array_search($image_url, $image_list, true);
			$caption = '<span class="qsm_image_result_caption">'.$caption_name.'</span>';

		}
		$mlw_question_answer_display = str_replace( '%CORRECT_ANSWER%', '<br/><img src="' . $image_url . '"/>'.$caption, $mlw_question_answer_display );

	} else {
		$mlw_question_answer_display = str_replace( '%CORRECT_ANSWER%', '' . do_shortcode( $answer_2 ) . '<br/>', $mlw_question_answer_display );
	}
	$answer_3                    = ! empty( $answer[3] ) ? qsm_escape_submitted_answer( $answer[3] ) : 'NA';
	$mlw_question_answer_display = str_replace( '%USER_COMMENTS%', $answer_3, $mlw_question_answer_display );
	$answer_4                    = ! empty( $qmn_questions[ $answer['id'] ] ) ? $qmn_questions[ $answer['id'] ] : '';
	$answer_4                    = 6 == $answer['question_type'] ? "" : $answer_4 ;
	$mlw_question_answer_display = str_replace( '%CORRECT_ANSWER_INFO%', htmlspecialchars_decode( $answer_4, ENT_QUOTES ), $mlw_question_answer_display );
	// Point score of the particular question.
	$question_point              = isset( $answer['points'] ) ? $answer['points'] : '0';
	$mlw_question_answer_display = str_replace( '%QUESTION_POINT_SCORE%', htmlspecialchars_decode( $question_point, ENT_QUOTES ), $mlw_question_answer_display );

	$question_max_point          = ( isset( $questions[ $answer['id'] ] ) ? qsm_get_question_maximum_points( $questions[ $answer['id'] ] ) : 0 );
	$mlw_question_answer_display = str_replace( '%QUESTION_MAX_POINTS%', $question_max_point, $mlw_question_answer_display );

	$mlw_question_answer_display = wp_kses_post( do_shortcode( $mlw_question_answer_display ) );

	if ( $total_question_cnt == $qsm_question_cnt && false == $remove_border ) {
		$extra_border_bottom_class = 'qsm-remove-border-bottom';
	}
	$mlw_question_answer_display = apply_filters( 'qsm_question_answers_template_variable', $mlw_question_answer_display, $mlw_quiz_array, $answer );
	$question_obj                = ( isset( $questions[ $answer['id'] ] ) ? $questions[ $answer['id'] ] : null );
	$display                     = "<div class='qmn_question_answer $extra_border_bottom_class $question_answer_class'>" . apply_filters( 'qmn_variable_question_answers', $mlw_question_answer_display, $mlw_quiz_array, $question_obj ) . '</div>';
	$display = apply_filters( 'qsm_question_answers_template_variable_display_before', $display, $mlw_quiz_array, $qmn_question_answer_template, $questions, $qmn_questions, $answer, $qsm_question_cnt, $total_question_cnt );
	return wp_kses_post( $display );
}

function qsm_get_question_maximum_points( $question = array() ) {
	$question_max_point = 0;
	if ( ! empty( $question ) && isset( $question['answers'] ) ) {
		$answer_points = array( 0 );
		foreach ( $question['answers'] as $ans ) {
			if ( isset( $ans[1] ) ) {
				$answer_points[] = floatval( $ans[1] );
			}
		}
		$question_max_point = max( $answer_points );
		global $mlwQuizMasterNext;
		$question_types  = $mlwQuizMasterNext->pluginHelper->get_question_type_options();
		$multiple_choise = array();
		foreach ( $question_types as $type ) {
			if ( isset( $type['options']['multiple_choise'] ) && $type['options']['multiple_choise'] ) {
				$multiple_choise[] = $type['slug'];
			}
		}
		if ( 4 == $question['question_type_new'] || 10 == $question['question_type_new'] || 14 == $question['question_type_new'] || in_array( $question['question_type_new'], $multiple_choise, true ) ) {
			$limit_multiple_response = ( isset( $question['settings']['limit_multiple_response'] ) ) ? intval( $question['settings']['limit_multiple_response'] ) : 0;
			if ( $limit_multiple_response > 0 && count( $answer_points ) > $limit_multiple_response ) {
				rsort( $answer_points );
				$answer_points = array_slice( $answer_points, 0, $limit_multiple_response, true );
			}
			$question_max_point = 0;
			foreach ( $answer_points as $answer_point ) {
				if ( $answer_point > 0 ) {
					$question_max_point += $answer_point;
				}
			}
			$question_max_point = apply_filters( 'qsm_question_max_point', $question_max_point, $answer_points );
		}
	}
	return $question_max_point;
}
/**
 * check is allow round off
 *
 * @since 7.1.10
 */
function qsm_is_allow_score_roundoff() {
	global $mlwQuizMasterNext;
	return $mlwQuizMasterNext->pluginHelper->get_section_setting( 'quiz_options', 'score_roundoff' );
}
/**
 * Display Polor Question on Result page
 *
 * @params $id The ID of the multiple choice question
 * @params $question The question that is being edited.
 * @params @answers The array that contains the answers to the question.
 * @params @answer The array that contains the answers choose by user.
 * @return $question_display Returns the content of the question
 * @since  7.1.10
 */
function qmn_polar_display_on_resultspage( $id, $question, $answers, $answer ) {
	$question_display = '';
	global $mlwQuizMasterNext;
	$required     = $mlwQuizMasterNext->pluginHelper->get_question_setting( $id, 'required' );
	$answerEditor   = $mlwQuizMasterNext->pluginHelper->get_question_setting( $id, 'answerEditor' );
	$image_width = $mlwQuizMasterNext->pluginHelper->get_question_setting( $id, 'image_size-width' );
	$image_height = $mlwQuizMasterNext->pluginHelper->get_question_setting( $id, 'image_size-height' );
	$input_text   = '';
	$first_point  = isset( $answers[0][1] ) ? intval( $answers[0][1] ) : 0;
	$second_point = isset( $answers[1][1] ) ? intval( $answers[1][1] ) : 0;
	$mid_point    = ( $second_point - $first_point ) / 2;
	$is_reverse   = false;
	if ( $first_point > $second_point ) {
		$is_reverse = true;
		$mid_point  = ( $first_point - $second_point ) / 2;
	}
	$total_answer      = count( $answers );
	$id                = esc_attr( intval( $id ) );
	$answar1           = $first_point;
	$answar2           = $second_point;
	$user_answer       = $answer[1];
	$slider_date_atts  = '';
	$slider_date_atts .= ' data-answer1="' . $answar1 . '" ';
	$slider_date_atts .= ' data-answer2="' . $answar2 . '" ';
	$slider_date_atts .= ' data-is_reverse="' . intval( $is_reverse ) . '" ';
	// The slider value is always a number. Results stored before 11.3.1 may hold a raw
	// shortcode (do_shortcode() expands shortcodes inside quoted attributes), and the
	// htmlspecialchars_decode() below undoes esc_attr() quoting, so only a numeric value
	// is written into the attribute.
	$answer_value      = is_numeric( $user_answer ) ? $user_answer : '';
	$slider_date_atts .= ' data-answer_value="' . qsm_neutralize_shortcode_brackets( esc_attr( $answer_value ) ) . '" ';
	$mlw_require_class = '';
	if ( 0 == $required ) {
		$mlw_require_class = 'mlwRequiredText';
	}
	if ( $answer['points'] == $answar1 ) {
		$left_polar_title_style  = "style='font-weight:900;'";
		$right_polar_title_style = "style='font-weight:100;'";
	} elseif ( $answer['points'] == $answar2 ) {
		$left_polar_title_style  = "style='font-weight:100;'";
		$right_polar_title_style = "style='font-weight:900;'";
	} elseif ( $answer['points'] == $mid_point ) {
		$left_polar_title_style  = "style='font-weight:600;'";
		$right_polar_title_style = "style='font-weight:600;'";
	} elseif ( $answer['points'] < $mid_point ) {
		$left_polar_title_style  = "style='font-weight:600;'";
		$right_polar_title_style = "style='font-weight:400;'";
	} elseif ( $answer['points'] > $mid_point ) {
		$left_polar_title_style  = "style='font-weight:400;'";
		$right_polar_title_style = "style='font-weight:600;'";
	}
	if ( $is_reverse ) {
		if ( $answer['points'] < $mid_point ) {
			$left_polar_title_style  = "style='font-weight:400;'";
			$right_polar_title_style = "style='font-weight:600;'";
		} elseif ( $answer['points'] > $mid_point ) {
			$left_polar_title_style  = "style='font-weight:600;'";
			$right_polar_title_style = "style='font-weight:400;'";
		}
	}

	$input_text       .= "<div class='left-polar-title' $left_polar_title_style >";
	if ( 'image' === $answerEditor ) {
		$size_style = '';
		if ( ! empty($image_width) ) {
			$size_style .= 'width:'.$image_width.'px !important;';
		}
		if ( ! empty($image_height) ) {
			$size_style .= ' height:'.$image_height.'px !important;';
		}
		$left_image = $answers[0][0];
		$caption_text = trim( htmlspecialchars_decode( $answers[0][3], ENT_QUOTES ) );
		$caption_text = $mlwQuizMasterNext->pluginHelper->qsm_language_support( $caption_text, 'caption-' . $caption_text, 'QSM Answers' );
		$input_text .= '<img src="'.esc_url( trim( htmlspecialchars_decode( $left_image, ENT_QUOTES ) ) ).'"  style="'.esc_attr( $size_style ).'"  />';
		$input_text .= '<span class="qsm_image_caption">'.esc_html( $caption_text ).'</span>';
	} else {
		$left_title = $mlwQuizMasterNext->pluginHelper->qsm_language_support( $answers[0][0], "answer-" . $answers[0][0], "QSM Answers" );
		$input_text       .= wp_kses_post( do_shortcode( $left_title ) );
	}

	$input_text       .= "</div>";
	$input_text       .= "<div class='slider-main-wrapper'><input type='hidden' class='qmn_polar $mlw_require_class' id='question" . esc_attr( $id ) . "' name='question" . esc_attr( $id ) . "' />";
	$input_text       .= '<div id="slider-' . esc_attr( $id ) . '"' . $slider_date_atts . '></div></div>';
	$input_text       .= "<div class='right-polar-title' $right_polar_title_style>";
	if ( 'image' === $answerEditor ) {
		$size_style = '';
		if ( ! empty($image_width) ) {
			$size_style .= 'width:'.$image_width.'px !important;';
		}
		if ( ! empty($image_height) ) {
			$size_style .= ' height:'.$image_height.'px !important;';
		}
		$right_image = $answers[1][0];
		$caption_text = trim( htmlspecialchars_decode( $answers[1][3], ENT_QUOTES ) );
		$caption_text = $mlwQuizMasterNext->pluginHelper->qsm_language_support( $caption_text, 'caption-' . $caption_text, 'QSM Answers' );
		$input_text .= '<img src="'.esc_url( trim( htmlspecialchars_decode( $right_image, ENT_QUOTES ) ) ).'"  style="'.esc_attr( $size_style ).'"  />';
		$input_text .= '<span class="qsm_image_caption">'.esc_html( $caption_text ).'</span>';
	} else {
		$right_title = $mlwQuizMasterNext->pluginHelper->qsm_language_support( $answers[1][0], "answer-" . $answers[0][0], "QSM Answers" );
		$input_text       .= wp_kses_post( do_shortcode( $right_title ) );
	}
	$input_text       .= "</div>";
	$question          = $input_text;
	$question_display .= "<span class='mlw_qmn_question mlw-qmn-question-result-$id question-type-polar-s'>" . do_shortcode( htmlspecialchars_decode( $question, ENT_QUOTES ) ) . '</span>';
	$question_display = apply_filters( 'qmn_polar_display_front', $question_display, $id, $question, $answers );
	return apply_filters( 'qmn_polar_display_result_page', $question_display, $id, $question, $answers, $answer );
}

/**
 * Display Polor Question on Result page
 *
 * @params $data Questions Data
 * @params $strip Can Stripable ot not?
 * @return $question_display Returns the content of the question
 * @since  7.3.3
 */
function qmn_sanitize_input_data( $data, $strip = false ) {
	// Never run stripslashes() on a serialized string: it removes the backslashes
	// that the declared string lengths count, shifting the parse so that attacker
	// text is read as serialized structure (PHP Object Injection via quiz_text).
	// Only unslash a plain, non-serialized string. See CU-14ypaj150uz.
	if ( $strip && is_string( $data ) && ! is_serialized( $data ) ) {
		$data = stripslashes( $data );
	}
	// Unserialize with objects blocked (allowed_classes => false) so a crafted
	// payload can never instantiate an arbitrary class and run its magic methods.
	return qsm_unserialize_no_objects( $data );
}

/**
 * Safely unserialize a value while blocking objects/resources and nested serialized payloads.
 *
 * @param mixed $value Serialized string or any other value.
 * @return mixed|null  Unserialized value on success, original value if not serialized, or null if rejected.
 */
function qsm_safe_unserialize( $value ) {
	$result = $value;

	// If it's not a serialized string, keep original value
	if ( is_string( $value ) && is_serialized( $value ) ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged
		$unserialized_value = unserialize( $value, array( 'allowed_classes' => false ) );

		$is_invalid_blob = ( false === $unserialized_value && 'b:0;' !== $value );
		$is_disallowed_type = is_object( $unserialized_value ) || is_resource( $unserialized_value );

		if ( $is_invalid_blob || $is_disallowed_type ) {
			$result = null;
		} else {
			$contains_nested_serialization = false;

			$scan_for_nested = static function ( $item ) use ( &$contains_nested_serialization ) {
				if ( is_string( $item ) && ( is_serialized( $item ) || preg_match( '/(^|[;:{])(?:[OC]):\d+:"/i', $item ) ) ) {
					$contains_nested_serialization = true;
				}
			};

			if ( is_array( $unserialized_value ) ) {
				array_walk_recursive( $unserialized_value, $scan_for_nested );
			} else {
				$scan_for_nested( $unserialized_value );
			}

			$result = $contains_nested_serialization ? null : $unserialized_value;
		}
	}

	return $result;
}

/**
 * Unserialize a value while blocking object instantiation but preserving any
 * legitimate nested serialized payload.
 *
 * Unlike qsm_safe_unserialize(), this keeps nested serialized elements intact,
 * so it is safe to use on a stored SECTION array (whose elements may themselves
 * be serialized, e.g. selectinput / category_select_key). It only differs from
 * maybe_unserialize() by refusing to instantiate objects (PHP Object Injection).
 *
 * @param mixed $value Serialized string or any other value.
 * @return mixed Unserialized value; an object payload comes back as an inert
 *               __PHP_Incomplete_Class instead of a live object.
 */
function qsm_unserialize_no_objects( $value ) {
	if ( is_string( $value ) && is_serialized( $value ) ) {
		// Suppress the warning for a corrupt/length-shifted string, as maybe_unserialize() does.
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize,WordPress.PHP.NoSilencedErrors.Discouraged -- allowed_classes:false blocks object injection
		return @unserialize( trim( $value ), array( 'allowed_classes' => false ) );
	}
	return maybe_unserialize( $value );
}

/**
 * Whether a value contains an object at any depth.
 *
 * qsm_unserialize_no_objects() turns an object payload into an inert
 * __PHP_Incomplete_Class, but serializing that again restores the original
 * class name. Callers that write decoded untrusted data back to storage must
 * reject (or strip) such values first.
 *
 * Also descends into string values that are themselves serialized: a decoded
 * payload can carry a nested serialized-object STRING that survives untouched
 * and is instantiated later by a downstream maybe_unserialize() (second-order
 * injection). The $depth cap fails closed on abnormally deep or self-referential
 * ("R:") structures, which would otherwise recurse into a fatal.
 *
 * @since 11.3.4
 * @param mixed $value Value to inspect.
 * @param int   $depth Internal recursion guard; do not pass from callers.
 * @return bool
 */
function qsm_value_has_object( $value, $depth = 0 ) {
	if ( $depth > 64 ) {
		// Abnormally deep or self-referential payload — treat as unsafe rather than recurse into a fatal.
		return true;
	}
	if ( is_object( $value ) ) {
		return true;
	}
	if ( is_array( $value ) ) {
		foreach ( $value as $item ) {
			if ( qsm_value_has_object( $item, $depth + 1 ) ) {
				return true;
			}
		}
		return false;
	}
	if ( is_string( $value ) && is_serialized( $value ) ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize,WordPress.PHP.NoSilencedErrors.Discouraged -- allowed_classes:false inspects without instantiating
		$decoded = @unserialize( trim( $value ), array( 'allowed_classes' => false ) );
		if ( is_array( $decoded ) || is_object( $decoded ) ) {
			return qsm_value_has_object( $decoded, $depth + 1 );
		}
	}
	return false;
}

/**
 * Replace minimum points variable with actual miniumum points
 *
 * @since 7.0.2
 *
 * @param  string $content
 * @param  array  $mlw_quiz_array
 * @return string $content
 */
function qsm_variable_minimum_points( $content, $mlw_quiz_array ) {
	if ( isset( $mlw_quiz_array['minimum_possible_points'] ) ) {
		$min_points = $mlw_quiz_array['minimum_possible_points'];
		$min_points = qsm_is_allow_score_roundoff() ? round( $min_points ) : round( $min_points, 2 );
		$content = str_replace( '%MINIMUM_POINTS%', $min_points, $content );
	}
	return $content;
}

/**
 * Replace question title variable with actual question title
 *
 * @since 7.3.6
 *
 * @param  string $question
 * @param  string $question_type
 * @param  string $new_question_title
 * @param  int    $question_id
 * @return string $question_display
 */
function qsm_varibale_question_title_func( $question, $question_type = '', $new_question_title = '', $question_id = 0 ) {
	$question_title = $question;
	global $wp_embed, $mlwQuizMasterNext, $qmn_total_questions;
	$question_title    = $wp_embed->run_shortcode( $question_title );
	$question_title    = preg_replace( '/\s*[a-zA-Z\/\/:\.]*youtube.com\/watch\?v=([a-zA-Z0-9\-_]+)([a-zA-Z0-9\/\*\-\_\?\&\;\%\=\.]*)/i', '<iframe width="420" height="315" src="//www.youtube.com/embed/$1" frameborder="0" allowfullscreen></iframe>', $question_title );
	$polar_extra_class = '';
	$question_display  = '';

	$qmn_quiz_options = $mlwQuizMasterNext->quiz_settings->get_quiz_options();

	if ( $question_id ) {
		$featureImageID = $mlwQuizMasterNext->pluginHelper->get_question_setting( $question_id, 'featureImageID' );
		if ( $featureImageID && isset( $qmn_quiz_options->show_question_featured_image_in_result ) && 1 === intval( $qmn_quiz_options->show_question_featured_image_in_result ) ) {
			$question_display .= '<div class="qsm-featured-image">' . wp_get_attachment_image( $featureImageID, apply_filters( 'qsm_filter_feature_image_size', 'full', $question_id ) ) . '</div>';
		}
	}

	if ( '' !== $new_question_title ) {
		$new_question_title = $mlwQuizMasterNext->pluginHelper->qsm_language_support( htmlspecialchars_decode( $new_question_title, ENT_QUOTES ), "Question-{$question_id}", 'QSM Questions' );
		$question_display  .= "<div class='mlw_qmn_new_question'>" . esc_html( $new_question_title ) . '</div>';
		$polar_extra_class .= ' qsm_remove_bold';
	}
	$question_display .= "<div class='mlw_qmn_question' >" . do_shortcode(  $question_title  ) . '</div>';

	return wp_kses_post( $question_display );
}

/**
 * Replaces %QSM_START_QUIZ_DATE% and %QSM_END_QUIZ_DATE% with the quiz's
 * scheduled start/end date-time, formatted using the site's date/time settings.
 */
function qsm_variable_start_end_quiz_time( $content, $mlw_quiz_array ) {
	$has_start = strpos( $content, '%QSM_START_QUIZ_DATE%' ) !== false;
	$has_end   = strpos( $content, '%QSM_END_QUIZ_DATE%' ) !== false;

	if ( ! $has_start && ! $has_end ) {
		return $content;
	}

	global $mlwQuizMasterNext;
	$date_format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

	if ( $has_start ) {
		$start_time_raw = '';
		if ( isset( $mlw_quiz_array['scheduled_time_start'] ) && '' !== $mlw_quiz_array['scheduled_time_start'] ) {
			$start_time_raw = $mlw_quiz_array['scheduled_time_start'];
		} else {
			$quiz_options = $mlwQuizMasterNext->pluginHelper->get_quiz_setting( 'quiz_options', array() );
			if ( isset( $quiz_options['scheduled_time_start'] ) ) {
				$start_time_raw = $quiz_options['scheduled_time_start'];
			}
		}
		$start_formatted = '';
		if ( '' !== $start_time_raw ) {
			$timestamp = strtotime( $start_time_raw );
			if ( $timestamp ) {
				$start_formatted = date_i18n( $date_format, $timestamp );
			}
		}
		$content = str_replace( '%QSM_START_QUIZ_DATE%', $start_formatted, $content );
	}

	if ( $has_end ) {
		$end_time_raw = '';
		if ( isset( $mlw_quiz_array['scheduled_time_end'] ) && '' !== $mlw_quiz_array['scheduled_time_end'] ) {
			$end_time_raw = $mlw_quiz_array['scheduled_time_end'];
		} else {
			$quiz_options = $mlwQuizMasterNext->pluginHelper->get_quiz_setting( 'quiz_options', array() );
			if ( isset( $quiz_options['scheduled_time_end'] ) ) {
				$end_time_raw = $quiz_options['scheduled_time_end'];
			}
		}
		$end_formatted = '';
		if ( '' !== $end_time_raw ) {
			$timestamp = strtotime( $end_time_raw );
			if ( $timestamp ) {
				$end_formatted = date_i18n( $date_format, $timestamp );
			}
		}
		$content = str_replace( '%QSM_END_QUIZ_DATE%', $end_formatted, $content );
	}

	return $content;
}

/**
 * Replaces %QSM_ADMIN_EMAIL% with the site's administrator email address.
 */
function qsm_variable_admin_email( $content, $mlw_quiz_array ) {
	if ( strpos( $content, '%QSM_ADMIN_EMAIL%' ) === false ) {
		return $content;
	}
	$admin_email = esc_html( get_option( 'admin_email', '' ) );
	return str_replace( '%QSM_ADMIN_EMAIL%', $admin_email, $content );
}