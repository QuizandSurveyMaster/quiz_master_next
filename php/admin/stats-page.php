<?php
/**
 * This file creates the Stats page
 *
 * @since 4.3.0
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Generates the HTML for the Stats page
 *
 * Retrieves the HTML for the tab of Stats page from the plugin helper
 *
 * @since 4.3.0
 * @return void
 */
function qmn_generate_stats_page() {
	if ( ! current_user_can('delete_others_qsm_quizzes') ) {
		return;
	}
	global $mlwQuizMasterNext;
	$active_tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'quiz-and-survey-submissions';
	$tab_array = $mlwQuizMasterNext->pluginHelper->get_stats_tabs();
	?>
	<div class="wrap qsm-ui qsm-ui-stats-page">
		<?php
			qsm_admin_render_page_topbar(
				array(
					'title'    => __( 'Quiz/Survey Statistics', 'quiz-master-next' ),
					'subtitle' => __( 'How many quizzes and surveys were submitted over time.', 'quiz-master-next' ),
					'campaign' => 'stats',
				)
			);
		?>
		<hr class="wp-header-end">
		<?php qsm_show_adverts(); ?>
		<?php if ( count( $tab_array ) > 1 ) { ?>
			<nav class="qsm-ui-page-tabs-nav" aria-label="<?php esc_attr_e( 'Statistics', 'quiz-master-next' ); ?>">
				<div class="qsm-ui-tabs qsm-ui-page-tabs">
					<?php
					foreach ( $tab_array as $tab ) {
						$url = add_query_arg(
							array(
								'page' => 'qmn_stats',
								'tab'  => $tab['slug'],
							),
							admin_url( 'admin.php' )
						);
						echo '<a href="' . esc_url( $url ) . '" class="qsm-ui-tab"' . ( $active_tab === $tab['slug'] ? ' aria-current="page"' : '' ) . '>' . esc_html( $tab['title'] ) . '</a>';
					}
					?>
				</div>
			</nav>
		<?php } ?>
		<div class="qsm-ui-stats-content">
		<?php
			foreach ( $tab_array as $tab ) {
				if ( $active_tab === $tab['slug'] ) {
					call_user_func($tab['function']);
				}
			}
		?>
		</div>
	</div>
	<?php
}

/**
 * Adds Overview Tab To Stats Page
 *
 * @since 4.3.0
 * @return void
 */
function qmn_stats_overview_tab() {
	global $mlwQuizMasterNext;
	$mlwQuizMasterNext->pluginHelper->register_stats_settings_tab(__("Quiz And Survey Submissions", 'quiz-master-next'), "qmn_stats_overview_content");
}
add_action("init", 'qmn_stats_overview_tab');

/**
 * Generates HTML For Overview Tab
 *
 * @since 4.3.0
 * @return void
 */
function qmn_stats_overview_content() {
	$range = "daily";
	if ( isset($_POST["range"]) && '' !== $_POST["range"] ) {
		$range = sanitize_text_field( wp_unslash( $_POST["range"] ) );
	}
	$data   = qmn_load_stats( $range, 7 );
	$labels = qmn_stats_period_labels( $range, count( $data ) );
	$value  = array();
	foreach ( $data as $stat ) {
		array_push( $value, intval( $stat ) );
	}
	$period_total = array_sum( $value );

	$qsm_admin_stats = array(
		'labels' => $labels,
		'value'  => $value,
	);
	wp_localize_script( 'qsm_admin_js', 'qsm_admin_stats', $qsm_admin_stats);
	$ranges = array(
		'daily'   => __( 'Daily', 'quiz-master-next' ),
		'weekly'  => __( 'Weekly', 'quiz-master-next' ),
		'monthly' => __( 'Monthly', 'quiz-master-next' ),
	);
	qsm_stats_render_summary();
	?>
	<div class="qsm-ui-card qsm-ui-stats-card">
		<div class="qsm-ui-card-head qsm-ui-text">
			<div>
				<h3 class="qsm-ui-h3"><?php esc_html_e( 'Quiz And Survey Submissions', 'quiz-master-next' ); ?></h3>
				<p>
					<?php
					/* translators: %s: number of submissions in the chart */
					echo esc_html( sprintf( _n( '%s submission in the last 7 periods.', '%s submissions in the last 7 periods.', $period_total, 'quiz-master-next' ), number_format_i18n( $period_total ) ) );
					?>
				</p>
			</div>
			<form action="" method="post" class="qsm-ui-row qsm-ui-stats-filter">
				<label class="qsm-ui-sr" for="qsm-stats-range"><?php esc_html_e( 'Range', 'quiz-master-next' ); ?></label>
				<select name="range" id="qsm-stats-range" class="qsm-ui-select qsm-ui-input-sm">
					<?php foreach ( $ranges as $value => $label ) { ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $range, $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php } ?>
					<?php do_action('qmn_quiz_taken_stats_options'); ?>
				</select>
				<button type="submit" class="qsm-ui-btn qsm-ui-btn-sm"><?php esc_html_e('Filter', 'quiz-master-next'); ?></button>
			</form>
		</div>
		<div class="qsm-ui-card-body">
			<div class="qsm-ui-stats-chart">
				<canvas id="graph_canvas"></canvas>
			</div>
		</div>
	</div>
	<?php
	qsm_stats_render_analysis_upsell();
}

/**
 * Returns the x-axis labels for the submissions chart, oldest first, matching qmn_load_stats().
 *
 * @since 12.0.0
 * @param string $range  daily, weekly or monthly. Other (add-on) ranges get empty labels.
 * @param int    $amount Number of periods.
 * @return array
 */
function qmn_stats_period_labels( $range, $amount ) {
	$labels = array();
	for ( $i = $amount - 1; $i >= 0; $i-- ) {
		switch ( $range ) {
			case 'daily':
				$labels[] = date_i18n( 'M j', mktime( 0, 0, 0, gmdate( 'm' ), gmdate( 'd' ) - $i, gmdate( 'Y' ) ) );
				break;
			case 'weekly':
				$start    = mktime( 0, 0, 0, gmdate( 'm' ), gmdate( 'd' ) - ( 6 + ( $i * 7 ) ), gmdate( 'Y' ) );
				$end      = mktime( 0, 0, 0, gmdate( 'm' ), gmdate( 'd' ) - ( $i * 7 ), gmdate( 'Y' ) );
				$labels[] = date_i18n( 'M j', $start ) . ' – ' . date_i18n( 'M j', $end );
				break;
			case 'monthly':
				$labels[] = date_i18n( 'M Y', mktime( 0, 0, 0, gmdate( 'm' ) - $i, 1, gmdate( 'Y' ) ) );
				break;
			default:
				$labels[] = '';
		}
	}
	return $labels;
}

/**
 * Prints the summary tiles above the submissions chart: all-time and 30-day submissions,
 * published quizzes, and the quiz with the most submissions in the last 30 days.
 *
 * @since 12.0.0
 * @return void
 */
function qsm_stats_render_summary() {
	global $wpdb;
	$results   = $wpdb->prefix . 'mlw_results';
	$since_30  = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
	$since_60  = gmdate( 'Y-m-d H:i:s', time() - 60 * DAY_IN_SECONDS );
	$total     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$results} WHERE deleted = 0" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only.
	$last_30   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$results} WHERE deleted = 0 AND time_taken_real >= %s", $since_30 ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only.
	$prev_30   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$results} WHERE deleted = 0 AND time_taken_real >= %s AND time_taken_real < %s", $since_60, $since_30 ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only.
	$quizzes   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}mlw_quizzes WHERE deleted = 0" );
	$top       = $wpdb->get_row( $wpdb->prepare( "SELECT quiz_id, COUNT(*) AS taken FROM {$results} WHERE deleted = 0 AND time_taken_real >= %s GROUP BY quiz_id ORDER BY taken DESC LIMIT 1", $since_30 ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only.
	$top_name  = $top ? $wpdb->get_var( $wpdb->prepare( "SELECT quiz_name FROM {$wpdb->prefix}mlw_quizzes WHERE quiz_id = %d", $top->quiz_id ) ) : '';
	$trend     = '';
	$trend_cls = '';
	if ( $prev_30 > 0 ) {
		$change    = round( ( $last_30 - $prev_30 ) / $prev_30 * 100 );
		$trend_cls = $change >= 0 ? 'is-up' : 'is-down';
		/* translators: %s: percentage change, with sign */
		$trend = sprintf( __( '%s vs previous 30 days', 'quiz-master-next' ), ( $change > 0 ? '+' : '' ) . $change . '%' );
	} elseif ( $last_30 > 0 ) {
		$trend_cls = 'is-up';
		$trend     = __( 'New this month', 'quiz-master-next' );
	}
	?>
	<div class="qsm-ui-stats-tiles qsm-ui-text">
		<div class="qsm-ui-stats-tile">
			<span class="qsm-ui-stats-tile-label"><?php esc_html_e( 'Total submissions', 'quiz-master-next' ); ?></span>
			<strong class="qsm-ui-stats-tile-value"><?php echo esc_html( number_format_i18n( $total ) ); ?></strong>
			<span class="qsm-ui-stats-tile-note"><?php esc_html_e( 'All time', 'quiz-master-next' ); ?></span>
		</div>
		<div class="qsm-ui-stats-tile">
			<span class="qsm-ui-stats-tile-label"><?php esc_html_e( 'Last 30 days', 'quiz-master-next' ); ?></span>
			<strong class="qsm-ui-stats-tile-value"><?php echo esc_html( number_format_i18n( $last_30 ) ); ?></strong>
			<span class="qsm-ui-stats-tile-note <?php echo esc_attr( $trend_cls ); ?>"><?php echo esc_html( $trend ? $trend : __( 'No submissions yet', 'quiz-master-next' ) ); ?></span>
		</div>
		<div class="qsm-ui-stats-tile">
			<span class="qsm-ui-stats-tile-label"><?php esc_html_e( 'Quizzes & surveys', 'quiz-master-next' ); ?></span>
			<strong class="qsm-ui-stats-tile-value"><?php echo esc_html( number_format_i18n( $quizzes ) ); ?></strong>
			<a class="qsm-ui-stats-tile-note" href="<?php echo esc_url( admin_url( 'admin.php?page=qsm_create_quiz_page' ) ); ?>"><?php esc_html_e( 'Create a new one', 'quiz-master-next' ); ?></a>
		</div>
		<div class="qsm-ui-stats-tile">
			<span class="qsm-ui-stats-tile-label"><?php esc_html_e( 'Most taken (30 days)', 'quiz-master-next' ); ?></span>
			<?php if ( $top ) : ?>
				<strong class="qsm-ui-stats-tile-value is-text" title="<?php echo esc_attr( $top_name ); ?>"><?php echo esc_html( $top_name ? $top_name : '#' . $top->quiz_id ); ?></strong>
				<a class="qsm-ui-stats-tile-note" href="<?php echo esc_url( admin_url( 'admin.php?page=mlw_quiz_results&quiz_id=' . absint( $top->quiz_id ) ) ); ?>">
					<?php
					/* translators: %s: number of submissions */
					echo esc_html( sprintf( _n( '%s submission · View results', '%s submissions · View results', (int) $top->taken, 'quiz-master-next' ), number_format_i18n( (int) $top->taken ) ) );
					?>
				</a>
			<?php else : ?>
				<strong class="qsm-ui-stats-tile-value is-text">—</strong>
				<span class="qsm-ui-stats-tile-note"><?php esc_html_e( 'No submissions in the last 30 days', 'quiz-master-next' ); ?></span>
			<?php endif; ?>
		</div>
	</div>
	<?php
}

/**
 * Prints the Reporting & Analysis add-on offer under the chart when the add-on is not active.
 *
 * @since 12.0.0
 * @return void
 */
function qsm_stats_render_analysis_upsell() {
	if ( class_exists( 'QSM_Analysis' ) ) {
		return;
	}
	$bundle_link = qsm_get_plugin_link( 'pricing', 'stats_page', 'reporting_analysis', 'stats-reportanalysis-upsell_bundle', 'qsm_plugin_upsell' );
	$entry_bundle = function_exists( 'qsm_get_addon_entry_bundle' ) ? qsm_get_addon_entry_bundle( 'Reporting and Analysis' ) : '';
	if ( '' !== $entry_bundle ) {
		$bundle_link = add_query_arg( 'utm_term', sanitize_title( $entry_bundle ), $bundle_link );
		/* translators: %s: bundle name, e.g. "Basic Bundle". */
		$bundle_text = sprintf( __( 'Get the %s & Save 90%%', 'quiz-master-next' ), $entry_bundle );
	} else {
		$bundle_text = __( 'Get the Bundle & Save 90%', 'quiz-master-next' );
	}
	$points      = array(
		__( 'See how people answered every question, with charts per answer', 'quiz-master-next' ),
		__( 'Compare scores and pass rates across quizzes and date ranges', 'quiz-master-next' ),
		__( 'Spot hard questions and drop-off points to improve your quizzes', 'quiz-master-next' ),
		__( 'Export reports to share with your team', 'quiz-master-next' ),
	);
	?>
	<div class="qsm-ui-card qsm-ui-stats-upsell qsm-ui-text">
		<div class="qsm-ui-stats-upsell-main">
			<span class="qsm-ui-stats-upsell-icon"><?php echo QSM_Admin_UI::icon( 'chart' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></span>
			<div>
				<?php echo QSM_Admin_UI::badge( __( 'PRO', 'quiz-master-next' ), 'pro', false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?>
				<h3 class="qsm-ui-h3"><?php esc_html_e( 'Go beyond submission counts', 'quiz-master-next' ); ?></h3>
				<p><?php esc_html_e( 'Reporting & Analysis turns your results into answers: what people chose, where they struggled and how each quiz is performing.', 'quiz-master-next' ); ?></p>
				<ul class="qsm-ui-stats-upsell-list">
					<?php foreach ( $points as $point ) : ?>
						<li><?php echo QSM_Admin_UI::icon( 'check', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><?php echo esc_html( $point ); ?></li>
					<?php endforeach; ?>
				</ul>
			</div>
		</div>
		<div class="qsm-ui-stats-upsell-actions">
			<a class="qsm-ui-btn qsm-ui-btn-primary" href="<?php echo esc_url( $bundle_link ); ?>" target="_blank" rel="noopener"><?php echo QSM_Admin_UI::icon( 'star', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?><?php echo esc_html( $bundle_text ); ?></a>
			<?php if ( '' !== $entry_bundle ) : ?>
				<?php /* translators: %s: bundle name, e.g. "Basic Bundle". */ ?>
				<span class="qsm-ui-stats-upsell-note"><?php echo esc_html( sprintf( __( 'Included in the %s and higher, with more add-ons and premium themes.', 'quiz-master-next' ), $entry_bundle ) ); ?></span>
			<?php else : ?>
				<span class="qsm-ui-stats-upsell-note"><?php esc_html_e( 'Included in QSM bundles with more add-ons and premium themes.', 'quiz-master-next' ); ?></span>
			<?php endif; ?>
		</div>
	</div>
	<?php
}


/**
 * Loads Stats From mlw_results
 *
 * Creates array of stats from counting the amount of rows in mlw_results according to the $type.
 *
 * @since 4.3.0
 * @param $type string The type of stat report
 * @param $amount int The amount of stats to pull
 * @return array The array of stats
 */
function qmn_load_stats( $type, $amount = 0 ) {
	$stats = array();
	switch ( $type ) {
		case 'daily':
			global $wpdb;
			for ( $i = 0; $i < $amount; $i++ ) {
				$stat_date = gmdate("Y-m-d", mktime(0, 0, 0, gmdate("m")  , gmdate("d") - $i, gmdate("Y")));
				$retrieved_stats = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}mlw_results WHERE (time_taken_real BETWEEN '%1s 00:00:00' AND '%2s 23:59:59') AND deleted=0", $stat_date, $stat_date ) );
				array_unshift($stats, $retrieved_stats);
			}
			break;

		case 'weekly':
				global $wpdb;
				for ( $i = 0; $i < $amount; $i++ ) {
					$stat_date = gmdate("Y-m-d", mktime(0, 0, 0, gmdate("m")  , gmdate("d") - (6 + ($i * 7)), gmdate("Y")));
					$stat_end_date = gmdate("Y-m-d", mktime(0, 0, 0, gmdate("m")  , gmdate("d") - ($i * 7), gmdate("Y")));
					$retrieved_stats = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}mlw_results WHERE (time_taken_real BETWEEN '%1s 00:00:00' AND '%2s 23:59:59') AND deleted=0", $stat_date, $stat_end_date ) );
					array_unshift($stats, $retrieved_stats);
				}
            break;

		case 'monthly':
			global $wpdb;
			for ( $i = 0; $i < $amount; $i++ ) {
				$stat_date = gmdate("Y-m-d", mktime(0, 0, 0, gmdate("m") - $i, 1, gmdate("Y")));
				$stat_end_date = gmdate("Y-m-t", mktime(0, 0, 0, gmdate("m") - $i, gmdate("d"), gmdate("Y")));
				$retrieved_stats = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}mlw_results WHERE (time_taken_real BETWEEN '%1s 00:00:00' AND '%2s 23:59:59') AND deleted=0", $stat_date, $stat_end_date ) );
				array_unshift($stats, $retrieved_stats);
			}
			break;

		default:
			# code...
			break;
	}
	$stats = apply_filters('qmn_quiz_taken_stats_load_stats', $stats, $type, $amount);
	return $stats;
}
?>
