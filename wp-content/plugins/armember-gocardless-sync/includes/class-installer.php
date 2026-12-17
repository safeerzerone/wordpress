<?php
/**
 * Creates this plugin's own tables. ARMember tables are never altered.
 *
 * @package ARMGCS
 */

namespace ARMGCS;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Installer {

	const DB_VERSION = '1';

	public static function t( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'armgcs_' . $name;
	}

	public static function activate() {
		self::install();
		Scheduler::schedule();
	}

	public static function maybe_install() {
		if ( get_option( 'armgcs_db_version' ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();

		$pay = self::t( 'payments' );
		dbDelta( "CREATE TABLE {$pay} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  gc_payment_id varchar(40) NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  plan_id bigint(20) unsigned NOT NULL DEFAULT 0,
  gc_customer_id varchar(40) NOT NULL DEFAULT '',
  gc_mandate_id varchar(40) NOT NULL DEFAULT '',
  gc_subscription_id varchar(40) NOT NULL DEFAULT '',
  wc_order_id bigint(20) unsigned NOT NULL DEFAULT 0,
  cycle_key varchar(40) NOT NULL DEFAULT '',
  cycle_type varchar(20) NOT NULL DEFAULT '',
  amount decimal(12,2) NOT NULL DEFAULT 0,
  currency varchar(8) NOT NULL DEFAULT '',
  charge_ts bigint(20) unsigned NOT NULL DEFAULT 0,
  payment_kind varchar(24) NOT NULL DEFAULT '',
  scheme varchar(32) NOT NULL DEFAULT '',
  gc_status varchar(40) NOT NULL DEFAULT '',
  arm_status varchar(20) NOT NULL DEFAULT '',
  arm_log_id bigint(20) unsigned NOT NULL DEFAULT 0,
  success_applied tinyint(1) NOT NULL DEFAULT 0,
  recovered tinyint(1) NOT NULL DEFAULT 0,
  completed_before int(11) NOT NULL DEFAULT -1,
  needs_review tinyint(1) NOT NULL DEFAULT 0,
  review_reason varchar(120) NOT NULL DEFAULT '',
  failure_reason text,
  sync_error text,
  status_changed_ts bigint(20) unsigned NOT NULL DEFAULT 0,
  last_checked bigint(20) unsigned NOT NULL DEFAULT 0,
  created_ts bigint(20) unsigned NOT NULL DEFAULT 0,
  updated_ts bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY gc_payment_id (gc_payment_id),
  KEY user_plan (user_id,plan_id),
  KEY gc_status (gc_status),
  KEY needs_review (needs_review)
) {$c};" );

		$hist = self::t( 'history' );
		dbDelta( "CREATE TABLE {$hist} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  gc_payment_id varchar(40) NOT NULL,
  previous_status varchar(40) NOT NULL DEFAULT '',
  new_status varchar(40) NOT NULL DEFAULT '',
  source varchar(20) NOT NULL DEFAULT '',
  execution_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_ts bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY gc_payment_id (gc_payment_id)
) {$c};" );

		$audit = self::t( 'audit' );
		dbDelta( "CREATE TABLE {$audit} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  execution_id bigint(20) unsigned NOT NULL DEFAULT 0,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  plan_id bigint(20) unsigned NOT NULL DEFAULT 0,
  gc_payment_id varchar(40) NOT NULL DEFAULT '',
  previous_status varchar(40) NOT NULL DEFAULT '',
  new_status varchar(40) NOT NULL DEFAULT '',
  result varchar(255) NOT NULL DEFAULT '',
  error_type varchar(20) NOT NULL DEFAULT 'none',
  message text,
  created_ts bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY execution_id (execution_id),
  KEY user_id (user_id),
  KEY error_type (error_type)
) {$c};" );

		$runs = self::t( 'runs' );
		dbDelta( "CREATE TABLE {$runs} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  trigger_type varchar(20) NOT NULL DEFAULT '',
  status varchar(24) NOT NULL DEFAULT 'running',
  started_ts bigint(20) unsigned NOT NULL DEFAULT 0,
  ended_ts bigint(20) unsigned NOT NULL DEFAULT 0,
  last_activity_ts bigint(20) unsigned NOT NULL DEFAULT 0,
  members_checked int(11) NOT NULL DEFAULT 0,
  payments_checked int(11) NOT NULL DEFAULT 0,
  updated int(11) NOT NULL DEFAULT 0,
  pending int(11) NOT NULL DEFAULT 0,
  failed int(11) NOT NULL DEFAULT 0,
  skipped int(11) NOT NULL DEFAULT 0,
  errors int(11) NOT NULL DEFAULT 0,
  note text,
  PRIMARY KEY  (id)
) {$c};" );

		$mem = self::t( 'members' );
		dbDelta( "CREATE TABLE {$mem} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  plan_id bigint(20) unsigned NOT NULL DEFAULT 0,
  state varchar(20) NOT NULL DEFAULT '',
  reason varchar(80) NOT NULL DEFAULT '',
  gc_customer_id varchar(40) NOT NULL DEFAULT '',
  gc_mandate_id varchar(40) NOT NULL DEFAULT '',
  gc_subscription_id varchar(40) NOT NULL DEFAULT '',
  schedule_state varchar(24) NOT NULL DEFAULT '',
  link_source varchar(30) NOT NULL DEFAULT '',
  guard tinyint(1) NOT NULL DEFAULT 0,
  guard_reason varchar(80) NOT NULL DEFAULT '',
  pending_count int(11) NOT NULL DEFAULT 0,
  review_count int(11) NOT NULL DEFAULT 0,
  last_status varchar(40) NOT NULL DEFAULT '',
  last_error text,
  review_note text,
  next_due_ts bigint(20) unsigned NOT NULL DEFAULT 0,
  last_checked bigint(20) unsigned NOT NULL DEFAULT 0,
  updated_ts bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY user_plan (user_id,plan_id),
  KEY state (state),
  KEY guard (guard)
) {$c};" );

		update_option( 'armgcs_db_version', self::DB_VERSION, false );
	}
}
