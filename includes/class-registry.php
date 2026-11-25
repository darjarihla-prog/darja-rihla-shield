<?php
/**
 * Module registry, so new parts can be added later.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Darja_Rihla_Shield_Registry {

	/**
	 * @var array
	 */
	private $modules = array();

	/**
	 * @param object $module Object with get_id(), and preferably get_title() and get_description().
	 */
	public function register( $module ) {
		if ( ! is_object( $module ) || ! method_exists( $module, 'get_id' ) ) {
			return;
		}

		$id = $module->get_id();
		if ( ! is_string( $id ) || '' === $id ) {
			return;
		}

		if ( ! preg_match( '/^[a-z0-9_]+$/', $id ) ) {
			return;
		}

		$this->modules[ $id ] = $module;
	}

	/**
	 * @return array
	 */
	public function all() {
		return $this->modules;
	}

	/**
	 * @param string $id
	 * @return object|null
	 */
	public function get( $id ) {
		if ( isset( $this->modules[ $id ] ) ) {
			return $this->modules[ $id ];
		}

		return null;
	}

	/**
	 * @return string[]
	 */
	public function ids() {
		return array_keys( $this->modules );
	}
}
