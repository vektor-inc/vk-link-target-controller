<?php
/**
 * Tests of the abilities that let AI read and change the redirect settings.
 * AI がリダイレクトの設定を読み書きするアビリティのテスト。
 *
 * @package Vk_Link_Target_Controller
 */

use VektorInc\AiConnectorCore\Permissions;

if ( ! class_exists( '\VektorInc\AiConnectorCore\Permissions' ) ) {
	require_once __DIR__ . '/stubs/class-permissions.php';
}

/**
 * Abilities test case.
 */
class AbilitiesTest extends WP_UnitTestCase {

	const GET_NAME    = 'vk-link-target-controller/get-redirect';
	const UPDATE_NAME = 'vk-link-target-controller/update-redirect';

	/**
	 * Register the items and abilities, and log in as an administrator.
	 */
	public function set_up() {
		parent::set_up();

		if ( ! function_exists( 'wp_register_ability' ) ) {
			$this->markTestSkipped( 'The Abilities API requires WordPress 6.9 or later.' );
		}

		// The tests control the stub, which the real class does not allow. / テストはスタブを操作するため、本物のクラスでは実行できない.
		if ( ! defined( Permissions::class . '::IS_STUB' ) ) {
			$this->markTestSkipped( 'VK AI Connector is loaded, so its permission API cannot be replaced by the stub.' );
		}

		register_post_type( 'vk_ltc_cpt', array( 'public' => true ) );
		register_post_type(
			'vk_ltc_off',
			array(
				'public' => true,
				'label'  => 'Off Items',
			)
		);
		register_post_type(
			'vk_ltc_private',
			array(
				'public' => false,
				'label'  => 'Private Items',
			)
		);
		update_option( 'vk_ltc_custom_post_types', array( 'post', 'page', 'vk_ltc_cpt' ) );
		// WP_UnitTestCase removes registered meta after each test. / 登録したメタはテストごとに消される.
		vk_ltc_register_post_meta();

		Permissions::$items   = array();
		Permissions::$allowed = array( self::GET_NAME, self::UPDATE_NAME );
		vk_ltc_register_ai_permissions();

		// Instantiating the registries fires their init actions. / レジストリの生成で初期化アクションが発火する.
		WP_Ability_Categories_Registry::get_instance();
		WP_Abilities_Registry::get_instance();
		$this->unregister_abilities();
		$this->run_in_action( 'wp_abilities_api_categories_init', 'vk_ltc_register_ability_category' );
		$this->run_in_action( 'wp_abilities_api_init', 'vk_ltc_register_abilities' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Remove what set_up() registered.
	 */
	public function tear_down() {
		if ( function_exists( 'wp_register_ability' ) ) {
			$this->unregister_abilities();
			unregister_post_type( 'vk_ltc_cpt' );
			unregister_post_type( 'vk_ltc_off' );
			unregister_post_type( 'vk_ltc_private' );
		}
		parent::tear_down();
	}

	/**
	 * Run a registration function as if the action were firing.
	 *
	 * @param string   $action   Action name.
	 * @param callable $callback Registration function.
	 * @param array    $args     Arguments.
	 */
	private function run_in_action( $action, $callback, $args = array() ) {
		global $wp_current_filter;
		$wp_current_filter[] = $action;
		call_user_func_array( $callback, $args );
		array_pop( $wp_current_filter );
	}

	/**
	 * Unregister the abilities and the category of this plugin.
	 */
	private function unregister_abilities() {
		foreach ( array( self::GET_NAME, self::UPDATE_NAME ) as $name ) {
			if ( wp_has_ability( $name ) ) {
				wp_unregister_ability( $name );
			}
		}
		if ( wp_has_ability_category( 'vk-link-target-controller' ) ) {
			wp_unregister_ability_category( 'vk-link-target-controller' );
		}
	}

	/**
	 * Create a post with redirect meta.
	 *
	 * @param string      $post_type Post type.
	 * @param string|null $url       Redirect URL, or null for no meta.
	 * @param int|null    $window    New window flag, or null for no meta.
	 * @return int Post ID.
	 */
	private function create_post( $post_type = 'post', $url = null, $window = null ) {
		$post_id = self::factory()->post->create( array( 'post_type' => $post_type ) );
		if ( null !== $url ) {
			update_post_meta( $post_id, 'vk-ltc-link', $url );
		}
		if ( null !== $window ) {
			update_post_meta( $post_id, 'vk-ltc-target', $window );
		}
		return $post_id;
	}

	/**
	 * Only WordPress 6.9 or later with the permission API is supported.
	 * WordPress 6.9 以上で許可の API がある場合だけ対応する.
	 */
	public function test_vk_ltc_is_ai_connector_supported() {
		global $wp_version;
		$original = $wp_version;
		$class    = '\VektorInc\AiConnectorCore\Permissions';

		$test_cases = array(
			array(
				'test_condition_name' => 'WordPress 6.9 で許可の API がある場合 => true',
				'version'             => '6.9',
				'class'               => $class,
				'expected'            => true,
			),
			array(
				'test_condition_name' => 'WordPress 6.9 の RC 版の場合 => true',
				'version'             => '6.9-RC1',
				'class'               => $class,
				'expected'            => true,
			),
			array(
				'test_condition_name' => 'WordPress 6.8 の場合 => false',
				'version'             => '6.8.3',
				'class'               => $class,
				'expected'            => false,
			),
			array(
				'test_condition_name' => '許可の API のクラスが無い場合 => false',
				'version'             => '6.9',
				'class'               => '\VektorInc\AiConnectorCore\Missing',
				'expected'            => false,
			),
			array(
				'test_condition_name' => 'register_item() を持たない古い版の場合 => false',
				'version'             => '6.9',
				'class'               => 'stdClass',
				'expected'            => false,
			),
		);

		foreach ( $test_cases as $case ) {
			$wp_version = $case['version'];
			$actual     = vk_ltc_is_ai_connector_supported( $case['class'] );
			$wp_version = $original;
			$this->assertSame( $case['expected'], $actual, $case['test_condition_name'] );
		}
	}

	/**
	 * Only changing is denied by default.
	 * 書き換えだけを初期拒否にする.
	 */
	public function test_vk_ltc_register_ai_permissions() {
		$this->assertSame( array( self::GET_NAME, self::UPDATE_NAME ), array_keys( Permissions::$items ) );
		$this->assertFalse( Permissions::$items[ self::GET_NAME ]['default_denied'], '読み取りは初期拒否にしない' );
		$this->assertTrue( Permissions::$items[ self::UPDATE_NAME ]['default_denied'], '書き換えは初期拒否にする' );
		$this->assertNotSame( '', Permissions::$items[ self::UPDATE_NAME ]['note'] );
		$this->assertSame( 10, has_action( 'vk_ai_connector_core_permissions_init', 'vk_ltc_register_ai_permissions' ) );

		Permissions::$items = array();
		vk_ltc_register_ai_permissions( '\VektorInc\AiConnectorCore\Missing' );
		$this->assertSame( array(), Permissions::$items, '許可の API が無い場合は何も登録しない' );
	}

	/**
	 * The category is registered only with the permission API.
	 * 許可の API がある場合だけカテゴリーを登録する.
	 */
	public function test_vk_ltc_register_ability_category() {
		$this->assertTrue( wp_has_ability_category( 'vk-link-target-controller' ) );
		$this->assertSame( 10, has_action( 'wp_abilities_api_categories_init', 'vk_ltc_register_ability_category' ) );

		$this->unregister_abilities();
		$this->run_in_action( 'wp_abilities_api_categories_init', 'vk_ltc_register_ability_category', array( '\VektorInc\AiConnectorCore\Missing' ) );
		$this->assertFalse( wp_has_ability_category( 'vk-link-target-controller' ), '許可の API が無い場合は何も登録しない' );
	}

	/**
	 * Annotations and schemas of the abilities.
	 * アビリティの annotations とスキーマ.
	 */
	public function test_vk_ltc_register_abilities() {
		$test_cases = array(
			array(
				'test_condition_name' => '読み取りは readonly で破壊的でない',
				'name'                => self::GET_NAME,
				'expected'            => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
			),
			array(
				'test_condition_name' => '書き換えは readonly でなく破壊的',
				'name'                => self::UPDATE_NAME,
				'expected'            => array(
					'readonly'    => false,
					'destructive' => true,
					'idempotent'  => true,
				),
			),
		);
		foreach ( $test_cases as $case ) {
			$ability = wp_get_ability( $case['name'] );
			$this->assertSame( $case['expected'], $ability->get_meta()['annotations'], $case['test_condition_name'] );
			$this->assertTrue( $ability->get_meta()['mcp']['public'], $case['test_condition_name'] );
			$this->assertFalse( $ability->get_input_schema()['additionalProperties'], $case['test_condition_name'] );
		}
		$this->assertSame( 10, has_action( 'wp_abilities_api_init', 'vk_ltc_register_abilities' ) );

		$this->unregister_abilities();
		$this->run_in_action( 'wp_abilities_api_init', 'vk_ltc_register_abilities', array( '\VektorInc\AiConnectorCore\Missing' ) );
		$this->assertFalse( wp_has_ability( self::GET_NAME ), '許可の API が無い場合は何も登録しない' );
		$this->assertFalse( wp_has_ability( self::UPDATE_NAME ), '許可の API が無い場合は何も登録しない' );
	}

	/**
	 * The capability and the permission are both required.
	 * WordPress の権限と許可の両方が必要.
	 */
	public function test_vk_ltc_check_redirect_permission() {
		$own_id      = $this->create_post();
		$contributor = self::factory()->user->create( array( 'role' => 'contributor' ) );
		$admin       = get_current_user_id();
		$both        = array( self::GET_NAME, self::UPDATE_NAME );
		$denied      = 'vk_ai_connector_core_ai_operation_denied';

		$test_cases = array(
			array(
				'test_condition_name' => '管理者で両方オンの場合 => 読み書きとも許可',
				'user'                => $admin,
				'allowed'             => $both,
				'post_id'             => $own_id,
				'expected'            => array( true, true ),
			),
			array(
				'test_condition_name' => 'すべて任せる（既定）の場合 => 読み取りのみ許可',
				'user'                => $admin,
				'allowed'             => null,
				'post_id'             => $own_id,
				'expected'            => array( true, $denied ),
			),
			array(
				'test_condition_name' => '読み取りをオフにした場合 => 読み取りだけ拒否',
				'user'                => $admin,
				'allowed'             => array( self::UPDATE_NAME ),
				'post_id'             => $own_id,
				'expected'            => array( $denied, true ),
			),
			array(
				'test_condition_name' => '他人の投稿への編集権限が無い場合 => 読み書きとも false',
				'user'                => $contributor,
				'allowed'             => $both,
				'post_id'             => $own_id,
				'expected'            => array( false, false ),
			),
			array(
				'test_condition_name' => '存在しない投稿の場合 => 読み書きとも false',
				'user'                => $admin,
				'allowed'             => $both,
				'post_id'             => 999999,
				'expected'            => array( false, false ),
			),
		);

		foreach ( $test_cases as $case ) {
			wp_set_current_user( $case['user'] );
			Permissions::$allowed = $case['allowed'];
			$actual               = array();
			foreach ( $both as $name ) {
				$result   = wp_get_ability( $name )->check_permissions( array( 'post_id' => $case['post_id'] ) );
				$actual[] = is_wp_error( $result ) ? $result->get_error_code() : $result;
			}
			$this->assertSame( $case['expected'], $actual, $case['test_condition_name'] );
		}
	}

	/**
	 * Read the settings of each post type.
	 * 投稿タイプごとの読み取り.
	 */
	public function test_vk_ltc_execute_get_redirect() {
		$test_cases = array(
			array(
				'test_condition_name' => '未設定の投稿 => 空文字と false',
				'post'                => array( 'post', null, null ),
				'expected'            => array( '', false ),
			),
			array(
				'test_condition_name' => '固定ページの相対パス => そのまま返す',
				'post'                => array( 'page', '/about/', 1 ),
				'expected'            => array( '/about/', true ),
			),
			array(
				'test_condition_name' => 'カスタム投稿タイプ => 保存値を返す',
				'post'                => array( 'vk_ltc_cpt', 'https://example.com/', 0 ),
				'expected'            => array( 'https://example.com/', false ),
			),
			array(
				'test_condition_name' => '対象外の投稿タイプ => エラー',
				'post'                => array( 'vk_ltc_off', 'https://example.com/', 1 ),
				'expected'            => 'vk_ltc_unsupported_post_type',
			),
		);

		foreach ( $test_cases as $case ) {
			$post_id = $this->create_post( ...$case['post'] );
			$actual  = wp_get_ability( self::GET_NAME )->execute( array( 'post_id' => $post_id ) );
			if ( is_wp_error( $actual ) ) {
				$this->assertSame( $case['expected'], $actual->get_error_code(), $case['test_condition_name'] );
				$this->assertStringContainsString( 'Off Items', $actual->get_error_message(), $case['test_condition_name'] );
				continue;
			}
			$this->assertSame(
				array(
					'post_id'            => $post_id,
					'url'                => $case['expected'][0],
					'open_in_new_window' => $case['expected'][1],
				),
				$actual,
				$case['test_condition_name']
			);
		}
	}

	/**
	 * Only the fields that are sent are changed.
	 * 送った項目だけが変わる.
	 */
	public function test_vk_ltc_execute_update_redirect() {
		$old     = 'https://old.example.com/';
		$encoded = 'https://example.com/%E3%81%82/?q=a%20b%2Fc';

		// expected is an error code, or the stored link and target. / expected はエラーコード、または保存値.
		$test_cases = array(
			array(
				'test_condition_name' => '両方を指定 => 両方保存し target は 1',
				'input'               => array(
					'url'                => 'https://example.com/new/',
					'open_in_new_window' => true,
				),
				'expected'            => array( 'https://example.com/new/', '1' ),
			),
			array(
				'test_condition_name' => 'URL だけ指定 => target は変わらない',
				'input'               => array( 'url' => '/about/' ),
				'expected'            => array( '/about/', '0' ),
			),
			array(
				'test_condition_name' => 'target だけ指定 => URL は変わらない',
				'input'               => array( 'open_in_new_window' => true ),
				'expected'            => array( $old, '1' ),
			),
			array(
				'test_condition_name' => '文字列の "false" => 0 で保存',
				'input'               => array( 'open_in_new_window' => 'false' ),
				'expected'            => array( $old, '0' ),
			),
			array(
				'test_condition_name' => '保存済みと同じ値 => 成功',
				'input'               => array( 'url' => $old ),
				'expected'            => array( $old, '0' ),
			),
			array(
				'test_condition_name' => '空文字 => URL を解除',
				'input'               => array( 'url' => '' ),
				'expected'            => array( '', '0' ),
			),
			array(
				'test_condition_name' => '% エンコードされた URL => 変えない',
				'input'               => array( 'url' => $encoded ),
				'expected'            => array( $encoded, '0' ),
			),
			array(
				'test_condition_name' => '両方未指定 => エラー',
				'input'               => array(),
				'expected'            => 'vk_ltc_nothing_to_update',
			),
			array(
				'test_condition_name' => '想定外の入力 => スキーマで拒否',
				'input'               => array(
					'url'   => 'https://example.com/',
					'title' => 'x',
				),
				'expected'            => 'ability_invalid_input',
			),
		);

		foreach ( $test_cases as $case ) {
			$post_id = $this->create_post( 'post', $old, 0 );
			$actual  = wp_get_ability( self::UPDATE_NAME )->execute( array( 'post_id' => $post_id ) + $case['input'] );
			$stored  = array( get_post_meta( $post_id, 'vk-ltc-link', true ), get_post_meta( $post_id, 'vk-ltc-target', true ) );

			if ( is_string( $case['expected'] ) ) {
				$this->assertWPError( $actual, $case['test_condition_name'] );
				$this->assertSame( $case['expected'], $actual->get_error_code(), $case['test_condition_name'] );
				$this->assertSame( array( $old, '0' ), $stored, $case['test_condition_name'] );
				continue;
			}
			$this->assertSame( $case['expected'], $stored, $case['test_condition_name'] );
			$response = array(
				'post_id'            => $post_id,
				'url'                => $case['expected'][0],
				'open_in_new_window' => '1' === $case['expected'][1],
			);
			// Only the sent fields are returned. / 送った項目だけが返る.
			$this->assertSame(
				array_intersect_key( $response, array( 'post_id' => true ) + $case['input'] ),
				$actual,
				$case['test_condition_name']
			);
			// The front end uses the saved URL. / 公開側が保存した URL を使う.
			if ( 0 === strpos( $case['expected'][0], 'https://' ) ) {
				$vk_ltc = new VK_Link_Target_Controller();
				$this->assertSame( esc_url( $case['expected'][0] ), $vk_ltc->rewrite_link( $post_id ), $case['test_condition_name'] );
			}
		}
	}

	/**
	 * The value is slashed before saving.
	 * 保存前にスラッシュを付ける.
	 */
	public function test_vk_ltc_execute_update_redirect_keeps_backslashes() {
		$post_id = $this->create_post();
		// esc_url_raw() removes backslashes by default, so put one in through its filter. / 既定ではバックスラッシュが除かれるため、フィルターで付ける.
		// A value that lost its backslash on the way is not restored. / 途中でバックスラッシュを失った値は元に戻さない.
		$add_backslash = function ( $url, $original_url ) {
			if ( 'https://example.com/' === $original_url ) {
				return 'https://example.com/\\a';
			}
			return 'https://example.com/\\a' === $original_url ? $original_url : $url;
		};
		add_filter( 'clean_url', $add_backslash, 10, 2 );
		$actual = vk_ltc_execute_update_redirect(
			array(
				'post_id' => $post_id,
				'url'     => 'https://example.com/',
			)
		);
		remove_filter( 'clean_url', $add_backslash, 10 );

		$this->assertSame( 'https://example.com/\\a', $actual['url'] );
	}

	/**
	 * Only enabled post types are targets.
	 * 有効な投稿タイプだけが対象.
	 */
	public function test_vk_ltc_check_redirect_target() {
		$post_id = $this->create_post( 'post' );
		$page_id = $this->create_post( 'page' );

		$test_cases = array(
			array(
				'test_condition_name' => '有効な投稿タイプに含まれる => true',
				'option'              => array( 'post' ),
				'post_id'             => $post_id,
				'expected'            => true,
			),
			array(
				'test_condition_name' => '含まれない => false',
				'option'              => array( 'post' ),
				'post_id'             => $page_id,
				'expected'            => false,
			),
			array(
				'test_condition_name' => '保存値が空文字 => false',
				'option'              => '',
				'post_id'             => $post_id,
				'expected'            => false,
			),
			array(
				'test_condition_name' => 'オプション未保存 => 既定で固定ページも対象',
				'option'              => null,
				'post_id'             => $page_id,
				'expected'            => true,
			),
		);

		foreach ( $test_cases as $case ) {
			delete_option( 'vk_ltc_custom_post_types' );
			delete_option( 'custom-post-types' );
			if ( null !== $case['option'] ) {
				update_option( 'vk_ltc_custom_post_types', $case['option'] );
			}
			$this->assertSame( $case['expected'], ( true === vk_ltc_check_redirect_target( $case['post_id'] ) ), $case['test_condition_name'] );
		}

		// Legacy option key. / 旧オプションキー.
		delete_option( 'vk_ltc_custom_post_types' );
		update_option( 'custom-post-types', array( 'page' ) );
		$this->assertTrue( vk_ltc_check_redirect_target( $page_id ) );
		$this->assertWPError( vk_ltc_check_redirect_target( $post_id ) );
	}

	/**
	 * Read the stored link and target.
	 *
	 * @param int $post_id Post ID.
	 * @return array Link and target.
	 */
	private function get_stored( $post_id ) {
		return array( get_post_meta( $post_id, 'vk-ltc-link', true ), get_post_meta( $post_id, 'vk-ltc-target', true ) );
	}

	/**
	 * URLs that are accepted (with the saved value) and rejected (null).
	 * 受け付ける URL（保存する値）と受け付けない URL（null）.
	 *
	 * @return array Input, saved value, and link in post lists ("home:" means home_url()).
	 */
	public function data_redirect_urls() {
		return array(
			'https の完全な URL'            => array( 'https://example.com/', 'https://example.com/', 'https://example.com/' ),
			'http の完全な URL'             => array( 'http://example.com/path', 'http://example.com/path', 'http://example.com/path' ),
			'クエリとアンカーがある URL'           => array( 'https://example.com/?x=1#a', 'https://example.com/?x=1#a', 'https://example.com/?x=1#a' ),
			'サイト内のパス'                   => array( '/about/', '/about/', 'home:/about/' ),
			'サイトのトップ'                   => array( '/', '/', 'home:/' ),
			'前に空白があるパス'                 => array( ' /about/', '/about/', 'home:/about/' ),
			'空白と日本語を含むパス'               => array( '/a b/%E3%81%82', '/a%20b/%E3%81%82', 'home:/a%20b/%E3%81%82' ),
			'スキームが無い => http:// が付く'    => array( 'example.com', 'http://example.com', 'http://example.com' ),
			'大文字の HTTP:// => 小文字になる'    => array( 'HTTP://example.com/', 'http://example.com/', 'http://example.com/' ),
			'スラッシュで始まらないパスはホストになる'      => array( 'about/', 'http://about/', 'http://about/' ),
			'パスとクエリの %E3'               => array( 'https://example.com/%E3%81%82?q=%E3%81%84', 'https://example.com/%E3%81%82?q=%E3%81%84', 'https://example.com/%E3%81%82?q=%E3%81%84' ),
			'パスの空白'                     => array( 'https://example.com/a b', 'https://example.com/a%20b', 'https://example.com/a%20b' ),
			'クエリの空白'                    => array( 'https://example.com/?q=a b', 'https://example.com/?q=a%20b', 'https://example.com/?q=a%20b' ),
			'日本語ドメイン'                   => array( 'https://日本語.jp/', 'https://日本語.jp/', 'https://日本語.jp/' ),
			'符号化した日本語ドメイン => 値は変えない'    => array( 'https://%E6%97%A5%E6%9C%AC.jp/', 'https://%E6%97%A5%E6%9C%AC.jp/', 'https://%E6%97%A5%E6%9C%AC.jp/' ),
			'ポート付き'                     => array( 'http://example.com:8080/p', 'http://example.com:8080/p', 'http://example.com:8080/p' ),
			'最大のポート'                    => array( 'http://example.com:65535/', 'http://example.com:65535/', 'http://example.com:65535/' ),
			'user@host'                 => array( 'http://user@example.com/', 'http://user@example.com/', 'http://user@example.com/' ),
			'user:pass@host'            => array( 'http://user:pass@example.com/', 'http://user:pass@example.com/', 'http://user:pass@example.com/' ),
			'IPv6'                      => array( 'http://[::1]/', 'http://[::1]/', 'http://[::1]/' ),
			'ポート付きの IPv6'               => array( 'https://[2001:db8::1]:8080/x', 'https://[2001:db8::1]:8080/x', 'https://[2001:db8::1]:8080/x' ),
			'IPv4'                      => array( 'http://192.168.0.1/', 'http://192.168.0.1/', 'http://192.168.0.1/' ),
			'localhost'                 => array( 'http://localhost/', 'http://localhost/', 'http://localhost/' ),
			'アンダースコアがあるホスト'             => array( 'http://my_host/', 'http://my_host/', 'http://my_host/' ),
			'プロトコル相対 URL'               => array( '//example.com/path', null, null ),
			'ftp://'                    => array( 'ftp://example.com/file', null, null ),
			'mailto:'                   => array( 'mailto:a@example.com', null, null ),
			'アンカーだけ'                    => array( '#anchor', null, null ),
			'クエリだけ'                     => array( '?x=1', null, null ),
			'http:// だけ'                => array( 'http://', null, null ),
			'ホストが無い'                    => array( 'https:///path', null, null ),
			'スラッシュが多い'                  => array( 'http:////example.com', null, null ),
			'空白だけ'                      => array( '   ', null, null ),
			'javascript:'               => array( 'javascript:alert(1)', null, null ),
			'ホストの空白'                    => array( 'https://example test.com/', null, null ),
			'ホストの |'                    => array( 'https://example|test.com/', null, null ),
			'ホストの %20'                  => array( 'https://example%20.com/', null, null ),
			'ホストの %00'                  => array( 'https://example%00.com/', null, null ),
			'ホストの %09'                  => array( 'https://example%09.com/', null, null ),
			'ホストの %7F'                  => array( 'https://example%7F.com/', null, null ),
			'ホストの %2F'                  => array( 'https://example%2F.com/', null, null ),
			'ホストの %23'                  => array( 'https://example%23.com/', null, null ),
			'ホストの %25'                  => array( 'https://example%25.com/', null, null ),
			'ホストの %3A'                  => array( 'https://example%3A.com/', null, null ),
			'ホストの %3C'                  => array( 'https://example%3C.com/', null, null ),
			'ホストの %3E'                  => array( 'https://example%3E.com/', null, null ),
			'ホストの %3F'                  => array( 'https://example%3F.com/', null, null ),
			'ホストの %40'                  => array( 'https://example%40.com/', null, null ),
			'ホストの %5B'                  => array( 'https://example%5B.com/', null, null ),
			'ホストの %5C'                  => array( 'https://example%5C.com/', null, null ),
			'ホストの %5D'                  => array( 'https://example%5D.com/', null, null ),
			'ホストの %5E'                  => array( 'https://example%5E.com/', null, null ),
			'ホストの %7C'                  => array( 'https://example%7C.com/', null, null ),
			'範囲外のポート'                   => array( 'http://example.com:65536/', null, null ),
			'数字でないポート'                  => array( 'http://example.com:abc/', null, null ),
			'ポートだけ'                     => array( 'http://:80/', null, null ),
			'user@ だけ'                  => array( 'http://user@/', null, null ),
			'IPv6 でない角かっこ'              => array( 'http://[zzz]/', null, null ),
			'閉じ忘れの角かっこ'                 => array( 'http://[::1/', null, null ),
			'角かっこの後ろに文字'                => array( 'http://[::1]a/', null, null ),
			'符号化した角かっこ'                 => array( 'http://%5B::1%5D/', null, null ),
			'ゾーン付きの IPv6'               => array( 'http://[fe80::1%25eth0]/', null, null ),

			// Host: characters that browsers turn into usable ones. / ホスト: ブラウザーが使える文字に直すもの.
			'ホストの「。」'                   => array( 'https://example。com/', 'https://example。com/', 'https://example。com/' ),
			'ホストの「．」'                   => array( 'https://example．com/', 'https://example．com/', 'https://example．com/' ),
			'ホストの全角英数字'                 => array( 'https://ｅｘａｍｐｌｅ１．ｃｏｍ/', 'https://ｅｘａｍｐｌｅ１．ｃｏｍ/', 'https://ｅｘａｍｐｌｅ１．ｃｏｍ/' ),
			'ホストのソフトハイフン'               => array( "https://exam\u{AD}ple.com/", "https://exam\u{AD}ple.com/", "https://exam\u{AD}ple.com/" ),
			'ホストのゼロ幅空白'                 => array( "https://exam\u{200B}ple.com/", "https://exam\u{200B}ple.com/", "https://exam\u{200B}ple.com/" ),
			'絵文字ドメイン'                   => array( 'https://i❤️.ws/', 'https://i❤️.ws/', 'https://i❤️.ws/' ),
			'肌の色を指定した絵文字ドメイン'           => array( 'https://👍🏽.ws/', 'https://👍🏽.ws/', 'https://👍🏽.ws/' ),
			'punycode'                  => array( 'https://xn--wgv71a119e.jp/', 'https://xn--wgv71a119e.jp/', 'https://xn--wgv71a119e.jp/' ),
			'中黒と長音があるホスト'               => array( 'https://コーヒー・店.jp/', 'https://コーヒー・店.jp/', 'https://コーヒー・店.jp/' ),
			'ホストの全角ハイフン'                => array( 'https://example－test.com/', 'https://example－test.com/', 'https://example－test.com/' ),
			'カタルーニャ語の中点があるホスト'          => array( 'https://col·legi.cat/', 'https://col·legi.cat/', 'https://col·legi.cat/' ),
			'符号化した中点があるホスト'             => array( 'https://col%C2%B7legi.cat/', 'https://col%C2%B7legi.cat/', 'https://col%C2%B7legi.cat/' ),
			'ギリシャ語の数字記号があるホスト'          => array( 'https://α͵β.gr/', 'https://α͵β.gr/', 'https://α͵β.gr/' ),
			'ヘブライ語のゲレシュがあるホスト'          => array( 'https://ג׳.co.il/', 'https://ג׳.co.il/', 'https://ג׳.co.il/' ),
			'ヘブライ語のゲルシャイムがあるホスト'        => array( 'https://צה״ל.co.il/', 'https://צה״ל.co.il/', 'https://צה״ל.co.il/' ),
			'チベット語の区切りがあるホスト'           => array( 'https://བོད་ཡིག.cn/', 'https://བོད་ཡིག.cn/', 'https://བོད་ཡིག.cn/' ),
			'ZWNJ があるペルシャ語のホスト'         => array( "https://ک\u{200C}تاب.ir/", "https://ک\u{200C}تاب.ir/", "https://ک\u{200C}تاب.ir/" ),
			'ZWJ があるヒンディー語のホスト'         => array( "https://क्\u{200D}ष.भारत/", "https://क्\u{200D}ष.भारत/", "https://क्\u{200D}ष.भारत/" ),

			// Host: characters that browsers refuse. / ホスト: ブラウザーが拒否する文字.
			'ホストの全角空白'                  => array( 'https://example　com/', null, null ),
			'ホストの全角スラッシュ'               => array( 'https://example／com/', null, null ),
			'ホストの全角コロン'                 => array( 'https://example：com/', null, null ),
			'ホストの全角クエスチョン'              => array( 'https://example？com/', null, null ),
			'ホストの全角シャープ'                => array( 'https://example＃com/', null, null ),
			'ホストの全角アットマーク'              => array( 'https://example＠com/', null, null ),
			'ホストの全角パーセント'               => array( 'https://example％com/', null, null ),
			'ホストの全角の不等号'                => array( 'https://example＜com/', null, null ),
			'ホストが見えない文字だけ'              => array( "https://\u{AD}/", null, null ),
			'ホストが ZWNJ だけ'              => array( "https://\u{200C}/", null, null ),
			'ホストが ZWJ だけ'               => array( "https://\u{200D}/", null, null ),
			'ホストが符号化した ZWNJ だけ'         => array( 'https://%E2%80%8C/', null, null ),
			'ホストの符号化した全角空白'             => array( 'https://example%E3%80%80.com/', null, null ),
			'ホストの %80（不正な UTF-8）'       => array( 'https://example%80.com/', null, null ),
			'ホストの不正な UTF-8 のバイト'        => array( "https://example\x80.com/", null, null ),

			// Host: a symbol that browsers accept but this plugin does not. / ホスト: ブラウザーは受け付けるが、このプラグインは受け付けない記号.
			'ホストの ! はプラグインが受け付けない'      => array( 'https://example!.com/', null, null ),

			// Scheme and separators typed in Japanese input. / 日本語入力で打ったスキームと区切り.
			'全角のスキーム'                   => array( 'ｈｔｔｐｓ：／／example.com/', null, null ),
			'スキームの後が全角コロン'              => array( 'https：//example.com/', null, null ),
			'全角スラッシュで始まるパス'             => array( '／about/', null, null ),
			'ポートの前が全角コロン'               => array( 'https://example.com：443/', null, null ),
			'パスの前が全角スラッシュ'              => array( 'https://example.com／path', null, null ),

			// Characters after the host are not restricted. / ホストより後ろの文字は制限しない.
			'パスの全角記号'                   => array( 'https://example.com/　／：？＃＠％', 'https://example.com/　／：？＃＠％', 'https://example.com/　／：？＃＠％' ),
			'クエリとアンカーの全角記号'             => array( 'https://example.com/?q=　＃#　：', 'https://example.com/?q=　＃#　：', 'https://example.com/?q=　＃#　：' ),
			'ユーザー情報の日本語'                => array( 'https://ゆーざー@example.com/', 'https://ゆーざー@example.com/', 'https://ゆーざー@example.com/' ),

			// IPv4. / IPv4.
			'最大の IPv4'                  => array( 'http://255.255.255.255/', 'http://255.255.255.255/', 'http://255.255.255.255/' ),
			'末尾にドットがある IPv4'            => array( 'http://192.168.0.1./', 'http://192.168.0.1./', 'http://192.168.0.1./' ),
			'先頭にゼロがある IPv4（8 進数として開ける）' => array( 'http://192.168.1.010/', 'http://192.168.1.010/', 'http://192.168.1.010/' ),
			'全角の IPv4'                  => array( 'http://１９２．１６８．１．１/', 'http://１９２．１６８．１．１/', 'http://１９２．１６８．１．１/' ),
			'範囲外の IPv4'                 => array( 'http://192.168.1.256/', null, null ),
			'末尾にドットがある範囲外の IPv4'        => array( 'http://192.168.1.256./', null, null ),
			'符号化した範囲外の IPv4'            => array( 'http://192.168.1.%32%35%36/', null, null ),
			'ソフトハイフンを含む範囲外の IPv4'       => array( "http://192.168.1.25\u{AD}6/", null, null ),

			// Port: digits only. / ポート: 数字だけ.
			'空のポート'                     => array( 'http://example.com:/p', 'http://example.com:/p', 'http://example.com:/p' ),
			'ポート 0 とクエリ'                => array( 'http://example.com:0?x=1', 'http://example.com:0?x=1', 'http://example.com:0?x=1' ),
			'user:pass とポート'            => array( 'http://user:pass@example.com:8080/p', 'http://user:pass@example.com:8080/p', 'http://user:pass@example.com:8080/p' ),
			'user と IPv6 とポート'          => array( 'http://user@[::1]:80/', 'http://user@[::1]:80/', 'http://user@[::1]:80/' ),
			'パスの : の後が数字でない'            => array( 'http://example.com/a:+1', 'http://example.com/a:+1', 'http://example.com/a:+1' ),
			'ポートの後のドット'                 => array( 'https://example.com:443./', null, null ),
			'ポートの + 記号'                 => array( 'https://example.com:+443/', null, null ),
			'ポートの後の文字'                  => array( 'https://example.com:443a/', null, null ),
			'ポートが 2 つ'                  => array( 'https://example.com:80:80/', null, null ),
			'IPv6 のポートの + 記号'           => array( 'http://[::1]:+80/', null, null ),
			'user@ 付きのポートの + 記号'        => array( 'http://user@example.com:+443/', null, null ),
		);
	}

	/**
	 * Only URLs that lead to their destination are saved.
	 * 意図した宛先へつながる URL だけを保存する.
	 *
	 * @dataProvider data_redirect_urls
	 *
	 * @param string      $input Input URL.
	 * @param string|null $saved Saved value, or null when rejected.
	 * @param string|null $link  Link in post lists, or null when rejected.
	 */
	public function test_vk_ltc_is_allowed_redirect_url( $input, $saved, $link ) {
		$old     = 'https://old.example.com/';
		$post_id = $this->create_post( 'post', $old, 0 );
		$actual  = wp_get_ability( self::UPDATE_NAME )->execute(
			array(
				'post_id'            => $post_id,
				'url'                => $input,
				'open_in_new_window' => true,
			)
		);

		// A rejected URL changes nothing. / 受け付けない URL では何も変えない.
		if ( null === $saved ) {
			$this->assertWPError( $actual );
			$this->assertSame( 'vk_ltc_invalid_url', $actual->get_error_code() );
			$this->assertStringContainsString( '/about/', $actual->get_error_message() );
			$this->assertSame( array( $old, '0' ), $this->get_stored( $post_id ) );
			return;
		}

		$this->assertSame( array( $saved, '1' ), $this->get_stored( $post_id ) );
		$vk_ltc   = new VK_Link_Target_Controller();
		$expected = 0 === strpos( $link, 'home:' ) ? home_url( substr( $link, 5 ) ) : $link;
		$this->assertSame( esc_url( $expected ), $vk_ltc->rewrite_link_filter( get_permalink( $post_id ), $post_id ) );
	}

	/**
	 * Removing the URL restores the permalink in post lists.
	 * URL を解除すると一覧のリンクがパーマリンクに戻る.
	 */
	public function test_vk_ltc_execute_update_redirect_restores_permalink() {
		$post_id = $this->create_post( 'post', 'https://example.com/', 0 );
		$vk_ltc  = new VK_Link_Target_Controller();
		$this->assertSame( 'https://example.com/', $vk_ltc->rewrite_link_filter( get_permalink( $post_id ), $post_id ) );

		wp_get_ability( self::UPDATE_NAME )->execute(
			array(
				'post_id' => $post_id,
				'url'     => '',
			)
		);

		$this->assertSame( get_permalink( $post_id ), $vk_ltc->rewrite_link_filter( get_permalink( $post_id ), $post_id ) );
	}

	/**
	 * A refused update through execute() changes nothing.
	 * execute() で拒否した書き換えは何も変えない.
	 */
	public function test_vk_ltc_update_redirect_permission() {
		$admin       = get_current_user_id();
		$contributor = self::factory()->user->create( array( 'role' => 'contributor' ) );

		$test_cases = array(
			array(
				'test_condition_name' => '投稿の編集権限が無い => 拒否',
				'user'                => $contributor,
				'allowed'             => array( self::UPDATE_NAME ),
				'post_type'           => 'post',
				'expected'            => 'ability_invalid_permissions',
			),
			array(
				'test_condition_name' => 'AI の許可が無い => 拒否',
				'user'                => $admin,
				'allowed'             => null,
				'post_type'           => 'post',
				'expected'            => 'ability_invalid_permissions',
			),
			array(
				'test_condition_name' => '対象外の投稿タイプ => エラー',
				'user'                => $admin,
				'allowed'             => array( self::UPDATE_NAME ),
				'post_type'           => 'vk_ltc_off',
				'expected'            => 'vk_ltc_unsupported_post_type',
			),
		);

		// WordPress reports a permission error that has its own reason. / 理由を持つ権限エラーは WordPress が通知する.
		$this->setExpectedIncorrectUsage( 'WP_Ability::execute' );

		foreach ( $test_cases as $case ) {
			wp_set_current_user( $admin );
			$post_id = $this->create_post( $case['post_type'], 'https://old.example.com/', 0 );
			wp_set_current_user( $case['user'] );
			Permissions::$allowed = $case['allowed'];
			$before               = get_post_meta( $post_id );

			$actual = wp_get_ability( self::UPDATE_NAME )->execute(
				array(
					'post_id'            => $post_id,
					'url'                => 'https://example.com/',
					'open_in_new_window' => true,
				)
			);

			$this->assertWPError( $actual, $case['test_condition_name'] );
			$this->assertSame( $case['expected'], $actual->get_error_code(), $case['test_condition_name'] );
			$this->assertSame( $before, get_post_meta( $post_id ), $case['test_condition_name'] );
		}
	}

	/**
	 * The read ability and the editor's REST response return the saved values.
	 * 読み取りアビリティと編集用の REST レスポンスが保存した値を返す.
	 */
	public function test_vk_ltc_execute_update_redirect_is_readable() {
		$test_cases = array(
			array(
				'test_condition_name' => '投稿の URL と別ウィンドウ',
				'post_type'           => 'post',
				'route'               => '/wp/v2/posts/',
				'url'                 => 'https://example.com/?a=1&b=%E3%81%82',
				'window'              => true,
				'expected'            => '1',
			),
			array(
				'test_condition_name' => '固定ページのサイト内パス',
				'post_type'           => 'page',
				'route'               => '/wp/v2/pages/',
				'url'                 => '/about/',
				'window'              => false,
				'expected'            => '0',
			),
		);

		foreach ( $test_cases as $case ) {
			$post_id = $this->create_post( $case['post_type'] );
			wp_get_ability( self::UPDATE_NAME )->execute(
				array(
					'post_id'            => $post_id,
					'url'                => $case['url'],
					'open_in_new_window' => $case['window'],
				)
			);

			$read = wp_get_ability( self::GET_NAME )->execute( array( 'post_id' => $post_id ) );
			$this->assertSame( array( $case['url'], $case['window'] ), array( $read['url'], $read['open_in_new_window'] ), $case['test_condition_name'] );

			$request = new WP_REST_Request( 'GET', $case['route'] . $post_id );
			$request->set_param( 'context', 'edit' );
			$meta = rest_do_request( $request )->get_data()['meta'];
			$this->assertSame( array( $case['url'], $case['expected'] ), array( $meta['vk-ltc-link'], $meta['vk-ltc-target'] ), $case['test_condition_name'] );
		}
	}

	/**
	 * A field that could not be saved is reported as an error.
	 * 保存できなかった項目はエラーにする.
	 */
	public function test_vk_ltc_execute_update_redirect_reports_save_failure() {
		$old  = 'https://old.example.com/';
		$new  = 'https://example.com/';
		$both = array(
			'url'                => $new,
			'open_in_new_window' => true,
		);

		// meta is the values before the update, blocked is the meta keys that fail to save. / meta は更新前の値、blocked は保存に失敗するメタキー.
		$test_cases = array(
			array(
				'test_condition_name' => 'URL だけの書き換えに失敗',
				'meta'                => array( $old, '0' ),
				'input'               => array( 'url' => $new ),
				'blocked'             => array( 'vk-ltc-link' ),
				'expected'            => array( array( 'url' ), array( $old, '0' ) ),
			),
			array(
				'test_condition_name' => '別ウィンドウだけの書き換えに失敗',
				'meta'                => array( $old, '0' ),
				'input'               => array( 'open_in_new_window' => true ),
				'blocked'             => array( 'vk-ltc-target' ),
				'expected'            => array( array( 'open_in_new_window' ), array( $old, '0' ) ),
			),
			array(
				'test_condition_name' => '2 項目のうち URL だけ失敗',
				'meta'                => array( $old, '0' ),
				'input'               => $both,
				'blocked'             => array( 'vk-ltc-link' ),
				'expected'            => array( array( 'url' ), array( $old, '1' ) ),
			),
			array(
				'test_condition_name' => '2 項目のうち別ウィンドウだけ失敗',
				'meta'                => array( $old, '0' ),
				'input'               => $both,
				'blocked'             => array( 'vk-ltc-target' ),
				'expected'            => array( array( 'open_in_new_window' ), array( $new, '0' ) ),
			),
			array(
				'test_condition_name' => '未保存の投稿で 0 の保存に失敗',
				'meta'                => array( null, null ),
				'input'               => array( 'open_in_new_window' => false ),
				'blocked'             => array( 'vk-ltc-target' ),
				'expected'            => array( array( 'open_in_new_window' ), array( '', '' ) ),
			),
			array(
				'test_condition_name' => '旧値が 2 の投稿で 1 の保存に失敗',
				'meta'                => array( $old, '2' ),
				'input'               => array( 'open_in_new_window' => true ),
				'blocked'             => array( 'vk-ltc-target' ),
				'expected'            => array( array( 'open_in_new_window' ), array( $old, '2' ) ),
			),
			array(
				'test_condition_name' => '保存済みと同じ値の再送は、書き込めなくても成功',
				'meta'                => array( $old, '0' ),
				'input'               => array(
					'url'                => $old,
					'open_in_new_window' => false,
				),
				'blocked'             => array( 'vk-ltc-link', 'vk-ltc-target' ),
				'expected'            => array( array(), array( $old, '0' ) ),
			),
		);

		foreach ( $test_cases as $case ) {
			$post_id = $this->create_post( 'post', ...$case['meta'] );
			$block   = function ( $check, $object_id, $meta_key ) use ( $case ) {
				return in_array( $meta_key, $case['blocked'], true ) ? false : $check;
			};
			add_filter( 'update_post_metadata', $block, 10, 3 );
			$actual = wp_get_ability( self::UPDATE_NAME )->execute( array( 'post_id' => $post_id ) + $case['input'] );
			remove_filter( 'update_post_metadata', $block, 10 );

			list( $failed, $stored ) = $case['expected'];
			$this->assertSame( $stored, $this->get_stored( $post_id ), $case['test_condition_name'] );
			if ( ! $failed ) {
				$this->assertSame( array( 'post_id' => $post_id ) + $case['input'], $actual, $case['test_condition_name'] );
				continue;
			}
			$this->assertWPError( $actual, $case['test_condition_name'] );
			$this->assertSame( 'vk_ltc_update_failed', $actual->get_error_code(), $case['test_condition_name'] );
			$this->assertSame(
				array(
					'status'        => 500,
					'post_id'       => $post_id,
					'failed_fields' => $failed,
				),
				$actual->get_error_data(),
				$case['test_condition_name']
			);
			$this->assertSame(
				'These fields were not saved: ' . implode( ', ', $failed ) . '. Try again, or check the settings on the post edit screen.',
				$actual->get_error_message(),
				$case['test_condition_name']
			);
		}
	}

	/**
	 * Responses contain only the fields that were sent.
	 * 応答は送った項目だけを返す.
	 */
	public function test_vk_ltc_execute_update_redirect_response() {
		$old = 'https://saved.example.com/';

		// expected is the response without post_id, or an error code. / expected は post_id 以外の応答か、エラーコード.
		$test_cases = array(
			array(
				'test_condition_name' => '別ウィンドウだけ送る => 応答に URL は無い',
				'post_type'           => 'post',
				'input'               => array( 'open_in_new_window' => false ),
				'blocked'             => false,
				'expected'            => array( 'open_in_new_window' => false ),
			),
			array(
				'test_condition_name' => 'URL だけ送る => 応答に別ウィンドウの設定は無い',
				'post_type'           => 'post',
				'input'               => array( 'url' => '/about/' ),
				'blocked'             => false,
				'expected'            => array( 'url' => '/about/' ),
			),
			array(
				'test_condition_name' => '保存の失敗 => 応答は送った項目の範囲だけ',
				'post_type'           => 'post',
				'input'               => array( 'open_in_new_window' => false ),
				'blocked'             => true,
				'expected'            => 'vk_ltc_update_failed',
			),
			array(
				'test_condition_name' => '不正な URL => 応答は送った項目の範囲だけ',
				'post_type'           => 'post',
				'input'               => array( 'url' => 'ftp://example.com/' ),
				'blocked'             => false,
				'expected'            => 'vk_ltc_invalid_url',
			),
			array(
				'test_condition_name' => '指定なし => 応答は送った項目の範囲だけ',
				'post_type'           => 'post',
				'input'               => array(),
				'blocked'             => false,
				'expected'            => 'vk_ltc_nothing_to_update',
			),
			array(
				'test_condition_name' => '対象外の投稿タイプ => 応答は送った項目の範囲だけ',
				'post_type'           => 'vk_ltc_off',
				'input'               => array( 'open_in_new_window' => false ),
				'blocked'             => false,
				'expected'            => 'vk_ltc_unsupported_post_type',
			),
		);

		Permissions::$allowed = array( self::UPDATE_NAME );

		foreach ( $test_cases as $case ) {
			$post_id = $this->create_post( $case['post_type'], $old, 1 );
			$block   = $case['blocked'] ? '__return_false' : '__return_null';
			add_filter( 'update_post_metadata', $block );
			$actual = wp_get_ability( self::UPDATE_NAME )->execute( array( 'post_id' => $post_id ) + $case['input'] );
			remove_filter( 'update_post_metadata', $block );

			if ( is_array( $case['expected'] ) ) {
				$this->assertSame( array( 'post_id' => $post_id ) + $case['expected'], $actual, $case['test_condition_name'] );
				continue;
			}
			$this->assertWPError( $actual, $case['test_condition_name'] );
			$this->assertSame( $case['expected'], $actual->get_error_code(), $case['test_condition_name'] );
			$revealed = wp_json_encode( array( $actual->get_error_messages(), $actual->get_error_data() ), JSON_UNESCAPED_SLASHES );
			$this->assertStringNotContainsString( 'saved.example.com', $revealed, $case['test_condition_name'] );
			$this->assertArrayNotHasKey( 'current', (array) $actual->get_error_data(), $case['test_condition_name'] );
		}
	}

	/**
	 * The error tells who can enable the post type, or that it cannot be used.
	 * 誰が有効にできるか、または対象にできないことをエラーで伝える.
	 */
	public function test_vk_ltc_check_redirect_target_message() {
		$settings_url = admin_url( 'options-general.php?page=vk-ltc' );

		$test_cases = array(
			array(
				'test_condition_name' => '設定画面で選べる投稿タイプ => 設定の場所を示す',
				'post_type'           => 'vk_ltc_off',
				'expected'            => 'The redirect URL settings are not enabled for the post type "Off Items". An administrator can select it under "Display on the following post types" in Settings > Link Target Controller: ' . $settings_url,
			),
			array(
				'test_condition_name' => '非公開の投稿タイプ => 対象にできない',
				'post_type'           => 'vk_ltc_private',
				'expected'            => 'The post type "Private Items" cannot use the redirect URL settings.',
			),
			array(
				'test_condition_name' => '添付ファイル => 対象にできない',
				'post_type'           => 'attachment',
				'expected'            => 'The post type "' . get_post_type_object( 'attachment' )->label . '" cannot use the redirect URL settings.',
			),
		);

		foreach ( $test_cases as $case ) {
			$post_id = $this->create_post( $case['post_type'] );
			$actual  = vk_ltc_check_redirect_target( $post_id );
			$this->assertWPError( $actual, $case['test_condition_name'] );
			$this->assertSame( $case['expected'], $actual->get_error_message(), $case['test_condition_name'] );
		}
	}

	/**
	 * Through the real init hooks, nothing is registered without the permission API, and everything is with it.
	 * 実際の初期化フックで、許可の API が無ければ何も登録せず、あれば登録する.
	 */
	public function test_vk_ltc_init_hooks() {
		$test_cases = array(
			array(
				'test_condition_name' => '許可の API が無い => 何も登録せず、エラーも出ない',
				'mode'                => 'without-api',
				'expected'            => array(
					'api'       => false,
					'category'  => false,
					'abilities' => array( false, false ),
					'items'     => array(),
					'errors'    => array(),
				),
			),
			array(
				'test_condition_name' => '許可の API がある => 項目・カテゴリー・アビリティを登録する',
				'mode'                => 'with-api',
				'expected'            => array(
					'api'       => true,
					'category'  => true,
					'abilities' => array( true, true ),
					'items'     => array( self::GET_NAME, self::UPDATE_NAME ),
					'errors'    => array(),
				),
			),
		);

		foreach ( $test_cases as $case ) {
			// A separate process, because a class cannot be unloaded. / クラスは読み込みを取り消せないため、別プロセスで実行する.
			$output = array();
			$status = 0;
			exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/run-init-hooks.php' ) . ' ' . $case['mode'] . ' 2>&1', $output, $status ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- Runs a test script of this repository.
			$this->assertSame( 0, $status, implode( "\n", $output ) );
			$this->assertSame( 1, preg_match( '/^RESULT:(.*)$/m', implode( "\n", $output ), $matches ), implode( "\n", $output ) );
			$this->assertSame( $case['expected'], json_decode( $matches[1], true ), $case['test_condition_name'] );
		}
	}
}
