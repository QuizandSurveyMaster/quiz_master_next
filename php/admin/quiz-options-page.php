<?php
/**
 * Creates the view for all tabs for editing the quiz.
 *
 * @package QSM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * This function allows for the editing of quiz options.
 *
 * @return void
 * @since 4.4.0
 */
function qsm_generate_quiz_options() {
	global $wpdb;
	global $mlwQuizMasterNext;
	$quiz_id = isset( $_GET['quiz_id'] ) ? intval( $_GET['quiz_id'] ) : 0;
	//user role addon is active
	apply_filters( 'qsm_user_role_permission_page', true );

	// Check if the current user has the capability to edit the quiz. Ownership
	// is resolved centrally so this screen cannot be reached through a forged
	// 'quiz_id' post meta mapping.
	if ( ! function_exists( 'qsm_current_user_can_edit_quiz' ) || ! qsm_current_user_can_edit_quiz( $quiz_id ) ) {
		wp_die( 'You are not allowed to edit this quiz, You need higher permission!' );
		return;
	}

	$quiz_name = '';

	// Gets registered tabs for the options page and set current tab.
	$tab_array  = $mlwQuizMasterNext->pluginHelper->get_settings_tabs();
	$active_tab = strtolower( str_replace( ' ', '-', isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'questions' ) );

	// Prepares quiz.
	$quiz_id = isset( $_GET['quiz_id'] ) ? intval( $_GET['quiz_id'] ) : 0;
	if ( isset( $_GET['quiz_id'] ) ) {
		$quiz_name = $wpdb->get_var( $wpdb->prepare( "SELECT quiz_name FROM {$wpdb->prefix}mlw_quizzes WHERE quiz_id=%d LIMIT 1", $quiz_id ) );
		$mlwQuizMasterNext->pluginHelper->prepare_quiz( $quiz_id );
	}
	wp_localize_script( 'qsm_admin_js', 'qsmTextTabObject', array( 'quiz_id' => $quiz_id ) );
	// Edit Quiz Name.
	if ( isset( $_POST['qsm_edit_name_quiz_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['qsm_edit_name_quiz_nonce'] ) ), 'qsm_edit_name_quiz' ) ) {
		$quiz_name = isset( $_POST['edit_quiz_name'] ) ? sanitize_text_field( wp_unslash( $_POST['edit_quiz_name'] ) ) : '';
		// Use the quiz's own post; the request post ID is not trusted.
		$post_id   = function_exists( 'qsm_get_post_id_for_quiz' ) ? intval( qsm_get_post_id_for_quiz( $quiz_id ) ) : 0;
		if ( $post_id > 0 ) {
			$mlwQuizMasterNext->quizCreator->edit_quiz_name( $quiz_id, $quiz_name, $post_id );
		}
	}
	// Update post status
	if ( isset( $_POST['qsm_update_quiz_status_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['qsm_update_quiz_status_nonce'] ) ), 'qsm_update_quiz_status' ) ) {
		// Use the quiz's own post; the request post ID is not trusted.
		$quiz_post_id  = function_exists( 'qsm_get_post_id_for_quiz' ) ? intval( qsm_get_post_id_for_quiz( $quiz_id ) ) : 0;
		$arg_post_arr  = array(
			'ID'          => $quiz_post_id,
			'post_status' => 'publish',
		);
		$update_status = $quiz_post_id > 0 ? wp_update_post( $arg_post_arr ) : false;
		if ( false !== $update_status && 0 !== $update_status ) {
			$mlwQuizMasterNext->alertManager->newAlert( __( 'Quiz status has been updated successfully to publish.', 'quiz-master-next' ), 'success' );
			$mlwQuizMasterNext->audit_manager->new_audit( 'Quiz/Survey Status Has Been Updated', $quiz_id, '' );
		} else {
			$mlwQuizMasterNext->alertManager->newAlert( __( 'An error occurred while trying to update the status of your quiz or survey. Please try again.', 'quiz-master-next' ), 'error' );
			$mlwQuizMasterNext->log_manager->add( 'Error when updating quiz status', '', 0, 'error' );
		}
	}
	// Get quiz post based on quiz id
	$args      = array(
		'posts_per_page' => 1,
		'post_type'      => 'qsm_quiz',
		'meta_query'     => array(
			array(
				'key'     => 'quiz_id',
				'value'   => $quiz_id,
				'compare' => '=',
			),
		),
	);
	$the_query = new WP_Query( $args );

	// The Loop
	$post_status = $post_id      = $post_permalink   = $edit_link        = '';
	if ( $the_query->have_posts() ) {
		while ( $the_query->have_posts() ) {
			$the_query->the_post();
			$post_permalink = get_the_permalink( get_the_ID() );
			$post_status    = get_post_status( get_the_ID() );
			$edit_link      = get_edit_post_link( get_the_ID() );
			$post_id        = get_the_ID();
		}
		/* Restore original Post Data */
		wp_reset_postdata();
	}

	$qsm_core_tabs = array( 'questions', 'contact', 'text', 'options', 'emails', 'results-pages', 'style' );
	?>
	<div class="wrap" id="mlw_quiz_wrap">
		<div class='mlw_quiz_options' id="mlw_quiz_options">
			<div class="qsm-ui qsm-ui-quiz-frame-header<?php echo ( $quiz_id && 'questions' === $active_tab ) ? '' : ' is-no-bar'; ?>">
				<div class="qsm-ui-page-header qsm-ui-text">
					<div class="qsm-ui-quiz-frame-heading">
						<div class="qsm-ui-row">
							<div class="qsm-ui-h1 qsm-ui-quiz-title" role="heading" aria-level="1"><span id="qsm_quiz_title" class="qsm_quiz_title"><?php echo wp_kses_post( $quiz_name ); ?></span></div>
							<?php
							echo QSM_Admin_UI::button( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI.
								__( 'Edit Name', 'quiz-master-next' ),
								array(
									'icon'      => 'edit',
									'icon_only' => true,
									'class'     => 'edit-quiz-name',
									'attrs'     => array( 'title' => __( 'Edit Name', 'quiz-master-next' ) ),
								)
							);
							?>
						</div>
					</div>
					<div class="qsm-ui-page-actions">
						<?php
						// A draft or pending quiz gets Publish Quiz next to View Quiz; it is then the only primary button.
						$show_publish = ( 'draft' === $post_status || 'pending' === $post_status ) && current_user_can( 'publish_qsm_quizzes' );
						if ( $post_permalink ) {
							echo QSM_Admin_UI::button( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI.
								__( 'View Quiz', 'quiz-master-next' ),
								array(
									'variant' => $show_publish ? '' : 'primary',
									'size'    => 'sm',
									'icon'    => 'ext',
									'href'    => $post_permalink,
									'class'   => 'qsm-btn-quiz-edit',
									'attrs'   => array(
										'target' => '_blank',
										'rel'    => 'noopener',
									),
								)
							);
						}
						?>
						<?php if ( $show_publish ) : ?>
							<form method="POST" action="" class="qsm-ui-inline-form">
								<?php wp_nonce_field( 'qsm_update_quiz_status', 'qsm_update_quiz_status_nonce' ); ?>
								<input type="hidden" name="quiz_post_id" value="<?php echo esc_attr( $post_id ); ?>" />
								<?php
								echo QSM_Admin_UI::button( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI.
									__( 'Publish Quiz', 'quiz-master-next' ),
									array(
										'variant' => 'primary',
										'size'    => 'sm',
										'icon'    => 'check',
										'type'    => 'submit',
									)
								);
								?>
							</form>
						<?php endif; ?>
						<?php // Settings and Help as one group of icon buttons (Import & Export sits at the end of the info bar). ?>
						<div class="qsm-ui-quiz-frame-tools">
						<?php
						if ( $edit_link ) {
							echo QSM_Admin_UI::button( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI.
								__( 'Settings', 'quiz-master-next' ),
								array(
									'icon'      => 'settings',
									'icon_only' => true,
									'href'      => $edit_link,
									'class'     => 'qsm-btn-quiz-edit',
									'attrs'     => array( 'title' => __( 'Settings', 'quiz-master-next' ) ),
								)
							);
						}
						?>
						<div class="qsm-ui-help-menu">
							<?php
							echo QSM_Admin_UI::button( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI.
								__( 'Help', 'quiz-master-next' ),
								array(
									'icon'      => 'help',
									'icon_only' => true,
									'class'     => 'qsm-btn-quiz-edit qsm-help-tab-handle qsm-ui-help-toggle',
									'attrs'     => array(
										'title'         => __( 'Help', 'quiz-master-next' ),
										'aria-haspopup' => 'true',
									),
								)
							);
							?>
							<div class="qsm-help-tab-dropdown-list qsm-ui-help-list">
								<h3 class="qsm-ui-help-title"><span><?php esc_html_e( 'Useful Resources', 'quiz-master-next' ); ?></span><?php echo qsm_admin_help_menu_version(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></h3>
										<?php if ( 'questions' === $active_tab ) : // The guided tour runs on the question editor, which only the Questions tab loads. ?>
										<a href="javascript:void(0)" class="qsm-help-tab-item qsm-ui-help-item" id="qsm-start-admin-tour"><?php echo QSM_Admin_UI::icon( 'eye', 'qsm-ui-help-icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?> <?php esc_html_e( 'Take a Tour', 'quiz-master-next' ); ?><?php echo QSM_Admin_UI::icon( 'chev', 'qsm-ui-icon-sm qsm-ui-help-arrow' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></a>
										<?php endif; ?>
										<a href="<?php echo esc_url( qsm_get_plugin_link( 'contact-support', 'quiz_editor', 'help_box', 'quizsurvey-helpbox_support' ) ); ?>" rel="noopener" target="_black" class="qsm-help-tab-item qsm-ui-help-item"><?php echo QSM_Admin_UI::icon( 'mail', 'qsm-ui-help-icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?> <?php esc_html_e( 'Get support', 'quiz-master-next' ); ?><?php echo QSM_Admin_UI::icon( 'chev', 'qsm-ui-icon-sm qsm-ui-help-arrow' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></a>
										<a href="<?php echo esc_url( qsm_get_plugin_link( 'docs/about-quiz-survey-master/quick-start', 'quiz_editor', 'help_box', 'getting_started' ) ); ?>" rel="noopener" target="_black" class="qsm-help-tab-item qsm-ui-help-item"><?php echo QSM_Admin_UI::icon( 'file', 'qsm-ui-help-icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?> <?php esc_html_e( 'Getting Started', 'quiz-master-next' ); ?><?php echo QSM_Admin_UI::icon( 'chev', 'qsm-ui-icon-sm qsm-ui-help-arrow' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></a>
										<a href="<?php echo esc_url( qsm_get_plugin_link( 'docs/creating-quizzes-and-surveys', 'quiz_editor', 'help_box', 'quizsurvey-helpbox_create_quiz' ) ); ?>" rel="noopener" target="_black" class="qsm-help-tab-item qsm-ui-help-item"><?php echo QSM_Admin_UI::icon( 'file', 'qsm-ui-help-icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?> <?php esc_html_e( 'Creating Quizzes', 'quiz-master-next' ); ?><?php echo QSM_Admin_UI::icon( 'chev', 'qsm-ui-icon-sm qsm-ui-help-arrow' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></a>
										<a href="<?php echo esc_url( qsm_get_plugin_link( 'docs/question-types', 'quiz_editor', 'help_box', 'quizsurvey-helpbox_que_type' ) ); ?>" rel="noopener" target="_black" class="qsm-help-tab-item qsm-ui-help-item"><?php echo QSM_Admin_UI::icon( 'file', 'qsm-ui-help-icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?> <?php esc_html_e( 'Question Types', 'quiz-master-next' ); ?><?php echo QSM_Admin_UI::icon( 'chev', 'qsm-ui-icon-sm qsm-ui-help-arrow' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></a>
										<a href="<?php echo esc_url( qsm_get_plugin_link( 'docs/advanced-topics', 'quiz_editor', 'help_box', 'quizsurvey-helpbox_adv_topic' ) ); ?>" rel="noopener" target="_black" class="qsm-help-tab-item qsm-ui-help-item"><?php echo QSM_Admin_UI::icon( 'file', 'qsm-ui-help-icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?> <?php esc_html_e( 'Advanced Topics', 'quiz-master-next' ); ?><?php echo QSM_Admin_UI::icon( 'chev', 'qsm-ui-icon-sm qsm-ui-help-arrow' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></a>
										<a href="<?php echo esc_url( qsm_get_plugin_link( 'docs/qsm-themes', 'quiz_editor', 'help_box', 'quizsurvey-helpbox_themes' ) ); ?>" rel="noopener" target="_black" class="qsm-help-tab-item qsm-ui-help-item"><?php echo QSM_Admin_UI::icon( 'file', 'qsm-ui-help-icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?> <?php esc_html_e( 'QSM Themes', 'quiz-master-next' ); ?><?php echo QSM_Admin_UI::icon( 'chev', 'qsm-ui-icon-sm qsm-ui-help-arrow' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></a>
										<a href="<?php echo esc_url( qsm_get_plugin_link( 'docs/add-ons', 'quiz_editor', 'help_box', 'quizsurvey-helpbox_addons' ) ); ?>" rel="noopener" target="_black" class="qsm-help-tab-item qsm-ui-help-item"><?php echo QSM_Admin_UI::icon( 'file', 'qsm-ui-help-icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?> <?php esc_html_e( 'Add-ons', 'quiz-master-next' ); ?><?php echo QSM_Admin_UI::icon( 'chev', 'qsm-ui-icon-sm qsm-ui-help-arrow' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></a>
										<a href="<?php echo esc_url( qsm_get_plugin_link( 'docs', 'quiz_editor', 'help_box', 'quizsurvey-helpbox_all_doc' ) ); ?>" rel="noopener" target="_black" class="qsm-help-tab-item qsm-ui-help-item"><?php echo QSM_Admin_UI::icon( 'file', 'qsm-ui-help-icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?> <?php esc_html_e( 'All Docs', 'quiz-master-next' ); ?><?php echo QSM_Admin_UI::icon( 'chev', 'qsm-ui-icon-sm qsm-ui-help-arrow' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></a>
							</div>
						</div>
						</div>
					</div>
				</div>
				<?php if ( $quiz_id && 'questions' === $active_tab ) : ?>
					<?php // Thin info bar under the title, like the Reports pages: quiz status and the shortcode. Questions tab only for now. ?>
					<div class="qsm-ui-quiz-frame-bar qsm-ui-text">
						<?php if ( $post_status ) : ?>
							<span class="qsm-ui-quiz-frame-meta">
								<?php
								esc_html_e( 'Status:', 'quiz-master-next' );
								$status_object = get_post_status_object( $post_status );
								echo QSM_Admin_UI::status( $status_object ? $status_object->label : $post_status, 'publish' === $post_status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI.
								?>
							</span>
							<span class="qsm-ui-quiz-frame-sep" aria-hidden="true">|</span>
						<?php endif; ?>
						<span class="qsm-ui-quiz-frame-meta qsm-ui-quiz-frame-shortcode">
							<?php esc_html_e( 'Shortcode:', 'quiz-master-next' ); ?>
							<code class="qsm-ui-code" id="qsm-ui-quiz-shortcode">[qsm quiz=<?php echo esc_html( $quiz_id ); ?>]</code>
							<?php
							echo QSM_Admin_UI::button( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI.
								__( 'Copy shortcode', 'quiz-master-next' ),
								array(
									'icon'      => 'copy',
									'icon_only' => true,
									'class'     => 'qsm-ui-quiz-shortcode-copy',
									'attrs'     => array(
										'title'           => __( 'Copy shortcode', 'quiz-master-next' ),
										'data-qsm-ui-copy' => '#qsm-ui-quiz-shortcode',
									),
								)
							);
							?>
						</span>
						<?php
						if ( class_exists( 'QSM_Export_Import' ) ) {
							echo QSM_Admin_UI::button( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI.
								__( 'Import & Export', 'quiz-master-next' ),
								array(
									'icon'  => 'download',
									'size'  => 'sm',
									'href'  => admin_url() . 'admin.php?page=qmn_addons&tab=export-and-import',
									'class' => 'qsm-import-export-btn qsm-ui-quiz-frame-bar-end',
									'attrs' => array(
										'target' => '_blank',
										'rel'    => 'noopener',
									),
								)
							);
						}
						?>
					</div>
				<?php endif; ?>
			</div>
			<div class="qsm-alerts-placeholder"></div>
			<!-- Shows warnings, alerts then tab content -->
			<h1 style="display: none;"><?php echo wp_kses_post( $quiz_name ); ?></h1><!-- Do Not Remove this H1. This is required to display notices. -->
			<?php $mlwQuizMasterNext->alertManager->showWarnings(); ?>
			<div class="qsm-alerts qsm-ui-quiz-alerts">
				<?php $mlwQuizMasterNext->alertManager->showAlerts(); ?>
			</div>
			<?php $user_id = get_current_user_id();
			if ( isset( $_POST['nonce_validation_notification'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce_validation_notification'] ) ), 'nonce_validation_notification' ) ) {
				update_user_meta( $user_id, 'nonce_validation_notification' ,true);
			}
			if ( ! get_user_meta( $user_id, 'nonce_validation_notification', true ) ) { ?>
				<div class="qsm-ui qsm-ui-text qsm-ui-quiz-created">
					<?php
					ob_start();
					?>
					<form method="POST" action="">
						<?php wp_nonce_field( 'nonce_validation_notification', 'nonce_validation_notification' ); ?>
						<button type="submit" id="nonce_validation_notification" class="qsm-ui-btn qsm-ui-btn-sm"><?php esc_html_e( 'Got it', 'quiz-master-next' ); ?></button>
					</form>
					<?php
					echo QSM_Admin_UI::notice( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI; the form is built above with escaped parts.
						esc_html__( 'Using a cache plugin? Exclude your quiz pages from the cache so quiz submissions do not fail nonce validation.', 'quiz-master-next' ),
						array(
							'type'    => 'success',
							'title'   => __( 'Your quiz has been created. You can now start adding questions.', 'quiz-master-next' ),
							'actions' => ob_get_clean(),
						)
					);
					?>
				</div>
			<?php  } ?>
			<?php if ( $quiz_id ) {
				?>
				<nav class="qsm-ui qsm-ui-quiz-tabs-nav" aria-label="<?php esc_attr_e( 'Quiz sections', 'quiz-master-next' ); ?>">
					<div class="qsm-ui-tabs qsm-ui-quiz-tabs">
						<?php
						// Core tabs in the bar; add-on tabs in an "Add-ons" dropdown, as before the kit.
						$tab_icons   = array(
							'questions'     => 'quiz',
							'contact'       => 'users',
							'text'          => 'text',
							'options'       => 'settings',
							'emails'        => 'mail',
							'results-pages' => 'chart',
							'style'         => 'palette',
						);
						$addon_tabs  = array();
						$addon_found = false;
						foreach ( $tab_array as $tab ) {
							$is_active = $active_tab === $tab['slug'];
							if ( ! in_array( $tab['slug'], $qsm_core_tabs, true ) ) {
								$addon_tabs[] = $tab;
								$addon_found  = $addon_found || $is_active;
								continue;
							}
							?>
							<a href="?page=mlw_quiz_options&quiz_id=<?php echo esc_attr( $quiz_id ); ?>&tab=<?php echo esc_attr( $tab['slug'] ); ?>" class="qsm-ui-tab" data-tab="<?php echo esc_attr( $tab['slug'] ); ?>"<?php echo $is_active ? ' aria-current="page"' : ''; ?>>
								<?php
								if ( isset( $tab_icons[ $tab['slug'] ] ) ) {
									echo QSM_Admin_UI::icon( $tab_icons[ $tab['slug'] ], 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI.
								}
								echo wp_kses_post( $tab['title'] );
								?>
							</a>
							<?php
						}
						if ( ! empty( $addon_tabs ) ) {
							?>
							<div class="qsm-ui-menu-wrap qsm-ui-menu-hover qsm-ui-addon-tabs">
								<button type="button" class="qsm-ui-tab qsm-ui-addon-tabs-toggle<?php echo $addon_found ? ' is-current' : ''; ?>" data-qsm-ui-menu aria-haspopup="true" aria-expanded="false" aria-controls="qsm-ui-addon-tabs-menu">
									<?php echo QSM_Admin_UI::icon( 'bolt', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?>
									<?php esc_html_e( 'Add-ons', 'quiz-master-next' ); ?>
									<?php echo QSM_Admin_UI::icon( 'chev', 'qsm-ui-icon-sm qsm-ui-addon-tabs-chev' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?>
								</button>
								<?php // A search box above the list once there are more add-on tabs than fit without scrolling (qsm-admin-ui.js filters the links). ?>
								<div class="qsm-ui-menu qsm-ui-addon-tabs-menu<?php echo count( $addon_tabs ) > 6 ? ' has-search' : ''; ?>" id="qsm-ui-addon-tabs-menu" hidden>
									<?php if ( count( $addon_tabs ) > 6 ) : ?>
										<div class="qsm-ui-menu-search qsm-ui-input-icon">
											<?php echo QSM_Admin_UI::icon( 'search', 'qsm-ui-icon-sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?>
											<input type="search" class="qsm-ui-input qsm-ui-input-sm" data-qsm-ui-menu-filter placeholder="<?php esc_attr_e( 'Search add-ons', 'quiz-master-next' ); ?>" aria-label="<?php esc_attr_e( 'Search add-ons', 'quiz-master-next' ); ?>" autocomplete="off">
										</div>
									<?php endif; ?>
									<div class="qsm-ui-menu-list">
										<?php
										foreach ( $addon_tabs as $tab ) {
											$is_active = $active_tab === $tab['slug'];
											?>
											<a href="?page=mlw_quiz_options&quiz_id=<?php echo esc_attr( $quiz_id ); ?>&tab=<?php echo esc_attr( $tab['slug'] ); ?>" class="qsm-ui-addon-tab" data-tab="<?php echo esc_attr( $tab['slug'] ); ?>"<?php echo $is_active ? ' aria-current="page"' : ''; ?>><?php echo wp_kses_post( $tab['title'] ); ?><?php echo $is_active ? QSM_Admin_UI::icon( 'check', 'qsm-ui-icon-sm qsm-ui-addon-tab-check' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></a>
											<?php
										}
										?>
										<p class="qsm-ui-menu-empty" hidden><?php esc_html_e( 'No add-ons found.', 'quiz-master-next' ); ?></p>
									</div>
								</div>
							</div>
							<?php
						}
						?>
					</div>
				</nav>
				<div class="qsm_tab_content">
					<?php
					// Cycles through tabs looking for current tab to create tab's content.
					foreach ( $tab_array as $tab ) {
						if ( $active_tab === $tab['slug'] ) {
							call_user_func( $tab['function'] );
						}
					}
					?>
				</div>
				<?php // Alerts a tab added while rendering (the Style tab saves here); moved up to the alerts bar below. ?>
				<div class="qsm-alerts-pending"><?php $mlwQuizMasterNext->alertManager->showPendingAlerts(); ?></div>
				<?php
			} else {
				?>
				<div class="ui-state-highlight ui-corner-all" style="margin-top: 20px; padding: 0 .7em;">
					<p><span class="ui-icon ui-icon-info" style="float: left; margin-right: .3em;"></span>
						<strong><?php esc_html_e( 'Error!', 'quiz-master-next' ); ?></strong>
						<?php esc_html_e( 'Please go to the quizzes page and click on the Edit link from the quiz you wish to edit.', 'quiz-master-next' ); ?>
					</p>
				</div>
				<?php
			}
			// Shows ads
			qsm_show_adverts();
			?>
		</div>
		<?php // Kit look on the same micromodal popup: ids and the handlers in qsm-admin.js are unchanged. ?>
		<div class="qsm-popup qsm-popup-slide qsm-standard-popup qsm-ui-popup" id="modal-3" aria-hidden="true">
			<div class="qsm-popup__overlay" tabindex="-1" data-micromodal-close="">
				<div class="qsm-popup__container qsm-ui qsm-ui-edit-name-popup" role="dialog" aria-modal="true" aria-labelledby="modal-3-title">
					<header class="qsm-popup__header qsm-ui-text">
						<h2 class="qsm-popup__title" id="modal-3-title"><?php esc_html_e( 'Edit Name', 'quiz-master-next' ); ?></h2>
						<a class="qsm-popup__close" href="javascript:void(0)" aria-label="<?php esc_attr_e( 'Close', 'quiz-master-next' ); ?>" data-micromodal-close=""></a>
					</header>
					<main class="qsm-popup__content qsm-ui-text" id="modal-3-content">
						<form action='' method='post' id="edit-name-form">
							<label class="qsm-ui-field-label" for="edit_quiz_name"><?php esc_html_e( 'Name', 'quiz-master-next' ); ?></label>
							<input type="text" id="edit_quiz_name" class="qsm-ui-input" name="edit_quiz_name" value="<?php echo esc_attr( $quiz_name ); ?>" />
							<input type="hidden" id="edit_quiz_id" name="edit_quiz_id" value="<?php echo isset( $_GET['quiz_id'] ) && is_int( $_GET['quiz_id'] ) ? intval( $_GET['quiz_id'] ) : '0'; ?>" />
							<input type="hidden" id="edit_quiz_post_id" name="edit_quiz_post_id" value="<?php echo esc_attr( get_the_ID() ); ?>" />
							<?php wp_nonce_field( 'qsm_edit_name_quiz', 'qsm_edit_name_quiz_nonce' ); ?>
						</form>
					</main>
					<footer class="qsm-popup__footer">
						<?php
						echo QSM_Admin_UI::button( __( 'Cancel', 'quiz-master-next' ), array( 'class' => 'qsm-ui-foot-left', 'attrs' => array( 'data-micromodal-close' => true ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI.
						echo QSM_Admin_UI::button( __( 'Save', 'quiz-master-next' ), array( 'variant' => 'primary', 'attrs' => array( 'id' => 'edit-name-button' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI.
						?>
					</footer>
				</div>
			</div>
		</div>
		<!-- set global setting popup start -->
		<?php // "Reset to Defaults" on the Options tab (#qsm-blobal-settings, qsm-admin.js) opens this; Continue posts global_setting as before. ?>
		<div class="qsm-popup qsm-popup-slide qsm-standard-popup qsm-ui-popup qsm-ui-reset-defaults" id="qsm-global-default-popup" aria-hidden="true">
			<div class="qsm-popup__overlay" tabindex="-1" data-micromodal-close>
				<dialog open class="qsm-popup__container qsm-ui" aria-modal="true" aria-labelledby="qsm-global-default-popup-title" aria-describedby="qsm-global-default-popup-content">
					<header class="qsm-popup__header qsm-ui-text">
						<div class="qsm-ui-confirm-head">
							<div class="qsm-ui-modal-icon is-warning"><?php echo QSM_Admin_UI::icon( 'alert' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by QSM_Admin_UI. ?></div>
							<h2 class="qsm-popup__title" id="qsm-global-default-popup-title"><?php esc_html_e( 'Are you sure?', 'quiz-master-next' ); ?></h2>
						</div>
						<a class="qsm-popup__close" href="javascript:void(0)" aria-label="<?php esc_attr_e( 'Close', 'quiz-master-next' ); ?>" data-micromodal-close></a>
					</header>
					<main class="qsm-popup__content qsm-ui-text" id="qsm-global-default-popup-content">
						<p>
							<?php esc_html_e( 'Do you want to continue and reset all the settings as per', 'quiz-master-next' ); ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=qmn_global_settings&tab=quiz-default-options' ) ); ?>" target="_blank"><?php esc_html_e( 'global defaults', 'quiz-master-next' ); ?></a> ?
						</p>
					</main>
					<footer class="qsm-popup__footer">
						<button type="button" class="qsm-ui-btn qsm-ui-foot-left" data-micromodal-close><?php esc_html_e( 'Cancel', 'quiz-master-next' ); ?></button>
						<form action="" method="post" class="qsm-ui-inline-form">
							<?php wp_nonce_field( 'set_global_default_settings', 'set_global_default_settings_nonce' ); ?>
							<button name="global_setting" class="qsm-ui-btn qsm-ui-btn-primary" type="submit"><?php esc_html_e( 'Continue', 'quiz-master-next' ); ?></button>
						</form>
					</footer>
				</dialog>
			</div>
		</div>
		<!-- set global setting popup end -->
		<div id="footer-bar-notice" class="footer-bar-notice"></div>
	</div><!-- Backbone Views -->
	<script type="text/javascript">jQuery(document).ready(function(){jQuery(".qsm-alerts-placeholder").length>0&&jQuery(".qsm-alerts").length>0&&jQuery(".qsm-alerts-placeholder").replaceWith(jQuery(".qsm-alerts"));jQuery(".qsm-alerts-pending").children().appendTo(jQuery(".qsm-alerts").first())});</script>
	<?php
	add_action('admin_footer', 'qsm_quiz_options_notice_template');?>
	<!--Div for the upgrade popup of advanced question type -->
	<?php
	$style_tags = array();
		if ( ! class_exists('QSM_Advance_Question') ) {
			qsm_advance_question_type_upgrade_popup();
			$style_tags[] = '.question[data-question-type="15"]';
			$style_tags[] = '.question[data-question-type="16"]';
			$style_tags[] = '.question[data-question-type="17"]';
		}
		if ( ! class_exists('QSM_Advanced_Assessment') ) {
			$qsm_pop_up_arguments = array(
				"id"           => 'modal-advanced-assessment',
				"addon"        => 'Advanced Assessment',
				"title"        => __('Advanced Assessment, Smarter Results', 'quiz-master-next'),
				"description"  => __('Unlock Personalized Quiz Experiences with the Advanced Assessment Addon.', 'quiz-master-next'),
				"chart_image"  => plugins_url('', __DIR__) . '/images/advance-assessment-chart.png',
				"information"  => __( 'Get all our add-ons at a discounted rate with the QSM Addon Bundle and save up to 95% today! Alternatively, you can also purchase the Advanced Assessment Addon separately.', 'quiz-master-next' ),
				"buy_btn_text" => __( 'Buy Quiz Advanced Assessment', 'quiz-master-next' ),
				"doc_link"     => qsm_get_plugin_link( 'docs/add-ons/advanced-assessment', 'quiz-documentation', 'plugin', 'advanced-assessment', 'qsm_plugin_upsell' ),
				"upgrade_link" => qsm_get_plugin_link( 'pricing', 'quiz-documentation', 'plugin', 'advanced-assessment', 'qsm_plugin_upsell' ),
				"addon_link"   => qsm_get_plugin_link( 'downloads/advanced-assessment', 'quiz-documentation', 'plugin', 'advanced-assessment', 'qsm_plugin_upsell' ),
				"list_items"   => array(
					__("Assign custom labels to answers", "quiz-master-next"),
					__("Customize result pages based on quiz performance", "quiz-master-next"),
					__("Analyse quiz results using charts and tables", "quiz-master-next"),
				),
			);
			qsm_admin_upgrade_popup($qsm_pop_up_arguments);
		}
		if ( ! class_exists('QSM_Flashcards') ) {
			$style_tags[] = '.question[data-question-type="18"]';
		}
		if ( ! empty($style_tags) ) {
			?>
			<style type="text/css">
				<?php echo implode( ', ', $style_tags ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped?>
				{border-color: red;}
				</style>
			<?php
		}
	?>
<?php
}

/**
 * Adds the quiz option notice templates to the option tab.
 *
 * @since 7.3.5
 */
function qsm_quiz_options_notice_template() {
	?>
	<!-- View for Notices -->
	<script type="text/template" id="tmpl-notice">
		<div class="notice notice-large notice-{{data.type}}">
			<p>{{data.message}}</p>
		</div>
	</script>
	<?php
}