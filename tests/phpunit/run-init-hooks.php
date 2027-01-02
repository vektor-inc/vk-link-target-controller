<?php
/**
 * Boot WordPress in its own process and report what the init hooks registered.
 * WordPress を別プロセスで起動し、初期化フックで登録された内容を出力する。
 *
 * Usage: php run-init-hooks.php with-api|without-api
 * Run by test-abilities.php. The file name has no "test-" prefix so that PHPUnit does not load it.
 * test-abilities.php から実行する。PHPUnit が読み込まないように、ファイル名に "test-" を付けない。
 *
 * @package vk-link-target-controller
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

// Use the tables that the parent PHPUnit run installed. / 親の PHPUnit が作ったテーブルをそのまま使う.
putenv( 'WP_TESTS_SKIP_INSTALL=1' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Read by the test bootstrap.

if ( 'with-api' === $argv[1] ) {
	require_once __DIR__ . '/stubs/class-permissions.php';
}

require __DIR__ . '/bootstrap.php';

// Collect errors and incorrect usage raised by the hooks. / フックで出たエラーと誤用の通知を集める.
$vk_ltc_errors = array();
set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Collects errors for the assertion.
	function ( $errno, $message ) use ( &$vk_ltc_errors ) {
		$vk_ltc_errors[] = $message;
		return true;
	}
);
add_action(
	'doing_it_wrong_run',
	function ( $function_name, $message ) use ( &$vk_ltc_errors ) {
		$vk_ltc_errors[] = $function_name . ': ' . $message;
	},
	10,
	2
);

// Fire the hooks. The registries fire theirs when they are first used. / フックを発火させる。レジストリのフックは初回の利用時に発火する.
do_action( 'vk_ai_connector_core_permissions_init' );
WP_Ability_Categories_Registry::get_instance();
WP_Abilities_Registry::get_instance();

$vk_ltc_api = class_exists( '\VektorInc\AiConnectorCore\Permissions' );

echo "\nRESULT:" . wp_json_encode(
	array(
		'api'       => $vk_ltc_api,
		'category'  => wp_has_ability_category( 'vk-link-target-controller' ),
		'abilities' => array(
			wp_has_ability( 'vk-link-target-controller/get-redirect' ),
			wp_has_ability( 'vk-link-target-controller/update-redirect' ),
		),
		'items'     => $vk_ltc_api ? array_keys( \VektorInc\AiConnectorCore\Permissions::$items ) : array(),
		'errors'    => $vk_ltc_errors,
	)
) . "\n";
