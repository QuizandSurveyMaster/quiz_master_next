<?php
/**
 * QSM New Pagination Rendering Class
 *
 * Handles both manual and automatic pagination modes with template-based rendering
 * This is the new implementation that doesn't interfere with existing system
 *
 * @package QSM
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * QSM_New_Pagination_Renderer class
 *
 * Manages pagination logic and template rendering for quizzes using new system
 */
class QSM_New_Pagination_Renderer {

	/**
	 * Quiz options
	 *
	 * @var object
	 */
	public $options;

	/**
	 * Quiz data
	 *
	 * @var array
	 */
	private $quiz_data;

	/**
	 * Questions array
	 *
	 * @var array
	 */
	private $questions;

	/**
	 * Pages array
	 *
	 * @var array
	 */
	private $pages;
	
	/**
	 * Question pages array
	 *
	 * @var array
	 */
	private $qpages = array();

	/**
	 * Per-page question limit, keyed by page position. 0 = show all.
	 *
	 * @var array
	 */
	private $page_limits = array();

	/**
	 * Global per-page cap derived from "Questions Per Page" when the
	 * "apply_pagination_to_manual_pages" option is on. 0 = no global cap.
	 *
	 * @var int
	 */
	private $manual_page_cap = 0;

	/**
	 * Quiz settings
	 *
	 * @var array
	 */
	private $quiz_settings;

	/**
	 * Quiz options
	 *
	 * @var object
	 */
	private $quiz_options;

	/**
	 * Contact fields
	 *
	 * @var array
	 */
	private $contact_fields;

	/**
	 * Quiz texts
	 *
	 * @var array
	 */
	private $quiz_texts;
	
	/**
	 * Randomness order
	 *
	 * @var array
	 */
	private $randomness_order;

	/**
	 * Shortcode arguments
	 *
	 * @var array
	 */
	private $shortcode_args;

	/**
	 * Actions registered by this instance (for cleanup to support multiple quizzes per page)
	 *
	 * @var array
	 */
	private $registered_hooks = array();

	/**
	 * Cached result of is_single_page_layout() (null until first computed).
	 *
	 * @var bool|null
	 */
	private $single_page_layout = null;

	/**
	 * Whether a separate last page was registered for this render.
	 *
	 * @var bool
	 */
	private $has_last_page = false;

	/**
	 * Register an action and track it so it can be unregistered after render().
	 *
	 * Why: each renderer instance hooks onto global actions. Without cleanup,
	 * a second quiz on the same page would trigger the first quiz's callbacks too,
	 * duplicating content across forms.
	 */
	private function track_add_action( $hook, $method, $priority, $accepted_args = 1 ) {
		add_action( $hook, array( $this, $method ), $priority, $accepted_args );
		$this->registered_hooks[] = array( $hook, $method, $priority );
	}

	/**
	 * Remove all actions registered by this instance during render().
	 */
	private function unregister_quiz_elements() {
		foreach ( $this->registered_hooks as $h ) {
			remove_action( $h[0], array( $this, $h[1] ), $h[2] );
		}
		$this->registered_hooks = array();
	}

	/**
	 * Constructor
	 *
	 * @param object $options Quiz options
	 * @param array  $quiz_data Quiz data
	 * @param array  $shortcode_args Shortcode arguments
	 */
	public function __construct( $options, $quiz_data, $shortcode_args ) {
		global $mlwQuizMasterNext;
		$this->options          = $options;
		$this->quiz_data        = $quiz_data;
		$this->shortcode_args   = $shortcode_args;
		// Security (PHP Object Injection): quiz settings hold Contributor-editable values,
		// so unserialize them without allowing objects.
		$this->quiz_settings    = qsm_unserialize_no_objects( $options->quiz_settings );
		$this->quiz_options     = (object) qsm_unserialize_no_objects( $this->quiz_settings['quiz_options'] );
		// When "apply to manual pages" is on with a "Questions Per Page" value, render the
		// manual pages and cap each one. This zeroes pagination so setup/render below take
		// the manual path; the stashed cap is applied in apply_page_question_limit().
		$this->quiz_options     = qsm_apply_manual_pagination_override( $this->quiz_options );
		$this->manual_page_cap  = isset( $this->quiz_options->qsm_manual_page_cap ) ? intval( $this->quiz_options->qsm_manual_page_cap ) : 0;
		$this->quiz_texts       = (object) qsm_unserialize_no_objects( $this->quiz_settings['quiz_text'] );
		$this->contact_fields   = isset( $this->quiz_settings['contact_form'] ) ? qsm_unserialize_no_objects( $this->quiz_settings['contact_form'] ) : array();
		$this->pages            = isset( $this->quiz_settings['pages'] ) ? qsm_unserialize_no_objects( $this->quiz_settings['pages'] ) : array();
		$qpages                 = isset( $this->quiz_settings['qpages'] ) ? qsm_unserialize_no_objects( $this->quiz_settings['qpages'] ) : array();
		if ( ! empty( $qpages ) ) {
			foreach ( $qpages as $key => $qpage ) {
				unset( $qpage['questions'] );
				// Per-page question limit, keyed by page position to match $this->pages.
				$this->page_limits[ $key ] = isset( $qpage['question_limit'] ) ? intval( $qpage['question_limit'] ) : 0;
				if ( isset( $qpage['id'] ) ) {
					$this->qpages[ $qpage['id'] ] = $qpage;
				}
			}
		}
		$this->randomness_order = $mlwQuizMasterNext->pluginHelper->qsm_get_randomization_modes( $this->quiz_options->randomness_order );
		
		// Ensure quiz_data has required fields
		if ( ! isset( $this->quiz_data['quiz_id'] ) ) {
			if ( isset( $this->options->quiz_id ) ) {
				$this->quiz_data['quiz_id'] = $this->options->quiz_id;
			} else {
				throw new Exception( __('Quiz ID not found in options or quiz_data', 'quiz-master-next') );
			}
		}
		
		$this->load_questions();
		$this->fallback_pages_from_questions();
		$this->setup_pages();
		$this->normalize_qpages();
	}

	/**
	 * Make sure every page that gets rendered has a qpages entry.
	 *
	 * `pages` and `qpages` are separate quiz settings and can drift apart — a quiz
	 * saved before qpages carried ids, or pages added through the qsm_display_pages
	 * filter. The page markup falls back to the page position for data-pid (see
	 * render_quiz_pages()), so such a page is rendered with a pid that has no entry
	 * in the qpages payload handed to the front end, and JS reading its settings
	 * (the page timer) reads them off undefined. Backfill a timer-less entry for
	 * those pages so every rendered data-pid resolves.
	 */
	private function normalize_qpages() {
		if ( ! is_array( $this->qpages ) ) {
			$this->qpages = array();
		}
		// Auto pagination identifies its pages by data-apid, not data-pid.
		if ( ! is_array( $this->pages ) || $this->quiz_options->pagination > 0 ) {
			return;
		}
		foreach ( $this->pages as $index => $page ) {
			// Same key, lookup and fallback the page markup uses.
			$position = intval( $index ) + 1;
			$qpage    = isset( $this->qpages[ $position ] ) ? $this->qpages[ $position ] : array();
			$qpage_id = isset( $qpage['id'] ) ? $qpage['id'] : $position;
			if ( ! isset( $this->qpages[ $qpage_id ] ) ) {
				$this->qpages[ $qpage_id ] = array(
					'id'               => $qpage_id,
					'pagetimer'        => 0,
					'pagetimer_second' => 0,
				);
			}
		}
	}

	/**
	 * Use the quiz's questions as a single page when `pages` holds no questions.
	 *
	 * `pages` is only written when the Questions tab is saved, so a question added but
	 * not saved yet (or a quiz from an older import) has questions with an empty `pages`
	 * setting. The legacy renderer and grading (QSM_Questions::load_questions_by_pages())
	 * already fall back to the quiz's questions in that case; do the same here.
	 * Pages that list at least one question, even an unpublished or deleted one, are
	 * left untouched.
	 */
	private function fallback_pages_from_questions() {
		if ( is_array( $this->pages ) ) {
			foreach ( $this->pages as $page ) {
				if ( is_array( $page ) && ! empty( $page ) ) {
					return;
				}
			}
		}
		if ( empty( $this->questions ) || ! is_array( $this->questions ) ) {
			return;
		}
		$this->pages = array( array_map( 'intval', array_keys( $this->questions ) ) );
	}

	/**
	 * Load questions for the quiz
	 * Enhanced with category support, question limiting, and proper filters
	 */
	private function load_questions() {
		global $mlwQuizMasterNext, $wpdb;
		
		try {
			$quiz_id = intval( $this->quiz_data['quiz_id'] );
			
			// Get questions directly from database
			$order_by_sql = 'ORDER BY question_order ASC';
			
			// Check if questions should be randomized
			if ( in_array( 'questions', $this->randomness_order, true ) || in_array( 'pages', $this->randomness_order, true ) ) {
				$order_by_sql = 'ORDER BY RAND()';
			}
			
			$questions_query = $wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}mlw_questions WHERE quiz_id = %d AND deleted = 0 {$order_by_sql}",
				$quiz_id
			);
			
			$questions_results = $wpdb->get_results( $questions_query, ARRAY_A );
			
			// Format questions array
			$this->questions = array();
			if ( $questions_results ) {
				foreach ( $questions_results as $question ) {
					// Convert object to array for consistency
					$question_array = (array) $question;
					$question_settings = maybe_unserialize( $question['question_settings'] );
					if ( ! isset( $question_settings['isPublished'] ) || 1 === intval( $question_settings['isPublished'] ) ) {
						$this->questions[ $question_array['question_id'] ] = $question_array;
					}
				}
			}
		} catch ( Exception $e ) {
			// Fallback to empty array
			$this->questions = array();
		}
	}

	/**
	 * Setup pages based on quiz configuration
	 */
	private function setup_pages() {
		// If pagination value is greater than 0
		if ( $this->quiz_options->pagination <= 0 ) {
			// Shuffle the questions within each page first (when enabled) so the per-page
			// limit below keeps a random subset; otherwise it keeps the first N in order.
			if ( in_array( 'questions', $this->randomness_order, true ) ) {
				foreach ( $this->pages as &$page ) {
					shuffle( $page );
				}
				unset( $page );
			}
			$this->apply_page_question_limit();
			// Randomize the page order last so each page still maps to its configured limit.
			if ( in_array( 'pages', $this->randomness_order, true ) ) {
				shuffle( $this->pages );
			}
			// "Limit Number of Questions" is a quiz-wide cap, not a per-page one, so it has
			// to be applied here too -- create_auto_pagination() (the pagination > 0 branch)
			// is the only other place it is honoured.
			$this->apply_total_question_limit();
		} else {
			$this->create_auto_pagination();
		}
	}

	/**
	 * Limit the number of questions shown on each manually-created page.
	 *
	 * Applied after the in-page question shuffle so, when "Randomize questions" is on,
	 * the first N of the shuffled page are kept; otherwise the first N in editor order.
	 * Pages with a limit of 0 (or none configured) are left unchanged.
	 */
	private function apply_page_question_limit() {
		if ( ! is_array( $this->pages ) || ! empty( $this->quiz_options->question_per_category ) ) {
			return;
		}
		// Nothing to do without per-page limits or a global cap from "Questions Per Page".
		if ( empty( $this->page_limits ) && $this->manual_page_cap <= 0 ) {
			return;
		}
		foreach ( $this->pages as $page_index => &$page ) {
			if ( ! is_array( $page ) ) {
				continue;
			}
			// A page's own "Limit questions" wins; otherwise fall back to the global cap.
			$page_limit = isset( $this->page_limits[ $page_index ] ) ? intval( $this->page_limits[ $page_index ] ) : 0;
			if ( $page_limit <= 0 ) {
				$page_limit = $this->manual_page_cap;
			}
			if ( $page_limit > 0 && count( $page ) > $page_limit ) {
				$page = array_slice( $page, 0, $page_limit );
			}
		}
		unset( $page );
	}

	/**
	 * Apply the quiz-wide "Limit Number of Questions" cap to the manual pages.
	 *
	 * The pagination > 0 branch caps in create_auto_pagination(); this is the manual-pages
	 * equivalent, and it deliberately mirrors that branch rather than truncating page by
	 * page: the candidates are flattened across every page first, so when randomization is
	 * on the subset is sampled from the whole quiz instead of a prefix of page one.
	 *
	 * Unlike apply_page_question_limit(), this runs even when question_per_category is set.
	 * The manual branch performs no category selection at all, so there is nothing for the
	 * cap to conflict with -- and the paginated branch likewise applies the cap after its
	 * category filtering.
	 *
	 * Pages keep their array keys so the positional $this->qpages lookup in
	 * render_question_pages() still resolves.
	 */
	private function apply_total_question_limit() {
		if ( ! is_array( $this->pages ) || empty( $this->pages ) ) {
			return;
		}

		$question_amount = isset( $this->shortcode_args['question_amount'] ) ? intval( $this->shortcode_args['question_amount'] ) : 0;
		$max_questions   = 0;
		if ( 0 !== $question_amount ) {
			$max_questions = $question_amount;
		} elseif ( isset( $this->quiz_options->question_from_total ) ) {
			$max_questions = intval( $this->quiz_options->question_from_total );
		}
		if ( $max_questions <= 0 ) {
			return;
		}

		// Only questions that survived load_questions() can render, so a page entry left
		// behind by a deleted or unpublished question must not consume a slot.
		$known = ( is_array( $this->questions ) && ! empty( $this->questions ) ) ? array_map( 'intval', array_keys( $this->questions ) ) : array();

		$candidates = array();
		foreach ( $this->pages as $page ) {
			if ( ! is_array( $page ) ) {
				continue;
			}
			foreach ( $page as $question_id ) {
				$question_id = intval( $question_id );
				if ( empty( $known ) || in_array( $question_id, $known, true ) ) {
					$candidates[] = $question_id;
				}
			}
		}
		$candidates = array_values( array_unique( $candidates ) );
		if ( count( $candidates ) <= $max_questions ) {
			return;
		}

		$randomized = in_array( 'questions', $this->randomness_order, true ) || in_array( 'pages', $this->randomness_order, true );
		$kept       = array();

		if ( $randomized ) {
			// Reuse the selection this visitor has already been shown, the way
			// create_auto_pagination() does -- re-rolling on every render would let a second
			// render (another tab, a reload) replace the question_ids cookie that
			// check_answers() grades against, so questions the taker answered would be
			// dropped from the score.
			if ( isset( $_COOKIE[ 'question_ids_' . intval( $this->quiz_data['quiz_id'] ) ] ) ) {
				$cookie_raw = sanitize_text_field( wp_unslash( $_COOKIE[ 'question_ids_' . intval( $this->quiz_data['quiz_id'] ) ] ) );
				$cookie_raw = preg_replace( '/[^0-9,]/', '', $cookie_raw );
				$cookie_ids = array_filter( array_map( 'intval', explode( ',', $cookie_raw ) ) );
				$kept       = array_values( array_intersect( $cookie_ids, $candidates ) );
			}
			if ( empty( $kept ) ) {
				shuffle( $candidates );
				$kept = $candidates;
			}
		} else {
			$kept = $candidates;
		}
		$kept = array_slice( $kept, 0, $max_questions );

		foreach ( $this->pages as $page_index => $page ) {
			if ( ! is_array( $page ) || empty( $page ) ) {
				// An intentionally question-less page is an interstitial; leave it alone.
				continue;
			}
			$page = array_values( array_intersect( array_map( 'intval', $page ), $kept ) );
			if ( empty( $page ) ) {
				unset( $this->pages[ $page_index ] );
				continue;
			}
			$this->pages[ $page_index ] = $page;
		}

		// Keep $this->questions in step with the pages, the way create_auto_pagination() does,
		// so question counts and the per-question JSON payload only cover what is rendered.
		if ( is_array( $this->questions ) && ! empty( $this->questions ) ) {
			$this->questions = array_filter(
				$this->questions,
				function ( $question_id ) use ( $kept ) {
					return in_array( intval( $question_id ), $kept, true );
				},
				ARRAY_FILTER_USE_KEY
			);
		}
	}

	/**
	 * Create automatic pagination based on questions per page setting
	 * Refactored to use already fetched questions and follow proper filtering order
	 */
	private function create_auto_pagination() {
		global $wpdb;
		
		$questions_per_page = intval( $this->quiz_options->pagination );
		$quiz_id = intval( $this->quiz_data['quiz_id'] );
		$randomness_order = $this->randomness_order;
		$question_amount = isset( $this->shortcode_args['question_amount'] ) ? intval( $this->shortcode_args['question_amount'] ) : 0;
		$question_from_total = isset( $this->quiz_options->question_from_total ) ? intval( $this->quiz_options->question_from_total ) : 0;
		$max_questions = 0;
		if ( 0 !== $question_amount ) {
			$max_questions = $question_amount;
		} elseif ( 0 !== $question_from_total ) {
			$max_questions = $question_from_total;
		}
		
		// Check if multiple category system is enabled
		$multiple_category_system = false;
		$enabled = get_option( 'qsm_multiple_category_enabled' );
		if ( $enabled && 'cancelled' !== $enabled ) {
			$multiple_category_system = true;
		}
		
		// STEP 1: Start with already fetched questions
		$questions = $this->questions;
		
		// STEP 2: Filter out unpublished questions first
		$questions = array_filter(
			$questions,
			function ( $question ) {
				$question_settings = maybe_unserialize( $question['question_settings'] );
				return ! isset( $question_settings['isPublished'] ) || 0 !== intval( $question_settings['isPublished'] );
			}
		);
		
		// Get question IDs for further processing
		$question_ids = array_merge( ...array_values( $this->pages ) );
		
		// STEP 3: Apply category-based filtering
		$exploded_arr = array();
		$categories = isset( $this->quiz_options->randon_category ) ? $this->quiz_options->randon_category : '';
		
		// Check if we need to filter by specific categories
		if ( $categories && ! empty( $this->quiz_options->question_per_category ) ) {
			$exploded_arr = explode( ',', $this->quiz_options->randon_category );
			if ( $multiple_category_system ) {
				$exploded_arr = array_map( 'intval', $exploded_arr );
			}
		}
		
		// Handle manual pages from quiz settings
		$pages = isset( $this->pages ) && is_array( $this->pages ) ? $this->pages : array();
		$total_pages = is_countable( $pages ) ? count( $pages ) : 0;
		
		// Get category question IDs if using multiple category system
		$category_question_ids = array();
		if ( $multiple_category_system && ! empty( $exploded_arr ) ) {
			$term_ids = implode( ', ', $exploded_arr );
			$query = $wpdb->prepare(
				"SELECT DISTINCT question_id FROM {$wpdb->prefix}mlw_question_terms WHERE quiz_id = %d AND term_id IN (%1s)",
				$quiz_id,
				$term_ids
			);
			$question_data = $wpdb->get_results( $query, ARRAY_N );
			foreach ( $question_data as $q_data ) {
				$category_question_ids[] = $q_data[0];
			}
		}
		
		// If manual pages exist, use them to determine question order
		if ( $total_pages > 0 ) {
			$page_question_ids = array();
			for ( $i = 0; $i < $total_pages; $i++ ) {
				foreach ( $pages[ $i ] as $question ) {
					if ( ! empty( $category_question_ids ) ) {
						if ( in_array( intval( $question ), array_map( 'intval', $category_question_ids ), true ) ) {
							$page_question_ids[] = intval( $question );
						}
					} else {
						$page_question_ids[] = intval( $question );
					}
				}
			}
			
			// Filter questions to only include those from pages
			$question_ids = array_intersect( $question_ids, $page_question_ids );
			
			// Apply category-based question limiting
			// Mode 1: Standard question per category limit
			if ( ( '' == $this->quiz_options->limit_category_checkbox || 0 == $this->quiz_options->limit_category_checkbox ) && 0 != $this->quiz_options->question_per_category ) {
				$categories_data = QSM_Questions::get_quiz_categories( $quiz_id );
				$category_ids = ( isset( $categories_data['list'] ) ? array_keys( $categories_data['list'] ) : array() );
				$categories_tree = ( isset( $categories_data['tree'] ) ? $categories_data['tree'] : array() );
				
				if ( ! empty( $category_ids ) ) {
					// Security (CVE-2026-15963): the randon_category quiz option is a
					// user-controlled, comma-separated list of category (term) IDs. Category and
					// question IDs are always integers, so cast every value to a positive int
					// before it is interpolated into the raw SQL IN() lists below — otherwise a
					// Contributor+/Custom+ user can inject SQL via randon_category.
					$term_ids = implode( ',', array_filter( array_map( 'absint', $category_ids ) ) );
					$question_id_str = implode( ',', array_filter( array_map( 'absint', $question_ids ) ) );
					if ( '' !== $this->quiz_options->randon_category ) {
						$term_ids = implode( ',', array_filter( array_map( 'absint', explode( ',', $this->quiz_options->randon_category ) ) ) );
					}
					// Guard against an empty IN() list (e.g. a non-numeric randon_category value),
					// which would otherwise be a SQL syntax error; '0' safely matches no rows.
					$term_ids = '' !== $term_ids ? $term_ids : '0';
					$question_id_str = '' !== $question_id_str ? $question_id_str : '0';

					$tq_ids = $wpdb->get_results(
						"SELECT DISTINCT qt.term_id, qt.question_id
						FROM {$wpdb->prefix}mlw_question_terms AS qt
						WHERE qt.question_id IN ($question_id_str)
							AND qt.term_id IN ($term_ids)
							AND qt.taxonomy = 'qsm_category'
						",
						ARRAY_A
					);
					
					$random = array();
					if ( ! empty( $tq_ids ) ) {
						$term_data = array();
						foreach ( $tq_ids as $key => $val ) {
							$term_data[ $val['term_id'] ][] = $val['question_id'];
						}
						
						// Remove parent categories if using tree structure
						if ( '' === $this->quiz_options->randon_category ) {
							foreach ( $categories_tree as $cat ) {
								if ( ! empty( $cat->children ) ) {
									unset( $term_data[ $cat->term_id ] );
								}
							}
						}
						
						// Randomly select questions from each category (randomness applied later)
						foreach ( $term_data as $tv ) {
							$random = array_merge( $random, array_slice( array_unique( $tv ), 0, intval( $this->quiz_options->question_per_category ) ) );
						}
					}
					$question_ids = array_unique( $random );
				}
			}
			// Mode 2: Advanced category question limit
			elseif ( 1 == $this->quiz_options->limit_category_checkbox 
				&& is_array( qsm_unserialize_no_objects( $this->quiz_options->select_category_question ) )
				&& ! empty( qsm_unserialize_no_objects( $this->quiz_options->select_category_question ) ) ) {
				
				// Security (PHP Object Injection): never instantiate objects from this quiz option.
				$category_question_limit = qsm_unserialize_no_objects( $this->quiz_options->select_category_question );
				$categories_data = QSM_Questions::get_quiz_categories( $quiz_id );
				$category_ids = ( isset( $categories_data['list'] ) ? array_keys( $categories_data['list'] ) : array() );
				
				if ( ! empty( $category_ids ) ) {
					$selected_questions = array();
					$exclude_ids = array( 0 );
					
					foreach ( $category_question_limit['category_select_key'] as $key => $category ) {
						if ( empty( $category ) || empty( $category_question_limit['question_limit_key'][ $key ] ) ) {
							continue;
						}
						
						$limit = intval( $category_question_limit['question_limit_key'][ $key ] );
						
						// Get questions from this category
						$category_questions = array();
						foreach ( $question_ids as $qid ) {
							// Check if question belongs to this category
							$has_term = $wpdb->get_var( $wpdb->prepare(
								"SELECT COUNT(*) FROM {$wpdb->prefix}mlw_question_terms 
								WHERE question_id = %d AND term_id = %d AND taxonomy = 'qsm_category'",
								$qid,
								$category
							) );
							
							if ( $has_term && ! in_array( $qid, $exclude_ids, true ) ) {
								$category_questions[] = $qid;
							}
						}
						
						// Take limited number from this category
						$category_questions = array_slice( $category_questions, 0, $limit );
						$selected_questions = array_merge( $selected_questions, $category_questions );
						$exclude_ids = array_merge( $exclude_ids, $category_questions );
					}
					
					$question_ids = array_unique( $selected_questions );
				}
			}
		} else {
			// No manual pages - apply filter hook for custom question selection
			$question_ids = apply_filters( 'qsm_load_questions_ids', array(), $quiz_id, $this->quiz_options );
			
			// If filter didn't provide question IDs, use all published questions
			if ( empty( $question_ids ) ) {
				$question_ids = array_keys( $questions );
			} else {
				// Filter to only include published questions from the filtered list
				$question_ids = array_intersect( $question_ids, array_keys( $questions ) );
			}
		}
		
		// Apply the main filter hook with same data as before
		$question_ids = apply_filters( 'qsm_load_questions_ids', $question_ids, $quiz_id, $this->quiz_options );
		
		// STEP 4: Apply randomness_order at the end
		if ( in_array( 'questions', $randomness_order, true ) || in_array( 'pages', $randomness_order, true ) ) {
			// Check if we should use cookie to maintain order
			if ( isset( $_COOKIE[ 'question_ids_' . $quiz_id ] ) && empty( $this->quiz_options->question_per_category ) && empty( $this->quiz_options->limit_category_checkbox ) ) {
				$cookie_ids = sanitize_text_field( wp_unslash( $_COOKIE[ 'question_ids_' . $quiz_id ] ) );
				if ( preg_match( "/^\d+(,\d+)*$/", $cookie_ids ) ) {
					$cookie_question_ids = explode( ',', $cookie_ids );
					// Only use cookie IDs that are in our filtered list
					$question_ids = array_intersect( $cookie_question_ids, $question_ids );
				} else {
					// Invalid cookie format, shuffle normally
					$question_ids = QMNPluginHelper::qsm_shuffle_assoc( $question_ids );
				}
			} else {
				// Shuffle questions
				$question_ids = QMNPluginHelper::qsm_shuffle_assoc( $question_ids );
			}
		}
		
		// Apply overall question limit after all filtering/randomization so category filters remain consistent.
		// (This branch only runs when pagination > 0; the manual-pages branch caps in apply_total_question_limit().)
		if ( $max_questions > 0 ) {
			$question_ids = array_slice( $question_ids, 0, $max_questions );
		}
		
		// Reorder questions array based on final question_ids order
		$ordered_questions = array();
		foreach ( $question_ids as $qid ) {
			if ( isset( $questions[ $qid ] ) ) {
				$ordered_questions[ $qid ] = $questions[ $qid ];
			}
		}
		$questions = $ordered_questions;
		
		// Store cookie for randomized questions if needed
		if ( ( in_array( 'questions', $randomness_order, true ) || in_array( 'pages', $randomness_order, true ) )
			&& ! empty( $questions )
			&& ! isset( $_COOKIE[ 'question_ids_' . $quiz_id ] ) ) {
			$question_sql = implode( ',', array_unique( array_keys( $questions ) ) );
			?>
			<script>
				var qsmCookieExpiryQRPOne = new Date();
				qsmCookieExpiryQRPOne.setTime(qsmCookieExpiryQRPOne.getTime() + (365 * 24 * 60 * 60 * 1000)); // Set cookie for 1 year
				var qmsExpiresQRPOne = "expires=" + qsmCookieExpiryQRPOne.toUTCString();
				document.cookie = "question_ids_<?php echo esc_js( $quiz_id ); ?>=" + "<?php echo esc_js( $question_sql ); ?>" + "; " + qmsExpiresQRPOne + "; path=/<?php echo is_ssl() ? '; SameSite=None; Secure' : ''; ?>";
				<?php echo QMNQuizManager::qsm_served_questions_sig_cookie_js( $quiz_id, $question_sql, 'qmsExpiresQRPOne' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper. ?>
			</script>
			<?php
		}
		
		// Apply final filter hook with same data as before (convert to object format for compatibility)
		$questions_objects = array();
		foreach ( $questions as $question ) {
			$questions_objects[] = (object) $question;
		}
		$questions_objects = apply_filters( 'qsm_load_questions_filter', $questions_objects, $quiz_id, $this->quiz_options );
		
		// Convert back to array format
		$questions = array();
		foreach ( $questions_objects as $question ) {
			$question_array = (array) $question;
			$questions[ $question_array['question_id'] ] = $question_array;
		}
		
		// Update the main questions property
		$this->questions = $questions;
		
		// Create pages array for auto-pagination
		$question_ids = array_keys( $questions );
		
		if ( $questions_per_page > 0 ) {
			$this->pages = array_chunk( $question_ids, $questions_per_page );
		}
	}

	/**
	 * Render the complete quiz with new pagination system
	 */
	public function render( $shortcode_args = array() ) {
		global $mlwQuizMasterNext, $qmn_allowed_visit, $qmn_json_data, $qmn_total_questions, $qmn_all_questions_count, $mlw_qmn_section_count, $quiz_answer_random_ids;
		
		// Initialize global variables
		$qmn_total_questions = $qmn_all_questions_count = 0;
		$mlw_qmn_section_count = 0;
		
		// Prevent infinite recursion
		static $rendering = false;
		if ( $rendering ) {
			return '<div class="qsm-error">Error: Infinite recursion detected in new renderer</div>';
		}
		
		try {
			$rendering = true;
			
			// Debug: Check if we have required data
			if ( ! $this->quiz_options || ! $this->quiz_data ) {
				$rendering = false;
				return '<div class="qsm-error">Error: Missing quiz options or data</div>';
			}
			
			// Apply qmn_begin_quiz filter
			// echo apply_filters( 'qmn_begin_quiz', '', $this->options, $this->quiz_data );
			// $this->options = apply_filters( 'qmn_begin_quiz_options', $this->options, $this->quiz_data );
			
			if ( ! $qmn_allowed_visit ) {
				return;
			}

			// Setup error messages in qmn_json_data
			$qmn_json_data['error_messages'] = array(
				'email_error_text'     => $mlwQuizMasterNext->pluginHelper->qsm_language_support( $this->options->email_error_text, "quiz_email_error_text-{$this->options->quiz_id}" ),
				'number_error_text'    => $mlwQuizMasterNext->pluginHelper->qsm_language_support( $this->options->number_error_text, "quiz_number_error_text-{$this->options->quiz_id}" ),
				'incorrect_error_text' => $mlwQuizMasterNext->pluginHelper->qsm_language_support( $this->options->incorrect_error_text, "quiz_incorrect_error_text-{$this->options->quiz_id}" ),
				'empty_error_text'     => $mlwQuizMasterNext->pluginHelper->qsm_language_support( $this->options->empty_error_text, "quiz_empty_error_text-{$this->options->quiz_id}" ),
				'url_error_text'       => $mlwQuizMasterNext->pluginHelper->qsm_language_support( $this->options->url_error_text, "quiz_url_error_text-{$this->options->quiz_id}" ),
				'minlength_error_text' => $mlwQuizMasterNext->pluginHelper->qsm_language_support( $this->options->minlength_error_text, "quiz_minlength_error_text-{$this->options->quiz_id}" ),
				'maxlength_error_text' => $mlwQuizMasterNext->pluginHelper->qsm_language_support( $this->options->maxlength_error_text, "quiz_maxlength_error_text-{$this->options->quiz_id}" ),
				'recaptcha_error_text' => __( 'ReCaptcha is missing', 'quiz-master-next' ),
			);
			$qmn_json_data = apply_filters( 'qsm_json_error_message', $qmn_json_data, $this->options );

			if ( ! wp_script_is( 'qsm-quiz-navigation', 'registered' ) ) {
				wp_register_script(
					'qsm-quiz-navigation',
					QSM_PLUGIN_URL . 'renderer/assets/js/qsm-quiz-navigation.js',
					array( 'wp-util', 'underscore', 'jquery', 'backbone', 'jquery-ui-tooltip', 'qsm_encryption', 'jquery-touch-punch', 'jquery-ui-sortable' ),
					$mlwQuizMasterNext->version,
					true
				);
			}
			if ( ! wp_script_is( 'qsm-quiz-navigation', 'enqueued' ) ) {
				wp_enqueue_script( 'qsm-quiz-navigation' );
			}

			wp_localize_script(
				'qsm-quiz-navigation',
				'qmn_ajax_object',
				array(
					'site_url'                  => site_url(),
					'ajaxurl'                   => admin_url( 'admin-ajax.php' ),
					'multicheckbox_limit_reach' => $mlwQuizMasterNext->pluginHelper->qsm_language_support( $this->options->quiz_limit_choice, "quiz_quiz_limit_choice-{$this->options->quiz_id}" ),
					'out_of_text'               => esc_html__( ' out of ', 'quiz-master-next' ),
					'quiz_time_over'            => esc_html__( 'Quiz time is over.', 'quiz-master-next' ),
					'processing_message'        => esc_html__( 'Processing your quiz...', 'quiz-master-next' ),
					'security'                  => wp_create_nonce( 'qsm_submit_quiz' ),
					'start_date'                => current_time( 'h:i:s A m/d/Y' ),
					'validate_process'          => esc_html__( 'Validating file...', 'quiz-master-next' ),
					'remove_file'               => esc_html__( 'Removing file...', 'quiz-master-next' ),
					'remove_file_success'       => esc_html__( 'File removed successfully', 'quiz-master-next' ),
					'validate_success'          => esc_html__( 'File validated successfully', 'quiz-master-next' ),
					'invalid_file_type'         => esc_html__( 'Invalid file type. Allowed types: ', 'quiz-master-next' ),
					'invalid_file_size'         => esc_html__( 'File is too large. Maximum size: ', 'quiz-master-next' ),
				)
			);
			// Enqueue MathJax if not disabled
			$disable_mathjax = isset( $this->options->disable_mathjax ) ? $this->options->disable_mathjax : '';
			if ( 1 != $disable_mathjax ) {
				$mathjax_url = '//cdnjs.cloudflare.com/ajax/libs/mathjax/2.7.5/MathJax.js?config=TeX-MML-AM_CHTML';
				wp_enqueue_script( 'math_jax', $mathjax_url, array(), '2.7.5', true );
				$default_MathJax_script = "if (typeof MathJax !== 'undefined') {\n\t\t\t\t\tMathJax.Hub.Config({\n\t\t\t\t\t\ttex2jax: {inlineMath: [['\\$','\\$'], ['\\\\(','\\\\)']]}\n\t\t\t\t\t});\n\t\t\t\t}";
				wp_add_inline_script( 'math_jax', $default_MathJax_script, 'before' );
			}
			
			// Initialize quiz answer random IDs if randomizing answers
			if ( in_array( 'answers', $this->randomness_order, true ) ) {
				$quiz_answer_random_ids = array();
			}

			// Hook before rendering to prevent recursion
			do_action( 'qsm_new_before_pagination_render', $this->options->quiz_id, $this->options, $this->quiz_data );
		
			// Register all quiz elements with their priorities
			$this->register_quiz_elements();
		
			/**
			 * Main hook that renders all quiz elements in priority order
			 *
			 * This single action hook replaces the previous hardcoded element order.
			 * Developers can add custom elements or reorder existing ones using priorities.
			 *
			 * @param QSM_New_Pagination_Renderer $this The renderer instance
			 *
			 * @since 9.0
			 */
			do_action( 'qsm_render_quiz_elements', $this );

			// Hook after rendering to prevent recursion
			do_action( 'qsm_new_after_pagination_render', $this->options->quiz_id, $this->options, $this->quiz_data );

			// Unregister this instance's hooks so a second quiz on the same page
			// doesn't trigger this instance's callbacks during its own render.
			$this->unregister_quiz_elements();

			$rendering = false;

		} catch ( Exception $e ) {
			$this->unregister_quiz_elements();
			$rendering = false;
			
			// Debug output
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				return '<div class="qsm-error">Rendering Error: ' . esc_html( $e->getMessage() ) . '</div>';
			}
			return '<div class="qsm-error">An error occurred while rendering the quiz.</div>';
		}
	}

	/**
	 * Register container-level quiz elements with their rendering priorities
	 *
	 * This method registers container-level elements (those outside or wrapping the form)
	 * on the qsm_render_quiz_elements hook. Form content elements are registered separately.
	 *
	 * Container-Level Priority Structure:
	 * - 5: Featured Image (if default theme)
	 * - 10: Quiz Form Template (loads quiz-form.php with form content hook)
	 * - 20: Navigation/Pagination
	 * 
	 * @since 9.0
	 */
	private function register_quiz_elements() {
		// Get filterable priorities for container-level elements
		$priorities = apply_filters( 'qsm_quiz_container_element_priorities', array(
			'featured_image' => 5,
			'quiz_form'      => 10,
			'navigation'     => 20,
		), $this );
		
		// Featured Image (Priority 5) - Only for default theme
		$this->track_add_action( 'qsm_render_quiz_elements', 'render_featured_image_element', $priorities['featured_image'] );

		// Quiz Form Template (Priority 10) - Loads quiz-form.php template
		$this->track_add_action( 'qsm_render_quiz_elements', 'render_quiz_form_element', $priorities['quiz_form'] );

		// Navigation/Pagination (Priority 20) - Outside form
		$this->track_add_action( 'qsm_render_quiz_elements', 'render_navigation_element', $priorities['navigation'] );

		// JavaScript Data (Priority 30) - Quiz configuration
		$this->track_add_action( 'qsm_render_quiz_elements', 'render_javascript_data_element', 2 );
		
		// Register form content elements on the qsm_quiz_form_content hook
		$this->register_quiz_form_content_elements();
	}

	/**
	 * Register form content elements with their rendering priorities
	 *
	 * This method registers all elements that render inside the quiz form
	 * on the qsm_quiz_form_content hook with specific priorities.
	 *
	 * Form Content Priority Structure:
	 * - 3: Pagination Header (optional top navigation)
	 * - 10: Error Message Container (top)
	 * - 15: Quiz Top Marker
	 * - 25: Quiz Timer (if enabled)
	 * - 30: First Page (if enabled)
	 * - 35: Begin Questions Filter
	 * - 40: Quiz Pages/Questions
	 * - 50: Last Page (if enabled)
	 * - 65: Bottom Error Message Container
	 * - 80: Hidden Inputs
	 * 
	 * @since 9.0
	 */
	private function register_quiz_form_content_elements() {
		// Get filterable priorities for form content elements
		$priorities = apply_filters( 'qsm_quiz_form_content_priorities', array(
			'pagination_header'    => 3,
			'error_message_top'    => 10,
			'quiz_top_marker'      => 15,
			'timer'                => 25,
			'first_page'           => 30,
			'quiz_pages'           => 40,
			'last_page'            => 50,
			'error_message_bottom' => 65,
			'hidden_inputs'        => 80,
		), $this );
		
		// Pagination Header (Priority 3) - renders top navigation if enabled
		$this->track_add_action( 'qsm_quiz_form_content', 'render_pagination_header_element', $priorities['pagination_header'], 3 );

		// Error Message Container Top (Priority 10)
		$this->track_add_action( 'qsm_quiz_form_content', 'render_error_message_top', $priorities['error_message_top'], 3 );

		// Quiz Top Marker (Priority 15)
		$this->track_add_action( 'qsm_quiz_form_content', 'render_quiz_top_marker', $priorities['quiz_top_marker'], 3 );

		// Quiz Timer (Priority 25)
		// add_action( 'qsm_quiz_form_content', array( $this, 'render_timer_element' ), $priorities['timer'], 3 );

		// First Page (Priority 30) - conditional registration
		if ( $this->should_show_first_page() ) {
			$this->track_add_action( 'qsm_quiz_form_content', 'render_first_page_element', $priorities['first_page'], 3 );
		}

		// Quiz Pages (Priority 40)
		$this->track_add_action( 'qsm_quiz_form_content', 'render_quiz_pages_element', $priorities['quiz_pages'], 3 );

		// Last Page (Priority 50) - conditional registration
		$this->has_last_page = $this->should_show_last_page();
		if ( $this->has_last_page ) {
			$this->track_add_action( 'qsm_quiz_form_content', 'render_last_page_element', $priorities['last_page'], 3 );
		}

		// Bottom Error Message Container (Priority 65)
		$this->track_add_action( 'qsm_quiz_form_content', 'render_error_message_bottom_element', $priorities['error_message_bottom'], 3 );

		// Hidden Inputs (Priority 80)
		$this->track_add_action( 'qsm_quiz_form_content', 'render_hidden_inputs_element', $priorities['hidden_inputs'], 3 );
	}

	/**
	 * Register pagination elements with their rendering priorities
	 *
	 * This method registers all pagination elements that render inside the pagination.php template.
	 * Elements can be reordered or disabled using the 'qsm_pagination_element_priorities' filter.
	 *
	 * NOTE: If an element is already shown in the pagination header, it will NOT be registered
	 * here to avoid duplication.
	 * 
	 * Default Pagination Element Priorities:
	 * - 5: Before Navigation Buttons Hook
	 * - 10: Page Counter
	 * - 20: Previous Button
	 * - 30: Progress Bar (if enabled)
	 * - 40: Start Button
	 * - 50: Next Button
	 * - 60: Submit Button
	 * - 70: After Navigation Buttons Hook
	 * 
	 * @since 9.0
	 */
	private function register_pagination_elements() {
		// Get elements that are shown in header to avoid duplication
		$header_elements = apply_filters( 'qsm_pagination_header_elements', array(), $this->options->quiz_id, $this );
		
		// Get filterable priorities for pagination elements
		$priorities = apply_filters( 'qsm_pagination_element_priorities', array(
			'page_counter'    => 10,
			'previous_button' => 20,
			'progress_bar'    => 30,
			'start_button'    => 40,
			'next_button'     => 50,
			'submit_button'   => 60,
		), $this );
		
		// Only register element if it's NOT already in the header
		if ( ! in_array( 'page_counter', $header_elements, true ) ) {
			$this->track_add_action( 'qsm_pagination_content', 'render_page_counter', $priorities['page_counter'], 3 );
		}

		if ( ! in_array( 'previous_button', $header_elements, true ) ) {
			$this->track_add_action( 'qsm_pagination_content', 'qsm_render_previous_button_element', $priorities['previous_button'], 3 );
		}

		if ( ! in_array( 'progress_bar', $header_elements, true ) && isset( $this->options->progress_bar ) && 0 != intval( $this->options->progress_bar ) ) {
			$this->track_add_action( 'qsm_pagination_content', 'qsm_render_progress_bar_element', $priorities['progress_bar'], 3 );
		}

		if ( ! in_array( 'start_button', $header_elements, true ) ) {
			$this->track_add_action( 'qsm_pagination_content', 'qsm_render_start_button_element', $priorities['start_button'], 3 );
		}

		if ( ! in_array( 'next_button', $header_elements, true ) ) {
			$this->track_add_action( 'qsm_pagination_content', 'qsm_render_next_button_element', $priorities['next_button'], 3 );
		}

		if ( ! in_array( 'submit_button', $header_elements, true ) ) {
			$this->track_add_action( 'qsm_pagination_content', 'qsm_render_submit_button_element', $priorities['submit_button'], 3 );
		}
	}

	/**
	 * Register pagination header elements with their rendering priorities
	 *
	 * This method registers elements that render in the pagination header (top of form).
	 * By default, no elements are registered here. Use the filter 'qsm_pagination_header_elements'
	 * to specify which pagination elements should appear at the top.
	 *
	 * Example usage:
	 * add_filter( 'qsm_pagination_header_elements', function( $elements ) {
	 *     return array( 'progress_bar', 'page_counter' );
	 * });
	 * 
	 * @since 9.0
	 * @param int $quiz_id Quiz ID
	 * @param QSM_New_Pagination_Renderer $renderer Renderer instance
	 * @param array $args Template arguments
	 */
	private function register_pagination_header_elements( $quiz_id, $renderer, $args ) {
		// Get which elements should appear in header (empty by default)
		$header_elements = apply_filters( 'qsm_pagination_header_elements', array(), $quiz_id, $this );
		
		if ( empty( $header_elements ) ) {
			return;
		}
		
		// Get priorities for header elements
		$priorities = apply_filters( 'qsm_pagination_header_element_priorities', array(
			'page_counter'    => 10,
			'previous_button' => 20,
			'progress_bar'    => 30,
			'start_button'    => 40,
			'next_button'     => 50,
			'submit_button'   => 60,
		), $quiz_id, $this );
		
		// Register elements that are enabled for header
		foreach ( $header_elements as $element ) {
			switch ( $element ) {
				case 'page_counter':
					add_action( 'qsm_pagination_header_content', array( $this, 'render_page_counter' ), $priorities['page_counter'], 3 );
					break;
				
				case 'previous_button':
					add_action( 'qsm_pagination_header_content', array( $this, 'qsm_render_previous_button_element' ), $priorities['previous_button'], 3 );
					break;
				
				case 'progress_bar':
					if ( isset( $this->options->progress_bar ) && 1 == intval( $this->options->progress_bar ) ) {
						add_action( 'qsm_pagination_header_content', array( $this, 'qsm_render_progress_bar_element' ), $priorities['progress_bar'], 3 );
					}
					break;
				
				case 'start_button':
					add_action( 'qsm_pagination_header_content', array( $this, 'qsm_render_start_button_element' ), $priorities['start_button'], 3 );
					break;
				
				case 'next_button':
					add_action( 'qsm_pagination_header_content', array( $this, 'qsm_render_next_button_element' ), $priorities['next_button'], 3 );
					break;
				
				case 'submit_button':
					add_action( 'qsm_pagination_header_content', array( $this, 'qsm_render_submit_button_element' ), $priorities['submit_button'], 3 );
					break;
				
				default:
					// Handle any custom elements that might be added
					break;
			}
		}
	}

	/**
	 * Render quiz timer
	 *
	 * @return string
	 */
	public function render_quiz_timer() {
		ob_start();
		// Only render timer if timer limit is set
		$timer_limit = isset( $this->quiz_options->timer_limit ) ? floatval( $this->quiz_options->timer_limit ) : 0;
		if ( $timer_limit > 0 ) {
		?>
		<div class="qsm-timer qsm-quiz-timer-<?php echo esc_attr( $this->options->quiz_id ); ?>">
			<div class="mlw_qmn_timer qsm-timer-display">00:00:00</div>
		</div>
		<?php
		}
		return ob_get_clean();
	}

	/**
	 * Whether the quiz is a single manual question page. As in the legacy renderer, such a
	 * quiz shows its welcome content (text before quiz, "before" contact fields) and end
	 * content (text after quiz, "after" contact fields, comment box) on that one page
	 * instead of on a separate first and last page.
	 *
	 * @return bool
	 */
	public function is_single_page_layout() {
		if ( null === $this->single_page_layout ) {
			$pagination = isset( $this->quiz_options->pagination ) ? intval( $this->quiz_options->pagination ) : 0;
			$is_single  = ( $pagination <= 0 && is_array( $this->pages ) && 1 === count( $this->pages ) );
			/**
			 * Filters whether a single-page quiz keeps everything on one page.
			 * Return false to give it a separate first and last page.
			 *
			 * @since 11.3.6
			 *
			 * @param bool                        $is_single Whether the single-page layout applies.
			 * @param QSM_New_Pagination_Renderer $renderer  The renderer.
			 */
			$this->single_page_layout = (bool) apply_filters( 'qsm_single_page_layout', $is_single, $this );
		}
		return $this->single_page_layout;
	}

	/**
	 * Check if first page should be shown
	 *
	 * @return bool
	 */
	public function should_show_first_page() {
		$disable_first_page = isset( $this->quiz_options->disable_first_page ) ? intval( $this->quiz_options->disable_first_page ) : 0;
		$message_before = isset( $this->options->message_before ) ? $this->options->message_before : '';
		$contact_info_location = isset( $this->options->contact_info_location ) ? intval( $this->options->contact_info_location ) : 0;
		
		// Show first page if:
		// 1. The quiz has more than one question page (a single-page quiz shows this
		//    content inline, like the legacy renderer -- see is_single_page_layout())
		// 2. First page is not disabled
		// 3. There's a message_before OR contact fields are set to show on first page
		return ( 
			! $this->is_single_page_layout() &&
			1 !== $disable_first_page && 
			( ! empty( $message_before ) || ( 0 == $contact_info_location && $this->contact_fields ) )
		);
	}

	/**
	 * Check if last page should be shown
	 *
	 * @return bool
	 */
	public function should_show_last_page() {
		// Check if contact fields are enabled and should be shown on last page
		$is_contact_fields_enabled = false;
		if ( is_array( $this->contact_fields ) ) {
			$enabled_fields = array_filter( $this->contact_fields, function( $field ) {
				return isset( $field['enable'] ) && ( 'true' === $field['enable'] || true === $field['enable'] );
			});
			$is_contact_fields_enabled = ! empty( $enabled_fields );
		}
		
		// Check if message after template exists
		$message_end_template = '';
		if ( isset( $this->quiz_texts->message_end_template ) ) {
			$message_end_template = $this->quiz_texts->message_end_template;
		} elseif ( isset( $this->options->message_end_template ) ) {
			$message_end_template = $this->options->message_end_template;
		}
		
		// Check contact info location (1 = show on last page)
		$contact_info_location = isset( $this->quiz_options->contact_info_location ) ? intval( $this->quiz_options->contact_info_location ) : 0;
		$show_contact_on_last = ( 1 === $contact_info_location && $is_contact_fields_enabled );

		// Check if comment section is enabled (0 = enabled)
		$comment_section_enabled = isset( $this->options->comment_section ) && 0 == $this->options->comment_section && '' !== $this->options->comment_section;

		// By default, do not show last page
		$do_show_last_page = apply_filters( 'qsm_do_show_last_page_filter', 0, $this->options );
		
		// A single-page quiz shows the end content inline (render_inline_end_content()),
		// so it only gets a last page when an add-on asks for one.
		if ( $this->is_single_page_layout() ) {
			return (bool) $do_show_last_page;
		}
		
		return ( ! empty( $message_end_template ) || $show_contact_on_last || $comment_section_enabled ) || $do_show_last_page;
	}

	/**
	 * Render first page using template
	 *
	 * @return string
	 */
	public function render_first_page() {
		global $mlwQuizMasterNext, $qmn_json_data;
		$qmn_json_data['first_page'] = true;
		$animation_effect = isset( $this->options->quiz_animation ) && '' !== $this->options->quiz_animation ? ' animated ' . $this->options->quiz_animation : '';
		
		$message_before = $mlwQuizMasterNext->pluginHelper->qsm_language_support(
			htmlspecialchars_decode( $this->options->message_before, ENT_QUOTES ),
			"quiz_message_before-{$this->options->quiz_id}"
		);
		$message_before = apply_filters( 'mlw_qmn_template_variable_quiz_page', wpautop( $message_before ), $this->quiz_data );

		$args = array(
			'quiz_id'                            => $this->options->quiz_id,
			'object_class_qsm_render_pagination' => $this,
			'animation_effect'                   => $animation_effect,
			'message_before'                     => $message_before,
			'show_contact_fields'                => ( 0 == $this->quiz_options->contact_info_location && $this->contact_fields ),
		);
		
		return qsm_new_get_template_part( 'pages/page-first', $args );
	}

	/**
	 * Render question pages
	 *
	 * @return string
	 */
	private function render_quiz_pages( $shortcode_args = array() ) {
		global $mlwQuizMasterNext, $qmn_total_questions;
		$animation_effect = isset( $this->options->quiz_animation ) && '' !== $this->options->quiz_animation ? ' animated ' . $this->options->quiz_animation : '';
		
		// Check if we have pages
		if ( empty( $this->pages ) ) {
			return '<div class="qsm-error"> ' . esc_html__( 'No questions found for this quiz.', 'quiz-master-next' ) . '</div>';
		}
		
		// Apply filters to pages
		$pages = apply_filters( 'qsm_display_pages', $this->pages, $this->options->quiz_id, $this->options );
		
		// Check if lazy loading is enabled (default: true)
		$enable_lazy_loading = apply_filters( 'qsm_enable_lazy_loading', true, $this->options->quiz_id );
		
		// Determine how many pages to render initially (first page + first 2 question pages)
		$is_display_first_page = $this->should_show_first_page();
		$initial_pages_to_render = $is_display_first_page ? 3 : 2; // If first page exists, render 3 total (first + 2 question pages), else 2
		
		// Single-page quiz: welcome and end content go on the question page itself.
		$is_single_page  = $this->is_single_page_layout();
		$show_inline_end = $is_single_page && ! $this->has_last_page;
		
		$total_pages_count = count( $pages );
		$pages_count = 1;
		foreach ( $pages as $key => $page ) {
			$key = $key + 1;
			$qpage        = isset( $this->qpages[ $key ] ) ? $this->qpages[ $key ] : array();
			$qpage_id     = isset( $qpage['id'] ) ? $qpage['id'] : $key;
			$page_key     = isset( $qpage['pagekey'] ) ? $qpage['pagekey'] : $key;
			$hide_prevbtn = isset( $qpage['hide_prevbtn'] ) ? $qpage['hide_prevbtn'] : 0;
			$display_current_page = 'none';
			// Show first question page if:
			// 1. It's the first page AND there's no welcome page
			// 2. OR it's page 2 AND there IS a welcome page (handled by JS)
			if ( 1 == $pages_count && ! $is_display_first_page ) {
				$display_current_page = 'block';
			}
			
			// Determine if this page should be lazy loaded
			$page_question_ids = array();
			foreach ( $page as $page_question_id ) {
				if ( isset( $this->questions[ $page_question_id ] ) ) {
					$page_question_ids[] = $page_question_id;
				}
			}
			$question_ids_csv = implode( ',', $page_question_ids );

			// Determine if this page should be lazy loaded.
			$should_lazy_load = $enable_lazy_loading && ( $pages_count > $initial_pages_to_render ) && ! empty( $page_question_ids );
			$lazy_load_class = $should_lazy_load ? 'qsm-lazy-load-page' : 'qsm-loaded-page';
			?>
			<section class="qsm-page qsm-question-page <?php echo esc_attr( $lazy_load_class ); ?> qsm-page-<?php echo esc_attr( $pages_count ); ?> <?php echo esc_attr( $animation_effect ); ?>" 
			<?php echo ( $this->quiz_options->pagination <= 0 ) ? 'data-pid="' . esc_attr( $qpage_id ) . '"' : 'data-apid="' . esc_attr( $pages_count ) . '"'; ?>
			data-qpid="<?php echo esc_attr( $pages_count ); ?>" 
			data-page="<?php echo esc_attr( $pages_count ); ?>" 
			data-lazy-load="<?php echo esc_attr( $should_lazy_load ? '1' : '0' ); ?>"
			data-question-ids="<?php echo esc_attr( $question_ids_csv ); ?>"
			data-question-start-number="<?php echo esc_attr( $qmn_total_questions + 1 ); ?>"
			style="display: <?php echo esc_attr( $display_current_page ); ?>;">
			<?php
			if ( $is_single_page && 1 === $pages_count ) {
				$this->render_inline_begin_content();
			}
			
			// Hook before page
			do_action( 'qsm_after_welcome_page', $this->options, $this->quiz_data, 'single' );
			if ( $this->quiz_options->pagination > 0 ) {
				echo apply_filters( 'qsm_auto_page_begin_pagination', '', $pages_count, $this->options, $this->questions );
			} else {
				do_action( 'qsm_action_before_page', $qpage_id, $qpage );
			}
			
			// Only render questions if not lazy loading, or if within initial page limit
			if ( ! $should_lazy_load ) {
				// Render questions in this page
				foreach ( $page as $question_id ) {
					if ( ! isset( $this->questions[ $question_id ] ) ) {
						continue;
					}
					
					$question  = $this->questions[ $question_id ];
					// Only graded questions are counted and numbered (matches the legacy renderer),
					// otherwise a Text/HTML section inflates total_questions and lowers the score.
					$is_graded = $mlwQuizMasterNext->pluginHelper->is_question_type_graded( $question['question_type_new'] );
					if ( $is_graded ) {
						$qmn_total_questions += 1;
					}
					/**
					 * Filters extra CSS classes for a question's wrapper div.
					 *
					 * The classes are added after the default ones, which stay unchanged. New renderer only,
					 * for both the first rendered pages and lazy-loaded pages.
					 *
					 * @since 11.3.5
					 *
					 * @param string|string[] $classes     Classes to add, as a space-separated string or an array. Default empty.
					 * @param int             $question_id Question ID.
					 * @param array           $question    Question row.
					 * @param int             $quiz_id     Quiz ID.
					 */
					$question_wrapper_class = trim( implode( ' ', (array) apply_filters( 'qsm_question_wrapper_class', '', $question_id, $question, $this->options->quiz_id ) ) );
					?>
					<div class="quiz_section qsm-question-wrapper qsm-question-wrapper-<?php echo esc_attr( $question_id ); ?> question-section-id-<?php echo esc_attr( $question_id ); ?> question-type-<?php echo esc_attr( $question['question_type_new'] ); ?><?php echo '' !== $question_wrapper_class ? ' ' . esc_attr( $question_wrapper_class ) : ''; ?>" data-qid="<?php echo esc_attr( $question_id ); ?>">
						<?php
						ob_start(); // Collected for the qsm_question_wrapper_content filter below.
						if ( $is_graded && 1 === intval( $this->quiz_options->question_numbering ) ) { ?>
						<span class='mlw_qmn_question_number'><?php echo esc_html( $qmn_total_questions ); ?>.&nbsp;</span>
						<?php } ?>
						<?php
						if ( ! empty( $this->quiz_options->show_category_on_front ) ) {
							$categories = QSM_Questions::get_question_categories( $question_id );
							if ( ! empty( $categories['category_name'] ) ) {
								$cat_name = implode( ',', $categories['category_name'] );
								?>
								<div class="quiz-cat"><?php echo esc_html( $cat_name ); ?></div>
								<?php
							}
						}
						echo $this->display_question( $question['question_type_new'], intval( $question_id ), $this->options, $shortcode_args );
					
					// Render question comment field if enabled
					if ( isset( $question['comments'] ) && 0 == $question['comments'] ) {
						global $mlwQuizMasterNext;
						$comment_placeholder = $mlwQuizMasterNext->pluginHelper->qsm_language_support( $this->options->comment_field_text, "quiz_comment_field_text-{$this->options->quiz_id}" );
						?>
						<input type="text" class="qsm-question-comment qsm-question-comment-small mlw_qmn_question_comment" id="mlwComment<?php echo esc_attr( $question_id ); ?>" name="mlwComment<?php echo esc_attr( $question_id ); ?>" placeholder="<?php echo esc_attr( $comment_placeholder ); ?>" onclick="qmnClearField(this)" />
						<?php
					}
					if ( isset( $question['comments'] ) && 2 == $question['comments'] ) {
						global $mlwQuizMasterNext;
						$comment_placeholder = $mlwQuizMasterNext->pluginHelper->qsm_language_support( $this->options->comment_field_text, "quiz_comment_field_text-{$this->options->quiz_id}" );
						?>
						<textarea class="qsm-question-comment qsm-question-comment-large mlw_qmn_question_comment" id="mlwComment<?php echo esc_attr( $question_id ); ?>" name="mlwComment<?php echo esc_attr( $question_id ); ?>" placeholder="<?php echo esc_attr( $comment_placeholder ); ?>" onclick="qmnClearField(this)" ></textarea>
						<?php
					}

					if ( ! empty( $question['hints'] ) ) {
						global $mlwQuizMasterNext;
						$hint_data = wp_kses_post( $mlwQuizMasterNext->pluginHelper->qsm_language_support( $question['hints'], "hint-{$question_id}" ) );
						QSM_New_Renderer::renderHintToggle( $question_id, $hint_data );
					}

					do_action('qsm_after_question', $question);

					/**
					 * Filters the markup inside a question's wrapper div.
					 *
					 * Receives everything printed inside `.qsm-question-wrapper` (number, category, question,
					 * comment field, hint and `qsm_after_question` output), so it can be restructured. The
					 * wrapper div itself is not part of the value. Callbacks may wrap or reorder the
					 * markup but must keep the question's form fields. New renderer only.
					 *
					 * @since 11.3.5
					 *
					 * @param string $content     Inner HTML of the question wrapper.
					 * @param int    $question_id Question ID.
					 * @param array  $question    Question row.
					 * @param int    $quiz_id     Quiz ID.
					 */
					echo apply_filters( 'qsm_question_wrapper_content', ob_get_clean(), $question_id, $question, $this->options->quiz_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Inner markup is escaped where it is built.
					?>
					</div>
					<?php
				}
			} else {
				// Lazy load page - add placeholder and loading indicator
				?>
				<div class="qsm-lazy-load-placeholder" style="text-align: center; padding: 20px;">
					<div class="qsm-lazy-load-spinner" style="display: none;">
						<span class="qsm-spinner"></span>
						<p><?php esc_html_e( 'Loading questions...', 'quiz-master-next' ); ?></p>
					</div>
				</div>
				<?php
				// Increment question count for lazy loaded pages. Count the renderable,
				// graded IDs only, so the running total matches what the AJAX handler will
				// actually number and data-question-start-number stays in step across pages.
				foreach ( $page_question_ids as $page_question_id ) {
					if ( $mlwQuizMasterNext->pluginHelper->is_question_type_graded( $this->questions[ $page_question_id ]['question_type_new'] ) ) {
						$qmn_total_questions += 1;
					}
				}
			}
			if ( $show_inline_end && $total_pages_count === $pages_count ) {
				$this->render_inline_end_content();
			}
			// Show page count if enabled
			if ( isset( $this->quiz_options->enable_pagination_quiz ) && 1 == $this->quiz_options->enable_pagination_quiz ) {
				?>
				<span class="pages_count">
				<?php
				$text_c = $pages_count . esc_html__( ' out of ', 'quiz-master-next' ) . $total_pages_count;
				echo apply_filters( 'qsm_total_pages_count', $text_c, $pages_count, $total_pages_count );
				?>
				</span>
				<?php
			}
			?>
			<?php
			do_action( 'qsm_new_action_after_page', $pages_count, $page );
			?>
			</section>
			<?php
			$pages_count++;
		}
	}

	/**
	 * Display a single question
	 *
	 * @param string $question_type Question type
	 * @param int    $question_id   Question ID
	 * @param object $quiz_options  Quiz options
	 * @return string
	 */
	private function display_question( $question_type, $question_id, $quiz_options, $shortcode_args = array() ) {
		global $mlwQuizMasterNext;
		
		// Prepare question data for template
		$question_data = $this->questions[ $question_id ];
		$question_settings = maybe_unserialize( $question_data['question_settings'] );
		
		$answer_array = maybe_unserialize( $question_data['answer_array'] );
		
		if ( in_array( 'answers', $this->randomness_order, true ) ) {
			$answer_array = QMNPluginHelper::qsm_shuffle_assoc($answer_array);
			global $quiz_answer_random_ids;
			$answer_ids = array_keys( $answer_array );
			$quiz_answer_random_ids[ $question_id ] = $answer_ids;
		}
		
		$args = array(
			'quiz_id'           => $this->options->quiz_id,
			'id'                => $question_id,
			'class_object'      => $this,
			'question'          => $question_data,
			'answers'           => $answer_array,
			'question_settings' => is_array( $question_settings ) ? $question_settings : array(),
			'quiz_options'      => $this->quiz_options,
		);

		// Use the new question template function
		$question_template = qsm_get_question_template( $question_type, $args, $shortcode_args );
		if ( false == $question_template ) {

			// Backup lookup from plugin registered types
			$type_lookup = array_filter(
				$mlwQuizMasterNext->pluginHelper->question_types,
				function ( $item ) use ( $question_type ) {
					return isset($item['slug']) && $item['slug'] === $question_type;
				}
			);

			$type_item = array_shift($type_lookup);

			// Validate fallback before calling
			if (
				! empty($type_item)
				&& ! empty($type_item['display'])
				&& is_callable($type_item['display'])
			) {
				call_user_func(
					$type_item['display'],
					intval($question_id),
					isset($question_data['question_name']) ? $question_data['question_name'] : '',
					isset($answer_array) ? $answer_array : array()
				);
			}
		}

		return $question_template;
	}

	/**
	 * Get question template
	 *
	 * @param string $question_type Question type
	 * @param array  $args          Question arguments
	 * @return string
	 */
	public function display_question_title( $question, $question_type = '', $new_question_title = '', $question_id = 0 ) {
		$question_title = $question;
		global $wp_embed, $mlwQuizMasterNext;
		$question_title    = $wp_embed->run_shortcode( $question_title );
		$question_title    = preg_replace( '/\s*[a-zA-Z\/\/:\.]*youtube.com\/watch\?v=([a-zA-Z0-9\-_]+)([a-zA-Z0-9\/\*\-\_\?\&\;\%\=\.]*)/i', '<iframe width="420" height="315" src="//www.youtube.com/embed/$1" frameborder="0" allowfullscreen></iframe>', $question_title );
		$title_extra_classes = '';
		if ( 'polar' === $question_type ) {
			$title_extra_classes .= ' question-type-polar-s';
		}
		if ( 'fill_in_blank' === $question_type ) {
			$title_extra_classes .= ' qsm-align-fill-in-blanks';
		}
		$qmn_quiz_options = $this->quiz_options;
		$deselect_answer  = '';
		if ( isset( $qmn_quiz_options->enable_deselect_option ) && 1 == $qmn_quiz_options->enable_deselect_option && ( 'multiple_choice' === $question_type || 'horizontal_multiple_choice' === $question_type ) ) {
			$default_texts = QMNPluginHelper::get_default_texts();
			$deselect_answer_text = ! empty( $qmn_quiz_options->deselect_answer_text ) ? $qmn_quiz_options->deselect_answer_text : $default_texts['deselect_answer_text'];
			$deselect_answer = '<a href="javascript:void(0)" class="qsm-deselect-answer">'. $mlwQuizMasterNext->pluginHelper->qsm_language_support( $deselect_answer_text, "deselect_answer_text-{$this->options->quiz_id}" ) .'</a>';
		}
		do_action('qsm_question_title_function_before',$question, $question_type, $new_question_title, $question_id );
		if ( '' !== $new_question_title ) {
			$new_question_title = $mlwQuizMasterNext->pluginHelper->qsm_language_support( htmlspecialchars_decode( $new_question_title, ENT_QUOTES ), "Question-{$question_id}", "QSM Questions");
			$new_question_title = apply_filters( 'qsm_question_title_before', $new_question_title, $question_type, $question_id );
			if ( in_array( intval( get_question_type( $question_id ) ), [ 12, 7, 3, 5 ], true ) ) {
			?>
			<div class='mlw_qmn_new_question'><label class="qsm-question-title-label" for="question<?php echo esc_attr( $question_id ); ?>"><?php echo esc_html( $new_question_title ); ?> </label></div>
			<?php
			} else {
			?>
			<div class='mlw_qmn_new_question'><?php echo esc_html( $new_question_title ); ?> </div>
			<?php
			}
			$title_extra_classes .= ' qsm_remove_bold';
		}
		if ( $question_id ) {
			$featureImageID = $mlwQuizMasterNext->pluginHelper->get_question_setting( $question_id, 'featureImageID' );
			if ( $featureImageID ) {
				$qsm_global_settings = (array) get_option( 'qmn-settings' );
				$qsm_preloader_setting = isset($qsm_global_settings['enable_preloader']) ? $qsm_global_settings['enable_preloader'] : '';
				if ( $qsm_preloader_setting > 0 ) {
					$featured_image_url = wp_get_attachment_image_url( $featureImageID, apply_filters( 'qsm_filter_feature_image_size', 'full', $question_id ) );
					echo '<link rel="preload" href="' . esc_url($featured_image_url) . '" as="image">';
				}
				?>
				<div class="qsm-featured-image"><?php echo wp_get_attachment_image( $featureImageID, apply_filters( 'qsm_filter_feature_image_size', 'full', $question_id ) ); ?></div>
				<?php
			}
		}
		if ( ! empty( $question_title ) && ! in_array( intval( get_question_type( $question_id ) ), [ 2, 14 ], true ) ) {
			$question_title = $mlwQuizMasterNext->pluginHelper->qsm_language_support( htmlspecialchars_decode( html_entity_decode( $question_title, ENT_HTML5 ), ENT_QUOTES ), "question-description-{$question_id}", "QSM Questions" );
		}
		?>
		<div class='mlw_qmn_question <?php echo esc_attr( $title_extra_classes ); ?>' >
		<?php do_action('qsm_before_question_title',$question, $question_type, $new_question_title, $question_id );
			$allow_html = wp_kses_allowed_html('post');
			$allow_html['input']['autocomplete'] = 1;
			$allow_html['input']['name'] = 1;
			$allow_html['input']['class'] = 1;
			$allow_html['input']['id'] = 1;
			$allow_html = apply_filters( 'qsm_allow_html_question_title_after', $allow_html, $question_id );
			$pattern = '/<code>(.*?)<\/code>/s';
			$question_description = preg_replace_callback($pattern, function ( $matches ) {
				return preg_replace([ '/<(?!(\/?code|br)[ >])/', '/>(?!(\/?code|br)[ \/>])/' ], [ '&lt;', '&gt;' ], $matches[0]);
			}, $question_title);
			$question_description = str_replace([ 'code&gt;', 'br /&gt;' ],[ 'code/>', 'br />' ], $question_description );
			$question_description = apply_filters( 'qsm_question_description_before', $question_description, $question_type, $question_id );
		?>
		<p><?php echo do_shortcode( wp_kses( $question_description . $deselect_answer, $allow_html ) ); ?></p>
		</div>
		<?php
		do_action('qsm_question_title_func_after',$question, $question_type, $new_question_title, $question_id );
	}

	/**
	 * Render last page using template
	 *
	 * @return string
	 */
	public function render_last_page() {
		global $mlwQuizMasterNext;
		
		$message_after = $mlwQuizMasterNext->pluginHelper->qsm_language_support(
			htmlspecialchars_decode( $this->quiz_texts->message_end_template, ENT_QUOTES ),
			"quiz_message_end_template-{$this->options->quiz_id}"
		);
		$message_after = apply_filters( 'mlw_qmn_template_variable_quiz_page', wpautop( $message_after ), $this->quiz_data );
		
		// Check if contact fields should be shown on last page
		$contact_info_location = isset( $this->quiz_options->contact_info_location ) ? intval( $this->quiz_options->contact_info_location ) : 0;
		$has_enabled_contact_fields = false;
		if ( is_array( $this->contact_fields ) ) {
			$enabled_fields = array_filter( $this->contact_fields, function( $field ) {
				return isset( $field['enable'] ) && ( 'true' === $field['enable'] || true === $field['enable'] );
			});
			$has_enabled_contact_fields = ! empty( $enabled_fields );
		}
		
		$show_contact_fields = ( 1 === $contact_info_location && $has_enabled_contact_fields );
		
		$args = array(
			'quiz_id'             => $this->options->quiz_id,
			'renderer'            => $this,
			'message_after'       => $message_after,
			'show_contact_fields' => $show_contact_fields,
		);
		
		return qsm_new_get_template_part( 'pages/page-last', $args );
	}

	/**
	 * Render the welcome content at the top of a single-page quiz (legacy renderer parity).
	 *
	 * @return void
	 */
	private function render_inline_begin_content() {
		global $mlwQuizMasterNext;
		$contact_info_location = isset( $this->options->contact_info_location ) ? intval( $this->options->contact_info_location ) : 0;
		$show_contact_fields   = ( 0 === $contact_info_location && $this->contact_fields );
		$message_before        = isset( $this->options->message_before ) ? $this->options->message_before : '';
		if ( empty( $message_before ) && ! $show_contact_fields ) {
			return;
		}
		$has_message_before = ! empty( $message_before );
		$message_before     = $mlwQuizMasterNext->pluginHelper->qsm_language_support(
			htmlspecialchars_decode( $message_before, ENT_QUOTES ),
			"quiz_message_before-{$this->options->quiz_id}"
		);
		$message_before = apply_filters( 'mlw_qmn_template_variable_quiz_page', wpautop( $message_before ), $this->quiz_data );
		// Not "quiz_begin": add-ons read that class as "a welcome page is showing" and
		// hide their navigation while it is visible.
		?>
		<div class="quiz_section qsm-inline-begin">
			<?php if ( $has_message_before ) : ?>
				<div class="qsm-before-message mlw_qmn_message_before">
					<?php echo wp_kses_post( do_shortcode( $message_before ) ); ?>
				</div>
			<?php endif; ?>
			<?php
			if ( $show_contact_fields ) {
				echo $this->render_contact_form(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render_contact_form().
			}
			do_action( 'qsm_after_begin_message', $this->options, $this->quiz_data );
			?>
		</div>
		<?php
	}

	/**
	 * Render the end content at the bottom of a single-page quiz (legacy renderer parity):
	 * comment box, text after quiz, then "after" contact fields.
	 *
	 * @return void
	 */
	private function render_inline_end_content() {
		global $mlwQuizMasterNext;
		$contact_info_location   = isset( $this->quiz_options->contact_info_location ) ? intval( $this->quiz_options->contact_info_location ) : 0;
		$show_contact_fields     = ( 1 === $contact_info_location && is_array( $this->contact_fields ) && array_filter( $this->contact_fields, function( $field ) {
			return isset( $field['enable'] ) && ( 'true' === $field['enable'] || true === $field['enable'] );
		} ) );
		$comment_section_enabled = isset( $this->options->comment_section ) && 0 == $this->options->comment_section && '' !== $this->options->comment_section;
		$message_end_template    = '';
		if ( isset( $this->quiz_texts->message_end_template ) ) {
			$message_end_template = $this->quiz_texts->message_end_template;
		} elseif ( isset( $this->options->message_end_template ) ) {
			$message_end_template = $this->options->message_end_template;
		}
		$message_after           = $mlwQuizMasterNext->pluginHelper->qsm_language_support(
			htmlspecialchars_decode( $message_end_template, ENT_QUOTES ),
			"quiz_message_end_template-{$this->options->quiz_id}"
		);
		$message_after           = trim( apply_filters( 'mlw_qmn_template_variable_quiz_page', wpautop( $message_after ), $this->quiz_data ) );

		echo apply_filters( 'qmn_before_comment_section', '', $this->options, $this->quiz_data );
		if ( $comment_section_enabled ) {
			$message_comments = isset( $this->options->message_comment ) ? $this->options->message_comment : '';
			$message_comments = $mlwQuizMasterNext->pluginHelper->qsm_language_support( htmlspecialchars_decode( $message_comments, ENT_QUOTES ), "quiz_message_comment-{$this->options->quiz_id}" );
			$message_comments = apply_filters( 'mlw_qmn_template_variable_quiz_page', wpautop( $message_comments ), $this->quiz_data );
			?>
			<div class="quiz_section qsm-quiz-comment-section">
				<label for="mlwQuizComments" class="mlw_qmn_comment_section_text"><?php echo wp_kses_post( do_shortcode( $message_comments ) ); ?></label><br />
				<textarea cols="60" rows="10" id="mlwQuizComments" name="mlwQuizComments" class="qmn_comment_section"></textarea>
			</div>
			<?php
		}
		echo apply_filters( 'qmn_after_comment_section', '', $this->options, $this->quiz_data );
		if ( '' === $message_after && ! $show_contact_fields ) {
			return;
		}
		// Not "quiz_end": add-ons read that class as "the last page".
		?>
		<div class="quiz_section qsm-inline-end">
			<?php if ( '' !== $message_after ) : ?>
				<div class="qsm-after-message mlw_qmn_message_end">
					<?php echo wp_kses_post( do_shortcode( $message_after ) ); ?>
				</div>
			<?php endif; ?>
			<?php if ( $show_contact_fields ) : ?>
				<div class="qsm-contact-form-wrapper">
					<?php echo $this->render_contact_form(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render_contact_form(). ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render navigation using template
	 *
	 * @return string
	 */
	public function render_navigation() {
		global $mlwQuizMasterNext;
		
		// Ensure quiz_texts is properly initialized
		if ( ! is_object( $this->quiz_texts ) ) {
			$this->quiz_texts = (object) array();
		}
		
		// Prepare button texts with fallbacks
		$start_button_text = __('Start', 'quiz-master-next');
		if ( ! empty( $this->quiz_texts->next_button_text ) ) {
			$start_button_text = $this->quiz_texts->next_button_text;
		}
		if ( ! empty( $this->quiz_texts->start_quiz_survey_text ) ) {
			$start_button_text = $this->quiz_texts->start_quiz_survey_text;
		}

		$args = array(
			'quiz_id'       => $this->options->quiz_id,
			'options'       => $this->options,
			'quiz_data'     => $this->quiz_data,
			'renderer'      => $this,
			'previous_text' => $mlwQuizMasterNext->pluginHelper->qsm_language_support(
				! empty( $this->quiz_texts->previous_button_text ) ? $this->quiz_texts->previous_button_text : 'Previous',
				"quiz_previous_button_text-{$this->options->quiz_id}"
			),
			'next_text'     => $mlwQuizMasterNext->pluginHelper->qsm_language_support(
				! empty( $this->quiz_texts->next_button_text ) ? $this->quiz_texts->next_button_text : 'Next',
				"quiz_next_button_text-{$this->options->quiz_id}"
			),
			'start_text'    => $mlwQuizMasterNext->pluginHelper->qsm_language_support(
				$start_button_text,
				"quiz_next_button_text-{$this->options->quiz_id}"
			),
			'submit_text'   => $mlwQuizMasterNext->pluginHelper->qsm_language_support(
				! empty( $this->quiz_texts->submit_button_text ) ? $this->quiz_texts->submit_button_text : 'Submit',
				"quiz_submit_button_text-{$this->options->quiz_id}"
			),
		);
		
		return qsm_new_get_template_part( 'pagination', $args );
	}
	
	/**
	 * Render pagination header (top navigation)
	 *
	 * @return string
	 */
	public function render_pagination_header() {
		global $mlwQuizMasterNext;
		
		// Ensure quiz_texts is properly initialized
		if ( ! is_object( $this->quiz_texts ) ) {
			$this->quiz_texts = (object) array();
		}
		
		// Prepare button texts with fallbacks
		$start_button_text = __('Start', 'quiz-master-next');
		if ( ! empty( $this->quiz_texts->start_quiz_survey_text ) ) {
			$start_button_text = $this->quiz_texts->start_quiz_survey_text;
		} elseif ( ! empty( $this->quiz_texts->next_button_text ) ) {
			$start_button_text = $this->quiz_texts->next_button_text;
		}
		
		$args = array(
			'quiz_id'       => $this->options->quiz_id,
			'options'       => $this->options,
			'quiz_data'     => $this->quiz_data,
			'renderer'      => $this,
			'previous_text' => $mlwQuizMasterNext->pluginHelper->qsm_language_support(
				! empty( $this->quiz_texts->previous_button_text ) ? $this->quiz_texts->previous_button_text : 'Previous',
				"quiz_previous_button_text-{$this->options->quiz_id}"
			),
			'next_text'     => $mlwQuizMasterNext->pluginHelper->qsm_language_support(
				! empty( $this->quiz_texts->next_button_text ) ? $this->quiz_texts->next_button_text : 'Next',
				"quiz_next_button_text-{$this->options->quiz_id}"
			),
			'start_text'    => $mlwQuizMasterNext->pluginHelper->qsm_language_support(
				$start_button_text,
				"quiz_next_button_text-{$this->options->quiz_id}"
			),
			'submit_text'   => $mlwQuizMasterNext->pluginHelper->qsm_language_support(
				! empty( $this->quiz_texts->submit_button_text ) ? $this->quiz_texts->submit_button_text : 'Submit',
				"quiz_submit_button_text-{$this->options->quiz_id}"
			),
		);
		
		// Register header elements before loading template
		$this->register_pagination_header_elements( $args['quiz_id'], $this, $args );
		
		return qsm_new_get_template_part( 'pagination-header', $args );
	}

	/**
	 * Render hidden inputs
	 *
	 * @return string
	 */
	public function render_hidden_inputs() {
		global $mlwQuizMasterNext, $qmn_total_questions, $qmn_all_questions_count, $quiz_answer_random_ids;
		
		$output = '';
		
		// Hidden questions field (for legacy compatibility)
		$output .= '<input type="hidden" name="qsm_hidden_questions" id="qsm_hidden_questions" value="">';
		
		// Question list
		$question_list = array();
		$total_questions = 0;
		foreach ( $this->pages as $page ) {
			foreach ( $page as $question_id ) {
				$question_list[] = $question_id;
				$total_questions++;
			}
		}

		if ( $this->quiz_options->pagination <= 0 ) {
			?>
			<script>
				var qsmCookieExpiryQRPTwo = new Date();
				qsmCookieExpiryQRPTwo.setTime(qsmCookieExpiryQRPTwo.getTime() + (365*24*60*60*1000));
				var qmsExpiresQRPTwo = "expires="+ qsmCookieExpiryQRPTwo.toUTCString();
				document.cookie = "question_ids_<?php echo esc_js( $this->options->quiz_id ); ?> = <?php echo esc_attr( implode( ',', $question_list ) ); ?>; "+qmsExpiresQRPTwo+"; path=/<?php echo is_ssl() ? '; SameSite=None; Secure' : ''; ?>";
				<?php echo QMNQuizManager::qsm_served_questions_sig_cookie_js( $this->options->quiz_id, array_map( 'intval', $question_list ), 'qmsExpiresQRPTwo' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper. ?>
			</script>
			<?php
		}

		$output .= '<input type="hidden" name="qmn_question_list" value="' . esc_attr( implode( 'Q', $question_list ) ) . '" />';
		// SECURITY: signs the served set so check_answers() grades exactly these questions.
		$output .= QMNQuizManager::qsm_served_questions_sig_input( $this->options->quiz_id, array_map( 'intval', $question_list ) );
		
		// Security and unique identifiers
		$output .= '<input type="hidden" name="qsm_nonce" id="qsm_nonce_' . esc_attr($this->options->quiz_id) . '" value="' . esc_attr( wp_create_nonce( 'qsm_submit_quiz_' . intval( $this->options->quiz_id ) ) ) . '">';
		$output .= '<input type="hidden" name="qsm_unique_key" id="qsm_unique_key_' . esc_attr($this->options->quiz_id) . '" value="' . esc_attr( uniqid() ) . '">';
		
		// Quiz identification
		$output .= '<input type="hidden" class="qmn_quiz_id" name="qmn_quiz_id" id="qmn_quiz_id" value="' . esc_attr( $this->quiz_data['quiz_id'] ) . '" />';
		$output .= '<input type="hidden" name="complete_quiz" value="confirmation" />';
		
		// Question counts (using global variables for legacy compatibility)
		$output .= '<input type="hidden" name="qmn_all_questions_count" id="qmn_all_questions_count" value="' . esc_attr( $qmn_all_questions_count ) . '" />';
		$output .= '<input type="hidden" name="total_questions" id="total_questions" value="' . esc_attr( $qmn_total_questions ) . '" />';
		
		// Timer fields
		$output .= '<input type="hidden" name="timer" id="timer" value="0" />';
		$output .= '<input type="hidden" name="timer_ms" id="timer_ms" value="0"/>';
		$output .= '<input type="hidden" name="current_page" class="current_page_hidden" value="0"/>';
		
		// Answer randomization IDs (if randomizing answers)
		if ( in_array( 'answers', $this->randomness_order, true ) && ! empty( $quiz_answer_random_ids ) ) {
			$output .= '<input type="hidden" name="quiz_answer_random_ids" id="quiz_answer_random_ids_' . esc_attr( $this->quiz_data['quiz_id'] ) . '" value="' . esc_attr( maybe_serialize( $quiz_answer_random_ids ) ) . '" />';
		}
		
		// Payment ID (if present in GET parameters)
		if ( isset( $_GET['payment_id'] ) && '' !== $_GET['payment_id'] ) {
			// Security: keep only token characters so the value cannot carry a shortcode into
			// the block output that core later passes through do_shortcode().
			$payment_id = preg_replace( '/[^A-Za-z0-9_\-]/', '', sanitize_text_field( wp_unslash( $_GET['payment_id'] ) ) );
			$output .= '<input type="hidden" name="main_payment_id" value="' . esc_attr( $payment_id ) . '" />';
		}
		
		return $output;
	}
	
	/**
	 * Render JavaScript data for quiz
	 *
	 * @return string
	 */
	public function render_javascript_data() {
		global $mlwQuizMasterNext, $qmn_json_data;
		// Ensure mlwQuizMasterNext is available
		if ( ! $mlwQuizMasterNext || ! isset( $mlwQuizMasterNext->pluginHelper ) ) {
			return '<script>console.warn("QSM: mlwQuizMasterNext not available for quiz data localization");</script>';
		}

		if ( ! wp_script_is( 'qsm_encryption', 'registered' ) ) {
			wp_register_script( 'qsm_encryption', QSM_PLUGIN_JS_URL . '/crypto-js.js', array( 'jquery' ), $mlwQuizMasterNext->version, true );
		}
		if ( ! wp_script_is( 'qsm_encryption', 'enqueued' ) ) {
			wp_enqueue_script( 'qsm_encryption' );
		}
		
		// Get error messages from quiz texts with language support
		$default_texts   = QMNPluginHelper::get_default_texts();
		$quiz_texts_obj = is_object( $this->quiz_texts ) ? $this->quiz_texts : (object) array();
		$qmn_json_data['error_messages'] = array_merge( $qmn_json_data['error_messages'], array(
			'email_error_text'                  => $mlwQuizMasterNext->pluginHelper->qsm_language_support(
				! empty( $quiz_texts_obj->email_error_text ) ? $quiz_texts_obj->email_error_text : $default_texts['email_error_text'],
				"quiz_email_error_text-{$this->options->quiz_id}"
			),
			'url_error_text'                    => $mlwQuizMasterNext->pluginHelper->qsm_language_support(
				! empty( $quiz_texts_obj->url_error_text ) ? $quiz_texts_obj->url_error_text : $default_texts['url_error_text'],
				"quiz_url_error_text-{$this->options->quiz_id}"
			),
			'empty_error_text'                  => $mlwQuizMasterNext->pluginHelper->qsm_language_support(
				! empty( $quiz_texts_obj->empty_error_text ) ? $quiz_texts_obj->empty_error_text : $default_texts['empty_error_text'],
				"quiz_empty_error_text-{$this->options->quiz_id}"
			),
			'contact_field_required_error_text' => $mlwQuizMasterNext->pluginHelper->qsm_language_support(
				! empty( $quiz_texts_obj->contact_field_required_error_text ) ? $quiz_texts_obj->contact_field_required_error_text : $default_texts['contact_field_required_error_text'],
				"quiz_contact_field_required_error_text-{$this->options->quiz_id}"
			),
			'number_error_text'                 => $mlwQuizMasterNext->pluginHelper->qsm_language_support(
				! empty( $quiz_texts_obj->number_error_text ) ? $quiz_texts_obj->number_error_text : $default_texts['number_error_text'],
				"quiz_number_error_text-{$this->options->quiz_id}"
			),
			'incorrect_error_text'              => $mlwQuizMasterNext->pluginHelper->qsm_language_support(
				! empty( $quiz_texts_obj->incorrect_error_text ) ? $quiz_texts_obj->incorrect_error_text : $default_texts['incorrect_error_text'],
				"quiz_incorrect_error_text-{$this->options->quiz_id}"
			),
			'minlength_error_text'              => $mlwQuizMasterNext->pluginHelper->qsm_language_support(
				! empty( $quiz_texts_obj->minlength_error_text ) ? $quiz_texts_obj->minlength_error_text : $default_texts['minlength_error_text'],
				"quiz_minlength_error_text-{$this->options->quiz_id}"
			),
			'maxlength_error_text'              => $mlwQuizMasterNext->pluginHelper->qsm_language_support(
				! empty( $quiz_texts_obj->maxlength_error_text ) ? $quiz_texts_obj->maxlength_error_text : $default_texts['maxlength_error_text'],
				"quiz_maxlength_error_text-{$this->options->quiz_id}"
			),
			'phone_error_text'                  => $mlwQuizMasterNext->pluginHelper->qsm_language_support(
				! empty( $quiz_texts_obj->phone_error_text ) ? $quiz_texts_obj->phone_error_text : __( 'Phone number is invalid', 'quiz-master-next' ),
				"quiz_phone_error_text-{$this->options->quiz_id}"
			),
			'recaptcha_error_text'              => __( 'ReCaptcha is missing', 'quiz-master-next' ),
		));
		
		// Get text messages with language support
		$correct_answer_text = $mlwQuizMasterNext->pluginHelper->qsm_language_support(
			$this->options->quick_result_correct_answer_text ?? 'Correct!',
			"quiz_quick_result_correct_answer_text-{$this->options->quiz_id}"
		);
		$wrong_answer_text = $mlwQuizMasterNext->pluginHelper->qsm_language_support(
			$this->options->quick_result_wrong_answer_text ?? 'Incorrect!',
			"quiz_quick_result_wrong_answer_text-{$this->options->quiz_id}"
		);
		$quiz_processing_message = $mlwQuizMasterNext->pluginHelper->qsm_language_support(
			$this->options->quiz_processing_message ?? 'Processing...',
			"quiz_quiz_processing_message-{$this->options->quiz_id}"
		);
		$quiz_limit_choice = $mlwQuizMasterNext->pluginHelper->qsm_language_support(
			$this->options->quiz_limit_choice ?? 'You have reached the limit of choices.',
			"quiz_quiz_limit_choice-{$this->options->quiz_id}"
		);

		// Build comprehensive quiz data matching $qmn_json_data structure
		$quiz_data = array(
			// Core quiz info
			'quiz_id'                            => $this->options->quiz_id,
			'quiz_name'                          => $this->options->quiz_name,
			
			// Quiz behavior settings
			'disable_answer'                     => $this->quiz_options->disable_answer_onselect ?? 0,
			'ajax_show_correct'                  => $this->quiz_options->ajax_show_correct ?? 0,
			'progress_bar'                       => $this->quiz_options->progress_bar ?? 0,
			'contact_info_location'              => $this->quiz_options->contact_info_location ?? 0,
			'skip_validation_time_expire'        => $this->quiz_options->skip_validation_time_expire ?? 0,
			'timer_limit'                        => floatval( $this->options->timer_limit ?? 0 ),
			'timer_limit_val'                    => floatval( $this->options->timer_limit ?? 0 ),
			'disable_scroll_next_previous_click' => $this->quiz_options->disable_scroll_next_previous_click ?? 0,
			'disable_scroll_on_result'           => $this->quiz_options->disable_scroll_on_result ?? 0,
			'disable_first_page'                 => intval( $this->quiz_options->disable_first_page ?? 0 ),
			'enable_result_after_timer_end'      => $this->quiz_options->enable_result_after_timer_end ?? 0,
			'enable_quick_result_mc'             => $this->quiz_options->enable_quick_result_mc ?? 0,
			'highlight_correct_answer'           => $this->quiz_options->highlight_correct_answer ?? 1,
			'end_quiz_if_wrong'                  => $this->quiz_options->end_quiz_if_wrong ?? 0,
			'form_disable_autofill'              => $this->quiz_options->form_disable_autofill ?? 0,
			'disable_mathjax'                    => $this->quiz_options->disable_mathjax ?? 0,
			'enable_quick_correct_answer_info'   => $this->quiz_options->enable_quick_correct_answer_info ?? 0,
			'not_allow_after_expired_time'       => $this->quiz_options->not_allow_after_expired_time ?? 0,
			'prevent_reload'                     => $this->quiz_options->prevent_reload ?? 0,
			'limit_email_based_submission'       => $this->quiz_options->limit_email_based_submission ?? 0,
			'total_user_tries'                   => $this->quiz_options->total_user_tries ?? 0,
			'randomness_order'                   => $this->randomness_order,
			
			// Text messages
			'quick_result_correct_answer_text'   => $correct_answer_text,
			'quick_result_wrong_answer_text'     => $wrong_answer_text,
			'quiz_processing_message'            => $quiz_processing_message,
			'quiz_limit_choice'                  => $quiz_limit_choice,
			
			// Time and scheduling
			'scheduled_time_end'                 => strtotime( $this->quiz_options->scheduled_time_end ?? 'now' ),
			
			// User context
			'is_logged_in'                       => is_user_logged_in(),
			
			// Pages data
			'qpages'                             => $this->get_quiz_properties('qpages'),
			'first_page'                         => $this->should_show_first_page(),
			
			// Questions data
			'question_list'                      => $this->get_questions_data(),
			
			// Error messages
			'error_messages'                     => $qmn_json_data['error_messages'],
			
			// System data
			'ajax_url'                           => admin_url( 'admin-ajax.php' ),
			'nonce'                              => wp_create_nonce( 'qsm_quiz_nonce_' . $this->options->quiz_id ),
			'lazy_load_nonce'                    => wp_create_nonce( 'qsm_lazy_load_' . $this->options->quiz_id ),
			
			// QSM-11 specific enhancements
			'template_system'                    => 'renderer',
			'version'                            => '2.0',
			'scroll_to_top'                      => true,
			'timer_auto_start'                   => false,
			'render_type'                        => '11',
		);
		
		if ( $this->options->pagination > 0 ) {
			$quiz_data['pagination'] = array(
				'amount'                 => $this->options->pagination,
				'section_comments'       => $this->options->comment_section,
				'total_questions'        => count($this->questions),
				'previous_text'          => esc_html( $mlwQuizMasterNext->pluginHelper->qsm_language_support( $this->quiz_texts->previous_button_text, "quiz_previous_button_text-{$this->options->quiz_id}" ) ),
				'next_text'              => esc_html( $mlwQuizMasterNext->pluginHelper->qsm_language_support( $this->quiz_texts->next_button_text, "quiz_next_button_text-{$this->options->quiz_id}" ) ),
				'start_quiz_survey_text' => esc_html( $mlwQuizMasterNext->pluginHelper->qsm_language_support( $this->quiz_texts->start_quiz_survey_text, "quiz_start_quiz_text-{$this->options->quiz_id}" ) ),
				'submit_quiz_text'       => esc_html( $mlwQuizMasterNext->pluginHelper->qsm_language_support( $this->quiz_texts->submit_button_text, "quiz_submit_button_text-{$this->options->quiz_id}" ) ),
			);
		}
		
		// Apply filters to allow customization (matching legacy filter)
		$quiz_data = apply_filters( 'qmn_json_data', $quiz_data, $this->options, $this->quiz_data, $this->shortcode_args );
		// The answer key goes to the browser only when an instant-feedback feature
		// checks answers there; otherwise any visitor could read it from the page.
		$send_answer_data = $mlwQuizMasterNext->pluginHelper->quiz_needs_client_answer_data( $quiz_data, $this->options->quiz_id, true );
		$send_answer_info = $send_answer_data && ! empty( $quiz_data['enable_quick_correct_answer_info'] );
		$encryption       = array();
		if ( $send_answer_data ) {
			$encryption['correct_answer_logic'] = ! empty( $this->quiz_options->correct_answer_logic ) ? $this->quiz_options->correct_answer_logic : '';
		}
		$question_ids = array();
		if ( ! empty( $this->pages ) ) {
			foreach ( $this->pages as $item ) {
				$question_ids = array_merge($question_ids, $item);
			}
		}
		$questions_settings = array();
		foreach ( $this->questions as $key => $question ) {
			if ( ! in_array($question['question_id'], $question_ids) ) {
				continue;
			}
			$unserialized_settings = maybe_unserialize( $question['question_settings'] );
			$question_type_new = $question['question_type_new'];
			if ( 11 == $question_type_new ) {
				$questions_settings[ $question['question_id'] ]['file_upload_type'] = $unserialized_settings['file_upload_type'];
				$questions_settings[ $question['question_id'] ]['file_upload_limit'] = $unserialized_settings['file_upload_limit'];
			}
			if ( ! $send_answer_data ) {
				continue;
			}
			$encryption[ $question['question_id'] ]['question_type_new'] = $question_type_new;
			$encryption[ $question['question_id'] ]['answer_array'] = maybe_unserialize( $question['answer_array'] );
			$encryption[ $question['question_id'] ]['settings'] = $unserialized_settings;
			// The Correct Answer Info text is shown only by "Show correct answer info", so leave it out otherwise.
			$encryption[ $question['question_id'] ]['correct_info_text'] = '';
			if ( $send_answer_info && isset( $question['question_answer_info'] ) ) {
				$encryption[ $question['question_id'] ]['correct_info_text'] = $mlwQuizMasterNext->pluginHelper->qsm_language_support( html_entity_decode( $question['question_answer_info'] ), "correctanswerinfo-{$question['question_id']}" );
			}
		}
		
		$quiz_data['questions_settings'] = $questions_settings;
		// Ensure encryption library handle is available for wp_add_inline_script.
		// In some flows, scripts may be enqueued by the new renderer, but this renderer
		// can be used independently (shortcode). Register/enqueue as a fallback.
		// Add encryption data if available
		if ( ! empty( $encryption ) ) {
			$qsm_inline_encrypt_js = '
			if (typeof encryptionKey === "undefined") {
				var encryptionKey = {};
			}
			if (typeof data === "undefined") {
				var data = {};
			}
			if (typeof jsonString === "undefined") {
				var jsonString = {};
			}
			if (typeof encryptedData === "undefined") {
				var encryptedData = {};
			}
			encryptionKey[' . $quiz_data['quiz_id'] . '] = "' . hash('sha256', time() . $quiz_data['quiz_id']) . '";

			data[' . $quiz_data['quiz_id'] . '] = ' . wp_json_encode($encryption) . ';
			jsonString[' . $quiz_data['quiz_id'] . '] = JSON.stringify(data[' . $quiz_data['quiz_id'] . ']);
			encryptedData[' . $quiz_data['quiz_id'] . '] = CryptoJS.AES.encrypt(jsonString[' . $quiz_data['quiz_id'] . '], encryptionKey[' . $quiz_data['quiz_id'] . ']).toString();';
			wp_add_inline_script( 'qsm_encryption', $qsm_inline_encrypt_js, 'after' );
		}
		
		// Output JavaScript with both legacy and new variable names for compatibility
		$output = '<script type="text/javascript">';
		$output .= 'if (typeof window.qmn_quiz_data === "undefined") { window.qmn_quiz_data = {}; }';
		$output .= 'window.qmn_quiz_data[' . intval( $this->options->quiz_id ) . '] = ' . wp_json_encode( $quiz_data ) . ';';
		$output .= '</script>';
		
		return $output;
	}

	/**
	 * Render contact form and return HTML
	 *
	 * @return string
	 */
	public function render_contact_form() {
		// Check if contact fields exist and are properly configured
		if ( empty( $this->contact_fields ) || ! is_array( $this->contact_fields ) ) {
			return '';
		}
		
		ob_start();
		
		$total_fields = count( $this->contact_fields );
		for ( $i = 0; $i < $total_fields; $i++ ) {
			if ( 'true' === $this->contact_fields[ $i ]["enable"] || true === $this->contact_fields[ $i ]["enable"] ) {
				$value = '';
				
				// Set default values for logged in users
				if ( is_user_logged_in() ) {
					$current_user = wp_get_current_user();
					if ( 'name' === $this->contact_fields[ $i ]['use'] ) {
						$value = $current_user->display_name;
					}
					if ( 'email' === $this->contact_fields[ $i ]['use'] ) {
						$value = $current_user->user_email;
					}
				}
				?>
				<div class="qsm_contact_div qsm-contact-type-<?php echo esc_attr( $this->contact_fields[ $i ]['type'] ); ?>">
					<?php
					QSM_Contact_Manager::generate_contact_field($this->contact_fields[ $i ], $i, (object) array_merge( (array)$this->quiz_options, (array)$this->options), $value);
					?>
				</div>
				<?php
			}
		}

		do_action( 'qsm_contact_fields_end' );
		
		return ob_get_clean();
	}

	/**
	 * Get quiz properties
	 *
	 * @return array
	 */
	public function get_quiz_properties( $param = false ) {
		if ( ! empty( $param ) ) {
			switch ( $param ) {
				case 'options':
					$returnValue = $this->options;
					break;
				case 'quiz_data':
					$returnValue = $this->quiz_data;
					break;
				case 'pages':
					$returnValue = $this->pages;
					break;
				case 'qpages':
					$returnValue = $this->qpages;
					break;
				case 'questions':
					$returnValue = $this->questions;
					break;
				default:
					return false;
			}
			return $returnValue;
		}
	}

	/**
	 * Get questions data for JavaScript
	 * Enhanced to provide question IDs and basic info
	 *
	 * @return array
	 */
	public function get_questions_data() {
		$questions_data = array();
		
		if ( ! empty( $this->questions ) && is_array( $this->questions ) ) {
			foreach ( $this->questions as $question ) {
				if ( isset( $question['question_id'] ) ) {
					$questions_data[] = intval( $question['question_id'] );
				}
			}
		}
		
		return $questions_data;
	}

	/* =========================================================================
	 * Quiz Element Wrapper Methods
	 * 
	 * These public methods wrap the rendering logic and are called by the
	 * qsm_render_quiz_elements hook. Each method echoes its output directly.
	 * ========================================================================= */

	/**
	 * Render featured image element
	 * Priority: 5
	 *
	 * @param QSM_New_Pagination_Renderer $renderer
	 */
	public function render_featured_image_element( $renderer ) {
		global $mlwQuizMasterNext;
		
		$saved_quiz_theme = $mlwQuizMasterNext->theme_settings->get_active_quiz_theme_path( $this->options->quiz_id );
		if ( 'default' == $saved_quiz_theme ) {
			$featured_image = get_option( "quiz_featured_image_{$this->options->quiz_id}" );
			$qsm_global_settings = (array) get_option( 'qmn-settings' );
			$qsm_preloader_setting = isset( $qsm_global_settings['enable_preloader'] ) ? $qsm_global_settings['enable_preloader'] : '';
			
			if ( isset( $qsm_preloader_setting ) && $qsm_preloader_setting > 0 && ! empty( $featured_image ) ) {
				echo '<link rel="preload" href="' . esc_url( $featured_image ) . '" as="image">';
			}
			
			if ( "" != $featured_image ) {
				echo '<img class="qsm-quiz-default-feature-image" src="' . esc_url( $featured_image ) . '" alt="' . esc_attr__( 'Featured Image', 'quiz-master-next' ) . '" />';
			}
		}
	}

	/**
	 * Render quiz form element (loads quiz-form.php template)
	 * Priority: 10
	 *
	 * @param QSM_New_Pagination_Renderer $renderer
	 */
	public function render_quiz_form_element( $renderer ) {
		// Prepare template arguments
		$args = array(
			'quiz_id'   => $this->options->quiz_id,
			'options'   => $this->options,
			'quiz_data' => $this->quiz_data,
			'renderer'  => $this,
			'pages'     => $this->pages,
			'questions' => $this->questions,
		);
		
		// Load quiz form template
		echo qsm_new_get_template_part( 'quiz-form', $args );
	}

	/**
	 * Render pagination header element (top navigation)
	 * Priority: 3 (Form Content)
	 *
	 * @param int $quiz_id Quiz ID
	 * @param QSM_New_Pagination_Renderer $renderer Renderer instance
	 * @param array $args Template arguments
	 */
	public function render_pagination_header_element( $quiz_id, $renderer, $args ) {
		echo $this->render_pagination_header();
	}

	/**
	 * Render error message top container
	 * Priority: 10 (Form Content)
	 *
	 * @param int $quiz_id Quiz ID
	 * @param QSM_New_Pagination_Renderer $renderer Renderer instance
	 * @param array $args Template arguments
	 */
	public function render_error_message_top( $quiz_id, $renderer, $args ) {
		echo '<div id="mlw_error_message" class="qsm-error-message qmn_error_message_section"></div>';
	}

	/**
	 * Render quiz top marker
	 * Priority: 15 (Form Content)
	 *
	 * @param int $quiz_id Quiz ID
	 * @param QSM_New_Pagination_Renderer $renderer Renderer instance
	 * @param array $args Template arguments
	 */
	public function render_quiz_top_marker( $quiz_id, $renderer, $args ) {
		echo '<span id="mlw_top_of_quiz"></span>';
	}

	/**
	 * Render timer element
	 * Priority: 25 (Form Content)
	 *
	 * @param int $quiz_id Quiz ID
	 * @param QSM_New_Pagination_Renderer $renderer Renderer instance
	 * @param array $args Template arguments
	 */
	public function render_timer_element( $quiz_id, $renderer, $args ) {
		// echo apply_filters( 'qmn_begin_quiz_form', $this->render_quiz_timer(), $this->options, $this->quiz_data );
	}

	/**
	 * Render first page element
	 * Priority: 30 (Form Content)
	 *
	 * @param int $quiz_id Quiz ID
	 * @param QSM_New_Pagination_Renderer $renderer Renderer instance
	 * @param array $args Template arguments
	 */
	public function render_first_page_element( $quiz_id, $renderer, $args ) {
		echo $this->render_first_page();
	}

	/**
	 * Render quiz pages element
	 * Priority: 40 (Form Content)
	 *
	 * @param int $quiz_id Quiz ID
	 * @param QSM_New_Pagination_Renderer $renderer Renderer instance
	 * @param array $args Template arguments
	 */
	public function render_quiz_pages_element( $quiz_id, $renderer, $args ) {
		echo apply_filters( 'qmn_begin_quiz_questions', '', $this->options, $this->quiz_data );
		$this->render_quiz_pages();
	}

	/**
	 * Render last page element
	 * Priority: 50 (Form Content)
	 *
	 * @param int $quiz_id Quiz ID
	 * @param QSM_New_Pagination_Renderer $renderer Renderer instance
	 * @param array $args Template arguments
	 */
	public function render_last_page_element( $quiz_id, $renderer, $args ) {
		echo $this->render_last_page();
		do_action( 'qsm_after_all_section' );
	}

	/**
	 * Render error message bottom container
	 * Priority: 70 (Form Content)
	 *
	 * @param int $quiz_id Quiz ID
	 * @param QSM_New_Pagination_Renderer $renderer Renderer instance
	 * @param array $args Template arguments
	 */
	public function render_error_message_bottom_element( $quiz_id, $renderer, $args ) {
		echo apply_filters( 'qmn_before_error_message', '', $this->options, $this->quiz_data );
		echo '<div id="mlw_error_message_bottom" class="qsm-error-message qmn_error_message_section"></div>';
	}

	/**
	 * Render hidden inputs element
	 * Priority: 80 (Form Content)
	 *
	 * @param int $quiz_id Quiz ID
	 * @param QSM_New_Pagination_Renderer $renderer Renderer instance
	 * @param array $args Template arguments
	 */
	public function render_hidden_inputs_element( $quiz_id, $renderer, $args ) {
		echo $this->render_hidden_inputs();
	}

	/**
	 * Render form end element
	 * Priority: 95
	 *
	 * @param QSM_New_Pagination_Renderer $renderer
	 */
	public function render_form_end_element( $renderer ) {
		echo $this->render_form_end();
	}

	/**
	 * Render navigation element
	 * Priority: 20 (Container)
	 *
	 * @param QSM_New_Pagination_Renderer $renderer
	 */
	public function render_navigation_element( $renderer ) {
		// Register pagination content elements
		$this->register_pagination_elements();
		
		// Render pagination template
		echo $this->render_navigation();
	}

	/* =========================================================================
	 * Pagination Element Wrapper Methods
	 * 
	 * These public methods wrap the pagination elements and are called by the
	 * qsm_pagination_content hook. Each method echoes its output directly.
	 * ========================================================================= */

	/**
	 * Render page counter
	 * Priority: 10 (Pagination Content)
	 *
	 * @param int $quiz_id Quiz ID
	 * @param QSM_New_Pagination_Renderer $renderer Renderer instance
	 * @param array $args Template arguments
	 */
	public function render_page_counter( $quiz_id, $renderer, $args ) {
		?>
		<div class="qsm-page-counter" style="display: none;"></div>
		<?php
	}

	/**
	 * Render previous button
	 * Priority: 20 (Pagination Content)
	 *
	 * @param int $quiz_id Quiz ID
	 * @param QSM_New_Pagination_Renderer $renderer Renderer instance
	 * @param array $args Template arguments
	 */
	public function render_previous_button( $quiz_id, $renderer, $args, $builder_args = array() ) {
		if ( ! apply_filters( 'qsm_show_previous_button', true, $quiz_id, $args ) ) {
			return;
		}

		$args = array_merge($args, $builder_args);
		echo qsm_new_get_template_part( 'pagination/prev-btn', $args );
	}

	public function qsm_render_previous_button_element( $quiz_id, $renderer, $args, $builder_args = array() ) {
		return $this->render_previous_button($quiz_id, $renderer, $args, $builder_args);
	}

	/**
	 * Render progress bar
	 * Priority: 30 (Pagination Content)
	 *
	 * @param int $quiz_id Quiz ID
	 * @param QSM_New_Pagination_Renderer $renderer Renderer instance
	 * @param array $args Template arguments
	 */
	public function render_progress_bar( $quiz_id, $renderer, $args, $builder_args = array() ) {
		if ( ! apply_filters( 'qsm_show_progress_bar', true, $quiz_id, $args ) ) {
			return;
		}
		
		$args = array_merge($args, $builder_args);
		echo qsm_new_get_template_part( 'pagination/progress-bar', $args );
	}

	public function qsm_render_progress_bar_element( $quiz_id, $renderer, $args, $builder_args = array() ) {
		return $this->render_progress_bar($quiz_id, $renderer, $args, $builder_args);
	}

	/**
	 * Render start button
	 * Priority: 40 (Pagination Content)
	 *
	 * @param int $quiz_id Quiz ID
	 * @param QSM_New_Pagination_Renderer $renderer Renderer instance
	 * @param array $args Template arguments
	 */
	public function render_start_button( $quiz_id, $renderer, $args, $builder_args = array() ) {
		if ( ! apply_filters( 'qsm_show_start_button', true, $quiz_id, $args ) ) {
			return;
		}
		
		$args = array_merge($args, $builder_args);
		echo qsm_new_get_template_part( 'pagination/start-btn', $args );
	}

	public function qsm_render_start_button_element( $quiz_id, $renderer, $args, $builder_args = array() ) {
		return $this->render_start_button($quiz_id, $renderer, $args, $builder_args);
	}

	/**
	 * Render next button
	 * Priority: 50 (Pagination Content)
	 *
	 * @param int $quiz_id Quiz ID
	 * @param QSM_New_Pagination_Renderer $renderer Renderer instance
	 * @param array $args Template arguments
	 */
	public function render_next_button( $quiz_id, $renderer, $args, $builder_args = array() ) {
		if ( ! apply_filters( 'qsm_show_next_button', true, $quiz_id, $args ) ) {
			return;
		}
		
		$args = array_merge($args, $builder_args);
		echo qsm_new_get_template_part( 'pagination/next-btn', $args );
	}

	public function qsm_render_next_button_element( $quiz_id, $renderer, $args, $builder_args = array() ) {
		return $this->render_next_button($quiz_id, $renderer, $args, $builder_args);
	}

	/**
	 * Render submit button
	 * Priority: 60 (Pagination Content)
	 *
	 * @param int $quiz_id Quiz ID
	 * @param QSM_New_Pagination_Renderer $renderer Renderer instance
	 * @param array $args Template arguments
	 */
	public function render_submit_button( $quiz_id, $renderer, $args, $builder_args = array() ) {
		if ( ! apply_filters( 'qsm_show_submit_button', true, $quiz_id, $args ) ) {
			return;
		}

		$args = array_merge($args, $builder_args);
		echo qsm_new_get_template_part( 'pagination/submit', $args );
	}

	public function qsm_render_submit_button_element( $quiz_id, $renderer, $args, $builder_args = array() ) {
		return $this->render_submit_button($quiz_id, $renderer, $args, $builder_args);
	}

	/**
	 * Render JavaScript data element
	 * Priority: 110
	 *
	 * @param QSM_New_Pagination_Renderer $renderer
	 */
	public function render_javascript_data_element( $renderer ) {
		echo $this->render_javascript_data();
	}
}
