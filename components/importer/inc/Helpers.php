<?php
/**
 * Static functions used in the Inspiro\Starter_Sites Importer.
 *
 * @package Inspiro\Starter_Sites
 */

namespace Inspiro\Starter_Sites;

/**
 * Class with static helper functions.
 */
class Helpers {
	/**
	 * Holds the date and time string for demo import and log file.
	 *
	 * @var string
	 */
	public static $demo_import_start_time = '';

	/**
	 * Filter through the array of import files and get rid of those who do not comply.
	 *
	 * @param  array $import_files list of arrays with import file details.
	 * @return array list of filtered arrays.
	 */
	public static function validate_import_file_info( $import_files ) {
		$filtered_import_file_info = array();

		foreach ( $import_files as $import_file ) {
			if ( self::is_import_file_info_format_correct( $import_file ) ) {
				$filtered_import_file_info[] = $import_file;
			}
		}

		return $filtered_import_file_info;
	}


	/**
	 * Helper function: a simple check for valid import file format.
	 *
	 * @param  array $import_file_info array with import file details.
	 * @return boolean
	 */
	private static function is_import_file_info_format_correct( $import_file_info ) {
		if ( empty( $import_file_info['import_file_name'] ) ) {
			return false;
		}

		return true;
	}


	/**
	 * Download import files. Content .xml and widgets .wie|.json files.
	 *
	 * @since 3.3.0 Add WPForms support.
	 *
	 * @param  array  $import_file_info array with import file details.
	 *
	 * @return array|WP_Error array of paths to the downloaded files or WP_Error object with error message.
	 */
	public static function download_import_files( $import_file_info ) {
		$downloaded_files = array(
			'content'    => '',
			'widgets'    => '',
			'customizer' => '',
			'redux'      => '',
			'wpforms'    => '',
		);
		$downloader = new Downloader();

		$import_file_info = self::apply_filters('inspiro_starter_sites/pre_download_import_files', $import_file_info);

		// ----- Set content file path -----
		// Check if 'import_file_url' is not defined. That would mean a local file.
		if ( empty( $import_file_info['import_file_url'] ) ) {
			if ( ! empty( $import_file_info['local_import_file'] ) && file_exists( $import_file_info['local_import_file'] ) ) {
				$downloaded_files['content'] = $import_file_info['local_import_file'];
			}
		}
		else {
			// Set the filename string for content import file.
			$content_filename = self::apply_filters( 'inspiro_starter_sites/downloaded_content_file_prefix', 'demo-content-import-file_' ) . self::$demo_import_start_time . self::apply_filters( 'inspiro_starter_sites/downloaded_content_file_suffix_and_file_extension', '.xml' );

			// Download the content import file.
			$downloaded_files['content'] = $downloader->download_file( $import_file_info['import_file_url'], $content_filename );

			// Return from this function if there was an error.
			if ( is_wp_error( $downloaded_files['content'] ) ) {
				return $downloaded_files['content'];
			}
		}

		// ----- Set widget file path -----
		// Get widgets file as well. If defined!
		if ( ! empty( $import_file_info['import_widget_file_url'] ) ) {
			// Set the filename string for widgets import file.
			$widget_filename = self::apply_filters( 'inspiro_starter_sites/downloaded_widgets_file_prefix', 'demo-widgets-import-file_' ) . self::$demo_import_start_time . self::apply_filters( 'inspiro_starter_sites/downloaded_widgets_file_suffix_and_file_extension', '.json' );

			// Download the widgets import file.
			$downloaded_files['widgets'] = $downloader->download_file( $import_file_info['import_widget_file_url'], $widget_filename );

			// Return from this function if there was an error.
			if ( is_wp_error( $downloaded_files['widgets'] ) ) {
				return $downloaded_files['widgets'];
			}
		}
		else if ( ! empty( $import_file_info['local_import_widget_file'] ) ) {
			if ( file_exists( $import_file_info['local_import_widget_file'] ) ) {
				$downloaded_files['widgets'] = $import_file_info['local_import_widget_file'];
			}
		}

		// ----- Set customizer file path -----
		// Get customizer import file as well. If defined!
		if ( ! empty( $import_file_info['import_customizer_file_url'] ) ) {
			// Setup filename path to save the customizer content.
			$customizer_filename = self::apply_filters( 'inspiro_starter_sites/downloaded_customizer_file_prefix', 'demo-customizer-import-file_' ) . self::$demo_import_start_time . self::apply_filters( 'inspiro_starter_sites/downloaded_customizer_file_suffix_and_file_extension', '.dat' );

			// Download the customizer import file.
			$downloaded_files['customizer'] = $downloader->download_file( $import_file_info['import_customizer_file_url'], $customizer_filename );

			// Return from this function if there was an error.
			if ( is_wp_error( $downloaded_files['customizer'] ) ) {
				return $downloaded_files['customizer'];
			}
		}
		else if ( ! empty( $import_file_info['local_import_customizer_file'] ) ) {
			if ( file_exists( $import_file_info['local_import_customizer_file'] ) ) {
				$downloaded_files['customizer'] = $import_file_info['local_import_customizer_file'];
			}
		}

		// ----- Set Redux file paths -----
		// Get Redux import file as well. If defined!
		if ( ! empty( $import_file_info['import_redux'] ) && is_array( $import_file_info['import_redux'] ) ) {
			$redux_items = array();

			// Setup filename paths to save the Redux content.
			foreach ( $import_file_info['import_redux'] as $index => $redux_item ) {
				$redux_filename = self::apply_filters( 'inspiro_starter_sites/downloaded_redux_file_prefix', 'demo-redux-import-file_' ) . $index . '-' . self::$demo_import_start_time . self::apply_filters( 'inspiro_starter_sites/downloaded_redux_file_suffix_and_file_extension', '.json' );

				// Download the Redux import file.
				$file_path = $downloader->download_file( $redux_item['file_url'], $redux_filename );

				// Return from this function if there was an error.
				if ( is_wp_error( $file_path ) ) {
					return $file_path;
				}

				$redux_items[] = array(
					'option_name' => $redux_item['option_name'],
					'file_path'   => $file_path,
				);
			}

			// Download the Redux import file.
			$downloaded_files['redux'] = $redux_items;
		}
		else if ( ! empty( $import_file_info['local_import_redux'] ) ) {

			$redux_items = array();

			// Setup filename paths to save the Redux content.
			foreach ( $import_file_info['local_import_redux'] as $redux_item ) {
				if ( file_exists( $redux_item['file_path'] ) ) {
					$redux_items[] = $redux_item;
				}
			}

			// Download the Redux import file.
			$downloaded_files['redux'] = $redux_items;
		}

		// ----- Set WPForms file paths -----
		// Get WPForms import file as well. If defined!
		if ( ! empty( $import_file_info['import_wpforms_file_url'] ) ) {
			// Setup filename path to save the WPForms content.
			$wpforms_filename = self::apply_filters( 'inspiro_starter_sites/downloaded_wpforms_file_prefix', 'demo-wpforms-import-file_' ) . self::$demo_import_start_time . self::apply_filters( 'inspiro_starter_sites/downloaded_wpforms_file_suffix_and_file_extension', '.json' );

			// Download the customizer import file.
			$downloaded_files['wpforms'] = $downloader->download_file( $import_file_info['import_wpforms_file_url'], $wpforms_filename );

			// Return from this function if there was an error.
			if ( is_wp_error( $downloaded_files['wpforms'] ) ) {
				return $downloaded_files['wpforms'];
			}
		} else if ( ! empty( $import_file_info['local_import_wpforms_file'] ) ) {
			if ( file_exists( $import_file_info['local_import_wpforms_file'] ) ) {
				$downloaded_files['wpforms'] = $import_file_info['local_import_wpforms_file'];
			}
		}

		return $downloaded_files;
	}


	/**
	 * Write content to a file.
	 *
	 * @param string $content content to be saved to the file.
	 * @param string $file_path file path where the content should be saved.
	 * @return string|WP_Error path to the saved file or WP_Error object with error message.
	 */
	public static function write_to_file( $content, $file_path ) {
		// Verify WP file-system credentials.
		$verified_credentials = self::check_wp_filesystem_credentials();

		if ( is_wp_error( $verified_credentials ) ) {
			return $verified_credentials;
		}

		// By this point, the $wp_filesystem global should be working, so let's use it to create a file.
		global $wp_filesystem;

		if ( ! $wp_filesystem->put_contents( $file_path, $content ) ) {
			return new \WP_Error(
				'failed_writing_file_to_server',
				sprintf( /* translators: %1$s - br HTML tag, %2$s - file path */
					__( 'An error occurred while writing file to your server! Tried to write a file to: %1$s%2$s.', 'inspiro-starter-sites' ),
					'<br>',
					$file_path
				)
			);
		}

		// Return the file path on successful file write.
		return $file_path;
	}


	/**
	 * Append content to the file.
	 *
	 * @param string $content content to be saved to the file.
	 * @param string $file_path file path where the content should be saved.
	 * @param string $separator_text separates the existing content of the file with the new content.
	 * @return boolean|WP_Error, path to the saved file or WP_Error object with error message.
	 */
	public static function append_to_file( $content, $file_path, $separator_text = '' ) {
		// Verify WP file-system credentials.
		$verified_credentials = self::check_wp_filesystem_credentials();

		if ( is_wp_error( $verified_credentials ) ) {
			return $verified_credentials;
		}

		// By this point, the $wp_filesystem global should be working, so let's use it to create a file.
		global $wp_filesystem;

		$existing_data = '';
		if ( file_exists( $file_path ) ) {
			$existing_data = $wp_filesystem->get_contents( $file_path );
		}

		// Style separator.
		$separator = PHP_EOL . '---' . $separator_text . '---' . PHP_EOL;

		if ( ! $wp_filesystem->put_contents( $file_path, $existing_data . $separator . $content . PHP_EOL ) ) {
			return new \WP_Error(
				'failed_writing_file_to_server',
				sprintf( /* translators: %1$s - br HTML tag, %2$s - file path */
					__( 'An error occurred while writing file to your server! Tried to write a file to: %1$s%2$s.', 'inspiro-starter-sites' ),
					'<br>',
					$file_path
				)
			);
		}

		return true;
	}


	/**
	 * Get data from a file
	 *
	 * @param string $file_path file path where the content should be saved.
	 * @return string $data, content of the file or WP_Error object with error message.
	 */
	public static function data_from_file( $file_path ) {
		// Verify WP file-system credentials.
		$verified_credentials = self::check_wp_filesystem_credentials();

		if ( is_wp_error( $verified_credentials ) ) {
			return $verified_credentials;
		}

		// By this point, the $wp_filesystem global should be working, so let's use it to read a file.
		global $wp_filesystem;

		$data = $wp_filesystem->get_contents( $file_path );

		if ( ! $data ) {
			return new \WP_Error(
				'failed_reading_file_from_server',
				sprintf( /* translators: %1$s - br HTML tag, %2$s - file path */
					__( 'An error occurred while reading a file from your server! Tried reading file from path: %1$s%2$s.', 'inspiro-starter-sites' ),
					'<br>',
					$file_path
				)
			);
		}

		// Return the file data.
		return $data;
	}


	/**
	 * Helper function: check for WP file-system credentials needed for reading and writing to a file.
	 *
	 * @return boolean|WP_Error
	 */
	private static function check_wp_filesystem_credentials() {
		// Check if the file-system method is 'direct', if not display an error.
		if ( ! ( 'direct' === get_filesystem_method() ) ) {
			return new \WP_Error(
				'no_direct_file_access',
				sprintf( /* translators: %1$s and %2$s - strong HTML tags, %3$s - HTML link to a doc page. */
					__( 'This WordPress page does not have %1$sdirect%2$s write file access. This plugin needs it in order to save the demo import xml file to the upload directory of your site. You can change this setting with these instructions: %3$s.', 'inspiro-starter-sites' ),
					'<strong>',
					'</strong>',
					'<a href="http://gregorcapuder.com/wordpress-how-to-set-direct-filesystem-method/" target="_blank">How to set <strong>direct</strong> filesystem method</a>'
				)
			);
		}

		// Get plugin page settings.
		$plugin_page_setup = self::get_plugin_page_setup_data();

		// Get user credentials for WP file-system API.
		$demo_import_page_url = wp_nonce_url( $plugin_page_setup['parent_slug'] . '?page=' . $plugin_page_setup['menu_slug'], $plugin_page_setup['menu_slug'] );

		if ( false === ( $creds = request_filesystem_credentials( $demo_import_page_url, '', false, false, null ) ) ) {
			return new \WP_error(
				'filesystem_credentials_could_not_be_retrieved',
				__( 'An error occurred while retrieving reading/writing permissions to your server (could not retrieve WP filesystem credentials)!', 'inspiro-starter-sites' )
			);
		}

		// Now we have credentials, try to get the wp_filesystem running.
		if ( ! WP_Filesystem( $creds ) ) {
			return new \WP_Error(
				'wrong_login_credentials',
				__( 'Your WordPress login credentials don\'t allow to use WP_Filesystem!', 'inspiro-starter-sites' )
			);
		}

		return true;
	}


	/**
	 * Get log file path
	 *
	 * @return string, path to the log file
	 */
	public static function get_log_path() {
		$upload_dir  = wp_upload_dir();
		$upload_path = self::apply_filters( 'inspiro_starter_sites/upload_file_path', trailingslashit( $upload_dir['path'] ) );

		$log_path = $upload_path . self::apply_filters( 'inspiro_starter_sites/log_file_prefix', 'log_file_' ) . self::$demo_import_start_time . self::apply_filters( 'inspiro_starter_sites/log_file_suffix_and_file_extension', '.txt' );

		self::register_file_as_media_attachment( $log_path );

		return $log_path;
	}


	/**
	 * Register file as attachment to the Media page.
	 *
	 * @param string $log_path log file path.
	 * @return void
	 */
	public static function register_file_as_media_attachment( $log_path ) {
		// Check the type of file.
		$log_mimes = array( 'txt' => 'text/plain' );
		$filetype  = wp_check_filetype( basename( $log_path ), self::apply_filters( 'inspiro_starter_sites/file_mimes', $log_mimes ) );

		// Prepare an array of post data for the attachment.
		$attachment = array(
			'guid'           => self::get_log_url( $log_path ),
			'post_mime_type' => $filetype['type'],
			'post_title'     => self::apply_filters( 'inspiro_starter_sites/attachment_prefix', esc_html__( 'WPZOOM Importer - ', 'inspiro-starter-sites' ) ) . preg_replace( '/\.[^.]+$/', '', basename( $log_path ) ),
			'post_content'   => '',
			'post_status'    => 'inherit',
		);

		// Insert the file as attachment in Media page.
		$attach_id = wp_insert_attachment( $attachment, $log_path );
	}


	/**
	 * Get log file url
	 *
	 * @param string $log_path log path to use for the log filename.
	 * @return string, url to the log file.
	 */
	public static function get_log_url( $log_path ) {
		$upload_dir = wp_upload_dir();
		$upload_url = self::apply_filters( 'inspiro_starter_sites/upload_file_url', trailingslashit( $upload_dir['url'] ) );

		return $upload_url . basename( $log_path );
	}


	/**
	 * Check if the AJAX call is valid.
	 */
	public static function verify_ajax_call() {
		check_ajax_referer( 'inspiro-starter-sites-ajax-verification', 'security' );

		// Check if user has the WP capability to import data.
		if ( ! current_user_can( 'import' ) ) {
			wp_die(
				/* translators: %1$s - opening div and paragraph HTML tags, %2$s - closing div and paragraph HTML tags. */
				sprintf( 
					'<div class="notice  notice-error"><p>%1$s</p></div>',
					esc_html__( 'Your user role isn\'t high enough. You don\'t have permission to import demo data.', 'inspiro-starter-sites' ),
				)
			);
		}
	}

	/**
	 * Get import file information and max execution time.
	 *
	 * @param array $selected_import_files array of selected import files.
	 */
	public static function import_file_info( $selected_import_files ) {
		$redux_file_string = '';

		if ( ! empty( $selected_import_files['redux'] ) ) {
			$redux_file_string = array_reduce( $selected_import_files['redux'], function( $string, $item ) {
				return sprintf( '%1$s%2$s -> %3$s %4$s', $string, $item['option_name'], $item['file_path'], PHP_EOL );
			}, '' );
		}

		return PHP_EOL .
		sprintf( /* translators: %s - the max execution time. */
			__( 'Initial max execution time = %s', 'inspiro-starter-sites' ),
			ini_get( 'max_execution_time' )
		) . PHP_EOL .
		sprintf( /* translators: %1$s - new line break, %2$s - the site URL, %3$s - the file path for content import, %4$s - the file path for widgets import, %5$s - the file path for widgets import, %6$s - the file path for redux import. */
			__( 'Files info:%1$sSite URL = %2$s%1$sData file = %3$s%1$sWidget file = %4$s%1$sCustomizer file = %5$s%1$s', 'inspiro-starter-sites' ),
			PHP_EOL,
			get_site_url(),
			empty( $selected_import_files['content'] ) ? esc_html__( 'not defined!', 'inspiro-starter-sites' ) : $selected_import_files['content'],
			empty( $selected_import_files['widgets'] ) ? esc_html__( 'not defined!', 'inspiro-starter-sites' ) : $selected_import_files['widgets'],
			empty( $selected_import_files['customizer'] ) ? esc_html__( 'not defined!', 'inspiro-starter-sites' ) : $selected_import_files['customizer']
		);
	}


	/**
	 * Write the error to the log file and send the AJAX response.
	 *
	 * @param string $error_text text to display in the log file and in the AJAX response.
	 * @param string $log_file_path path to the log file.
	 * @param string $separator title separating the old and new content.
	 */
	public static function log_error_and_send_ajax_response( $error_text, $log_file_path, $separator = '' ) {
		// Add this error to log file.
		$log_added = self::append_to_file(
			$error_text,
			$log_file_path,
			$separator
		);

		// Send JSON Error response to the AJAX call.
		wp_send_json( $error_text );
	}


	/**
	 * Set the $demo_import_start_time class variable with the current date and time string.
	 */
	public static function set_demo_import_start_time() {
		self::$demo_import_start_time = gmdate( self::apply_filters( 'inspiro_starter_sites/date_format_for_file_names', 'Y-m-d__H-i-s' ) );
	}


	/**
	 * Get the category list of all categories used in the predefined demo imports array.
	 *
	 * @param  array $demo_imports Array of demo import items (arrays).
	 * @return array|boolean       List of all the categories or false if there aren't any.
	 */
	public static function get_all_demo_import_categories( $demo_imports ) {
		$categories = array();

		foreach ( $demo_imports as $item ) {
			if ( ! empty( $item['categories'] ) && is_array( $item['categories'] ) ) {
				foreach ( $item['categories'] as $category ) {
					$categories[ sanitize_key( $category ) ] = $category;
				}
			}
		}

		if ( empty( $categories ) ) {
			return false;
		}

		return $categories;
	}


	/**
	 * Return the concatenated string of demo import item categories.
	 * These should be separated by comma and sanitized properly.
	 *
	 * @param  array  $item The predefined demo import item data.
	 * @return string       The concatenated string of categories.
	 */
	public static function get_demo_import_item_categories( $item ) {
		$sanitized_categories = array();

		if ( isset( $item['categories'] ) ) {
			foreach ( $item['categories'] as $category ) {
				$sanitized_categories[] = sanitize_key( $category );
			}
		}

		if ( ! empty( $sanitized_categories ) ) {
			return implode( ',', $sanitized_categories );
		}

		return false;
	}


	/**
	 * Set the inspiro_starter_sites transient with the current importer data.
	 *
	 * @param array $data Data to be saved to the transient.
	 */
	public static function set_inspiro_starter_sites_import_data_transient( $data ) {
		set_transient( 'inspiro_starter_sites_importer_data', $data, 0.1 * HOUR_IN_SECONDS );
	}


	/**
	 * Whether to offer WPZOOM AI Connect, which lets Claude or ChatGPT edit the imported site.
	 *
	 * @return bool
	 */
	public static function ai_connect_supported() {
		$home   = wp_parse_url( home_url() );
		$scheme = isset( $home['scheme'] ) ? $home['scheme'] : '';
		$host   = isset( $home['host'] ) ? $home['host'] : '';
		// Same rule as the connector: the app password travels in headers, so https, or http on this computer only.
		$reachable = 'https' === $scheme || in_array( $host, array( 'localhost', '127.0.0.1', '[::1]' ), true );

		/**
		 * Filters whether the importer offers WPZOOM AI Connect (a pre-ticked plugin row and the "Make it yours
		 * with AI" card after the import). By default: WordPress 6.9+ (the Abilities API) and a reachable site.
		 *
		 * @param bool $supported Whether to offer it.
		 */
		return (bool) apply_filters( 'inspiro_starter_sites/offer_ai_connect', function_exists( 'wp_register_ability' ) && $reachable );
	}

	/**
	 * The WPZOOM AI Connect screen, tagged so its connect link reports that the user came from the importer.
	 *
	 * @return string
	 */
	public static function ai_connect_url() {
		return add_query_arg( array( 'page' => 'wpzoom-ai-connect', 'ref' => 'inspiro-starter-sites' ), admin_url( 'admin.php' ) );
	}

	/**
	 * The labels of the one-click AI Connect button (WPZOOM_AI_Connect_Installer), in this plugin's text domain.
	 *
	 * @return string[]
	 */
	public static function ai_connect_labels() {
		return array(
			'install'           => __( 'Install AI Connect', 'inspiro-starter-sites' ),
			'activate'          => __( 'Activate AI Connect', 'inspiro-starter-sites' ),
			'open'              => __( 'Connect your AI', 'inspiro-starter-sites' ),
			'installing'        => __( 'Installing AI Connect…', 'inspiro-starter-sites' ),
			'activating'        => __( 'Activating…', 'inspiro-starter-sites' ),
			'done'              => __( 'AI Connect is ready.', 'inspiro-starter-sites' ),
			'failed'            => __( 'That did not work:', 'inspiro-starter-sites' ),
			'fallback'          => __( 'Install it from WordPress instead', 'inspiro-starter-sites' ),
			'error_unsupported' => __( 'WPZOOM AI Connect needs WordPress 6.9 or newer.', 'inspiro-starter-sites' ),
			'error_install'     => __( 'You are not allowed to install plugins on this site.', 'inspiro-starter-sites' ),
			'error_activate'    => __( 'You are not allowed to activate plugins on this site.', 'inspiro-starter-sites' ),
			'error_files'       => __( 'WordPress could not write the plugin files here.', 'inspiro-starter-sites' ),
		);
	}

	/**
	 * Whether the current user can install, activate or open AI Connect from here.
	 *
	 * @return bool
	 */
	public static function ai_connect_can_act() {
		return self::ai_connect_supported() && class_exists( 'WPZOOM_AI_Connect_Installer' ) && \WPZOOM_AI_Connect_Installer::can_act();
	}

	/**
	 * Prints the one-click button that installs, activates or opens AI Connect. Stays on the page after install and
	 * turns into "Connect your AI".
	 *
	 * @param string $class CSS classes of the button.
	 * @return bool Whether a button was printed.
	 */
	public static function ai_connect_button( $class = 'button button-primary' ) {
		if ( ! self::ai_connect_can_act() ) {
			return false;
		}
		return \WPZOOM_AI_Connect_Installer::button(
			array(
				'source'       => 'inspiro-starter-sites',
				'class'        => $class,
				'labels'       => self::ai_connect_labels(),
				'redirect'     => false,
				'status_class' => 'inspiro-starter-sites-ai-status',
			)
		);
	}

	/**
	 * Backwards compatible apply_filters helper.
	 * With 3.0 we changed the filter prefix from 'pt-inspiro_starter_sites/' to just 'inspiro_starter_sites/',
	 * but we needed to make sure backwards compatibility is in place.
	 * This method should be used for all apply_filters calls.
	 *
	 * @param string $hook         The filter hook name.
	 * @param mixed  $default_data The default filter data.
	 *
	 * @return mixed|void
	 */
	public static function apply_filters( $hook, $default_data ) {
		$new_data = apply_filters( $hook, $default_data );

		if ( $new_data !== $default_data ) {
			return $new_data;
		}

		return $default_data;
	}

	/**
	 * Backwards compatible do_action helper.
	 * With 3.0 we changed the action prefix from 'pt-inspiro_starter_sites/' to just 'inspiro_starter_sites/',
	 * but we needed to make sure backwards compatibility is in place.
	 * This method should be used for all do_action calls.
	 *
	 * @since 3.2.0 Run both `$hook` and `pt-$hook` actions.
	 *
	 * @param string $hook   The action hook name.
	 * @param mixed  ...$arg Optional. Additional arguments which are passed on to the
	 *                       functions hooked to the action. Default empty.
	 */
	public static function do_action( $hook, ...$arg ) {
		do_action( $hook, ...$arg );
	}

	/**
	 * Backwards compatible has_action helper.
	 * With 3.0 we changed the action prefix from 'pt-inspiro_starter_sites/' to just 'inspiro_starter_sites/',
	 * but we needed to make sure backwards compatibility is in place.
	 * This method should be used for all has_action calls.
	 *
	 * @param string        $hook              The name of the action hook.
	 * @param callable|bool $function_to_check Optional. The callback to check for. Default false.
	 *
	 * @return bool|int If $function_to_check is omitted, returns boolean for whether the hook has
	 *                  anything registered. When checking a specific function, the priority of that
	 *                  hook is returned, or false if the function is not attached. When using the
	 *                  $function_to_check argument, this function may return a non-boolean value
	 *                  that evaluates to false (e.g.) 0, so use the === operator for testing the
	 *                  return value.
	 */
	public static function has_action( $hook, $function_to_check = false ) {
		if ( has_action( $hook ) ) {
			return has_action( $hook, $function_to_check );
		} 
		return false;
	}

	/**
	 * Whether the active theme is the free Foodica (Foodica Lite) theme.
	 *
	 * Checked by name as well as by folder, because Foodica PRO also lives in a
	 * "foodica" folder, and the WPZOOM framework class that marks premium themes
	 * is not loaded yet when this plugin starts.
	 *
	 * @return bool
	 */
	public static function is_foodica_lite() {
		$template = get_template();
		return 'foodica' === $template && 'Foodica' === trim( (string) wp_get_theme( $template )->get( 'Name' ) );
	}

	/**
	 * Whether the active theme is the free Academica theme.
	 *
	 * Academica PRO lives in its own folder (academica_pro_3), so the folder
	 * and name together identify the free theme.
	 *
	 * @return bool
	 */
	public static function is_academica_lite() {
		$template = get_template();
		return 'academica' === $template && 'Academica' === trim( (string) wp_get_theme( $template )->get( 'Name' ) );
	}

	/**
	 * Whether the active theme is a free WPZOOM theme (other than Inspiro) that
	 * has its own demo in this plugin: Foodica or Academica.
	 *
	 * @return bool
	 */
	public static function is_wpzoom_lite_theme() {
		return self::is_foodica_lite() || self::is_academica_lite();
	}

	/**
	 * Get the plugin page setup data.
	 *
	 * @return array
	 */
	public static function get_plugin_page_setup_data() {
		return Helpers::apply_filters( 'inspiro_starter_sites/plugin_page_setup', array(
			'parent_slug' => 'themes.php',
			'page_title'  => esc_html__( 'Inspiro Starter Sites' , 'inspiro-starter-sites' ),
			'menu_title'  => esc_html__( 'Inspiro Starter Sites' , 'inspiro-starter-sites' ),
			'capability'  => 'import',
			'menu_slug'   => 'inspiro-starter-sites',
		) );
	}

	/**
	 * Get the failed attachment imports.
	 *
	 * @since 3.2.0
	 *
	 * @return mixed
	 */
	public static function get_failed_attachment_imports() {

		return get_transient( 'inspiro_starter_sites_importer_data_failed_attachment_imports' );
	}

	/**
	 * Set the failed attachment imports.
	 *
	 * @since 3.2.0
	 *
	 * @param string $attachment_url The attachment URL that was not imported.
	 *
	 * @return void
	 */
	public static function set_failed_attachment_import( $attachment_url ) {

		// Get current importer transient.
		$failed_media_imports = self::get_failed_attachment_imports();

		if ( empty( $failed_media_imports ) || ! is_array( $failed_media_imports ) ) {
			$failed_media_imports = [];
		}

		$failed_media_imports[] = $attachment_url;

		set_transient( 'inspiro_starter_sites_importer_data_failed_attachment_imports', $failed_media_imports, HOUR_IN_SECONDS );
	}

	/**
	 * Delete default post and page — only while they are still WordPress's
	 * untouched samples: IDs 1 and 2 are often an owner's real first post
	 * or a Sample Page turned into their About page.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function delete_default_posts() {
		foreach ( array( 1, 2 ) as $post_id ) {
			if ( self::is_default_post( $post_id ) ) {
				wp_delete_post( $post_id, true );
			}
		}
	}

	/**
	 * Whether a post is WordPress's untouched "Hello world!" post or
	 * "Sample Page" (same ID, slug and type as on install, never edited).
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_default_post( $post_id ) {
		$defaults = array(
			1 => array( 'post', 'hello-world' ),
			2 => array( 'page', 'sample-page' ),
		);
		$post     = isset( $defaults[ (int) $post_id ] ) ? get_post( $post_id ) : null;

		return $post
			&& $defaults[ $post->ID ][0] === $post->post_type
			&& $defaults[ $post->ID ][1] === $post->post_name
			&& $post->post_modified_gmt === $post->post_date_gmt;
	}


}
