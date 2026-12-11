<?php
/**
 * Suggested Plugins
 *
 * Adds Plugins > Suggested Plugins: a list of Brain Bytes plugins hosted on GitHub
 * that can be installed in one click. Plugins are installed into a folder named
 * after the repository, so Git Updater (which reads the "GitHub Plugin URI" header)
 * picks them up and keeps them updated.
 *
 * To add a plugin, add an entry to bbc_helper_suggested_plugins_list() below, or
 * hook the `bbc_helper_suggested_plugins` filter from another plugin/theme.
 *
 * @package BBC Helper
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! function_exists( 'bbc_helper_suggested_plugins_list' ) ) {
	/**
	 * The list of suggested plugins.
	 *
	 * Each entry:
	 *  - repo        (required) GitHub "owner/repo". The repo name is used as the plugin folder.
	 *  - name        Display name.
	 *  - description Short description.
	 *  - branch      Branch to install from. Default "main". Should match the plugin's
	 *                "Primary Branch" header (Git Updater assumes "master" without it).
	 *  - file        Main plugin file inside the repo. Default "{repo-name}.php".
	 *  - private     true if the repo is private (needs a GitHub token to install/update).
	 *
	 * The plugin's main file must have a header line like:
	 *  GitHub Plugin URI: https://github.com/owner/repo
	 * so Git Updater can update it.
	 *
	 * @return array[]
	 */
	function bbc_helper_suggested_plugins_list() {
		$plugins = array(
			array(
				'repo'        => 'brainbytescreative1/wp-live-feedback-comments',
				'name'        => 'Live Feedback Comments',
				'description' => 'Leave pinned comments on any front-end element of the site, then export them as Markdown, JSON or CSV.',
				'branch'      => 'main',
				'file'        => 'wp-live-feedback-comments.php',
				'private'     => false,
			),
		);

		/**
		 * Filter the suggested plugins list.
		 *
		 * @param array[] $plugins List of plugin entries (see above).
		 */
		$plugins = apply_filters( 'bbc_helper_suggested_plugins', $plugins );

		$normalized = array();
		foreach ( (array) $plugins as $plugin ) {
			if ( empty( $plugin['repo'] ) || ! preg_match( '#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $plugin['repo'] ) ) {
				continue;
			}
			$slug   = strtolower( basename( $plugin['repo'] ) );
			$plugin = wp_parse_args(
				$plugin,
				array(
					'name'        => $slug,
					'description' => '',
					'branch'      => 'main',
					'file'        => $slug . '.php',
					'private'     => false,
				)
			);
			$plugin['slug']        = $slug;
			$plugin['plugin_file'] = $slug . '/' . ltrim( $plugin['file'], '/' );
			$normalized[ $slug ]   = $plugin;
		}

		return $normalized;
	}
}

if ( ! function_exists( 'bbc_helper_git_updater_options' ) ) {
	/**
	 * Git Updater stores its settings (including GitHub tokens) in this site option.
	 * Global token: 'github_access_token'. Per-repo token: keyed by repo slug.
	 */
	function bbc_helper_git_updater_options() {
		$options = get_site_option( 'git_updater', array() );
		return is_array( $options ) ? $options : array();
	}
}

if ( ! function_exists( 'bbc_helper_is_git_updater_active' ) ) {
	function bbc_helper_is_git_updater_active() {
		return class_exists( 'Fragen\\Git_Updater\\Bootstrap' ) || is_plugin_active( 'git-updater/git-updater.php' );
	}
}

if ( ! function_exists( 'bbc_helper_github_token' ) ) {
	/**
	 * Find a GitHub token to use for a repo slug.
	 * Order: BBC_HELPER_GITHUB_TOKEN constant, Git Updater per-repo token,
	 * Git Updater global token, BBC Helper setting.
	 *
	 * @param string $slug Repo slug.
	 * @return array{token:string,source:string}
	 */
	function bbc_helper_github_token( $slug = '' ) {
		if ( defined( 'BBC_HELPER_GITHUB_TOKEN' ) && BBC_HELPER_GITHUB_TOKEN ) {
			return array( 'token' => (string) BBC_HELPER_GITHUB_TOKEN, 'source' => 'constant' );
		}
		$gu = bbc_helper_git_updater_options();
		if ( $slug && ! empty( $gu[ $slug ] ) && is_string( $gu[ $slug ] ) ) {
			return array( 'token' => $gu[ $slug ], 'source' => 'git_updater_repo' );
		}
		if ( ! empty( $gu['github_access_token'] ) ) {
			return array( 'token' => (string) $gu['github_access_token'], 'source' => 'git_updater' );
		}
		$own = get_site_option( 'bbc_helper_github_token', '' );
		if ( $own ) {
			return array( 'token' => (string) $own, 'source' => 'bbc_helper' );
		}
		return array( 'token' => '', 'source' => '' );
	}
}

if ( ! function_exists( 'bbc_helper_suggested_plugins_menu' ) ) {
	function bbc_helper_suggested_plugins_menu() {
		add_plugins_page(
			__( 'Suggested Plugins', 'bbc-helper' ),
			__( 'Suggested Plugins', 'bbc-helper' ),
			'install_plugins',
			'bbc-suggested-plugins',
			'bbc_helper_suggested_plugins_page'
		);
	}
	add_action( is_multisite() ? 'network_admin_menu' : 'admin_menu', 'bbc_helper_suggested_plugins_menu' );
}

if ( ! function_exists( 'bbc_helper_suggested_plugins_url' ) ) {
	function bbc_helper_suggested_plugins_url( $args = array() ) {
		$base = is_multisite() ? network_admin_url( 'plugins.php' ) : admin_url( 'plugins.php' );
		return add_query_arg( array_merge( array( 'page' => 'bbc-suggested-plugins' ), $args ), $base );
	}
}

if ( ! function_exists( 'bbc_helper_suggested_plugins_page' ) ) {
	function bbc_helper_suggested_plugins_page() {
		if ( ! current_user_can( 'install_plugins' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to install plugins.', 'bbc-helper' ) );
		}
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$plugins     = bbc_helper_suggested_plugins_list();
		$installed   = get_plugins();
		$gu_active   = bbc_helper_is_git_updater_active();
		$token_info  = bbc_helper_github_token();
		$own_token   = get_site_option( 'bbc_helper_github_token', '' );
		$notice      = isset( $_GET['bbc_notice'] ) ? sanitize_key( wp_unslash( $_GET['bbc_notice'] ) ) : '';
		$notice_msg  = isset( $_GET['bbc_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['bbc_msg'] ) ) : '';
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Suggested Plugins', 'bbc-helper' ); ?></h1>
			<p><?php esc_html_e( 'Plugins built by Brain Bytes Creative. Install them here and Git Updater will keep them up to date.', 'bbc-helper' ); ?></p>

			<?php if ( 'installed' === $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notice_msg ? $notice_msg : __( 'Plugin installed.', 'bbc-helper' ) ); ?></p></div>
			<?php elseif ( 'token_saved' === $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'GitHub token saved.', 'bbc-helper' ); ?></p></div>
			<?php elseif ( 'error' === $notice ) : ?>
				<div class="notice notice-error is-dismissible"><p><?php echo esc_html( $notice_msg ? $notice_msg : __( 'Something went wrong.', 'bbc-helper' ) ); ?></p></div>
			<?php endif; ?>

			<?php if ( ! $gu_active ) : ?>
				<div class="notice notice-warning"><p>
					<?php esc_html_e( 'Git Updater is not active on this site. Plugins installed here will work, but they will not get automatic updates until Git Updater is installed and active.', 'bbc-helper' ); ?>
				</p></div>
			<?php endif; ?>

			<table class="wp-list-table widefat plugins">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Plugin', 'bbc-helper' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Description', 'bbc-helper' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'bbc-helper' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $plugins as $slug => $plugin ) :
					$file         = bbc_helper_find_installed_plugin( $plugin, $installed );
					$is_installed = (bool) $file;
					$is_active    = $is_installed && ( is_multisite() ? is_plugin_active_for_network( $file ) : is_plugin_active( $file ) );
					$repo_url     = 'https://github.com/' . $plugin['repo'];
					?>
					<tr class="<?php echo $is_active ? 'active' : 'inactive'; ?>">
						<td class="plugin-title column-primary">
							<strong><?php echo esc_html( $plugin['name'] ); ?></strong>
							<div><a href="<?php echo esc_url( $repo_url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $plugin['repo'] ); ?></a>
							<?php if ( $plugin['private'] ) : ?> &middot; <em><?php esc_html_e( 'private', 'bbc-helper' ); ?></em><?php endif; ?></div>
						</td>
						<td class="column-description desc"><?php echo esc_html( $plugin['description'] ); ?></td>
						<td>
							<?php if ( $is_active ) : ?>
								<?php
								/* translators: %s: version */
								printf( esc_html__( 'Active (v%s)', 'bbc-helper' ), esc_html( $installed[ $file ]['Version'] ) );
								?>
							<?php elseif ( $is_installed ) : ?>
								<?php
								$activate_url = wp_nonce_url(
									add_query_arg( array( 'action' => 'activate', 'plugin' => $file ), is_multisite() ? network_admin_url( 'plugins.php' ) : admin_url( 'plugins.php' ) ),
									'activate-plugin_' . $file
								);
								/* translators: %s: version */
								printf( esc_html__( 'Installed (v%s)', 'bbc-helper' ), esc_html( $installed[ $file ]['Version'] ) );
								?>
								<?php if ( current_user_can( 'activate_plugins' ) ) : ?>
									<br><a class="button button-primary" href="<?php echo esc_url( $activate_url ); ?>"><?php esc_html_e( 'Activate', 'bbc-helper' ); ?></a>
								<?php endif; ?>
							<?php else : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<input type="hidden" name="action" value="bbc_install_suggested_plugin">
									<input type="hidden" name="slug" value="<?php echo esc_attr( $slug ); ?>">
									<?php wp_nonce_field( 'bbc_install_suggested_plugin_' . $slug ); ?>
									<label><input type="checkbox" name="activate" value="1" checked> <?php esc_html_e( 'Activate after install', 'bbc-helper' ); ?></label><br>
									<button type="submit" class="button button-primary"><?php esc_html_e( 'Install', 'bbc-helper' ); ?></button>
								</form>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<h2><?php esc_html_e( 'GitHub access token', 'bbc-helper' ); ?></h2>
			<p><?php esc_html_e( 'Only needed for private repositories. If Git Updater already has a GitHub token, it is used automatically and you can leave this blank.', 'bbc-helper' ); ?></p>
			<p>
				<?php
				switch ( $token_info['source'] ) {
					case 'constant':
						esc_html_e( 'Using the token from the BBC_HELPER_GITHUB_TOKEN constant.', 'bbc-helper' );
						break;
					case 'git_updater':
						esc_html_e( 'Using the GitHub token saved in Git Updater.', 'bbc-helper' );
						break;
					case 'bbc_helper':
						esc_html_e( 'Using the token saved below.', 'bbc-helper' );
						break;
					default:
						esc_html_e( 'No GitHub token found. Public plugins can still be installed.', 'bbc-helper' );
				}
				?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="bbc_save_github_token">
				<?php wp_nonce_field( 'bbc_save_github_token' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="bbc_github_token"><?php esc_html_e( 'Token', 'bbc-helper' ); ?></label></th>
						<td>
							<input type="password" id="bbc_github_token" name="bbc_github_token" class="regular-text" autocomplete="off"
								placeholder="<?php echo $own_token ? esc_attr__( 'Saved (enter a new token to replace)', 'bbc-helper' ) : ''; ?>">
							<?php if ( $own_token ) : ?>
								<br><label><input type="checkbox" name="bbc_github_token_clear" value="1"> <?php esc_html_e( 'Remove saved token', 'bbc-helper' ); ?></label>
							<?php endif; ?>
							<p class="description"><?php esc_html_e( 'A GitHub personal access token with read access to the private repositories. When a private plugin is installed with this token, it is also given to Git Updater for that plugin so updates work.', 'bbc-helper' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Save token', 'bbc-helper' ) ); ?>
			</form>
		</div>
		<?php
	}
}

if ( ! function_exists( 'bbc_helper_find_installed_plugin' ) ) {
	/**
	 * Find the installed plugin file for a suggested plugin, or ''.
	 * Matches the expected folder first, then any plugin whose Plugin URI points to the repo.
	 */
	function bbc_helper_find_installed_plugin( $plugin, $installed ) {
		if ( isset( $installed[ $plugin['plugin_file'] ] ) ) {
			return $plugin['plugin_file'];
		}
		$repo_url = strtolower( 'github.com/' . $plugin['repo'] );
		foreach ( $installed as $file => $data ) {
			if ( 0 === strpos( $file, $plugin['slug'] . '/' ) ) {
				return $file;
			}
			$uri = ! empty( $data['PluginURI'] ) ? strtolower( untrailingslashit( $data['PluginURI'] ) ) : '';
			if ( $uri && substr( $uri, -strlen( $repo_url ) ) === $repo_url ) {
				return $file;
			}
		}
		return '';
	}
}

if ( ! function_exists( 'bbc_helper_suggested_plugins_redirect' ) ) {
	function bbc_helper_suggested_plugins_redirect( $notice, $msg = '' ) {
		wp_safe_redirect( bbc_helper_suggested_plugins_url( array_filter( array( 'bbc_notice' => $notice, 'bbc_msg' => $msg ) ) ) );
		exit;
	}
}

if ( ! function_exists( 'bbc_helper_save_github_token' ) ) {
	function bbc_helper_save_github_token() {
		if ( ! current_user_can( 'install_plugins' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'bbc-helper' ) );
		}
		check_admin_referer( 'bbc_save_github_token' );

		if ( ! empty( $_POST['bbc_github_token_clear'] ) ) {
			delete_site_option( 'bbc_helper_github_token' );
		} else {
			$token = isset( $_POST['bbc_github_token'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['bbc_github_token'] ) ) ) : '';
			if ( '' !== $token ) {
				update_site_option( 'bbc_helper_github_token', $token );
			}
		}
		bbc_helper_suggested_plugins_redirect( 'token_saved' );
	}
	add_action( 'admin_post_bbc_save_github_token', 'bbc_helper_save_github_token' );
}

if ( ! function_exists( 'bbc_helper_install_suggested_plugin' ) ) {
	function bbc_helper_install_suggested_plugin() {
		if ( ! current_user_can( 'install_plugins' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to install plugins.', 'bbc-helper' ) );
		}
		$slug = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';
		check_admin_referer( 'bbc_install_suggested_plugin_' . $slug );

		$plugins = bbc_helper_suggested_plugins_list();
		if ( ! isset( $plugins[ $slug ] ) ) {
			bbc_helper_suggested_plugins_redirect( 'error', __( 'Unknown plugin.', 'bbc-helper' ) );
		}
		$plugin = $plugins[ $slug ];

		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';

		if ( bbc_helper_find_installed_plugin( $plugin, get_plugins() ) ) {
			bbc_helper_suggested_plugins_redirect( 'error', __( 'That plugin is already installed.', 'bbc-helper' ) );
		}

		$token   = bbc_helper_github_token( $slug );
		$package = sprintf( 'https://api.github.com/repos/%s/zipball/%s', $plugin['repo'], rawurlencode( $plugin['branch'] ) );

		// Send the token to the GitHub API for this download only.
		$auth_filter = function ( $args, $url ) use ( $token ) {
			$host = wp_parse_url( $url, PHP_URL_HOST );
			if ( 'api.github.com' === $host ) {
				$args['headers'] = isset( $args['headers'] ) ? (array) $args['headers'] : array();
				$args['headers']['Accept'] = 'application/vnd.github+json';
				if ( $token['token'] ) {
					$args['headers']['Authorization'] = 'token ' . $token['token'];
				}
			}
			return $args;
		};

		// GitHub zips extract to "owner-repo-sha/"; rename to the repo slug so the
		// plugin folder matches what Git Updater expects.
		$rename_filter = function ( $source, $remote_source ) use ( $slug ) {
			global $wp_filesystem;
			if ( is_wp_error( $source ) ) {
				return $source;
			}
			$new_source = trailingslashit( $remote_source ) . $slug . '/';
			if ( untrailingslashit( $source ) === untrailingslashit( $new_source ) ) {
				return $source;
			}
			if ( $wp_filesystem->exists( $new_source ) ) {
				$wp_filesystem->delete( $new_source, true );
			}
			if ( ! $wp_filesystem->move( untrailingslashit( $source ), untrailingslashit( $new_source ) ) ) {
				return new WP_Error( 'bbc_rename_failed', __( 'Could not rename the plugin folder.', 'bbc-helper' ) );
			}
			return $new_source;
		};

		add_filter( 'http_request_args', $auth_filter, 10, 2 );
		add_filter( 'upgrader_source_selection', $rename_filter, 1, 2 );

		$skin     = new WP_Ajax_Upgrader_Skin();
		$upgrader = new Plugin_Upgrader( $skin );
		$result   = $upgrader->install( $package );

		remove_filter( 'http_request_args', $auth_filter, 10 );
		remove_filter( 'upgrader_source_selection', $rename_filter, 1 );

		if ( is_wp_error( $result ) || ! $result ) {
			$error = is_wp_error( $result ) ? $result : $skin->get_errors();
			$msg   = is_wp_error( $error ) && $error->has_errors() ? $error->get_error_message() : __( 'Install failed.', 'bbc-helper' );
			if ( ! $token['token'] && $plugin['private'] ) {
				$msg .= ' ' . __( 'This plugin is private: add a GitHub token below.', 'bbc-helper' );
			}
			bbc_helper_suggested_plugins_redirect( 'error', $msg );
		}

		// Give Git Updater the token for this repo if it doesn't already have one,
		// the same way Git Updater's own "Install Plugin" tab does.
		if ( $plugin['private'] && $token['token'] && in_array( $token['source'], array( 'bbc_helper', 'constant' ), true ) ) {
			$gu = bbc_helper_git_updater_options();
			if ( empty( $gu[ $slug ] ) ) {
				$gu[ $slug ] = $token['token'];
				update_site_option( 'git_updater', $gu );
			}
		}

		wp_clean_plugins_cache();
		$installed = get_plugins();
		$file      = bbc_helper_find_installed_plugin( $plugin, $installed );
		/* translators: %s: plugin name */
		$msg = sprintf( __( '%s installed.', 'bbc-helper' ), $plugin['name'] );

		if ( $file && ! empty( $_POST['activate'] ) && current_user_can( 'activate_plugins' ) ) {
			$activated = activate_plugin( $file, '', is_multisite() );
			if ( is_wp_error( $activated ) ) {
				/* translators: %s: error message */
				$msg .= ' ' . sprintf( __( 'Activation failed: %s', 'bbc-helper' ), $activated->get_error_message() );
			} else {
				$msg = sprintf( __( '%s installed and activated.', 'bbc-helper' ), $plugin['name'] );
			}
		}

		if ( $file && empty( get_file_data( WP_PLUGIN_DIR . '/' . $file, array( 'uri' => 'GitHub Plugin URI' ) )['uri'] ) ) {
			$msg .= ' ' . __( 'Note: this plugin has no "GitHub Plugin URI" header, so Git Updater will not update it.', 'bbc-helper' );
		}

		bbc_helper_suggested_plugins_redirect( 'installed', $msg );
	}
	add_action( 'admin_post_bbc_install_suggested_plugin', 'bbc_helper_install_suggested_plugin' );
}
