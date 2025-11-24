<?php
/**
 * Plugin Name: OutPlug
 * Plugin URI: https://wearelens.co.uk/services/wordpress-plugins/
 * Description: OutPlug scans your WordPress site for outdated plugins and alerts you when updates are overdue.
 * Version: 1.0.0
 * Author: Lens Digital
 * Author URI: https://wearelens.co.uk
 * License: GPL2
 * Text Domain: outplug
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Outplug {

	private $options;

	public function __construct() {
		// Load saved options, with defaults
		$this->options = wp_parse_args(
			get_option( 'outplug_options', [] ),
			[
				'stale_months' => 6,
				'send_emails'  => false,
			]
		);

		// Admin hooks
		add_action( 'admin_menu', [ $this, 'register_menu' ] );
		add_action( 'admin_init', [ $this, 'register_settings' ] );
		add_action( 'wp_dashboard_setup', [ $this, 'register_dashboard_widget' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
	}

	public function register_menu() {
		add_submenu_page(
			'tools.php',
			__( 'OutPlug', 'outplug' ),
			__( 'OutPlug', 'outplug' ),
			'manage_options',
			'outplug',
			[ $this, 'render_admin_page' ]
		);
	}

	public function enqueue_assets( $hook ) {
		// Only enqueue styles on the OutPlug admin page
		if ( $hook !== 'tools_page_outplug' ) {
			return;
		}

		wp_enqueue_style(
			'outplug-admin',
			plugins_url( 'assets/outplug-admin.css', __FILE__ ),
			[],
			'1.0.0'
		);
	}

	/**
	 * Register settings using the WordPress Settings API.
	 */
	public function register_settings() {
		register_setting(
			'outplug_settings_group',
			'outplug_options',
			[ $this, 'sanitize_options' ]
		);

		add_settings_section(
			'outplug_main_section',
			__( 'OutPlug Settings', 'outplug' ),
			function() { echo '<p>' . esc_html__( 'Configure how OutPlug monitors plugin updates.', 'outplug' ) . '</p>'; },
			'outplug'
		);

		add_settings_field(
			'stale_months',
			__( 'Months before plugin is considered stale', 'outplug' ),
			[ $this, 'field_stale_months' ],
			'outplug',
			'outplug_main_section'
		);

		add_settings_field(
			'send_emails',
			__( 'Send email alerts to admin', 'outplug' ),
			[ $this, 'field_send_emails' ],
			'outplug',
			'outplug_main_section'
		);
	}

	public function sanitize_options( $input ) {
		$sanitized = [];
		$sanitized['stale_months'] = isset( $input['stale_months'] ) ? absint( $input['stale_months'] ) : 6;
		$sanitized['send_emails']  = ! empty( $input['send_emails'] ) ? true : false;
		return $sanitized;
	}

	public function field_stale_months() {
		$value = $this->options['stale_months'] ?? 6;
		echo '<input type="number" name="outplug_options[stale_months]" value="' . esc_attr( $value ) . '" min="1" />';
	}

	public function field_send_emails() {
		$checked = ! empty( $this->options['send_emails'] ) ? 'checked' : '';
		echo '<input type="checkbox" name="outplug_options[send_emails]" value="1" ' . esc_attr( $checked ) . ' />';
	}

	public function render_admin_page() {
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'OutPlug – Outdated Plugin Scanner', 'outplug' ); ?></h1>

			<form method="post" action="options.php">
				<?php
				settings_fields( 'outplug_settings_group' );
				do_settings_sections( 'outplug' );
				submit_button();
				?>
			</form>

			<h2><?php esc_html_e( 'Installed Plugins', 'outplug' ); ?></h2>
			<?php $this->render_plugin_table(); ?>
		</div>
		<?php
	}

	private function render_plugin_table() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$plugins = get_plugins();
		$plugin_data = [];

		foreach ( $plugins as $path => $info ) {
			$slug = dirname( $path );
			$remote = get_site_transient( 'outplug_info_' . $slug );

			if ( false === $remote ) {
				$response = wp_remote_get( 'https://api.wordpress.org/plugins/info/1.0/' . rawurlencode( $slug ) . '.json', [ 'timeout' => 10 ] );
				if ( ! is_wp_error( $response ) ) {
					$remote = json_decode( wp_remote_retrieve_body( $response ) );
					if ( is_object( $remote ) ) {
						set_site_transient( 'outplug_info_' . $slug, $remote, WEEK_IN_SECONDS );
					} else {
						$remote = false;
					}
				} else {
					$remote = false;
				}
			}

			$last_updated = ( $remote && ! empty( $remote->last_updated ) ) ? date_i18n( get_option( 'date_format' ), strtotime( $remote->last_updated ) ) : __( 'Unknown', 'outplug' );

			$plugin_data[] = [
				'name'         => $info['Name'] ?? $path,
				'version'      => $info['Version'] ?? '',
				'last_updated' => $last_updated,
			];
		}

		usort( $plugin_data, fn( $a, $b ) => strcasecmp( $a['name'], $b['name'] ) );

		echo '<table class="widefat fixed striped">';
		echo '<thead><tr><th>Plugin</th><th>Version</th><th>Last Updated</th></tr></thead><tbody>';

		foreach ( $plugin_data as $p ) {
			$stale = $this->is_stale( $p['last_updated'] ) ? 'class="outplug-stale"' : '';
			echo '<tr ' . wp_kses_post( $stale ) . '>';
			echo '<td>' . esc_html( $p['name'] ) . '</td>';
			echo '<td>' . esc_html( $p['version'] ) . '</td>';
			echo '<td>' . esc_html( $p['last_updated'] ) . '</td>';
			echo '</tr>';
		}

		echo '</tbody></table>';
	}

	private function is_stale( $last ) {
		if ( 'Unknown' === $last ) return true;
		$threshold = strtotime( '-' . absint( $this->options['stale_months'] ) . ' months' );
		$date = strtotime( $last );
		return ! $date || $date < $threshold;
	}

	public function register_dashboard_widget() {
		wp_add_dashboard_widget(
			'outplug_dashboard_widget',
			__( 'OutPlug – Stale Plugin Monitor', 'outplug' ),
			[ $this, 'render_dashboard_widget' ]
		);
	}

	public function render_dashboard_widget() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$plugins = get_plugins();
		$stale = [];

		foreach ( $plugins as $path => $info ) {
			$slug = dirname( $path );
			$remote = get_site_transient( 'outplug_info_' . $slug );
			if ( false === $remote ) continue;

			$last = ! empty( $remote->last_updated ) ? date_i18n( get_option( 'date_format' ), strtotime( $remote->last_updated ) ) : __( 'Unknown', 'outplug' );
			if ( $this->is_stale( $last ) ) {
				$stale[] = [ 'name' => $info['Name'], 'last_updated' => $last ];
			}
		}

		if ( empty( $stale ) ) {
			echo '<p>' . esc_html__( 'All plugins are up to date! 🎉', 'outplug' ) . '</p>';
			return;
		}

		echo '<ul>';
		foreach ( $stale as $p ) {
			echo '<li>❗ ' . esc_html( $p['name'] ) . ' – ' . esc_html( $p['last_updated'] ) . '</li>';
		}
		echo '</ul>';

		// Optional email alerts
		if ( ! empty( $this->options['send_emails'] ) ) {
			$this->send_email_alerts( $stale );
		}
	}

	private function send_email_alerts( $stale ) {
		$to = get_option( 'admin_email' );
		if ( ! is_email( $to ) ) return;

		$subject = __( 'OutPlug Alert: Stale Plugins Detected', 'outplug' );
		$body    = __( "The following plugins are out of date:\n\n", 'outplug' );
		foreach ( $stale as $p ) {
			$body .= $p['name'] . ' – ' . $p['last_updated'] . "\n";
		}

		wp_mail( $to, $subject, $body );
	}
}

// Initialize plugin
new Outplug();