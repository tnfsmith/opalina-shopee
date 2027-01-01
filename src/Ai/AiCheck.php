<?php
/**
 * The tests of the page "Cấu hình AI", one for each thing the AI is used for, with the values on the page, saved or not. Each
 * says in plain words what came back. Nothing is saved except the lists of models and what the test said.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ai;

use Opalina\ShopeeSync\Ads\AdsMarket;
use Opalina\ShopeeSync\Catalog\Picture;
use Opalina\ShopeeSync\Support\Money;
use Opalina\ShopeeSync\Support\SyncException;

defined( 'ABSPATH' ) || exit;

final class AiCheck {

	/** Cloudflare ngắt trang quản trị sau 100 giây. */
	const TIMEOUT = 80;

	const OK   = 'ok';
	const WARN = 'warn';
	const BAD  = 'bad';

	/** Tên các mức suy luận cho chủ shop. */
	const LEVEL_NAMES = [
		AiBudget::AUTO => 'Tự động (theo model)',
		'low'          => 'Thấp',
		'medium'       => 'Vừa',
		'high'         => 'Cao',
		'xhigh'        => 'Rất cao',
		'max'          => 'Tối đa',
	];

	const LINK   = 'link';
	const TEXT   = 'text';
	const EYES   = 'eyes';
	const IMAGE  = 'image';
	const SEARCH = 'search';
	const TAVILY = 'tavily';

	/** Mỗi phần: tên, mất bao lâu và tốn gì. */
	const PARTS = [
		self::LINK   => [ 'Kết nối và danh sách model', 'Vài giây, không tốn token.' ],
		self::TEXT   => [ 'Model viết bài', 'Khoảng 10 đến 60 giây. Hỏi một câu ngắn, đúng mức suy luận và context đang chọn.' ],
		self::EYES   => [ 'AI xem ảnh', 'Khoảng 10 giây. Model phải đọc đúng số trong một ảnh mẫu. Cần cho việc nhận ảnh và so ảnh AI vẽ.' ],
		self::IMAGE  => [ 'Model vẽ ảnh', 'Vài phút, chạy ở nền. Vẽ thật một ảnh, tốn một lượt vẽ. Dùng kết nối đã lưu.' ],
		self::SEARCH => [ 'Công cụ tìm kiếm của 9Router', 'Vài giây. Tìm thử một câu, tốn nhiều nhất 1 credit.' ],
		self::TAVILY => [ 'Khóa Tavily', 'Vài giây. Chỉ đọc số credit, không tốn credit.' ],
	];

	/** Các phần hay thử cùng nhau. */
	const GROUPS = [
		'write'   => [ 'Kết nối và viết bài', [ self::LINK, self::TEXT ] ],
		'picture' => [ 'Ảnh sản phẩm', [ self::EYES, self::IMAGE ] ],
		'market'  => [ 'Tra cứu thị trường', [ self::SEARCH, self::TAVILY ] ],
	];

	/** Kết quả lần thử gần nhất của từng phần, mỗi phần một chỗ vì nhiều phần có thể chạy cùng lúc. */
	const KEPT = 'opl_shopee_ai_check_';

	/**
	 * Try one part that answers at once (all but IMAGE) and remember what it said.
	 *
	 * @param array{url:string,lan:bool,key:string,model:string,context:int,reasoning:string,image_model:string,search:string,tavily:string} $typed Values to try, saved or not.
	 * @return array<int,array{label:string,text:string,tone:string}>
	 */
	public static function part( string $part, AiConfig $config, array $typed ): array {
		try {
			switch ( $part ) {
				case self::LINK:
					$rows = self::link( $config, $typed );
					break;
				case self::EYES:
					$rows = self::eyes( $config, $typed );
					break;
				case self::SEARCH:
					$rows = self::search( $config, $typed );
					break;
				case self::TAVILY:
					$rows = self::tavily( $config, $typed['tavily'] );
					break;
				default:
					$part = self::TEXT;
					$rows = self::run( $config, $typed );
			}
		} catch ( SyncException $e ) {
			$rows = [ self::row( 'Chưa được', $e->getMessage(), self::BAD ) ];
		}
		update_option(
			self::KEPT . $part,
			[
				'at'   => time(),
				'rows' => $rows,
			],
			false
		);
		return $rows;
	}

	/**
	 * What the last test of a part said.
	 *
	 * @return array{at:int,rows:array<int,array{label:string,text:string,tone:string}>,picture:string,pending:bool} At 0 = never tried.
	 */
	public static function last( string $part ): array {
		if ( self::IMAGE === $part ) {
			$state = ImageCheck::state();
			return [
				'at'      => $state['at'],
				'rows'    => $state['rows'],
				'picture' => $state['picture'],
				'pending' => in_array( $state['state'], [ ImageCheck::WAIT, ImageCheck::DRAW ], true ),
			];
		}
		$kept = get_option( self::KEPT . $part, [] );
		return [
			'at'      => (int) ( $kept['at'] ?? 0 ),
			'rows'    => is_array( $kept ) && is_array( $kept['rows'] ?? null ) ? $kept['rows'] : [],
			'picture' => '',
			'pending' => false,
		];
	}

	/** Forget all results, as when the gateway changes. */
	public static function forget(): void {
		foreach ( array_keys( self::PARTS ) as $part ) {
			delete_option( self::KEPT . $part );
		}
		ImageCheck::forget();
	}

	/**
	 * Is the gateway there, and does it have the two models chosen? Asks no model.
	 *
	 * @param array{url:string,lan:bool,key:string,model:string,context:int,reasoning:string,image_model:string} $typed Values to try.
	 * @return array<int,array{label:string,text:string,tone:string}>
	 * @throws SyncException When the gateway does not answer.
	 */
	private static function link( AiConfig $config, array $typed ): array {
		$client  = $config->typed_client( $typed );
		$started = microtime( true );
		$models  = $client->models();
		$out     = [ self::row( 'Kết nối', 'Được, trả lời sau ' . Money::number( microtime( true ) - $started, 1 ) . ' giây. Cổng có ' . count( $models ) . ' model.', self::OK ) ];
		AiConfig::save_models( $models );
		$out[] = self::listed( 'Model viết bài', AiConfig::sanitize_model( $typed['model'] ), array_map( 'strval', array_keys( $models ) ) );
		try {
			$images = $client->image_models();
			AiConfig::save_image_models( $images );
			$out[] = self::listed( 'Model vẽ ảnh', AiConfig::sanitize_model( $typed['image_model'] ), $images );
		} catch ( SyncException $e ) {
			$out[] = self::row( 'Model vẽ ảnh', 'Cổng không cho danh sách model vẽ ảnh: ' . $e->getMessage(), self::WARN );
		}
		return $out;
	}

	/**
	 * @param string[] $models Names the gateway lists.
	 * @return array{label:string,text:string,tone:string}
	 */
	private static function listed( string $label, string $model, array $models ): array {
		if ( '' === $model ) {
			return self::row( $label, 'Chưa chọn.', self::WARN );
		}
		return in_array( $model, $models, true )
			? self::row( $label, $model . ' có trong danh sách của cổng.', self::OK )
			: self::row( $label, $model . ' không có trong danh sách của cổng. Kiểm tra lại tên.', self::WARN );
	}

	/**
	 * @param array{url:string,lan:bool,key:string,model:string,context:int,reasoning:string} $typed Values to try.
	 * @return array<int,array{label:string,text:string,tone:string}>
	 * @throws SyncException When the model cannot see.
	 */
	private static function eyes( AiConfig $config, array $typed ): array {
		if ( ! Picture::available() ) {
			throw new SyncException( 'Máy chủ website chưa có GD để xử lý ảnh.' );
		}
		$started = microtime( true );
		delete_option( PhotoReader::EYES ); // Bấm thử thì hỏi thật, không lấy lời nhớ.
		( new PhotoReader( $config->typed_client( array_merge( $typed, [ 'reasoning' => 'low' ] ) ) ) )->test();
		return [ self::row( 'Xem ảnh', AiConfig::sanitize_model( $typed['model'] ) . ' đọc đúng số trong ảnh mẫu, sau ' . Money::number( microtime( true ) - $started, 1 ) . ' giây.', self::OK ) ];
	}

	/**
	 * The tools 9Router has, and one real search with the tool chosen.
	 *
	 * @param array{url:string,lan:bool,key:string,model:string,context:int,reasoning:string,search:string} $typed Values to try.
	 * @return array<int,array{label:string,text:string,tone:string}>
	 * @throws SyncException When the connection is not set up.
	 */
	private static function search( AiConfig $config, array $typed ): array {
		$client   = $config->typed_client( $typed );
		$tools    = WebTools::detect( $client, AiConfig::sanitize_url( $typed['url'], $typed['lan'] ), time() );
		$provider = AdsMarket::provider( $typed['search'] );
		if ( '' !== $tools['error'] ) {
			$out = [ self::row( 'Công cụ', 'Không dò được (' . $tools['error'] . ').', self::WARN ) ];
		} elseif ( $tools['search'] ) {
			$out = [ self::row( 'Công cụ', '9Router đang có: ' . implode( ', ', $tools['search'] ) . '.', self::OK ) ];
		} else {
			$out = [ self::row( 'Công cụ', 'Chưa có. Thêm ở 9Router → Media Providers → Web Fetch & Search.', self::WARN ) ];
		}
		if ( '' === $provider ) {
			$out[] = self::row( 'Tìm thử', 'Ô Tra cứu thị trường đang trống nên không tìm.', self::WARN );
			return $out;
		}
		try {
			$found = AdsMarket::read( $client->search( AdsMarket::request( $provider, 'xu hướng trang sức bạc', '', 1 ), 30 ) );
			$out[] = $found['sources']
				? self::row( 'Tìm thử', 'Được qua ' . $provider . ' ("' . $found['sources'][0]['title'] . '").', self::OK )
				: self::row( 'Tìm thử', $provider . ' trả lời nhưng không có kết quả.', self::WARN );
		} catch ( SyncException $e ) {
			$out[] = self::row( 'Tìm thử', 'Lỗi qua ' . $provider . ': ' . $e->getMessage(), self::BAD );
		}
		return $out;
	}

	/**
	 * Credits of each key kept, and of those typed but not saved yet. Research itself is not tried: it costs several credits.
	 *
	 * @param string $typed New keys.
	 * @return array<int,array{label:string,text:string,tone:string}>
	 */
	private static function tavily( AiConfig $config, string $typed ): array {
		$out = [];
		foreach ( $config->tavily_ids() as $id => $tail ) {
			try {
				$usage = $config->tavily( $id )->usage();
				TavilyKeys::note( $id, $usage, time() );
				$out[] = self::credits( 'Khóa ' . $tail, $usage );
			} catch ( SyncException $e ) {
				TavilyKeys::fail( $id, $e->getMessage(), time() );
				$out[] = self::row( 'Khóa ' . $tail, $e->getMessage(), self::BAD );
			}
		}
		foreach ( AiConfig::tavily_in_config() ? [] : array_diff( TavilyKeys::split( $typed ), $config->tavily_keys() ) as $key ) {
			$name = 'Khóa mới ' . TavilyKeys::tail( $key );
			try {
				if ( ! TavilyKeys::valid( $key ) ) {
					throw new SyncException( 'Không phải khóa Tavily: phải bắt đầu bằng "tvly-".' );
				}
				$out[] = self::credits( $name, ( new TavilyResearch( $key ) )->usage(), ' Chưa lưu.' );
			} catch ( SyncException $e ) {
				$out[] = self::row( $name, $e->getMessage(), self::BAD );
			}
		}
		return $out ? $out : [ self::row( 'Khóa Tavily', 'Chưa có khóa. Chỉ cần khi bật Nghiên cứu nâng cao.', self::WARN ) ];
	}

	/**
	 * @param array<string,mixed> $usage TavilyResearch::usage().
	 * @return array{label:string,text:string,tone:string}
	 */
	private static function credits( string $label, array $usage, string $more = '' ): array {
		$empty = $usage['limit'] > 0 && $usage['used'] >= $usage['limit'];
		return self::row( $label, ( $empty ? 'Hết credit' : 'Dùng được' ) . ( $usage['limit'] > 0 ? ', đã dùng ' . Money::number( $usage['used'] ) . '/' . Money::number( $usage['limit'] ) . ' credit' : '' ) . '.' . $more, $empty ? self::WARN : self::OK );
	}

	/**
	 * @param array{url:string,lan:bool,key:string,model:string,context:int,reasoning:string} $typed Values to try, saved or not.
	 * @return array<int,array{label:string,text:string,tone:string}>
	 * @throws SyncException When the gateway or the model does not answer.
	 */
	public static function run( AiConfig $config, array $typed ): array {
		$models = $config->typed_client( $typed )->models();
		AiConfig::save_models( $models );
		$model = AiConfig::sanitize_model( $typed['model'] );
		if ( '' === $model ) {
			return [ self::row( 'Kết nối', 'Được. Cổng có ' . count( $models ) . ' model, hãy chọn một model rồi bấm Test lần nữa.', self::WARN ) ];
		}
		$client = $config->typed_client( $typed ); // Tạo lại để có giới hạn của model vừa tải về.
		$answer = $client->chat( 'Bạn trả lời bằng tiếng Việt, ngắn gọn, đúng yêu cầu.', 'Viết đúng một câu giới thiệu nhẫn bạc S925 đính đá Garnet.', AiClient::POST_TOKENS, self::TIMEOUT );
		return self::rows( $client->report(), $client->budget(), $model, $answer, $models[ $model ] ?? null );
	}

	/**
	 * @param array<string,mixed>                $report  AiClient::report().
	 * @param array{context:int,output:int}|null $limits  Limits the gateway gives, null = it does not list this model.
	 * @return array<int,array{label:string,text:string,tone:string}>
	 */
	public static function rows( array $report, AiBudget $budget, string $model, string $answer, ?array $limits ): array {
		$out   = [ self::row( 'Kết nối', 'Được, trả lời sau ' . Money::number( $report['seconds'], 1 ) . ' giây.', self::OK ) ];
		$out[] = self::row( 'Model', $model . ( '' !== $report['model'] && $report['model'] !== $model ? ' → ' . $report['model'] : '' ) . ( $limits ? '' : ' (cổng không liệt kê tên này, nhưng vẫn trả lời)' ), $limits ? self::OK : self::WARN );

		$known = $limits && $limits['context'] > 0 ? 'model nhận ' . AiBudget::short( $limits['context'] ) : 'cổng không cho biết giới hạn của model';
		$out[] = self::row( 'Context', AiBudget::short( $budget->context() ) . ' token (' . $known . ( $limits && $limits['output'] > 0 ? ', viết tối đa ' . AiBudget::short( $limits['output'] ) : '' ) . ').', self::OK );

		$effort = '' === $budget->effort() ? AiBudget::AUTO : $budget->effort();
		if ( '' !== $report['refused'] ) {
			$out[] = self::row( 'Suy luận', 'Cổng không nhận mức "' . self::LEVEL_NAMES[ $effort ] . '" hoặc độ dài này (' . $report['refused'] . '). Plugin tự hỏi lại không kèm hai thông số đó, nên vẫn viết được bài, nhưng nên chọn mức khác.', self::WARN );
		} else {
			$out[] = self::row( 'Suy luận', self::LEVEL_NAMES[ $effort ] . ( AiBudget::AUTO === $effort ? '.' : ': cổng đã nhận.' ) . ( $report['thought'] > 0 ? ' Câu này suy luận ' . Money::number( $report['thought'] ) . ' token.' : '' ), self::OK );
		}

		if ( '' !== $report['refused'] ) {
			$out[] = self::row( 'Bài sản phẩm', 'Dễ bị cắt giữa chừng: mỗi khi cổng từ chối, plugin chỉ xin được ' . AiBudget::short( AiBudget::SAFE_OUTPUT ) . ' token cho cả suy luận và bài viết.', self::WARN );
		} else {
			$out[] = $budget->fits_post()
				? self::row( 'Bài sản phẩm', 'Đủ dài cho một bài chuẩn. Mỗi lần model được trả tối đa ' . AiBudget::short( $budget->post_tokens() ) . ' token gồm cả suy luận; một bài đầy đủ cần khoảng 4–6K.', self::OK )
				: self::row( 'Bài sản phẩm', 'Dễ bị cắt giữa chừng: model chỉ được trả tối đa ' . AiBudget::short( $budget->post_tokens() ) . ' token, mà riêng suy luận ở mức này đã cần khoảng ' . AiBudget::short( $budget->thinking() ) . '. Hãy hạ mức suy luận, chọn context lớn hơn hoặc đổi model.', self::WARN );
		}
		if ( $report['sent'] + $report['received'] > 0 ) {
			$out[] = self::row( 'Token câu thử', 'gửi ' . Money::number( $report['sent'] ) . ', nhận ' . Money::number( $report['received'] ) . '.', self::OK );
		}
		$out[] = self::row( 'Trả lời', '"' . mb_substr( $answer, 0, 300 ) . '"', self::OK );
		return $out;
	}

	/**
	 * @return array{label:string,text:string,tone:string}
	 */
	public static function row( string $label, string $text, string $tone ): array {
		return [
			'label' => $label,
			'text'  => $text,
			'tone'  => $tone,
		];
	}
}
