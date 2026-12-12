<?php
/**
 * Activation / deactivation.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync;

use Opalina\ShopeeSync\Auth\LegacyMigrator;
use Opalina\ShopeeSync\Db\Schema;
use Opalina\ShopeeSync\Support\Settings;
use Opalina\ShopeeSync\Sync\Scheduler;

defined( 'ABSPATH' ) || exit;

final class Installer {

	public static function activate(): void {
		Schema::install();
		Caps::add_to_roles();
		if ( false === get_option( Settings::OPTION ) ) {
			add_option( Settings::OPTION, Settings::DEFAULTS, '', false );
		}
		LegacyMigrator::run();
		delete_transient( Scheduler::CHECK_TRANSIENT );
	}

	public static function deactivate(): void {
		Scheduler::unschedule_all();
	}
}
