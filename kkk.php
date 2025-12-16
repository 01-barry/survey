<?php
require "db.php"; 
try {
    $username = "admin";
    $password = "123456";
    $full_name = "admin";
    $id_role = 1; 
    
    $check = $pdo->prepare("SELECT id_user FROM users WHERE username = ?");
    $check->execute([$username]);
    
    if ($check->fetch()) {
        echo "Tài khoản admin đã tồn tại!";
        exit;
    }
    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO users (username, password, full_name, id_role, status) VALUES (?, ?, ?, ?, 1)");
    $stmt->execute([$username, $hashedPassword, $full_name, $id_role]);
    
    echo "Tạo tài khoản admin thành công!<br>";
    echo "Username: <strong>admin</strong><br>";
    echo "Password: <strong>123456</strong><br>";
    echo "Vui lòng đổi mật khẩu sau khi đăng nhập lần đầu!";
    
} catch (Exception $e) {
    echo "Lỗi khi tạo tài khoản admin: " . $e->getMessage();
}
?>