<?php
header('Content-Type: application/json; charset=utf-8');
require 'db.php'; // PDO connection

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Phương thức không hợp lệ']);
    exit;
}

$id_floor = isset($_POST['id_floor']) ? intval($_POST['id_floor']) : 0;
$id_area  = isset($_POST['id_area']) ? intval($_POST['id_area']) : 0;
$id_user  = isset($_POST['user_id']) ? intval($_POST['user_id']) : 0;

if ($id_floor <= 0 || $id_area <= 0 || $id_user <= 0) {
    echo json_encode(['success' => false, 'message' => 'Thiếu thông tin vị trí hoặc user']);
    exit;
}

// Kiểm tra user tồn tại
$stmt = $pdo->prepare("SELECT id_user FROM users WHERE id_user = ? LIMIT 1");
$stmt->execute([$id_user]);
if ($stmt->rowCount() === 0) {
    echo json_encode(['success' => false, 'message' => 'User không tồn tại']);
    exit;
}

// Lấy dữ liệu section (ví dụ: section['slug'] = ['Đạt', 'Chưa đạt'])
$sections = isset($_POST['section']) && is_array($_POST['section']) ? $_POST['section'] : [];

$inserted = 0;
$errors = [];

$insertSql = "INSERT INTO survey 
    (id_user, id_floor, id_area, id_section, status_option, image, image_name, created_at) 
    VALUES 
    (:id_user, :id_floor, :id_area, :id_section, :status_option, :image, :image_name, NOW())";

$insertStmt = $pdo->prepare($insertSql);

foreach ($sections as $sectionSlug => $statusArr) {
    if (!is_array($statusArr) || empty($statusArr)) {
        continue;
    }

    // Chuyển slug về tên section thật (ví dụ: "an_toan_lao_dong" → "An Toàn Lao Động")
    $secName = ucwords(str_replace('_', ' ', $sectionSlug));

    // Lấy id_section từ tên
    $secStmt = $pdo->prepare("SELECT id_section FROM sections WHERE name_section = ? LIMIT 1");
    $secStmt->execute([$secName]);
    $id_section = $secStmt->fetchColumn();

    if (!$id_section) {
        $errors[] = "Không tìm thấy section: $secName";
        continue;
    }

    // === 1. Lưu các status option (Không, Đạt, Chưa đạt, v.v.) ===
    foreach ($statusArr as $status) {
        $status = trim($status);
        if (empty($status)) continue;

        $insertStmt->bindValue(':id_user', $id_user, PDO::PARAM_INT);
        $insertStmt->bindValue(':id_floor', $id_floor, PDO::PARAM_INT);
        $insertStmt->bindValue(':id_area', $id_area, PDO::PARAM_INT);
        $insertStmt->bindValue(':id_section', $id_section, PDO::PARAM_INT);
        $insertStmt->bindValue(':status_option', $status, PDO::PARAM_STR);
        $insertStmt->bindValue(':image', null, PDO::PARAM_NULL);
        $insertStmt->bindValue(':image_name', null, PDO::PARAM_NULL);

        if ($insertStmt->execute()) $inserted++;
    }

    // === 2. Xử lý ảnh đã chỉnh sửa từ Base64 (ưu tiên cao nhất) ===
    $editedFieldName = "images[{$sectionSlug}]_edited"; // tên hidden input từ frontend

    if (isset($_POST[$editedFieldName]) && is_array($_POST[$editedFieldName])) {
        foreach ($_POST[$editedFieldName] as $index => $base64String) {
            if (empty($base64String) || !str_starts_with($base64String, 'data:image/')) {
                continue;
            }

            // Tách phần data và định dạng
            if (!preg_match('/^data:image\/(\w+);base64,/', $base64String, $type)) {
                $errors[] = "Base64 ảnh không hợp lệ (section: $secName)";
                continue;
            }

            $imageData = substr($base64String, strpos($base64String, ',') + 1);
            $imageData = base64_decode($imageData);
            if ($imageData === false) {
                $errors[] = "Giải mã Base64 thất bại (section: $secName)";
                continue;
            }

            $extension = strtolower($type[1]); // jpg, png, gif...
            $imageName = "edited_" . time() . "_{$index}_" . uniqid() . ".{$extension}";

            // Insert ảnh đã chỉnh sửa
            $insertStmt->bindValue(':id_user', $id_user, PDO::PARAM_INT);
            $insertStmt->bindValue(':id_floor', $id_floor, PDO::PARAM_INT);
            $insertStmt->bindValue(':id_area', $id_area, PDO::PARAM_INT);
            $insertStmt->bindValue(':id_section', $id_section, PDO::PARAM_INT);
            $insertStmt->bindValue(':status_option', 'image', PDO::PARAM_STR);
            $insertStmt->bindValue(':image', $imageData, PDO::PARAM_LOB);
            $insertStmt->bindValue(':image_name', $imageName, PDO::PARAM_STR);

            if ($insertStmt->execute()) {
                $inserted++;
            } else {
                $errors[] = "Lỗi lưu ảnh đã chỉnh sửa (section: $secName)";
            }
        }
        // Nếu đã có ảnh Base64 → bỏ qua file upload gốc
        continue;
    }

    // === 3. Nếu không có ảnh Base64 → xử lý file upload gốc (từ input file) ===
    $filesKey = 'images';
    if (isset($_FILES[$filesKey]['name'][$sectionSlug]) && is_array($_FILES[$filesKey]['name'][$sectionSlug])) {
        $names = $_FILES[$filesKey]['name'][$sectionSlug];
        $tmps  = $_FILES[$filesKey]['tmp_name'][$sectionSlug];
        $errorsUp = $_FILES[$filesKey]['error'][$sectionSlug];
        $sizes = $_FILES[$filesKey]['size'][$sectionSlug];

        foreach ($names as $i => $name) {
            if ($errorsUp[$i] !== UPLOAD_ERR_OK || empty($tmps[$i])) continue;
            if ($sizes[$i] > 8 * 1024 * 1024) { // max 8MB
                $errors[] = "Ảnh quá lớn: " . htmlspecialchars($name);
                continue;
            }

            $tmpPath = $tmps[$i];
            if (is_uploaded_file($tmpPath)) {
                $imageData = file_get_contents($tmpPath);
                $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($name));
                $imageName = "upload_" . time() . "_{$i}_" . $safeName;

                $insertStmt->bindValue(':id_user', $id_user, PDO::PARAM_INT);
                $insertStmt->bindValue(':id_floor', $id_floor, PDO::PARAM_INT);
                $insertStmt->bindValue(':id_area', $id_area, PDO::PARAM_INT);
                $insertStmt->bindValue(':id_section', $id_section, PDO::PARAM_INT);
                $insertStmt->bindValue(':status_option', 'image', PDO::PARAM_STR);
                $insertStmt->bindValue(':image', $imageData, PDO::PARAM_LOB);
                $insertStmt->bindValue(':image_name', $imageName, PDO::PARAM_STR);

                if ($insertStmt->execute()) {
                    $inserted++;
                } else {
                    $errors[] = "Lỗi lưu ảnh upload: $imageName";
                }
            }
        }
    }
}

// === Trả kết quả ===
if ($inserted > 0) {
    $response = [
        'success' => true,
        'message' => "Đã lưu thành công $inserted bản ghi.",
        'errors' => $errors
    ];
} else {
    $response = [
        'success' => false,
        'message' => 'Không có dữ liệu nào được lưu.',
        'errors' => $errors
    ];
}

echo json_encode($response, JSON_UNESCAPED_UNICODE);
exit;