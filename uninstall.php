<?php
/**
 * File path: uninstall.php
 *
 * WordPress runs this file when an owner deletes Nonprofit Manager from the
 * Plugins screen. We delete data only when the owner ticked "Delete all data
 * on uninstall" on General Settings. Left off, the default, we keep every
 * record for a reinstall. See includes/npmp-uninstall.php.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/npmp-uninstall.php';

npmp_uninstall_run();
