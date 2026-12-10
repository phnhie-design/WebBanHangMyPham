<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../includes/db.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    http_response_code(500);
    exit('Không thể kết nối cơ sở dữ liệu. Vui lòng kiểm tra includes/db.php.');
}

$conn->set_charset('utf8mb4');

if (!function_exists('promoE')) {
    function promoE($value): string {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

function promoMoney($value): string {
    $number = (float)$value;
    $decimals = abs($number - round($number)) > 0.00001 ? 2 : 0;
    return number_format($number, $decimals, ',', '.') . 'đ';
}

function promoDiscount(array $promo): string {
    $value = (float)($promo['gia_tri'] ?? 0);
    if (($promo['loai_giam'] ?? '') === 'phan_tram') {
        $formatted = rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',');
        return 'Giảm ' . $formatted . '%';
    }
    return 'Giảm ' . promoMoney($value);
}

function promoDate($value): string {
    $timestamp = strtotime((string)$value);
    return $timestamp ? date('d/m/Y H:i', $timestamp) : 'Chưa cập nhật';
}


$khuyenMaiDangDienRa = [];
$khuyenMaiSapDienRa = [];
$loiTruyVan = '';

if (empty($_SESSION['lumi_voucher_csrf'])) {
    $_SESSION['lumi_voucher_csrf'] = bin2hex(random_bytes(32));
}
if (!isset($_SESSION['lumi_vouchers_saved']) || !is_array($_SESSION['lumi_vouchers_saved'])) {
    $_SESSION['lumi_vouchers_saved'] = [];
}

/* Lưu voucher vào ví phiên đăng nhập hiện tại (không thay đổi dữ liệu khuyến mãi trong DB). */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_voucher') {
    $token = (string)($_POST['csrf_token'] ?? '');
    $voucherId = (int)($_POST['voucher_id'] ?? 0);
    if (!hash_equals($_SESSION['lumi_voucher_csrf'], $token)) {
        $loiTruyVan = 'Phiên thao tác đã hết hạn. Vui lòng tải lại trang.';
    } elseif ($voucherId > 0) {
        $_SESSION['lumi_vouchers_saved'][$voucherId] = true;
        $_SESSION['lumi_voucher_notice'] = 'Đã lưu voucher vào Ví của tôi!';
    }
    $redirect = strtok($_SERVER['REQUEST_URI'] ?? 'promotions.php', '?');
    header('Location: ' . $redirect . '#vi-voucher');
    exit;
}

$sqlPromo = "SELECT id, ten_khuyen_mai, ma_khuyen_mai, mo_ta, loai_giam,
                    gia_tri, don_hang_toi_thieu, ngay_bat_dau, ngay_ket_thuc
             FROM khuyen_mai
             WHERE trang_thai = 'hoat_dong'
               AND ngay_ket_thuc >= NOW()
             ORDER BY ngay_bat_dau ASC, ngay_tao DESC";
$resultPromo = $conn->query($sqlPromo);
if ($resultPromo) {
    while ($row = $resultPromo->fetch_assoc()) {
        $start = strtotime((string)$row['ngay_bat_dau']);
        if ($start !== false && $start > time()) $khuyenMaiSapDienRa[] = $row;
        else $khuyenMaiDangDienRa[] = $row;
    }
    $resultPromo->free();
} else {
    $loiTruyVan = 'Không thể tải danh sách khuyến mãi. Vui lòng kiểm tra bảng khuyen_mai.';
}
$baseUrl = '/mypham_project';
$allPromos = array_merge($khuyenMaiDangDienRa, $khuyenMaiSapDienRa);
$savedCount = count($_SESSION['lumi_vouchers_saved']);
$notice = (string)($_SESSION['lumi_voucher_notice'] ?? '');
unset($_SESSION['lumi_voucher_notice']);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Kho voucher | LUMI BEAUTY</title>
<link rel="stylesheet" href="<?= promoE($baseUrl) ?>/assets/css/header.css?v=20261207-voucher">
<style>
:root{--pink:#d63384;--pink2:#f8e5ef;--wine:#782344;--ink:#342832;--muted:#897d84;--line:#f0e3e9;--bg:#fff8fb}
*{box-sizing:border-box}body{margin:0;background:#fff;color:var(--ink);font-family:Arial,Helvetica,sans-serif}
.voucher-page{max-width:1440px;margin:auto;padding:30px 30px 76px}
.voucher-hero{position:relative;overflow:hidden;display:grid;grid-template-columns:1.35fr .65fr;align-items:center;gap:24px;padding:42px 48px;border-radius:26px;background:linear-gradient(115deg,#762344,#b72e70 66%,#e56b9d);color:#fff;box-shadow:0 16px 40px #9e3b6820}
.voucher-hero:after{content:'✦';position:absolute;right:10%;top:-60px;font-size:250px;color:#ffffff17}
.voucher-eyebrow{font-size:12px;font-weight:900;letter-spacing:3px;color:#ffdce9;margin:0 0 12px}
.voucher-hero h1{font:700 clamp(32px,4vw,48px)/1.12 Georgia,serif;margin:0 0 13px;position:relative;z-index:1}
.voucher-hero p{max-width:640px;color:#ffedf4;line-height:1.75;margin:0;position:relative;z-index:1}
.hero-side{position:relative;z-index:1;justify-self:end;width:min(100%,270px);padding:22px;border:1px solid #ffffff5c;border-radius:20px;background:#ffffff19;backdrop-filter:blur(5px)}
.hero-side small{display:block;color:#ffe2ed;font-weight:700;letter-spacing:1px}.hero-side strong{display:block;font:700 42px Georgia,serif;margin:8px 0}.hero-side span{font-size:13px;color:#ffedf4}
.voucher-tabs{display:flex;gap:10px;flex-wrap:wrap;margin:28px 0 22px}
.voucher-tab{display:inline-flex;align-items:center;gap:8px;padding:12px 18px;border:1px solid var(--line);border-radius:999px;background:#fff;color:#66535d;text-decoration:none;font-weight:800;font-size:13px}
.voucher-tab.active{background:var(--wine);border-color:var(--wine);color:#fff}
.voucher-tab b{display:inline-grid;place-items:center;min-width:22px;height:22px;padding:0 6px;border-radius:99px;background:#ffffff30;font-size:11px}
.voucher-heading{display:flex;align-items:end;justify-content:space-between;gap:14px;margin:30px 0 17px;padding-bottom:14px;border-bottom:1px solid var(--line)}
.voucher-heading h2{margin:0;font:700 29px Georgia,serif}.voucher-heading p{margin:7px 0 0;color:var(--muted);font-size:13px}
.voucher-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px}
.voucher-card{display:grid;grid-template-columns:112px 1fr;min-height:220px;border:1px solid var(--line);border-radius:18px;overflow:hidden;background:#fff;box-shadow:0 8px 24px #71304c0b;transition:.2s}
.voucher-card:hover{transform:translateY(-3px);box-shadow:0 14px 28px #71304c16}
.voucher-value{position:relative;display:flex;flex-direction:column;justify-content:center;align-items:center;text-align:center;padding:16px 9px;background:linear-gradient(155deg,#fff0f6,#f9dce9);border-right:1px dashed #dfa9c0}
.voucher-value:before,.voucher-value:after{content:'';position:absolute;right:-9px;width:17px;height:17px;border-radius:50%;background:#fff;border:1px solid var(--line)}
.voucher-value:before{top:-9px}.voucher-value:after{bottom:-9px}
.voucher-value .tag{font-size:9px;font-weight:900;letter-spacing:1px;color:var(--wine);text-transform:uppercase}
.voucher-value strong{font:700 24px Georgia,serif;color:var(--pink);line-height:1.2;margin:9px 0}
.voucher-value span{font-size:10px;color:#9b7586}
.voucher-info{display:flex;flex-direction:column;padding:17px 18px}
.voucher-status{display:inline-flex;align-self:flex-start;padding:5px 9px;border-radius:999px;background:#eaf8f1;color:#348365;font-size:10px;font-weight:800}
.voucher-status.upcoming{background:#fff3df;color:#a36a1c}
.voucher-info h3{font-size:16px;line-height:1.35;margin:9px 0 6px;color:var(--ink)}
.voucher-info .desc{font-size:12px;line-height:1.55;color:var(--muted);margin:0 0 10px}
.voucher-code{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:8px 10px;margin:0 0 10px;border:1px dashed #dba7bd;border-radius:9px;background:#fffafd}
.voucher-code b{font-size:12px;letter-spacing:1px;color:var(--wine);overflow-wrap:anywhere}
.voucher-code button{border:0;background:transparent;color:var(--pink);font-size:11px;font-weight:900;cursor:pointer}
.voucher-terms{display:grid;gap:5px;margin:0 0 12px;color:#81737a;font-size:11px}
.voucher-terms b{color:#5e4652}
.voucher-actions{display:flex;gap:8px;margin-top:auto}
.voucher-save,.voucher-shop{display:inline-flex;justify-content:center;align-items:center;gap:6px;min-height:36px;padding:9px 12px;border-radius:999px;text-decoration:none;font-size:11px;font-weight:900;cursor:pointer}
.voucher-save{flex:1;border:1px solid var(--pink);background:var(--pink);color:#fff}
.voucher-save.saved{border-color:#d9e9e1;background:#eef8f2;color:#398366;cursor:default}
.voucher-shop{border:1px solid #e7c8d7;background:#fff;color:var(--wine)}
.voucher-empty{padding:38px 20px;border:1px dashed #e8cbd7;border-radius:18px;background:var(--bg);text-align:center;color:var(--muted);line-height:1.7}
.voucher-empty strong{display:block;color:var(--wine);font:700 21px Georgia,serif;margin-bottom:7px}
.voucher-notice{padding:13px 16px;margin:0 0 16px;border:1px solid #cfe8db;border-radius:12px;background:#f0faf4;color:#347c60;font-size:13px;font-weight:700}
.voucher-error{padding:14px;border:1px solid #f0bdcb;border-radius:12px;background:#fff1f5;color:#9e294c}
.voucher-toast{position:fixed;left:50%;bottom:24px;z-index:9999;transform:translate(-50%,15px);padding:12px 18px;border-radius:999px;background:#342832;color:#fff;font-size:13px;opacity:0;pointer-events:none;transition:.2s}
.voucher-toast.show{opacity:1;transform:translate(-50%,0)}
@media(max-width:1050px){.voucher-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.voucher-hero{grid-template-columns:1fr}.hero-side{justify-self:start;width:100%;max-width:300px}}
@media(max-width:680px){.voucher-page{padding:20px 14px 48px}.voucher-hero{padding:30px 23px;border-radius:20px}.voucher-grid{grid-template-columns:1fr}.voucher-heading{align-items:flex-start;flex-direction:column}.voucher-heading h2{font-size:25px}.voucher-card{grid-template-columns:95px 1fr}.voucher-info{padding:14px}.voucher-value strong{font-size:21px}}
</style>
</head>
<body>
<?php require_once __DIR__ . '/../includes/header.php'; ?>
<main class="voucher-page">
    <section class="voucher-hero">
        <div>
            <p class="voucher-eyebrow">LUMI BEAUTY • VOUCHER CENTER</p>
            <h1>Săn voucher xinh,<br>mua sắm thả ga</h1>
            <p>Khám phá mã giảm giá dành cho bạn, lưu voucher vào ví và sử dụng mã khi đặt hàng theo điều kiện của từng chương trình.</p>
        </div>
        <div class="hero-side">
            <small>VÍ VOUCHER CỦA BẠN</small>
            <strong><?= (int)$savedCount ?> mã</strong>
            <span>Voucher đã lưu trong phiên truy cập này</span>
        </div>
    </section>

    <?php if ($notice !== ''): ?><div class="voucher-notice"><?= promoE($notice) ?></div><?php endif; ?>
    <?php if ($loiTruyVan !== ''): ?>
        <div class="voucher-error"><?= promoE($loiTruyVan) ?></div>
    <?php else: ?>
        <nav class="voucher-tabs" aria-label="Danh mục voucher">
            <a class="voucher-tab active" href="#dang-dien-ra">⚡ Đang diễn ra <b><?= count($khuyenMaiDangDienRa) ?></b></a>
            <a class="voucher-tab" href="#sap-dien-ra">◷ Sắp diễn ra <b><?= count($khuyenMaiSapDienRa) ?></b></a>
            <a class="voucher-tab" href="#vi-voucher">♡ Ví của tôi <b><?= (int)$savedCount ?></b></a>
        </nav>

        <section id="dang-dien-ra">
            <div class="voucher-heading"><div><h2>Voucher dành cho bạn</h2><p>Lưu mã yêu thích trước khi thanh toán đơn hàng</p></div></div>
            <?php if (!$khuyenMaiDangDienRa): ?>
                <div class="voucher-empty"><strong>Chưa có voucher đang áp dụng</strong>LUMI BEAUTY sẽ cập nhật ưu đãi mới tại đây.</div>
            <?php else: ?>
                <div class="voucher-grid">
                <?php foreach ($khuyenMaiDangDienRa as $promo): $isSaved = !empty($_SESSION['lumi_vouchers_saved'][(int)$promo['id']]); ?>
                    <article class="voucher-card">
                        <div class="voucher-value"><span class="tag">LUMI VOUCHER</span><strong><?= promoE(promoDiscount($promo)) ?></strong><span>ƯU ĐÃI ĐẶC BIỆT</span></div>
                        <div class="voucher-info">
                            <span class="voucher-status">● Đang áp dụng</span>
                            <h3><?= promoE($promo['ten_khuyen_mai']) ?></h3>
                            <p class="desc"><?= promoE(trim((string)($promo['mo_ta'] ?? '')) !== '' ? $promo['mo_ta'] : 'Ưu đãi dành cho khách hàng LUMI BEAUTY.') ?></p>
                            <?php if (!empty($promo['ma_khuyen_mai'])): ?>
                            <div class="voucher-code"><b><?= promoE($promo['ma_khuyen_mai']) ?></b><button type="button" data-copy="<?= promoE($promo['ma_khuyen_mai']) ?>">SAO CHÉP</button></div>
                            <?php endif; ?>
                            <div class="voucher-terms"><span>Đơn tối thiểu: <b><?= promoE(promoMoney($promo['don_hang_toi_thieu'])) ?></b></span><span>Hạn dùng đến: <b><?= promoE(promoDate($promo['ngay_ket_thuc'])) ?></b></span></div>
                            <div class="voucher-actions">
                                <?php if ($isSaved): ?>
                                    <button class="voucher-save saved" type="button" disabled>✓ Đã lưu vào ví</button>
                                <?php else: ?>
                                    <form method="post" style="flex:1;margin:0"><input type="hidden" name="action" value="save_voucher"><input type="hidden" name="voucher_id" value="<?= (int)$promo['id'] ?>"><input type="hidden" name="csrf_token" value="<?= promoE($_SESSION['lumi_voucher_csrf']) ?>"><button class="voucher-save" type="submit">＋ Lưu voucher</button></form>
                                <?php endif; ?>
                                <a class="voucher-shop" href="<?= promoE($baseUrl) ?>/pages/products.php">Mua ngay →</a>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="voucher-section" id="sap-dien-ra">
            <div class="voucher-heading"><div><h2>Ưu đãi sắp mở</h2><p>Theo dõi các chương trình chuẩn bị bắt đầu</p></div></div>
            <?php if (!$khuyenMaiSapDienRa): ?>
                <div class="voucher-empty">Hiện chưa có chương trình sắp diễn ra.</div>
            <?php else: ?>
                <div class="voucher-grid">
                <?php foreach ($khuyenMaiSapDienRa as $promo): ?>
                    <article class="voucher-card">
                        <div class="voucher-value"><span class="tag">COMING SOON</span><strong><?= promoE(promoDiscount($promo)) ?></strong><span>ƯU ĐÃI SẮP MỞ</span></div>
                        <div class="voucher-info">
                            <span class="voucher-status upcoming">◷ Sắp diễn ra</span>
                            <h3><?= promoE($promo['ten_khuyen_mai']) ?></h3>
                            <p class="desc"><?= promoE(trim((string)($promo['mo_ta'] ?? '')) !== '' ? $promo['mo_ta'] : 'Chương trình ưu đãi sắp được áp dụng tại LUMI BEAUTY.') ?></p>
                            <?php if (!empty($promo['ma_khuyen_mai'])): ?><div class="voucher-code"><b><?= promoE($promo['ma_khuyen_mai']) ?></b><button type="button" data-copy="<?= promoE($promo['ma_khuyen_mai']) ?>">SAO CHÉP</button></div><?php endif; ?>
                            <div class="voucher-terms"><span>Bắt đầu: <b><?= promoE(promoDate($promo['ngay_bat_dau'])) ?></b></span><span>Kết thúc: <b><?= promoE(promoDate($promo['ngay_ket_thuc'])) ?></b></span></div>
                            <div class="voucher-actions"><a class="voucher-shop" href="<?= promoE($baseUrl) ?>/pages/products.php">Khám phá sản phẩm →</a></div>
                        </div>
                    </article>
                <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section id="vi-voucher">
            <div class="voucher-heading"><div><h2>Ví voucher của tôi</h2><p>Các mã bạn đã lưu trong phiên truy cập hiện tại</p></div></div>
            <?php
            $savedPromos = [];
            foreach ($allPromos as $savedPromo) {
                if (!empty($_SESSION['lumi_vouchers_saved'][(int)$savedPromo['id']])) $savedPromos[] = $savedPromo;
            }
            ?>
            <?php if (!$savedPromos): ?>
                <div class="voucher-empty"><strong>Ví voucher đang trống</strong>Nhấn “Lưu voucher” ở những ưu đãi bạn muốn sử dụng nhé.</div>
            <?php else: ?>
                <div class="voucher-grid">
                <?php foreach ($savedPromos as $promo): ?>
                    <article class="voucher-card">
                        <div class="voucher-value"><span class="tag">ĐÃ LƯU</span><strong><?= promoE(promoDiscount($promo)) ?></strong><span>VOUCHER CỦA BẠN</span></div>
                        <div class="voucher-info">
                            <span class="voucher-status">✓ Đã lưu</span><h3><?= promoE($promo['ten_khuyen_mai']) ?></h3>
                            <p class="desc"><?= promoE($promo['mo_ta'] ?? '') ?></p>
                            <?php if (!empty($promo['ma_khuyen_mai'])): ?><div class="voucher-code"><b><?= promoE($promo['ma_khuyen_mai']) ?></b><button type="button" data-copy="<?= promoE($promo['ma_khuyen_mai']) ?>">SAO CHÉP</button></div><?php endif; ?>
                            <div class="voucher-terms"><span>Đơn tối thiểu: <b><?= promoE(promoMoney($promo['don_hang_toi_thieu'])) ?></b></span><span>Hạn dùng: <b><?= promoE(promoDate($promo['ngay_ket_thuc'])) ?></b></span></div>
                            <div class="voucher-actions"><a class="voucher-shop" href="<?= promoE($baseUrl) ?>/pages/products.php">Dùng khi mua sắm →</a></div>
                        </div>
                    </article>
                <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>
<div class="voucher-toast" id="voucherToast" role="status" aria-live="polite">Đã sao chép mã voucher</div>
<script>
document.addEventListener('click', async function(e){
    const btn=e.target.closest('[data-copy]'); if(!btn)return;
    const code=btn.getAttribute('data-copy')||'';
    try{
        if(navigator.clipboard && window.isSecureContext) await navigator.clipboard.writeText(code);
        else {const t=document.createElement('textarea');t.value=code;t.style.position='fixed';t.style.opacity='0';document.body.appendChild(t);t.select();document.execCommand('copy');t.remove();}
        const toast=document.getElementById('voucherToast');toast.textContent='Đã sao chép mã: '+code;toast.classList.add('show');setTimeout(()=>toast.classList.remove('show'),2200);
    }catch(err){window.prompt('Sao chép mã voucher:',code);}
});
</script>
</body>
</html>
