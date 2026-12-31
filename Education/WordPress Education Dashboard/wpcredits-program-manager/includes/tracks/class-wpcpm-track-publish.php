<?php
/**
 * Publishing a track, and everything that has to be true first.
 *
 * @package WPCredits_Program_Manager
 */

defined( 'ABSPATH' ) || exit;

/**
 * What publishing would do, and what it would refuse.
 *
 * The definition's own rules belong to `WPCPM_Track_Store::check()`, the same call the editor
 * makes, so the two can never give different answers (T2b's decision 2). What is added here is
 * everything only Airtable can answer: whether a column exists and what type it is, how many
 * columns the table would hold afterward, and whether the track's status is a `Status` choice.
 *
 * Once the site keeps the students' and mentors' record (`WPCPM_People::on_site()`), a track's answers are kept on
 * the enrollment by column name, so a question needs no column: the preflight, the run and the check ask Airtable
 * nothing, and the store's rules and the Learn course are asked as before.
 */
final class WPCPM_Track_Publish {

	/**
	 * The most columns an Airtable table holds.
	 *
	 * Airtable refuses the request that passes this and keeps everything created before it, so a
	 * run that would cross the line is refused whole rather than leaving half a track (7.1).
	 *
	 * @var int
	 */
	const FIELD_CEILING = 500;

	/**
	 * Where a table stops being comfortable and the screen says so.
	 *
	 * @var int
	 */
	const FIELD_WARNING = 450;

	/**
	 * The column both tables carry the track's status in.
	 *
	 * @var string
	 */
	const STATUS_COLUMN = 'Status';

	/**
	 * The option a run claimed before `WPCPM_Track_Live`, the lock every change of what is live takes now. Nothing
	 * takes it any more; uninstall deletes one a killed run left behind.
	 *
	 * @var string
	 */
	const OPT_LOCK = 'wpcpm_track_publish_lock';

	/**
	 * How long a run that creates columns holds the lock of what is live (`WPCPM_Track_Live`) at most.
	 *
	 * The time is what lets a lock a live run still holds be told apart from one a run left
	 * behind after being killed - a PHP execution timeout, a php-fpm request_terminate_timeout, a
	 * gateway cutting the request off, a fatal - none of which let go of it. This is the
	 * longest-running foreground request the plugin
	 * makes: one HTTP POST per column, in series, each with its own 20-second timeout. Twenty
	 * minutes is not a 29-column track's run with a little room (that run took about 580 seconds, so
	 * ten minutes would leave it roughly twenty seconds of margin - too thin for a track with more
	 * questions, or one slow response, to stay inside); it is a very large track covered with room
	 * to spare, while still freeing a lock a killed run wedged well within one working session.
	 * Long enough that a run genuinely still going is never overtaken by a second press creating
	 * the same columns twice; short enough that a killed run does not wedge every track's Publish
	 * button until somebody deletes the row over SSH.
	 *
	 * @var int
	 */
	const LOCK_TIMEOUT = 1200;

	/**
	 * Where a run records the steps that landed, so the next press resumes rather than repeats.
	 *
	 * @var string
	 */
	const META_RUN = '_wpcpm_track_run';

	/**
	 * Where the checklist's ticks are kept: who ticked each item, and when.
	 *
	 * @var string
	 */
	const META_CHECKLIST = '_wpcpm_track_checklist';

	/**
	 * The three things the site cannot do, in the order they have to happen.
	 *
	 * The site cannot see an Airtable automation either way, so an unticked item never blocks
	 * publishing (7.3); the publish screen shows it as not done until somebody ticks it.
	 *
	 * @var string[]
	 */
	const CHECKLIST = array( 'automation', 'welcome', 'choices' );

	/**
	 * What publishing this track would do, without doing any of it.
	 *
	 * @param int $post_id The track.
	 * @return array {
	 *     @type array      $refusals    Findings that stop publishing, each `code`, `column`,
	 *                                   `message`.
	 *     @type array      $warnings    Findings that do not, in the same shape.
	 *     @type array      $columns     `create` and `ready`, each a list of column names, plus
	 *                                   `detail`: `create`'s names mapped to what
	 *                                   `WPCPM_Track_Columns::field()` says of them.
	 *     @type array      $choices     `reports` and `students`, each `ok`, `near` or `missing`.
	 *     @type array      $fields      `now` and `after`, how many columns the reports table holds.
	 *     @type bool       $adds_status Whether publishing appends the status to `student_statuses`:
	 *                                   true for every track, since a published track's status is
	 *                                   what its students carry.
	 *     @type bool       $ready       Whether nothing refuses it.
	 *     @type array|null $definition  The draft these findings were reached on, read once, which
	 *                                   `run()` creates columns for and puts live (PUBLISH-LEARN-1);
	 *                                   null when the preflight stopped before judging a column.
	 * }
	 */
	public static function preflight( $post_id ) {
		$post_id    = (int) $post_id;
		$definition = WPCPM_Track_Store::get( $post_id );
		$refusals   = array();
		$warnings   = array();

		if ( ! is_array( $definition ) ) {
			return self::answer( array( self::finding( 'no_definition', '', __( 'This track has no definition to publish.', 'wpcredits-program-manager' ) ) ), array() );
		}

		// Before the base is read: a trashed track is refused by the store at the end of the run,
		// and a run that reached that refusal would already have created its columns. Nothing in
		// the plugin trashes a track, so this answers a crafted request and nothing else (the
		// design's decision 25, closing the finding T2c's whole-branch review parked).
		if ( 'trash' === WPCPM_Track_Store::state( $post_id ) ) {
			return self::answer( array( self::finding( 'track_trashed', '', __( 'This track is in the trash, so it cannot be published.', 'wpcredits-program-manager' ) ) ), array() );
		}

		// The store's own rules, asked once: a status or key another track holds, a column the
		// syncs own. Its messages travel as they are, so the editor and this screen read the same.
		foreach ( (array) WPCPM_Track_Store::check( $post_id, $definition ) as $error ) {
			$refusals[] = self::finding(
				isset( $error['code'] ) ? (string) $error['code'] : 'invalid',
				// `where`: the key `WPCPM_Track_Definition::error()` writes. This read `column` until
				// 1.106.0, which nothing writes, so a store refusal's finding on the publish screen
				// never named its column; the publish suite's stand-in wrote `column` too, which is
				// why no check saw it (T3a's final fix wave, deferred to T3b; decision 29).
				isset( $error['where'] ) ? (string) $error['where'] : '',
				isset( $error['message'] ) ? (string) $error['message'] : ''
			);
		}

		// Asked here and not of the definition: the compile checks that too, and a track that is live stays live.
		if ( array() === (array) ( $definition['questions'] ?? array() ) ) {
			$refusals[] = self::finding( 'no_questions', '', __( 'This track has no question yet. Add one first.', 'wpcredits-program-manager' ) );
		}

		// The site keeps the record: no client is made and no schema read. Every question is ready as it stands.
		if ( self::site_mode() ) {
			return self::site_answer( $definition, $refusals, $warnings );
		}

		$settings = WPCPM_Settings::get();
		$client   = new WPCPM_Airtable();
		$schema   = $client->fetch_schema();

		if ( is_wp_error( $schema ) ) {
			// Nothing below can be answered without the base, and guessing would be worse than
			// saying so: every column would look like one to create.
			$refusals[] = self::finding( 'schema_unreadable', '', $schema->get_error_message() );

			return self::answer( $refusals, $warnings );
		}

		$reports  = isset( $settings['reports_table'] ) ? (string) $settings['reports_table'] : '';
		$students = isset( $settings['students_table'] ) ? (string) $settings['students_table'] : '';

		// The schema is keyed by table ID, while the setting takes the table's name as readily,
		// since every records call accepts either. Read against an empty list, every question
		// looked like a column to create, on a table that seemed to hold none, so the ceiling was
		// counted from 0 and a taken name came back as a conflict of type (PUBLISH-LEARN-4). The
		// editor's line leaves itself off in the same case rather than guess.
		if ( ! isset( $schema[ $reports ]['columns'] ) || ! is_array( $schema[ $reports ]['columns'] ) ) {
			$refusals[] = self::finding( 'reports_table_unknown', '', self::reports_table_message() );

			return self::answer( $refusals, $warnings );
		}

		$columns = $schema[ $reports ]['columns'];
		$create  = array();
		$ready   = array();
		$detail  = array();

		$verdicts = self::judge_columns( $definition, $columns );

		foreach ( $verdicts as $column => $verdict ) {
			if ( 'create' === $verdict ) {
				// A control that never creates a column and is not in the base is a question
				// nothing can answer, so it is refused rather than queued for creation.
				$question = isset( $definition['questions'][ $column ] ) ? $definition['questions'][ $column ] : array();
				$field    = WPCPM_Track_Columns::field( $column, (array) $question );

				if ( null === $field ) {
					$refusals[] = self::finding( 'column_uncreatable', $column, __( 'This control cannot have a column created for it, and the base does not have one by this name.', 'wpcredits-program-manager' ) );
					continue;
				}

				// The name, the type and the options: what somebody creating this column by hand
				// in Airtable needs, so a guess is never the only way to get the type right
				// (design spec 7.2).
				$create[]          = $column;
				$detail[ $column ] = $field;
				continue;
			}

			if ( 'ok' === $verdict ) {
				$ready[] = $column;
				continue;
			}

			$missing = 'missing_choices' === $verdict
				? WPCPM_Track_Columns::missing_choices( $column, isset( $definition['questions'][ $column ] ) ? (array) $definition['questions'][ $column ] : array(), $columns )
				: array();

			$refusals[] = self::finding( 'column_' . $verdict, $column, self::column_message( $verdict, $missing ) );
		}

		$now   = count( $columns );
		$after = $now + count( $create );

		if ( $after > self::FIELD_CEILING ) {
			$refusals[] = self::finding(
				'fields_ceiling',
				'',
				sprintf(
					/* translators: 1: how many columns the table would hold, 2: the limit. */
					__( 'Publishing would take this table to %1$d columns, past Airtable\'s limit of %2$d. Airtable refuses the request that crosses it and keeps every column made before, so nothing is created until the track has fewer questions or the table has fewer columns.', 'wpcredits-program-manager' ),
					$after,
					self::FIELD_CEILING
				)
			);
		} elseif ( $after > self::FIELD_WARNING ) {
			$warnings[] = self::finding(
				'fields_near_ceiling',
				'',
				sprintf(
					/* translators: 1: how many columns the table would hold, 2: the limit. */
					__( 'Publishing would take this table to %1$d columns, close to Airtable\'s limit of %2$d.', 'wpcredits-program-manager' ),
					$after,
					self::FIELD_CEILING
				)
			);
		}

		$status  = isset( $definition['status'] ) ? (string) $definition['status'] : '';
		$choices = array(
			'reports'  => self::choice_state( $status, $schema, $reports ),
			'students' => self::choice_state( $status, $schema, $students ),
		);

		foreach ( $choices as $where => $state ) {
			if ( 'near' === $state ) {
				$warnings[] = self::finding(
					'status_choice_near',
					'',
					sprintf(
						/* translators: 1: the status, 2: the table's name. */
						__( 'The "%1$s" choice on %2$s is nearly this track\'s status but not exactly: the syncs match it letter for letter, so a student on this track would be missed. Check the choice in Airtable.', 'wpcredits-program-manager' ),
						$status,
						'reports' === $where ? __( 'Students Reports', 'wpcredits-program-manager' ) : __( 'Students', 'wpcredits-program-manager' )
					)
				);
			}
		}

		$warnings = array_merge( $warnings, self::course_warnings( $definition ) );

		return self::answer(
			$refusals,
			$warnings,
			array(
				'columns'    => array(
					'create' => $create,
					'ready'  => $ready,
					'detail' => $detail,
				),
				'choices'    => $choices,
				'fields'     => array(
					'now'   => $now,
					'after' => $after,
				),
				'definition' => $definition,
			)
		);
	}

	/**
	 * Whether the Learn course link resolves to a course, asked of the Learn client, which keeps its own day's cache
	 * (decision 30). A warning at worst: the link is shown to students and publishing never depends on it, so a
	 * private or moved course must not stop a track going live (7.1).
	 *
	 * @param array $definition The track definition.
	 * @return array The warning, or none.
	 */
	private static function course_warnings( array $definition ) {
		$course_url = isset( $definition['course_url'] ) ? (string) $definition['course_url'] : '';

		if ( '' === $course_url ) {
			return array();
		}

		$course = WPCPM_Learn::resolve( $course_url );

		if ( ! is_wp_error( $course ) ) {
			return array();
		}

		return array(
			self::finding(
				'course_unreachable',
				'',
				sprintf(
					/* translators: %s: why the link did not resolve. */
					__( 'The course page could not be read: %s The link still publishes: it is shown to students, and a course that is private or moved is worth checking.', 'wpcredits-program-manager' ),
					$course->get_error_message()
				)
			),
		);
	}

	/**
	 * The preflight's answer once the site keeps the record: the keys the publish screen reads, with no Airtable
	 * finding. No column to create, every question ready in the definition's order, no column count (so the screen
	 * prints none), both `Status` choices `ok`, since the site holds the track's status itself.
	 *
	 * @param array $definition The track definition.
	 * @param array $refusals   The store's refusals.
	 * @param array $warnings   The warnings so far.
	 * @return array
	 */
	private static function site_answer( array $definition, array $refusals, array $warnings ) {
		$ready = array();

		foreach ( array_keys( isset( $definition['questions'] ) ? (array) $definition['questions'] : array() ) as $column ) {
			$ready[] = (string) $column;
		}

		return self::answer(
			$refusals,
			array_merge( $warnings, self::course_warnings( $definition ) ),
			array(
				'columns'    => array(
					'create' => array(),
					'ready'  => $ready,
					'detail' => array(),
				),
				'choices'    => array(
					'reports'  => 'ok',
					'students' => 'ok',
				),
				'fields'     => array(
					'now'   => 0,
					'after' => 0,
				),
				'definition' => $definition,
			)
		);
	}

	/**
	 * Whether the site keeps the students' and mentors' record (`WPCPM_People::on_site()`, release 2): publishing
	 * then makes and reads no Airtable column. False when the reader is not loaded, for the suites that load this
	 * file on its own.
	 *
	 * @return bool
	 */
	private static function site_mode() {
		return class_exists( 'WPCPM_People' ) && WPCPM_People::on_site();
	}

	/**
	 * Publish a track: create the columns it needs, then put it live.
	 *
	 * One run at a time. Each column is recorded on the post the moment it lands, so a run that
	 * Airtable stopped, or that the host killed part way, can be pressed again: the next press
	 * creates what the base still lacks and logs every column the site made (decision 18,
	 * PUBLISH-LEARN-2). A name already taken is read again rather than treated as a failure:
	 * somebody making the column by hand is the documented way to work without a schema token
	 * (7.2 step 1).
	 *
	 * What goes live is the draft the preflight judged, read once: its columns are the ones
	 * created, and it is the definition handed to the store (PUBLISH-LEARN-1).
	 *
	 * The preflight is the caller's when it has one. The Publish press judges the typed name and
	 * the listed columns against a preflight and hands it over, so the columns confirmed are
	 * exactly the columns created and the base is read once a press; a run that read its own
	 * created whatever a second reading found, and created columns nobody confirmed when the
	 * press's own reading had failed and a second one answered (the final fix wave of
	 * PUBLISH-LEARN-3). Only a preflight read in this request may be handed over: one kept or
	 * posted would judge a base and a draft that are no longer there. With none, it is read here.
	 *
	 * Once the site keeps the record a run creates no column, whatever the preflight it is handed lists, and reads no
	 * schema: it puts the judged draft live under the same lock (`publish_on_site()`).
	 *
	 * @param int        $post_id The track.
	 * @param int        $user_id Who pressed Publish, for the log; 0 for the current user.
	 * @param array|null $flight  A preflight of this track read in this request, as `preflight()`
	 *                            answers it; null to read one here.
	 * @return array|WP_Error `created` and `published`, or why nothing more was done.
	 */
	public static function run( $post_id, $user_id = 0, $flight = null ) {
		$post_id = (int) $post_id;
		$flight  = is_array( $flight ) ? $flight : self::preflight( $post_id );

		if ( empty( $flight['ready'] ) ) {
			$first = isset( $flight['refusals'][0]['message'] ) ? (string) $flight['refusals'][0]['message'] : '';

			return new WP_Error( 'wpcpm_track_preflight', $first, array( 'refusals' => isset( $flight['refusals'] ) ? (array) $flight['refusals'] : array() ) );
		}

		if ( self::site_mode() ) {
			return self::publish_on_site( $post_id, $user_id, $flight );
		}

		// Not a diff against `$landed`: `create` already reflects a schema read taken moments ago,
		// so a column that really landed is already `ok` and not in it. Subtracting the post's own
		// record on top would be a no-op except in the one case it gets wrong - a column the record
		// claims landed that the base no longer has - where it would skip recreating it. `$landed`
		// still seeds the created list below: it is the log's and the
		// count's record of what this run and any before it made, not what decides what is pending.
		$landed  = self::landed( $post_id );
		$pending = isset( $flight['columns']['create'] ) ? (array) $flight['columns']['create'] : array();

		// Without the token the site cannot make a column, so it says which ones to make instead
		// of failing halfway. Publishing waits for the preflight to find them (7.2).
		if ( array() !== $pending && ! WPCPM_Settings::has_schema_token() ) {
			return new WP_Error(
				'wpcpm_track_columns_by_hand',
				__( 'This track needs columns the base does not have, and no schema token is configured. Create them in Airtable from the list on this screen, then publish again.', 'wpcredits-program-manager' ),
				array( 'columns' => $pending )
			);
		}

		return WPCPM_Track_Live::under(
			static function () use ( $post_id, $user_id, $flight, $pending, $landed ) {
				return self::make_and_publish( $post_id, $user_id, $flight, $pending, $landed );
			},
			self::LOCK_TIMEOUT
		);
	}

	/**
	 * Make the columns that are missing and publish, once the lock of what is live is held (`WPCPM_Track_Live`): for
	 * `LOCK_TIMEOUT` at most, since each column is a request to Airtable.
	 *
	 * @param int      $post_id The track.
	 * @param int      $user_id Who pressed Publish, for the log; 0 for the current user.
	 * @param array    $flight  The preflight the run was judged on.
	 * @param string[] $pending The columns to make.
	 * @param string[] $landed  The columns an earlier run of this track made.
	 * @return array|WP_Error As `run()` answers.
	 */
	private static function make_and_publish( int $post_id, $user_id, array $flight, array $pending, array $landed ) {
		// The draft as the preflight read and judged it, not a fresh read: a draft saved in another
		// tab while the columns were being made went live naming a column nobody judged or created
		// (PUBLISH-LEARN-1). The lock is one for every track, so no save looks at it: the press that
		// publishes holds its own track's turn (`WPCPM_Track_Turn`), and a save that outlasts it is
		// not refused here; nor is the draft compared at the end and refused, which would leave the
		// columns already made behind a failed press. A save made meanwhile stays a change not yet
		// published, for the next preflight to judge.
		$settings   = WPCPM_Settings::get();
		$table      = isset( $settings['reports_table'] ) ? (string) $settings['reports_table'] : '';
		$client     = new WPCPM_Airtable();
		$definition = isset( $flight['definition'] ) && is_array( $flight['definition'] ) ? $flight['definition'] : null;
		$questions  = is_array( $definition ) && isset( $definition['questions'] ) ? (array) $definition['questions'] : array();

		foreach ( $pending as $column ) {
			$field = WPCPM_Track_Columns::field( $column, (array) ( $questions[ $column ] ?? array() ) );

			if ( null === $field ) {
				continue;
			}

			$made = $client->create_field( $table, $field );

			if ( is_wp_error( $made ) ) {
				if ( 'wpcpm_airtable_field_exists' !== $made->get_error_code() ) {
					return $made;
				}

				// Taken. Read the base again: the same name on a column of the right type is one
				// somebody made by hand, and it counts as landed. Of the wrong type it is a
				// conflict, because writing to it would put the answer in the wrong shape.
				$again = $client->fetch_schema();

				if ( is_wp_error( $again ) ) {
					return $again;
				}

				$there   = isset( $again[ $table ]['columns'] ) ? (array) $again[ $table ]['columns'] : array();
				$verdict = WPCPM_Track_Columns::judge( $column, (array) ( $questions[ $column ] ?? array() ), $there );

				if ( 'ok' !== $verdict ) {
					return new WP_Error(
						'wpcpm_track_column_conflict',
						sprintf(
							/* translators: %s: column name. */
							__( 'Airtable already has a column named "%s", and it is not the type this question needs. Rename one of them in Airtable, or change the question.', 'wpcredits-program-manager' ),
							$column
						),
						array( 'column' => $column )
					);
				}
			}

			$landed[] = $column;

			// Written the moment the column lands, one write per column. A run the host kills
			// inside this loop, through the PHP time limit, a gateway timeout or a fatal, reaches
			// none of this method's exits, and a record written only there left the next press's
			// log, its count and History naming only the columns that press made (PUBLISH-LEARN-2;
			// the design's 7.2: every step that lands is recorded on the post).
			self::record( $post_id, $landed );
		}

		$published = WPCPM_Track_Store::publish( $post_id, $user_id, $definition );

		if ( is_wp_error( $published ) ) {
			return $published;
		}

		if ( array() !== $landed ) {
			WPCPM_Track_Store::log( $post_id, 'columns', $user_id, array( 'columns' => $landed ) );
		}

		delete_post_meta( $post_id, self::META_RUN );

		return array(
			'created'   => $landed,
			'published' => true,
		);
	}

	/**
	 * Put a track live once the site keeps the record: the judged draft handed to the store, which takes the lock of what
	 * is live, and no column. The record of columns an earlier run made (`META_RUN`) is left as it is, for a run after the way
	 * back to carry into its log.
	 *
	 * @param int   $post_id The track.
	 * @param int   $user_id Who pressed Publish, for the log; 0 for the current user.
	 * @param array $flight  The preflight the run was judged on.
	 * @return array|WP_Error `created` (none) and `published`, or why nothing was published.
	 */
	private static function publish_on_site( $post_id, $user_id, array $flight ) {
		$definition = isset( $flight['definition'] ) && is_array( $flight['definition'] ) ? $flight['definition'] : null;
		$published  = WPCPM_Track_Store::publish( $post_id, $user_id, $definition );

		if ( is_wp_error( $published ) ) {
			return $published;
		}

		return array(
			'created'   => array(),
			'published' => true,
		);
	}

	/**
	 * What the site cannot do, with the exact values to use.
	 *
	 * @param int $post_id The track.
	 * @return array One entry per item of `CHECKLIST`, each `label`, `detail`, `ticked`, `by`, `at`.
	 */
	public static function checklist( $post_id ) {
		$post_id    = (int) $post_id;
		$definition = WPCPM_Track_Store::published( $post_id );

		if ( ! is_array( $definition ) ) {
			$definition = WPCPM_Track_Store::get( $post_id );
		}

		$status = ( is_array( $definition ) && isset( $definition['status'] ) ) ? (string) $definition['status'] : '';
		$ticks  = self::ticks( $post_id );
		$list   = array();

		$labels = array(
			'automation' => array(
				__( 'Add the status to the reports automation', 'wpcredits-program-manager' ),
				sprintf(
					/* translators: %s: the track's status. */
					__( 'In Airtable, add "%s" to the condition of the automation named "Add students to Students Reports and Feedback". Without it, no student on this track gets a report row, and their Student Report Card stays empty.', 'wpcredits-program-manager' ),
					$status
				),
			),
			'welcome'    => array(
				__( 'Create the welcome email automation', 'wpcredits-program-manager' ),
				sprintf(
					/* translators: %s: the track's status. */
					__( 'Each of the four tracks has one. Copy an existing welcome email automation and set its condition to "%s".', 'wpcredits-program-manager' ),
					$status
				),
			),
			'choices'    => array(
				__( 'Add the two Status choices', 'wpcredits-program-manager' ),
				sprintf(
					/* translators: %s: the track's status. */
					__( 'Add "%s" as a choice of the Status column on both Students Reports and Students. No token can add a choice to a single select, so this one is always by hand.', 'wpcredits-program-manager' ),
					$status
				),
			),
		);

		foreach ( self::CHECKLIST as $item ) {
			$list[ $item ] = array(
				'label'  => $labels[ $item ][0],
				'detail' => $labels[ $item ][1],
				'ticked' => isset( $ticks[ $item ] ),
				'by'     => isset( $ticks[ $item ]['by'] ) ? (int) $ticks[ $item ]['by'] : 0,
				'at'     => isset( $ticks[ $item ]['at'] ) ? (int) $ticks[ $item ]['at'] : 0,
			);
		}

		return $list;
	}

	/**
	 * Tick one item, recording who and when.
	 *
	 * Ticking the reports automation is what puts this track's status into
	 * `WPCPM_Tracks::confirmed_automation_statuses()`, which the institution import and institution
	 * create read (the design's decision 10). The compiled row carries that flag, so the tick
	 * recompiles: without it the gate would stay shut until something unrelated published.
	 *
	 * @param int    $post_id The track.
	 * @param string $item    One of `CHECKLIST`.
	 * @param int    $user_id Who ticked it; 0 for the current user.
	 * @return true|WP_Error
	 */
	public static function tick( $post_id, $item, $user_id = 0 ) {
		return self::set_tick( $post_id, $item, $user_id, true );
	}

	/**
	 * Take a tick back, for an item somebody ticked by mistake.
	 *
	 * @param int    $post_id The track.
	 * @param string $item    One of `CHECKLIST`.
	 * @param int    $user_id Who unticked it; 0 for the current user.
	 * @return true|WP_Error
	 */
	public static function untick( $post_id, $item, $user_id = 0 ) {
		return self::set_tick( $post_id, $item, $user_id, false );
	}

	/**
	 * How many students a track has: `now`, everybody on it whose program is not over, and `past`, those who finished or
	 * left it, with an account or without. The Track Builder's list, its question before Publish and
	 * `take_down()` all ask here, so they say the same number. `waiting` is those who wait for a decision and asked for
	 * the track, or whose school chose it: they are not on it, and do not keep it on the live site.
	 *
	 * The pages read the list of people. `take_down()` reads the enrollments themselves (`WPCPM_People::count_on_track()`):
	 * the list is written after them, so somebody just enrolled may not be on it yet.
	 *
	 * Counted by the track each enrollment names (`WPCPM_People::counts_by_track()`). While Airtable keeps the record a
	 * student is on a track by their status alone, as before, and no copy says which track a past student was on.
	 *
	 * @param array $definition The track's definition.
	 * @param bool  $decides    Whether a track goes by the answer.
	 * @return array{now:int,past:int,waiting:int}
	 */
	public static function students( array $definition, bool $decides = false ): array {
		$none = array(
			'now'     => 0,
			'past'    => 0,
			'waiting' => 0,
		);

		if ( self::site_mode() ) {
			$key = (string) ( $definition['key'] ?? '' );

			return $decides ? WPCPM_People::count_on_track( $key ) : ( WPCPM_People::counts_by_track()[ $key ] ?? $none );
		}

		return array( 'now' => (int) WPCPM_Students_Sync::count_on_status( (string) ( $definition['status'] ?? '' ) ) ) + $none;
	}

	/**
	 * Why a track stays on the live site while students need it: how many are on it now, and how many finished or left
	 * it. Off the site, their answers would be shown with the 150-hour track's questions
	 * (`WPCPM_Student_Report_Form::fields()`), on a Student Report Card and to whoever else reads them, and none of the
	 * answers to its own.
	 *
	 * @param array{now:int,past:int} $students `students()`.
	 * @return string '' when nobody does.
	 */
	public static function needed_by( array $students ): string {
		list( 'now' => $now, 'past' => $past ) = $students;

		$says = array();

		if ( $now > 0 ) {
			/* translators: %s: how many students. */
			$says[] = sprintf( _n( '%s student is on this track now.', '%s students are on this track now.', $now, 'wpcredits-program-manager' ), number_format_i18n( $now ) );
		}

		if ( $past > 0 ) {
			/* translators: %s: how many past students. */
			$says[] = sprintf( _n( '%s past student finished or left this track.', '%s past students finished or left this track.', $past, 'wpcredits-program-manager' ), number_format_i18n( $past ) );
			$says[] = __( 'Their answers are read with its questions, so it stays on the live site.', 'wpcredits-program-manager' );
		} elseif ( $now > 0 ) {
			$says[] = __( 'Move them to another track first.', 'wpcredits-program-manager' );
		}

		return implode( ' ', $says );
	}

	/**
	 * Take a track off the live site, once no student needs it.
	 *
	 * Refused while anybody is on it or was on it once (`students()`), with both counts, because
	 * unpublishing compiles the track out and their answers would be shown with another track's
	 * questions. Airtable is not touched and the status stays in
	 * "Currently mentoring": taking it out is a manager's decision in Settings, since
	 * `revoke_departed()` would take the Student role from everybody on the track (7.5).
	 *
	 * One of the four original tracks is refused before anybody is counted, with nobody on it as
	 * well, as the store refuses it (the design's decision 38): the 150-hour track's form is the one
	 * every student on no track reads (decision 34), whom no count of its status finds, and the
	 * other three are the program's base statuses.
	 *
	 * The count and the taking off run under the lock of what is live (`WPCPM_Track_Live`).
	 *
	 * @param int $post_id The track.
	 * @param int $user_id Who pressed it, for the log; 0 for the current user.
	 * @return int|WP_Error The post ID, or why nothing was done.
	 */
	public static function take_down( $post_id, $user_id = 0 ) {
		return WPCPM_Track_Live::under(
			static function () use ( $post_id, $user_id ) {
				return self::count_and_take_off( (int) $post_id, $user_id );
			}
		);
	}

	/**
	 * `take_down()`, once the lock is held.
	 *
	 * @param int $post_id The track.
	 * @param int $user_id Who pressed it, for the log; 0 for the current user.
	 * @return int|WP_Error The post ID, or why nothing was done.
	 */
	private static function count_and_take_off( int $post_id, $user_id ) {
		$definition = WPCPM_Track_Store::get( $post_id );

		if ( ! is_array( $definition ) ) {
			return new WP_Error( 'wpcpm_track_missing', __( 'That track does not exist.', 'wpcredits-program-manager' ) );
		}

		$status = isset( $definition['status'] ) ? (string) $definition['status'] : '';

		if ( WPCPM_Tracks::is_reserved( $status ) ) {
			return new WP_Error( 'wpcpm_track_reserved', __( 'The program\'s original tracks always run: edit the track and publish the change instead.', 'wpcredits-program-manager' ) );
		}

		$students = self::students( $definition, true );
		$needed   = self::needed_by( $students );

		if ( '' !== $needed ) {
			$held = $students['now'];

			// Once the site keeps the record the students are on the track on the site, not in Airtable.
			$message = self::site_mode() ? $needed : sprintf(
				/* translators: 1: how many students, 2: the track's status. */
				_n(
					'%1$d student is on this track in Airtable, and unpublishing it would leave their Student Report Card with no form on it. Move them off "%2$s" first.',
					'%1$d students are on this track in Airtable, and unpublishing it would leave their Student Report Cards with no form on them. Move them off "%2$s" first.',
					$held,
					'wpcredits-program-manager'
				),
				$held,
				$status
			);

			return new WP_Error(
				'wpcpm_track_in_use',
				$message,
				array(
					'students' => $held,
					'past'     => $students['past'],
				)
			);
		}

		return WPCPM_Track_Store::unpublish( $post_id, $user_id );
	}

	/**
	 * Check a published track against the base, changing nothing.
	 *
	 * A column renamed in the base otherwise surfaces as a silently empty answer: the form keeps
	 * writing to a name nothing reads any more (7.4).
	 *
	 * Once the site keeps the record there is nothing to check: a track's answers are kept on the site, and the
	 * answer is `wpcpm_track_site_mode`, which the builder prints as it prints any error of the check.
	 *
	 * @param int $post_id The track.
	 * @return array|WP_Error `columns` with `missing` and `wrong`, and `choices`; or why nothing
	 *                        could be checked.
	 */
	public static function verify( $post_id ) {
		if ( self::site_mode() ) {
			return new WP_Error( 'wpcpm_track_site_mode', __( 'There is nothing to check: a track\'s answers are kept on the site.', 'wpcredits-program-manager' ) );
		}

		$post_id    = (int) $post_id;
		$definition = WPCPM_Track_Store::published( $post_id );

		if ( ! is_array( $definition ) ) {
			return new WP_Error( 'wpcpm_track_not_published', __( 'That track has never been published, so there is nothing live to check against Airtable.', 'wpcredits-program-manager' ) );
		}

		$settings = WPCPM_Settings::get();
		$client   = new WPCPM_Airtable();
		$schema   = $client->fetch_schema();

		if ( is_wp_error( $schema ) ) {
			return $schema;
		}

		$reports  = isset( $settings['reports_table'] ) ? (string) $settings['reports_table'] : '';
		$students = isset( $settings['students_table'] ) ? (string) $settings['students_table'] : '';

		// As in the preflight: a table the schema does not name made every column read as missing
		// (PUBLISH-LEARN-4).
		if ( ! isset( $schema[ $reports ]['columns'] ) || ! is_array( $schema[ $reports ]['columns'] ) ) {
			return new WP_Error( 'wpcpm_track_reports_table_unknown', self::reports_table_message() );
		}

		$columns = $schema[ $reports ]['columns'];
		$missing = array();
		$wrong   = array();

		$verdicts = self::judge_columns( $definition, $columns );

		foreach ( $verdicts as $column => $verdict ) {
			if ( 'create' === $verdict ) {
				$missing[] = $column;
				continue;
			}

			if ( 'ok' !== $verdict ) {
				$wrong[] = $column;
			}
		}

		$status = isset( $definition['status'] ) ? (string) $definition['status'] : '';

		return array(
			'columns' => array(
				'missing' => $missing,
				'wrong'   => $wrong,
			),
			'choices' => array(
				'reports'  => self::choice_state( $status, $schema, $reports ),
				'students' => self::choice_state( $status, $schema, $students ),
			),
		);
	}

	/**
	 * Record or clear one tick: the automation's under the lock of what is live (`WPCPM_Track_Live`), since it is the one
	 * the compiled row carries.
	 *
	 * @param int    $post_id The track.
	 * @param string $item    One of `CHECKLIST`.
	 * @param int    $user_id Who did it; 0 for the current user.
	 * @param bool   $on      Whether it is now ticked.
	 * @return true|WP_Error
	 */
	private static function set_tick( $post_id, $item, $user_id, $on ) {
		$write = static function () use ( $post_id, $item, $user_id, $on ) {
			return self::write_tick( $post_id, $item, $user_id, $on );
		};

		return 'automation' === (string) $item ? WPCPM_Track_Live::under( $write ) : $write();
	}

	/**
	 * `set_tick()`, once the lock is held where it needs one.
	 *
	 * @param int    $post_id The track.
	 * @param string $item    One of `CHECKLIST`.
	 * @param int    $user_id Who did it; 0 for the current user.
	 * @param bool   $on      Whether it is now ticked.
	 * @return true|WP_Error
	 */
	private static function write_tick( $post_id, $item, $user_id, $on ) {
		$post_id = (int) $post_id;
		$item    = (string) $item;

		if ( ! in_array( $item, self::CHECKLIST, true ) ) {
			return new WP_Error( 'wpcpm_track_checklist_item', __( 'That is not one of the checklist items.', 'wpcredits-program-manager' ) );
		}

		// Every other entry point checks this, through `preflight()`'s `no_definition` refusal or
		// `track_post()` behind `WPCPM_Track_Store::save()`; this one wrote post meta to whatever
		// ID it was handed.
		if ( ! is_array( WPCPM_Track_Store::get( $post_id ) ) ) {
			return new WP_Error( 'wpcpm_track_missing', __( 'That track does not exist.', 'wpcredits-program-manager' ) );
		}

		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		$ticks   = self::ticks( $post_id );

		if ( $on ) {
			$ticks[ $item ] = array(
				'by' => $user_id,
				'at' => time(),
			);
		} else {
			unset( $ticks[ $item ] );
		}

		update_post_meta( $post_id, self::META_CHECKLIST, $ticks );

		// Item 1 is the one the site reads: the compiled row carries the flag that opens the
		// institution gate, so the tick has to recompile for it to mean anything today.
		if ( 'automation' === $item ) {
			if ( $on ) {
				update_post_meta( $post_id, WPCPM_Track_Store::META_AUTOMATION, '1' );
			} else {
				delete_post_meta( $post_id, WPCPM_Track_Store::META_AUTOMATION );
			}

			WPCPM_Track_Live::rebuild();
		}

		WPCPM_Track_Store::log( $post_id, ( $on ? 'tick-' : 'untick-' ) . $item, $user_id );

		return true;
	}

	/**
	 * The ticks recorded on a track.
	 *
	 * @param int $post_id The track.
	 * @return array
	 */
	private static function ticks( $post_id ) {
		$ticks = get_post_meta( (int) $post_id, self::META_CHECKLIST, true );

		return is_array( $ticks ) ? $ticks : array();
	}

	/**
	 * How each column in the definition is judged against the base.
	 *
	 * @param array $definition The track definition.
	 * @param array $columns    The base table's columns, from the schema.
	 * @return array Map of column names to verdict strings: `ok`, `create`, `computed`, `type_mismatch`,
	 *               `missing_choices`, `foreign_link`.
	 */
	private static function judge_columns( array $definition, array $columns ) {
		$verdicts = array();

		foreach ( (array) ( isset( $definition['questions'] ) ? $definition['questions'] : array() ) as $column => $question ) {
			$column              = (string) $column;
			$verdicts[ $column ] = WPCPM_Track_Columns::judge( $column, (array) $question, $columns );
		}

		return $verdicts;
	}

	/**
	 * The columns an earlier run of this track already created.
	 *
	 * @param int $post_id The track.
	 * @return string[]
	 */
	private static function landed( $post_id ) {
		$run = get_post_meta( (int) $post_id, self::META_RUN, true );

		return ( is_array( $run ) && isset( $run['columns'] ) ) ? array_values( (array) $run['columns'] ) : array();
	}

	/**
	 * Record the columns that have landed, as each one lands, so whatever stops this run the next
	 * press carries them into its log and its count.
	 *
	 * @param int   $post_id The track.
	 * @param array $columns The columns created so far, by this run and any before it.
	 * @return void
	 */
	private static function record( $post_id, array $columns ) {
		if ( array() === $columns ) {
			return;
		}

		// Slashed: the column names are a manager's typing, and post meta unslashes what it is handed.
		update_post_meta( (int) $post_id, self::META_RUN, wp_slash( array( 'columns' => array_values( $columns ) ) ) );
	}

	/**
	 * Whether a status is one of a table's `Status` choices, nearly one, or absent.
	 *
	 * @param string $status The track's status.
	 * @param array  $schema The base schema.
	 * @param string $table  Table ID.
	 * @return string `ok`, `near` or `missing`.
	 */
	private static function choice_state( $status, array $schema, $table ) {
		$options = isset( $schema[ $table ]['columns'][ self::STATUS_COLUMN ]['options']['choices'] )
			? (array) $schema[ $table ]['columns'][ self::STATUS_COLUMN ]['options']['choices']
			: array();

		$near = false;

		foreach ( $options as $choice ) {
			$name = isset( $choice['name'] ) ? (string) $choice['name'] : '';

			if ( $name === $status ) {
				return 'ok';
			}

			if ( self::loosen( $name ) === self::loosen( $status ) ) {
				$near = true;
			}
		}

		return $near ? 'near' : 'missing';
	}

	/**
	 * A status with the differences that make a sync miss silently taken out of it.
	 *
	 * Case, runs of space, and the two apostrophes a keyboard produces: the syncs match a status
	 * letter for letter, so a choice differing by any of these matches nobody (7.1).
	 *
	 * @param string $value The status or choice.
	 * @return string
	 */
	private static function loosen( $value ) {
		$value = str_replace( array( "\xe2\x80\x99", '`' ), "'", (string) $value );
		$value = preg_replace( '/\s+/u', ' ', $value );

		return trim( strtolower( (string) $value ) );
	}

	/**
	 * Why a column already in the base cannot be used.
	 *
	 * @param string   $verdict What `WPCPM_Track_Columns::judge()` said.
	 * @param string[] $missing The options a single select does not offer, for that verdict alone.
	 * @return string
	 */
	private static function column_message( $verdict, array $missing = array() ) {
		if ( 'computed' === $verdict ) {
			return __( 'Airtable works this column out for itself, so nothing can be written to it: a student\'s answer would be thrown away.', 'wpcredits-program-manager' );
		}

		if ( 'foreign_link' === $verdict ) {
			return __( 'This column links to another table, and a link carries a reverse column into it. Main Contribution Team is the one link a question may use.', 'wpcredits-program-manager' );
		}

		if ( 'missing_choices' === $verdict ) {
			return sprintf(
				/* translators: %s: a comma-separated list of the choices the Airtable column does not offer. */
				__( 'The column in the base does not offer every choice this question does, and a student picking one of the missing ones would not save: %s. Airtable cannot add a choice through its API, so somebody adds them in the base and publishes again.', 'wpcredits-program-manager' ),
				implode( ', ', $missing )
			);
		}

		return __( 'The column in the base is a different type from the one this question needs, so the answer would arrive in the wrong shape.', 'wpcredits-program-manager' );
	}

	/**
	 * Why the base could not be checked: the Students Reports table setting names no table in it.
	 *
	 * The schema answers by table ID alone, so the sentence says which setting to change and what
	 * an ID looks like.
	 *
	 * @return string
	 */
	private static function reports_table_message() {
		return __( 'The Students Reports table setting does not hold the ID of a table in this base, so no column can be checked against it. Set it to the table\'s ID, which starts with "tbl", on the WPCredits Program > Settings screen.', 'wpcredits-program-manager' );
	}

	/**
	 * One finding.
	 *
	 * @param string $code    Its code.
	 * @param string $column  The column it is about, or an empty string.
	 * @param string $message What a person reads.
	 * @return array
	 */
	private static function finding( $code, $column, $message ) {
		return array(
			'code'    => (string) $code,
			'column'  => (string) $column,
			'message' => (string) $message,
		);
	}

	/**
	 * The preflight's answer, with the parts a caller always gets.
	 *
	 * @param array $refusals Findings that stop publishing.
	 * @param array $warnings Findings that do not.
	 * @param array $rest     What the run would do, when it got far enough to work it out.
	 * @return array
	 */
	private static function answer( array $refusals, array $warnings, array $rest = array() ) {
		return array_merge(
			array(
				'refusals'    => $refusals,
				'warnings'    => $warnings,
				'columns'     => array(
					'create' => array(),
					'ready'  => array(),
					'detail' => array(),
				),
				'choices'     => array(
					'reports'  => 'missing',
					'students' => 'missing',
				),
				'fields'      => array(
					'now'   => 0,
					'after' => 0,
				),
				'adds_status' => true,
				'ready'       => array() === $refusals,
				'definition'  => null,
			),
			$rest
		);
	}
}
