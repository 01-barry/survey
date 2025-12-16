<?php
// phpinfo();
session_start();
require 'vendor/autoload.php'; // Đảm bảo autoload của Composer
    use PhpOffice\PhpSpreadsheet\Spreadsheet;
    use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
    use PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing;
require "db.php";
if(!isset($_SESSION['user'])){
    die("Bạn chưa đăng nhập!");
}
$currentUser = $_SESSION['user'];
$idRole = $currentUser['id_role'];
$idUser = $currentUser['id_user'];

// Xử lý effective role cho username đặc biệt
$effectiveRole = $idRole;
// Lấy full_name cho current user
$stmt = $pdo->prepare("SELECT full_name FROM users WHERE id_user = ?");
$stmt->execute([$idUser]);
$fullName = $stmt->fetchColumn() ?: $currentUser['username'];

// --- Xử lý upload ảnh đã chỉnh sửa ---
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['save_edited_image'])) {
    header('Content-Type: application/json; charset=utf-8');
    $sid = intval($_POST['survey_id']);
    $imageData = $_POST['image_data'];
    
    // Kiểm tra quyền: Admin hoặc người tạo khảo sát hoặc giám sát được phân công
    $checkPermission = $pdo->prepare("SELECT id_user, assigned_to FROM survey WHERE id_survey=?");
    $checkPermission->execute([$sid]);
    $survey = $checkPermission->fetch(PDO::FETCH_ASSOC);
    
    $canEdit = ($effectiveRole == 1) || 
               ($survey['id_user'] == $idUser) || 
               ($effectiveRole == 3 && $survey['assigned_to'] == $idUser);
    
    if(!$canEdit) {
        echo json_encode(['success' => false, 'error' => 'Bạn không có quyền chỉnh sửa ảnh này']);
        exit;
    }
    
    // Xử lý dữ liệu base64
    $imageData = str_replace('data:image/png;base64,', '', $imageData);
    $imageData = str_replace(' ', '+', $imageData);
    $imageBinary = base64_decode($imageData);
    
    // Cập nhật database
    $stmt = $pdo->prepare("UPDATE survey SET image=?, image_name=? WHERE id_survey=?");
    $imageName = "edited_" . date('Y-m-d_H-i-s') . ".png";
    $success = $stmt->execute([$imageBinary, $imageName, $sid]);
    
    if ($success) {
        echo json_encode(['success' => true, 'message' => 'Đã lưu ảnh đã chỉnh sửa!']);
    } else {
        echo json_encode(['success' => false, 'error' => 'Lỗi lưu ảnh']);
    }
    exit;
}

// --- Xử lý lấy ảnh đã chỉnh sửa để hiển thị ---
if ($_SERVER['REQUEST_METHOD']==='GET' && isset($_GET['get_edited_image'])) {
    header('Content-Type: application/json; charset=utf-8');
    $sid = intval($_GET['survey_id']);
    
    // Kiểm tra quyền xem - CHO PHÉP GIÁM SÁT ĐƯỢC PHÂN CÔNG XEM ẢNH
    $checkPermission = $pdo->prepare("SELECT s.id_user, s.assigned_to FROM survey s WHERE s.id_survey=?");
    $checkPermission->execute([$sid]);
    $survey = $checkPermission->fetch(PDO::FETCH_ASSOC);
    
    if(!$survey) {
        echo json_encode(['success' => false, 'error' => 'Không tìm thấy khảo sát']);
        exit;
    }
    
    // Admin, người tạo, hoặc giám sát được phân công có thể xem
    $canView = ($effectiveRole == 1) || 
               ($survey['id_user'] == $idUser) || 
               ($effectiveRole == 3 && $survey['assigned_to'] == $idUser);
    
    if(!$canView) {
        echo json_encode(['success' => false, 'error' => 'Bạn không có quyền xem ảnh này']);
        exit;
    }
    
    // Lấy ảnh đã chỉnh sửa
    $stmt = $pdo->prepare("SELECT image, image_name FROM survey WHERE id_survey=?");
    $stmt->execute([$sid]);
    $imageData = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if($imageData && !empty($imageData['image'])) {
        $imageExtension = pathinfo($imageData['image_name'], PATHINFO_EXTENSION);
        $mimeType = $imageExtension === 'png' ? 'image/png' : 'image/jpeg';
        $base64Image = 'data:' . $mimeType . ';base64,' . base64_encode($imageData['image']);
        
        echo json_encode([
            'success' => true, 
            'image_data' => $base64Image,
            'image_name' => $imageData['image_name']
        ]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Không có ảnh đã chỉnh sửa']);
    }
    exit;
}

// --- Xử lý xuất Excel ---
if(isset($_GET['export_excel']) && $_GET['export_excel'] == '1') {
    
    $today = date("Y-m-d");
    $fromDate = $_GET['from'] ?? $today;
    $toDate   = $_GET['to'] ?? $today;
    $surveyorFilter = $_GET['surveyor'] ?? '';
    $completionFilter = $_GET['completion'] ?? '';
    $approvalFilter = $_GET['approval'] ?? '';
    $floorFilter = $_GET['floor'] ?? ''; // Thêm filter tầng cho giám sát
    
    $fromDate = date('Y-m-d', strtotime($fromDate));
    $toDate = date('Y-m-d', strtotime($toDate));
    
    $baseCondition = "s.is_deleted=0";
    if($effectiveRole != 3) {
        $baseCondition .= " AND s.status_option <> 'Không'";
    }
    $params = [];
    
    // SỬA LẠI: TẤT CẢ CÁC ROLE ĐỀU CÓ THỂ LỌC THEO NGÀY
    $baseCondition .= " AND DATE(s.created_at) BETWEEN :from AND :to";
    $params['from'] = $fromDate;
    $params['to'] = $toDate;
    
    // Thêm điều kiện lọc theo tầng (nếu có) - SỬA LẠI: ĐẢM BẢO ĐIỀU KIỆN NÀY ĐƯỢC ÁP DỤNG
    if(!empty($floorFilter)) {
        $baseCondition .= " AND f.name_floor = :floor";
        $params['floor'] = $floorFilter;
    }
    
    if($surveyorFilter && $idRole == 1) {
        $baseCondition .= " AND s.id_user = :surveyor";
        $params['surveyor'] = $surveyorFilter;
    }
    
    if ($approvalFilter == 'approved') {
        $baseCondition .= " AND s.approved = 1";
    }
    if ($approvalFilter == 'pending') {
        $baseCondition .= " AND (s.approved IS NULL OR s.approved = 0)";
    }
    if ($completionFilter == 'completed') {
        $baseCondition .= " AND s.final_approved = 1";
    }
    if ($completionFilter == 'pending') {
        $baseCondition .= " AND (s.final_approved IS NULL OR s.final_approved <> 1)";
    }
    
    // Debug: Kiểm tra các tham số
    error_log("Export Excel - Floor Filter: " . $floorFilter);
    error_log("Export Excel - From Date: " . $fromDate);
    error_log("Export Excel - To Date: " . $toDate);
    
    // SỬA LẠI CÁC CÂU QUERY - THÊM approved CHO TẤT CẢ CÁC ROLE
    if($effectiveRole == 1) {
        $sqlSurvey = "SELECT s.id_survey, f.name_floor, a.name_area, sec.name_section, 
            s.status_option, s.created_at, s.is_deleted, s.approved, s.final_approved, 
            s.id_user, s.assigned_to, s.deadline, s.completed_at1, s.repair_status,
            s.note1, s.note2, COALESCE(u.full_name, u.username) AS user_name,
            COALESCE(u2.full_name, u2.username) AS assigned_name,
            s.image, s.image_name
            FROM survey s
            LEFT JOIN floors f ON s.id_floor = f.id_floor
            LEFT JOIN areas a ON s.id_area = a.id_area
            LEFT JOIN sections sec ON s.id_section = sec.id_section
            LEFT JOIN users u ON s.id_user = u.id_user
            LEFT JOIN users u2 ON s.assigned_to = u2.id_user
            WHERE $baseCondition
            ORDER BY s.created_at DESC";
        $stmt = $pdo->prepare($sqlSurvey);
        $stmt->execute($params);
    } elseif($effectiveRole == 3) {
        $sqlSurvey = "SELECT s.id_survey, f.name_floor, a.name_area, sec.name_section, 
            s.status_option, s.created_at, s.is_deleted, s.approved, s.final_approved, 
            s.id_user, s.assigned_to, s.deadline, s.completed_at1, s.repair_status,
            s.note1, s.note2, COALESCE(u.full_name, u.username) AS user_name,
            COALESCE(u2.full_name, u2.username) AS assigned_name,
            s.image, s.image_name
            FROM survey s
            LEFT JOIN floors f ON s.id_floor = f.id_floor
            LEFT JOIN areas a ON s.id_area = a.id_area
            LEFT JOIN sections sec ON s.id_section = sec.id_section
            LEFT JOIN users u ON s.id_user = u.id_user
            LEFT JOIN users u2 ON s.assigned_to = u2.id_user
            WHERE (s.assigned_to = :supervisor_id) AND $baseCondition
            ORDER BY s.created_at DESC";
        $params['supervisor_id'] = $idUser;
        $stmt = $pdo->prepare($sqlSurvey);
        $stmt->execute($params);
    } else {
        // THÊM approved VÀO QUERY CHO USER THƯỜNG
        $sqlSurvey = "SELECT s.id_survey, f.name_floor, a.name_area, sec.name_section, 
            s.status_option, s.created_at, s.is_deleted, s.approved, s.final_approved, 
            s.id_user, s.assigned_to, s.deadline, s.completed_at1, s.repair_status,
            s.note1, s.note2, COALESCE(u.full_name, u.username) AS user_name,
            COALESCE(u2.full_name, u2.username) AS assigned_name,
            s.image, s.image_name
            FROM survey s
            LEFT JOIN floors f ON s.id_floor = f.id_floor
            LEFT JOIN areas a ON s.id_area = a.id_area
            LEFT JOIN sections sec ON s.id_section = sec.id_section
            LEFT JOIN users u ON s.id_user = u.id_user
            LEFT JOIN users u2 ON s.assigned_to = u2.id_user
            WHERE s.id_user = :id_user AND $baseCondition
            ORDER BY s.created_at DESC";
        $params['id_user'] = $idUser;
        $stmt = $pdo->prepare($sqlSurvey);
        $stmt->execute($params);
    }
    
    // Debug: Kiểm tra câu SQL và tham số
    error_log("SQL Query: " . $sqlSurvey);
    error_log("SQL Params: " . print_r($params, true));
    
    $surveys = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Debug: Kiểm tra số lượng bản ghi
    error_log("Number of records: " . count($surveys));
    
    $surveysByGroup = [];
    foreach($surveys as $row){
        $groupKey = $row['name_floor']."|".$row['name_area']."|".$row['user_name']."|".date("Y-m-d H:i", strtotime($row['created_at']));
        if(!isset($surveysByGroup[$groupKey])){
            $surveysByGroup[$groupKey] = [];
        }
        $surveysByGroup[$groupKey][] = $row;
    }
    
    // Tiếp tục phần tạo Excel...
    // Tạo file Excel bằng PhpSpreadsheet
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();

    // Tiêu đề cột
    $headers = [
        'STT', 'Tầng', 'Khu vực', 'Hạng mục', 'Tình trạng', 'Người khảo sát', 'Ngày khảo sát',
        'Ghi chú cho giám sát', 'Duyệt', 'Deadline', 'Ngày hoàn thành', 'So sánh',
        'Giám sát', 'Trạng thái sửa chữa', 'Ghi chú sau sửa chữa', 'Ảnh'
    ];

    $col = 'A';
    foreach ($headers as $header) {
        $sheet->setCellValue($col . '1', $header);
        $sheet->getStyle($col . '1')->getFont()->setBold(true);
        $sheet->getStyle($col . '1')->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FF009bab');
        $sheet->getStyle($col . '1')->getFont()->getColor()->setARGB('FFFFFFFF');
        $col++;
    }

    // Đặt độ rộng cột ảnh
    $sheet->getColumnDimension('P')->setWidth(25); 
    $rowNum = 2;
    $stt = 1;

    foreach($surveysByGroup as $groupKey => $groupSurveys){
        $sectionGroups = [];
        foreach($groupSurveys as $row) {
            $secKey = $row['name_section'];
            if (!isset($sectionGroups[$secKey])) {
                $sectionGroups[$secKey] = [
                    'statuses' => [],
                    'images' => [],
                    'rows' => [],
                    'first_row' => $row,
                    'approved' => $row['approved'] ?? 0, // THÊM ?? 0 ĐỂ TRÁNH UNDEFINED
                    'final_approved' => $row['final_approved'] ?? 0, // THÊM ?? 0
                    'note1' => $row['note1'] ?? '',
                    'deadline' => $row['deadline'] ?? '',
                    'completed_at1' => $row['completed_at1'] ?? '',
                    'repair_status' => $row['repair_status'] ?? '',
                    'note2' => $row['note2'] ?? '',
                    'assigned_name' => $row['assigned_name'] ?? '',
                    'user_name' => $row['user_name'] ?? '',
                    'name_floor' => $row['name_floor'] ?? '',
                    'name_area' => $row['name_area'] ?? '',
                    'created_at' => $row['created_at'] ?? '',
                ];
            }
            $sectionGroups[$secKey]['rows'][] = $row;
            if ($row['status_option'] != 'image' && !empty($row['status_option'])) {
                $sectionGroups[$secKey]['statuses'][] = $row['status_option'];
            }
            if (!empty($row['image'])) {
                $sectionGroups[$secKey]['images'][] = $row;
            }
        }
        
        foreach($sectionGroups as $secName => $secData){
            $row = $secData['first_row'];
            $statuses = array_unique($secData['statuses']);
            $statusStr = implode(', ', $statuses);
            $images = $secData['images'];

            // SỬA LẠI PHẦN NÀY ĐỂ TRÁNH UNDEFINED
            $approved_value = $secData['approved'] ?? 0;
            $approved_text = $approved_value == 1 ? 'Đã duyệt' : ($approved_value == 2 ? 'Từ chối' : 'Chưa duyệt');

            $comparison_text = '';
            if (!empty($secData['deadline']) && !empty($secData['completed_at1'])) {
                $deadline = strtotime($secData['deadline']);
                $completed_at = strtotime($secData['completed_at1']);
                $diff_days = round(($completed_at - $deadline) / (60 * 60 * 24));
                if ($diff_days > 0) {
                    $comparison_text = "Trễ {$diff_days} ngày";
                } elseif ($diff_days < 0) {
                    $comparison_text = "Sớm " . abs($diff_days) . " ngày";
                } else {
                    $comparison_text = "Đúng hạn";
                }
            } elseif (!empty($secData['deadline']) && empty($secData['completed_at1'])) {
                $deadline = strtotime($secData['deadline']);
                $today = strtotime(date('Y-m-d'));
                $diff_days = round(($today - $deadline) / (60 * 60 * 24));
                if ($diff_days > 0) {
                    $comparison_text = "Quá hạn {$diff_days} ngày";
                } else {
                    $comparison_text = "Còn " . abs($diff_days) . " ngày";
                }
            } else {
                $comparison_text = "Chưa có deadline";
            }

            // Ghi dữ liệu vào Excel - SỬA LẠI TẤT CẢ CÁC DÒNG ĐỂ DÙNG secData THAY VÌ row
            $sheet->setCellValue('A' . $rowNum, $stt);
            $sheet->setCellValue('B' . $rowNum, $secData['name_floor'] ?? '');
            $sheet->setCellValue('C' . $rowNum, $secData['name_area'] ?? '');
            $sheet->setCellValue('D' . $rowNum, $secName ?? '');
            $sheet->setCellValue('E' . $rowNum, $statusStr ?? '');
            $sheet->setCellValue('F' . $rowNum, $secData['user_name'] ?? '');
            $sheet->setCellValue('G' . $rowNum, $secData['created_at'] ? date('d/m/Y H:i', strtotime($secData['created_at'])) : '');
            $sheet->setCellValue('H' . $rowNum, $secData['note1'] ?? '');
            $sheet->setCellValue('I' . $rowNum, $approved_text);
            $sheet->setCellValue('J' . $rowNum, $secData['deadline'] ? date('d/m/Y', strtotime($secData['deadline'])) : '');
            $sheet->setCellValue('K' . $rowNum, $secData['completed_at1'] ? date('d/m/Y', strtotime($secData['completed_at1'])) : '');
            $sheet->setCellValue('L' . $rowNum, $comparison_text);
            $sheet->setCellValue('M' . $rowNum, $secData['assigned_name'] ?? '');
            $sheet->setCellValue('N' . $rowNum, $secData['repair_status'] ?? '');
            $sheet->setCellValue('O' . $rowNum, $secData['note2'] ?? '');

            // === XỬ LÝ ẢNH: DÙNG FILE TẠM + Drawing (KHÔNG DÙNG GD) ===
            if (!empty($images) && !empty($images[0]['image'])) {
                $imageData = $images[0]['image'];

                // Tạo thư mục tạm nếu chưa có
                $tempDir = __DIR__ . '/temp_images';
                if (!is_dir($tempDir)) {
                    mkdir($tempDir, 0755, true);
                }

                // Tạo file tạm
                $tempFile = $tempDir . '/survey_' . $rowNum . '_' . uniqid() . '.jpg';
                file_put_contents($tempFile, $imageData);

                // Kiểm tra file có tồn tại
                if (file_exists($tempFile)) {
                    // Tính kích thước ảnh trong Excel
                    list($originalWidth, $originalHeight) = getimagesize($tempFile);
                    $maxWidth = 160;
                    $maxHeight = 120;
                    $ratio = min($maxWidth / $originalWidth, $maxHeight / $originalHeight);
                    $newWidth = $originalWidth * $ratio;
                    $newHeight = $originalHeight * $ratio;

                    // Chiều cao dòng
                    $rowHeightInPoints = ($newHeight / 0.75) + 10;
                    $sheet->getRowDimension($rowNum)->setRowHeight($rowHeightInPoints);

                    // Dùng Drawing thay vì MemoryDrawing
                    $drawing = new \PhpOffice\PhpSpreadsheet\Worksheet\Drawing();
                    $drawing->setPath($tempFile);
                    $drawing->setHeight($newHeight);
                    $drawing->setWidth($newWidth);
                    $drawing->setCoordinates('P' . $rowNum);
                    $drawing->setOffsetX(5);
                    $drawing->setOffsetY(5);
                    $drawing->setWorksheet($sheet);

                    // Đánh dấu để xóa sau
                    $_SESSION['temp_excel_images'][] = $tempFile;
                } else {
                    $sheet->setCellValue('P' . $rowNum, 'Lỗi tải ảnh');
                    $sheet->getRowDimension($rowNum)->setRowHeight(20);
                }
            } else {
                $sheet->setCellValue('P' . $rowNum, 'Không có ảnh');
                $sheet->getRowDimension($rowNum)->setRowHeight(20);
            }

            $rowNum++;
            $stt++;
        }
    }

    // Tự động điều chỉnh độ rộng cột (trừ cột ảnh)
    foreach (range('A', 'O') as $col) {
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }

    // Xuất file
    $writer = new Xlsx($spreadsheet);
    $filename = "khảo_sát_" . date('Y-m-d') . ".xlsx";

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="' . $filename . '"');
    header('Cache-Control: max-age=0');

    $writer->save('php://output');
    exit;
}
// === DỌN DẸP FILE TẠM SAU KHI XUẤT ===
register_shutdown_function(function() {
    if (!empty($_SESSION['temp_excel_images'])) {
        foreach ($_SESSION['temp_excel_images'] as $file) {
            if (file_exists($file)) {
                @unlink($file);
            }
        }
        unset($_SESSION['temp_excel_images']);
    }

    // Xóa thư mục temp nếu rỗng
    $tempDir = __DIR__ . '/temp_images';
    if (is_dir($tempDir)) {
        $files = glob($tempDir . '/*');
        if (empty($files)) {
            @rmdir($tempDir);
        }
    }
});
// --- Xử lý thêm/sửa người dùng ---
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['user_form'])){
    $editId = $_POST['edit_id'] ?? null;
    
    if($editId && $editId != $idUser && $idRole != 1){
        die("Bạn chỉ có thể sửa tài khoản của chính mình!");
    }
    
    if(!$editId && $idRole != 1){
        die("Bạn không có quyền thêm người dùng mới!");
    }
    
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $fullname = trim($_POST['fullname'] ?? '');
    $idRoleUser = $idRole;
    
    if($idRole == 1){
        $idRoleUser = intval($_POST['id_role'] ?? 2);
    }
    
    if(empty($username)){
        die("Tên đăng nhập không được để trống");
    }
    
    try {
        if($editId){
            if(!empty($password)){
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                if($idRole == 1){
                    $stmt = $pdo->prepare("UPDATE users SET username=?, password=?, full_name=?, id_role=? WHERE id_user=?");
                    $stmt->execute([$username, $hashedPassword, $fullname, $idRoleUser, $editId]);
                } else {
                    $stmt = $pdo->prepare("UPDATE users SET username=?, password=?, full_name=? WHERE id_user=?");
                    $stmt->execute([$username, $hashedPassword, $fullname, $editId]);
                }
            } else {
                if($idRole == 1){
                    $stmt = $pdo->prepare("UPDATE users SET username=?, full_name=?, id_role=? WHERE id_user=?");
                    $stmt->execute([$username, $fullname, $idRoleUser, $editId]);
                } else {
                    $stmt = $pdo->prepare("UPDATE users SET username=?, full_name=? WHERE id_user=?");
                    $stmt->execute([$username, $fullname, $editId]);
                }
            }
            $message = "Cập nhật người dùng thành công!";
        } else {
            if(empty($password)){
                die("Mật khẩu không được để trống khi thêm mới");
            }
            
            $check = $pdo->prepare("SELECT id_user FROM users WHERE username=?");
            $check->execute([$username]);
            if($check->fetch()){
                die("Tên đăng nhập đã tồn tại");
            }
            
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("INSERT INTO users (username, password, full_name, id_role, status) VALUES (?, ?, ?, ?, 1)");
            $stmt->execute([$username, $hashedPassword, $fullname, $idRoleUser]);
            $message = "Thêm người dùng thành công!";
        }
        
        echo "<script>alert('$message'); window.location.href = window.location.href.split('?')[0];</script>";
        exit;
        
    } catch(Exception $e){
        die("Lỗi: " . $e->getMessage());
    }
}

// --- Xử lý quản lý lịch phân công ---
if($idRole==1 && $_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['schedule_form'])){
    try {
        $pdo->prepare("DELETE FROM schedule WHERE assigned_date IS NULL")->execute();
        
        if(isset($_POST['schedule_matrix'])){
            $stmt = $pdo->prepare("INSERT INTO schedule (id_user, id_floor, id_area, assigned_date) VALUES (?, ?, ?, NULL)");
            
            foreach($_POST['schedule_matrix'] as $userId => $floors){
                foreach($floors as $floorId => $areas){
                    foreach($areas as $areaId => $value){
                        if($value == 'on'){
                            $stmt->execute([$userId, $floorId, $areaId]);
                        }
                    }
                }
            }
        }
        
        $message = "Lưu lịch phân công thành công!";
        echo "<script>alert('$message');</script>";
        
    } catch(Exception $e){
        die("Lỗi lưu lịch: " . $e->getMessage());
    }
}

// --- Xử lý upload nhiều ảnh sau ---
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['after_image_id']) && isset($_FILES['after_image'])) {
    header('Content-Type: application/json; charset=utf-8');
    $sid = intval($_POST['after_image_id']);
    
    $checkPermission = $pdo->prepare("SELECT assigned_to FROM survey WHERE id_survey=?");
    $checkPermission->execute([$sid]);
    $survey = $checkPermission->fetch(PDO::FETCH_ASSOC);
    
    if($effectiveRole != 1 && ($effectiveRole != 3 || $survey['assigned_to'] != $idUser)) {
        echo json_encode(['success' => false, 'error' => 'Bạn không có quyền thực hiện hành động này']);
        exit;
    }
    
    $uploadedImages = [];
    foreach($_FILES['after_image']['tmp_name'] as $key => $tmp_name) {
        if($_FILES['after_image']['error'][$key] === UPLOAD_ERR_OK) {
            $imgData = file_get_contents($tmp_name);
            $imgName = $_FILES['after_image']['name'][$key];
            $uploadedImages[] = ['data' => base64_encode($imgData), 'name' => $imgName, 'upload_time' => date('Y-m-d H:i:s')];
        }
    }
    
    if(!empty($uploadedImages)) {
        $stmt = $pdo->prepare("SELECT after_image FROM survey WHERE id_survey=?");
        $stmt->execute([$sid]);
        $existingImages = $stmt->fetchColumn();
        $imagesArray = [];
        
        if($existingImages) {
            $imagesArray = json_decode($existingImages, true) ?: [];
        }
        
        foreach($uploadedImages as $newImage) {
            $imagesArray[] = $newImage;
        }
        
        $stmt = $pdo->prepare("UPDATE survey SET after_image=? WHERE id_survey=?");
        $success = $stmt->execute([json_encode($imagesArray), $sid]);
        
        if ($success) {
            echo json_encode([
                'success' => true, 
                'message' => 'Upload thành công ' . count($uploadedImages) . ' ảnh!',
                'updated_images' => $imagesArray
            ]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Lỗi lưu ảnh']);
        }
    } else {
        echo json_encode(['success' => false, 'error' => 'Không có ảnh nào được upload']);
    }
    exit;
}

// --- Xử lý xóa ảnh sau ---
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['delete_after_image'])) {
    header('Content-Type: application/json; charset=utf-8');
    $sid = intval($_POST['survey_id']);
    $imageIndex = intval($_POST['image_index']);
    
    $checkPermission = $pdo->prepare("SELECT assigned_to FROM survey WHERE id_survey=?");
    $checkPermission->execute([$sid]);
    $survey = $checkPermission->fetch(PDO::FETCH_ASSOC);
    
    if($effectiveRole != 1 && ($effectiveRole != 3 || $survey['assigned_to'] != $idUser)) {
        echo json_encode(['error' => 'Bạn không có quyền thực hiện hành động này']);
        exit;
    }
    
    $stmt = $pdo->prepare("SELECT after_image FROM survey WHERE id_survey=?");
    $stmt->execute([$sid]);
    $existingImages = $stmt->fetchColumn();
    
    if($existingImages) {
        $imagesArray = json_decode($existingImages, true) ?: [];
        if(isset($imagesArray[$imageIndex])) {
            array_splice($imagesArray, $imageIndex, 1);
            $stmt = $pdo->prepare("UPDATE survey SET after_image=? WHERE id_survey=?");
            $success = $stmt->execute([json_encode($imagesArray), $sid]);
            
            if ($success) {
                echo json_encode(['success'=>true, 'updated_images' => $imagesArray]);
            } else {
                echo json_encode(['success'=>false, 'error' => 'Lỗi xóa ảnh']);
            }
        } else {
            echo json_encode(['success'=>false, 'error' => 'Ảnh không tồn tại']);
        }
    } else {
        echo json_encode(['success'=>false, 'error' => 'Không có ảnh để xóa']);
    }
    exit;
}
// --- Xử lý PHÂN CÔNG RIÊNG ---
if ($idRole==1 && $_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['assign_id'])) {
    try {
        $fid = intval($_POST['assign_id']);
        $deadline = $_POST['deadline'] ?? null;
        $assigned = $_POST['assigned_to'] ?? null;
        
        if (empty($fid) || $fid <= 0) {
            throw new Exception("ID khảo sát không hợp lệ: $fid");
        }
        
        if (empty($assigned)) {
            throw new Exception("Vui lòng chọn người giám sát");
        }
        
        if (empty($deadline)) {
            throw new Exception("Vui lòng chọn deadline");
        }
        
        // Tìm tất cả các khảo sát trong cùng nhóm
        $check = $pdo->prepare("
            SELECT s.id_survey, s.id_floor, s.id_area, s.id_section, s.id_user, 
                   s.created_at, s.approved 
            FROM survey s 
            WHERE s.id_survey = ?
        ");
        $check->execute([$fid]);
        $currentSurvey = $check->fetch(PDO::FETCH_ASSOC);
        
        if (!$currentSurvey) {
            throw new Exception("Không tìm thấy khảo sát với ID: $fid");
        }
        
        if ($currentSurvey['approved'] != 1) {
            throw new Exception("Chưa duyệt lần 1, không thể phân công");
        }
        
        // Lấy tất cả khảo sát trong cùng nhóm (cùng floor, area, user, và thời gian tạo ± 1 phút)
        $groupTime = date("Y-m-d H:i", strtotime($currentSurvey['created_at']));
        
        $getGroupSurveys = $pdo->prepare("
            SELECT id_survey, approved 
            FROM survey 
            WHERE id_floor = ? 
              AND id_area = ? 
              AND id_user = ? 
              AND DATE_FORMAT(created_at, '%Y-%m-%d %H:%i') = ?
              AND status_option <> 'Không'
              AND is_deleted = 0
        ");
        $getGroupSurveys->execute([
            $currentSurvey['id_floor'], 
            $currentSurvey['id_area'], 
            $currentSurvey['id_user'], 
            $groupTime
        ]);
        $groupSurveys = $getGroupSurveys->fetchAll(PDO::FETCH_ASSOC);
        
        // Kiểm tra người giám sát
        $checkUser = $pdo->prepare("SELECT id_user, COALESCE(full_name, username) AS username FROM users WHERE id_user=? AND id_role=3 AND status=1");
        $checkUser->execute([$assigned]);
        $user = $checkUser->fetch(PDO::FETCH_ASSOC);
        
        if (!$user) {
            throw new Exception("Người giám sát không tồn tại hoặc không có quyền hợp lệ");
        }
        
        // Phân công cho tất cả khảo sát trong nhóm
        $assignedSurveys = [];
        $stmt = $pdo->prepare("UPDATE survey SET deadline=?, assigned_to=? WHERE id_survey=?");
        
        foreach($groupSurveys as $survey) {
            if ($survey['approved'] == 1) { // Chỉ phân công những cái đã duyệt
                $result = $stmt->execute([$deadline, $assigned, $survey['id_survey']]);
                if ($result) {
                    $assignedSurveys[] = $survey['id_survey'];
                }
            }
        }
        
        if (empty($assignedSurveys)) {
            throw new Exception("Không có khảo sát nào được phân công");
        }
        
        $assignedName = $user['username'];
        
        echo json_encode([
            'success'=>true,
            'deadline'=>$deadline,
            'assigned_name'=>$assignedName,
            'assigned_surveys' => $assignedSurveys,
            'message' => 'Đã phân công cho ' . count($assignedSurveys) . ' khảo sát trong nhóm'
        ]);
        exit;
        
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
        exit;
    }
}
// --- Xử lý duyệt + review (Admin) cùng note1 ---
if($idRole==1 && $_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['approve_id'], $_POST['action'])){
    $sid = intval($_POST['approve_id']);
    $note1 = $_POST['note1'] ?? '';
    $approvedValue = ($_POST['action'] == 'approve1') ? 1 : 2;

    // Chỉ duyệt một khảo sát duy nhất, không duyệt cả nhóm
    if($_POST['action']=='approve1' || $_POST['action']=='reject1'){
        $stmt = $pdo->prepare("
            UPDATE survey 
            SET approved = ?, note1 = ? 
            WHERE id_survey = ?
        ");
        $stmt->execute([$approvedValue, $note1, $sid]);
        
        // Lấy thông tin sau khi cập nhật
        $stmt = $pdo->prepare("SELECT s.*, COALESCE(u2.full_name, u2.username) AS assigned_name FROM survey s LEFT JOIN users u2 ON s.assigned_to = u2.id_user WHERE s.id_survey=?");
        $stmt->execute([$sid]);
        $survey = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Lấy thông tin giám sát để tạo HTML
        $supervisors = $pdo->query("SELECT id_user, COALESCE(full_name, username) AS username FROM users WHERE id_role=3 AND status=1")->fetchAll(PDO::FETCH_ASSOC);
        
        // Tạo HTML phân công chỉ cho khảo sát này
        $html = '';
        if($survey['approved'] == 1 && $survey['final_approved'] != 1) {
            if(!empty($survey['deadline']) || !empty($survey['assigned_to'])) {
                $html .= '<div class="assigned-info">';
                $html .= '<span><strong>Deadline:</strong> '.htmlspecialchars($survey['deadline'] ?? '-').'</span>';
                $html .= '<span><strong>Giám sát:</strong> '.htmlspecialchars($survey['assigned_name'] ?? '-').'</span>';
                $html .= '</div>';
            }
            
            $html .= '<div style="background: #f8fafc; padding: 10px; border-radius: 6px; border: 1px solid #e2e8f0;">';
            $html .= '<label style="display: block; margin-bottom: 5px; font-size: 12px; font-weight: bold;">Deadline:</label>';
            $html .= '<input type="date" class="deadline-input" data-id="'.$sid.'" value="'.($survey['deadline'] ?? '').'" style="width: 100%;">';
            
            $html .= '<label style="display: block; margin: 10px 0 5px 0; font-size: 12px; font-weight: bold;">Giám sát:</label>';
            $html .= '<select class="assign-input" data-id="'.$sid.'" style="width: 100%;">';
            $html .= '<option value="">-- Chọn giám sát --</option>';
            foreach($supervisors as $sup) {
                $selected = ($sup['id_user'] == $survey['assigned_to']) ? 'selected' : '';
                $html .= '<option value="'.$sup['id_user'].'" '.$selected.'>'.htmlspecialchars($sup['username']).'</option>';
            }
            $html .= '</select>';
            
            $html .= '<button class="assign-btn" data-id="'.$sid.'" style="width: 100%; margin-top: 10px;">';
            $html .= 'Phân công';
            $html .= '</button>';
            $html .= '</div>';
        } else {
            $html .= '<div class="assigned-info">';
            $html .= '<span><strong>Deadline:</strong> '.htmlspecialchars($survey['deadline'] ?? '-').'</span>';
            $html .= '<span><strong>Giám sát:</strong> '.htmlspecialchars($survey['assigned_name'] ?? '-').'</span>';
            $html .= '</div>';
        }
        
        echo json_encode([
            'status' => $approvedValue,
            'assign_html' => $html,
            'survey_id' => $sid
        ]); 
        exit;
    }
}

// --- Hàm tạo HTML cho cột phân công ---
function generateAssignColumnHTML($surveyId, $pdo) {
    $stmt = $pdo->prepare("SELECT s.*, COALESCE(u2.full_name, u2.username) AS assigned_name 
                        FROM survey s 
                        LEFT JOIN users u2 ON s.assigned_to = u2.id_user 
                        WHERE s.id_survey=?");
    $stmt->execute([$surveyId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $supervisors = $pdo->query("SELECT id_user, COALESCE(full_name, username) AS username FROM users WHERE id_role=3 AND status=1")->fetchAll(PDO::FETCH_ASSOC);
    
    $html = '';
    if($row['approved']==1 && $row['final_approved']!=1) {
        if(!empty($row['deadline']) || !empty($row['assigned_to'])) {
            $html .= '<div class="assigned-info">';
            $html .= '<span><strong>Deadline:</strong> '.htmlspecialchars($row['deadline'] ?? '-').'</span>';
            $html .= '<span><strong>Giám sát:</strong> '.htmlspecialchars($row['assigned_name'] ?? '-').'</span>';
            $html .= '</div>';
        }
        
        $html .= '<div style="background: #f8fafc; padding: 10px; border-radius: 6px; border: 1px solid #e2e8f0;">';
        $html .= '<label style="display: block; margin-bottom: 5px; font-size: 12px; font-weight: bold;">Deadline:</label>';
        $html .= '<input type="date" class="deadline-input" data-id="'.$surveyId.'" value="'.($row['deadline'] ?? '').'" style="width: 100%;">';
        
        $html .= '<label style="display: block; margin: 10px 0 5px 0; font-size: 12px; font-weight: bold;">Giám sát:</label>';
        $html .= '<select class="assign-input" data-id="'.$surveyId.'" style="width: 100%;">';
        $html .= '<option value="">-- Chọn giám sát --</option>';
        foreach($supervisors as $sup) {
            $selected = ($sup['id_user'] == $row['assigned_to']) ? 'selected' : '';
            $html .= '<option value="'.$sup['id_user'].'" '.$selected.'>'.htmlspecialchars($sup['username']).'</option>';
        }
        $html .= '</select>';
        
        $html .= '<button class="assign-btn" data-id="'.$surveyId.'" style="width: 100%; margin-top: 10px;">';
        $html .= 'Phân công';
        $html .= '</button>';
        $html .= '</div>';
    } else {
        $html .= '<div class="assigned-info">';
        $html .= '<span><strong>Deadline:</strong> '.htmlspecialchars($row['deadline'] ?? '-').'</span>';
        $html .= '<span><strong>Giám sát:</strong> '.htmlspecialchars($row['assigned_name'] ?? '-').'</span>';
        $html .= '</div>';
    }
    
    return $html;
}

// --- Xử lý duyệt + review (Admin) cùng note ---
if ($idRole==1 && $_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['final_approve_id'], $_POST['action'])) {
    $fid = intval($_POST['final_approve_id']);
    $deadline = $_POST['deadline'] ?? null;
    $assigned = $_POST['assigned_to'] ?? null;
    $note2    = $_POST['note2'] ?? null;
    
    $check = $pdo->prepare("SELECT approved FROM survey WHERE id_survey=?");
    $check->execute([$fid]);
    $approvedStatus = $check->fetchColumn();
    if ($approvedStatus != 1) {
        echo json_encode(['error'=>"Chưa duyệt lần 1, không thể duyệt lần 2"]);
        exit;
    }
    
    if ($_POST['action']=='final_approve') {
        $status   = $_POST['repair_status'] ?? null;
        $deadline = !empty($_POST['deadline']) ? date('Y-m-d', strtotime($_POST['deadline'])) : null;
        $stmt = $pdo->prepare("UPDATE survey 
            SET final_approved=1, deadline=?, repair_status=?, assigned_to=?, note2=? 
            WHERE id_survey=?");
        $stmt->execute([$deadline, $status, $assigned, $note2, $fid]);
        echo json_encode([
            'final_status'=>1,
            'deadline'=>$deadline,
            'repair_status'=>$status,
            'assigned_to'=>$assigned,
            'note2'=>$note2
        ]);
        exit;
    } elseif ($_POST['action']=='final_reject') {
        $stmt = $pdo->prepare("UPDATE survey SET final_approved=2, note2=? WHERE id_survey=?");
        $stmt->execute([$note2, $fid]);
        echo json_encode(['final_status'=>2, 'note2'=>$note2]);
        exit;
    }
}

// --- Xử lý ghi chú 1 ---
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['note1_id'])) {
    $nid = intval($_POST['note1_id']);
    $note1 = $_POST['note1'] ?? '';
    $stmt = $pdo->prepare("UPDATE survey SET note1=? WHERE id_survey=?");
    $stmt->execute([$note1, $nid]);
}

// --- Xử lý ghi chú 2 ---
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['note2_id'])) {
    $nid = intval($_POST['note2_id']);
    $note2 = $_POST['note2'] ?? '';
    $stmt = $pdo->prepare("UPDATE survey SET note2=? WHERE id_survey=?");
    $stmt->execute([$note2, $nid]);
}

// --- Xử lý CẬP NHẬT TRẠNG THÁI SỬA CHỮA ---
if (($effectiveRole==1 || $effectiveRole==3) && $_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['update_repair_status'])) {
    $repairId = intval($_POST['update_repair_status']);
    $repairStatus = $_POST['repair_status'] ?? "Chưa sửa";
    $note2 = $_POST['note2'] ?? null;
    $completedAt = $_POST['completed_at'] ?? null;
    
    if($effectiveRole == 3) {
        $checkPermission = $pdo->prepare("SELECT assigned_to FROM survey WHERE id_survey=?");
        $checkPermission->execute([$repairId]);
        $survey = $checkPermission->fetch(PDO::FETCH_ASSOC);
        
        if($survey['assigned_to'] != $idUser) {
            echo json_encode(['error' => 'Bạn không có quyền cập nhật công việc này']);
            exit;
        }
    }
    
    $stmt = $pdo->prepare("UPDATE survey SET repair_status=?, note2=?, completed_at1=? WHERE id_survey=?");
    $stmt->execute([$repairStatus, $note2, $completedAt, $repairId]);
    
    echo json_encode(['success'=>true]);
    exit;
}

// --- Xử lý HOÀN THÀNH CÔNG VIỆC với chuyển ảnh sau thành ảnh trước ---
if (($effectiveRole==3) && $_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['complete_repair'])) {
    $completeId = intval($_POST['complete_repair']);
    $repairStatus = $_POST['repair_status'] ?? "Đã sửa";
    $note2 = $_POST['note2'] ?? null;
    $completedAt = $_POST['completed_at'] ?? date('Y-m-d H:i:s');
    
    if($effectiveRole == 3) {
        $checkPermission = $pdo->prepare("SELECT assigned_to FROM survey WHERE id_survey=?");
        $checkPermission->execute([$completeId]);
        $survey = $checkPermission->fetch(PDO::FETCH_ASSOC);
        
        if($survey['assigned_to'] != $idUser) {
            echo json_encode(['error' => 'Bạn không có quyền hoàn thành công việc này']);
            exit;
        }
    }
    
    $stmt = $pdo->prepare("SELECT after_image FROM survey WHERE id_survey=?");
    $stmt->execute([$completeId]);
    $afterImageData = $stmt->fetchColumn();
    
    if (!empty($afterImageData)) {
        $afterImages = json_decode($afterImageData, true);
        if (!empty($afterImages) && count($afterImages) > 0) {
            $firstAfterImage = $afterImages[0];
            $imageData = base64_decode($firstAfterImage['data']);
            $imageName = "after_" . $firstAfterImage['name'];
            
            $updateStmt = $pdo->prepare("UPDATE survey SET image=?, image_name=?, final_approved=1, repair_status=?, note2=?, completed_at1=? WHERE id_survey=?");
            $updateStmt->execute([$imageData, $imageName, $repairStatus, $note2, $completedAt, $completeId]);
            
            echo json_encode(['success'=>true, 'completed_at' => $completedAt]);
            exit;
        }
    }
    
    $stmt = $pdo->prepare("UPDATE survey SET final_approved=1, repair_status=?, note2=?, completed_at1=? WHERE id_survey=?");
    $stmt->execute([$repairStatus, $note2, $completedAt, $completeId]);
    
    echo json_encode(['success'=>true, 'completed_at' => $completedAt]);
    exit;
}

// --- Xử lý xóa nhóm ---
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['delete_group'])){
    $groupKey = $_POST['delete_group'];
    [$floor, $area, $userName, $timeKey] = explode("|", $groupKey);

    $sqlIds = "SELECT s.id_survey, s.id_user, s.approved
            FROM survey s
            LEFT JOIN floors f ON s.id_floor = f.id_floor
            LEFT JOIN areas a ON s.id_area = a.id_area
            LEFT JOIN users u ON s.id_user = u.id_user
            WHERE f.name_floor=? AND a.name_area=? AND COALESCE(u.full_name, u.username)=? 
                AND DATE_FORMAT(s.created_at, '%Y-%m-%d %H:%i')=? AND s.status_option <> 'Không'";
    $stmt = $pdo->prepare($sqlIds);
    $stmt->execute([$floor, $area, $userName, $timeKey]);
    $resIds = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $idsToDelete = [];
    foreach($resIds as $r){
        if($r['approved']==0 && ($idRole==1 || $r['id_user']==$idUser)){
            $idsToDelete[] = $r['id_survey'];
        }
    }
    if(!empty($idsToDelete)){
        $inQuery = implode(',', array_fill(0, count($idsToDelete), '?'));
        $stmt = $pdo->prepare("UPDATE survey SET is_deleted=1 WHERE id_survey IN ($inQuery)");
        $stmt->execute($idsToDelete);
    }
}

// --- Xử lý toggle trạng thái user (Admin) ---
if($idRole==1 && isset($_GET['toggle_status'])){
    $toggleId = intval($_GET['toggle_status']);
    $stmt = $pdo->prepare("UPDATE users SET status = 1 - status WHERE id_user=?");
    $stmt->execute([$toggleId]);
    header("Location: ".$_SERVER['PHP_SELF']);
    exit;
}

// --- Xử lý lọc ---
// Mặc định: chỉ lấy dữ liệu của ngày hôm nay
$today = date("Y-m-d");
$fromDate = $_GET['from'] ?? $today;
$toDate   = $_GET['to'] ?? $today;
$surveyorFilter = $_GET['surveyor'] ?? '';
$completionFilter = $_GET['completion'] ?? '';
$approvalFilter = $_GET['approval'] ?? '';
$floorFilter = $_GET['floor'] ?? ''; // Thêm filter tầng cho giám sát

// SỬA LẠI: TẤT CẢ CÁC ROLE ĐỀU CÓ LỌC THEO NGÀY
$baseCondition = "s.is_deleted=0 AND s.status_option <> 'Không'";
$params = [];

// THÊM ĐIỀU KIỆN LỌC NGÀY CHO TẤT CẢ ROLE
$baseCondition .= " AND DATE(s.created_at) BETWEEN :from AND :to";
$params['from'] = $fromDate;
$params['to'] = $toDate;

// Thêm điều kiện lọc theo tầng (nếu có)
if(!empty($floorFilter)) {
    $baseCondition .= " AND f.name_floor = :floor";
    $params['floor'] = $floorFilter;
}

if($surveyorFilter && $idRole == 1) {
    $baseCondition .= " AND s.id_user = :surveyor";
    $params['surveyor'] = $surveyorFilter;
}

if ($approvalFilter == 'approved' && $idRole == 1) {
    $baseCondition .= " AND s.approved = 1";
}
if ($approvalFilter == 'pending' && $idRole == 1) {
    $baseCondition .= " AND (s.approved IS NULL OR s.approved = 0)";
}
if ($completionFilter == 'completed') {
    $baseCondition .= " AND s.final_approved = 1";
}
if ($completionFilter == 'pending') {
    $baseCondition .= " AND (s.final_approved IS NULL OR s.final_approved <> 1)";
}

// --- Lấy khảo sát --
if($effectiveRole == 1){
    $sqlSurvey = "SELECT s.id_survey, f.name_floor, a.name_area, sec.name_section, 
    s.status_option, s.image, s.image_name, s.created_at,  
    s.is_deleted, s.review, s.approved, s.final_approved, 
    s.id_user, s.assigned_to, s.deadline,s.completed_at1,
    s.after_image, s.repair_status, 
    s.note1, s.note2,
    COALESCE(u.full_name, u.username) AS user_name,
    COALESCE(u2.full_name, u2.username) AS assigned_name
            FROM survey s
            LEFT JOIN floors f ON s.id_floor = f.id_floor
            LEFT JOIN areas a ON s.id_area = a.id_area
            LEFT JOIN sections sec ON s.id_section = sec.id_section
            LEFT JOIN users u ON s.id_user = u.id_user
            LEFT JOIN users u2 ON s.assigned_to = u2.id_user
            WHERE $baseCondition
            ORDER BY s.created_at DESC";

    $stmt = $pdo->prepare($sqlSurvey);
    $stmt->execute($params);
} elseif($effectiveRole == 3){
    // SỬA LẠI: GIÁM SÁT CHỈ XEM KHẢO SÁT ĐƯỢC PHÂN CÔNG
    $sqlSurvey = "SELECT s.id_survey, f.name_floor, a.name_area, sec.name_section, 
    s.status_option, s.image, s.image_name, s.created_at,  
    s.is_deleted, s.review, s.approved, s.final_approved, 
    s.id_user, s.assigned_to, s.deadline,s.completed_at1,
    s.after_image, s.repair_status,
    s.note1, s.note2,
    COALESCE(u.full_name, u.username) AS user_name,
    COALESCE(u2.full_name, u2.username) AS assigned_name
                FROM survey s
                LEFT JOIN floors f ON s.id_floor = f.id_floor
                LEFT JOIN areas a ON s.id_area = a.id_area
                LEFT JOIN sections sec ON s.id_section = sec.id_section
                LEFT JOIN users u ON s.id_user = u.id_user
                LEFT JOIN users u2 ON s.assigned_to = u2.id_user
                WHERE s.assigned_to = :supervisor_id AND $baseCondition
                ORDER BY s.created_at DESC";
    $params['supervisor_id'] = $idUser;
    $stmt = $pdo->prepare($sqlSurvey);
    $stmt->execute($params);
} else {
    $sqlSurvey = "SELECT s.id_survey, f.name_floor, a.name_area, sec.name_section, 
                        s.status_option, s.image, s.image_name, s.created_at,  
                        s.is_deleted, s.review, s.approved, s.final_approved, 
                        s.id_user, s.assigned_to,
                        s.deadline, s.completed_at1,
                        s.after_image, s.repair_status,
                        s.note1, s.note2,
                        COALESCE(u.full_name, u.username) AS user_name,
                        COALESCE(u2.full_name, u2.username) AS assigned_name
                FROM survey s
                LEFT JOIN floors f ON s.id_floor = f.id_floor
                LEFT JOIN areas a ON s.id_area = a.id_area
                LEFT JOIN sections sec ON s.id_section = sec.id_section
                LEFT JOIN users u ON s.id_user = u.id_user
                LEFT JOIN users u2 ON s.assigned_to = u2.id_user
                WHERE s.id_user = :id_user AND $baseCondition
                ORDER BY s.created_at DESC";
    $params['id_user'] = $idUser;
    $stmt = $pdo->prepare($sqlSurvey);
    $stmt->execute($params);
}

$surveys = $stmt->fetchAll(PDO::FETCH_ASSOC);
$surveysByGroup = [];
foreach($surveys as $row){
    $groupKey = $row['name_floor']."|".$row['name_area']."|".$row['user_name']."|".date("Y-m-d H:i", strtotime($row['created_at']));
    $surveysByGroup[$groupKey][] = $row;
}

$surveyors = $pdo->query("SELECT id_user, COALESCE(full_name, username) AS username FROM users WHERE id_role IN (2,3) AND status=1 ORDER BY username")->fetchAll(PDO::FETCH_ASSOC);
$supervisors = $pdo->query("SELECT id_user, COALESCE(full_name, username) AS username FROM users WHERE id_role=3 AND status=1")->fetchAll(PDO::FETCH_ASSOC);

$roles = [];
$resRole = $pdo->query("SELECT * FROM roles")->fetchAll(PDO::FETCH_ASSOC);
foreach($resRole as $r) $roles[$r['id_role']] = $r['name_role'];

if($idRole==1){
    $resUser = $pdo->query("SELECT u.id_user, u.username, u.full_name, u.created_at, u.id_role, u.status, r.name_role 
                            FROM users u 
                            LEFT JOIN roles r ON u.id_role = r.id_role
                            ORDER BY u.created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
} else {
    $stmt = $pdo->prepare("SELECT u.id_user, u.username, u.full_name, u.created_at, u.id_role, u.status, r.name_role 
                            FROM users u 
                            LEFT JOIN roles r ON u.id_role = r.id_role
                            WHERE u.id_user = ?");
    $stmt->execute([$idUser]);
    $resUser = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$scheduleData = [];
if($idRole==1){
    $schedule = $pdo->query("SELECT s.id_user, s.id_floor, s.id_area, COALESCE(u.full_name, u.username) AS username, f.name_floor, a.name_area 
                            FROM schedule s
                            LEFT JOIN users u ON s.id_user = u.id_user
                            LEFT JOIN floors f ON s.id_floor = f.id_floor
                            LEFT JOIN areas a ON s.id_area = a.id_area")->fetchAll(PDO::FETCH_ASSOC);
    
    foreach($schedule as $s){
        $scheduleData[$s['id_user']][$s['id_floor']][$s['id_area']] = true;
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>QUẢN LÝ</title>
<style>
*{box-sizing:border-box;margin:0;padding:0;}
body{font-family:'Inter',sans-serif;background:#ffff;color:#111;line-height:1.4;}
h1,h2{margin-bottom:16px;color:#009bab;text-align:center;}
a{text-decoration:none;}
header{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;padding:10px 20px;background:#fff;box-shadow:0 2px 6px rgba(0,0,0,0.05);}
.logo img{width:150px;height:auto;}
.logout-btn{padding:6px 14px;background:#ef4444;color:#fff;border-radius:6px;font-weight:600;}
nav{background:#fff;padding:10px;display:flex;gap:10px;flex-wrap:wrap;justify-content:center;box-shadow:0 2px 6px rgba(247, 244, 244, 0.05);}
nav button{padding:8px 16px;border:none;border-radius:8px;background:#009bab;color:#fff;font-weight:600;cursor:pointer;transition:0.3s;}
nav button.active{background: #18191aff;}
section{padding:20px; display:none;}
section.active{display:block;}
.filter-form{margin:10px 0;padding:12px;background:#fff;border-radius:10px;box-shadow:0 2px 8px rgba(235, 231, 231, 0.05);display:flex;flex-wrap:wrap;gap:10px;justify-content:center;}
.filter-form label{display:flex;flex-direction:column;font-weight:500;font-size:14px;flex: 0 0 140px;}
.filter-form label.surveyor-label {flex: 0 0 180px;}
.filter-form input, .filter-form select {
    padding: 8px;
    border: 1px solid #ccc;
    border-radius: 6px;
    width: 108%;
}.filter-form button {
    position: relative;
    padding: 0px 16px;
    top: 19px;
    background: #009bab;
    color: #fff;
    border: none;
    height: 35px;
    border-radius: 6px;
    cursor: pointer;
    font-weight: 600;
}table{border-collapse:collapse;width:100%;background:#fff;box-shadow:0 4px 12px rgba(252, 248, 248, 0.05);}
th,td{padding:10px;border:1px solid #ddd;text-align:left;font-size:14px;word-break:break-word;}
th{background:#009bab;color:#fff;font-weight:600;}

#schedule .schedule-table th,
#schedule .schedule-table td {
    white-space: nowrap;      
    word-break: keep-all;     
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 180px;
    position: relative;
}
#schedule .schedule-table th[title]:hover::after,
#schedule .schedule-table td[title]:hover::after {
    content: attr(title);
    position: absolute;
    left: 0;
    top: 100%;
    background: #333;
    color: #fff;
    padding: 6px 10px;
    border-radius: 4px;
    font-size: 12px;
    white-space: nowrap;
    z-index: 10;
    box-shadow: 0 2px 6px rgba(0,0,0,0.2);
}

img.preview{max-width:100px;max-height:80px;border-radius:6px;cursor:pointer;transition:transform 0.2s;}
img.preview:hover{transform:scale(1.05);}
.status-approved{color:green;font-weight:bold;}
.status-rejected{color:red;font-weight:bold;}
.status-pending{color:orange;font-weight:bold;}
a.btn, button.btn{padding:6px 12px;text-decoration:none;color:#fff;margin-right:6px;font-size:13px;display:inline-block;white-space:nowrap;}
a.edit, button.edit{background: #06b6d4;}
a.delete, button.delete{background: #ef4444;}
a.add, button.add{background:#16a34a;margin-bottom:12px;display:inline-block;}
.user-block{background:#fff;margin-bottom:14px;border-radius:10px;overflow:hidden;box-shadow:0 2px 8px rgba(253, 251, 251, 0.08);}
.user-header{background:#009bab;color:#fff;padding:10px 16px;cursor:pointer;font-weight:600;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;}
.user-content{display:none;padding:12px 16px;background:#f9fafb;overflow-x:auto;}
.modal{display:none;position:fixed;z-index:1000;top:0;left:0;width:100%;height:100%;overflow:auto;background:rgba(0,0,0,0.5);}
.modal-content{background:#fff;margin:60px auto;padding:20px;border-radius:10px;width:95%;max-width:500px;position:relative;box-shadow:0 4px 12px rgba(0,0,0,0.1);}
.close-modal{position:absolute;top:10px;right:10px;font-size:22px;font-weight:bold;color:#333;cursor:pointer;transition:0.2s;}
.close-modal:hover{color:#000;}
.submit-btn{padding:10px 16px;background:#009bab;color:#fff;border:none;border-radius:6px;font-weight:600;cursor:pointer;width:100%;margin-top:6px;}
.message{padding:10px;background:#d1fae5;color:#065f46;border-radius:6px;margin-bottom:12px;text-align:center;font-weight:500;}
/* Image gallery styles */
.image-gallery {display:flex;flex-wrap:wrap;gap:5px;margin:5px 0;}
.image-item {position:relative;display:inline-block;}
.image-item img {width:100px;height:100px;object-fit:cover;border-radius:4px;cursor:pointer;}
.delete-image {position:absolute;top:-5px;right:-5px;background:#ef4444;color:white;border:none;border-radius:50%;width:20px;height:20px;font-size:12px;cursor:pointer;display:flex;align-items:center;justify-content:center;}

/* Lightbox styles */
.lightbox {display:none;position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.9);z-index:10000;align-items:center;justify-content:center;}
.lightbox-content {max-width:90%;max-height:90%;}
.lightbox-close {position:absolute;top:20px;right:30px;color:white;font-size:40px;font-weight:bold;cursor:pointer;}
.lightbox-nav {position:absolute;top:50%;transform:translateY(-50%);background:rgba(255,255,255,0.2);color:white;border:none;padding:10px 15px;cursor:pointer;font-size:24px;}
.lightbox-prev {left:20px;}
.lightbox-next {right:20px;}

/* Status form with image upload */
.status-form {background:#f8fafc;padding:10px;border-radius:8px;border:1px solid #e2e8f0;}
.status-form label {display:block;margin-top:8px;margin-bottom:4px;font-size:12px;color:#4b5563;}
.status-form select, .status-form textarea, .status-form input {width:100%;padding:6px;border:1px solid #d1d5db;border-radius:4px;font-size:12px;}
.update-status-btn {background:#3b82f6;color:white;border:none;padding:6px 12px;border-radius:4px;cursor:pointer;font-size:12px;}
.complete-repair-btn {background:#009bab;color:white;border:none;padding:6px 12px;border-radius:4px;cursor:pointer;font-size:12px;}
.update-status-btn:hover {background:#009bab;}
.complete-repair-btn:hover {background:#059669;}
.completed-status {background:#d1fae5;padding:10px;border-radius:6px;border:1px solid #a7f3d0;font-size:12px;}

/* Assign button styles */
.assign-btn {background:#f59e0b;color:white;border:none;padding:8px 16px;border-radius:6px;cursor:pointer;font-weight:600;margin-top:5px;transition:all 0.3s ease;}
.assign-btn:hover {background:#d97706;transform:translateY(-1px);}
.assign-btn:disabled {background:#9ca3af;cursor:not-allowed;transform:none;}
.assign-col span {display:block;margin-bottom:5px;padding:5px;background:#f8fafc;border-radius:4px;border-left:3px solid #3b82f6;}
.deadline-input, .assign-input {width:100%;padding:8px;border:1px solid #d1d5db;border-radius:6px;margin-bottom:5px;font-size:12px;}
.deadline-input:focus, .assign-input:focus {outline:none;border-color:#3b82f6;box-shadow:0 0 0 3px rgba(59,130,246,0.1);}
.assigned-info {background:#f0f9ff;padding:10px;border-radius:6px;border:1px solid #bae6fd;margin-bottom:10px;}
.assigned-info span {display:block;margin-bottom:5px;font-size:12px;}
.assigned-info strong {color:#1e40af;}

/* Role badge styles */
.role-badge {display:inline-block;padding:2px 8px;border-radius:12px;font-size:11px;font-weight:600;margin-left:5px;}
.role-admin {background:#ef4444;color:white;}
.role-supervisor {background:#f59e0b;color:white;}
.role-staff {background:#3b82f6;color:white;}

/* Stacked images styles */
.stacked-images {position:relative;width:80px;height:80px;}
.stacked-image {position:absolute;width:60px;height:60px;object-fit:cover;border-radius:4px;border:2px solid white;box-shadow:0 2px 4px rgba(0,0,0,0.2);cursor:pointer;}
.stacked-image:nth-child(1) {top:0;left:0;z-index:3;}
.stacked-image:nth-child(2) {top:5px;left:5px;z-index:2;}
.stacked-image:nth-child(3) {top:10px;left:10px;z-index:1;}
.stacked-image:nth-child(n+4) {display:none;}
.image-count {position:absolute;bottom:-5px;right:-5px;background:#3b82f6;color:white;border-radius:50%;width:20px;height:20px;font-size:10px;display:flex;align-items:center;justify-content:center;z-index:4;}

/* Filter by floor styles */
.floor-filter {margin:10px 0;padding:10px;background:#f8fafc;border-radius:6px;border:1px solid #e2e8f0;}
.floor-filter select {padding:8px;border:1px solid #d1d5db;border-radius:4px;font-size:14px;margin-right:10px;}

/* Schedule table styles */
.schedule-table {overflow-x:auto;}
.schedule-table th {
    font-size: 12px;
    position: sticky;
    top: 0;
    background: #009bab;
    color: white;
}.schedule-table input[type="checkbox"] {transform:scale(1.2);}

/* Overdue row styles */
.overdue-row {background-color: #fee2e2 !important; border-left: 4px solid #ef4444;}
.overdue-row td {background-color: #fee2e2 !important;}

/* Deadline overdue styles */
.deadline-overdue {background-color: #fee2e2 !important; border: 2px solid #ef4444 !important;}
.deadline-overdue-warning {background-color: #ffff !important;}
.deadline-normal {background-color: #f0f9ff !important; border: 1px solid #e2e8f0 !important;}

/* Export button styles */
.export-btn {
    background: #009bab;
    color: white;
    position: relative;
    top: 19px;
    height: 35px;
    border: none;
    padding: 8px 16px;
    border-radius: 6px;
    cursor: pointer;
    font-weight: 600;
    margin-left: 10px;
    display: inline-flex;
    align-items: center;
    gap: 5px;
}.export-btn:hover {background: #059669;}

/* Modal form styles */
.modal-content form label {display: block; margin-bottom: 10px; width: 100%;}
.modal-content form input, .modal-content form select {width: 100%; padding: 8px; margin-top: 4px; border: 1px solid #ddd; border-radius: 4px;}

/* Image Editor Styles */
.image-editor {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0,0,0,0.9);
    z-index: 10001;
    display: none;
    flex-direction: column;
    align-items: center;
    justify-content: center;
}

.editor-toolbar {
    background: #333;
    padding: 10px;
    border-radius: 8px;
    margin-bottom: 10px;
    display: flex;
    gap: 10px;
    align-items: center;
    flex-wrap: wrap;
}

.editor-toolbar button {
    padding: 8px 12px;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    background: #555;
    color: white;
    font-size: 14px;
}

.editor-toolbar button.active {
    background: #009bab;
}

.editor-toolbar input {
    padding: 5px;
    border: 1px solid #ddd;
    border-radius: 4px;
}

.editor-toolbar select {
    padding: 5px;
    border: 1px solid #ddd;
    border-radius: 4px;
}

.editor-canvas-container {
    position: relative;
    max-width: 90%;
    max-height: 80%;
    background: white;
    border-radius: 8px;
    overflow: auto;
}

#editorCanvas {
    max-width: 100%;
    max-height: 100%;
    background: white;
    cursor: crosshair;
    display: block;
}

.editor-actions {
    margin-top: 10px;
    display: flex;
    gap: 10px;
}

.editor-actions button {
    padding: 10px 20px;
    border: none;
    border-radius: 6px;
    cursor: pointer;
    font-weight: 600;
}

#saveEditedImage {
    background: #16a34a;
    color: white;
}

#cancelEdit {
    background: #ef4444;
    color: white;
}

.brush-size-display {
    color: white;
    font-size: 12px;
    margin-left: 10px;
}

.lightbox-edit {
    position: absolute;
    top: 20px;
    left: 20px;
    background: #009bab;
    color: white;
    border: none;
    padding: 10px 15px;
    border-radius: 6px;
    cursor: pointer;
    font-weight: 600;
    z-index: 10001;
}

.lightbox-edit:hover {
    background: #007a8a;
}

/* Text Box Styles - ĐÃ SỬA: Trong suốt chỉ có viền */
.text-box {
    position: absolute;
    border: 2px dashed #009bab;
    background: transparent; /* Trong suốt */
    padding: 5px;
    cursor: move;
    min-width: 100px;
    min-height: 30px;
    z-index: 10;
    box-shadow: 0 2px 6px rgba(0,0,0,0.2);
    resize: both;
    overflow: hidden;
}

.text-box textarea {
    width: 100%;
    height: 100%;
    border: none;
    background: transparent; /* Trong suốt */
    resize: none;
    outline: none;
    font-family: Arial, sans-serif;
    font-size: 14px;
    padding: 2px;
    color: #000; /* Màu chữ đen để dễ nhìn */
}

.text-box-handle {
    position: absolute;
    bottom: 0;
    right: 0;
    width: 10px;
    height: 10px;
    background: #009bab;
    cursor: se-resize;
}

.text-box.active {
    border: 2px solid #009bab;
    box-shadow: 0 0 10px rgba(0, 155, 171, 0.5);
}

.text-tool-options {
    display: flex;
    gap: 10px;
    align-items: center;
    margin-left: 10px;
}

.text-tool-options input, .text-tool-options select {
    padding: 4px;
    border: 1px solid #ddd;
    border-radius: 4px;
    font-size: 12px;
}

/* Shape Box Styles - Khung màu để kéo thả */
.shape-box {
    position: absolute;
    border: 2px solid #009bab;
    background: transparent; /* Nền trong suốt */
    cursor: move;
    min-width: 50px;
    min-height: 50px;
    z-index: 10;
    resize: both;
    overflow: hidden;
}

.shape-box-handle {
    position: absolute;
    bottom: 0;
    right: 0;
    width: 10px;
    height: 10px;
    background: #009bab;
    cursor: se-resize;
}

.shape-box.active {
    border: 2px solid #ff0000;
    box-shadow: 0 0 10px rgba(255, 0, 0, 0.5);
}

/* Element Controls */
.element-controls {
    position: absolute;
    top: -30px;
    left: 0;
    background: #333;
    padding: 5px;
    border-radius: 4px;
    display: flex;
    gap: 5px;
    z-index: 20;
}

.element-controls button {
    background: #555;
    color: white;
    border: none;
    padding: 2px 6px;
    border-radius: 3px;
    cursor: pointer;
    font-size: 10px;
}

.element-controls button:hover {
    background: #777;
}

/* Frame Tool Styles - ĐÃ THÊM: Khung kéo thả trực tiếp */
.frame-box {
    position: absolute;
    border: 2px solid #009bab;
    background: transparent; /* Nền trong suốt */
    cursor: move;
    min-width: 50px;
    min-height: 50px;
    z-index: 10;
    resize: both;
    overflow: hidden;
}

.frame-box-handle {
    position: absolute;
    bottom: 0;
    right: 0;
    width: 10px;
    height: 10px;
    background: #009bab;
    cursor: se-resize;
}

.frame-box.active {
    border: 2px solid #ff0000;
    box-shadow: 0 0 10px rgba(255, 0, 0, 0.5);
}

.frame-color-picker {
    display: flex;
    gap: 5px;
    align-items: center;
    margin-left: 10px;
}

.frame-color-picker input {
    width: 30px;
    height: 30px;
    border: none;
    border-radius: 4px;
    cursor: pointer;
}

.frame-color-picker label {
    color: white;
    font-size: 12px;
}

@media (max-width:768px){
    .filter-form{flex-direction:column;align-items:center;}
    .filter-form label {flex: none; width: 100%;}
    nav{flex-direction:column;}
    .user-header{flex-direction:column;align-items:flex-start;gap:6px;}
    table th, table td{font-size:12px;padding:8px;}
    img.preview{max-width:80px;max-height:60px;}
    .modal-content{margin:40px 10px;padding:16px;}
    .schedule-table{font-size:10px;}
    .export-btn {margin-left: 0; margin-top: 10px; width: 100%; }
    .editor-toolbar {
        flex-direction: column;
        gap: 5px;
    }
    .editor-canvas-container {
        max-width: 95%;
        max-height: 70%;
    }
    .text-tool-options {
        flex-direction: column;
        gap: 5px;
        margin-left: 0;
    }
    .frame-color-picker {
        flex-direction: column;
        gap: 5px;
        margin-left: 0;
    }
}
@media (max-width:480px){
    header{flex-direction:column;align-items:center;gap:10px;}
    nav button{width:100%;text-align:center;}
    .filter-form input, .filter-form button, .filter-form select{width:100%;}
    table{font-size:12px;}
    .editor-toolbar button {
        padding: 6px 10px;
        font-size: 12px;
    }
}
/* Approve button styles */
.approve-btn {
    padding: 6px 12px;
    border: none;
    border-radius: 6px;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s ease;
    margin: 4px 2px;
    display: inline-flex;
    align-items: center;
    gap: 5px;
}

/* Nút Duyệt */
.approve-btn[data-action="approve1"] {
    background: #16a34a;
    color: white;
}

.approve-btn[data-action="approve1"]:hover {
    background: #15803d;
    transform: translateY(-1px);
    box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
}

.approve-btn[data-action="approve1"]::before {
    margin-right: 4px;
}

/* Nút Từ chối */
.approve-btn[data-action="reject1"] {
    background: #ef4444;
    color: white;
}

.approve-btn[data-action="reject1"]:hover {
    background: #dc2626;
    transform: translateY(-1px);
    box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
}

.approve-btn[data-action="reject1"]::before {
    margin-right: 4px;
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .approve-btn {
        padding: 5px 10px;
        font-size: 12px;
    }
}

@media (max-width: 480px) {
    .approve-btn {
        width: 100%;
        margin: 4px 0;
    }
}
/* Thêm vào phần CSS */
.assign-col .assign-btn {
    margin-top: 10px;
}

.assigned-info {
    margin-bottom: 10px;
    padding: 8px;
    background: #f0f9ff;
    border-radius: 4px;
    border: 1px solid #bae6fd;
}
</style>
</head>
<body>
<header>
    <div class="logo"><a href="survey.php"><img src="image/logo.jpg" alt="Logo" /></a></div>
    <div>
        <span>Xin chào, <?= htmlspecialchars($fullName) ?> 
            
        </span>
        <a href="logout.php" class="logout-btn">Đăng xuất</a>
    </div>
</header>
<h1>QUẢN LÝ TỔNG THỂ</h1>
<nav>
    <button class="tab-btn active" data-tab="survey">Quản lý khảo sát </button>
    <button class="tab-btn" data-tab="users">Quản lý người dùng</button>
    <?php if($idRole == 1): ?>
        <button class="tab-btn" data-tab="schedule">Quản lý lịch</button>
        
        <?php endif; ?>
</nav>
<!-- Quản lý khảo sát -->
<section id="survey" class="active">
    <h2>Danh sách khảo sát</h2>
    <form class="filter-form" method="get" id="filterForm">
        <!-- CHO TẤT CẢ CÁC ROLE ĐỀU CÓ LỌC NGÀY -->
        <?php 
        $today = date("Y-m-d");
        // Đảm bảo giá trị mặc định là hôm nay nếu không có GET
        $fromDate = $fromDate ?? $today;
        $toDate = $toDate ?? $today;
        ?>
        <label>Từ ngày: <input type="date" name="from" id="filterFrom" value="<?= htmlspecialchars($fromDate) ?>"></label> <br>
        <label>Đến ngày: <input type="date" name="to" id="filterTo" value="<?= htmlspecialchars($toDate) ?>"></label> <br>
        
        <?php if($idRole == 1): ?>
        <label class="surveyor-label">Người khảo sát:
            <select name="surveyor" id="filterSurveyor">
                <option value="">Tất cả</option>
                <?php foreach($surveyors as $s): ?>
                    <option value="<?= $s['id_user'] ?>" <?= $surveyorFilter == $s['id_user'] ? 'selected' : '' ?>><?= htmlspecialchars($s['username']) ?></option>
                <?php endforeach; ?>
            </select>
        </label> <br>
        <?php endif; ?>
        
        <label>Kết quả:
            <select name="completion" id="filterCompletion">
                <option value="">Tất cả</option>
                <option value="completed" <?= $completionFilter=='completed'?'selected':'' ?>>Đã hoàn thành</option>
                <option value="pending" <?= $completionFilter=='pending'?'selected':'' ?>>Chưa hoàn thành</option>
            </select>
        </label> <br>
        
        <?php if($idRole == 1): ?>
        <label>Phê duyệt:
            <select name="approval" id="filterApproval">
                <option value="">Tất cả</option>
                <option value="approved" <?= $approvalFilter=='approved'?'selected':'' ?>>Đã duyệt</option>
                <option value="pending" <?= $approvalFilter=='pending'?'selected':'' ?>>Chưa duyệt</option>
            </select>
        </label> <br>
        <?php endif; ?>
        
        <button type="submit">Lọc</button>
        <!-- SỬA LẠI NÚT XUẤT EXCEL ĐỂ GIÁM SÁT CŨNG CÓ THỂ XUẤT -->
        <button type="button" id="exportExcelBtn" class="export-btn">
            📊 Xuất Excel
        </button>
    </form>
    
    <div class="floor-filter">
        <label>Lọc theo tầng:
            <select id="floorFilter" name="floor" onchange="this.form.submit()">
                <option value="">Tất cả tầng</option>
                <?php
                $floors = $pdo->query("SELECT DISTINCT name_floor FROM floors ORDER BY 
                    CASE 
                        WHEN name_floor = 'B2' THEN 1
                        WHEN name_floor = 'B1' THEN 2
                        WHEN name_floor = 'T1' THEN 3
                        WHEN name_floor = ' T2' THEN 4
                        WHEN name_floor = ' T3' THEN 5
                        WHEN name_floor = ' T4' THEN 6
                        WHEN name_floor = 'T5' THEN 7
                        WHEN name_floor = 'T6' THEN 8
                        WHEN name_floor = 'T7' THEN 9
                        WHEN name_floor = 'T8' THEN 10
                        WHEN name_floor = 'T9' THEN 11
                        ELSE 12
                    END")->fetchAll(PDO::FETCH_ASSOC);
                foreach($floors as $floor): ?>
                    <option value="<?= htmlspecialchars($floor['name_floor']) ?>" <?= $floorFilter == $floor['name_floor'] ? 'selected' : '' ?>><?= htmlspecialchars($floor['name_floor']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    </div>
    
    <?php if(!empty($surveysByGroup)): ?>
        <?php foreach($surveysByGroup as $groupKey => $groupSurveys): 
            [$floor, $area, $userName, $timeKey] = explode("|", $groupKey);
            
            $sectionGroups = [];
            foreach($groupSurveys as $row) {
                $secKey = $row['name_section'];
                if (!isset($sectionGroups[$secKey])) {
                    $sectionGroups[$secKey] = [
                        'statuses' => [],
                        'images' => [],
                        'rows' => [],
                        'first_row' => $row,
                        'approved' => $row['approved'],
                        'note1' => $row['note1'],
                        'final_approved' => $row['final_approved'],
                        'completed_at1' => $row['completed_at1'],
                        'deadline' => $row['deadline'],
                        'repair_status' => $row['repair_status'],
                        'note2' => $row['note2'],
                        'assigned_to' => $row['assigned_to'],
                        'assigned_name' => $row['assigned_name']
                    ];
                }
                $sectionGroups[$secKey]['rows'][] = $row;
                if ($row['status_option'] != 'image' && !empty($row['status_option'])) {
                    $sectionGroups[$secKey]['statuses'][] = $row['status_option'];
                }
                if (!empty($row['image'])) {
                    $sectionGroups[$secKey]['images'][] = $row;
                }
            }
            
            if (empty($sectionGroups)) continue;
        ?>
            <div class="user-block" data-floor="<?= htmlspecialchars($floor) ?>">
                <div class="user-header">
                    <span><?= htmlspecialchars($floor) ?> | <?= htmlspecialchars($area) ?></span>
                    <span><?= htmlspecialchars($userName) ?> | <?= $timeKey ?></span>
                </div>
                <div class="user-content">
                    <table>
                        <thead>
                            <tr>
                                <th>Hạng mục</th>
                                <th>Tình trạng</th>
                                <th>Ghi chú</th>
                                <th>Ảnh</th>
                                <th>Duyệt</th>
                                <?php if($idRole==1|| $effectiveRole==3): ?>
                                    <th>Phân công</th>
                                <?php endif; ?>
                                <th>Trạng thái & Ảnh sau</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($sectionGroups as $secName => $secData): 
                                $statuses = array_unique($secData['statuses']);
                                $statusStr = implode('<br>', $statuses);
                                $images = $secData['images'];
                                $firstRow = $secData['first_row'];
                                
                                $afterImages = [];
                                if (!empty($firstRow['after_image'])) {
                                    $afterImages = json_decode($firstRow['after_image'], true);
                                }
                                
                                $canEditStatus = ($idRole == 1) || ($effectiveRole == 3 && $firstRow['assigned_to'] == $idUser);
                                
                                $isOverdue = false;
                                $isDeadlinePassed = false;
                                $deadlineStatus = 'normal';
                                
                                if (!empty($firstRow['deadline'])) {
                                    $deadline = strtotime($firstRow['deadline']);
                                    $today = strtotime(date('Y-m-d'));
                                    
                                    if (!empty($firstRow['completed_at1'])) {
                                        $completedAt = strtotime($firstRow['completed_at1']);
                                        $isOverdue = $completedAt > $deadline;
                                    } else {
                                        $isDeadlinePassed = $today > $deadline;
                                    }
                                    
                                    if ($isOverdue) {
                                        $deadlineStatus = 'overdue';
                                    } elseif ($isDeadlinePassed) {
                                        $deadlineStatus = 'deadline-overdue';
                                    } elseif (($deadline - $today) <= 86400 * 2) {
                                        $deadlineStatus = 'deadline-overdue-warning';
                                    }
                                }

                                $finalApproved = $firstRow['final_approved'];
                                $completedAt1 = $firstRow['completed_at1'];
                                $idSurvey = $firstRow['id_survey'];
                                $note1 = $firstRow['note1'];
                                $approved = $firstRow['approved'];
                            ?>
                                <tr class="<?= $isOverdue ? 'overdue-row' : '' ?>">
                                    <td><?= htmlspecialchars($secName) ?></td>
                                    <td><?= $statusStr ?> <br> </td>
                                    
                                    <?php if($approved==0 && $idRole==1): ?>
                                        <td><input type="text" class="note1-input" value="<?= htmlspecialchars($note1 ?? '') ?>" placeholder="Ghi chú " data-id="<?= $idSurvey ?>"></td>
                                    <?php else: ?>
                                        <td><span class="note1-text"><?= htmlspecialchars($note1 ?? '') ?></span></td>
                                    <?php endif; ?>
                                    
                                    <td>
    <?php 
    // HIỂN THỊ ẢNH ĐÃ CHỈNH SỬA VÀ ẢNH GỐC
    $displayImages = [];
    
    // Thêm ảnh đã chỉnh sửa (edited_) nếu có
    if (!empty($firstRow['image']) && !empty($firstRow['image_name'])) {
        $imageExtension = pathinfo($firstRow['image_name'], PATHINFO_EXTENSION);
        $mimeType = $imageExtension === 'png' ? 'image/png' : 'image/jpeg';
        $displayImages[] = [
            'src' => 'data:' . $mimeType . ';base64,' . base64_encode($firstRow['image']),
            'id' => $firstRow['id_survey'],
            'type' => 'edited'
        ];
    }
    
    // Thêm ảnh gốc từ danh sách images
    if (!empty($images)) {
        foreach($images as $img) {
            if (!empty($img['image'])) {
                $imageExtension = pathinfo($img['image_name'], PATHINFO_EXTENSION);
                $mimeType = $imageExtension === 'png' ? 'image/png' : 'image/jpeg';
                $displayImages[] = [
                    'src' => 'data:' . $mimeType . ';base64,' . base64_encode($img['image']),
                    'id' => $img['id_survey'],
                    'type' => 'original'
                ];
            }
        }
    }

    if (!empty($displayImages)):
        // Lấy ảnh đầu tiên để hiển thị
        $firstImage = $displayImages[0];
        
        // Tạo danh sách ảnh cho lightbox
        $imageListForLightbox = [];
        foreach($displayImages as $img) {
            $imageListForLightbox[] = $img;
        }
    ?>
        <div class="stacked-images" onclick="openStackedLightbox(<?= htmlspecialchars(json_encode($imageListForLightbox), ENT_QUOTES) ?>)">
            <img class="stacked-image" src="<?= $firstImage['src'] ?>" alt="Ảnh khảo sát">
            <?php if(count($displayImages) > 1): ?>
                <div class="image-count">+<?= count($displayImages) - 1 ?></div>
            <?php endif; ?>
        </div>
        
        <?php if(($idRole == 1 || ($effectiveRole == 3 && $firstRow['assigned_to'] == $idUser)) && $finalApproved != 1): ?>
            <button class="lightbox-edit" onclick="event.stopPropagation(); openImageEditor(<?= $firstImage['id'] ?>, '<?= $firstImage['src'] ?>')">
                ✏️ Chỉnh sửa
            </button>
        <?php endif; ?>
    <?php else: ?>
        <span>Không có ảnh</span>
    <?php endif; ?>
</td>
                                    
                                    <td>
                                        <span id="status-1-<?= $idSurvey ?>">
                                            <?php if($approved==1): ?>Đã duyệt 
                                            <?php elseif($approved==2): ?>Từ chối
                                            <?php else: ?>Chưa duyệt<?php endif; ?>
                                        </span>
                                        <br>
                                        <?php if($approved==0 && $idRole==1): ?>
                                        <button class="approve-btn" data-id="<?= $idSurvey ?>" data-action="approve1">Duyệt</button> <br>
                                        <button class="approve-btn" data-id="<?= $idSurvey ?>" data-action="reject1">Từ chối</button>
                                        <?php endif; ?>
                                    </td>
                    
                                    <?php if($idRole==1 || $effectiveRole==3): ?>
                                    <td id="assign-col-<?= $idSurvey ?>" class="assign-col">
                                        <?php 
                                        if($approved==1 && $finalApproved!=1) {
                                            if(!empty($firstRow['deadline']) || !empty($firstRow['assigned_to'])) {
                                                echo '<div class="assigned-info">';
                                                echo '<span><strong>Deadline:</strong> '.htmlspecialchars($firstRow['deadline'] ?? '-').'</span>';
                                                echo '<span><strong>Giám sát:</strong> '.htmlspecialchars($firstRow['assigned_name'] ?? '-').'</span>';
                                                echo '</div>';
                                            }
                                            
                                            if($idRole == 1) {
                                                echo '<div style="background: #f8fafc; padding: 10px; border-radius: 6px; border: 1px solid #e2e8f0;">';
                                                echo '<label style="display: block; margin-bottom: 5px; font-size: 12px; font-weight: bold;">Deadline:</label>';
                                                echo '<input type="date" class="deadline-input" data-id="'.$idSurvey.'" value="'.($firstRow['deadline'] ?? '').'" style="width: 100%;">';
                                                
                                                echo '<label style="display: block; margin: 10px 0 5px 0; font-size: 12px; font-weight: bold;">Giám sát:</label>';
                                                echo '<select class="assign-input" data-id="'.$idSurvey.'" style="width: 100%;">';
                                                echo '<option value="">-- Chọn giám sát --</option>';
                                                foreach($supervisors as $sup) {
                                                    $selected = ($sup['id_user'] == $firstRow['assigned_to']) ? 'selected' : '';
                                                    echo '<option value="'.$sup['id_user'].'" '.$selected.'>'.htmlspecialchars($sup['username']).'</option>';
                                                }
                                                echo '</select>';
                                                
                                                echo '<button class="assign-btn" data-id="'.$idSurvey.'" style="width: 100%; margin-top: 10px;">';
                                                echo 'Phân công';
                                                echo '</button>';
                                                echo '</div>';
                                            } else {
                                                if(empty($firstRow['deadline']) && empty($firstRow['assigned_to'])) {
                                                    echo '<div style="background: #f8f9fa; padding: 10px; border-radius: 6px; border: 1px dashed #dee2e6; text-align: center; color: #6c757d;">';
                                                    echo '<em>Chưa được phân công</em>';
                                                    echo '</div>';
                                                }
                                            }
                                        } else {
                                            echo '<div class="assigned-info">';
                                            echo '<span><strong>Deadline:</strong> '.htmlspecialchars($firstRow['deadline'] ?? '-').'</span>';
                                            echo '<span><strong>Giám sát:</strong> '.htmlspecialchars($firstRow['assigned_name'] ?? '-').'</span>';
                                            echo '</div>';
                                        }
                                        ?>
                                    </td>
                                    <?php endif; ?>
                                    
                                    <td id="status-col-<?= $idSurvey ?>" class="<?= $deadlineStatus ?>">
                                        <?php 
                                        if($finalApproved == 1): ?>
                                            <div class="completed-status">
                                                <strong>Đã hoàn thành</strong>
                                                <?= $completedAt1 ? date("d/m/Y", strtotime($completedAt1)) : date("d/m/Y") ?>
                                                <?php if(!empty($afterImages)): ?>
                                                    <div style="margin-top: 10px;">
                                                        <strong>Ảnh sau sửa chữa:</strong>
                                                        <?php 
                                                        $afterSrcs = [];
                                                        foreach($afterImages as $image) {
                                                            $src = 'data:image/jpeg;base64,' . $image['data'];
                                                            $afterSrcs[] = "'" . addslashes($src) . "'";
                                                        }
                                                        $afterSrcsStr = implode(',', $afterSrcs);
                                                        
                                                        $displayCount = min(3, count($afterImages));
                                                        ?>
                                                        <div class="stacked-images" onclick="openStackedLightbox([<?= $afterSrcsStr ?>], <?= $idSurvey ?>)">
                                                            <?php for($k = 0; $k < $displayCount; $k++): 
                                                                $image = $afterImages[$k];
                                                            ?>
                                                                <img class="stacked-image" src="data:image/jpeg;base64,<?= $image['data'] ?>" alt="Ảnh sau <?= $k+1 ?>">
                                                            <?php endfor; ?>
                                                            <?php if(count($afterImages) > 3): ?>
                                                                <div class="image-count">+<?= count($afterImages) - 3 ?></div>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                <?php endif; ?>
                                                <?php if($isOverdue): ?>
                                                    <div style="color: #ef4444; font-weight: bold; margin-top: 5px;">
                                                        Hoàn thành sau deadline
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        <?php else: ?>
                                            <?php if($effectiveRole ==3 && $firstRow['assigned_to'] == $idUser): ?>
                                                <div class="status-form">
                                                    <?php if($isDeadlinePassed): ?>
                                                        <div style="background: #fee2e2; color: #dc2626; padding: 8px; border-radius: 4px; margin-bottom: 10px; border: 1px solid #fca5a5;">
                                                            <strong>QUÁ HẠN DEADLINE!</strong><br>
                                                            Công việc đã quá hạn deadline: <?= date("d/m/Y", strtotime($firstRow['deadline'])) ?>
                                                        </div>
                                                    <?php elseif($deadlineStatus == 'deadline-overdue-warning'): ?>
                                                        <div style="background: #fef3c7; color: #d97706; padding: 8px; border-radius: 4px; margin-bottom: 10px; border: 1px solid #f59e0b;">
                                                            <strong>SẮP ĐẾN HẠN!</strong><br>
                                                            Deadline: <?= date("d/m/Y", strtotime($firstRow['deadline'])) ?>
                                                        </div>
                                                    <?php endif; ?>
                                                    
                                                    <label><strong>Trạng thái sửa chữa:</strong></label>
                                                    <select class="status-input" data-id="<?= $idSurvey ?>">
                                                        <option value="Chưa sửa" <?= ($firstRow['repair_status']=="Chưa sửa")?'selected':'' ?>>Chưa sửa</option>
                                                        <option value="Đã sửa" <?= ($firstRow['repair_status']=="Đã sửa")?'selected':'' ?>>Đã sửa</option>
                                                    </select>
                                                    
                                                    <label><strong>Upload ảnh sau sửa chữa (nhiều ảnh):</strong></label>
                                                    <input type="file" class="after-images-input" data-id="<?= $idSurvey ?>" multiple accept="image/*">
                                                    <button type="button" class="upload-images-btn" data-id="<?= $idSurvey ?>" style="margin-top: 5px; background: #8b5cf6;">
                                                        Upload Ảnh
                                                    </button>
                                                    
                                                    <?php if(!empty($afterImages)): ?>
                                                        <div id="after-images-preview-<?= $idSurvey ?>" data-images="<?= htmlspecialchars(json_encode($afterImages), ENT_QUOTES) ?>" style="margin-top: 10px;">
                                                            <strong>Ảnh đã upload:</strong>
                                                            <?php 
                                                            $afterList = [];
                                                            foreach($afterImages as $index => $image) {
                                                                $src = 'data:image/jpeg;base64,' . $image['data'];
                                                                $afterList[] = "{src: '" . addslashes($src) . "', id: " . $idSurvey . "}";
                                                            }
                                                            $afterListStr = implode(',', $afterList);
                                                            $displayCount = min(3, count($afterImages));
                                                            ?>
                                                            <div class="stacked-images" onclick="openStackedLightbox([<?= $afterListStr ?>])">
                                                                <?php for($k = 0; $k < $displayCount; $k++): 
                                                                    $image = $afterImages[$k];
                                                                ?>
                                                                    <img class="stacked-image" src="data:image/jpeg;base64,<?= $image['data'] ?>" alt="Ảnh sau <?= $k+1 ?>">
                                                                <?php endfor; ?>
                                                                <?php if(count($afterImages) > 3): ?>
                                                                    <div class="image-count">+<?= count($afterImages) - 3 ?></div>
                                                                <?php endif; ?>
                                                            </div>
                                                            <div style="margin-top: 5px;">
                                                                <button type="button" onclick="openImageManager(<?= $idSurvey ?>)" style="background: #ef4444; color: white; border: none; padding: 4px 8px; border-radius: 4px; font-size: 11px; cursor: pointer;">
                                                                    Quản lý ảnh
                                                                </button>
                                                            </div>
                                                        </div>
                                                    <?php else: ?>
                                                        <div id="after-images-preview-<?= $idSurvey ?>" data-images="[]" style="margin-top: 10px;">
                                                            <em>Chưa có ảnh sau sửa chữa</em>
                                                        </div>
                                                    <?php endif; ?>
                                                    
                                                    <label><strong>Ghi chú:</strong></label>
                                                    <textarea class="note2-input" data-id="<?= $idSurvey ?>" 
                                                            placeholder="Nhập ghi chú về tiến độ sửa chữa..." 
                                                            rows="2" style="width:100%;"><?= htmlspecialchars($firstRow['note2'] ?? '') ?></textarea>
                                                    
                                                    <label><strong>Ngày cập nhật:</strong></label>
                                                    <input type="datetime-local" class="completed-at-input" data-id="<?= $idSurvey ?>" 
                                                        value="<?= $completedAt1 ? date('Y-m-d\TH:i', strtotime($completedAt1)) : date('Y-m-d\TH:i') ?>">
                                                    
                                                    <div style="margin-top: 8px; display: flex; gap: 5px; flex-wrap: wrap;">
                                                        <button type="button" class="complete-repair-btn" data-id="<?= $idSurvey ?>">
                                                            Hoàn thành
                                                        </button>
                                                    </div>
                                                </div>
                                            <?php else: ?>
                                                <div style="background: #f8fafc; padding: 10px; border-radius: 6px; border: 1px solid #e2e8f0;">
                                                    <?php if($isDeadlinePassed): ?>
                                                        <div style="background: #fee2e2; color: #dc2626; padding: 8px; border-radius: 4px; margin-bottom: 10px; border: 1px solid #fca5a5;">
                                                            <strong>QUÁ HẠN DEADLINE!</strong><br>
                                                            Công việc đã quá hạn deadline: <?= date("d/m/Y", strtotime($firstRow['deadline'])) ?>
                                                        </div>
                                                    <?php elseif($deadlineStatus == 'deadline-overdue-warning'): ?>
                                                        <div style="background: #fef3c7; color: #d97706; padding: 8px; border-radius: 4px; margin-bottom: 10px; border: 1px solid #f59e0b;">
                                                            <strong>SẮP ĐẾN HẠN!</strong><br>
                                                            Deadline: <?= date("d/m/Y", strtotime($firstRow['deadline'])) ?>
                                                        </div>
                                                    <?php endif; ?>
                                                    
                                                    <strong>Trạng thái:</strong> <?= htmlspecialchars($firstRow['repair_status'] ?? 'Chưa sửa') ?><br>
                                                    <br>
                                                    <?php if(!empty($afterImages)): ?>
                                                        <div style="margin-top: 10px;">
                                                            <strong>Ảnh sau sửa chữa:</strong>
                                                            <?php 
                                                            $afterList = [];
                                                            foreach($afterImages as $index => $image) {
                                                                $src = 'data:image/jpeg;base64,' . $image['data'];
                                                                $afterList[] = "'" . addslashes($src) . "'";
                                                            }
                                                            $afterListStr = implode(',', $afterList);
                                                            $displayCount = min(3, count($afterImages));
                                                            ?>
                                                            <div class="stacked-images" onclick="openStackedLightbox([<?= $afterListStr ?>])">
                                                                <?php for($k = 0; $k < $displayCount; $k++): 
                                                                    $image = $afterImages[$k];
                                                                ?>
                                                                    <img class="stacked-image" src="data:image/jpeg;base64,<?= $image['data'] ?>" alt="Ảnh sau <?= $k+1 ?>">
                                                                <?php endfor; ?>
                                                                <?php if(count($afterImages) > 3): ?>
                                                                    <div class="image-count">+<?= count($afterImages) - 3 ?></div>
                                                                <?php endif; ?>
                                                            </div>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endforeach; ?>
    <?php else: ?>
        <p style="text-align: center; padding: 20px; color: #666;">Không có dữ liệu khảo sát nào.</p>
    <?php endif; ?>
</section>

<!-- Lightbox for image viewing -->
<div id="lightbox" class="lightbox">
    <span class="lightbox-close" onclick="closeLightbox()">×</span>
    <button class="lightbox-nav lightbox-prev" onclick="changeImage(-1)">❮</button>
    <img class="lightbox-content" id="lightbox-img">
    <button class="lightbox-nav lightbox-next" onclick="changeImage(1)">❯</button>
</div>

<!-- Image Manager Modal -->
<div id="imageManagerModal" class="modal">
    <div class="modal-content">
        <span class="close-modal" onclick="closeImageManager()">×</span>
        <h3>Quản lý ảnh sau sửa chữa</h3>
        <div id="imageManagerContent"></div>
    </div>
</div>

<!-- Image Editor Modal -->
<div id="imageEditor" class="image-editor">
    <div class="editor-toolbar">
        <button id="frameTool" class="active">Khung kéo thả</button>
        <button id="textTool">Chữ</button>
        <div class="frame-color-picker" id="frameColorPicker">
            <label>Màu viền:</label>
            <input type="color" id="frameColor" value="#009bab" title="Chọn màu viền">
        </div>
        <button id="clearCanvas">Xóa tất cả</button>
        <button id="undoAction">Hoàn tác</button>
        <div class="text-tool-options" id="textToolOptions" style="display:none;">
            <input type="text" id="textInput" placeholder="Nhập văn bản...">
            <select id="textFontSize">
                <option value="12">12px</option>
                <option value="16" selected>16px</option>
                <option value="20">20px</option>
                <option value="24">24px</option>
                <option value="32">32px</option>
            </select>
            <input type="color" id="textColor" value="#000000" title="Chọn màu chữ">
            <button id="addTextBtn">Thêm chữ</button>
        </div>
    </div>
    
    <div class="editor-canvas-container">
        <canvas id="editorCanvas"></canvas>
    </div>
    
    <div class="editor-actions">
        <button id="saveEditedImage">Lưu ảnh</button>
        <button id="cancelEdit">Hủy</button>
    </div>
</div>

<!-- Quản lý người dùng -->
<section id="users">
    <h2><?= $idRole == 1 ? 'Danh sách người dùng' : 'Tài khoản cá nhân' ?></h2>
    <?php if($idRole == 1): ?>
    <button class="btn add" id="openAddModal">Thêm người dùng</button>
    <?php endif; ?>
    <table>
        <thead>
            <tr>
                <th>STT</th><th>Tên tài khoản</th><th>Họ và tên</th><th>Role</th><th>Trạng thái</th><th>Ngày tạo</th><th>Hành động</th>
            </tr>
        </thead>
        <tbody>
            <?php 
            $stt = 1;
            foreach($resUser as $u): ?>
            <tr>
                <td><?= $stt++ ?></td>
                <td><?= htmlspecialchars($u['username']) ?></td>
                <td><?= htmlspecialchars($u['full_name'] ?? '') ?></td>
                <td><?= htmlspecialchars($u['name_role']) ?></td>
                <td><?= $u['status']==1 ? 'Đang hoạt động' : 'Tạm ngưng' ?></td>
                <td><?= $u['created_at'] ?></td>
                <td>
                    <?php if($idRole==1 || $u['id_user'] == $idUser): ?>
                    <button class="btn edit" onclick="openEditModal(<?= $u['id_user'] ?>,'<?= htmlspecialchars($u['username'],ENT_QUOTES) ?>','<?= htmlspecialchars($u['full_name'] ?? '',ENT_QUOTES) ?>',<?= $u['id_role'] ?>)">Sửa</button>
                    <?php endif; ?>
                    <?php if($idRole==1): ?>
                    <a href="?toggle_status=<?= $u['id_user'] ?>" class="btn <?= $u['status']==1?'delete':'add' ?>" onclick="return confirm('Xác nhận đổi trạng thái?')"><?= $u['status']==1?'Tạm ngưng':'Kích hoạt' ?></a>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</section>

<?php if($idRole == 1): ?>
<section id="schedule">
    <h2>Xếp lịch làm việc cố định</h2>
    <form method="post">
        <input type="hidden" name="schedule_form" value="1">
        <div class="schedule-table">
            <table>
                <thead>
                    <tr>
                        <th>Nhân viên</th>
                        <?php 
                        $floors = $pdo->query("SELECT * FROM floors ORDER BY 
                            CASE 
                                WHEN name_floor = 'B2' THEN 1
                                WHEN name_floor = 'B1' THEN 2
                                WHEN name_floor = 'T1' THEN 3
                                WHEN name_floor = ' T2' THEN 4
                                WHEN name_floor = ' T3' THEN 5
                                WHEN name_floor = ' T4' THEN 6
                                WHEN name_floor = 'T5' THEN 7
                                WHEN name_floor = 'T6' THEN 8
                                WHEN name_floor = 'T7' THEN 9
                                WHEN name_floor = 'T8' THEN 10
                                WHEN name_floor = 'T9' THEN 11
                                ELSE 12
                            END")->fetchAll(PDO::FETCH_ASSOC);
                        $areasByFloor = [];
                        foreach($floors as $f): 
                            $areas = $pdo->prepare("SELECT * FROM areas WHERE id_floor=?");
                            $areas->execute([$f['id_floor']]);
                            $areasByFloor[$f['id_floor']] = $areas->fetchAll(PDO::FETCH_ASSOC);
                        ?>
                            <th colspan="<?= count($areasByFloor[$f['id_floor']]??[1]) ?>"><?= htmlspecialchars($f['name_floor']) ?></th>
                        <?php endforeach; ?>
                    </tr>
                    <tr>
                        <th></th>
                        <?php foreach($floors as $f): ?>
                            <?php foreach($areasByFloor[$f['id_floor']]??[] as $a): ?>
                                <th title="<?= htmlspecialchars($a['name_area']) ?>"><?= htmlspecialchars($a['name_area']) ?></th>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $usersList = $pdo->query("
                        SELECT id_user, COALESCE(full_name, username) AS username 
                        FROM users 
                        WHERE id_role = 2 AND status = 1 
                        ORDER BY username
                    ")->fetchAll(PDO::FETCH_ASSOC);
                    foreach($usersList as $u): ?>
                        <tr>
                            <td><?= htmlspecialchars($u['username']) ?></td>
                            <?php foreach($floors as $f): ?>
                                <?php foreach($areasByFloor[$f['id_floor']]??[] as $a): 
                                    $checked = isset($scheduleData[$u['id_user']][$f['id_floor']][$a['id_area']]);
                                ?>
                                    <td>
                                        <input type="checkbox" 
                                               name="schedule_matrix[<?= $u['id_user'] ?>][<?= $f['id_floor'] ?>][<?= $a['id_area'] ?>]" 
                                               <?= $checked ? 'checked' : '' ?>>
                                    </td>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <button type="submit" class="submit-btn" style="margin-top: 20px;">Lưu lịch cố định</button>
    </form>
</section>
<?php endif; ?>

<div class="modal" id="userModal">
    <div class="modal-content">
        <span class="close-modal" onclick="closeModal()">×</span>
        <h3 id="modalTitle">Thêm người dùng</h3><br>
        <form method="post">
            <input type="hidden" name="edit_id" id="edit_id">
            <input type="hidden" name="user_form" value="1">
            <label>Tên tài khoản:<input type="text" name="username" id="username" required></label>
            <label>Mật khẩu mới:<input type="password" name="password" id="password" placeholder="Để trống khi không đổi"></label>
            <label>Họ và tên:<input type="text" name="fullname" id="fullname"></label>
            <?php if($idRole == 1): ?>
            <label>Quyền : 
                <select name="id_role" id="id_role" required>
                    <?php foreach($roles as $rid => $rname): ?>
                        <option value="<?= $rid ?>"><?= htmlspecialchars($rname) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <?php endif; ?>
            <button type="submit" class="submit-btn">Lưu</button>
        </form>
    </div>
</div>

<script>
    // Thêm vào phần JavaScript sau khi trang đã tải xong
document.addEventListener('DOMContentLoaded', function() {
    // Xử lý nút xuất Excel
    document.getElementById('exportExcelBtn').addEventListener('click', function() {
        // Lấy tất cả giá trị filter hiện tại
        const fromDate = document.getElementById('filterFrom').value;
        const toDate = document.getElementById('filterTo').value;
        const floorFilter = document.getElementById('floorFilter').value;
        const surveyorFilter = document.getElementById('filterSurveyor') ? document.getElementById('filterSurveyor').value : '';
        const completionFilter = document.getElementById('filterCompletion').value;
        const approvalFilter = document.getElementById('filterApproval') ? document.getElementById('filterApproval').value : '';
        
        // Tạo URL xuất Excel với tất cả các tham số filter
        let exportUrl = '?export_excel=1';
        exportUrl += '&from=' + encodeURIComponent(fromDate);
        exportUrl += '&to=' + encodeURIComponent(toDate);
        exportUrl += '&floor=' + encodeURIComponent(floorFilter);
        
        if (surveyorFilter) {
            exportUrl += '&surveyor=' + encodeURIComponent(surveyorFilter);
        }
        
        if (completionFilter) {
            exportUrl += '&completion=' + encodeURIComponent(completionFilter);
        }
        
        if (approvalFilter) {
            exportUrl += '&approval=' + encodeURIComponent(approvalFilter);
        }
        
        // Chuyển hướng đến URL xuất Excel
        window.location.href = exportUrl;
    });
    
    // Các phần JavaScript khác...
});
// Tab functionality
const tabs = document.querySelectorAll(".tab-btn");
tabs.forEach(tab => {
    tab.addEventListener("click",()=>{
        tabs.forEach(t=>t.classList.remove("active"));
        tab.classList.add("active");
        document.querySelectorAll("section").forEach(sec=>sec.classList.remove("active"));
        document.getElementById(tab.dataset.tab).classList.add("active");
    });
});

// User block toggle
document.querySelectorAll(".user-header").forEach(header=>{
    header.addEventListener("click",()=>{header.nextElementSibling.classList.toggle("user-content");});
});

// Floor filter functionality
document.getElementById('floorFilter').addEventListener('change', function() {
    const selectedFloor = this.value;
    const userBlocks = document.querySelectorAll('.user-block');
    
    userBlocks.forEach(block => {
        const blockFloor = block.getAttribute('data-floor');
        if (!selectedFloor || blockFloor === selectedFloor) {
            block.style.display = 'block';
        } else {
            block.style.display = 'none';
        }
    });
});

// Lightbox functionality
let currentImageIndex = 0;
let lightboxImages = [];
let currentImageList = []; // To store {src, id}

function openLightbox(src) {
    const lightbox = document.getElementById('lightbox');
    const lightboxImg = document.getElementById('lightbox-img');
    lightboxImg.src = src;
    lightbox.style.display = 'flex';
    document.body.style.overflow = 'hidden';
}

function openStackedLightbox(imageList) {
    if (imageList.length === 0) return;
    currentImageList = imageList;
    lightboxImages = imageList.map(item => item.src);
    currentImageIndex = 0;
    
    // Thêm nút chỉnh sửa vào lightbox
    const lightbox = document.getElementById('lightbox');
    let editButton = lightbox.querySelector('.lightbox-edit');
    
    if (!editButton) {
        editButton = document.createElement('button');
        editButton.className = 'lightbox-edit';
        editButton.innerHTML = '✏️ Chỉnh sửa';
        editButton.style.cssText = `
            position: absolute;
            top: 20px;
            left: 20px;
            background: #009bab;
            color: white;
            border: none;
            padding: 10px 15px;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 600;
            z-index: 10001;
        `;
        lightbox.appendChild(editButton);
    }
    
    editButton.onclick = function() {
        closeLightbox();
        openImageEditor(currentImageList[currentImageIndex].id, currentImageList[currentImageIndex].src);
    };
    
    openLightbox(lightboxImages[0]);
}

function closeLightbox() {
    document.getElementById('lightbox').style.display = 'none';
    document.body.style.overflow = 'auto';
}

function changeImage(direction) {
    if (lightboxImages.length === 0) return;
    currentImageIndex += direction;
    if (currentImageIndex >= lightboxImages.length) currentImageIndex = 0;
    if (currentImageIndex < 0) currentImageIndex = lightboxImages.length - 1;
    document.getElementById('lightbox-img').src = lightboxImages[currentImageIndex];
}

// After images gallery
function openAfterGallery(surveyId, startIndex = 0) {
    const previewDiv = document.getElementById(`after-images-preview-${surveyId}`);
    if (!previewDiv) return;
    
    let imagesArray = [];
    try {
        imagesArray = JSON.parse(previewDiv.dataset.images || '[]');
    } catch(e) {
        console.error('Error parsing images data');
    }
    
    if (imagesArray.length === 0) return;
    
    const imageList = imagesArray.map(img => ({src: 'data:image/jpeg;base64,' + img.data, id: surveyId}));
    openStackedLightbox(imageList);
}

// Image manager modal
function openImageManager(surveyId) {
    const modal = document.getElementById('imageManagerModal');
    const content = document.getElementById('imageManagerContent');
    
    const previewDiv = document.getElementById(`after-images-preview-${surveyId}`);
    if (!previewDiv) return;
    
    let imagesArray = [];
    try {
        imagesArray = JSON.parse(previewDiv.dataset.images || '[]');
    } catch(e) {
        console.error('Error parsing images');
    }
    
    let html = '<div class="image-gallery">';
    imagesArray.forEach((image, index) => {
        const src = 'data:image/jpeg;base64,' . image.data;
        html += `
            <div class="image-item">
                <img src="${src}" style="width: 100px; height: 100px; object-fit: cover; cursor: pointer;" onclick="openAfterGallery(${surveyId}, ${index})" title="${image.name}">
                <button class="delete-image" onclick="deleteImage(${surveyId}, ${index})" title="Xóa">×</button>
                <div style="font-size: 10px; text-align: center; margin-top: 2px; word-break: break-all;">${image.name}</div>
            </div>
        `;
    });
    html += '</div>';
    
    content.innerHTML = html;
    modal.style.display = 'block';
}

function closeImageManager() {
    document.getElementById('imageManagerModal').style.display = 'none';
}

// Delete image function
function deleteImage(surveyId, imageIndex) {
    if (!confirm('Bạn có chắc muốn xóa ảnh này?')) return;
    
    fetch('', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({
            delete_after_image: '1',
            survey_id: surveyId,
            image_index: imageIndex
        })
    })
    .then(r => r.json())
    .then(res => {
        if (res.success) {
            // Update UI without reload
            updateAfterImagesPreview(surveyId, res.updated_images);
            closeImageManager();
        } else if (res.error) {
            alert(res.error);
        }
    })
    .catch(err => {
        console.error('Lỗi xóa ảnh:', err);
        alert('Có lỗi xảy ra khi xóa ảnh');
    });
}

// Function to update after images preview in UI
function updateAfterImagesPreview(surveyId, imagesArray) {
    const previewDiv = document.getElementById(`after-images-preview-${surveyId}`);
    if (!previewDiv) return;

    let html = '<strong>Ảnh đã upload:</strong>';
    html += '<div class="stacked-images" onclick="openAfterGallery(' + surveyId + ')">';
    
    const displayCount = Math.min(3, imagesArray.length);
    for (let i = 0; i < displayCount; i++) {
        const src = 'data:image/jpeg;base64,' + imagesArray[i].data;
        html += `<img class="stacked-image" src="${src}" alt="Ảnh sau ${i+1}">`;
    }
    
    if (imagesArray.length > 3) {
        html += `<div class="image-count">+${imagesArray.length - 3}</div>`;
    }
    
    html += '</div>';
    html += '<div style="margin-top: 5px;">';
    html += `<button type="button" onclick="openImageManager(${surveyId})" style="background: #ef4444; color: white; border: none; padding: 4px 8px; border-radius: 4px; font-size: 11px; cursor: pointer;">Quản lý ảnh</button>`;
    html += '</div>';

    previewDiv.innerHTML = html;
    previewDiv.dataset.images = JSON.stringify(imagesArray);
}

// Upload multiple images (SỬA: Update UI without reload)
document.querySelectorAll('.upload-images-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        const surveyId = this.dataset.id;
        const fileInput = document.querySelector(`.after-images-input[data-id='${surveyId}']`);
        const files = fileInput.files;
        
        if (files.length === 0) {
            alert('Vui lòng chọn ít nhất một ảnh');
            return;
        }
        
        const formData = new FormData();
        formData.append('after_image_id', surveyId);
        
        for (let i = 0; i < files.length; i++) {
            formData.append('after_image[]', files[i]);
        }
        
        // Show loading
        this.innerHTML = '⏳ Đang upload...';
        this.disabled = true;
        
        fetch('', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(res => {
            if (res.success) {
                alert(res.message);
                // Update UI with new images
                updateAfterImagesPreview(surveyId, res.updated_images);
                // Clear input
                fileInput.value = '';
            } else if (res.error) {
                alert(res.error);
            }
        })
        .catch(err => {
            console.error('Lỗi upload ảnh:', err);
            alert('Có lỗi xảy ra khi upload ảnh');
        })
        .finally(() => {
            this.innerHTML = '📤 Upload Ảnh';
            this.disabled = false;
        });
    });
});

// Image Editor Functionality - ĐÃ SỬA ĐỔI HOÀN TOÀN VỚI CÁC TÍNH NĂNG MỚI
let imageEditor = document.getElementById('imageEditor');
let editorCanvas = document.getElementById('editorCanvas');
let ctx = editorCanvas.getContext('2d');
let currentTool = 'frame';
let currentSurveyId = null;
let historyStack = [];
let historyIndex = -1;
let textBoxes = [];
let frameBoxes = [];
let activeElement = null;
let frameAdded = false; // Biến để kiểm tra đã thêm frame chưa

// Editor tools
document.getElementById('frameTool').addEventListener('click', () => setTool('frame'));
document.getElementById('textTool').addEventListener('click', () => setTool('text'));
document.getElementById('clearCanvas').addEventListener('click', clearCanvas);
document.getElementById('undoAction').addEventListener('click', undoAction);
document.getElementById('cancelEdit').addEventListener('click', closeImageEditor);
document.getElementById('addTextBtn').addEventListener('click', addTextBox);

// Frame color picker
document.getElementById('frameColor').addEventListener('change', function() {
    // Update color for all existing frames
    frameBoxes.forEach(frame => {
        frame.style.borderColor = this.value;
    });
});

// Save edited image - KHÔNG RELOAD TRANG
document.getElementById('saveEditedImage').addEventListener('click', function() {
    if (!currentSurveyId) return;
    
    // Draw all elements onto canvas before saving
    drawElementsToCanvas();
    
    const imageData = editorCanvas.toDataURL('image/png');
    
    // Show loading
    this.innerHTML = '⏳ Đang lưu...';
    this.disabled = true;
    
    fetch('', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({
            save_edited_image: '1',
            survey_id: currentSurveyId,
            image_data: imageData
        })
    })
    .then(response => response.json())
    .then(res => {
        if (res.success) {
            alert(res.message);
            closeImageEditor();
            // KHÔNG RELOAD TRANG - chỉ đóng editor
            // Có thể thêm thông báo thành công hoặc cập nhật UI nếu cần
        } else {
            alert(res.error || 'Lỗi khi lưu ảnh');
        }
    })
    .catch(err => {
        console.error('Lỗi lưu ảnh:', err);
        alert('Có lỗi xảy ra khi lưu ảnh');
    })
    .finally(() => {
        this.innerHTML = '💾 Lưu ảnh';
        this.disabled = false;
    });
});

function setTool(tool) {
    currentTool = tool;
    
    // Update active button
    document.querySelectorAll('.editor-toolbar button').forEach(btn => {
        btn.classList.remove('active');
    });
    
    if (tool === 'frame') {
        document.getElementById('frameTool').classList.add('active');
        editorCanvas.style.cursor = 'crosshair';
        document.getElementById('textToolOptions').style.display = 'none';
        document.getElementById('frameColorPicker').style.display = 'flex';
        
        // Reset frameAdded khi chọn lại tool frame
        frameAdded = false;
        
        // Add frame on canvas click - CHO PHÉP NHIỀU FRAME
        editorCanvas.onclick = function(e) {
            if (currentTool === 'frame') {
                addFrameBox(e.offsetX, e.offsetY);
            }
        };
    } else if (tool === 'text') {
        document.getElementById('textTool').classList.add('active');
        editorCanvas.style.cursor = 'default';
        document.getElementById('textToolOptions').style.display = 'flex';
        document.getElementById('frameColorPicker').style.display = 'none';
        editorCanvas.onclick = null;
    }
}

function saveState() {
    // Only keep last 10 states for memory management
    if (historyStack.length >= 10) {
        historyStack.shift();
    }
    historyStack.push({
        canvas: editorCanvas.toDataURL(),
        textBoxes: [...textBoxes],
        frameBoxes: [...frameBoxes]
    });
    historyIndex = historyStack.length - 1;
}

function undoAction() {
    if (historyIndex > 0) {
        historyIndex--;
        const state = historyStack[historyIndex];
        const img = new Image();
        img.onload = function() {
            ctx.clearRect(0, 0, editorCanvas.width, editorCanvas.height);
            ctx.drawImage(img, 0, 0);
            
            // Restore elements
            removeElementsFromDOM();
            textBoxes = [...state.textBoxes];
            frameBoxes = [...state.frameBoxes];
            
            // Re-add elements to DOM
            textBoxes.forEach(box => {
                document.querySelector('.editor-canvas-container').appendChild(box);
                makeElementDraggable(box);
                makeElementResizable(box);
            });
            
            frameBoxes.forEach(box => {
                document.querySelector('.editor-canvas-container').appendChild(box);
                makeElementDraggable(box);
                makeElementResizable(box);
            });
            
            // Update frameAdded status
            frameAdded = frameBoxes.length > 0;
        };
        img.src = state.canvas;
    }
}

function clearCanvas() {
    if (!confirm('Bạn có chắc muốn xóa tất cả?')) return;
    
    // Clear canvas completely
    ctx.clearRect(0, 0, editorCanvas.width, editorCanvas.height);
    
    // Redraw the original image
    const img = new Image();
    img.onload = function() {
        ctx.drawImage(img, 0, 0, editorCanvas.width, editorCanvas.height);
        saveState();
    };
    img.src = historyStack[0].canvas; // Original image
    
    // Clear all elements
    textBoxes = [];
    frameBoxes = [];
    frameAdded = false;
    removeElementsFromDOM();
}

// Frame Box Functionality - CHO PHÉP NHIỀU FRAME
function addFrameBox(x, y) {
    const frameColor = document.getElementById('frameColor').value;
    
    const frameBox = document.createElement('div');
    frameBox.className = 'frame-box';
    frameBox.style.position = 'absolute';
    frameBox.style.left = (x - 25) + 'px';
    frameBox.style.top = (y - 25) + 'px';
    frameBox.style.width = '50px';
    frameBox.style.height = '50px';
    frameBox.style.borderColor = frameColor;
    frameBox.style.backgroundColor = 'transparent'; // Nền trong suốt
    
    const handle = document.createElement('div');
    handle.className = 'frame-box-handle';
    
    // Controls for the frame box
    const controls = document.createElement('div');
    controls.className = 'element-controls';
    controls.innerHTML = `
        <button class="delete-element" title="Xóa">×</button>
        <button class="bring-forward" title="Lên trước">↑</button>
        <button class="send-backward" title="Xuống sau">↓</button>
    `;
    
    frameBox.appendChild(handle);
    frameBox.appendChild(controls);
    
    // Add to canvas container
    const canvasContainer = document.querySelector('.editor-canvas-container');
    canvasContainer.appendChild(frameBox);
    
    // Make frame box draggable and resizable
    makeElementDraggable(frameBox);
    makeElementResizable(frameBox);
    
    // Add event listeners for controls
    const deleteBtn = controls.querySelector('.delete-element');
    const bringForwardBtn = controls.querySelector('.bring-forward');
    const sendBackwardBtn = controls.querySelector('.send-backward');
    
    deleteBtn.addEventListener('click', function(e) {
        e.stopPropagation();
        frameBox.remove();
        frameBoxes = frameBoxes.filter(box => box !== frameBox);
        frameAdded = frameBoxes.length > 0;
        saveState();
    });
    
    bringForwardBtn.addEventListener('click', function(e) {
        e.stopPropagation();
        frameBox.style.zIndex = parseInt(frameBox.style.zIndex || 20) + 1;
    });
    
    sendBackwardBtn.addEventListener('click', function(e) {
        e.stopPropagation();
        const currentZ = parseInt(frameBox.style.zIndex || 20);
        if (currentZ > 1) {
            frameBox.style.zIndex = currentZ - 1;
        }
    });
    
    // Add to frame boxes array
    frameBoxes.push(frameBox);
    
    // Set as active
    setActiveElement(frameBox);
    
    saveState();
}

// Text Box Functionality với màu chữ
function addTextBox() {
    const text = document.getElementById('textInput').value.trim();
    if (!text) {
        alert('Vui lòng nhập văn bản');
        return;
    }
    
    const fontSize = parseInt(document.getElementById('textFontSize').value);
    const textColor = document.getElementById('textColor').value;
    
    // Create text box element
    const textBox = document.createElement('div');
    textBox.className = 'text-box';
    textBox.style.position = 'absolute';
    textBox.style.left = '50px';
    textBox.style.top = '50px';
    textBox.style.width = '200px';
    textBox.style.height = '60px';
    textBox.style.fontSize = fontSize + 'px';
    textBox.style.zIndex = '20';
    
    const textarea = document.createElement('textarea');
    textarea.value = text;
    textarea.style.fontSize = fontSize + 'px';
    textarea.style.color = textColor;
    textarea.style.backgroundColor = 'transparent';
    
    const handle = document.createElement('div');
    handle.className = 'text-box-handle';
    
    // Controls for the text box
    const controls = document.createElement('div');
    controls.className = 'element-controls';
    controls.innerHTML = `
        <button class="delete-element" title="Xóa">×</button>
        <button class="bring-forward" title="Lên trước">↑</button>
        <button class="send-backward" title="Xuống sau">↓</button>
    `;
    
    textBox.appendChild(textarea);
    textBox.appendChild(handle);
    textBox.appendChild(controls);
    
    // Add to canvas container
    const canvasContainer = document.querySelector('.editor-canvas-container');
    canvasContainer.appendChild(textBox);
    
    // Make text box draggable and resizable
    makeElementDraggable(textBox);
    makeElementResizable(textBox);
    
    // Add event listeners for controls
    const deleteBtn = controls.querySelector('.delete-element');
    const bringForwardBtn = controls.querySelector('.bring-forward');
    const sendBackwardBtn = controls.querySelector('.send-backward');
    
    deleteBtn.addEventListener('click', function(e) {
        e.stopPropagation();
        textBox.remove();
        textBoxes = textBoxes.filter(box => box !== textBox);
        saveState();
    });
    
    bringForwardBtn.addEventListener('click', function(e) {
        e.stopPropagation();
        textBox.style.zIndex = parseInt(textBox.style.zIndex || 20) + 1;
    });
    
    sendBackwardBtn.addEventListener('click', function(e) {
        e.stopPropagation();
        const currentZ = parseInt(textBox.style.zIndex || 20);
        if (currentZ > 1) {
            textBox.style.zIndex = currentZ - 1;
        }
    });
    
    // Add to text boxes array
    textBoxes.push(textBox);
    
    // Set as active
    setActiveElement(textBox);
    
    // Clear input
    document.getElementById('textInput').value = '';
    
    saveState();
}

function makeElementDraggable(element) {
    let pos1 = 0, pos2 = 0, pos3 = 0, pos4 = 0;
    
    element.onmousedown = dragMouseDown;
    
    function dragMouseDown(e) {
        e.preventDefault();
        // Get the mouse cursor position at startup
        pos3 = e.clientX;
        pos4 = e.clientY;
        document.onmouseup = closeDragElement;
        // Call a function whenever the cursor moves
        document.onmousemove = elementDrag;
        setActiveElement(element);
    }
    
    function elementDrag(e) {
        e.preventDefault();
        // Calculate the new cursor position
        pos1 = pos3 - e.clientX;
        pos2 = pos4 - e.clientY;
        pos3 = e.clientX;
        pos4 = e.clientY;
        // Set the element's new position
        element.style.top = (element.offsetTop - pos2) + "px";
        element.style.left = (element.offsetLeft - pos1) + "px";
    }
    
    function closeDragElement() {
        // Stop moving when mouse button is released
        document.onmouseup = null;
        document.onmousemove = null;
        saveState();
    }
}

function makeElementResizable(element) {
    const handle = element.querySelector('.text-box-handle, .frame-box-handle');
    
    handle.onmousedown = function(e) {
        e.preventDefault();
        e.stopPropagation();
        
        const startX = e.clientX;
        const startY = e.clientY;
        const startWidth = parseInt(document.defaultView.getComputedStyle(element).width, 10);
        const startHeight = parseInt(document.defaultView.getComputedStyle(element).height, 10);
        
        function doDrag(e) {
            element.style.width = (startWidth + e.clientX - startX) + 'px';
            element.style.height = (startHeight + e.clientY - startY) + 'px';
        }
        
        function stopDrag() {
            document.documentElement.removeEventListener('mousemove', doDrag, false);
            document.documentElement.removeEventListener('mouseup', stopDrag, false);
            saveState();
        }
        
        document.documentElement.addEventListener('mousemove', doDrag, false);
        document.documentElement.addEventListener('mouseup', stopDrag, false);
    };
}

function setActiveElement(element) {
    // Remove active class from all elements
    textBoxes.forEach(box => box.classList.remove('active'));
    frameBoxes.forEach(box => box.classList.remove('active'));
    // Add active class to current element
    element.classList.add('active');
    activeElement = element;
}

function removeElementsFromDOM() {
    textBoxes.forEach(box => {
        if (box.parentNode) {
            box.parentNode.removeChild(box);
        }
    });
    frameBoxes.forEach(box => {
        if (box.parentNode) {
            box.parentNode.removeChild(box);
        }
    });
}

function drawElementsToCanvas() {
    // Draw frame boxes
    frameBoxes.forEach(frameBox => {
        const x = parseInt(frameBox.style.left);
        const y = parseInt(frameBox.style.top);
        const width = parseInt(frameBox.style.width);
        const height = parseInt(frameBox.style.height);
        const borderColor = frameBox.style.borderColor;
        
        ctx.strokeStyle = borderColor;
        ctx.lineWidth = 2;
        ctx.strokeRect(x, y, width, height);
    });
    
    // Draw text boxes
    textBoxes.forEach(textBox => {
        const textarea = textBox.querySelector('textarea');
        const text = textarea.value;
        const x = parseInt(textBox.style.left);
        const y = parseInt(textBox.style.top);
        const fontSize = parseInt(textBox.style.fontSize);
        const textColor = textarea.style.color;
        
        ctx.font = `${fontSize}px Arial`;
        ctx.fillStyle = textColor;
        ctx.fillText(text, x + 5, y + fontSize + 5);
    });
}

// Open image editor
function openImageEditor(surveyId, imageSrc) {
    currentSurveyId = surveyId;
    textBoxes = [];
    frameBoxes = [];
    frameAdded = false;
    removeElementsFromDOM();
    
    const img = new Image();
    img.onload = function() {
        // Set canvas size to match image
        editorCanvas.width = img.width;
        editorCanvas.height = img.height;
        
        // Draw image on canvas
        ctx.drawImage(img, 0, 0);
        
        // Save initial state
        historyStack = [{
            canvas: editorCanvas.toDataURL(),
            textBoxes: [],
            frameBoxes: []
        }];
        historyIndex = 0;
        
        // Show editor
        imageEditor.style.display = 'flex';
        document.body.style.overflow = 'hidden';
    };
    img.src = imageSrc;
}

function closeImageEditor() {
    imageEditor.style.display = 'none';
    document.body.style.overflow = 'auto';
    currentSurveyId = null;
    historyStack = [];
    historyIndex = -1;
    textBoxes = [];
    frameBoxes = [];
    frameAdded = false;
    removeElementsFromDOM();
}
// Approve functionality (Chỉ Admin) - ĐÃ SỬA ĐỂ MỖI DÒNG DUYỆT RIÊNG
document.querySelectorAll('.approve-btn').forEach(btn=>{
    btn.addEventListener('click', e=>{
        e.preventDefault();
        const row = btn.closest('tr');
        const id = btn.dataset.id;
        const action = btn.dataset.action;
        const note1Input = row.querySelector('.note1-input');
        const note1 = note1Input ? note1Input.value : '';
        
        // Show loading
        btn.innerHTML = '⏳ Đang xử lý...';
        btn.disabled = true;
        
        fetch('', {
            method:'POST',
            headers:{'Content-Type':'application/x-www-form-urlencoded'},
            body: new URLSearchParams({
                approve_id: id,
                action: action,
                note1: note1
            })
        }).then(res=>res.json())
        .then(data=>{
            if(data.status == 1 || data.status == 2) {
                // Cập nhật chỉ dòng hiện tại, không phải cả nhóm
                const statusSpan = row.querySelector('[id^="status-1-"]');
                if (statusSpan) {
                    // Cập nhật trạng thái
                    if (data.status == 1) {
                        statusSpan.textContent='✅ Đã duyệt';
                        statusSpan.className = 'status-approved';
                    } else if (data.status == 2) {
                        statusSpan.textContent='❌ Từ chối';
                        statusSpan.className = 'status-rejected';
                    }
                    
                    // Ẩn nút duyệt/từ chối trong dòng hiện tại
                    const buttons = row.querySelectorAll('.approve-btn');
                    buttons.forEach(button => {
                        button.style.display = 'none';
                        button.disabled = true;
                    });
                    
                    // Cập nhật cột phân công nếu có
                    if(data.assign_html && data.survey_id == id) {
                        const assignCol = document.getElementById('assign-col-'+id);
                        if(assignCol) {
                            assignCol.innerHTML = data.assign_html;
                            
                            // Gắn lại sự kiện cho nút phân công mới
                            const newAssignBtn = assignCol.querySelector('.assign-btn');
                            if(newAssignBtn) {
                                newAssignBtn.addEventListener('click', assignButtonHandler);
                            }
                        }
                    }
                }
                
                // Cập nhật note1 cho dòng hiện tại
                const rowNote1Input = row.querySelector('.note1-input');
                const rowNoteSpan = row.querySelector('.note1-text');
                if(rowNote1Input) {
                    rowNote1Input.value = note1;
                }
                if(rowNoteSpan) {
                    rowNoteSpan.textContent = note1;
                }
                
                // Thông báo thành công
                if (data.status == 1) {
                    alert('✅ Đã duyệt thành công! Mục phân công đã hiển thị.');
                } else {
                    alert('❌ Đã từ chối thành công!');
                }
            } else if (data.error) {
                alert(data.error);
            }
        })
        .catch(err=>{
            console.error('Lỗi duyệt:', err);
            alert('❌ Có lỗi xảy ra khi duyệt');
        })
        .finally(() => {
            if (data && data.status) {
                btn.innerHTML = data.status == 1 ? '✅ Đã duyệt' : '❌ Từ chối';
            }
            btn.disabled = false;
        });
    });
});


// Hàm cập nhật giao diện phân công
function updateAssignUI() {
    const row = this.closest('tr');
    const id = this.dataset.id;
    const deadlineInput = document.querySelector(`.deadline-input[data-id='${id}']`);
    const assignInput = document.querySelector(`.assign-input[data-id='${id}']`);
    
    // Cập nhật thông tin hiển thị
    const assignedInfo = row.querySelector('.assigned-info');
    if (assignedInfo) {
        const deadline = deadlineInput ? deadlineInput.value : '';
        const assignedName = assignInput ? assignInput.options[assignInput.selectedIndex]?.textContent : '-';
        
        assignedInfo.innerHTML = `
            <span><strong>Deadline:</strong> ${deadline || '-'}</span>
            <span><strong>Giám sát:</strong> ${assignedName}</span>
        `;
    }
}
// Assign functionality (Chỉ Admin) - SỬA ĐỂ CHỈ PHÂN CÔNG MỘT KHẢO SÁT
function assignButtonHandler() {
    const id = this.dataset.id;
    const row = this.closest('tr');
    
    const deadlineInput = row.querySelector(`.deadline-input[data-id='${id}']`);
    const assignInput = row.querySelector(`.assign-input[data-id='${id}']`);
    
    const deadline = deadlineInput ? deadlineInput.value : '';
    const assigned = assignInput ? assignInput.value : '';
    const assignedName = assignInput ? assignInput.options[assignInput.selectedIndex]?.textContent : '';

    if(!assigned) {
        alert('Vui lòng chọn người giám sát');
        return;
    }

    if(!deadline) {
        alert('Vui lòng chọn deadline');
        return;
    }

    this.innerHTML = '⏳ Đang xử lý...';
    this.disabled = true;

    fetch('', {
        method:'POST',
        headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({
            assign_id: id,
            deadline: deadline,
            assigned_to: assigned
        })
    })
    .then(r => r.json())
    .then(res => {
        if(res.success) {
            // Cập nhật UI chỉ cho dòng hiện tại
            const tdAssign = document.getElementById(`assign-col-${id}`);
            if(tdAssign) {
                const formattedDeadline = deadline ? new Date(deadline).toLocaleDateString('vi-VN') : '-';
                
                tdAssign.innerHTML = `
                    <div class="assigned-info">
                        <span><strong>Deadline:</strong> ${formattedDeadline}</span>
                        <span><strong>Giám sát:</strong> ${assignedName || '-'}</span>
                    </div>
                    <div style="background: #f8fafc; padding: 10px; border-radius: 6px; border: 1px solid #e2e8f0;">
                        <label style="display: block; margin-bottom: 5px; font-size: 12px; font-weight: bold;">Deadline:</label>
                        <input type="date" class="deadline-input" data-id="${id}" value="${deadline || ''}" style="width: 100%;">
                        
                        <label style="display: block; margin: 10px 0 5px 0; font-size: 12px; font-weight: bold;">Giám sát:</label>
                        <select class="assign-input" data-id="${id}" style="width: 100%;">
                            <option value="">-- Chọn giám sát --</option>
                            <?php foreach($supervisors as $sup): ?>
                                <option value="<?= $sup['id_user'] ?>" ${assigned == '<?= $sup['id_user'] ?>' ? 'selected' : ''}>
                                    <?= htmlspecialchars($sup['username']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        
                        <button class="assign-btn" data-id="${id}" style="width: 100%; margin-top: 10px;">
                            📋 Cập nhật phân công
                        </button>
                    </div>
                `;
                
                const newBtn = tdAssign.querySelector('.assign-btn');
                newBtn.addEventListener('click', assignButtonHandler);
            }
            
            alert('✅ Phân công thành công!');
        } else if(res.error) {
            alert(res.error);
        }
    })
    .catch(err => {
        console.error('Lỗi phân công:', err);
        alert('❌ Có lỗi xảy ra khi phân công');
    })
    .finally(() => {
        this.innerHTML = '📋 Phân công';
        this.disabled = false;
    });
}

// Hàm tìm tất cả các dòng trong cùng nhóm
function getRowsInSameGroup(startRow) {
    const rows = [];
    const userBlock = startRow.closest('.user-block');
    if (userBlock) {
        const table = userBlock.querySelector('table');
        if (table) {
            const tbody = table.querySelector('tbody');
            if (tbody) {
                rows.push(...Array.from(tbody.querySelectorAll('tr')));
            }
        }
    }
    return rows;
}

// Gắn sự kiện cho các nút phân công ban đầu
document.querySelectorAll('.assign-btn').forEach(btn => {
    btn.addEventListener('click', assignButtonHandler);
});

// Update status (Admin và Giám sát được phân công)
document.querySelectorAll('.update-status-btn').forEach(btn=>{
    btn.addEventListener('click', function(){
        const id = this.dataset.id;
        const status = document.querySelector(`.status-input[data-id='${id}']`).value;
        const note2 = document.querySelector(`.note2-input[data-id='${id}']`).value;
        const completedAt = document.querySelector(`.completed-at-input[data-id='${id}']`).value;

        fetch('', {
            method:'POST',
            headers:{'Content-Type':'application/x-www-form-urlencoded'},
            body: new URLSearchParams({
                update_repair_status: id,
                repair_status: status,
                note2: note2,
                completed_at: completedAt
            })
        })
        .then(r=>r.json())
        .then(res=>{
            if(res.success) {
                alert('✅ Đã cập nhật trạng thái thành công!');
            } else if(res.error) {
                alert(res.error);
            }
        })
        .catch(err=>{
            console.error('Lỗi cập nhật:', err);
            alert('❌ Có lỗi xảy ra khi cập nhật');
        });
    });
});

// Complete repair (Admin và Giám sát được phân công) - CHUYỂN ẢNH SAU THÀNH ẢNH TRƯỚC
document.querySelectorAll('.complete-repair-btn').forEach(btn=>{
    btn.addEventListener('click', function(){
        const id = this.dataset.id;
        const status = document.querySelector(`.status-input[data-id='${id}']`).value;
        const note2 = document.querySelector(`.note2-input[data-id='${id}']`).value;
        const completedAt = document.querySelector(`.completed-at-input[data-id='${id}']`).value;

        if(!confirm('Xác nhận hoàn thành công việc này? Ảnh sau sửa chữa sẽ được chuyển thành ảnh trước và không thể sửa lại.')) {
            return;
        }

        fetch('', {
            method:'POST',
            headers:{'Content-Type':'application/x-www-form-urlencoded'},
            body: new URLSearchParams({
                complete_repair: id,
                repair_status: status,
                note2: note2,
                completed_at: completedAt
            })
        })
        .then(r=>r.json())
        .then(res=>{
            if(res.success) {
                alert('✅ Đã hoàn thành công việc! Ảnh sau sửa chữa đã được chuyển thành ảnh trước.');
                location.reload();
            } else if(res.error) {
                alert(res.error);
            }
        })
        .catch(err=>{
            console.error('Lỗi hoàn thành:', err);
            alert('❌ Có lỗi xảy ra khi hoàn thành');
        });
    });
});

// Modal functions
const modal = document.getElementById("userModal");
function openAddModal(){
    <?php if($idRole != 1): ?>
    return; // Không cho phép thêm nếu không phải admin
    <?php endif; ?>
    document.getElementById("modalTitle").textContent="Thêm người dùng";
    document.getElementById("edit_id").value="";
    document.getElementById("username").value="";
    document.getElementById("fullname").value="";
    document.getElementById("password").value="";
    document.getElementById("password").required = true;
    document.getElementById("id_role").value=2;
    modal.style.display="block";
}

function openEditModal(id,username,fullname,role){
    document.getElementById("modalTitle").textContent="Sửa người dùng";
    document.getElementById("edit_id").value=id;
    document.getElementById("username").value=username;
    document.getElementById("fullname").value=fullname;
    document.getElementById("password").value="";
    document.getElementById("password").required = false;
    <?php if($idRole == 1): ?>
    document.getElementById("id_role").value=role;
    <?php endif; ?>
    modal.style.display="block";
}
function closeModal(){modal.style.display="none";}
window.onclick = function(event){if(event.target==modal){modal.style.display="none";}}
document.getElementById("openAddModal")?.addEventListener("click", openAddModal);

// Close lightbox on ESC key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeLightbox();
        closeImageManager();
        closeImageEditor();
    }
    if (e.key === 'ArrowLeft') changeImage(-1);
    if (e.key === 'ArrowRight') changeImage(1);
});
</script>
</body>
</html>