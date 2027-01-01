<?php
/**
 * Non-secret plugin settings (secrets live in Auth\CredentialStore).
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Support;

use Opalina\ShopeeSync\Accounting\CloseWebhook;
use Opalina\ShopeeSync\Ads\AdsMarket;
use Opalina\ShopeeSync\Ads\AdsResearch;
use Opalina\ShopeeSync\Ai\AiBudget;
use Opalina\ShopeeSync\Ai\AiConfig;
use Opalina\ShopeeSync\Ai\TavilyKeys;
use Opalina\ShopeeSync\Ai\TavilyResearch;
use Opalina\ShopeeSync\Api\Environment;
use Opalina\ShopeeSync\Catalog\ContentSync;
use Opalina\ShopeeSync\Catalog\PriceRule;
use Opalina\ShopeeSync\Catalog\ShopLimits;
use Opalina\ShopeeSync\Costs\AdsTax;

defined( 'ABSPATH' ) || exit;

final class Settings {

	const OPTION = 'opl_shopee_settings';

	const DEFAULTS = [
		'active_env'               => 'live',
		'sync_paused'              => false,
		'orders_interval'          => 15,
		'products_interval'        => 60,
		'returns_interval'         => 60,
		'escrow_interval'          => 60,
		'notify_email'             => '',
		'buyer_retention_months'   => 0,
		'log_retention_days'       => 30,
		'delete_data_on_uninstall' => false,
		'bot_include_buyer'        => false,
		'close_webhook_url'        => '',
		'close_webhook_on_close'   => false,
		'stock_sync'               => false,
		'waybills'                 => false,
		'stock_buffer'             => 0,
		'catalog_template'         => 0,
		'catalog_pictures'         => 'auto',
		'shop_kind'                => 'mall',
		'mall_images'              => ShopLimits::DEFAULTS['mall']['images'],
		'mall_description'         => ShopLimits::DEFAULTS['mall']['description'],
		'normal_images'            => ShopLimits::DEFAULTS['normal']['images'],
		'normal_description'       => ShopLimits::DEFAULTS['normal']['description'],
		'shopee_price'             => 'sale',
		'shopee_price_percent'     => 0.0,
		'shopee_price_categories'  => [],
		'shopee_chain_price'       => 399000,
		'woo_chain_price'          => 266000,
		'shopee_weight'            => 100,
		'shopee_length'            => 12,
		'shopee_width'             => 10,
		'shopee_height'            => 5,
		'ai_enabled'               => false,
		'ai_lan'                   => false,
		'ai_url'                   => AiConfig::DEFAULT_URL,
		'ai_model'                 => '',
		'ai_image_model'           => AiConfig::IMAGE_MODEL,
		'ai_image_quality'         => AiConfig::QUALITY,
		'ai_context'               => 0,
		'ai_reasoning'             => AiBudget::AUTO,
		'ai_search'                => '',
		'ai_research'              => '',
		'ai_research_times'        => 1,
		'ai_tavily_rotate'         => 'quota',
		'ads_sync'                 => false,
		'ads_cap_day'              => 0,
		'ads_cap_month'            => 0,
		'ads_ai'                   => false,
		'ads_write'                => false,
		'ads_budget_min'           => 0,
		'ads_budget_max'           => 0,
		'ads_roas_min'             => 0.0,
		'ads_roas_max'             => 0.0,
		'ads_tax'                  => AdsTax::AUTO,
	];

	/** Chu kỳ cho phép (phút). */
	const INTERVALS = [ 5, 10, 15, 30, 60, 120, 360, 720, 1440 ];

	/** @var array<string,mixed>|null */
	private $cache = null;

	/**
	 * @return array<string,mixed>
	 */
	public function all(): array {
		if ( null === $this->cache ) {
			$saved       = get_option( self::OPTION, [] );
			$saved       = is_array( $saved ) ? array_intersect_key( $saved, self::DEFAULTS ) : [];
			$this->cache = $this->sanitize( array_merge( self::DEFAULTS, $saved ) );
		}
		return $this->cache;
	}

	/**
	 * @return mixed
	 */
	public function get( string $key ) {
		$all = $this->all();
		return $all[ $key ] ?? null;
	}

	/**
	 * @param array<string,mixed> $values Partial settings.
	 * @return array<string,mixed>
	 */
	public function update( array $values ): array {
		$clean = $this->sanitize( array_merge( $this->all(), array_intersect_key( $values, self::DEFAULTS ) ) );
		update_option( self::OPTION, $clean, true );
		$this->cache = $clean;
		return $clean;
	}

	/**
	 * @param array<string,mixed> $v Raw values.
	 * @return array<string,mixed>
	 */
	public function sanitize( array $v ): array {
		$out                = self::DEFAULTS;
		$out['active_env']  = in_array( $v['active_env'] ?? '', Environment::ENVS, true ) ? $v['active_env'] : 'live';
		$out['sync_paused'] = ! empty( $v['sync_paused'] );
		foreach ( [ 'orders_interval', 'products_interval', 'returns_interval', 'escrow_interval' ] as $key ) {
			$minutes     = (int) ( $v[ $key ] ?? self::DEFAULTS[ $key ] );
			$out[ $key ] = in_array( $minutes, self::INTERVALS, true ) ? $minutes : self::DEFAULTS[ $key ];
		}
		$email                           = sanitize_email( (string) ( $v['notify_email'] ?? '' ) );
		$out['notify_email']             = is_email( $email ) ? $email : '';
		$out['buyer_retention_months']   = max( 0, min( 120, (int) ( $v['buyer_retention_months'] ?? 0 ) ) );
		$out['log_retention_days']       = max( 1, min( 365, (int) ( $v['log_retention_days'] ?? 30 ) ) );
		$out['delete_data_on_uninstall'] = ! empty( $v['delete_data_on_uninstall'] );
		$out['bot_include_buyer']        = ! empty( $v['bot_include_buyer'] );
		$out['close_webhook_url']        = CloseWebhook::sanitize_url( $v['close_webhook_url'] ?? '' );
		$out['close_webhook_on_close']   = ! empty( $v['close_webhook_on_close'] );
		$out['stock_sync']               = ! empty( $v['stock_sync'] );
		$out['waybills']                 = ! empty( $v['waybills'] );
		$out['stock_buffer']             = max( 0, min( 999, (int) ( $v['stock_buffer'] ?? 0 ) ) );
		$out['catalog_template']         = max( 0, (int) ( $v['catalog_template'] ?? 0 ) );
		$out['catalog_pictures']         = isset( ContentSync::LEADS[ $v['catalog_pictures'] ?? '' ] ) ? (string) $v['catalog_pictures'] : 'auto';
		$out['shop_kind']                = ShopLimits::kind( $v['shop_kind'] ?? '' );
		foreach ( array_keys( ShopLimits::KINDS ) as $kind ) {
			foreach ( array_keys( ShopLimits::RANGE ) as $what ) {
				$out[ $kind . '_' . $what ] = ShopLimits::number( $v[ $kind . '_' . $what ] ?? 0, $kind, $what );
			}
		}
		$out['shopee_price']            = 'regular' === ( $v['shopee_price'] ?? '' ) ? PriceRule::REGULAR : PriceRule::SALE;
		$out['shopee_price_percent']    = PriceRule::clean( $v['shopee_price_percent'] ?? 0 ) ?? 0.0;
		$out['shopee_price_categories'] = [];
		foreach ( (array) ( $v['shopee_price_categories'] ?? [] ) as $category => $percent ) {
			$percent = PriceRule::clean( $percent );
			if ( (int) $category > 0 && null !== $percent ) {
				$out['shopee_price_categories'][ (int) $category ] = $percent;
			}
		}
		foreach ( [ 'shopee_chain_price', 'woo_chain_price' ] as $key ) {
			$out[ $key ] = max( 0, min( PriceRule::MAX_CHAIN, (int) ( $v[ $key ] ?? self::DEFAULTS[ $key ] ) ) );
		}
		$out['shopee_weight'] = max( 1, min( 50000, (int) ( $v['shopee_weight'] ?? self::DEFAULTS['shopee_weight'] ) ) );
		foreach ( [ 'shopee_length', 'shopee_width', 'shopee_height' ] as $key ) {
			$out[ $key ] = max( 1, min( 200, (int) ( $v[ $key ] ?? self::DEFAULTS[ $key ] ) ) );
		}
		$out['ads_sync'] = ! empty( $v['ads_sync'] );
		foreach ( [ 'ads_cap_day', 'ads_cap_month', 'ads_budget_min', 'ads_budget_max' ] as $key ) {
			$out[ $key ] = max( 0, min( 1000000000, (int) ( $v[ $key ] ?? 0 ) ) );
		}
		foreach ( [ 'ads_roas_min', 'ads_roas_max' ] as $key ) {
			$out[ $key ] = round( max( 0, min( 1000, (float) ( $v[ $key ] ?? 0 ) ) ), 1 );
		}
		$out['ads_tax'] = AdsTax::mode( $v['ads_tax'] ?? '' );
		$out['ads_ai']  = ! empty( $v['ads_ai'] );
		// Không có mức trần thì không được ghi lên Shopee.
		$out['ads_write']         = ! empty( $v['ads_write'] ) && $out['ads_budget_max'] > 0 && $out['ads_cap_day'] > 0;
		$context                  = (int) ( $v['ai_context'] ?? 0 );
		$reasoning                = (string) ( $v['ai_reasoning'] ?? '' );
		$out['ai_enabled']        = ! empty( $v['ai_enabled'] );
		$out['ai_lan']            = ! empty( $v['ai_lan'] );
		$out['ai_url']            = AiConfig::sanitize_url( $v['ai_url'] ?? '', $out['ai_lan'] );
		$out['ai_model']          = AiConfig::sanitize_model( $v['ai_model'] ?? '' );
		$image                    = AiConfig::sanitize_model( $v['ai_image_model'] ?? '' );
		$out['ai_image_model']    = '' !== $image ? $image : AiConfig::IMAGE_MODEL;
		$out['ai_image_quality']  = AiConfig::quality( $v['ai_image_quality'] ?? '' );
		$out['ai_context']        = in_array( $context, AiBudget::CONTEXTS, true ) ? $context : 0;
		$out['ai_reasoning']      = isset( AiBudget::LEVELS[ $reasoning ] ) ? $reasoning : AiBudget::AUTO;
		$out['ai_search']         = AdsMarket::provider( $v['ai_search'] ?? '' );
		$out['ai_research']       = TavilyResearch::level( $v['ai_research'] ?? '' );
		$out['ai_research_times'] = AdsResearch::times( $v['ai_research_times'] ?? 1 );
		$out['ai_tavily_rotate']  = TavilyKeys::mode( $v['ai_tavily_rotate'] ?? '' );
		return $out;
	}

	public function active_env(): string {
		return (string) $this->get( 'active_env' );
	}

	public function notify_email(): string {
		$email = (string) $this->get( 'notify_email' );
		return '' !== $email ? $email : (string) get_option( 'admin_email' );
	}
}
