<?php
/**
 * Add-on UI compatibility resolution and add-on asset loading.
 *
 * Run from the plugin root, no WordPress needed:
 *
 *     php tests/admin-ui-compat/resolution.php
 *
 * Covers QSM_Addon_Compatibility::get_addons() / uses_new_ui() and
 * QSM_Admin_Assets::enqueue_addon_assets() against stubbed WordPress functions.
 * Exits 1 on the first failed expectation.
 *
 * @package QSM
 */

// phpcs:disable

define( 'ABSPATH', __DIR__ . '/' );
const KIT         = '1.0.0';   // Kit API of this Core.
const FC_NAME     = 'QSM - Flashcards';
const FC_HEADER   = '/qsm-flashcards/qsm-flashcards.php';
const FC_NEW_UI   = '3.0.0';   // First add-on release with the New UI.
const CORE_NEWER  = '11.5.0';  // A Core release newer than this one.
define( 'QSM_ADMIN_UI_VERSION', KIT );
define( 'WP_PLUGIN_DIR', sys_get_temp_dir() . '/qsm-compat-plugins-' . getmypid() );

$GLOBALS['t_filters']  = array();
$GLOBALS['t_options']  = array();
$GLOBALS['t_actions']  = array( 'plugins_loaded' => 1 );
$GLOBALS['t_headers']  = array();
$GLOBALS['t_styles']   = array();
$GLOBALS['t_scripts']  = array();
$GLOBALS['t_localize'] = array();
$GLOBALS['t_kit']      = 0;
$GLOBALS['mlwQuizMasterNext'] = (object) array( 'version' => '11.3.4' );

// WordPress stubs: names and signatures must match WordPress, hence NOSONAR.
function add_filter( $tag, $cb, $priority = 10, $accepted_args = 1 ) { $GLOBALS['t_filters'][ $tag ][] = $cb; } // NOSONAR
function apply_filters( $tag, $value ) { // NOSONAR
	$args = func_get_args();
	foreach ( isset( $GLOBALS['t_filters'][ $tag ] ) ? $GLOBALS['t_filters'][ $tag ] : array() as $cb ) {
		$args[1] = call_user_func_array( $cb, array_slice( $args, 1 ) );
	}
	return $args[1];
}
function sanitize_key( $key ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) ); } // NOSONAR
function get_option( $name, $default = false ) { return isset( $GLOBALS['t_options'][ $name ] ) ? $GLOBALS['t_options'][ $name ] : $default; } // NOSONAR
function get_site_option( $name, $default = false ) { return $default; } // NOSONAR
function is_multisite() { return false; } // NOSONAR
function did_action( $tag ) { return isset( $GLOBALS['t_actions'][ $tag ] ) ? $GLOBALS['t_actions'][ $tag ] : 0; } // NOSONAR
function get_plugin_data( $path ) { return isset( $GLOBALS['t_headers'][ $path ] ) ? $GLOBALS['t_headers'][ $path ] : array(); } // NOSONAR
function get_file_data( $path, $headers, $context = '' ) { $h = isset( $GLOBALS['t_headers'][ $path ] ) ? $GLOBALS['t_headers'][ $path ] : array(); return array_intersect_key( $h + array_fill_keys( array_keys( $headers ), '' ), $headers ); } // NOSONAR
function wp_style_is( $h, $list ) { return isset( $GLOBALS['t_styles'][ $h ] ); } // NOSONAR
function wp_script_is( $h, $list ) { return isset( $GLOBALS['t_scripts'][ $h ] ); } // NOSONAR
function wp_enqueue_style( $h, $src = '', $deps = array(), $ver = false ) { $GLOBALS['t_styles'][ $h ] = $deps; } // NOSONAR
function wp_enqueue_script( $h, $src = '', $deps = array(), $ver = false, $footer = false ) { $GLOBALS['t_scripts'][ $h ] = $deps; } // NOSONAR
function wp_localize_script( $h, $name, $data ) { $GLOBALS['t_localize'][ $h ][ $name ] = $data; } // NOSONAR

class QSM_Admin_UI { // NOSONAR -- stub of Core's class, same name.
	public static function enqueue() { $GLOBALS['t_kit']++; }
}

require_once dirname( __DIR__, 2 ) . '/php/classes/class-qsm-addon-compatibility.php';
require_once dirname( __DIR__, 2 ) . '/php/classes/class-qsm-admin-assets.php';

$failures = 0;
function expect( $label, $actual, $expected ) {
	global $failures;
	if ( $actual === $expected ) {
		echo "ok   - $label\n";
		return;
	}
	$failures++;
	echo "FAIL - $label\n       expected " . var_export( $expected, true ) . "\n       got      " . var_export( $actual, true ) . "\n";
}

/**
 * Fresh state: active plugins, declarations, known New UI releases, Core version.
 */
function scenario( $active, $declared, $known = array(), $core = '11.3.4' ) {
	$GLOBALS['t_filters']             = array();
	$GLOBALS['t_options']             = array( 'active_plugins' => $active );
	$GLOBALS['mlwQuizMasterNext']->version = $core;
	$GLOBALS['t_styles']              = array();
	$GLOBALS['t_scripts']             = array();
	$GLOBALS['t_localize']            = array();
	$GLOBALS['t_kit']                 = 0;
	foreach ( $declared as $slug => $info ) {
		add_filter( 'qsm_addon_ui_compatibility', function ( $addons ) use ( $slug, $info ) {
			$addons[ $slug ] = $info;
			return $addons;
		} );
	}
	add_filter( 'qsm_addon_new_ui_min_versions', function ( $map ) use ( $known ) {
		return array_merge( $map, $known );
	} );
	QSM_Addon_Compatibility::reset();
	return QSM_Addon_Compatibility::get_addons();
}

$fc = array( 'qsm-flashcards/qsm-flashcards.php' );

// 1. Undeclared add-on: Legacy, no notice.
$a = scenario( $fc, array() );
expect( 'undeclared is legacy', $a['qsm-flashcards']['ui'], 'legacy' );
expect( 'undeclared has no notice', $a['qsm-flashcards']['addon_update'] . $a['qsm-flashcards']['core_update'], '' );

// 2. Undeclared, but a published New UI release is known: Add-on Update Required.
@mkdir( WP_PLUGIN_DIR . '/qsm-flashcards', 0777, true );
touch( WP_PLUGIN_DIR . FC_HEADER );
$GLOBALS['t_headers'][ WP_PLUGIN_DIR . FC_HEADER ] = array( 'Name' => FC_NAME, 'Version' => '2.1.0' );
$a = scenario( $fc, array(), array( 'qsm-flashcards' => FC_NEW_UI ) );
expect( 'known release -> addon update', $a['qsm-flashcards']['addon_update'], FC_NEW_UI );
expect( 'name read from header', $a['qsm-flashcards']['name'], FC_NAME );

// 3. New UI add-on on a New UI Core that still reports the last release (QA build, 11.3.4).
$decl = array( 'name' => FC_NAME, 'version' => FC_NEW_UI, 'new_ui' => true, 'min_core' => '11.0.0', 'min_ui_kit' => KIT, 'min_core_new_ui' => '12.0.0' );
$a    = scenario( $fc, array( 'qsm-flashcards' => $decl ) );
expect( 'kit ' . KIT . ' on 11.3.4 build -> new UI', $a['qsm-flashcards']['ui'], 'new' );
expect( 'kit ' . KIT . ' on 11.3.4 build -> no core notice', $a['qsm-flashcards']['core_update'], '' );
expect( 'uses_new_ui', QSM_Addon_Compatibility::uses_new_ui( 'qsm-flashcards' ), true );

// 4. New UI add-on without min_ui_kit: any kit will do.
$d = $decl;
unset( $d['min_ui_kit'] );
$a = scenario( $fc, array( 'qsm-flashcards' => $d ) );
expect( 'no min_ui_kit -> new UI', $a['qsm-flashcards']['ui'], 'new' );

// 5. Add-on built for a newer kit: Legacy + Core Update Required naming min_core_new_ui.
$d = array_merge( $decl, array( 'min_ui_kit' => '1.1.0', 'min_core_new_ui' => CORE_NEWER ) );
$a = scenario( $fc, array( 'qsm-flashcards' => $d ) );
expect( 'newer kit -> legacy', $a['qsm-flashcards']['ui'], 'legacy' );
expect( 'newer kit -> core notice', $a['qsm-flashcards']['core_update'], CORE_NEWER );

// 6. Basic min_core not met (independent of the UI); highest requirement wins.
$d = array_merge( $decl, array( 'min_core' => '11.6.0', 'min_ui_kit' => '1.1.0', 'min_core_new_ui' => CORE_NEWER ) );
$a = scenario( $fc, array( 'qsm-flashcards' => $d ) );
expect( 'min_core higher than min_core_new_ui wins', $a['qsm-flashcards']['core_update'], '11.6.0' );
$d = array( 'name' => 'X', 'version' => '1.0.0', 'min_core' => '11.2.0' );
$a = scenario( $fc, array( 'qsm-flashcards' => $d ) );
expect( 'min_core met -> no notice', $a['qsm-flashcards']['core_update'], '' );

// 7. Legacy declaration naming its first New UI release.
$d = array( 'name' => 'X', 'version' => '2.0.0', 'new_ui' => false, 'min_addon_new_ui' => FC_NEW_UI );
$a = scenario( $fc, array( 'qsm-flashcards' => $d ) );
expect( 'legacy declaration -> addon update', $a['qsm-flashcards']['addon_update'], FC_NEW_UI );

// 8. Slug case: declaration and lookup are normalised the same way.
$a = scenario( $fc, array( 'QSM-Flashcards' => $decl ) );
expect( 'mixed-case lookup', QSM_Addon_Compatibility::uses_new_ui( 'QSM-Flashcards' ), true );

// 9. A lookup before plugins_loaded is not cached.
$GLOBALS['t_actions'] = array();
scenario( $fc, array() );
add_filter( 'qsm_addon_ui_compatibility', function ( $addons ) use ( $decl ) {
	$addons['qsm-flashcards'] = $decl;
	return $addons;
} );
$GLOBALS['t_actions'] = array( 'plugins_loaded' => 1 );
expect( 'early lookup not cached', QSM_Addon_Compatibility::uses_new_ui( 'qsm-flashcards' ), true );

// 10. Asset loading: New UI set with the kit, localize, screens, missing files.
$assets = function ( $all ) {
	$all['qsm-flashcards'] = array(
		'version' => FC_NEW_UI,
		'new_ui'  => array(
			'styles'  => array( array( 'handle' => 'fc-ui', 'src' => 'fc-ui.css', 'screens' => array( 'quiz-questions' ) ) ),
			'scripts' => array(
				array( 'handle' => 'fc-ui-js', 'src' => 'fc-ui.js', 'deps' => array( 'jquery' ), 'localize' => array( 'qsmFcAdmin' => array( 'nonce' => 'n' ) ) ),
				array( 'handle' => 'fc-gone', 'src' => 'gone.js', 'path' => '/nonexistent/gone.js' ),
			),
		),
		'legacy'  => array( 'scripts' => array( array( 'handle' => 'fc-legacy', 'src' => 'fc.js' ) ) ),
	);
	return $all;
};
scenario( $fc, array( 'qsm-flashcards' => $decl ) );
add_filter( 'qsm_admin_addon_assets', $assets );
QSM_Admin_Assets::enqueue_addon_assets( 'quiz-questions' );
expect( 'new UI style depends on kit', $GLOBALS['t_styles']['fc-ui'], array( 'qsm_admin_ui_css' ) );
expect( 'new UI script depends on kit', $GLOBALS['t_scripts']['fc-ui-js'], array( 'jquery', 'qsm_admin_ui_js' ) );
expect( 'localized data attached', $GLOBALS['t_localize']['fc-ui-js']['qsmFcAdmin'], array( 'nonce' => 'n' ) );
expect( 'missing file skipped', isset( $GLOBALS['t_scripts']['fc-gone'] ), false );
expect( 'legacy set not loaded', isset( $GLOBALS['t_scripts']['fc-legacy'] ), false );
expect( 'kit enqueued once', $GLOBALS['t_kit'], 1 );

scenario( $fc, array( 'qsm-flashcards' => $decl ) );
add_filter( 'qsm_admin_addon_assets', $assets );
QSM_Admin_Assets::enqueue_addon_assets( 'settings' );
expect( 'screen-limited style not loaded elsewhere', isset( $GLOBALS['t_styles']['fc-ui'] ), false );

scenario( $fc, array() );
add_filter( 'qsm_admin_addon_assets', $assets );
QSM_Admin_Assets::enqueue_addon_assets( 'quiz-questions' );
expect( 'legacy add-on gets legacy set', $GLOBALS['t_scripts']['fc-legacy'], array() );
expect( 'legacy add-on gets no new UI set', isset( $GLOBALS['t_scripts']['fc-ui-js'] ), false );
expect( 'legacy add-on does not load kit', $GLOBALS['t_kit'], 0 );

@unlink( WP_PLUGIN_DIR . FC_HEADER );
@rmdir( WP_PLUGIN_DIR . '/qsm-flashcards' );
@rmdir( WP_PLUGIN_DIR );

echo $failures ? "\n$failures failed.\n" : "\nAll passed.\n";
exit( $failures ? 1 : 0 );
