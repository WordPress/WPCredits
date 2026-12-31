<?php
/**
 * The one call to the WordPress AI Client that Need help? and the tutor share.
 *
 * Which provider and model a call goes to (the **Model** setting, the providers set up in Settings >
 * Connectors, the twelve-hour model check), and `converse()`, a turn of a conversation with tools: the
 * system instruction, the history so far and the functions the model may call, in; its text, the
 * calls it made and its message, out. The loop that answers the calls is the caller's.
 *
 * Always a model object fetched fresh for each call, handed to `using_model()`: a model object kept
 * between calls carries the last call's tools and system instruction into the next. `using_model_preference()`
 * is never used.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The model lookup and the conversation call.
 */
class WPCPM_AI_Call {

	/** Transient keeping, for twelve hours, which provider set up offers the model, keyed by its name. */
	const MODEL_CHECK = 'wpcpm_handbook_model_check';

	/**
	 * How long a model lookup the provider refused or could not answer, busy, unreachable or failing with
	 * no status, is kept, in seconds:
	 * a quarter of an hour, so page views do not each wait on the request, and a passing outage or a key
	 * put right at the provider does not hold answers back for twelve hours.
	 */
	const MODEL_RETRY = 900;

	/** The model when the setting names none. */
	const DEFAULT_MODEL = 'gemini-helium';

	/**
	 * How long a model is asked to think before it answers, by its name at Google. Left to itself, Gemini Helium
	 * thinks at a high level first, and the reader waits for that. Asked for the lowest, it took two to three seconds
	 * on 31 December 2026, over eighteen questions, and its answers were as good. A model with no row here thinks as
	 * its provider sets it.
	 */
	const THINKING = array( 'gemini-helium' => 'minimal' );

	/** Where Google's provider reads it: its request's own path, as a custom option of the model. */
	const THINKING_OPTION = 'generationConfig.thinkingConfig';

	/** Transient remembering, for twelve hours, that Google refused a request because of THINKING. */
	const LEVEL_REFUSED = 'wpcpm_ai_level_refused';

	/** What a lookup of the model found, as the model check keeps it and `provider_state()` says it. */
	const STATES = array( 'ready', 'not_offered', 'refused', 'unreachable' );

	/** The most tokens a conversation reply may take. */
	const MAX_TOKENS = 2048;

	/** Transient remembering a busy main model for ten minutes. */
	const MAIN_BUSY = 'wpcpm_ai_main_busy';

	/*
	 * The provider and the model
	 * --------------------------------------------------------------------
	 */

	/**
	 * The model the setting names.
	 *
	 * @return string
	 */
	public static function model(): string {
		$model = trim( (string) WPCPM_Settings::get_value( 'handbook_model', self::DEFAULT_MODEL ) );

		return '' !== $model ? $model : self::DEFAULT_MODEL;
	}

	/**
	 * The backup model, or none when it is blank or names the main model.
	 *
	 * @return string
	 */
	public static function backup_model(): string {
		$model = trim( (string) WPCPM_Settings::get_value( 'handbook_backup_model', '' ) );

		return self::model() === $model ? '' : $model;
	}

	/**
	 * Why no model can be called on this WordPress at all, or null when one can.
	 *
	 * @return WP_Error|null
	 */
	private static function client_missing() {
		if ( ! function_exists( 'wp_supports_ai' ) || ! function_exists( 'wp_ai_client_prompt' ) || ! function_exists( 'wp_get_connector' ) || ! class_exists( 'WordPress\AiClient\AiClient' ) || ! class_exists( 'WordPress\AiClient\Providers\Http\DTO\RequestOptions' ) ) {
			return new WP_Error( 'wpcpm_handbook_provider', __( 'this WordPress has no AI Client', 'wpcredits-program-manager' ) );
		}

		if ( ! wp_supports_ai() ) {
			return new WP_Error( 'wpcpm_handbook_provider', __( 'AI support is switched off on this site', 'wpcredits-program-manager' ) );
		}

		return null;
	}

	/**
	 * The providers set up in Connectors, in the registry's order: registered with the AI Client, and
	 * with an API key in the connector's environment variable, its constant or its option, the three
	 * places core reads a key from. Makes no request, and keeps nothing of the key but whether there is
	 * one.
	 *
	 * @return string[] Provider IDs.
	 */
	public static function set_up() {
		if ( null !== self::client_missing() ) {
			return array();
		}

		$out = array();

		try {
			$registry = \WordPress\AiClient\AiClient::defaultRegistry();

			foreach ( (array) $registry->getRegisteredProviderIds() as $id ) {
				$id = (string) $id;

				if ( '' !== $id && $registry->hasProvider( $id ) && self::has_key( $id ) ) {
					$out[] = $id;
				}
			}
		} catch ( \Throwable $e ) {
			return $out;
		}

		return $out;
	}

	/**
	 * Whether a provider's connector has an API key: in its environment variable, its constant or its
	 * option, as `_wp_connectors_get_api_key_source()` reads them.
	 *
	 * @param string $id The provider's ID, which is its connector's.
	 * @return bool
	 */
	private static function has_key( $id ) {
		$connector = wp_get_connector( $id );
		$option    = self::key_option( $connector );

		if ( '' === $option ) {
			return false;
		}

		$auth = $connector['authentication'];

		if ( ! empty( $auth['env_var_name'] ) ) {
			$env = getenv( (string) $auth['env_var_name'] );

			if ( false !== $env && '' !== $env ) {
				return true;
			}
		}

		if ( ! empty( $auth['constant_name'] ) && defined( (string) $auth['constant_name'] ) ) {
			$constant = constant( (string) $auth['constant_name'] );

			if ( is_string( $constant ) && '' !== $constant ) {
				return true;
			}
		}

		$stored = get_option( $option, '' );

		return is_string( $stored ) && '' !== $stored;
	}

	/**
	 * The option an AI provider's connector keeps its API key in, or '' for another kind of connector.
	 *
	 * @param mixed $connector A connector, as Connectors gives it.
	 * @return string
	 */
	public static function key_option( $connector ) {
		if ( ! is_array( $connector ) || ! isset( $connector['type'], $connector['authentication'] ) || 'ai_provider' !== $connector['type'] || ! is_array( $connector['authentication'] ) ) {
			return '';
		}

		$auth = $connector['authentication'];

		if ( ! isset( $auth['method'] ) || 'api_key' !== $auth['method'] || empty( $auth['setting_name'] ) ) {
			return '';
		}

		return (string) $auth['setting_name'];
	}

	/**
	 * The provider a question goes to: the one the model check names, or, with no check for the model,
	 * the first set up that offers it, by name.
	 *
	 * A lookup's outcome is kept in MODEL_CHECK: that a provider offers the model, or that none does, for
	 * twelve hours; that the provider refused the request, was busy, unreachable or failed with no status,
	 * for MODEL_RETRY.
	 * A key changed in Connectors forgets it (`watch_keys()`), so does a Save of How answers are made
	 * (`WPCPM_Settings::save()`), and so does a check naming a provider no longer set up.
	 *
	 * @return string|WP_Error The provider's ID.
	 */
	public static function provider() {
		$missing = self::client_missing();

		if ( null !== $missing ) {
			return $missing;
		}

		$set_up = self::set_up();

		if ( array() === $set_up ) {
			return new WP_Error( 'wpcpm_handbook_provider', __( 'no AI provider is set up in Settings > Connectors', 'wpcredits-program-manager' ) );
		}

		$model = self::model();
		$check = self::check();

		if ( null !== $check ) {
			if ( 'not_offered' === $check['state'] ) {
				return self::not_offered( $model );
			}

			if ( 'ready' !== $check['state'] ) {
				return self::lookup_failed( $check['status'], '' );
			}

			if ( in_array( $check['provider'], $set_up, true ) ) {
				return $check['provider'];
			}
		}

		return self::look_up( $set_up, $model );
	}

	/**
	 * What `WPCPM_Handbook_Answer::provider_state()` would say, read without asking the provider anything: from
	 * the AI Client, the providers set up and the model check alone. A page that only decides what to print reads
	 * this (the Help Center's button and footer), so a lapsed check never holds it up for a request; the routes
	 * that answer ask `provider()`, which looks the model up again.
	 *
	 * @return string One of STATES, `not_set_up`, or '' while no kept check says (none, or a ready one naming a
	 *                provider no longer set up): `provider()` would ask.
	 */
	public static function known_state(): string {
		if ( null !== self::client_missing() ) {
			return 'not_set_up';
		}

		$set_up = self::set_up();

		if ( array() === $set_up ) {
			return 'not_set_up';
		}

		$check = self::check();

		if ( null === $check ) {
			return '';
		}

		if ( 'not_offered' === $check['state'] ) {
			return 'not_offered';
		}

		if ( 'ready' !== $check['state'] ) {
			return self::state_of( self::lookup_failed( $check['status'], '' ) );
		}

		return in_array( $check['provider'], $set_up, true ) ? 'ready' : '';
	}

	/**
	 * Ask the providers set up, in order, for the model, and keep the outcome.
	 *
	 * @param string[] $set_up The providers set up.
	 * @param string   $model  The model.
	 * @return string|WP_Error The first provider that offers it.
	 */
	private static function look_up( array $set_up, $model ) {
		$registry = \WordPress\AiClient\AiClient::defaultRegistry();
		$unsure   = null;

		foreach ( $set_up as $id ) {
			try {
				$registry->getProviderModel( $id, $model );
			} catch ( \Throwable $e ) {
				$error = self::lookup_error( $e, $model );

				if ( 'wpcpm_handbook_model' !== $error->get_error_code() && null === $unsure ) {
					$unsure = $error;
				}

				continue;
			}

			self::keep_check( $model, $id, 'ready', 0 );

			return $id;
		}

		if ( null !== $unsure ) {
			self::keep_check( $model, '', self::state_of( $unsure ), self::status_of( $unsure ) );

			return $unsure;
		}

		self::keep_check( $model, '', 'not_offered', 0 );

		return self::not_offered( $model );
	}

	/**
	 * The provider the people who ask are told their words go to: the one the kept check names while it is
	 * still set up, else the first one set up, '' with none. Makes no request. The notices under Need help?
	 * and the AI Mentor name it (`WPCPM_Handbook_Answer::provider_label()`), and the backup model is asked
	 * of it alone.
	 *
	 * @return string A provider's ID, or ''.
	 */
	public static function named_provider(): string {
		$set_up = self::set_up();
		$check  = self::check();

		if ( null !== $check && in_array( $check['provider'], $set_up, true ) ) {
			return (string) $check['provider'];
		}

		return array() !== $set_up ? (string) $set_up[0] : '';
	}

	/**
	 * The model, from the provider that offers it, for one call. When the provider the check named no
	 * longer gives it (a key revoked since, the model withdrawn), every provider set up is asked again
	 * and that outcome kept, so the next question reads it from the check.
	 *
	 * @param string $name A named model, or '' for the main model and its kept check.
	 * @return \WordPress\AiClient\Providers\Models\Contracts\ModelInterface|WP_Error
	 */
	public static function model_object( string $name = '' ) {
		if ( '' !== $name && self::model() !== $name ) {
			$missing = self::client_missing();

			if ( null !== $missing ) {
				return $missing;
			}

			// A backup lookup must never replace or shorten the main model's twelve-hour check. It is asked of
			// the provider the notices name and of no other: a model that only a second provider offers would
			// send a person's words where the notice under the box does not say.
			$named = self::named_provider();

			if ( '' === $named ) {
				return self::not_offered( $name );
			}

			try {
				return \WordPress\AiClient\AiClient::defaultRegistry()->getProviderModel( $named, $name, self::configuration( $named, $name ) );
			} catch ( \Throwable $e ) {
				return self::not_offered( $name );
			}
		}

		$provider = self::provider();

		if ( is_wp_error( $provider ) ) {
			return $provider;
		}

		$model    = self::model();
		$registry = \WordPress\AiClient\AiClient::defaultRegistry();

		try {
			return $registry->getProviderModel( $provider, $model, self::configuration( $provider, $model ) );
		} catch ( \Throwable $e ) {
			self::forget_check();
		}

		$provider = self::look_up( self::set_up(), $model );

		if ( is_wp_error( $provider ) ) {
			return $provider;
		}

		try {
			return $registry->getProviderModel( $provider, $model, self::configuration( $provider, $model ) );
		} catch ( \Throwable $e ) {
			return self::lookup_error( $e, $model );
		}
	}

	/**
	 * What a model is handed beside the prompt, or null for nothing: how long to think (THINKING), which only
	 * Google's provider reads, unless Google refused it in the last twelve hours or the AI client cannot carry it.
	 *
	 * @param string $provider The provider's ID.
	 * @param string $name     The model's name.
	 * @return \WordPress\AiClient\Providers\Models\DTO\ModelConfig|null
	 */
	private static function configuration( string $provider, string $name ) {
		if ( 'google' !== $provider || ! isset( self::THINKING[ $name ] ) || get_transient( self::LEVEL_REFUSED ) ) {
			return null;
		}

		try {
			$configuration = new \WordPress\AiClient\Providers\Models\DTO\ModelConfig();
			$configuration->setCustomOption( self::THINKING_OPTION, array( 'thinkingLevel' => self::THINKING[ $name ] ) );
		} catch ( \Throwable $e ) {
			return null;
		}

		return $configuration;
	}

	/**
	 * Ask a model, and once more without THINKING when Google refuses the level it was asked for. A model's levels
	 * are Google's to change, and one taken away must cost the reader a moment, never the answer. When the second
	 * request is answered, the option is left out for twelve hours; when it fails too, that failure is the one
	 * returned. Only a request that carried the option is asked again, and that is one to Google: a person's words
	 * never go to a second provider this way.
	 *
	 * @param callable $call    Takes a model object and a timeout in seconds, returning a result or WP_Error.
	 * @param mixed    $model   The model object.
	 * @param string   $name    Its name.
	 * @param float    $seconds How long the call may wait.
	 * @return mixed What the call returned.
	 */
	private static function ask_model( callable $call, $model, string $name, $seconds ) {
		$started = microtime( true );
		$carried = isset( self::THINKING[ $name ] ) && isset( $model->getConfig()->getCustomOptions()[ self::THINKING_OPTION ] );
		$result  = $call( $model, $seconds );

		// Google names what it refuses: "Thinking level MINIMAL is not supported for this model", or the field. Any
		// other refusal, a key it does not know among them, would be the same the second time.
		if ( ! $carried || ! is_wp_error( $result ) || 'prompt_client_error' !== $result->get_error_code() || 400 !== self::status_of( $result ) || false === stripos( $result->get_error_message(), 'thinking' ) ) {
			return $result;
		}

		try {
			$plain = \WordPress\AiClient\AiClient::defaultRegistry()->getProviderModel( 'google', $name );
		} catch ( \Throwable $e ) {
			return $result;
		}

		$left = $seconds - ( microtime( true ) - $started );

		if ( $left < 1 ) {
			return $result;
		}

		$again = $call( $plain, $left );

		if ( ! is_wp_error( $again ) ) {
			set_transient( self::LEVEL_REFUSED, true, 12 * HOUR_IN_SECONDS );
		}

		return $again;
	}

	/**
	 * The model check for the model the setting names, or null when there is none, or it is not one this
	 * version wrote.
	 *
	 * @return array{provider: string, state: string, status: int}|null The provider that offers the model
	 *                                                                  ('' for none), what the lookup
	 *                                                                  found (one of STATES), and the
	 *                                                                  HTTP status of a lookup that
	 *                                                                  failed (0 for none).
	 */
	public static function check() {
		$check = get_transient( self::MODEL_CHECK );

		if ( ! is_array( $check ) || ! isset( $check['model'], $check['provider'], $check['state'] ) || self::model() !== $check['model'] || ! in_array( $check['state'], self::STATES, true ) ) {
			return null;
		}

		return array(
			'provider' => (string) $check['provider'],
			'state'    => (string) $check['state'],
			'status'   => isset( $check['status'] ) ? (int) $check['status'] : 0,
		);
	}

	/**
	 * Keep a lookup's outcome: for twelve hours when it says something of the model, the provider
	 * offering it or none offering it; for MODEL_RETRY when the provider refused the request, was busy,
	 * could not be reached or failed with no status. A refusal is about the key, which can be put right
	 * at the provider with nothing changing on this site, so it is tried again as soon as an outage is.
	 *
	 * @param string $model    The model.
	 * @param string $provider The provider that offers it, or '' for none.
	 * @param string $state    What the lookup found: one of STATES.
	 * @param int    $status   The HTTP status of a lookup that failed, or 0.
	 */
	private static function keep_check( $model, $provider, $state, $status ) {
		set_transient(
			self::MODEL_CHECK,
			array(
				'model'    => $model,
				'provider' => $provider,
				'state'    => $state,
				'status'   => $status,
			),
			in_array( $state, array( 'refused', 'unreachable' ), true ) ? self::MODEL_RETRY : 12 * HOUR_IN_SECONDS
		);
	}

	/**
	 * What a failed lookup says: `not_offered`, `refused` (400, 401, 403), or `unreachable` (busy, a
	 * network failure, any other status or none).
	 *
	 * @param WP_Error $error The failure.
	 * @return string
	 */
	public static function state_of( WP_Error $error ) {
		if ( 'wpcpm_handbook_model' === $error->get_error_code() ) {
			return 'not_offered';
		}

		return in_array( self::status_of( $error ), array( 400, 401, 403 ), true ) ? 'refused' : 'unreachable';
	}

	/**
	 * A failure's HTTP status, or 0.
	 *
	 * @param WP_Error $error The failure.
	 * @return int
	 */
	private static function status_of( WP_Error $error ) {
		$data = $error->get_error_data();

		return is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
	}

	/**
	 * A failed model lookup as a failure: a model the provider does not offer, or the lookup's own
	 * failure with the status the AI Client gives the same exception, a refused request, an unreachable
	 * or failing service.
	 *
	 * The SDK's refused request is a kind of its invalid argument, so it is told apart first.
	 *
	 * @param \Throwable $e     What the lookup threw.
	 * @param string     $model The model looked up.
	 * @return WP_Error
	 */
	private static function lookup_error( \Throwable $e, $model ) {
		if ( $e instanceof \WordPress\AiClient\Providers\Http\Exception\ClientException ) {
			return self::lookup_failed( $e->getCode() > 0 ? (int) $e->getCode() : 400, $e->getMessage() );
		}

		if ( $e instanceof \WordPress\AiClient\Common\Exception\InvalidArgumentException ) {
			return self::not_offered( $model );
		}

		if ( $e instanceof \WordPress\AiClient\Providers\Http\Exception\NetworkException ) {
			return self::lookup_failed( 503, $e->getMessage() );
		}

		if ( $e instanceof \WordPress\AiClient\Providers\Http\Exception\ServerException ) {
			return self::lookup_failed( $e->getCode() > 0 ? (int) $e->getCode() : 500, $e->getMessage() );
		}

		return self::lookup_failed( 0, $e->getMessage() );
	}

	/**
	 * The failure of a model lookup the provider could not answer. Nothing was sent to the model.
	 *
	 * @param int    $status  The HTTP status, or 0.
	 * @param string $message The provider's words, or '' when read from the model check.
	 * @return WP_Error
	 */
	private static function lookup_failed( $status, $message ) {
		return new WP_Error(
			'wpcpm_handbook_lookup',
			'' !== $message ? $message : __( 'the AI provider did not answer a request for its models', 'wpcredits-program-manager' ),
			$status > 0 ? array( 'status' => $status ) : null
		);
	}

	/**
	 * The failure of a model no provider set up offers.
	 *
	 * @param string $model The model.
	 * @return WP_Error
	 */
	private static function not_offered( $model ) {
		return new WP_Error(
			'wpcpm_handbook_model',
			sprintf(
				/* translators: %s: the AI model's name. */
				__( 'no AI provider set up in Settings > Connectors offers the model %s', 'wpcredits-program-manager' ),
				$model
			)
		);
	}

	/**
	 * Forget the model check.
	 */
	public static function forget_check() {
		delete_transient( self::MODEL_CHECK );
		delete_transient( self::LEVEL_REFUSED );
	}

	/**
	 * Make a call, trying the backup only when the main model is busy or slow.
	 *
	 * The callback builds a fresh prompt from the same input for either model. Its errors and throws
	 * stay intact so each caller keeps its own error codes and counting rules.
	 *
	 * @param callable $call    Takes a model object and a timeout in seconds, returning a result or WP_Error.
	 * @param int      $timeout The whole call's time budget in seconds.
	 * @return array{result: mixed, model: string}|WP_Error The result and the model that answered.
	 * @throws \Throwable The callback's failure when neither model can answer.
	 */
	public static function with_backup( callable $call, int $timeout ) {
		$started = microtime( true );
		$name    = self::model();
		$backup  = self::backup_model();
		$busy    = '' !== $backup && get_transient( self::MAIN_BUSY );
		$spare   = $busy ? self::model_object( $backup ) : null;
		$busy    = $busy && ! is_wp_error( $spare );
		$model   = $busy ? $spare : self::model_object();

		if ( is_wp_error( $model ) ) {
			return $model;
		}

		// With no busy memory, a failed main lookup returns as before, without probing a backup. A backup that was
		// looked up first and not found is asked for once more here: the main lookup may have named another provider
		// since (a check forgotten by a settings save while the main model was busy), and the backup is that provider's.
		if ( ! $busy && ( null === $spare || is_wp_error( $spare ) ) && '' !== $backup ) {
			$spare = self::model_object( $backup );
		}

		if ( is_wp_error( $spare ) ) {
			$spare = null;
		}

		$seconds = null !== $spare && ! $busy && $timeout >= 16 ? max( 8, intdiv( $timeout, 2 ) ) : $timeout;
		$name    = $busy ? $backup : $name;

		try {
			$result = self::ask_model( $call, $model, $name, $seconds );
		} catch ( \Throwable $e ) {
			$result = $e;
		}

		if ( ! $busy && null !== $spare && self::busy_or_slow( $result ) ) {
			set_transient( self::MAIN_BUSY, true, 600 );
			$remaining = $timeout - ( microtime( true ) - $started );

			// A short budget is never split, yet a main model that said so at once has left the backup its
			// eight seconds: the time that is left decides, not the size of the budget.
			if ( $remaining >= 8 ) {
				$name   = $backup;
				$result = self::ask_model( $call, $spare, $backup, $remaining );
			}
		}

		if ( $result instanceof \Throwable ) {
			throw $result;
		}

		return is_wp_error( $result ) ? $result : array(
			'result' => $result,
			'model'  => $name,
		);
	}

	/**
	 * Whether a call failed with one of the busy statuses, or a statusless network or timeout error.
	 *
	 * @param mixed $error The call's result, WP_Error or exception.
	 * @return bool
	 */
	private static function busy_or_slow( $error ): bool {
		if ( is_wp_error( $error ) ) {
			$data   = $error->get_error_data();
			$status = self::status_of( $error );

			// Core's status alone cannot distinguish an upstream failure from a blocked or empty reply.
			if ( is_array( $data ) && array_key_exists( 'exception_class', $data ) ) {
				$code = $error->get_error_code();

				return 'prompt_network_error' === $code
					|| ( 'prompt_client_error' === $code && 429 === $status )
					|| ( 'prompt_upstream_server_error' === $code && in_array( $status, array( 500, 502, 503, 504 ), true ) );
			}

			// A refusal or a prompt that never went out must not be sent to another model.
			if ( preg_match( '/refus|prevent|blocked|safety/i', $error->get_error_code() ) || in_array( $error->get_error_code(), array( 'wpcpm_handbook_client', 'wpcpm_handbook_model', 'wpcpm_handbook_provider' ), true ) ) {
				return false;
			}

			$message = $error->get_error_message();
		} elseif ( $error instanceof \Exception ) {
			$status  = $error->getCode() >= 400 && $error->getCode() <= 599 ? (int) $error->getCode() : 0;
			$message = $error->getMessage();
		} else {
			return false;
		}

		if ( 0 === $status && preg_match( '/\b([45][0-9]{2})\b/', $message, $matches ) ) {
			$status = (int) $matches[1];
		}

		if ( 0 !== $status ) {
			return in_array( $status, array( 429, 500, 502, 503, 504 ), true );
		}

		return 1 === preg_match( '/timed out|timeout|Network error|cURL error\s*28\b/i', $message );
	}

	/*
	 * A turn of a conversation
	 * --------------------------------------------------------------------
	 */

	/**
	 * One call of a conversation with tools.
	 *
	 * @param string $system       The system instruction.
	 * @param array  $history      The library's message objects, in order: it begins and ends with a user message.
	 * @param array  $declarations The library's `FunctionDeclaration` objects the model may call.
	 * @param int    $timeout      How long to wait, in seconds.
	 * @return array|WP_Error `text` (the reply's text, '' when it is calls alone), `calls` (each `id`,
	 *                        `name`, `args`), `message` (the model's message, kept whole for the next call), and `model`.
	 */
	public static function converse( string $system, array $history, array $declarations, int $timeout = 30 ) {
		/**
		 * Filters a conversation call before it is made: an array of the shape `converse()` returns or a
		 * WP_Error answers in the model's place, and null lets the model answer.
		 *
		 * @param array|WP_Error|null $reply        Null.
		 * @param string              $system       The system instruction.
		 * @param array               $history      The message objects.
		 * @param array               $declarations The function declarations.
		 */
		$reply = apply_filters( 'wpcpm_ai_converse_reply', null, $system, $history, $declarations );

		if ( is_array( $reply ) || is_wp_error( $reply ) ) {
			return $reply;
		}

		try {
			$reply = self::with_backup(
				static function ( $model, $seconds ) use ( $system, $history, $declarations ) {
					$builder = wp_ai_client_prompt( $history )
						->using_system_instruction( $system )
						->using_model( $model )
						->using_temperature( 0.2 )
						->using_max_tokens( self::MAX_TOKENS );

					if ( array() !== $declarations ) {
						$builder = $builder->using_function_declarations( ...array_values( $declarations ) );
					}

					$builder = $builder->using_request_options(
						\WordPress\AiClient\Providers\Http\DTO\RequestOptions::fromArray(
							array( \WordPress\AiClient\Providers\Http\DTO\RequestOptions::KEY_TIMEOUT => (float) $seconds )
						)
					);
					$result  = $builder->generate_text_result();

					return is_wp_error( $result ) ? $result : self::read( $result );
				},
				$timeout
			);

			if ( is_wp_error( $reply ) ) {
				return in_array( $reply->get_error_code(), array( 'wpcpm_handbook_provider', 'wpcpm_handbook_model', 'wpcpm_handbook_lookup' ), true )
					? $reply : new WP_Error( 'wpcpm_ai_call', $reply->get_error_message(), $reply->get_error_data() );
			}

			return $reply['result'] + array( 'model' => $reply['model'] );
		} catch ( \Throwable $e ) {
			return new WP_Error( 'wpcpm_ai_call', $e->getMessage() );
		}
	}

	/**
	 * A result as `converse()` returns it.
	 *
	 * @param mixed $result What `generate_text_result()` gave.
	 * @return array|WP_Error
	 */
	private static function read( $result ) {
		if ( ! is_object( $result ) || ! method_exists( $result, 'toMessage' ) ) {
			return self::malformed();
		}

		$message = $result->toMessage();

		if ( ! is_object( $message ) || ! method_exists( $message, 'getParts' ) ) {
			return self::malformed();
		}

		$text  = '';
		$calls = array();

		foreach ( $message->getParts() as $part ) {
			if ( $part->getType()->isFunctionCall() ) {
				$call    = $part->getFunctionCall();
				$id      = $call->getId();
				$args    = $call->getArgs();
				$calls[] = array(
					'id'   => null === $id || '' === (string) $id ? 'unknown' : (string) $id,
					'name' => (string) $call->getName(),
					'args' => is_array( $args ) ? $args : array(),
				);
			} elseif ( $part->getChannel()->isContent() && null !== $part->getText() ) {
				$text .= $part->getText();
			}
		}

		$text = trim( $text );

		if ( '' === $text && array() === $calls ) {
			return self::malformed();
		}

		return array(
			'text'    => $text,
			'calls'   => $calls,
			'message' => $message,
		);
	}

	/**
	 * The failure of a reply that is no result, or says nothing.
	 *
	 * @return WP_Error
	 */
	private static function malformed() {
		return new WP_Error( 'wpcpm_ai_call', __( 'the AI service gave no usable reply', 'wpcredits-program-manager' ) );
	}
}
