<?php
/**
 * Main Inspiro\Starter_Sites class/file.
 *
 * @package iss
 */

namespace Inspiro\Starter_Sites;

use WP_Error;

/**
 * WPZOOM Demo Import class, so we don't have to worry about namespaces.
 */
#[AllowDynamicProperties]
class InspiroStarterSitesImporter {
	/**
	 * The instance *Singleton* of this class
	 *
	 * @var object
	 */
	private static $instance;

	/**
	 * The instance of the inspiro_starter_sites\Importer class.
	 *
	 * @var object
	 */
	public $importer;

	/**
	 * Holds elementor pages.
	 *
	 * @var object
	 */
	public $elementor_pages = [];

	/**
	 * The instance of the inspiro_starter_sites\InspiroThemeInstaller class.
	 *
	 * @var InspiroThemeInstaller object
	 */
	public $theme_installer;

	/**
	 * The instance of the inspiro_starter_sites\PluginInstaller class.
	 *
	 * @var PluginInstaller object
	 */
	public $plugin_installer;

	/**
	 * The resulting page's hook_suffix, or false if the user does not have the capability required.
	 *
	 * @var boolean or string
	 */
	private $plugin_page;

	/**
	 * Holds the verified import files.
	 *
	 * @var array
	 */
	public $import_files;

	/**
	 * The path of the log file.
	 *
	 * @var string
	 */
	public $log_file_path;

	/**
	 * The index of the `import_files` array (which import files was selected).
	 *
	 * @var int
	 */
	private $selected_index;

	/**
	 * The paths of the actual import files to be used in the import.
	 *
	 * @var array
	 */
	private $selected_import_files;

	/**
	 * Holds any error messages, that should be printed out at the end of the import.
	 *
	 * @var string
	 */
	public $frontend_error_messages = array();

	/**
	 * Was the before content import already triggered?
	 *
	 * @var boolean
	 */
	private $before_import_executed = false;

	/**
	 * Make plugin page options available to other methods.
	 *
	 * @var array
	 */
	private $plugin_page_setup = array();

	/**
	 * Imported terms.
	 *
	 * @var array
	 */
	private $imported_terms = array();

	/**
	 * Returns the *Singleton* instance of this class.
	 *
	 * @return InspiroStarterSitesImporter the *Singleton* instance.
	 */
	public static function get_instance() {
		if ( null === static::$instance ) {
			static::$instance = new static();
		}

		return static::$instance;
	}


	/**
	 * Class construct function, to initiate the plugin.
	 * Protected constructor to prevent creating a new instance of the
	 * *Singleton* via the `new` operator from outside of this class.
	 */
	protected function __construct() {
		// Actions.
		add_action( 'admin_menu', array( $this, 'create_plugin_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_enqueue_scripts' ) );

		add_action( 'wp_ajax_inspiro_starter_sites_import_demo_data', array( $this, 'import_demo_data_ajax_callback' ) );
		add_action( 'wp_ajax_inspiro_starter_sites_import_customizer_data', array( $this, 'import_customizer_data_ajax_callback' ) );
		add_action( 'wp_ajax_inspiro_starter_sites_after_import_data', array( $this, 'after_all_import_data_ajax_callback' ) );

		add_action( 'after_setup_theme', array( $this, 'setup_plugin_with_filter_data' ) );
		add_action( 'user_admin_notices', array( $this, 'start_notice_output_capturing' ), 0 );
		add_action( 'admin_notices', array( $this, 'start_notice_output_capturing' ), 0 );
		add_action( 'all_admin_notices', array( $this, 'finish_notice_output_capturing' ), PHP_INT_MAX );

		add_action( 'set_object_terms', array( $this, 'add_imported_terms' ), 10, 6 );
		
		add_filter( 'wxr_importer.pre_process.post', [ $this, 'skip_failed_attachment_import' ] );
		add_action( 'wxr_importer.process_failed.post', [ $this, 'handle_failed_attachment_import' ], 10, 5 );

		// Keep track of our progress.
		add_action( 'wxr_importer.processed.post', array( $this, 'track_post' ), 10, 2 );
		add_action( 'wxr_importer.processed.term', array( $this, 'track_term' ) );

		// Track each widget instance we import, so we can remove exactly those on demo deletion.
		add_action( 'inspiro_starter_sites/widget_importer_after_single_widget_import', array( $this, 'track_imported_widget' ) );

		// Delete imported demo.
		add_action( 'wp_ajax_inspiro_starter_sites_delete_imported_demo', array( $this, 'delete_imported_demo_ajax_callback' ) );

		// "Suggest a new demo" feedback — local backup store (remote collection happens client-side).
		add_action( 'wp_ajax_inspiro_starter_sites_demo_feedback', array( $this, 'demo_feedback_ajax_callback' ) );

		add_action( 'wp_import_insert_post', [ $this, 'save_wp_navigation_import_mapping' ], 10, 4 );
		add_action( 'inspiro_starter_sites/after_import', [ $this, 'fix_imported_wp_navigation' ] );

		add_action( 'inspiro_starter_sites_admin_page', array( $this, 'display_plugin_page' ) );
	}

	/**
	 * Private clone method to prevent cloning of the instance of the *Singleton* instance.
	 *
	 * @return void
	 */
	private function __clone() {}

	/**
	 * Empty unserialize method to prevent unserializing of the *Singleton* instance.
	 *
	 * @return void
	 */
	public function __wakeup() {}

	/**
	 * Creates the plugin page and a submenu item in WP Appearance menu.
	 */
	public function create_plugin_page() {
		$this->plugin_page_setup = Helpers::get_plugin_page_setup_data();

		$this->plugin_page = add_submenu_page(
			$this->plugin_page_setup['parent_slug'],
			$this->plugin_page_setup['page_title'],
			$this->plugin_page_setup['menu_title'],
			$this->plugin_page_setup['capability'],
			$this->plugin_page_setup['menu_slug'],
			Helpers::apply_filters( 'inspiro_starter_sites/plugin_page_display_callback_function', array( $this, 'display_plugin_page' ) )
		);

	}

	/**
	 * Plugin page display.
	 * Output (HTML) is in another file.
	 */
	public function display_plugin_page() {

		$current_theme = wp_get_theme();
		$theme_name    = $current_theme->get( 'Name' );
		$inspiro_view = '';
		$theme_template = get_template();

		if( ( 'Inspiro' == $theme_name || 'inspiro' == $theme_template ) && ! class_exists( 'WPZOOM' ) ) {
			$inspiro_view = 'inspiro';
		}

		// Foodica and Academica (free) use the same screens, with their own demo lists.
		if ( Helpers::is_wpzoom_lite_theme() ) {
			$inspiro_view = 'inspiro';
		}
		
		if ( isset( $_GET['step'] ) && 'import' === $_GET['step'] ) {
			check_admin_referer( 'importer_step' );
			require_once INSPIRO_STARTER_SITES_PATH . 'components/importer/views/' . $inspiro_view . '/import.php';
			return;
		}

		if ( isset( $_GET['step'] ) && 'delete_import' === $_GET['step'] ) {
			check_admin_referer( 'importer_step' );
			require_once INSPIRO_STARTER_SITES_PATH . 'components/importer/views/' . $inspiro_view . '/delete-import.php';
			return;
		}


		require_once INSPIRO_STARTER_SITES_PATH . 'components/importer/views/' . $inspiro_view . '/importer-page.php';
	}


	/**
	 * Enqueue admin scripts (JS and CSS)
	 *
	 * @param string $hook holds info on which admin page you are currently loading.
	 */
	public function admin_enqueue_scripts( $hook ) {
		// Enqueue the scripts only on the plugin page.

		if ( $this->plugin_page === $hook || 'inspiro_page_inspiro-demo' == $hook ) {
			
			// Cache-bust on file modification time so recompiled assets are
			// always picked up (falls back to the plugin version).
			$js_path  = INSPIRO_STARTER_SITES_PATH . 'components/importer/assets/js/importer.js';
			$css_path = INSPIRO_STARTER_SITES_PATH . 'components/importer/assets/css/importer.css';
			$js_ver   = file_exists( $js_path ) ? filemtime( $js_path ) : INSPIRO_STARTER_SITES_VERSION;
			$css_ver  = file_exists( $css_path ) ? filemtime( $css_path ) : INSPIRO_STARTER_SITES_VERSION;

			wp_enqueue_script(
				'inspiro-starter-sites-importer-js',
				INSPIRO_STARTER_SITES_URL . 'components/importer/assets/js/importer.js',
				array( 'jquery' ),
				$js_ver
			);

			// Get theme data.
			$theme = wp_get_theme();

			// Endpoint that collects "Suggest a new demo" feedback (overridable).
			$feedback_endpoint = Helpers::apply_filters(
				'inspiro_starter_sites/feedback_endpoint',
				defined( 'INSPIRO_STARTER_SITES_FEEDBACK_ENDPOINT' ) ? INSPIRO_STARTER_SITES_FEEDBACK_ENDPOINT : ''
			);

			wp_localize_script( 'inspiro-starter-sites-importer-js', 'inspiro_starter_sites',
				array(
					'ajax_url'         => admin_url( 'admin-ajax.php' ),
					'ajax_nonce'       => wp_create_nonce( 'inspiro-starter-sites-ajax-verification' ),
					'import_files'     => $this->import_files,
					'wp_customize_on'  => Helpers::apply_filters( 'inspiro_starter_sites/enable_wp_customize_save_hooks', false ),
					'theme_screenshot' => $theme->get_screenshot(),
					'missing_plugins'  => $this->plugin_installer->get_missing_plugins(),
					'plugin_url'       => INSPIRO_STARTER_SITES_URL . 'components/importer/',
					'import_url'       => $this->get_plugin_settings_url( [ 'step' => 'import' ] ),
					'delete_confirm'   => __( 'Permanently delete the imported demo content (pages, posts, images, menus and widgets), including any changes you made to it? This cannot be undone.', 'inspiro-starter-sites' ),
					'feedback'         => array(
						'endpoint'   => $feedback_endpoint,
						'site'       => array(
							'domain'         => home_url(),
							'hostname'       => function_exists( 'gethostname' ) ? gethostname() : '',
							'plugin_version' => INSPIRO_STARTER_SITES_VERSION,
							'wp_version'     => get_bloginfo( 'version' ),
							'php_version'    => PHP_VERSION,
							'language'       => get_locale(),
							'admin_email'    => get_option( 'admin_email' ),
						),
						'categories' => array(
							'business'   => esc_html__( 'Business / Corporate', 'inspiro-starter-sites' ),
							'agency'     => esc_html__( 'Agency', 'inspiro-starter-sites' ),
							'portfolio'  => esc_html__( 'Portfolio', 'inspiro-starter-sites' ),
							'food'       => esc_html__( 'Food / Restaurant', 'inspiro-starter-sites' ),
							'ecommerce'  => esc_html__( 'eCommerce', 'inspiro-starter-sites' ),
							'personal'   => esc_html__( 'Personal', 'inspiro-starter-sites' ),
							'blog'       => esc_html__( 'Blog', 'inspiro-starter-sites' ),
							'video'      => esc_html__( 'Video', 'inspiro-starter-sites' ),
						),
						'texts'      => array(
							'title'            => esc_html__( 'Help us build better starter sites', 'inspiro-starter-sites' ),
							'intro'            => esc_html__( 'Answer a few quick questions to suggest a new demo. It takes less than a minute.', 'inspiro-starter-sites' ),
							'q_builder'        => esc_html__( 'Which page builder do you prefer?', 'inspiro-starter-sites' ),
							'builder_gutenberg'=> esc_html__( 'Gutenberg (Block Editor)', 'inspiro-starter-sites' ),
							'builder_elementor'=> esc_html__( 'Elementor', 'inspiro-starter-sites' ),
							'builder_other'    => esc_html__( 'Other', 'inspiro-starter-sites' ),
							'builder_other_ph' => esc_html__( 'Which one?', 'inspiro-starter-sites' ),
							'q_satisfaction'   => esc_html__( 'How satisfied are you with the available demos?', 'inspiro-starter-sites' ),
							'nps_low'          => esc_html__( 'Not satisfied', 'inspiro-starter-sites' ),
							'nps_high'         => esc_html__( 'Very satisfied', 'inspiro-starter-sites' ),
							'q_categories'     => esc_html__( 'What kind of demo would you like us to add?', 'inspiro-starter-sites' ),
							'categories_hint'  => esc_html__( 'Select all that apply.', 'inspiro-starter-sites' ),
							'category_other'   => esc_html__( 'Other', 'inspiro-starter-sites' ),
							'category_other_ph'=> esc_html__( 'Describe the demo you have in mind', 'inspiro-starter-sites' ),
							'q_notify'         => esc_html__( 'Want to be notified when new demos launch?', 'inspiro-starter-sites' ),
							'notify_ph'        => esc_html__( 'your@email.com', 'inspiro-starter-sites' ),
							'notify_hint'      => esc_html__( 'Optional — you can send your feedback without it. Add your email only if you want a heads-up about new starter sites.', 'inspiro-starter-sites' ),
							'open'             => esc_html__( 'Suggest a new demo', 'inspiro-starter-sites' ),
							'back'             => esc_html__( 'Back', 'inspiro-starter-sites' ),
							'next'             => esc_html__( 'Next', 'inspiro-starter-sites' ),
							'submit'           => __( 'Subscribe & Send', 'inspiro-starter-sites' ),
							'skip'             => esc_html__( 'Skip', 'inspiro-starter-sites' ),
							'thanks_title'     => esc_html__( 'Thank you!', 'inspiro-starter-sites' ),
							'thanks_text'      => esc_html__( 'Your feedback helps us decide which starter sites to build next.', 'inspiro-starter-sites' ),
							'close'            => esc_html__( 'Close', 'inspiro-starter-sites' ),
						),
					),
					'texts'            => array(
						'missing_preview_image'    => esc_html__( 'No preview image defined for this import.', 'inspiro-starter-sites' ),
						'dialog_title'             => esc_html__( 'Are you sure?', 'inspiro-starter-sites' ),
						'dialog_no'                => esc_html__( 'Cancel', 'inspiro-starter-sites' ),
						'dialog_yes'               => esc_html__( 'Yes, import!', 'inspiro-starter-sites' ),
						'selected_import_title'    => esc_html__( 'Selected demo import:', 'inspiro-starter-sites' ),
						'installing'               => esc_html__( 'Installing...', 'inspiro-starter-sites' ),
						'importing'                => esc_html__( 'Importing...', 'inspiro-starter-sites' ),
						'successful_import'        => esc_html__( 'Successfully Imported!', 'inspiro-starter-sites' ),
						'install_plugin'           => esc_html__( 'Install Plugin', 'inspiro-starter-sites' ),
						'installed'                => esc_html__( 'Installed', 'inspiro-starter-sites' ),
						'import_failed'            => esc_html__( 'Import Failed', 'inspiro-starter-sites' ),
						'import_failed_subtitle'   => esc_html__( 'Whoops, there was a problem importing your content.', 'inspiro-starter-sites' ),
						'plugin_install_failed'    => esc_html__( 'Looks like some of the plugins failed to install. Please try again. If this issue persists, please manually install the failing plugins and come back to this step to import the theme demo data.', 'inspiro-starter-sites' ),
						'content_filetype_warn'    => esc_html__( 'Invalid file type detected! Please select an XML file for the Content Import.', 'inspiro-starter-sites' ),
						'widgets_filetype_warn'    => esc_html__( 'Invalid file type detected! Please select a JSON or WIE file for the Widgets Import.', 'inspiro-starter-sites' ),
						'customizer_filetype_warn' => esc_html__( 'Invalid file type detected! Please select a DAT file for the Customizer Import.', 'inspiro-starter-sites' ),
						'redux_filetype_warn'      => esc_html__( 'Invalid file type detected! Please select a JSON file for the Redux Import.', 'inspiro-starter-sites' ),
					),
				)
			);

			wp_enqueue_style(
				'inspiro-starter-sites-importer-css',
				INSPIRO_STARTER_SITES_URL . 'components/importer/assets/css/importer.css',
				array(),
				$css_ver
			);
		}
	}

	/**
	 * Main AJAX callback function for:
	 * 1). prepare import files (uploaded or predefined via filters)
	 * 2). execute 'before content import' actions (before import WP action)
	 * 3). import content
	 * 4). execute 'after content import' actions (before widget import WP action, widget import, customizer import, after import WP action)
	 */
	public function import_demo_data_ajax_callback() {
		// Try to update PHP memory limit (so that it does not run out of it).
		ini_set( 'memory_limit', Helpers::apply_filters( 'inspiro_starter_sites/import_memory_limit', '350M' ) );

		// Verify if the AJAX call is valid (checks nonce and current_user_can).
		Helpers::verify_ajax_call();

		// Is this a new AJAX call to continue the previous import?
		$use_existing_importer_data = $this->use_existing_importer_data();

		if ( ! $use_existing_importer_data ) {
			// Create a date and time string to use for demo and log file names.
			Helpers::set_demo_import_start_time();

			// Define log file path.
			$this->log_file_path = Helpers::get_log_path();

			// Delete default pages and posts
			Helpers::delete_default_posts();

			// The selected demo, by its import_id (or its index, for old links); the first demo when none is given.
			$selected             = isset( $_POST['selected'] ) ? sanitize_text_field( wp_unslash( $_POST['selected'] ) ) : '';
			$this->selected_index = '' === $selected ? 0 : Helpers::get_import_index( $this->import_files, $selected );
			check_ajax_referer( 'inspiro-starter-sites-ajax-verification', 'security' );

			if ( null !== $this->selected_index && ! empty( $this->import_files[ $this->selected_index ] ) ) { // Use predefined import files from wp filter: inspiro_starter_sites/import_files.

				// Download the import files (content, widgets and customizer files).
				$this->selected_import_files = Helpers::download_import_files( $this->import_files[ $this->selected_index ] );

				// Check Errors.
				if ( is_wp_error( $this->selected_import_files ) ) {
					// Write error to log file and send an AJAX response with the error.
					Helpers::log_error_and_send_ajax_response(
						$this->selected_import_files->get_error_message(),
						$this->log_file_path,
						esc_html__( 'Downloaded files', 'inspiro-starter-sites' )
					);
				}

				// Add this message to log file.
				$log_added = Helpers::append_to_file(
					sprintf( /* translators: %s - the name of the selected import. */
						__( 'The import files for: %s were successfully downloaded!', 'inspiro-starter-sites' ),
						$this->import_files[ $this->selected_index ]['import_file_name']
					) . Helpers::import_file_info( $this->selected_import_files ),
					$this->log_file_path,
					esc_html__( 'Downloaded files' , 'inspiro-starter-sites' )
				);
			}
			else {
				// Send JSON Error response to the AJAX call.
				wp_send_json( esc_html__( 'No import files specified!', 'inspiro-starter-sites' ) );
			}
		}

		// Save the initial import data as a transient, so other import parts (in new AJAX calls) can use that data.
		Helpers::set_inspiro_starter_sites_import_data_transient( $this->get_current_importer_data() );

		if ( ! $this->before_import_executed ) {
			$this->before_import_executed = true;

			/**
			 * 2). Execute the actions hooked to the 'inspiro_starter_sites/before_content_import_execution' action:
			 *
			 * Default actions:
			 * 1 - Before content import WP action (with priority 10).
			 */
			Helpers::do_action( 'inspiro_starter_sites/before_content_import_execution', $this->selected_import_files, $this->import_files, $this->selected_index );
		}

		/**
		 * 3). Import content (if the content XML file is set for this import).
		 * Returns any errors greater then the "warning" logger level, that will be displayed on front page.
		 */
		if ( ! empty( $this->selected_import_files['content'] ) ) {
			$this->append_to_frontend_error_messages( $this->importer->import_content( $this->selected_import_files['content'] ) );
		}

		/**
		 * 4). Execute the actions hooked to the 'inspiro_starter_sites/after_content_import_execution' action:
		 *
		 * Default actions:
		 * 1 - Before widgets import setup (with priority 10).
		 * 2 - Import widgets (with priority 20).
		 * 3 - Import Redux data (with priority 30).
		 * 4 - Import WPForms data (with priority 40).
		 */
		Helpers::do_action( 'inspiro_starter_sites/after_content_import_execution', $this->selected_import_files, $this->import_files, $this->selected_index );

		// Save the import data as a transient, so other import parts (in new AJAX calls) can use that data.
		Helpers::set_inspiro_starter_sites_import_data_transient( $this->get_current_importer_data() );

		//Update option with the imported demo ID.
		update_option( 'inspiro_starter_sites_imported_demo_id', $this->import_files[ $this->selected_index ]['import_id'] );

		// Request the customizer import AJAX call.
		if ( ! empty( $this->selected_import_files['customizer'] ) ) {
			wp_send_json( array( 'status' => 'customizerAJAX' ) );
		}

		// Request the after all import AJAX call.
		if ( false !== Helpers::has_action( 'inspiro_starter_sites/after_all_import_execution' ) ) {
			wp_send_json( array( 'status' => 'afterAllImportAJAX' ) );
		}

		// Update terms count.
		$this->update_terms_count();

		// Send a JSON response with final report.
		$this->final_response();
	}

	/**
	 * AJAX callback for importing the customizer data.
	 * This request has the wp_customize set to 'on', so that the customizer hooks can be called
	 * (they can only be called with the $wp_customize instance). But if the $wp_customize is defined,
	 * then the widgets do not import correctly, that's why the customizer import has its own AJAX call.
	 */
	public function import_customizer_data_ajax_callback() {
		// Verify if the AJAX call is valid (checks nonce and current_user_can).
		Helpers::verify_ajax_call();

		// Get existing import data.
		if ( $this->use_existing_importer_data() ) {
			/**
			 * Execute the customizer import actions.
			 *
			 * Default actions:
			 * 1 - Customizer import (with priority 10).
			 */
			Helpers::do_action( 'inspiro_starter_sites/customizer_import_execution', $this->selected_import_files );
		}

		// Request the after all import AJAX call.
		if ( false !== Helpers::has_action( 'inspiro_starter_sites/after_all_import_execution' ) ) {
			wp_send_json( array( 'status' => 'afterAllImportAJAX' ) );
		}

		// Send a JSON response with final report.
		$this->final_response();
	}


	/**
	 * AJAX callback for the after all import action.
	 */
	public function after_all_import_data_ajax_callback() {
		// Verify if the AJAX call is valid (checks nonce and current_user_can).
		Helpers::verify_ajax_call();

		// Get existing import data.
		if ( $this->use_existing_importer_data() ) {
			/**
			 * Execute the after all import actions.
			 *
			 * Default actions:
			 * 1 - after_import action (with priority 10).
			 */
			Helpers::do_action( 'inspiro_starter_sites/after_all_import_execution', $this->selected_import_files, $this->import_files, $this->selected_index );
		}

		// Update terms count.
		$this->update_terms_count();

		// Send a JSON response with final report.
		$this->final_response();
	}


	/**
	 * Send a JSON response with final report.
	 */
	private function final_response() {
		// Delete importer data transient for current import.
		delete_transient( 'inspiro_starter_sites_importer_data' );
		delete_transient( 'inspiro_starter_sites_importer_data_failed_attachment_imports' );
		delete_transient( 'inspiro_starter_sites_import_menu_mapping' );
		delete_transient( 'inspiro_starter_sites_import_menu_item_map' );
		delete_transient( 'inspiro_starter_sites_import_attachment_map' );
		delete_transient( 'inspiro_starter_sites_import_posts_with_nav_block' );

		// Display final messages (success or warning messages).
		$response['title'] = esc_html__( 'Demo Content Successfully Imported', 'inspiro-starter-sites' );
		$response['subtitle'] = '<p>' . esc_html__( 'Congratulations! Your demo has been imported successfully. You can now either customize your website or view it live.', 'inspiro-starter-sites' ) . '</p>';
		$response['message'] = '<img class="inspiro-starter-sites-imported-content-imported inspiro-starter-sites-imported-content-imported--success" src="' . esc_url( INSPIRO_STARTER_SITES_URL . 'components/importer/assets/images/success.svg' ) . '" alt="' . esc_attr__( 'Successful Import', 'inspiro-starter-sites' ) . '">';

		if ( ! empty( $this->frontend_error_messages ) ) {
			$response['subtitle'] = '<p>' . esc_html__( 'Your import completed, but some things may not have imported properly.', 'inspiro-starter-sites' ) . '</p>';
			
			/* translators: %s - link to the log file. */
			$response['subtitle'] .= sprintf( '<p><a href="%s" target="_blank">%s</a> %s</p>',
				Helpers::get_log_url( $this->log_file_path ),
				wp_kses_post( __( 'View error log', 'inspiro-starter-sites' ) ),
				wp_kses_post( __( 'for more information.', 'inspiro-starter-sites' ) ),
			);

			$response['message'] = '<div class="notice notice-warning"><p>' . $this->frontend_error_messages_display() . '</p></div>';
		}

		wp_send_json( $response );
	}


	/**
	 * Get content importer data, so we can continue the import with this new AJAX request.
	 *
	 * @return boolean
	 */
	private function use_existing_importer_data() {
		if ( $data = get_transient( 'inspiro_starter_sites_importer_data' ) ) {
			$this->frontend_error_messages = empty( $data['frontend_error_messages'] ) ? array() : $data['frontend_error_messages'];
			$this->log_file_path           = empty( $data['log_file_path'] ) ? '' : $data['log_file_path'];
			$this->selected_index          = empty( $data['selected_index'] ) ? 0 : $data['selected_index'];
			$this->selected_import_files   = empty( $data['selected_import_files'] ) ? array() : $data['selected_import_files'];
			$this->import_files            = empty( $data['import_files'] ) ? array() : $data['import_files'];
			$this->before_import_executed  = empty( $data['before_import_executed'] ) ? false : $data['before_import_executed'];
			$this->imported_terms          = empty( $data['imported_terms'] ) ? [] : $data['imported_terms'];
			$this->importer->set_importer_data( $data );

			return true;
		}
		return false;
	}


	/**
	 * Get the current state of selected data.
	 *
	 * @return array
	 */
	public function get_current_importer_data() {
		return array(
			'frontend_error_messages' => $this->frontend_error_messages,
			'log_file_path'           => $this->log_file_path,
			'selected_index'          => $this->selected_index,
			'selected_import_files'   => $this->selected_import_files,
			'import_files'            => $this->import_files,
			'before_import_executed'  => $this->before_import_executed,
			'imported_terms'          => $this->imported_terms,
		);
	}


	/**
	 * Getter function to retrieve the private log_file_path value.
	 *
	 * @return string The log_file_path value.
	 */
	public function get_log_file_path() {
		return $this->log_file_path;
	}


	/**
	 * Setter function to append additional value to the private frontend_error_messages value.
	 *
	 * @param string $additional_value The additional value that will be appended to the existing frontend_error_messages.
	 */
	public function append_to_frontend_error_messages( $text ) {
		$lines = array();

		if ( ! empty( $text ) ) {
			$text = str_replace( '<br>', PHP_EOL, $text );
			$lines = explode( PHP_EOL, $text );
		}

		foreach ( $lines as $line ) {
			if ( ! empty( $line ) && ! in_array( $line , $this->frontend_error_messages ) ) {
				$this->frontend_error_messages[] = $line;
			}
		}
	}


	/**
	 * Display the frontend error messages.
	 *
	 * @return string Text with HTML markup.
	 */
	public function frontend_error_messages_display() {
		$output = '';

		if ( ! empty( $this->frontend_error_messages ) ) {
			foreach ( $this->frontend_error_messages as $line ) {
				$output .= esc_html( $line );
				$output .= '<br>';
			}
		}

		return $output;
	}


	/**
	 * Get data from filters, after the theme has loaded and instantiate the importer.
	 */
	public function setup_plugin_with_filter_data() {
		if ( ! ( is_admin() || ( defined( 'WP_CLI' ) && WP_CLI ) ) ) {
			return;
		}

		// Get info of import data files and filter it.
		$this->import_files = Helpers::validate_import_file_info( Helpers::apply_filters( 'inspiro_starter_sites/import_files', array() ) );

		/**
		 * Register all default actions (before content import, widget, customizer import and other actions)
		 * to the 'before_content_import_execution' and the 'inspiro_starter_sites/after_content_import_execution' action hook.
		 */
		$import_actions = new ImportActions();
		$import_actions->register_hooks();

		// Importer options array.
		$importer_options = Helpers::apply_filters( 'inspiro_starter_sites/importer_options', array(
			'fetch_attachments' => true,
		) );

		// Logger options for the logger used in the importer.
		$logger_options = Helpers::apply_filters( 'inspiro_starter_sites/logger_options', array(
			'logger_min_level' => 'warning',
		) );

		// Configure logger instance and set it to the importer.
		$logger            = new Logger();
		$logger->min_level = $logger_options['logger_min_level'];

		// Create importer instance with proper parameters.
		$this->importer = new Importer( $importer_options, $logger );

		// Prepare registered themes and register AJAX callbacks.
		$this->theme_installer = new InspiroThemeInstaller();
		$this->theme_installer->init();

		// Prepare registered plugins and register AJAX callbacks.
		$this->plugin_installer = new PluginInstaller();
		$this->plugin_installer->init();

	}

	/**
	 * Getter for $plugin_page_setup.
	 *
	 * @return array
	 */
	public function get_plugin_page_setup() {
		return $this->plugin_page_setup;
	}

	/**
	 * Output the begining of the container div for all notices, but only on inspiro_starter_sites pages.
	 */
	public function start_notice_output_capturing() {
		$screen = get_current_screen();

		if ( false === strpos( $screen->base, $this->plugin_page_setup['menu_slug'] ) ) {
			return;
		}

		echo '<div class="inspiro-starter-sites-notices-wrapper js-inspiro-starter-sites-notice-wrapper">';
	}

	/**
	 * Output the ending of the container div for all notices, but only on inspiro_starter_sites pages.
	 */
	public function finish_notice_output_capturing() {
		if ( is_network_admin() ) {
			return;
		}

		$screen = get_current_screen();

		if ( false === strpos( $screen->base, $this->plugin_page_setup['menu_slug'] ) ) {
			return;
		}

		echo '</div><!-- /.inspiro-starter-sites-notices-wrapper -->';
	}

	/**
	 * Get the URL of the plugin settings page.
	 *
	 * @return string
	 */
	public function get_plugin_settings_url( $query_parameters = [] ) {
		if ( empty( $this->plugin_page_setup ) ) {
			$this->plugin_page_setup = Helpers::get_plugin_page_setup_data();
		}

		$parameters = array_merge(
			array( 'page' => $this->plugin_page_setup['menu_slug'] ),
			$query_parameters
		);

		$url = menu_page_url( $this->plugin_page_setup['parent_slug'], false );

		if ( empty( $url ) ) {
			$url = self_admin_url( $this->plugin_page_setup['parent_slug'] );
		}

		return add_query_arg( $parameters, $url );
	}

	/**
	 * Add imported terms.
	 *
	 * Mainly it's needed for saving all imported terms and trigger terms count updates.
	 * WP core term defer counting is not working, since import split to chunks and we are losing `$_deffered` array
	 * items between ajax calls.
	 */
	public function add_imported_terms( $object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids ){

		if ( ! isset( $this->imported_terms[ $taxonomy ] ) ) {
			$this->imported_terms[ $taxonomy ] = array();
		}

		$this->imported_terms[ $taxonomy ] = array_unique( array_merge( $this->imported_terms[ $taxonomy ], $tt_ids ) );
	}

	/**
	 * Returns an empty array if current attachment to be imported is in the failed imports list.
	 *
	 * This will skip the current attachment import.
	 *
	 * @since 3.2.0
	 *
	 * @param array $data Post data to be imported.
	 *
	 * @return array
	 */
	public function skip_failed_attachment_import( $data ) {
		// Check if failed import.
		if (
			! empty( $data ) &&
			! empty( $data['post_type'] ) &&
			$data['post_type'] === 'attachment' &&
			! empty( $data['attachment_url'] )
		) {
			// Get the previously failed imports.
			$failed_media_imports = Helpers::get_failed_attachment_imports();

			if ( ! empty( $failed_media_imports ) && in_array( $data['attachment_url'], $failed_media_imports, true ) ) {
				// If the current attachment URL is in the failed imports, then skip it.
				return [];
			}
		}

		return $data;
	}

	/**
	 * Save the failed attachment import.
	 *
	 * @since 3.2.0
	 *
	 * @param WP_Error $post_id Error object.
	 * @param array    $data Raw data imported for the post.
	 * @param array    $meta Raw meta data, already processed.
	 * @param array    $comments Raw comment data, already processed.
	 * @param array    $terms Raw term data, already processed.
	 */
	public function handle_failed_attachment_import( $post_id, $data, $meta, $comments, $terms ) {

		if ( empty( $data ) || empty( $data['post_type'] ) || $data['post_type'] !== 'attachment' ) {
			return;
		}

		Helpers::set_failed_attachment_import( $data['attachment_url'] );
	}

	/**
	 * Track Imported Post
	 *
	 * @param  int   $post_id Post ID.
	 * @param array $data Raw data imported for the post.
	 * @return void
	 */
	public function track_post( $post_id = 0, $data = array() ) {

		update_post_meta( $post_id, '_inspiro_starter_sites_importer_imported_post', true );
		update_post_meta( $post_id, '_inspiro_starter_sites_importer_enable_for_batch', true );

		// The WXR importer never maps a menu item's parent (_menu_item_menu_item_parent) to the new IDs,
		// so nested menus come out wrong. Keep original ID => new ID for menu items; the parents are
		// repaired after the import (Inspiro_Starter_Sites_Importer_Setup::fix_menu_item_parents()).
		if ( isset( $data['post_type'], $data['post_id'] ) && 'nav_menu_item' === $data['post_type'] ) {
			$menu_items                              = (array) get_transient( 'inspiro_starter_sites_import_menu_item_map' );
			$menu_items[ (int) $data['post_id'] ] = (int) $post_id;
			set_transient( 'inspiro_starter_sites_import_menu_item_map', array_filter( $menu_items ), HOUR_IN_SECONDS );
		}

		// Set the full width template for the pages.
		if ( isset( $data['post_type'] ) && 'page' === $data['post_type'] ) {
			$is_elementor_page = get_post_meta( $post_id, '_elementor_version', true );
			if ( $is_elementor_page ) {
				// Pass all post meta to use later for our needs.
				$this->elementor_pages[] = $post_id;

				update_option( 'inspiro_starter_sites_importer_elementor_pages', $this->elementor_pages, 'no' );
			}
		} elseif ( isset( $data['post_type'] ) && 'attachment' === $data['post_type'] ) {
			// Elementor stores the demo's attachment IDs in _elementor_data and renders images by ID, so on a
			// new site they point at other attachments (or none). Keep original ID => new ID; the media are
			// relinked after the import (Inspiro_Starter_Sites_Importer_Setup::fix_elementor_media()).
			if ( isset( $data['post_id'] ) ) {
				$attachments                          = (array) get_transient( 'inspiro_starter_sites_import_attachment_map' );
				$attachments[ (int) $data['post_id'] ] = (int) $post_id;
				set_transient( 'inspiro_starter_sites_import_attachment_map', array_filter( $attachments ), HOUR_IN_SECONDS );
			}
			$remote_url          = isset( $data['guid'] ) ? $data['guid'] : '';
			$attachment_hash_url = self::get_hash_image( $remote_url );
			if ( ! empty( $attachment_hash_url ) ) {
				update_post_meta( $post_id, '_inspiro_starter_sites_importer_image_hash', $attachment_hash_url );
			}
		}
	}

	/**
	 * Track Imported Term
	 *
	 * @param  int $term_id Term ID.
	 * @return void
	 */
	public function track_term( $term_id ) {
		$term = get_term( $term_id );
		update_term_meta( $term_id, '_inspiro_starter_sites_importer_imported_term', true );
	}

	/**
	 * Get Hash Image.
	 *
	 * @since 2.0.0
	 * @param  string $attachment_url Attachment URL.
	 * @return string                 Hash string.
	 */
	public static function get_hash_image( $attachment_url ) {
		return sha1( $attachment_url );
	}

	/**
	 * Get the list of imported posts, WP Forms and terms.
	 *
	 * @return array
	 */
	public function get_reset_data() {
		$post_ids = get_posts( array(
			'meta_key'   => '_inspiro_starter_sites_importer_imported_post',
			'fields'     => 'ids',
			'post_type'  => 'any',
			'post_status'=> 'any',
			'numberposts'=> -1,
		) );
	
		$form_ids = get_posts( array(
			'meta_key'   => '_inspiro_starter_sites_importer_imported_wp_forms',
			'fields'     => 'ids',
			'post_type'  => 'any',
			'post_status'=> 'any',
			'numberposts'=> -1,
		) );
	
		$term_ids = get_terms( array(
			'meta_query' => array(
				array(
					'key'     => '_inspiro_starter_sites_importer_imported_term',
					'compare' => 'EXISTS',
				),
			),
			'fields'     => 'ids',
			'hide_empty' => false,
		) );
	
		$data = array(
			'reset_posts'    => $post_ids,
			'reset_wp_forms' => $form_ids,
			'reset_terms'    => $term_ids,
		);
	
		return $data;
	}


	public function delete_imported_demo_ajax_callback() {

		// Verify if the AJAX call is valid (checks nonce and current_user_can).
		Helpers::verify_ajax_call();

		$this->delete_imported_demo();

		// Send a JSON response with success message.
		wp_send_json_success(
			esc_html__( 'Demo data has been deleted successfully.', 'inspiro-starter-sites' )
		);
	}

	/**
	 * Delete everything a previous demo import created: tracked posts, forms
	 * and terms, imported widgets, customizer leftovers and the demo marker.
	 * Reusable outside AJAX (e.g. the AI generator replacing a classic demo).
	 *
	 * @return void
	 */
	public function delete_imported_demo() {

		// Get the demo ID to delete.
		$reset_data = $this->get_reset_data();
		if( ! empty( $reset_data ) ) {
			$post_ids = $reset_data['reset_posts'];
			$form_ids = $reset_data['reset_wp_forms'];
			$term_ids = $reset_data['reset_terms'];

			// Delete imported posts.
			if ( ! empty( $post_ids ) ) {
				foreach ( $post_ids as $post_id ) {
					$this->delete_imported_posts( $post_id );
				}
			}

			// Delete imported WP forms.
			if ( ! empty( $form_ids ) ) {
				foreach ( $form_ids as $form_id ) {
					$this->delete_imported_wp_forms( $form_id );
				}
			}

			// Delete imported terms.
			if ( ! empty( $term_ids ) ) {
				foreach ( $term_ids as $term_id ) {
					$this->delete_imported_terms( $term_id );
				}
			}
		}

		// Remove the widgets this plugin imported, so they don't pile up
		// across demos or linger after deletion.
		$this->reset_widgets_data();

		// Reset customizer settings so leftovers from the deleted demo
		// (color scheme, fonts, nav menu locations, etc.) don't persist.
		$this->reset_customizer_data();

		// Delete the demo ID option.
		delete_option( 'inspiro_starter_sites_imported_demo_id' );
	}

	/**
	 * Local backup store for "Suggest a new demo" feedback.
	 *
	 * The primary collection is a client-side POST to the remote endpoint; this
	 * keeps a rolling copy of the last 100 submissions on-site as a fallback and
	 * for debugging. Stored in the inspiro_starter_sites_demo_feedback option.
	 */
	public function demo_feedback_ajax_callback() {

		// Verify if the AJAX call is valid (checks nonce and current_user_can).
		Helpers::verify_ajax_call();

		$payload_raw = isset( $_POST['payload'] ) ? wp_unslash( $_POST['payload'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitized — decoded + sanitized below.
		$payload     = json_decode( is_string( $payload_raw ) ? $payload_raw : '', true );

		if ( ! is_array( $payload ) ) {
			wp_send_json_error( esc_html__( 'Invalid feedback payload.', 'inspiro-starter-sites' ) );
		}

		// Sanitize recursively — keys and scalar values.
		$sanitize = function ( $value ) use ( &$sanitize ) {
			if ( is_array( $value ) ) {
				$clean = array();
				foreach ( $value as $k => $v ) {
					$clean[ sanitize_text_field( (string) $k ) ] = $sanitize( $v );
				}
				return $clean;
			}
			if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
				return $value;
			}
			return sanitize_textarea_field( (string) $value );
		};
		$clean = $sanitize( $payload );

		$clean['received_at'] = current_time( 'mysql' );

		$stored = get_option( 'inspiro_starter_sites_demo_feedback', array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		$stored[] = $clean;

		// Keep only the most recent 100 entries.
		if ( count( $stored ) > 100 ) {
			$stored = array_slice( $stored, -100 );
		}

		update_option( 'inspiro_starter_sites_demo_feedback', $stored, false );

		wp_send_json_success( esc_html__( 'Feedback received.', 'inspiro-starter-sites' ) );
	}

	/**
	 * Record a widget instance imported by the WidgetImporter so it can be
	 * removed later when the demo is deleted.
	 *
	 * @param array $data Data passed by inspiro_starter_sites/widget_importer_after_single_widget_import.
	 * @return void
	 */
	public function track_imported_widget( $data ) {
		if ( empty( $data['widget_id'] ) ) {
			return;
		}

		$imported = get_option( 'inspiro_starter_sites_imported_widgets', array() );
		if ( ! is_array( $imported ) ) {
			$imported = array();
		}

		$imported[] = $data['widget_id'];

		update_option( 'inspiro_starter_sites_imported_widgets', array_values( array_unique( $imported ) ), 'no' );
	}

	/**
	 * Remove the widget instances this plugin imported.
	 *
	 * Deletes only the widgets tracked during import (so user-created widgets
	 * are untouched), removing them from every sidebar and deleting their
	 * stored instance settings, then clears the tracking option.
	 *
	 * @return void
	 */
	public function reset_widgets_data() {
		$imported = get_option( 'inspiro_starter_sites_imported_widgets', array() );

		if ( empty( $imported ) || ! is_array( $imported ) ) {
			delete_option( 'inspiro_starter_sites_imported_widgets' );
			return;
		}

		$sidebars_widgets = get_option( 'sidebars_widgets', array() );
		if ( ! is_array( $sidebars_widgets ) ) {
			$sidebars_widgets = array();
		}

		foreach ( $imported as $widget_id ) {
			// Split e.g. "text-5" into id_base ("text") and instance number (5).
			$id_base = preg_replace( '/-[0-9]+$/', '', $widget_id );
			$number  = (int) preg_replace( '/^.*-([0-9]+)$/', '$1', $widget_id );

			// Remove the instance from every sidebar (and the inactive list).
			foreach ( $sidebars_widgets as $sidebar_id => $widgets ) {
				if ( is_array( $widgets ) ) {
					$sidebars_widgets[ $sidebar_id ] = array_values( array_diff( $widgets, array( $widget_id ) ) );
				}
			}

			// Delete the stored settings for this instance.
			$instances = get_option( 'widget_' . $id_base );
			if ( is_array( $instances ) && isset( $instances[ $number ] ) ) {
				unset( $instances[ $number ] );
				update_option( 'widget_' . $id_base, $instances );
			}
		}

		update_option( 'sidebars_widgets', $sidebars_widgets );
		delete_option( 'inspiro_starter_sites_imported_widgets' );

		do_action( 'inspiro_starter_sites/after_reset_widgets_data' );
	}

	/**
	 * Reset the theme to its defaults after a demo is deleted.
	 *
	 * Removes all customizer theme mods, custom CSS, and the front-page /
	 * demo-layout options set during import — otherwise settings from the
	 * deleted demo (color scheme, fonts, nav menu locations, etc.) linger
	 * and bleed into the next demo that doesn't explicitly override them.
	 *
	 * @return void
	 */
	public function reset_customizer_data() {
		// Theme mods that should survive the reset. Demos never set these, so
		// the current value is the user's own setting — wiping it would let it
		// fall back to a config default that doesn't match the shipped state
		// (e.g. `hero_enable` defaults to true in config but ships unchecked).
		$preserve_keys = apply_filters( 'inspiro_starter_sites/preserve_theme_mods', array( 'hero_enable' ) );

		$preserved = array();
		foreach ( $preserve_keys as $key ) {
			$value = get_theme_mod( $key, null );
			if ( null !== $value ) {
				$preserved[ $key ] = $value;
			}
		}

		// Reset all WordPress theme modifications to defaults.
		remove_theme_mods();

		// Restore the preserved mods.
		foreach ( $preserved as $key => $value ) {
			set_theme_mod( $key, $value );
		}

		// Clear any custom CSS saved through the Customizer.
		if ( function_exists( 'wp_update_custom_css_post' ) ) {
			wp_update_custom_css_post( '' );
		}

		// Undo the static front page / blog page assignment made on import.
		update_option( 'show_on_front', 'posts' );
		delete_option( 'page_on_front' );
		delete_option( 'page_for_posts' );

		// Remove the demo layout body-class flag set in after_import_setup().
		delete_option( 'inspiro_demo_layout' );

		do_action( 'inspiro_starter_sites/after_reset_customizer_data' );
	}

	/**
	 * Delete imported posts
	 *
	 * @since 2.0.0
	 * @since 1.4.0 The `$post_id` was added.
	 *
	 * @param  integer $post_id Post ID.
	 * @return void
	 */
	public function delete_imported_posts( $post_id = 0 ) {

		if ( $post_id ) {
			$post_type = get_post_type( $post_id );
			if( 'elementor_library' === $post_type ) {
				return;
			}
			do_action( 'inspiro_starter_sites_importer_before_delete_imported_posts', $post_id, $post_type );
			wp_delete_post( $post_id, true );
		}

	}

	/**
	 * Delete imported WP forms
	 *
	 * @since 2.0.0
	 * @since 1.4.0 The `$post_id` was added.
	 *
	 * @param  integer $post_id Post ID.
	 * @return void
	 */
	public function delete_imported_wp_forms( $post_id = 0 ) {

		if ( $post_id ) {
			do_action( 'inspiro_starter_sites_importer_before_delete_imported_wp_forms', $post_id );
			wp_delete_post( $post_id, true );
		}

	}

	/**
	 * Delete imported terms
	 *
	 * @since 2.0.0
	 * @since 1.4.0 The `$post_id` was added.
	 *
	 * @param  integer $term_id Term ID.
	 * @return void
	 */
	public function delete_imported_terms( $term_id = 0 ) {

		if ( $term_id ) {
			$term = get_term( $term_id );
			if ( ! is_wp_error( $term ) && is_object( $term ) ) {
				do_action( 'inspiro_starter_sites_importer_before_delete_imported_terms', $term_id, $term );

				// Delete term.
				wp_delete_term( $term_id, $term->taxonomy );
			}
		}
	}


	/**
	 * Save the information needed to process the navigation block.
	 *
	 * @since 3.2.0
	 *
	 * @param int   $post_id     The new post ID.
	 * @param int   $original_id The original post ID.
	 * @param array $postdata    The post data used to insert the post.
	 * @param array $data        Post data from the WXR file.
	 */
	public function save_wp_navigation_import_mapping( $post_id, $original_id, $postdata, $data ) {

		if ( empty( $postdata['post_content'] ) ) {
			return;
		}

		if ( $postdata['post_type'] !== 'wp_navigation' ) {

			/*
			 * Save the post ID that has navigation block in transient.
			 */
			if ( strpos( $postdata['post_content'], '<!-- wp:navigation' ) !== false ) {
				// Keep track of POST ID that has navigation block.
				$inspiro_starter_sites_post_nav_block = get_transient( 'inspiro_starter_sites_import_posts_with_nav_block' );

				if ( empty( $inspiro_starter_sites_post_nav_block ) ) {
					$inspiro_starter_sites_post_nav_block = [];
				}

				$inspiro_starter_sites_post_nav_block[] = $post_id;

				set_transient( 'inspiro_starter_sites_import_posts_with_nav_block', $inspiro_starter_sites_post_nav_block, HOUR_IN_SECONDS );
			}
		} else {

			/*
			 * Save the `wp_navigation` post type mapping of the original menu ID and the new menu ID
			 * in transient.
			 */
			$inspiro_starter_sites_menu_mapping = get_transient( 'inspiro_starter_sites_import_menu_mapping' );

			if ( empty( $inspiro_starter_sites_menu_mapping ) ) {
				$inspiro_starter_sites_menu_mapping = [];
			}

			// Let's save the mapping of the original menu ID and the new menu ID.
			$inspiro_starter_sites_menu_mapping[] = [
				'original_menu_id' => $original_id,
				'new_menu_id'      => $post_id,
			];

			set_transient( 'inspiro_starter_sites_import_menu_mapping', $inspiro_starter_sites_menu_mapping, HOUR_IN_SECONDS );
		}
	}

	/**
	 * Fix issue with WP Navigation block.
	 *
	 * We did this by looping through all the imported posts with the WP Navigation block
	 * and replacing the original menu ID with the new menu ID.
	 *
	 * @since 3.2.0
	 */
	public function fix_imported_wp_navigation() {

		// Get the `wp_navigation` import mapping.
		$nav_import_mapping = get_transient( 'inspiro_starter_sites_import_menu_mapping' );

		// Get the post IDs that needs to be updated.
		$posts_nav_block = get_transient( 'inspiro_starter_sites_import_posts_with_nav_block' );

		if ( empty( $nav_import_mapping ) || empty( $posts_nav_block ) ) {
			return;
		}

		$replace_pairs = [];

		foreach ( $nav_import_mapping as $mapping ) {
			$replace_pairs[ '<!-- wp:navigation {"ref":' . $mapping['original_menu_id'] . '} /-->' ] = '<!-- wp:navigation {"ref":' . $mapping['new_menu_id'] . '} /-->';
		}

		// Loop through each the posts that needs to be updated.
		foreach ( $posts_nav_block as $post_id ) {
			$post_nav_block = get_post( $post_id );

			if ( empty( $post_nav_block ) || empty( $post_nav_block->post_content ) ) {
				return;
			}

			wp_update_post(
				[
					'ID'           => $post_id,
					'post_content' => strtr( $post_nav_block->post_content, $replace_pairs ),
				]
			);
		}
	}

	/**
	 * Update imported terms count.
	 */
	private function update_terms_count() {

		foreach ( $this->imported_terms as $tax => $terms ) {
			wp_update_term_count_now( $terms, $tax );
		}
	}

	/**
	 * Get the import buttons HTML for the successful import page.
	 *
	 * @since 3.2.0
	 *
	 * @return string
	 */
	public function get_import_successful_buttons_html() {

		/**
		 * Filter the buttons that are displayed on the successful import page.
		 *
		 * @since 3.2.0
		 *
		 * @param array $buttons {
		 *     Array of buttons.
		 *
		 *     @type string $label  Button label.
		 *     @type string $class  Button class.
		 *     @type string $href   Button URL.
		 *     @type string $target Button target. Can be `_blank`, `_parent`, `_top`. Default is `_self`.
		 * }
		 */
		$buttons = Helpers::apply_filters(
			'inspiro_starter_sites/import_successful_buttons',
			[
				[
					'label'  => __( 'Customize Theme' , 'inspiro-starter-sites' ),
					'class'  => 'button button-secondary button-hero',
					'href'   => admin_url( 'customize.php' ),
					'target' => '_blank',
				],
				[
					'label'  => __( 'View Site →' , 'inspiro-starter-sites' ),
					'class'  => 'button button-primary button-hero',
					'href'   => get_home_url(),
					'target' => '_blank',
				],
			]
		);

		if ( empty( $buttons ) || ! is_array( $buttons ) ) {
			return '';
		}

		ob_start();

		foreach ( $buttons as $button ) {

			if ( empty( $button['href'] ) || empty( $button['label'] ) ) {
				continue;
			}

			$target = '_self';
			if (
				! empty( $button['target'] ) &&
				in_array( strtolower( $button['target'] ), [ '_blank', '_parent', '_top' ], true )
			) {
				$target = $button['target'];
			}

			$class = 'button button-primary button-hero';
			if ( ! empty( $button['class'] ) ) {
				$class = $button['class'];
			}

			printf(
				'<a href="%1$s" class="%2$s" target="%3$s">%4$s</a>',
				esc_url( $button['href'] ),
				esc_attr( $class ),
				esc_attr( $target ),
				esc_html( $button['label'] )
			);
		}

		$buttons_html = ob_get_clean();

		return empty( $buttons_html ) ? '' : $buttons_html;
	}
}
