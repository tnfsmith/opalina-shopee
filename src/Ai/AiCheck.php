<?php
/**
 * "Test model": asks the gateway one short question with exactly the parameters a product post would be written with, and
 * says in plain words what came back. Nothing is saved except the list of models.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ai;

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
			return [ self::row( 'Kết nối', 'Được. Cổng có ' . count( $models ) . ' model, hãy chọn một model rồi bấm "Test model" lần nữa.', self::WARN ) ];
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
