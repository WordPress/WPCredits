<?php
/**
 * Program updates, listed on the Report Cards.
 *
 * @package WPCreditsProgramManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Links to the posts in the "Updates" category.
 *
 * Announcements are ordinary posts rather than anything of this plugin's own, so they are
 * written, categorized and scheduled with the editor everybody already knows, and they have a
 * permalink somebody can send to somebody else.
 *
 * **Who sees what is decided by `WPCPM_Content_Access`, not here.** A post's "Program access"
 * level does all the work: Public reaches everybody, "Student level" reaches students, and so
 * on, with program managers able to read every level. Two things enforce that, deliberately:
 *
 * - `WPCPM_Content_Access::filter_queries()` is on `pre_get_posts`, so the query below comes
 *   back already narrowed, and
 * - `can_view()` is called again on every post that survives.
 *
 * The second pass is not redundant. It is the check that still holds if the query filter is
 * ever bypassed - `suppress_filters`, a caching layer that hands back somebody else's rows, a
 * future caller that builds the list a different way. An access list with one enforcement point
 * fails silently and completely; this one fails closed.
 *
 * **Private posts reach the Administrator Dashboard's column alone** (1.123.19). The biweekly
 * site update is a private post at the Administrators level, so that Jetpack never emails or
 * syndicates it; that column lists it for an Administrator who may read it, and every other
 * card lists published posts only, as before.
 */
class WPCPM_Updates {

	/**
	 * How many links the column shows.
	 *
	 * A column beside the Resources buttons, not an archive. The newest few are what somebody
	 * glancing at their Report Card has not read yet; everything older is what the category
	 * archive is for.
	 */
	const LIMIT = 5;

	/**
	 * The category slug announcements are filed under.
	 */
	const CATEGORY = 'updates';

	/**
	 * The "Updates" term, or null when the site has no such category.
	 *
	 * Looked up by slug and then by name, because a site can reasonably have called it either.
	 * Never created: this plugin does not own the site's taxonomy, and a category conjured out
	 * of nowhere is harder to explain than an empty column.
	 *
	 * @return WP_Term|null
	 */
	public static function term() {
		/**
		 * Filter the category announcements are read from.
		 *
		 * @param string $slug Category slug.
		 */
		$slug = (string) apply_filters( 'wpcpm_updates_category', self::CATEGORY );
		$term = get_term_by( 'slug', $slug, 'category' );

		if ( ! $term instanceof WP_Term ) {
			$term = get_term_by( 'name', ucfirst( $slug ), 'category' );
		}

		return $term instanceof WP_Term ? $term : null;
	}

	/**
	 * The access levels a card shows, given whose card it is.
	 *
	 * Public plus that audience's own level, and nothing else - so the Mentor Report Card lists
	 * mentor announcements and the Student Report Card lists student ones.
	 *
	 * @param string $audience `student`, `mentor`, `institution`, `administrator` or `sponsor`.
	 * @return string[]|null Levels, or null for "ask the viewer instead".
	 */
	private static function levels_for( $audience ) {
		$map = array(
			'student'       => WPCPM_Roles::ROLE_STUDENT,
			'mentor'        => WPCPM_Roles::ROLE_MENTOR,
			'institution'   => WPCPM_Roles::ROLE_INSTITUTION,
			// The Administrator Dashboard's column: a manager's own level and the public posts,
			// never every level, which is what the viewer fallback below would give a manager.
			'administrator' => WPCPM_Roles::ROLE_ADMIN,
			// The fifth audience: the Sponsor Dashboard's own column (design spec of 4 September
			// 2026, section 5.4).
			'sponsor'       => WPCPM_Roles::ROLE_SPONSOR,
		);

		if ( ! isset( $map[ $audience ] ) ) {
			return null;
		}

		$levels = array( 'public', $map[ $audience ] );

		// Students and mentors also read the shared level sponsor posts default to (Phase S3):
		// an announcement or a guide posted once reaches both columns.
		if ( in_array( $audience, array( 'student', 'mentor' ), true ) ) {
			$levels[] = WPCPM_Content_Access::LEVEL_STUDENTS_MENTORS;
		}

		return $levels;
	}

	/**
	 * The post statuses a card lists, given whose card it is.
	 *
	 * Private as well as published on the Administrator Dashboard's column, where the biweekly
	 * site update is listed (owner, 21 October 2026); published alone everywhere else, so a
	 * private post never reaches a student's, mentor's, institution's or sponsor's card, even
	 * when an Administrator is the one looking at it.
	 *
	 * @param string $audience Whose card.
	 * @return string[]
	 */
	private static function statuses_for( $audience ) {
		return 'administrator' === $audience ? array( 'publish', 'private' ) : array( 'publish' );
	}

	/**
	 * Updates to show, newest first: published ones, and private ones on the Administrator
	 * Dashboard's column.
	 *
	 * A private post passes a third gate there: `read_post`, which is core's own answer to
	 * whether this reader may open a private post (`read_private_posts`, or being its author).
	 * WordPress does not ask it of a query that names the private status, so this does.
	 *
	 * **Two gates, and they are not the same question.**
	 *
	 * `$audience` asks *whose card is this* - the same thing the "Need help?" button asks, and
	 * for the same reason. `can_view()` asks *may this person read it*, and program managers may
	 * read every level. Asking only that put mentor announcements on the Student Report Card
	 * whenever a manager looked at one, and the manager had no way of telling which of the two
	 * lists a student would actually see.
	 *
	 * Both must pass. The audience narrows the list to what that card is for; `can_view()` is the
	 * floor underneath, so the audience can never widen access beyond what the reader is
	 * entitled to. Called without an audience, it is `can_view()` alone as before.
	 *
	 * @param int    $max      Stop once this many have been found.
	 * @param string $audience `student`, `mentor`, `institution`, `administrator` or `sponsor`;
	 *                         empty to ask the viewer only.
	 * @return WP_Post[]
	 */
	public static function posts( $max = self::LIMIT, $audience = '' ) {
		$max    = max( 1, (int) $max );
		$term   = self::term();
		$levels = self::levels_for( $audience );

		if ( ! $term ) {
			return array();
		}

		// More rows than are wanted, because `can_view()` below may drop some: asking for exactly
		// five and then filtering is how a list of five silently becomes a list of two. And read on, a
		// batch at a time, while a whole batch was dropped: the newest four posts at another audience's
		// level left the Administrator Dashboard's menu with no Program updates (the release's review,
		// 1.123.71). At most ten batches, so a category of thousands is never read whole.
		$batch   = $max * 4;
		$allowed = array();

		for ( $page = 0; $page < 10; $page++ ) {
			$found = get_posts(
				array(
					'post_type'           => 'post',
					'post_status'         => self::statuses_for( $audience ),
					'cat'                 => $term->term_id,
					'numberposts'         => $batch,
					'offset'              => $page * $batch,
					'orderby'             => 'date',
					'order'               => 'DESC',
					'suppress_filters'    => false,
					'ignore_sticky_posts' => true,
				)
			);

			foreach ( $found as $post ) {
				if ( ! self::passes( $post, $levels ) ) {
					continue;
				}

				$allowed[] = $post;

				if ( count( $allowed ) >= $max ) {
					return $allowed;
				}
			}

			if ( count( $found ) < $batch ) {
				break;
			}
		}

		return $allowed;
	}

	/**
	 * Whether a post is one a card lists for this audience and reader: a post in the Updates category,
	 * at one of the audience's levels, in one of its statuses, that the reader may open. The same tests
	 * `posts()` puts each row to, for one post (1.123.71, the Administrator Dashboard's frame asks it of
	 * the post being drawn).
	 *
	 * @param mixed  $post     A post, or anything else.
	 * @param string $audience Whose card.
	 * @return bool
	 */
	public static function lists( $post, $audience = '' ) {
		$term = self::term();

		if ( ! $post instanceof WP_Post || ! $term || 'post' !== $post->post_type ) {
			return false;
		}

		// The category or any under it, as `posts()` reads it: a query by `cat` includes the children (the
		// release's review, 1.123.71).
		$terms = array_merge( array( (int) $term->term_id ), array_map( 'intval', (array) get_term_children( (int) $term->term_id, 'category' ) ) );

		if ( ! in_array( $post->post_status, self::statuses_for( $audience ), true ) || ! has_term( $terms, 'category', $post ) ) {
			return false;
		}

		return self::passes( $post, self::levels_for( $audience ) );
	}

	/**
	 * The gates every listed post passes: its level is one of the card's, the reader may view it, and a
	 * private one is one they may read.
	 *
	 * @param WP_Post       $post   The post.
	 * @param string[]|null $levels The card's levels, or null for the viewer's.
	 * @return bool
	 */
	private static function passes( WP_Post $post, $levels ) {
		if ( null !== $levels && ! in_array( WPCPM_Content_Access::get_level( $post ), $levels, true ) ) {
			return false;
		}

		if ( ! WPCPM_Content_Access::can_view( $post ) ) {
			return false;
		}

		return 'private' !== $post->post_status || current_user_can( 'read_post', $post->ID );
	}

	/**
	 * The "Updates" half of the Resources section.
	 *
	 * Built from the same `wpcpm-student__*` classes as everything else on the card, so the
	 * theme dresses it without being told about it.
	 *
	 * @param string $audience `student` or `mentor`, deciding whose announcements are listed.
	 * @return string
	 */
	public static function render_column( $audience = '' ) {
		// One more than are shown, which is what says whether there is anything past the column
		// without a second query - and says it about posts *this* reader may see. The term's own
		// count includes levels they cannot read, so it would offer "All updates" to somebody
		// whose archive holds exactly what they are already looking at.
		$posts = self::posts( self::LIMIT + 1, $audience );
		$more  = count( $posts ) > self::LIMIT;
		$posts = array_slice( $posts, 0, self::LIMIT );

		$out  = '<div class="wpcpm-resources__col wpcpm-resources__col--updates">';
		$out .= sprintf(
			'<h3 class="wpcpm-student__heading">%s</h3>',
			esc_html__( 'Program updates and announcements', 'wpcredits-program-manager' )
		);

		if ( ! $posts ) {
			// Said rather than left blank: an empty half-column under a heading reads as
			// something that failed to load.
			$out .= sprintf(
				'<p class="wpcpm-student__note wpcpm-updates__empty">%s</p>',
				esc_html__( 'Nothing new right now.', 'wpcredits-program-manager' )
			);

			return $out . '</div>';
		}

		$out .= '<ul class="wpcpm-updates">';

		// The title alone, as every other link in the column: core puts "Private: " before a
		// private post's title, and only Administrators are ever shown one here. Taken off again
		// below, so no other title on the page loses the prefix.
		$plain_title = static function () {
			return '%s';
		};

		add_filter( 'private_title_format', $plain_title );

		foreach ( $posts as $post ) {
			$out .= sprintf(
				'<li class="wpcpm-updates__item"><a class="wpcpm-updates__link" href="%1$s">%2$s</a>'
					. '<span class="wpcpm-updates__date">%3$s</span></li>',
				esc_url( (string) get_permalink( $post ) ),
				esc_html( get_the_title( $post ) ),
				esc_html( get_the_date( '', $post ) )
			);
		}

		remove_filter( 'private_title_format', $plain_title );

		$out .= '</ul>';

		if ( $more ) {
			$term = self::term();
			$link = $term ? get_term_link( $term ) : '';

			// Core answers a WP_Error when it cannot build the link, and a link to nowhere is not worth offering.
			if ( is_string( $link ) && '' !== $link ) {
				$out .= sprintf(
					'<p class="wpcpm-student__note"><a class="wpcpm-updates__more" href="%1$s">%2$s</a></p>',
					esc_url( $link ),
					esc_html__( 'All updates', 'wpcredits-program-manager' )
				);
			}
		}

		return $out . '</div>';
	}
}
