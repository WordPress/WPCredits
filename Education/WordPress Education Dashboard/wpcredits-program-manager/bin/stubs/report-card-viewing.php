<?php
/**
 * Shared integration checks for Viewing as mentor and Viewing as student in the dashboards' frame.
 *
 * Included from bin/test-mentor-report-frame.php and bin/test-student-report-frame.php.
 *
 * @package WPCreditsProgramManager
 */

// phpcs:disable

if ( ! function_exists( 'wpcpm_check_report_card_viewing' ) ) {
	/**
	 * Verify the legacy and shared-parts branches of a Report Card's Viewing as control, run switcher-pick.js on its
	 * rendered forms, and keep the long-name drawings for the layout harness.
	 *
	 * @param array $spec Card-specific callbacks and expected values.
	 */
	function wpcpm_check_report_card_viewing( array $spec ): void {
		$surface       = (string) $spec['surface'];
		$class         = (string) $spec['class'];
		$parts_method  = (string) $spec['parts_method'];
		$prep_method   = (string) $spec['prepare_method'];
		$page_title    = (string) $spec['page_title'];
		$switcher_id   = (string) $spec['switcher_id'];
		$arg           = (string) $spec['arg'];
		$chosen_id     = (string) $spec['chosen_id'];
		$chosen_name   = (string) $spec['chosen_name'];
		$choice_title  = (string) $spec['choice_title'];
		$note_words    = (string) $spec['note_words'];
		$sample_view   = (string) $spec['sample_view'];
		$views         = (array) $spec['views'];
		$draw          = $spec['draw'];

		$cut = static function ( string $html, string $from, string $to ): string {
			$start = strpos( $html, $from );
			if ( false === $start ) {
				return '';
			}
			$end = strpos( $html, $to, $start );
			return false === $end ? '' : substr( $html, $start, $end + strlen( $to ) - $start );
		};

		$hidden_of = static function ( string $html ) use ( $switcher_id ): array {
			foreach ( preg_split( '#(?=<form )#', $html ) as $part ) {
				$end  = strpos( $part, '</form>' );
				$form = false === $end ? $part : substr( $part, 0, $end );
				if ( 0 !== strpos( $form, '<form ' ) || false === strpos( $form, 'id="' . $switcher_id . '"' ) ) {
					continue;
				}
				preg_match_all( '#<input type="hidden" name="([^"]*)" value="([^"]*)" />#', $form, $matches, PREG_SET_ORDER );
				$out = array();
				foreach ( $matches as $one ) {
					if ( 'page_id' !== $one[1] ) {
						$out[ html_entity_decode( $one[1], ENT_QUOTES ) ] = html_entity_decode( $one[2], ENT_QUOTES );
					}
				}
				return $out;
			}
			return array();
		};

		$main_of = static function ( string $html ): string {
			$at = strpos( $html, '<div class="wpcpm-frame__main">' );
			if ( false === $at ) {
				return $html;
			}
			$inner = substr( $html, $at + strlen( '<div class="wpcpm-frame__main">' ) );
			return (string) preg_replace( '#</div></div></div>\s*$#', '', $inner );
		};

		echo "\n=== Viewing as $surface on the shared parts ===\n";

		WPCPM_UI::set_live( array( 'administrator', 'institution' ) );
		try {
			// 1. Old branch md5 pins while report-cards is off: every surface on but the Report Cards.
			ck(
				"$surface viewing: with report-cards off, every pinned Administrator drawing matches the base md5 byte for byte",
				( $spec['draw_pins'] )(),
				$spec['pins']
			);

			// 2. Surface isolation while report-cards is in WPCPM_UI::live().
			WPCPM_UI::set_live( array( 'administrator', 'institution', 'sponsor', 'report-cards' ) );

			$call_parts = static function () use ( $class, $parts_method ) {
				if ( ! method_exists( $class, $parts_method ) ) {
					return null;
				}
				$ref = new ReflectionMethod( $class, $parts_method );
				if ( PHP_VERSION_ID < 80100 ) {
					$ref->setAccessible( true );
				}
				return $ref->invoke( null );
			};

			$call_prepare = static function ( WP_User $subject, string $view ) use ( $class, $prep_method ) {
				if ( ! method_exists( $class, $prep_method ) ) {
					return array( 'printed' => null, 'returned' => null );
				}
				$ref = new ReflectionMethod( $class, $prep_method );
				if ( PHP_VERSION_ID < 80100 ) {
					$ref->setAccessible( true );
				}
				ob_start();
				$returned = $ref->invoke( null, $subject, $view );
				$printed  = (string) ob_get_clean();
				return array(
					'printed'  => false !== strpos( $printed, '<form class="wpcpm-ui-viewing"' ),
					'returned' => '' !== (string) $returned && false !== strpos( (string) $returned, '<form class="wpcpm-ui-viewing"' ),
				);
			};

			$subject   = $spec['subject']();
			$isolation = array();
			foreach ( array( '', 'institution', 'administrator', 'sponsor', 'report-cards' ) as $active_surface ) {
				if ( '' !== $active_surface ) {
					WPCPM_UI::enter( $active_surface );
				}
				try {
					$isolation[ '' === $active_surface ? 'none' : $active_surface ] = array(
						'on'   => $call_parts(),
						'prep' => $call_prepare( $subject, $sample_view ),
					);
				} finally {
					if ( '' !== $active_surface ) {
						WPCPM_UI::leave();
					}
				}
			}

			ck(
				"$surface viewing: the parts branch runs only when report-cards is live and active; no surface and other surfaces keep the old branch",
				$isolation,
				array(
					'none'          => array( 'on' => false, 'prep' => array( 'printed' => true, 'returned' => false ) ),
					'institution'   => array( 'on' => false, 'prep' => array( 'printed' => true, 'returned' => false ) ),
					'administrator' => array( 'on' => false, 'prep' => array( 'printed' => true, 'returned' => false ) ),
					'sponsor'       => array( 'on' => false, 'prep' => array( 'printed' => true, 'returned' => false ) ),
					'report-cards'  => array( 'on' => true, 'prep' => array( 'printed' => false, 'returned' => true ) ),
				)
			);

			// 3. Head-row placement across every Administrator view when report-cards is on. A card with a link of its own there
			// (`row_link`, its words) has it before the control.
			$link = isset( $spec['row_link'] ) ? '<a class="wpcpm-ui-head-row__link" href="[^"]+">' . preg_quote( $spec['row_link'], '~' ) . '</a>' : '';
			$open = preg_quote( '<div class="wpcpm-ui-head-row">', '~' );
			$form = preg_quote( '<form class="wpcpm-ui-viewing" method="get" data-wpcpm-pick-submits>', '~' );
			$title = '<h2 class="wpcpm-head__title">(?:(?!</h2>).)*</h2>';
			$tools = '' === $link ? $form : '<div class="wpcpm-ui-head-row__tools">' . $link . $form;
			$placements = array();
			$expected   = array();
			foreach ( $views as $view ) {
				$html      = $draw( $view, false, false, true );
				$head_open = strpos( $html, '<header class="wpcpm-head' );
				$head_end  = strpos( $html, '</header>' );
				$form_pos  = strpos( $html, '<form class="wpcpm-ui-viewing"' );

				$placements[ $view ] = array(
					'h1_count'       => substr_count( $html, '<h1' ),
					'switcher_count' => substr_count( $html, 'id="' . $switcher_id . '"' ),
					'in_head_row'    => 1 === preg_match( '~<div class="wpcpm-head__copy">' . preg_quote( '<h1 class="wpcpm-head__eyebrow">' . $page_title . '</h1>', '~' ) . $open . $title . $tools . '~s', $html ),
					'inside_header'  => false !== $head_open && false !== $form_pos && false !== $head_end && $head_open < $form_pos && $form_pos < $head_end,
					'after_title'    => false !== $form_pos && $form_pos > (int) strpos( $html, '<h2 class="wpcpm-head__title">' ),
				);
				$expected[ $view ] = array(
					'h1_count'       => 1,
					'switcher_count' => 1,
					'in_head_row'    => true,
					'inside_header'  => true,
					'after_title'    => true,
				);
			}

			ck(
				"$surface viewing: with report-cards on, every Administrator view places the H1, the title and the compact control in wpcpm-ui-head-row inside the head",
				$placements,
				$expected
			);

			// 4. Bare page (theme prints its own H1).
			$bare = $draw( $sample_view, false, false, false );
			ck(
				"$surface viewing: while the theme prints the H1, wpcpm-ui-head-row holds the title and the compact control with no H1 and no language picker",
				array(
					substr_count( $bare, '<h1' ),
					1 === preg_match( '~<div class="wpcpm-head__copy">' . $open . $title . $tools . '~s', $bare ),
					substr_count( $bare, 'id="' . $switcher_id . '"' ),
					substr_count( $bare, 'wpcpm-language' ),
				),
				array( 0, true, 1, 0 )
			);

			// 5. Card-specific Administrator chrome check.
			$extra = ( $spec['extra_parts_check'] )();
			ck(
				"$surface viewing: Administrator chrome around the head matches the card's contract when report-cards is on",
				$extra[0],
				$extra[1]
			);

			// 6. No wpcpm-ui-head-row on the reader's own card, a single-entry list, or the choice state.
			$own_page    = $draw( 'overview', false, true, true );
			$single_page = ( $spec['draw_single'] )();
			$choice_page = $draw( $sample_view, true, false, true );

			ck(
				"$surface viewing: the reader's own card, a single-entry list and the choice state print no wpcpm-ui-head-row",
				array(
					false === strpos( $own_page, 'wpcpm-ui-head-row' ) && false === strpos( $own_page, 'wpcpm-ui-viewing' ),
					false === strpos( $single_page, 'wpcpm-ui-head-row' ) && false === strpos( $single_page, 'wpcpm-ui-viewing' ),
					false === strpos( $choice_page, 'wpcpm-ui-head-row' ),
					(int) strpos( $choice_page, '</header>' ) < (int) strpos( $choice_page, '<div class="wpcpm-report-card__choice"><form class="wpcpm-ui-viewing" method="get" data-wpcpm-pick-submits>' ),
				),
				array( true, true, true, true )
			);

			// 7. Compact form attributes, scripts enqueued, full-name title, and keeping wpcpm_view across views and choice.
			$overview_admin = $draw( 'overview', false, false, true );
			$scripts_loaded = ( $spec['scripts_enqueued'] )();
			$overview_form  = $cut( $overview_admin, '<form class="wpcpm-ui-viewing"', '</form>' );
			$choice_form    = $cut( $choice_page, '<form class="wpcpm-ui-viewing"', '</form>' );

			ck(
				"$surface viewing: compact form is marked for pick-submit, wraps Show in data-wpcpm-noscript, sets title on both boxes and enqueues both scripts",
				array(
					0 === strpos( $overview_form, '<form class="wpcpm-ui-viewing" method="get" data-wpcpm-pick-submits>' ),
					false !== strpos( $overview_form, '<span class="wpcpm-ui-viewing__show" data-wpcpm-noscript><button type="submit" class="wpcpm-btn wpcpm-btn--secondary">Show</button></span>' ),
					substr_count( $overview_form, ' title="' . htmlspecialchars( $chosen_name, ENT_QUOTES ) . '"' ),
					substr_count( $choice_form, ' title=' ),
					false !== strpos( $overview_form, '<span class="screen-reader-text" id="' . $switcher_id . '-note">' . htmlspecialchars( $note_words, ENT_QUOTES ) . '</span>' ),
					in_array( 'wpcpm-parts', $scripts_loaded, true ),
					in_array( 'wpcpm-switcher', $scripts_loaded, true ),
				),
				array( true, true, 2, 0, true, true, true )
			);

			$sample_admin = $draw( $sample_view, false, false, true );
			$empty_sub    = ( $spec['draw_empty_choice'] )( $sample_view );

			ck(
				"$surface viewing: keeping wpcpm_view across views and choice opens the picked person on that view, and an empty submission stays on the choice",
				array(
					$hidden_of( $overview_admin ),
					$hidden_of( $sample_admin ),
					$hidden_of( $choice_page ),
					false !== strpos( $sample_admin, 'wpcpm-' . $surface . '--' . $sample_view ),
					1 === preg_match( '#<option value="' . preg_quote( $chosen_id, '#' ) . '" selected=[\'"]selected[\'"]>#', $sample_admin ),
					false !== strpos( $empty_sub, '<h2 class="wpcpm-head__title">' . $choice_title . '</h2>' ),
					1 === preg_match( '#<option value="" data-wpcpm-blank selected=[\'"]selected[\'"]>' . preg_quote( $choice_title, '#' ) . '</option>#', $empty_sub ),
				),
				array(
					array(),
					array( 'wpcpm_view' => $sample_view ),
					array( 'wpcpm_view' => $sample_view ),
					true,
					true,
					true,
					true,
				)
			);

			// Keep layout harness cases with report-cards live and the 40-character name.
			if ( function_exists( 'wpcpm_layout_keep' ) ) {
				wpcpm_layout_keep( "Viewing as $surface: Administrator viewing the 40-character $surface, Overview head", $main_of( $overview_admin ), $surface );
				wpcpm_layout_keep( "Viewing as $surface: Administrator viewing the 40-character $surface, $sample_view head", $main_of( $sample_admin ), $surface );
				wpcpm_layout_keep( "Viewing as $surface: the choice state", $main_of( $choice_page ), $surface );
			}

			// 8. Real scripts (switcher.js and parts.js) driven by node on this card's rendered forms.
			$node = trim( (string) shell_exec( 'command -v node 2>/dev/null' ) );
			if ( '' === $node ) {
				echo "skip switcher-pick was not run for $surface: node is not on the path\n";
			} else {
				$forms   = ( $spec['pick_forms'] )();
				$process = proc_open(
					escapeshellarg( $node ) . ' ' . escapeshellarg( WPCPM_PLUGIN_DIR . 'bin/js/switcher-pick.js' ) . ' ' . escapeshellarg( WPCPM_PLUGIN_DIR . 'assets/js/switcher.js' ) . ' ' . escapeshellarg( WPCPM_PLUGIN_DIR . 'assets/js/parts.js' ) . ' - 2>&1',
					array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ) ),
					$pipes
				);
				fwrite( $pipes[0], (string) json_encode( $forms ) );
				fclose( $pipes[0] );
				$lines = explode( "\n", rtrim( (string) stream_get_contents( $pipes[1] ) ) );
				fclose( $pipes[1] );
				$status  = proc_close( $process );
				$ran     = 0;
				$differ  = 0;
				$summary = null;

				foreach ( $lines as $line ) {
					if ( 0 === strpos( $line, 'ok   ' ) ) {
						++$ran;
					} elseif ( 0 === strpos( $line, 'FAIL ' ) ) {
						++$ran;
						++$differ;
						echo $line . "\n";
					} elseif ( 0 === strpos( $line, '       ' ) ) {
						echo $line . "\n";
					} elseif ( preg_match( '/^(\d+) scenarios, (\d+) differ$/', trim( $line ), $counts ) ) {
						$summary = array( (int) $counts[1], (int) $counts[2] );
					}
				}

				ck( "$surface viewing: switcher-pick.js ran all scenarios with 0 failures", array( $ran > 0, $summary, $status ), array( true, array( $ran, 0 ), 0 ) );
			}
		} finally {
			WPCPM_UI::set_live( null );
		}
	}
}
