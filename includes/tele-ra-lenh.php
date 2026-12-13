<?php
/**
 * RA LỆNH QUA TELEGRAM (13/12/2026) — chủ site gõ lệnh trong nhóm, bot làm ngay.
 *
 *   /nap <tài khoản> <số tiền>   cộng tiền luôn cho khách (như admin nạp ở tab Nạp tiền) + nút Hoàn tác
 *   /sodu <tài khoản>            xem số dư
 *   /choduyet                    liệt kê camp + đơn nạp đang chờ, kèm nút Duyệt / Từ chối
 *   /duyet <mã camp>, /tuchoi <mã camp> [lý do]
 *   /id                          bot trả ID Telegram của người gõ (để khai vào Cài đặt)
 *
 * AN TOÀN — đây là đường cộng tiền, đừng nới:
 *  1. Telegram phải gửi đúng mã bí mật (X-Telegram-Bot-Api-Secret-Token) đặt lúc setWebhook.
 *  2. Chỉ nhận trong đúng nhóm đã khai (report_telegram_chat_id).
 *  3. Chỉ ID Telegram khai trong Cài đặt (tele_lenh_ids) được ra lệnh. Ở trong nhóm KHÔNG đủ.
 *  4. Mỗi tin chỉ xử lý MỘT lần (Telegram gửi lại khi web trả lỗi) — khoá MySQL + sổ tin đã xử lý.
 *  5. Tin cũ quá 5 phút thì bỏ: web sập rồi sống lại không tự cộng tiền muộn.
 *  6. Cùng khách + cùng số tiền trong 10 phút → hỏi lại, không cộng luôn.
 * Mặc định TẮT: chưa khai ID / chưa bấm "Bật nhận lệnh" thì cổng trả 403 và thông báo không có nút.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const SITETOP_TELE_NAP_MIN = 10000;
const SITETOP_TELE_NAP_MAX = 100000000;
const SITETOP_TELE_HAN_TIN = 300;   // giây: tin cũ hơn thì không làm
const SITETOP_TELE_HAN_HOAN = 1800; // giây: hạn bấm Hoàn tác

/* ============================ CẤU HÌNH ============================ */

/** ID Telegram được ra lệnh. 1087968824 = "GroupAnonymousBot": mọi admin ẩn danh dùng chung → không bao giờ nhận. */
function sitetop_tele_ds_id( $chuoi = null ) {
	if ( $chuoi === null ) $chuoi = (string) sitetop_get_option( 'tele_lenh_ids', '' );
	preg_match_all( '/(?<![\d-])\d{5,15}(?!\d)/', (string) $chuoi, $m );
	return array_values( array_diff( array_unique( $m[0] ), array( '1087968824', '777000', '136817688' ) ) );
}

function sitetop_tele_lenh_bat() {
	return (string) sitetop_get_option( 'tele_lenh_bat', '0' ) === '1'
		&& (string) sitetop_get_option( 'tele_lenh_bi_mat', '' ) !== ''
		&& sitetop_tele_ds_id()
		&& function_exists( 'sitetop_report_telegram_configured' ) && sitetop_report_telegram_configured();
}

/** Gọi Bot API. Trả mảng phản hồi của Telegram, hoặc array('ok'=>false). */
function sitetop_tele_api( $lenh, $du_lieu = array() ) {
	$token = trim( (string) sitetop_get_option( 'report_telegram_bot_token', '' ) );
	if ( $token === '' ) return array( 'ok' => false, 'description' => 'Chưa có Bot Token' );
	foreach ( $du_lieu as $k => $v ) if ( is_array( $v ) ) $du_lieu[ $k ] = wp_json_encode( $v );
	$r = wp_remote_post( 'https://api.telegram.org/bot' . $token . '/' . $lenh, array( 'timeout' => 10, 'body' => $du_lieu ) );
	if ( is_wp_error( $r ) ) return array( 'ok' => false, 'description' => 'Lỗi mạng tới Telegram' );
	$j = json_decode( wp_remote_retrieve_body( $r ), true );
	return is_array( $j ) ? $j : array( 'ok' => false, 'description' => 'Telegram trả lời không đọc được' );
}

function sitetop_tele_esc( $s ) { return sitetop_telegram_esc( (string) $s ); }

function sitetop_tele_noi( $chat, $html, $nut = null, $tra_loi = 0 ) {
	$d = array( 'chat_id' => $chat, 'text' => $html, 'parse_mode' => 'HTML', 'disable_web_page_preview' => 'true' );
	if ( $nut ) $d['reply_markup'] = array( 'inline_keyboard' => $nut );
	if ( $tra_loi ) $d['reply_parameters'] = array( 'message_id' => (int) $tra_loi, 'allow_sending_without_reply' => true );
	return sitetop_tele_api( 'sendMessage', $d );
}

/* ============================ ĐỌC LỆNH ============================ */

/**
 * Đọc số tiền VND. Hiểu: 5200000 · 5.200.000 · 5,200,000 · 500k · 5tr · 5.2tr · 5,25tr · 5tr2 (= 5.200.000).
 * Mơ hồ thì trả 0 (không đoán): "5.200", "1.300k", "5.200tr", số âm.
 */
function sitetop_tele_doc_tien( $s ) {
	$s = strtolower( trim( (string) $s ) );
	$s = preg_replace( '/(vnd|vnđ|đ|d)$/u', '', $s );
	if ( preg_match( '/^\d{1,12}$/', $s ) ) return (int) $s;
	if ( preg_match( '/^\d{1,3}(\.\d{3}){2,3}$/', $s ) || preg_match( '/^\d{1,3}(,\d{3}){2,3}$/', $s )
		|| preg_match( '/^\d{2,3}[.,]000$/', $s ) ) return (int) preg_replace( '/\D/', '', $s );
	if ( preg_match( '/^(\d{1,6})k$/', $s, $m ) ) return (int) $m[1] * 1000;
	if ( preg_match( '/^(\d{1,3})(?:[.,](\d{1,2}))?(?:tr|m)$/', $s, $m ) || preg_match( '/^(\d{1,3})tr(\d{1,2})$/', $s, $m ) )
		return (int) $m[1] * 1000000 + (int) str_pad( $m[2] ?? '', 6, '0' );
	return 0;
}

/** Tách "/nap@bot ten khach 5tr" → array( 'nap', 'ten khach 5tr' ). Không phải lệnh → null. */
function sitetop_tele_tach_lenh( $text ) {
	if ( ! preg_match( '~^/([a-z_]{1,32})(?:@[A-Za-z0-9_]+)?(?:\s+(.*))?$~su', trim( (string) $text ), $m ) ) return null;
	return array( $m[1], trim( preg_replace( '/\s+/u', ' ', $m[2] ?? '' ) ) );
}

/** Tìm khách theo ĐÚNG tên đăng nhập, email, hoặc #ID. Phải là tài khoản Khách hàng. WP_User | null. */
function sitetop_tele_tim_khach( $ten ) {
	$ten = trim( (string) $ten );
	if ( $ten === '' ) return null;
	if ( preg_match( '/^#(\d{1,12})$/', $ten, $m ) ) $u = get_user_by( 'id', (int) $m[1] );
	else {
		$u = get_user_by( 'login', $ten );
		if ( ! $u && is_email( $ten ) ) $u = get_user_by( 'email', $ten );
	}
	return ( $u && in_array( 'customer', (array) $u->roles, true ) ) ? $u : null;
}

function sitetop_tele_bao_khong_thay( $ten ) {
	$html = '❌ Không có khách hàng <b>' . sitetop_tele_esc( $ten ) . '</b>. Chưa làm gì cả.';
	$g = trim( $ten ) === '' ? array() : get_users( array( 'role' => 'customer', 'search' => '*' . $ten . '*', 'search_columns' => array( 'user_login', 'display_name' ), 'number' => 5 ) );
	if ( $g ) $html .= "\nGần giống: " . implode( ', ', array_map( function ( $u ) { return '<code>' . sitetop_tele_esc( $u->user_login ) . '</code>'; }, $g ) );
	return $html;
}

/* ============================ CHỐNG LẶP ============================ */

/** Chạy $viec trong khoá MySQL riêng của site. Không lấy được khoá → trả null (chưa làm gì). */
function sitetop_tele_khoa( $viec ) {
	global $wpdb;
	$ten = 'st_tele_' . substr( md5( DB_NAME . $wpdb->prefix ), 0, 16 );
	if ( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 8)', $ten ) ) !== '1' ) return null;
	try { return $viec(); }
	finally { $wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $ten ) ); }
}

/** true = lần đầu thấy khoá này (đã ghi sổ). PHẢI gọi trong sitetop_tele_khoa(). Đọc thẳng CSDL, không qua cache. */
function sitetop_tele_lan_dau( $khoa ) {
	global $wpdb;
	$ten = 'sitetop_tele_da_xu_ly';
	$ds  = json_decode( (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", $ten ) ), true );
	if ( ! is_array( $ds ) ) $ds = array();
	if ( in_array( $khoa, $ds, true ) ) return false;
	$ds[] = $khoa;
	$kq = $wpdb->query( $wpdb->prepare(
		"INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no') ON DUPLICATE KEY UPDATE option_value=VALUES(option_value)",
		$ten, wp_json_encode( array_slice( $ds, -300 ) ) ) );
	return $kq !== false; // không ghi được sổ thì coi như chưa được phép làm
}

/** Sổ ai làm gì qua Telegram (200 dòng cuối) — customer_deposits không có chỗ ghi ID Telegram mà khách không thấy. */
function sitetop_tele_ghi_so( $nguoi, $viec, $ref ) {
	$so = get_option( 'sitetop_tele_nhat_ky', array() );
	if ( ! is_array( $so ) ) $so = array();
	$so[] = array( 'luc' => sitetop_current_time(), 'tele_id' => (string) $nguoi['id'], 'ten' => $nguoi['ten'], 'viec' => $viec, 'ref' => (int) $ref );
	update_option( 'sitetop_tele_nhat_ky', array_slice( $so, -200 ), false );
}

/* ============================ NẠP TIỀN ============================ */

/** Cộng tiền — cùng bút toán với "Admin nạp tiền" ở tab-deposits.php (không thưởng). Trả ID đơn hoặc WP_Error. */
function sitetop_tele_cong_tien( $u, $tien ) {
	global $wpdb;
	$p = $wpdb->prefix . 'sitetop_';
	$tien = (int) $tien;
	if ( $tien < SITETOP_TELE_NAP_MIN || $tien > SITETOP_TELE_NAP_MAX ) return new WP_Error( 'tien', 'Số tiền ngoài khoảng cho phép' );
	$now = sitetop_current_time();
	$wpdb->query( 'START TRANSACTION' );
	$ok = $wpdb->insert( $p . 'customer_deposits', array(
		'customer_id' => $u->ID, 'customer_username' => $u->user_login, 'amount' => $tien,
		'bonus_percent' => 0, 'bonus_amount' => 0, 'payment_method' => 'admin', 'note' => 'Admin nạp tiền',
		'status' => 'approved', 'visible' => 1, 'approved_by' => 0, 'approved_at' => $now, 'created_at' => $now,
	) );
	$id = (int) $wpdb->insert_id;
	if ( $ok ) {
		$co = $wpdb->get_var( $wpdb->prepare( "SELECT user_id FROM {$p}customer_balance WHERE user_id=%d FOR UPDATE", $u->ID ) );
		$ok = $co
			? $wpdb->query( $wpdb->prepare( "UPDATE {$p}customer_balance SET balance = balance + %d, total_deposited = total_deposited + %d, updated_at=%s WHERE user_id=%d", $tien, $tien, $now, $u->ID ) )
			: $wpdb->insert( $p . 'customer_balance', array( 'user_id' => $u->ID, 'balance' => $tien, 'total_deposited' => $tien, 'total_spent' => 0, 'updated_at' => $now ) );
	}
	if ( ! $ok || ! $id ) { $wpdb->query( 'ROLLBACK' ); return new WP_Error( 'db', 'Lỗi cơ sở dữ liệu' ); }
	if ( $wpdb->query( 'COMMIT' ) === false ) return new WP_Error( 'db', 'Lỗi cơ sở dữ liệu' );
	delete_transient( 'sitetop_eligible_campaigns' );
	return $id;
}

/** Hoàn tác một lần nạp do chính bot tạo. true hoặc WP_Error. */
function sitetop_tele_hoan_tac( $id ) {
	global $wpdb;
	$p = $wpdb->prefix . 'sitetop_';
	$cua_bot = false;
	foreach ( (array) get_option( 'sitetop_tele_nhat_ky', array() ) as $d ) if ( ( $d['viec'] ?? '' ) === 'nap' && (int) $d['ref'] === (int) $id ) $cua_bot = true;
	if ( ! $cua_bot ) return new WP_Error( 'la', 'Không phải lần nạp từ Telegram' );
	$wpdb->query( 'START TRANSACTION' );
	$d = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$p}customer_deposits WHERE id=%d FOR UPDATE", $id ) );
	$loi = '';
	if ( ! $d || $d->status !== 'approved' || (float) $d->amount <= 0 ) $loi = 'Lần nạp này đã được hoàn tác hoặc không còn';
	elseif ( strtotime( sitetop_current_time() ) - strtotime( $d->created_at ) > SITETOP_TELE_HAN_HOAN ) $loi = 'Quá 30 phút, hãy trừ tiền ở trang quản trị';
	else {
		$du = sitetop_get_customer_balance_amount( $d->customer_id );
		if ( $du === false || $du < (float) $d->amount ) $loi = 'Khách đã dùng một phần số tiền này, hãy xử lý ở trang quản trị';
	}
	if ( $loi ) { $wpdb->query( 'ROLLBACK' ); return new WP_Error( 'khong', $loi ); }
	$a = $wpdb->update( $p . 'customer_deposits', array( 'status' => 'rejected', 'visible' => 0, 'note' => 'Admin huỷ lần nạp nhầm' ), array( 'id' => $id, 'status' => 'approved' ) );
	$b = $wpdb->query( $wpdb->prepare( "UPDATE {$p}customer_balance SET balance = balance - %d, total_deposited = total_deposited - %d WHERE user_id=%d", $d->amount, $d->amount, $d->customer_id ) );
	if ( ! $a || $b === false ) { $wpdb->query( 'ROLLBACK' ); return new WP_Error( 'db', 'Lỗi cơ sở dữ liệu' ); }
	$wpdb->query( 'COMMIT' );
	delete_transient( 'sitetop_eligible_campaigns' );
	return true;
}

function sitetop_tele_so_du( $uid ) {
	$b = sitetop_get_customer_balance_amount( $uid );
	return $b === false ? 'không đọc được' : sitetop_format_money( $b );
}

/** Cộng tiền rồi báo vào nhóm. Gọi TRONG khoá. */
function sitetop_tele_nap_va_bao( $chat, $nguoi, $u, $tien, $tra_loi ) {
	$truoc = sitetop_tele_so_du( $u->ID );
	$id = sitetop_tele_cong_tien( $u, $tien );
	if ( is_wp_error( $id ) ) { sitetop_tele_noi( $chat, '❌ ' . sitetop_tele_esc( $id->get_error_message() ) . '. <b>Chưa cộng tiền.</b>', null, $tra_loi ); return; }
	sitetop_tele_ghi_so( $nguoi, 'nap', $id );
	sitetop_tele_noi( $chat,
		'✅ <b>Đã nạp ' . sitetop_format_money( $tien ) . '</b> cho <b>' . sitetop_tele_esc( $u->user_login ) . "</b>\n"
		. 'Số dư: ' . $truoc . ' → <b>' . sitetop_tele_so_du( $u->ID ) . "</b>\n"
		. 'Đơn #' . $id . ' · ' . sitetop_tele_esc( $nguoi['ten'] ) . ' · ' . sitetop_tele_site(),
		array( array( array( 'text' => '↩️ Hoàn tác (30 phút)', 'callback_data' => 'hoan:' . $id ) ) ), $tra_loi );
}

function sitetop_tele_site() { return sitetop_tele_esc( preg_replace( '/^www\./i', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ); }

/* ============================ CAMP + ĐƠN NẠP CHỜ DUYỆT ============================ */

/** Dấu nội dung camp: khách sửa sau khi tin đã gửi thì nút cũ hết hiệu lực (không duyệt nhầm nội dung mới). */
function sitetop_tele_dau_camp( $c ) {
	$g = array();
	foreach ( array( 'title', 'keyword', 'target_url', 'destination_urls', 'campaign_type', 'traffic_type', 'onsite_time', 'quantity', 'daily_traffic', 'fixed_code', 'screenshot_desktop_url', 'screenshot_mobile_url', 'nocode_screenshot_url', 'step2_image_url' ) as $k ) $g[] = (string) ( $c->$k ?? '' );
	return substr( md5( implode( '|', $g ) ), 0, 10 );
}

/** Nút gắn vào thông báo camp. Chưa bật ra lệnh / camp không chờ duyệt → null (thông báo như cũ). */
function sitetop_tele_nut_camp( $c ) {
	if ( ! sitetop_tele_lenh_bat() || ! $c || $c->status !== 'pending' ) return null;
	$d = (int) $c->id . ':' . sitetop_tele_dau_camp( $c );
	return array( array( array( 'text' => '✅ Duyệt', 'callback_data' => 'cduyet:' . $d ), array( 'text' => '❌ Từ chối', 'callback_data' => 'ctu:' . $d ) ) );
}

function sitetop_tele_nut_don( $d ) {
	if ( ! sitetop_tele_lenh_bat() || ! $d || $d->status !== 'pending' ) return null;
	return array( array( array( 'text' => '✅ Duyệt, cộng tiền', 'callback_data' => 'dduyet:' . (int) $d->id ), array( 'text' => '❌ Từ chối', 'callback_data' => 'dtu:' . (int) $d->id ) ) );
}

function sitetop_tele_the_camp( $c, $tieu_de = '📢 Chiến dịch chờ duyệt' ) {
	$u = get_userdata( (int) $c->customer_id );
	$loai = array( 'keyword_search' => 'Keyword Search', 'traffic_direct' => 'Direct Traffic', 'traffic_social' => 'Social Traffic' );
	$buoc = array( '1step' => '1 bước', '2step' => '2 bước', 'nocode' => 'Mã cố định' );
	$dong = array(
		'Mã camp' => '#' . (int) $c->id, 'Khách hàng' => $u ? $u->user_login : '', 'Chiến dịch' => $c->title, 'Từ khóa' => $c->keyword ?? '',
		'URL đích' => $c->target_url, 'Loại' => ( $loai[ $c->campaign_type ] ?? $c->campaign_type ) . ' / ' . ( $buoc[ $c->traffic_type ] ?? $c->traffic_type ) . ' / ' . (int) $c->onsite_time . 's',
		'Traffic/ngày' => number_format( (int) $c->daily_traffic ), 'Giá/view' => sitetop_format_money( $c->price_per_view ), 'Số dư khách' => sitetop_tele_so_du( $c->customer_id ),
	);
	$h = '<b>' . $tieu_de . '</b>';
	foreach ( $dong as $k => $v ) if ( (string) $v !== '' ) $h .= "\n<b>" . $k . ':</b> ' . sitetop_tele_esc( mb_substr( (string) $v, 0, 300 ) );
	return $h . "\n<i>" . sitetop_tele_site() . '</i>';
}

/** Khách sửa camp làm camp về Chờ duyệt → báo nhóm. Không chặn request của khách. */
function sitetop_tele_bao_camp_sua( $id ) {
	if ( ! sitetop_tele_lenh_bat() || ! sitetop_get_option( 'email_campaign_new', 1 ) ) return;
	$c = sitetop_get_campaign( $id );
	if ( ! $c || $c->status !== 'pending' ) return;
	sitetop_telegram_send( sitetop_get_option( 'report_telegram_bot_token', '' ), sitetop_get_option( 'report_telegram_chat_id', '' ),
		sitetop_tele_the_camp( $c, '✏️ Khách sửa chiến dịch, chờ duyệt lại' ), false,
		array( 'reply_markup' => wp_json_encode( array( 'inline_keyboard' => sitetop_tele_nut_camp( $c ) ) ) ) );
}

/** Duyệt / từ chối camp đang chờ. Trả chuỗi kết quả (✅/❌ ở đầu) hoặc WP_Error. */
function sitetop_tele_xu_ly_camp( $id, $duyet, $nguoi, $ly_do = '' ) {
	$c = sitetop_get_campaign( $id );
	if ( ! $c ) return new WP_Error( 'khong', 'Không có camp #' . (int) $id );
	if ( $c->status !== 'pending' ) return new WP_Error( 'roi', 'Camp #' . (int) $id . ' không ở trạng thái chờ duyệt (đang: ' . $c->status . ')' );
	if ( $duyet ) {
		$kq = sitetop_approve_campaign( (int) $id, 0 );
		if ( is_wp_error( $kq ) ) return $kq;
	} else {
		sitetop_reject_campaign( (int) $id, $ly_do !== '' ? $ly_do : 'Chiến dịch chưa được duyệt, vui lòng liên hệ Admin' );
		delete_transient( 'sitetop_eligible_campaigns' );
	}
	sitetop_tele_ghi_so( $nguoi, $duyet ? 'duyet_camp' : 'tu_choi_camp', $id );
	return ( $duyet ? '✅ Đã duyệt camp #' : '❌ Đã từ chối camp #' ) . (int) $id;
}

function sitetop_tele_xu_ly_don( $id, $duyet, $nguoi ) {
	global $wpdb;
	$p = $wpdb->prefix . 'sitetop_';
	if ( $duyet ) {
		$kq = sitetop_approve_deposit( (int) $id );
		if ( is_wp_error( $kq ) ) return new WP_Error( 'roi', 'Đơn #' . (int) $id . ' đã được xử lý trước đó' );
	} else {
		if ( ! $wpdb->update( $p . 'customer_deposits', array( 'status' => 'rejected' ), array( 'id' => (int) $id, 'status' => 'pending' ) ) )
			return new WP_Error( 'roi', 'Đơn #' . (int) $id . ' đã được xử lý trước đó' );
		if ( function_exists( 'sitetop_send_deposit_rejected_email' ) ) sitetop_send_deposit_rejected_email( (int) $id );
	}
	sitetop_tele_ghi_so( $nguoi, $duyet ? 'duyet_don' : 'tu_choi_don', $id );
	return ( $duyet ? '✅ Đã duyệt, cộng tiền đơn #' : '❌ Đã từ chối đơn #' ) . (int) $id;
}

/* ============================ CỔNG NHẬN TIN ============================ */

add_action( 'rest_api_init', function () {
	register_rest_route( 'sitetop/v1', '/tele', array( 'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => 'sitetop_tele_cong' ) );
} );

function sitetop_tele_cong( $req ) {
	$bi_mat = (string) sitetop_get_option( 'tele_lenh_bi_mat', '' );
	if ( $bi_mat === '' || (string) sitetop_get_option( 'tele_lenh_bat', '0' ) !== '1'
		|| ! hash_equals( $bi_mat, (string) $req->get_header( 'x_telegram_bot_api_secret_token' ) ) ) {
		return new WP_REST_Response( array( 'ok' => false ), 403 );
	}
	$tin = $req->get_json_params();
	if ( is_array( $tin ) ) sitetop_tele_nhan( $tin );
	return new WP_REST_Response( array( 'ok' => true ), 200 ); // luôn 200: Telegram khỏi gửi lại việc đã nhận
}

function sitetop_tele_nhan( $tin ) {
	$cb  = $tin['callback_query'] ?? null;
	$msg = $cb ? ( $cb['message'] ?? array() ) : ( $tin['message'] ?? array() );
	$tu  = $cb ? ( $cb['from'] ?? array() ) : ( $msg['from'] ?? array() );
	$chat = (string) ( $msg['chat']['id'] ?? '' );
	if ( $chat === '' || empty( $tu['id'] ) || ! empty( $tu['is_bot'] ) && ! $cb && (string) $tu['id'] !== '1087968824' ) return;
	$nguoi = array( 'id' => (string) $tu['id'], 'ten' => trim( ( $tu['first_name'] ?? '' ) . ' ' . ( $tu['last_name'] ?? '' ) ) ?: ( $tu['username'] ?? $tu['id'] ) );
	$mid = (int) ( $msg['message_id'] ?? 0 );

	$lenh = $cb ? null : sitetop_tele_tach_lenh( $msg['text'] ?? '' );
	if ( ! $cb && ! $lenh ) return;
	if ( $lenh && $lenh[0] === 'id' ) {
		$an = $nguoi['id'] === '1087968824';
		sitetop_tele_noi( $chat, $an ? 'Bạn đang bật <b>ẩn danh</b> trong nhóm nên bot không biết bạn là ai. Tắt "Remain Anonymous" trong quyền quản trị của bạn rồi gõ lại /id.'
			: 'ID Telegram của bạn: <code>' . $nguoi['id'] . "</code>\nDán số này vào Cài đặt → Thông báo Telegram → <b>ID được ra lệnh</b>.", null, $mid );
		return;
	}

	$dung_nhom = $chat === trim( (string) sitetop_get_option( 'report_telegram_chat_id', '' ) );
	$duoc = $dung_nhom && in_array( $nguoi['id'], sitetop_tele_ds_id(), true );
	if ( ! $duoc ) {
		if ( $cb ) sitetop_tele_api( 'answerCallbackQuery', array( 'callback_query_id' => $cb['id'] ?? '', 'text' => 'Bạn không có quyền duyệt.', 'show_alert' => 'true' ) );
		elseif ( $dung_nhom && in_array( $lenh[0], array( 'nap', 'sodu', 'choduyet', 'duyet', 'tuchoi' ), true ) ) sitetop_tele_noi( $chat, '⛔ Bạn không có quyền ra lệnh.', null, $mid );
		return;
	}
	if ( $cb ) { sitetop_tele_nhan_nut( $cb, $msg, $chat, $mid, $nguoi ); return; }

	// Tin chuyển tiếp / gửi qua bot khác: không phải người được phép tự gõ.
	if ( ! empty( $msg['forward_origin'] ) || ! empty( $msg['forward_date'] ) || ! empty( $msg['via_bot'] ) ) return;
	if ( time() - (int) ( $msg['date'] ?? 0 ) > SITETOP_TELE_HAN_TIN ) {
		sitetop_tele_noi( $chat, '⏰ Lệnh đến trễ quá 5 phút nên bot <b>không làm</b>. Kiểm tra lại rồi gõ lại nếu cần.', null, $mid );
		return;
	}
	$kq = sitetop_tele_khoa( function () use ( $lenh, $chat, $mid, $nguoi ) {
		if ( sitetop_tele_lan_dau( 'm' . $chat . ':' . $mid ) ) sitetop_tele_chay_lenh( $lenh[0], $lenh[1], $chat, $mid, $nguoi );
		return true;
	} );
	if ( $kq === null ) sitetop_tele_noi( $chat, '⚠️ Hệ thống đang bận, lệnh <b>chưa được thực hiện</b>. Vui lòng gõ lại.', null, $mid );
}

function sitetop_tele_chay_lenh( $lenh, $ts, $chat, $mid, $nguoi ) {
	global $wpdb;
	$p = $wpdb->prefix . 'sitetop_';
	if ( $lenh === 'nap' ) {
		$cat  = strrpos( $ts, ' ' );
		$ten  = $cat === false ? '' : trim( substr( $ts, 0, $cat ) );
		$tien = $cat === false ? 0 : sitetop_tele_doc_tien( substr( $ts, $cat + 1 ) );
		if ( $ten === '' || $tien <= 0 ) { sitetop_tele_noi( $chat, "❌ Không đọc được lệnh. <b>Chưa cộng tiền.</b>\nMẫu: <code>/nap tenkhach 5200000</code>\nSố tiền viết được: 5200000 · 5.200.000 · 5tr2 · 5.2tr · 500k", null, $mid ); return; }
		if ( $tien < SITETOP_TELE_NAP_MIN || $tien > SITETOP_TELE_NAP_MAX ) { sitetop_tele_noi( $chat, '❌ Số tiền đọc được là <b>' . sitetop_format_money( $tien ) . '</b>, mỗi lần chỉ nhận từ ' . sitetop_format_money( SITETOP_TELE_NAP_MIN ) . ' đến ' . sitetop_format_money( SITETOP_TELE_NAP_MAX ) . '. <b>Chưa cộng tiền.</b>', null, $mid ); return; }
		$u = sitetop_tele_tim_khach( $ten );
		if ( ! $u ) { sitetop_tele_noi( $chat, sitetop_tele_bao_khong_thay( $ten ), null, $mid ); return; }
		$moc = wp_date( 'Y-m-d H:i:s', strtotime( sitetop_current_time() . ' UTC' ) - 600, new DateTimeZone( 'UTC' ) );
		$trung = $wpdb->get_row( $wpdb->prepare( "SELECT id, created_at FROM {$p}customer_deposits WHERE customer_id=%d AND amount=%d AND status='approved' AND created_at>=%s ORDER BY id DESC LIMIT 1", $u->ID, $tien, $moc ) );
		if ( $trung ) {
			sitetop_tele_noi( $chat, '⚠️ <b>' . sitetop_tele_esc( $u->user_login ) . '</b> vừa được nạp đúng <b>' . sitetop_format_money( $tien ) . '</b> lúc ' . substr( $trung->created_at, 11, 5 ) . ' (đơn #' . (int) $trung->id . "). <b>Chưa cộng thêm.</b>\nNếu đây là lần nạp khác, bấm nút dưới trong 5 phút.",
				array( array( array( 'text' => 'Vẫn nạp thêm ' . sitetop_format_money( $tien ), 'callback_data' => 'nap2:' . $u->ID . ':' . $tien ) ) ), $mid );
			return;
		}
		sitetop_tele_nap_va_bao( $chat, $nguoi, $u, $tien, $mid );
	} elseif ( $lenh === 'sodu' ) {
		$u = sitetop_tele_tim_khach( $ts );
		if ( ! $u ) { sitetop_tele_noi( $chat, $ts === '' ? 'Mẫu: <code>/sodu tenkhach</code>' : sitetop_tele_bao_khong_thay( $ts ), null, $mid ); return; }
		$n = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(status='active') a, SUM(status='paused') p, SUM(status='pending') c FROM {$p}keyword_campaigns WHERE customer_id=%d", $u->ID ) );
		sitetop_tele_noi( $chat, '👤 <b>' . sitetop_tele_esc( $u->user_login ) . "</b>\nSố dư: <b>" . sitetop_tele_so_du( $u->ID ) . "</b>\nCamp: " . (int) $n->a . ' đang chạy · ' . (int) $n->p . ' tạm dừng · ' . (int) $n->c . ' chờ duyệt', null, $mid );
	} elseif ( $lenh === 'choduyet' ) {
		$camp = $wpdb->get_results( "SELECT * FROM {$p}keyword_campaigns WHERE status='pending' ORDER BY id DESC LIMIT 10" );
		$don  = $wpdb->get_results( "SELECT * FROM {$p}customer_deposits WHERE status='pending' ORDER BY id DESC LIMIT 5" );
		if ( ! $camp && ! $don ) { sitetop_tele_noi( $chat, '👍 Không có gì đang chờ duyệt.', null, $mid ); return; }
		foreach ( $camp as $c ) sitetop_tele_noi( $chat, sitetop_tele_the_camp( $c ), sitetop_tele_nut_camp( $c ) );
		foreach ( $don as $d ) sitetop_tele_noi( $chat, '<b>💰 Đơn nạp chờ duyệt #' . (int) $d->id . "</b>\n<b>Khách hàng:</b> " . sitetop_tele_esc( $d->customer_username ) . "\n<b>Số tiền:</b> " . sitetop_format_money( $d->amount ) . "\n<b>Phương thức:</b> " . sitetop_tele_esc( strtoupper( $d->payment_method ) ) . "\n<b>Thời gian:</b> " . $d->created_at, sitetop_tele_nut_don( $d ) );
	} elseif ( $lenh === 'duyet' || $lenh === 'tuchoi' ) {
		if ( ! preg_match( '/^#?(\d{1,12})(?:\s+(.*))?$/su', $ts, $m ) ) { sitetop_tele_noi( $chat, 'Mẫu: <code>/duyet 1234</code> hoặc <code>/tuchoi 1234 lý do</code>', null, $mid ); return; }
		$kq = sitetop_tele_xu_ly_camp( (int) $m[1], $lenh === 'duyet', $nguoi, sanitize_text_field( mb_substr( $m[2] ?? '', 0, 300 ) ) );
		sitetop_tele_noi( $chat, is_wp_error( $kq ) ? '⚠️ ' . sitetop_tele_esc( $kq->get_error_message() ) : $kq, null, $mid );
	} elseif ( in_array( $lenh, array( 'help', 'start', 'lenh' ), true ) ) {
		sitetop_tele_noi( $chat, '<b>Lệnh của ' . sitetop_tele_site() . "</b>\n<code>/nap tenkhach 5200000</code> — nạp tiền ngay cho khách\n<code>/sodu tenkhach</code> — xem số dư\n<code>/choduyet</code> — camp và đơn nạp đang chờ\n<code>/duyet 1234</code> — duyệt camp\n<code>/tuchoi 1234 lý do</code> — từ chối camp\n<code>/id</code> — xem ID Telegram của bạn", null, $mid );
	}
}

function sitetop_tele_nhan_nut( $cb, $msg, $chat, $mid, $nguoi ) {
	$v = explode( ':', (string) ( $cb['data'] ?? '' ) );
	$viec = $v[0];
	$id = (int) ( $v[1] ?? 0 );
	$dap = ''; $xong = ''; $gui_lai = null;
	$kq = sitetop_tele_khoa( function () use ( $viec, $id, $v, $msg, $chat, $mid, $nguoi, &$dap, &$xong, &$gui_lai ) {
		if ( $viec === 'hoan' ) {
			$r = sitetop_tele_hoan_tac( $id );
			if ( $r === true ) sitetop_tele_ghi_so( $nguoi, 'hoan_tac', $id );
			$r = $r === true ? '↩️ ĐÃ HOÀN TÁC, tiền đã rút lại' : $r;
		} elseif ( $viec === 'nap2' ) {
			$tien = (int) ( $v[2] ?? 0 );
			if ( time() - (int) ( $msg['date'] ?? 0 ) > SITETOP_TELE_HAN_TIN ) $r = new WP_Error( 'cu', 'Nút đã hết hạn 5 phút, hãy gõ lại lệnh' );
			elseif ( ! ( $u = sitetop_tele_tim_khach( '#' . $id ) ) ) $r = new WP_Error( 'la', 'Không còn khách hàng này' );
			elseif ( ! sitetop_tele_lan_dau( 'n' . $chat . ':' . $mid ) ) $r = new WP_Error( 'roi', 'Nút này đã bấm rồi' );
			else { sitetop_tele_nap_va_bao( $chat, $nguoi, $u, $tien, 0 ); $r = '➡️ Đã xử lý, xem tin bên dưới'; }
		} elseif ( $viec === 'cduyet' || $viec === 'ctu' ) {
			$c = sitetop_get_campaign( $id );
			if ( $c && $c->status === 'pending' && ! hash_equals( sitetop_tele_dau_camp( $c ), (string) ( $v[2] ?? '' ) ) ) {
				$gui_lai = $c;
				$r = new WP_Error( 'doi', 'Khách vừa sửa camp này, hãy xem bản mới bên dưới' );
			} else $r = sitetop_tele_xu_ly_camp( $id, $viec === 'cduyet', $nguoi );
		} elseif ( $viec === 'dduyet' || $viec === 'dtu' ) {
			$r = sitetop_tele_xu_ly_don( $id, $viec === 'dduyet', $nguoi );
		} else $r = new WP_Error( 'la', 'Nút không hợp lệ' );
		if ( is_wp_error( $r ) ) {
			$dap = $r->get_error_message();
			// Việc không còn làm được nữa thì gỡ nút; lỗi sửa được (thiếu số dư…) thì giữ nút để bấm lại.
			if ( in_array( $r->get_error_code(), array( 'roi', 'doi', 'cu', 'khong' ), true ) ) $xong = '⚠️ ' . $dap;
		} else { $dap = $r; $xong = $r . ' — ' . $nguoi['ten'] . ', ' . substr( sitetop_current_time(), 11, 5 ); }
		return true;
	} );
	if ( $kq === null ) $dap = 'Hệ thống đang bận, CHƯA làm gì. Bấm lại sau vài giây.';
	sitetop_tele_api( 'answerCallbackQuery', array( 'callback_query_id' => $cb['id'] ?? '', 'text' => mb_substr( $dap, 0, 190 ), 'show_alert' => ( $xong === '' || mb_substr( $xong, 0, 1 ) === '⚠' ) ? 'true' : 'false' ) );
	if ( $xong !== '' ) {
		$d = array( 'chat_id' => $chat, 'message_id' => $mid, 'text' => ( $msg['text'] ?? '' ) . "\n\n" . $xong, 'disable_web_page_preview' => 'true' );
		if ( ! empty( $msg['entities'] ) ) $d['entities'] = $msg['entities']; // giữ chữ đậm của tin gốc
		sitetop_tele_api( 'editMessageText', $d );
	}
	if ( $gui_lai ) sitetop_tele_noi( $chat, sitetop_tele_the_camp( $gui_lai, '✏️ Bản mới khách vừa sửa, chờ duyệt' ), sitetop_tele_nut_camp( $gui_lai ) );
}

/* ============================ BẬT / TẮT TỪ TRANG CÀI ĐẶT ============================ */

add_action( 'wp_ajax_sitetop_tele_cong_tac', function () {
	check_ajax_referer( 'sitetop_admin_nonce', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Không có quyền' );
	$lam = sanitize_key( $_POST['lam'] ?? '' );
	if ( $lam === 'bat' ) {
		if ( ! sitetop_report_telegram_configured() ) wp_send_json_error( 'Chưa lưu Bot Token và Chat ID' );
		$bm = wp_generate_password( 48, false, false );
		sitetop_update_option( 'tele_lenh_bi_mat', $bm );
		$r = sitetop_tele_api( 'setWebhook', array(
			'url' => set_url_scheme( rest_url( 'sitetop/v1/tele' ), 'https' ), 'secret_token' => $bm,
			'allowed_updates' => array( 'message', 'callback_query' ), 'drop_pending_updates' => 'true', 'max_connections' => 5,
		) );
		if ( empty( $r['ok'] ) ) { sitetop_update_option( 'tele_lenh_bat', '0' ); wp_send_json_error( 'Telegram từ chối: ' . ( $r['description'] ?? '' ) ); }
		sitetop_update_option( 'tele_lenh_bat', '1' );
		sitetop_tele_api( 'setMyCommands', array( 'commands' => array(
			array( 'command' => 'nap', 'description' => 'Nạp tiền: /nap tenkhach 5200000' ), array( 'command' => 'sodu', 'description' => 'Xem số dư: /sodu tenkhach' ),
			array( 'command' => 'choduyet', 'description' => 'Camp và đơn nạp đang chờ duyệt' ), array( 'command' => 'lenh', 'description' => 'Xem các lệnh' ), array( 'command' => 'id', 'description' => 'Xem ID Telegram của bạn' ),
		) ) );
		wp_send_json_success( sitetop_tele_ds_id() ? 'Đã bật. Gõ /lenh trong nhóm để thử.' : 'Đã bật cổng. Gõ /id trong nhóm, dán số đó vào ô ID được ra lệnh rồi Lưu.' );
	}
	if ( $lam === 'tat' ) {
		sitetop_update_option( 'tele_lenh_bat', '0' );
		sitetop_tele_api( 'deleteWebhook' );
		wp_send_json_success( 'Đã tắt. Bot không nhận lệnh nữa, thông báo vẫn gửi như cũ.' );
	}
	$r = sitetop_tele_api( 'getWebhookInfo' );
	$x = $r['result'] ?? array();
	$loi = ( ! empty( $x['last_error_date'] ) && time() - (int) $x['last_error_date'] < 3600 ) ? ' Lỗi gần nhất: ' . $x['last_error_message'] : '';
	wp_send_json_success( ( sitetop_tele_lenh_bat() && ! empty( $x['url'] ) ? 'Đang nhận lệnh.' : 'Chưa nhận lệnh.' ) . ' Người được phép: ' . count( sitetop_tele_ds_id() ) . '. Tin đang chờ: ' . (int) ( $x['pending_update_count'] ?? 0 ) . '.' . $loi );
} );
