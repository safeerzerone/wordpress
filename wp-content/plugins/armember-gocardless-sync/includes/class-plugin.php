<?php
/**
 * Boot: registers hooks once ARMember, WooCommerce and the GoCardless gateway are loaded.
 *
 * @package ARMGCS
 */

namespace ARMGCS;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Plugin {

	public static function boot() {
		Installer::maybe_install();
		Admin::hooks();
		Scheduler::hooks();
		Webhook::hooks();
		Failure_Guard::hooks();
		add_action( 'init', function () {
			if ( wp_get_schedule( Scheduler::DAILY ) !== Scheduler::EVERY ) {
				Scheduler::schedule();
			}
		} );
	}
}
