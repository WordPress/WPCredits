<?php
/**
 * The import of the students and mentors move: what the fill does not carry, read, planned and saved (Students and
 * mentors off Airtable, release 1).
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The body of `wp wpcredits people_import`: it reads what the fill does not carry, plans it, saves a read outside
 * every repository and outside the site, and plans from a saved read on a rehearsal copy (design of 20 November
 * 2026, sections 3.6, 7, 7.3, 7.4 and 14.4).
 *
 * **What it reads.** Every row of Students, Students Reports, Feedback and Mentors. Students, Feedback and Mentors
 * with the columns of `WPCPM_People_Fill::COLUMNS`, Mentors with the application's answers too
 * (`APPLICATION_COLUMNS`); Students Reports with its `COLUMNS`, every live track's questions and the 13 file
 * columns, so a rehearsal fill served from a saved read has the answers and the files to count. The read records
 * the columns it asked for, per table (`fields`), and the names of the rows the Mentors Languages and Country
 * columns link to (`links`), since neither the read nor the site holds those tables. Every request names its
 * fields; none names a `HELD` column or a certificate code column, and a cell the client gives that was not asked
 * for is left out of the read. A record's comments are not part of a read: a run that writes asks for them
 * separately, row by row, and only while the site's privacy tools are loaded (`read_comments()`).
 *
 * **What a saved read holds.** What the read holds, except that each attachment, in any column of any table, is
 * kept as its ID, file name, size and type alone: no file holds a working link to a student's screenshot.
 *
 * **What it plans.** Each Mentors row at Vetted - positive becomes a selected application, its answers from the
 * row and its selection dated by the row's created time, actor 0, unless an application of its address already
 * exists, which is then listed and left as it is (design 3.6). The address is compared itself, never by its salted
 * hash, so a copy of the site with other salts finds the applications it copied: each side through
 * `sanitize_email()` and `is_email()`, as the application gives its own, then lowercased. The rows are planned
 * oldest first, so of two rows of one address the older becomes the application, whatever the read's order. The
 * rows at Active and Inactive are the fill's, so the plan leaves them alone. Every other row, Declined, Needs more
 * information, Dropped out and the one with no status among them, is planned for the archive (design 3.5, 7.4).
 *
 * **When it may run.** A run that writes needs a complete fill no older than `FRESH` (`ready()`); a saved read on
 * a rehearsal copy is taken whatever its age. A dry run, with or without a save, asks nothing: a saved read has no
 * freshness rule, since it carries its own time (design 7), and a saved read that holds no time is refused. The
 * import writes on the live site as on a copy: `apply()` asks `may_write()` first, which refuses in site mode
 * alone. The applications it writes are selected ones, dated by their rows, which the daily lapse, retention, the
 * Mentor Status Checker, the queue and the feed would act on at once. So they are dormant while the setting is off
 * (`is_dormant()`): those jobs and views leave them out, and from the switch they are applications like any other,
 * their lapse counted from the switch.
 *
 * **What it writes.** Each planned application once: through
 * `WPCPM_Mentor_Application::store()` at new, then the import's own key `META_IMPORTED` (the Mentors record ID; the
 * activation's `META_AIRTABLE` is never written), then `decide()` to selected, dated by the row's created time,
 * actor 0. Every answer goes through the application form's own cleaner, so an imported application holds what the
 * form would have stored; `privacy` is the consent evidence, not an answer, and the evidence names the row. A later
 * run asks the site again, never the plan: an application is found by its import key, then by the record its
 * consent evidence names, then by its address, each compared exactly in PHP, so a run stopped after `store()` is
 * finished by the next (a stop inside `store()` is not: see `apply()`). An address `sanitize_email()` would change
 * beyond case and spaces counts as none. Mentor activation on refuses nothing: the checker never reaches a dormant
 * application. After a write run with no failure, each row's hash goes to `OPT_SEEN`, for `--since-last`. With
 * `--files` a write run lists the Students Reports screenshots of the rows it read, and fetches them where
 * `WPCPM_People_Files` fetches.
 * No email, no account, no Airtable write, ever.
 *
 * **The private archive** (`archive()`, `--archive`): what does not come over, read from Airtable and written
 * outside the site, once, during the shadow weeks (design 7.4, decision 11, D12): every Lessons row, the DELETED
 * and grade columns of Students Reports, the mentors' four feedback lookups, the Tutors' two phone columns, the
 * archived Mentors rows, the Duplicated Students and Students Reports rows, the Feedback rows no student row holds,
 * and every Post-Grad Snapshots row. No `HELD` column, no free text of Feedback or Lessons by its type, no
 * certificate code column, no password column, no form link and no lookup of held text is asked for or kept, except
 * with `--archive=- --held` (the held columns only; the others never); an
 * attachment is kept as its ID, file name, size and type, and no file is fetched (the base has no Lessons file
 * column). It asks neither `ready()` nor `may_write()`: it writes nothing on the site, and it is written from the
 * live site on the product owner's word. Its files are refused inside a repository or the site, never written over,
 * and stopped on unless they are its owner's alone; with `-` it goes to standard output whole and no file is written.
 *
 * **Nothing leaves; a dry run writes nothing.** The read and the archive write nothing on the site but the client's
 * own two keys, as every caller of the client does: the schema cache `WPCPM_Airtable::SCHEMA_TRANSIENT` (column
 * names and types, no row), and, when Airtable answers 429, its backoff option `WPCPM_Airtable::BACKOFF_OPTION`
 * (a time, no row). A dry run
 * writes nothing else: no option, no post, no meta, no account, no email, no Airtable write. `save()` writes one
 * file, outside the site and outside every repository, for its owner alone. `summary()` and the command say counts
 * only, never a name, an address, a file's name or a record ID.
 */
final class WPCPM_People_Move {

	/**
	 * Rows with Notes cells whose records were unavailable in the latest pass.
	 *
	 * @var array
	 */
	private static $notes_unmatched = array();

	/** How old, in seconds, the last complete fill may be beside a read that writes. */
	const FRESH = 1800;

	/** The shape of a read, as `save()` writes it and `read_file()` takes it. */
	const VERSION = 1;

	/**
	 * The import's own key on an application it made: the Mentors row's record ID. Never the activation's
	 * `WPCPM_Mentor_Application::META_AIRTABLE`.
	 */
	const META_IMPORTED = '_wpcpm_mapp_people_import';

	/** The Lessons table, the program's older table of reports and feedback, archived whole but its `HELD` columns. */
	const LESSONS_TABLE = 'tblGYMK0VpwMv3Bsy';

	/** The Post-Grad Snapshots table, archived whole (design decision D12). */
	const SNAPSHOTS_TABLE = 'tblwTv3G4WYIRztTG';

	/** The size, in bytes, above which a table's document of the archive is split into parts: 200 MB. */
	const PART_BYTES = 209715200;

	/** The Tutors table, whose two phone columns alone are archived. */
	private const TUTORS_TABLE = 'tbllW9yWhbg1UCHVy';

	/**
	 * The Students Reports columns that do not come over and go to the archive for every row: each one whose name
	 * ends in "(DELETED)" and each one that ends in "- final grade", byte for byte the refreshed fixture's
	 * (`bin/fixtures/reports-table-fields.json`, its `all_types`).
	 */
	private const REPORTS_GONE = array(
		'Advance WordPress User - final grade',
		'Basic principles of conflict resolution - final grade',
		'Beginner WordPress User - final grade',
		'Community meeting etiquette - final grade',
		'How decisions are made in the WordPress project - final grade',
		'Intermediate WordPress User - final grade',
		'Open source basics and WordPress - final grade',
		'Post 5 (DELETED)',
		'Post 6 (DELETED)',
		'Post 7 (DELETED)',
		'Post 8 (DELETED)',
		'Wrap-up WP TV (DELETED)',
		'Writing in the WordPress voice - final grade',
	);

	/**
	 * The Mentors lookups of the feedback about each mentor, archived for every row (design decision 11): three of
	 * the four. The fourth (`HELD_LOOKUP`) carries held free text of Feedback, and is never asked for.
	 */
	private const MENTORS_FEEDBACK = array(
		'Interaction post-website',
		'Interaction pre-website',
		'Rating',
	);

	/** The Mentors lookup of Feedback's free text about the mentor: held text through another table, never asked. */
	private const HELD_LOOKUP = "Most helpful and room to improve from mentor's support";

	/** The Mentors link to a shared Airtable view of each mentor's students (its password column went with it). */
	private const VIEW_LINK = 'Student Report personal table';

	/** The Students Reports formulas that are access links to Airtable forms: never asked for, never archived. */
	private const FORM_LINKS = array( 'Personal link', '50h personal link', 'Dev Track ONLY personal link' );

	/** A column whose name holds this, in any letter case, is never asked for or archived. */
	private const PASSWORD_WORD = 'password';

	/** The tables archived whole whose free text is held by its type, whatever its name (plan item 27). */
	private const HELD_BY_TYPE = array(
		'feedback' => array( 'multilineText', 'richText' ),
		'lessons'  => array( 'multilineText', 'richText' ),
	);

	/** The Tutors columns archived, from `bin/fixtures/archive-tables-fields.json`. */
	private const TUTORS_PHONES = array( 'Phone 1', 'Phone 2' );

	/** The Status of a Students or Students Reports row that makes no enrollment and is archived whole. */
	private const STATUS_DUPLICATED = 'Duplicated';

	/** The line every manifest of the archive carries. */
	private const ARCHIVE_HELD_LINE = 'Held columns are not in this archive; they come with release 2.';

	/** The line of the manifest of an archive that keeps the held columns (`--held`). */
	private const ARCHIVE_HELD_IN_LINE = 'Held columns are in this archive.';

	/** The documents of the archive, in the order they are built and written. */
	private const ARCHIVE_TABLES = array( 'lessons', 'reports_columns', 'mentors_feedback', 'tutors_phones', 'mentors_archived', 'students_duplicated', 'reports_duplicated', 'feedback_unmatched', 'snapshots' );

	/**
	 * Each row's hash at the last write run, table key => record ID => hash, for `--since-last` (autoload off). A
	 * hash only: no name, no address, no answer.
	 */
	private const OPT_SEEN = 'wpcpm_people_import_seen';

	/** Completion times only, never held text; autoload off. */
	private const OPT_LAST = 'wpcpm_people_import_last';

	/** The held cells brought as notes only while the privacy tools are loaded. */
	private const NOTES = array(
		'students' => 'Notes',
		'mentors'  => 'Notes',
	);


	/** The options of `wp wpcredits people_import` in this release; any other is refused. */
	private const OPTIONS = array( 'dry-run', 'since-last', 'files', 'save', 'from', 'yes', 'archive', 'held', 'skip-comments', 'comments-only' );

	/**
	 * How the archive closes a file to others: `chmod` but for a suite, which sets a stand-in here to prove that a
	 * file that cannot be made private stops the archive.
	 *
	 * @var callable
	 */
	private static $chmod = 'chmod';

	/**
	 * How a file of the import is written and closed: `fwrite` and `fclose` but for a suite, which sets stand-ins here
	 * to prove that a short write or a failed close leaves no half-written file.
	 *
	 * @var callable
	 */
	private static $fwrite = 'fwrite';

	/**
	 * See `$fwrite`.
	 *
	 * @var callable
	 */
	private static $fclose = 'fclose';

	/**
	 * The process's user for the archive's owner check: null for `posix_geteuid()`, but for a suite, which sets a
	 * stand-in answering a user ID, or null for a process whose user cannot be read.
	 *
	 * @var mixed A callable, or null. Only a suite ever sets one.
	 */
	private static $process_user = null;

	/**
	 * A suite's hook into the steps of writing an archive file (`at()`); null on every real run.
	 *
	 * @var mixed A callable, or null. Only a suite ever sets one.
	 */
	private static $hook = null;

	/** The application form's question whose answer the import never has: the institution, asked of a teacher. */
	private const NO_ANSWER = array( 'institution' );

	/**
	 * Where the command writes a piped read and its summary: `out` and `err`, standard output and standard error
	 * when not set. A suite sets two streams of its own here, so a run's output can be read back.
	 *
	 * @var array<string, resource>
	 */
	private static $streams = array();

	/**
	 * The Mentors columns of an application's answers, by the mentor application form's question each answers
	 * (`WPCPM_Mentor_Application_Form::fields()`), byte for byte the base's (`bin/fixtures/mentors-table-fields.json`).
	 * "Privacy Policy Compliance" has no question of its own on the form: it keeps the base's tick. "Anything else"
	 * holds the base's U+2019, and is no `HELD` column: design 3.5 keeps it with the mentor's answers.
	 *
	 * @var array<string, string>
	 */
	private const APPLICATION_COLUMNS = array(
		'name'            => 'Full Name',
		'email'           => 'Email',
		'profile'         => 'WordPress profile',
		'country'         => 'Country',
		'teacher'         => 'Teacher from a participating institution?',
		'languages'       => 'Languages',
		'expertise'       => 'Contribution Area - Expertise',
		'hours'           => 'Available hours per week',
		'sponsored'       => 'Sponsored',
		'sponsor_company' => 'Sponsor company',
		'wants_sponsor'   => 'Wants to be in the looking for sponsors list',
		'gpl'             => 'GPL & Trademark',
		'privacy'         => 'Privacy Policy Compliance',
		'anything'        => "Anything else you\u{2019}d like us to know?",
	);

	/** The answers that are lists: links (a Country or Language record ID each) and the chosen areas. */
	private const LIST_ANSWERS = array( 'country', 'languages', 'expertise' );

	/** The answers that are ticks. */
	private const BOX_ANSWERS = array( 'gpl', 'privacy' );

	/** The answers that are numbers. */
	private const NUMBER_ANSWERS = array( 'hours' );

	/** The Mentors link columns whose linked rows the read names, by their key in `WPCPM_People_Fill::COLUMNS`. */
	private const LINKED = array( 'languages', 'country' );

	/** What a saved attachment keeps, in any column of any table: never its link or its thumbnails' links. */
	private const ATTACHMENT_KEYS = array( 'id', 'filename', 'size', 'type' );

	/**
	 * The option of a lookup or a rollup that names the link it follows, by its field ID. Written in two halves: as one
	 * word it reads as a record ID of Airtable's to `bin/test-fixtures.php`'s walk ("rec" and fourteen letters).
	 */
	private const LINK_OPTION = 'record' . 'LinkFieldId'; // phpcs:ignore Generic.Strings.UnnecessaryStringConcat.Found -- In two halves on purpose, as the comment above says.

	/** An Airtable attachment ID: `att` and fourteen letters or digits, as `WPCPM_People_Files` reads one. */
	private const ATTACHMENT_ID = '/\Aatt[A-Za-z0-9]{14}\z/';

	/** The Mentors Status whose rows become selected applications. */
	private const STATUS_VETTED = 'Vetted - positive';

	/** The Mentors Statuses the fill carries into the mentor record, which the import leaves alone (decision 13). */
	private const STATUS_CARRIED = array( 'Active', 'Inactive' );

	/** The four tables of a read, in the order they are read. */
	private const TABLES = array( 'students', 'reports', 'feedback', 'mentors' );

	/**
	 * Whether a run that writes may go on with a read made at this time.
	 *
	 * A saved read that holds no time is refused first, whatever the copy: the site cannot tell how old it is. The
	 * read and the last complete fill of both groups (`WPCPM_People_Fill::last_complete()`) must be within
	 * `FRESH` of each other, either way. On a rehearsal copy (`rehearsal()`) a saved read
	 * with a time is taken whatever its age, since such a copy has no fresh fill to give. A dry run never asks.
	 *
	 * @param int  $read_at When the read was made (now, for a read about to be made).
	 * @param bool $saved   Whether the read came from a file `save()` wrote.
	 * @return true|WP_Error `wpcpm_people_read_time` for a saved read with no time; `wpcpm_people_stale`.
	 */
	public static function ready( $read_at, $saved = false ) {
		$read_at = (int) $read_at;

		if ( $saved && $read_at <= 0 ) {
			return new WP_Error( 'wpcpm_people_read_time', __( 'This saved read holds no time, so the site cannot tell how old it is. Save a new one.', 'wpcredits-program-manager' ) );
		}

		if ( $saved && $read_at > 0 && self::rehearsal() ) {
			return true;
		}

		$last = (int) WPCPM_People_Fill::last_complete();

		if ( $read_at <= 0 || $last <= 0 || abs( $read_at - $last ) > self::FRESH ) {
			return new WP_Error( 'wpcpm_people_stale', __( 'Run wp wpcredits people_fill first: its last complete fill is older than 30 minutes.', 'wpcredits-program-manager' ) );
		}

		return true;
	}

	/**
	 * Whether the import may write: on any site, the live one included, while the setting is off.
	 *
	 * The applications the import writes are selected ones, dated by their rows, so the daily lapse, retention, the
	 * Mentor Status Checker, the queue and the feed would act on them at once. They do not: while the setting is off
	 * each of those leaves an imported application alone (`is_dormant()`), so there is nothing to refuse on a live
	 * site or with mentor activation on. In site mode the site keeps the record and the import writes nothing.
	 *
	 * @return true|WP_Error `wpcpm_people_on_site` in site mode.
	 */
	public static function may_write() {
		if ( class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ) {
			return self::site_refusal();
		}

		return true;
	}

	/**
	 * Whether an application is one the import brought that still waits for the switch.
	 *
	 * False in site mode, where it is an application like any other. Otherwise true when the post is a mentor
	 * application whose `META_IMPORTED`, trimmed, is not empty. The jobs and views that must leave such an
	 * application alone ask this, or list through `WPCPM_Mentor_Application::listed()`.
	 *
	 * @param int $post_id The application's post ID.
	 * @return bool
	 */
	public static function is_dormant( $post_id ): bool {
		if ( class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ) {
			return false;
		}

		$post = get_post( (int) $post_id );

		if ( ! $post || WPCPM_Mentor_Application::POST_TYPE !== $post->post_type ) {
			return false;
		}

		$key = get_post_meta( (int) $post_id, self::META_IMPORTED, true );

		return is_string( $key ) && '' !== trim( $key );
	}

	/**
	 * The refusal shared by the writer and every nonarchive command in site mode.
	 *
	 * @return WP_Error
	 */
	private static function site_refusal() {
		return new WP_Error( 'wpcpm_people_on_site', __( 'The site keeps the students\' and mentors\' record now, so the import writes nothing. To read the record comments once more, use --comments-only.', 'wpcredits-program-manager' ) );
	}

	/**
	 * The refusal of the notes and record comments while the site's privacy tools are not loaded: nothing is read.
	 *
	 * @return WP_Error `wpcpm_people_import_held`.
	 */
	private static function import_held_refusal() {
		return new WP_Error( 'wpcpm_people_import_held', __( 'The notes and record comments come with the site\'s privacy tools, which are not loaded here, so none was read.', 'wpcredits-program-manager' ) );
	}

	/**
	 * The refusal of the record comments by Airtable, said so the operator can act on it.
	 *
	 * @return WP_Error `wpcpm_people_import_comments`.
	 */
	private static function comments_refusal() {
		return new WP_Error( 'wpcpm_people_import_comments', __( 'Airtable refused the record comments, so nothing was brought over. Give the token the scope data.recordComments:read, or run with --skip-comments and bring the comments over later.', 'wpcredits-program-manager' ) );
	}

	/**
	 * When a write run last finished; record comments have their own completion time.
	 *
	 * @return array Integers `finished` and `comments`, zero for an absent or malformed value.
	 */
	public static function last_run(): array {
		$stored = get_option( self::OPT_LAST, array() );
		$last   = array(
			'finished' => 0,
			'comments' => 0,
		);

		foreach ( $last as $key => $zero ) {
			if ( is_array( $stored ) && isset( $stored[ $key ] ) && is_int( $stored[ $key ] ) && $stored[ $key ] >= 0 ) {
				$last[ $key ] = $stored[ $key ];
			}
		}

		return $last;
	}

	/**
	 * The live record of each Airtable row, built once for a pass over its notes and comments.
	 *
	 * @return array Table and record ID => record key and history subject.
	 */
	private static function record_map(): array {
		$map = array();
		$ids = get_posts(
			array(
				'post_type'        => WPCPM_Enrollments::POST_TYPE,
				'post_status'      => WPCPM_Enrollments::ALL_STATUSES,
				'fields'           => 'ids',
				'numberposts'      => -1,
				'suppress_filters' => true,
			)
		);
		$ids = array_map( 'intval', (array) $ids );
		sort( $ids, SORT_NUMERIC );
		update_meta_cache( 'post', $ids );

		foreach ( $ids as $id ) {
			$key    = get_post_meta( $id, WPCPM_Enrollments::META_KEY, true );
			$record = WPCPM_Enrollments::get( $id );

			if ( null === $record ) {
				continue;
			}

			// An erased enrollment, or one an erasure has begun on, still holds its rows here, so a newer one does not hand its row to the older.
			$erased = class_exists( 'WPCPM_People_Privacy' ) && ( WPCPM_People_Privacy::is_erased( $record ) || WPCPM_People_Privacy::erasing( $id ) );

			// A removed enrollment is no candidate for a row, unless it is erased: then it is the newer one that holds it.
			if ( $record['removed'] && ! $erased ) {
				continue;
			}

			if ( ! WPCPM_People_Keys::is_enrollment_key( $key ) ) {
				continue;
			}

			foreach ( get_post_meta( $id, WPCPM_Enrollments::META_AIRTABLE, false ) as $row ) {
				if ( ! is_string( $row ) ) {
					continue;
				}

				$parts = explode( ':', $row, 2 );

				if ( 2 === count( $parts ) && in_array( $parts[0], self::TABLES, true ) && WPCPM_Airtable::is_record_id( $parts[1] ) ) {
					// Ascending IDs make the newer enrollment win when a Students row occurs twice.
					$map[ $row ] = array(
						'key'     => $key,
						'type'    => 'enrollment',
						'post_id' => $id,
						'erased'  => $erased,
					);
				}
			}
		}

		$mentors = get_posts(
			array(
				'post_type'        => WPCPM_Mentor_Records::POST_TYPE,
				'post_status'      => WPCPM_Mentor_Records::READ_STATUSES,
				'fields'           => 'ids',
				'numberposts'      => -1,
				'suppress_filters' => true,
			)
		);
		update_meta_cache( 'post', (array) $mentors );

		foreach ( (array) $mentors as $id ) {
			$key    = get_post_meta( (int) $id, WPCPM_Mentor_Records::META_KEY, true );
			$record = WPCPM_Mentor_Records::get( $id );

			if ( null === $record || ( class_exists( 'WPCPM_People_Privacy' ) && ( WPCPM_People_Privacy::is_erased( $record, true ) || WPCPM_People_Privacy::erasing( (int) $id ) ) ) ) {
				continue;
			}

			if ( WPCPM_Airtable::is_record_id( $key ) && WPCPM_Mentor_Records::find_by_key( $key ) > 0 ) {
				$map[ 'mentors:' . $key ] = array(
					'key'     => $key,
					'type'    => 'mentor_rec',
					'post_id' => (int) $id,
				);
			}

			// A record the site keyed when it made one from an imported application still names its Mentors row.
			$row = isset( $record['airtable'] ) && is_string( $record['airtable'] ) ? $record['airtable'] : '';

			if ( WPCPM_People_Keys::is_mentor_key( $key ) && ! WPCPM_Airtable::is_record_id( $key ) && WPCPM_Airtable::is_record_id( $row ) && ! isset( $map[ 'mentors:' . $row ] ) ) {
				$map[ 'mentors:' . $row ] = array(
					'key'     => $key,
					'type'    => 'mentor_rec',
					'post_id' => (int) $id,
				);
			}
		}

		return $map;
	}

	/**
	 * The rows whose comments a run asks for from a read: each row of the read that maps to a live record that is
	 * not being erased, tables in the read's order. A row that maps to nothing is never asked.
	 *
	 * @param array $read The run's read.
	 * @param array $map  `record_map()`.
	 * @return array[] Each `array( table key, record ID )`.
	 */
	private static function rows_of_read( array $read, array $map ): array {
		$rows = array();

		foreach ( self::TABLES as $table ) {
			foreach ( array_keys( isset( $read['tables'][ $table ] ) && is_array( $read['tables'][ $table ] ) ? $read['tables'][ $table ] : array() ) as $record_id ) {
				$cell = $table . ':' . $record_id;

				if ( isset( $map[ $cell ] ) && empty( $map[ $cell ]['erased'] ) ) {
					$rows[] = array( $table, (string) $record_id );
				}
			}
		}

		return $rows;
	}

	/**
	 * The rows whose comments the site's own records hold: each live enrollment's Students, Students Reports and
	 * Feedback rows and each live mentor record's Mentors row, none of a record being erased.
	 *
	 * @param array $map `record_map()`.
	 * @return array[] Each `array( table key, record ID )`.
	 */
	private static function rows_of_map( array $map ): array {
		$rows = array();

		foreach ( $map as $cell => $subject ) {
			if ( ! empty( $subject['erased'] ) ) {
				continue;
			}

			$parts  = explode( ':', (string) $cell, 2 );
			$rows[] = array( $parts[0], $parts[1] );
		}

		return $rows;
	}

	/**
	 * Read the comments of some rows, one record at a time. A row Airtable no longer has (a 404) is counted and
	 * passed over. A 401 or 403 stops the read with the scope sentence, since it is the token that is refused; any
	 * other error is the client's own and stops the read as it came. After a stop nothing is brought over.
	 *
	 * @param WPCPM_Airtable $airtable The client.
	 * @param array[]        $rows     Each `array( table key, record ID )`.
	 * @return array|WP_Error `comments` (record ID => comments, the rows with none left out) and `gone` (how many
	 *                        rows Airtable answered 404); `wpcpm_people_import_comments` for a 401 or 403; any
	 *                        other error of the client, unchanged.
	 */
	private static function read_comments( WPCPM_Airtable $airtable, array $rows ) {
		$found = array();
		$gone  = 0;

		foreach ( $rows as $row ) {
			$comments = $airtable->fetch_comments( (string) WPCPM_Settings::get_value( WPCPM_People_Fill::TABLES[ $row[0] ], '' ), $row[1] );

			if ( is_wp_error( $comments ) ) {
				$data = $comments->get_error_data();

				if ( is_array( $data ) && isset( $data['status'] ) && 404 === (int) $data['status'] ) {
					++$gone;
					continue;
				}

				// The scope sentence is for a refusal of the token; any other error is Airtable's own.
				return is_array( $data ) && isset( $data['status'] ) && in_array( (int) $data['status'], array( 401, 403 ), true ) ? self::comments_refusal() : $comments;
			}

			if ( array() !== $comments ) {
				$found[ $row[1] ] = $comments;
			}
		}

		return array(
			'comments' => $found,
			'gone'     => $gone,
		);
	}

	/**
	 * Read once more every record comment of the records the site holds, and bring over the ones not here yet.
	 *
	 * Reads no table, so it runs with the setting off, under the freeze and in site mode alike: the one Airtable
	 * request about people that site mode allows. Each comment is keyed by its own ID, so nothing is added twice,
	 * and a comment cut into parts that a run stopped between is finished while every part kept still reads as its
	 * piece of the text.
	 *
	 * @param WPCPM_Airtable $airtable The client.
	 * @return array|WP_Error The counts of `bring()` with `comments_gone`; `wpcpm_people_import_held` without the
	 *                        privacy tools; `wpcpm_people_import_comments` when Airtable answers 401 or 403; any
	 *                        other error of the client, unchanged.
	 */
	public static function comments_only( WPCPM_Airtable $airtable ) {
		if ( ! class_exists( 'WPCPM_People_Privacy' ) ) {
			return self::import_held_refusal();
		}

		$got = self::read_comments( $airtable, self::rows_of_map( self::record_map() ) );

		if ( is_wp_error( $got ) ) {
			return $got;
		}

		$done                  = self::bring( array(), $got['comments'] );
		$done['comments_gone'] = $got['gone'];

		return $done;
	}

	/**
	 * Bring the Notes cells and the record comments over, once per source, with one count-only history row per
	 * record that gained notes.
	 *
	 * @param array $read     The in-memory read; a saved read holds no Notes cells.
	 * @param array $comments Record ID => the row's comments, as `WPCPM_Airtable::fetch_comments()` gives them.
	 * @return array Counts `written` (notes from cells), `comments` (notes from comments), `changed`, `present`, `no_record`, `comments_gone`, `failed`, `people`.
	 */
	public static function bring( array $read, array $comments = array() ): array {
		$plan   = self::notes_plan( $read, $comments );
		$done   = $plan['counts'];
		$groups = array();
		$date   = gmdate( 'Y-m-d H:i:s' );

		foreach ( $plan['notes'] as $note ) {
			$groups[ $note['record']['key'] ][] = $note;
		}

		foreach ( $groups as $notes ) {
			$subject = $notes[0]['record'];
			$mentor  = 'mentor_rec' === $subject['type'];
			$record  = $mentor ? WPCPM_Mentor_Records::get( $subject['post_id'] ) : WPCPM_Enrollments::get( $subject['post_id'] );

			if ( null === $record ) {
				$done['failed'] += count( $notes );
				continue;
			}

			$email = is_string( $record['email'] ) ? $record['email'] : '';
			$lock  = WPCPM_Enrollments::lock_name( $record['user_id'], $email );
			$work  = static function () use ( $subject, $mentor, $lock, $notes, $date, &$done ) {
				// An erasure or change of owner between the plan and the lock must not receive notes.
				wp_cache_delete( $subject['post_id'], 'posts' );
				wp_cache_delete( $subject['post_id'], 'post_meta' );
				$fresh = $mentor ? WPCPM_Mentor_Records::get( $subject['post_id'] ) : WPCPM_Enrollments::get( $subject['post_id'] );

				if ( null === $fresh || $fresh['removed'] || ( class_exists( 'WPCPM_People_Privacy' ) && ( WPCPM_People_Privacy::is_erased( $fresh, $mentor ) || WPCPM_People_Privacy::erasing( $subject['post_id'] ) ) ) ) {
					$cells              = array_unique( array_column( $notes, 'cell' ) );
					$done['no_record'] += count( $cells );

					foreach ( $cells as $cell ) {
						self::$notes_unmatched[ $cell ] = true;
					}

					return true;
				}

				// A mentor record is held by its key alone; an enrollment by the person it belongs to.
				if ( $fresh['key'] !== $subject['key'] || ( ! $mentor && WPCPM_Enrollments::lock_name( $fresh['user_id'], is_string( $fresh['email'] ) ? $fresh['email'] : '' ) !== $lock ) ) {
					return false;
				}

				self::bring_notes( $notes, $date, $done );
				return true;
			};

			// The lock every other writer of the record and its eraser take: a mentor record's own, an enrollment's person's.
			$wrote = $mentor ? WPCPM_Mentor_Records::with_lock( $subject['key'], $work ) : WPCPM_Enrollments::with_lock( $record['user_id'], $email, $work );

			if ( is_wp_error( $wrote ) || ! $wrote ) {
				$done['failed'] += count( $notes );
			}
		}

		return $done;
	}

	/**
	 * Write one record's notes and history while its lock is held.
	 *
	 * @param array  $notes Pending notes for the record.
	 * @param string $date  UTC date for this run.
	 * @param array  $done  Counts for the run, updated in place.
	 */
	private static function bring_notes( array $notes, $date, array &$done ) {
		$got     = array();
		$stopped = array();

		foreach ( $notes as $note ) {
			// A part refused ends its text for this run, so the parts kept never have a gap between them.
			if ( isset( $stopped[ $note['group'] ] ) ) {
				continue;
			}

			// Check again at the write, so a source already kept is never edited or added twice.
			if ( WPCPM_Person_Notes::has_source( $note['source'] ) ) {
				++$done['present'];
				continue;
			}

			$added = WPCPM_Person_Notes::add(
				$note['record']['key'],
				$note['text'],
				0,
				array(
					'author_name' => $note['author_name'],
					'date'        => '' !== $note['date'] ? $note['date'] : $date,
					'source'      => $note['source'],
				)
			);

			if ( is_wp_error( $added ) || ! $added ) {
				$stopped[ $note['group'] ] = true;
				++$done['failed'];
				continue;
			}

			$kind = $note['comment'] ? 'comments' : 'notes';
			$key  = $note['record']['key'];

			// A comment cut into parts is one comment: its first part counts it.
			if ( $note['counted'] ) {
				++$done[ $note['comment'] ? 'comments' : 'written' ];
			}

			if ( ! isset( $got[ $key ] ) ) {
				$got[ $key ] = array(
					'record'   => $note['record'],
					'notes'    => 0,
					'comments' => 0,
					'changed'  => array(),
					'ids'      => array(),
				);
			}

			if ( $note['counted'] ) {
				++$got[ $key ][ $kind ];
			}

			$got[ $key ]['ids'][ (int) $added ] = $note['source'];

			if ( $note['changed'] ) {
				$got[ $key ]['changed'][ $note['cell'] ] = true;
			}
		}

		$actor = get_current_user_id();

		foreach ( $got as $key => $part ) {
			$count = $part['notes'] + $part['comments'];

			// Parts that complete a comment already counted make no history row of their own.
			if ( 0 === $count ) {
				unset( $got[ $key ] );
				continue;
			}

			$type    = $part['record']['type'];
			$phrases = array();

			if ( $part['notes'] > 0 ) {
				/* translators: %d: how many notes. */
				$phrases[] = sprintf( _n( '%d note', '%d notes', $part['notes'], 'wpcredits-program-manager' ), $part['notes'] );
			}

			if ( $part['comments'] > 0 ) {
				/* translators: %d: how many record comments. */
				$phrases[] = sprintf( _n( '%d record comment', '%d record comments', $part['comments'], 'wpcredits-program-manager' ), $part['comments'] );
			}

			/* translators: 1: a count of notes, 2: a count of record comments. */
			$phrase = 2 === count( $phrases ) ? sprintf( __( '%1$s and %2$s', 'wpcredits-program-manager' ), $phrases[0], $phrases[1] ) : $phrases[0];
			$entry  = array(
				$type     => $key,
				'kind'    => 'enrollment' === $type ? 'enrollment_imported' : 'mentor_rec_changed',
				'subject' => $key,
				'actor'   => $actor,
				'ground'  => $actor > 0 ? 'manager' : 'system',
				/* translators: %s: a count of notes and record comments. */
				'message' => sprintf( __( '%s brought over from Airtable.', 'wpcredits-program-manager' ), $phrase ),
				'data'    => array(
					'notes'    => $part['notes'],
					'comments' => $part['comments'],
				),
			);

			if ( 'enrollment' === $type ) {
				$recorded = WPCPM_Institution_Audit::record_enrollment( $entry );
			} else {
				$recorded = WPCPM_Institution_Audit::record_mentor_rec( $entry );
			}

			if ( is_wp_error( $recorded ) || ! $recorded ) {
				// A change is in the history or it did not happen: the notes written for it go again, so the next run writes them with their row.
				// Each note is counted once, as failed, whether it could be taken away or not.
				foreach ( $part['ids'] as $id => $source ) {
					WPCPM_Person_Notes::delete_imported( $key, $id, $source );
				}

				$done['written']  -= $part['notes'];
				$done['comments'] -= $part['comments'];
				$done['failed']   += count( $part['ids'] );
				unset( $got[ $key ] );
				continue;
			}

			$done['changed'] += count( $part['changed'] );
		}

		$done['people'] += count( $got );
	}

	/**
	 * Plan only notes not yet present. The same plan counts the dry run without writing anything.
	 *
	 * @param array $read     The in-memory read.
	 * @param array $comments Record ID => the row's comments.
	 * @return array Pending notes and counts.
	 */
	private static function notes_plan( array $read, array $comments = array() ): array {
		self::$notes_unmatched = array();
		$plan                  = array(
			'notes'  => array(),
			'counts' => array(
				'written'       => 0,
				'comments'      => 0,
				'changed'       => 0,
				'present'       => 0,
				'no_record'     => 0,
				'comments_gone' => 0,
				'failed'        => 0,
				'people'        => 0,
			),
		);

		if ( ! class_exists( 'WPCPM_People_Privacy' ) ) {
			return $plan;
		}

		$map = self::record_map();

		foreach ( self::NOTES as $table => $column ) {
			foreach ( isset( $read['tables'][ $table ] ) ? $read['tables'][ $table ] : array() as $id => $row ) {
				$text = isset( $row['fields'][ $column ] ) && is_string( $row['fields'][ $column ] ) ? $row['fields'][ $column ] : '';

				if ( '' === trim( $text ) ) {
					continue;
				}

				$cell = $table . ':' . $id;

				if ( ! isset( $map[ $cell ] ) || ! empty( $map[ $cell ]['erased'] ) ) {
					++$plan['counts']['no_record'];
					self::$notes_unmatched[ $cell ] = true;
					continue;
				}

				$pieces = self::pieces( $text );
				$source = 'airtable-notes:' . $id;
				$kept   = self::kept_notes( $source );
				$prior  = $kept['texts'];

				if ( array() !== $prior && self::notes_squeezed( implode( '', $prior ) ) === self::notes_squeezed( $text ) ) {
					$plan['counts']['present'] += count( $prior );
					continue;
				}

				// A pass stopped between parts resumes the same sources when each kept part still matches.
				$partial = ! $kept['whole'] && count( $prior ) < count( $pieces );

				foreach ( $prior as $at => $kept_text ) {
					$partial = $partial && isset( $pieces[ $at ] ) && self::notes_squeezed( $kept_text ) === self::notes_squeezed( $pieces[ $at ] );
				}

				$changed = array() !== $prior && ! $partial;

				if ( $changed ) {
					$source .= ':v' . substr( hash( 'sha256', self::notes_squeezed( $text ) ), 0, 12 );
					$version = self::kept_notes( $source );

					if ( array() !== $version['texts'] && self::notes_squeezed( implode( '', $version['texts'] ) ) === self::notes_squeezed( $text ) ) {
						$plan['counts']['present'] += count( $version['texts'] );
						continue;
					}
				}

				$many = count( $pieces ) > 1;

				foreach ( $pieces as $at => $piece ) {
					$from = $many ? $source . ':' . ( $at + 1 ) : $source;

					if ( WPCPM_Person_Notes::has_source( $from ) ) {
						++$plan['counts']['present'];
						continue;
					}

					$plan['notes'][] = array(
						'record'      => $map[ $cell ],
						'text'        => $piece,
						'source'      => $from,
						'author_name' => $changed ? __( 'Changed in Airtable', 'wpcredits-program-manager' ) : __( 'Imported from Airtable', 'wpcredits-program-manager' ),
						'changed'     => $changed,
						'cell'        => $cell,
						'comment'     => false,
						'group'       => $source,
						'counted'     => true,
						'date'        => '',
					);
				}
			}
		}

		self::plan_comments( $plan, $map, $comments );

		return $plan;
	}

	/**
	 * Add the pending record comments to a plan: each comment of a row that maps to a record not being erased, as
	 * one note (or ordered parts) under the comment's own ID, signed with its author's name, dated its own time.
	 * A comment whose source is on the site already is counted present, whatever it says now, with one exception:
	 * a comment cut into parts and kept only in its first parts, from a run that stopped between them, is finished
	 * when every part kept still reads as its piece of the text now. A comment cut to fewer parts than are kept, or
	 * edited in a kept part, adds nothing.
	 *
	 * @param array $plan     The plan, changed in place.
	 * @param array $map      `record_map()`.
	 * @param array $comments Record ID => the row's comments.
	 */
	private static function plan_comments( array &$plan, array $map, array $comments ) {
		$cells = array();

		foreach ( array_keys( $map ) as $cell ) {
			$cells[ substr( (string) $cell, (int) strpos( (string) $cell, ':' ) + 1 ) ] = (string) $cell;
		}

		foreach ( $comments as $record_id => $list ) {
			if ( ! is_array( $list ) || array() === $list ) {
				continue;
			}

			$cell = isset( $cells[ $record_id ] ) ? $cells[ $record_id ] : '?:' . $record_id;

			if ( ! isset( $map[ $cell ] ) || ! empty( $map[ $cell ]['erased'] ) ) {
				if ( ! isset( self::$notes_unmatched[ $cell ] ) ) {
					++$plan['counts']['no_record'];
					self::$notes_unmatched[ $cell ] = true;
				}

				continue;
			}

			foreach ( $list as $comment ) {
				$id     = is_array( $comment ) && isset( $comment['id'] ) && is_scalar( $comment['id'] ) ? trim( (string) $comment['id'] ) : '';
				$pieces = '' !== $id && isset( $comment['text'] ) && is_string( $comment['text'] ) ? self::pieces( $comment['text'] ) : array();

				if ( array() === $pieces ) {
					continue;
				}

				$source = 'airtable-comment:' . $id;
				$many   = count( $pieces ) > 1;
				$kept   = self::kept_notes( $source );
				$prior  = $kept['texts'];

				// What is kept stands: a comment brought whole, or edited since, or brought in parts and short now, adds nothing.
				// Parts a pass stopped between are finished only while every one kept still reads as its piece of the text.
				if ( array() !== $prior ) {
					$resume = $many && ! $kept['whole'] && count( $prior ) <= count( $pieces );

					foreach ( $prior as $at => $kept_text ) {
						$resume = $resume && self::notes_squeezed( $kept_text ) === self::notes_squeezed( $pieces[ $at ] );
					}

					if ( ! $resume ) {
						$plan['counts']['present'] += count( $prior );
						continue;
					}
				}

				// Signed with the author's name, never their address: a comment with no name, or a name that holds an address, gets the generic signature.
				$author  = isset( $comment['author_name'] ) && is_string( $comment['author_name'] ) ? trim( $comment['author_name'] ) : '';
				$author  = 1 === preg_match( '/\S+@\S+/', $author ) ? '' : $author;
				$created = isset( $comment['created'] ) && is_string( $comment['created'] ) ? strtotime( $comment['created'] ) : false;

				foreach ( $pieces as $at => $piece ) {
					$from = $many ? $source . ':' . ( $at + 1 ) : $source;

					if ( WPCPM_Person_Notes::has_source( $from ) ) {
						++$plan['counts']['present'];
						continue;
					}

					$plan['notes'][] = array(
						'record'      => $map[ $cell ],
						'text'        => $piece,
						'source'      => $from,
						'author_name' => '' !== $author ? $author : __( 'Imported from Airtable (a record comment)', 'wpcredits-program-manager' ),
						'changed'     => false,
						'cell'        => $cell,
						'comment'     => true,
						'group'       => $source,
						'counted'     => 0 === $at,
						'date'        => false !== $created && $created > 0 ? gmdate( 'Y-m-d H:i:s', $created ) : '',
					);
				}
			}
		}
	}

	/**
	 * The whole note or the consecutive parts previously kept with a cell's source.
	 *
	 * @param string $source The cell's source, including its version when changed.
	 * @return array Whether it was unsplit, and its texts in order.
	 */
	private static function kept_notes( $source ): array {
		$whole = WPCPM_Person_Notes::text_of_source( $source );
		$texts = null === $whole ? array() : array( $whole );

		if ( null === $whole ) {
			for ( $at = 1; $at <= 1000; ++$at ) {
				$text = WPCPM_Person_Notes::text_of_source( $source . ':' . $at );

				if ( null === $text ) {
					break;
				}

				$texts[] = $text;
			}
		}

		return array(
			'whole' => null !== $whole,
			'texts' => $texts,
		);
	}

	/**
	 * Compare cells across the whitespace trimmed at note cuts.
	 *
	 * @param string $text A cell or note text.
	 * @return string
	 */
	private static function notes_squeezed( $text ): string {
		return (string) preg_replace( '/\s+/u', '', $text );
	}

	/**
	 * The count-only lines after a note pass.
	 *
	 * @param array $done The counts.
	 * @return string[]
	 */
	private static function notes_lines( array $done ): array {
		return array(
			/* translators: %d: how many note parts. */
			sprintf( _n( '%d note written from the Notes cells.', '%d notes written from the Notes cells.', $done['written'], 'wpcredits-program-manager' ), $done['written'] ),
			/* translators: %d: how many changed Notes cells. */
			sprintf( _n( '%d Notes cell changed in Airtable, brought again as a new note.', '%d Notes cells changed in Airtable, brought again as new notes.', $done['changed'], 'wpcredits-program-manager' ), $done['changed'] ),
			/* translators: %d: how many notes and comments. */
			sprintf( _n( '%d note or comment already on the site.', '%d notes or comments already on the site.', $done['present'], 'wpcredits-program-manager' ), $done['present'] ),
			/* translators: %d: how many unmatched rows. */
			sprintf( _n( '%d row with notes or comments has no record on the site, so they were not brought.', '%d rows with notes or comments have no record on the site, so they were not brought.', $done['no_record'], 'wpcredits-program-manager' ), $done['no_record'] ),
		);
	}

	/**
	 * The count-only lines after a pass that read the record comments.
	 *
	 * @param array $done The counts.
	 * @return string[]
	 */
	private static function comment_lines( array $done ): array {
		return array(
			/* translators: %d: how many record comments. */
			sprintf( _n( '%d record comment written.', '%d record comments written.', $done['comments'], 'wpcredits-program-manager' ), $done['comments'] ),
			/* translators: %d: how many records. */
			sprintf( _n( '%d record was deleted in Airtable before its comments were read.', '%d records were deleted in Airtable before their comments were read.', $done['comments_gone'], 'wpcredits-program-manager' ), $done['comments_gone'] ),
		);
	}

	/**
	 * The error a pass that could not write every note ends with.
	 *
	 * @param int $count How many notes could not be written.
	 * @return string
	 */
	private static function notes_failed_sentence( $count ): string {
		return sprintf(
			/* translators: %s: how many notes could not be written, as a sentence. */
			__( 'Not everything was written: run the command again to write the rest. %s', 'wpcredits-program-manager' ),
			/* translators: %d: how many notes. */
			sprintf( _n( '%d note could not be written.', '%d notes could not be written.', $count, 'wpcredits-program-manager' ), $count )
		);
	}

	/**
	 * Whether this site is a copy, told from the live site by the constant itself (section 11, item 167): the
	 * environment is `local` or `development` (`rehearsal()`) and the constant
	 * `WP_ENVIRONMENT_TYPE` is defined as one of the two. WordPress answers a variable of the shell of that name where
	 * no constant is defined, and the live site defines none, so a variable alone never makes a copy here.
	 *
	 * @return bool
	 */
	private static function on_copy() {
		return self::rehearsal() && defined( 'WP_ENVIRONMENT_TYPE' ) && in_array( constant( 'WP_ENVIRONMENT_TYPE' ), array( 'local', 'development' ), true );
	}

	/**
	 * Read every row of the four tables, and the names of the Mentors links. Writes nothing, and asks for no fill: a
	 * dry run reads at any time.
	 *
	 * The columns are worked out before any request: a table with none to ask stops the read, since a request that
	 * names no fields is answered with every column, the held ones among them. A schema that cannot be read leaves
	 * the link names out, counted in `links_unread`, and the read goes on.
	 *
	 * With `since` (`--since-last`), the rows whose hash equals the one `OPT_SEEN` holds for them are left out, and
	 * the read gains `since`, how many were (`since_last()`): the whole base is read all the same, since Airtable
	 * cannot say which rows changed.
	 *
	 * @param WPCPM_Airtable $airtable The client.
	 * @param array          $options  `since` (bool): only the rows changed since the last write run.
	 * @return array|WP_Error The read (`v`, `read`, `fields` table key => columns asked, `links` record ID => name,
	 *                        `links_unread`, `tables` table key => array( record ID => row ), `repaired`, and
	 *                        `since` with the option), or `wpcpm_people_import_columns`, or the client's refusal.
	 */
	public static function read( WPCPM_Airtable $airtable, array $options = array() ) {
		$asked = self::columns_asked( WPCPM_People_Fill::COLUMNS );

		if ( is_wp_error( $asked ) ) {
			return $asked;
		}

		if ( class_exists( 'WPCPM_People_Privacy' ) ) {
			foreach ( self::NOTES as $table => $column ) {
				$asked[ $table ][] = $column;
			}
		}

		$read = array(
			'v'            => self::VERSION,
			'read'         => time(),
			'fields'       => $asked,
			'links'        => array(),
			'links_unread' => 0,
			'tables'       => array(),
		);

		foreach ( self::TABLES as $table ) {
			$rows = $airtable->fetch_all(
				(string) WPCPM_Settings::get_value( WPCPM_People_Fill::TABLES[ $table ], '' ),
				array( 'fields' => $asked[ $table ] )
			);

			if ( is_wp_error( $rows ) ) {
				return $rows;
			}

			$read['tables'][ $table ] = self::kept_rows( $rows, $asked[ $table ] );
		}

		$links                = self::link_names( $airtable );
		$read['links']        = $links['names'];
		$read['links_unread'] = $links['unread'];
		$read['repaired']     = 0;

		return empty( $options['since'] ) ? $read : self::since_last( $read );
	}

	/**
	 * A read `save()` wrote, read back: for a rehearsal on a copy of the site that cannot reach Airtable.
	 *
	 * Never the file's word. The answer is rebuilt from the keys a read has, and nothing else a file carries; each
	 * table keeps the cells of the columns the file says it asked for, less every `HELD` column and every
	 * certificate code column, so a question of a track no longer live is kept; an attachment comes back without
	 * its link; and the answer is marked saved.
	 *
	 * @param string $path The file.
	 * @return array|WP_Error The read, or `wpcpm_import_file`.
	 */
	public static function read_file( $path ) {
		$path = self::expanded( $path );
		$text = '' !== $path && is_file( $path ) && is_readable( $path ) ? file_get_contents( $path ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file the operator named on the command line.
		$file = is_string( $text ) ? json_decode( $text, true ) : null;

		if ( ! self::is_read( $file ) ) {
			return new WP_Error( 'wpcpm_import_file', __( 'That file is not a read the import saved.', 'wpcredits-program-manager' ) );
		}

		$read = array(
			'v'            => self::VERSION,
			'read'         => (int) $file['read'],
			'fields'       => array(),
			'links'        => array(),
			'links_unread' => isset( $file['links_unread'] ) && is_numeric( $file['links_unread'] ) ? (int) $file['links_unread'] : 0,
			'tables'       => array(),
			'repaired'     => isset( $file['repaired'] ) && is_numeric( $file['repaired'] ) ? (int) $file['repaired'] : 0,
		);

		foreach ( self::TABLES as $table ) {
			$read['fields'][ $table ] = self::allowed( $table, $file['fields'][ $table ] );
			$read['tables'][ $table ] = self::kept_rows( $file['tables'][ $table ], $read['fields'][ $table ] );
		}

		foreach ( isset( $file['links'] ) && is_array( $file['links'] ) ? $file['links'] : array() as $record_id => $name ) {
			if ( WPCPM_Airtable::is_record_id( $record_id ) && is_string( $name ) && '' !== trim( $name ) ) {
				$read['links'][ (string) $record_id ] = trim( $name );
			}
		}

		$read          = self::without_attachment_links( $read );
		$read['saved'] = true;

		return $read;
	}

	/**
	 * Save a read to a file its owner alone can open.
	 *
	 * The file holds personal data, so it is refused inside the plugin's folder, inside WordPress's and inside any
	 * git work tree, and refused at a link. It is made as the archive makes its files (`write_private()`): an
	 * exclusive create under a closed umask, so nothing is written over or through, a hard link among the names
	 * already there; the open handle's mode and owner checked before and after the write. A name already there is
	 * refused, nothing written; a file whose mode or owner cannot be made private is removed and the save stops
	 * (section 11, item 167). Each attachment, in any column of any table, is written as its ID, file name, size and
	 * type alone. A text that is not valid UTF-8 is repaired and counted (`encode()`).
	 *
	 * @param array  $read What `read()` returned.
	 * @param string $path Where.
	 * @return true|WP_Error `wpcpm_import_save_place`, `wpcpm_import_save_folder`, `wpcpm_import_save_exists`,
	 *                       `wpcpm_import_save_private` or `wpcpm_import_save_write`.
	 */
	public static function save( array $read, $path ) {
		$target = self::save_target( $path );

		if ( is_wp_error( $target ) ) {
			return $target;
		}

		return self::write_private( $target, self::encoded( $read ) . "\n", 'read' );
	}

	/**
	 * Where `save()` would write, or its refusal, from the path alone: the folder, the place and a name already
	 * there. The command asks it before Airtable is read; the exclusive create at the write stays the real guard.
	 *
	 * @param string $path Where.
	 * @return string|WP_Error The file's real path, or `wpcpm_import_save_folder`, `wpcpm_import_save_place` or
	 *                         `wpcpm_import_save_exists`.
	 */
	private static function save_target( $path ) {
		$path   = self::expanded( $path );
		$folder = '' !== $path ? realpath( dirname( $path ) ) : false;

		if ( false === $folder || ! is_dir( $folder ) || is_dir( $path ) ) {
			return new WP_Error( 'wpcpm_import_save_folder', __( 'That folder does not exist. Make it first, for your account alone.', 'wpcredits-program-manager' ) );
		}

		$target = $folder . '/' . basename( $path );

		// A link would put the file wherever it points, a repository or the site among the places.
		if ( self::in_repository_or_site( $folder ) || is_link( $target ) ) {
			return new WP_Error( 'wpcpm_import_save_place', __( 'That file would sit in a repository or on the site. Save it under ~/Projects/wpcredits-airtable-exit/ instead.', 'wpcredits-program-manager' ) );
		}

		if ( file_exists( $target ) ) {
			return self::save_exists_refusal();
		}

		return $target;
	}

	/**
	 * The refusal of a saved read whose name is already taken: a file is never written over.
	 *
	 * @return WP_Error `wpcpm_import_save_exists`.
	 */
	private static function save_exists_refusal() {
		return new WP_Error( 'wpcpm_import_save_exists', __( 'That file is already there. Choose another name, or remove it first.', 'wpcredits-program-manager' ) );
	}

	/**
	 * What the import would write, and what it leaves to the archive. Writes nothing, and asks for no fill.
	 *
	 * It reads the site for one thing only, once: the address of every application there, as
	 * `WPCPM_Mentor_Application::email_of()` gives it, lowercased; an application with no usable address is counted
	 * (`applications_unread`), and is read only when the read has a Vetted - positive row. A row's address goes
	 * through the same `sanitize_email()` and `is_email()`; one that is unusable after them counts as none. The Vetted - positive rows are planned oldest
	 * first (by created time, then record ID); a row whose address another row of the read already plans is listed
	 * under `same_address`, naming that row. Something that is no read plans nothing.
	 *
	 * @param array $read What `read()` or `read_file()` returned.
	 * An application's Country and Languages answers are the names the read gave their links (`links`); a link
	 * the read could not name stays its record ID, which the form's cleaner then refuses (`apply()`).
	 *
	 * @return array `read` (time), `saved` (bool), `since` (bool: a `--since-last` read), `applications` (record
	 *               ID => `created`, `actor`, `fields`), `archived_mentors` (record ID => its Status, '' for none),
	 *               `already` (record ID => `case`, `application`), `same_address` (record ID => the record ID of
	 *               the row that takes the address), `counts` (`unchanged`: the rows a `--since-last` read left
	 *               out).
	 */
	public static function plan( array $read ): array {
		$tables = self::is_read( $read ) ? $read['tables'] : array();
		$plan   = array(
			'read'             => isset( $read['read'] ) && is_numeric( $read['read'] ) ? (int) $read['read'] : 0,
			'saved'            => ! empty( $read['saved'] ),
			'since'            => array() !== $tables && isset( $read['since'] ),
			'since_written'    => array() !== $tables && ! empty( $read['since_written'] ),
			'applications'     => array(),
			'archived_mentors' => array(),
			'already'          => array(),
			'same_address'     => array(),
			'counts'           => array(
				'students_rows'       => 0,
				'reports_rows'        => 0,
				'feedback_rows'       => 0,
				'mentors_rows'        => 0,
				'mentors_by_status'   => array(),
				'unchanged'           => array() !== $tables && isset( $read['since'] ) && is_numeric( $read['since'] ) ? (int) $read['since'] : 0,
				'applications'        => 0,
				'already'             => 0,
				'same_address'        => 0,
				'archived'            => 0,
				'carried'             => 0,
				'no_address'          => 0,
				'applications_unread' => 0,
				'link_names'          => array() !== $tables && isset( $read['links'] ) && is_array( $read['links'] ) ? count( $read['links'] ) : 0,
				'links_unread'        => array() !== $tables && isset( $read['links_unread'] ) && is_numeric( $read['links_unread'] ) ? (int) $read['links_unread'] : 0,
			),
		);

		foreach ( self::TABLES as $table ) {
			$plan['counts'][ $table . '_rows' ] = isset( $tables[ $table ] ) ? count( $tables[ $table ] ) : 0;
		}

		$vetted = array();

		foreach ( isset( $tables['mentors'] ) ? $tables['mentors'] : array() as $record_id => $row ) {
			$cells  = isset( $row['fields'] ) && is_array( $row['fields'] ) ? $row['fields'] : array();
			$status = self::text( $cells, WPCPM_People_Fill::COLUMNS['mentors']['status'] );

			if ( ! isset( $plan['counts']['mentors_by_status'][ $status ] ) ) {
				$plan['counts']['mentors_by_status'][ $status ] = 0;
			}

			++$plan['counts']['mentors_by_status'][ $status ];

			if ( in_array( $status, self::STATUS_CARRIED, true ) ) {
				++$plan['counts']['carried'];
			} elseif ( self::is_archived_status( $status ) ) {
				$plan['archived_mentors'][ (string) $record_id ] = $status;
				++$plan['counts']['archived'];
			} else {
				$created  = isset( $row['createdTime'] ) && is_string( $row['createdTime'] ) ? strtotime( $row['createdTime'] ) : false;
				$vetted[] = array(
					'record'  => (string) $record_id,
					'created' => false === $created ? 0 : (int) $created,
					'cells'   => $cells,
				);
			}
		}

		// Oldest first, a row with no created time last, then by record ID: the read's order never decides.
		usort(
			$vetted,
			static function ( $a, $b ) {
				$at = $a['created'] > 0 ? $a['created'] : PHP_INT_MAX;
				$bt = $b['created'] > 0 ? $b['created'] : PHP_INT_MAX;

				return array( $at, $a['record'] ) <=> array( $bt, $b['record'] );
			}
		);

		$existing = array();
		$found    = array(
			'by_import' => array(),
			'by_record' => array(),
		);

		if ( array() !== $vetted ) {
			$found                                 = self::applications_by_address();
			$existing                              = $found['by_address'];
			$plan['counts']['applications_unread'] = $found['unread'];
		}

		$planned = array();
		$links   = isset( $read['links'] ) && is_array( $read['links'] ) ? $read['links'] : array();

		foreach ( $vetted as $row ) {
			$fields  = self::answers( $row['cells'], $links );
			$address = self::address( $fields['email'] );
			$owned   = isset( $found['by_import'][ $row['record'] ] ) ? $found['by_import'][ $row['record'] ] : ( isset( $found['by_record'][ $row['record'] ] ) ? $found['by_record'][ $row['record'] ] : 0 );
			$finish  = $owned > 0 && self::half_written( $owned );

			if ( '' === $address ) {
				// An address the cleaner would change is no address: kept, it could become another person's.
				$fields['email'] = '';
				++$plan['counts']['no_address'];
			} elseif ( isset( $planned[ $address ] ) ) {
				$plan['same_address'][ $row['record'] ] = $planned[ $address ];
				++$plan['counts']['same_address'];

				continue;
			} elseif ( isset( $existing[ $address ] ) && ( ! $finish || (int) $existing[ $address ] !== $owned ) ) {
				$plan['already'][ $row['record'] ] = array(
					'case'        => WPCPM_People_Fill::CASE_APPLICATION_EXISTS,
					'application' => $existing[ $address ],
				);
				++$plan['counts']['already'];

				continue;
			} else {
				$planned[ $address ] = $row['record'];
			}

			$plan['applications'][ $row['record'] ] = array(
				'created' => $row['created'],
				'actor'   => 0,
				'fields'  => $fields,
			);
			++$plan['counts']['applications'];
		}

		return $plan;
	}

	/**
	 * Write the planned applications, each once, however often it runs: on any site while the setting is off (`may_write()`).
	 *
	 * The site is asked again, once, never the plan (`applications_by_address()`). A planned row is found by its
	 * record ID in `META_IMPORTED`, then by the record its consent evidence names, then by its address (`address()`'s
	 * rule, compared exactly); each found one is left as it is, but for one the import left half written (at new,
	 * never selected), which is finished: found by its key, it is selected; found by its evidence, with no key, the
	 * key is written and then it is selected. Any other row is stored through `WPCPM_Mentor_Application::store()` at
	 * new, its answers through the application form's cleaner (`cleaned()`) and its evidence naming the row, then
	 * marked with its key, then selected through `decide()`, dated by the row's created time, actor 0. A row with no
	 * address is stored all the same, and found again by its key or its evidence.
	 *
	 * Which stopped runs end where one run ends: a stop after `store()` and before the key, a key the database
	 * refused, and a stop after the key and before `decide()`. Not a stop inside `store()` itself, before it has
	 * written the consent evidence: that application has nothing of the import's to be found by, and the 9 December
	 * rehearsal looks for imported applications left at new.
	 *
	 * Writes the applications and their key only: no email (`store()` and `decide()` send none), no account, no
	 * Airtable write, nothing in `META_AIRTABLE`. A plan whose read left a link name unread is refused whole, since
	 * its Languages and Country answers would be lost.
	 *
	 * @param array $plan What `plan()` returned.
	 * @return array|WP_Error `written`, `already` (on the site, left as they are), `completed` (half written by an
	 *                        earlier run, finished now), `failed` (refused by WordPress, or not a planned row),
	 *                        `answers_dropped` (answers and list items the form's cleaner refused); or
	 *                        `may_write()`'s refusal, or `wpcpm_people_import_links`, before anything is read or
	 *                        written.
	 */
	public static function apply( array $plan ) {
		$may = self::may_write();

		if ( is_wp_error( $may ) ) {
			return $may;
		}

		if ( isset( $plan['counts']['links_unread'] ) && (int) $plan['counts']['links_unread'] > 0 ) {
			return self::links_refusal();
		}

		$done         = array(
			'written'         => 0,
			'already'         => 0,
			'completed'       => 0,
			'failed'          => 0,
			'answers_dropped' => 0,
		);
		$applications = isset( $plan['applications'] ) && is_array( $plan['applications'] ) ? $plan['applications'] : array();

		if ( array() === $applications ) {
			return $done;
		}

		$site = self::applications_by_address();

		foreach ( $applications as $record_id => $entry ) {
			$record_id = (string) $record_id;

			if ( ! WPCPM_Airtable::is_record_id( $record_id ) || ! is_array( $entry ) || ! isset( $entry['fields'] ) || ! is_array( $entry['fields'] ) ) {
				++$done['failed'];

				continue;
			}

			$created = isset( $entry['created'] ) && is_numeric( $entry['created'] ) ? (int) $entry['created'] : 0;

			if ( isset( $site['by_import'][ $record_id ] ) ) {
				$post_id = $site['by_import'][ $record_id ];

				if ( self::half_written( $post_id ) ) {
					WPCPM_Mentor_Application::decide( $post_id, WPCPM_Mentor_Application::STATE_SELECTED, WPCPM_Mentor_Application::EVENT_SELECTED, 0, '', $created );
					++$done['completed'];
				} else {
					++$done['already'];
				}

				continue;
			}

			$address = self::address( isset( $entry['fields']['email'] ) ? $entry['fields']['email'] : '' );
			$finish  = false;
			$answers = array( 'dropped' => 0 );

			if ( isset( $site['by_record'][ $record_id ] ) ) {
				$post_id = $site['by_record'][ $record_id ];

				// Stored by a run that stopped before the key: finished, unless it carries another key or an
				// Administrator has moved it since.
				if ( ! self::half_written( $post_id ) || '' !== get_post_meta( $post_id, self::META_IMPORTED, true ) ) {
					++$done['already'];

					continue;
				}

				$finish = true;
			} elseif ( '' !== $address && isset( $site['by_address'][ $address ] ) ) {
				++$done['already'];

				continue;
			} else {
				$fields = $entry['fields'];

				// An address the cleaner would change is no address: stored, it could be another person's. The
				// plan's `no_address` is the one count of such an address: plan() blanks it there and counts it, so
				// a plan from plan() never reaches this with one. This guard is for a plan made by hand, and it
				// counts nothing, so no address is counted twice.
				if ( '' === $address ) {
					$fields['email'] = '';
				}

				$answers = self::cleaned( $fields, $created, $record_id );
				$post_id = WPCPM_Mentor_Application::store( $answers['values'], WPCPM_Mentor_Application::STATE_NEW, array(), $answers['consent'] );
			}

			// The key before the selection: a run stopped between the two, or a key the database refused, leaves an
			// application the next run finds by its key or by its evidence's record and finishes.
			if ( ! $post_id || ! update_post_meta( $post_id, self::META_IMPORTED, $record_id ) ) {
				++$done['failed'];

				continue;
			}

			WPCPM_Mentor_Application::decide( $post_id, WPCPM_Mentor_Application::STATE_SELECTED, WPCPM_Mentor_Application::EVENT_SELECTED, 0, '', $created );

			$site['by_import'][ $record_id ] = (int) $post_id;
			$site['by_record'][ $record_id ] = (int) $post_id;

			if ( '' !== $address ) {
				$site['by_address'][ $address ] = (int) $post_id;
			}

			if ( $finish ) {
				++$done['completed'];
			} else {
				++$done['written'];
				$done['answers_dropped'] += $answers['dropped'];
			}
		}

		return $done;
	}

	/**
	 * The refusal of a write whose read left a link name unread: its Languages and Country answers would be lost.
	 *
	 * @return WP_Error `wpcpm_people_import_links`.
	 */
	private static function links_refusal() {
		return new WP_Error( 'wpcpm_people_import_links', __( 'Some linked names could not be read from Airtable, so nothing was written. Run the command again.', 'wpcredits-program-manager' ) );
	}

	/**
	 * The plan in lines for the operator: counts only, never a name, an address or a record ID.
	 *
	 * @param array $plan What `plan()` returned.
	 * @return string[]
	 */
	public static function summary( array $plan ): array {
		$counts = isset( $plan['counts'] ) && is_array( $plan['counts'] ) ? $plan['counts'] : array();
		$count  = static function ( $key ) use ( $counts ) {
			return isset( $counts[ $key ] ) && is_numeric( $counts[ $key ] ) ? (int) $counts[ $key ] : 0;
		};
		$lines  = array();
		$read   = isset( $plan['read'] ) && is_numeric( $plan['read'] ) ? (int) $plan['read'] : 0;

		if ( ! empty( $plan['saved'] ) ) {
			$lines[] = __( 'From a saved read: nothing was read from Airtable for this plan.', 'wpcredits-program-manager' );
		}

		if ( ! empty( $plan['since'] ) && empty( $plan['since_written'] ) ) {
			$lines[] = __( 'No run has written here yet, so every row counts as changed.', 'wpcredits-program-manager' );
		} elseif ( ! empty( $plan['since'] ) ) {
			$left = 0;

			foreach ( self::TABLES as $table ) {
				$left += $count( $table . '_rows' );
			}

			if ( 0 === $left ) {
				$lines[] = __( 'No row has changed since the last write run, so there is nothing to plan.', 'wpcredits-program-manager' );
			}

			/* translators: %d: how many rows. */
			$lines[] = sprintf( _n( '%d row is left out: it has not changed since the last write run.', '%d rows are left out: they have not changed since the last write run.', $count( 'unchanged' ), 'wpcredits-program-manager' ), $count( 'unchanged' ) );
		}

		$rows = array(
			/* translators: %d: how many rows. */
			sprintf( _n( '%d Students row', '%d Students rows', $count( 'students_rows' ), 'wpcredits-program-manager' ), $count( 'students_rows' ) ),
			/* translators: %d: how many rows. */
			sprintf( _n( '%d Students Reports row', '%d Students Reports rows', $count( 'reports_rows' ), 'wpcredits-program-manager' ), $count( 'reports_rows' ) ),
			/* translators: %d: how many rows. */
			sprintf( _n( '%d Feedback row', '%d Feedback rows', $count( 'feedback_rows' ), 'wpcredits-program-manager' ), $count( 'feedback_rows' ) ),
			/* translators: %d: how many rows. */
			sprintf( _n( '%d Mentors row', '%d Mentors rows', $count( 'mentors_rows' ), 'wpcredits-program-manager' ), $count( 'mentors_rows' ) ),
		);

		if ( $read > 0 ) {
			/* translators: 1: a date and time in UTC, 2: Students rows, 3: Students Reports rows, 4: Feedback rows, 5: Mentors rows, each a count with its words. */
			$lines[] = sprintf( __( 'Read on %1$s UTC: %2$s, %3$s, %4$s and %5$s.', 'wpcredits-program-manager' ), gmdate( 'Y-m-d H:i', $read ), $rows[0], $rows[1], $rows[2], $rows[3] );
		} else {
			/* translators: 1: Students rows, 2: Students Reports rows, 3: Feedback rows, 4: Mentors rows, each a count with its words. */
			$lines[] = sprintf( __( 'Rows read: %1$s, %2$s, %3$s and %4$s.', 'wpcredits-program-manager' ), $rows[0], $rows[1], $rows[2], $rows[3] );
		}

		if ( $count( 'links_unread' ) > 0 ) {
			/* translators: %d: how many of the two link columns. */
			$lines[] = sprintf( _n( '%d of the two link columns, Languages and Country, could not be named in this read.', '%d of the two link columns, Languages and Country, could not be named in this read.', $count( 'links_unread' ), 'wpcredits-program-manager' ), $count( 'links_unread' ) );
		}

		$by_status = array();

		foreach ( isset( $counts['mentors_by_status'] ) && is_array( $counts['mentors_by_status'] ) ? $counts['mentors_by_status'] : array() as $status => $n ) {
			$by_status[] = ( '' === (string) $status ? __( 'no status', 'wpcredits-program-manager' ) : (string) $status ) . ' ' . (int) $n;
		}

		/* translators: %s: each Mentors Status and how many rows have it, separated by commas. */
		$lines[] = sprintf( __( 'Mentors rows by Status: %s.', 'wpcredits-program-manager' ), array() !== $by_status ? implode( ', ', $by_status ) : __( 'none', 'wpcredits-program-manager' ) );

		/* translators: %d: how many applications. */
		$lines[] = sprintf( _n( '%d application to make from a Vetted - positive row, selected on the day of its row.', '%d applications to make from the Vetted - positive rows, each selected on the day of its row.', $count( 'applications' ), 'wpcredits-program-manager' ), $count( 'applications' ) );

		if ( $count( 'no_address' ) > 0 ) {
			/* translators: %d: how many rows. */
			$lines[] = sprintf( _n( '%d of them has no address, so it cannot be matched to an application made later.', '%d of them have no address, so they cannot be matched to an application made later.', $count( 'no_address' ), 'wpcredits-program-manager' ), $count( 'no_address' ) );
		}

		if ( $count( 'applications_unread' ) > 0 ) {
			/* translators: %d: how many applications. */
			$lines[] = sprintf( _n( '%d application on the site has no usable address, so no row can be matched to it.', '%d applications on the site have no usable address, so no row can be matched to them.', $count( 'applications_unread' ), 'wpcredits-program-manager' ), $count( 'applications_unread' ) );
		}

		/* translators: %d: how many rows. */
		$lines[] = sprintf( _n( '%d Mentors row whose address already has an application, left as it is.', '%d Mentors rows whose address already has an application, each left as it is.', $count( 'already' ), 'wpcredits-program-manager' ), $count( 'already' ) );

		if ( $count( 'same_address' ) > 0 ) {
			/* translators: %d: how many rows. */
			$lines[] = sprintf( _n( '%d Vetted - positive row shares its address with an older row of this read, so it makes no second application.', '%d Vetted - positive rows share their address with an older row of this read, so they make no second application.', $count( 'same_address' ), 'wpcredits-program-manager' ), $count( 'same_address' ) );
		}

		/* translators: %d: how many rows. */
		$lines[] = sprintf( _n( '%d Mentors row for the private archive: Declined, Needs more information, Dropped out, or another Status the site does not carry.', '%d Mentors rows for the private archive: Declined, Needs more information, Dropped out, or another Status the site does not carry.', $count( 'archived' ), 'wpcredits-program-manager' ), $count( 'archived' ) );

		/* translators: %d: how many rows. */
		$lines[] = sprintf( _n( '%d Active or Inactive Mentors row, which the fill carries.', '%d Active or Inactive Mentors rows, which the fill carries.', $count( 'carried' ), 'wpcredits-program-manager' ), $count( 'carried' ) );

		return $lines;
	}

	/**
	 * Write the private archive of what does not come over (design 7.4, decision 11, D12): `$path` is the
	 * manifest's file, and each document of the archive is written beside it as `<path>.<table>.json`, or, above
	 * `part_bytes`, as `<path>.<table>.<n>.json` from 1, each part checked by the manifest. Every file is refused
	 * inside the plugin's folder, inside WordPress's, its content folder, the web root above it, its uploads and any
	 * git work tree (the institutions' codes, as `save()`), and refused at a link.
	 *
	 * **Nothing is written over.** Before anything is read, the archive is refused when its manifest or any document
	 * of it already sits at that path (`wpcpm_people_archive_exists`), so no stale part sits beside a new manifest
	 * and a run that stopped half way is seen at once; each file is then made with an exclusive create, which fails
	 * on any file or link that appeared since. **A file is its owner's or nothing is written into it:** each one is
	 * made empty, closed to others, and checked (no bit for group or others, owned by this process's user) before a
	 * byte of the archive goes in, and checked again after; otherwise the archive stops (`wpcpm_people_archive_private`).
	 * The documents first, the manifest last, so a manifest says the files beside it are whole.
	 *
	 * What `archive_build()` reads is the archive; see there. Nothing is written on the site but the Airtable
	 * client's own two keys (its schema cache, and its backoff option when Airtable answers 429): no option, no post,
	 * no meta, no account, no email, no Airtable write, and no record comment is read. It asks neither `ready()` nor
	 * `may_write()`: it writes nothing on the site, so no fill need be fresh, and it is written from the live site, on
	 * the product owner's word, where `may_write()` refuses.
	 *
	 * @param WPCPM_Airtable $airtable The client.
	 * @param string         $path     The manifest's file. `-` is refused here: the command pipes a whole archive.
	 * @param array          $options  `part_bytes` (int, default `PART_BYTES`). `held` is refused: the held columns go
	 *                                 to standard output only, through the command.
	 * @return array|WP_Error The manifest (`archive_build()`'s, each table also naming its `files`, each `name`,
	 *                        `sha256`, `bytes`), or `wpcpm_import_save_folder`, `wpcpm_import_save_place`,
	 *                        `wpcpm_people_archive_exists`, `wpcpm_people_archive_private`, `wpcpm_import_save_write`,
	 *                        `wpcpm_people_archive_held_place` (the `held` option),
	 *                        `archive_build()`'s refusal, or the client's.
	 */
	public static function archive( WPCPM_Airtable $airtable, $path, array $options = array() ) {
		// Held text is never left in a file the site can reach: only the command's standard output carries it.
		if ( ! empty( $options['held'] ) ) {
			return self::held_place_refusal();
		}

		$path  = self::expanded( $path );
		$bytes = isset( $options['part_bytes'] ) && is_numeric( $options['part_bytes'] ) && (int) $options['part_bytes'] > 0 ? (int) $options['part_bytes'] : self::PART_BYTES;

		if ( '-' === $path ) {
			return new WP_Error( 'wpcpm_people_archive_pipe', __( 'An archive for standard output is written by the command, with --archive=-.', 'wpcredits-program-manager' ) );
		}

		$folder = '' !== $path ? realpath( dirname( $path ) ) : false;

		if ( false === $folder || ! is_dir( $folder ) || is_dir( $path ) ) {
			return new WP_Error( 'wpcpm_import_save_folder', __( 'That folder does not exist. Make it first, for your account alone.', 'wpcredits-program-manager' ) );
		}

		$name = basename( $path );

		if ( self::in_repository_or_site( $folder ) ) {
			return self::place_refusal();
		}

		// The manifest and every name a document of this archive could take: a link at any of them would put a file
		// wherever it points; a file at any of them would be written over, or left stale beside a new manifest.
		$taken = self::archive_names_taken( $folder, $name );

		if ( 'link' === $taken ) {
			return self::place_refusal();
		}

		if ( 'file' === $taken ) {
			return self::exists_refusal();
		}

		$built = self::archive_build( $airtable );

		if ( is_wp_error( $built ) ) {
			return $built;
		}

		$manifest = $built['manifest'];
		$writes   = array();

		foreach ( self::ARCHIVE_TABLES as $table ) {
			$parts = self::parts( $built['pieces'][ $table ], $bytes );

			$manifest['tables'][ $table ]['files'] = array();

			foreach ( $parts as $at => $text ) {
				$file = $name . '.' . $table . ( count( $parts ) > 1 ? '.' . ( $at + 1 ) : '' ) . '.json';

				$manifest['tables'][ $table ]['files'][] = array(
					'name'   => $file,
					'sha256' => hash( 'sha256', $text ),
					'bytes'  => strlen( $text ),
				);

				$writes[ $file ] = $text;
			}

			unset( $built['pieces'][ $table ] );
		}

		// The manifest last: it is written only once every document beside it is whole.
		$writes[ $name ] = (string) wp_json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n";

		foreach ( $writes as $file => $text ) {
			$written = self::write_private( $folder . '/' . $file, $text );

			if ( is_wp_error( $written ) ) {
				return $written;
			}

			unset( $writes[ $file ] );
		}

		return $manifest;
	}

	/**
	 * Whether the manifest's name, or a name a document of its archive could take (`<name>.<table>.json` or
	 * `<name>.<table>.<n>.json`), is taken in the folder: by a link, or by anything else.
	 *
	 * @param string $folder The folder, a real path.
	 * @param string $name   The manifest's file name.
	 * @return string `link`, `file`, or '' when every name is free.
	 */
	private static function archive_names_taken( $folder, $name ) {
		$pattern = '/\A' . preg_quote( $name, '/' ) . '\.(' . implode( '|', self::ARCHIVE_TABLES ) . ')(\.[0-9]+)?\.json\z/';
		$found   = '';
		$listed  = scandir( $folder );

		foreach ( array_merge( array( $name ), is_array( $listed ) ? $listed : array() ) as $entry ) {
			if ( $entry !== $name && ! preg_match( $pattern, (string) $entry ) ) {
				continue;
			}

			if ( is_link( $folder . '/' . $entry ) ) {
				return 'link';
			}

			if ( file_exists( $folder . '/' . $entry ) ) {
				$found = 'file';
			}
		}

		return $found;
	}

	/**
	 * What the archive holds, read and encoded, with nothing written: the documents as encoded rows, and the
	 * manifest. Each document maps a record ID to its row (`id`, `createdTime`, `fields`), and each attachment, in
	 * any cell, is kept as its ID, file name, size and type alone (`cells_without_links()`): no link, and no file's
	 * bytes, since the base has no Lessons file column (the controller's ruling of 27 November 2026).
	 *
	 * - `lessons`: every Lessons row, paged to the end.
	 * - `reports_columns`: the DELETED and grade columns (`REPORTS_GONE`) of every Students Reports row that holds one.
	 * - `mentors_feedback`: three feedback lookups (`MENTORS_FEEDBACK`) of every Mentors row that holds one.
	 * - `tutors_phones`: the two phone columns (`TUTORS_PHONES`) of every Tutors row that holds one.
	 * - `mentors_archived`: the Mentors rows `plan()` plans for the archive, exactly (`is_archived_status()`).
	 * - `students_duplicated`, `reports_duplicated`: the Students and Students Reports rows whose Status is
	 *   exactly "Duplicated", trimmed.
	 * - `feedback_unmatched`: the Feedback rows whose Email, trimmed and lowercased, is no address of a Students or
	 *   Students Reports row that is not Duplicated (the fill places no Duplicated row), an empty one among them.
	 * - `snapshots`: every Post-Grad Snapshots row.
	 *
	 * The columns of a table (`archived_columns()`): every column of the base's schema, read fresh for the archive,
	 * less the `HELD` ones, less Feedback's and Lessons' free text by its type, less every certificate code column,
	 * every column whose name holds "password", the Students Reports form links and the Mentors lookup of held text.
	 * A request always names its fields, so with no schema, or a table of the archive missing from it, nothing is
	 * read and the archive is refused; a table left with no column to ask (the Tutors with no phone column) is not
	 * asked at all. Every text that is not valid UTF-8 is replaced and counted per document (`repaired`).
	 *
	 * With `$held` true the held columns are left in, for each table: the `HELD` ones, Feedback's and Lessons' free text,
	 * the Mentors lookup of held text and every column `held_sources()` or `derived_held()` marks. A certificate code
	 * column, a column whose name holds "password", a form link and the shared view's link are never left in. The
	 * manifest's `held` is then its other line, and each table names `held_columns`: how many of its columns it asks
	 * that it would not ask without `$held`, a count and no name.
	 *
	 * @param WPCPM_Airtable $airtable The client.
	 * @param bool           $held     Whether the held columns are left in.
	 * @return array|WP_Error `manifest` (`v`, `read`: when the reading began, `held`: the line, `tables`: table =>
	 *                        `rows`, `attachments` (attachment cells), `columns` (how many asked), `repaired`,
	 *                        `sha256` and `bytes` of the document as encoded), `pieces` (table => one encoded
	 *                        `"record":row` piece per row, joined by `parts()`), or `wpcpm_people_archive_columns`, or
	 *                        the client's refusal.
	 */
	private static function archive_build( WPCPM_Airtable $airtable, $held = false ) {
		$began  = time();
		$fresh  = $airtable->fetch_schema();
		$schema = is_array( $fresh ) ? $fresh : array();
		$ids    = array(
			'lessons'   => self::LESSONS_TABLE,
			'students'  => (string) WPCPM_Settings::get_value( WPCPM_People_Fill::TABLES['students'], '' ),
			'reports'   => (string) WPCPM_Settings::get_value( WPCPM_People_Fill::TABLES['reports'], '' ),
			'feedback'  => (string) WPCPM_Settings::get_value( WPCPM_People_Fill::TABLES['feedback'], '' ),
			'mentors'   => (string) WPCPM_Settings::get_value( WPCPM_People_Fill::TABLES['mentors'], '' ),
			'tutors'    => self::TUTORS_TABLE,
			'snapshots' => self::SNAPSHOTS_TABLE,
		);
		$asked  = array();
		$plain  = array();

		foreach ( $ids as $key => $id ) {
			if ( '' === $id || ! isset( $schema[ $id ]['columns'] ) || ! is_array( $schema[ $id ]['columns'] ) ) {
				return new WP_Error( 'wpcpm_people_archive_columns', __( 'The base\'s columns could not be read for every table of the archive, so nothing was read or written. Run the command again.', 'wpcredits-program-manager' ) );
			}
		}

		$held_sources = self::held_sources( $schema, $ids );

		foreach ( $ids as $key => $id ) {
			$names = isset( $schema[ $id ]['ids'] ) && is_array( $schema[ $id ]['ids'] ) ? $schema[ $id ]['ids'] : array();

			$plain[ $key ] = self::archived_columns( $key, $schema[ $id ]['columns'], $names, $held_sources, $id );
			$asked[ $key ] = $held ? self::archived_columns( $key, $schema[ $id ]['columns'], $names, $held_sources, $id, true ) : $plain[ $key ];
		}

		$read = array();

		foreach ( $ids as $key => $id ) {
			$read[ $key ] = array();

			// A request that names no fields is answered with every column, the held ones among them.
			if ( array() === $asked[ $key ] ) {
				continue;
			}

			$rows = $airtable->fetch_all( $id, array( 'fields' => $asked[ $key ] ) );

			if ( is_wp_error( $rows ) ) {
				return $rows;
			}

			$read[ $key ] = self::kept_rows( $rows, $asked[ $key ] );
			unset( $rows );
		}

		$columns = WPCPM_People_Fill::COLUMNS;
		$known   = array();

		foreach ( array( 'students', 'reports' ) as $key ) {
			foreach ( $read[ $key ] as $row ) {
				$address = self::lower( self::text( $row['fields'], $columns[ $key ]['email'] ) );

				// A Duplicated row makes no enrollment, so its address holds no student's Feedback row.
				if ( '' !== $address && self::STATUS_DUPLICATED !== self::text( $row['fields'], $columns[ $key ]['status'] ) ) {
					$known[ $address ] = true;
				}
			}
		}

		$docs = array_fill_keys( self::ARCHIVE_TABLES, array() );

		$docs['lessons']   = $read['lessons'];
		$docs['snapshots'] = $read['snapshots'];

		foreach ( $read['tutors'] as $record_id => $row ) {
			if ( array() !== $row['fields'] ) {
				$docs['tutors_phones'][ $record_id ] = $row;
			}
		}

		// The named columns the base still has: a part of the whole read, never a request of their own.
		$named = array(
			'reports_columns'  => array( 'reports', array_values( array_intersect( self::REPORTS_GONE, $asked['reports'] ) ), array_values( array_intersect( self::REPORTS_GONE, $plain['reports'] ) ) ),
			'mentors_feedback' => array( 'mentors', array_values( array_intersect( self::MENTORS_FEEDBACK, $asked['mentors'] ) ), array_values( array_intersect( self::MENTORS_FEEDBACK, $plain['mentors'] ) ) ),
		);

		foreach ( $named as $doc => $source ) {
			$want = array_flip( $source[1] );

			foreach ( $read[ $source[0] ] as $record_id => $row ) {
				$cells = array_intersect_key( $row['fields'], $want );

				if ( array() !== $cells ) {
					$docs[ $doc ][ $record_id ] = array_merge( $row, array( 'fields' => $cells ) );
				}
			}
		}

		foreach ( $read['mentors'] as $record_id => $row ) {
			if ( self::is_archived_status( self::text( $row['fields'], $columns['mentors']['status'] ) ) ) {
				$docs['mentors_archived'][ $record_id ] = $row;
			}
		}

		$duplicated = array(
			'students' => 'students_duplicated',
			'reports'  => 'reports_duplicated',
		);

		foreach ( $duplicated as $key => $doc ) {
			foreach ( $read[ $key ] as $record_id => $row ) {
				if ( self::STATUS_DUPLICATED === self::text( $row['fields'], $columns[ $key ]['status'] ) ) {
					$docs[ $doc ][ $record_id ] = $row;
				}
			}
		}

		foreach ( $read['feedback'] as $record_id => $row ) {
			if ( ! isset( $known[ self::lower( self::text( $row['fields'], $columns['feedback']['email'] ) ) ] ) ) {
				$docs['feedback_unmatched'][ $record_id ] = $row;
			}
		}

		unset( $read, $known );

		$manifest = array(
			'v'      => self::VERSION,
			'read'   => $began,
			'held'   => $held ? self::ARCHIVE_HELD_IN_LINE : self::ARCHIVE_HELD_LINE,
			'tables' => array(),
		);
		$pieces   = array();
		$sources  = array(
			'lessons'             => 'lessons',
			'reports_columns'     => 'reports',
			'mentors_feedback'    => 'mentors',
			'tutors_phones'       => 'tutors',
			'mentors_archived'    => 'mentors',
			'students_duplicated' => 'students',
			'reports_duplicated'  => 'reports',
			'feedback_unmatched'  => 'feedback',
			'snapshots'           => 'snapshots',
		);

		foreach ( self::ARCHIVE_TABLES as $table ) {
			$cells_kept       = 0;
			$repaired         = 0;
			$pieces[ $table ] = array();

			foreach ( $docs[ $table ] as $record_id => $row ) {
				foreach ( $row['fields'] as $cell ) {
					$cells_kept += self::holds_attachment( $cell ) ? 1 : 0;
				}

				$row['fields'] = self::cells_without_links( $row['fields'] );
				$repaired     += self::invalid_texts( $row );
				$piece         = wp_json_encode( array( (string) $record_id => $row ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE );

				$pieces[ $table ][] = substr( (string) $piece, 1, -1 );
			}

			unset( $docs[ $table ] );

			$whole = '{' . implode( ',', $pieces[ $table ] ) . '}';

			$columns_asked = count( isset( $named[ $table ] ) ? $named[ $table ][1] : $asked[ $sources[ $table ] ] );

			$manifest['tables'][ $table ] = array(
				'rows'        => count( $pieces[ $table ] ),
				'attachments' => $cells_kept,
				'columns'     => $columns_asked,
			);

			if ( $held ) {
				$manifest['tables'][ $table ]['held_columns'] = $columns_asked - count( isset( $named[ $table ] ) ? $named[ $table ][2] : $plain[ $sources[ $table ] ] );
			}

			$manifest['tables'][ $table ] += array(
				'repaired' => $repaired,
				'sha256'   => hash( 'sha256', $whole ),
				'bytes'    => strlen( $whole ),
			);
			unset( $whole );
		}

		return array(
			'manifest' => $manifest,
			'pieces'   => $pieces,
		);
	}

	/**
	 * The columns the archive asks of one table, from the base's fresh schema: every column, each once, less what is
	 * never asked for. That is the table's `HELD` columns and every certificate code column (`allowed()`); for
	 * Feedback and Lessons every column whose type is free text (`HELD_BY_TYPE`), whatever its name; every column
	 * whose name holds "password", in any letter case; the Students Reports form links (`FORM_LINKS`); and the
	 * Mentors lookup of held text (`HELD_LOOKUP`) and link to a shared Airtable view (`VIEW_LINK`); and in any table a
	 * column held by `held_sources()`, or derived from a held column (`derived_held()`): a lookup or a rollup of one,
	 * or with no source named, a formula over one, or with no list of what it reads (section 11, item 167). For the
	 * Tutors, only their two phone columns.
	 *
	 * @param string $key          The table's key in the archive's read.
	 * @param array  $columns      The schema's columns of the table: name => `type`, `options`.
	 * @param array  $field_names  The table's field ID => name, from the schema.
	 * @param array  $held_sources `held_sources()`'s answer.
	 * @param string $table_id     The table's ID in the base.
	 * @param bool   $held         Whether the held columns are left in: then only a certificate code column, a column
	 *                             whose name holds "password", a form link and the shared view's link are left out.
	 * @return string[]
	 */
	private static function archived_columns( $key, array $columns, array $field_names = array(), array $held_sources = array(), $table_id = '', $held = false ) {
		$names    = array_map( 'strval', array_keys( $columns ) );
		$held_ids = array();

		foreach ( $field_names as $field_id => $field_name ) {
			$held_ids[ (string) $field_name ] = (string) $field_id;
		}

		if ( 'tutors' === $key ) {
			$names = array_values( array_intersect( self::TUTORS_PHONES, $names ) );
		}

		$out = array();

		foreach ( self::allowed( $key, $names, $held ) as $name ) {
			$type = isset( $columns[ $name ]['type'] ) ? (string) $columns[ $name ]['type'] : '';

			if ( ! $held && isset( self::HELD_BY_TYPE[ $key ] ) && in_array( $type, self::HELD_BY_TYPE[ $key ], true ) ) {
				continue;
			}

			if ( false !== stripos( $name, self::PASSWORD_WORD ) || ( 'reports' === $key && in_array( $name, self::FORM_LINKS, true ) ) || ( 'mentors' === $key && self::VIEW_LINK === $name ) || ( ! $held && 'mentors' === $key && self::HELD_LOOKUP === $name ) ) {
				continue;
			}

			if ( ! $held && ( isset( $held_ids[ $name ], $held_sources[ (string) $table_id ][ $held_ids[ $name ] ] ) || ( isset( $columns[ $name ] ) && is_array( $columns[ $name ] ) && self::derived_held( $columns[ $name ], $columns, $field_names, $held_sources, $table_id ) ) ) ) {
				continue;
			}

			$out[] = $name;
		}

		return $out;
	}

	/**
	 * The held fields of the base, by table: table ID => field ID => true, for every table of the base. A column of
	 * a table the archive reads is held when it is `HELD` there, or free text of a table held by type
	 * (`HELD_BY_TYPE`); a column of any table is held when it is derived from a held column (`derived_held()`), so
	 * held text looked up through a table the archive does not read is seen too. Held spreads: the set is worked out again until a pass adds nothing, at most once
	 * per column, so a lookup of a lookup, a formula over a lookup, a lookup of a formula and a rollup over either of
	 * a held column are held too.
	 *
	 * @param array $schema The schema: table ID => `columns`, `ids` (field ID => name).
	 * @param array $ids    The archive's table key => table ID.
	 * @return array
	 */
	private static function held_sources( array $schema, array $ids ) {
		$held   = array();
		$tables = array();
		$bound  = 1;

		// Every table of the base takes part in the spread, so held text looked up through a table the archive does
		// not read is still seen; only the archive's own tables name what is held to begin with.
		foreach ( $schema as $id => $table ) {
			$table = is_array( $table ) ? $table : array();

			$tables[ (string) $id ] = array(
				'columns' => isset( $table['columns'] ) && is_array( $table['columns'] ) ? $table['columns'] : array(),
				'ids'     => isset( $table['ids'] ) && is_array( $table['ids'] ) ? $table['ids'] : array(),
			);

			$bound += count( $tables[ (string) $id ]['ids'] );
		}

		foreach ( $ids as $key => $id ) {
			$names = isset( WPCPM_People_Fill::HELD[ $key ] ) ? WPCPM_People_Fill::HELD[ $key ] : array();
			$table = isset( $tables[ (string) $id ] ) ? $tables[ (string) $id ] : array(
				'columns' => array(),
				'ids'     => array(),
			);

			foreach ( $table['ids'] as $field_id => $name ) {
				$type = isset( $table['columns'][ $name ]['type'] ) ? (string) $table['columns'][ $name ]['type'] : '';

				if ( in_array( $name, $names, true ) || ( isset( self::HELD_BY_TYPE[ $key ] ) && in_array( $type, self::HELD_BY_TYPE[ $key ], true ) ) ) {
					$held[ (string) $id ][ (string) $field_id ] = true;
				}
			}
		}

		// Each pass that adds anything adds at least one column, so there are never more passes than columns.
		for ( $pass = 0; $pass < $bound; $pass++ ) {
			$added = false;

			foreach ( $tables as $id => $table ) {
				foreach ( $table['ids'] as $field_id => $name ) {
					if ( isset( $held[ $id ][ (string) $field_id ] ) || ! isset( $table['columns'][ $name ] ) || ! is_array( $table['columns'][ $name ] ) ) {
						continue;
					}

					if ( self::derived_held( $table['columns'][ $name ], $table['columns'], $table['ids'], $held, $id ) ) {
						$held[ $id ][ (string) $field_id ] = true;
						$added                             = true;
					}
				}
			}

			if ( ! $added ) {
				break;
			}
		}

		return $held;
	}

	/**
	 * Whether a derived column reads held text, by `held_sources()`'s answer so far.
	 *
	 * - A lookup or a rollup (`multipleLookupValues`, `rollup`) with no source field named is held. One whose source
	 *   (`fieldIdInLinkedTable`) is held in the table its link (`LINK_OPTION`, a column of the same table) links to
	 *   (`linkedTableId`) is held; where that link cannot be named, the source is held when it is held in any table,
	 *   the safe side. A rollup is held too when its `referencedFieldIds`, if it has them, name a held column of that
	 *   table (or of any, where the link cannot be named). A lookup into a table the archive does not read is held
	 *   when its source there is derived from a held column: the spread runs over every table of the base.
	 * - A formula, or a text Airtable's AI writes from other columns (`aiText`), is held when its `referencedFieldIds`
	 *   name a held column of its own table, or when it has no such list at all; a list that is there and empty is a
	 *   formula over no column, and is not held.
	 * - A button is held: its link is worked out from other columns, and the schema does not name them.
	 * - Any other column is not.
	 *
	 * @param array  $column       The column: `type`, `options`.
	 * @param array  $columns      Its table's columns: name => `type`, `options`.
	 * @param array  $field_names  Its table's field ID => name.
	 * @param array  $held_sources The held fields so far: table ID => field ID => true.
	 * @param string $table_id     Its table's ID.
	 * @return bool
	 */
	private static function derived_held( array $column, array $columns, array $field_names, array $held_sources, $table_id ) {
		$type    = isset( $column['type'] ) ? (string) $column['type'] : '';
		$options = isset( $column['options'] ) && is_array( $column['options'] ) ? $column['options'] : array();
		$refs    = isset( $options['referencedFieldIds'] ) && is_array( $options['referencedFieldIds'] ) ? array_map( 'strval', $options['referencedFieldIds'] ) : null;

		// A button's link is worked out from other columns, and the schema does not say which: held, the safe side.
		if ( 'button' === $type ) {
			return true;
		}

		if ( in_array( $type, array( 'formula', 'aiText' ), true ) ) {
			if ( null === $refs ) {
				return true;
			}

			foreach ( $refs as $ref ) {
				if ( isset( $held_sources[ (string) $table_id ][ $ref ] ) ) {
					return true;
				}
			}

			return false;
		}

		if ( ! in_array( $type, array( 'multipleLookupValues', 'rollup' ), true ) ) {
			return false;
		}

		$source = isset( $options['fieldIdInLinkedTable'] ) && is_string( $options['fieldIdInLinkedTable'] ) ? $options['fieldIdInLinkedTable'] : '';

		if ( '' === $source ) {
			return true;
		}

		$read = array( $source );

		if ( 'rollup' === $type && null !== $refs ) {
			$read = array_merge( $read, $refs );
		}

		$link         = isset( $options[ self::LINK_OPTION ] ) && is_string( $options[ self::LINK_OPTION ] ) ? $options[ self::LINK_OPTION ] : '';
		$link_name    = '' !== $link && isset( $field_names[ $link ] ) ? (string) $field_names[ $link ] : '';
		$link_options = '' !== $link_name && isset( $columns[ $link_name ]['options'] ) && is_array( $columns[ $link_name ]['options'] ) ? $columns[ $link_name ]['options'] : array();
		$linked       = isset( $link_options['linkedTableId'] ) && is_string( $link_options['linkedTableId'] ) ? $link_options['linkedTableId'] : '';
		$in           = '' !== $linked ? array( isset( $held_sources[ $linked ] ) ? $held_sources[ $linked ] : array() ) : $held_sources;

		foreach ( $in as $fields ) {
			foreach ( $read as $field_id ) {
				if ( isset( $fields[ $field_id ] ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * How many texts in a value are not valid UTF-8: the encoder replaces each, and the manifest counts them.
	 *
	 * @param mixed $value A row, a cell, or a part of one.
	 * @return int
	 */
	private static function invalid_texts( $value ) {
		if ( is_string( $value ) ) {
			return 1 === preg_match( '//u', $value ) ? 0 : 1;
		}

		$count = 0;

		foreach ( is_array( $value ) ? $value : array() as $key => $item ) {
			$count += self::invalid_texts( $item ) + ( is_string( $key ) ? self::invalid_texts( $key ) : 0 );
		}

		return $count;
	}

	/**
	 * A document's rows joined into its parts: one part while the whole fits `$bytes`, else as few rows as fit,
	 * each part a JSON object of its own, never a row split across two. A row larger than `$bytes` is a part alone.
	 * One part is the whole document, byte for byte as the manifest hashed it.
	 *
	 * @param string[] $pieces One encoded `"record":row` piece per row.
	 * @param int      $bytes  The most bytes a part should hold.
	 * @return string[]
	 */
	private static function parts( array $pieces, $bytes ) {
		$parts = array();
		$open  = array();
		$size  = 2;

		foreach ( $pieces as $piece ) {
			$add = strlen( $piece ) + ( array() === $open ? 0 : 1 );

			if ( array() !== $open && $size + $add > $bytes ) {
				$parts[] = '{' . implode( ',', $open ) . '}';
				$open    = array();
				$size    = 2;
				$add     = strlen( $piece );
			}

			$open[] = $piece;
			$size  += $add;
		}

		$parts[] = '{' . implode( ',', $open ) . '}';

		return $parts;
	}

	/**
	 * One new file of personal data, its owner's alone or not written at all. It is made empty with an exclusive
	 * create under a closed umask (so it has no bit for group or others from its first instant, and the create fails
	 * on a file or a link already there, so nothing is written over or through), closed to others again by chmod,
	 * and checked through its open handle: no bit for group or others, and owned by this process's user. Only then
	 * is the text written, and the file checked again before it is closed. A file that fails a check is removed (it is this run's own, and holds
	 * nothing yet, or what may not sit open) and the archive stops; so is one whose write stops short or whose close
	 * fails (`wpcpm_import_save_write`), so the next run at its name is not refused.
	 *
	 * `save()` makes its file here too, with the refusals of a saved read (`$kind` `read`).
	 *
	 * @param string $target The file.
	 * @param string $text   What it holds.
	 * @param string $kind   `archive` (the default) or `read`: whose refusals are answered.
	 * @return true|WP_Error `wpcpm_people_archive_exists`, `wpcpm_people_archive_private` or `wpcpm_import_save_write`;
	 *                       for a read `wpcpm_import_save_exists` and `wpcpm_import_save_private` in their place.
	 */
	private static function write_private( $target, $text, $kind = 'archive' ) {
		$read = 'read' === $kind;

		if ( is_link( $target ) ) {
			return self::place_refusal();
		}

		if ( file_exists( $target ) ) {
			return $read ? self::save_exists_refusal() : self::exists_refusal();
		}

		self::at( 'create', $target );

		// Made under a closed umask, so the file has no bit for group or others from its first instant: a handle
		// opened on it then would read what is written later. The chmod below is the second guard.
		$mask   = umask( 0077 );
		$handle = fopen( $target, 'xb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- A new local file the operator named on the command line, outside the site; "x" never opens one that exists.
		umask( $mask );

		if ( false === $handle ) {
			// The exclusive create fails on anything that appeared at the name since the check above. What PHP
			// remembers of the name from that check is dropped first, so the look is a new one.
			clearstatcache( true, $target );

			if ( file_exists( $target ) || is_link( $target ) ) {
				return $read ? self::save_exists_refusal() : self::exists_refusal();
			}

			return new WP_Error( 'wpcpm_import_save_write', __( 'The file could not be written.', 'wpcredits-program-manager' ) );
		}

		self::at( 'created', $target );

		if ( ! call_user_func( self::$chmod, $target, 0600 ) || ! self::is_private( $handle ) ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- The handle opened above.
			unlink( $target ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- This run's own new, empty file, made a moment ago by the exclusive create, which could not be made private.

			return $read ? self::save_private_refusal() : self::private_refusal( $target );
		}

		self::at( 'write', $target );

		$written = call_user_func( self::$fwrite, $handle, $text );
		$private = self::is_private( $handle );
		$closed  = call_user_func( self::$fclose, $handle );

		if ( ! $private ) {
			unlink( $target ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- This run's own file, open to others since it was checked: personal data may not sit there.

			return $read ? self::save_private_refusal() : self::private_refusal( $target );
		}

		if ( strlen( $text ) !== $written || ! $closed ) {
			unlink( $target ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- This run's own file, half written: left there, it would hold part of a read and refuse the next run at its name.

			return new WP_Error( 'wpcpm_import_save_write', __( 'The file could not be written.', 'wpcredits-program-manager' ) );
		}

		return true;
	}

	/**
	 * Whether the file behind an open handle is its owner's alone, read from the handle itself (`fstat()`), so a
	 * file put at the name in its place cannot pass for it: no permission bit for group or others, and owned by
	 * this process's user. Where the process's user cannot be read (no `posix_geteuid()`), the mode alone decides.
	 *
	 * @phpstan-impure It reads the file's mode and owner each time: they can change between two looks.
	 *
	 * @param resource $handle The file, open.
	 * @return bool
	 */
	private static function is_private( $handle ) {
		$stat = fstat( $handle );

		if ( ! is_array( $stat ) || ! isset( $stat['mode'], $stat['uid'] ) || 0 !== ( (int) $stat['mode'] & 0077 ) ) {
			return false;
		}

		$user = null !== self::$process_user ? call_user_func( self::$process_user ) : ( function_exists( 'posix_geteuid' ) ? posix_geteuid() : null );

		return null === $user || (int) $user === (int) $stat['uid'];
	}

	/**
	 * Run a suite's hook at a step of `write_private()`, when one is set: `create` (before the exclusive create),
	 * `created` (right after it), `write` (before the text goes in).
	 *
	 * @param string $stage  The step.
	 * @param string $target The file.
	 */
	private static function at( $stage, $target ) {
		if ( null !== self::$hook ) {
			call_user_func( self::$hook, $stage, $target );
		}
	}

	/**
	 * The refusal of an archive whose file could not be made its owner's alone, naming that file of the archive.
	 *
	 * @param string $target The file.
	 * @return WP_Error `wpcpm_people_archive_private`.
	 */
	private static function private_refusal( $target ) {
		/* translators: %s: the archive's own file name. */
		return new WP_Error( 'wpcpm_people_archive_private', sprintf( __( 'The archive\'s file %s could not be made private to your account, so the archive stopped.', 'wpcredits-program-manager' ), basename( $target ) ) );
	}

	/**
	 * The refusal of a saved read whose file could not be made its owner's alone; the file is removed.
	 *
	 * @return WP_Error `wpcpm_import_save_private`.
	 */
	private static function save_private_refusal() {
		return new WP_Error( 'wpcpm_import_save_private', __( 'The file could not be made private to your account, so the read was not saved.', 'wpcredits-program-manager' ) );
	}

	/**
	 * The refusal of an archive that would write over files of an archive.
	 *
	 * @return WP_Error `wpcpm_people_archive_exists`.
	 */
	private static function exists_refusal() {
		return new WP_Error( 'wpcpm_people_archive_exists', __( 'Files of an archive already sit at this path. Name a new file.', 'wpcredits-program-manager' ) );
	}

	/**
	 * The refusal of a file that would sit in a repository or on the site, `save()`'s own.
	 *
	 * @return WP_Error `wpcpm_import_save_place`.
	 */
	private static function place_refusal() {
		return new WP_Error( 'wpcpm_import_save_place', __( 'That file would sit in a repository or on the site. Save it under ~/Projects/wpcredits-airtable-exit/ instead.', 'wpcredits-program-manager' ) );
	}

	/**
	 * The refusal of the held columns while the site's privacy tools are not loaded: nothing is read.
	 *
	 * @return WP_Error `wpcpm_people_archive_held`.
	 */
	private static function held_refusal() {
		return new WP_Error( 'wpcpm_people_archive_held', __( 'The held columns come with the site\'s privacy tools, which are not loaded here, so nothing was read.', 'wpcredits-program-manager' ) );
	}

	/**
	 * The refusal of the held columns for any file: held text is never left on a disk the site can reach.
	 *
	 * @return WP_Error `wpcpm_people_archive_held_place`.
	 */
	private static function held_place_refusal() {
		return new WP_Error( 'wpcpm_people_archive_held_place', __( 'The held columns go to standard output only: use --archive=- --held.', 'wpcredits-program-manager' ) );
	}

	/**
	 * Whether a Mentors row of this Status goes to the archive: any Status but Vetted - positive, which becomes an
	 * application, and Active and Inactive, which the fill carries. The one rule of `plan()`'s `archived_mentors`
	 * and of the archive's `mentors_archived`, so the archive holds exactly the rows the plan archives.
	 *
	 * @param string $status The row's Status, trimmed.
	 * @return bool
	 */
	private static function is_archived_status( $status ) {
		return self::STATUS_VETTED !== $status && ! in_array( $status, self::STATUS_CARRIED, true );
	}

	/**
	 * The archive's lines for the operator: per document its rows and attachment cells, numbers only, never a
	 * row's content, a name, an address or a file's name.
	 *
	 * @param array $manifest What `archive()` or `archive_build()` answered.
	 * @param bool  $held     Whether the archive keeps the held columns.
	 * @return string[]
	 */
	private static function archive_lines( array $manifest, $held = false ) {
		$lines = array();

		foreach ( isset( $manifest['tables'] ) && is_array( $manifest['tables'] ) ? $manifest['tables'] : array() as $table => $facts ) {
			$lines[] = sprintf(
				/* translators: 1: a document of the archive, 2: its rows, 3: its attachment cells; each a count with its words. */
				__( '%1$s: %2$s, %3$s.', 'wpcredits-program-manager' ),
				(string) $table,
				/* translators: %d: how many rows. */
				sprintf( _n( '%d row', '%d rows', (int) $facts['rows'], 'wpcredits-program-manager' ), (int) $facts['rows'] ),
				/* translators: %d: how many cells. */
				sprintf( _n( '%d attachment cell, kept without its file', '%d attachment cells, kept without their files', (int) $facts['attachments'], 'wpcredits-program-manager' ), (int) $facts['attachments'] )
			);
		}

		$lines[] = $held ? __( 'Held columns are in this archive.', 'wpcredits-program-manager' ) : __( 'Held columns are not in this archive; they come with release 2.', 'wpcredits-program-manager' );

		return $lines;
	}

	/**
	 * The body of `wp wpcredits people_import`: its whole logic, the `WPCPM_CLI` method being two lines.
	 *
	 * Options: `--dry-run`, `--since-last`, `--files`, `--save=<file>` (`-` for standard output), `--from=<file>`,
	 * `--yes`, `--archive=<file>` (`-` for standard output), `--held` (with `--archive=-` alone), `--skip-comments`
	 * and `--comments-only`; any other is refused before anything is read. `--archive` is a run of its own
	 * (`archive_command()`): every other option is refused beside it, and it asks neither `ready()` nor
	 * `may_write()`, since it writes nothing on the site, so it runs in site mode too. A dry run, and a run piped
	 * with `--save=-`, read and plan, ask for no fill and write nothing. A write run asks `may_write()` first (in
	 * site mode it stops there, before any read; elsewhere, the live site included, it goes on), then `ready()`:
	 * before the read for a read of Airtable, after it for a saved read. Without `--yes` a write run prints the
	 * summary and stops. `--save=-` is handled before `save()`: the read goes to standard output and every line to
	 * standard error. Only `summary()` and counts are printed, never the
	 * plan itself, a name, an address, a file's name or a record ID.
	 *
	 * **Record comments.** A run that writes with `--yes` and the privacy tools loaded reads, after the summary and
	 * before anything is written, the comments of each row of its read that maps to a record (so `--since-last`
	 * reads those of the changed rows alone), unless `--skip-comments`, and a read from a saved file reads none. A
	 * 404 is counted; a 401 or 403 stops the run with the scope sentence and any other error of the client stops it
	 * as it came, with nothing written. `--comments-only` is a run of its own,
	 * with `--yes` alone: it reads no table, takes every row the site's records hold, and is the one run allowed in
	 * site mode, under the freeze or with the setting off.
	 *
	 * @param array               $args       Positional arguments; none is read.
	 * @param array               $assoc_args The options.
	 * @param WPCPM_Airtable|null $client     The client; a new one from the settings when none is given, made only
	 *                                        for a read of Airtable.
	 */
	public static function command( array $args, array $assoc_args, $client = null ): void {
		unset( $args );

		foreach ( array_keys( $assoc_args ) as $option ) {
			if ( ! in_array( (string) $option, self::OPTIONS, true ) ) {
				/* translators: %s: an option's name. */
				WP_CLI::error( sprintf( __( 'The import has no option --%s.', 'wpcredits-program-manager' ), (string) $option ) );
			}
		}

		if ( array_key_exists( 'held', $assoc_args ) && false !== $assoc_args['held'] && ! array_key_exists( 'archive', $assoc_args ) ) {
			WP_CLI::error( __( '--held is for an archive. Run it with --archive=-.', 'wpcredits-program-manager' ) );
		}

		// An archive is a run of its own: it shares no step with a read, a plan or a write.
		// It reads the old base, as the comments run below does, so each opens the base when the site has closed it.
		if ( array_key_exists( 'archive', $assoc_args ) ) {
			WPCPM_Airtable::by_hand(
				static function () use ( $assoc_args, $client ) {
					self::archive_command( $assoc_args, $client );
				}
			);

			return;
		}

		// The record comments alone: a run of its own, the one run allowed in site mode.
		if ( ! empty( $assoc_args['comments-only'] ) ) {
			$done = WPCPM_Airtable::by_hand(
				static function () use ( $assoc_args, $client ) {
					return self::comments_only_command( $assoc_args, $client );
				}
			);

			if ( null !== $done ) {
				$last             = self::last_run();
				$last['comments'] = time();
				update_option( self::OPT_LAST, $last, false );

				WP_CLI::success( self::comment_lines( $done )[0] );
			}

			return;
		}

		if ( class_exists( 'WPCPM_People' ) && WPCPM_People::on_site() ) {
			self::stop_on( self::site_refusal() );
		}

		if ( isset( $assoc_args['save'] ) && ( ! is_string( $assoc_args['save'] ) || '' === trim( $assoc_args['save'] ) ) ) {
			WP_CLI::error( __( 'Name the file to save the read in, or - for standard output.', 'wpcredits-program-manager' ) );
		}

		$save  = isset( $assoc_args['save'] ) ? trim( (string) $assoc_args['save'] ) : '';
		$from  = isset( $assoc_args['from'] ) ? trim( (string) $assoc_args['from'] ) : '';
		$piped = '-' === $save;

		// On the live site a saved read leaves nothing on the server's disk (section 11, items 125 and 167).
		if ( '' !== $save && ! $piped && ! self::on_copy() ) {
			WP_CLI::error( __( 'On the live site the read goes to standard output only: use --save=-.', 'wpcredits-program-manager' ) );
		}

		$dry   = array_key_exists( 'dry-run', $assoc_args );
		$write = ! $dry;
		$since = ! empty( $assoc_args['since-last'] );

		if ( '' !== $save && $since ) {
			WP_CLI::error( __( 'A saved read is always whole. Run --save without --since-last.', 'wpcredits-program-manager' ) );
		}

		if ( $piped && ! $dry ) {
			WP_CLI::error( __( '--save=- is for a dry run. Add --dry-run.', 'wpcredits-program-manager' ) );
		}

		// On a copy, what refuses the file from its path alone refuses it before Airtable is read.
		if ( '' !== $save && ! $piped ) {
			self::stop_on( self::save_target( $save ) );
		}

		$files    = ! empty( $assoc_args['files'] );
		$airtable = null;
		$say      = static function ( $line ) use ( $piped ) {
			if ( $piped ) {
				self::to( 'err', $line );
			} else {
				WP_CLI::log( $line );
			}
		};

		if ( $write ) {
			$may = self::may_write();

			if ( is_wp_error( $may ) ) {
				WP_CLI::error( $may->get_error_message() );
			}

			if ( '' === $from ) {
				self::stop_on( self::ready( time() ) );
			}
		}

		// A saved read takes no client: the wrapper hands none for --from, and none is made here.
		if ( '' !== $from ) {
			$read = self::read_file( $from );
			$read = ! is_wp_error( $read ) && $since ? self::since_last( $read ) : $read;
		} else {
			$airtable = $client instanceof WPCPM_Airtable ? $client : new WPCPM_Airtable( WPCPM_Settings::get() );
			$read     = self::read( $airtable, array( 'since' => $since ) );
		}

		self::stop_on( $read );

		if ( $write && '' !== $from ) {
			self::stop_on( self::ready( (int) $read['read'], true ) );
		}

		if ( $piped ) {
			self::to( 'out', self::encoded( $read ) );
		} elseif ( '' !== $save ) {
			self::stop_on( self::save( $read, $save ) );

			/* translators: %s: a file's path. */
			$say( sprintf( __( 'The read is saved in %s, for your account alone.', 'wpcredits-program-manager' ), $save ) );
		}

		$plan = self::plan( $read );

		foreach ( self::summary( $plan ) as $line ) {
			$say( $line );
		}

		// Before apply() and before --yes is asked: a write with a link name unread would lose answers.
		if ( $write && $plan['counts']['links_unread'] > 0 ) {
			WP_CLI::error( self::links_refusal()->get_error_message() );
		}

		if ( $dry && class_exists( 'WPCPM_People_Privacy' ) ) {
			$notes = self::notes_plan( $read );
			$count = count( $notes['notes'] );
			/* translators: %d: how many note parts. */
			$say( sprintf( _n( '%d note to bring over from the Notes cells.', '%d notes to bring over from the Notes cells.', $count, 'wpcredits-program-manager' ), $count ) );
		}

		if ( ! $write || empty( $assoc_args['yes'] ) ) {
			if ( $files ) {
				$say( self::files_counted( $read ) );
			}

			if ( ! $write ) {
				if ( $piped ) {
					self::to( 'err', __( 'Dry run: nothing was written.', 'wpcredits-program-manager' ) );
				} else {
					WP_CLI::success( __( 'Dry run: nothing was written.', 'wpcredits-program-manager' ) );
				}
			} else {
				WP_CLI::log( __( 'Nothing was written. Run the command again with --yes to write it.', 'wpcredits-program-manager' ) );
			}

			return;
		}

		// The record comments, read before anything is written: a refusal leaves the site as it was.
		$comments = array(
			'comments' => array(),
			'gone'     => 0,
		);
		$skip     = ! empty( $assoc_args['skip-comments'] );
		$asked    = class_exists( 'WPCPM_People_Privacy' ) && ! $skip && $airtable instanceof WPCPM_Airtable;

		if ( $asked ) {
			$comments = self::read_comments( $airtable, self::rows_of_read( $read, self::record_map() ) );

			self::stop_on( $comments );
		}

		$done = self::apply( $plan );

		self::stop_on( $done );

		foreach ( self::written_lines( $done ) as $line ) {
			WP_CLI::log( $line );
		}

		if ( $files ) {
			foreach ( self::files_written( $read ) as $line ) {
				WP_CLI::log( $line );
			}
		}

		if ( $done['failed'] > 0 ) {
			// What was seen is kept back, so a row that failed is read as changed by the next --since-last.
			WP_CLI::error(
				sprintf(
					/* translators: %s: how many applications could not be written, as a sentence. */
					__( 'Not everything was written: run the command again to write the rest. %s', 'wpcredits-program-manager' ),
					/* translators: %d: how many applications. */
					sprintf( _n( '%d application could not be written.', '%d applications could not be written.', $done['failed'], 'wpcredits-program-manager' ), $done['failed'] )
				)
			);
		}

		$brought                  = self::bring( $read, $comments['comments'] );
		$brought['comments_gone'] = $comments['gone'];

		if ( class_exists( 'WPCPM_People_Privacy' ) ) {
			foreach ( self::notes_lines( $brought ) as $line ) {
				WP_CLI::log( $line );
			}

			foreach ( $asked ? self::comment_lines( $brought ) : array() as $line ) {
				WP_CLI::log( $line );
			}

			if ( $skip ) {
				WP_CLI::log( __( 'The record comments were not read (--skip-comments). A later run without it brings them over, and nothing else twice.', 'wpcredits-program-manager' ) );
			}
		}

		if ( $brought['failed'] > 0 ) {
			WP_CLI::error( self::notes_failed_sentence( $brought['failed'] ) );
		}

		// Both stamps are the run's end; the comments' only when every row's comments were read.
		$last             = self::last_run();
		$last['finished'] = time();

		if ( $asked && ! $since ) {
			$last['comments'] = $last['finished'];
		}

		update_option( self::OPT_LAST, $last, false );

		self::remember_seen( $read );

		WP_CLI::success( self::written_sentence( $done ) );

		if ( ! class_exists( 'WPCPM_People_Privacy' ) ) {
			WP_CLI::log( self::import_held_refusal()->get_error_message() );
		}
	}

	/**
	 * `--comments-only`: the record comments of every row the site's records hold, read once more and brought over
	 * where they are not here yet. A run of its own with `--yes` alone; it asks neither `ready()` nor `may_write()`
	 * and reads no table, so it is allowed in site mode, under the freeze and with the setting off. It stamps
	 * nothing: the command does, once this has answered.
	 *
	 * @param array               $assoc_args The options.
	 * @param WPCPM_Airtable|null $client     The client; a new one from the settings when none is given.
	 * @return array|null The counts of the run, or null when it only said what it would read.
	 */
	private static function comments_only_command( array $assoc_args, $client ) {
		foreach ( $assoc_args as $option => $value ) {
			if ( ! in_array( (string) $option, array( 'comments-only', 'yes' ), true ) && false !== $value ) {
				WP_CLI::error( __( '--comments-only reads the record comments alone. Run it with --yes only.', 'wpcredits-program-manager' ) );
			}
		}

		self::stop_on( class_exists( 'WPCPM_People_Privacy' ) ? true : self::import_held_refusal() );

		if ( empty( $assoc_args['yes'] ) ) {
			WP_CLI::log( __( 'This reads every record comment of the students and mentors the site holds, about an hour, and brings over the ones not here yet. Run it again with --yes.', 'wpcredits-program-manager' ) );

			return null;
		}

		$done = self::comments_only( $client instanceof WPCPM_Airtable ? $client : new WPCPM_Airtable( WPCPM_Settings::get() ) );

		self::stop_on( $done );

		$lines = self::notes_lines( $done );

		foreach ( array( self::comment_lines( $done )[1], $lines[2], $lines[3] ) as $line ) {
			WP_CLI::log( $line );
		}

		if ( $done['failed'] > 0 ) {
			WP_CLI::error( self::notes_failed_sentence( $done['failed'] ) );
		}

		return $done;
	}

	/**
	 * `--archive=<file>` and `--archive=-`: a run of its own, which reads Airtable and writes the archive outside
	 * the site, and nothing on it. It asks neither `ready()` nor `may_write()`: it writes nothing on the site, so no
	 * fill need be fresh, and it runs in site mode too, which `may_write()` refuses for a write run. Every other option of the import is refused beside it, one sentence each.
	 *
	 * With `-` the whole archive is one JSON document on standard output, `{"manifest":...,"tables":{<table>:
	 * <rows>}}`, each table's rows byte for byte as the manifest hashed them, and every line on standard error:
	 * nothing is written to any file, so nothing is left on the server's disk. Lines are counts only.
	 *
	 * With `--held` the archive keeps the held columns (`archive_build()`), and only to standard output, only while the
	 * site's privacy tools are loaded; both are refused before Airtable is read, on a copy as on the live site.
	 *
	 * @param array               $assoc_args The options.
	 * @param WPCPM_Airtable|null $client     The client; a new one from the settings when none is given.
	 */
	private static function archive_command( array $assoc_args, $client ) {
		if ( ! is_string( $assoc_args['archive'] ) || '' === trim( $assoc_args['archive'] ) ) {
			WP_CLI::error( __( 'Name the file for the archive\'s manifest, or - for standard output.', 'wpcredits-program-manager' ) );
		}

		$refused = array(
			'from'       => __( 'An archive is read from Airtable itself. Run --archive without --from.', 'wpcredits-program-manager' ),
			'save'       => __( 'An archive is not a saved read. Run --archive without --save.', 'wpcredits-program-manager' ),
			'since-last' => __( 'An archive is always whole. Run --archive without --since-last.', 'wpcredits-program-manager' ),
			'files'      => __( 'An archive fetches no file. Run --archive without --files.', 'wpcredits-program-manager' ),
			'yes'        => __( 'An archive writes nothing on the site, so it asks for no --yes. Run --archive without it.', 'wpcredits-program-manager' ),
			'dry-run'    => __( 'An archive writes nothing on the site, so it has no dry run. Run --archive without --dry-run.', 'wpcredits-program-manager' ),
		);

		foreach ( $refused as $option => $sentence ) {
			if ( array_key_exists( $option, $assoc_args ) ) {
				WP_CLI::error( $sentence );
			}
		}

		foreach ( array( 'skip-comments', 'comments-only' ) as $option ) {
			if ( ! empty( $assoc_args[ $option ] ) ) {
				WP_CLI::error( __( 'An archive reads no record comment. Run --archive without them.', 'wpcredits-program-manager' ) );
			}
		}

		$path  = trim( $assoc_args['archive'] );
		$piped = '-' === $path;
		$held  = array_key_exists( 'held', $assoc_args ) && false !== $assoc_args['held'];

		if ( $held && ! class_exists( 'WPCPM_People_Privacy' ) ) {
			WP_CLI::error( self::held_refusal()->get_error_message() );
		}

		if ( $held && ! $piped ) {
			WP_CLI::error( self::held_place_refusal()->get_error_message() );
		}

		// On the live site the archive leaves nothing on the server's disk (section 11, items 125 and 167).
		if ( ! $piped && ! self::on_copy() ) {
			WP_CLI::error( __( 'On the live site the archive goes to standard output only: use --archive=-.', 'wpcredits-program-manager' ) );
		}

		$airtable = $client instanceof WPCPM_Airtable ? $client : new WPCPM_Airtable( WPCPM_Settings::get() );

		if ( $piped ) {
			$built = self::archive_build( $airtable, $held );

			self::stop_on( $built );

			$tables = array();

			foreach ( self::ARCHIVE_TABLES as $table ) {
				$tables[] = wp_json_encode( $table ) . ':{' . implode( ',', $built['pieces'][ $table ] ) . '}';
				unset( $built['pieces'][ $table ] );
			}

			self::to( 'out', '{"manifest":' . wp_json_encode( $built['manifest'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . ',"tables":{' . implode( ',', $tables ) . '}}' );

			foreach ( self::archive_lines( $built['manifest'], $held ) as $line ) {
				self::to( 'err', $line );
			}

			self::to( 'err', __( 'The archive is written to standard output: nothing was written to any file.', 'wpcredits-program-manager' ) );

			return;
		}

		$manifest = self::archive( $airtable, $path );

		self::stop_on( $manifest );

		foreach ( self::archive_lines( $manifest ) as $line ) {
			WP_CLI::log( $line );
		}

		$files = 0;

		foreach ( $manifest['tables'] as $facts ) {
			$files += count( $facts['files'] );
		}

		/* translators: %d: how many files beside the manifest. */
		WP_CLI::success( sprintf( _n( 'The manifest and %d file beside it are written, each for your account alone.', 'The manifest and %d files beside it are written, each for your account alone.', $files, 'wpcredits-program-manager' ), $files ) );
	}

	/**
	 * The columns each table's read names, worked out before any request is made.
	 *
	 * A table missing from `$columns`, or one left with nothing to ask once the held and code columns are out, is
	 * refused: a request that names no fields is answered with every column, the held ones among them.
	 *
	 * @param array $columns `WPCPM_People_Fill::COLUMNS`, or a map of its shape.
	 * @return array|WP_Error Table key => columns, or `wpcpm_people_import_columns`.
	 */
	private static function columns_asked( array $columns ) {
		$asked = array();

		foreach ( self::TABLES as $table ) {
			$fields = isset( $columns[ $table ] ) && is_array( $columns[ $table ] ) && array() !== $columns[ $table ] ? self::fields_of( $table ) : array();

			if ( array() === $fields ) {
				return new WP_Error( 'wpcpm_people_import_columns', __( 'The import has no columns to ask for in one of its tables, so nothing was read.', 'wpcredits-program-manager' ) );
			}

			$asked[ $table ] = $fields;
		}

		return $asked;
	}

	/**
	 * The columns a read of a table names: the fill's one list, `WPCPM_People_Fill::read_fields()` (section 11,
	 * item 54), and for Mentors the application's answers after it. Each once, and then through `allowed()`, the
	 * import's own second guard: no `HELD` column and no certificate code column is asked, should the fill's list
	 * ever name one.
	 *
	 * @param string $table A table key.
	 * @return string[]
	 */
	private static function fields_of( $table ) {
		$fields = WPCPM_People_Fill::read_fields( $table );

		if ( 'mentors' === $table ) {
			$fields = array_merge( $fields, array_values( self::APPLICATION_COLUMNS ) );
		}

		return self::allowed( $table, $fields );
	}

	/**
	 * Column names as a read may name them: texts, each once, in their order, never a `HELD` column of the table
	 * (unless the archive keeps the held columns) and never a column that starts with
	 * `WPCPM_People_Fill::CODE_PREFIX`, compared without regard to case.
	 *
	 * @param string $table  A table key.
	 * @param mixed  $fields Candidate names.
	 * @param bool   $held   Whether `HELD` columns may be named: only the archive that keeps them says so.
	 * @return string[]
	 */
	private static function allowed( $table, $fields, $held = false ) {
		$never = ! $held && isset( WPCPM_People_Fill::HELD[ $table ] ) ? WPCPM_People_Fill::HELD[ $table ] : array();
		$out   = array();

		foreach ( is_array( $fields ) ? $fields : array() as $field ) {
			if ( ! is_string( $field ) || '' === $field || in_array( $field, $out, true ) || in_array( $field, $never, true ) ) {
				continue;
			}

			if ( 0 === strpos( self::lower( ltrim( $field ) ), WPCPM_People_Fill::CODE_PREFIX ) ) {
				continue;
			}

			$out[] = $field;
		}

		return $out;
	}

	/**
	 * The names of the rows the Mentors Languages and Country columns link to, found from the base's schema
	 * (each column's `linkedTableId` and that table's first column), as `WPCPM_Mentor_Airtable_Row` finds them.
	 * Names only, for those two tables only. A column whose names cannot be read is counted, and the read goes on.
	 *
	 * @param WPCPM_Airtable $airtable The client.
	 * @return array `names` record ID => name, `unread` how many of the two columns have no names.
	 */
	private static function link_names( WPCPM_Airtable $airtable ) {
		$out    = array(
			'names'  => array(),
			'unread' => 0,
		);
		$read   = $airtable->cached_schema();
		$schema = ! is_wp_error( $read ) && isset( $read['schema'] ) && is_array( $read['schema'] ) ? $read['schema'] : array();
		$own    = (string) WPCPM_Settings::get_value( WPCPM_People_Fill::TABLES['mentors'], '' );
		$tables = array();

		foreach ( self::LINKED as $key ) {
			$column  = WPCPM_People_Fill::COLUMNS['mentors'][ $key ];
			$options = isset( $schema[ $own ]['columns'][ $column ]['options'] ) && is_array( $schema[ $own ]['columns'][ $column ]['options'] ) ? $schema[ $own ]['columns'][ $column ]['options'] : array();
			$linked  = isset( $options['linkedTableId'] ) ? (string) $options['linkedTableId'] : '';
			$primary = '' !== $linked && isset( $schema[ $linked ]['primary'] ) ? (string) $schema[ $linked ]['primary'] : '';

			if ( '' === $primary ) {
				++$out['unread'];

				continue;
			}

			$tables[ $linked ]['primary']   = $primary;
			$tables[ $linked ]['columns'][] = $column;
		}

		foreach ( $tables as $linked => $table ) {
			$rows = $airtable->fetch_all( (string) $linked, array( 'fields' => array( $table['primary'] ) ) );

			if ( is_wp_error( $rows ) ) {
				$out['unread'] += count( $table['columns'] );

				continue;
			}

			foreach ( $rows as $row ) {
				$record_id = is_array( $row ) && isset( $row['id'] ) ? (string) $row['id'] : '';
				$name      = isset( $row['fields'][ $table['primary'] ] ) ? trim( WPCPM_Airtable::flatten( $row['fields'][ $table['primary'] ] ) ) : '';

				if ( WPCPM_Airtable::is_record_id( $record_id ) && '' !== $name ) {
					$out['names'][ $record_id ] = $name;
				}
			}
		}

		return $out;
	}

	/**
	 * A read with every attachment kept as its ID, file name, size and type alone, in every column of every table:
	 * no link to the file and none to its thumbnails. An attachment is known by its ID, not by its column (a track's
	 * screenshot question is no file column) nor by its neighbours or its keys (section 11, item 167): any array, at
	 * any depth of a cell, whose `id` is an Airtable attachment ID; and, as before, each item of a list of arrays
	 * that each carry an `id` and a `url`.
	 *
	 * @param array $read A read.
	 * @return array
	 */
	private static function without_attachment_links( array $read ) {
		foreach ( isset( $read['tables'] ) && is_array( $read['tables'] ) ? $read['tables'] : array() as $table => $rows ) {
			foreach ( is_array( $rows ) ? $rows : array() as $record_id => $row ) {
				if ( isset( $row['fields'] ) && is_array( $row['fields'] ) ) {
					$read['tables'][ $table ][ $record_id ]['fields'] = self::cells_without_links( $row['fields'] );
				}
			}
		}

		return $read;
	}

	/**
	 * A row's cells with each attachment kept as its ID, file name, size and type alone (`without_attachment_links()`).
	 *
	 * @param array $cells A row's cells.
	 * @return array
	 */
	private static function cells_without_links( array $cells ) {
		$keep = array_flip( self::ATTACHMENT_KEYS );

		foreach ( $cells as $column => $cell ) {
			if ( self::is_attachment_list( $cell ) ) {
				$files = array();

				foreach ( $cell as $file ) {
					$files[] = array_intersect_key( $file, $keep );
				}

				$cells[ $column ] = $files;
			} elseif ( is_array( $cell ) ) {
				$cells[ $column ] = self::value_without_links( $cell );
			}
		}

		return $cells;
	}

	/**
	 * A part of a cell with each array whose `id` is an attachment ID kept as its ID, file name, size and type alone,
	 * at any depth.
	 *
	 * @param mixed $value A cell, or a part of one.
	 * @return mixed
	 */
	private static function value_without_links( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		if ( self::is_attachment( $value ) ) {
			return array_intersect_key( $value, array_flip( self::ATTACHMENT_KEYS ) );
		}

		foreach ( $value as $key => $item ) {
			$value[ $key ] = self::value_without_links( $item );
		}

		return $value;
	}

	/**
	 * Whether a value is one attachment: an array whose `id` is an Airtable attachment ID.
	 *
	 * @param mixed $value A value.
	 * @return bool
	 */
	private static function is_attachment( $value ) {
		return is_array( $value ) && isset( $value['id'] ) && is_string( $value['id'] ) && 1 === preg_match( self::ATTACHMENT_ID, $value['id'] );
	}

	/**
	 * Whether a cell is an attachment cell, as the archive counts them: it holds one attachment at any depth
	 * (`is_attachment()`), or it is a list of the old shape (`is_attachment_list()`).
	 *
	 * @param mixed $cell A cell.
	 * @return bool
	 */
	private static function holds_attachment( $cell ) {
		if ( ! is_array( $cell ) ) {
			return false;
		}

		if ( self::is_attachment( $cell ) || self::is_attachment_list( $cell ) ) {
			return true;
		}

		foreach ( $cell as $item ) {
			if ( self::holds_attachment( $item ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a cell is a list of attachments: a list, not empty, of arrays that each carry an `id` and a `url`.
	 *
	 * @param mixed $cell A cell.
	 * @return bool
	 */
	private static function is_attachment_list( $cell ) {
		if ( ! is_array( $cell ) || array() === $cell || array_values( $cell ) !== $cell ) {
			return false;
		}

		foreach ( $cell as $item ) {
			if ( ! is_array( $item ) || ! isset( $item['id'], $item['url'] ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Rows as a read keeps them: by record ID, each with its ID, its created time and only the cells asked for.
	 *
	 * @param mixed    $rows   The client's records, or a saved read's rows.
	 * @param string[] $fields The columns asked for.
	 * @return array
	 */
	private static function kept_rows( $rows, array $fields ) {
		$kept = array();
		$want = array_flip( $fields );

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$record_id = is_array( $row ) && isset( $row['id'] ) && is_string( $row['id'] ) ? $row['id'] : '';

			if ( '' === $record_id ) {
				continue;
			}

			$cells = isset( $row['fields'] ) && is_array( $row['fields'] ) ? $row['fields'] : array();

			$kept[ $record_id ] = array(
				'id'          => $record_id,
				'createdTime' => isset( $row['createdTime'] ) && is_string( $row['createdTime'] ) ? $row['createdTime'] : '',
				'fields'      => array_intersect_key( $cells, $want ),
			);
		}

		return $kept;
	}

	/**
	 * A Mentors row's answers, by the form's questions: texts trimmed, lists as lists of texts, ticks as booleans,
	 * numbers as numbers; an answer the row does not give is empty. A Country or Languages link is the name the read
	 * gave it, or its record ID when the read has none.
	 *
	 * @param array $cells The row's cells.
	 * @param array $links Record ID => name, the read's `links`.
	 * @return array
	 */
	private static function answers( array $cells, array $links = array() ) {
		$out = array();

		foreach ( self::APPLICATION_COLUMNS as $key => $column ) {
			$value = array_key_exists( $column, $cells ) ? $cells[ $column ] : null;

			if ( in_array( $key, self::LIST_ANSWERS, true ) ) {
				$out[ $key ] = is_array( $value ) ? array_values( array_map( 'strval', array_filter( $value, 'is_scalar' ) ) ) : array();

				if ( in_array( $key, self::LINKED, true ) ) {
					foreach ( $out[ $key ] as $at => $record_id ) {
						$out[ $key ][ $at ] = isset( $links[ $record_id ] ) && is_string( $links[ $record_id ] ) ? $links[ $record_id ] : $record_id;
					}
				}
			} elseif ( in_array( $key, self::BOX_ANSWERS, true ) ) {
				$out[ $key ] = true === $value;
			} elseif ( in_array( $key, self::NUMBER_ANSWERS, true ) ) {
				$out[ $key ] = is_int( $value ) || is_float( $value ) ? $value : '';
			} else {
				$out[ $key ] = self::text( $cells, $column );
			}
		}

		return $out;
	}

	/**
	 * Every application on the site by its address, read once: the address `WPCPM_Mentor_Application::email_of()`
	 * gives (from the stored answers), trimmed and lowercased as the fill compares addresses, matched exactly. Never
	 * by the salted hash, which a copy of the site with other salts cannot match. Of two applications of one address,
	 * the older (the lower post ID) answers. In the same pass, the Mentors record ID each application the import made
	 * carries in `META_IMPORTED`, kept as a PHP array key, so it is compared exactly, whatever the database's
	 * collation would match; and the Mentors record ID the import's consent evidence names (`record` beside
	 * `source` 'airtable'), which `store()` itself writes, so an application stored before its import key is found;
	 * evidence of any other source is never read as the import's. Where two applications name one record, the one
	 * left half written with no import key answers, so it is finished rather than left at new for good; else the
	 * older. An address is read by `address()`'s rule: one the cleaner would change beyond case and spaces is none.
	 *
	 * @return array `by_address` address => post ID, `by_import` and `by_record` record ID => post ID, `unread` how
	 *               many applications have no usable address.
	 */
	private static function applications_by_address() {
		$found   = get_posts(
			array(
				'post_type'        => WPCPM_Mentor_Application::POST_TYPE,
				'post_status'      => array( 'private' ),
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'no_found_rows'    => true,
				'suppress_filters' => true,
			)
		);
		$out     = array(
			'by_address' => array(),
			'by_import'  => array(),
			'by_record'  => array(),
			'unread'     => 0,
		);
		$records = array();

		foreach ( is_array( $found ) ? $found : array() as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}

			$fields   = WPCPM_Mentor_Application::fields_of( $post );
			$address  = self::address( isset( $fields['email'] ) && is_scalar( $fields['email'] ) ? (string) $fields['email'] : '' );
			$imported = get_post_meta( (int) $post->ID, self::META_IMPORTED, true );
			$evidence = get_post_meta( (int) $post->ID, WPCPM_Mentor_Application::META_CONSENT, true );
			$record   = is_array( $evidence ) && isset( $evidence['source'], $evidence['record'] ) && 'airtable' === $evidence['source'] && is_string( $evidence['record'] ) ? $evidence['record'] : '';

			if ( is_string( $imported ) && WPCPM_Airtable::is_record_id( $imported ) && ! isset( $out['by_import'][ $imported ] ) ) {
				$out['by_import'][ $imported ] = (int) $post->ID;
			}

			if ( '' !== $record && WPCPM_Airtable::is_record_id( $record ) ) {
				$records[ $record ][] = array( (int) $post->ID, $imported );
			}

			if ( '' === $address ) {
				++$out['unread'];
			} elseif ( ! isset( $out['by_address'][ $address ] ) ) {
				$out['by_address'][ $address ] = (int) $post->ID;
			}
		}

		// Of two applications whose evidence names one row, the one the import left half written (at new, never
		// selected, no import key) answers, so it is finished; else the older. Asked only where two share a record.
		foreach ( $records as $record => $candidates ) {
			$out['by_record'][ $record ] = $candidates[0][0];

			if ( count( $candidates ) < 2 ) {
				continue;
			}

			foreach ( $candidates as $candidate ) {
				if ( '' === $candidate[1] && self::half_written( $candidate[0] ) ) {
					$out['by_record'][ $record ] = $candidate[0];

					break;
				}
			}
		}

		return $out;
	}

	/**
	 * Whether an application the import made was left half written: at new and never selected, as a run stopped
	 * between `store()` and `decide()` leaves one. An application an Administrator moved since is not.
	 *
	 * @param int $post_id The application.
	 * @return bool
	 */
	private static function half_written( $post_id ) {
		$post = WPCPM_Mentor_Application::application( (int) $post_id );

		return null !== $post
			&& WPCPM_Mentor_Application::STATE_NEW === WPCPM_Mentor_Application::state_of( $post )
			&& 0 === WPCPM_Mentor_Application::last_at( (int) $post_id, WPCPM_Mentor_Application::EVENT_SELECTED );
	}

	/**
	 * A planned application's answers as the application form would store them: every question of
	 * `WPCPM_Mentor_Application_Form::fields()` but the consent, in its order, each through the form's own
	 * `clean()`. An answer the cleaner refuses is left empty and counted; a list keeps what the form offers, as the
	 * form keeps it. The institution is `''`: the base never asked which one. A company beside a No to Sponsored is
	 * dropped, as the form drops it. Every list item the form's own list drops is counted too, and so is each
	 * country after the first, since the form takes one. The privacy tick is no answer: ticked, it becomes the
	 * consent evidence, dated by the row, naming the base's column and no address or browser of the operator's.
	 * Either way the evidence names the row (`source` 'airtable', `record`), so `store()` writes it with the
	 * application and a run stopped before the import key finds it; unticked, that is all it holds, and it records
	 * no consent.
	 *
	 * @param array  $fields    The plan's answers, by question key.
	 * @param int    $created   The row's created time.
	 * @param string $record_id The Mentors row's record ID.
	 * @return array `values` question key => cleaned answer, `consent` the evidence, `dropped` how many answers and
	 *               list items were refused.
	 */
	private static function cleaned( array $fields, $created, $record_id ) {
		$out = array(
			'values'  => array(),
			'consent' => array(),
			'dropped' => 0,
		);

		foreach ( WPCPM_Mentor_Application_Form::fields() as $key => $spec ) {
			if ( 'consent' === $spec['type'] ) {
				continue;
			}

			$raw = ! in_array( $key, self::NO_ANSWER, true ) && array_key_exists( $key, $fields ) ? $fields[ $key ] : '';

			// The Country link is a list; the form takes one country, and the rest are counted as left out.
			if ( 'country' === $spec['type'] && is_array( $raw ) ) {
				$out['dropped'] += max( 0, count( $raw ) - 1 );
				$raw             = array() !== $raw ? reset( $raw ) : '';
			}

			$clean = WPCPM_Mentor_Application_Form::clean( $key, $raw );

			if ( ! empty( $clean['ok'] ) ) {
				$out['values'][ $key ] = $clean['value'];

				// A list keeps what the form's own list offers: each item it drops is counted.
				if ( in_array( $spec['type'], array( 'languages', 'teams' ), true ) ) {
					$given = array();

					foreach ( (array) $raw as $item ) {
						if ( is_scalar( $item ) && '' !== trim( (string) $item ) ) {
							$given[ trim( (string) $item ) ] = true;
						}
					}

					$out['dropped'] += max( 0, count( $given ) - count( (array) $clean['value'] ) );
				}

				continue;
			}

			$out['values'][ $key ] = in_array( $spec['type'], array( 'languages', 'teams' ), true ) ? array() : ( 'statement' === $spec['type'] ? false : '' );
			++$out['dropped'];
		}

		if ( isset( $out['values']['sponsored'] ) && 'No' === $out['values']['sponsored'] ) {
			$out['values']['sponsor_company'] = '';
		}

		$agreed = WPCPM_Mentor_Application_Form::clean( 'consent', isset( $fields['privacy'] ) ? $fields['privacy'] : false );

		$out['consent'] = array(
			'source' => 'airtable',
			'record' => (string) $record_id,
		);

		if ( ! empty( $agreed['ok'] ) && true === $agreed['value'] ) {
			$out['consent'] = array(
				'sentence' => self::APPLICATION_COLUMNS['privacy'],
				'url'      => '',
				'policy'   => 0,
				'modified' => '',
				'at'       => (int) $created,
				'ip'       => '',
				'agent'    => '',
				'source'   => 'airtable',
				'record'   => (string) $record_id,
			);
		}

		return $out;
	}

	/**
	 * A `--since-last` read: the rows whose hash equals the one `OPT_SEEN` holds for them left out, `since` set to
	 * how many were, and `since_written` to whether any run has written here. Where none has, every row counts as
	 * changed: in release 1 no run writes on a live site, so the option is narrowed only on a copy.
	 *
	 * @param array $read A read.
	 * @return array
	 */
	private static function since_last( array $read ) {
		$seen                  = get_option( self::OPT_SEEN, false );
		$read['since_written'] = is_array( $seen );
		$seen                  = is_array( $seen ) ? $seen : array();
		$left                  = 0;

		foreach ( self::TABLES as $table ) {
			foreach ( isset( $read['tables'][ $table ] ) && is_array( $read['tables'][ $table ] ) ? $read['tables'][ $table ] : array() as $record_id => $row ) {
				if ( isset( $seen[ $table ][ $record_id ] ) && is_string( $seen[ $table ][ $record_id ] ) && hash_equals( $seen[ $table ][ $record_id ], self::row_hash( $row ) ) ) {
					unset( $read['tables'][ $table ][ $record_id ] );
					++$left;
				}
			}
		}

		$read['since'] = $left;

		return $read;
	}

	/**
	 * A row's hash: its record ID, its created time and its cells, each attachment without its link, since
	 * Airtable gives the same file a new link on every read. The first 32 characters of a SHA-256: no name, no
	 * address and no answer can be read back from it.
	 *
	 * @param mixed $row A row of a read.
	 * @return string
	 */
	private static function row_hash( $row ) {
		$row   = is_array( $row ) ? $row : array();
		$cells = isset( $row['fields'] ) && is_array( $row['fields'] ) ? self::cells_without_links( $row['fields'] ) : array();

		ksort( $cells );

		return substr( hash( 'sha256', serialize( array( isset( $row['id'] ) ? (string) $row['id'] : '', isset( $row['createdTime'] ) ? (string) $row['createdTime'] : '', $cells ) ) ), 0, 32 ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Hashed only, never stored or read back: it takes any bytes a cell holds, where a JSON encoding refuses some.
	}

	/**
	 * After a write run with no failure: each row this run read, its hash kept in `OPT_SEEN` (autoload off). The
	 * rows a `--since-last` read left out keep the hash they had.
	 *
	 * @param array $read The run's read.
	 */
	private static function remember_seen( array $read ) {
		$seen = get_option( self::OPT_SEEN, array() );
		$seen = is_array( $seen ) ? $seen : array();

		foreach ( self::TABLES as $table ) {
			foreach ( isset( $read['tables'][ $table ] ) && is_array( $read['tables'][ $table ] ) ? $read['tables'][ $table ] : array() as $record_id => $row ) {
				if ( isset( self::$notes_unmatched[ $table . ':' . $record_id ] ) ) {
					unset( $seen[ $table ][ (string) $record_id ] );
					continue;
				}

				$seen[ $table ][ (string) $record_id ] = self::row_hash( $row );
			}
		}

		update_option( self::OPT_SEEN, $seen, false );
	}

	/**
	 * How many attachments the Students Reports rows of a read hold in the file columns
	 * (`WPCPM_People_Files::file_columns()`), each with an ID.
	 *
	 * @param array $read A read.
	 * @return int
	 */
	private static function files_in( array $read ) {
		$count = 0;

		foreach ( isset( $read['tables']['reports'] ) && is_array( $read['tables']['reports'] ) ? $read['tables']['reports'] : array() as $row ) {
			foreach ( WPCPM_People_Files::file_columns() as $column ) {
				foreach ( isset( $row['fields'][ $column ] ) && is_array( $row['fields'][ $column ] ) ? $row['fields'][ $column ] : array() as $file ) {
					if ( is_array( $file ) && isset( $file['id'] ) && is_string( $file['id'] ) && '' !== $file['id'] ) {
						++$count;
					}
				}
			}
		}

		return $count;
	}

	/**
	 * `--files` on a run that does not write, or on a saved read: the files counted, in numbers only.
	 *
	 * @param array $read The run's read.
	 * @return string
	 */
	private static function files_counted( array $read ) {
		$count = self::files_in( $read );

		if ( ! empty( $read['saved'] ) ) {
			/* translators: %d: how many files. */
			return sprintf( _n( '%d file in the Students Reports rows of this saved read, which holds no link to it: nothing is listed or fetched.', '%d files in the Students Reports rows of this saved read, which holds no link to them: nothing is listed or fetched.', $count, 'wpcredits-program-manager' ), $count );
		}

		/* translators: %d: how many files. */
		return sprintf( _n( '%d file in the Students Reports rows read. A write run with --files lists and fetches it.', '%d files in the Students Reports rows read. A write run with --files lists and fetches them.', $count, 'wpcredits-program-manager' ), $count );
	}

	/**
	 * `--files` on a write run: the Students Reports rows this run read listed (`WPCPM_People_Files::list_page()`),
	 * then the listed files fetched with no deadline (`fetch_listed( 0 )`), in the same process, while the links it
	 * just read hold. A saved read holds no link, so it is counted only. Numbers only, never a file's name.
	 *
	 * @param array $read The run's read.
	 * @return string[]
	 */
	private static function files_written( array $read ) {
		if ( ! empty( $read['saved'] ) ) {
			return array( self::files_counted( $read ) );
		}

		$rows = isset( $read['tables']['reports'] ) && is_array( $read['tables']['reports'] ) ? array_values( $read['tables']['reports'] ) : array();
		$new  = WPCPM_People_Files::list_page( $rows );

		// A listing the file list's lock refused lists nothing: said, not counted as a listing of none.
		if ( false === $new ) {
			return array( __( 'The list of stored files is busy. Wait until it finishes, then run the command again.', 'wpcredits-program-manager' ) );
		}

		$fetched = WPCPM_People_Files::fetch_listed( 0 );
		$lines   = array(
			sprintf(
				/* translators: 1: new files listed, 2: files fetched, 3: files that failed, 4: files still waiting; each a count with its words. */
				__( 'Files: %1$s, %2$s, %3$s, %4$s.', 'wpcredits-program-manager' ),
				/* translators: %d: how many files. */
				sprintf( _n( '%d new file is listed', '%d new files are listed', $new, 'wpcredits-program-manager' ), $new ),
				/* translators: %d: how many files. */
				sprintf( _n( '%d is fetched', '%d are fetched', $fetched['fetched'], 'wpcredits-program-manager' ), $fetched['fetched'] ),
				/* translators: %d: how many files. */
				sprintf( _n( '%d failed', '%d failed', $fetched['failed'], 'wpcredits-program-manager' ), $fetched['failed'] ),
				/* translators: %d: how many files. */
				sprintf( _n( '%d is still waiting', '%d are still waiting', $fetched['left'], 'wpcredits-program-manager' ), $fetched['left'] )
			),
		);

		if ( ! WPCPM_People_Files::may_fetch() ) {
			$lines[] = __( 'A rehearsal copy fetches no file: the listed files wait for the live site\'s fill.', 'wpcredits-program-manager' );
		}

		return $lines;
	}

	/**
	 * What a write run wrote, as the one sentence its success line says.
	 *
	 * @param array $done What `apply()` returned.
	 * @return string
	 */
	private static function written_sentence( array $done ) {
		return sprintf(
			/* translators: 1: applications made, 2: applications already on the site, 3: applications finished; each a count with its words. */
			__( 'Written: %1$s; %2$s; %3$s.', 'wpcredits-program-manager' ),
			/* translators: %d: how many applications. */
			sprintf( _n( '%d application is made and selected', '%d applications are made and selected', $done['written'], 'wpcredits-program-manager' ), $done['written'] ),
			/* translators: %d: how many applications. */
			sprintf( _n( '%d was on the site already, left as it is', '%d were on the site already, each left as it is', $done['already'], 'wpcredits-program-manager' ), $done['already'] ),
			/* translators: %d: how many applications. */
			sprintf( _n( '%d left half written by an earlier run is finished', '%d left half written by an earlier run are finished', $done['completed'], 'wpcredits-program-manager' ), $done['completed'] )
		);
	}

	/**
	 * The lines a write run prints before its last one: the sentence of what it wrote, when the run stops on a
	 * failure, and the answers the form's cleaner left out.
	 *
	 * @param array $done What `apply()` returned.
	 * @return string[]
	 */
	private static function written_lines( array $done ) {
		$lines = array();

		if ( $done['failed'] > 0 ) {
			$lines[] = self::written_sentence( $done );
		}

		if ( $done['answers_dropped'] > 0 ) {
			/* translators: %d: how many answers. */
			$lines[] = sprintf( _n( '%d answer was left out: the application form would not take it.', '%d answers were left out: the application form would not take them.', $done['answers_dropped'], 'wpcredits-program-manager' ), $done['answers_dropped'] );
		}

		return $lines;
	}

	/**
	 * A read as a file or a pipe holds it: each attachment without its link, encoded (`encode()`).
	 *
	 * @param array $read A read.
	 * @return string
	 */
	private static function encoded( array $read ) {
		foreach ( isset( $read['fields'] ) ? $read['fields'] : array() as $table => $fields ) {
			$read['fields'][ $table ] = self::allowed( $table, $fields );
		}

		foreach ( isset( $read['tables'] ) ? $read['tables'] : array() as $table => $rows ) {
			foreach ( $rows as $id => $row ) {
				if ( isset( $row['fields'] ) && is_array( $row['fields'] ) ) {
					$fields                                    = self::allowed( $table, array_keys( $row['fields'] ) );
					$read['tables'][ $table ][ $id ]['fields'] = array_intersect_key( $row['fields'], array_flip( $fields ) );
				}
			}
		}

		return self::encode( self::without_attachment_links( $read ) );
	}

	/**
	 * Stop the command on a refusal, with its sentence.
	 *
	 * @param mixed $result A result that may be a `WP_Error`.
	 */
	private static function stop_on( $result ) {
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}
	}

	/**
	 * Write one line to standard output (`out`) or standard error (`err`), or to the stream a suite set.
	 *
	 * @param string $stream `out` or `err`.
	 * @param string $text   The line.
	 */
	private static function to( $stream, $text ) {
		$handle = isset( self::$streams[ $stream ] ) ? self::$streams[ $stream ] : ( 'out' === $stream ? STDOUT : STDERR );

		fwrite( $handle, (string) $text . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- The command's own standard output and standard error, as WP-CLI writes them.
	}

	/**
	 * An address as both sides of a match read it: `sanitize_email()`, then `is_email()`, then lowercased; '' when
	 * it is unusable, and '' when `sanitize_email()` changed it beyond letter case and the spaces around it (an
	 * accented letter or a quote taken out), since what is left could be another person's address (plan item 103).
	 *
	 * @param string $email The row's address.
	 * @return string
	 */
	private static function address( $email ) {
		$typed = trim( (string) $email );
		$email = sanitize_email( $typed );

		return '' !== $email && is_email( $email ) && self::lower( $email ) === self::lower( $typed ) ? self::lower( $email ) : '';
	}

	/**
	 * A text lowercased as the fill lowercases an address.
	 *
	 * @param string $value A text.
	 * @return string
	 */
	private static function lower( $value ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $value, 'UTF-8' ) : strtolower( (string) $value );
	}

	/**
	 * A cell as one trimmed text, '' for none or for a value that is not a text.
	 *
	 * @param array  $cells  The row's cells.
	 * @param string $column The column.
	 * @return string
	 */
	private static function text( array $cells, $column ) {
		return isset( $cells[ $column ] ) && is_scalar( $cells[ $column ] ) && ! is_bool( $cells[ $column ] ) ? trim( (string) $cells[ $column ] ) : '';
	}

	/**
	 * Whether a value is a read in the shape `read()` returns: its version, a time, and for each of the four tables
	 * its rows and the columns it asked for.
	 *
	 * @param mixed $read Candidate.
	 * @return bool
	 */
	private static function is_read( $read ) {
		if ( ! is_array( $read ) || ! isset( $read['v'], $read['read'], $read['tables'], $read['fields'] ) || self::VERSION !== (int) $read['v'] || ! is_numeric( $read['read'] ) || ! is_array( $read['tables'] ) || ! is_array( $read['fields'] ) ) {
			return false;
		}

		foreach ( self::TABLES as $table ) {
			if ( ! isset( $read['tables'][ $table ], $read['fields'][ $table ] ) || ! is_array( $read['tables'][ $table ] ) || ! is_array( $read['fields'][ $table ] ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether this site is a rehearsal copy: its environment is `local` or `development`.
	 *
	 * @return bool
	 */
	public static function rehearsal() {
		return function_exists( 'wp_get_environment_type' ) && in_array( wp_get_environment_type(), array( 'local', 'development' ), true );
	}

	/**
	 * A text cut into notes the notes' limit takes, in order, each cut at a paragraph's or a sentence's end
	 * where there is one in the second half of the piece. Nothing is dropped but the space at a cut.
	 *
	 * @param string $text Well-formed UTF-8.
	 * @return string[] One piece for a text within the limit; none for an empty one.
	 */
	public static function pieces( $text ) {
		$rest   = trim( (string) $text );
		$limit  = WPCPM_Institution_Talk_Notes::MAX_LENGTH;
		$pieces = array();

		while ( mb_strlen( $rest, 'UTF-8' ) > $limit ) {
			$window = mb_substr( $rest, 0, $limit, 'UTF-8' );
			$cut    = 0;

			// A paragraph's end, a sentence's (the full-width marks of Chinese and Japanese among them, which no space
			// follows), a line's, a word's.
			foreach ( array( '/\n\s*\n/u', '/[.!?]["\')\]]?\s|[\x{3002}\x{FF01}\x{FF1F}][\x{300D}\x{300F}\x{FF09}]?/u', '/\n/u', '/\s/u' ) as $boundary ) {
				if ( preg_match_all( $boundary, $window, $found, PREG_OFFSET_CAPTURE ) > 0 ) {
					$last = end( $found[0] );
					$at   = mb_strlen( substr( $window, 0, $last[1] + strlen( $last[0] ) ), 'UTF-8' );

					if ( $at > $limit / 2 ) {
						$cut = $at;

						break;
					}
				}
			}

			$cut      = $cut > 0 ? $cut : self::cluster_cut( $rest, $limit );
			$pieces[] = trim( mb_substr( $rest, 0, $cut, 'UTF-8' ) );
			$rest     = trim( mb_substr( $rest, $cut, null, 'UTF-8' ) );
		}

		if ( '' !== $rest ) {
			$pieces[] = $rest;
		}

		return $pieces;
	}

	/**
	 * Where a text with no place to cut is cut: at the limit, or before it where the limit falls inside one grapheme
	 * cluster (a letter and its marks), so no piece starts with a mark that belongs to the one before.
	 *
	 * @param string $text  The text, longer than the limit.
	 * @param int    $limit The limit, in characters.
	 * @return int The cut, in characters.
	 */
	private static function cluster_cut( $text, $limit ) {
		if ( false === preg_match_all( '/\X/u', mb_substr( $text, 0, $limit + 32, 'UTF-8' ), $clusters ) ) {
			return $limit;
		}

		$at = 0;

		foreach ( $clusters[0] as $cluster ) {
			$length = mb_strlen( $cluster, 'UTF-8' );

			if ( $at + $length > $limit ) {
				break;
			}

			$at += $length;
		}

		return $at > 0 ? $at : $limit;
	}

	/**
	 * A read as the JSON `save()` writes: what was read, repaired where a text was not valid UTF-8.
	 *
	 * @param array $read What `read()` returned.
	 * @return string
	 */
	public static function encode( array $read ) {
		$count             = 0;
		$clean             = self::repaired( $read, $count );
		$clean['repaired'] = ( isset( $read['repaired'] ) ? (int) $read['repaired'] : 0 ) + $count;
		unset( $clean['saved'] );

		return (string) wp_json_encode( $clean, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	/**
	 * Every string of a read, repaired where it is not valid UTF-8: each broken sequence becomes U+FFFD.
	 *
	 * @param mixed $value A read, or a part of one.
	 * @param int   $count How many strings were repaired, added to.
	 * @return mixed
	 */
	private static function repaired( $value, &$count ) {
		if ( is_array( $value ) ) {
			$out = array();

			foreach ( $value as $key => $item ) {
				$out[ self::repaired( $key, $count ) ] = self::repaired( $item, $count );
			}

			return $out;
		}

		if ( ! is_string( $value ) || mb_check_encoding( $value, 'UTF-8' ) ) {
			return $value;
		}

		++$count;

		$was = mb_substitute_character();
		mb_substitute_character( 0xFFFD );
		$fixed = mb_convert_encoding( $value, 'UTF-8', 'UTF-8' );
		mb_substitute_character( $was );

		return $fixed;
	}

	/**
	 * A path as the operator typed it, a leading `~/` read as their home folder (a shell leaves it as it is after `=`).
	 *
	 * @param mixed $path Candidate.
	 * @return string
	 */
	public static function expanded( $path ) {
		$path = is_string( $path ) ? trim( $path ) : '';
		$home = (string) getenv( 'HOME' );

		return 0 === strpos( $path, '~/' ) && '' !== $home ? rtrim( $home, '/' ) . substr( $path, 1 ) : $path;
	}

	/**
	 * Whether a folder is inside the plugin, inside WordPress or inside a git work tree.
	 *
	 * "Inside WordPress" is every folder the site serves or keeps files in, since a host may keep core apart from
	 * the content folder (core under its own versioned folder, `wp-content` in a web root of its own): WordPress's
	 * own folder (`ABSPATH`), the content folder (`WP_CONTENT_DIR`), the folder above it both as written and where the
	 * content folder really is (the web root, which holds the content folder or a link to it), and the uploads
	 * folder (`wp_upload_dir()`, asked without making it), wherever each one sits.
	 *
	 * @param string $folder A real path.
	 * @return bool
	 */
	public static function in_repository_or_site( $folder ) {
		$folder = rtrim( $folder, '/' ) . '/';
		$roots  = array( WPCPM_PLUGIN_DIR, ABSPATH );

		if ( defined( 'WP_CONTENT_DIR' ) ) {
			$content = realpath( WP_CONTENT_DIR );
			$roots[] = WP_CONTENT_DIR;
			// The folder above the content folder as written: when the content folder is a link into another
			// place, this is the web root that holds the link.
			$roots[] = dirname( rtrim( WP_CONTENT_DIR, '/' ) );

			if ( false !== $content ) {
				$roots[] = dirname( $content );
			}
		}

		if ( function_exists( 'wp_upload_dir' ) ) {
			$uploads = wp_upload_dir( null, false );

			if ( is_array( $uploads ) && isset( $uploads['basedir'] ) && is_string( $uploads['basedir'] ) && '' !== $uploads['basedir'] ) {
				$roots[] = $uploads['basedir'];
			}
		}

		foreach ( $roots as $root ) {
			$real = realpath( $root );

			if ( false !== $real && 0 === strpos( $folder, rtrim( $real, '/' ) . '/' ) ) {
				return true;
			}
		}

		for ( $at = rtrim( $folder, '/' ); '' !== $at; $at = dirname( $at ) ) {
			if ( file_exists( $at . '/.git' ) ) {
				return true;
			}

			if ( dirname( $at ) === $at ) {
				break;
			}
		}

		return false;
	}
}
