<?php
/**
 * Storage, access control and gated delivery for File Upload question submissions.
 *
 * Before this class, File Upload answers were written to the public uploads tree
 * as parentless "inherit" attachments, so anyone could list them through
 * /wp/v2/media and download them by URL. This class:
 *
 *  - stores new uploads in uploads/qsm-quiz-uploads/ (direct access denied via
 *    .htaccess / web.config) under an unguessable name, as "private" attachments;
 *  - hides QSM uploads (new and legacy, matched by the "qsmfileupload_" title
 *    prefix) from the media REST route and Media Library for users who cannot
 *    view quiz results; and
 *  - serves files only through an admin-ajax handler that authorizes either a
 *    results viewer (manage_options / qsm_view_results) or the submitter, via a
 *    short-lived signed token on their own result link.
 *
 * @package QSM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QSM_File_Upload_Security {

	/** Title / file-name prefix that identifies a QSM upload (new and legacy). */
	const PREFIX = 'qsmfileupload_';

	/** Folder under the uploads basedir that holds quiz uploads. */
	const SUBDIR = 'qsm-quiz-uploads';

	/** admin-ajax action for the download handler. */
	const ACTION = 'qsm_download_quiz_file';

	/** Query var that tells the posts_where filter to hide QSM uploads. */
	const QUERY_FLAG = 'qsm_hide_quiz_uploads';

	/** Post meta holding the submitter's original file name. */
	const META_ORIGINAL_NAME = '_qsm_original_filename';

	/** Mime types safe to render inline; everything else is forced to download. */
	const INLINE_MIMES = array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf' );

	/**
	 * Register hooks. Called once when the file is loaded.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'rest_attachment_query', array( __CLASS__, 'flag_attachment_query' ) );
		add_filter( 'ajax_query_attachments_args', array( __CLASS__, 'flag_attachment_query' ) );
		add_filter( 'posts_where', array( __CLASS__, 'exclude_uploads_where' ), 10, 2 );
		add_filter( 'rest_prepare_attachment', array( __CLASS__, 'strip_rest_attachment' ), 10, 2 );
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'handle_download' ) );
		add_action( 'wp_ajax_nopriv_' . self::ACTION, array( __CLASS__, 'handle_download' ) );
	}

	/* ------------------------------------------------------------------ *
	 * Access helpers
	 * ------------------------------------------------------------------ */

	/**
	 * Whether the current user may see quiz uploads. Mirrors QSM's result screens.
	 *
	 * @return bool
	 */
	public static function can_view() {
		return current_user_can( 'manage_options' ) || current_user_can( 'qsm_view_results' );
	}

	/**
	 * Whether an attachment is a QSM File Upload submission.
	 *
	 * @param WP_Post|int $post Attachment post or id.
	 * @return bool
	 */
	public static function is_quiz_upload( $post ) {
		$post = get_post( $post );
		return $post instanceof WP_Post
			&& 'attachment' === $post->post_type
			&& 0 === strpos( (string) $post->post_title, self::PREFIX );
	}

	/* ------------------------------------------------------------------ *
	 * REST / Media Library hiding (also covers legacy public uploads)
	 * ------------------------------------------------------------------ */

	/**
	 * Mark an attachment listing query (/wp/v2/media or Media Library grid) so
	 * exclude_uploads_where() hides QSM uploads from it.
	 *
	 * @param array $args WP_Query args.
	 * @return array
	 */
	public static function flag_attachment_query( $args ) {
		if ( ! self::can_view() ) {
			$args[ self::QUERY_FLAG ] = true;
		}
		return $args;
	}

	/**
	 * Add the exclusion to queries flagged by flag_attachment_query(). Scoped by
	 * the query flag, so it can never leak onto an unrelated query.
	 *
	 * @param string   $where WHERE clause.
	 * @param WP_Query $query The query.
	 * @return string
	 */
	public static function exclude_uploads_where( $where, $query ) {
		if ( $query instanceof WP_Query && $query->get( self::QUERY_FLAG ) ) {
			global $wpdb;
			$where .= $wpdb->prepare( " AND {$wpdb->posts}.post_title NOT LIKE %s", $wpdb->esc_like( self::PREFIX ) . '%' );
		}
		return $where;
	}

	/**
	 * Strip file URLs from /wp/v2/media/<id> for a QSM upload, which is otherwise
	 * reachable by guessing the sequential id.
	 *
	 * @param WP_REST_Response $response Response.
	 * @param WP_Post          $post     Attachment.
	 * @return WP_REST_Response
	 */
	public static function strip_rest_attachment( $response, $post ) {
		if ( self::is_quiz_upload( $post ) && ! self::can_view() ) {
			$data = $response->get_data();
			unset( $data['guid'], $data['source_url'], $data['media_details'] );
			if ( isset( $data['description']['rendered'] ) ) {
				$data['description']['rendered'] = '';
			}
			$response->set_data( $data );
		}
		return $response;
	}

	/* ------------------------------------------------------------------ *
	 * Protected storage
	 * ------------------------------------------------------------------ */

	/**
	 * Create the protected folder and its deny files if missing.
	 *
	 * @return string Absolute folder path.
	 */
	private static function ensure_dir() {
		$uploads = wp_get_upload_dir();
		$path    = trailingslashit( $uploads['basedir'] ) . self::SUBDIR . '/';

		if ( ! is_dir( $path ) ) {
			wp_mkdir_p( $path );
		}

		$files = array(
			'index.php'  => "<?php\n// Silence is golden.\n",
			'.htaccess'  => "# QSM quiz uploads - deny direct web access.\n"
				. "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n"
				. "<IfModule !mod_authz_core.c>\n\tOrder allow,deny\n\tDeny from all\n</IfModule>\n",
			'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
				. "<configuration>\n\t<system.webServer>\n\t\t<authorization>\n"
				. "\t\t\t<deny users=\"*\" />\n"
				. "\t\t</authorization>\n\t</system.webServer>\n</configuration>\n",
		);
		foreach ( $files as $name => $contents ) {
			if ( ! file_exists( $path . $name ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.NoSilencedErrors.Discouraged
				@file_put_contents( $path . $name, $contents );
			}
		}
		return $path;
	}

	/**
	 * upload_dir filter: send a single upload into the protected folder (flat).
	 *
	 * @param array $dirs Upload dir data.
	 * @return array
	 */
	public static function upload_dir_filter( $dirs ) {
		$subdir         = '/' . self::SUBDIR;
		$dirs['path']   = $dirs['basedir'] . $subdir;
		$dirs['url']    = $dirs['baseurl'] . $subdir;
		$dirs['subdir'] = $subdir;
		return $dirs;
	}

	/**
	 * Store one $_FILES entry as a protected, private attachment.
	 *
	 * The stored file gets a random name; the submitter's original name is kept
	 * only in post meta for display / download.
	 *
	 * @param array  $file          One $_FILES entry.
	 * @param string $original_name Sanitized original file name.
	 * @return int|WP_Error Attachment id, or error.
	 */
	public static function store( $file, $original_name ) {
		$ext          = strtolower( pathinfo( $original_name, PATHINFO_EXTENSION ) );
		$file['name'] = self::PREFIX . wp_generate_password( 32, false ) . ( $ext ? '.' . $ext : '' );

		self::ensure_dir();
		add_filter( 'upload_dir', array( __CLASS__, 'upload_dir_filter' ) );
		$moved = wp_handle_upload( $file, array( 'test_form' => false ) );
		remove_filter( 'upload_dir', array( __CLASS__, 'upload_dir_filter' ) );

		if ( ! $moved || isset( $moved['error'] ) ) {
			return new WP_Error( 'qsm_upload_failed', $moved ? $moved['error'] : __( 'Upload failed!', 'quiz-master-next' ) );
		}

		$attach_id = wp_insert_attachment(
			array(
				'guid'           => $moved['url'],
				'post_mime_type' => $moved['type'],
				'post_title'     => preg_replace( '/\\.[^.]+$/', '', wp_basename( $moved['file'] ) ),
				'post_content'   => '',
				'post_status'    => 'private',
			),
			$moved['file'],
			0
		);
		if ( ! $attach_id || is_wp_error( $attach_id ) ) {
			wp_delete_file( $moved['file'] );
			return new WP_Error( 'qsm_upload_failed', __( 'Upload failed!', 'quiz-master-next' ) );
		}

		include_once ABSPATH . 'wp-admin/includes/image.php';
		wp_update_attachment_metadata( $attach_id, wp_generate_attachment_metadata( $attach_id, $moved['file'] ) );
		update_post_meta( $attach_id, self::META_ORIGINAL_NAME, $original_name );

		return $attach_id;
	}

	/* ------------------------------------------------------------------ *
	 * Cleanup when results are deleted
	 * ------------------------------------------------------------------ */

	/**
	 * Permanently delete the File Upload files attached to quiz results.
	 *
	 * Call this from every code path that deletes (or trashes) a result, with
	 * the rows read BEFORE they are removed from the database. Only QSM uploads
	 * are deleted, so a tampered file_id cannot remove other media.
	 *
	 * @param array $rows mlw_results rows (objects or arrays).
	 * @return int Number of files deleted.
	 */
	public static function delete_result_files( $rows ) {
		global $mlwQuizMasterNext;
		$deleted = 0;
		foreach ( (array) $rows as $row ) {
			$row = (object) $row;
			if ( empty( $row->result_id ) ) {
				continue;
			}
			if ( $mlwQuizMasterNext->pluginHelper->is_new_format_result( $row ) ) {
				$results = $mlwQuizMasterNext->pluginHelper->get_formated_result_data( $row->result_id );
			} else {
				$results = maybe_unserialize( $row->quiz_results );
			}
			if ( empty( $results[1] ) || ! is_array( $results[1] ) ) {
				continue;
			}
			foreach ( $results[1] as $answer ) {
				if ( ! is_array( $answer ) || ! isset( $answer['question_type'] ) || 11 !== intval( $answer['question_type'] ) ) {
					continue;
				}
				$file_id = isset( $answer['user_answer']['file_id'] ) ? absint( $answer['user_answer']['file_id'] ) : 0;
				if ( $file_id && self::is_quiz_upload( $file_id ) && wp_delete_attachment( $file_id, true ) ) {
					$deleted++;
				}
			}
		}
		return $deleted;
	}

	/**
	 * Delete the File Upload files of the given result ids.
	 *
	 * @param int[] $result_ids Result ids.
	 * @return int Number of files deleted.
	 */
	public static function delete_files_for_result_ids( $result_ids ) {
		global $wpdb;
		$result_ids = array_filter( array_map( 'absint', (array) $result_ids ) );
		if ( empty( $result_ids ) ) {
			return 0;
		}
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}mlw_results WHERE result_id IN (" . implode( ',', array_fill( 0, count( $result_ids ), '%d' ) ) . ')', // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				$result_ids
			)
		);
		return self::delete_result_files( $rows );
	}

	/* ------------------------------------------------------------------ *
	 * Gated delivery
	 * ------------------------------------------------------------------ */

	/**
	 * HMAC binding a file id to an expiry.
	 *
	 * @param int $file_id Attachment id.
	 * @param int $exp     Unix expiry.
	 * @return string
	 */
	private static function token( $file_id, $exp ) {
		return hash_hmac( 'sha256', absint( $file_id ) . '|' . absint( $exp ), wp_salt( 'auth' ) );
	}

	/**
	 * Gated download URL. Results viewers are authorized by capability; anyone
	 * else (the submitter on their own result page) gets a signed, expiring token.
	 *
	 * @param int $file_id Attachment id.
	 * @return string
	 */
	public static function download_url( $file_id ) {
		$args = array(
			'action'  => self::ACTION,
			'file_id' => absint( $file_id ),
		);
		if ( ! self::can_view() ) {
			$args['exp']   = time() + (int) apply_filters( 'qsm_quiz_file_token_expiry', DAY_IN_SECONDS );
			$args['token'] = self::token( $file_id, $args['exp'] );
		}
		return add_query_arg( $args, admin_url( 'admin-ajax.php' ) );
	}

	/**
	 * Whether the current request may download $file_id.
	 *
	 * @param int $file_id Attachment id.
	 * @return bool
	 */
	private static function request_authorized( $file_id ) {
		if ( self::can_view() ) {
			return true;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- authorized by HMAC token instead.
		$exp   = isset( $_GET['exp'] ) ? absint( $_GET['exp'] ) : 0;
		$token = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
		// phpcs:enable
		return $exp >= time() && hash_equals( self::token( $file_id, $exp ), $token );
	}

	/**
	 * Terminate with an error status.
	 *
	 * @param int $code HTTP status.
	 * @return void
	 */
	private static function deny( $code = 403 ) {
		nocache_headers();
		wp_die(
			esc_html__( 'You are not allowed to access this file.', 'quiz-master-next' ),
			esc_html__( 'Forbidden', 'quiz-master-next' ),
			array( 'response' => $code )
		);
	}

	/**
	 * admin-ajax handler: authorize, then stream the file.
	 *
	 * @return void
	 */
	public static function handle_download() {
		$file_id = isset( $_GET['file_id'] ) ? absint( $_GET['file_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! $file_id || ! self::request_authorized( $file_id ) ) {
			self::deny();
		}
		if ( ! self::is_quiz_upload( $file_id ) ) {
			self::deny( 404 );
		}
		$file = get_attached_file( $file_id );
		if ( ! $file || ! file_exists( $file ) ) {
			self::deny( 404 );
		}

		$mime = get_post_mime_type( $file_id );
		$mime = $mime ? $mime : 'application/octet-stream';
		$name = get_post_meta( $file_id, self::META_ORIGINAL_NAME, true );
		$name = sanitize_file_name( $name ? $name : wp_basename( $file ) );
		// Only render known-safe types inline; HTML/SVG/etc. always download.
		$disposition = in_array( $mime, self::INLINE_MIMES, true ) ? 'inline' : 'attachment';

		nocache_headers();
		header( 'Content-Type: ' . $mime );
		header( 'Content-Disposition: ' . $disposition . '; filename="' . $name . '"' );
		header( 'Content-Length: ' . filesize( $file ) );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}
}

QSM_File_Upload_Security::init();
