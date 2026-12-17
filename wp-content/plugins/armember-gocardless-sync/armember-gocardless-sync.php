<?php
/**
 * Plugin Name: ARMember GoCardless Sync
 * Description: Reconciles existing GoCardless (Direct Debit / Pay by Bank) payments with ARMember Pro subscriptions. It never creates payments, mandates or subscriptions in GoCardless.
 * Version:     1.0.0
 * Requires PHP: 7.4
 * Author:      Internal
 * License:     GPL-2.0-or-later
 *
 * @package ARMGCS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ARMGCS_VERSION', '1.0.0' );
define( 'ARMGCS_FILE', __FILE__ );
define( 'ARMGCS_DIR', plugin_dir_path( __FILE__ ) );

// Pure logic (no WordPress calls): unit-testable.
require_once ARMGCS_DIR . 'includes/core/interfaces.php';
require_once ARMGCS_DIR . 'includes/core/class-gc-status.php';
require_once ARMGCS_DIR . 'includes/core/class-policy.php';
require_once ARMGCS_DIR . 'includes/core/class-reconciler.php';
// WordPress / ARMember / WooCommerce bound.
require_once ARMGCS_DIR . 'includes/class-settings.php';
require_once ARMGCS_DIR . 'includes/class-installer.php';
require_once ARMGCS_DIR . 'includes/class-wp-store.php';
require_once ARMGCS_DIR . 'includes/class-http.php';
require_once ARMGCS_DIR . 'includes/class-gc-client.php';
require_once ARMGCS_DIR . 'includes/class-gc-directory.php';
require_once ARMGCS_DIR . 'includes/class-hints.php';
require_once ARMGCS_DIR . 'includes/class-arm-adapter.php';
require_once ARMGCS_DIR . 'includes/class-eligibility.php';
require_once ARMGCS_DIR . 'includes/class-failure-guard.php';
require_once ARMGCS_DIR . 'includes/class-scheduler.php';
require_once ARMGCS_DIR . 'includes/class-webhook.php';
require_once ARMGCS_DIR . 'includes/admin/class-admin.php';
require_once ARMGCS_DIR . 'includes/class-plugin.php';

register_activation_hook( __FILE__, array( 'ARMGCS\\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'ARMGCS\\Scheduler', 'unschedule' ) );

// After ARMember, WooCommerce and the GoCardless gateway have loaded.
add_action( 'plugins_loaded', array( 'ARMGCS\\Plugin', 'boot' ), 40 );
