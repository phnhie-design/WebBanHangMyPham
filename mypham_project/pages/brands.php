<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../includes/db.php';

if (isset($conn) && $conn instanceof mysqli) {
    $conn->set_charset('utf8mb4');
}

if (!function_exists('brandE')) {
    function brandE($value): string {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('brandMoney')) {
    function brandMoney($value): string {
        return number_format((float)$value, 0, ',', '.') . '₫';
    }
}

if (!function_exists('brandImage')) {
    function brandImage($value): string {
        $value = trim((string)$value);

        if ($value === '') {
            return '../assets/images/no-image.png';
        }

        if (preg_match('~^(https?:)?//~i', $value)) {
            return $value;
        }

        if (strpos($value, '/') === 0) {
            return $value;
        }

        if (strpos($value, 'assets/') === 0) {
            return '../' . $value;
        }

        return '../assets/images/products/' . ltrim($value, '/');
    }
}

$selectedBrand = trim((string)($_GET['thuong_hieu'] ?? ''));
$brands = [];
$products = [];
$pageError = '';

if (!isset($conn) || !($conn instanceof mysqli)) {
    $pageError = 'Không thể kết nối cơ sở dữ liệu. Vui lòng kiểm tra file includes/db.php.';
} else {
    $sqlBrands = "
        SELECT TRIM(thuong_hieu) AS ten, COUNT(*) AS so_san_pham
        FROM san_pham
        WHERE trang_thai = 'dang_ban'
          AND thuong_hieu IS NOT NULL
          AND TRIM(thuong_hieu) <> ''
        GROUP BY TRIM(thuong_hieu)
        ORDER BY TRIM(thuong_hieu) ASC
    ";

    $resultBrands = $conn->query($sqlBrands);

    if ($resultBrands) {
        while ($row = $resultBrands->fetch_assoc()) {
            $brands[] = $row;
        }
    } else {
        $pageError = 'Không thể tải danh sách thương hiệu: ' . $conn->error;
    }

    if ($selectedBrand !== '' && $pageError === '') {
        $stmt = $conn->prepare("
            SELECT id, ten_san_pham, gia, hinh_anh, thuong_hieu,
                   mo_ta, dung_tich, so_luong
            FROM san_pham
            WHERE trang_thai = 'dang_ban'
              AND TRIM(thuong_hieu) = ?
            ORDER BY id DESC
        ");

        if ($stmt) {
            $stmt->bind_param('s', $selectedBrand);
            $stmt->execute();
            $products = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }
    }
}

$brandExists = false;
foreach ($brands as $brandRow) {
    if ((string)$brandRow['ten'] === $selectedBrand) {
        $brandExists = true;
        break;
    }
}

if ($selectedBrand !== '' && !$brandExists) {
    $selectedBrand = '';
}

$totalBrandProducts = 0;
foreach ($brands as $brandRow) {
    $totalBrandProducts += (int)$brandRow['so_san_pham'];
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Thương hiệu mỹ phẩm | LUMI BEAUTY</title>
    <link rel="stylesheet" href="../assets/css/header.css?v=20261207-reference-menu">
    <link rel="stylesheet" href="../assets/css/brands.css?v=20261207-brands-v2">
</head>
<body>

<?php include __DIR__ . '/../includes/header.php'; ?>

<main class="brands-page">
    <section class="brands-hero">
        <div class="brands-hero-inner">
            <span class="brands-eyebrow">✦ LUMI BEAUTY COLLECTION ✦</span>
            <h1>Thương hiệu mỹ phẩm</h1>
            <p>Khám phá những thương hiệu làm đẹp đang có tại LUMI BEAUTY và tìm sản phẩm phù hợp với bạn.</p>
            <a class="brands-hero-link" href="#brand-list">Khám phá ngay <span>↓</span></a>
        </div>
        <span class="brands-decoration brands-decoration-one">✧</span>
        <span class="brands-decoration brands-decoration-two">✦</span>
    </section>

    <div class="brands-container">
        <nav class="brands-breadcrumb" aria-label="Breadcrumb">
            <a href="../index.php">Trang chủ</a>
            <span>/</span>
            <strong>Thương hiệu</strong>
            <?php if ($selectedBrand !== ''): ?>
                <span>/</span>
                <strong><?= brandE($selectedBrand) ?></strong>
            <?php endif; ?>
        </nav>

        <?php if ($pageError !== ''): ?>
            <div class="brands-notice"><?= brandE($pageError) ?></div>
        <?php endif; ?>

        <section class="brands-section" id="brand-list">
            <div class="brands-section-heading">
                <div>
                    <span class="brands-kicker">LỰA CHỌN CỦA BẠN</span>
                    <h2>Khám phá thương hiệu</h2>
                    <p>Chọn thương hiệu để xem những sản phẩm hiện đang được kinh doanh.</p>
                </div>
                <div class="brands-total">
                    <strong><?= count($brands) ?></strong>
                    <span>thương hiệu</span>
                </div>
            </div>

            <?php if (!empty($brands)): ?>
                <div class="brands-tools">
                    <label class="brands-search">
                        <span aria-hidden="true">⌕</span>
                        <input type="search" id="brandSearch" placeholder="Tìm tên thương hiệu..." autocomplete="off">
                    </label>
                    <span class="brands-tools-hint">Hiển thị <?= count($brands) ?> thương hiệu đang có sản phẩm</span>
                </div>

                <div class="brands-grid" id="brandsGrid">
                    <?php foreach ($brands as $b): ?>
                        <?php $name = (string)$b['ten']; ?>
                        <a
                            class="brand-tile <?= $selectedBrand === $name ? 'is-selected' : '' ?>"
                            href="brands.php?thuong_hieu=<?= rawurlencode($name) ?>"
                            data-brand-name="<?= brandE(mb_strtolower($name, 'UTF-8')) ?>"
                        >
                            <span class="brand-tile-mark">
                                <?= brandE(function_exists('mb_substr') ? mb_strtoupper(mb_substr($name, 0, 1, 'UTF-8'), 'UTF-8') : strtoupper(substr($name, 0, 1))) ?>
                            </span>
                            <span class="brand-tile-name"><?= brandE($name) ?></span>
                            <span class="brand-tile-count"><?= (int)$b['so_san_pham'] ?> sản phẩm</span>
                            <span class="brand-tile-arrow" aria-hidden="true">↗</span>
                        </a>
                    <?php endforeach; ?>
                </div>
                <p class="brands-no-search" id="brandNoSearch" hidden>Không tìm thấy thương hiệu phù hợp.</p>
            <?php else: ?>
                <div class="brands-empty">
                    <span class="brands-empty-icon">✧</span>
                    <h3>Chưa có thương hiệu</h3>
                    <p>Hãy cập nhật tên thương hiệu trong thông tin sản phẩm ở trang quản trị. Thương hiệu sẽ tự động xuất hiện tại đây khi sản phẩm được kinh doanh.</p>
                </div>
            <?php endif; ?>
        </section>

        <?php if ($selectedBrand !== ''): ?>
            <section class="brand-products-section">
                <div class="brand-products-heading">
                    <div>
                        <span class="brands-kicker">BỘ SƯU TẬP THƯƠNG HIỆU</span>
                        <h2><?= brandE($selectedBrand) ?></h2>
                        <p>Các sản phẩm đang được kinh doanh thuộc thương hiệu này.</p>
                    </div>
                    <a class="brands-back-link" href="brands.php">← Tất cả thương hiệu</a>
                </div>

                <?php if (!empty($products)): ?>
                    <div class="brand-products-grid">
                        <?php foreach ($products as $sp): ?>
                            <article class="brand-product-card">
                                <a class="brand-product-image" href="products.php?q=<?= rawurlencode($sp['ten_san_pham']) ?>">
                                    <img
                                        src="<?= brandE(brandImage($sp['hinh_anh'] ?? '')) ?>"
                                        alt="<?= brandE($sp['ten_san_pham']) ?>"
                                        loading="lazy"
                                        onerror="this.onerror=null;this.src='../assets/images/no-image.png';"
                                    >
                                </a>
                                <div class="brand-product-info">
                                    <span class="brand-product-brand"><?= brandE($sp['thuong_hieu']) ?></span>
                                    <h3><?= brandE($sp['ten_san_pham']) ?></h3>
                                    <?php if (!empty($sp['dung_tich'])): ?>
                                        <span class="brand-product-size"><?= brandE($sp['dung_tich']) ?></span>
                                    <?php endif; ?>
                                    <div class="brand-product-bottom">
                                        <strong><?= brandMoney($sp['gia']) ?></strong>
                                        <a href="products.php?q=<?= rawurlencode($sp['ten_san_pham']) ?>" aria-label="Xem <?= brandE($sp['ten_san_pham']) ?>">Xem sản phẩm <span>→</span></a>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="brands-empty brands-empty-products">
                        Hiện chưa có sản phẩm đang bán thuộc thương hiệu này.
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </div>
</main>

<script>
(function () {
    const search = document.getElementById('brandSearch');
    const grid = document.getElementById('brandsGrid');
    const empty = document.getElementById('brandNoSearch');

    if (!search || !grid) return;

    search.addEventListener('input', function () {
        const keyword = this.value.trim().toLocaleLowerCase('vi');
        const cards = grid.querySelectorAll('.brand-tile');
        let visible = 0;

        cards.forEach(function (card) {
            const name = (card.dataset.brandName || '').toLocaleLowerCase('vi');
            const matched = name.includes(keyword);
            card.hidden = !matched;
            if (matched) visible++;
        });

        if (empty) empty.hidden = visible !== 0;
    });
})();
</script>

</body>
</html>
