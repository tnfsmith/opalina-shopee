<?php
/**
 * A small MCP server for an AI agent of the shop, such as Hermes: POST /wp-json/opalina-shopee/v1/agent/mcp.
 *
 * The agent reads the same dossier as the plugin's own AI, plus any day, hour or product it wants to look at, and hands
 * in its analysis. What it proposes is checked by the same rules and waits for the owner: no tool here can change an ad,
 * and none gives orders, buyers or accounting files.
 *
 * Streamable HTTP without sessions: every request is answered at once with JSON.
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Rest;

use Opalina\ShopeeSync\Ads\AdsAdvisor;
use Opalina\ShopeeSync\Ads\AdsDossier;
use Opalina\ShopeeSync\Ads\AdsMetrics;
use Opalina\ShopeeSync\Ads\AdsReport;
use Opalina\ShopeeSync\Ads\AdsRepository;
use Opalina\ShopeeSync\Ads\AdviceGuard;
use Opalina\ShopeeSync\Ads\AdviceRepository;
use Opalina\ShopeeSync\Auth\AgentToken;
use Opalina\ShopeeSync\Plugin;
use Opalina\ShopeeSync\Reports\Queries;
use Opalina\ShopeeSync\Support\SyncException;
use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class AgentController {

	const ROUTE = '/agent/mcp';

	/** Các phiên bản giao thức MCP hiểu được, mới nhất trước. */
	const PROTOCOLS = [ '2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05' ];

	const MAX_DAYS = 800;

	/** Mã lỗi của JSON-RPC. */
	const BAD_REQUEST = -32600;
	const NO_METHOD   = -32601;
	const BAD_PARAMS  = -32602;

	/** @var Plugin */
	private $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	public function register(): void {
		add_action( 'rest_api_init', [ $this, 'routes' ] );
	}

	public static function url(): string {
		return rest_url( BotController::NS . self::ROUTE );
	}

	public function routes(): void {
		$allowed = static function ( \WP_REST_Request $request ) {
			return KeyGate::check( $request, AgentToken::class );
		};
		register_rest_route(
			BotController::NS,
			self::ROUTE,
			[
				[
					'methods'             => 'POST',
					'callback'            => [ $this, 'handle' ],
					'permission_callback' => $allowed,
				],
				[
					// MCP: máy chủ không mở luồng riêng thì trả 405.
					'methods'             => 'GET, DELETE',
					'callback'            => static function () {
						return new \WP_Error( 'opl_agent_post_only', 'Chỉ nhận POST.', [ 'status' => 405 ] );
					},
					'permission_callback' => $allowed,
				],
			]
		);
	}

	/**
	 * @return \WP_REST_Response
	 */
	public function handle( \WP_REST_Request $request ) {
		$body = json_decode( (string) $request->get_body(), true );
		if ( ! is_array( $body ) ) {
			return new \WP_REST_Response( self::error( null, self::BAD_REQUEST, 'Không phải JSON-RPC.' ), 400 );
		}
		$many    = isset( $body[0] );
		$answers = [];
		foreach ( $many ? $body : [ $body ] as $message ) {
			$answer = is_array( $message ) ? $this->message( $message ) : self::error( null, self::BAD_REQUEST, 'Không phải JSON-RPC.' );
			if ( $answer ) {
				$answers[] = $answer;
			}
		}
		if ( ! $answers ) {
			return new \WP_REST_Response( null, 202 ); // Chỉ là thông báo, không cần trả lời.
		}
		return new \WP_REST_Response( $many ? $answers : $answers[0], 200 );
	}

	/**
	 * @param array<string,mixed> $message Request or notification.
	 * @return array<string,mixed>|null null = nothing to answer.
	 */
	private function message( array $message ): ?array {
		$id     = $message['id'] ?? null;
		$method = is_string( $message['method'] ?? null ) ? $message['method'] : '';
		$params = is_array( $message['params'] ?? null ) ? $message['params'] : [];
		if ( null === $id ) {
			return null;
		}
		switch ( $method ) {
			case 'initialize':
				$asked = (string) ( $params['protocolVersion'] ?? '' );
				return self::result(
					$id,
					[
						'protocolVersion' => in_array( $asked, self::PROTOCOLS, true ) ? $asked : self::PROTOCOLS[0],
						'capabilities'    => [ 'tools' => (object) [] ],
						'serverInfo'      => [
							'name'    => 'opalina-shopee-ads',
							'title'   => 'Opalina – Quảng cáo Shopee',
							'version' => OPL_SHOPEE_VERSION,
						],
						'instructions'    => 'Số liệu quảng cáo Shopee của Opalina. Gọi get_guide trước để biết đặc thù của shop, nghĩa các khóa và cách nộp bài. Gọi get_dossier để lấy toàn bộ hồ sơ, các công cụ khác để xem kỹ từng ngày, từng sản phẩm. Nộp kết quả bằng submit_analysis; chủ shop duyệt rồi mới áp dụng.',
					]
				);
			case 'ping':
				return self::result( $id, (object) [] );
			case 'tools/list':
				return self::result( $id, [ 'tools' => self::tools() ] );
			case 'tools/call':
				return $this->call( $id, is_string( $params['name'] ?? null ) ? $params['name'] : '', is_array( $params['arguments'] ?? null ) ? $params['arguments'] : [] );
		}
		return self::error( $id, self::NO_METHOD, 'Không có phương thức này.' );
	}

	/**
	 * @param mixed                      $id     Id of the request.
	 * @param array<string,mixed>|object $result Result.
	 * @return array<string,mixed>
	 */
	private static function result( $id, $result ): array {
		return [
			'jsonrpc' => '2.0',
			'id'      => $id,
			'result'  => $result,
		];
	}

	/**
	 * @param mixed $id Id of the request.
	 * @return array<string,mixed>
	 */
	private static function error( $id, int $code, string $message ): array {
		return [
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => [
				'code'    => $code,
				'message' => $message,
			],
		];
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function tools(): array {
		$day   = static function ( string $what ): array {
			return [
				'type'        => 'string',
				'description' => $what . ', YYYY-MM-DD',
			];
		};
		$range = [
			'from' => $day( 'Ngày đầu' ),
			'to'   => $day( 'Ngày cuối' ),
		];
		$id    = [
			'type'        => 'integer',
			'description' => 'Mã chiến dịch. Bỏ trống để lấy số của cả shop',
		];
		$paths = [
			'type'        => 'array',
			'items'       => [ 'type' => 'string' ],
			'description' => 'Đường dẫn tới con số làm căn cứ trong get_dossier, ví dụ "campaigns.123.closed14.roas"',
		];
		$texts = [
			'type'  => 'array',
			'items' => [ 'type' => 'string' ],
		];
		$text  = [ 'type' => 'string' ];
		$date  = [
			'type'        => [ 'string', 'null' ],
			'description' => 'YYYY-MM-DD',
		];
		$sure  = [
			'type' => 'string',
			'enum' => [ 'cao', 'vừa', 'thấp' ],
		];
		$links = [
			'type'        => 'array',
			'items'       => [ 'type' => 'string' ],
			'description' => 'Địa chỉ trang web làm nguồn, đúng url có trong phần market của hồ sơ',
		];
		$one   = static function ( array $known ): array {
			return [
				'type' => 'string',
				'enum' => array_keys( $known ),
			];
		};
		return [
			self::tool( 'get_guide', 'Đọc trước tiên: đặc thù của Opalina, cách Shopee chạy quảng cáo, cách phân tích, nghĩa các khóa trong hồ sơ và cấu trúc bài phân tích phải nộp.' ),
			self::tool(
				'get_dossier',
				'Toàn bộ hồ sơ quảng cáo: chiến dịch, sản phẩm, lãi lỗ, hòa vốn, từng tháng, khung giờ, khuyến mãi đang chạy, dịp sắp tới, gợi ý ROAS và ngân sách của Shopee, kết quả các đề xuất cũ. Dài khoảng 20.000–60.000 token; chọn sections để lấy từng phần.',
				[
					'sections' => [
						'type'        => 'array',
						'items'       => [
							'type' => 'string',
							'enum' => array_merge( AdsDossier::SECTIONS, [ 'market' ] ),
						],
						'description' => 'Các phần cần lấy, bỏ trống là lấy hết',
					],
				]
			),
			self::tool( 'get_daily', 'Số liệu quảng cáo từng ngày của một chiến dịch hoặc cả shop, tối đa ' . self::MAX_DAYS . ' ngày.', $range + [ 'campaign_id' => $id ], [ 'from', 'to' ] ),
			self::tool( 'get_hourly', 'Số liệu quảng cáo cộng theo từng giờ trong ngày của một kỳ. Từng chiến dịch chỉ có khoảng 60 ngày gần nhất.', $range + [ 'campaign_id' => $id ], [ 'from', 'to' ] ),
			self::tool(
				'get_sales',
				'Đơn và doanh số thật của shop, gồm cả đơn không từ quảng cáo: có item_id thì theo từng ngày của sản phẩm đó, không có thì tổng từng sản phẩm trong kỳ.',
				$range + [
					'item_id' => [
						'type'        => 'integer',
						'description' => 'Mã sản phẩm Shopee',
					],
				],
				[ 'from', 'to' ]
			),
			self::tool(
				'get_history',
				'Các bản phân tích và đề xuất trước đây, chủ shop đã làm gì và kết quả ra sao.',
				[
					'limit' => [
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 50,
					],
				]
			),
			self::tool(
				'submit_analysis',
				'Nộp bài phân tích. Plugin đối chiếu từng phần với hồ sơ, kiểm từng đề xuất theo hạn mức và quy tắc an toàn, trả về đề xuất nào bị loại (rejected) và chỗ nào viết trái số liệu (problems) để sửa rồi nộp lại. Đề xuất hợp lệ chờ chủ shop duyệt, công cụ này không sửa quảng cáo.',
				[
					'agent'            => [
						'type'        => 'string',
						'description' => 'Tên agent và model, để chủ shop biết ai phân tích',
					],
					'headline'         => [ 'type' => 'string' ],
					'summary'          => $texts,
					'strategy'         => [ 'type' => 'string' ],
					'actions'          => [
						'type'  => 'array',
						'items' => [
							'type'       => 'object',
							'properties' => [
								'action'      => [
									'type' => 'string',
									'enum' => array_keys( AdviceGuard::ACTIONS ),
								],
								'campaign_id' => [ 'type' => [ 'integer', 'null' ] ],
								'item_id'     => [ 'type' => [ 'integer', 'null' ] ],
								'budget'      => [ 'type' => [ 'number', 'null' ] ],
								'roas'        => [ 'type' => [ 'number', 'null' ] ],
								'start_date'  => [ 'type' => [ 'string', 'null' ] ],
								'end_date'    => [ 'type' => [ 'string', 'null' ] ],
								'title'       => [ 'type' => 'string' ],
								'why'         => [ 'type' => 'string' ],
								'risk'        => [ 'type' => 'string' ],
								'check_days'  => [ 'type' => 'integer' ],
								'evidence'    => $paths,
							],
							'required'   => [ 'action', 'title', 'why', 'evidence' ],
						],
					],
					'root_causes'      => [
						'type'        => 'array',
						'description' => 'Gốc rễ của vấn đề, tối đa ' . AdsReport::MAX_CAUSES . ' mục.',
						'items'       => [
							'type'       => 'object',
							'properties' => [
								'problem'  => $text,
								'detail'   => $text,
								'fix'      => $text,
								'evidence' => $paths,
							],
							'required'   => [ 'problem', 'fix', 'evidence' ],
						],
					],
					'events'           => [
						'type'  => 'array',
						'items' => [
							'type'       => 'object',
							'properties' => [
								'name'       => $text,
								'from'       => $date,
								'to'         => $date,
								'items'      => [
									'type'  => 'array',
									'items' => [ 'type' => 'integer' ],
								],
								'budget'     => [ 'type' => [ 'number', 'null' ] ],
								'advice'     => $text,
								'confidence' => $sure,
								'evidence'   => $paths,
								'sources'    => $links,
							],
							'required'   => [ 'name', 'advice' ],
						],
					],
					'campaign_reviews' => [
						'type'        => 'array',
						'description' => 'Đánh giá từng chiến dịch, đủ mọi chiến dịch đang chạy, tạm dừng, chờ chạy: verdict phải là một trong check.verdicts của chiến dịch đó; why là vì sao, có số; do là việc cụ thể có số và ngày; watch là mốc quyết định; check_on là ngày xem lại YYYY-MM-DD, không sớm hơn check.review_from.',
						'items'       => [
							'type'       => 'object',
							'properties' => [
								'campaign_id' => [ 'type' => 'integer' ],
								'verdict'     => [
									'type' => 'string',
									'enum' => array_keys( AdsReport::VERDICTS ),
								],
								'why'         => [ 'type' => 'string' ],
								'do'          => [ 'type' => 'string' ],
								'watch'       => [ 'type' => 'string' ],
								'check_on'    => [ 'type' => [ 'string', 'null' ] ],
								'lesson'      => [ 'type' => 'string' ],
								'story'       => [ 'type' => 'string' ],
								'evidence'    => $paths,
							],
							'required'   => [ 'campaign_id', 'verdict', 'why', 'do', 'evidence' ],
						],
					],
					'flagships'        => [
						'type'        => 'array',
						'description' => 'Sản phẩm chủ lực: đủ mọi món trong flagships của hồ sơ; hồ sơ để trống thì đề xuất 2–3 món. ready là yes, fix hoặc no.',
						'items'       => [
							'type'       => 'object',
							'properties' => [
								'item_id'  => [ 'type' => 'integer' ],
								'ready'    => $one( AdsReport::READY ),
								'why'      => $text,
								'do'       => $texts,
								'goal'     => $text,
								'evidence' => $paths,
								'sources'  => $links,
							],
							'required'   => [ 'item_id', 'ready', 'why', 'do', 'evidence' ],
						],
					],
					'next_ads'         => [
						'type'        => 'array',
						'description' => 'Nên chạy quảng cáo sản phẩm nào, chỉ món chưa có chiến dịch: decision là run, fix, wait hoặc skip, không mạnh tay hơn plan.can của sản phẩm; ngân sách từ plan.budget_min, ROAS mục tiêu từ plan.roas_safe.',
						'items'       => [
							'type'       => 'object',
							'properties' => [
								'item_id'    => [ 'type' => 'integer' ],
								'role'       => $one( AdsReport::ROLES ),
								'decision'   => $one( AdsReport::DECISIONS ),
								'why'        => $text,
								'before'     => $texts,
								'type'       => $one( AdsReport::TYPES ),
								'bidding'    => [
									'type' => 'string',
									'enum' => [ 'roas', 'auto' ],
								],
								'budget'     => [ 'type' => [ 'number', 'null' ] ],
								'roas'       => [ 'type' => [ 'number', 'null' ] ],
								'from'       => $date,
								'to'         => $date,
								'who'        => $text,
								'words'      => $texts,
								'hook'       => $text,
								'stop_when'  => $text,
								'confidence' => $sure,
								'evidence'   => $paths,
								'sources'    => $links,
							],
							'required'   => [ 'item_id', 'decision', 'why', 'evidence' ],
						],
					],
					'audience'         => [
						'type'        => 'array',
						'description' => 'Khách mục tiêu, 2–4 nhóm: ai, mua gì dịp nào, còn ngại điều gì, tiếp cận bằng cách nào.',
						'items'       => [
							'type'       => 'object',
							'properties' => [
								'who'      => $text,
								'buys'     => $text,
								'worry'    => $text,
								'reach'    => $text,
								'items'    => [
									'type'  => 'array',
									'items' => [ 'type' => 'integer' ],
								],
								'evidence' => $paths,
								'sources'  => $links,
							],
							'required'   => [ 'who', 'reach' ],
						],
					],
					'product_reviews'  => [
						'type'  => 'array',
						'items' => [
							'type'       => 'object',
							'properties' => [
								'item_id'  => [ 'type' => 'integer' ],
								'listing'  => $text,
								'market'   => $text,
								'fix'      => $text,
								'evidence' => $paths,
								'sources'  => $links,
							],
							'required'   => [ 'item_id', 'fix' ],
						],
					],
					'market'           => [
						'type'       => 'object',
						'properties' => [
							'now'       => $text,
							'next_year' => $text,
							'sources'   => $links,
						],
					],
					'angles'           => [
						'type'        => 'array',
						'description' => 'Phân tích đa chiều: mỗi góc nhìn một mục, có thấy gì, bài học, việc làm ngay.',
						'items'       => [
							'type'       => 'object',
							'properties' => [
								'angle'    => [
									'type' => 'string',
									'enum' => array_keys( AdsReport::ANGLES ),
								],
								'finding'  => [ 'type' => 'string' ],
								'lesson'   => [ 'type' => 'string' ],
								'action'   => [ 'type' => 'string' ],
								'evidence' => $paths,
								'sources'  => $links,
							],
							'required'   => [ 'angle', 'finding' ],
						],
					],
					'missing'          => $texts,
				],
				[ 'headline', 'summary', 'strategy', 'actions' ],
				false
			),
		];
	}

	/**
	 * @param array<string,array<string,mixed>> $properties Arguments.
	 * @param string[]                          $required   Arguments that must be given.
	 * @param bool                              $reads      Only reads.
	 * @return array<string,mixed>
	 */
	private static function tool( string $name, string $description, array $properties = [], array $required = [], bool $reads = true ): array {
		$schema = [
			'type'       => 'object',
			'properties' => $properties ? $properties : (object) [],
		];
		if ( $required ) {
			$schema['required'] = $required;
		}
		return [
			'name'        => $name,
			'description' => $description,
			'inputSchema' => $schema,
			'annotations' => [
				'readOnlyHint'    => $reads,
				'destructiveHint' => false,
				'openWorldHint'   => false,
			],
		];
	}

	/**
	 * @param mixed               $id   Id of the request.
	 * @param array<string,mixed> $args Arguments.
	 * @return array<string,mixed>
	 */
	private function call( $id, string $name, array $args ): array {
		if ( ! in_array( $name, array_column( self::tools(), 'name' ), true ) ) {
			return self::error( $id, self::BAD_PARAMS, 'Không có công cụ này.' );
		}
		try {
			$answer = $this->answer( $name, $args );
			$failed = false;
		} catch ( SyncException $e ) {
			$answer = $e->getMessage();
			$failed = true;
		}
		return self::result(
			$id,
			[
				'content' => [
					[
						'type' => 'text',
						'text' => is_string( $answer ) ? $answer : (string) wp_json_encode( $answer, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE ),
					],
				],
				'isError' => $failed,
			]
		);
	}

	/**
	 * @param array<string,mixed> $args Arguments.
	 * @return array<int|string,mixed>|string
	 * @throws SyncException When the arguments are no good, or there is no data.
	 */
	private function answer( string $name, array $args ) {
		$shop_id = $this->plugin->report_shop_id();
		if ( $shop_id < 1 ) {
			throw new SyncException( 'Website chưa kết nối shop Shopee.' );
		}
		switch ( $name ) {
			case 'get_guide':
				return AdsAdvisor::instructions() . "\n\nBạn làm việc qua MCP nên không trả JSON ra ngoài: nộp đúng cấu trúc trên bằng công cụ submit_analysis. Đề xuất bị loại (rejected) hay chỗ trái số liệu (problems) thì đọc lý do, sửa rồi nộp lại cả bài.";
			case 'get_dossier':
				$all  = AdsAdvisor::full( $this->plugin, time() );
				$want = array_intersect( array_merge( AdsDossier::SECTIONS, [ 'market' ] ), is_array( $args['sections'] ?? null ) ? $args['sections'] : [] );
				return $want ? array_intersect_key( $all, array_flip( $want ) ) : $all;
			case 'get_daily':
				return $this->daily( $shop_id, $args );
			case 'get_hourly':
				[ $from, $to ] = self::range( $args );
				$dossier       = AdsAdvisor::dossier( $this->plugin );
				$out           = [];
				foreach ( ( new AdsRepository() )->hours( $shop_id, self::id( $args, 'campaign_id' ), $from, $to ) as $hour => $row ) {
					$out[ $hour . 'h' ] = $dossier->numbers( $row, 0 );
				}
				return $out;
			case 'get_sales':
				return $this->sales( $shop_id, $args );
			case 'get_history':
				return $this->history( $shop_id, max( 1, min( 50, self::id( $args, 'limit' ) ? self::id( $args, 'limit' ) : 20 ) ) );
			case 'submit_analysis':
				return $this->submit( $shop_id, $args );
		}
		throw new SyncException( 'Không có công cụ này.' );
	}

	/**
	 * @param array<string,mixed> $args Arguments.
	 */
	private static function id( array $args, string $key ): int {
		return is_numeric( $args[ $key ] ?? null ) ? max( 0, (int) $args[ $key ] ) : 0;
	}

	/**
	 * @param array<string,mixed> $args Arguments.
	 * @return array{0:string,1:string} Y-m-d.
	 * @throws SyncException When it is not a usable range.
	 */
	private static function range( array $args ): array {
		$from = is_string( $args['from'] ?? null ) ? $args['from'] : '';
		$to   = is_string( $args['to'] ?? null ) ? $args['to'] : '';
		if ( ! Time::parse_date( $from ) || ! Time::parse_date( $to ) || $from > $to ) {
			throw new SyncException( 'Cần from và to dạng YYYY-MM-DD, from không sau to.' );
		}
		if ( $to > AdsMetrics::shift( $from, self::MAX_DAYS - 1 ) ) {
			throw new SyncException( 'Tối đa ' . self::MAX_DAYS . ' ngày mỗi lần.' );
		}
		return [ $from, $to ];
	}

	/**
	 * @param array<string,mixed> $args Arguments.
	 * @return array<string,array<string,mixed>> Y-m-d => numbers, days without any left out.
	 * @throws SyncException When the arguments are no good.
	 */
	private function daily( int $shop_id, array $args ): array {
		[ $from, $to ] = self::range( $args );
		$campaign      = self::id( $args, 'campaign_id' );
		$dossier       = AdsAdvisor::dossier( $this->plugin );
		$orders        = [];
		if ( ! $campaign ) {
			[ $a, $b ] = Time::day_range( $from, $to );
			foreach ( ( new Queries( $shop_id ) )->daily( $a, $b ) as $row ) {
				$orders[ $row['date'] ] = $row['orders'];
			}
		}
		$out = [];
		foreach ( ( new AdsRepository() )->days( $shop_id, $campaign, $from, $to ) as $day => $row ) {
			if ( AdsMetrics::is_empty( $row ) && empty( $orders[ $day ] ) ) {
				continue;
			}
			$out[ $day ] = $dossier->numbers( $row, 0 );
			if ( ! $campaign ) {
				$out[ $day ]['shop_orders'] = $orders[ $day ] ?? 0;
			}
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $args Arguments.
	 * @return array<int|string,array<string,mixed>>
	 * @throws SyncException When the arguments are no good.
	 */
	private function sales( int $shop_id, array $args ): array {
		[ $from, $to ] = self::range( $args );
		[ $a, $b ]     = Time::day_range( $from, $to );
		$queries       = new Queries( $shop_id );
		$item          = self::id( $args, 'item_id' );
		$rows          = $item ? ( $queries->item_days( [ $item ], $a, $b )[ $item ] ?? [] ) : $queries->sales_by_item( $a, $b );
		$names         = $item ? [] : ( new AdsRepository() )->products( $shop_id, array_keys( $rows ) );
		$out           = [];
		foreach ( $rows as $key => $row ) {
			$out[ $key ] = ( isset( $names[ $key ] ) ? [ 'name' => (string) $names[ $key ]['item_name'] ] : [] ) + [
				'orders'  => $row['orders'],
				'units'   => $row['units'],
				'revenue' => intdiv( $row['revenue'], 100 ),
			];
		}
		return $out;
	}

	/**
	 * @return array<string,mixed>
	 */
	private function history( int $shop_id, int $limit ): array {
		$store   = new AdviceRepository();
		$reports = [];
		foreach ( $store->reports( $shop_id, min( 10, $limit ) ) as $row ) {
			$reports[] = [
				'day'      => Time::format( $row['created_at'], 'Y-m-d' ),
				'author'   => $row['author'],
				'headline' => $row['body']['headline'] ?? '',
				'strategy' => $row['body']['strategy'] ?? '',
			];
		}
		$open = [];
		foreach ( $store->with_status( $shop_id, [ AdviceRepository::FRESH, AdviceRepository::CHECKING ], $limit ) as $row ) {
			$open[] = [
				'action'      => $row['action'],
				'campaign_id' => $row['campaign_id'],
				'title'       => $row['body']['title'] ?? '',
				'status'      => $row['status'],
			];
		}
		return [
			'reports' => $reports,
			'waiting' => $open,
			'decided' => $store->digest( $shop_id, new AdsRepository(), time(), $limit ),
		];
	}

	/**
	 * @param array<string,mixed> $args Analysis.
	 * @return array<string,mixed>
	 * @throws SyncException When there is nothing usable in it.
	 */
	private function submit( int $shop_id, array $args ): array {
		$now    = time();
		$agent  = is_string( $args['agent'] ?? null ) ? sanitize_text_field( $args['agent'] ) : '';
		$taken  = AdsAdvisor::take( $shop_id, $args, AdsAdvisor::full( $this->plugin, $now ), AdsAdvisor::AGENT, '' !== $agent ? $agent : 'Agent', $now );
		$result = [
			'accepted' => $taken['accepted'],
			'rejected' => $taken['rejected'],
			'problems' => $taken['problems'],
			'next'     => ( $taken['problems'] ? 'Còn ' . $taken['left'] . ' chỗ trái số liệu ở "problems": sửa rồi nộp lại cả bài. ' : '' ) . 'Chủ shop xem ở Shopee Sync → Quảng cáo → Đề xuất. Nộp lại sẽ thay các đề xuất chưa duyệt của bài này.',
		];
		$this->plugin->logger()->info( 'ads', 'Agent "' . ( '' !== $agent ? $agent : 'không tên' ) . '" nộp phân tích quảng cáo: ' . $taken['accepted'] . ' đề xuất được nhận, ' . count( $taken['rejected'] ) . ' bị loại.' );
		AdsAdvisor::announce( $this->plugin, $taken['accepted'], $now );
		return $result;
	}
}
