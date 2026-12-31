<?php
/**
 * Need help? and the AI Mentor as small as the page of Settings asks them, for a suite that is about the other pages:
 * switched on, a provider that answers, two passages, nothing counted. Their own suite, bin/test-help-settings.php, runs the
 * real classes. A class the suite has already is left alone.
 */

if ( ! class_exists( 'WPCPM_Handbook' ) ) {
	class WPCPM_Handbook {
		const ACTION_REBUILD = 'wpcpm_guide_rebuild', FLASH = 'wpcpm-handbook-rebuild';
		public static function is_enabled() { return (bool) WPCPM_Settings::get_value( 'handbook_enabled', true ); }
	}
}
if ( ! class_exists( 'WPCPM_Tutor_Store' ) ) {
	class WPCPM_Tutor_Store { const KEEP_DAYS = 90; }
}
if ( ! class_exists( 'WPCPM_Handbook_Assistant' ) ) {
	class WPCPM_Handbook_Assistant { const ARG = 'wpcpm_ask', MAX_LENGTH = 400; }
}
if ( ! class_exists( 'WPCPM_Handbook_Answer' ) ) {
	class WPCPM_Handbook_Answer {
		const DAILY_CAP = 300, KEPT_PREFIX = 'wpcpm_hb_kept_', KEPT_SECONDS = 600;
		public static function provider_state() { return 'ready'; }
		public static function provider_label() { return 'Google'; }
		public static function model() { return (string) WPCPM_Settings::get_value( 'handbook_model', '' ); }
		public static function ready() { return true; }
		public static function person_day() { return 60; }
		public static function counts( $days = 7 ) { return array(); }
		public static function forget_check() {}
	}
}
if ( ! class_exists( 'WPCPM_Guide_Index' ) ) {
	class WPCPM_Guide_Index {
		public static function count() { return 2; }
		public static function sources() { return array(); }
	}
}
if ( ! class_exists( 'WPCPM_Guide_Sources' ) ) {
	class WPCPM_Guide_Sources { const LOCK = 'wpcpm_guide_index_lock', LOCK_TTL = 300, OPT_HANDBOOK = 'wpcpm_guide_handbook_state'; }
}
if ( ! class_exists( 'WPCPM_Lock' ) ) {
	class WPCPM_Lock { public static function until( $name ) { return 0; } }
}
if ( ! class_exists( 'WPCPM_Tutor' ) ) {
	class WPCPM_Tutor {
		const OPT_PERSONA = 'wpcpm_tutor_persona', FIELD_PERSONA = 'tutor_persona', OPEN_STUDENTS = 'students', OPEN_LISTED = 'listed';
		public static function open_mode( $settings = null ) { return (string) WPCPM_Settings::get_value( 'tutor_open', 'students' ); }
		public static function accounts_as_typed() { return array_filter( explode( "\n", (string) WPCPM_Settings::get_value( 'tutor_accounts', '' ) ) ); }
		public static function site_turns_setting() { return (int) WPCPM_Settings::get_value( 'tutor_site_turns', 300 ); }
		public static function default_persona() { return 'You are the AI Mentor.'; }
		public static function save_persona( $text, $drawn = '' ) { update_option( self::OPT_PERSONA, (string) $text ); return true; }
		public static function persona_mark( $text ) { return WPCPM_Settings::fingerprint( (string) $text ); }
		public static function counts( $days = 7 ) { return array(); }
	}
}

require_once WPCPM_PLUGIN_DIR . 'includes/class-wpcpm-admin-redirects.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-help-folds.php';
require_once WPCPM_PLUGIN_DIR . 'includes/modules/class-wpcpm-help-settings.php';
