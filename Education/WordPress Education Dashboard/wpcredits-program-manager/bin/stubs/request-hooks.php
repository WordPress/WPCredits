<?php
/**
 * Stand-ins for the hooks of one request, as WordPress and its transport (the Requests library) keep them.
 *
 * WordPress gives every request it makes a list of hooks of its own (`WP_HTTP_Requests_Hooks`). It puts its own
 * checks of a redirect on that list before the request starts, and the library runs the list at each step: once
 * before every address is asked, and once before every redirect is followed. A check refuses a redirect by
 * throwing the library's exception, which WordPress catches and answers as an error. Each step is also handed on
 * as a WordPress action, after the list's own callbacks.
 *
 * Ported line for line: `Hooks::register()` and `Hooks::dispatch()` of the library, without their tests of an
 * argument's type, and the constructor and `dispatch()` of `WP_HTTP_Requests_Hooks`, without its older action for
 * cURL. `checks_of()` is the suite's own, to count what is on a list.
 *
 * Namespaces in brackets, so a suite written without one can load this file.
 *
 * @package WPCreditsProgramManager
 */

// phpcs:disable -- A test stand-in: core's and the library's own lines, kept as they are written there.

namespace WpOrg\Requests {

	class Exception extends \Exception {
		protected $type;
		protected $data;

		public function __construct( $message, $type, $data = null, $code = 0 ) {
			parent::__construct( $message, $code );

			$this->type = $type;
			$this->data = $data;
		}

		public function getType() {
			return $this->type;
		}
	}

	interface HookManager {
		public function register( $hook, $callback, $priority = 0 );

		public function dispatch( $hook, $parameters = array() );
	}

	class Hooks implements HookManager {
		protected $hooks = array();

		public function register( $hook, $callback, $priority = 0 ) {
			if ( ! isset( $this->hooks[ $hook ] ) ) {
				$this->hooks[ $hook ] = array(
					$priority => array(),
				);
			} elseif ( ! isset( $this->hooks[ $hook ][ $priority ] ) ) {
				$this->hooks[ $hook ][ $priority ] = array();
			}

			$this->hooks[ $hook ][ $priority ][] = $callback;
		}

		public function dispatch( $hook, $parameters = array() ) {
			if ( empty( $this->hooks[ $hook ] ) ) {
				return false;
			}

			if ( ! empty( $parameters ) ) {
				$parameters = array_values( $parameters );
			}

			ksort( $this->hooks[ $hook ] );

			foreach ( $this->hooks[ $hook ] as $priority => $hooked ) {
				foreach ( $hooked as $callback ) {
					$callback( ...$parameters );
				}
			}

			return true;
		}

		/** How many callbacks a step has at each priority, the first to run first. */
		public function checks_of( $hook ) {
			$held = isset( $this->hooks[ $hook ] ) ? array_map( 'count', $this->hooks[ $hook ] ) : array();

			ksort( $held );

			return $held;
		}
	}
}

namespace {

	class WP_HTTP_Requests_Hooks extends WpOrg\Requests\Hooks {
		protected $url;

		protected $request = array();

		public function __construct( $url, $request ) {
			$this->url     = $url;
			$this->request = $request;
		}

		public function dispatch( $hook, $parameters = array() ) {
			$result = parent::dispatch( $hook, $parameters );

			do_action_ref_array( "requests-{$hook}", $parameters, $this->request, $this->url );

			return $result;
		}
	}

	/**
	 * The hooks of a request made by code that goes to the library without WordPress's own class: the steps reach
	 * WordPress's actions all the same, and nothing says which address WordPress was asked for.
	 */
	class Hooks_With_No_Address extends WpOrg\Requests\Hooks {
		public function dispatch( $hook, $parameters = array() ) {
			$result = parent::dispatch( $hook, $parameters );

			do_action_ref_array( "requests-{$hook}", $parameters );

			return $result;
		}
	}
}
