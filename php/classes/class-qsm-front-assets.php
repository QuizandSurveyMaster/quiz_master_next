<?php
/**
 * Decides which front-end assets a page needs, so QSM only loads what a rendered quiz uses.
 *
 * - MathJax loads only for a quiz whose content contains math (auto-detected).
 * - Core quiz assets load only on pages that render a quiz.
 * - A quiz theme's enqueue callback runs only for quizzes that use that theme.
 * - Add-ons get `qsm_enqueue_quiz_assets` ( $quiz_id, $quiz_options ), fired once per quiz that is
 *   rendered on the page, so they can enqueue only for quizzes that use them.
 *
 * @package QSM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Front-end asset gating for QSM.
 */
class QSM_Front_Assets {

	/**
	 * Quiz IDs `qsm_enqueue_quiz_assets` has already fired for in this request.
	 *
	 * @var array
	 */
	private static $enqueued_quizzes = array();

	/**
	 * Per-request cache of the MathJax decision, keyed by quiz ID.
	 *
	 * @var array
	 */
	private static $mathjax_cache = array();

	/**
	 * Per-request cache of quiz IDs found in the current page.
	 *
	 * @var array|null
	 */
	private static $page_quiz_ids = null;

	/**
	 * Enqueue callbacks each quiz theme registered on `qsm_enqueue_script_style`, keyed by theme folder.
	 *
	 * @var array
	 */
	private static $theme_callbacks = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		// After add-ons' own wp_enqueue_scripts callbacks (priority 10) so their handles exist.
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_for_page_quizzes' ), 20 );
	}

	/**
	 * Whether QSM front-end assets should load on every page, as they did before 11.x.
	 * Escape hatch for sites that inject quizzes in a way the plugin cannot see in advance.
	 *
	 * @return bool
	 */
	public static function load_everywhere() {
		return (bool) apply_filters( 'qsm_load_front_assets_everywhere', false );
	}

	/**
	 * Quiz IDs the current page renders, found before output starts: post content shortcodes,
	 * QSM blocks and Elementor data. Quizzes added any other way (widgets, popups, builders that
	 * render late) still get their assets when the quiz renders, just printed in the footer.
	 *
	 * @return int[]
	 */
	public static function get_page_quiz_ids() {
		if ( null !== self::$page_quiz_ids ) {
			return self::$page_quiz_ids;
		}
		$ids = array();
		if ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof WP_Post ) {
				$ids = self::find_quiz_ids( (string) $post->post_content );
				if ( empty( $ids ) && 'qsm_quiz' === $post->post_type ) {
					$quiz_id = intval( get_post_meta( $post->ID, 'quiz_id', true ) );
					if ( $quiz_id ) {
						$ids[] = $quiz_id;
					}
				}
				$elementor_data = get_post_meta( $post->ID, '_elementor_data', true );
				if ( is_string( $elementor_data ) && '' !== $elementor_data ) {
					$ids = array_merge( $ids, self::find_quiz_ids( wp_unslash( $elementor_data ) ) );
				}
			}
		}
		/**
		 * Filters the quiz IDs QSM treats as present on the current page (assets load in the head).
		 *
		 * @param int[] $ids Quiz IDs.
		 */
		$ids                 = apply_filters( 'qsm_page_quiz_ids', $ids );
		self::$page_quiz_ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ) ) ) );
		return self::$page_quiz_ids;
	}

	/**
	 * Find quiz IDs in a piece of content.
	 *
	 * @param string $content Post content or builder data.
	 * @return int[]
	 */
	public static function find_quiz_ids( $content ) {
		$ids = array();
		if ( '' === $content ) {
			return $ids;
		}
		// [qsm quiz=1], [mlw_quizmaster quiz="1"], also as JSON-escaped text inside builder data.
		if ( preg_match_all( '/\[(?:qsm|mlw_quizmaster)\s[^\]]*?quiz\s*=\s*(?:\\\\?["\'])?(\d+)/i', $content, $matches ) ) {
			$ids = array_merge( $ids, $matches[1] );
		}
		// QSM block: <!-- wp:qsm/main-block {"quizID":1} -->.
		if ( preg_match_all( '/wp:qsm\/[a-z-]+\s+\{[^}]*"quizID"\s*:\s*"?(\d+)/i', $content, $matches ) ) {
			$ids = array_merge( $ids, $matches[1] );
		}
		// QSM Elementor widget stores the quiz as "quiz_id"/"qsm_quiz" in its settings.
		if ( false !== strpos( $content, 'qsm' ) && preg_match_all( '/"(?:qsm_quiz|quiz_id|quiz)"\s*:\s*"?(\d+)"?/i', $content, $matches ) ) {
			$ids = array_merge( $ids, $matches[1] );
		}
		return array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
	}

	/**
	 * Whether the current page renders a quiz (or the site opted into loading assets everywhere).
	 *
	 * @return bool
	 */
	public static function page_has_quiz() {
		return self::load_everywhere() || ! empty( self::get_page_quiz_ids() ) || self::page_has_result_shortcode();
	}

	/**
	 * Whether the current page's content has a [qsm_result] shortcode (styled by the quiz assets).
	 *
	 * @return bool
	 */
	public static function page_has_result_shortcode() {
		$post = is_singular() ? get_queried_object() : null;
		return $post instanceof WP_Post && false !== strpos( (string) $post->post_content, '[qsm_result' );
	}

	/**
	 * Whether the current singular page's own content contains math.
	 *
	 * @return bool
	 */
	public static function page_content_has_math() {
		static $has_math = null;
		if ( null === $has_math ) {
			$post     = ( did_action( 'wp' ) && is_singular() ) ? get_queried_object() : null;
			$has_math = $post instanceof WP_Post && self::text_has_math( (string) $post->post_content );
		}
		return $has_math;
	}

	/**
	 * On wp_enqueue_scripts: fire the per-quiz asset action for quizzes found in the page, so their
	 * add-on assets are printed in the head.
	 */
	public static function enqueue_for_page_quizzes() {
		foreach ( self::get_page_quiz_ids() as $quiz_id ) {
			$options = self::get_quiz_options( $quiz_id );
			if ( $options ) {
				self::enqueue_for_quiz( $options );
			}
		}
	}

	/**
	 * Fire `qsm_enqueue_quiz_assets` once for a quiz. Called for quizzes found in the page and again
	 * by both renderers when a quiz renders, so quizzes in widgets, popups and builders are covered.
	 *
	 * @param object $quiz_options Quiz options (a row of mlw_quizzes, plus settings).
	 */
	public static function enqueue_for_quiz( $quiz_options ) {
		if ( ! is_object( $quiz_options ) || empty( $quiz_options->quiz_id ) ) {
			return;
		}
		$quiz_id = intval( $quiz_options->quiz_id );
		if ( isset( self::$enqueued_quizzes[ $quiz_id ] ) ) {
			return;
		}
		self::$enqueued_quizzes[ $quiz_id ] = true;

		/**
		 * Enqueue front-end assets for one quiz that is on the page.
		 *
		 * Add-ons should enqueue here instead of on `wp_enqueue_scripts`, and only when the quiz
		 * uses the add-on. Fires once per quiz per request: during `wp_enqueue_scripts` for quizzes
		 * QSM finds in the page content (assets go in the head), otherwise when the quiz renders
		 * (assets print in the footer).
		 *
		 * @since 11.4.0
		 * @param int    $quiz_id      Quiz ID.
		 * @param object $quiz_options Quiz options. `quiz_settings` is the serialized settings array.
		 *                             In the head pass these are the stored options; filters such as
		 *                             `qsm_quiz_option_before` have not run yet, and the action does
		 *                             not fire again at render for the same quiz.
		 */
		do_action( 'qsm_enqueue_quiz_assets', $quiz_id, $quiz_options );
	}

	/**
	 * Load a quiz's options in the same shape QSM_Quiz_Settings::get_quiz_options() returns (the
	 * mlw_quizzes row merged with its leaderboard, text and option settings), without calling
	 * prepare_quiz(), which would switch the global "current quiz".
	 *
	 * @param int $quiz_id Quiz ID.
	 * @return object|null Null when the quiz doesn't exist or is deleted.
	 */
	public static function get_quiz_options( $quiz_id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mlw_quizzes WHERE quiz_id = %d AND deleted = 0", intval( $quiz_id ) ), ARRAY_A );
		if ( ! is_array( $row ) ) {
			return null;
		}
		$settings = isset( $row['quiz_settings'] ) ? qsm_unserialize_no_objects( $row['quiz_settings'] ) : array();
		if ( is_array( $settings ) ) {
			foreach ( array( 'quiz_leaderboards', 'quiz_text', 'quiz_options' ) as $section ) {
				$values = isset( $settings[ $section ] ) ? qsm_unserialize_no_objects( $settings[ $section ] ) : array();
				if ( is_array( $values ) ) {
					if ( 'quiz_options' === $section ) {
						unset( $values['quiz_name'] );
					}
					$row = array_merge( $row, $values );
				}
			}
		}
		return (object) $row;
	}

	/**
	 * Whether MathJax should load for a quiz.
	 *
	 * "Disable math formulas" off now means auto-detect: MathJax loads when the quiz's questions,
	 * answers or texts contain TeX/MathML. Detection errs toward loading.
	 *
	 * @param object $quiz_options Quiz options.
	 * @return bool
	 */
	public static function quiz_needs_mathjax( $quiz_options ) {
		if ( ! is_object( $quiz_options ) ) {
			return false;
		}
		if ( isset( $quiz_options->disable_mathjax ) && 1 == $quiz_options->disable_mathjax ) {
			return false;
		}
		$quiz_id = isset( $quiz_options->quiz_id ) ? intval( $quiz_options->quiz_id ) : 0;
		if ( ! isset( self::$mathjax_cache[ $quiz_id ] ) ) {
			// The page's own content counts too: MathJax typesets the whole document, and before this
			// change any page with a quiz loaded it, so TeX in the post body next to a quiz rendered.
			self::$mathjax_cache[ $quiz_id ] = self::page_content_has_math() || self::quiz_has_math( $quiz_options );
		}
		/**
		 * Filters whether MathJax loads for a quiz. Return true to always load it.
		 *
		 * @param bool   $needs        Auto-detected result.
		 * @param object $quiz_options Quiz options.
		 */
		return (bool) apply_filters( 'qsm_quiz_needs_mathjax', self::$mathjax_cache[ $quiz_id ], $quiz_options );
	}

	/**
	 * Value to pass to the quiz JS as `disable_mathjax`: 1 when MathJax is not loaded, so the
	 * scripts don't try to typeset.
	 *
	 * @param object $quiz_options Quiz options.
	 * @return int
	 */
	public static function js_disable_mathjax( $quiz_options ) {
		return self::quiz_needs_mathjax( $quiz_options ) ? 0 : 1;
	}

	/**
	 * Enqueue MathJax for a quiz if it needs it.
	 *
	 * @param object $quiz_options Quiz options.
	 * @param string $url          Script URL.
	 * @param string $version      Script version.
	 * @param string $config       Inline config printed before the script.
	 * @return bool Whether MathJax was enqueued.
	 */
	public static function maybe_enqueue_mathjax( $quiz_options, $url, $version, $config ) {
		if ( ! self::quiz_needs_mathjax( $quiz_options ) ) {
			return false;
		}
		wp_enqueue_script( 'math_jax', $url, array(), $version, true );
		if ( ! wp_scripts()->get_data( 'math_jax', 'before' ) ) {
			wp_add_inline_script( 'math_jax', $config, 'before' );
		}
		return true;
	}

	/**
	 * Whether any text in the quiz (settings, texts, questions, answers) contains math markup.
	 *
	 * @param object $quiz_options Quiz options.
	 * @return bool
	 */
	private static function quiz_has_math( $quiz_options ) {
		global $wpdb;
		$strings = array();
		self::collect_strings( (array) $quiz_options, $strings );
		if ( self::strings_have_math( $strings ) ) {
			return true;
		}

		$quiz_id = isset( $quiz_options->quiz_id ) ? intval( $quiz_options->quiz_id ) : 0;
		if ( ! $quiz_id ) {
			return false;
		}
		// Questions can sit on the quiz's pages while belonging to another quiz (question bank).
		$question_ids = array();
		$settings     = isset( $quiz_options->quiz_settings ) ? qsm_unserialize_no_objects( $quiz_options->quiz_settings ) : array();
		$pages        = is_array( $settings ) && isset( $settings['pages'] ) ? qsm_unserialize_no_objects( $settings['pages'] ) : array();
		if ( is_array( $pages ) ) {
			foreach ( $pages as $page ) {
				if ( is_array( $page ) ) {
					foreach ( $page as $question_id ) {
						if ( is_scalar( $question_id ) && intval( $question_id ) > 0 ) {
							$question_ids[] = intval( $question_id );
						}
					}
				}
			}
		}
		$where = $wpdb->prepare( 'quiz_id = %d AND deleted = 0', $quiz_id );
		if ( ! empty( $question_ids ) ) {
			$where = '(' . $where . ') OR question_id IN (' . implode( ',', array_unique( $question_ids ) ) . ')';
		}
		$rows = $wpdb->get_results( "SELECT question_name, answer_array, question_answer_info, comments, hints, question_settings FROM {$wpdb->prefix}mlw_questions WHERE {$where}", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is prepared and the IN list is intval'd.
		foreach ( (array) $rows as $row ) {
			$strings = array();
			self::collect_strings( $row, $strings );
			if ( self::strings_have_math( $strings ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Flatten a value (arrays, objects, serialized strings) into its strings.
	 *
	 * @param mixed $value Value.
	 * @param array $out   Collected strings.
	 * @param int   $depth Recursion guard.
	 */
	private static function collect_strings( $value, &$out, $depth = 0 ) {
		if ( $depth > 6 ) {
			return;
		}
		if ( is_string( $value ) ) {
			if ( is_serialized( $value ) ) {
				$unserialized = @unserialize( trim( $value ), array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
				if ( false !== $unserialized || 'b:0;' === trim( $value ) ) {
					self::collect_strings( $unserialized, $out, $depth + 1 );
					return;
				}
			}
			$out[] = $value;
		} elseif ( is_array( $value ) || is_object( $value ) ) {
			foreach ( (array) $value as $item ) {
				self::collect_strings( $item, $out, $depth + 1 );
			}
		}
	}

	/**
	 * Whether any of the strings contain math markup.
	 *
	 * @param string[] $strings Strings.
	 * @return bool
	 */
	public static function strings_have_math( $strings ) {
		foreach ( $strings as $string ) {
			if ( self::text_has_math( $string ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a string contains TeX or MathML that MathJax would render: \( \) or \[ \] delimiters,
	 * $$...$$, inline $...$ (the configured inline delimiter), \begin{...}, [latex] or <math>.
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	public static function text_has_math( $text ) {
		if ( ! is_string( $text ) || '' === $text ) {
			return false;
		}
		if ( false === strpos( $text, '\\' ) && false === strpos( $text, '$' ) && false === strpos( $text, '`' ) && false === stripos( $text, 'latex' ) && false === stripos( $text, '<math' ) && false === stripos( $text, '&lt;math' ) ) {
			return false;
		}
		$patterns = array(
			'/\\\\[(\[]/',                       // \( or \[ (also matches \\( as stored escaped).
			'/\$\$/',                            // $$ display math.
			'/\\\\begin\s*\{/',                  // \begin{equation}.
			'/\[\/?latex/i',                     // [latex] shortcode.
			'/(?:<|&lt;)math[\s>&]/i',           // MathML.
			'/`[^`\n]+`/',                       // AsciiMath (the new renderer's MathJax 2 config parses it).
			// Inline $...$: any unescaped pair, as MathJax itself matches it. "$5 and $10" counts too,
			// because MathJax would typeset it; detection must not skip what MathJax would render.
			'/(?<![\\\\$])\$(?!\$)[^$]+?(?<!\\\\)\$/',
		);
		foreach ( $patterns as $pattern ) {
			if ( preg_match( $pattern, $text ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Load a quiz theme's functions.php and remember which `qsm_enqueue_script_style` callbacks it adds.
	 *
	 * @param string $theme_folder Theme folder name (plugin directory), e.g. qsm-theme-fortune.
	 */
	public static function load_theme_functions( $theme_folder ) {
		$theme_folder = (string) $theme_folder;
		if ( '' === $theme_folder || 'default' === $theme_folder ) {
			return;
		}
		$file = QSM_THEME_PATH . $theme_folder . '/functions.php';
		if ( ! file_exists( $file ) ) {
			return;
		}
		$before = self::hook_callbacks( 'qsm_enqueue_script_style' );
		include_once $file;
		$added = array_diff_key( self::hook_callbacks( 'qsm_enqueue_script_style' ), $before );
		if ( ! empty( $added ) ) {
			self::$theme_callbacks[ $theme_folder ] = $added;
		}
	}

	/**
	 * Fire `qsm_enqueue_script_style` for a quiz with only that quiz's theme callbacks attached.
	 *
	 * Each quiz theme hooks this action unconditionally once its functions.php is loaded, so before
	 * this every theme used earlier in the request also enqueued its CSS and JS for later quizzes.
	 *
	 * @param object $quiz_options Quiz options.
	 * @param string $theme_folder Theme folder this quiz uses.
	 */
	public static function do_quiz_theme_action( $quiz_options, $theme_folder ) {
		$removed = array();
		foreach ( self::$theme_callbacks as $folder => $callbacks ) {
			if ( $folder === $theme_folder ) {
				continue;
			}
			foreach ( $callbacks as $callback ) {
				if ( remove_action( 'qsm_enqueue_script_style', $callback['function'], $callback['priority'] ) ) {
					$removed[] = $callback;
				}
			}
		}
		do_action( 'qsm_enqueue_script_style', $quiz_options );
		foreach ( $removed as $callback ) {
			add_action( 'qsm_enqueue_script_style', $callback['function'], $callback['priority'], $callback['accepted_args'] );
		}
	}

	/**
	 * Current callbacks on a hook, keyed by priority and WP's callback id.
	 *
	 * @param string $hook Hook name.
	 * @return array
	 */
	private static function hook_callbacks( $hook ) {
		global $wp_filter;
		$list = array();
		if ( empty( $wp_filter[ $hook ] ) || ! is_object( $wp_filter[ $hook ] ) ) {
			return $list;
		}
		foreach ( $wp_filter[ $hook ]->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $id => $callback ) {
				$list[ $priority . '|' . $id ] = array(
					'function'      => $callback['function'],
					'accepted_args' => $callback['accepted_args'],
					'priority'      => $priority,
				);
			}
		}
		return $list;
	}
}

QSM_Front_Assets::init();
