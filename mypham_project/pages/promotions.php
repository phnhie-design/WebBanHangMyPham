
<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../includes/db.php';

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Lấy các chương trình đang hoạt động và còn trong thời hạn
$sql = "
    SELECT
        id,
        ten_khuyen_mai,
        ma_khuyen_mai,
        mo_ta,
        loai_giam,
        gia_tri,
        don_hang_toi_thieu,
        ngay_bat_dau,
        ngay_ket_thuc
    FROM khuyen_mai
    WHERE trang_thai = 'hoat_dong'
      AND ngay_bat_dau <= NOW()
      AND ngay_ket_thuc >= NOW()
    ORDER BY ngay_ket_thuc ASC
";

$stmt = $conn->prepare($sql);
$stmt->execute();

$danh_sach_khuyen_mai = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt->close();

function dinhDangTien($value) {
    return number_format((float)$value, 0, ',', '.') . ' đ';
}
?>

<!DOCTYPE html>
<html lang="vi">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Khuyến mãi - LUMI BEAUTY</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <style>

        body {
            background: #fff8fb;
            font-family: Arial, sans-serif;
        }

        .promotion-title {
            color: #a83263;
            font-weight: bold;
        }

        .promotion-card {
            border: 1px solid #f2d5e1;
            border-radius: 15px;
            background: white;
            height: 100%;
            transition: 0.2s;
        }

        .promotion-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 5px 18px rgba(168, 50, 99, 0.12);
        }

        .promotion-code {
            background: #fff0f5;
            color: #a83263;
            border: 1px dashed #a83263;
            padding: 10px;
            border-radius: 8px;
            font-weight: bold;
            letter-spacing: 1px;
        }

        .btn-lumi {
            background: #a83263;
            color: white;
            border: none;
        }

        .btn-lumi:hover {
            background: #87244e;
            color: white;
        }

    </style>

</head>

<body>

<div class="container py-5">

    <div class="text-center mb-5">

        <h1 class="promotion-title">
            ƯU ĐÃI ĐẶC BIỆT
        </h1>

        <p class="text-muted">
            Khám phá các chương trình khuyến mãi đang diễn ra tại LUMI BEAUTY
        </p>

    </div>

    <?php if (empty($danh_sach_khuyen_mai)): ?>

        <div class="text-center bg-white p-5 rounded shadow-sm">

            <h4 class="promotion-title">
                Hiện chưa có chương trình khuyến mãi
            </h4>

            <p class="text-muted">
                Hãy quay lại sau để cập nhật những ưu đãi mới nhất.
            </p>

            <a href="../index.php" class="btn btn-lumi">
                Tiếp tục mua sắm
            </a>

        </div>

    <?php else: ?>

        <div class="row g-4">

            <?php foreach ($danh_sach_khuyen_mai as $km): ?>

                <div class="col-md-6 col-lg-4">

                    <div class="promotion-card p-4">

                        <span class="badge bg-danger mb-3">
                            Ưu đãi đang diễn ra
                        </span>

                        <h5 class="promotion-title">
                            <?= e($km['ten_khuyen_mai']) ?>
                        </h5>

                        <h3 class="text-danger fw-bold my-3">

                            <?php if ($km['loai_giam'] === 'phan_tram'): ?>

                                Giảm <?= e($km['gia_tri']) ?>%

                            <?php elseif ($km['loai_giam'] === 'tien_mat'): ?>

                                Giảm <?= dinhDangTien($km['gia_tri']) ?>

                            <?php else: ?>

                                Ưu đãi đặc biệt

                            <?php endif; ?>

                        </h3>

                        <?php if (!empty($km['mo_ta'])): ?>

                            <p class="text-muted">
                                <?= nl2br(e($km['mo_ta'])) ?>
                            </p>

                        <?php endif; ?>

                        <?php if (!empty($km['ma_khuyen_mai'])): ?>

                            <div class="promotion-code text-center my-3">

                                MÃ:
                                <?= e($km['ma_khuyen_mai']) ?>

                            </div>

                        <?php else: ?>

                            <p class="text-muted">
                                Chương trình không yêu cầu mã giảm giá.
                            </p>

                        <?php endif; ?>

                        <p class="mb-2">

                            <strong>Đơn tối thiểu:</strong>

                            <?= dinhDangTien($km['don_hang_toi_thieu']) ?>

                        </p>

                        <p class="mb-2">

                            <strong>Bắt đầu:</strong>

                            <?= date(
                                'd/m/Y H:i',
                                strtotime($km['ngay_bat_dau'])
                            ) ?>

                        </p>

                        <p class="mb-3">

                            <strong>Kết thúc:</strong>

                            <?= date(
                                'd/m/Y H:i',
                                strtotime($km['ngay_ket_thuc'])
                            ) ?>

                        </p>

                        <a
                            href="../index.php"
                            class="btn btn-lumi w-100"
                        >
                            Mua sắm ngay
                        </a>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</div>

</body>
</html>
