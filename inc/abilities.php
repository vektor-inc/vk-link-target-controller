<?php
/**
 * Abilities that let AI read and change the redirect settings through VK AI Connector.
 * VK AI Connector を通して、AI がリダイレクトの設定を読み書きするためのアビリティ。
 *
 * @package vk-link-target-controller
 */

defined( 'ABSPATH' ) || exit;

/**
 * Check whether the abilities can be registered safely on this site.
 * このサイトでアビリティを安全に登録できるかを判定する。
 *
 * Without the permission API of VK AI Connector the permission chosen by the user cannot be checked.
 * VK AI Connector の許可の仕組みが無いと、利用者の許可を確認できない。
 *
 * @param string $permissions_class Class name of the permission API. / 許可の API のクラス名.
 * @return bool True if WordPress is 6.9 or later and the permission API is available. / WordPress 6.9 以上で許可の API が使える場合は true.
 */
function vk_ltc_is_ai_connector_supported( $permissions_class = '\VektorInc\AiConnectorCore\Permissions' ) {
	// "-alpha" keeps pre-releases of 6.9 included. / 6.9 の開発版も含めるために "-alpha" と比較する.
	return version_compare( get_bloginfo( 'version' ), '6.9-alpha', '>=' )
		&& method_exists( $permissions_class, 'register_item' )
		&& method_exists( $permissions_class, 'check' );
}

/**
 * Register the items shown in the AI permission settings of VK AI Connector.
 * VK AI Connector の「AI に任せる操作」に表示する項目を登録する。
 *
 * @param string $permissions_class Class name of the permission API. / 許可の API のクラス名.
 * @return void
 */
function vk_ltc_register_ai_permissions( $permissions_class = '\VektorInc\AiConnectorCore\Permissions' ) {
	if ( ! vk_ltc_is_ai_connector_supported( $permissions_class ) ) {
		return;
	}

	$common = array(
		'group'       => 'vk-link-target-controller',
		'group_label' => __( 'URL to redirect to', 'vk-link-target-controller' ),
	);

	// Reading. / 読み取り.
	$permissions_class::register_item(
		'vk-link-target-controller/get-redirect',
		$common + array(
			'label'   => __( 'Read the redirect URL settings', 'vk-link-target-controller' ),
			'note'    => '',
			'ability' => 'vk-link-target-controller/get-redirect',
		)
	);

	// Changing is denied until the user turns it on. / 書き換えは利用者がオンにするまで拒否する.
	$permissions_class::register_item(
		'vk-link-target-controller/update-redirect',
		$common + array(
			'label'          => __( 'Change the redirect URL settings', 'vk-link-target-controller' ),
			'note'           => __( 'On published posts, links change immediately, and visitors who open the post are sent to the URL.', 'vk-link-target-controller' ),
			'ability'        => 'vk-link-target-controller/update-redirect',
			'default_denied' => true,
		)
	);
}

/**
 * Register the ability category.
 * アビリティのカテゴリーを登録する。
 *
 * @param string $permissions_class Class name of the permission API. / 許可の API のクラス名.
 * @return void
 */
function vk_ltc_register_ability_category( $permissions_class = '\VektorInc\AiConnectorCore\Permissions' ) {
	if ( ! vk_ltc_is_ai_connector_supported( $permissions_class ) ) {
		return;
	}

	wp_register_ability_category(
		'vk-link-target-controller',
		array(
			'label'       => __( 'VK Link Target Controller', 'vk-link-target-controller' ),
			'description' => __( 'Read and change the redirect URL settings of posts.', 'vk-link-target-controller' ),
		)
	);
}

/**
 * Register the abilities to read and change the redirect settings.
 * リダイレクトの設定を読み書きするアビリティを登録する。
 *
 * @param string $permissions_class Class name of the permission API. / 許可の API のクラス名.
 * @return void
 */
function vk_ltc_register_abilities( $permissions_class = '\VektorInc\AiConnectorCore\Permissions' ) {
	if ( ! vk_ltc_is_ai_connector_supported( $permissions_class ) ) {
		return;
	}

	// Schemas shared by both abilities. / 2 つのアビリティで共通のスキーマ.
	$post_id       = array(
		'type'        => 'integer',
		'minimum'     => 1,
		'description' => __( 'ID of the post or page.', 'vk-link-target-controller' ),
	);
	$output_schema = array(
		'type'       => 'object',
		'properties' => array(
			'post_id'            => array( 'type' => 'integer' ),
			'url'                => array( 'type' => 'string' ),
			'open_in_new_window' => array( 'type' => 'boolean' ),
		),
	);
	$post_types    = __( 'Works only on posts of the post types enabled in the plugin settings.', 'vk-link-target-controller' );

	// Reading. / 読み取り.
	wp_register_ability(
		'vk-link-target-controller/get-redirect',
		array(
			'label'               => __( 'Read the redirect URL settings', 'vk-link-target-controller' ),
			'description'         => implode(
				' ',
				array(
					__( 'Return the redirect URL of a post and whether the link opens in a separate window.', 'vk-link-target-controller' ),
					__( 'An empty url means that no redirect URL is set.', 'vk-link-target-controller' ),
					$post_types,
				)
			),
			'category'            => 'vk-link-target-controller',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array( 'post_id' => $post_id ),
				'required'             => array( 'post_id' ),
				'additionalProperties' => false,
			),
			'output_schema'       => $output_schema,
			'permission_callback' => 'vk_ltc_get_redirect_permission',
			'execute_callback'    => 'vk_ltc_execute_get_redirect',
			'meta'                => array(
				'mcp'         => array( 'public' => true ),
				'annotations' => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
			),
		)
	);

	// Changing. / 書き換え.
	wp_register_ability(
		'vk-link-target-controller/update-redirect',
		array(
			'label'               => __( 'Change the redirect URL settings', 'vk-link-target-controller' ),
			'description'         => implode(
				' ',
				array(
					__( 'Change the redirect URL of a post and whether the link opens in a separate window.', 'vk-link-target-controller' ),
					__( 'While a redirect URL is set, links to the post lead to that URL instead of the post.', 'vk-link-target-controller' ),
					__( 'Visitors who open the post directly are also sent to that URL.', 'vk-link-target-controller' ),
					__( 'Send at least one of url and open_in_new_window.', 'vk-link-target-controller' ),
					__( 'A field that you omit is not changed.', 'vk-link-target-controller' ),
					__( 'The response contains only the fields that you sent.', 'vk-link-target-controller' ),
					__( 'Changes to a published post take effect on the site immediately.', 'vk-link-target-controller' ),
					$post_types,
				)
			),
			'category'            => 'vk-link-target-controller',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'post_id'            => $post_id,
					'url'                => array(
						'type'        => 'string',
						'description' => implode(
							' ',
							array(
								__( 'A full URL such as https://example.com/, or a path within this site that starts with a slash such as /about/.', 'vk-link-target-controller' ),
								__( 'Send an empty string to remove the redirect URL.', 'vk-link-target-controller' ),
								__( 'Omit to keep the current URL.', 'vk-link-target-controller' ),
							)
						),
					),
					'open_in_new_window' => array(
						'type'        => 'boolean',
						'description' => implode(
							' ',
							array(
								__( 'Whether to open the link in a separate window.', 'vk-link-target-controller' ),
								__( 'Omit to keep the current setting.', 'vk-link-target-controller' ),
							)
						),
					),
				),
				'required'             => array( 'post_id' ),
				'additionalProperties' => false,
			),
			'output_schema'       => $output_schema,
			'permission_callback' => 'vk_ltc_update_redirect_permission',
			'execute_callback'    => 'vk_ltc_execute_update_redirect',
			'meta'                => array(
				'mcp'         => array( 'public' => true ),
				'annotations' => array(
					'readonly'    => false,
					'destructive' => true,
					'idempotent'  => true,
				),
			),
		)
	);
}

/**
 * Check the WordPress capability for the post, then the permission chosen by the user.
 * 対象の投稿への WordPress の権限を確認してから、利用者が AI に任せた許可を確認する。
 *
 * @param array  $input Ability input. / アビリティの入力.
 * @param string $key   Permission item key. / 許可の項目キー.
 * @return bool|WP_Error True if allowed. / 許可されていれば true.
 */
function vk_ltc_check_redirect_permission( $input, $key ) {
	$post_id = isset( $input['post_id'] ) ? (int) $input['post_id'] : 0;
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return false;
	}
	return \VektorInc\AiConnectorCore\Permissions::check( get_current_user_id(), $key );
}

/**
 * Permission callback of get-redirect.
 * get-redirect の権限コールバック。
 *
 * @param array $input Ability input. / アビリティの入力.
 * @return bool|WP_Error True if allowed. / 許可されていれば true.
 */
function vk_ltc_get_redirect_permission( $input ) {
	return vk_ltc_check_redirect_permission( $input, 'vk-link-target-controller/get-redirect' );
}

/**
 * Permission callback of update-redirect.
 * update-redirect の権限コールバック。
 *
 * @param array $input Ability input. / アビリティの入力.
 * @return bool|WP_Error True if allowed. / 許可されていれば true.
 */
function vk_ltc_update_redirect_permission( $input ) {
	return vk_ltc_check_redirect_permission( $input, 'vk-link-target-controller/update-redirect' );
}

/**
 * Check that the post belongs to a post type enabled in the plugin settings.
 * 投稿が、プラグインの設定で有効な投稿タイプのものかを確認する。
 *
 * This is not part of the permission callback so that the reason reaches the AI.
 * 理由が AI に届くように、権限コールバックではなく実行時に確認する。
 *
 * @param int $post_id Post ID. / 投稿 ID.
 * @return true|WP_Error True if the post is a target. / 対象の投稿なら true.
 */
function vk_ltc_check_redirect_target( $post_id ) {
	$vk_ltc     = new VK_Link_Target_Controller();
	$post_types = $vk_ltc->get_option();
	// The saved option can be empty or not an array. / 保存値は空や配列以外の場合がある.
	$post_types = is_array( $post_types ) ? array_filter( $post_types, 'is_string' ) : array();
	$post_type  = (string) get_post_type( $post_id );

	if ( in_array( $post_type, $post_types, true ) ) {
		return true;
	}

	// Name the post type as it appears on the screens. / 画面に表示される名前で投稿タイプを示す.
	$post_type_object = get_post_type_object( $post_type );
	$post_type_label  = $post_type_object && $post_type_object->label ? $post_type_object->label : $post_type;

	// Same post types as the checkboxes on the settings screen. / 設定画面のチェックボックスと同じ投稿タイプ.
	$selectable   = array_keys( $vk_ltc->get_public_post_types() );
	$selectable[] = 'page';

	if ( in_array( $post_type, $selectable, true ) ) {
		$messages = array(
			/* translators: %s: post type name. */
			sprintf( __( 'The redirect URL settings are not enabled for the post type "%s".', 'vk-link-target-controller' ), $post_type_label ),
			/* translators: %s: URL of the settings screen. */
			sprintf( __( 'An administrator can select it under "Display on the following post types" in Settings > Link Target Controller: %s', 'vk-link-target-controller' ), admin_url( 'options-general.php?page=vk-ltc' ) ),
		);
	} else {
		$messages = array(
			/* translators: %s: post type name. */
			sprintf( __( 'The post type "%s" cannot use the redirect URL settings.', 'vk-link-target-controller' ), $post_type_label ),
		);
	}
	return new WP_Error( 'vk_ltc_unsupported_post_type', implode( ' ', $messages ), array( 'status' => 400 ) );
}

/**
 * Get the stored redirect settings of a post.
 * 投稿に保存されているリダイレクトの設定を取得する。
 *
 * @param int $post_id Post ID. / 投稿 ID.
 * @return array Post ID, URL (empty if not set) and whether to open in a new window. / 投稿 ID・URL（未設定は空文字）・別ウィンドウで開くか.
 */
function vk_ltc_get_redirect_settings( $post_id ) {
	return array(
		'post_id'            => $post_id,
		'url'                => (string) get_post_meta( $post_id, 'vk-ltc-link', true ),
		// Same condition as the checkbox on the edit screen. / 編集画面のチェックボックスと同じ条件.
		'open_in_new_window' => (int) get_post_meta( $post_id, 'vk-ltc-target', true ) > 0,
	);
}

/**
 * Execute get-redirect.
 * get-redirect を実行する。
 *
 * @param array $input Ability input. / アビリティの入力.
 * @return array|WP_Error Redirect settings. / リダイレクトの設定.
 */
function vk_ltc_execute_get_redirect( $input ) {
	$post_id = (int) $input['post_id'];

	$target = vk_ltc_check_redirect_target( $post_id );
	if ( is_wp_error( $target ) ) {
		return $target;
	}

	return vk_ltc_get_redirect_settings( $post_id );
}

/**
 * Check whether a sanitized URL leads to its intended destination from post lists.
 * サニタイズ後の URL が、投稿の一覧から意図した宛先へつながるかを判定する。
 *
 * The rewrite_link() method treats a value that does not start with lowercase "http://" or "https://" as a path
 * within this site, so other values such as "//host/path" or "ftp://" would lead to a wrong page.
 * rewrite_link() は小文字の "http://" か "https://" で始まらない値をサイト内のパスとして扱うため、
 * "//host/path" や "ftp://" などは誤ったページへつながる。
 *
 * @param string $url URL returned by esc_url_raw(). / esc_url_raw() が返した URL.
 * @return bool True for a path starting with a single slash, or a "http(s)://" URL with a usable host and port. / スラッシュ 1 つで始まるパスか、使えるホストとポートがある "http(s)://" の URL なら true.
 */
function vk_ltc_is_allowed_redirect_url( $url ) {
	// A path within this site. / サイト内のパス.
	if ( 0 === strpos( $url, '/' ) ) {
		return 0 !== strpos( $url, '//' );
	}

	// A full URL, split into scheme, user information, host and port. The port is digits only. / 完全な URL をスキーム・ユーザー情報・ホスト・ポートに分ける。ポートは数字だけ.
	// PHP reads ports such as "443." or "+443" as 443, but browsers cannot open them. / PHP は "443." や "+443" を 443 と解釈するが、ブラウザーは開けない.
	$pattern = '~^https?://(?:[^/?#]*@)?(\[[^\]/?#]+\]|[^:/?#@\[\]]+)(?::[0-9]*)?(?=[/?#]|$)~D';
	// wp_parse_url() fails when the port is out of range. / ポートが範囲外だと wp_parse_url() が失敗する.
	if ( false === wp_parse_url( $url ) || ! preg_match( $pattern, $url, $matches ) ) {
		return false;
	}
	$host = $matches[1];

	// An IPv6 address in square brackets. / 角かっこで囲んだ IPv6 アドレス.
	if ( '[' === substr( $host, 0, 1 ) ) {
		return false !== filter_var( substr( $host, 1, -1 ), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 );
	}

	// Browsers decode the host and ignore these invisible characters. / ブラウザーはホストを復号し、これらの見えない文字を無視する.
	$host = str_replace( array( "\u{00AD}", "\u{200B}", "\u{2060}", "\u{FEFF}" ), '', rawurldecode( $host ) );

	// Four decimal numbers without leading zeros are meant as an IPv4 address. / 先頭にゼロが無い 10 進数 4 つは IPv4 アドレスとして扱う.
	if ( preg_match( '/^(?:(?:0|[1-9][0-9]*)\.){3}(?:0|[1-9][0-9]*)\.?$/D', $host ) ) {
		return false !== filter_var( rtrim( $host, '.' ), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 );
	}

	// Accept only letters, marks, numbers, symbols such as emoji, and characters that separate labels. / 文字・結合文字・数字・絵文字などの記号と、区切りに使う文字だけを受け付ける.
	// Invalid UTF-8 never matches because of the u flag. / u 修飾子により、不正な UTF-8 は一致しない.
	// U+00B7, U+0375, U+05F3, U+05F4, U+0F0B, U+200C and U+200D are used in internationalized domain names (RFC 5892). / これらは国際化ドメイン名で使う文字（RFC 5892）.
	// The lookahead refuses a host without any letter, number or symbol, such as one of invisible characters only. / 先読みで、見えない文字だけのような文字・数字・記号が無いホストを拒否する.
	return 1 === preg_match( '/^(?=.*[\p{L}\p{N}\p{So}])[\p{L}\p{M}\p{N}\p{So}\x{1F3FB}-\x{1F3FF}\-._。．｡・－\x{00B7}\x{0375}\x{05F3}\x{05F4}\x{0F0B}\x{200C}\x{200D}]+$/Du', $host );
}

/**
 * Execute update-redirect. Only the fields in the input are changed.
 * update-redirect を実行する。入力にある項目だけを変える。
 *
 * @param array $input Ability input. / アビリティの入力.
 * @return array|WP_Error Post ID and the fields that were sent and saved. / 投稿 ID と、送られて保存できた項目.
 */
function vk_ltc_execute_update_redirect( $input ) {
	$post_id = (int) $input['post_id'];

	$target = vk_ltc_check_redirect_target( $post_id );
	if ( is_wp_error( $target ) ) {
		return $target;
	}

	$has_url    = array_key_exists( 'url', $input );
	$has_window = array_key_exists( 'open_in_new_window', $input );
	if ( ! $has_url && ! $has_window ) {
		return new WP_Error( 'vk_ltc_nothing_to_update', __( 'Send at least one of url and open_in_new_window.', 'vk-link-target-controller' ), array( 'status' => 400 ) );
	}

	// Validate everything before saving anything. / 何かを保存する前に、すべての検証を終える.
	$url = '';
	if ( $has_url && '' !== $input['url'] ) {
		$url = is_string( $input['url'] ) ? esc_url_raw( $input['url'] ) : '';
		// An invalid value must not change the saved URL. / 不正な値で保存済みの URL を変えない.
		if ( ! vk_ltc_is_allowed_redirect_url( $url ) ) {
			$messages = array(
				__( 'The URL is not valid.', 'vk-link-target-controller' ),
				__( 'Use a full URL such as https://example.com/, or a path within this site such as /about/.', 'vk-link-target-controller' ),
				__( 'Nothing was changed.', 'vk-link-target-controller' ),
			);
			return new WP_Error( 'vk_ltc_invalid_url', implode( ' ', $messages ), array( 'status' => 400 ) );
		}
	}

	// Save only the fields that were sent. / 送られた項目だけを保存する.
	$response = array( 'post_id' => $post_id );
	$meta     = array();
	if ( $has_url ) {
		$response['url']     = $url;
		$meta['vk-ltc-link'] = array( 'url', $url );
	}
	if ( $has_window ) {
		// The input is not sanitized by the Abilities API, so "false" can arrive as a string. / Abilities API は入力を変換しないため、文字列の "false" が届くことがある.
		$response['open_in_new_window'] = rest_sanitize_boolean( $input['open_in_new_window'] );
		$meta['vk-ltc-target']          = array( 'open_in_new_window', $response['open_in_new_window'] ? '1' : '0' );
	}

	$failed = array();
	foreach ( $meta as $meta_key => list( $field, $value ) ) {
		// update_post_meta() unslashes the value. / update_post_meta() はスラッシュを取り除く.
		update_post_meta( $post_id, $meta_key, wp_slash( $value ) );
		// update_post_meta() also returns false for an unchanged value, so compare the stored value itself. / update_post_meta() は同じ値でも false を返すため、保存されている値そのもので判定する.
		if ( get_post_meta( $post_id, $meta_key, true ) !== $value ) {
			$failed[] = $field;
		}
	}
	if ( $failed ) {
		$messages = array(
			/* translators: %s: comma-separated field names. */
			sprintf( __( 'These fields were not saved: %s.', 'vk-link-target-controller' ), implode( ', ', $failed ) ),
			__( 'Try again, or check the settings on the post edit screen.', 'vk-link-target-controller' ),
		);
		return new WP_Error(
			'vk_ltc_update_failed',
			implode( ' ', $messages ),
			array(
				'status'        => 500,
				'post_id'       => $post_id,
				'failed_fields' => $failed,
			)
		);
	}

	return $response;
}

// No arguments are passed so that the default class name is used. / 引数を渡さず、既定のクラス名を使う.
add_action( 'vk_ai_connector_core_permissions_init', 'vk_ltc_register_ai_permissions', 10, 0 );
add_action( 'wp_abilities_api_categories_init', 'vk_ltc_register_ability_category', 10, 0 );
add_action( 'wp_abilities_api_init', 'vk_ltc_register_abilities', 10, 0 );
