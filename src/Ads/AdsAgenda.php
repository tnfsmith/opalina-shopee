<?php
/**
 * The analysis as a list of jobs by day (pure functions): what to do now, what to get ready before the ads start, and
 * what to look at on which day. Nothing here is written by the AI: it only sorts what the report already says.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Ads;

defined( 'ABSPATH' ) || exit;

final class AdsAgenda {

	const NOW  = 'now';
	const PREP = 'prep';

	const MAX_PREP  = 12;
	const MAX_DATED = 16;

	/**
	 * @param array<string,mixed>            $body      Body of the newest report.
	 * @param array<int,array<string,mixed>> $open      Proposals waiting for the owner, AdviceRepository rows.
	 * @param array<int,string>              $statuses  Campaign id => status as it is now.
	 * @param string                         $today     Y-m-d.
	 * @param array<int,array<string,mixed>> $campaigns Section "campaigns" of the dossier of now: which reached the emergency stop.
	 * @return array<string,array<int,array{what:string,name:string,detail:string,link:string}>> NOW, PREP, then Y-m-d in order.
	 */
	public static function build( array $body, array $open, array $statuses, string $today, array $campaigns = [] ): array {
		$now   = [];
		$dated = [];
		$asked = [
			'campaign' => array_map( 'intval', array_column( $open, 'campaign_id' ) ),
			'item'     => [],
			'pause'    => [],
			'roas'     => [],
		];
		foreach ( $open as $advice ) {
			if ( AdviceGuard::CREATE === ( $advice['action'] ?? '' ) ) {
				$asked['item'][] = (int) ( $advice['item_id'] ?? 0 );
			} elseif ( AdviceGuard::PAUSE === ( $advice['action'] ?? '' ) ) {
				$asked['pause'][] = (int) ( $advice['campaign_id'] ?? 0 );
			} elseif ( AdviceGuard::ROAS === ( $advice['action'] ?? '' ) ) {
				$asked['roas'][] = (int) ( $advice['campaign_id'] ?? 0 );
			}
		}
		$burnt = [];
		foreach ( $campaigns as $id => $campaign ) {
			if ( ! empty( $campaign['check']['stop_hit'] ) && 'ongoing' === ( $statuses[ $id ] ?? '' ) ) {
				$burnt[] = (int) $id;
				if ( ! in_array( (int) $id, $asked['pause'], true ) ) {
					$now[] = self::job( 'Dừng khẩn', (string) ( $campaign['name'] ?? '' ), AdsDiagnosis::stop_text( $campaign['check'] ), '#opl-campaign-' . $id );
				}
			}
		}
		foreach ( (array) ( $body['campaigns'] ?? [] ) as $review ) {
			$id = (int) ( $review['campaign_id'] ?? 0 );
			if ( in_array( $id, $burnt, true ) ) {
				continue; // Phải dừng hôm nay, không hẹn ngày xem lại nữa.
			}
			$status  = (string) ( $statuses[ $id ] ?? '' );
			$verdict = AdsReport::verdict( $review['verdict'] ?? '' );
			$name    = (string) ( $review['name'] ?? '' );
			$link    = '#opl-campaign-' . $id;
			$check   = (array) ( $campaigns[ $id ]['check'] ?? [] );
			$may     = (array) ( $check['verdicts'] ?? [] );
			$do      = (string) ( $review['do'] ?? '' );
			if ( 'ongoing' === $status && '' !== $verdict && 'stop' === ( $may[0] ?? '' ) && ! in_array( $verdict, $may, true ) ) {
				$verdict = 'stop'; // Số hôm nay không còn cho giữ như lúc phân tích.
				$do      = (string) ( $check['result_text'] ?? '' );
			}
			// Chỉ đề xuất tạm dừng mới thay được việc "Dừng"; đề xuất khác hay ghi chú thì không.
			$stop = 'stop' === $verdict && in_array( $status, AdsReport::RUNNING, true ) && ! in_array( $id, $asked['pause'], true );
			if ( 'ongoing' === $status && 'fix' === $verdict && ! empty( $check['target_low'] ) && ! in_array( $id, $asked['roas'], true ) ) {
				$now[] = self::job( 'Nâng ROAS mục tiêu', $name, (string) $check['target_text'], $link );
			}
			if ( $stop || ( 'again' === $verdict && 'paused' === $status && ! in_array( $id, $asked['campaign'], true ) ) ) {
				$now[] = self::job( AdsReport::VERDICTS[ $verdict ][0], $name, $do, $link );
			}
			$day = (string) ( $review['check_on'] ?? '' );
			if ( '' === $day || ! in_array( $status, [ 'ongoing', 'scheduled' ], true ) || 'stop' === $verdict ) {
				continue;
			}
			if ( $day <= $today ) {
				$now[] = self::job( 'Đến hạn xem lại', $name, (string) ( $review['watch'] ?? '' ), $link );
			} else {
				$dated[ $day ][] = self::job( 'Xem lại', $name, (string) ( $review['watch'] ?? '' ), $link );
			}
		}
		$prep = [];
		foreach ( (array) ( $body['next_ads'] ?? [] ) as $row ) {
			$run  = 'run' === ( $row['decision'] ?? '' );
			$id   = (int) ( $row['item_id'] ?? 0 );
			$name = (string) ( $row['name'] ?? '' );
			$link = '#opl-next-' . $id;
			if ( ( ! $run && 'fix' !== ( $row['decision'] ?? '' ) ) || ! empty( $row['campaign_id'] ) ) {
				continue; // Đã có chiến dịch thì việc nằm ở chiến dịch đó, không mở thêm.
			}
			foreach ( array_slice( (array) ( $row['before'] ?? [] ), 0, 3 ) as $step ) {
				$prep[] = self::job( 'Trước khi chạy', $name, (string) $step, $link );
			}
			$from = (string) ( $row['from'] ?? '' );
			$to   = (string) ( $row['to'] ?? '' );
			$set  = self::setup( $row );
			if ( $from > $today ) {
				$dated[ $from ][] = self::job( 'Bắt đầu chạy', $name, $set, $link );
				$check            = AdsMetrics::shift( $from, AdsDiagnosis::TEST_DAYS );
				if ( '' === $to || $check < $to ) {
					$dated[ $check ][] = self::job( 'Chấm kết quả ' . AdsDiagnosis::TEST_DAYS . ' ngày', $name, '' !== (string) ( $row['stop_when'] ?? '' ) ? 'Dừng khi: ' . $row['stop_when'] : '', $link );
				}
			} elseif ( $run && ! in_array( $id, $asked['item'], true ) ) {
				$now[] = self::job( 'Mở chiến dịch', $name, $set, $link );
			}
			if ( $to > $today ) {
				$dated[ $to ][] = self::job( 'Hết đợt chạy', $name, 'Chấm lãi lỗ của cả đợt rồi mới quyết định chạy tiếp.', $link );
			}
		}
		foreach ( (array) ( $body['flagships'] ?? [] ) as $row ) {
			foreach ( array_slice( (array) ( $row['do'] ?? [] ), 0, 2 ) as $step ) {
				$prep[] = self::job( 'Chủ lực', (string) ( $row['name'] ?? '' ), (string) $step, '#opl-flagships' );
			}
		}
		foreach ( (array) ( $body['events'] ?? [] ) as $row ) {
			$from = (string) ( $row['from'] ?? '' );
			if ( $from > $today ) {
				$dated[ $from ][] = self::job( 'Dịp', (string) ( $row['name'] ?? '' ), (string) ( $row['advice'] ?? '' ), '#opl-detail' );
			}
		}
		$out = array_filter(
			[
				self::NOW  => $now,
				self::PREP => self::once( $prep, self::MAX_PREP ),
			]
		);
		ksort( $dated );
		$left = self::MAX_DATED;
		foreach ( $dated as $day => $jobs ) {
			$jobs = array_slice( $jobs, 0, $left );
			if ( $jobs ) {
				$out[ (string) $day ] = $jobs;
			}
			$left -= count( $jobs );
		}
		return $out;
	}

	/**
	 * What the daily budget of all ads becomes when every waiting proposal is approved.
	 *
	 * @param array<int,array<string,mixed>> $open Proposals waiting for the owner.
	 * @param int                            $now  Daily budget of the running campaigns, đồng.
	 */
	public static function budget_after( array $open, int $now ): int {
		foreach ( $open as $advice ) {
			$old    = (array) ( $advice['body']['old'] ?? [] );
			$new    = (array) ( $advice['body']['new'] ?? [] );
			$before = 'ongoing' === ( $old['status'] ?? '' ) ? (int) ( $old['budget'] ?? 0 ) : 0;
			$after  = in_array( $new['status'] ?? '', [ 'ongoing', 'scheduled' ], true ) ? (int) ( $new['budget'] ?? 0 ) : 0;
			$now   += $new ? $after - $before : 0;
		}
		return max( 0, $now );
	}

	/**
	 * How the campaigns that run or could run again stand: results and how well they are measured.
	 *
	 * @param array<int,array<string,mixed>> $campaigns Section "campaigns" of the dossier.
	 * @return array{result:array<string,int>,data:array<string,int>,count:int}
	 */
	public static function standing( array $campaigns ): array {
		$out = [
			'result' => array_fill_keys( array_keys( AdsDiagnosis::RESULTS ), 0 ),
			'data'   => array_fill_keys( array_keys( AdsDiagnosis::DATA ), 0 ),
			'count'  => 0,
		];
		foreach ( $campaigns as $campaign ) {
			$check = (array) ( $campaign['check'] ?? [] );
			if ( ! in_array( $campaign['status'] ?? '', AdsDiagnosis::LIVE, true ) || ! isset( $out['result'][ $check['result'] ?? '' ], $out['data'][ $check['data'] ?? '' ] ) ) {
				continue;
			}
			++$out['count'];
			++$out['result'][ $check['result'] ];
			++$out['data'][ $check['data'] ];
		}
		return $out;
	}

	/**
	 * Settings of a campaign to open, in one line.
	 *
	 * @param array<string,mixed> $row Row of next_ads.
	 */
	public static function setup( array $row ): string {
		$out = [];
		if ( ! empty( $row['budget'] ) ) {
			$out[] = 'ngân sách ' . AdsEvidence::show( (int) $row['budget'], '₫' ) . ' mỗi ngày';
		}
		if ( 'auto' === ( $row['bidding'] ?? '' ) ) {
			$out[] = 'GMV Max tự động';
		} elseif ( ! empty( $row['roas'] ) ) {
			$out[] = 'ROAS mục tiêu ' . AdsEvidence::show( (float) $row['roas'] );
		}
		return $out ? mb_strtoupper( mb_substr( $out[0], 0, 1 ) ) . mb_substr( implode( ', ', $out ), 1 ) . '.' : '';
	}

	/**
	 * @return array{what:string,name:string,detail:string,link:string}
	 */
	private static function job( string $what, string $name, string $detail, string $link ): array {
		return [
			'what'   => $what,
			'name'   => $name,
			'detail' => $detail,
			'link'   => $link,
		];
	}

	/**
	 * @param array<int,array{what:string,name:string,detail:string,link:string}> $jobs Jobs.
	 * @return array<int,array{what:string,name:string,detail:string,link:string}> The same job of the same product once.
	 */
	private static function once( array $jobs, int $most ): array {
		$out = [];
		foreach ( $jobs as $job ) {
			$out[ $job['name'] . '|' . mb_strtolower( $job['detail'] ) ] = $out[ $job['name'] . '|' . mb_strtolower( $job['detail'] ) ] ?? $job;
		}
		return array_slice( array_values( $out ), 0, $most );
	}
}
