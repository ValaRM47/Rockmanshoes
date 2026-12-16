<?php
/**
 * Plugin Name: Rockman Repairs (تعمیرات)
 * Description: Stores shoe-repair orders sent from repair.html and lists them under the «تعمیرات» menu in the dashboard.
 * Version:     1.1.0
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

		return new WP_REST_Response( array( 'code' => $code ), 201 );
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
