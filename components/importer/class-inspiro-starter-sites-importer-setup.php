<?php
/**
 * Register demo importer setup class.
 *
 * @since   1.0.0
 * @package Inspiro_Starter_Sites
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class for demo importer.
 */
class Inspiro_Starter_Sites_Importer_Setup {

		/**
		 * Instance
		 *
		 * @var $instance
		 */
		private static $instance;

		/**
		 * Initiator
		 *
		 * @since 1.0.0
		 * @return object
		 */
		public static function get_instance() {
			if ( ! isset( self::$instance ) ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

	/**
	 * The Constructor.
	 */
	public function __construct() {

		$current_theme = wp_get_theme();
		$theme_name    = $current_theme->get( 'Name' );
		$theme_template = get_template();

		add_filter( 'inspiro_starter_sites/register_plugins', array( $this, 'register_plugins' ) );
		add_filter( 'inspiro_starter_sites/import_files', array( $this, 'import_files' ) );
		add_action( 'inspiro_starter_sites/after_import', array( $this, 'after_import_setup' ) );
		add_filter( 'upload_mimes', array( $this, 'allow_svg_during_import' ) );
		add_filter( 'wp_check_filetype_and_ext', array( $this, 'fix_svg_filetype_check' ), 10, 5 );

		add_filter( 'inspiro_starter_sites_premium_demos', array( $this, 'premium_demos' ) );

		if ( ( 'Inspiro' == $theme_name || 'inspiro' == $theme_template ) && ! class_exists( 'WPZOOM' ) ) {
			add_filter( 'inspiro_starter_sites/plugin_page_setup', array( $this, 'new_menu' ) );
		}

		// Foodica (free): its own demo, an "Import Demo" page under Appearance
		// (the theme can move it under its own menu with the same filter at a later priority),
		// and no Inspiro-only extras.
		if ( \Inspiro\Starter_Sites\Helpers::is_foodica_lite() ) {
			add_filter( 'inspiro_starter_sites/plugin_page_setup', array( $this, 'foodica_menu' ) );
			// The AI demo generator builds Inspiro sites only.
			add_filter( 'inspiro_starter_sites/ai_enabled', '__return_false' );
		}

		// Academica (free): same as Foodica, with its own school demo.
		if ( \Inspiro\Starter_Sites\Helpers::is_academica_lite() ) {
			add_filter( 'inspiro_starter_sites/plugin_page_setup', array( $this, 'foodica_menu' ) );
			add_filter( 'inspiro_starter_sites/ai_enabled', '__return_false' );
		}

	}

	public function allow_svg_during_import( $mimes ) {
		$mimes['svg']  = 'image/svg+xml';
		$mimes['svgz'] = 'image/svg+xml';
		return $mimes;
	}

	public function fix_svg_filetype_check( $data, $file, $filename, $mimes, $real_mime = '' ) {
		if ( empty( $data['type'] ) ) {
			$ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
			if ( $ext === 'svg' || $ext === 'svgz' ) {
				$data['type'] = 'image/svg+xml';
				$data['ext']  = $ext;
			}
		}
		return $data;
	}

	public function register_plugins( $plugins ) {
		$theme_plugins = [
			[
				'name'     => 'Instagram Widget by WPZOOM',
				'slug'     => 'instagram-widget-by-wpzoom',
				'desc'     => __( 'Displays your Instagram feed beautifully on your WordPress site with ease.', 'inspiro-starter-sites' ),
				'required' => false,
		  	],
			[
				'name'     => 'WPZOOM Forms',
				'slug'     => 'wpzoom-forms',
				'desc'     => __( 'Helps you create customizable contact forms and integrate them seamlessly into your WordPress site.', 'inspiro-starter-sites' ),
				'required' => true,
			],
		];

		// WPZOOM AI Connect: ticked, not required. After the import, the user's AI can turn the demo into their own site.
		if ( class_exists( '\Inspiro\Starter_Sites\Helpers' ) && \Inspiro\Starter_Sites\Helpers::ai_connect_supported() ) {
			$theme_plugins[] = [
				'name'        => 'WPZOOM AI Connect',
				'slug'        => 'wpzoom-ai-connect',
				'desc'        => __( 'Edit this site by chatting with Claude or ChatGPT: replace the demo content with yours, change colors and layouts, add pages.', 'inspiro-starter-sites' ),
				'required'    => false,
				'preselected' => true,
			];
		}

		// Foodica's homepage slider shows posts tagged "featured" through Jetpack's Featured Content.
		// Ticked by default so the imported demo looks like the preview, but not required:
		// without Jetpack the demo works, only without the slider.
		if ( \Inspiro\Starter_Sites\Helpers::is_foodica_lite() ) {
			$theme_plugins[] = [
				'name'        => 'Jetpack',
				'slug'        => 'jetpack',
				'desc'        => __( 'Shows the homepage slider: Foodica uses its Featured Content feature for the posts tagged "featured".', 'inspiro-starter-sites' ),
				'required'    => false,
				'preselected' => true,
			];
		}

		// Academica's demo needs no plugins: no Instagram feed, and its Contact page has
		// no form. WPZOOM Forms is ticked (not required) for a contact form, and
		// Social Icons is ticked for more icon styles than the core Social Icons block.
		if ( \Inspiro\Starter_Sites\Helpers::is_academica_lite() ) {
			$theme_plugins = array_values( array_filter( $theme_plugins, function ( $plugin ) {
				return 'instagram-widget-by-wpzoom' !== $plugin['slug'];
			} ) );
			$theme_plugins[] = [
				'name'        => 'WPZOOM Social Icons',
				'slug'        => 'social-icons-widget-by-wpzoom',
				'desc'        => __( 'Add social media icons anywhere with a block or widget: 400+ icons, custom colours and sizes, and share buttons for your posts.', 'inspiro-starter-sites' ),
				'required'    => false,
				'preselected' => true,
			];
			foreach ( $theme_plugins as &$plugin ) {
				if ( 'wpzoom-forms' === $plugin['slug'] ) {
					$plugin['required']    = false;
					$plugin['preselected'] = true;
				}
			}
			unset( $plugin );
		}

		// Check if user is on the theme recommended plugins step and a demo was selected.
		if ( isset( $_GET['step'] ) && $_GET['step'] === 'import' && isset( $_GET['import'] ) ) {

			check_admin_referer( 'importer_step' );

			// The demo, from the same list the importer uses, so demos added by
			// other plugins are found too.
			$import_files = \Inspiro\Starter_Sites\Helpers::validate_import_file_info( \Inspiro\Starter_Sites\Helpers::apply_filters( 'inspiro_starter_sites/import_files', array() ) );
			$import_index = \Inspiro\Starter_Sites\Helpers::get_import_index( $import_files, sanitize_text_field( wp_unslash( $_GET['import'] ) ) );
			$import_id    = null !== $import_index && isset( $import_files[ $import_index ]['import_id'] ) ? $import_files[ $import_index ]['import_id'] : '';

			/**
			 * Filters the plugins each demo needs, by import_id. They are shown
			 * as required on the demo's plugin step.
			 *
			 * Each plugin is a slug from the plugin's own list (see
			 * plugin_catalog()), or an array with 'slug', 'name' and 'desc', and
			 * optionally 'source' (a zip URL, for a plugin that isn't on
			 * WordPress.org) and 'required'.
			 *
			 * @param array $demo_plugins import_id => list of plugins.
			 */
			$demo_plugins = \Inspiro\Starter_Sites\Helpers::apply_filters( 'inspiro_starter_sites/demo_plugins', $this->demo_plugins() );
			$catalog      = $this->plugin_catalog();

			if ( $import_id && ! empty( $demo_plugins[ $import_id ] ) ) {
				foreach ( (array) $demo_plugins[ $import_id ] as $plugin ) {
					if ( is_string( $plugin ) && isset( $catalog[ $plugin ] ) ) {
						$theme_plugins[] = array_merge(
							$catalog[ $plugin ],
							[ 'slug' => $plugin, 'required' => true ]
						);
					} elseif ( is_array( $plugin ) && ! empty( $plugin['slug'] ) && ! empty( $plugin['name'] ) ) {
						$theme_plugins[] = array_merge( [ 'desc' => '', 'required' => true ], $plugin );
					}
				}
			}
		}
		return array_merge( $plugins, $theme_plugins );

	}

	/**
	 * Catalog of plugin metadata, keyed by slug. Single source of truth — every
	 * plugin reference in demo_plugins() resolves through here.
	 */
	private function plugin_catalog() {
		return [
			'wpzoom-video-popup-block' => [
				'name' => 'Video Popup Block by WPZOOM',
				'desc' => __( 'Enables you to embed engaging video popups on your WordPress site effortlessly.', 'inspiro-starter-sites' ),
			],
			'wpzoom-portfolio' => [
				'name' => 'WPZOOM Portfolio',
				'desc' => __( 'Showcases your projects in a professional and visually appealing portfolio layout.', 'inspiro-starter-sites' ),
			],
			'elementor' => [
				'name' => 'Elementor',
				'desc' => __( 'The most popular page builder for WordPress that allows users to design custom layouts with a drag-and-drop interface.', 'inspiro-starter-sites' ),
			],
			'wpzoom-elementor-addons' => [
				'name' => 'Elementor Addons by WPZOOM',
				'desc' => __( 'Enhances Elementor with additional widgets and features for expanded design functionality.', 'inspiro-starter-sites' ),
			],
			'woocommerce' => [
				'name' => 'WooCommerce',
				'desc' => __( 'The leading e-commerce plugin for WordPress, enabling users to build and manage online stores effortlessly.', 'inspiro-starter-sites' ),
			],
			'secondary-product-image-for-woocommerce' => [
				'name' => 'Secondary Product Image for WooCommerce',
				'desc' => __( 'Shows a second product photo when shoppers hover a product in the shop grid.', 'inspiro-starter-sites' ),
			],
            'carousel-block' => [
                'name' => 'Carousel Slider Block',
                'desc' => __( 'A responsive modern carousel slider for the Gutenberg block editor that lets you add any blocks to your slides.', 'inspiro-starter-sites' ),
            ],
			'icon-block' => [
				'name' => 'The Icon Block',
				'desc' => __( 'Easily add SVG icons and graphics to the WordPress block editor.', 'inspiro-starter-sites' ),
			],
			'recipe-card-blocks-by-wpzoom' => [
				'name' => 'Recipe Card Blocks',
				'desc' => __( 'Beautiful Recipe Card Blocks for Food Bloggers with Schema Markup (JSON-LD) for the new WordPress editor (Gutenberg).', 'inspiro-starter-sites' ),
			],
			'makeiteasy-slider' => [
				'name' => 'Makeiteasy Slider',
				'desc' => __( 'Block based slider, leverages the speed and versatility of the Swiper slider.', 'inspiro-starter-sites' ),
			],
			'slider-block' => [
				'name' => 'Image Slider Block',
				'desc' => __( 'Display Multiple Images In Beautiful Slider & Reduce Page Scroll.', 'inspiro-starter-sites' ),
			],
			'social-icons-widget-by-wpzoom' => [
				'name' => 'Social Icons Widget & Block by WPZOOM',
				'desc' => __( 'Displays social media icon links in a clean, customizable widget or block.', 'inspiro-starter-sites' ),
			],
		];
	}

	/**
	 * Map of import_id → list of plugin slugs required by that demo.
	 * Duplicate keys would trigger a PHP warning, so the dead-case bug
	 * (two `case 'inspiro-lite-business'` blocks) can no longer happen.
	 */
	private function demo_plugins() {
		return [
			'inspiro-lite-blocks'         		 => [ 'wpzoom-video-popup-block', 'wpzoom-portfolio' ],
			'inspiro-lite'                		 => [ 'elementor', 'wpzoom-elementor-addons', 'wpzoom-portfolio' ],
			'inspiro-lite-woo'            		 => [ 'woocommerce' ],
			'inspiro-lite-medical'        		 => [ 'icon-block' ],
			'inspiro-lite-finance'        		 => [ 'icon-block' ],
			'inspiro-lite-freelancer'     		 => [ 'wpzoom-portfolio', 'icon-block' ],
			'inspiro-lite-freelancer-grey'		 => [ 'wpzoom-portfolio', 'icon-block' ],
			'inspiro-lite-persona'        		 => [ 'wpzoom-portfolio', 'icon-block' ],
			'inspiro-lite-remix'          		 => [ 'wpzoom-portfolio', 'icon-block' ],
			'inspiro-lite-recipe-blocks'  		 => [ 'recipe-card-blocks-by-wpzoom' ],
			'inspiro-lite-magazine'       		 => [ 'makeiteasy-slider' ],
			'inspiro-lite-energy'         		 => [ 'slider-block', 'wpzoom-portfolio', 'icon-block' ],
			'inspiro-lite-video'          		 => [ 'slider-block', 'wpzoom-portfolio', 'wpzoom-video-popup-block', 'icon-block' ],
			'inspiro-lite-business'       		 => [ 'wpzoom-portfolio', 'social-icons-widget-by-wpzoom', 'icon-block' ],
			'inspiro-lite-business-elementor'    => [ 'wpzoom-portfolio', 'social-icons-widget-by-wpzoom', 'elementor', 'wpzoom-elementor-addons' ],
			'inspiro-lite-charity'         		 => [ 'wpzoom-portfolio', 'social-icons-widget-by-wpzoom', 'carousel-block' ],
			'inspiro-lite-events'          		 => [ 'social-icons-widget-by-wpzoom' ],
			'inspiro-lite-construction'    		 => [ 'social-icons-widget-by-wpzoom' ],
            'inspiro-lite-architecture'          => [ 'elementor', 'wpzoom-elementor-addons', 'wpzoom-portfolio', 'social-icons-widget-by-wpzoom' ],
            'inspiro-lite-lawyer'                => [ 'elementor', 'wpzoom-elementor-addons', 'social-icons-widget-by-wpzoom' ],
			'inspiro-lite-winery'    	  		 => [ 'social-icons-widget-by-wpzoom' ],
			'inspiro-lite-fitness'		   		 => [ 'social-icons-widget-by-wpzoom' ],
			'inspiro-lite-insurance'		   	 => [ 'social-icons-widget-by-wpzoom', 'icon-block' ],
            'inspiro-lite-agency'                => [ 'icon-block', 'slider-block', 'wpzoom-portfolio' ],
			'inspiro-lite-photographer'          => [ 'wpzoom-portfolio' ],
			'inspiro-lite-landscape'             => [ 'wpzoom-portfolio' ],
			'inspiro-lite-boutique'              => [ 'woocommerce', 'secondary-product-image-for-woocommerce' ],
			'inspiro-lite-travel'                => [ 'elementor', 'wpzoom-elementor-addons', 'social-icons-widget-by-wpzoom', 'wpzoom-forms' ],
			'inspiro-lite-personal-blog'         => [ 'wpzoom-forms', 'social-icons-widget-by-wpzoom' ],
			'inspiro-lite-travel-blog'           => [ 'wpzoom-forms', 'social-icons-widget-by-wpzoom' ],
			'inspiro-lite-education'             => [ 'elementor', 'wpzoom-elementor-addons', 'wpzoom-forms', 'social-icons-widget-by-wpzoom' ],
			'inspiro-lite-advisory'		   	 	 => [ 'icon-block' ],
			'foodica-lite'                       => [ 'recipe-card-blocks-by-wpzoom', 'social-icons-widget-by-wpzoom' ],
			'academica-lite'                     => [],
		];
	}

	/**
	 * Demos for the active theme, merged with demos other plugins add.
	 *
	 * This plugin's demos come first, so their place in the list doesn't
	 * depend on the order of filter callbacks. Demos with an import_id that's
	 * already in the list are left out.
	 *
	 * @param array $import_files Demos added by other callbacks.
	 * @return array
	 */
	public function import_files( $import_files = array() ) {
		$files = $this->get_import_files();
		$ids   = array_filter( wp_list_pluck( $files, 'import_id' ) );

		foreach ( (array) $import_files as $import_file ) {
			if ( ! is_array( $import_file ) ) {
				continue;
			}
			if ( ! empty( $import_file['import_id'] ) && in_array( $import_file['import_id'], $ids, true ) ) {
				continue;
			}
			$files[] = $import_file;
			if ( ! empty( $import_file['import_id'] ) ) {
				$ids[] = $import_file['import_id'];
			}
		}

		return $files;
	}

	/**
	 * This plugin's demos for the active theme.
	 *
	 * @return array
	 */
	private function get_import_files() {

		$demos_preview_url = INSPIRO_STARTER_SITES_URL .'assets/images/preview-demos/';

		if ( \Inspiro\Starter_Sites\Helpers::is_foodica_lite() ) {
			return $this->foodica_import_files( $demos_preview_url );
		}

		if ( \Inspiro\Starter_Sites\Helpers::is_academica_lite() ) {
			return $this->academica_import_files( $demos_preview_url );
		}

		return [
			[
				'import_id'                  => 'inspiro-lite-agency',
				'import_file_name'           => 'Creative Agency (Lite)',
				'import_file_url'            => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-agency.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-agency.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-agency.dat',
				'import_preview_image_url'   => $demos_preview_url .  'agency.png',
				'preview_url'                => 'https://inspiro.wpzoom.com/lite-new/',
				'is_new'                     => true,
				'categories'                 => [ 'portfolio', 'creative', 'business', 'video' ],
			],
			[
				'import_id'                  => 'inspiro-lite-video',
				'import_file_name'           => 'Video Production (Lite)',
				'import_file_url'            => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-video.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-video.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-video.dat',
				'import_preview_image_url'   => $demos_preview_url .  'video.png',
				'preview_url'                => 'https://inspiro.wpzoom.com/video/',
				'categories'                 => [ 'video', 'creative', 'portfolio' ],
			],
			[
				'import_id'                  => 'inspiro-lite-photographer',
				'import_file_name'           => 'Photographer (Lite)',
				'import_file_url'            => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-photographer.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-photographer.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-photographer.dat',
				'import_preview_image_url'   => $demos_preview_url . 'photographer.png',
				'preview_url'                => 'https://inspiro.wpzoom.com/photographer/',
				'is_new'                     => true,
				'categories'                 => [ 'photography', 'portfolio', 'creative' ],
			],
			[
				'import_id'                  => 'inspiro-lite-landscape',
				'import_file_name'           => 'Landscape (Lite)',
				'import_file_url'            => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-landscape.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-landscape.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-landscape.dat',
				'import_preview_image_url'   => $demos_preview_url . 'landscape.png',
				'preview_url'                => 'https://inspiro.wpzoom.com/landscape/',
				'is_new'                     => true,
				'categories'                 => [ 'photography', 'portfolio', 'travel' ],
			],
			[
				'import_id'                  => 'inspiro-lite-boutique',
				'import_file_name'           => 'Boutique Store (Lite)',
				'import_file_url'            => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-boutique.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-boutique.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-boutique.dat',
				'import_preview_image_url'   => $demos_preview_url . 'boutique.png',
				'preview_url'                => 'https://inspiro.wpzoom.com/boutique/',
				'platform'                   => 'woocommerce',
				'is_new'                     => true,
				'categories'                 => [ 'woocommerce', 'creative' ],
			],
			[
				'import_id'                  => 'inspiro-lite-travel',
				'import_file_name'           => 'Travel Agency (Lite)',
				'import_file_url'            => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-travel.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-travel.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-travel.dat',
				'import_preview_image_url'   => $demos_preview_url . 'travel.png',
				'preview_url'                => 'https://inspiro.wpzoom.com/travel/',
				'type'                       => 'elementor',
				'is_new'                     => true,
				'categories'                 => [ 'travel', 'business', 'creative' ],
			],
			[
				'import_id'                  => 'inspiro-lite-education',
				'import_file_name'           => 'Online Courses (Lite)',
				'import_file_url'            => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-education.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-education.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-education.dat',
				'import_preview_image_url'   => $demos_preview_url . 'education.png',
				'preview_url'                => 'https://inspiro.wpzoom.com/education/',
				'type'                       => 'elementor',
				'is_new'                     => true,
				'categories'                 => [ 'education', 'creative', 'video' ],
			],
			[
				'import_id'                  => 'inspiro-lite-personal-blog',
				'import_file_name'           => 'Personal Blog (Lite)',
				'import_file_url'            => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-personal-blog.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-personal-blog.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-personal-blog.dat',
				'import_preview_image_url'   => $demos_preview_url . 'personal-blog.png',
				'preview_url'                => 'https://inspiro.wpzoom.com/personal-blog/',
				'type'                       => 'blocks',
				'is_new'                     => true,
				'categories'                 => [ 'blog', 'magazine' ],
			],
			[
				'import_id'                  => 'inspiro-lite-travel-blog',
				'import_file_name'           => 'Travel Blog (Lite)',
				'import_file_url'            => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-travel-blog.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-travel-blog.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-travel-blog.dat',
				'import_preview_image_url'   => $demos_preview_url . 'travel-blog.png',
				'preview_url'                => 'https://inspiro.wpzoom.com/travel-blog/',
				'type'                       => 'blocks',
				'is_new'                     => true,
				'categories'                 => [ 'blog', 'travel' ],
			],
			[
				'import_id'                  => 'inspiro-lite-blocks',
				'import_file_name'           => 'Business / Portfolio (Block Editor)',
				'import_file_url'            => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-blocks.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-widgets.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-customizer.dat',
				'import_preview_image_url'   => $demos_preview_url . 'inspiro-lite-block.png',
				'preview_url'                => 'https://demo.wpzoom.com/inspiro-lite-blocks/',
				'type'                       => 'blocks',
				'group'                      => 'business-portfolio',
				'group_label'                => 'Business / Portfolio',
				'categories'                 => [ 'business', 'portfolio', 'video' ],
			],
			[
				'import_id'                  => 'inspiro-lite',
				'import_file_name'           => 'Business / Portfolio (Elementor)',
				'import_file_url'            => 'https://www.wpzoom.com/downloads/xml/inspiro-lite.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-widgets.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-elementor.dat',
				'import_preview_image_url'   => $demos_preview_url .  'inspiro-lite-elementor-1.png',
				'preview_url'                => 'https://demo.wpzoom.com/inspiro-lite/',
				'type'                       => 'elementor',
				'group'                      => 'business-portfolio',
				'group_label'                => 'Business / Portfolio',
				'categories'                 => [ 'business', 'portfolio' ],
			],
			[
				'import_id'                  => 'inspiro-lite-woo',
				'import_file_name'           => 'WooCommerce Shop',
				'import_file_url'            => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-woo.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-woo-widgets.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-woo.dat',
				'import_preview_image_url'   => $demos_preview_url .  'inspiro-lite-woo.png',
				'preview_url'                => 'https://demo.wpzoom.com/inspiro-lite-woo/',
				'platform'                   => 'woocommerce',
				'categories'                 => [ 'woocommerce' ],
			],
			[
				'import_id'                  => 'inspiro-lite-persona',
				'import_file_name'           => 'Persona Lite (Dark)',
				'import_file_url'            => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-persona.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-persona.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-persona.dat',
				'import_preview_image_url'   => $demos_preview_url .  'persona.png',
				'preview_url'                => 'https://demo.wpzoom.com/inspiro-lite-persona/',
				'categories'                 => [ 'portfolio', 'creative', 'video' ],
			],
			[
				'import_id'                  => 'inspiro-lite-business',
				'import_file_name'           => 'Business (Block Editor)',
				'import_file_url'            => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-business.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-business.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-business.dat',
				'import_preview_image_url'   => $demos_preview_url .  'business.png',
				'preview_url'                => 'https://inspiro.wpzoom.com/business/',
				'type'                       => 'blocks',
				'group'                      => 'business',
				'group_label'                => 'Business',
				'is_new'                     => true,
				'categories'                 => [ 'business', 'portfolio' ],
			],
			[
				'import_id'                  => 'inspiro-lite-business-elementor',
				'import_file_name'           => 'Business (Elementor)',
				'import_file_url'          	 => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-business-elementor.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-business-elementor.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-business-elementor.dat',
				'import_preview_image_url'   => $demos_preview_url .  'business-elementor.png',
				'preview_url'                => 'https://inspiro.wpzoom.com/business-elementor/',
				'type'                       => 'elementor',
				'group'                      => 'business',
				'group_label'                => 'Business',
				'is_new'                     => true,
				'categories'                 => [ 'business', 'portfolio' ],
			],
			[
				'import_id'                  => 'inspiro-lite-energy',
				'import_file_name'           => 'Green Energy',
				'import_file_url'            => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-energy.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-energy.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-energy.dat',
				'import_preview_image_url'   => $demos_preview_url .  'energy.png',
				'preview_url'                => 'https://inspiro.wpzoom.com/energy/',
				'is_new'                     => true,
				'categories'                 => [ 'business' ],
			],
			[
				'import_id'                  => 'inspiro-lite-recipe-blocks',
				'import_file_name'           => 'Food Blog (Lite)',
				'import_file_url'            => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-recipe-blocks.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/recipe-blocks.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-recipe-blocks.dat',
				'import_preview_image_url'   => $demos_preview_url .  'recipe-blocks.png',
				'preview_url'                => 'https://demo.wpzoom.com/inspiro-lite-recipe-blocks/',
				'categories'                 => [ 'food-restaurant' ],
			],
			[
				'import_id'                  => 'inspiro-lite-magazine',
				'import_file_name'           => 'Magazine',
				'import_file_url'            => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-magazine.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-magazine.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-magazine.dat',
				'import_preview_image_url'   => $demos_preview_url .  'magazine.png',
				'preview_url'                => 'https://demo.wpzoom.com/inspiro-lite-magazine/',
				'categories'                 => [ 'magazine' ],
			],
			[
				'import_id'                  => 'inspiro-lite-remix',
				'import_file_name'           => 'Remix',
				'import_file_url'            => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-remix.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-remix.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-remix.dat',
				'import_preview_image_url'   => $demos_preview_url .  'remix.png',
				'preview_url'                => 'https://demo.wpzoom.com/inspiro-lite-remix/',
				'categories'                 => [ 'portfolio', 'creative' ],
			],
			[
				'import_id'                  => 'inspiro-lite-charity',
				'import_file_name'           => 'Charity / NGO (Lite)',
				'import_file_url'            => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-charity.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-charity.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-charity.dat',
				'import_preview_image_url'   => $demos_preview_url .  'charity.png',
				'preview_url'                => 'https://inspiro.wpzoom.com/charity/',
				'is_new'                     => true,
				'categories'                 => [ 'non-profit' ],
			],
			[
				'import_id'                  => 'inspiro-lite-events',
				'import_file_name'           => 'Events / Conference',
				'import_file_url'            => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-events.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-events.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-events.dat',
				'import_preview_image_url'   => $demos_preview_url .  'event.png',
				'preview_url'                => 'https://inspiro.wpzoom.com/event/',
				'is_new'                     => true,
				'categories'                 => [ 'business' ],
			],
			[
				'import_id'                  => 'inspiro-lite-construction',
				'import_file_name'           => 'Construction / Building',
				'import_file_url'            => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-construction.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-construction.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-construction.dat',
				'import_preview_image_url'   => $demos_preview_url .  'construction.png',
				'preview_url'                => 'https://inspiro.wpzoom.com/construction/',
				'is_new'                     => true,
				'categories'                 => [ 'construction' ],
			],
			[
				'import_id'                  => 'inspiro-lite-winery',
				'import_file_name'           => 'Winery (Lite)',
				'import_file_url'            => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-winery.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-winery.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-winery.dat',
				'import_preview_image_url'   => $demos_preview_url .  'winery.png',
				'preview_url'                => 'https://inspiro.wpzoom.com/winery/',
				'is_new'                     => true,
				'categories'                 => [ 'food-restaurant' ],
			],
			[
				'import_id'                  => 'inspiro-lite-fitness',
				'import_file_name'           => 'Gym / Fitness (Lite)',
				'import_file_url'            => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-fitness.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-fitness.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-fitness.dat',
				'import_preview_image_url'   => $demos_preview_url .  'fitness.png',
				'preview_url'                => 'https://inspiro.wpzoom.com/fitness/',
				'is_new'                     => true,
				'categories'                 => [ 'sport', 'health' ],
			],
			[
				'import_id'                  => 'inspiro-lite-freelancer',
				'import_file_name'           => 'Freelancer (One-Page)',
				'import_file_url'            => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-freelancer.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/freelancer.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-freelancer1.dat',
				'import_preview_image_url'   => $demos_preview_url .  'freelancer.png',
				'preview_url'                => 'https://demo.wpzoom.com/inspiro-lite-freelancer/',
				'categories'                 => [ 'portfolio', 'creative' ],
			],
			[
				'import_id'                  => 'inspiro-lite-freelancer-grey',
				'import_file_name'           => 'Freelancer #2 (One-Page)',
				'import_file_url'            => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-freelancer2.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/freelancer2.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-freelancer2.dat',
				'import_preview_image_url'   => $demos_preview_url .  'freelancer2.png',
				'preview_url'                => 'https://demo.wpzoom.com/inspiro-lite-freelancer-blocks/',
				'categories'                 => [ 'portfolio', 'creative' ],
			],
			[
				'import_id'                  => 'inspiro-lite-lawyer',
				'import_file_name'           => 'Lawyer / Legal Firm (Lite)',
				'import_file_url'            => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-lawyer.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-lawyer.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-lawyer.dat',
				'import_preview_image_url'   => $demos_preview_url .  'lawyer.png',
				'preview_url'                => 'https://inspiro.wpzoom.com/lawyer/',
				'type'                       => 'elementor',
				'is_new'                     => true,
				'categories'                 => [ 'business', 'legal', 'lawyer' ],
			],
			[
				'import_id'                  => 'inspiro-lite-advisory',
				'import_file_name'           => 'Consulting Company (Lite)',
				'import_file_url'            => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-advisory.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-advisory.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-advisory.dat',
				'import_preview_image_url'   => $demos_preview_url .  'advisory.png',
				'preview_url'                => 'https://inspiro.wpzoom.com/advisory/',
				'is_new'                     => true,
				'categories'                 => [ 'lawyer', 'business' ],
			],
			[
				'import_id'                  => 'inspiro-lite-medical',
				'import_file_name'           => 'Medical / Doctor (Lite)',
				'import_file_url'            => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-medical.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/medical.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-medical.dat',
				'import_preview_image_url'   => $demos_preview_url .  'medical.png',
				'preview_url'                => 'https://demo.wpzoom.com/inspiro-lite-medical/',
				'categories'                 => [ 'health' ],
			],
			[
				'import_id'                  => 'inspiro-lite-architecture',
				'import_file_name'           => 'Architecture (Lite)',
				'import_file_url'            => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-architecture.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-architecture.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-architecture.dat',
				'import_preview_image_url'   => $demos_preview_url .  'architecture.png',
				'preview_url'                => 'https://inspiro.wpzoom.com/architecture/',
				'type'                       => 'elementor',
				'is_new'                     => true,
				'categories'                 => [ 'portfolio', 'creative', 'architecture', 'construction' ],
			],
			[
				'import_id'                  => 'inspiro-lite-finance',
				'import_file_name'           => 'Finance / Tech (Lite)',
				'import_file_url'            => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-finance.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/finance.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-finance.dat',
				'import_preview_image_url'   => $demos_preview_url .  'finance.png',
				'preview_url'                => 'https://demo.wpzoom.com/inspiro-lite-finance/',
				'categories'                 => [ 'business' ],
			],
			[
				'import_id'                  => 'inspiro-lite-insurance',
				'import_file_name'           => 'Insurance Company (Lite)',
				'import_file_url'            => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-insurance.xml',
				'import_widget_file_url'     => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-insurance.wie',
				'import_customizer_file_url' => 'https://www.wpzoom.com/downloads/xml/inspiro-lite-insurance.dat',
				'import_preview_image_url'   => $demos_preview_url .  'insurance.png',
				'preview_url'                => 'https://inspiro.wpzoom.com/insurance/',
				'is_new'                     => true,
				'categories'                 => [ 'lawyer', 'business' ],
			],

		];
	}

	/**
	 * Human-readable labels for category slugs used in import_files().
	 * Filterable so other code can extend the available categories.
	 */
	public function category_labels() {
		return apply_filters( 'inspiro_starter_sites/category_labels', [
			'business'        => __( 'Business', 'inspiro-starter-sites' ),
			'portfolio'       => __( 'Portfolio', 'inspiro-starter-sites' ),
			'creative'        => __( 'Creative', 'inspiro-starter-sites' ),
            'lawyer'          => __( 'Legal / Lawyer', 'inspiro-starter-sites' ),
			'woocommerce'     => __( 'WooCommerce', 'inspiro-starter-sites' ),
			'video'           => __( 'Video', 'inspiro-starter-sites' ),
			'photography'     => __( 'Photography', 'inspiro-starter-sites' ),
			'travel'          => __( 'Travel', 'inspiro-starter-sites' ),
			'food-restaurant' => __( 'Food & Restaurant', 'inspiro-starter-sites' ),
			'health'          => __( 'Health', 'inspiro-starter-sites' ),
			'sport'           => __( 'Sport', 'inspiro-starter-sites' ),
			'non-profit'      => __( 'Non-profit', 'inspiro-starter-sites' ),
			'education'       => __( 'Education', 'inspiro-starter-sites' ),
			'construction'    => __( 'Construction', 'inspiro-starter-sites' ),
			'real-estate'     => __( 'Real Estate & Architecture', 'inspiro-starter-sites' ),
			'blog'            => __( 'Blog', 'inspiro-starter-sites' ),
			'magazine'        => __( 'Magazine', 'inspiro-starter-sites' ),
            'architecture'    => __( 'Architecture', 'inspiro-starter-sites' ),
			'automotive'      => __( 'Automotive', 'inspiro-starter-sites' ),
		] );
	}

	/**
	 * Premium demo sections for the active theme, merged with sections other
	 * plugins add. A section another callback added under the same key wins.
	 *
	 * @param array $premium_demos Sections added by other callbacks.
	 * @return array
	 */
	public function premium_demos( $premium_demos = array() ) {
		return array_merge( $this->get_premium_demos(), (array) $premium_demos );
	}

	/**
	 * This plugin's premium demo sections for the active theme.
	 *
	 * @return array
	 */
	private function get_premium_demos() {

		// Foodica (free) shows the Foodica PRO demos instead of Inspiro's.
		if ( \Inspiro\Starter_Sites\Helpers::is_foodica_lite() ) {
			return array( 'inspiro-premium' => $this->foodica_pro_demos() );
		}

		// Academica (free) shows the Academica PRO demos instead of Inspiro's.
		if ( \Inspiro\Starter_Sites\Helpers::is_academica_lite() ) {
			return array( 'inspiro-premium' => $this->academica_pro_demos() );
		}

		// Pull the list from the remote endpoint so new premium demos appear
		// automatically, without requiring a plugin update. Falls back to the
		// bundled list when the remote list can't be fetched.
		$demos = $this->get_remote_premium_demos();
		if ( empty( $demos ) ) {
			$demos = $this->get_fallback_premium_demos();
		}

		return array(
			'inspiro-premium' => array(
				'name'     => 'Inspiro Premium',
				'desc'     => __( 'Below you can view demos available in the Inspiro Premium theme. You can get access to all of them by purchasing the Premium version of the theme.', 'inspiro-starter-sites' ),
				'purchase' => 'https://www.wpzoom.com/themes/inspiro-lite/upgrade/',
				'demos'    => $demos,
			),
		);
	}

	/**
	 * Fetch the premium demos list from the remote endpoint, cached for a day.
	 *
	 * Returns an empty array on any failure (no connection, non-200, malformed
	 * JSON) so premium_demos() can fall back to the bundled list.
	 *
	 * @return array
	 */
	private function get_remote_premium_demos() {
		$cache_key = 'inspiro_starter_sites_remote_premium_demos';
		$cached    = get_transient( $cache_key );

		// A cached value (including an empty array from a recent failure) short-circuits.
		if ( false !== $cached ) {
			return is_array( $cached ) ? $cached : array();
		}

		$url = apply_filters(
			'inspiro_starter_sites/premium_demos_remote_url',
			'https://www.wpzoom.com/frame/inspiro-starter-sites.json'
		);

		$response = wp_remote_get( $url, array( 'timeout' => 10 ) );

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			// Cache the failure briefly so we don't hammer the endpoint on every page load.
			set_transient( $cache_key, array(), HOUR_IN_SECONDS );
			return array();
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( empty( $data['demos'] ) || ! is_array( $data['demos'] ) ) {
			set_transient( $cache_key, array(), HOUR_IN_SECONDS );
			return array();
		}

		$demos = array();
		foreach ( $data['demos'] as $demo ) {
			if ( empty( $demo['title'] ) || empty( $demo['demo'] ) ) {
				continue;
			}
			$demos[] = array(
				'import_file_name'         => sanitize_text_field( $demo['title'] ),
				'import_preview_image_url' => isset( $demo['image'] ) ? esc_url_raw( $demo['image'] ) : '',
				'preview_url'              => esc_url_raw( $demo['demo'] ),
			);
		}

		// Nothing usable parsed out — fall back rather than caching an empty list for a day.
		if ( empty( $demos ) ) {
			set_transient( $cache_key, array(), HOUR_IN_SECONDS );
			return array();
		}

		$ttl = apply_filters( 'inspiro_starter_sites/premium_demos_cache_ttl', DAY_IN_SECONDS );
		set_transient( $cache_key, $demos, $ttl );

		return $demos;
	}

	/**
	 * Bundled premium demos list, used as a fallback when the remote list
	 * is unavailable.
	 *
	 * @return array
	 */
	private function get_fallback_premium_demos() {
		return array(
					array(
						'import_file_name'         => 'Business / Portfolio',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro/home-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro/',
					),
					array(
						'import_file_name'         => 'Gutenberg (Block Editor)',
						'import_preview_image_url' => 'https://www.wpzoom.com/wp-content/uploads/2024/12/inspiro-pp-blocks-1.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-premium-blocks/',
					),
					array(
						'import_file_name'         => 'STUDIO*',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro/inspiro-studio/home2-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-studio/',
					),
					array(
						'import_file_name'         => 'Movies & TV Shows',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro/inspiro-movie/home-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-movie/',
					),
					array(
						'import_file_name'         => 'Eccentric',
						'import_preview_image_url' => 'https://demo.wpzoom.com/inspiro-pro-demo/wp-content/themes/inspiro-pro-select/images/default.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-eccentric/',
					),
					array(
						'import_file_name'         => 'Business',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro-pro/business/home-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-business/',
					),
					array(
						'import_file_name'         => 'Video Portfolio / Agency',
						'import_preview_image_url' => 'https://www.wpzoom.com/wp-content/uploads/2025/01/inspiro-video-1.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-video/',
					),
					array(
						'import_file_name'         => 'Agency / Business',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro/home-agency-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-agency/',
					),
					array(
						'import_file_name'         => 'Video Portfolio (Blocks)',
						'import_preview_image_url' => 'https://www.wpzoom.com/wp-content/uploads/2025/02/inspiro-video-blocks.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-video-blocks/',
					),
					array(
						'import_file_name'         => 'Video Portfolio / Agency 2',
						'import_preview_image_url' => 'https://www.wpzoom.com/wp-content/uploads/2020/04/video2.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-video2/',
					),
					array(
						'import_file_name'         => 'Green Energy',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro/inspiro-energy/home-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-energy/',
					),
					array(
						'import_file_name'         => 'Fine Dining Restaurant',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro/inspiro-fine-dining-blocks/home-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-fine-dining-blocks/',
					),
					array(
						'import_file_name'         => 'Cargo & Logistics',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro/inspiro-logistics/home-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-logistics/',
					),
					array(
						'import_file_name'         => 'Investment Startup',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro/inspiro-investment/home-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-investment/',
					),
					array(
						'import_file_name'         => 'Moving Company',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro/inspiro-moving/home-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-moving/',
					),
					array(
						'import_file_name'         => 'Dental Clinic',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro/inspiro-dental/home-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-dental/',
					),
					array(
						'import_file_name'         => 'Podcast',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro/inspiro-podcast/home-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-podcast/',
					),
					array(
						'import_file_name'         => 'Remix',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro/inspiro-remix/home-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-remix/',
					),
					array(
						'import_file_name'         => 'Persona',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro/inspiro-persona/home-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-persona/',
					),
					array(
						'import_file_name'         => 'Photography / Wedding',
						'import_preview_image_url' => 'https://www.wpzoom.com/wp-content/uploads/2016/04/photo.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-photography/',
					),
					array(
						'import_file_name'         => 'Real Estate',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro/inspiro-real-estate/home-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-real-estate/',
					),
					array(
						'import_file_name'         => 'Hotel / Real Estate',
						'import_preview_image_url' => 'https://www.wpzoom.com/wp-content/uploads/2024/11/home-hotel-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-hotel/',
					),
					array(
						'import_file_name'         => 'Gear Shop / WooCommerce',
						'import_preview_image_url' => 'https://www.wpzoom.com/wp-content/uploads/2023/07/demo-shop.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-shop/',
					),
					array(
						'import_file_name'         => 'Furniture Shop / WooCommerce',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro-pro/shop/home-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-furniture/',
					),
					array(
						'import_file_name'         => 'Construction',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro/inspiro-construction/home-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-construction/',
					),
					array(
						'import_file_name'         => 'Construction (Light)',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro/inspiro-construction-light/home-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-construction-light/',
					),
					array(
						'import_file_name'         => 'Fitness / Gym',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro-pro/fitness/fitness-home-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-fitness/',
					),
					array(
						'import_file_name'         => 'Agency / Business #2',
						'import_preview_image_url' => 'https://demo.wpzoom.com/inspiro-pro-demo/wp-content/themes/inspiro-pro-select/images/site-layout_agency-dark.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-agency2/',
					),
					array(
						'import_file_name'         => 'Finance / Tech',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro/inspiro-finance/home-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-finance/',
					),
					array(
						'import_file_name'         => 'Insurance Company',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro/inspiro-insurance/thumbs/home.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-insurance/',
					),
					array(
						'import_file_name'         => 'Lawyer / Law Firm',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro/inspiro-lawyer/thumbs/home.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-lawyer/',
					),
					array(
						'import_file_name'         => 'Jewelry Shop / WooCommerce',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro/shop2/home-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-jewelry2/',
					),
					array(
						'import_file_name'         => 'Wellness / Spa',
						'import_preview_image_url' => 'https://www.wpzoom.com/wp-content/uploads/2023/09/demo-wellness.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-wellness/',
					),
					array(
						'import_file_name'         => 'Medical / Doctor',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro/inspiro-medical/home-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-medical/',
					),
					array(
						'import_file_name'         => 'Kids Summer Camp',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro/inspiro-scout/home-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-kids/',
					),
					array(
						'import_file_name'         => 'Architecture',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro/inspiro-architecture/home-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-architecture/',
					),
					array(
						'import_file_name'         => 'Wedding Photographer',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro/wedding/home-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-wedding-photography/',
					),
					array(
						'import_file_name'         => 'Food Blog',
						'import_preview_image_url' => 'https://www.wpzoom.com/wp-content/uploads/2024/12/inspiro-recipe-1.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-recipe/',
					),
					array(
						'import_file_name'         => 'Coffee Shop',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro/inspiro-coffee/home-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-coffee-shop/',
					),
					array(
						'import_file_name'         => 'Winery',
						'import_preview_image_url' => 'https://demo.wpzoom.com/inspiro-pro-demo/wp-content/themes/inspiro-pro-select/images/site-layout_winery.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-pro-winery/',
					),
					array(
						'import_file_name'         => 'Restaurant / Café',
						'import_preview_image_url' => 'https://www.wpzoom.com/wp-content/uploads/2020/11/inspiro-restaurant-2-1.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-restaurant/',
					),
					array(
						'import_file_name'         => 'Education / University',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro/inspiro-education/thumbs/home.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-school/',
					),
					array(
						'import_file_name'         => 'Events / Conference',
						'import_preview_image_url' => 'https://www.wpzoom.com/wp-content/uploads/2019/06/inspiro-events-conference.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-event-elementor/',
					),
					array(
						'import_file_name'         => 'NowMag Magazine',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro/inspiro-nowmag/home-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-nowmag/',
					),
					array(
						'import_file_name'         => 'Magazine',
						'import_preview_image_url' => 'https://www.wpzoom.com/wp-content/uploads/2023/09/inspiro-magazine.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-magazine/',
					),
					array(
						'import_file_name'         => 'Car Rental',
						'import_preview_image_url' => 'https://www.wpzoom.com/wp-content/uploads/2023/09/inspiro-rent.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-rent/',
					),
					array(
						'import_file_name'         => 'Author / Coach',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro/inspiro-author/home-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-author/',
					),
					array(
						'import_file_name'         => 'Church',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro/inspiro-church/home-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-church/',
					),
					array(
						'import_file_name'         => 'Charity / NGO',
						'import_preview_image_url' => 'https://demo.wpzoom.com/inspiro-pro-demo/wp-content/themes/inspiro-pro-select/images/inspiro-pro-char.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-pro-charity/',
					),
					array(
						'import_file_name'         => 'Music Band (One-pager)',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro/inspiro-band/home-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-band/',
					),
					array(
						'import_file_name'         => 'Freelancer (One-pager)',
						'import_preview_image_url' => 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/inspiro/inspiro-freelancer/home-thumb.png',
						'preview_url'              => 'https://demo.wpzoom.com/inspiro-freelancer2/',
					),
		);
	}


	public function after_import_setup( $selected_import ) {
		self::fix_menu_item_parents();
		self::fix_elementor_media();

		if ( isset( $selected_import['import_id'] ) && 'foodica-lite' === $selected_import['import_id'] ) {
			self::foodica_after_import( $selected_import );
			return;
		}

		if ( isset( $selected_import['import_id'] ) && 'academica-lite' === $selected_import['import_id'] ) {
			self::academica_after_import( $selected_import );
			return;
		}

		// Assign menus to their locations.
		$main_menu = get_term_by( 'name', 'Main', 'nav_menu' );

		set_theme_mod( 'nav_menu_locations', [
				'primary' => $main_menu->term_id, // replace 'main-menu' here with the menu location identifier from register_nav_menu() function in your theme.
			]
		);

		// Assign front page and posts page (blog page).
		$front_page = self::get_page_by_title( 'Homepage' );
		$blog_page  = self::get_page_by_title( 'Blog' );

		if ( $front_page || $blog_page ) {
			update_option( 'show_on_front', 'page' );
		}
		if ( $front_page ) {
			update_option( 'page_on_front', $front_page->ID );
		}
		if ( $blog_page ) {
			update_option( 'page_for_posts', $blog_page->ID );
		}

		// Set demo layout option based on imported demo
		if ( isset( $selected_import['import_id'] ) ) {
			// Extract demo name from import_id (e.g., 'inspiro-lite-remix' -> 'remix')
			$demo_layout = '';
			
			switch ( $selected_import['import_id'] ) {
				case 'inspiro-lite-remix':
					$demo_layout = 'remix';
					break;
				case 'inspiro-lite':
					$demo_layout = 'business';
					break;
				case 'inspiro-lite-blocks':
					$demo_layout = 'business-blocks';
					break;
				case 'inspiro-lite-woo':
					$demo_layout = 'woocommerce';
					break;
				case 'inspiro-lite-medical':
					$demo_layout = 'medical';
					break;
				case 'inspiro-lite-freelancer':
					$demo_layout = 'freelancer';
					break;
				case 'inspiro-lite-freelancer-grey':
					$demo_layout = 'freelancer-grey';
					break;
				case 'inspiro-lite-finance':
					$demo_layout = 'finance';
					break;
				case 'inspiro-lite-recipe-blocks':
					$demo_layout = 'recipe';
					break;
				case 'inspiro-lite-magazine':
					$demo_layout = 'magazine';
					break;
				case 'inspiro-lite-persona':
					$demo_layout = 'persona';
					break;
                case 'inspiro-lite-energy':
                    $demo_layout = 'energy-blocks';
                    break;
				case 'inspiro-lite-photographer':
					$demo_layout = 'photographer';
					self::localize_demo_links( $selected_import );
					// The demo has no sidebar, so the header shows no menu-panel button.
					// Park the default widgets of a fresh install in Inactive Widgets.
					self::deactivate_sidebar_widgets( 'sidebar' );
					break;
				case 'inspiro-lite-landscape':
					$demo_layout = 'landscape';
					self::localize_demo_links( $selected_import );
					self::deactivate_sidebar_widgets( 'sidebar' );
					break;
				case 'inspiro-lite-boutique':
					$demo_layout = 'boutique';
					self::localize_demo_links( $selected_import );
					self::deactivate_sidebar_widgets( 'sidebar' );
					self::setup_woocommerce_demo();
					break;
				case 'inspiro-lite-travel':
					$demo_layout = 'travel';
					self::localize_demo_links( $selected_import );
					self::localize_elementor_links( $selected_import );
					self::deactivate_sidebar_widgets( 'sidebar' );
					// The posts page is called Journal, not Blog.
					$journal = self::get_page_by_title( 'Journal' );
					if ( $journal ) {
						update_option( 'show_on_front', 'page' );
						update_option( 'page_for_posts', $journal->ID );
					}
					// The booking and contact forms are embedded with [wpzf_form id="…"] in the Elementor data.
					self::remap_form_shortcodes( array( 61 => 'booking-request', 62 => 'contact-form' ) );
					break;
				case 'inspiro-lite-education':
					$demo_layout = 'education';
					self::localize_demo_links( $selected_import );
					self::localize_elementor_links( $selected_import );
					self::deactivate_sidebar_widgets( 'sidebar' );
					foreach ( array( 'blog-sidebar', 'footer_1', 'footer_2', 'footer_3', 'footer_4' ) as $sidebar_id ) {
						self::keep_imported_widgets_only( $sidebar_id );
					}
					// The posts page is called Journal, not Blog.
					$journal = self::get_page_by_title( 'Journal' );
					if ( $journal ) {
						update_option( 'show_on_front', 'page' );
						update_option( 'page_for_posts', $journal->ID );
					}
					// The Contact page embeds the enrol form with [wpzf_form id="…"] in the Elementor data.
					self::remap_form_shortcodes( array( 24 => 'enrol-form' ) );
					break;
				case 'inspiro-lite-personal-blog':
					$demo_layout = 'personal-blog';
					self::localize_demo_links( $selected_import );
					self::deactivate_sidebar_widgets( 'sidebar' );
					// A fresh install puts WordPress's default Archives and Categories widgets in the blog sidebar.
					self::keep_imported_widgets_only( 'blog-sidebar' );
					// The Contact and Newsletter pages embed the forms with the Form block (formId = demo post ID).
					self::remap_form_blocks( array( 20 => 'contact-form', 21 => 'newsletter-form' ) );
					break;
				case 'inspiro-lite-travel-blog':
					$demo_layout = 'travel-blog';
					self::localize_demo_links( $selected_import );
					self::deactivate_sidebar_widgets( 'sidebar' );
					foreach ( array( 'blog-sidebar', 'footer_1', 'footer_2', 'footer_3', 'footer_4' ) as $sidebar_id ) {
						self::keep_imported_widgets_only( $sidebar_id );
					}
					self::remap_form_blocks( array( 26 => 'contact-form' ) );
					// The blog is the home page: the demo has no "Homepage" page.
					update_option( 'show_on_front', 'posts' );
					update_option( 'page_on_front', 0 );
					update_option( 'page_for_posts', 0 );
					break;
				// Add more demo mappings as needed
			}
			
			if ( ! empty( $demo_layout ) ) {
				update_option( 'inspiro_demo_layout', $demo_layout );
			}
		}

		if ( did_action( 'elementor/loaded' ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}

	}

	/**
	 * Move every widget in a sidebar to Inactive Widgets, so nothing is deleted.
	 *
	 * @param string $sidebar_id Sidebar ID.
	 */
	/**
	 * Point links that still target the live demo at the importing site.
	 *
	 * Block demos are built on a subsite (e.g. https://inspiro.wpzoom.com/landscape/), so their
	 * content links either to that full URL or to its path ("/landscape/contact/"). The WXR
	 * importer only remaps attachment URLs, so rewrite both forms of href to home_url().
	 *
	 * @param array $selected_import The imported demo's registry entry (needs preview_url).
	 */
	public static function localize_demo_links( $selected_import ) {
		global $wpdb;
		if ( empty( $selected_import['preview_url'] ) ) {
			return;
		}
		$demo_url  = trailingslashit( $selected_import['preview_url'] );
		$demo_path = wp_parse_url( $demo_url, PHP_URL_PATH );
		$home      = trailingslashit( home_url() );
		if ( $demo_url === $home ) {
			return;
		}
		$pairs = array( 'href="' . $demo_url => 'href="' . $home );
		if ( $demo_path && '/' !== $demo_path ) {
			$pairs[ 'href="' . $demo_path ] = 'href="' . $home;
		}
		$ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ( 'page', 'post', 'portfolio_item', 'wp_block' ) AND post_status = 'publish'" );
		foreach ( $ids as $id ) {
			$content = get_post_field( 'post_content', $id, 'raw' );
			$new     = strtr( $content, $pairs );
			if ( $new !== $content ) {
				$wpdb->update( $wpdb->posts, array( 'post_content' => $new ), array( 'ID' => $id ) );
				clean_post_cache( $id );
			}
		}
		// Footer text widgets link to the demo too.
		$widgets = get_option( 'widget_text', array() );
		$changed = false;
		foreach ( $widgets as $k => $w ) {
			if ( is_array( $w ) && ! empty( $w['text'] ) ) {
				$new = strtr( $w['text'], $pairs );
				if ( $new !== $w['text'] ) { $widgets[ $k ]['text'] = $new; $changed = true; }
			}
		}
		if ( $changed ) { update_option( 'widget_text', $widgets ); }
		// Block widgets (e.g. a sidebar "About" box with a link).
		$blocks  = get_option( 'widget_block', array() );
		$changed = false;
		foreach ( $blocks as $k => $w ) {
			if ( is_array( $w ) && ! empty( $w['content'] ) ) {
				$new = strtr( $w['content'], $pairs );
				if ( $new !== $w['content'] ) { $blocks[ $k ]['content'] = $new; $changed = true; }
			}
		}
		if ( $changed ) { update_option( 'widget_block', $blocks ); }
		// Images in block widgets (e.g. a sidebar "About me" photo) still point at the demo's uploads folder.
		// The importer may rename the file (photo-scaled.jpg becomes photo-scaled-1.jpg), so each image is
		// matched to the imported attachment by its base file name.
		$uploads_re = '#' . preg_quote( $demo_url, '#' ) . 'wp-content/uploads/(?:sites/\\d+/)?[^"\'\\s)]+#';
		$blocks     = get_option( 'widget_block', array() );
		$changed    = false;
		foreach ( $blocks as $k => $w ) {
			if ( ! is_array( $w ) || empty( $w['content'] ) || ! preg_match( $uploads_re, $w['content'] ) ) {
				continue;
			}
			$blocks[ $k ]['content'] = preg_replace_callback(
				$uploads_re,
				function ( $m ) use ( $wpdb ) {
					$base = pathinfo( wp_parse_url( $m[0], PHP_URL_PATH ), PATHINFO_FILENAME );
					$base = preg_replace( '/(-\\d+x\\d+|-scaled)+$/', '', $base );
					$id   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value LIKE %s ORDER BY post_id DESC LIMIT 1", '%' . $wpdb->esc_like( '/' . $base ) . '%' ) );
					return $id ? wp_get_attachment_url( $id ) : $m[0];
				},
				$w['content']
			);
			$changed = true;
		}
		if ( $changed ) { update_option( 'widget_block', $blocks ); }
		// Theme mods (topbar text, pre-footer button URL) and custom menu links hold plain demo URLs.
		$url_pairs = array( $demo_url => $home );
		foreach ( (array) get_theme_mods() as $mod => $value ) {
			if ( is_string( $value ) && false !== strpos( $value, $demo_url ) ) {
				set_theme_mod( $mod, strtr( $value, $url_pairs ) );
			}
		}
		$items = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_menu_item_url' AND meta_value LIKE %s", $wpdb->esc_like( $demo_url ) . '%' ) );
		foreach ( $items as $item ) {
			update_post_meta( $item->post_id, '_menu_item_url', strtr( $item->meta_value, $url_pairs ) );
		}
	}

	/**
	 * Point imported menu items at their imported parents.
	 *
	 * The WXR importer copies _menu_item_menu_item_parent unchanged (the demo's IDs), so a nested
	 * menu only survived when the IDs happened to line up. The importer records original => new IDs
	 * of the menu items in a transient while it runs (InspiroStarterSitesImporter::track_post()).
	 */
	public static function fix_menu_item_parents() {
		$map = get_transient( 'inspiro_starter_sites_import_menu_item_map' );
		if ( empty( $map ) || ! is_array( $map ) ) {
			return;
		}
		foreach ( $map as $new_id ) {
			$parent = (int) get_post_meta( $new_id, '_menu_item_menu_item_parent', true );
			if ( $parent && isset( $map[ $parent ] ) ) {
				update_post_meta( $new_id, '_menu_item_menu_item_parent', (string) $map[ $parent ] );
			}
		}
		delete_transient( 'inspiro_starter_sites_import_menu_item_map' );
	}

	/**
	 * Point images in Elementor pages at the imported attachments.
	 *
	 * Elementor keeps each image as {id, url} and renders it by ID, but the WXR importer leaves
	 * _elementor_data untouched, so on a new site the demo's IDs show other attachments or nothing.
	 * The importer records original => new attachment IDs while it runs (track_post()); every media
	 * value (an array with id and an uploads url) gets the new ID and its URL. Images whose attachment
	 * was not imported keep loading from the demo.
	 */
	public static function fix_elementor_media() {
		global $wpdb;
		$map = get_transient( 'inspiro_starter_sites_import_attachment_map' );
		if ( empty( $map ) || ! is_array( $map ) ) {
			return;
		}
		$relink = function ( $node ) use ( &$relink, $map ) {
			if ( ! is_array( $node ) ) {
				return $node;
			}
			if ( isset( $node['id'], $node['url'] ) && is_scalar( $node['id'] ) && is_string( $node['url'] ) && false !== strpos( $node['url'], '/wp-content/uploads/' ) && isset( $map[ (int) $node['id'] ] ) ) {
				$url = wp_get_attachment_url( $map[ (int) $node['id'] ] );
				if ( $url ) {
					$node['id']  = $map[ (int) $node['id'] ];
					$node['url'] = $url;
				}
				return $node;
			}
			foreach ( $node as $key => $value ) {
				$node[ $key ] = $relink( $value );
			}
			return $node;
		};
		$rows = $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_elementor_data'" );
		foreach ( $rows as $row ) {
			if ( ! get_post_meta( $row->post_id, '_inspiro_starter_sites_importer_imported_post', true ) ) {
				continue;
			}
			$data = json_decode( $row->meta_value, true );
			if ( ! is_array( $data ) ) {
				continue;
			}
			$new = $relink( $data );
			if ( $new !== $data ) {
				update_post_meta( $row->post_id, '_elementor_data', wp_slash( wp_json_encode( $new ) ) );
			}
		}
		if ( class_exists( '\\Elementor\\Plugin' ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}
	}

	/**
	 * Move every widget in a sidebar that this import did not add to Inactive Widgets (nothing is deleted).
	 *
	 * @param string $sidebar_id Sidebar ID.
	 */
	public static function keep_imported_widgets_only( $sidebar_id ) {
		$imported = (array) get_option( 'inspiro_starter_sites_imported_widgets', array() );
		$sidebars = get_option( 'sidebars_widgets', array() );
		if ( empty( $imported ) || empty( $sidebars[ $sidebar_id ] ) || ! is_array( $sidebars[ $sidebar_id ] ) ) {
			return;
		}
		$other = array_values( array_diff( $sidebars[ $sidebar_id ], $imported ) );
		if ( ! $other ) {
			return;
		}
		$sidebars[ $sidebar_id ]            = array_values( array_intersect( $sidebars[ $sidebar_id ], $imported ) );
		$sidebars['wp_inactive_widgets'] = array_merge( (array) ( $sidebars['wp_inactive_widgets'] ?? array() ), $other );
		update_option( 'sidebars_widgets', $sidebars );
	}

	/**
	 * Point WPZOOM Forms "Form" blocks ({"formId":"…"}) in post content at the imported forms.
	 *
	 * @param array $map Demo form ID => post_name of the form.
	 */
	public static function remap_form_blocks( $map ) {
		global $wpdb;
		$pairs = array();
		foreach ( $map as $old_id => $slug ) {
			$form = get_posts( array( 'post_type' => 'wpzf-form', 'name' => $slug, 'post_status' => 'any', 'numberposts' => 1 ) );
			if ( $form && (int) $form[0]->ID !== (int) $old_id ) {
				$pairs[ '"formId":"' . (int) $old_id . '"' ] = '"formId":"' . (int) $form[0]->ID . '"';
			}
		}
		if ( ! $pairs ) { return; }
		$rows = $wpdb->get_results( "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_type = 'page' AND post_content LIKE '%wpzoom-forms/form-block%'" );
		foreach ( $rows as $row ) {
			$new = strtr( $row->post_content, $pairs );
			if ( $new !== $row->post_content ) {
				$wpdb->update( $wpdb->posts, array( 'post_content' => $new ), array( 'ID' => $row->ID ) );
				clean_post_cache( $row->ID );
			}
		}
	}

	/**
	 * Point [wpzf_form id="…"] shortcodes in Elementor page data at the imported forms.
	 *
	 * The WXR importer gives the forms new IDs, so the shortcodes written on the demo site
	 * would point at whatever post has that ID here. $map is demo form ID => form slug.
	 *
	 * @param array $map Demo form ID => post_name of the form.
	 */
	public static function remap_form_shortcodes( $map ) {
		global $wpdb;
		$pairs = array();
		foreach ( $map as $old_id => $slug ) {
			$form = get_posts( array( 'post_type' => 'wpzf-form', 'name' => $slug, 'post_status' => 'any', 'numberposts' => 1 ) );
			if ( $form && (int) $form[0]->ID !== (int) $old_id ) {
				$pairs[ '[wpzf_form id=\\"' . (int) $old_id . '\\"]' ] = '[wpzf_form id=\\"' . (int) $form[0]->ID . '\\"]';
			}
		}
		if ( ! $pairs ) { return; }
		$rows = $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_elementor_data' AND meta_value LIKE '%wpzf_form%'" );
		foreach ( $rows as $row ) {
			$new = strtr( $row->meta_value, $pairs );
			if ( $new !== $row->meta_value ) {
				$wpdb->update( $wpdb->postmeta, array( 'meta_value' => $new ), array( 'post_id' => $row->post_id, 'meta_key' => '_elementor_data' ) );
				clean_post_cache( $row->post_id );
			}
		}
	}

	/**
	 * Same as localize_demo_links() for pages built with Elementor: the links live in the
	 * _elementor_data meta (JSON, slashes escaped). Media URLs are left alone, so images and
	 * videos keep loading from the demo site, like the other Elementor demos.
	 *
	 * @param array $selected_import The demo entry (needs preview_url).
	 */
	public static function localize_elementor_links( $selected_import ) {
		global $wpdb;
		if ( empty( $selected_import['preview_url'] ) ) {
			return;
		}
		$demo_url = trailingslashit( $selected_import['preview_url'] );
		$home     = trailingslashit( home_url() );
		if ( $demo_url === $home ) {
			return;
		}
		$escaped_demo = str_replace( '/', '\\/', $demo_url );
		$escaped_home = str_replace( '/', '\\/', $home );
		$rows = $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_elementor_data'" );
		foreach ( $rows as $row ) {
			$new = preg_replace( '#' . preg_quote( $escaped_demo, '#' ) . '(?!wp-content\\\\/)#', $escaped_home, $row->meta_value );
			if ( null !== $new && $new !== $row->meta_value ) {
				$wpdb->update( $wpdb->postmeta, array( 'meta_value' => $new ), array( 'post_id' => $row->post_id, 'meta_key' => '_elementor_data' ) );
				clean_post_cache( $row->post_id );
			}
		}
	}

	/**
	 * Finish a WooCommerce demo built on a subsite.
	 *
	 * The demo's XML leaves out WooCommerce's own pages: WooCommerce creates Shop, Cart, Checkout and
	 * My account when it is activated, before the content import. This puts Shop first and Cart last
	 * in the "Main" menu, relinks product gallery images (the WXR importer remaps featured images but
	 * not _product_image_gallery; the demo stores the photos' Pexels ids in _bq_gallery_px and each
	 * photo's id in _bq_px), and builds the product lookup table that sorting (bestsellers, price) and
	 * lookups by SKU read, since imported products only have the values in post meta.
	 */
	public static function setup_woocommerce_demo() {
		if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'wc_get_page_id' ) ) {
			return;
		}
		if ( wc_get_page_id( 'shop' ) < 1 || ! get_post( wc_get_page_id( 'shop' ) ) ) {
			\WC_Install::create_pages();
		}

		$menu = get_term_by( 'name', 'Main', 'nav_menu' );
		if ( $menu ) {
			$items  = wp_get_nav_menu_items( $menu->term_id );
			$items  = $items ? $items : array();
			$linked = array_map( 'intval', wp_list_pluck( $items, 'object_id' ) );
			$shop   = wc_get_page_id( 'shop' );
			$cart   = wc_get_page_id( 'cart' );
			if ( $shop > 0 && ! in_array( $shop, $linked, true ) ) {
				foreach ( $items as $item ) {
					wp_update_post( array( 'ID' => $item->ID, 'menu_order' => (int) $item->menu_order + 1 ) );
				}
				wp_update_nav_menu_item( $menu->term_id, 0, array( 'menu-item-object-id' => $shop, 'menu-item-object' => 'page', 'menu-item-type' => 'post_type', 'menu-item-status' => 'publish', 'menu-item-position' => 1 ) );
			}
			if ( $cart > 0 && ! in_array( $cart, $linked, true ) ) {
				wp_update_nav_menu_item( $menu->term_id, 0, array( 'menu-item-object-id' => $cart, 'menu-item-object' => 'page', 'menu-item-type' => 'post_type', 'menu-item-status' => 'publish', 'menu-item-position' => 0 ) );
			}
		}

		$products = get_posts( array( 'post_type' => 'product', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => '_bq_gallery_px' ) );
		foreach ( $products as $product_id ) {
			$ids = array();
			foreach ( explode( ',', (string) get_post_meta( $product_id, '_bq_gallery_px', true ) ) as $pexels_id ) {
				$found = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_bq_px', 'meta_value' => trim( $pexels_id ) ) );
				if ( $found ) {
					$ids[] = (int) $found[0];
				}
			}
			if ( $ids ) {
				update_post_meta( $product_id, '_product_image_gallery', implode( ',', $ids ) );
			}
		}

		// Imported products have no lookup rows yet. Do what WooCommerce's "Regenerate the product lookup
		// tables" tool does, but now rather than through the background queue: one row per product,
		// then each column filled from post meta.
		global $wpdb;
		if ( function_exists( 'wc_update_product_lookup_tables_column' ) && ! empty( $wpdb->wc_product_meta_lookup ) ) {
			$wpdb->query( "INSERT IGNORE INTO {$wpdb->wc_product_meta_lookup} (`product_id`) SELECT ID FROM {$wpdb->posts} WHERE post_type IN ('product', 'product_variation')" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			foreach ( array( 'min_max_price', 'stock_quantity', 'sku', 'stock_status', 'total_sales', 'downloadable', 'virtual', 'onsale', 'tax_class', 'tax_status' ) as $column ) {
				wc_update_product_lookup_tables_column( $column );
			}
		}
		if ( function_exists( 'wc_delete_product_transients' ) ) {
			wc_delete_product_transients();
		}
	}

	public static function deactivate_sidebar_widgets( $sidebar_id ) {
		$sidebars = get_option( 'sidebars_widgets', array() );
		if ( empty( $sidebars[ $sidebar_id ] ) || ! is_array( $sidebars[ $sidebar_id ] ) ) {
			return;
		}
		$inactive                        = isset( $sidebars['wp_inactive_widgets'] ) && is_array( $sidebars['wp_inactive_widgets'] ) ? $sidebars['wp_inactive_widgets'] : array();
		$sidebars['wp_inactive_widgets'] = array_merge( $inactive, $sidebars[ $sidebar_id ] );
		$sidebars[ $sidebar_id ]         = array();
		update_option( 'sidebars_widgets', $sidebars );
	}

	public static function get_page_by_title( $page_title ) {

		// Prefer slug lookup — it's how the WXR importer identifies the page
		// (e.g. Homepage → 'homepage'), and avoids matching against any
		// stale starter-content page with the same title.
		$slug = sanitize_title( $page_title );
		$page = get_page_by_path( $slug );
		if ( $page ) {
			return $page;
		}

		$posts = get_posts(
			array(
				'post_type'              => 'page',
				'title'                  => $page_title,
				'post_status'            => 'publish',
				'numberposts'            => 1,
				'update_post_term_cache' => false,
				'update_post_meta_cache' => false,
				'orderby'                => 'post_date ID',
				'order'                  => 'ASC',
			)
		);

		return ! empty( $posts ) ? $posts[0] : null;
	}


	/**
	 * Foodica (free) demos.
	 *
	 * @param string $demos_preview_url URL of the bundled preview images.
	 * @return array
	 */
	public function foodica_import_files( $demos_preview_url ) {
		return [
			[
				'import_id'                => 'foodica-lite',
				'import_file_name'         => 'Food Blog (Foodica Lite)',
				'import_file_url'          => 'https://www.wpzoom.com/downloads/xml/foodica-lite.xml',
				'import_widget_file_url'   => 'https://www.wpzoom.com/downloads/xml/foodica-lite.wie',
				'import_preview_image_url' => $demos_preview_url . 'foodica-lite.png',
				'preview_url'              => 'https://demo.wpzoom.com/foodica-lite/',
				'categories'               => [ 'food-restaurant', 'blog' ],
			],
		];
	}

	/**
	 * Foodica PRO demos, shown below the free demo with a PRO badge, a View Demo
	 * button and a link to Foodica PRO.
	 *
	 * @return array
	 */
	public function foodica_pro_demos() {
		$thumbs = 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/foodica/';

		return array(
			'name'          => 'Foodica PRO',
			'title'         => __( 'Foodica PRO Demos', 'inspiro-starter-sites' ),
			'desc'          => __( 'More homepage layouts, available in Foodica PRO, with a one-click demo importer, Elementor support and more theme options.', 'inspiro-starter-sites' ),
			'purchase'      => 'https://www.wpzoom.com/themes/foodica/',
			'utm_medium'    => 'foodica-lite',
			'badge'         => __( 'PRO', 'inspiro-starter-sites' ),
			'unlock_label'  => __( 'Get Foodica PRO', 'inspiro-starter-sites' ),
			'preview_label' => __( 'View Demo', 'inspiro-starter-sites' ),
			'demos'         => array(
				array(
					'import_file_name'         => 'Modern Blocks',
					'desc'                     => __( 'Modern block-based layout with ready-to-use patterns for a rich, structured homepage.', 'inspiro-starter-sites' ),
					'import_preview_image_url' => $thumbs . 'modern/home-thumb.png',
					'preview_url'              => 'https://demo.wpzoom.com/foodica-modern/',
					'types'                    => array( 'blocks' ),
				),
				array(
					'import_file_name'         => 'Minimal',
					'desc'                     => __( 'Clean, editorial-style design with a fully customizable homepage built with the Block Editor.', 'inspiro-starter-sites' ),
					'import_preview_image_url' => $thumbs . 'minimal/thumbs/home-thumb.png',
					'preview_url'              => 'https://demo.wpzoom.com/foodica-minimal/',
					'types'                    => array( 'blocks' ),
				),
				array(
					'import_file_name'         => 'Classic',
					'desc'                     => __( 'Classic widget-based layout with a Featured Slider, Featured Categories and Recent Posts.', 'inspiro-starter-sites' ),
					'import_preview_image_url' => $thumbs . 'home-thumb.png',
					'preview_url'              => 'https://demo.wpzoom.com/foodica/',
					'types'                    => array( 'elementor', 'blocks' ),
				),
				array(
					'import_file_name'         => 'Blocks',
					'desc'                     => __( 'Block-based homepage made with ready-to-use patterns.', 'inspiro-starter-sites' ),
					'import_preview_image_url' => $thumbs . 'blocks/blocks-home-thumb.png',
					'preview_url'              => 'https://demo.wpzoom.com/foodica-blocks/',
					'types'                    => array( 'blocks' ),
				),
			),
		);
	}

	/**
	 * Academica PRO demos, listed as an upsell below the free Academica demo.
	 *
	 * @return array
	 */
	public function academica_pro_demos() {
		$thumbs = 'https://wpzoom.s3.us-east-1.amazonaws.com/elementor/templates/assets/thumbs/';

		return array(
			'name'          => 'Academica PRO',
			'title'         => __( 'Academica PRO Demos', 'inspiro-starter-sites' ),
			'desc'          => __( 'More school website designs, available in Academica PRO, with a one-click demo importer, Elementor support and more theme options.', 'inspiro-starter-sites' ),
			'purchase'      => 'https://www.wpzoom.com/themes/academica/',
			'utm_medium'    => 'academica-lite',
			'badge'         => __( 'PRO', 'inspiro-starter-sites' ),
			'unlock_label'  => __( 'Get Academica PRO', 'inspiro-starter-sites' ),
			'preview_label' => __( 'View Demo', 'inspiro-starter-sites' ),
			'demos'         => array(
				array(
					'import_file_name'         => 'Blocks',
					'desc'                     => __( 'Block-based school website with Academics, About and Contact pages built from ready-made patterns.', 'inspiro-starter-sites' ),
					'import_preview_image_url' => $thumbs . 'academica-pro-blocks/home-thumb.png',
					'preview_url'              => 'https://demo.wpzoom.com/academica-pro-blocks/',
					'types'                    => array( 'blocks' ),
				),
				array(
					'import_file_name'         => 'Elementor',
					'desc'                     => __( 'Homepage, About and Blog pages designed with Elementor, easy to edit visually.', 'inspiro-starter-sites' ),
					'import_preview_image_url' => $thumbs . 'academica/home-thumb.png',
					'preview_url'              => 'https://demo.wpzoom.com/academica-pro-elementor/',
					'types'                    => array( 'elementor' ),
				),
				array(
					'import_file_name'         => 'Classic',
					'desc'                     => __( 'Classic widget-based layout with a featured slider, two homepage versions and a blog.', 'inspiro-starter-sites' ),
					'import_preview_image_url' => $thumbs . 'academica/default-thumb.png',
					'preview_url'              => 'https://demo.wpzoom.com/academica-pro-3/',
					'types'                    => array( 'blocks' ),
				),
			),
		);
	}

	/**
	 * Settings after a Foodica (free) demo import: menus, homepage, slider, links, forms, widgets.
	 *
	 * @param array $selected_import The imported demo.
	 */
	public static function foodica_after_import( $selected_import ) {
		// Menus to theme locations (Foodica registers secondary/primary/mobile/tertiary).
		$locations = array();
		foreach ( array( 'primary' => 'Main', 'mobile' => 'Main', 'secondary' => 'top', 'tertiary' => 'footer' ) as $location => $menu_name ) {
			$menu = get_term_by( 'name', $menu_name, 'nav_menu' );
			if ( $menu ) {
				$locations[ $location ] = $menu->term_id;
			}
		}
		if ( $locations ) {
			set_theme_mod( 'nav_menu_locations', array_merge( (array) get_theme_mod( 'nav_menu_locations', array() ), $locations ) );

			// Custom links point at the demo site ("Home", and section links such as
			// /about/#mission): keep the path and anchor, swap the demo address for this site's.
			$demo_url = trailingslashit( (string) ( $selected_import['preview_url'] ?? '' ) );
			foreach ( array_unique( $locations ) as $menu_id ) {
				foreach ( (array) wp_get_nav_menu_items( $menu_id ) as $item ) {
					$url = (string) $item->url;
					if ( 'custom' !== $item->type || 0 !== strpos( $url, 'https://demo.wpzoom.com/' ) ) {
						continue;
					}
					$path = '/' !== $demo_url && 0 === strpos( $url, $demo_url ) ? substr( $url, strlen( $demo_url ) ) : '';
					update_post_meta( $item->ID, '_menu_item_url', esc_url_raw( home_url( '/' . $path ) ) );
				}
			}
		}

		// The homepage shows the latest posts, with the slider on top.
		update_option( 'show_on_front', 'posts' );
		update_option( 'page_on_front', 0 );
		update_option( 'page_for_posts', 0 );

		// Jetpack Featured Content: the slider shows the posts tagged "featured" (used once Jetpack is active).
		$tag = get_term_by( 'slug', 'featured', 'post_tag' );
		update_option( 'featured-content', array(
			'tag-id'    => $tag ? (int) $tag->term_id : 0,
			'tag-name'  => 'featured',
			'hide-tag'  => 1,
			'show-all'  => 0,
		) );

		self::localize_demo_links( $selected_import );

		// A fresh install puts WordPress's default widgets in the sidebar; keep only the demo's.
		foreach ( array( 'sidebar-1', 'footer_1', 'footer_2', 'footer_3', 'footer_4', 'header_social' ) as $sidebar_id ) {
			self::keep_imported_widgets_only( $sidebar_id );
		}

		// The Contact page embeds the form with the Form block (formId = demo post ID).
		self::remap_form_blocks( array( 6151 => 'example-form' ) );

		// The demo's Additional CSS is imported as the "foodica" custom_css post. WordPress remembers
		// "no custom CSS" (-1) once any page has been viewed, so point the theme at it, unless the
		// site already has its own Additional CSS.
		$css_id  = (int) get_theme_mod( 'custom_css_post_id' );
		$own_css = $css_id > 0 && get_post( $css_id ) && '' !== trim( (string) get_post_field( 'post_content', $css_id ) );
		if ( ! $own_css ) {
			$css_posts = get_posts( array(
				'post_type'   => 'custom_css',
				'name'        => get_stylesheet(),
				'post_status' => 'publish',
				'numberposts' => 1,
			) );
			if ( $css_posts ) {
				set_theme_mod( 'custom_css_post_id', $css_posts[0]->ID );
			}
		}
	}

	/**
	 * Academica (free) demos.
	 *
	 * @param string $demos_preview_url URL of the bundled preview images.
	 * @return array
	 */
	public function academica_import_files( $demos_preview_url ) {
		return [
			[
				'import_id'                => 'academica-lite',
				'import_file_name'         => 'College (Academica Lite)',
				'import_file_url'          => 'https://www.wpzoom.com/downloads/xml/academica-lite.xml',
				'import_widget_file_url'   => 'https://www.wpzoom.com/downloads/xml/academica-lite.wie',
				'import_preview_image_url' => $demos_preview_url . 'academica-lite.png',
				'preview_url'              => 'https://demo.wpzoom.com/academica/',
				'categories'               => [ 'education', 'business' ],
			],
		];
	}

	/**
	 * Settings after an Academica (free) demo import: menus, homepage, links, widgets.
	 *
	 * @param array $selected_import The imported demo.
	 */
	public static function academica_after_import( $selected_import ) {
		// Menus to theme locations, by the demo's menu names.
		$locations = array();
		// Academica 3.0+ has two menu locations; footer links and social icons are footer widgets.
		foreach ( array( 'primary' => 'Main Menu', 'footer' => 'Footer Menu' ) as $location => $menu_name ) {
			$menu = get_term_by( 'name', $menu_name, 'nav_menu' );
			if ( $menu ) {
				$locations[ $location ] = $menu->term_id;
			}
		}
		if ( $locations ) {
			set_theme_mod( 'nav_menu_locations', array_merge( (array) get_theme_mod( 'nav_menu_locations', array() ), $locations ) );

			// Custom links point at the demo site ("Home", and section links such as
			// /about/#mission): keep the path and anchor, swap the demo address for this site's.
			$demo_url = trailingslashit( (string) ( $selected_import['preview_url'] ?? '' ) );
			foreach ( array_unique( $locations ) as $menu_id ) {
				foreach ( (array) wp_get_nav_menu_items( $menu_id ) as $item ) {
					$url = (string) $item->url;
					if ( 'custom' !== $item->type || 0 !== strpos( $url, 'https://demo.wpzoom.com/' ) ) {
						continue;
					}
					$path = '/' !== $demo_url && 0 === strpos( $url, $demo_url ) ? substr( $url, strlen( $demo_url ) ) : '';
					update_post_meta( $item->ID, '_menu_item_url', esc_url_raw( home_url( '/' . $path ) ) );
				}
			}
		}

		// Static homepage (built from the theme's patterns) and the News page for posts.
		$home = get_page_by_path( 'home' );
		$news = get_page_by_path( 'news' );
		if ( $home ) {
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', $home->ID );
		}
		if ( $news ) {
			update_option( 'page_for_posts', $news->ID );
		}

		self::localize_demo_links( $selected_import );

		// The Contact page embeds the WPZOOM Forms contact form (formId = demo post ID).
		self::remap_form_blocks( array( 60 => 'contact-form' ) );

		// Pattern images (e.g. the hero photo) are files in the theme: load them from
		// this site's copy of Academica, not from the demo site.
		global $wpdb;
		$demo_theme  = trailingslashit( $selected_import['preview_url'] ) . 'wp-content/themes/academica/';
		$local_theme = trailingslashit( get_template_directory_uri() );
		$ids         = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ( 'page', 'post', 'wp_block' ) AND post_status = 'publish'" );
		foreach ( $ids as $id ) {
			$content = get_post_field( 'post_content', $id, 'raw' );
			$new     = str_replace( $demo_theme, $local_theme, $content );
			if ( $new !== $content ) {
				$wpdb->update( $wpdb->posts, array( 'post_content' => $new ), array( 'ID' => $id ) );
				clean_post_cache( $id );
			}
		}

		// A fresh install puts WordPress's (and the theme's) default widgets in the sidebars
		// and the four footer columns; keep only the demo's.
		foreach ( array( 'sidebar-1', 'sidebar-2', 'footer-brand', 'footer-2', 'sidebar-3', 'footer-4' ) as $sidebar_id ) {
			self::keep_imported_widgets_only( $sidebar_id );
		}
		// The demo uses the footer widget columns, not the older footer layout.
		remove_theme_mod( 'academica_footer_fallback' );
	}

	/**
	 * Import page for Foodica (free): under Appearance, called "Import Demo".
	 *
	 * @param array $setup Default page setup.
	 * @return array
	 */
	public function foodica_menu( $setup ) {
		return array_merge( (array) $setup, array(
			'parent_slug' => 'themes.php',
			'page_title'  => esc_html__( 'Import Demo', 'inspiro-starter-sites' ),
			'menu_title'  => esc_html__( 'Import Demo', 'inspiro-starter-sites' ),
			'capability'  => 'manage_options',
			'menu_slug'   => 'inspiro-starter-sites',
		) );
	}

	/*
	 * Register new menu for the demo importer
	*/
	public function new_menu() {
		
		return array(
			'parent_slug' => 'inspiro',
			'page_title'  => esc_html__( 'Import Demo', 'inspiro-starter-sites' ),
			'menu_title'  => esc_html__( 'Import Demo', 'inspiro-starter-sites' ),
			'capability'  => 'manage_options',
			'menu_slug'   => 'inspiro-demo',
		);
	}


}

Inspiro_Starter_Sites_Importer_Setup::get_instance();
