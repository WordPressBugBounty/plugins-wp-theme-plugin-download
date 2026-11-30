<?php
/**
 * Plugin Name:       WP Theme Plugin Download
 * Plugin URI:        https://wordpress.org/plugins/wp-theme-plugin-download/
 * Description:       Download individual plugins and themes or export selected components together as ZIP archives from wp-admin.
 * Version:           2.0.0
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
	const EXPORT_ACTION = 'ab_wtpd_export';
	const HISTORY_OPTION = 'ab_wtpd_export_history';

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
		add_action( 'admin_menu', array( __CLASS__, 'register_export_page' ) );
		add_action( 'admin_post_' . self::EXPORT_ACTION, array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_ab_wtpd_clear_history', array( __CLASS__, 'clear_history' ) );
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

		// Add a convenient Settings link to this plugin's own row.
		if ( plugin_basename( __FILE__ ) === $file ) {
			$settings_url = add_query_arg( 'page', 'ab-wtpd-export', admin_url( 'tools.php' ) );
			$links = array_merge(
				array(
					'ab_wtpd_settings' => sprintf( '<a href="%s">%s</a>', esc_url( $settings_url ), esc_html__( 'Settings', 'wp-theme-plugin-download' ) ),
				),
				$links
			);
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

	/** Register the modern Export Manager screen. */
	public static function register_export_page() {
		add_management_page(
			esc_html__( 'Theme Plugin Bulk Download', 'wp-theme-plugin-download' ),
			esc_html__( 'Theme Plugin Bulk Download', 'wp-theme-plugin-download' ),
			'read',
			'ab-wtpd-export',
			array( __CLASS__, 'render_export_page' )
		);
	}

	/** Render component selection and export history. */
	public static function render_export_page() {
		if ( ! current_user_can( 'read' ) ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$plugins = get_plugins();
		$mu      = get_mu_plugins();
		$themes  = wp_get_themes();
		$history = get_option( self::HISTORY_OPTION, array() );
		$active  = (array) get_option( 'active_plugins', array() );
		?>
		<div class="wrap ab-wtpd-wrap">
			<h1><?php esc_html_e( 'Theme Plugin Bulk Download', 'wp-theme-plugin-download' ); ?></h1>
			<p><?php esc_html_e( 'Package installed plugins and themes into downloadable ZIP archives.', 'wp-theme-plugin-download' ); ?></p>
			<style>
			.ab-wtpd-wrap{max-width:1100px}.ab-wtpd-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:18px;margin:20px 0}.ab-wtpd-card{background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:20px;box-shadow:0 1px 2px #0000000a}.ab-wtpd-card h2{margin-top:0}.ab-wtpd-list{max-height:330px;overflow:auto;border:1px solid #dcdcde;background:#fff;padding:12px;border-radius:6px}.ab-wtpd-list label{display:block;padding:7px 0;border-bottom:1px solid #f0f0f1}.ab-wtpd-list label:last-child{border:0}.ab-wtpd-actions{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-top:16px}.ab-wtpd-progress{display:none;margin-top:15px;padding:12px;background:#f0f6fc;border-radius:6px}.ab-wtpd-progress.is-active{display:block}.ab-wtpd-progress:after{content:"";display:block;height:4px;background:linear-gradient(90deg,#2271b1 25%,#72aee6 50%,#2271b1 75%);background-size:200% 100%;animation:abwtpd 1.2s linear infinite;margin-top:9px;border-radius:4px}@keyframes abwtpd{to{background-position:-200% 0}}.ab-wtpd-muted{color:#646970}
			</style>
			<form id="ab-wtpd-export-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::EXPORT_ACTION ); ?>">
				<?php wp_nonce_field( self::EXPORT_ACTION, '_ab_wtpd_nonce' ); ?>
				<div class="ab-wtpd-grid">
					<?php if ( current_user_can( self::capability( 'plugin' ) ) || current_user_can( self::capability( 'muplugin' ) ) ) : ?>
					<section class="ab-wtpd-card">
						<h2><?php esc_html_e( 'Plugins', 'wp-theme-plugin-download' ); ?></h2>
						<p class="ab-wtpd-muted"><?php echo esc_html( count( $plugins ) . ' installed · ' . count( $active ) . ' active' ); ?></p>
						<div class="ab-wtpd-list">
							<label><input type="checkbox" id="ab-wtpd-all-plugins"> <strong><?php esc_html_e( 'Select all plugins', 'wp-theme-plugin-download' ); ?></strong></label>
							<?php foreach ( $plugins as $file => $data ) : ?>
								<label><input type="checkbox" name="plugins[]" value="<?php echo esc_attr( $file ); ?>"> <?php echo esc_html( $data['Name'] . ' (' . $data['Version'] . ')' ); ?><?php if ( is_plugin_active( $file ) ) : ?> <span class="ab-wtpd-muted">— <?php esc_html_e( 'Active', 'wp-theme-plugin-download' ); ?></span><?php endif; ?></label>
							<?php endforeach; ?>
							<?php foreach ( $mu as $file => $data ) : ?>
								<label><input type="checkbox" name="muplugins[]" value="<?php echo esc_attr( $file ); ?>"> <?php echo esc_html( $data['Name'] . ' (MU)' ); ?></label>
							<?php endforeach; ?>
						</div>
					</section>
					<?php endif; ?>
					<?php if ( current_user_can( self::capability( 'theme' ) ) ) : ?>
					<section class="ab-wtpd-card">
						<h2><?php esc_html_e( 'Themes', 'wp-theme-plugin-download' ); ?></h2>
						<p class="ab-wtpd-muted"><?php echo esc_html( count( $themes ) . ' installed' ); ?></p>
						<div class="ab-wtpd-list">
							<label><input type="checkbox" id="ab-wtpd-all-themes"> <strong><?php esc_html_e( 'Select all themes', 'wp-theme-plugin-download' ); ?></strong></label>
							<?php foreach ( $themes as $slug => $theme ) : ?>
								<label><input type="checkbox" name="themes[]" value="<?php echo esc_attr( $slug ); ?>"> <?php echo esc_html( $theme->get( 'Name' ) . ' (' . $theme->get( 'Version' ) . ')' ); ?><?php if ( $theme->get_stylesheet() === get_stylesheet() ) : ?> <span class="ab-wtpd-muted">— <?php esc_html_e( 'Active', 'wp-theme-plugin-download' ); ?></span><?php endif; ?></label>
							<?php endforeach; ?>
						</div>
					</section>
					<?php endif; ?>
					<section class="ab-wtpd-card">
						<h2><?php esc_html_e( 'Archive options', 'wp-theme-plugin-download' ); ?></h2>
						<p><?php esc_html_e( 'Optionally exclude common development and version-control files.', 'wp-theme-plugin-download' ); ?></p>
						<label><input type="checkbox" name="exclude[]" value=".git"> .git</label><br>
						<label><input type="checkbox" name="exclude[]" value="node_modules"> node_modules</label><br>
						<label><input type="checkbox" name="exclude[]" value=".svn"> .svn</label><br>
						<label><input type="checkbox" name="exclude[]" value=".DS_Store"> .DS_Store</label><br>
						<label><input type="checkbox" name="exclude[]" value=".env"> .env files</label>
						<div class="ab-wtpd-actions"><button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Export selected components', 'wp-theme-plugin-download' ); ?></button><button type="button" class="button" id="ab-wtpd-export-all"><?php esc_html_e( 'Export all plugins & themes', 'wp-theme-plugin-download' ); ?></button></div>
						<div class="ab-wtpd-progress" id="ab-wtpd-progress" role="status" aria-live="polite"><?php esc_html_e( 'Preparing your ZIP archive. Keep this page open until the download starts…', 'wp-theme-plugin-download' ); ?></div>
					</section>
				</div>
			</form>
			<section class="ab-wtpd-card">
				<h2><?php esc_html_e( 'Recent export history', 'wp-theme-plugin-download' ); ?></h2>
				<p class="ab-wtpd-muted"><?php esc_html_e( 'History stores export details only. ZIP files are temporary and are removed after download.', 'wp-theme-plugin-download' ); ?></p>
				<?php if ( empty( $history ) ) : ?>
					<p><?php esc_html_e( 'No exports yet.', 'wp-theme-plugin-download' ); ?></p>
				<?php else : ?>
					<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Date', 'wp-theme-plugin-download' ); ?></th><th><?php esc_html_e( 'Archive', 'wp-theme-plugin-download' ); ?></th><th><?php esc_html_e( 'Components', 'wp-theme-plugin-download' ); ?></th><th><?php esc_html_e( 'Size', 'wp-theme-plugin-download' ); ?></th></tr></thead><tbody>
					<?php foreach ( array_reverse( $history ) as $entry ) : ?><tr><td><?php echo esc_html( $entry['date'] ); ?></td><td><?php echo esc_html( $entry['filename'] ); ?></td><td><?php echo esc_html( (string) $entry['count'] ); ?></td><td><?php echo esc_html( size_format( (int) $entry['size'] ) ); ?></td></tr><?php endforeach; ?>
					</tbody></table>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:12px"><input type="hidden" name="action" value="ab_wtpd_clear_history"><?php wp_nonce_field( 'ab_wtpd_clear_history' ); ?><button class="button" type="submit"><?php esc_html_e( 'Clear history', 'wp-theme-plugin-download' ); ?></button></form>
				<?php endif; ?>
			</section>
		</div>
		<script>(function(){var form=document.getElementById('ab-wtpd-export-form');if(!form){return;}function toggle(master,name){var boxes=form.querySelectorAll('input[name="'+name+'[]"]');master.addEventListener('change',function(){boxes.forEach(function(box){box.checked=master.checked;});});}toggle(document.getElementById('ab-wtpd-all-plugins'),'plugins');toggle(document.getElementById('ab-wtpd-all-themes'),'themes');document.getElementById('ab-wtpd-export-all').addEventListener('click',function(){form.querySelectorAll('input[name="plugins[]"],input[name="muplugins[]"],input[name="themes[]"]').forEach(function(box){box.checked=true;});if(form.requestSubmit){form.requestSubmit();}else{form.submit();}});form.addEventListener('submit',function(){document.getElementById('ab-wtpd-progress').classList.add('is-active');form.querySelectorAll('button').forEach(function(button){button.disabled=true;});});}());</script>
		<?php
	}

	/** Add a source tree to an open ZipArchive, skipping symlinks and exclusions. */
	private static function add_to_zip( $zip, $source, $archive_name, $exclusions ) {
		$source = realpath( $source );
		if ( false === $source ) { return false; }
		if ( is_file( $source ) ) { return $zip->addFile( $source, $archive_name ); }
		$zip->addEmptyDir( $archive_name );
		$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $source, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST );
		foreach ( $iterator as $item ) {
			if ( $item->isLink() ) { continue; }
			$relative = str_replace( '\\', '/', substr( $item->getPathname(), strlen( $source ) + 1 ) );
			$parts = explode( '/', $relative );
			$skip = false;
			foreach ( $parts as $part ) {
				foreach ( $exclusions as $excluded ) {
					if ( '.env' === $excluded ? 0 === strpos( $part, '.env' ) : $part === $excluded ) { $skip = true; break 2; }
				}
			}
			if ( $skip ) { continue; }
			$local = $archive_name . '/' . $relative;
			if ( $item->isDir() ) { $zip->addEmptyDir( $local ); }
			elseif ( $item->isFile() && ! $zip->addFile( $item->getPathname(), $local ) ) { return false; }
		}
		return true;
	}

	/** Resolve selected components from WordPress's installed-item registries. */
	private static function selected_items( $plugins, $muplugins, $themes ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$installed_plugins = get_plugins();
		$installed_mu      = get_mu_plugins();
		$installed_themes  = wp_get_themes();
		$items = array();
		foreach ( (array) $plugins as $file ) {
			if ( ! is_string( $file ) || ! isset( $installed_plugins[ $file ] ) ) { continue; }
			$dir = dirname( $file );
			$items[] = array( 'name' => ( '.' === $dir ? basename( $file ) : $dir ), 'path' => WP_PLUGIN_DIR . '/' . ( '.' === $dir ? $file : $dir ) );
		}
		foreach ( (array) $muplugins as $file ) {
			if ( ! is_string( $file ) || ! isset( $installed_mu[ $file ] ) ) { continue; }
			$items[] = array( 'name' => basename( $file ), 'path' => WPMU_PLUGIN_DIR . '/' . $file );
		}
		foreach ( (array) $themes as $slug ) {
			if ( ! is_string( $slug ) || ! isset( $installed_themes[ $slug ] ) ) { continue; }
			$items[] = array( 'name' => 'themes/' . $slug, 'path' => $installed_themes[ $slug ]->get_stylesheet_directory() );
		}
		return $items;
	}

	/** Create and stream a selected multi-component archive. */
	public static function handle_export() {
		if ( ! current_user_can( 'activate_plugins' ) ) { wp_die( esc_html__( 'You are not allowed to export these components.', 'wp-theme-plugin-download' ), '', array( 'response' => 403 ) ); }
		check_admin_referer( self::EXPORT_ACTION, '_ab_wtpd_nonce' );
		$plugins = isset( $_POST['plugins'] ) ? array_map( 'sanitize_text_field', wp_unslash( (array) $_POST['plugins'] ) ) : array();
		$mu      = isset( $_POST['muplugins'] ) ? array_map( 'sanitize_text_field', wp_unslash( (array) $_POST['muplugins'] ) ) : array();
		$themes  = isset( $_POST['themes'] ) ? array_map( 'sanitize_text_field', wp_unslash( (array) $_POST['themes'] ) ) : array();
		$allowed_exclusions = array( '.git', 'node_modules', '.svn', '.DS_Store', '.env' );
		$exclusions = isset( $_POST['exclude'] ) ? array_values( array_intersect( $allowed_exclusions, array_map( 'sanitize_text_field', wp_unslash( (array) $_POST['exclude'] ) ) ) ) : array();
		if ( ! empty( $plugins ) && ! current_user_can( self::capability( 'plugin' ) ) ) { wp_die( esc_html__( 'You are not allowed to export plugins.', 'wp-theme-plugin-download' ), '', array( 'response' => 403 ) ); }
		if ( ! empty( $mu ) && ! current_user_can( self::capability( 'muplugin' ) ) ) { wp_die( esc_html__( 'You are not allowed to export must-use plugins.', 'wp-theme-plugin-download' ), '', array( 'response' => 403 ) ); }
		if ( ! empty( $themes ) && ! current_user_can( self::capability( 'theme' ) ) ) { wp_die( esc_html__( 'You are not allowed to export themes.', 'wp-theme-plugin-download' ), '', array( 'response' => 403 ) ); }
		$items = self::selected_items( $plugins, $mu, $themes );
		if ( empty( $items ) ) { wp_die( esc_html__( 'Select at least one installed plugin or theme.', 'wp-theme-plugin-download' ), '', array( 'response' => 400 ) ); }
		wp_raise_memory_limit( 'admin' );
		if ( function_exists( 'set_time_limit' ) ) { set_time_limit( 0 ); }
		$tmp = wp_tempnam( 'wp-components-export.zip' );
		if ( ! $tmp ) { wp_die( esc_html__( 'Could not create a temporary archive.', 'wp-theme-plugin-download' ), '', array( 'response' => 500 ) ); }
		$ok = false;
		if ( class_exists( 'ZipArchive' ) ) {
			$zip = new ZipArchive();
			if ( true === $zip->open( $tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
				$ok = true;
				foreach ( $items as $item ) { if ( ! self::add_to_zip( $zip, $item['path'], $item['name'], $exclusions ) ) { $ok = false; break; } }
				if ( ! $zip->close() ) { $ok = false; }
			}
		} else {
			if ( ! class_exists( 'PclZip' ) ) { require_once ABSPATH . 'wp-admin/includes/class-pclzip.php'; }
			$archive = new PclZip( $tmp );
			foreach ( $items as $index => $item ) {
				$flags = array( PCLZIP_OPT_REMOVE_PATH, dirname( $item['path'] ) );
				$result = 0 === $index ? $archive->create( $item['path'], ...$flags ) : $archive->add( $item['path'], ...$flags );
				if ( 0 === $result ) { $ok = false; break; }
				$ok = true;
			}
		}
		if ( ! $ok || ! file_exists( $tmp ) || ! filesize( $tmp ) ) { wp_delete_file( $tmp ); wp_die( esc_html__( 'Could not create the export archive. Check filesystem permissions and available disk space.', 'wp-theme-plugin-download' ), '', array( 'response' => 500 ) ); }
		$filename = 'wp-components-export-' . gmdate( 'Ymd-His' ) . '.zip';
		$history = get_option( self::HISTORY_OPTION, array() );
		$history[] = array( 'date' => current_time( 'mysql' ), 'filename' => $filename, 'count' => count( $items ), 'size' => filesize( $tmp ) );
		update_option( self::HISTORY_OPTION, array_slice( $history, -20 ), false );
		register_shutdown_function( static function() use ( $tmp ) { if ( file_exists( $tmp ) ) { wp_delete_file( $tmp ); } } );
		nocache_headers();
		while ( ob_get_level() > 0 ) { ob_end_clean(); }
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Length: ' . filesize( $tmp ) );
		readfile( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		wp_delete_file( $tmp );
		exit;
	}

	/** Clear export metadata. */
	public static function clear_history() {
		if ( ! current_user_can( 'activate_plugins' ) ) { wp_die( esc_html__( 'You are not allowed to clear export history.', 'wp-theme-plugin-download' ), '', array( 'response' => 403 ) ); }
		check_admin_referer( 'ab_wtpd_clear_history' );
		delete_option( self::HISTORY_OPTION );
		wp_safe_redirect( add_query_arg( 'page', 'ab-wtpd-export', admin_url( 'tools.php' ) ) );
		exit;
	}

}

AB_WTPD::init();
