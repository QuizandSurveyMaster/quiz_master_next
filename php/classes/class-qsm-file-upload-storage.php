<?php
/**
 * Protected storage and gated delivery for File Upload question submissions.
 *
 * Files uploaded through a File Upload question used to be written to the public
 * uploads folder and registered as a parentless, public ("inherit") attachment,
 * so anyone could download them directly. This file instead:
 *
 *  - stores new uploads in a dedicated wp-content/uploads/qsm-quiz-uploads/
 *    folder that denies direct web access (.htaccess / web.config) and carries an
 *    unguessable file name, so the raw URL cannot be reached or guessed;
 *  - registers the attachment as "private" rather than "inherit", keeping it off
 *    the public media REST route; and
 *  - serves the file only through a download handler that authorizes either a
 *    user who can view quiz results (manage_options / qsm_view_results) or the
 *    quiz taker who submitted it, via a short-lived signed token on their own
 *    result link.
 *
 * Capability and quiz-upload identification helpers live in
 * class-qsm-file-upload-access.php and are reused here.
 *
 * @package QSM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Subfolder (under the uploads basedir) that holds quiz file uploads.
 */
function qsm_quiz_uploads_subdir() {
	return 'qsm-quiz-uploads';
}

/**
 * Return the protected quiz-uploads directory (path + url), creating and
 * hardening it on first use.
 *
 * @return array{path:string,url:string}
 */
function qsm_quiz_uploads_dir() {
	$uploads = wp_get_upload_dir();
	$subdir  = qsm_quiz_uploads_subdir();
	$path    = trailingslashit( $uploads['basedir'] ) . $subdir;
	$url     = trailingslashit( $uploads['baseurl'] ) . $subdir;

	if ( ! is_dir( $path ) ) {
		wp_mkdir_p( $path );
	}
	qsm_protect_quiz_uploads_dir( $path );

	return array(
		'path' => $path,
		'url'  => $url,
	);
}

/**
 * Drop the files that deny direct web access to the quiz-uploads folder.
 * Written once; cheap no-op when already present.
 *
 * @param string $path Absolute directory path.
 * @return void
 */
function qsm_protect_quiz_uploads_dir( $path ) {
	$path = trailingslashit( $path );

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
		$file = $path . $name;
		if ( ! file_exists( $file ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			@file_put_contents( $file, $contents ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
	}
}

/**
 * upload_dir filter that redirects a single quiz upload into the protected
 * folder (flat, no year/month). Added and removed around wp_handle_upload() by
 * the File Upload question handler, so it never affects other uploads.
 *
 * @param array $dirs Upload directory data.
 * @return array
 */
function qsm_quiz_upload_dir_filter( $dirs ) {
	$subdir         = '/' . qsm_quiz_uploads_subdir();
	$dirs['path']   = $dirs['basedir'] . $subdir;
	$dirs['url']    = $dirs['baseurl'] . $subdir;
	$dirs['subdir'] = $subdir;
	return $dirs;
}

/**
 * Signed token binding a file id to an expiry, so the quiz taker who submitted a
 * file can open it from their own result link without being able to reach anyone
 * else's upload.
 *
 * @param int $file_id Attachment id.
 * @param int $exp     Unix expiry timestamp.
 * @return string
 */
function qsm_quiz_file_token( $file_id, $exp ) {
	return hash_hmac( 'sha256', absint( $file_id ) . '|' . absint( $exp ), wp_salt( 'auth' ) );
}

/**
 * Validate a quiz-file token for a given file id.
 *
 * @param int    $file_id Attachment id.
 * @param int    $exp     Unix expiry timestamp.
 * @param string $token   Token to check.
 * @return bool
 */
function qsm_verify_quiz_file_token( $file_id, $exp, $token ) {
	$exp = absint( $exp );
	if ( ! $exp || $exp < time() ) {
		return false;
	}
	return hash_equals( qsm_quiz_file_token( $file_id, $exp ), (string) $token );
}

/**
 * Build the gated download URL for a quiz upload.
 *
 * @param int  $file_id    Attachment id.
 * @param bool $with_token Append a signed, expiring token (for the submitter's
 *                         own result link; admins are authorized by capability).
 * @return string
 */
function qsm_quiz_file_download_url( $file_id, $with_token = false ) {
	$url = add_query_arg(
		array(
			'action'  => 'qsm_download_quiz_file',
			'file_id' => absint( $file_id ),
		),
		admin_url( 'admin-ajax.php' )
	);

	if ( $with_token ) {
		$exp = time() + (int) apply_filters( 'qsm_quiz_file_token_expiry', DAY_IN_SECONDS );
		$url = add_query_arg(
			array(
				'exp'   => $exp,
				'token' => qsm_quiz_file_token( $file_id, $exp ),
			),
			$url
		);
	}

	return $url;
}

/**
 * Send a terminal error response for a denied/invalid download.
 *
 * @param int $code HTTP status code.
 * @return void
 */
function qsm_quiz_file_download_deny( $code = 403 ) {
	status_header( $code );
	nocache_headers();
	wp_die(
		esc_html__( 'You are not allowed to access this file.', 'quiz-master-next' ),
		esc_html__( 'Forbidden', 'quiz-master-next' ),
		array( 'response' => $code )
	);
}

/**
 * admin-ajax handler that streams a quiz upload after authorizing the request.
 *
 * Access is granted to a user who can view quiz results, or to a valid signed
 * token bound to the requested file id. Everything else gets 403/404.
 *
 * @return void
 */
function qsm_handle_quiz_file_download() {
	$file_id = isset( $_GET['file_id'] ) ? absint( $_GET['file_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( ! $file_id ) {
		qsm_quiz_file_download_deny();
	}

	$authorized = qsm_can_view_quiz_uploads();
	if ( ! $authorized ) {
		$exp   = isset( $_GET['exp'] ) ? absint( $_GET['exp'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$token = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$authorized = qsm_verify_quiz_file_token( $file_id, $exp, $token );
	}
	if ( ! $authorized ) {
		qsm_quiz_file_download_deny();
	}

	$post = get_post( $file_id );
	if ( ! $post || 'attachment' !== $post->post_type || ! qsm_is_quiz_upload( $post ) ) {
		qsm_quiz_file_download_deny( 404 );
	}

	$file = get_attached_file( $file_id );
	if ( ! $file || ! file_exists( $file ) ) {
		qsm_quiz_file_download_deny( 404 );
	}

	$mime          = get_post_mime_type( $file_id );
	$mime          = $mime ? $mime : 'application/octet-stream';
	$download_name = get_post_meta( $file_id, '_qsm_original_filename', true );
	$download_name = $download_name ? $download_name : wp_basename( $file );

	nocache_headers();
	header( 'Content-Type: ' . $mime );
	header( 'Content-Disposition: inline; filename="' . sanitize_file_name( $download_name ) . '"' );
	header( 'Content-Length: ' . filesize( $file ) );
	header( 'X-Content-Type-Options: nosniff' );

	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
	readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_readfile
	exit;
}
add_action( 'wp_ajax_qsm_download_quiz_file', 'qsm_handle_quiz_file_download' );
add_action( 'wp_ajax_nopriv_qsm_download_quiz_file', 'qsm_handle_quiz_file_download' );
