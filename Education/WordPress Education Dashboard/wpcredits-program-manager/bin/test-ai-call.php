<?php
/**
 * The shared model call (AI Mentor R3, 1.123.105): the lookup Need help? and the tutor both use, and
 * `converse()`, one call of a conversation with tools.
 *
 * What the blocks pin, and why:
 *
 * - **The lookup moved, unchanged.** The model the setting names, the provider that offers it, the
 *   twelve-hour check, and a model object fetched fresh for each call, never reused: a reused one carries
 *   the last call's tools into the next.
 * - **`converse()` sends what it is given.** The system instruction, the history in order and the
 *   declarations, with no `using_model_preference()`; and returns the text, every call the model made and
 *   the model's own message, kept whole for the next step.
 * - **A bad turn is one error code.** A throw, a WP_Error and a result with nothing in it are each
 *   `wpcpm_ai_call`, so the tutor has one failure to handle.
 * - **The filter answers in place**, before any model is looked up, so a suite needs no provider.
 *
 * Run from the plugin root:  php bin/test-ai-call.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );

$GLOBALS['opts']   = array();
$GLOBALS['tapped'] = array();
$GLOBALS['ttl']    = array();

class WP_Error {
	private $code, $message, $data;
	public function __construct( $c = '', $m = '', $d = null ) { $this->code = $c; $this->message = $m; $this->data = $d; }
	public function get_error_message() { return $this->message; }
	public function get_error_code() { return $this->code; }
	public function get_error_data() { return $this->data; }
}

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function apply_filters( $t, $v, ...$args ) { foreach ( $GLOBALS['tapped'][ $t ] ?? array() as $tap ) { $v = $tap( $v, ...$args ); } return $v; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function get_transient( $k ) { return $GLOBALS['opts'][ 'T_' . $k ] ?? false; }
function set_transient( $k, $v, $e = 0 ) { $GLOBALS['opts'][ 'T_' . $k ] = $v; $GLOBALS['ttl'][ $k ] = $e; return true; }
function delete_transient( $k ) { unset( $GLOBALS['opts'][ 'T_' . $k ], $GLOBALS['ttl'][ $k ] ); return true; }

/** The Settings class, as far as the lookup reads it. */
class WPCPM_Settings {
	public static function get_value( $key, $default = null ) { return $GLOBALS['opts']['settings'][ $key ] ?? $default; }
}

define( 'WPCPM_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

require __DIR__ . '/stubs/ai-client.php';
require_once WPCPM_PLUGIN_DIR . 'includes/tools/class-wpcpm-ai-call.php';

use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\DTO\ModelMessage;
use WordPress\AiClient\Messages\DTO\UserMessage;
use WordPress\AiClient\Results\DTO\Test_Result;
use WordPress\AiClient\Tools\DTO\FunctionCall;
use WordPress\AiClient\Tools\DTO\FunctionDeclaration;
use WordPress\AiClient\Tools\DTO\FunctionResponse;

$fail = 0;
function ck( $label, $actual, $expected ) {
	global $fail;
	$ok = $actual === $expected;
	if ( ! $ok ) { $fail++; }
	echo ( $ok ? "ok   " : "FAIL " ) . $label . "\n";
	if ( ! $ok ) {
		echo "       expected: " . var_export( $expected, true ) . "\n";
		echo "       actual:   " . var_export( $actual, true ) . "\n";
	}
}

/** Providers, each with its connector and a stored key; the check forgotten, no lookup recorded. */
function set_providers( array $providers ) {
	$GLOBALS['ai_providers'] = $providers;
	$GLOBALS['connectors']   = array();

	foreach ( $providers as $id => $provider ) {
		$GLOBALS['connectors'][ $id ] = array(
			'name'           => $id,
			'type'           => 'ai_provider',
			'authentication' => array( 'method' => 'api_key', 'setting_name' => 'connectors_ai_' . $id . '_api_key' ),
		);
		$GLOBALS['opts'][ 'connectors_ai_' . $id . '_api_key' ] = 'test-key-value';
	}

	$GLOBALS['ai_lookups'] = array();
	$GLOBALS['ai_prompts'] = array();
	WPCPM_AI_Call::forget_check();
}

/** A scripted reply of the model: text and calls. */
function model_reply( array $parts ) {
	return new Test_Result( new ModelMessage( $parts ) );
}

$decl = new FunctionDeclaration( 'get_lesson', 'One lesson.', array( 'type' => 'object' ) );
$ask  = new UserMessage( array( new MessagePart( 'Hello' ) ) );

echo "\n=== The lookup, moved ===\n";

ck( 'the model is the default until the setting names one',
    WPCPM_AI_Call::model(), 'gemini-helium' );
$GLOBALS['opts']['settings']['handbook_model'] = ' gemini-pro ';
ck( 'the setting names it, trimmed', WPCPM_AI_Call::model(), 'gemini-pro' );
$GLOBALS['opts']['settings']['handbook_model'] = '';
ck( 'an empty setting is the default', WPCPM_AI_Call::model(), 'gemini-helium' );

set_providers( array( 'google' => array( 'models' => array( 'gemini-helium' ) ) ) );
$first  = WPCPM_AI_Call::model_object();
$second = WPCPM_AI_Call::model_object();
ck( 'a model object comes from the provider that offers the model',
    array( $first->provider, $first->id ), array( 'google', 'gemini-helium' ) );
ck( 'and each call gets a fresh one, never the last call\'s', $first !== $second, true );
ck( 'the lookup is kept for twelve hours',
    array( $GLOBALS['ttl'][ WPCPM_AI_Call::MODEL_CHECK ] ?? null, get_transient( WPCPM_AI_Call::MODEL_CHECK )['provider'] ),
    array( 12 * HOUR_IN_SECONDS, 'google' ) );
ck( 'with when it was made, which Site checks tells', abs( (int) ( WPCPM_AI_Call::check()['at'] ?? 0 ) - time() ) < 60, true );
$GLOBALS['opts'][ 'T_' . WPCPM_AI_Call::MODEL_CHECK ] = array( 'model' => WPCPM_AI_Call::model(), 'provider' => 'google', 'state' => 'ready', 'status' => 0 );
ck( 'one kept by an older version is read all the same, its time not known', WPCPM_AI_Call::check(), array( 'provider' => 'google', 'state' => 'ready', 'status' => 0, 'at' => 0 ) );

set_providers( array( 'google' => array( 'models' => array( 'another-model' ) ) ) );
$none = WPCPM_AI_Call::model_object();
ck( 'a model no provider offers is a wpcpm_handbook_model failure',
    is_wp_error( $none ) ? $none->get_error_code() : null, 'wpcpm_handbook_model' );

set_providers( array() );
$none = WPCPM_AI_Call::model_object();
ck( 'no provider set up is a wpcpm_handbook_provider failure',
    is_wp_error( $none ) ? $none->get_error_code() : null, 'wpcpm_handbook_provider' );

echo "\n=== What a page may read without asking the provider (F1) ===\n";

/** The provider's state as a page may read it, or why the suite cannot ask. */
function known() {
	return method_exists( 'WPCPM_AI_Call', 'known_state' ) ? WPCPM_AI_Call::known_state() : 'no known_state()';
}

/** Keep a model check as a lookup would have kept it. */
function kept_check( $provider, $state, $status = 0 ) {
	$GLOBALS['opts'][ 'T_' . WPCPM_AI_Call::MODEL_CHECK ] = array( 'model' => WPCPM_AI_Call::model(), 'provider' => $provider, 'state' => $state, 'status' => $status );
}

set_providers( array( 'google' => array( 'models' => array( 'gemini-helium' ) ) ) );
ck( 'F1: with the model check lapsed, known_state() says it does not know, and asks the provider nothing',
    array( known(), $GLOBALS['ai_lookups'] ), array( '', array() ) );
WPCPM_AI_Call::provider();
ck( 'where provider() asks it, once', count( $GLOBALS['ai_lookups'] ), 1 );
$GLOBALS['ai_lookups'] = array();
ck( 'and once that lookup is kept, known_state() reads it: ready', array( known(), $GLOBALS['ai_lookups'] ), array( 'ready', array() ) );
$read = array();
foreach ( array( 'not_offered' => array( '', 'not_offered', 0 ), 'refused' => array( '', 'refused', 401 ), 'unreachable' => array( '', 'unreachable', 503 ), 'a provider no longer set up' => array( 'openai', 'ready', 0 ) ) as $what => $check ) {
	kept_check( ...$check );
	$read[ $what ] = known();
}
ck( 'it reads each kept outcome as provider_state() says it, and a ready check naming a provider no longer set up as not known',
    array( $read, $GLOBALS['ai_lookups'] ),
    array( array( 'not_offered' => 'not_offered', 'refused' => 'refused', 'unreachable' => 'unreachable', 'a provider no longer set up' => '' ), array() ) );
set_providers( array() );
$none = known();
set_providers( array( 'google' => array( 'models' => array( 'gemini-helium' ) ) ) );
$GLOBALS['ai_supported'] = false;
ck( 'no provider set up, or AI support off: not set up, with no request', array( $none, known(), $GLOBALS['ai_lookups'] ), array( 'not_set_up', 'not_set_up', array() ) );
unset( $GLOBALS['ai_supported'] );
set_providers( array() );

echo "\n=== One turn of a conversation ===\n";

set_providers( array( 'google' => array( 'models' => array( 'gemini-helium' ) ) ) );
$history = array( $ask );
$GLOBALS['ai_script'] = array( model_reply( array( new MessagePart( 'Hi there. ' ) ) ) );
$turn = WPCPM_AI_Call::converse( 'Be a tutor.', $history, array( $decl ), 20 );
$b    = $GLOBALS['ai_prompts'][0];
ck( 'a text reply gives its text, trimmed, no calls, and the model\'s message',
    array( $turn['text'], $turn['calls'], $turn['message'] instanceof ModelMessage ), array( 'Hi there.', array(), true ) );
ck( 'the history is the prompt, as given',
    $b->args( 'prompt' ), array( $history ) );
ck( 'the system instruction and the declarations are sent',
    array( $b->args( 'using_system_instruction' ), $b->args( 'using_function_declarations' ) ), array( array( 'Be a tutor.' ), array( $decl ) ) );
ck( 'the temperature is 0.2 and the most tokens 2,048',
    array( $b->args( 'using_temperature' ), $b->args( 'using_max_tokens' ) ), array( array( 0.2 ), array( 2048 ) ) );
ck( 'the model is an object from the lookup, never a preference',
    array( $b->args( 'using_model' )[0]->provider, $b->args( 'using_model_preference' ) ), array( 'google', null ) );
ck( 'the timeout is the one asked for',
    $b->args( 'using_request_options' )[0]->timeout, 20.0 );

$GLOBALS['ai_script'] = array( model_reply( array(
	new MessagePart( 'Let me look. ' ),
	new MessagePart( new FunctionCall( 'c1', 'get_lesson', array( 'lesson_id' => 4 ) ) ),
	new MessagePart( new FunctionCall( null, 'get_lesson' ) ),
	new MessagePart( 'Thinking', true ),
) ) );
$turn = WPCPM_AI_Call::converse( 'S', array( $ask ), array( $decl ) );
ck( 'two calls in one reply both come back; a missing id is unknown and no args is an empty array',
    $turn['calls'],
    array(
        array( 'id' => 'c1', 'name' => 'get_lesson', 'args' => array( 'lesson_id' => 4 ) ),
        array( 'id' => 'unknown', 'name' => 'get_lesson', 'args' => array() ),
    ) );
ck( 'the text is the content parts joined, the thoughts left out', $turn['text'], 'Let me look.' );
ck( 'the message comes back whole, every part',
    count( $turn['message']->getParts() ), 4 );
$GLOBALS['ai_script'] = array( model_reply( array( new MessagePart( 'Ok' ) ) ) );
WPCPM_AI_Call::converse( 'S', array( $ask ), array() );
ck( 'an empty list of declarations sends none',
    end( $GLOBALS['ai_prompts'] )->args( 'using_function_declarations' ), null );

$sent_back = array( $ask, $turn['message'], new UserMessage( array( new MessagePart( new FunctionResponse( 'c1', 'get_lesson', array( 'ok' => true ) ) ) ) ) );
$GLOBALS['ai_script'] = array( model_reply( array( new MessagePart( 'Done.' ) ) ) );
WPCPM_AI_Call::converse( 'S', $sent_back, array( $decl ) );
ck( 'a later call carries the whole history in order',
    array_map( static function ( $m ) { return $m->getRole(); }, end( $GLOBALS['ai_prompts'] )->args( 'prompt' )[0] ), array( 'user', 'model', 'user' ) );
$models = array();
foreach ( $GLOBALS['ai_prompts'] as $built ) {
	$m = $built->args( 'using_model' );
	if ( null !== $m ) { $models[] = $m[0]; }
}
ck( 'and no two calls shared one model object', count( $models ), count( array_unique( array_map( 'spl_object_id', $models ) ) ) );

echo "\n=== A bad turn ===\n";

$GLOBALS['ai_script'] = array( new RuntimeException( 'boom' ) );
$bad = WPCPM_AI_Call::converse( 'S', array( $ask ), array( $decl ) );
ck( 'a throw is wpcpm_ai_call, with its words', is_wp_error( $bad ) ? array( $bad->get_error_code(), $bad->get_error_message() ) : null, array( 'wpcpm_ai_call', 'boom' ) );

$GLOBALS['ai_script'] = array( new WP_Error( 'prompt_network_error', 'no answer', array( 'status' => 503 ) ) );
$bad = WPCPM_AI_Call::converse( 'S', array( $ask ), array( $decl ) );
ck( 'a WP_Error is wpcpm_ai_call, keeping its words and status',
    is_wp_error( $bad ) ? array( $bad->get_error_code(), $bad->get_error_message(), $bad->get_error_data() ) : null,
    array( 'wpcpm_ai_call', 'no answer', array( 'status' => 503 ) ) );

foreach ( array( 'not a result' => 'text', 'an empty reply' => model_reply( array() ), 'thoughts alone' => model_reply( array( new MessagePart( 'hmm', true ) ) ), 'blank text' => model_reply( array( new MessagePart( '  ' ) ) ) ) as $what => $script ) {
	$GLOBALS['ai_script'] = array( $script );
	$bad = WPCPM_AI_Call::converse( 'S', array( $ask ), array( $decl ) );
	ck( $what . ' is wpcpm_ai_call', is_wp_error( $bad ) ? $bad->get_error_code() : null, 'wpcpm_ai_call' );
}

set_providers( array() );
$bad = WPCPM_AI_Call::converse( 'S', array( $ask ), array( $decl ) );
ck( 'with no provider the lookup\'s own failure comes back, and nothing was sent',
    array( is_wp_error( $bad ) ? $bad->get_error_code() : null, $GLOBALS['ai_prompts'] ), array( 'wpcpm_handbook_provider', array() ) );


echo "\n=== The backup model ===\n";

/** A fresh pair of models and no busy memory, with no request outside the stand-in. */
function backup_setup( $backup = 'gemini-flash-lite-latest' ) {
	$GLOBALS['opts']['settings'] = array( 'handbook_model' => 'gemini-flash-latest', 'handbook_backup_model' => $backup );
	delete_transient( 'wpcpm_ai_main_busy' );
	set_providers( array( 'google' => array( 'models' => array( 'gemini-flash-latest', 'gemini-flash-lite-latest' ) ) ) );
}

/** The model names and request timeouts, in order. */
function backup_requests() {
	return array_map( static function ( $b ) {
		return array( $b->args( 'using_model' )[0]->id, $b->args( 'using_request_options' )[0]->timeout );
	}, $GLOBALS['ai_prompts'] );
}

backup_setup( ' gemini-flash-lite-latest ' );
ck( 'backup setting is trimmed', method_exists( 'WPCPM_AI_Call', 'backup_model' ) ? WPCPM_AI_Call::backup_model() : null, 'gemini-flash-lite-latest' );
backup_setup( ' gemini-flash-latest ' );
ck( 'backup equal to main is disabled', method_exists( 'WPCPM_AI_Call', 'backup_model' ) ? WPCPM_AI_Call::backup_model() : null, '' );
backup_setup();
$named = WPCPM_AI_Call::model_object( 'gemini-flash-lite-latest' );
ck( 'named model lookup leaves the main twelve-hour check alone',
	array( is_wp_error( $named ) ? null : $named->id, get_transient( WPCPM_AI_Call::MODEL_CHECK ) ),
	array( 'gemini-flash-lite-latest', false ) );

// The people who ask are told which provider their words go to (the notice under the box). The backup is asked of
// that provider alone, so a backup model that only another provider offers is never sent anything.
backup_setup( 'other-model' );
set_providers( array( 'google' => array( 'models' => array( 'gemini-flash-latest' ) ), 'openai' => array( 'models' => array( 'other-model' ) ) ) );
$GLOBALS['ai_lookups'] = array();
$other = WPCPM_AI_Call::model_object( 'other-model' );
ck( 'a backup model that only a second provider offers is not offered: the notice names the first',
	array( method_exists( 'WPCPM_AI_Call', 'named_provider' ) ? WPCPM_AI_Call::named_provider() : null, is_wp_error( $other ), $GLOBALS['ai_lookups'] ),
	array( 'google', true, array( array( 'getProviderModel', 'google', 'other-model' ) ) ) );
$error = new WP_Error( 'provider_busy', 'Busy', array( 'status' => 503 ) );
$seen  = array();
$reply = WPCPM_AI_Call::with_backup( static function ( $model ) use ( &$seen, $error ) {
	$seen[] = $model->id;
	return 1 === count( $seen ) ? $error : 'Sent to the second provider';
}, 30 );
ck( 'so a busy main model returns its own error and nothing goes to the second provider', array( $reply === $error, $seen ), array( true, array( 'gemini-flash-latest' ) ) );
backup_setup();
set_providers( array( 'openai' => array( 'models' => array( 'gemini-flash-lite-latest' ) ), 'google' => array( 'models' => array( 'gemini-flash-latest', 'gemini-flash-lite-latest' ) ) ) );
$main = WPCPM_AI_Call::model_object();
$GLOBALS['ai_lookups'] = array();
$lite = WPCPM_AI_Call::model_object( 'gemini-flash-lite-latest' );
ck( 'with two providers set up, the backup is asked of the one the main model\'s check names, not of the first in the list',
	array( is_wp_error( $main ) ? null : $main->id, WPCPM_AI_Call::named_provider(), is_wp_error( $lite ) ? null : $lite->id, $GLOBALS['ai_lookups'] ),
	array( 'gemini-flash-latest', 'google', 'gemini-flash-lite-latest', array( array( 'getProviderModel', 'google', 'gemini-flash-lite-latest' ) ) ) );

// A settings save forgets the main model's check while the memory of a busy main model stands. The backup is then
// looked up before the main model, of the first provider in the list, which offers neither model here. The main
// lookup finds the provider that offers both, and the backup is asked of that provider on the same call.
backup_setup();
set_providers( array( 'openai' => array( 'models' => array() ), 'google' => array( 'models' => array( 'gemini-flash-latest', 'gemini-flash-lite-latest' ) ) ) );
set_transient( WPCPM_AI_Call::MAIN_BUSY, true, 600 );
$error = new WP_Error( 'provider_busy', 'Busy', array( 'status' => 503 ) );
$seen  = array();
$reply = WPCPM_AI_Call::with_backup( static function ( $model ) use ( &$seen, $error ) {
	$seen[] = $model->id;
	return 'gemini-flash-latest' === $model->id ? $error : 'From the backup';
}, 30 );
ck( 'a busy spell with the check just forgotten: the backup is asked of the provider the main lookup found',
	array( is_array( $reply ) ? $reply['model'] : null, $seen, WPCPM_AI_Call::named_provider() ),
	array( 'gemini-flash-lite-latest', array( 'gemini-flash-latest', 'gemini-flash-lite-latest' ), 'google' ) );
delete_transient( WPCPM_AI_Call::MAIN_BUSY );

// Core gives exception_class even to refusals and local builder failures.
foreach ( array( 'prompt_upstream_server_error', 'prompt_client_error', 'prompt_network_error', 'prompt_builder_error', 'prompt_token_limit_reached', 'prompt_invalid_argument', 'other_core_error' ) as $code ) {
	foreach ( array( 0, 400, 401, 403, 404, 429, 500, 501, 502, 503, 504, 599 ) as $status ) {
		backup_setup();
		$error = new WP_Error( $code, 'No text content found in first candidate', array( 'status' => $status, 'exception_class' => 'CoreException' ) );
		$seen = array();
		$reply = WPCPM_AI_Call::with_backup( static function ( $model, $seconds ) use ( &$seen, $error ) {
			$seen[] = $model->id;
			return 1 === count( $seen ) ? $error : 'Recovered';
		}, 30 );
		$switch = 'prompt_network_error' === $code || ( 'prompt_client_error' === $code && 429 === $status ) || ( 'prompt_upstream_server_error' === $code && in_array( $status, array( 500, 502, 503, 504 ), true ) );
		ck( "F1 core $code status $status respects the retry allowlist and error identity",
			array( $switch ? ( is_array( $reply ) ? $reply['model'] ?? null : null ) : $reply === $error, $seen, (bool) get_transient( WPCPM_AI_Call::MAIN_BUSY ) ),
			array( $switch ? 'gemini-flash-lite-latest' : true, $switch ? array( 'gemini-flash-latest', 'gemini-flash-lite-latest' ) : array( 'gemini-flash-latest' ), $switch ) );
	}
}

foreach ( array( 'HTTP 503', '500', 'setTimeout failed', 'timed out', 'timeout', 'Network error', 'cURL error 28' ) as $message ) {
	foreach ( array( 'prompt_builder_error', 'prompt_upstream_server_error', 'prompt_client_error' ) as $code ) {
		backup_setup();
		$error = new WP_Error( $code, $message, array( 'exception_class' => 'Error' ) );
		$seen = array();
		$reply = WPCPM_AI_Call::with_backup( static function ( $model ) use ( &$seen, $error ) {
			$seen[] = $model->id;
			return 1 === count( $seen ) ? $error : 'Unexpected backup';
		}, 30 );
		ck( "F3 core $code ignores statusless message $message",
			array( $reply === $error, $seen, get_transient( WPCPM_AI_Call::MAIN_BUSY ) ), array( true, array( 'gemini-flash-latest' ), false ) );
	}
}

foreach ( array( '500', 'setTimeout failed' ) as $message ) {
	backup_setup();
	$error = new Error( $message );
	$seen = array();
	$caught = null;
	try {
		WPCPM_AI_Call::with_backup( static function ( $model ) use ( &$seen, $error ) {
			$seen[] = $model->id;
			if ( 1 === count( $seen ) ) {
				throw $error;
			}
			return 'Unexpected backup';
		}, 30 );
	} catch ( Throwable $caught_error ) {
		$caught = $caught_error;
	}
	ck( "F3 thrown PHP Error ignores message $message", array( $caught === $error, $seen, get_transient( WPCPM_AI_Call::MAIN_BUSY ) ), array( true, array( 'gemini-flash-latest' ), false ) );
}

// A thrown exception still uses message hints when it has no HTTP status.
foreach ( array( 'HTTP 503', 'timed out', 'timeout', 'Network error', 'cURL error 28' ) as $message ) {
	backup_setup();
	$seen = array();
	$reply = WPCPM_AI_Call::with_backup( static function ( $model ) use ( &$seen, $message ) {
		$seen[] = $model->id;
		if ( 1 === count( $seen ) ) {
			throw new RuntimeException( $message );
		}
		return 'Recovered';
	}, 30 );
	ck( "F3 thrown exception still switches on statusless message $message", array( $reply['model'] ?? null, $seen ), array( 'gemini-flash-lite-latest', array( 'gemini-flash-latest', 'gemini-flash-lite-latest' ) ) );
}

// A supplied status wins over busy digits or words in a provider's message.
backup_setup();
$error = new WP_Error( 'provider_error', 'HTTP 503 timeout', array( 'status' => 401 ) );
$seen = 0;
$reply = WPCPM_AI_Call::with_backup( static function () use ( &$seen, $error ) { ++$seen; return $error; }, 30 );
ck( 'F3 provider status takes precedence over message hints', array( $reply === $error, $seen, get_transient( WPCPM_AI_Call::MAIN_BUSY ) ), array( true, 1, false ) );

foreach ( array( 4, 5 ) as $seconds ) {
	backup_setup();
	$error = new WP_Error( 'provider_busy', 'Busy', array( 'status' => 503 ) );
	$seen = array();
	$reply = WPCPM_AI_Call::with_backup( static function ( $model, $budget ) use ( &$seen, $error ) {
		$seen[] = array( $model->id, $budget );
		return 1 === count( $seen ) ? $error : 'Unexpected backup';
	}, $seconds );
	ck( "F2 budget $seconds gives main the whole time and returns its error unchanged",
		array( $reply === $error, $seen ), array( true, array( array( 'gemini-flash-latest', $seconds ) ) ) );
}

// A budget under sixteen seconds is not split: main gets all of it. A main model that says it is busy at once has
// left the backup its eight seconds, so the backup answers (Need help? finds its search words in fifteen).
foreach ( array( 10, 15 ) as $seconds ) {
	backup_setup();
	$error = new WP_Error( 'provider_busy', 'Busy', array( 'status' => 503 ) );
	$seen = array();
	$reply = WPCPM_AI_Call::with_backup( static function ( $model, $budget ) use ( &$seen, $error ) {
		$seen[] = array( $model->id, $budget );
		return 1 === count( $seen ) ? $error : 'From the backup';
	}, $seconds );
	ck( "a budget of $seconds gives main the whole time, and a main model busy at once leaves the rest to the backup",
		array( is_array( $reply ) ? $reply : null, $seen[0] ?? null, $seen[1][0] ?? null, isset( $seen[1][1] ) && $seen[1][1] > $seconds - 1 && $seen[1][1] <= $seconds, count( $seen ), (bool) get_transient( WPCPM_AI_Call::MAIN_BUSY ) ),
		array( array( 'result' => 'From the backup', 'model' => 'gemini-flash-lite-latest' ), array( 'gemini-flash-latest', $seconds ), 'gemini-flash-lite-latest', true, 2, true ) );
}

backup_setup();
$error = new RuntimeException( 'timeout' );
$seen = array();
try {
	WPCPM_AI_Call::with_backup( static function ( $model, $seconds ) use ( &$seen, $error ) {
		$seen[] = array( $model->id, $seconds );
		throw $error;
	}, 5 );
	$caught = null;
} catch ( Throwable $caught_error ) {
	$caught = $caught_error;
}
ck( 'F2 short budget preserves the thrown main failure and full timeout', array( $caught === $error, $seen ), array( true, array( array( 'gemini-flash-latest', 5 ) ) ) );

backup_setup();
$error = new WP_Error( 'provider_busy', 'Busy', array( 'status' => 503 ) );
$seen = array();
$reply = WPCPM_AI_Call::with_backup( static function ( $model, $seconds ) use ( &$seen, $error ) {
	$seen[] = array( $model->id, $seconds );
	if ( 1 === count( $seen ) ) {
		usleep( 8100000 );
		return $error;
	}
	return 'Unexpected backup';
}, 16 );
ck( 'F2 fewer than eight seconds remaining returns the main failure without backup', array( $reply === $error, $seen ), array( true, array( array( 'gemini-flash-latest', 8 ) ) ) );

backup_setup();
set_transient( WPCPM_AI_Call::MAIN_BUSY, true, 600 );
$seen = array();
$reply = WPCPM_AI_Call::with_backup( static function ( $model, $seconds ) use ( &$seen ) {
	$seen[] = array( $model->id, $seconds );
	return 'Direct';
}, 5 );
ck( 'F2 busy memory uses backup directly even with a short whole budget', array( $reply['model'] ?? null, $seen ), array( 'gemini-flash-lite-latest', array( array( 'gemini-flash-lite-latest', 5 ) ) ) );

foreach ( array( 429, 500, 502, 503, 504 ) as $status ) {
	foreach ( array( 'data', 'message', 'exception' ) as $where ) {
		backup_setup();
		$error = 'exception' === $where
			? new WordPress\AiClient\Providers\Http\Exception\ServerException( 'Provider is busy', $status )
			: new WP_Error( 'prompt_failed', 'message' === $where ? "HTTP $status: high demand" : 'high demand', 'data' === $where ? array( 'status' => $status ) : null );
		$GLOBALS['ai_script'] = array( $error, model_reply( array( new MessagePart( 'Backup answer' ) ) ) );
		$turn = WPCPM_AI_Call::converse( 'Same system', array( $ask ), array( $decl ), 30 );
		$req  = backup_requests();
		ck( "backup switches on $status in $where with the same conversation",
			array( is_array( $turn ) ? array( $turn['text'], $turn['model'] ?? null ) : null,
				array_column( $req, 0 ), $req[0][1] ?? null,
				isset( $req[1] ) && $req[1][1] > 29 && $req[1][1] <= 30,
				isset( $GLOBALS['ai_prompts'][1] ) && $GLOBALS['ai_prompts'][0]->args( 'prompt' ) === $GLOBALS['ai_prompts'][1]->args( 'prompt' ) && $GLOBALS['ai_prompts'][0]->args( 'using_system_instruction' ) === $GLOBALS['ai_prompts'][1]->args( 'using_system_instruction' ) && $GLOBALS['ai_prompts'][0]->args( 'using_function_declarations' ) === $GLOBALS['ai_prompts'][1]->args( 'using_function_declarations' ) ),
			array( array( 'Backup answer', 'gemini-flash-lite-latest' ), array( 'gemini-flash-latest', 'gemini-flash-lite-latest' ), 15.0, true, true ) );
	}
}

foreach ( array( 'timed out', 'timeout', 'Network error', 'cURL error 28' ) as $message ) {
	backup_setup();
	$GLOBALS['ai_script'] = array( new WP_Error( 'prompt_network_error', $message ), model_reply( array( new MessagePart( 'Recovered' ) ) ) );
	$turn = WPCPM_AI_Call::converse( 'S', array( $ask ), array() );
	ck( "backup switches on statusless $message", is_array( $turn ) ? $turn['model'] ?? null : null, 'gemini-flash-lite-latest' );
}

foreach ( array( 400, 401, 403, 404 ) as $status ) {
	foreach ( array( 'data', 'message' ) as $where ) {
		backup_setup();
		$GLOBALS['ai_script'] = array( new WP_Error( 'prompt_failed', "HTTP $status: Network error timeout", 'data' === $where ? array( 'status' => $status ) : null ) );
		$bad = WPCPM_AI_Call::converse( 'S', array( $ask ), array() );
		ck( "backup does not switch on $status in $where even with timeout words",
			array( is_wp_error( $bad ), backup_requests(), get_transient( 'wpcpm_ai_main_busy' ) ),
			array( true, array( array( 'gemini-flash-latest', 15.0 ) ), false ) );
	}
}
foreach ( array( 'refusal' => new WP_Error( 'prompt_prevented', 'Refused: timeout', array( 'status' => 503 ) ), 'empty refusal' => model_reply( array() ), 'unrelated error' => new WP_Error( 'failed', 'broken' ) ) as $why => $error ) {
	backup_setup();
	$GLOBALS['ai_script'] = array( $error );
	$bad = WPCPM_AI_Call::converse( 'S', array( $ask ), array() );
	ck( "backup does not switch on $why", array( is_wp_error( $bad ), backup_requests(), get_transient( 'wpcpm_ai_main_busy' ) ), array( true, array( array( 'gemini-flash-latest', 15.0 ) ), false ) );
}

backup_setup();
$GLOBALS['ai_script'] = array( new WP_Error( 'failed', 'HTTP 503' ), model_reply( array( new MessagePart( 'Recovered' ) ) ) );
WPCPM_AI_Call::converse( 'S', array( $ask ), array() );
ck( 'busy memory lasts ten minutes', array( (bool) get_transient( 'wpcpm_ai_main_busy' ), $GLOBALS['ttl']['wpcpm_ai_main_busy'] ?? null ), array( true, 600 ) );
$GLOBALS['ai_prompts'] = array();
$GLOBALS['ai_lookups'] = array();
$GLOBALS['ai_script'] = array( model_reply( array( new MessagePart( 'Direct' ) ) ) );
$turn = WPCPM_AI_Call::converse( 'S', array( $ask ), array(), 27 );
ck( 'busy memory bypasses the main model with the whole timeout', array( is_array( $turn ) ? $turn['model'] ?? null : null, backup_requests(), array_filter( $GLOBALS['ai_lookups'], static function ( $lookup ) { return in_array( 'gemini-flash-latest', $lookup, true ); } ) ), array( 'gemini-flash-lite-latest', array( array( 'gemini-flash-lite-latest', 27.0 ) ), array() ) );
delete_transient( 'wpcpm_ai_main_busy' );
$GLOBALS['ai_prompts'] = array();
$GLOBALS['ai_script'] = array( model_reply( array( new MessagePart( 'Main again' ) ) ) );
$turn = WPCPM_AI_Call::converse( 'S', array( $ask ), array() );
ck( 'after busy memory expires main is tried again', array( is_array( $turn ) ? $turn['model'] ?? null : null, backup_requests() ), array( 'gemini-flash-latest', array( array( 'gemini-flash-latest', 15.0 ) ) ) );

foreach ( array( 10, 16, 17, 30 ) as $seconds ) {
	backup_setup();
	$GLOBALS['ai_script'] = array( new WP_Error( 'failed', 'timeout' ), model_reply( array( new MessagePart( 'Ok' ) ) ) );
	$turn = WPCPM_AI_Call::converse( 'S', array( $ask ), array(), $seconds );
	$req = backup_requests();
	ck( "timeout $seconds splits only a budget of at least sixteen seconds, and the backup gets the time that is left",
		array( is_array( $turn ) ? $turn['model'] ?? null : null, $req[0][1] ?? null, isset( $req[1] ) && $req[1][1] >= 8 && $req[1][1] > $seconds - 1 && $req[1][1] <= $seconds, count( $req ) ),
		array( 'gemini-flash-lite-latest', $seconds >= 16 ? (float) max( 8, intdiv( $seconds, 2 ) ) : (float) $seconds, true, 2 ) );
}


backup_setup();
$GLOBALS['ai_script'] = array( new class {
	public function toMessage() {
		usleep( 100000 );
		throw new RuntimeException( 'timeout' );
	}
}, model_reply( array( new MessagePart( 'Time left' ) ) ) );
$turn = WPCPM_AI_Call::converse( 'S', array( $ask ), array(), 30 );
$req = backup_requests();
ck( 'backup timeout subtracts elapsed main time', array( is_array( $turn ) ? $turn['model'] ?? null : null, isset( $req[1] ) && $req[1][1] > 28 && $req[1][1] < 29.95 ), array( 'gemini-flash-lite-latest', true ) );
backup_setup();
$GLOBALS['ai_script'] = array( new WP_Error( 'failed', 'timeout' ), model_reply( array( new MessagePart( 'Minimum' ) ) ) );
$turn = WPCPM_AI_Call::converse( 'S', array( $ask ), array(), 4 );
ck( 'a four-second budget stays one full-time main request', array( is_wp_error( $turn ), backup_requests() ), array( true, array( array( 'gemini-flash-latest', 4.0 ) ) ) );

foreach ( array( '', 'gemini-flash-latest', 'not-offered' ) as $backup ) {
	backup_setup( $backup );
	set_transient( 'wpcpm_ai_main_busy', true, 600 );
	$GLOBALS['ai_script'] = array( model_reply( array( new MessagePart( 'Main' ) ) ) );
	$turn = WPCPM_AI_Call::converse( 'S', array( $ask ), array(), 23 );
	$kept = get_transient( WPCPM_AI_Call::MODEL_CHECK );
	ck( "no usable backup ($backup) preserves one full-time main call and its check",
		array( is_array( $turn ) ? $turn['model'] ?? null : null, backup_requests(), $kept['model'] ?? null, $GLOBALS['ttl'][ WPCPM_AI_Call::MODEL_CHECK ] ?? null ),
		array( 'gemini-flash-latest', array( array( 'gemini-flash-latest', 23.0 ) ), 'gemini-flash-latest', 12 * HOUR_IN_SECONDS ) );
	delete_transient( 'wpcpm_ai_main_busy' );
	$GLOBALS['ai_prompts'] = array();
	$GLOBALS['ai_script'] = array( new WP_Error( 'failed', 'HTTP 503' ) );
	$bad = WPCPM_AI_Call::converse( 'S', array( $ask ), array(), 23 );
	ck( "no usable backup ($backup) preserves failures without busy memory",
		array( method_exists( 'WPCPM_AI_Call', 'backup_model' ), is_wp_error( $bad ) ? array( $bad->get_error_code(), $bad->get_error_message(), $bad->get_error_data() ) : null, backup_requests(), get_transient( 'wpcpm_ai_main_busy' ) ),
		array( true, array( 'wpcpm_ai_call', 'HTTP 503', null ), array( array( 'gemini-flash-latest', 23.0 ) ), false ) );
}
backup_setup();
$GLOBALS['ai_script'] = array( new WP_Error( 'failed', 'HTTP 503' ), new WP_Error( 'failed', 'Backup failed', array( 'status' => 500 ) ) );
$bad = WPCPM_AI_Call::converse( 'S', array( $ask ), array() );
ck( 'both models failing returns the backup error with no third call', array( is_wp_error( $bad ) ? $bad->get_error_message() : null, count( $GLOBALS['ai_prompts'] ), (bool) get_transient( 'wpcpm_ai_main_busy' ) ), array( 'Backup failed', 2, true ) );
backup_setup();
$GLOBALS['ai_providers']['google']['models'] = array( 'gemini-flash-lite-latest' );
$GLOBALS['ai_script'] = array( model_reply( array( new MessagePart( 'Should not be asked' ) ) ) );
$bad = WPCPM_AI_Call::converse( 'S', array( $ask ), array() );
ck( 'main not offered never switches', array( method_exists( 'WPCPM_AI_Call', 'backup_model' ), is_wp_error( $bad ) ? $bad->get_error_code() : null, $GLOBALS['ai_prompts'] ), array( true, 'wpcpm_handbook_model', array() ) );
backup_setup();

echo "\n=== How long the model thinks before it answers ===\n";

$minimal = array( 'generationConfig.thinkingConfig' => array( 'thinkingLevel' => 'minimal' ) );

/** Helium as the model, with the light one as its backup, both Google's; nothing remembered. */
function helium_setup( $provider = 'google' ) {
	backup_setup();
	$GLOBALS['opts']['settings']['handbook_model'] = 'gemini-helium';
	set_providers( array( $provider => array( 'models' => array( 'gemini-helium', 'gemini-flash-lite-latest', 'gemini-flash-latest' ) ) ) );
	delete_transient( 'wpcpm_ai_level_refused' );
	delete_transient( WPCPM_AI_Call::MAIN_BUSY );
}

/** What each model asked was handed, over the calls of `with_backup()`, each answered by the script in turn. */
function asked_with( array $script, &$reply = null ) {
	$seen  = array();
	$reply = WPCPM_AI_Call::with_backup( static function ( $model ) use ( &$seen, &$script ) {
		$seen[] = array( $model->id, $model->options );
		return array_shift( $script );
	}, 30 );
	return $seen;
}

helium_setup();
ck( 'Helium is asked to think as little as it can: it answers in a third of the time, and as well',
	array( asked_with( array( 'Answer' ), $reply ), $reply['result'] ), array( array( array( 'gemini-helium', $minimal ) ), 'Answer' ) );

helium_setup( 'openai' );
ck( 'a model of that name at another provider is handed nothing: the option is Google\'s', asked_with( array( 'Answer' ) ), array( array( 'gemini-helium', array() ) ) );

foreach ( array( 'gemini-flash-latest', 'gemini-flash-lite-latest', 'gemini-heliumx' ) as $other ) {
	helium_setup();
	$GLOBALS['ai_providers']['google']['models'][]          = $other;
	$GLOBALS['opts']['settings']['handbook_model']        = $other;
	$GLOBALS['opts']['settings']['handbook_backup_model'] = '';
	ck( "$other thinks as Google sets it", asked_with( array( 'Answer' ) ), array( array( $other, array() ) ) );
}

helium_setup();
$busy = new WP_Error( 'prompt_upstream_server_error', 'Busy', array( 'status' => 503, 'exception_class' => 'ServerException' ) );
ck( 'a busy Helium still gives way to the backup, which is handed no option',
	array( asked_with( array( $busy, 'From the backup' ), $reply ), $reply['model'] ),
	array( array( array( 'gemini-helium', $minimal ), array( 'gemini-flash-lite-latest', array() ) ), 'gemini-flash-lite-latest' ) );

helium_setup();
$refused = new WP_Error( 'prompt_client_error', 'Thinking level is not supported for this model.', array( 'status' => 400, 'exception_class' => 'ClientException' ) );
$first   = asked_with( array( $refused, 'Answer' ), $reply );
ck( 'a request Google refuses goes out once more without the option, so a level it withdraws takes no answer away',
	array( $first, is_array( $reply ) ? array( $reply['result'], $reply['model'] ) : null ),
	array( array( array( 'gemini-helium', $minimal ), array( 'gemini-helium', array() ) ), array( 'Answer', 'gemini-helium' ) ) );
ck( 'and the next questions leave it out at once, for twelve hours',
	array( asked_with( array( 'Answer' ) ), $GLOBALS['ttl']['wpcpm_ai_level_refused'] ?? null ), array( array( array( 'gemini-helium', array() ) ), 12 * HOUR_IN_SECONDS ) );

ck( 'and a request that carried no option is not asked again, whatever the refusal says', array( asked_with( array( $refused, 'Unexpected' ), $reply ), $reply === $refused ), array( array( array( 'gemini-helium', array() ) ), true ) );

helium_setup( 'openai' );
$GLOBALS['ai_providers']['google'] = array( 'models' => array( 'gemini-helium' ) );
$GLOBALS['ai_lookups']             = array();
$asked                             = asked_with( array( $refused, 'Unexpected' ), $reply );
ck( 'nor is one another provider refused: a person\'s words go to the provider the notices name, and to no other',
	array( $asked, $reply === $refused, in_array( array( 'getProviderModel', 'google', 'gemini-helium' ), $GLOBALS['ai_lookups'], true ) ),
	array( array( array( 'gemini-helium', array() ) ), true, false ) );

helium_setup();
asked_with( array( $refused, 'Answer' ) );
ck( 'a save of the settings forgets it, as it forgets the lookup',
	array( set_transient( 'wpcpm_ai_level_refused', true, 60 ), WPCPM_AI_Call::forget_check(), get_transient( 'wpcpm_ai_level_refused' ) ), array( true, null, false ) );

helium_setup();
$fault = new WP_Error( 'prompt_client_error', 'Contents are not valid', array( 'status' => 400, 'exception_class' => 'ClientException' ) );
$both  = asked_with( array( $refused, $fault ), $reply );
ck( 'a request refused without it too is the request\'s own fault: that failure is returned, and the option is kept',
	array( count( $both ), $reply === $fault, get_transient( 'wpcpm_ai_level_refused' ) ), array( 2, true, false ) );

helium_setup();
$key = new WP_Error( 'prompt_client_error', 'API key not valid', array( 'status' => 403, 'exception_class' => 'ClientException' ) );
ck( 'any other refusal is not asked again', array( asked_with( array( $key, 'Unexpected' ), $reply ), $reply === $key ), array( array( array( 'gemini-helium', $minimal ) ), true ) );

helium_setup();
ck( 'nor is a 400 that says nothing of thinking, such as a key Google does not know: once, and the option is kept',
	array( asked_with( array( $fault, 'Unexpected' ), $reply ), $reply === $fault, get_transient( 'wpcpm_ai_level_refused' ) ), array( array( array( 'gemini-helium', $minimal ) ), true, false ) );

helium_setup();
$GLOBALS['opts']['settings']['handbook_model']        = 'gemini-flash-latest';
$GLOBALS['opts']['settings']['handbook_backup_model'] = 'gemini-helium';
ck( 'Helium as the backup is asked the same way, and once more when its level is refused',
	array( asked_with( array( $busy, $refused, 'Answer' ), $reply ), is_array( $reply ) ? $reply['model'] : null ),
	array( array( array( 'gemini-flash-latest', array() ), array( 'gemini-helium', $minimal ), array( 'gemini-helium', array() ) ), 'gemini-helium' ) );

helium_setup();
$seen  = array();
$reply = WPCPM_AI_Call::with_backup( static function ( $model ) use ( &$seen, $refused ) {
	$seen[] = $model->options;
	// Another question finds the level refused while this one is on its way.
	set_transient( 'wpcpm_ai_level_refused', true, 60 );
	return 1 === count( $seen ) ? $refused : 'Answer';
}, 30 );
ck( 'two questions refused at the same moment are both asked again', array( count( $seen ), is_array( $reply ) ? $reply['result'] : null ), array( 2, 'Answer' ) );
backup_setup();

echo "\n=== The filter ===\n";

$GLOBALS['tapped']['wpcpm_ai_converse_reply'][] = static function ( $reply, $system = '', $history = array(), $declarations = array() ) {
	$GLOBALS['filter_seen'] = array( $system, $history, $declarations );
	return array( 'text' => 'Stood in.', 'calls' => array(), 'message' => null );
};
$GLOBALS['ai_prompts'] = array();
$turn = WPCPM_AI_Call::converse( 'Sys', array( $ask ), array( $decl ) );
ck( 'the filter answers in place, handed the system, the history and the declarations',
    array( $turn['text'], $GLOBALS['filter_seen'] ), array( 'Stood in.', array( 'Sys', array( $ask ), array( $decl ) ) ) );
ck( 'before any model is looked up: no provider, no prompt', array( $GLOBALS['ai_prompts'], $GLOBALS['ai_lookups'] ), array( array(), array() ) );

$GLOBALS['tapped']['wpcpm_ai_converse_reply'] = array( static function () { return new WP_Error( 'x_filtered', 'Filtered.' ); } );
$turn = WPCPM_AI_Call::converse( 'Sys', array( $ask ), array() );
ck( 'a WP_Error from the filter answers too', is_wp_error( $turn ) ? $turn->get_error_code() : null, 'x_filtered' );

echo "\n" . ( 0 === $fail ? 'ALL PASS' : $fail . ' FAILED' ) . "\n";
exit( 0 === $fail ? 0 : 1 );
