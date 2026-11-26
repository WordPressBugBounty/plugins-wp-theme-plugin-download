<?php
/**
 * Plugin Name:       WP Theme Plugin Download
 * Plugin URI:        https://wordpress.org/plugins/wp-theme-plugin-download/
 * Description:       Adds a "Download" link to installed plugins and themes so you can export them as a .zip from wp-admin.
 * Version:           1.5.0
 * Requires at least: 5.0
 * Requires PHP:      7.4
 * Author:            Abhay Yadav
 * Author URI:        https://inizsoft.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-theme-plugin-download
 *
 * @package WP_Theme_Plugin_Download
 */

defined( 'ABSPATH' ) || exit;

/**
 * Download installed plugins and themes as .zip files from wp-admin.
 */
final class AB_WTPD {

	const ACTION = 'ab_wtpd_download';

	/**
	 * Register hooks (admin only).
	 */
	public static function init() {
		if ( ! is_admin() ) {
			return;
		}

		add_filter( 'plugin_action_links', array( __CLASS__, 'plugin_links' ), 10, 4 );
		add_filter( 'theme_action_links', array( __CLASS__, 'theme_links' ), 10, 2 );
		add_filter( 'wp_prepare_themes_for_js', array( __CLASS__, 'themes_js_data' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_themes_script' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle_download' ) );
	}

	/**
	 * Capability required to download a given object type.
	 *
	 * Filterable via `ab_wtpd_capability`.
	 *
	 * @param string $type plugin|muplugin|theme.
	 * @return string
	 */
	private static function capability( $type ) {
		$cap = ( 'theme' === $type ) ? 'switch_themes' : 'activate_plugins';

		/**
		 * Filters the capability needed to download plugins/themes.
		 *
		 * @param string $cap  Capability.
		 * @param string $type plugin|muplugin|theme.
		 */
		return (string) apply_filters( 'ab_wtpd_capability', $cap, $type );
	}

	/**
	 * Nonce action, bound to the exact object being downloaded.
	 *
	 * @param string $type   Object type.
	 * @param string $object Plugin file / theme slug.
	 * @return string
	 */
	private static function nonce_action( $type, $object ) {
		return 'ab_wtpd_' . $type . '_' . $object;
	}

	/**
	 * Raw (unescaped) download URL. Escape with esc_url() when printing in HTML.
	 *
	 * @param string $type   Object type.
	 * @param string $object Plugin file / theme slug.
	 * @return string
	 */
	private static function download_url( $type, $object ) {
		return add_query_arg(
			array(
				'action'   => self::ACTION,
				'type'     => $type,
				'object'   => $object,
				'_wpnonce' => wp_create_nonce( self::nonce_action( $type, $object ) ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * "Download" link on the Plugins screen.
	 *
	 * @param string[] $links       Action links.
	 * @param string   $file        Plugin file (or mu-plugin file).
	 * @param array    $plugin_data Plugin data.
	 * @param string   $context     Screen context.
	 * @return string[]
	 */
	public static function plugin_links( $links, $file, $plugin_data, $context ) {
		if ( 'dropins' === $context ) {
			return $links;
		}

		$type = ( 'mustuse' === $context ) ? 'muplugin' : 'plugin';

		if ( ! current_user_can( self::capability( $type ) ) ) {
			return $links;
		}

		$links['ab_wtpd_download'] = sprintf(
			'<a href="%s">%s</a>',
			esc_url( self::download_url( $type, $file ) ),
			esc_html__( 'Download', 'wp-theme-plugin-download' )
		);

		return $links;
	}

	/**
	 * "Download" link in the network themes list table.
	 *
	 * @param string[]  $links Action links.
	 * @param WP_Theme  $theme Theme object.
	 * @return string[]
	 */
	public static function theme_links( $links, $theme ) {
		if ( ! $theme instanceof WP_Theme || ! current_user_can( self::capability( 'theme' ) ) ) {
			return $links;
		}

		$links['ab_wtpd_download'] = sprintf(
			'<a href="%s">%s</a>',
			esc_url( self::download_url( 'theme', $theme->get_stylesheet() ) ),
			esc_html__( 'Download', 'wp-theme-plugin-download' )
		);

		return $links;
	}

	/**
	 * Expose a per-theme download URL to the Appearance > Themes JS templates.
	 *
	 * @param array $themes Prepared theme data.
	 * @return array
	 */
	public static function themes_js_data( $themes ) {
		if ( ! is_array( $themes ) || ! current_user_can( self::capability( 'theme' ) ) ) {
			return $themes;
		}

		foreach ( $themes as $key => $theme ) {
			if ( ! empty( $theme['id'] ) ) {
				$themes[ $key ]['downloadUrl'] = self::download_url( 'theme', $theme['id'] );
			}
		}

		return $themes;
	}

	/**
	 * Patch the Backbone theme templates on themes.php to add a Download button.
	 *
	 * The templates are patched defensively: if core markup changes and a
	 * pattern no longer matches, the button is simply not added.
	 *
	 * @param string $hook Admin page hook.
	 */
	public static function enqueue_themes_script( $hook ) {
		if ( 'themes.php' !== $hook || ! current_user_can( self::capability( 'theme' ) ) ) {
			return;
		}

		$label = wp_json_encode( esc_html__( 'Download', 'wp-theme-plugin-download' ) );

		$js = <<<'JS'
( function () {
	var label = __LABEL__;
	var button = '<# if ( data.downloadUrl ) { #><a class="button ab-wtpd-download" href="{{ data.downloadUrl }}">' + label + '</a><# } #>';

	function patch( id, pattern ) {
		var el = document.getElementById( id );
		if ( ! el ) {
			return;
		}
		var html = el.innerHTML;
		var out = html.replace( pattern, function ( m, head, close ) {
			return head + button + close;
		} );
		if ( out !== html ) {
			el.innerHTML = out;
		}
	}

	// Theme card (grid view).
	patch( 'tmpl-theme', /(<div class="theme-actions">[\s\S]*?)(<\/div>)/ );
	// Theme details overlay.
	patch( 'tmpl-theme-single', /(<div class="active-theme">[\s\S]*?)(<\/div>)/ );
	patch( 'tmpl-theme-single', /(<div class="inactive-theme">[\s\S]*?)(<\/div>)/ );
}() );
JS;

		wp_add_inline_script( 'theme', str_replace( '__LABEL__', $label, $js ) );
	}

	/**
	 * Resolve a request to a filesystem source, validating against installed items.
	 *
	 * @param string $type   Object type.
	 * @param string $object Plugin file / theme slug.
	 * @return array|false { name: string, path: string } or false if not an installed item.
	 */
	private static function resolve( $type, $object ) {
		switch ( $type ) {
			case 'plugin':
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
				if ( ! isset( get_plugins()[ $object ] ) ) {
					return false;
				}
				$dir = dirname( $object );
				if ( '.' === $dir ) {
					return array(
						'name' => basename( $object ),
						'path' => WP_PLUGIN_DIR . '/' . $object,
					);
				}
				return array(
					'name' => $dir,
					'path' => WP_PLUGIN_DIR . '/' . $dir,
				);

			case 'muplugin':
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
				if ( ! isset( get_mu_plugins()[ $object ] ) ) {
					return false;
				}
				return array(
					'name' => basename( $object ),
					'path' => WPMU_PLUGIN_DIR . '/' . $object,
				);

			case 'theme':
				$themes = wp_get_themes();
				if ( ! isset( $themes[ $object ] ) ) {
					return false;
				}
				return array(
					'name' => $object,
					'path' => $themes[ $object ]->get_stylesheet_directory(),
				);
		}

		return false;
	}

	/**
	 * Build the zip at $zip_file. Symlinks inside the tree are skipped.
	 *
	 * @param string $source   File or directory to archive.
	 * @param string $name     Top-level name inside the archive.
	 * @param string $zip_file Destination path.
	 * @return bool
	 */
	private static function create_zip( $source, $name, $zip_file ) {
		$source = realpath( $source );
		if ( false === $source ) {
			return false;
		}

		if ( class_exists( 'ZipArchive' ) ) {
			$zip = new ZipArchive();
			if ( true !== $zip->open( $zip_file, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
				return false;
			}

			if ( is_file( $source ) ) {
				$zip->addFile( $source, $name );
			} else {
				$zip->addEmptyDir( $name );
				$iterator = new RecursiveIteratorIterator(
					new RecursiveDirectoryIterator( $source, FilesystemIterator::SKIP_DOTS ),
					RecursiveIteratorIterator::SELF_FIRST
				);
				foreach ( $iterator as $item ) {
					if ( $item->isLink() ) {
						continue;
					}
					$local = $name . '/' . str_replace( '\\', '/', substr( $item->getPathname(), strlen( $source ) + 1 ) );
					if ( $item->isDir() ) {
						$zip->addEmptyDir( $local );
					} elseif ( $item->isFile() ) {
						$zip->addFile( $item->getPathname(), $local );
					}
				}
			}

			return $zip->close();
		}

		// Fallback for hosts without the zip extension.
		if ( ! class_exists( 'PclZip' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
		}
		$archive = new PclZip( $zip_file );

		return 0 !== $archive->create( $source, PCLZIP_OPT_REMOVE_PATH, dirname( $source ) );
	}

	/**
	 * admin-post.php handler: validate, zip, stream.
	 */
	public static function handle_download() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nonce is verified below via check_admin_referer().
		$type = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '';
		// Not sanitized on purpose: it is only used as a key into the list of installed items.
		$object = isset( $_GET['object'] ) && is_string( $_GET['object'] ) ? wp_unslash( $_GET['object'] ) : '';
		// phpcs:enable

		if ( ! in_array( $type, array( 'plugin', 'muplugin', 'theme' ), true ) || '' === $object ) {
			wp_die( esc_html__( 'Invalid request.', 'wp-theme-plugin-download' ), '', array( 'response' => 400 ) );
		}

		if ( ! current_user_can( self::capability( $type ) ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to download this item.', 'wp-theme-plugin-download' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::nonce_action( $type, $object ) );

		$item = self::resolve( $type, $object );
		if ( ! $item ) {
			wp_die( esc_html__( 'Item not found.', 'wp-theme-plugin-download' ), '', array( 'response' => 404 ) );
		}

		wp_raise_memory_limit( 'admin' );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 );
		}

		// System temp dir, not wp-content/uploads (which is web-accessible).
		$tmp_file = wp_tempnam( $item['name'] . '.zip' );
		if ( ! $tmp_file ) {
			wp_die( esc_html__( 'Could not create a temporary file.', 'wp-theme-plugin-download' ), '', array( 'response' => 500 ) );
		}
		register_shutdown_function(
			static function () use ( $tmp_file ) {
				if ( file_exists( $tmp_file ) ) {
					wp_delete_file( $tmp_file );
				}
			}
		);

		if ( ! self::create_zip( $item['path'], $item['name'], $tmp_file ) || ! filesize( $tmp_file ) ) {
			wp_die( esc_html__( 'Could not create the zip archive.', 'wp-theme-plugin-download' ), '', array( 'response' => 500 ) );
		}

		$filename = sanitize_file_name( $item['name'] ) . '.zip';

		nocache_headers();
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Length: ' . filesize( $tmp_file ) );

		readfile( $tmp_file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streaming a binary file.
		wp_delete_file( $tmp_file );
		exit;
	}
}

AB_WTPD::init();
