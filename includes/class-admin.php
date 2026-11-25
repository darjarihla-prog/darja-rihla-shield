<?php
/**
 * Admin menu, settings page and log.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Darja_Rihla_Shield_Admin {

	/**
	 * @var Darja_Rihla_Shield_Registry
	 */
	private $registry;

	/**
	 * @var Darja_Rihla_Shield_Settings
	 */
	private $settings;

	/**
	 * @param Darja_Rihla_Shield_Registry $registry
	 * @param Darja_Rihla_Shield_Settings $settings
	 */
	public function __construct( $registry, $settings ) {
		$this->registry = $registry;
		$this->settings = $settings;
	}

	/**
	 * Registers admin hooks.
	 */
	public function hooks() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_init', array( $this, 'handle_log_actions' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Settings API group.
	 */
	public function register_settings() {
		$this->settings->register();
	}

	/**
	 * Own top-level menu in the dashboard.
	 */
	public function register_menu() {
		add_menu_page(
			__( 'Darja Rihla Shield', 'darja-rihla-shield' ),
			__( 'Darja Rihla Shield', 'darja-rihla-shield' ),
			'manage_options',
			'darja-rihla-shield',
			array( $this, 'render' ),
			$this->menu_icon(),
			58
		);

		add_submenu_page(
			'darja-rihla-shield',
			__( 'Settings', 'darja-rihla-shield' ),
			__( 'Settings', 'darja-rihla-shield' ),
			'manage_options',
			'darja-rihla-shield',
			array( $this, 'render' )
		);

		add_submenu_page(
			'darja-rihla-shield',
			__( 'Log', 'darja-rihla-shield' ),
			__( 'Log', 'darja-rihla-shield' ),
			'manage_options',
			'darja-rihla-shield-log',
			array( $this, 'render_log' )
		);
	}

	/**
	 * @param string $hook
	 */
	public function enqueue( $hook ) {
		$allowed = array(
			'toplevel_page_darja-rihla-shield',
			'darja-rihla-shield_page_darja-rihla-shield-log',
		);
		if ( ! in_array( $hook, $allowed, true ) ) {
			return;
		}

		wp_enqueue_style(
			'darja-rihla-shield-admin',
			DARJA_RIHLA_SHIELD_URL . 'assets/admin.css',
			array(),
			DARJA_RIHLA_SHIELD_VERSION
		);
	}

	/**
	 * Renders the settings page.
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'darja-rihla-shield' ) );
		}

		$modules = $this->registry->all();
		?>
		<div class="wrap darja-rihla-admin">
			<div class="darja-rihla-hero">
				<p class="darja-rihla-eyebrow"><?php echo esc_html__( 'Settings', 'darja-rihla-shield' ); ?></p>
				<h1><?php echo esc_html__( 'Darja Rihla Shield', 'darja-rihla-shield' ); ?></h1>
				<p class="darja-rihla-lead">
					<?php echo esc_html__( 'Turn modules on or off here and adjust their settings where needed. Disabled modules do not touch the site. Your theme and functions.php are left alone.', 'darja-rihla-shield' ); ?>
				</p>
			</div>

			<div class="darja-rihla-status">
				<h2><?php echo esc_html__( 'Overview', 'darja-rihla-shield' ); ?></h2>
				<?php
				if ( empty( $modules ) ) {
					echo '<p>' . esc_html__( 'No modules are loaded.', 'darja-rihla-shield' ) . '</p>';
				} else {
					echo '<ul class="darja-rihla-status-list">';
					foreach ( $modules as $id => $module ) {
						$this->render_status_row( $id, $module );
					}
					echo '</ul>';
				}
				?>
			</div>

			<form action="options.php" method="post" class="darja-rihla-form">
				<?php settings_fields( Darja_Rihla_Shield_Settings::GROUP ); ?>
				<div class="darja-rihla-modules">
					<?php
					if ( empty( $modules ) ) {
						echo '<p>' . esc_html__( 'There are no modules to configure.', 'darja-rihla-shield' ) . '</p>';
					} else {
						foreach ( $modules as $id => $module ) {
							$this->render_module_card( $id, $module );
						}
					}
					?>
				</div>
				<?php submit_button( __( 'Save settings', 'darja-rihla-shield' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * @param string $id
	 * @param object $module
	 */
	private function render_status_row( $id, $module ) {
		$enabled = $this->settings->is_enabled( $id );
		$title   = $this->module_title( $module, $id );
		$state   = $enabled ? __( 'On', 'darja-rihla-shield' ) : __( 'Off', 'darja-rihla-shield' );
		$check   = null;

		if ( is_object( $module ) && method_exists( $module, 'get_status' ) ) {
			try {
				$check = $module->get_status();
			} catch ( Exception $e ) {
				$check = null;
			} catch ( Error $e ) {
				$check = null;
			}
		}

		echo '<li class="darja-rihla-status-row">';
		echo '<span class="darja-rihla-status-title">' . esc_html( $title ) . '</span>';
		$pill = $enabled ? 'is-on' : 'is-off';
		echo '<span class="darja-rihla-pill ' . esc_attr( $pill ) . '">' . esc_html( $state ) . '</span>';

		if ( is_array( $check ) && ! empty( $check['label'] ) ) {
			$ok_class = ! empty( $check['ok'] ) ? 'is-ok' : 'is-alert';
			echo '<span class="darja-rihla-pill ' . esc_attr( $ok_class ) . '">' . esc_html( $check['label'] ) . '</span>';
			if ( ! empty( $check['detail'] ) ) {
				echo '<span class="darja-rihla-status-detail">' . esc_html( $check['detail'] ) . '</span>';
			}
		} elseif ( ! $enabled ) {
			echo '<span class="darja-rihla-status-detail">' . esc_html__( 'Module is off, nothing is checked.', 'darja-rihla-shield' ) . '</span>';
		}

		echo '</li>';
	}

	/**
	 * @param string $id
	 * @param object $module
	 */
	private function render_module_card( $id, $module ) {
		$enabled     = $this->settings->is_enabled( $id );
		$title       = $this->module_title( $module, $id );
		$description = $this->module_description( $module );
		$field       = Darja_Rihla_Shield_Settings::OPTION . '[modules][' . $id . ']';
		$input_id    = 'darja-rihla-module-' . $id;
		?>
		<div class="darja-rihla-card">
			<div class="darja-rihla-card-top">
				<div class="darja-rihla-card-text">
					<h2><?php echo esc_html( $title ); ?></h2>
					<?php if ( '' !== $description ) : ?>
						<p><?php echo esc_html( $description ); ?></p>
					<?php endif; ?>
				</div>
				<label class="darja-rihla-switch" for="<?php echo esc_attr( $input_id ); ?>">
					<input type="hidden" name="<?php echo esc_attr( $field ); ?>" value="0" />
					<input
						type="checkbox"
						id="<?php echo esc_attr( $input_id ); ?>"
						name="<?php echo esc_attr( $field ); ?>"
						value="1"
						<?php checked( $enabled, true ); ?>
					/>
					<span class="darja-rihla-slider" aria-hidden="true"></span>
					<span class="screen-reader-text"><?php echo esc_html( $title ); ?></span>
				</label>
			</div>
			<?php $this->render_module_notices( $module ); ?>
			<?php $this->render_module_settings( $module ); ?>
		</div>
		<?php
	}

	/**
	 * @param object $module
	 */
	private function render_module_notices( $module ) {
		if ( ! is_object( $module ) || ! method_exists( $module, 'get_notices' ) ) {
			return;
		}

		try {
			$notices = $module->get_notices();
		} catch ( Exception $e ) {
			return;
		} catch ( Error $e ) {
			return;
		}

		if ( ! is_array( $notices ) ) {
			return;
		}

		foreach ( $notices as $notice ) {
			if ( is_array( $notice ) && ! empty( $notice['text'] ) ) {
				$class = ( isset( $notice['type'] ) && 'info' === $notice['type'] ) ? 'darja-rihla-notice is-info' : 'darja-rihla-notice';
				echo '<div class="' . esc_attr( $class ) . '">' . esc_html( $notice['text'] ) . '</div>';
				continue;
			}
			if ( ! is_string( $notice ) || '' === $notice ) {
				continue;
			}
			echo '<div class="darja-rihla-notice">' . esc_html( $notice ) . '</div>';
		}
	}

	/**
	 * @param object $module
	 */
	private function render_module_settings( $module ) {
		if ( ! is_object( $module ) || ! method_exists( $module, 'render_settings' ) ) {
			return;
		}

		echo '<div class="darja-rihla-fields">';
		try {
			$module->render_settings( $this->settings );
		} catch ( Exception $e ) {
			echo '<p>' . esc_html__( 'The extra settings could not be displayed.', 'darja-rihla-shield' ) . '</p>';
		} catch ( Error $e ) {
			echo '<p>' . esc_html__( 'The extra settings could not be displayed.', 'darja-rihla-shield' ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Handles clearing the log, reporting entries and unblocking.
	 */
	public function handle_log_actions() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$page = isset( $_REQUEST['page'] ) ? sanitize_key( wp_unslash( $_REQUEST['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'darja-rihla-shield-log' !== $page ) {
			return;
		}

		if ( isset( $_POST['drs_clear_logs'] ) ) {
			check_admin_referer( 'darja_rihla_shield_clear_logs' );
			if ( class_exists( 'Darja_Rihla_Shield_Logger' ) ) {
				Darja_Rihla_Shield_Logger::clear_all();
			}
			wp_safe_redirect( add_query_arg( array( 'page' => 'darja-rihla-shield-log', 'drs_cleared' => '1' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		if ( isset( $_GET['drs_report'] ) && isset( $_GET['_wpnonce'] ) ) {
			$id = absint( $_GET['drs_report'] );
			check_admin_referer( 'darja_rihla_shield_report_' . $id );
			$ok = false;
			if ( class_exists( 'Darja_Rihla_Shield_AbuseIPDB' ) && $id > 0 ) {
				$ok = Darja_Rihla_Shield_AbuseIPDB::report_log_id( $id );
			}
			wp_safe_redirect(
				add_query_arg(
					array(
						'page'        => 'darja-rihla-shield-log',
						'drs_reported' => $ok ? '1' : '0',
					),
					admin_url( 'admin.php' )
				)
			);
			exit;
		}

		if ( isset( $_POST['drs_unblock_ip'] ) ) {
			check_admin_referer( 'darja_rihla_shield_unblock' );
			$ip = isset( $_POST['drs_unblock_ip'] ) ? sanitize_text_field( wp_unslash( $_POST['drs_unblock_ip'] ) ) : '';
			if ( class_exists( 'Darja_Rihla_Shield_IP_Block' ) && $ip ) {
				Darja_Rihla_Shield_IP_Block::unblock( $ip );
			}
			wp_safe_redirect( add_query_arg( array( 'page' => 'darja-rihla-shield-log', 'drs_unblocked' => '1' ), admin_url( 'admin.php' ) ) );
			exit;
		}
	}

	/**
	 * Renders the log.
	 */
	public function render_log() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'darja-rihla-shield' ) );
		}

		$page    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$per     = 20;
		$total   = class_exists( 'Darja_Rihla_Shield_Logger' ) ? Darja_Rihla_Shield_Logger::count() : 0;
		$rows    = class_exists( 'Darja_Rihla_Shield_Logger' ) ? Darja_Rihla_Shield_Logger::query( array( 'page' => $page, 'per_page' => $per ) ) : array();
		$pages   = max( 1, (int) ceil( $total / $per ) );
		$blocks  = class_exists( 'Darja_Rihla_Shield_IP_Block' ) ? Darja_Rihla_Shield_IP_Block::active_blocks() : array();
		$has_key = (string) $this->settings->get_value( 'bot_defense', 'abuseipdb_key', '' ) !== '';
		?>
		<div class="wrap darja-rihla-admin">
			<div class="darja-rihla-hero">
				<p class="darja-rihla-eyebrow"><?php echo esc_html__( 'Bot defense', 'darja-rihla-shield' ); ?></p>
				<h1><?php echo esc_html__( 'Log', 'darja-rihla-shield' ); ?></h1>
				<p class="darja-rihla-lead">
					<?php echo esc_html__( 'Overview of intercepted attempts. IP addresses are personal data. This log is purged automatically after 30 days. Mention this processing in your privacy policy.', 'darja-rihla-shield' ); ?>
				</p>
			</div>

			<?php $this->render_log_flash(); ?>

			<?php if ( ! empty( $blocks ) ) : ?>
				<div class="darja-rihla-status">
					<h2><?php echo esc_html__( 'Active IP blocks', 'darja-rihla-shield' ); ?></h2>
					<ul class="darja-rihla-status-list">
						<?php foreach ( $blocks as $ip => $until ) : ?>
							<li class="darja-rihla-status-row">
								<span class="darja-rihla-status-title"><?php echo esc_html( $ip ); ?></span>
								<span class="darja-rihla-status-detail">
									<?php
									echo esc_html(
										sprintf(
											/* translators: 1: local date and time, 2: site time zone */
											__( 'Until %1$s (%2$s).', 'darja-rihla-shield' ),
											wp_date( 'Y-m-d H:i', (int) $until ),
											wp_timezone_string()
										)
									);
									?>
								</span>
								<form method="post" class="darja-rihla-inline-form">
									<?php wp_nonce_field( 'darja_rihla_shield_unblock' ); ?>
									<input type="hidden" name="page" value="darja-rihla-shield-log" />
									<button type="submit" name="drs_unblock_ip" value="<?php echo esc_attr( $ip ); ?>" class="button button-small">
										<?php echo esc_html__( 'Unblock', 'darja-rihla-shield' ); ?>
									</button>
								</form>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>

			<div class="darja-rihla-card darja-rihla-log-card">
				<div class="darja-rihla-log-toolbar">
					<p class="darja-rihla-help">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %d: number of log rows */
								_n( '%d entry in the log.', '%d entries in the log.', $total, 'darja-rihla-shield' ),
								$total
							)
						);
						?>
					</p>
					<form method="post" class="darja-rihla-inline-form" onsubmit="return confirm('<?php echo esc_js( __( 'Are you sure you want to clear the whole log?', 'darja-rihla-shield' ) ); ?>');">
						<?php wp_nonce_field( 'darja_rihla_shield_clear_logs' ); ?>
						<?php submit_button( __( 'Clear log', 'darja-rihla-shield' ), 'secondary', 'drs_clear_logs', false ); ?>
					</form>
				</div>

				<div class="darja-rihla-table-wrap">
					<table class="widefat striped darja-rihla-log-table">
						<thead>
							<tr>
								<th><?php echo esc_html__( 'Time', 'darja-rihla-shield' ); ?></th>
								<th><?php echo esc_html__( 'IP', 'darja-rihla-shield' ); ?></th>
								<th><?php echo esc_html__( 'Type', 'darja-rihla-shield' ); ?></th>
								<th><?php echo esc_html__( 'Path', 'darja-rihla-shield' ); ?></th>
								<th><?php echo esc_html__( 'Browser', 'darja-rihla-shield' ); ?></th>
								<th><?php echo esc_html__( 'Action', 'darja-rihla-shield' ); ?></th>
							</tr>
						</thead>
						<tbody>
						<?php if ( empty( $rows ) ) : ?>
							<tr>
								<td colspan="6"><?php echo esc_html__( 'No entries yet. New events will appear here.', 'darja-rihla-shield' ); ?></td>
							</tr>
						<?php else : ?>
							<?php foreach ( $rows as $row ) : ?>
								<?php
								$created = isset( $row->created_at ) ? $row->created_at : '';
								$ip      = isset( $row->ip ) ? $row->ip : '';
								$type    = isset( $row->event_type ) ? $row->event_type : '';
								$path    = isset( $row->path ) ? $row->path : '';
								$ua      = isset( $row->user_agent ) ? $row->user_agent : '';
								$detail  = isset( $row->detail ) ? $row->detail : '';
								$rid     = isset( $row->id ) ? (int) $row->id : 0;
								$reported = ! empty( $row->reported );
								$label   = class_exists( 'Darja_Rihla_Shield_Logger' ) ? Darja_Rihla_Shield_Logger::type_label( $type ) : $type;
								$when = $created;
								if ( $created ) {
									// created_at is already site time (current_time). Do not convert through UTC again.
									$formatted = mysql2date( 'Y-m-d H:i', $created, false );
									if ( is_string( $formatted ) && '' !== $formatted ) {
										$when = $formatted;
									}
								}
								?>
								<tr>
									<td><?php echo esc_html( $when ); ?></td>
									<td><?php echo esc_html( $ip ); ?></td>
									<td>
										<?php echo esc_html( $label ); ?>
										<?php if ( $detail ) : ?>
											<div class="darja-rihla-log-detail"><?php echo esc_html( $detail ); ?></div>
										<?php endif; ?>
									</td>
									<td class="darja-rihla-log-path"><?php echo esc_html( $path ); ?></td>
									<td class="darja-rihla-log-ua" title="<?php echo esc_attr( $ua ); ?>"><?php echo esc_html( $ua ); ?></td>
									<td>
										<?php if ( $reported ) : ?>
											<span class="darja-rihla-pill is-on"><?php echo esc_html__( 'Reported', 'darja-rihla-shield' ); ?></span>
										<?php elseif ( $has_key && $rid && $ip && '0.0.0.0' !== $ip ) : ?>
											<?php
											$url = wp_nonce_url(
												add_query_arg(
													array(
														'page'       => 'darja-rihla-shield-log',
														'drs_report' => $rid,
														'paged'      => $page,
													),
													admin_url( 'admin.php' )
												),
												'darja_rihla_shield_report_' . $rid
											);
											?>
											<a class="button button-small" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html__( 'Report to AbuseIPDB', 'darja-rihla-shield' ); ?></a>
										<?php else : ?>
											<span class="darja-rihla-muted"><?php echo esc_html__( 'No key', 'darja-rihla-shield' ); ?></span>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
						</tbody>
					</table>
				</div>

				<?php if ( $pages > 1 ) : ?>
					<div class="tablenav">
						<div class="tablenav-pages">
							<?php
							echo wp_kses_post(
								paginate_links(
									array(
										'base'      => add_query_arg( 'paged', '%#%' ),
										'format'    => '',
										'current'   => $page,
										'total'     => $pages,
										'prev_text' => '&laquo;',
										'next_text' => '&raquo;',
									)
								)
							);
							?>
						</div>
					</div>
				<?php endif; ?>

				<p class="darja-rihla-help">
					<?php echo esc_html__( 'GDPR: do not keep these logs longer than needed. The automatic retention period is 30 days. Include this processing in the privacy policy of the site.', 'darja-rihla-shield' ); ?>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Short confirmation after a log action.
	 */
	private function render_log_flash() {
		if ( isset( $_GET['drs_cleared'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'The log has been cleared.', 'darja-rihla-shield' ) . '</p></div>';
		}
		if ( isset( $_GET['drs_unblocked'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'The block has been lifted.', 'darja-rihla-shield' ) . '</p></div>';
		}
		if ( isset( $_GET['drs_reported'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$ok = '1' === sanitize_text_field( wp_unslash( $_GET['drs_reported'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display flag only.
			if ( $ok ) {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'The IP address has been reported to AbuseIPDB.', 'darja-rihla-shield' ) . '</p></div>';
			} else {
				echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Reporting to AbuseIPDB failed. Check the API key or try again later.', 'darja-rihla-shield' ) . '</p></div>';
			}
		}
	}

	/**
	 * @param object $module
	 * @param string $fallback
	 * @return string
	 */
	private function module_title( $module, $fallback ) {
		if ( is_object( $module ) && method_exists( $module, 'get_title' ) ) {
			$title = $module->get_title();
			if ( is_string( $title ) && '' !== $title ) {
				return $title;
			}
		}

		return $fallback;
	}

	/**
	 * @param object $module
	 * @return string
	 */
	private function module_description( $module ) {
		if ( is_object( $module ) && method_exists( $module, 'get_description' ) ) {
			$description = $module->get_description();
			if ( is_string( $description ) ) {
				return $description;
			}
		}

		return '';
	}

	/**
	 * Simple shield icon for the menu, in the dashboard colour.
	 *
	 * @return string
	 */
	private function menu_icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="none"><path fill="currentColor" d="M10 1.7l7 2.4v5.2c0 4.2-2.7 7.9-7 9.2-4.3-1.3-7-5-7-9.2V4.1l7-2.4zm0 2.1L5 5.4v3.9c0 3.3 2 6.2 5 7.3 3-1.1 5-4 5-7.3V5.4l-5-1.6z"/></svg>';

		return 'data:image/svg+xml;base64,' . base64_encode( $svg );
	}
}
