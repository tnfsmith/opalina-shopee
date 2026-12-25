<?php
/**
 * Something is wrong with one photo itself: trying it again gives the same answer, other photos may well work.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Support;

defined( 'ABSPATH' ) || exit;

final class PhotoException extends SyncException {}
