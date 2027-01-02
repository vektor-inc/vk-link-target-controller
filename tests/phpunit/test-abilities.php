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

		register_post_type( 'vk_ltc_cpt', array( 'public' => true ) );
		register_post_type( 'vk_ltc_off', array( 'public' => true ) );
		update_option( 'vk_ltc_custom_post_types', array( 'post', 'page', 'vk_ltc_cpt' ) );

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
				$this->assertStringContainsString( 'vk_ltc_off', $actual->get_error_message(), $case['test_condition_name'] );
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
				'test_condition_name' => '空白だけ => エラーで何も変えない',
				'input'               => array(
					'url'                => '   ',
					'open_in_new_window' => true,
				),
				'expected'            => 'vk_ltc_invalid_url',
			),
			array(
				'test_condition_name' => 'javascript: => エラーで何も変えない',
				'input'               => array(
					'url'                => 'javascript:alert(1)',
					'open_in_new_window' => true,
				),
				'expected'            => 'vk_ltc_invalid_url',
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
			$this->assertSame(
				array(
					'post_id'            => $post_id,
					'url'                => $case['expected'][0],
					'open_in_new_window' => '1' === $case['expected'][1],
				),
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
}
