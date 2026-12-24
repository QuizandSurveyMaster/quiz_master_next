<?php
/**
 * Server-side Captcha question.
 *
 * The Captcha question used to generate its code in the browser and post it back in the
 * hidden mlw_code_captcha field, and the server only compared two values the client sent.
 * A scripted POST could leave the field out, or send the same value twice, and the result
 * was saved. The code is now issued and checked by the server:
 *   - the browser asks admin-ajax for a challenge (so cached pages still get a fresh one);
 *   - the server stores a hash of the code under a random single-use token and returns the
 *     token plus a PNG of the code (drawn with GD; the code itself is never sent when GD exists);
 *   - on submit, a quiz that served a Captcha question must post a token the server issued
 *     for that quiz and the matching code. The token is deleted on first use.
 *
 * @package QSM
 * @since 11.3.6
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * QSM_Captcha class.
 */
class QSM_Captcha {

	/**
	 * Captcha question type id.
	 */
	const QUESTION_TYPE = 9;

	/**
	 * Characters used in a code. No 0/O, 1/I/L, so the code is readable. Checked case-insensitively.
	 */
	const CHARS = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

	/**
	 * Code length.
	 */
	const LENGTH = 5;

	/**
	 * How long an issued challenge stays valid, in seconds.
	 */
	const TTL = 2 * HOUR_IN_SECONDS;

	/**
	 * Wrong answers allowed on the pre-submit check before the challenge is discarded.
	 */
	const MAX_CHECKS = 5;

	/**
	 * Registers the AJAX endpoints.
	 */
	public static function init() {
		add_action( 'wp_ajax_qsm_get_captcha', array( __CLASS__, 'ajax_get_captcha' ) );
		add_action( 'wp_ajax_nopriv_qsm_get_captcha', array( __CLASS__, 'ajax_get_captcha' ) );
		add_action( 'wp_ajax_qsm_check_captcha', array( __CLASS__, 'ajax_check_captcha' ) );
		add_action( 'wp_ajax_nopriv_qsm_check_captcha', array( __CLASS__, 'ajax_check_captcha' ) );
	}

	/**
	 * Enqueues the front-end script. Called by the Captcha question templates.
	 */
	public static function enqueue_script() {
		global $mlwQuizMasterNext;
		if ( wp_script_is( 'qsm_captcha', 'enqueued' ) ) {
			return;
		}
		wp_enqueue_script( 'qsm_captcha', QSM_PLUGIN_JS_URL . '/qsm-captcha.js', array( 'jquery' ), $mlwQuizMasterNext->version, true );
		wp_localize_script( 'qsm_captcha', 'qsm_captcha_object', array( 'ajaxurl' => admin_url( 'admin-ajax.php' ) ) );
	}

	/**
	 * Enqueues the front-end script when a quiz has a Captcha question.
	 *
	 * Called when the quiz is rendered, so the script is on the page even when the Captcha
	 * question is on a lazy-loaded page (new renderer) or comes from an overridden template.
	 *
	 * @param int $quiz_id Quiz ID.
	 */
	public static function maybe_enqueue_for_quiz( $quiz_id ) {
		if ( ! empty( self::captcha_question_ids( $quiz_id ) ) ) {
			self::enqueue_script();
		}
	}

	/**
	 * Published Captcha question ids of a quiz.
	 *
	 * @param int $quiz_id Quiz ID.
	 * @return int[]
	 */
	public static function captcha_question_ids( $quiz_id ) {
		static $cache = array();
		$quiz_id = intval( $quiz_id );
		if ( isset( $cache[ $quiz_id ] ) ) {
			return $cache[ $quiz_id ];
		}
		$ids = array();
		foreach ( (array) QSM_Questions::load_questions_by_pages( $quiz_id ) as $question_id => $question ) {
			if ( ! isset( $question['question_type_new'] ) || self::QUESTION_TYPE !== intval( $question['question_type_new'] ) ) {
				continue;
			}
			if ( isset( $question['settings']['isPublished'] ) && 0 === intval( $question['settings']['isPublished'] ) ) {
				continue;
			}
			$ids[] = intval( $question_id );
		}
		$cache[ $quiz_id ] = $ids;
		return $ids;
	}

	/**
	 * Transient key for a token.
	 *
	 * @param string $token Token.
	 * @return string
	 */
	private static function key( $token ) {
		return 'qsm_captcha_' . $token;
	}

	/**
	 * Reads a token from the request. Tokens are 32 lowercase hex characters.
	 *
	 * @param string $field Request field.
	 * @return string Empty string when missing or malformed.
	 */
	private static function request_token( $field ) {
		$token = isset( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		return preg_match( '/^[a-f0-9]{32}$/D', $token ) ? $token : '';
	}

	/**
	 * Hash of a code, bound to its token and quiz.
	 *
	 * @param string $code    Code.
	 * @param string $token   Token.
	 * @param int    $quiz_id Quiz ID.
	 * @return string
	 */
	private static function hash_code( $code, $token, $quiz_id ) {
		return hash_hmac( 'sha256', 'qsm_captcha|' . intval( $quiz_id ) . '|' . $token . '|' . strtoupper( trim( (string) $code ) ), wp_salt( 'nonce' ) );
	}

	/**
	 * Issues a new challenge for a quiz.
	 *
	 * @param int $quiz_id Quiz ID.
	 * @return array { token, image } and, only when GD is unavailable, code.
	 */
	public static function issue( $quiz_id ) {
		$code  = '';
		$max   = strlen( self::CHARS ) - 1;
		for ( $i = 0; $i < self::LENGTH; $i++ ) {
			$code .= self::CHARS[ random_int( 0, $max ) ];
		}
		$token = bin2hex( random_bytes( 16 ) );
		set_transient(
			self::key( $token ),
			array(
				'quiz_id' => intval( $quiz_id ),
				'hash'    => self::hash_code( $code, $token, $quiz_id ),
				'checks'  => 0,
				'expires' => time() + self::TTL,
			),
			self::TTL
		);
		$challenge = array(
			'token' => $token,
			'image' => self::render_image( $code ),
		);
		if ( '' === $challenge['image'] ) {
			// No GD: the browser draws the code on the canvas as before. The token still has
			// to come from the server and is single-use, so a forged or missing code fails.
			$challenge['code'] = $code;
		}
		return $challenge;
	}

	/**
	 * Draws a code as a PNG data URI sized for the 100x50 captcha canvas.
	 *
	 * @param string $code Code.
	 * @return string Data URI, or an empty string when GD is unavailable.
	 */
	private static function render_image( $code ) {
		if ( ! function_exists( 'imagecreatetruecolor' ) || ! function_exists( 'imagepng' ) ) {
			return '';
		}
		$width  = 100;
		$height = 50;
		$small  = imagecreatetruecolor( 50, 25 );
		if ( ! $small ) {
			return '';
		}
		imagefill( $small, 0, 0, imagecolorallocate( $small, 255, 255, 255 ) );
		$ink = imagecolorallocate( $small, 0, 0, 0 );
		$len = strlen( $code );
		for ( $i = 0; $i < $len; $i++ ) {
			imagestring( $small, 4, 3 + $i * 9, random_int( 2, 8 ), $code[ $i ], $ink );
		}
		$image = imagecreatetruecolor( $width, $height );
		imagecopyresampled( $image, $small, 0, 0, 0, 0, $width, $height, 50, 25 );
		imagedestroy( $small );
		for ( $i = 0; $i < 4; $i++ ) {
			$noise = imagecolorallocate( $image, random_int( 120, 200 ), random_int( 120, 200 ), random_int( 120, 200 ) );
			imageline( $image, random_int( 0, $width ), random_int( 0, $height ), random_int( 0, $width ), random_int( 0, $height ), $noise );
		}
		ob_start();
		imagepng( $image );
		$png = ob_get_clean();
		imagedestroy( $image );
		return $png ? 'data:image/png;base64,' . base64_encode( $png ) : ''; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * AJAX: issue a challenge.
	 */
	public static function ajax_get_captcha() {
		$quiz_id = isset( $_POST['quiz_id'] ) ? intval( $_POST['quiz_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		// Only quizzes with a Captcha question get challenges, so the endpoint cannot be used
		// to write transients for arbitrary ids.
		if ( $quiz_id <= 0 || empty( self::captcha_question_ids( $quiz_id ) ) ) {
			wp_send_json_error();
		}
		nocache_headers();
		wp_send_json_success( self::issue( $quiz_id ) );
	}

	/**
	 * AJAX: check an answer before submit, without using up the token.
	 *
	 * Lets the quiz tell the taker about a typo inline, as the old browser-only check did.
	 * After MAX_CHECKS wrong answers the challenge is discarded and the browser fetches a new one.
	 */
	public static function ajax_check_captcha() {
		$token  = self::request_token( 'token' );
		$answer = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$stored = '' !== $token ? get_transient( self::key( $token ) ) : false;
		if ( ! is_array( $stored ) ) {
			wp_send_json_success( array( 'valid' => false, 'expired' => true ) );
		}
		if ( hash_equals( $stored['hash'], self::hash_code( $answer, $token, $stored['quiz_id'] ) ) ) {
			wp_send_json_success( array( 'valid' => true, 'expired' => false ) );
		}
		++$stored['checks'];
		if ( $stored['checks'] >= self::MAX_CHECKS ) {
			delete_transient( self::key( $token ) );
			wp_send_json_success( array( 'valid' => false, 'expired' => true ) );
		}
		$ttl = isset( $stored['expires'] ) ? intval( $stored['expires'] ) - time() : self::TTL;
		if ( $ttl <= 0 ) {
			delete_transient( self::key( $token ) );
			wp_send_json_success( array( 'valid' => false, 'expired' => true ) );
		}
		set_transient( self::key( $token ), $stored, $ttl );
		wp_send_json_success( array( 'valid' => false, 'expired' => false ) );
	}

	/**
	 * Verifies the submitted challenge and uses up its token.
	 *
	 * @param int $quiz_id Quiz ID.
	 * @return bool
	 */
	public static function verify_submission( $quiz_id ) {
		$token  = self::request_token( 'mlw_code_captcha' );
		$answer = isset( $_POST['mlw_user_captcha'] ) ? sanitize_text_field( wp_unslash( $_POST['mlw_user_captcha'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( '' === $token || '' === $answer ) {
			return false;
		}
		$stored = get_transient( self::key( $token ) );
		// Single use: a solved challenge cannot be replayed for more submissions. Only the
		// request whose delete succeeds may use it, so two parallel submits cannot both pass.
		if ( ! is_array( $stored ) || ! delete_transient( self::key( $token ) ) || intval( $stored['quiz_id'] ) !== intval( $quiz_id ) ) {
			return false;
		}
		return hash_equals( $stored['hash'], self::hash_code( $answer, $token, $quiz_id ) );
	}

	/**
	 * Whether a submission has to pass the Captcha check.
	 *
	 * True when a published Captcha question was part of the set served to this taker. The
	 * served set is the signed qmn_question_list when its signature is valid; otherwise every
	 * question in the quiz counts, so leaving the list out cannot skip the check. Questions in
	 * the verified hidden set (qsm_verified_hidden_questions, supplied by an add-on) are left
	 * out; without such a verifier a Captcha hidden by conditional logic is still required,
	 * as it already was before 11.3.6. Server-to-server callers can opt out through the
	 * qsm_captcha_required filter.
	 *
	 * @param int   $quiz_id          Quiz ID.
	 * @param array $hidden_questions Verified hidden question ids.
	 * @return bool
	 */
	public static function is_required( $quiz_id, $hidden_questions = array() ) {
		$captchas = self::captcha_question_ids( $quiz_id );
		if ( empty( $captchas ) ) {
			return false;
		}
		$posted_list = isset( $_POST['qmn_question_list'] ) ? QMNQuizManager::qsm_parse_question_id_list( sanitize_text_field( wp_unslash( $_POST['qmn_question_list'] ) ), 'Q' ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$posted_sig  = isset( $_POST['qsm_question_list_sig'] ) ? sanitize_text_field( wp_unslash( $_POST['qsm_question_list_sig'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( QMNQuizManager::qsm_verify_served_questions( $quiz_id, $posted_list, $posted_sig ) ) {
			$captchas = array_intersect( $captchas, $posted_list );
		}
		$hidden   = array_map( 'intval', array_filter( (array) $hidden_questions, 'is_numeric' ) );
		$captchas = array_diff( $captchas, $hidden );
		return (bool) apply_filters( 'qsm_captcha_required', ! empty( $captchas ), $quiz_id, $captchas );
	}

	/**
	 * Captcha gate for a submission.
	 *
	 * @param int   $quiz_id          Quiz ID.
	 * @param array $hidden_questions Verified hidden question ids.
	 * @return bool True when the submission may be saved.
	 */
	public static function submission_passes( $quiz_id, $hidden_questions = array() ) {
		if ( ! self::is_required( $quiz_id, $hidden_questions ) ) {
			return true;
		}
		return self::verify_submission( $quiz_id );
	}
}

QSM_Captcha::init();
