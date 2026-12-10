<?php
require_once "includes/db.php";

echo "<h1 style='color:green'>KẾT NỐI SQL THÀNH CÔNG!</h1>";

// Kiểm tra dữ liệu sản phẩm
$sql = "SELECT * FROM san_pham";
$result = $conn->query($sql);

if ($result) {
    echo "<h3>Số lượng sản phẩm: " . $result->num_rows . "</h3>";

    while ($row = $result->fetch_assoc()) {
        echo "<p>";
        echo $row['ten_san_pham'];
        echo " - ";
        echo number_format($row['gia']) . " VNĐ";
        echo "</p>";
    }
} else {
    echo "Lỗi truy vấn: " . $conn->error;
}
?>