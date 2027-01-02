<?php
/*
Plugin Name: VK Link Target Controller
Plugin URI: https://github.com/vektor-inc/vk-link-target-controller
Description: Allow you to link a post title from the recent posts list to another page (internal or external link) rather than link to the actual post page
Version: 1.11.1
Author: Vektor,Inc.
Author URI: http://www.vektor-inc.co.jp/
License: GPL2
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Domain Path: /languages
Text Domain: vk-link-target-controller
*/

define( 'VK_LTC_BASENAME', plugin_basename( __FILE__ ) );

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/inc/register-meta.php';
require_once __DIR__ . '/inc/abilities.php';

use VektorInc\VK_Admin\VkAdmin;
VkAdmin::init();

$admin_pages = array( 'settings_page_vk-link-target-controller_plugin_options' );
VkAdmin::admin_scripts( $admin_pages );

// Add a link to this plugin's settings page
function vkltc_set_plugin_meta( $links ) {
	$settings_link = '<a href="' . admin_url() . 'options-general.php?page=vk-ltc">' . __( 'Setting', 'vk-link-target-controller' ) . '</a>';
	array_unshift( $links, $settings_link );
	return $links;
}
add_filter( 'plugin_action_links_' . VK_LTC_BASENAME, 'vkltc_set_plugin_meta', 10, 1 );


if ( ! class_exists( 'VK_Link_Target_Controller' ) ) {

	// Get Plugin version.
	$data = get_file_data(
		__FILE__,
		array(
			'version'    => 'Version',
			'textdomain' => 'Text Domain',
		)
	);
	define( 'LTC_VERSION', $data['version'] );

	/**
	 * Link TArget Control class
	 */
	class VK_Link_Target_Controller {

		/**
		 * User capability of set link target
		 *
		 * @var string
		 */
		public $user_capability_link = 'edit_posts'; // can save a link for a redirection.

		/**
		 * User capability of access to link target setting page
		 *
		 * @var string
		 */
		public $user_capability_settings = 'manage_options'; // can access to the settings page.

		/**
		 * Setting Page
		 */
		function add_custom_setting_page() {
			$get_page_title = __( 'VK Link Target Controller', 'vk-link-target-controller' );
			$get_logo_html  = '';
			$get_menu_html  = '<li><a href="#vk-link-target-controller">' . __( 'VK Link Target Controller', 'vk-link-target-controller' ) . '</a></li>';

			VkAdmin::admin_page_frame( $get_page_title, array( $this, 'settings_page_html' ), $get_logo_html, $get_menu_html );
		}

		/**
		 * Initialize_front function
		 * Activate plugin features on front-end
		 *
		 * @access public
		 * @return void
		 */
		function initialize_front() {

			// Rewrite link.
			global $post;
			if ( isset( $post ) ) {

				$link = get_post_meta( $post->ID, 'vk-ltc-link', true );

				// Activate link rewriting only for concerned posts.
				if ( ! empty( $link ) && $this->candidate_post_type() ) {
					add_filter( 'the_permalink', array( $this, 'rewrite_link_filter' ), 10, 2 );
				}
			}
		}

		/**
		 * Initialize_front_script function
		 * Load plugin script on front-end
		 * This is hooked to wp_enqueue_scripts, which WordPress does not fire on admin screens. The script rewrites links inside any element that has a post-{ID} class, and WordPress core gives that class to each row of the admin posts list, so it must not be loaded there.
		 * フロントエンド用のスクリプトを読み込む。
		 * 管理画面では実行されない wp_enqueue_scripts に登録している。このスクリプトは post-{ID} クラスを持つ要素内のリンクを書き換え、WordPress 本体は管理画面の投稿一覧の各行にそのクラスを付けるため、管理画面で読み込んではならない。
		 *
		 * @access public
		 * @return void
		 */
		function initialize_front_script() {

			// Add script for target blank support.
			$path_to_script = plugins_url() . '/vk-link-target-controller/js/script.min.js';

			wp_register_script( 'vk-ltc-js', $path_to_script, array( 'jquery' ), LTC_VERSION, true );
			wp_enqueue_script( 'vk-ltc-js' );

			// Ajax.
			// editLabel: 編集リンクのラベルテキスト（翻訳対応）。
			wp_localize_script(
				'vk-ltc-js',
				'vkLtc',
				array(
					'ajaxurl'   => admin_url( 'admin-ajax.php' ),
					'editLabel' => __( 'Edit', 'vk-link-target-controller' ),
				)
			);
		}

		/**
		 * Register the Ajax handlers that return the posts with a redirect URL.
		 * These are hooked to init instead of wp_enqueue_scripts, because requests to admin-ajax.php never fire wp_enqueue_scripts, while the front script calls these handlers from public pages (logged-in and logged-out visitors).
		 * リダイレクト URL を設定した投稿の一覧を返す Ajax 受け口を登録する。
		 * admin-ajax.php へのリクエストでは wp_enqueue_scripts が実行されず、一方で公開ページのフロント用スクリプトがこの受け口を呼ぶ（ログイン中・未ログインの両方）ため、wp_enqueue_scripts ではなく init に登録している。
		 *
		 * @access public
		 * @return void
		 */
		public function register_ajax_ids_actions() {
			add_action( 'wp_ajax_ids', array( $this, 'ajax_rewrite_ids' ) );
			add_action( 'wp_ajax_nopriv_ids', array( $this, 'ajax_rewrite_ids' ) );
		}

		/**
		 * initialize_admin function
		 * Activate plugin features on WordPress admin
		 *
		 * @access public
		 * @return void
		 */
		function initialize_admin() {

			// allow meta box for user with permission.
			if ( current_user_can( $this->user_capability_link ) ) {
				// Classic editor: add meta box / クラシックエディタ：メタボックスを追加
				add_action( 'add_meta_boxes', array( $this, 'add_link_meta_box' ) );
				// Classic editor: save meta box data / クラシックエディタ：メタボックスデータを保存
				add_action( 'save_post', array( $this, 'save_link' ) );
				add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_link_dialog_assets' ) );
				add_action( 'admin_footer', array( $this, 'maybe_output_link_dialog' ) );
				// Block editor: enqueue React panel / ブロックエディタ：Reactパネルをエンキュー
				add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_block_editor_assets' ) );
			}
		}

		/**
		 * Enqueue scripts and styles for WordPress link dialog (site-internal link search).
		 *
		 * @access public
		 * @param string $hook_suffix The current admin page.
		 * @return void
		 */
		function enqueue_link_dialog_assets( $hook_suffix ) {
			if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
				return;
			}
			if ( ! $this->is_meta_box_screen() ) {
				return;
			}
			// ブロックエディタでReactパネルのビルドがある場合はレガシーアセット不要
			$screen     = get_current_screen();
			$asset_file = plugin_dir_path( __FILE__ ) . 'build/index.asset.php';
			if ( $screen && method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() && file_exists( $asset_file ) ) {
				return;
			}
			wp_enqueue_script( 'wplink' );
			wp_enqueue_style( 'editor-buttons' );
			wp_enqueue_script(
				'vk-ltc-admin-link-dialog',
				plugins_url( 'js/admin-link-dialog.js', __FILE__ ),
				array( 'jquery', 'wplink' ),
				LTC_VERSION,
				true
			);
		}

		/**
		 * Output the WordPress link dialog HTML when not already present (e.g. Block Editor).
		 *
		 * @access public
		 * @return void
		 */
		function maybe_output_link_dialog() {
			if ( ! $this->is_meta_box_screen() ) {
				return;
			}
			if ( ! did_action( 'wp_enqueue_editor' ) ) {
				// Block Editor or no classic editor: output link dialog HTML manually.
				if ( ! class_exists( '_WP_Editors', false ) ) {
					require_once ABSPATH . 'wp-includes/class-wp-editor.php';
				}
				_WP_Editors::wp_link_dialog();
			}
		}

		/**
		 * translation function
		 * Load WordPress text domain in order to show translations
		 *
		 * @access public
		 * @return void
		 */
		function translation() {
			load_plugin_textdomain( 'vk-link-target-controller', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
		}

		/**
		 * redirection function
		 * Redirect to the associated link when an user tries to access directly a post that has a link to redirect to
		 * A relative path starting with a single slash is resolved from the path of the home URL, like rewrite_link().
		 * 投稿へ直接アクセスされたとき、設定されたリンクへリダイレクトする。
		 * 単一のスラッシュで始まる相対パスは、rewrite_link() と同じくホーム URL のパス部分を基準に解決する。
		 *
		 * @access public
		 * @return void
		 */
		function redirection() {

			global $post;
			// prevent unwanted redirection on admin or archive page.
			if ( isset( $post ) && ( is_single() || is_page() ) ) {
				$redirect = $this->has_redirection( $post->ID );
				// redirect to the associated link.
				// Specify ENT_QUOTES and UTF-8 explicitly because on PHP 8.0 or earlier the default flags ( ENT_COMPAT ) leave single quotes ( &#039; ) undecoded.
				// PHP 8.0 以前はデフォルトフラグ（ ENT_COMPAT ）ではシングルクォート（ &#039; ）が復元されないため、ENT_QUOTES と UTF-8 を明示する。
				if ( false != $redirect && $this->candidate_post_type() ) {
					$destination = esc_url( $redirect );
					// A relative path starting with a single slash needs the path of the home URL ( e.g. /blog ) like rewrite_link() does, or a site installed in a subdirectory is sent to the domain root. It stays relative so that nothing changes for a site installed in the domain root, and a protocol-relative URL ( //host/path ) is left as it is.
					// 単一のスラッシュで始まる相対パスには rewrite_link() と同じくホーム URL のパス部分（例: /blog ）が必要で、無いとサブディレクトリ設置のサイトでドメイン直下へ飛ぶ。ドメイン直下に設置したサイトで何も変わらないよう相対のまま渡し、プロトコル相対 URL（ //host/path ）はそのままにする.
					if ( 0 === strpos( $destination, '/' ) && 0 !== strpos( $destination, '//' ) ) {
						$destination = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) ) . $destination;
					}
					wp_redirect( html_entity_decode( $destination, ENT_QUOTES, 'UTF-8' ) );
					exit;
				}
			}
		}

		/**
		 * robots function
		 * Add a specific robots meta for posts that link to another content
		 *
		 * @access public
		 * @return void
		 */
		function robots() {
			global $post;

			if ( isset( $post ) ) {
				if ( false != $this->has_redirection( $post->ID ) && $this->candidate_post_type() ) {
					// remove WordPress default actions for the robots meta
					remove_action( 'wp_head', 'noindex', 1 );
					remove_action( 'wp_head', 'wp_no_robots' );
					// add specific meta robots
					if ( is_single() ) {
						add_action( 'wp_head', array( $this, 'robots_html' ), 2 );
					}
				}
			}
		}

		/**
		 * robots_output function
		 * Display HTML for the meta robots on the front end
		 *
		 * @access public
		 * @return void
		 */
		function robots_html() {
			echo '<meta name="robots" content="noindex,nofollow,noarchive,noodp,noydir" />' . "\n";
		}

		/**
		 * create_settings_page function
		 * Build the settings page
		 *
		 * @access public
		 * @link http://codex.wordpress.org/Settings_API WordPress documentation
		 * @link http://codex.wordpress.org/Function_Reference/add_options_page WordPress documentation
		 * @return void
		 */
		function create_settings_page() {

			// create page for user with permission.
			if ( current_user_can( $this->user_capability_settings ) ) {

				add_options_page(
					esc_html_x( 'VK Link Target Controller', 'settings page title', 'vk-link-target-controller' ),
					esc_html_x( 'Link Target Controller', 'admin menu link label', 'vk-link-target-controller' ),
					$this->user_capability_settings,
					'vk-ltc',
					array( $this, 'add_custom_setting_page' )
				);  // add link inside options menu and related settings page.

				register_setting(
					'vk-ltc-options',
					'vk_ltc_custom_post_types',
					array( $this, 'sanitize_settings' )
				); // create settings options in DB (use WordPress Settings API).

				register_setting(
					'vk-ltc-options',
					'vk_ltc_delete_data_on_uninstall',
					array(
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => array( $this, 'sanitize_delete_data_on_uninstall' ),
					)
				);
			}
		}

		/**
		 * settings_page_html function
		 * Display HTML for the settings page on WordPress admin
		 *
		 * @access public
		 * @return void
		 */
		function settings_page_html() {
			?>

			<div class="wrap" id="vk-link-target-controller">
				<h2><?php echo esc_html_x( 'VK Link Target Controller', 'settings page title', 'vk-link-target-controller' ); ?></h2>

				<div>
					<form method="post" action="options.php">
						<?php settings_fields( 'vk-ltc-options' ); // display nonce and other control hidden fields ?>
						<table class="form-table">
							<tr valign="top">
								<th scope="row">
									<?php esc_html_e( 'Display on the following post types', 'vk-link-target-controller' ); ?>
								</th>
								<td>
									<?php
									$post_types         = $this->get_public_post_types(); // array of post types to create a checkbox list
									$post_types['page'] = __( 'Pages' );
									foreach ( $post_types as $slug => $label ) {
										$options_exist = $this->get_option() ? $this->get_option() : array();
										$checked       = ( 0 != $options_exist && in_array( $slug, $options_exist ) ) ? 'checked="checked"' : '';
										?>
										<input type="checkbox" name="vk_ltc_custom_post_types[]" id="vk_ltc_custom_post_types-<?php echo $slug; ?>" value="<?php echo $slug; ?>" <?php echo $checked; ?> />
										<label for="vk_ltc_custom_post_types-<?php echo $slug; ?>"><?php echo $label; ?></label><br />
																					<?php
									}
									?>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Data on plugin deletion', 'vk-link-target-controller' ); ?></th>
								<td>
									<input type="hidden" name="vk_ltc_delete_data_on_uninstall" value="0" />
									<label for="vk_ltc_delete_data_on_uninstall">
										<input type="checkbox" name="vk_ltc_delete_data_on_uninstall" id="vk_ltc_delete_data_on_uninstall" value="1" aria-describedby="vk-ltc-uninstall-description vk-ltc-uninstall-warning" <?php checked( 1, get_option( 'vk_ltc_delete_data_on_uninstall', 0 ) ); ?> />
										<?php esc_html_e( 'Delete data when the plugin is deleted', 'vk-link-target-controller' ); ?>
									</label>
									<p class="description" id="vk-ltc-uninstall-description">
										<?php esc_html_e( 'Leave this unchecked to keep your data (default).', 'vk-link-target-controller' ); ?>
										<?php esc_html_e( 'To delete your data, check this option, save the changes, and then delete the plugin.', 'vk-link-target-controller' ); ?>
									</p>
									<p class="description" id="vk-ltc-uninstall-warning">
										<strong>
											<?php esc_html_e( 'Warning: The link target URLs and open-in-a-new-window settings for posts on this site, and this plugin\'s settings, will be permanently deleted and cannot be restored.', 'vk-link-target-controller' ); ?>
										</strong>
										<?php esc_html_e( 'Posts themselves and their content are not deleted.', 'vk-link-target-controller' ); ?>
										<?php esc_html_e( 'This setting applies only to this site, including on multisite networks.', 'vk-link-target-controller' ); ?>
									</p>
								</td>
							</tr>
						</table>
						<?php submit_button(); ?>
					</form>
				</div>

			</div>
			<?php
		}

		/**
		 * Normalize the uninstall preference to an explicit opt-in.
		 * 削除設定を明示的な ON/OFF に正規化する。
		 *
		 * @param mixed $input Submitted preference.
		 * @return int One when enabled, otherwise zero.
		 */
		public function sanitize_delete_data_on_uninstall( $input ) {
			return in_array( $input, array( 1, '1', true ), true ) ? 1 : 0;
		}

		/**
		 * sanitize_settings function
		 * Callback function that sanitizes the option's value
		 *
		 * @access public
		 * @param $input array of data sent by the form.
		 * @return void
		 */
		function sanitize_settings( $input ) {
			if ( isset( $input ) ) {
				// post types the meta box can be applied to.
				$post_types      = $this->get_public_post_types();
				$post_type_slugs = array_keys( $post_types );

				foreach ( $input as $slug_to_test ) {
					if ( ! in_array( sanitize_title( $slug_to_test ), $post_type_slugs ) ) {
						empty( $input );
					}
				}
			}
			return $input;
		}

		/**
		 * add_link_meta_box function
		 * Add the plugin meta box to the post edit screen
		 * Note: named that way to avoid conflicts with WordPress add_meta_box function
		 *
		 * @access public
		 * @link http://codex.wordpress.org/Function_Reference/add_meta_box WordPress documentation
		 * @return void
		 */
		function add_link_meta_box() {
			if ( ! $this->candidate_post_type() ) {
				return;
			}

			// In the block editor, hide the legacy meta box only when the React panel
			// build exists. If the build is missing, fall back to the legacy meta box
			// so the user can still edit link settings.
			// ブロックエディタでは、Reactパネルのビルドが存在する場合のみ
			// レガシーメタボックスを非表示にする。ビルドがない場合は
			// フォールバックとしてレガシーメタボックスを表示する。
			$screen     = get_current_screen();
			$asset_file = plugin_dir_path( __FILE__ ) . 'build/index.asset.php';
			if ( $screen && method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() && file_exists( $asset_file ) ) {
				add_meta_box(
					'vk-ltc-url',
					esc_html__( 'URL to redirect to', 'vk-link-target-controller' ),
					array( $this, 'render_meta_box' ),
					null,
					'normal',
					'high',
					array( '__back_compat_meta_box' => true )
				);
				return;
			}

			// Classic editor: register meta box without the flag.
			// クラシックエディタ：フラグなしでメタボックスを登録
			add_meta_box(
				'vk-ltc-url',
				esc_html__( 'URL to redirect to', 'vk-link-target-controller' ),
				array( $this, 'render_meta_box' ),
				null,
				'normal',
				'high'
			);
		}

		/**
		 * render_meta_box function
		 * Display HTML form for link insertion
		 *
		 * @access public
		 * @param WP_Post $post The object for the current post/custom post.
		 * @return void
		 */
		function render_meta_box( $post ) {

			// nonce field.
			wp_nonce_field( 'vk-ltc-link', 'vk-ltc-link-nonce' );

			// retrieve existing values from DB (empty if doesn't exist).
			$link   = get_post_meta( $post->ID, 'vk-ltc-link', true );
			$target = get_post_meta( $post->ID, 'vk-ltc-target', true );

			$checked = $target > 0 ? 'checked="checked"' : '';

			// Display the stored URL as is; urldecode() would change the destination on open-and-update. / 保存値をそのまま表示する。urldecode() すると開いて更新しただけで遷移先が変わる。
			// display form
			?>
			<p>
				<?php esc_html_e( 'If you enter an URL here your visitors will access that URL directly when they click on the title of this post in Recent Posts list.', 'vk-link-target-controller' ); ?><br>
				<?php esc_html_e( 'If you want to link to the file, please upload select the file from the "File Link" button.', 'vk-link-target-controller' ); ?>
			</p>
			<p>
				<label style="display:inline-block;width:150px;" for="vk-ltc-link-field"><?php esc_html_e( 'URL', 'vk-link-target-controller' ); ?></label>
				<input type="text" id="vk-ltc-link-field" name="vk-ltc-link-field" value="<?php echo esc_url( $link ); ?>" size="35" />
				<button type="button" class="vk-ltc-link-search-btn button button-default"><?php esc_html_e( 'Search internal link', 'vk-link-target-controller' ); ?></button>
				<button id="media_vk-ltc-link-field" class="media_btn button button-default"><?php esc_html_e( 'File Link', 'vk-link-target-controller' ); ?></button>
			</p>

<script type="text/javascript">
jQuery(document).ready(function($){
	var custom_uploader;
// var media_id = new Array(2);　//配列の宣言
// media_id[0] = "head_logo";
// media_id[1] = "foot_logo";

//for (i = 0; i < media_id.length; i++) {　//iという変数に0をいれループ一回ごとに加算する

		// var media_btn = '#media_' + media_id[i];
		// var media_target = '#' + media_id[i];
		jQuery('.media_btn').click(function(e) {
			media_target = jQuery(this).attr('id').replace(/media_/g,'#');
			e.preventDefault();
			if (custom_uploader) {
				custom_uploader.open();
				return;
			}
			custom_uploader = wp.media({
				title: 'Choose File',
				// 以下のコメントアウトを解除すると画像のみに限定される。
				// library: {
				//     type: 'image'
				// },
				button: {
					text: 'Choose File'
				},
				multiple: false, // falseにすると画像を1つしか選択できなくなる
			});
			custom_uploader.on('select', function() {
				var images = custom_uploader.state().get('selection');
				images.each(function(file){
					//$('#head_logo').append('<img src="'+file.toJSON().url+'" />');
					jQuery(media_target).attr('value', file.toJSON().url );
				});
			});
			custom_uploader.open();
		});
//}

});
</script>

			<p>
				<label style="display:inline-block;width:150px;" for="vk-ltc-target-check"><?php esc_html_e( 'Open the link in a separate window', 'vk-link-target-controller' ); ?></label>
				<input type="checkbox" id="vk-ltc-target-check" name="vk-ltc-target-check" <?php echo $checked; ?>/>
			</p>
			<?php
		}


		/**
		 * save_link function
		 * Save the link when the post is saved
		 *
		 * @access public
		 * @param int $post_id The ID of the post being saved.
		 * @return int $post_id|void The ID of the post or nothing if saved in DB.
		 */
		function save_link( $post_id ) {

			// kill unauthorized user (double verification).
			if ( ! current_user_can( $this->user_capability_link ) ) {
				wp_die( 'You do not have sufficient permissions to access this page.', 'vk-link-target-controller' );
			} else {
				// check form.
				if ( isset( $_POST['vk-ltc-link-field'] )
					&& wp_verify_nonce( $_POST['vk-ltc-link-nonce'] ?? '', 'vk-ltc-link' ) ) {

					// link field.
					if ( isset( $_POST['vk-ltc-link-field'] ) ) {
						// Preserve encoded URL components while sanitizing the raw database value. / エンコード済み URL の構成要素を保持しつつ、DB 保存用の値をサニタイズする.
						$link = wp_unslash( $_POST['vk-ltc-link-field'] );
						if ( is_string( $link ) ) {
							update_post_meta( $post_id, 'vk-ltc-link', esc_url_raw( $link ) );
						}

						/*
						//check is link is allowed content
						if ( $this->is_url( $link ) || empty( $link ) ) {
							//update the meta field
							update_post_meta( $post_id, 'vk-ltc-link', $link );
						}
						*/
					}

					// target blank option.
					if ( isset( $_POST['vk-ltc-target-check'] ) ) {
						update_post_meta( $post_id, 'vk-ltc-target', 1 );
					} else {
						update_post_meta( $post_id, 'vk-ltc-target', 0 );
					}
				}
				return $post_id;
			}
		}

		/**
		 * rewrite_link function
		 * Filter function for the_permalink filter
		 * Rewrite the link that the the_permalink() function prints out
		 *
		 * @access public
		 * @param int $post_id The ID of the post.
		 * @return string
		 */
		function rewrite_link( $post_id = 0 ) {

			$modified_url = '';

			$link   = get_post_meta( $post_id, 'vk-ltc-link', true );
			$target = get_post_meta( $post_id, 'vk-ltc-target', true );

			if ( empty( $link ) ) {
				$modified_url = get_permalink( $post_id );
			} elseif ( 0 === strpos( $link, 'http://' ) || 0 === strpos( $link, 'https://' ) ) {
				$modified_url = esc_url( $link ); // absolute url (external or internal full URL).
			} else {
				// relative path (internal): ensure single leading slash for home_url().
				$path         = '/' . ltrim( $link, '/' );
				$modified_url = esc_url( home_url( $path ) );
			}
			return $modified_url;
		}

		/**
		 * rewrite_link_filter function
		 * Wrapper function with the_permalink filter
		 * call rewrite_link for rewriting link
		 *
		 * @access public
		 * @param string      $orig_link Original permalink URL.
		 * @param int|WP_Post $post Post ID, WP_Post object, or 0. Default 0.
		 * @return string
		 */
		function rewrite_link_filter( $orig_link, $post = 0 ) {
			$modified_url = ''; // No need to esc_url(), it's done in rewrite_link().
			// the_permalink() without an argument passes 0, so resolve it to the current post with get_post(); otherwise the redirect URL is not printed.
			// 引数なしの the_permalink() は 0 を渡すため、get_post() で現在の投稿に解決する。解決しないとリダイレクト URL が出力されない。
			$target_post = get_post( $post );
			if ( $target_post ) {
				$modified_url = $this->rewrite_link( $target_post->ID );
			}

			if ( empty( $modified_url ) ) {
				// Rewrite failed ? Invalid $post ?
				// Back to $orig_link
				$modified_url = $orig_link;
			}
			return $modified_url;
		}

		/**
		 * is_url function
		 * Utility function to check if given string is an URL
		 *
		 * @access public
		 * @param string $url The string to test.
		 * @return bool
		 */
		function is_url( $url ) {

			$is_url     = false;
			$no_failure = true;

			// prevent parse_url from causing warning error
			$parse_url_fails_on = array(
				'http:///' => 8,
				'http://:' => 8,
			);

			foreach ( $parse_url_fails_on as $fail_on_this => $length ) {
				$check_on = substr( $url, 0, $length );
				if ( $check_on == $fail_on_this ) {
					$no_failure = false;
				}
			}

			if ( 'http://' != $url && $no_failure ) {
				$components = parse_url( $url );
				if ( false != $components && isset( $components->scheme ) ) {
					$is_url = true;
				}
			}
			return $is_url;
		}

		/**
		 * get_public_post_types function
		 * Utility function to get post types and custom post types slugs and labels
		 *
		 * @access public
		 * @return array( slug => label )
		 */
		function get_public_post_types() {

			$public_post_types = array();

			// default post type.
			$post_obj = get_post_type_object( 'post' );

			$public_post_types[ $post_obj->name ] = $post_obj->label;

			// gets all custom post types set PUBLIC.
			$args             = array(
				'public'   => true,
				'_builtin' => false,
			);
			$custom_types_obj = get_post_types( $args, 'objects' );

			foreach ( $custom_types_obj as $custom_type_obj ) {
				$public_post_types[ $custom_type_obj->name ] = $custom_type_obj->label;
			}

			return $public_post_types;
		}

		/**
		 * Get the saved option for enabled post types.
		 * 有効な投稿タイプのオプション値を取得する。
		 *
		 * @access public
		 * @return array Array of enabled post type slugs.
		 */
		function get_option() {
			$post_types         = $this->get_public_post_types(); // array of post types to create a checkbox list
			$post_types['page'] = __( 'Pages' );
			$post_types_slugs   = array_keys( $post_types );

			// Use a sentinel value to distinguish "option not found" from a falsy stored value.
			// センチネル値を使って「オプションが存在しない」と「falsy な保存値」を区別する。
			$sentinel = 'vk_ltc_option_not_found';

			// First, try the new option key.
			// まず新しいオプションキーを試す。
			$options = get_option( 'vk_ltc_custom_post_types', $sentinel );
			if ( $sentinel !== $options ) {
				return $options;
			}

			// Fall back to the legacy option key for environments where admin_init migration has not yet run.
			// admin_init の移行処理がまだ実行されていない環境のために、旧オプションキーにフォールバックする。
			$legacy_options = get_option( 'custom-post-types', $sentinel );
			if ( $sentinel !== $legacy_options ) {
				return $legacy_options;
			}

			// If neither key exists, return all public post type slugs as the default.
			// どちらのキーも存在しない場合は、全公開投稿タイプのスラッグをデフォルトとして返す。
			return $post_types_slugs;
		}

		/**
		 * has_redirection function
		 * Utility function to check if a post has a redirection link
		 *
		 * @access public
		 * @param int $post_id The ID of the post we want to check.
		 * @return string|bool The URL to redirect to or false is none.
		 */
		function has_redirection( $post_id ) {
			$link = get_post_meta( $post_id, 'vk-ltc-link', true );
			if ( empty( $link ) ) {
				return false;
			} else {
				return $link;
			}
		}

		/**
		 * Candidate_post_type function
		 * Utility function that checks if the plugin features should be activated for the current post type
		 * Used on both front and back end
		 *
		 * @access public
		 * @return bool
		 */
		function candidate_post_type() {
			$candidates   = $this->get_option();// post types where the meta box shows
			$current_post = get_post(); // object of the post being modified
			if ( ! $current_post ) {
				return false;
			}
			if ( ! empty( $candidates ) ) {
				if ( in_array( $current_post->post_type, $candidates ) ) {
					return true;
				} else {
					return false;
				}
			}
		}

		/**
		 * Check if the current admin screen is one where the meta box is shown.
		 * Used for admin_enqueue_scripts when get_post() may not be available (e.g. post-new.php).
		 *
		 * @access public
		 * @return bool
		 */
		function is_meta_box_screen() {
			$screen = get_current_screen();
			if ( ! $screen || 'post' !== $screen->base ) {
				return false;
			}
			$post_type    = isset( $screen->post_type ) ? $screen->post_type : 'post';
			$candidates   = $this->get_option();
			return ! empty( $candidates ) && in_array( $post_type, $candidates, true );
		}

		/**
		 * Enqueue the block editor React panel script.
		 * ブロックエディタ用Reactパネルスクリプトをエンキューする。
		 *
		 * @access public
		 * @return void
		 */
		function enqueue_block_editor_assets() {
			if ( ! $this->is_meta_box_screen() ) {
				return;
			}

			$asset_file = plugin_dir_path( __FILE__ ) . 'build/index.asset.php';
			if ( ! file_exists( $asset_file ) ) {
				return;
			}

			$asset = include $asset_file;

			// Add dependencies for wp.media() and wpLink dialog.
			// メディアアップローダーの wp.media() と wpLink ダイアログに必要な依存を追加
			$dependencies   = $asset['dependencies'];
			$dependencies[] = 'media-upload';
			$dependencies[] = 'wp-media-utils';
			$dependencies[] = 'wplink';

			wp_enqueue_script(
				'vk-ltc-block-editor',
				plugins_url( 'build/index.js', __FILE__ ),
				$dependencies,
				$asset['version'],
				true
			);

			// Pass enabled post types to JS / 有効な投稿タイプをJSに渡す
			// array_values() ensures a numeric-indexed array for JS includes().
			// array_values() でJSの includes() に適した数値インデックス配列にする。
			$post_types = $this->get_option();
			if ( ! is_array( $post_types ) ) {
				$post_types = array();
			}
			wp_localize_script(
				'vk-ltc-block-editor',
				'vkLtcEditor',
				array( 'postTypes' => array_values( $post_types ) )
			);

			// Set script translations / 翻訳ファイルを設定
			wp_set_script_translations(
				'vk-ltc-block-editor',
				'vk-link-target-controller',
				plugin_dir_path( __FILE__ ) . 'languages'
			);
		}

		/**
		 * Ajax_rewrite_ids function
		 * Used by jQuery script to dynamically add target="_blank" on the corresponding posts
		 *
		 * @access public
		 * @return void
		 */
		function ajax_rewrite_ids() {

			$ids = array();

			$post_types         = $this->get_public_post_types();
			$post_types_slugs   = array_keys( $post_types );
			$post_types_slugs[] = 'page';

			// get posts with specific post meta and post meta value.
			$args  = array(
				'posts_per_page' => -1,
				'paged'          => 0,
				'post_type'      => $post_types_slugs,
				'post_status'    => 'publish',
				'meta_key'       => 'vk-ltc-link',
			);
			$query = new WP_Query( $args );

			// create array( 'id' => object ) of ids from the posts found in the query.
			if ( $query->found_posts > 0 ) {
				$matching_posts = $query->posts;
				foreach ( $matching_posts as $post ) {
					$link   = get_post_meta( $post->ID, 'vk-ltc-link', true );
					$target = get_post_meta( $post->ID, 'vk-ltc-target', true );

					// リダイレクト先のURLが空でない場合のみ情報を追加
					if ( ! empty( $link ) ) {
						// rewrite_link() は表示用に esc_url() でエンティティ化されているため、
						// JSON経由でJavaScriptへ渡しhrefへ直接設定する際は html_entity_decode() で復元する。
						// Specify ENT_QUOTES and UTF-8 explicitly because on PHP 8.0 or earlier the default flags ( ENT_COMPAT ) leave single quotes ( &#039; ) undecoded.
						// PHP 8.0 以前はデフォルトフラグ（ ENT_COMPAT ）ではシングルクォート（ &#039; ）が復元されないため、ENT_QUOTES と UTF-8 を明示する。
						$redirect_url = html_entity_decode( $this->rewrite_link( $post->ID ), ENT_QUOTES, 'UTF-8' );
						// ログイン済みかつ編集権限がある場合のみ編集URLを含める。
						// get_edit_post_link() はコンテキスト '' で raw URL を返す（JSON用）。
						// 権限がないユーザーには空文字列が返る。
						$ids[ $post->ID ] = array(
							're' => $redirect_url,
							'pl' => get_permalink( $post->ID ),
							'tg' => (int) $target,
							'el' => (string) get_edit_post_link( $post->ID, '' ),
						);
					}
				}
			}

			// Convert php array to json format for use in jQuery.
			$json_ids = json_encode( $ids );

			// Send data to the front.
			header( 'Content-Type: application/json' );
			echo $json_ids;
			// wp_die() (not a raw exit) so that WP_Ajax_UnitTestCase can intercept
			// termination and make this handler unit-testable.
			wp_die();
		}
	}

}

// instanciation
$vk_link_target_controller = new VK_Link_Target_Controller();

if ( isset( $vk_link_target_controller ) ) {
	// Activate on front.
	add_action( 'the_post', array( $vk_link_target_controller, 'initialize_front' ), 1 );
	add_action( 'wp_enqueue_scripts', array( $vk_link_target_controller, 'initialize_front_script' ) );
	add_action( 'init', array( $vk_link_target_controller, 'register_ajax_ids_actions' ) );
	add_action( 'wp', array( $vk_link_target_controller, 'redirection' ) );
	add_action( 'get_header', array( $vk_link_target_controller, 'robots' ) );
	// Set up admin.
	add_action( 'admin_init', array( $vk_link_target_controller, 'initialize_admin' ) );
	add_action( 'admin_menu', array( $vk_link_target_controller, 'create_settings_page' ) );
	add_action( 'plugins_loaded', array( $vk_link_target_controller, 'translation' ) );
}

/**
 * Migrate the option key from 'custom-post-types' to 'vk_ltc_custom_post_types'.
 * オプションキーを 'custom-post-types' から 'vk_ltc_custom_post_types' に移行する。
 *
 * Runs on admin_init to handle existing installations.
 * 既存インストールに対応するため admin_init で実行する。
 * Only migrates if the old key exists in the database; once migrated, the old key
 * is deleted so this check has no ongoing performance cost.
 * 旧キーがデータベースに存在する場合のみ移行する。移行後は旧キーを削除するため、
 * 以降のパフォーマンスコストはない。
 *
 * @return void
 */
function vk_ltc_migrate_option_key() {
	$old_key   = 'custom-post-types';
	$new_key   = 'vk_ltc_custom_post_types';
	$sentinel  = 'vk_ltc_option_not_found';

	// Check if the old option key exists in the database.
	// Use a unique sentinel value to distinguish "key not found" from a stored value.
	// 旧オプションキーがデータベースに存在するか確認する。
	// ユニークなセンチネル値を使い、「キーが見つからない」と「保存された値」を区別する。
	$old_value = get_option( $old_key, $sentinel );

	// If the old key does not exist, no migration is needed.
	// 旧キーが存在しない場合、移行は不要。
	if ( $sentinel === $old_value ) {
		return;
	}

	// Only migrate if the new key does not already have a value.
	// 新キーにまだ値が設定されていない場合のみ移行する。
	$new_value = get_option( $new_key, $sentinel );
	if ( $sentinel === $new_value ) {
		update_option( $new_key, $old_value );
	}

	// Delete the old option key after migration.
	// 移行後に旧オプションキーを削除する。
	delete_option( $old_key );
}
add_action( 'admin_init', 'vk_ltc_migrate_option_key' );
