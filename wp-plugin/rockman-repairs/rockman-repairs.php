<?php
/**
 * Plugin Name: Rockman Repairs (تعمیرات)
 * Description: Stores shoe-repair orders sent from repair.html and lists them under the «تعمیرات» menu in the dashboard.
 * Version:     1.3.0
 * Author:      Rockman
 * Text Domain: rockman-repairs
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Rockman_Repairs {

	const POST_TYPE = 'rockman_repair';
	const REST_NS   = 'rockman/v1';
	const MAX_WORDS = 200;

	/** Optional shoe photos: up to 3, each under 2 MB. */
	const MAX_PHOTOS      = 3;
	const MAX_PHOTO_BYTES = 2097152; // 2 MB
	const PHOTO_MIMES     = array(
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'webp'         => 'image/webp',
	);

	/** Brands offered by the form (anything else must come in as «دیگر»). */
	const BRANDS = array( 'Rockman', 'La Sportiva', 'Scarpa', 'Five Ten', 'Ocun', 'Tenaya', 'Evolv', 'Red Chili' );

	const DELIVERY = array(
		'بلدرلند' => 'دهکده ورزشی بلدرلند',
		'تیپاکس'  => 'تیپاکس',
	);

	const STATUSES = array(
		'received'  => 'ثبت شده',
		'repairing' => 'در حال تعمیر',
		'ready'     => 'آماده تحویل',
		'delivered' => 'تحویل داده شد',
	);

	/** Meta keys => admin labels, in display order. */
	const FIELDS = array(
		'code'     => 'کد سفارش',
		'name'     => 'نام و نام خانوادگی',
		'brand'    => 'برند کفش',
		'model'    => 'مدل کفش',
		'issues'   => 'مشکلات کفش',
		'phone'    => 'شماره تماس',
		'delivery' => 'محل تحویل',
		'photos'   => 'تصاویر کفش',
	);

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'delete_photos' ) );

		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'sms_settings_menu' ) );
			add_action( 'admin_init', array( __CLASS__, 'sms_register_setting' ) );
			add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
			add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'column_content' ), 10, 2 );
			add_action( 'add_meta_boxes_' . self::POST_TYPE, array( __CLASS__, 'meta_boxes' ) );
			add_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'save_status' ), 10, 2 );
			add_action( 'restrict_manage_posts', array( __CLASS__, 'status_filter' ) );
			add_action( 'pre_get_posts', array( __CLASS__, 'admin_query' ) );
			add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		}
	}

	/* ------------------------------------------------------------------ *
	 * Post type: the «تعمیرات» dashboard menu
	 * ------------------------------------------------------------------ */
	public static function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'               => 'تعمیرات',
					'singular_name'      => 'سفارش تعمیر',
					'menu_name'          => 'تعمیرات',
					'all_items'          => 'همه سفارش‌ها',
					'edit_item'          => 'سفارش تعمیر',
					'view_item'          => 'مشاهده سفارش',
					'search_items'       => 'جستجوی سفارش (کد، نام یا تلفن)',
					'not_found'          => 'سفارشی پیدا نشد.',
					'not_found_in_trash' => 'سفارشی در زباله‌دان نیست.',
				),
				'public'              => false,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'publicly_queryable'  => false,
				'menu_position'       => 26,
				'menu_icon'           => 'dashicons-hammer',
				'supports'            => array( 'title' ),
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
				// Orders only come in through the website form.
				'capabilities'        => array( 'create_posts' => 'do_not_allow' ),
			)
		);
	}

	/* ------------------------------------------------------------------ *
	 * REST endpoint the form posts to:
	 *   POST /index.php?rest_route=/rockman/v1/repairs
	 * ------------------------------------------------------------------ */
	public static function register_routes() {
		register_rest_route(
			self::REST_NS,
			'/repairs',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle_submit' ),
				'permission_callback' => '__return_true', // public form
			)
		);
	}

	private static function error( $message, $status = 400 ) {
		return new WP_REST_Response( array( 'message' => $message ), $status );
	}

	private static function latin_digits( $s ) {
		return strtr(
			(string) $s,
			array(
				'۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
				'۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
				'٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
				'٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
			)
		);
	}

	private static function normalize_phone( $s ) {
		$p = preg_replace( '/[\s\-().]/u', '', self::latin_digits( $s ) );
		if ( 0 === strpos( $p, '+98' ) ) {
			$p = '0' . substr( $p, 3 );
		} elseif ( 0 === strpos( $p, '0098' ) ) {
			$p = '0' . substr( $p, 4 );
		} elseif ( preg_match( '/^98\d{10}$/', $p ) ) {
			$p = '0' . substr( $p, 2 );
		}
		return $p;
	}

	private static function word_count( $s ) {
		$s = trim( $s );
		return '' === $s ? 0 : count( preg_split( '/\s+/u', $s ) );
	}

	private static function client_ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}

	/** Random 6-digit code (100000–999999) not used by any existing order. */
	private static function unique_code() {
		for ( $i = 0; $i < 25; $i++ ) {
			$code  = (string) random_int( 100000, 999999 );
			$taken = get_posts(
				array(
					'post_type'      => self::POST_TYPE,
					'post_status'    => 'any',
					'meta_key'       => 'code',
					'meta_value'     => $code,
					'fields'         => 'ids',
					'posts_per_page' => 1,
					'no_found_rows'  => true,
				)
			);
			if ( empty( $taken ) ) {
				return $code;
			}
		}
		return null;
	}

	/**
	 * Turn PHP's photos[] upload structure (name[], tmp_name[], ...) into a
	 * list of single-file arrays, skipping empty slots.
	 */
	private static function uploaded_photos( WP_REST_Request $req ) {
		$files = $req->get_file_params();
		if ( empty( $files['photos'] ) || ! is_array( $files['photos'] ) ) {
			return array();
		}
		$f   = $files['photos'];
		$out = array();
		if ( is_array( $f['name'] ) ) {
			foreach ( array_keys( $f['name'] ) as $i ) {
				if ( UPLOAD_ERR_NO_FILE === (int) $f['error'][ $i ] ) {
					continue;
				}
				$out[] = array(
					'name'     => $f['name'][ $i ],
					'type'     => $f['type'][ $i ],
					'tmp_name' => $f['tmp_name'][ $i ],
					'error'    => (int) $f['error'][ $i ],
					'size'     => (int) $f['size'][ $i ],
				);
			}
		} elseif ( UPLOAD_ERR_NO_FILE !== (int) $f['error'] ) {
			$out[] = $f;
		}
		return $out;
	}

	/** Returns an error message, or '' when every photo is acceptable. */
	private static function check_photos( array $photos ) {
		if ( count( $photos ) > self::MAX_PHOTOS ) {
			return 'حداکثر ۳ تصویر می‌توانید ارسال کنید.';
		}
		foreach ( $photos as $file ) {
			if ( in_array( $file['error'], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) || $file['size'] >= self::MAX_PHOTO_BYTES ) {
				return 'حجم هر تصویر باید کمتر از ۲ مگابایت باشد.';
			}
			if ( UPLOAD_ERR_OK !== $file['error'] || ! is_readable( $file['tmp_name'] ) ) {
				return 'بارگذاری تصویر انجام نشد. لطفا دوباره تلاش کنید.';
			}
			// Check the real file contents, not just the name the browser sent.
			$check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], self::PHOTO_MIMES );
			if ( empty( $check['type'] ) || false === @getimagesize( $file['tmp_name'] ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
				return 'فقط تصاویر JPG، PNG یا WEBP قابل ارسال هستند.';
			}
		}
		return '';
	}

	/** Saves the photos to the Media Library, attached to the order. Returns attachment IDs or WP_Error. */
	private static function save_photos( array $photos, $post_id, $code ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$ids = array();
		foreach ( $photos as $n => $file ) {
			$check        = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], self::PHOTO_MIMES );
			$file['name'] = 'repair-' . $code . '-' . ( $n + 1 ) . '.' . $check['ext'];
			$id           = media_handle_sideload(
				$file,
				$post_id,
				'سفارش تعمیر ' . $code . ' — تصویر ' . ( $n + 1 ),
				array( 'post_author' => 0 )
			);
			if ( is_wp_error( $id ) ) {
				foreach ( $ids as $done ) {
					wp_delete_attachment( $done, true );
				}
				return $id;
			}
			$ids[] = $id;
		}
		return $ids;
	}

	/** Deleting an order permanently also deletes its photos. */
	public static function delete_photos( $post_id ) {
		if ( self::POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}
		foreach ( (array) get_post_meta( $post_id, 'photos', true ) as $id ) {
			if ( $id ) {
				wp_delete_attachment( (int) $id, true );
			}
		}
	}

	public static function handle_submit( WP_REST_Request $req ) {
		$p = $req->get_json_params();
		if ( ! is_array( $p ) ) {
			$p = $req->get_body_params();
		}
		$get = function ( $k ) use ( $p ) {
			return isset( $p[ $k ] ) && is_scalar( $p[ $k ] ) ? trim( (string) $p[ $k ] ) : '';
		};

		// Honeypot: pretend success to bots without storing anything.
		if ( '' !== $get( 'website' ) ) {
			return new WP_REST_Response( array( 'code' => (string) random_int( 100000, 999999 ) ), 200 );
		}

		// Light rate limit: 10 orders per IP per 10 minutes.
		$ip_key = 'rockman_repair_rl_' . md5( self::client_ip() );
		$hits   = (int) get_transient( $ip_key );
		if ( $hits >= 10 ) {
			return self::error( 'تعداد درخواست‌ها زیاد است. لطفا چند دقیقه دیگر دوباره تلاش کنید.', 429 );
		}

		if ( '1' !== $get( 'terms_accepted' ) ) {
			return self::error( 'لطفا ابتدا شرایط تعمیر را مطالعه و تایید کنید.' );
		}

		$name     = sanitize_text_field( $get( 'name' ) );
		$brand    = sanitize_text_field( $get( 'brand' ) );
		$is_other = ! empty( $p['brand_is_other'] );
		$model    = sanitize_text_field( $get( 'model' ) );
		$issues   = sanitize_textarea_field( $get( 'issues' ) );
		$phone    = self::normalize_phone( $get( 'phone' ) );
		$delivery = $get( 'delivery' );

		if ( mb_strlen( $name ) < 3 || mb_strlen( $name ) > 100 ) {
			return self::error( 'لطفا نام و نام خانوادگی خود را وارد کنید.' );
		}
		if ( '' === $brand || mb_strlen( $brand ) > 100 || ( ! $is_other && ! in_array( $brand, self::BRANDS, true ) ) ) {
			return self::error( 'لطفا برند کفش را انتخاب کنید.' );
		}
		if ( '' === $model || mb_strlen( $model ) > 100 ) {
			return self::error( 'لطفا مدل کفش را وارد کنید.' );
		}
		$words = self::word_count( $issues );
		if ( 0 === $words || $words > self::MAX_WORDS ) {
			return self::error( 'لطفا مشکلات کفش را حداکثر در ۲۰۰ کلمه توضیح دهید.' );
		}
		if ( ! preg_match( '/^0\d{10}$/', $phone ) ) {
			return self::error( 'لطفا شماره تماس معتبر وارد کنید.' );
		}
		if ( ! isset( self::DELIVERY[ $delivery ] ) ) {
			return self::error( 'لطفا محل تحویل را انتخاب کنید.' );
		}
		$photos      = self::uploaded_photos( $req );
		$photo_error = self::check_photos( $photos );
		if ( '' !== $photo_error ) {
			return self::error( $photo_error );
		}
		$code = self::unique_code();
		if ( ! $code ) {
			return self::error( 'خطای سرور. لطفا دوباره تلاش کنید.', 500 );
		}

		$post_id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => $code . ' — ' . $name,
				'meta_input'  => array(
					'code'         => $code,
					'name'         => $name,
					'brand'        => $is_other ? $brand . ' (دیگر)' : $brand,
					'model'        => $model,
					'issues'       => $issues,
					'phone'        => $phone,
					'delivery'     => self::DELIVERY[ $delivery ],
					'status'       => 'received',
					'terms_accepted_at' => current_time( 'mysql' ),
					'submitted_ip' => self::client_ip(),
				),
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return self::error( 'ثبت سفارش انجام نشد. لطفا دوباره تلاش کنید.', 500 );
		}

		if ( $photos ) {
			$ids = self::save_photos( $photos, $post_id, $code );
			if ( is_wp_error( $ids ) ) {
				wp_delete_post( $post_id, true ); // no half-saved orders
				return self::error( 'ذخیره تصاویر انجام نشد. لطفا دوباره تلاش کنید یا بدون تصویر ارسال کنید.', 500 );
			}
			update_post_meta( $post_id, 'photos', $ids );
		}

		set_transient( $ip_key, $hits + 1, 10 * MINUTE_IN_SECONDS );

		// The order is saved; an SMS failure is logged on the order, never shown to the customer.
		self::send_order_sms( $post_id, $name, $model, $code, $phone );

		return new WP_REST_Response( array( 'code' => $code ), 201 );
	}

	/* ------------------------------------------------------------------ *
	 * SMS (Melipayamak shared-line pattern API)
	 *
	 * Each order sends 3 messages: one to the customer (args [name, model,
	 * code]) and one to each shop number (args [model, code, name]). The API key is
	 * entered under تعمیرات → تنظیمات پیامک and stored in the database,
	 * never in this file.
	 * ------------------------------------------------------------------ */
	const SMS_OPTION   = 'rockman_repairs_sms';
	const SMS_ENDPOINT = 'https://console.melipayamak.com/api/send/shared/';

	private static function sms_settings() {
		return wp_parse_args(
			(array) get_option( self::SMS_OPTION, array() ),
			array(
				'enabled'       => 1,
				'api_key'       => '',
				'body_id'       => '620657', // pattern for the customer's SMS
				'admin_body_id' => '620659', // pattern for the shop numbers' SMS
				'admin_numbers' => "09392306018\n09125123870",
			)
		);
	}

	/** Shop numbers from the settings, one per line (or comma separated). */
	private static function sms_admin_numbers( $settings ) {
		$out = array();
		foreach ( preg_split( '/[\s,،]+/u', (string) $settings['admin_numbers'] ) as $n ) {
			$n = self::normalize_phone( $n );
			if ( preg_match( '/^0\d{10}$/', $n ) ) {
				$out[] = $n;
			}
		}
		return array_values( array_unique( $out ) );
	}

	private static function send_order_sms( $post_id, $name, $model, $code, $customer_phone ) {
		$settings = self::sms_settings();
		if ( empty( $settings['enabled'] ) || '' === $settings['api_key'] ) {
			return;
		}
		$customer_args = array( $name, $model, (string) $code ); // pattern 620657: name, model, code
		$shop_args     = array( $model, (string) $code, $name ); // pattern 620659: model, code, name
		$log   = array();
		$log[] = self::sms_send( $settings, $customer_phone, $customer_args, $settings['body_id'] );
		foreach ( self::sms_admin_numbers( $settings ) as $to ) {
			$log[] = self::sms_send( $settings, $to, $shop_args, $settings['admin_body_id'] );
		}
		update_post_meta( $post_id, 'sms_log', $log );
	}

	/** Sends one pattern SMS. Returns a log entry: to, time, ok, result. */
	private static function sms_send( $settings, $to, array $args, $body_id ) {
		$response = wp_remote_post(
			self::SMS_ENDPOINT . rawurlencode( $settings['api_key'] ),
			array(
				'timeout' => 10,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'bodyId' => (int) $body_id,
						'to'     => $to,
						'args'   => array_map( 'strval', $args ),
					)
				),
			)
		);

		$entry = array(
			'to'   => $to,
			'time' => current_time( 'mysql' ),
		);
		if ( is_wp_error( $response ) ) {
			$entry['ok']     = false;
			$entry['result'] = 'خطای ارتباط: ' . $response->get_error_message();
			return $entry;
		}
		$http = (int) wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );
		$json = json_decode( $body, true );

		// Melipayamak answers {"recId": <number>, "status": "<message>"}. A sent message gets a long
		// tracking id; failures come back as a small error code, so only a large recId counts as sent.
		// The status text is logged either way so staff can read the provider's own explanation.
		$rec_id          = is_array( $json ) && isset( $json['recId'] ) ? (string) $json['recId'] : '';
		$status          = is_array( $json ) && isset( $json['status'] ) ? (string) $json['status'] : '';
		$entry['ok']     = 200 === $http && ctype_digit( $rec_id ) && strlen( $rec_id ) >= 5;
		$entry['result'] = trim( 'HTTP ' . $http . ( '' !== $rec_id ? ' · recId ' . $rec_id : '' ) . ( '' !== $status ? ' · ' . $status : '' ) );
		if ( '' === $rec_id && '' === $status ) {
			$entry['result'] .= ' · ' . mb_substr( wp_strip_all_tags( $body ), 0, 200 );
		}
		return $entry;
	}

	/* ---------- SMS settings page: تعمیرات → تنظیمات پیامک ---------- */
	public static function sms_settings_menu() {
		add_submenu_page(
			'edit.php?post_type=' . self::POST_TYPE,
			'تنظیمات پیامک',
			'تنظیمات پیامک',
			'manage_options',
			'rockman-repairs-sms',
			array( __CLASS__, 'sms_settings_page' )
		);
	}

	public static function sms_register_setting() {
		register_setting(
			'rockman_repairs_sms_group',
			self::SMS_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sms_sanitize' ),
			)
		);
	}

	public static function sms_sanitize( $in ) {
		$old = self::sms_settings();
		$in  = is_array( $in ) ? $in : array();

		// Accept the bare key or the whole URL from the panel (…/api/send/shared/<key>).
		$key = isset( $in['api_key'] ) ? trim( wp_unslash( $in['api_key'] ) ) : '';
		if ( preg_match( '#/shared/([A-Za-z0-9]+)#', $key, $m ) ) {
			$key = $m[1];
		}
		$key = preg_replace( '/[^A-Za-z0-9]/', '', $key );

		return array(
			'enabled'       => empty( $in['enabled'] ) ? 0 : 1,
			'api_key'       => '' === $key ? $old['api_key'] : $key, // blank field keeps the saved key
			'body_id'       => isset( $in['body_id'] ) && ctype_digit( trim( $in['body_id'] ) ) ? trim( $in['body_id'] ) : $old['body_id'],
			'admin_body_id' => isset( $in['admin_body_id'] ) && ctype_digit( trim( $in['admin_body_id'] ) ) ? trim( $in['admin_body_id'] ) : $old['admin_body_id'],
			'admin_numbers' => isset( $in['admin_numbers'] ) ? sanitize_textarea_field( wp_unslash( $in['admin_numbers'] ) ) : $old['admin_numbers'],
		);
	}

	public static function sms_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s   = self::sms_settings();
		$opt = self::SMS_OPTION;
		?>
		<div class="wrap">
			<h1>تنظیمات پیامک سفارش تعمیر</h1>
			<p>با هر سفارش ۳ پیامک ارسال می‌شود: یکی به مشتری (با الگوی مشتری) و یکی به هر شماره فروشگاه (با الگوی فروشگاه). ترتیب متغیرها در الگوی مشتری: نام، مدل کفش، کد سفارش — در الگوی فروشگاه: مدل کفش، کد سفارش، نام.</p>
			<form method="post" action="options.php">
				<?php settings_fields( 'rockman_repairs_sms_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">ارسال پیامک</th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $opt ); ?>[enabled]" value="1" <?php checked( $s['enabled'], 1 ); ?>> فعال</label></td>
					</tr>
					<tr>
						<th scope="row"><label for="rr-key">کلید API ملی‌پیامک</label></th>
						<td>
							<input id="rr-key" type="password" class="regular-text" dir="ltr" autocomplete="off" name="<?php echo esc_attr( $opt ); ?>[api_key]" value="" placeholder="<?php echo $s['api_key'] ? esc_attr( 'ذخیره شده (…' . substr( $s['api_key'], -4 ) . ')' ) : ''; ?>">
							<p class="description">کلید یا کل آدرس <code dir="ltr">…/api/send/shared/…</code> را از پنل ملی‌پیامک وارد کنید. برای نگه داشتن کلید فعلی، خالی بگذارید.</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="rr-body">کد الگو پیامک مشتری (bodyId)</label></th>
						<td><input id="rr-body" type="text" class="small-text" dir="ltr" name="<?php echo esc_attr( $opt ); ?>[body_id]" value="<?php echo esc_attr( $s['body_id'] ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="rr-admin-body">کد الگو پیامک فروشگاه (bodyId)</label></th>
						<td><input id="rr-admin-body" type="text" class="small-text" dir="ltr" name="<?php echo esc_attr( $opt ); ?>[admin_body_id]" value="<?php echo esc_attr( $s['admin_body_id'] ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="rr-admins">شماره‌های فروشگاه</label></th>
						<td>
							<textarea id="rr-admins" rows="3" class="regular-text" dir="ltr" name="<?php echo esc_attr( $opt ); ?>[admin_numbers]"><?php echo esc_textarea( $s['admin_numbers'] ); ?></textarea>
							<p class="description">هر شماره در یک خط.</p>
						</td>
					</tr>
				</table>
				<?php submit_button( 'ذخیره تنظیمات' ); ?>
			</form>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ *
	 * Admin: list columns
	 * ------------------------------------------------------------------ */
	public static function columns( $cols ) {
		return array(
			'cb'       => $cols['cb'],
			'code'     => 'کد سفارش',
			'title'    => 'نام',
			'shoe'     => 'کفش',
			'phone'    => 'شماره تماس',
			'delivery' => 'محل تحویل',
			'photos'   => 'تصاویر',
			'status'   => 'وضعیت',
			'date'     => $cols['date'],
		);
	}

	public static function column_content( $col, $post_id ) {
		switch ( $col ) {
			case 'code':
				echo '<strong style="font-size:15px;letter-spacing:1px">' . esc_html( get_post_meta( $post_id, 'code', true ) ) . '</strong>';
				break;
			case 'shoe':
				echo esc_html( get_post_meta( $post_id, 'brand', true ) . ' / ' . get_post_meta( $post_id, 'model', true ) );
				break;
			case 'phone':
				$tel = get_post_meta( $post_id, 'phone', true );
				echo '<a href="tel:' . esc_attr( $tel ) . '" dir="ltr">' . esc_html( $tel ) . '</a>';
				break;
			case 'delivery':
				echo esc_html( get_post_meta( $post_id, 'delivery', true ) );
				break;
			case 'photos':
				$ids = array_filter( (array) get_post_meta( $post_id, 'photos', true ) );
				echo $ids ? esc_html( count( $ids ) ) : '—';
				break;
			case 'status':
				$s = get_post_meta( $post_id, 'status', true );
				echo esc_html( isset( self::STATUSES[ $s ] ) ? self::STATUSES[ $s ] : '—' );
				break;
		}
	}

	public static function row_actions( $actions, $post ) {
		if ( self::POST_TYPE === $post->post_type ) {
			unset( $actions['inline hide-if-no-js'] ); // no Quick Edit
		}
		return $actions;
	}

	/** Status dropdown above the list. */
	public static function status_filter( $post_type ) {
		if ( self::POST_TYPE !== $post_type ) {
			return;
		}
		$current = isset( $_GET['repair_status'] ) ? sanitize_key( $_GET['repair_status'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		echo '<select name="repair_status"><option value="">همه وضعیت‌ها</option>';
		foreach ( self::STATUSES as $k => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $k ), selected( $current, $k, false ), esc_html( $label ) );
		}
		echo '</select>';
	}

	/** Status filter + search by code / phone (title already holds code and name). */
	public static function admin_query( $q ) {
		if ( ! $q->is_main_query() || self::POST_TYPE !== $q->get( 'post_type' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification
		if ( ! empty( $_GET['repair_status'] ) && isset( self::STATUSES[ sanitize_key( $_GET['repair_status'] ) ] ) ) {
			$q->set( 'meta_key', 'status' );
			$q->set( 'meta_value', sanitize_key( $_GET['repair_status'] ) );
		}
		// phpcs:enable
		$s = self::latin_digits( (string) $q->get( 's' ) );
		if ( '' !== $s ) {
			$q->set( 's', $s );
			$digits = preg_replace( '/\D/', '', $s );
			if ( strlen( $digits ) >= 7 ) {
				// Looks like a phone number: match it in meta instead of the title.
				$q->set( 's', '' );
				$q->set(
					'meta_query',
					array(
						array(
							'key'     => 'phone',
							'value'   => self::normalize_phone( $s ),
							'compare' => 'LIKE',
						),
					)
				);
			}
		}
	}

	/* ------------------------------------------------------------------ *
	 * Admin: single order screen
	 * ------------------------------------------------------------------ */
	public static function meta_boxes() {
		remove_meta_box( 'slugdiv', self::POST_TYPE, 'normal' );
		add_meta_box( 'rockman_repair_details', 'جزئیات سفارش', array( __CLASS__, 'details_box' ), self::POST_TYPE, 'normal', 'high' );
		add_meta_box( 'rockman_repair_status', 'وضعیت سفارش', array( __CLASS__, 'status_box' ), self::POST_TYPE, 'side', 'high' );
	}

	public static function details_box( $post ) {
		echo '<table class="widefat striped" style="border:0"><tbody>';
		foreach ( self::FIELDS as $key => $label ) {
			$val = get_post_meta( $post->ID, $key, true );
			if ( 'photos' === $key ) {
				$ids = array_filter( (array) $val );
				if ( ! $ids ) {
					continue;
				}
				$out = '';
				foreach ( $ids as $id ) {
					$full = wp_get_attachment_url( $id );
					if ( $full ) {
						$out .= '<a href="' . esc_url( $full ) . '" target="_blank" rel="noopener" style="display:inline-block;margin:0 0 6px 6px">'
							. wp_get_attachment_image( $id, 'thumbnail', false, array( 'style' => 'border-radius:6px;display:block' ) ) . '</a>';
					}
				}
			} elseif ( 'phone' === $key ) {
				$out = '<a href="tel:' . esc_attr( $val ) . '" dir="ltr">' . esc_html( $val ) . '</a>';
			} elseif ( 'code' === $key ) {
				$out = '<strong style="font-size:20px;letter-spacing:2px">' . esc_html( $val ) . '</strong>';
			} else {
				$out = nl2br( esc_html( $val ) );
			}
			printf( '<tr><th style="width:160px">%s</th><td>%s</td></tr>', esc_html( $label ), $out ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
		printf( '<tr><th>تاریخ ثبت</th><td>%s</td></tr>', esc_html( get_the_date( 'Y/m/d H:i', $post ) ) );
		$terms = get_post_meta( $post->ID, 'terms_accepted_at', true );
		if ( $terms ) {
			printf( '<tr><th>شرایط تعمیر</th><td><span style="color:#008a20">✓</span> پذیرفته شد (%s)</td></tr>', esc_html( mysql2date( 'Y/m/d H:i', $terms ) ) );
		}
		$log = get_post_meta( $post->ID, 'sms_log', true );
		if ( is_array( $log ) && $log ) {
			$rows = '';
			foreach ( $log as $e ) {
				$rows .= sprintf(
					'<div><span style="color:%s">%s</span> <span dir="ltr">%s</span> — <small dir="auto">%s</small></div>',
					empty( $e['ok'] ) ? '#b32d2e' : '#008a20',
					empty( $e['ok'] ) ? '✗' : '✓',
					esc_html( $e['to'] ),
					esc_html( $e['result'] )
				);
			}
			printf( '<tr><th>پیامک‌ها</th><td>%s</td></tr>', $rows ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</tbody></table>';
	}

	public static function status_box( $post ) {
		wp_nonce_field( 'rockman_repair_status', 'rockman_repair_status_nonce' );
		$current = get_post_meta( $post->ID, 'status', true );
		echo '<select name="rockman_repair_status" style="width:100%">';
		foreach ( self::STATUSES as $k => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $k ), selected( $current, $k, false ), esc_html( $label ) );
		}
		echo '</select><p class="description">پس از تغییر، دکمه «به‌روزرسانی» را بزنید.</p>';
	}

	public static function save_status( $post_id, $post ) {
		if ( ! isset( $_POST['rockman_repair_status_nonce'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rockman_repair_status_nonce'] ) ), 'rockman_repair_status' )
			|| ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE )
			|| ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$status = isset( $_POST['rockman_repair_status'] ) ? sanitize_key( $_POST['rockman_repair_status'] ) : '';
		if ( isset( self::STATUSES[ $status ] ) ) {
			update_post_meta( $post_id, 'status', $status );
		}
	}
}

Rockman_Repairs::init();
