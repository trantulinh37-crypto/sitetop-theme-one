<?php
/* 13/12/2026 — ra lệnh qua Telegram: đường CỘNG TIỀN, các chốt dưới đây không được mất. */
$__tl_g = dirname( __DIR__, 2 );
$__tl_m = (string) file_get_contents( $__tl_g . '/includes/tele-ra-lenh.php' );
assert_true( strpos( (string) file_get_contents( $__tl_g . '/functions.php' ), "'tele-ra-lenh'," ) !== false, 'functions.php nap module tele-ra-lenh' );

/* Chạy thật hàm đọc tiền, tách lệnh, đọc danh sách ID. */
$__tl_code = '<?php error_reporting(0); function sitetop_get_option($k,$d=""){ return $d; }';
foreach ( array( 'sitetop_tele_doc_tien', 'sitetop_tele_tach_lenh', 'sitetop_tele_ds_id' ) as $__tl_h ) {
	$__tl_i = strpos( $__tl_m, 'function ' . $__tl_h . '(' );
	assert_true( $__tl_i !== false, 'Co ham ' . $__tl_h );
	$__tl_code .= substr( $__tl_m, (int) $__tl_i, strpos( $__tl_m, "\n}\n", (int) $__tl_i ) + 3 - (int) $__tl_i );
}
$__tl_code .= 'echo json_encode(array(array_map("sitetop_tele_doc_tien",array("5200000","5.200.000","17,559,000","5tr2","5.2tr","5,25tr","500k","5.200","1.300k","5.200tr","-500000","abc","5e6")), sitetop_tele_tach_lenh("/nap@bot  ten khach  5tr"), sitetop_tele_tach_lenh("nap a 5tr"), sitetop_tele_ds_id("111222333, 1087968824 -100777888 444555666")));';
$__tl_t = tempnam( sys_get_temp_dir(), 'tl' ); file_put_contents( $__tl_t, $__tl_code );
$__tl_r = json_decode( (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $__tl_t ) ), true ); @unlink( $__tl_t );
assert_true( ( $__tl_r[0] ?? null ) === array( 5200000, 5200000, 17559000, 5200000, 5200000, 5250000, 500000, 0, 0, 0, 0, 0, 0 ), 'Doc so tien dung, mo ho thi tra 0' );
assert_true( ( $__tl_r[1] ?? null ) === array( 'nap', 'ten khach 5tr' ) && $__tl_r[2] === null, 'Tach lenh dung, khong co / thi bo qua' );
assert_true( ( $__tl_r[3] ?? null ) === array( '111222333', '444555666' ), 'Danh sach ID: bo admin an danh (1087968824) va ID nhom' );

/* Thứ tự chốt: đúng người → tin chuyển tiếp → tin cũ → chống lặp → chạy lệnh. */
assert_true( strpos( $__tl_m, "! hash_equals( \$bi_mat, (string) \$req->get_header( 'x_telegram_bot_api_secret_token' ) )" ) !== false && strpos( $__tl_m, "if ( \$bi_mat === ''" ) !== false, 'Cong kiem ma bi mat, rong la chan' );
assert_true( strpos( $__tl_m, '$duoc = $dung_nhom && in_array( $nguoi[\'id\'], sitetop_tele_ds_id(), true );' ) !== false, 'Phai dung nhom VA dung nguoi' );
$__tl_vt = array_map( function ( $x ) use ( $__tl_m ) { return strpos( $__tl_m, $x ); }, array( 'if ( ! $duoc ) {', "! empty( \$msg['forward_origin'] )", "> SITETOP_TELE_HAN_TIN ) {", "sitetop_tele_lan_dau( 'm' . \$chat . ':' . \$mid )" ) );
$__tl_s = $__tl_vt; sort( $__tl_s );
assert_true( ! in_array( false, $__tl_vt, true ) && $__tl_vt === $__tl_s, 'Cac chot dung thu tu truoc khi chay lenh' );
assert_true( strpos( $__tl_m, 'SELECT GET_LOCK(%s, 8)' ) !== false && strpos( $__tl_m, "'START TRANSACTION'" ) !== false, 'Cong tien trong khoa + giao dich' );
assert_true( strpos( $__tl_m, 'hash_equals( sitetop_tele_dau_camp( $c )' ) !== false, 'Khach sua camp thi nut Duyet cu het hieu luc' );

/* Thông báo camp gửi SAU khi tự duyệt, nếu không tin vẫn ghi "cần duyệt" kèm nút. */
$__tl_a = (string) file_get_contents( $__tl_g . '/includes/customer-campaign-ajax.php' );
assert_true( strpos( $__tl_a, 'sitetop_send_new_campaign_email( $new_campaign_id )' ) > strpos( $__tl_a, 'sitetop_tu_duyet_sau_tao( $new_campaign_id' ), 'Bao camp moi sau khi tu duyet' );
assert_true( substr_count( $__tl_a, 'sitetop_tele_bao_camp_sua( $campaign_id )' ) === 2, 'Khach sua camp ve Cho duyet thi bao nhom' );
