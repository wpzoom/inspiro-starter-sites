# Inspiro Starter Sites

Import starter templates with Gutenberg Blocks, Elementor, and WooCommerce to create a new website in just a few clicks.

[![WordPress Plugin Version](https://img.shields.io/wordpress/plugin/v/inspiro-starter-sites)](https://wordpress.org/plugins/inspiro-starter-sites/)
[![WordPress Plugin Rating](https://img.shields.io/wordpress/plugin/stars/inspiro-starter-sites)](https://wordpress.org/plugins/inspiro-starter-sites/)
[![WordPress Plugin Downloads](https://img.shields.io/wordpress/plugin/dt/inspiro-starter-sites)](https://wordpress.org/plugins/inspiro-starter-sites/)
[![License](https://img.shields.io/badge/license-GPL--2.0%2B-blue.svg)](https://www.gnu.org/licenses/gpl-2.0.html)

## Description

**Inspiro Starter Sites** is a free plugin designed to simplify the process of building a website with the [Inspiro Lite](https://wordpress.org/themes/inspiro/) theme. It provides access to a library of 19 professionally designed starter templates.

Whether you're creating a blog, an online store, or a portfolio, Inspiro Starter Sites helps you get started with a professional design.

## Available Demos

| Demo | Preview |
|------|---------|
| **Business / Portfolio** | [View Demo](https://demo.wpzoom.com/inspiro-lite-blocks/) |
| **Business (Elementor)** | [View Demo](https://demo.wpzoom.com/inspiro-lite/) |
| **Business** | [View Demo](https://inspiro.wpzoom.com/business/) |
| **Video Production** | [View Demo](https://inspiro.wpzoom.com/video/) |
| **Green Energy** | [View Demo](https://inspiro.wpzoom.com/energy/) |
| **Charity / NGO** | [View Demo](https://inspiro.wpzoom.com/charity/) |
| **Events / Conference** | [View Demo](https://inspiro.wpzoom.com/event/) |
| **Construction** | [View Demo](https://inspiro.wpzoom.com/construction/) |
| **Winery** | [View Demo](https://inspiro.wpzoom.com/winery/) |
| **Gym / Fitness** | [View Demo](https://inspiro.wpzoom.com/fitness/) |
| **Remix** | [View Demo](https://demo.wpzoom.com/inspiro-lite-remix/) |
| **Persona Lite (Dark)** | [View Demo](https://demo.wpzoom.com/inspiro-lite-persona/) |
| **Shop (WooCommerce)** | [View Demo](https://demo.wpzoom.com/inspiro-lite-woo/) |
| **Medical / Doctor** | [View Demo](https://demo.wpzoom.com/inspiro-lite-medical/) |
| **Finance / Tech** | [View Demo](https://demo.wpzoom.com/inspiro-lite-finance/) |
| **Food Blog** | [View Demo](https://demo.wpzoom.com/inspiro-lite-recipe-blocks/) |
| **Magazine** | [View Demo](https://demo.wpzoom.com/inspiro-lite-magazine/) |
| **Freelancer (One-page)** | [View Demo](https://demo.wpzoom.com/inspiro-lite-freelancer/) |
| **Freelancer (One-page) #2** | [View Demo](https://demo.wpzoom.com/inspiro-lite-freelancer-blocks/) |

## Features

- **Easy Import** - One-click demo import
- **Pre-designed Layouts** - For blogs, portfolios, e-commerce, and more
- **Gutenberg Compatible** - Works with WordPress block editor
- **Elementor Compatible** - Works with Elementor page builder
- **WooCommerce Ready** - E-commerce templates included

## Installation

### From WordPress.org

1. Go to **Plugins > Add New** in your WordPress admin
2. Search for "Inspiro Starter Sites"
3. Click **Install Now** and then **Activate**

### Manual Installation

1. Download the plugin from [WordPress.org](https://wordpress.org/plugins/inspiro-starter-sites/)
2. Upload to `/wp-content/plugins/inspiro-starter-sites/`
3. Activate through the **Plugins** menu

### From GitHub

```bash
cd wp-content/plugins
git clone https://github.com/wpzoom/inspiro-starter-sites.git
```

## Usage

1. Install and activate the [Inspiro Lite](https://wordpress.org/themes/inspiro/) theme
2. Click on **Starter Sites** button from the theme banner, or go to **Inspiro > Import Demo**
3. Choose the demo you want to use
4. Click **Import Demo** and follow the installer steps

## Requirements

- WordPress 6.5 or higher
- PHP 7.4 or higher
- [Inspiro Lite](https://wordpress.org/themes/inspiro/) theme (recommended)

## FAQ

### Can I use this plugin with themes other than Inspiro?
Inspiro Starter Sites is optimized for use with the Inspiro theme, but it may work with other themes too.

### Are the templates free?
Yes, all templates included in Inspiro Starter Sites are free to use.

### Do I need Elementor or WooCommerce installed?
Templates built for Elementor or WooCommerce require these plugins to be installed and activated.

### Can I customize the imported templates?
Yes, all templates can be customized using either Gutenberg or Elementor, depending on the selected template.

## For developers

Themes and plugins can add their own demos.

- `inspiro_starter_sites/import_files` (filter): the list of demos. Add yours to the array you're given and return it: the plugin's own callback keeps what other callbacks added, puts its own demos first and leaves out demos with an `import_id` that's already in the list. Give every demo a unique `import_id`: demos are picked by it (`?import=<import_id>` on the plugin step, `selected` in the import request), so a demo keeps working wherever it ends up in the list. A number is still read as the demo's position, for older links.
- `inspiro_starter_sites/demo_plugins` (filter): the plugins each demo needs, `import_id` => list. A plugin is a slug from the plugin's own list, or an array with `slug`, `name` and `desc`, and optionally `source` (a zip URL, for a plugin that isn't on WordPress.org) and `required`. They show as required on the demo's plugin step.
- `inspiro_starter_sites_premium_demos` (filter): the premium demo sections, keyed by section. The plugin's callback keeps the sections other callbacks added.
- `inspiro_starter_sites/pre_download_import_files` (filter): the selected demo, just before its files are downloaded, for example to swap in other file URLs.

```php
add_filter( 'inspiro_starter_sites/import_files', function ( $demos ) {
	$demos[] = array(
		'import_id'        => 'my-plugin-college',
		'import_file_name' => 'College',
		'import_file_url'  => 'https://example.org/demos/college.xml',
	);
	return $demos;
}, 20 );

add_filter( 'inspiro_starter_sites/demo_plugins', function ( $plugins ) {
	$plugins['my-plugin-college'] = array(
		'wpzoom-forms',
		array(
			'slug'   => 'my-plugin',
			'name'   => 'My Plugin',
			'desc'   => 'Adds the courses this demo uses.',
			'source' => 'https://example.org/my-plugin.zip',
		),
	);
	return $plugins;
} );
```

## Changelog

### 1.1.0
- New demos: Business, Charity, Events, Construction, Winery, Gym
- Multiple improvements & fixes

### 1.0.14
- Minor bug fixes

### 1.0.13
- New demo: Video Production

### 1.0.12
- Minor bug fix

### 1.0.11
- New demo: Green Energy

### 1.0.10
- Detect & suggest to remove default starter content in Inspiro Lite

### 1.0.9
- New demo: Remix

### 1.0.8
- Minor bug fixes

### 1.0.7
- New demo: Persona Lite (Dark)

### 1.0.6
- New demo: Magazine

### 1.0.5
- New demo: Food Blog (Lite)

### 1.0.4
- New demo: Finance Lite
- Minor bug fixes

### 1.0.3
- New demos

### 1.0.2
- Bug fixes

### 1.0.1
- Bug fixes

### 1.0.0
- Initial release

## Contributing

Contributions are welcome! Please feel free to submit a Pull Request.

1. Fork the repository
2. Create your feature branch (`git checkout -b feature/amazing-feature`)
3. Commit your changes (`git commit -m 'Add amazing feature'`)
4. Push to the branch (`git push origin feature/amazing-feature`)
5. Open a Pull Request

## Bugs

If you find an issue, let us know [here](https://github.com/wpzoom/inspiro-starter-sites/issues)!

## Support

This is a developer's portal for Inspiro Starter Sites and should _not_ be used for support. Please visit the [support page](https://wordpress.org/support/plugin/inspiro-starter-sites/) on WordPress.org if you need to submit a support request.

## Credits

This plugin incorporates code from the [One Click Demo Import](https://wordpress.org/plugins/one-click-demo-import) plugin by Awesome Motive, available under the GNU General Public License.

## License

This plugin is licensed under the [GPL v2 or later](https://www.gnu.org/licenses/gpl-2.0.html).

---

**Links:** [WordPress.org](https://wordpress.org/plugins/inspiro-starter-sites/) | [WPZOOM](https://www.wpzoom.com/) | [GitHub](https://github.com/wpzoom/inspiro-starter-sites)
