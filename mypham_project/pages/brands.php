<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require_once __DIR__ . '/../includes/db.php';
$conn->set_charset('utf8mb4');

function brandE($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function brandMoney($v): string { return number_format((float)$v, 0, ',', '.') . '₫'; }
function brandImage($v): string {
    $v = trim((string)$v);
    if ($v === '') return '../assets/images/no-image.png';
    if (preg_match('~^(https?:)?//~i', $v)) return $v;
    if (strpos($v, '/') === 0) return $v;
    if (strpos($v, 'assets/') === 0) return '../' . $v;
    return '../assets/images/products/' . ltrim($v, '/');
}

$selectedBrand = trim((string)($_GET['thuong_hieu'] ?? ''));
$brands = [];
$rs = $conn->query("SELECT TRIM(thuong_hieu) AS ten, COUNT(*) AS so_san_pham
    FROM san_pham
    WHERE trang_thai = 'dang_ban' AND thuong_hieu IS NOT NULL
      AND TRIM(thuong_hieu) <> ''
    GROUP BY TRIM(thuong_hieu)
    ORDER BY TRIM(thuong_hieu) ASC");
if ($rs) while ($r = $rs->fetch_assoc()) $brands[] = $r;

$products = [];
if ($selectedBrand !== '') {
    $st = $conn->prepare("SELECT id, ten_san_pham, gia, hinh_anh, thuong_hieu, mo_ta, dung_tich, so_luong
        FROM san_pham
        WHERE trang_thai = 'dang_ban' AND TRIM(thuong_hieu) = ?
        ORDER BY id DESC");
    if ($st) {
        $st->bind_param('s', $selectedBrand);
        $st->execute();
        $products = $st->get_result()->fetch_all(MYSQLI_ASSOC);
        $st->close();
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Thương hiệu mỹ phẩm | LUMI BEAUTY</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>
:root{--wine:#842247;--pink:#b83270;--soft:#fff3f8;--line:#f0dfe7;--ink:#382a31;--muted:#887982}
*{box-sizing:border-box}body{margin:0;background:#fff9fc;color:var(--ink);font-family:'Segoe UI',Arial,sans-serif}
.brand-hero{padding:58px 0 48px;background:radial-gradient(circle at 12% 15%,#f8d9e7 0,transparent 27%),radial-gradient(circle at 90% 20%,#f1e1f8 0,transparent 25%),linear-gradient(120deg,#fff0f6,#fffafd 58%,#fdf0f6);text-align:center}
.brand-eyebrow{display:inline-flex;gap:8px;align-items:center;padding:8px 15px;border:1px solid #ecc7d8;border-radius:30px;background:#fff;color:var(--pink);font-size:11px;font-weight:800;letter-spacing:2px}
.brand-hero h1{margin:16px 0 10px;color:var(--wine);font:700 clamp(32px,5vw,48px) Georgia,serif}
.brand-hero p{max-width:650px;margin:auto;color:var(--muted);line-height:1.7}
.brand-wrap{max-width:1200px;margin:38px auto 70px;padding:0 18px}
.brand-section-title{color:var(--wine);font:700 25px Georgia,serif;margin-bottom:8px}
.brand-subtitle{color:var(--muted);font-size:14px;margin-bottom:22px}
.brand-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:17px}
.brand-card{position:relative;min-height:150px;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:22px 15px;text-decoration:none;color:var(--ink);background:#fff;border:1px solid var(--line);border-radius:19px;box-shadow:0 7px 22px rgba(112,32,63,.045);transition:.22s ease;overflow:hidden}
.brand-card:before{content:'✦';position:absolute;right:15px;top:9px;color:#e6b2c8;font-size:18px}
.brand-card:hover,.brand-card.active{transform:translateY(-5px);border-color:#d99ab5;background:linear-gradient(145deg,#fff,#fff5f9);box-shadow:0 13px 28px rgba(132,34,71,.11);color:var(--wine)}
.brand-letter{width:55px;height:55px;display:grid;place-items:center;border-radius:50%;margin-bottom:12px;background:linear-gradient(135deg,#fbe6ef,#f1cbdc);color:var(--wine);font:700 24px Georgia,serif}
.brand-name{font-weight:750;font-size:15px;line-height:1.35}.brand-count{margin-top:6px;color:var(--muted);font-size:12px}
.brand-toolbar{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:38px 0 18px;padding-bottom:15px;border-bottom:1px solid var(--line)}
.brand-toolbar h2{margin:0;color:var(--wine);font:700 25px Georgia,serif}
.brand-back{color:var(--pink);text-decoration:none;font-size:13px;font-weight:700}
.product-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:18px}
.product-card{background:#fff;border:1px solid var(--line);border-radius:17px;overflow:hidden;display:flex;flex-direction:column;transition:.2s ease}
.product-card:hover{transform:translateY(-4px);box-shadow:0 12px 26px rgba(112,32,63,.1)}
.product-card img{width:100%;height:230px;object-fit:cover;background:var(--soft)}
.product-info{padding:14px;display:flex;flex-direction:column;flex:1}
.product-brand{color:var(--pink);font-size:10px;font-weight:800;letter-spacing:1px;text-transform:uppercase}
.product-name{min-height:42px;margin:7px 0;color:var(--ink);font-size:14px;font-weight:700;line-height:1.45}
.product-desc{color:var(--muted);font-size:12px;line-height:1.5;min-height:35px}
.product-price{margin-top:auto;padding-top:10px;color:var(--pink);font-size:18px;font-weight:800}
.product-link{display:block;margin-top:12px;padding:9px 12px;text-align:center;border-radius:10px;background:var(--wine);color:#fff;text-decoration:none;font-size:12px;font-weight:700}
.product-link:hover{background:var(--pink);color:#fff}
.empty-brand{padding:42px 20px;text-align:center;background:#fff;border:1px dashed #dfbdcb;border-radius:17px;color:var(--muted)}
@media(max-width:900px){.brand-grid,.product-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:650px){.brand-grid,.product-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:11px}.brand-card{min-height:130px;padding:16px 10px}.product-card img{height:175px}.brand-hero{padding:40px 15px}}
@media(max-width:390px){.brand-grid,.product-grid{grid-template-columns:1fr 1fr}.product-card img{height:145px}}
</style>
</head>
<body>
<?php include __DIR__ . '/../includes/header.php'; ?>
<section class="brand-hero">
    <div class="container">
        <span class="brand-eyebrow"><i class="bi bi-stars"></i> LUMI BEAUTY COLLECTION</span>
        <h1>Khám phá thương hiệu</h1>
        <p>Tìm kiếm những thương hiệu mỹ phẩm bạn yêu thích và khám phá các sản phẩm đang có tại LUMI BEAUTY.</p>
    </div>
</section>
<main class="brand-wrap">
    <div class="d-flex justify-content-between align-items-end flex-wrap gap-2 mb-3">
        <div>
            <h2 class="brand-section-title">Thương hiệu nổi bật</h2>
            <p class="brand-subtitle mb-0">Danh sách được lấy trực tiếp từ thương hiệu đã khai báo trong sản phẩm.</p>
        </div>
        <span class="brand-count"><?= count($brands) ?> thương hiệu</span>
    </div>

    <?php if ($brands): ?>
    <div class="brand-grid">
        <?php foreach ($brands as $b): $name = (string)$b['ten']; ?>
        <a class="brand-card <?= $selectedBrand === $name ? 'active' : '' ?>" href="brands.php?thuong_hieu=<?= rawurlencode($name) ?>">
            <span class="brand-letter"><?= brandE(function_exists('mb_substr') ? mb_strtoupper(mb_substr($name,0,1,'UTF-8'),'UTF-8') : strtoupper(substr($name,0,1))) ?></span>
            <span class="brand-name"><?= brandE($name) ?></span>
            <span class="brand-count"><?= (int)$b['so_san_pham'] ?> sản phẩm</span>
        </a>
        <?php endforeach; ?>
    </div>
    <?php else: ?>
        <div class="empty-brand"><i class="bi bi-stars fs-2 d-block mb-2"></i>Chưa có thương hiệu nào. Hãy cập nhật trường <strong>thuong_hieu</strong> trong thông tin sản phẩm.</div>
    <?php endif; ?>

    <?php if ($selectedBrand !== ''): ?>
    <div class="brand-toolbar">
        <div><h2><?= brandE($selectedBrand) ?></h2><div class="brand-count">Sản phẩm thuộc thương hiệu này</div></div>
        <a class="brand-back" href="brands.php"><i class="bi bi-arrow-left"></i> Tất cả thương hiệu</a>
    </div>
    <?php if ($products): ?>
    <div class="product-grid">
        <?php foreach ($products as $sp): ?>
        <article class="product-card">
            <img src="<?= brandE(brandImage($sp['hinh_anh'] ?? '')) ?>" alt="<?= brandE($sp['ten_san_pham']) ?>" loading="lazy" onerror="this.src='../assets/images/no-image.png'">
            <div class="product-info">
                <span class="product-brand"><?= brandE($sp['thuong_hieu']) ?></span>
                <h3 class="product-name"><?= brandE($sp['ten_san_pham']) ?></h3>
                <p class="product-desc"><?= brandE($sp['mo_ta'] ?? '') ?></p>
                <?php if (!empty($sp['dung_tich'])): ?><small class="text-secondary mb-2"><?= brandE($sp['dung_tich']) ?></small><?php endif; ?>
                <div class="product-price"><?= brandMoney($sp['gia']) ?></div>
                <a class="product-link" href="products.php?q=<?= rawurlencode($sp['ten_san_pham']) ?>">Xem sản phẩm</a>
            </div>
        </article>
        <?php endforeach; ?>
    </div>
    <?php else: ?>
        <div class="empty-brand mt-3">Hiện chưa có sản phẩm đang bán thuộc thương hiệu này.</div>
    <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>
