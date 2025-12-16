<?php
header('Content-Type: application/json; charset=utf-8');

$host = "10.36.9.252";
$port = 3306;
$dbname = "ks_survey";
$user = "hmtd";
$pass = "Hmtd@1234567";

try {
    $dsn = "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    $pdo = new PDO($dsn, $user, $pass, $options);

    // --- Lấy danh sách tầng ---
    $stmt = $pdo->query("SELECT id_floor, name_floor FROM floors ORDER BY id_floor ASC");
    $floors = $stmt->fetchAll();

    // --- Lấy danh sách khu vực theo tầng ---
    $stmt = $pdo->query("SELECT id_area, name_area, id_floor FROM areas ORDER BY id_area ASC");
    $areasRaw = $stmt->fetchAll();
    $areas = [];
    foreach ($areasRaw as $a) {
        $fid = $a['id_floor'];
        if (!isset($areas[$fid])) $areas[$fid] = [];
        $areas[$fid][] = [
            'id_area' => (int)$a['id_area'],
            'name_area' => $a['name_area']
        ];
    }

    // --- Lấy danh sách section ---
    $stmt = $pdo->query("SELECT id_section, name_section FROM sections ORDER BY id_section ASC");
    $sectionsRaw = $stmt->fetchAll();
    $sections = [];
    foreach ($sectionsRaw as $s) {
        $sections[] = [
            'id_section' => (int)$s['id_section'],
            'name_section' => $s['name_section']
        ];
    }

    // --- Lấy option của mỗi section ---
    $stmt = $pdo->query("SELECT id_option, id_section, option_text FROM section_options ORDER BY id_option ASC");
    $optionsRaw = $stmt->fetchAll();
    $section_options = [];
    foreach ($optionsRaw as $opt) {
        $sid = $opt['id_section'];
        if (!isset($section_options[$sid])) $section_options[$sid] = [];
        $section_options[$sid][] = [
            'id_option' => (int)$opt['id_option'],
            'option_text' => $opt['option_text']
        ];
    }

    echo json_encode([
        'success' => true,
        'floors' => $floors,
        'areas' => $areas,
        'sections' => $sections,
        'section_options' => $section_options
    ], JSON_UNESCAPED_UNICODE);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Lỗi cơ sở dữ liệu: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
?>
