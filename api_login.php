<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require 'db.php';

$input = file_get_contents("php://input");
$data = json_decode($input, true);
if (!$data) $data = $_POST;

$username = trim($data['username'] ?? '');
$password = trim($data['password'] ?? '');

if ($username === '' || $password === '') {
    echo json_encode([
        "success" => false,
        "message" => "Thiếu thông tin username hoặc password"
    ]);
    exit;
}

try {
    // Kiểm tra user trong DB
    $stmt = $pdo->prepare("SELECT id_user, username, password, id_role, status 
                           FROM users 
                           WHERE username = ? LIMIT 1");
    $stmt->execute([$username]);
    $row = $stmt->fetch();

    if ($row) {
        // Kiểm tra trạng thái user trước mật khẩu
        if ((int)$row['status'] !== 1) {
            echo json_encode([
                "success" => false,
                "message" => "Tài khoản đang tạm ngưng, không thể đăng nhập"
            ]);
            exit;
        }

        if (password_verify($password, $row['password'])) {
            // Lưu user vào session
            $_SESSION['user'] = [
                "id_user"  => (int)$row['id_user'],
                "username" => $row['username'],
                "id_role"  => (int)$row['id_role']
            ];

            echo json_encode([
                "success" => true,
                "message" => "Đăng nhập thành công",
                "user"    => $_SESSION['user']
            ]);
        } else {
            echo json_encode([
                "success" => false,
                "message" => "Sai mật khẩu"
            ]);
        }
    } else {
        echo json_encode([
            "success" => false,
            "message" => "Không tìm thấy tài khoản"
        ]);
    }
} catch (PDOException $e) {
    echo json_encode([
        "success" => false,
        "message" => "Lỗi server: " . $e->getMessage()
    ]);
}
?>
