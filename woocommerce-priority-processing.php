<?php
/**
 * Plugin Name: WooCommerce Priority Processing
 * Tested up to: 7.2
 * Description: Add priority processing and express shipping option at checkout
 * Version: 1.11.0
 * Author: OpenWPClub.com
 * Author URI: https://openwpclub.com
 * License: GPL v2 or later
 * License URI: http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain: woo-priority
 * Domain Path: /languages
 * Requires at least: 6.9
 * Requires PHP: 8.2
 * WC requires at least: 9.0
 * WC tested up to: 11.4.1
 * Requires Plugins: woocommerce
 * Plugin URI: https://github.com/Open-WP-Club/Priority-Processing-WooCommerce
 *
 * @package WooCommerce_Priority_Processing
 * @since 1.0.0
 */

declare(strict_types=1);

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define plugin constants.
if ( ! defined( 'WPP_VERSION' ) ) {
	define( 'WPP_VERSION', '1.11.0' );
}
if ( ! defined( 'WPP_PLUGIN_DIR' ) ) {
	define( 'WPP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'WPP_PLUGIN_URL' ) ) {
	define( 'WPP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}
if ( ! defined( 'WPP_PLUGIN_BASENAME' ) ) {
	define( 'WPP_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
}

/**
 * Log message only when WP_DEBUG_LOG is enabled
 *
 * @since 1.4.4
 * @param string $message Message to log.
 * @return void
 */
if ( ! function_exists( 'wpp_log' ) ) {
	function wpp_log( string $message ): void {
		if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			error_log( 'WPP: ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}
}

// Declare HPOS and Block compatibility.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

/**
 * Main Plugin Class
 *
 * @since 1.0.0
 */
if ( ! class_exists( 'WooCommerce_Priority_Processing' ) ) :
	class WooCommerce_Priority_Processing {

		/**
		 * Single instance of the class
		 *
		 * @var WooCommerce_Priority_Processing|null
		 */
		private static ?WooCommerce_Priority_Processing $instance = null;

		/**
		 * REST API controller instance
		 *
		 * @var WPP_REST_Controller|null
		 */
		public ?WPP_REST_Controller $wpp_api = null;

		/**
		 * Admin menu instance
		 *
		 * @var Admin_Menu|null
		 */
		public ?Admin_Menu $admin_menu = null;

		/**
		 * Admin settings instance
		 *
		 * @var Admin_Settings|null
		 */
		public ?Admin_Settings $admin_settings = null;

		/**
		 * Admin dashboard instance
		 *
		 * @var Admin_Dashboard|null
		 */
		public ?Admin_Dashboard $admin_dashboard = null;

		/**
		 * Frontend checkout instance
		 *
		 * @var Frontend_Checkout|null
		 */
		public ?Frontend_Checkout $frontend_checkout = null;

		/**
		 * Frontend AJAX instance
		 *
		 * @var Frontend_AJAX|null
		 */
		public ?Frontend_AJAX $frontend_ajax = null;

		/**
		 * Frontend fees instance
		 *
		 * @var Frontend_Fees|null
		 */
		public ?Frontend_Fees $frontend_fees = null;

		/**
		 * Frontend shipping instance
		 *
		 * @var Frontend_Shipping|null
		 */
		public ?Frontend_Shipping $frontend_shipping = null;

		/**
		 * Frontend blocks integration instance
		 *
		 * @var Frontend_Blocks_Integration|null
		 */
		public ?Frontend_Blocks_Integration $frontend_blocks = null;

		/**
		 * Frontend messages instance
		 *
		 * @var Frontend_Messages|null
		 */
		public ?Frontend_Messages $frontend_messages = null;

		/**
		 * Frontend account instance
		 *
		 * @var Frontend_Account|null
		 */
		public ?Frontend_Account $frontend_account = null;

		/**
		 * Core orders instance
		 *
		 * @var Core_Orders|null
		 */
		public ?Core_Orders $core_orders = null;

		/**
		 * Core statistics instance
		 *
		 * @var Core_Statistics|null
		 */
		public ?Core_Statistics $core_statistics = null;

		/**
		 * Get singleton instance
		 *
		 * @since 1.0.0
		 * @return WooCommerce_Priority_Processing
		 */
		public static function instance(): WooCommerce_Priority_Processing {
			if ( null === self::$instance ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		/**
		 * Constructor
		 *
		 * @since 1.0.0
		 */
		private function __construct() {
			// Check if WooCommerce is active.
			if ( ! class_exists( 'WooCommerce' ) ) {
				add_action( 'admin_notices', array( $this, 'woocommerce_missing_notice' ) );
				return;
			}

			// Load plugin textdomain.
			add_action( 'init', array( $this, 'load_textdomain' ) );

			// Include all required files.
			$this->include_files();

			// Initialize plugin.
			$this->init();
		}

		/**
		 * Load plugin textdomain for translations
		 *
		 * @since 1.4.2
		 * @return void
		 */
		public function load_textdomain(): void {
			load_plugin_textdomain( 'woo-priority', false, dirname( WPP_PLUGIN_BASENAME ) . '/languages' );
		}

		/**
		 * Include all required files
		 *
		 * @since 1.0.0
		 * @return void
		 */
		private function include_files(): void {
			// Include core files.
			require_once WPP_PLUGIN_DIR . 'includes/core/permissions.php';
			require_once WPP_PLUGIN_DIR . 'includes/core/statistics.php';
			require_once WPP_PLUGIN_DIR . 'includes/core/orders.php';
			require_once WPP_PLUGIN_DIR . 'includes/core/fee.php';
			require_once WPP_PLUGIN_DIR . 'includes/core/schedule.php';
			require_once WPP_PLUGIN_DIR . 'includes/core/sla.php';
			require_once WPP_PLUGIN_DIR . 'includes/core/subscriptions.php';

			// Include admin files.
			require_once WPP_PLUGIN_DIR . 'includes/admin/menu.php';
			require_once WPP_PLUGIN_DIR . 'includes/admin/settings.php';
			require_once WPP_PLUGIN_DIR . 'includes/admin/dashboard.php';

			// Include frontend files.
			require_once WPP_PLUGIN_DIR . 'includes/frontend/checkout.php';
			require_once WPP_PLUGIN_DIR . 'includes/frontend/ajax.php';
			require_once WPP_PLUGIN_DIR . 'includes/frontend/fees.php';
			require_once WPP_PLUGIN_DIR . 'includes/frontend/shipping.php';
			require_once WPP_PLUGIN_DIR . 'includes/frontend/blocks-integration.php';
			require_once WPP_PLUGIN_DIR . 'includes/frontend/messages.php';
			require_once WPP_PLUGIN_DIR . 'includes/frontend/account.php';
			require_once WPP_PLUGIN_DIR . 'includes/core/limits.php';
			require_once WPP_PLUGIN_DIR . 'includes/frontend/cart-button.php';
			require_once WPP_PLUGIN_DIR . 'includes/frontend/upgrade.php';
			require_once WPP_PLUGIN_DIR . 'includes/admin/order-list.php';
			require_once WPP_PLUGIN_DIR . 'includes/admin/wc-settings-tab.php';
			require_once WPP_PLUGIN_DIR . 'includes/admin/reports.php';

			// Include API files.
			require_once WPP_PLUGIN_DIR . 'includes/api/rest-controller.php';
		}

		/**
		 * Initialize plugin components
		 *
		 * @since 1.0.0
		 * @return void
		 */
		private function init(): void {
			// Initialize core components.
			$this->core_statistics = new Core_Statistics();
			$this->core_orders     = new Core_Orders();

			// Initialize admin components.
			$this->admin_settings  = new Admin_Settings();
			$this->admin_dashboard = new Admin_Dashboard( $this->core_statistics, $this->admin_settings );
			$this->admin_menu      = new Admin_Menu( $this->core_statistics, $this->admin_dashboard );

			// Initialize frontend components.
			$this->frontend_checkout = new Frontend_Checkout();
			$this->frontend_ajax     = new Frontend_AJAX();
			$this->frontend_fees     = new Frontend_Fees();
			$this->frontend_shipping = new Frontend_Shipping();
			$this->frontend_blocks   = new Frontend_Blocks_Integration();
			$this->frontend_messages = new Frontend_Messages();
			$this->frontend_account  = new Frontend_Account();
			new Frontend_Cart_Button();
			new Frontend_Upgrade();
			new Core_Fee();
			new Core_Sla();
			new Core_Subscriptions();
			new Admin_Order_List();
			new Admin_WC_Settings_Tab();
			new Admin_Reports();
			$this->wpp_api = new WPP_REST_Controller();

			// Register settings and defaults.
			add_action( 'admin_init', array( $this, 'register_default_settings' ) );

			// Add cleanup hooks.
			add_action( 'woocommerce_cart_emptied', array( $this, 'clear_priority_session' ) );
			add_action( 'wp_logout', array( $this, 'clear_priority_session' ) );
		}

		/**
		 * Display admin notice when WooCommerce is not active
		 *
		 * @since 1.0.0
		 * @return void
		 */
		public function woocommerce_missing_notice(): void {
			?>
		<div class="notice notice-error">
			<p>
				<?php
				esc_html_e( 'WooCommerce Priority Processing requires WooCommerce to be installed and active.', 'woo-priority' );
				?>
			</p>
		</div>
			<?php
		}

		/**
		 * Register default plugin settings
		 *
		 * @since 1.0.0
		 * @return void
		 */
		public function register_default_settings(): void {
			// Defaults only change between releases, so skip the ~25 option reads and
			// default-string translations on every admin request once this version ran.
			if ( get_option( self::DEFAULTS_VERSION_OPTION ) === WPP_VERSION ) {
				return;
			}

			// Installs that skipped the activation hook (e.g. copied in place) have
			// always started enabled here; activation itself starts disabled.
			$defaults = array_merge( self::get_default_options(), array( 'wpp_enabled' => '1' ) );

			foreach ( $defaults as $option_name => $default_value ) {
				if ( false === get_option( $option_name ) ) {
					update_option( $option_name, $default_value );
				}
			}

			// Sites updated without re-activation never ran on_activation(), so
			// make sure the statistics refresh is scheduled.
			if ( $this->core_statistics ) {
				$this->core_statistics->schedule_daily_refresh();
			}

			update_option( self::DEFAULTS_VERSION_OPTION, WPP_VERSION );
		}

		/**
		 * Option that records which plugin version last stored the defaults
		 *
		 * @since 1.10.0
		 */
		public const DEFAULTS_VERSION_OPTION = 'wpp_defaults_version';

		/**
		 * Default value of every plugin option
		 *
		 * The feature switch stays off until the merchant enables it in settings.
		 *
		 * @since 1.10.0
		 * @return array<string, mixed>
		 */
		public static function get_default_options(): array {
			return array(
				'wpp_enabled'                   => '0',
				'wpp_fee_amount'                => '5.00',
				'wpp_checkbox_label'            => __( 'Priority processing + Express shipping', 'woo-priority' ),
				'wpp_description'               => __( 'Your order will be processed with priority and shipped via express delivery', 'woo-priority' ),
				'wpp_fee_label'                 => __( 'Priority Processing & Express Shipping', 'woo-priority' ),
				'wpp_section_title'             => __( 'Express Options', 'woo-priority' ),
				'wpp_allowed_user_roles'        => array( 'customer' ),
				'wpp_allow_guests'              => '1',
				'wpp_min_order_amount'          => '0',
				'wpp_cutoff_time'               => '',
				'wpp_cart_message_enabled'      => '0',
				'wpp_cart_messages'             => Frontend_Messages::get_default_cart_messages(),
				'wpp_cart_message_mode'         => 'always',
				'wpp_cart_message_threshold'    => '0',
				'wpp_product_message_enabled'   => '0',
				'wpp_product_messages'          => Frontend_Messages::get_default_product_messages(),
				'wpp_product_message_mode'      => 'always',
				'wpp_product_message_threshold' => '0',
				'wpp_daily_limit'               => '0',
				'wpp_cart_button_enabled'       => '0',
				'wpp_account_badge_enabled'     => '0',
				'wpp_account_badge_label'       => Frontend_Account::get_default_label(),
				'wpp_account_badge_message'     => Frontend_Account::get_default_message(),
				'wpp_fee_type'                  => 'fixed',
				'wpp_fee_percent'               => '0',
				'wpp_fee_min'                   => '0',
				'wpp_fee_max'                   => '0',
				'wpp_fee_tax_status'            => 'taxable',
				'wpp_fee_tax_class'             => '',
				'wpp_free_threshold'            => '0',
				'wpp_free_roles'                => array(),
				'wpp_excluded_categories'       => array(),
				'wpp_working_days'              => array( '1', '2', '3', '4', '5', '6', '7' ),
				'wpp_holidays'                  => '',
				'wpp_dispatch_date_enabled'     => '0',
				'wpp_sla_hours'                 => '0',
				'wpp_sort_priority_first'       => '0',
				'wpp_refund_on_remove'          => '0',
				'wpp_upgrade_enabled'           => '0',
			);
		}

		/**
		 * Clear priority processing session
		 *
		 * @since 1.0.0
		 * @return void
		 */
		public function clear_priority_session(): void {
			if ( WC()->session && WC()->session->get( 'priority_processing' ) ) {
				WC()->session->set( 'priority_processing', false );
				wpp_log( 'Priority session cleared by main class' );
			}
		}

		/**
		 * Plugin activation handler
		 *
		 * @since 1.0.0
		 * @return void
		 */
		public static function on_activation(): void {
			// Activation can fire before the singleton's include_files() has run, so
			// make sure the class providing the default message copy is loaded.
			require_once WPP_PLUGIN_DIR . 'includes/frontend/messages.php';
			require_once WPP_PLUGIN_DIR . 'includes/frontend/account.php';
			require_once WPP_PLUGIN_DIR . 'includes/core/statistics.php';

			// Create default options (add_option() never overwrites saved settings).
			foreach ( self::get_default_options() as $option_name => $default_value ) {
				add_option( $option_name, $default_value );
			}

			// Initialize statistics scheduling on activation, if available.
			if ( class_exists( 'Core_Statistics' ) ) {
				$statistics = new Core_Statistics();
				if ( method_exists( $statistics, 'schedule_daily_refresh' ) ) {
					$statistics->schedule_daily_refresh();
				}
			}
		}

		/**
		 * Plugin deactivation handler
		 *
		 * @since 1.0.0
		 * @return void
		 */
		public static function on_deactivation(): void {
			// Clear any sessions.
			if ( class_exists( 'WooCommerce' ) && WC()->session ) {
				WC()->session->set( 'priority_processing', false );
			}

			// Clear statistics cache if available.
			if ( class_exists( 'Core_Statistics' ) ) {
				$statistics = new Core_Statistics();
				if ( method_exists( $statistics, 'clear_cache' ) ) {
					$statistics->clear_cache();
				}
				if ( method_exists( $statistics, 'cleanup_scheduled_events' ) ) {
					$statistics->cleanup_scheduled_events();
				}
			}
		}

		/**
		 * Get statistics instance
		 *
		 * @since 1.0.0
		 * @return Core_Statistics|null
		 */
		public function get_statistics(): ?Core_Statistics {
			return $this->core_statistics;
		}

		/**
		 * Get admin menu instance
		 *
		 * @since 1.0.0
		 * @return Admin_Menu|null
		 */
		public function get_admin_menu(): ?Admin_Menu {
			return $this->admin_menu;
		}

		/**
		 * Get orders instance
		 *
		 * @since 1.0.0
		 * @return Core_Orders|null
		 */
		public function get_orders(): ?Core_Orders {
			return $this->core_orders;
		}
	}
endif;

// Initialize plugin after all plugins are loaded.
add_action(
	'plugins_loaded',
	function () {
		WooCommerce_Priority_Processing::instance();
	}
);

// Register activation and deactivation hooks.
register_activation_hook( __FILE__, array( 'WooCommerce_Priority_Processing', 'on_activation' ) );
register_deactivation_hook( __FILE__, array( 'WooCommerce_Priority_Processing', 'on_deactivation' ) );
