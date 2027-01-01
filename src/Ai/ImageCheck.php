<?php
/**
 * "Test" of the model that makes pictures: draws one real picture with the model and the quality chosen on the page, in the
 * background because that takes minutes. The picture that goes along shows a colour the words do not name. A gateway may drop
 * pictures without a word and still answer with a nice one: the colour of the stone then gives it away.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ai;

use Opalina\ShopeeSync\Catalog\Decor\MakePhoto;
use Opalina\ShopeeSync\Catalog\Picture;
use Opalina\ShopeeSync\Support\Logger;
use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class ImageCheck {

	const OPTION = 'opl_shopee_ai_image_check';

	const WAIT = 'wait';
	const DRAW = 'draw';
	const DONE = 'done';

	/** Quá chừng này giây mà chưa có kết quả thì coi như lượt chạy đã bị máy chủ ngắt. */
	const LATE = 1500;

	/** Màu gửi đi trong ảnh mẫu. Cách nhau ít nhất 50 độ nên không nhầm được. */
	const INKS = [
		'đỏ'         => [ 205, 25, 45 ],
		'xanh lá'    => [ 15, 140, 75 ],
		'xanh dương' => [ 25, 75, 205 ],
		'tím'        => [ 130, 40, 185 ],
	];

	/** Ảnh GPT Image 2.6 vuông tốn ít nhất chừng này token ở từng mức (bảng giá OpenAI, trừ hao cho ảnh không vuông). */
	const DETAIL = [
		'medium' => 1000,
		'high'   => 1250,
		'xhigh'  => 2200,
		'max'    => 4900,
	];

	/** Lệch chừng này độ vẫn là cùng màu. */
	const NEAR = 25;

	/** Ảnh giữ lại để xem trên trang, px. */
	const SHOWN = 900;

	const WORDS = 'The picture shows a flat disc of one colour. Make a catalogue photograph of a simple polished sterling silver ring with one round, faceted, transparent gemstone. The gemstone has exactly the colour of that disc. Silver is neutral and bright, four slim prongs, every facet crisp. Pure white #ffffff background up to all edges, one soft contact shadow. Square 1:1. No text, no logo, no disc, no other stones.';

	public static function start( string $model, string $quality ): void {
		self::save(
			[
				'state'   => self::WAIT,
				'at'      => time(),
				'model'   => $model,
				'quality' => $quality,
				'rows'    => [],
				'picture' => '',
			]
		);
	}

	public static function waits(): bool {
		return self::WAIT === self::state()['state'];
	}

	/** Forget it, as when the gateway changes. */
	public static function forget(): void {
		delete_option( self::OPTION );
	}

	/**
	 * @return array{state:string,at:int,model:string,quality:string,rows:array<int,array{label:string,text:string,tone:string}>,picture:string}
	 *         State '' = never tried. Picture = JPG in base64.
	 */
	public static function state(): array {
		$kept = get_option( self::OPTION, [] );
		$out  = ( is_array( $kept ) ? $kept : [] ) + [
			'state'   => '',
			'at'      => 0,
			'model'   => '',
			'quality' => '',
			'rows'    => [],
			'picture' => '',
		];
		if ( in_array( $out['state'], [ self::WAIT, self::DRAW ], true ) && time() - $out['at'] > self::LATE ) {
			$out['state'] = self::DONE;
			$out['rows']  = [ AiCheck::row( 'Chưa được', 'Không có kết quả sau ' . round( self::LATE / 60 ) . ' phút. Tác vụ nền có thể đã bị máy chủ ngắt. Xem Shopee Sync → Nhật ký rồi thử lại.', AiCheck::BAD ) ];
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $state state().
	 */
	private static function save( array $state ): void {
		update_option( self::OPTION, $state, false );
	}

	/** Draw it. Never throws: what went wrong is the result. */
	public static function run( AiConfig $config, Logger $logger, ?AiClient $client = null ): void {
		$state          = self::state();
		$state['state'] = self::DRAW;
		self::save( $state );
		try {
			$ink              = (string) array_rand( self::INKS );
			$client           = $client ?? $config->client();
			$bytes            = $client->draw( self::WORDS, [ self::disc( $ink ) ], $state['model'], $state['quality'] );
			$state['rows']    = self::rows( $state['model'], $state['quality'], $client->drawn(), self::told( $bytes, $ink ), $ink );
			$state['picture'] = self::shown( $bytes );
		} catch ( SyncException $e ) {
			$state['rows'] = [
				self::asked( $state['model'], $state['quality'], AiCheck::BAD ),
				AiCheck::row( 'Chưa vẽ được', $e->getMessage(), AiCheck::BAD ),
			];
		}
		$state['state'] = self::DONE;
		$now            = get_option( self::OPTION );
		if ( is_array( $now ) && ( $now['at'] ?? 0 ) === $state['at'] ) { // Trong lúc vẽ có thể vừa bấm thử lại với model khác.
			self::save( $state );
		}
		$logger->info( 'ai', 'Thử model vẽ ảnh: ' . implode( ' ', array_column( $state['rows'], 'text' ) ) );
	}

	/** The picture that goes along. */
	public static function disc( string $ink ): string {
		$picture = Picture::canvas( 768, 768, [ 255, 255, 255 ] );
		imagefilledellipse( $picture, 384, 384, 460, 460, (int) imagecolorallocate( $picture, ...self::INKS[ $ink ] ) );
		ob_start();
		imagejpeg( $picture, null, 93 );
		return (string) ob_get_clean();
	}

	/** Did the model see the colour that was only in the picture? */
	public static function told( string $bytes, string $ink ): bool {
		$drawn = Picture::read( $bytes );
		$disc  = Picture::read( self::disc( $ink ) );
		$seen  = $drawn ? MakePhoto::colour( $drawn ) : null;
		$sent  = $disc ? MakePhoto::colour( $disc ) : null;
		return $seen && $sent && abs( MakePhoto::away( $sent['hue'], $seen['hue'] ) ) <= self::NEAR;
	}

	/**
	 * @param array{side:int[],seconds:float,sent:int,received:int} $drawn AiClient::drawn().
	 * @return array<int,array{label:string,text:string,tone:string}>
	 */
	public static function rows( string $model, string $quality, array $drawn, bool $told, string $ink ): array {
		$out   = [ self::asked( $model, $quality, AiCheck::OK ) ];
		$out[] = $told
			? AiCheck::row( 'Ảnh gửi kèm', 'Model đã nhận: ảnh mẫu màu ' . $ink . ', viên đá vẽ ra cùng màu.', AiCheck::OK )
			: AiCheck::row( 'Ảnh gửi kèm', 'Viên đá vẽ ra không theo màu ' . $ink . ' của ảnh mẫu. Cổng AI có thể đã bỏ ảnh gửi kèm. Thử lại một lần; vẫn vậy thì chưa dùng model này để dựng bộ ảnh.', AiCheck::BAD );
		$small = min( $drawn['side'] ) < 900;
		$out[] = AiCheck::row( 'Ảnh nhận về', $drawn['side'][0] . ' × ' . $drawn['side'][1] . ' px, sau ' . Money::number( $drawn['seconds'], 1 ) . ' giây' . ( $small ? '. Quá nhỏ để dựng bộ ảnh (cần từ 900 px).' : '.' ), $small ? AiCheck::WARN : AiCheck::OK );
		$out[] = self::detail( $model, $quality, $drawn['received'] );
		return $out;
	}

	/**
	 * Did the quality asked for reach the picture? The answer names no quality; the tokens of the picture give it away.
	 * A ChatGPT account (cx/ in 9Router) picks the quality itself: medium and high both came back with 515 tokens on
	 * 2027-01-01, where the paid API gives 1,449 and 1,756 for the same model.
	 *
	 * @return array{label:string,text:string,tone:string}
	 */
	private static function detail( string $model, string $quality, int $tokens ): array {
		$name = AiConfig::QUALITIES[ $quality ] ?? $quality;
		if ( 0 === strpos( $model, 'cx/' ) && in_array( $quality, AiConfig::DETOUR, true ) ) {
			return AiCheck::row( 'Mức chất lượng', 'Đã gửi mức ' . $name . ' nhưng không đo được: ở mức này 9Router chỉ báo số token của model chữ đi kèm. Tài khoản ChatGPT thường tự chọn mức, nên so ảnh bằng mắt.', AiCheck::WARN );
		}
		if ( $tokens <= 0 || false === strpos( $model, 'gpt-image-2.6' ) ) {
			return AiCheck::row( 'Mức chất lượng', 'Đã gửi mức ' . $name . '.' . ( $tokens > 0 ? ' Ảnh tốn ' . Money::number( $tokens ) . ' token.' : ' Cổng không báo số token nên không đo được.' ), AiCheck::OK );
		}
		if ( $tokens < self::DETAIL[ $quality ] ) {
			return AiCheck::row( 'Mức chất lượng', 'Mức ' . $name . ' chưa có tác dụng: ảnh chỉ tốn ' . Money::number( $tokens ) . ' token, đúng mức ' . $name . ' thì từ ' . Money::number( self::DETAIL[ $quality ] ) . '. Model nối bằng tài khoản ChatGPT tự chọn mức, không theo cài đặt này.', AiCheck::WARN );
		}
		return AiCheck::row( 'Mức chất lượng', 'Đúng mức ' . $name . ': ảnh tốn ' . Money::number( $tokens ) . ' token.', AiCheck::OK );
	}

	/**
	 * @return array{label:string,text:string,tone:string}
	 */
	private static function asked( string $model, string $quality, string $tone ): array {
		return AiCheck::row( 'Đã gọi', $model . ', chất lượng ' . ( AiConfig::QUALITIES[ $quality ] ?? $quality ) . ' (' . $quality . ').', $tone );
	}

	private static function shown( string $bytes ): string {
		$picture = Picture::read( $bytes );
		if ( ! $picture ) {
			return '';
		}
		$small = imagescale( $picture, self::SHOWN );
		ob_start();
		imagejpeg( $small ? $small : $picture, null, 88 );
		return base64_encode( (string) ob_get_clean() ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- ảnh để xem trên trang.
	}
}
