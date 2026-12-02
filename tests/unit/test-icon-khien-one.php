<?php
/* 02/12/2026 — .one: nút lấy code đổi sang KHIÊN KHOÁ (chỉ đổi mẫu icon, chức năng/CSS giữ nguyên). */
$__kh_goc = dirname( __DIR__, 2 );
foreach ( array( '', '-52', '-104', '-156', '-208' ) as $__kh_s ) {
    assert_true( is_readable( $__kh_goc . '/assets/img/widget-code-icon-khien-dam' . $__kh_s . '.png' ), 'Co anh widget-code-icon-khien-dam' . $__kh_s . '.png' );
}
foreach ( array( '-104', '-156' ) as $__kh_s ) {
    $__kh_f = $__kh_goc . '/assets/img/widget-code-icon-khien-dam' . $__kh_s . '.webp';
    assert_true( is_readable( $__kh_f ) && filesize( $__kh_f ) < 12000, 'WebP ' . $__kh_s . ' du nho de nhung vao top.js' );
}
$__kh_fn = (string) file_get_contents( $__kh_goc . '/functions.php' );
assert_true( strpos( $__kh_fn, "\$ver = 'icon-code-20261202-khien-dam';" ) !== false && strpos( $__kh_fn, "sitetop_logo_url( 'widget-code-icon-khien-dam.png' )" ) !== false, 'Migration doi option icon sang bo khien dam (nang ver)' );
assert_true( strpos( $__kh_fn, "array( 'widget-code-icon-khien-dam', 'widget-code-icon-khien', 'widget-code-icon' )" ) !== false, 'srcset nhan bo khien dam, khien, ST cu' );
// Khiên phải nằm GỌN trong vòng tròn (nút cắt ảnh thành hình tròn) — không điểm hình nào ngoài vòng
if ( function_exists( 'imagecreatefrompng' ) ) {
    $__kh_im = imagecreatefrompng( $__kh_goc . '/assets/img/widget-code-icon-khien-dam-208.png' );
    $__kh_ngoai = 0; $__kh_r = 104;
    for ( $y = 0; $y < 208; $y += 2 ) for ( $x = 0; $x < 208; $x += 2 ) {
        $a = ( imagecolorat( $__kh_im, $x, $y ) >> 24 ) & 0x7F;   // 127 = trong suốt
        if ( $a < 100 && hypot( $x - 103.5, $y - 103.5 ) > $__kh_r - 1 ) $__kh_ngoai++;
    }
    assert_equals( 0, $__kh_ngoai, 'Khien nam gon trong vong tron 208px' );
}
