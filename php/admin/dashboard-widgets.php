<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * This function adds a widget to the dashboard in WordPress.
 *
 * @return void
 * @since 4.4.0
 */
function qmn_add_dashboard_widget() {
	if ( current_user_can( 'publish_posts' ) ) {
		wp_add_dashboard_widget(
			'qmn_snapshot_widget',
			__( 'Quiz And Survey Master Snapshot', 'quiz-master-next' ),
			'qmn_snapshot_dashboard_widget'
		);
	}
}

add_action( 'wp_dashboard_setup', 'qmn_add_dashboard_widget' );

/**
 * Delete dashboard widget cache on every dashboard page load.
 *
 * @return void
 * @since 4.4.0
 */
function qmn_delete_dashboard_widget_cache() {
	delete_transient( 'qsm_dashboard_widget_stats' );
}

add_action( 'load-index.php', 'qmn_delete_dashboard_widget_cache' );

/**
 * This function creates the actual widget that is added to the dashboard.
 *
 * This widget adds things like the most popular/least popular quiz. How many people have taken the quiz etc.
 *
 * @param type description
 * @return type description
 * @since 4.4.0
 */
function qmn_snapshot_dashboard_widget() {
	$cache_key   = 'qsm_dashboard_widget_stats';
	$cached_data = get_transient( $cache_key );

	if ( false !== $cached_data && is_array( $cached_data ) ) {
		$mlw_qmn_today_taken         = $cached_data['mlw_qmn_today_taken'] ?? 0;
		$mlw_qmn_analyze_today       = $cached_data['mlw_qmn_analyze_today'] ?? 0;
		$mlw_qmn_this_week_taken     = $cached_data['mlw_qmn_this_week_taken'] ?? 0;
		$mlw_qmn_analyze_week        = $cached_data['mlw_qmn_analyze_week'] ?? 0;
		$mlw_qmn_this_month_taken    = $cached_data['mlw_qmn_this_month_taken'] ?? 0;
		$mlw_qmn_analyze_month       = $cached_data['mlw_qmn_analyze_month'] ?? 0;
		$mlw_qmn_this_quater_taken   = $cached_data['mlw_qmn_this_quater_taken'] ?? 0;
		$mlw_qmn_analyze_quater      = $cached_data['mlw_qmn_analyze_quater'] ?? 0;
		$mlw_stat_total_active_quiz  = $cached_data['mlw_stat_total_active_quiz'] ?? 0;
		$mlw_stat_total_questions    = $cached_data['mlw_stat_total_questions'] ?? 0;
		$mlw_stat_most_popular_quiz  = $cached_data['mlw_stat_most_popular_quiz'] ?? null;
		$mlw_stat_least_popular_quiz = $cached_data['mlw_stat_least_popular_quiz'] ?? null;
		$mlw_qmn_previous            = $cached_data['mlw_qmn_previous'] ?? array();
	} else {
		global $wpdb;

		$mlw_qmn_today_taken        = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}mlw_results WHERE (time_taken_real BETWEEN '%1s 00:00:00' AND '%2s 23:59:59') AND deleted=0", gmdate( 'Y-m-d', time() ), gmdate( 'Y-m-d', time() ) ) );
		$mlw_last_week              = mktime( 0, 0, 0, gmdate( 'm' ), gmdate( 'd' ) - 7, gmdate( 'Y' ) );
		$mlw_last_week              = gmdate( 'Y-m-d', $mlw_last_week );
		$mlw_qmn_last_weekday_taken = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}mlw_results WHERE (time_taken_real BETWEEN '%1s 00:00:00' AND '%2s 23:59:59') AND deleted=0", $mlw_last_week, $mlw_last_week ) );
		if ( 0 != intval( $mlw_qmn_last_weekday_taken ) ) {
			$mlw_qmn_analyze_today = round( ( ( $mlw_qmn_today_taken - $mlw_qmn_last_weekday_taken ) / $mlw_qmn_last_weekday_taken ) * 100, 2 );
		} else {
			$mlw_qmn_analyze_today = $mlw_qmn_today_taken * 100;
		}

		$mlw_this_week           = mktime( 0, 0, 0, gmdate( 'm' ), gmdate( 'd' ) - 6, gmdate( 'Y' ) );
		$mlw_this_week           = gmdate( 'Y-m-d', $mlw_this_week );
		$mlw_qmn_this_week_taken = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}mlw_results WHERE (time_taken_real BETWEEN '%1s 00:00:00' AND '%2s 23:59:59') AND deleted=0", $mlw_this_week, gmdate( 'Y-m-d' ) ) );

		$mlw_last_week_start     = mktime( 0, 0, 0, gmdate( 'm' ), gmdate( 'd' ) - 13, gmdate( 'Y' ) );
		$mlw_last_week_start     = gmdate( 'Y-m-d', $mlw_last_week_start );
		$mlw_last_week_end       = mktime( 0, 0, 0, gmdate( 'm' ), gmdate( 'd' ) - 7, gmdate( 'Y' ) );
		$mlw_last_week_end       = gmdate( 'Y-m-d', $mlw_last_week_end );
		$mlw_qmn_last_week_taken = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}mlw_results WHERE (time_taken_real BETWEEN '%1s 00:00:00' AND '%2s 23:59:59') AND deleted=0", $mlw_last_week_start, $mlw_last_week_end ) );

		if ( 0 !== intval( $mlw_qmn_last_week_taken ) ) {
			$mlw_qmn_analyze_week = round( ( ( $mlw_qmn_this_week_taken - $mlw_qmn_last_week_taken ) / $mlw_qmn_last_week_taken ) * 100, 2 );
		} else {
			$mlw_qmn_analyze_week = $mlw_qmn_this_week_taken * 100;
		}

		$mlw_this_month           = mktime( 0, 0, 0, gmdate( 'm' ), gmdate( 'd' ) - 29, gmdate( 'Y' ) );
		$mlw_this_month           = gmdate( 'Y-m-d', $mlw_this_month );
		$mlw_qmn_this_month_taken = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}mlw_results WHERE (time_taken_real BETWEEN '%1s 00:00:00' AND '%2s 23:59:59') AND deleted=0", $mlw_this_month, gmdate( 'Y-m-d' ) ) );

		$mlw_last_month_start     = mktime( 0, 0, 0, gmdate( 'm' ), gmdate( 'd' ) - 59, gmdate( 'Y' ) );
		$mlw_last_month_start     = gmdate( 'Y-m-d', $mlw_last_month_start );
		$mlw_last_month_end       = mktime( 0, 0, 0, gmdate( 'm' ), gmdate( 'd' ) - 30, gmdate( 'Y' ) );
		$mlw_last_month_end       = gmdate( 'Y-m-d', $mlw_last_month_end );
		$mlw_qmn_last_month_taken = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}mlw_results WHERE (time_taken_real BETWEEN '%1s 00:00:00' AND '%2s 23:59:59') AND deleted=0", $mlw_last_month_start, $mlw_last_month_end ) );

		if ( 0 != intval( $mlw_qmn_last_month_taken ) ) {
			$mlw_qmn_analyze_month = round( ( ( $mlw_qmn_this_month_taken - $mlw_qmn_last_month_taken ) / $mlw_qmn_last_month_taken ) * 100, 2 );
		} else {
			$mlw_qmn_analyze_month = $mlw_qmn_this_month_taken * 100;
		}

		$mlw_this_quater           = mktime( 0, 0, 0, gmdate( 'm' ), gmdate( 'd' ) - 89, gmdate( 'Y' ) );
		$mlw_this_quater           = gmdate( 'Y-m-d', $mlw_this_quater );
		$mlw_qmn_this_quater_taken = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}mlw_results WHERE (time_taken_real BETWEEN '%1s 00:00:00' AND '%2s 23:59:59') AND deleted=0", $mlw_this_quater, gmdate( 'Y-m-d' ) ) );

		$mlw_last_quater_start     = mktime( 0, 0, 0, gmdate( 'm' ), gmdate( 'd' ) - 179, gmdate( 'Y' ) );
		$mlw_last_quater_start     = gmdate( 'Y-m-d', $mlw_last_quater_start );
		$mlw_last_quater_end       = mktime( 0, 0, 0, gmdate( 'm' ), gmdate( 'd' ) - 90, gmdate( 'Y' ) );
		$mlw_last_quater_end       = gmdate( 'Y-m-d', $mlw_last_quater_end );
		$mlw_qmn_last_quater_taken = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}mlw_results WHERE (time_taken_real BETWEEN '%1s 00:00:00' AND '%2s 23:59:59') AND deleted=0", $mlw_last_quater_start, $mlw_last_quater_end ) );

		if ( 0 != intval( $mlw_qmn_last_quater_taken ) ) {
			$mlw_qmn_analyze_quater = round( ( ( $mlw_qmn_this_quater_taken - $mlw_qmn_last_quater_taken ) / $mlw_qmn_last_quater_taken ) * 100, 2 );
		} else {
			$mlw_qmn_analyze_quater = $mlw_qmn_this_quater_taken * 100;
		}

		$mlw_stat_total_active_quiz = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}mlw_quizzes WHERE deleted=0 LIMIT 1" );
		$mlw_stat_total_questions   = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}mlw_questions WHERE deleted=0 LIMIT 1" );

		$mlw_stat_most_popular_quiz  = $wpdb->get_row( "SELECT quiz_id, quiz_name, quiz_taken FROM {$wpdb->prefix}mlw_quizzes WHERE deleted=0 ORDER BY quiz_taken Desc LIMIT 1" );
		$mlw_stat_least_popular_quiz = $wpdb->get_row( "SELECT quiz_id, quiz_name, quiz_taken FROM {$wpdb->prefix}mlw_quizzes WHERE deleted=0 ORDER BY quiz_taken ASC LIMIT 1" );
		// Previous-period counts, so the trend can say "New" instead of a made-up percentage when the last period had none.
		$mlw_qmn_previous = array(
			'today'  => (int) $mlw_qmn_last_weekday_taken,
			'week'   => (int) $mlw_qmn_last_week_taken,
			'month'  => (int) $mlw_qmn_last_month_taken,
			'quater' => (int) $mlw_qmn_last_quater_taken,
		);

		$stats_data = array(
			'mlw_qmn_today_taken'         => $mlw_qmn_today_taken,
			'mlw_qmn_analyze_today'       => $mlw_qmn_analyze_today,
			'mlw_qmn_this_week_taken'     => $mlw_qmn_this_week_taken,
			'mlw_qmn_analyze_week'        => $mlw_qmn_analyze_week,
			'mlw_qmn_this_month_taken'    => $mlw_qmn_this_month_taken,
			'mlw_qmn_analyze_month'       => $mlw_qmn_analyze_month,
			'mlw_qmn_this_quater_taken'   => $mlw_qmn_this_quater_taken,
			'mlw_qmn_analyze_quater'      => $mlw_qmn_analyze_quater,
			'mlw_stat_total_active_quiz'  => $mlw_stat_total_active_quiz,
			'mlw_stat_total_questions'    => $mlw_stat_total_questions,
			'mlw_stat_most_popular_quiz'  => $mlw_stat_most_popular_quiz,
			'mlw_stat_least_popular_quiz' => $mlw_stat_least_popular_quiz,
			'mlw_qmn_previous'            => $mlw_qmn_previous,
		);

		set_transient( $cache_key, $stats_data, 0 );
	}
	$periods = array(
		'today'  => array( __( 'Today', 'quiz-master-next' ), $mlw_qmn_today_taken, $mlw_qmn_analyze_today, __( 'vs same day last week', 'quiz-master-next' ) ),
		'week'   => array( __( 'Last 7 days', 'quiz-master-next' ), $mlw_qmn_this_week_taken, $mlw_qmn_analyze_week, __( 'vs previous 7 days', 'quiz-master-next' ) ),
		'month'  => array( __( 'Last 30 days', 'quiz-master-next' ), $mlw_qmn_this_month_taken, $mlw_qmn_analyze_month, __( 'vs previous 30 days', 'quiz-master-next' ) ),
		'quater' => array( __( 'Last 90 days', 'quiz-master-next' ), $mlw_qmn_this_quater_taken, $mlw_qmn_analyze_quater, __( 'vs previous 90 days', 'quiz-master-next' ) ),
	);
	$can_results = current_user_can( 'view_qsm_quiz_result' ) || current_user_can( 'administrator' );
	$quiz_link   = function ( $quiz ) {
		return ( $quiz && ! empty( $quiz->quiz_id ) && current_user_can( 'edit_qsm_quizzes' ) ) ? admin_url( 'admin.php?page=mlw_quiz_options&quiz_id=' . absint( $quiz->quiz_id ) ) : '';
	};
	?>
	<?php // Self-contained styles: the WordPress Dashboard does not load QSM's admin UI kit. Scoped to this widget. ?>
	<style>
		#qmn_snapshot_widget .inside { margin: 0; padding: 0; }
		.qsm-snap { --qsm-snap-ink: #172033; --qsm-snap-muted: #657188; --qsm-snap-line: #edf0f5; --qsm-snap-blue: #315efb; color: var(--qsm-snap-ink); font-size: 13px; }
		.qsm-snap-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 12px 12px 0; color: var(--qsm-snap-muted); font-size: 12px; }
		.qsm-snap-head strong { color: var(--qsm-snap-ink); font-size: 13px; font-weight: 600; }
		.qsm-snap-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; padding: 10px 12px 12px; }
		.qsm-snap-tile { display: flex; flex-direction: column; gap: 2px; min-width: 0; padding: 10px 12px; border: 1px solid #dce2eb; border-radius: 10px; background: #fff; }
		.qsm-snap-label { color: var(--qsm-snap-muted); font-size: 12px; font-weight: 600; }
		.qsm-snap-value { color: var(--qsm-snap-ink); font-size: 22px; font-weight: 700; line-height: 1.25; font-variant-numeric: tabular-nums; }
		.qsm-snap-trend { display: inline-flex; align-items: center; gap: 4px; color: var(--qsm-snap-muted); font-size: 11.5px; }
		.qsm-snap-trend b { display: inline-flex; align-items: center; padding: 0 6px; border-radius: 999px; background: #f0f2f6; font-weight: 700; }
		.qsm-snap-trend.is-up b { background: #e7f6ef; color: #12805c; }
		.qsm-snap-trend.is-down b { background: #fdecee; color: #c8283f; }
		.qsm-snap-totals { display: flex; border-top: 1px solid var(--qsm-snap-line); }
		.qsm-snap-total { flex: 1; padding: 10px 12px; }
		.qsm-snap-total + .qsm-snap-total { border-left: 1px solid var(--qsm-snap-line); }
		.qsm-snap-total strong { display: block; color: var(--qsm-snap-ink); font-size: 16px; font-weight: 700; font-variant-numeric: tabular-nums; }
		.qsm-snap-total span { color: var(--qsm-snap-muted); font-size: 12px; }
		.qsm-snap-list { margin: 0; padding: 0; border-top: 1px solid var(--qsm-snap-line); list-style: none; }
		.qsm-snap-list li { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin: 0; padding: 9px 12px; border-bottom: 1px solid var(--qsm-snap-line); }
		.qsm-snap-list li:last-child { border-bottom: 0; }
		.qsm-snap-list .qsm-snap-name { overflow: hidden; min-width: 0; color: var(--qsm-snap-ink); font-weight: 600; text-decoration: none; text-overflow: ellipsis; white-space: nowrap; }
		.qsm-snap-list a.qsm-snap-name:hover { color: var(--qsm-snap-blue); }
		.qsm-snap-list .qsm-snap-meta { flex: none; color: var(--qsm-snap-muted); font-size: 12px; }
		.qsm-snap-foot { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; padding: 10px 12px; border-top: 1px solid var(--qsm-snap-line); background: #f8faff; }
		.qsm-snap-foot .button { border-radius: 8px; }
		.qsm-snap-foot .button-primary { border-color: var(--qsm-snap-blue); background: var(--qsm-snap-blue); }
		.qsm-snap-foot .qsm-snap-link { margin-left: auto; color: var(--qsm-snap-blue); font-weight: 600; text-decoration: none; }
		.rtl .qsm-snap-total + .qsm-snap-total { border-left: 0; border-right: 1px solid var(--qsm-snap-line); }
		.rtl .qsm-snap-foot .qsm-snap-link { margin-left: 0; margin-right: auto; }
	</style>
	<div class="qsm-snap">
		<div class="qsm-snap-head">
			<strong><?php esc_html_e( 'Submissions', 'quiz-master-next' ); ?></strong>
			<?php if ( $can_results ) : ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=qmn_stats' ) ); ?>"><?php esc_html_e( 'See the chart', 'quiz-master-next' ); ?></a>
			<?php endif; ?>
		</div>
		<div class="qsm-snap-grid">
			<?php
			foreach ( $periods as $key => $period ) :
				list( $label, $count, $change, $versus ) = $period;
				$previous = isset( $mlw_qmn_previous[ $key ] ) ? (int) $mlw_qmn_previous[ $key ] : null;
				if ( 0 === $previous ) {
					// Nothing to compare with: no percentage.
					$trend_text  = (int) $count > 0 ? __( 'New', 'quiz-master-next' ) : '—';
					$trend_class = (int) $count > 0 ? 'is-up' : '';
				} else {
					$trend_text  = ( $change > 0 ? '+' : '' ) . number_format_i18n( (float) $change, 0 ) . '%';
					$trend_class = $change > 0 ? 'is-up' : ( $change < 0 ? 'is-down' : '' );
				}
				?>
				<div class="qsm-snap-tile">
					<span class="qsm-snap-label"><?php echo esc_html( $label ); ?></span>
					<span class="qsm-snap-value"><?php echo esc_html( number_format_i18n( (int) $count ) ); ?></span>
					<span class="qsm-snap-trend <?php echo esc_attr( $trend_class ); ?>"><b><?php echo esc_html( $trend_text ); ?></b><?php echo esc_html( $versus ); ?></span>
				</div>
			<?php endforeach; ?>
		</div>
		<div class="qsm-snap-totals">
			<div class="qsm-snap-total"><strong><?php echo esc_html( number_format_i18n( (int) $mlw_stat_total_active_quiz ) ); ?></strong><span><?php esc_html_e( 'Quizzes & surveys', 'quiz-master-next' ); ?></span></div>
			<div class="qsm-snap-total"><strong><?php echo esc_html( number_format_i18n( (int) $mlw_stat_total_questions ) ); ?></strong><span><?php esc_html_e( 'Questions', 'quiz-master-next' ); ?></span></div>
		</div>
		<ul class="qsm-snap-list">
			<?php
			$rows = array(
				array( __( 'Most taken', 'quiz-master-next' ), $mlw_stat_most_popular_quiz ),
				array( __( 'Least taken', 'quiz-master-next' ), $mlw_stat_least_popular_quiz ),
			);
			foreach ( $rows as $row ) :
				list( $label, $quiz ) = $row;
				if ( is_null( $quiz ) || ! isset( $quiz->quiz_name ) ) {
					continue;
				}
				$link  = $quiz_link( $quiz );
				$taken = isset( $quiz->quiz_taken ) ? (int) $quiz->quiz_taken : null;
				?>
				<li>
					<?php if ( $link ) : ?>
						<a class="qsm-snap-name" href="<?php echo esc_url( $link ); ?>" title="<?php echo esc_attr( $quiz->quiz_name ); ?>"><?php echo esc_html( wp_strip_all_tags( $quiz->quiz_name ) ); ?></a>
					<?php else : ?>
						<span class="qsm-snap-name"><?php echo esc_html( wp_strip_all_tags( $quiz->quiz_name ) ); ?></span>
					<?php endif; ?>
					<span class="qsm-snap-meta">
						<?php
						echo esc_html( $label );
						if ( null !== $taken ) {
							/* translators: %s: number of times the quiz was taken. */
							echo esc_html( ' · ' . sprintf( _n( '%s time', '%s times', $taken, 'quiz-master-next' ), number_format_i18n( $taken ) ) );
						}
						?>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
		<div class="qsm-snap-foot">
			<?php if ( current_user_can( 'create_qsm_quizzes' ) ) : ?>
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=qsm_create_quiz_page' ) ); ?>"><?php esc_html_e( 'Create quiz', 'quiz-master-next' ); ?></a>
			<?php endif; ?>
			<?php if ( $can_results ) : ?>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=mlw_quiz_results' ) ); ?>"><?php esc_html_e( 'View results', 'quiz-master-next' ); ?></a>
			<?php endif; ?>
			<a class="qsm-snap-link" href="<?php echo esc_url( admin_url( 'admin.php?page=qsm_dashboard' ) ); ?>"><?php esc_html_e( 'QSM Dashboard', 'quiz-master-next' ); ?> &rarr;</a>
		</div>
	</div>
	<?php
}
?>
