<?php
/**
 * Stand-in for the permission API of VK AI Connector, which is not bundled with this repository.
 * このリポジトリに同梱しない VK AI Connector の許可 API の代役。
 *
 * The signatures and return values follow vk-ai-connector-core src/Permissions.php.
 * 引数と戻り値の形は vk-ai-connector-core の src/Permissions.php に合わせる。
 *
 * @package vk-link-target-controller
 */

namespace VektorInc\AiConnectorCore;

/**
 * Permission API stub.
 */
class Permissions {

	/**
	 * Marks this class as the stub, to tell it apart from the real class.
	 * 本物のクラスと区別するための目印。
	 */
	const IS_STUB = true;

	/**
	 * Registered items.
	 *
	 * @var array
	 */
	public static $items = array();

	/**
	 * Item keys turned on by the user (the "select" mode). Null means "leave everything to AI".
	 * 利用者がオンにした項目キー（「選ぶ」）。null は「すべて任せる」。
	 *
	 * @var array|null
	 */
	public static $allowed = null;

	/**
	 * Register an item.
	 *
	 * @param string $key  Item key.
	 * @param array  $args Item definition.
	 * @return true|\WP_Error
	 */
	public static function register_item( $key, $args ) {
		self::$items[ $key ] = array_merge( array( 'default_denied' => false ), $args );
		return true;
	}

	/**
	 * Check whether the user allows the operation.
	 *
	 * @param int    $user_id User ID.
	 * @param string $key     Item key.
	 * @return bool
	 */
	public static function allows( $user_id, $key ) {
		if ( $user_id <= 0 || ! isset( self::$items[ $key ] ) ) {
			return false;
		}
		if ( null === self::$allowed ) {
			return ! self::$items[ $key ]['default_denied'];
		}
		return in_array( $key, self::$allowed, true );
	}

	/**
	 * Result for a permission callback.
	 *
	 * @param int    $user_id User ID.
	 * @param string $key     Item key.
	 * @return true|\WP_Error
	 */
	public static function check( $user_id, $key ) {
		return self::allows( $user_id, $key ) ? true : new \WP_Error( 'vk_ai_connector_core_ai_operation_denied', 'denied', array( 'status' => 403 ) );
	}
}
