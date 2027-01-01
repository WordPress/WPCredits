<?php
/**
 * The page people ask the handbook questions on.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A private question box over the index of this site's guides, its FAQ and the WordPress Credits
 * handbook (`WPCPM_Guide_Index`), which `WPCPM_Handbook_Answer` answers from.
 *
 * **The question travels as a query argument, not a form post.** Asking a question changes
 * nothing on the site, so it is a GET, with no redirect and no one-shot message. It does spend
 * one of the reader's questions and a call to the AI provider, so a question is asked only when
 * its address carries this page's nonce (`asked_here()`): the box's own Ask and the links the
 * plugin builds carry it. A link from anywhere else fills the box and asks nothing until the
 * reader presses Ask. The answer is kept for ten minutes (`WPCPM_Handbook_Answer::ask_kept()`),
 * so a reload shows it again without a second call.
 *
 * **Logged in only, and narrower than that by default.** The page is gated by capability
 * before anything is rendered, and the shortcode refuses to draw for a visitor even if
 * somebody drops it on a public page by accident - a private handbook assistant that leaks
 * because the page was set to public would be the whole feature failing at once.
 */
class WPCPM_Handbook_Assistant {

	const SHORTCODE = 'wpcpm_handbook_assistant';
	const BLOCK     = 'wpcpm/handbook-assistant';
	const OPT_PAGE  = 'wpcpm_handbook_page_id';
	const STYLE     = 'wpcpm-handbook';
	const SCRIPT    = 'wpcpm-handbook';

	/** Query argument carrying the question. */
	const ARG = 'wpcpm_ask';

	/**
	 * Query argument carrying the nonce of a question asked from this site's own box or links, and the
	 * nonce's action (`asked_here()`).
	 */
	const ARG_NONCE = 'wpcpm_ask_nonce';
	const NONCE_ASK = 'wpcpm_ask';

	/**
	 * Query argument carrying whose dashboard the question was asked from, so the answer is looked for first
	 * in that dashboard's guide.
	 */
	const ARG_FOR = 'wpcpm_ask_for';

	/** The page's form to send a question to a mentor: the `admin-post.php` action and nonce action, and the channel of the sentence shown after it. */
	const ACTION_SEND = 'wpcpm_send_question';
	const FLASH_SEND  = 'handbook_send';

	/** The audiences a question can be asked from, one per dashboard. */
	const AUDIENCES = array( 'student', 'mentor', 'institution', 'sponsor', 'administrator' );

	/** Longest question accepted. */
	const MAX_LENGTH = 400;

	/**
	 * Where this site publishes the Institution guide: the page at this path, which the release creates
	 * at launch (Institutions release 2). `guides()` links it from the Institution Dashboard while it is
	 * published, and the handbook's institutions page until then.
	 */
	const INSTITUTION_GUIDE_PATH = 'institution-guide';

	/**
	 * Where this site publishes the Sponsor guide: the page at this path, which each release republishes
	 * from the plugin's built guide (1.123.44). `guides()` links it from the Sponsor Dashboard while it
	 * is published, and the handbook's sponsor guide until then, as it does for the Institution guide.
	 */
	const SPONSOR_GUIDE_PATH = 'sponsor-guide';

	/**
	 * Where this site publishes the Mentor guide: the page at this path, which each release republishes
	 * from the plugin's built guide. `guides()` links it from the Mentor Report Card while it is
	 * published, and the handbook's Mentor guide until then, as it does for the Institution guide.
	 */
	const MENTOR_GUIDE_PATH = 'mentor-guide';

	/**
	 * Where this site publishes the Student guide: the page at this path, which each release republishes
	 * from the plugin's built guide. `guides()` links it from the Student Report Card while it is
	 * published, and the handbook's Student guide until then, as it does for the Mentor guide.
	 */
	const STUDENT_GUIDE_PATH = 'student-guide';

	/**
	 * The program's channel in the WordPress community's Slack, and the mentors' own. Each address is written here
	 * and nowhere else (bin/test-slack-addresses.php counts them): `guides()` says which one a reader gets.
	 */
	const SLACK_PROGRAM = 'https://wordpress.slack.com/archives/C0959D2M3T8';
	const SLACK_MENTORS = 'https://wordpress.slack.com/archives/C09KYQLS7F1';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
		// Logged in only: there is no `nopriv` twin, so a visitor never reaches it.
		add_action( 'admin_post_' . self::ACTION_SEND, array( __CLASS__, 'handle_send' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		// The panel is printed once per page, at the end, for anybody who may use it. The
		// launcher that opens it is somewhere else entirely - in the theme's header - and
		// the two only know about each other through a data attribute.
		add_action( 'wp_footer', array( __CLASS__, 'render_panel' ) );
	}

	/**
	 * Whether this page should carry the panel and its launcher.
	 *
	 * Public because the theme asks it: the header renders no launcher when there would be
	 * nothing to open, and the theme must not have to reimplement the access rules to know.
	 *
	 * @return bool
	 */
	public static function is_available() {
		return ! is_admin() && self::user_can_ask();
	}

	/**
	 * Register the script and stylesheet, and load them where the assistant can be used.
	 */
	public static function enqueue() {
		if ( ! self::is_available() ) {
			return;
		}

		wp_enqueue_style( self::STYLE );

		wp_enqueue_script(
			self::SCRIPT,
			WPCPM_PLUGIN_URL . 'assets/js/handbook.js',
			WPCPM_Waiting::register(),
			WPCPM_VERSION,
			true
		);

		wp_localize_script(
			self::SCRIPT,
			'wpcpmHandbook',
			array(
				'endpoint'        => esc_url_raw( rest_url( 'wpcpm/v1/handbook/ask' ) ),
				// Where Send to my mentor posts, with the same nonce, and the longest line a student may add.
				'sendEndpoint'    => esc_url_raw( rest_url( 'wpcpm/v1/handbook/send' ) ),
				'noteMax'         => (int) WPCPM_Student_Questions::NOTE_MAX,
				'nonce'           => wp_create_nonce( 'wp_rest' ),
				// Three questions per role, for the panel's empty state.
				'examples'        => self::all_examples(),
				// The signed-in account's own audience, for a button that names no card (the header's).
				'defaultAudience' => self::own_audience( '' ),
				'strings'         => array(
					'send'         => __( 'Send to my mentor', 'wpcredits-program-manager' ),
					'stillChannel' => self::still_channel_line(),
					'still'        => __( 'Still stuck? Send this question to your mentor.', 'wpcredits-program-manager' ),
					'previewTitle' => __( 'Send this to your mentor', 'wpcredits-program-manager' ),
					'noteLabel'    => __( 'Anything your mentor should know?', 'wpcredits-program-manager' ),
					'submit'       => __( 'Send', 'wpcredits-program-manager' ),
					'cancel'       => __( 'Cancel', 'wpcredits-program-manager' ),
					'sending'      => __( 'Sending', 'wpcredits-program-manager' ),
					'refused'      => self::send_sentence( 'refused' ),
					'thinking'     => __( 'Searching the guides…', 'wpcredits-program-manager' ),
					'waiting'      => WPCPM_Waiting::strings(),
					'slow'         => __( 'That took too long and was given up on. Trying again, or asking something narrower, usually works.', 'wpcredits-program-manager' ),
					'failed'       => __( 'That did not work. Try again in a moment.', 'wpcredits-program-manager' ),
					'sources'      => __( 'Sources', 'wpcredits-program-manager' ),
					'unsourced'    => __( 'This answer does not point to a passage of the guides, so it could not be checked against them. Treat it as unconfirmed.', 'wpcredits-program-manager' ),
					'empty'        => __( 'Type a question first.', 'wpcredits-program-manager' ),
				),
			)
		);
	}

	/**
	 * Answer a question over REST.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response
	 */
	public static function rest_ask( $request ) {
		$question = trim( mb_substr( (string) $request->get_param( 'question' ), 0, self::MAX_LENGTH ) );

		if ( '' === $question ) {
			return new WP_REST_Response(
				array(
					'text'    => __( 'Type a question first.', 'wpcredits-program-manager' ),
					'sources' => array(),
				),
				200
			);
		}

		// Whose dashboard the question was asked from: one of the five or nothing. The engine reads only
		// the guide of an audience the asker may read.
		$audience = self::audience_of( $request->get_param( 'audience' ) );
		$answer   = WPCPM_Handbook_Answer::ask( $question, 0, $audience );
		$own      = self::own_audience( $audience );
		$may_send = 'student' === $own && ! is_wp_error( WPCPM_Student_Questions::mentor_of( get_current_user_id() ) );
		// A student whose mentor cannot be reached is pointed to the channel instead (the design's section 4).
		$channel_only = 'student' === $own && self::lacks_mentor();

		return new WP_REST_Response(
			array(
				// Rendered here rather than in the browser: the same Markdown pass, `wpautop`
				// then `wp_kses_post` the page uses, so the panel cannot be the one place
				// where a provider's output reaches the DOM unfiltered.
				'html'         => wp_kses_post( wpautop( WPCPM_Handbook_Answer::to_html( $answer['text'] ) ) ),
				// The provider's own words are for whoever can fix the provider; everybody else is told the
				// sentence in `html` and nothing more.
				'notice'       => self::may_see_notice() ? $answer['notice'] : '',
				'generated'    => (bool) $answer['generated'],
				// The reader is told when an answer cites no passage it was given: a model told
				// to cite that cited nothing is the one most likely to have written something
				// the guides do not say, so the answer is shown marked as unconfirmed.
				'unsourced'    => ! empty( $answer['unsourced'] ),
				'sources'      => $answer['sources'],
				// What the reply is, for the control that sends a question to a mentor: whether a passage
				// answered it, whether nothing did, where else to ask, and whether this student may send.
				'found'        => (bool) $answer['found'],
				'nothing'      => (bool) $answer['nothing'],
				'channel'      => self::channel( $own ),
				'may_send'     => $may_send,
				'channel_only' => $channel_only,
			),
			200
		);
	}

	/**
	 * The audience a box stands for: the card it was opened from, or, when it names none, the signed-in
	 * account's own, as `WPCPM_Guide_Sources::home_for()` decides (the way the answers already read it). An
	 * account that reads no guide gets '' back.
	 *
	 * @param string $audience One of the five, or ''.
	 * @return string
	 */
	public static function own_audience( $audience ) {
		return '' === $audience ? WPCPM_Guide_Sources::home_for( wp_get_current_user(), '' ) : (string) $audience;
	}

	/**
	 * Whether the signed-in account may send a question to its mentor: asks Need help?, and
	 * `WPCPM_Student_Questions::mentor_of()` finds a mentor for it. The one rule the control, the route
	 * and the page's handler share.
	 *
	 * @return bool
	 */
	public static function may_send() {
		return self::user_can_ask() && ! is_wp_error( WPCPM_Student_Questions::mentor_of( get_current_user_id() ) );
	}

	/**
	 * The line that replaces the small link for a student without a mentor.
	 *
	 * @return string
	 */
	public static function still_channel_line() {
		return __( 'Still stuck? Ask in the WordPress Credits Slack channel.', 'wpcredits-program-manager' );
	}

	/**
	 * Whether the signed-in account is a student whom Send to my mentor cannot serve because no mentor can be
	 * reached: the switch is on, the account holds the student role, and `mentor_of()` refuses with no record,
	 * no mentor, a mentor whose list lost the student, or a past student. Everybody else, and the switch off,
	 * is false. Such a student is pointed to the Slack channel in place of the control.
	 *
	 * @return bool
	 */
	public static function lacks_mentor() {
		if ( ! WPCPM_Student_Questions::switched_on() ) {
			return false;
		}

		$user = wp_get_current_user();

		if ( ! $user instanceof WP_User || ! WPCPM_Roles::user_has_role( $user, WPCPM_Roles::ROLE_STUDENT ) ) {
			return false;
		}

		$who = WPCPM_Student_Questions::mentor_of( get_current_user_id() );

		return is_wp_error( $who ) && in_array(
			$who->get_error_code(),
			array(
				WPCPM_Student_Questions::ERROR_NO_RECORD,
				WPCPM_Student_Questions::ERROR_NO_MENTOR,
				WPCPM_Student_Questions::ERROR_MENTOR_GONE,
				WPCPM_Student_Questions::ERROR_PAST,
			),
			true
		);
	}

	/**
	 * Who may call the send route.
	 *
	 * A wrapper for the same reason `rest_permission()` is one: REST hands the callback the request.
	 *
	 * @return bool
	 */
	public static function rest_send_permission() {
		return self::may_send();
	}

	/**
	 * The sentence a send ends in.
	 *
	 * @param string $state   `sent`, `limit`, `duplicate` or `refused`.
	 * @param bool   $emailed Whether the mentor's email went out; a saved question whose email did not says
	 *                        where the mentor will see it instead.
	 * @return string
	 */
	public static function send_sentence( $state, $emailed = true ) {
		switch ( $state ) {
			case 'sent':
				if ( ! $emailed ) {
					return __( 'Sent. Your mentor will see it on their Mentor Report Card.', 'wpcredits-program-manager' );
				}

				return __( 'Sent. Your mentor gets an email and can reply to you directly.', 'wpcredits-program-manager' );
			case 'limit':
				return __( 'You have sent your mentor three questions today. Ask in the WordPress Credits Slack channel, or try again tomorrow.', 'wpcredits-program-manager' );
			case 'duplicate':
				return __( 'You sent your mentor this question in the last day. They will reply by email.', 'wpcredits-program-manager' );
		}

		return __( 'This question cannot be sent to a mentor from here.', 'wpcredits-program-manager' );
	}

	/**
	 * What `WPCPM_Student_Questions::send()` gave back, as the route replies and the page flashes it.
	 *
	 * @param array|WP_Error $result `send()`'s answer.
	 * @return array `state` (`sent`, `limit`, `duplicate` or `refused`), `message` and `status`, the HTTP
	 *               status: 403 for a refusal of who may send, 400 for a question too short.
	 */
	private static function send_outcome( $result ) {
		if ( is_wp_error( $result ) ) {
			return array(
				'state'   => 'refused',
				'message' => self::send_sentence( 'refused' ),
				'status'  => WPCPM_Student_Questions::ERROR_SHORT === $result->get_error_code() ? 400 : 403,
			);
		}

		$state = isset( $result['state'] ) && in_array( $result['state'], array( 'limit', 'duplicate' ), true ) ? (string) $result['state'] : 'sent';

		return array(
			'state'   => $state,
			'message' => self::send_sentence( $state, ! empty( $result['emailed'] ) ),
			'status'  => 200,
		);
	}

	/**
	 * Send the question a student asked to their mentor, from the Need help? box.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response `state` and `message`.
	 */
	public static function rest_send( $request ) {
		$links = $request->get_param( 'links' );
		$out   = self::send_outcome(
			WPCPM_Student_Questions::send(
				get_current_user_id(),
				(string) $request->get_param( 'question' ),
				(string) $request->get_param( 'note' ),
				is_array( $links ) ? $links : array()
			)
		);

		return new WP_REST_Response(
			array(
				'state'   => $out['state'],
				'message' => $out['message'],
			),
			$out['status']
		);
	}

	/**
	 * The page's form: send the question to the mentor, then back to the page with the sentence.
	 *
	 * The account first, then the nonce: an account that may not send is refused on a 403 whatever it posts,
	 * and a page whose nonce has expired is refused with the core message and sends nothing. The way back is
	 * the page the form was posted from, kept only on this site, and the question rides in the address so the
	 * answer and the sentence show together.
	 */
	public static function handle_send() {
		if ( ! self::may_send() ) {
			wp_die( esc_html( self::send_sentence( 'refused' ) ), 403 );
		}

		check_admin_referer( self::ACTION_SEND );

		$question = WPCPM_Request::posted_lines( 'question' );
		$out      = self::send_outcome(
			WPCPM_Student_Questions::send(
				get_current_user_id(),
				$question,
				WPCPM_Request::posted_lines( 'note' ),
				WPCPM_Request::posted_list( 'links', '/^\S{1,2000}$/' )
			)
		);

		WPCPM_Flash::set(
			self::FLASH_SEND,
			array(
				'state'   => $out['state'],
				'message' => $out['message'],
			)
		);

		$page = self::page_url();
		$back = wp_validate_redirect( WPCPM_Request::back( $page ), '' !== $page ? $page : home_url( '/' ) );

		// Back with a fresh nonce: the answer above the sentence is the one kept for this question, so
		// showing it again makes no call.
		wp_safe_redirect( self::question_url( trim( mb_substr( $question, 0, self::MAX_LENGTH ) ), remove_query_arg( self::ARG_NONCE, remove_query_arg( self::ARG, $back ) ) ) );
		exit;
	}

	/**
	 * An address that asks a question on the page: the question and this page's nonce added to it.
	 *
	 * @param string $question The question.
	 * @param string $url      The page's address.
	 * @return string
	 */
	public static function question_url( $question, $url ) {
		return add_query_arg( self::ARG_NONCE, wp_create_nonce( self::NONCE_ASK ), add_query_arg( self::ARG, rawurlencode( (string) $question ), $url ) );
	}

	/**
	 * The hidden field that marks a question as asked from this site's own box.
	 *
	 * @return string
	 */
	public static function nonce_field() {
		return sprintf(
			'<input type="hidden" name="%1$s" value="%2$s" />',
			esc_attr( self::ARG_NONCE ),
			esc_attr( wp_create_nonce( self::NONCE_ASK ) )
		);
	}

	/**
	 * Whether this request's question was asked from this site's own box or one of its links: its
	 * address carries a valid nonce for the signed-in account. Without one, the box is filled and
	 * nothing is asked, so a link made anywhere else cannot spend the reader's questions.
	 *
	 * @return bool
	 */
	public static function asked_here() {
		return (bool) wp_verify_nonce( WPCPM_Request::key( self::ARG_NONCE ), self::NONCE_ASK );
	}

	/**
	 * What a box filled by a link says, until the reader presses Ask.
	 *
	 * @return string
	 */
	public static function press_ask_text() {
		return __( 'Press Ask to get an answer to this question.', 'wpcredits-program-manager' );
	}

	/**
	 * Where else to ask: the Slack channel of a dashboard's audience, and the words that link it.
	 *
	 * @param string $audience One of the five, or '' for the student's.
	 * @return array `url` and `label`.
	 */
	public static function channel( $audience ) {
		$guides = self::guides();
		$guide  = isset( $guides[ $audience ] ) ? $guides[ $audience ] : ( isset( $guides['student'] ) ? $guides['student'] : array() );

		return array(
			'url'   => isset( $guide['slack'] ) ? esc_url_raw( (string) $guide['slack'] ) : '',
			'label' => isset( $guide['chat'] ) ? (string) $guide['chat'] : '',
		);
	}

	/**
	 * The three example questions of a role, asked from that role's dashboard.
	 *
	 * @param string $audience One of the five; anything else gets the student's.
	 * @return string[]
	 */
	public static function examples( $audience ) {
		$all = array(
			'student'       => array(
				__( 'How do I book a call with my mentor?', 'wpcredits-program-manager' ),
				__( 'My status says Pending graduation. Am I still on the program?', 'wpcredits-program-manager' ),
				__( 'Do I need to know how to code?', 'wpcredits-program-manager' ),
			),
			'mentor'        => array(
				__( 'How do I set my availability so students can book calls?', 'wpcredits-program-manager' ),
				__( 'What should I talk about in the first check-in with a new student?', 'wpcredits-program-manager' ),
				__( 'How do I check that a student\'s contributions are genuine?', 'wpcredits-program-manager' ),
			),
			'institution'   => array(
				__( 'How do we enroll our students?', 'wpcredits-program-manager' ),
				__( 'When do we get the semester report, and who writes it?', 'wpcredits-program-manager' ),
				__( 'How do we record that a student dropped out?', 'wpcredits-program-manager' ),
			),
			'sponsor'       => array(
				__( 'How do I create an offer for students?', 'wpcredits-program-manager' ),
				__( 'What happens when our discount codes run low?', 'wpcredits-program-manager' ),
				__( 'Who approves our posts before they are published?', 'wpcredits-program-manager' ),
			),
			'administrator' => array(
				__( 'How do I approve a mentor application?', 'wpcredits-program-manager' ),
				__( 'How does a student get their certificate?', 'wpcredits-program-manager' ),
				__( 'What is needed to sign up an institution?', 'wpcredits-program-manager' ),
			),
		);

		return isset( $all[ $audience ] ) ? $all[ $audience ] : $all['student'];
	}

	/**
	 * Every role's examples, for the panel.
	 *
	 * @return array<string, string[]>
	 */
	private static function all_examples() {
		$out = array();

		foreach ( self::AUDIENCES as $audience ) {
			$out[ $audience ] = self::examples( $audience );
		}

		return $out;
	}

	/**
	 * Who may call the endpoint.
	 *
	 * A wrapper rather than pointing the permission callback at `user_can_ask()` directly:
	 * REST hands the callback the request object, which that method would take for a user.
	 *
	 * @return bool
	 */
	public static function rest_permission() {
		return self::user_can_ask();
	}

	/**
	 * Register the answering endpoint.
	 */
	public static function register_route() {
		register_rest_route(
			'wpcpm/v1',
			'/handbook/ask',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_ask' ),
				'permission_callback' => array( __CLASS__, 'rest_permission' ),
				'args'                => array(
					'question' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'audience' => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);

		// Send a question Need help? could not answer to the asker's mentor. The nonce is the ask route's.
		register_rest_route(
			'wpcpm/v1',
			'/handbook/send',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_send' ),
				'permission_callback' => array( __CLASS__, 'rest_send_permission' ),
				'args'                => array(
					'question' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'note'     => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_textarea_field',
					),
					'links'    => array(
						'type'     => 'array',
						'required' => false,
						'items'    => array( 'type' => 'string' ),
					),
				),
			)
		);
	}

	/**
	 * The slide-over panel, printed once per page.
	 *
	 * Server-rendered and hidden rather than built in JavaScript, so the shell exists in the
	 * markup, is translated on the server, and is styled before the script has run.
	 */
	public static function render_panel() {
		if ( ! self::is_available() ) {
			return;
		}

		?>
<div class="wpcpm-hb-panel" id="wpcpm-hb-panel" hidden>
	<div class="wpcpm-hb-panel__scrim" data-wpcpm-handbook-close></div>
	<div class="wpcpm-hb-panel__sheet" role="dialog" aria-modal="true" aria-labelledby="wpcpm-hb-panel-title">
		<div class="wpcpm-hb-panel__head">
			<h2 class="wpcpm-hb-panel__title" id="wpcpm-hb-panel-title"><?php esc_html_e( 'Need help?', 'wpcredits-program-manager' ); ?></h2>
			<button type="button" class="wpcpm-hb-panel__close" data-wpcpm-handbook-close aria-label="<?php esc_attr_e( 'Close', 'wpcredits-program-manager' ); ?>">&times;</button>
		</div>
		<p class="wpcpm-hb-panel__foot" id="wpcpm-hb-panel-where">
			<?php echo esc_html( self::footnote() ); ?>
		</p>
		<form class="wpcpm-hb-panel__form" data-wpcpm-handbook-form>
			<label class="screen-reader-text" for="wpcpm-hb-panel-input"><?php esc_html_e( 'Your question', 'wpcredits-program-manager' ); ?></label>
			<input type="search" id="wpcpm-hb-panel-input" class="wpcpm-hb-panel__input" maxlength="<?php echo (int) self::MAX_LENGTH; ?>" autocomplete="off" aria-describedby="wpcpm-hb-panel-where"
				placeholder="<?php esc_attr_e( 'How does the WordPress Credits Program work?', 'wpcredits-program-manager' ); ?>" />
			<button type="submit" class="wpcpm-button"><?php esc_html_e( 'Ask', 'wpcredits-program-manager' ); ?></button>
		</form>
		<div class="wpcpm-hb-panel__body" data-wpcpm-handbook-body aria-live="polite">
			<p class="wpcpm-hb-panel__hint">
				<?php echo esc_html( self::hint() ); ?>
			</p>
		</div>
	</div>
</div>
		<?php
	}

	/**
	 * Register the shortcode, block and stylesheet.
	 */
	public static function register() {
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'render' ) );

		wp_register_style(
			self::STYLE,
			WPCPM_PLUGIN_URL . 'assets/css/handbook.css',
			WPCPM_Waiting::register(),
			WPCPM_VERSION
		);

		if ( function_exists( 'register_block_type' ) ) {
			register_block_type(
				self::BLOCK,
				array(
					'api_version'     => 3,
					'title'           => __( 'Need help?', 'wpcredits-program-manager' ),
					'category'        => 'widgets',
					'render_callback' => array( __CLASS__, 'render' ),
					'supports'        => array( 'html' => false ),
				)
			);
		}
	}

	/**
	 * Who may use the assistant.
	 *
	 * @param int|WP_User|null $user Optional user; defaults to the current user.
	 * @return bool
	 */
	public static function user_can_ask( $user = null ) {
		$user = WPCPM_Roles::resolve_user( $user );

		if ( ! $user instanceof WP_User || ! $user->exists() ) {
			return false;
		}

		if ( ! WPCPM_Handbook::is_enabled() ) {
			return false;
		}

		$access = (string) WPCPM_Settings::get_value( 'handbook_access', 'mentor' );

		if ( 'manage' === $access ) {
			return user_can( $user->ID, WPCPM_Roles::CAP_MANAGE );
		}

		if ( 'any' === $access ) {
			return true;
		}

		if ( 'program' === $access ) {
			// Everybody the program is for. Deliberately the same recognition the dashboards
			// use, so somebody linked to an Airtable record without holding the role is not
			// turned away from the handbook when they can see everything else.
			return WPCPM_Students_Dashboard::card_gate( 'S3', $user )
				|| WPCPM_Mentors_Dashboard::mentor_gate( 'M3', $user )
				|| WPCPM_Roles::user_has_role( $user, WPCPM_Roles::ROLE_INSTITUTION )
				|| WPCPM_Roles::user_has_role( $user, WPCPM_Roles::ROLE_SPONSOR )
				|| user_can( $user->ID, WPCPM_Roles::CAP_MANAGE );
		}

		// The default: mentors and the people who manage the program, until somebody widens it
		// deliberately. Whoever may ask is answered only from the guides their own access level
		// reads (`WPCPM_Guide_Sources::audiences_for()`), so widening it widens who asks, never
		// what any one person is shown.
		return WPCPM_Mentors_Dashboard::mentor_gate( 'M3', $user )
			|| user_can( $user->ID, WPCPM_Roles::CAP_MANAGE );
	}

	/**
	 * Whether the configured audience includes students.
	 *
	 * The Resources section on the Student Report Card is *for students*, so it follows this
	 * rather than "can the person looking at it ask" - which on the default setting would put
	 * it on a student's page for a program manager inspecting them, and never for the student
	 * whose page it is.
	 *
	 * @return bool
	 */
	public static function audience_includes_students() {
		return in_array(
			(string) WPCPM_Settings::get_value( 'handbook_access', 'mentor' ),
			array( 'program', 'any' ),
			true
		);
	}

	/**
	 * One of the five audiences, or '' for anything else: the dashboard a question was asked from.
	 *
	 * @param mixed $given What came with the request.
	 * @return string
	 */
	public static function audience_of( $given ) {
		$given = sanitize_key( (string) $given );

		return in_array( $given, self::AUDIENCES, true ) ? $given : '';
	}

	/**
	 * Whether the viewer may read the provider's own words: an account that manages the program, which is
	 * the one that can set the provider up.
	 *
	 * @return bool
	 */
	private static function may_see_notice() {
		return current_user_can( WPCPM_Roles::CAP_MANAGE );
	}

	/**
	 * What the box says about where answers come from, in the panel, on the page and under the button.
	 *
	 * @return string
	 */
	private static function hint() {
		return __( 'Ask about the program. Answers come from this site\'s guides and the WordPress Credits handbook.', 'wpcredits-program-manager' );
	}

	/**
	 * What the reader is told about where their question goes: to the provider Connectors names, or to an
	 * outside AI service while none is set up.
	 *
	 * @return string
	 */
	private static function footnote() {
		$name = WPCPM_Handbook_Answer::provider_label();

		return sprintf(
			/* translators: %s: the AI provider's name, or "an outside AI service". */
			__( 'Your question, and the parts of the guides that match it, are sent to %s to write the answer. Do not type anything confidential.', 'wpcredits-program-manager' ),
			'' !== $name ? $name : __( 'an outside AI service', 'wpcredits-program-manager' )
		);
	}

	/**
	 * The same in one short line, for the box in the dashboards' side menu, which asks on Need help?'s page.
	 *
	 * @return string
	 */
	public static function where_line() {
		$name = WPCPM_Handbook_Answer::provider_label();

		return sprintf(
			/* translators: %s: the AI provider's name, or "an outside AI service". */
			__( 'Your question is sent to %s. Do not type anything confidential.', 'wpcredits-program-manager' ),
			'' !== $name ? $name : __( 'an outside AI service', 'wpcredits-program-manager' )
		);
	}

	/**
	 * The question on this request, if any.
	 *
	 * @return string
	 */
	public static function question() {
		$question = WPCPM_Request::text( self::ARG );

		return trim( mb_substr( $question, 0, self::MAX_LENGTH ) );
	}

	/**
	 * Render the assistant.
	 *
	 * @return string
	 */
	public static function render() {
		// Switched off is switched off: nothing rendered, for anybody, including a manager.
		// The page itself is unpublished as well - see `apply_visibility()` - so this only
		// matters where the shortcode has been dropped somewhere else.
		if ( ! WPCPM_Handbook::is_enabled() ) {
			return '';
		}

		if ( ! is_user_logged_in() ) {
			return self::notice( __( 'This is for people on the program. Log in to use it.', 'wpcredits-program-manager' ) );
		}

		if ( ! self::user_can_ask() ) {
			return self::notice( __( 'Your account does not have access to this.', 'wpcredits-program-manager' ) );
		}

		wp_enqueue_style( self::STYLE );

		$question = self::question();

		$out  = '<div class="wpcpm-handbook">';
		$out .= self::render_form( $question );

		// What a press of Send to my mentor ended in, said once, above the answer it was pressed under.
		$sent = WPCPM_Flash::take( self::FLASH_SEND );
		$for  = self::audience_of( WPCPM_Request::text( self::ARG_FOR ) );

		if ( is_array( $sent ) && ! empty( $sent['message'] ) ) {
			$out .= self::render_sent( $sent, $for );
		} else {
			$sent = array();
		}

		if ( '' === $question ) {
			$out .= self::render_empty( $for );
		} elseif ( ! self::asked_here() ) {
			// A link made anywhere else: the box holds its question, and nothing is asked until Ask is pressed.
			$out .= sprintf( '<p class="wpcpm-handbook__hint">%s</p>', esc_html( self::press_ask_text() ) );
		} else {
			// A limit, a repeat and a refusal bring the channel's link with their sentence: one link, not two.
			$out .= self::render_answer( WPCPM_Handbook_Answer::ask_kept( $question, 0, $for ), $for, $question, empty( $sent ), empty( $sent['state'] ) || 'sent' === $sent['state'] );
		}

		$out .= '</div>';

		return $out;
	}

	/**
	 * The handbook guide belonging to each dashboard.
	 *
	 * Fixed pages rather than anything derived: these are the documents each audience is told to
	 * read, and they are the same for everybody on it. The exceptions are the institutions' guide and
	 * the sponsors', which this site publishes itself once the release has made their pages, so the
	 * addresses of those two entries are looked up (`published_guide_url()`) and the others are
	 * written out.
	 *
	 * @return array<string, array> Audience => `label` and `url`.
	 */
	public static function guides() {
		/**
		 * Filter the guide linked from each dashboard's Resources section.
		 *
		 * @param array<string, array> $guides Audience => `label` and `url`.
		 */
		return (array) apply_filters(
			'wpcpm_handbook_guides',
			array(
				// This site's own Student guide once its page is published, and the handbook's Student
				// guide until then.
				'student'       => array(
					'label' => __( 'Student guide', 'wpcredits-program-manager' ),
					'url'   => self::published_guide_url( self::STUDENT_GUIDE_PATH, 'https://make.wordpress.org/community/handbook/education/credits/student-guide/' ),
					'slack' => self::SLACK_PROGRAM,
					// Named for a screen reader, which gets no help at all from the icon.
					'chat'  => __( 'Ask in the WordPress Credits Slack channel', 'wpcredits-program-manager' ),
				),
				// This site's own Mentor guide once its page is published, and the handbook's Mentor guide
				// until then; the mentors have a channel of their own.
				'mentor'        => array(
					'label' => __( 'Mentor guide', 'wpcredits-program-manager' ),
					'url'   => self::published_guide_url( self::MENTOR_GUIDE_PATH, 'https://make.wordpress.org/community/handbook/education/credits/mentor-guide/' ),
					'slack' => self::SLACK_MENTORS,
					'chat'  => __( 'Ask in the mentors Slack channel', 'wpcredits-program-manager' ),
				),
				// This site's own Institution guide once its page is published, and the institutions page
				// of the handbook until then; and the program's own channel, which the students' entry
				// links too (the mentors have one of their own): a school's question is about running the
				// program, not about a student's work or a mentor's.
				'institution'   => array(
					'label' => __( 'Institution guide', 'wpcredits-program-manager' ),
					'url'   => self::published_guide_url( self::INSTITUTION_GUIDE_PATH, 'https://make.wordpress.org/community/handbook/education/credits/institutions/' ),
					'slack' => self::SLACK_PROGRAM,
					'chat'  => __( 'Ask in the WordPress Credits Slack channel', 'wpcredits-program-manager' ),
				),
				// Program managers: the handbook's education section is theirs as a whole, and
				// the program's own channel is where they talk.
				'administrator' => array(
					'label' => __( 'WordPress Credits handbook', 'wpcredits-program-manager' ),
					'url'   => 'https://make.wordpress.org/community/handbook/education/credits/',
					'slack' => self::SLACK_PROGRAM,
					'chat'  => __( 'Ask in the WordPress Credits Slack channel', 'wpcredits-program-manager' ),
				),
				// This site's own Sponsor guide once its page is published, and the sponsors' guide of the
				// handbook (S6), beside the other three, until then; the program's channel is where a
				// sponsor's question belongs.
				'sponsor'       => array(
					'label' => __( 'Sponsor guide', 'wpcredits-program-manager' ),
					'url'   => self::published_guide_url( self::SPONSOR_GUIDE_PATH, 'https://make.wordpress.org/community/handbook/education/credits/sponsor-guide/' ),
					'slack' => self::SLACK_PROGRAM,
					'chat'  => __( 'Ask in the WordPress Credits Slack channel', 'wpcredits-program-manager' ),
				),
			)
		);
	}

	/**
	 * The address a dashboard's guide button opens, when this site publishes that guide itself.
	 *
	 * The page this site publishes at `$path` while there is one, found the way WordPress finds a page
	 * by its path and counted only while it is published: a draft is not the guide a school or a company
	 * is sent to, and neither is a page that is gone, which WordPress no longer finds by its path at
	 * all. Otherwise `$handbook`, the address the entry has always had, so the button never leads
	 * nowhere, and installing a release changes nothing a reader sees until the page is made. The same
	 * lookup the Settings screen makes for the Administrator guide. Each guide asks with its own path
	 * and its own handbook page, so the page of one is never the address of the other.
	 *
	 * @param string $path     The path of the page, such as `INSTITUTION_GUIDE_PATH`.
	 * @param string $handbook The handbook page the button opens while there is no published page.
	 * @return string
	 */
	private static function published_guide_url( string $path, string $handbook ): string {
		$page = get_page_by_path( $path );

		if ( ! $page instanceof WP_Post || 'publish' !== $page->post_status ) {
			return $handbook;
		}

		$url = (string) get_permalink( $page );

		return '' !== $url ? $url : $handbook;
	}

	/**
	 * A "Resources" section for the foot of a dashboard.
	 *
	 * Built from the same classes as the Student Report Card's "My course" section -
	 * `wpcpm-student__section`, `__heading`, `__actions` - rather than a look-alike of its own.
	 * The theme already dresses those, so this is the same section rather than a second one
	 * that resembles it and drifts the first time either is restyled.
	 *
	 * **The guide link does not depend on the assistant.** It is a link to a handbook page, so
	 * it shows whether or not this audience may ask questions - that, and the index holding a
	 * passage, govern the "Need help?" button beside it and nothing else. Without a provider the
	 * panel answers with the parts of the guides that match, so no provider hides nothing.
	 *
	 * @param string $audience `student`, `mentor`, `institution`, `administrator` or `sponsor`,
	 *                         deciding which guide is linked. `administrator` also ends the
	 *                         resources with the way into wp-admin, for a program manager.
	 * @param string $extra    Markup for this audience alone, printed under the buttons and
	 *                         already escaped by its caller. The institution's own contact goes
	 *                         here: it is the one thing on this section that differs per reader,
	 *                         and it belongs beside the guide rather than in a section of its
	 *                         own at the foot of a page that already has several.
	 * @param int    $columns  2, the section every page draws: the updates, then the resources with
	 *                         the extra markup under the buttons. 3 is the Sponsor Dashboard's,
	 *                         which draws the section below its cards as one strip: the extra
	 *                         markup, its program contact, in a third column of its own, under one
	 *                         heading for a screen reader, since there the section follows the
	 *                         page's groups. With no extra markup to put there, three are the two.
	 * @return string
	 */
	public static function render_resources( $audience = '', $extra = '', $columns = 2 ) {
		$guides = self::guides();
		$guide  = isset( $guides[ $audience ] ) ? $guides[ $audience ] : null;

		// On a student's own card the question is whether *students* may ask, not whether the
		// person looking at it may - otherwise a program manager inspecting a student would see
		// the button on a page the student never would.
		// The index holding a passage and permission, and no provider: without one the panel answers with the
		// parts of the guides that match, so the button is never a dead end.
		$may_ask = WPCPM_Handbook_Answer::ready()
			&& ( 'student' === $audience
				? self::audience_includes_students() && self::is_available()
				: self::is_available() );

		$extra = (string) $extra;

		if ( ! $guide && ! $may_ask && '' === $extra ) {
			return '';
		}

		// Two halves of one section rather than two sections: they are both "things to go and
		// read", and stacking them would put two bordered blocks at the foot of a card that
		// already has several. The three-column strip keeps the two-column modifier beside its
		// own, so what a theme draws between the columns, and how it stacks them on a narrow
		// screen, holds for the third column too, and only the number of tracks is its own.
		$three = 3 === (int) $columns && '' !== $extra;
		$out   = '<section class="wpcpm-student__section wpcpm-handbook__resources wpcpm-resources--split' . ( $three ? ' wpcpm-resources--split-3' : '' ) . '">';

		// The strip of three follows the Sponsor Dashboard's groups, each headed by an h2, so without a
		// heading of its own its columns' h3 headings would read as the last group's in an outline.
		// One h2 for the section, for a screen reader alone, since the columns name themselves on
		// screen; the columns keep their h3, one level under it.
		if ( $three ) {
			$out .= '<h2 class="screen-reader-text">' . esc_html__( 'Updates and resources', 'wpcredits-program-manager' ) . '</h2>';
		}

		// Updates first, and on the left. What is new changes; the guide and the assistant do
		// not, and a fixed pair of buttons in the first column trains people to skip the half of
		// the section that is actually different each time they open the page. Ordered here
		// rather than turned around in CSS, so what a screen reader hears is what the page shows.
		// It is told whose card this is for the same reason the "Need help?" button is: a program
		// manager may read every access level, so asking what *they* can see would put mentor
		// announcements on a student's card.
		$out .= WPCPM_Updates::render_column( $audience );

		$out .= '<div class="wpcpm-resources__col wpcpm-resources__col--help">';
		$out .= sprintf(
			'<h3 class="wpcpm-student__heading">%s</h3>',
			esc_html__( 'Resources', 'wpcredits-program-manager' )
		);
		$out .= '<p class="wpcpm-student__actions">';

		if ( $guide && ! empty( $guide['slack'] ) ) {
			// Slack's published logo - mark and wordmark - as a bare link and not a button:
			// deliberately none of the `wpcpm-button` classes the two beside it carry, so no
			// border or fill is drawn around it. A box around a logo fights the logo, and the
			// artwork is recognizable enough on its own to read as somewhere to go.
			//
			// `aria-label` carries the name: the wordmark is artwork, so a screen reader would
			// otherwise announce the link and nothing else.
			$out .= sprintf(
				'<a class="wpcpm-resources__slack" href="%1$s" target="_blank" rel="noopener noreferrer" aria-label="%2$s" title="%2$s">%3$s</a>',
				esc_url( $guide['slack'] ),
				esc_attr( $guide['chat'] ),
				// 56px: the height of the buttons beside it, which the theme builds from a 1px
				// border, 15px of padding, a 24px line and the same again. The theme repeats the
				// number in its own stylesheet, since the height is its decision - this is the
				// size for anywhere the theme is not.
				WPCPM_Icons::slack_logo( 56 )
			);
		}

		if ( $guide ) {
			// Filled rather than outlined, and first among the labeled buttons: the guide is
			// the thing to read, the assistant is what you use when it has not answered your
			// question. The same relationship "Open your course" has to "Open your report form".
			$out .= sprintf(
				'<a class="wpcpm-button" href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
				esc_url( $guide['url'] ),
				esc_html( $guide['label'] )
			);
		}

		if ( $may_ask ) {
			// Which dashboard's guide the question belongs to, for the script to send; none from a page that
			// is not one of the five.
			$for = self::audience_of( $audience );

			$out .= sprintf(
				'<button type="button" class="wpcpm-button wpcpm-button--secondary" data-wpcpm-handbook-open%2$s>%1$s</button>',
				esc_html__( 'Need help?', 'wpcredits-program-manager' ),
				'' !== $for ? ' data-wpcpm-handbook-for="' . esc_attr( $for ) . '"' : ''
			);
		}

		$out .= '</p>';

		if ( $may_ask ) {
			$out .= sprintf(
				'<p class="wpcpm-student__note">%s</p>',
				esc_html( self::hint() )
			);
		}

		// An Administrator's resources end with the way to Settings. Only for the capability it asks
		// for: a link to a page that refuses its reader is a dead end.
		if ( 'administrator' === $audience && current_user_can( WPCPM_Roles::CAP_MANAGE ) ) {
			$out .= self::render_manager_links();
		}

		// Last, because it names a person: whoever is reading has come here for somewhere to go,
		// and the human being is the answer when the two links above are not. In the strip of
		// three the person is the last column rather than the last block of this one.
		if ( ! $three ) {
			$out .= $extra;
		}

		$out .= '</div>';

		if ( $three ) {
			$out .= '<div class="wpcpm-resources__col wpcpm-resources__col--contact">' . $extra . '</div>';
		}

		return $out . '</section>';
	}

	/**
	 * An Administrator's way to Settings, under a heading of the Resources column's own kind and in
	 * the Updates column's list, so every piece of it is one the section already wears on every
	 * dashboard and a theme that dresses the section has dressed this too.
	 *
	 * @return string
	 */
	private static function render_manager_links() {
		return sprintf( '<h3 class="wpcpm-student__heading">%s</h3>', esc_html__( 'For administrators', 'wpcredits-program-manager' ) )
			. sprintf(
				'<ul class="wpcpm-updates"><li class="wpcpm-updates__item"><a class="wpcpm-updates__link" href="%1$s">%2$s</a></li></ul>',
				esc_url( WPCPM_Settings_View::url() ),
				esc_html__( 'Settings', 'wpcredits-program-manager' )
			);
	}

	/**
	 * The question box.
	 *
	 * @param string $question The current question.
	 * @return string
	 */
	private static function render_form( $question ) {
		// Back to the page the block is on, not to a page of its own. That is what lets the
		// block sit on a Report Card and answer there, and it is the no-JS path: with the
		// script running, the panel intercepts and nothing is submitted at all.
		$out = sprintf( '<form class="wpcpm-handbook__form" method="get" action="%s">', esc_url( self::current_url() ) );

		// Whatever else was in the URL travels with the question, so asking something from a
		// dashboard does not throw away which student was being looked at.
		$out .= self::render_carried_args();
		// The box's own Ask: the question it sends is asked (`asked_here()`).
		$out .= self::nonce_field();
		$out .= sprintf(
			'<label class="wpcpm-handbook__label" for="wpcpm-ask">%s</label>',
			esc_html__( 'Need help?', 'wpcredits-program-manager' )
		);
		$out .= self::render_footnote();
		$out .= '<div class="wpcpm-handbook__row">';
		$out .= sprintf(
			'<input type="search" id="wpcpm-ask" name="%1$s" value="%2$s" maxlength="%3$d" class="wpcpm-handbook__input" placeholder="%4$s" autocomplete="off" aria-describedby="wpcpm-ask-where" />',
			esc_attr( self::ARG ),
			esc_attr( $question ),
			(int) self::MAX_LENGTH,
			esc_attr__( 'How does the WordPress Credits Program work?', 'wpcredits-program-manager' )
		);
		$out .= sprintf(
			'<button type="submit" class="wpcpm-button">%s</button>',
			esc_html__( 'Ask', 'wpcredits-program-manager' )
		);
		$out .= '</div>';
		$out .= '</form>';

		return $out;
	}

	/**
	 * The URL of the page being viewed, without any question already on it.
	 *
	 * @return string
	 */
	private static function current_url() {
		$page_id = get_queried_object_id();

		return $page_id ? (string) get_permalink( $page_id ) : home_url( '/' );
	}

	/**
	 * Hidden fields carrying the rest of the query string through the form.
	 *
	 * @return string
	 */
	private static function render_carried_args() {
		$out = '';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view state, re-emitted as it arrived and escaped on the way out.
		foreach ( array_keys( (array) $_GET ) as $name ) {
			$name = sanitize_key( $name );

			// The question and its nonce are the box's own fields: the nonce is drawn fresh, never carried.
			if ( '' === $name || self::ARG === $name || self::ARG_NONCE === $name ) {
				continue;
			}

			$out .= sprintf(
				'<input type="hidden" name="%1$s" value="%2$s" />',
				esc_attr( $name ),
				esc_attr( WPCPM_Request::text( $name ) )
			);
		}

		return $out;
	}

	/**
	 * What to show before anything has been asked.
	 *
	 * @param string $audience The dashboard the box is on, or ''.
	 * @return string
	 */
	private static function render_empty( $audience = '' ) {
		$out = sprintf( '<p class="wpcpm-handbook__hint">%s</p>', esc_html( self::hint() ) );

		// Said to an Administrator alone: they can set the provider up, and for everybody else the
		// answers are the same sentence either way.
		if ( self::may_see_notice() ) {
			$state = WPCPM_Handbook_Answer::provider_state();

			if ( 'not_set_up' === $state ) {
				$out .= sprintf( '<p class="wpcpm-handbook__notice">%s</p>', esc_html__( 'No AI provider is set up in Settings > Connectors, so answers are the matching parts of the guides.', 'wpcredits-program-manager' ) );
			} elseif ( 'ready' !== $state ) {
				$out .= sprintf( '<p class="wpcpm-handbook__notice">%s</p>', esc_html__( 'The AI provider is not answering right now, so answers are the matching parts of the guides.', 'wpcredits-program-manager' ) );
			}
		}

		$out .= '<ul class="wpcpm-handbook__examples">';

		foreach ( self::examples( self::own_audience( $audience ) ) as $example ) {
			// The plugin's own link, so it carries the nonce and asks when followed.
			$link = self::question_url( $example, self::current_url() );

			// Asked from the same dashboard, so the answer is the one that dashboard's guide gives.
			if ( '' !== $audience ) {
				$link = add_query_arg( self::ARG_FOR, rawurlencode( $audience ), $link );
			}

			$out .= sprintf(
				'<li><a href="%1$s">%2$s</a></li>',
				esc_url( $link ),
				esc_html( $example )
			);
		}

		return $out . '</ul>';
	}

	/**
	 * The answer, and the sections it came from.
	 *
	 * @param array  $answer       From `WPCPM_Handbook_Answer::ask()`.
	 * @param string $audience     The dashboard the question was asked from, or ''.
	 * @param string $question     The question asked, for the control that sends it to a mentor.
	 * @param bool   $offer        Whether the control may be drawn: not under a sentence a send has just ended in.
	 * @param bool   $channel_line Whether a nothing answer draws the channel's link: not when the sentence above
	 *                             it (a limit, a repeat, a refusal) has drawn it already.
	 * @return string
	 */
	private static function render_answer( array $answer, $audience = '', $question = '', $offer = true, $channel_line = true ) {
		$out = '<div class="wpcpm-handbook__answer">';

		// The provider's own words are an Administrator's to read; the sentence below is everybody's.
		if ( '' !== $answer['notice'] && self::may_see_notice() ) {
			$out .= sprintf(
				'<p class="wpcpm-handbook__degraded">%s</p>',
				esc_html( $answer['notice'] )
			);
		}

		// Markdown, then `wpautop`, then `wp_kses_post`: a provider returns text with blank
		// lines and the occasional list, and none of it is trusted markup.
		$out .= sprintf(
			'<div class="wpcpm-handbook__text">%s</div>',
			wp_kses_post( wpautop( WPCPM_Handbook_Answer::to_html( $answer['text'] ) ) )
		);

		if ( ! empty( $answer['unsourced'] ) ) {
			$out .= sprintf(
				'<p class="wpcpm-handbook__unsourced">%s</p>',
				esc_html__( 'This answer does not point to a passage of the guides, so it could not be checked against them. Treat it as unconfirmed.', 'wpcredits-program-manager' )
			);
		}

		// After the nothing sentence, where else to ask: the dashboard's Slack channel.
		if ( ! empty( $answer['nothing'] ) && $channel_line ) {
			$channel = self::channel( self::own_audience( $audience ) );

			if ( '' !== $channel['url'] && '' !== $channel['label'] ) {
				$out .= sprintf(
					'<p class="wpcpm-handbook__channel-line"><a class="wpcpm-handbook__channel" href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a></p>',
					esc_url( $channel['url'] ),
					esc_html( $channel['label'] )
				);
			}
		}

		$out .= '</div>';

		$control = $offer ? self::render_send( $answer, $audience, $question ) : '';

		// A student whose mentor cannot be reached: the channel's link in place of the control, after a written
		// answer or the passages. A nothing answer already ends with the channel's link.
		if ( $offer && '' === $control && empty( $answer['nothing'] ) && '' !== $question && 'student' === self::own_audience( $audience ) && self::lacks_mentor() ) {
			$channel = self::channel( $audience );

			if ( '' !== $channel['url'] ) {
				$control = sprintf(
					'<p class="wpcpm-handbook__channel-line"><a class="wpcpm-handbook__channel" href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a></p>',
					esc_url( $channel['url'] ),
					esc_html( self::still_channel_line() )
				);
			}
		}

		// The primary button right after the nothing sentence and the channel's link.
		if ( ! empty( $answer['nothing'] ) ) {
			$out    .= $control;
			$control = '';
		}

		if ( empty( $answer['sources'] ) ) {
			return $out . $control;
		}

		$out .= sprintf(
			'<h3 class="wpcpm-handbook__heading">%s</h3>',
			esc_html__( 'Sources', 'wpcredits-program-manager' )
		);
		$out .= '<ol class="wpcpm-handbook__sources">';

		foreach ( $answer['sources'] as $source ) {
			$out .= '<li class="wpcpm-handbook__source">';
			$out .= sprintf(
				'<a class="wpcpm-handbook__source-link" href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
				esc_url( $source['link'] ),
				esc_html( $source['title'] )
			);

			if ( '' !== $source['extract'] ) {
				$out .= sprintf( '<p class="wpcpm-handbook__source-url">%s</p>', esc_html( $source['extract'] ) );
			}

			$out .= '</li>';
		}

		// The small link after the sources, on any other answer.
		return $out . '</ol>' . $control;
	}

	/**
	 * The sentence a send ended in, above the answer.
	 *
	 * @param array  $sent     `state` and `message`, from the handler.
	 * @param string $audience The dashboard the question was asked from, or ''.
	 * @return string
	 */
	private static function render_sent( array $sent, $audience ) {
		$out = sprintf( '<p class="wpcpm-handbook__sent" role="status">%s</p>', esc_html( (string) $sent['message'] ) );

		// A limit, a repeat and a refusal say where else to ask.
		if ( isset( $sent['state'] ) && 'sent' !== $sent['state'] ) {
			$channel = self::channel( self::own_audience( $audience ) );

			if ( '' !== $channel['url'] && '' !== $channel['label'] ) {
				$out .= sprintf(
					'<p class="wpcpm-handbook__channel-line"><a class="wpcpm-handbook__channel" href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a></p>',
					esc_url( $channel['url'] ),
					esc_html( $channel['label'] )
				);
			}
		}

		return $out;
	}

	/**
	 * Send to my mentor, as a disclosure holding the form that works without JavaScript: the primary button
	 * after a nothing answer, the small link under the sources after any other. Drawn only for a student who
	 * may send, from the student's own box.
	 *
	 * @param array  $answer   From `WPCPM_Handbook_Answer::ask()`.
	 * @param string $audience The dashboard the question was asked from, or ''.
	 * @param string $question The question asked.
	 * @return string Escaped markup, or '' when this reader may not send.
	 */
	private static function render_send( array $answer, $audience, $question ) {
		if ( '' === $question || 'student' !== self::own_audience( $audience ) || ! self::may_send() ) {
			return '';
		}

		if ( ! wp_script_is( 'wpcpm-forms', 'registered' ) ) {
			wp_register_script( 'wpcpm-forms', WPCPM_PLUGIN_URL . 'assets/js/forms.js', array(), WPCPM_VERSION, true );
		}

		wp_enqueue_script( 'wpcpm-forms' );

		$nothing = ! empty( $answer['nothing'] );
		$links   = '';

		foreach ( (array) $answer['sources'] as $source ) {
			$links .= sprintf( '<input type="hidden" name="links[]" value="%s" />', esc_attr( (string) $source['link'] ) );
		}

		return sprintf(
			'<details class="wpcpm-handbook__send"><summary class="%1$s">%2$s</summary><form class="wpcpm-handbook__send-form" method="post" action="%3$s" data-wpcpm-once data-wpcpm-busy="%4$s"><input type="hidden" name="_wpnonce" value="%5$s" />%6$s<input type="hidden" name="action" value="%7$s" /><input type="hidden" name="question" value="%8$s" />%9$s<h3 class="wpcpm-handbook__send-title">%10$s</h3><p class="wpcpm-handbook__send-question">%11$s</p><label class="wpcpm-handbook__send-label" for="wpcpm-send-note">%12$s</label><textarea id="wpcpm-send-note" name="note" rows="3" maxlength="%13$d"></textarea><button type="submit" class="wpcpm-button" data-wpcpm-once>%14$s</button></form></details>',
			$nothing ? 'wpcpm-button' : 'wpcpm-handbook__send-link',
			$nothing ? esc_html__( 'Send to my mentor', 'wpcredits-program-manager' ) : esc_html__( 'Still stuck? Send this question to your mentor.', 'wpcredits-program-manager' ),
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr__( 'Sending', 'wpcredits-program-manager' ),
			esc_attr( wp_create_nonce( self::ACTION_SEND ) ),
			wp_referer_field( false ),
			esc_attr( self::ACTION_SEND ),
			esc_attr( $question ),
			$links,
			esc_html__( 'Send this to your mentor', 'wpcredits-program-manager' ),
			esc_html( $question ),
			esc_html__( 'Anything your mentor should know?', 'wpcredits-program-manager' ),
			(int) WPCPM_Student_Questions::NOTE_MAX,
			esc_html__( 'Send', 'wpcredits-program-manager' )
		);
	}

	/**
	 * What the reader should know about where their question goes.
	 *
	 * @return string
	 */
	private static function render_footnote() {
		// Said plainly and on the page, not in a policy somewhere: every question goes to a provider, and
		// somebody typing one about a named student deserves to know that before they press the button.
		return sprintf(
			'<p class="wpcpm-handbook__footnote" id="wpcpm-ask-where">%s</p>',
			esc_html( self::footnote() )
		);
	}

	/**
	 * A standalone message in the assistant's frame.
	 *
	 * @param string $message Message.
	 * @return string
	 */
	private static function notice( $message ) {
		return sprintf(
			'<div class="wpcpm-handbook"><p class="wpcpm-handbook__notice">%s</p></div>',
			esc_html( $message )
		);
	}

	/*
	 * The page
	 * --------------------------------------------------------------------
	 */

	/**
	 * The assistant page's URL.
	 *
	 * @return string
	 */
	public static function page_url() {
		$page_id = (int) get_option( self::OPT_PAGE );

		if ( ! $page_id || 'publish' !== get_post_status( $page_id ) ) {
			return '';
		}

		return (string) get_permalink( $page_id );
	}

	/**
	 * Option recording the visibility this class last applied to the page.
	 *
	 * Without it, "keep the page in step with the setting" becomes "force the page to match
	 * the setting on every request", which would silently republish a page an administrator
	 * had unpublished by hand. Only a *change* of setting moves the page.
	 */
	const OPT_APPLIED = 'wpcpm_handbook_page_visible';

	/**
	 * Bring the page's visibility into line with the setting, when the setting changes.
	 *
	 * Switched off has to mean the page is not on the site at all - not a published page that
	 * renders nothing, which is still in menus, still in the sitemap, and still a URL somebody
	 * can land on. Unpublishing is what actually removes it: WordPress drops unpublished pages
	 * from navigation menus and returns 404 for anybody without permission to preview.
	 *
	 * The page is drafted rather than deleted, so its ID, slug and anything written on it
	 * survive being switched off and on again.
	 */
	public static function apply_visibility() {
		$enabled = WPCPM_Handbook::is_enabled();
		$applied = get_option( self::OPT_APPLIED, null );

		// First run on an existing install records the current setting without touching
		// anything, so merely upgrading the plugin never moves a page.
		if ( null === $applied ) {
			update_option( self::OPT_APPLIED, $enabled ? '1' : '0', true );

			return;
		}

		if ( ( '1' === (string) $applied ) === $enabled ) {
			return;
		}

		update_option( self::OPT_APPLIED, $enabled ? '1' : '0', true );

		if ( $enabled ) {
			$page_id = self::ensure_page();

			if ( $page_id && 'draft' === get_post_status( $page_id ) ) {
				wp_update_post(
					array(
						'ID'          => $page_id,
						'post_status' => 'publish',
					)
				);
			}

			return;
		}

		$page_id = (int) get_option( self::OPT_PAGE );

		if ( $page_id && 'publish' === get_post_status( $page_id ) ) {
			wp_update_post(
				array(
					'ID'          => $page_id,
					'post_status' => 'draft',
				)
			);
		}
	}

	/**
	 * Create the assistant page if it is missing.
	 *
	 * @return int Page ID, or 0.
	 */
	public static function ensure_page() {
		$page_id = (int) get_option( self::OPT_PAGE );

		if ( $page_id ) {
			$existing = get_post( $page_id );

			if ( $existing instanceof WP_Post && 'trash' !== $existing->post_status ) {
				return $page_id;
			}
		}

		$existing = get_page_by_path( 'handbook-assistant' );

		if ( $existing instanceof WP_Post ) {
			update_option( self::OPT_PAGE, $existing->ID, false );

			return (int) $existing->ID;
		}

		$page_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => __( 'Need help?', 'wpcredits-program-manager' ),
				'post_name'    => 'handbook-assistant',
				'post_content' => '<!-- wp:' . self::BLOCK . ' /-->',
			),
			true
		);

		if ( is_wp_error( $page_id ) || ! $page_id ) {
			return 0;
		}

		update_option( self::OPT_PAGE, (int) $page_id, false );

		return (int) $page_id;
	}
}
