<?php
session_start();
include "db.php"; 

if(!isset($_SESSION['user'])){
    header("Location: api_login.php");
    exit;
}

$user = $_SESSION['user'];
$id_user = $user['id_user'];
$id_role = $user['id_role']; 

// Lấy full_name từ database
$stmt = $pdo->prepare("SELECT full_name FROM users WHERE id_user = ?");
$stmt->execute([$id_user]);
$user['full_name'] = $stmt->fetchColumn() ?: '';

// Lấy danh sách tầng và khu vực theo phân công của admin
if($id_role == 1 || $id_role == 3){
    $stmt = $pdo->query("SELECT id_floor, name_floor FROM floors ORDER BY id_floor");
    $floors = $stmt->fetchAll();
    
    $areas = [];
    foreach($floors as $f){
        $stmt = $pdo->prepare("SELECT id_area, name_area FROM areas WHERE id_floor=? ORDER BY id_area");
        $stmt->execute([$f['id_floor']]);
        $areas[$f['id_floor']] = $stmt->fetchAll();
    }
} else {
    $stmt = $pdo->prepare("
        SELECT DISTINCT f.id_floor, f.name_floor, a.id_area, a.name_area 
        FROM schedule s
        INNER JOIN areas a ON s.id_area = a.id_area
        INNER JOIN floors f ON a.id_floor = f.id_floor
        WHERE s.id_user = ?
        ORDER BY f.id_floor, a.id_area
    ");
    $stmt->execute([$id_user]);
    $assignedAreas = $stmt->fetchAll();
    
    $floors = [];
    $areas = [];
    
    foreach($assignedAreas as $area){
        $floorId = $area['id_floor'];
        $floorName = $area['name_floor'];
        
        if(!isset($floors[$floorId])){
            $floors[$floorId] = [
                'id_floor' => $floorId,
                'name_floor' => $floorName
            ];
        }
        
        if(!isset($areas[$floorId])){
            $areas[$floorId] = [];
        }
        
        $areas[$floorId][] = [
            'id_area' => $area['id_area'],
            'name_area' => $area['name_area']
        ];
    }
    
    $floors = array_values($floors);
}

// Lấy danh sách section
$stmt = $pdo->query("SELECT id_section, name_section FROM sections ORDER BY id_section");
$sections = $stmt->fetchAll();

// Lấy tùy chọn section
$stmt = $pdo->query("SELECT id_option, id_section, option_text FROM section_options ORDER BY id_option");
$section_options = [];
while($row = $stmt->fetch()){
    $section_options[$row['id_section']][] = $row;
}

// Kiểm tra nếu user không có phân công nào
$hasAssignment = !empty($floors);

$surveyData = [
    'floors' => $floors,
    'areas' => $areas,
    'sections' => $sections,
    'section_options' => $section_options,
    'has_assignment' => $hasAssignment
];
?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Form khảo sát công trình</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
<style>
    :root {
  --bg:#f4f7fb;
  --card:#fff;
  --accent:#009bab;
  --accent-2:#06b6d4;
  --radius:14px;
  --gap:18px;
  --pad:18px;
  --maxw:100%;
  font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,"Helvetica Neue",Arial;
}
*{box-sizing:border-box;margin:0;padding:0}
body {
  margin:0;
  background:linear-gradient(180deg,#eef2ff 0%,var(--bg) 100%);
  color:#111827;
  position:relative;
}
.wrap {
  width:100%;
  max-width:100%;
  margin:0 auto;
  padding:0 24px;
  position:relative;
}
.logo {max-width:200px;overflow:hidden;margin-bottom:12px;}
.logo img{width:100%;height:100%;object-fit:cover;display:block;}
.logout-btn {
  padding:10px 16px;
  border:none;
  border-radius:10px;
  color:#fff;
  font-weight:600;
  font-size:15px;
  cursor:pointer;
  box-shadow:0 4px 12px rgba(0,0,0,0.15);
  z-index:100;
  transition:all 0.2s;
  position:absolute;
  top:24px;
  right:50px;
  background:#ef4444;
}
.logout-btn:hover{background:#dc2626;}
.guide-btn {
  padding:10px 16px;
  border:none;
  border-radius:10px;
  color:#fff;
  font-weight:600;
  font-size:15px;
  cursor:pointer;
  box-shadow:0 4px 12px rgba(0,0,0,0.15);
  z-index:100;
  transition:all 0.2s;
  position:absolute;
  top:64px;
  right:50px;
  background:#06b6d4;
}
.guide-btn:hover{background:#0891b2;}
@media (max-width: 768px) {
  .logout-btn {
    right: 30px;
    font-size: 14px;
    padding: 8px 12px;
  }
  .guide-btn {
    right: 30px;
    font-size: 14px;
    padding: 8px 12px;
    top: 54px;
  }
}
@media (max-width: 480px) {
  .logout-btn {
    right: 30px;
    font-size: 13px;
    padding: 6px 10px;
    top: 16px;
  }
  .guide-btn {
    right: 30px;
    font-size: 13px;
    padding: 6px 10px;
    top: 46px;
  }
}
form.card {
  background:var(--card);
  border-radius:var(--radius);
  padding:24px;
  box-shadow:0 8px 30px rgba(15,23,42,0.06);
  width:100%;
  position:relative;
}
legend {
  font-weight:600;
  padding:0 6px;
  color:var(--accent);
  display:flex;
  align-items:center;
  gap:12px;
}

/* Grid 4 cột */
.grid {
  display:grid;
  grid-template-columns:repeat(4,1fr);
  gap:var(--gap);
  align-items:center;
}
@media(max-width:1000px){.grid{grid-template-columns:1fr 1fr;}}
@media(max-width:700px){.grid{grid-template-columns:1fr;}}
fieldset {
  width:100%;
  border:1px solid #e2e8f0;
  border-radius:12px;
  padding:20px;
  background:linear-gradient(180deg,rgba(6,182,212,0.03),transparent);
  margin-bottom:20px;
}
.grid label {
  display:block;
  font-weight:600;
  margin-bottom:6px;
  color:#374151;
  font-size:14px;
}
.grid select {
  width:100%;
  padding:12px 14px;
  border:1px solid #d1d5db;
  border-radius:10px;
  background:#fff;
  font-size:15px;
  font-weight:500;
  color:#111827;
  box-shadow:0 2px 6px rgba(0,0,0,0.04);
  transition:border .2s, box-shadow .2s;
}
.grid select:focus {
  outline:none;
  border-color:var(--accent);
  box-shadow:0 0 0 3px rgba(37,99,235,0.2);
}

/* Xin chào user */
#welcomeMsg {
  font-size:15px;
  font-weight:600;
  color:#16a34a;
  padding:12px;
  background:#f0fdf4;
  border:1px solid #bbf7d0;
  border-radius:10px;
  text-align:center;
}

/* Nút danh sách giám sát */
#manageBtn {
  width:100%;
  padding:14px;
  border:none;
  border-radius:10px;
  background:#009bab;
  color:#fff;
  font-weight:600;
  cursor:pointer;
  transition:all .2s;
}
#manageBtn:hover {background:#1e40af;}

/* Upload hình */
.upload-block{margin:0;display:flex;align-items:center;gap:12px;}
.upload-btn{cursor:pointer;color:var(--accent);border:2px dashed var(--accent);padding:8px 12px;border-radius:8px;transition:.2s;background:#f8fafc;}
.upload-btn:hover{background:#f0f9ff;}
.upload-block input[type="file"]{display:none;}

/* Stacked images preview */
.stacked-images-container {
  margin-top: 10px;
  position: relative;
  width: 120px;
  height: 120px;
}
.stacked-images {
  position: relative;
  width: 100%;
  height: 100%;
}
.stacked-image {
  position: absolute;
  width: 50px;
  height: 50px;
  object-fit: cover;
  border-radius: 8px;
  border: 3px solid white;
  box-shadow: 0 2px 8px rgba(0,0,0,0.2);
  cursor: pointer;
  transition: all 0.3s ease;
}
.stacked-image:hover {
  transform: scale(1.05);
  z-index: 10;
}
.image-count {
  position: absolute;
  bottom: -5px;
  right: -5px;
  background: #3b82f6;
  color: white;
  border-radius: 50%;
  width: 24px;
  height: 24px;
  font-size: 12px;
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 4;
  font-weight: bold;
}
.remove-image-btn {
  position: absolute;
  top: -8px;
  right: -8px;
  background: #ef4444;
  color: white;
  border: none;
  border-radius: 50%;
  width: 20px;
  height: 20px;
  font-size: 12px;
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 5;
}

/* Section option */
.options{display:grid;grid-template-columns:repeat(5,1fr);gap:12px;padding-top:12px;}
@media(max-width:1000px){.options{grid-template-columns:repeat(3,1fr);}}
@media(max-width:700px){.options{grid-template-columns:repeat(2,1fr);}}
@media(max-width:480px){.options{grid-template-columns:1fr;}}
.option{display:flex;align-items:center;gap:6px;padding:6px 10px;border-radius:10px;border:1px solid transparent;cursor:pointer;transition:all .18s;background:#fff;}
.option input[type="checkbox"]{transform:scale(1.15);}

/* Buttons */
.controls{display:flex;gap:12px;align-items:center;margin-top:16px;}
.btn{background:var(--accent);color:#fff;padding:10px 14px;border-radius:10px;border:0;cursor:pointer;font-weight:600;box-shadow:0 8px 24px rgba(37,99,235,0.18);transition:all .2s;}
.btn:hover{background:#1e40af;}

/* Tabs */
.tabs{display:flex;gap:12px;margin-bottom:16px;flex-wrap:wrap;}
.tab {
    padding: 8px 7px;
    border-radius: 8px;
    background: #f1f5f9;
    cursor: pointer;
    font-weight: 600;
    transition: all 0.2s;
}.tab:hover{background:#e2e8f0;}
.tab.active{background:#009bab;color:#fff;}
.section-content{display:none;margin-bottom:20px;}
.section-content.active{display:block;}

/* Assignment info */
.assignment-info {
  background:#f0f9ff;
  border:1px solid #bae6fd;
  border-radius:10px;
  padding:15px;
  margin-bottom:20px;
}
.assignment-info h3 {
  color:#0369a1;
  margin-bottom:10px;
  font-size:16px;
}
.assignment-list {
  display:grid;
  grid-template-columns:repeat(auto-fit, minmax(200px, 1fr));
  gap:10px;
}
.assignment-item {
  background:white;
  padding:10px;
  border-radius:8px;
  border-left:4px solid #009bab;
}
.no-assignment {
  background:#fef2f2;
  border:1px solid #fecaca;
  border-radius:10px;
  padding:20px;
  text-align:center;
  color:#dc2626;
  margin-bottom:20px;
}

/* Lightbox */
.lightbox {
  display: none;
  position: fixed;
  top: 0;
  left: 0;
  width: 100%;
  height: 100%;
  background: rgba(0,0,0,0.9);
  z-index: 10000;
  align-items: center;
  justify-content: center;
}
.lightbox-content {
  max-width: 90%;
  max-height: 90%;
  border-radius: 8px;
}
.lightbox-close {
  position: absolute;
  top: 20px;
  right: 30px;
  color: white;
  font-size: 40px;
  font-weight: bold;
  cursor: pointer;
}
.lightbox-nav {
  position: absolute;
  top: 50%;
  transform: translateY(-50%);
  background: rgba(255,255,255,0.2);
  color: white;
  border: none;
  padding: 10px 15px;
  cursor: pointer;
  font-size: 24px;
  border-radius: 50%;
}
.lightbox-prev { left: 20px; }
.lightbox-next { right: 20px; }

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

/* Modal Hướng dẫn */
.modal {
  display: none;
  position: fixed;
  z-index: 10001;
  left: 0;
  top: 0;
  width: 100%;
  height: 100%;
  overflow: auto;
  background-color: rgba(0,0,0,0.5);
}
.modal-content {
  background-color: #fefefe;
  margin: 5% auto;
  padding: 0;
  border: none;
  border-radius: 10px;
  width: 90%;
  max-width: 600px;
  max-height: 80vh;
  overflow-y: auto;
  box-shadow: 0 4px 20px rgba(0,0,0,0.3);
}
.modal-header {
  padding: 20px;
  background: linear-gradient(135deg, var(--accent), var(--accent-2));
  color: white;
  border-radius: 10px 10px 0 0;
  display: flex;
  justify-content: space-between;
  align-items: center;
}
.modal-header h2 {
  margin: 0;
  font-size: 18px;
}
.close {
  color: white;
  font-size: 28px;
  font-weight: bold;
  cursor: pointer;
  line-height: 1;
}
.close:hover {
  opacity: 0.7;
}
.modal-body {
  padding: 20px;
  line-height: 1.6;
}
.modal-body h3 {
  color: var(--accent);
  margin-top: 20px;
  margin-bottom: 10px;
}
.modal-body ul {
  margin-left: 20px;
  margin-bottom: 15px;
}
.modal-body li {
  margin-bottom: 8px;
}

/* Image Editor */
.image-editor {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0,0,0,0.9);
    z-index: 10002;
    display: none;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 20px;
}

.editor-toolbar {
    background: #333;
    padding: 12px;
    border-radius: 8px;
    margin-bottom: 15px;
    display: flex;
    gap: 12px;
    align-items: center;
    flex-wrap: wrap;
    max-width: 800px;
    width: 100%;
}

.editor-toolbar button {
    padding: 8px 14px;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    background: #555;
    color: white;
    font-size: 14px;
    transition: 0.2s;
}

.editor-toolbar button.active {
    background: #009bab;
}

.editor-toolbar input, .editor-toolbar select {
    padding: 6px;
    border: 1px solid #ddd;
    border-radius: 4px;
    font-size: 13px;
}

.editor-canvas-container {
    position: relative;
    max-width: 90%;
    max-height: 70vh;
    background: #fff;
    border-radius: 8px;
    overflow: hidden;
    box-shadow: 0 10px 30px rgba(0,0,0,0.3);
}

#editorCanvas {
    display: block;
    max-width: 100%;
    max-height: 70vh;
    cursor: crosshair;
}

.editor-actions {
    margin-top: 15px;
    display: flex;
    gap: 12px;
}

.editor-actions button {
    padding: 12px 24px;
    border: none;
    border-radius: 6px;
    cursor: pointer;
    font-weight: 600;
    font-size: 15px;
}

#saveEditedImage {
    background: #16a34a;
    color: white;
}

#cancelEdit {
    background: #ef4444;
    color: white;
}
</style>
</head>
<body>
<div class="wrap">
  <button class="logout-btn" type="button" id="logoutBtn">Đăng xuất</button>
  <button class="guide-btn" type="button" id="guideBtn">Hướng dẫn</button>

  <form id="survey" class="card" autocomplete="off" enctype="multipart/form-data">
    <div class="logo">
      <a href="survey.php"><img src="image/logo.jpg" alt="Logo" /></a>
    </div>
    
    <!-- Hiển thị thông tin phân công -->
    <?php if($id_role != 1 && $id_role != 3 && !$hasAssignment): ?>
    <div class="no-assignment">
      <h3>Chưa có phân công</h3>
      <p>Bạn chưa được phân công khu vực nào cho hôm nay. Vui lòng liên hệ quản trị viên.</p>
    </div>
    <?php endif; ?>

    <fieldset>
      <legend>Vị trí giám sát</legend>
      <div class="grid">
        <div>
          <label for="floorSelect">Chọn tầng</label>
          <select id="floorSelect" name="floor" required <?= ($id_role != 1 && $id_role != 3 && !$hasAssignment) ? 'disabled' : '' ?>></select>
        </div>
        <div>
          <label for="areaSelect">Chọn khu vực</label>
          <select id="areaSelect" name="area" disabled required <?= ($id_role != 1 && $id_role != 3 && !$hasAssignment) ? 'disabled' : '' ?>></select>
        </div>
        <div>
          <label>Xin chào</label>
          <div id="welcomeMsg"></div>
        </div>
        <div>
          <label>&nbsp;</label>
          <button id="manageBtn" type="button">Danh sách giám sát</button>
        </div>
      </div>
    </fieldset>
    
    <div id="sections"></div>
    
    <div class="controls">
      <button type="button" class="btn" id="btnSubmit" <?= ($id_role != 1 && $id_role != 3 && !$hasAssignment) ? 'disabled' : '' ?>>Gửi kết quả</button>
    </div>
    <div id="summary" class="summary"></div>
  </form>
</div>

<!-- Lightbox -->
<div id="lightbox" class="lightbox">
  <span class="lightbox-close" onclick="closeLightbox()">&times;</span>
  <button class="lightbox-nav lightbox-prev" onclick="changeImage(-1)">❮</button>
  <img class="lightbox-content" id="lightbox-img">
  <button class="lightbox-nav lightbox-next" onclick="changeImage(1)">❯</button>
  <button class="lightbox-edit" id="editBtn">Chỉnh sửa</button>
</div>

<!-- Image Editor -->
<div id="imageEditor" class="image-editor">
    <div class="editor-toolbar">
        <button id="toolFrame" class="active">Khung</button>
        <button id="toolText">Chữ</button>
        <input type="color" id="frameColor" value="#009bab" title="Màu viền">
        <input type="range" id="frameSize" min="1" max="20" value="3" title="Độ dày">
        <span style="color:white; margin-left:10px;">Độ dày: <span id="sizeValue">3</span>px</span>
        <button id="clearAll">Xóa hết</button>
        <button id="undoBtn">Hoàn tác</button>
        <div id="textOptions" style="display:none; margin-left:15px;">
            <input type="text" id="textInput" placeholder="Nhập chữ..." style="width:120px;">
            <input type="color" id="textColor" value="#000000">
            <select id="fontSize">
                <option value="16">16px</option>
                <option value="20" selected>20px</option>
                <option value="24">24px</option>
                <option value="32">32px</option>
            </select>
            <button id="addText">Thêm</button>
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

<!-- Modal Hướng dẫn -->
<div id="guideModal" class="modal">
  <div class="modal-content">
    <div class="modal-header">
      <h2>Hướng dẫn sử dụng</h2>
      <span class="close" onclick="closeGuideModal()">&times;</span>
    </div>
    <div class="modal-body">
      <h3>1. Vị trí giám sát</h3>
      <ul>
        <li>Chọn tầng → Chọn khu vực.</li>
      </ul>
      <h3>2. Khảo sát</h3>
      <ul>
        <li>Chọn ít nhất 1 tùy chọn.</li>
        <li>Nhấp camera để chọn ảnh (nhiều ảnh).</li>
        <li>Sau khi chọn ảnh, bạn sẽ được chuyển thẳng đến giao diện chỉnh sửa để thêm khung/chữ.</li>
        <li>Lưu ảnh → ảnh được cập nhật.</li>
      </ul>
      <h3>3. Gửi kết quả</h3>
      <ul>
        <li>Nhấp "Gửi kết quả" để lưu.</li>
      </ul>
    </div>
  </div>
</div>

<script>
const surveyData = <?= json_encode($surveyData) ?>;
const user = <?= json_encode($user) ?>;
const idRole = <?= $id_role ?>;

const floorSelect = document.getElementById('floorSelect');
const areaSelect = document.getElementById('areaSelect');
const sectionsDiv = document.getElementById('sections');
const welcomeMsg = document.getElementById('welcomeMsg');
const btnSubmit = document.getElementById('btnSubmit');

let currentLightboxIndex = 0;
let currentLightboxDataURLs = [];
let currentEditingFileInput = null;
let currentEditingImageIndex = null;

// Canvas editor
let canvas = document.getElementById('editorCanvas');
let ctx = canvas.getContext('2d');
let tempCanvas = null;
let tempCtx = null;
let isDrawing = false;
let startX, startY;
let frames = [];
let texts = [];
let history = [];
let historyStep = -1;
let currentTool = 'frame';
let originalImageDataURL = null;
let draggingTextIndex = -1;
let dragOffsetX = 0, dragOffsetY = 0;
let baseImageDrawn = false;

// === HỖ TRỢ TOUCH & MOUSE ===
function getEventPos(e) {
    const rect = canvas.getBoundingClientRect();
    const scaleX = canvas.width / rect.width;
    const scaleY = canvas.height / rect.height;

    let clientX, clientY;
    if (e.touches && e.touches[0]) {
        clientX = e.touches[0].clientX;
        clientY = e.touches[0].clientY;
    } else {
        clientX = e.clientX;
        clientY = e.clientY;
    }

    return {
        x: (clientX - rect.left) * scaleX,
        y: (clientY - rect.top) * scaleY
    };
}

// === KHỞI TẠO CANVAS ===
function initCanvas(img) {
    const max = Math.min(window.innerWidth * 0.9, 1000);
    let w = img.width, h = img.height;
    if (w > max || h > max) {
        const ratio = Math.min(max / w, max / h);
        w = Math.floor(w * ratio);
        h = Math.floor(h * ratio);
    }

    canvas.width = w;
    canvas.height = h;
    ctx.drawImage(img, 0, 0, w, h);
    baseImageDrawn = true;

    // Temp canvas
    if (!tempCanvas) {
        tempCanvas = document.createElement('canvas');
        tempCanvas.style.position = 'absolute';
        tempCanvas.style.top = '0';
        tempCanvas.style.left = '0';
        tempCanvas.style.pointerEvents = 'none';
        tempCanvas.style.touchAction = 'none';
        document.querySelector('.editor-canvas-container').appendChild(tempCanvas);
    }
    tempCanvas.width = w;
    tempCanvas.height = h;
    tempCtx = tempCanvas.getContext('2d');

    saveHistory();
}

// === MỞ EDITOR ===
function openEditor(dataURL, fileInput, index) {
    closeLightbox();
    currentEditingFileInput = fileInput;
    currentEditingImageIndex = index;
    frames = []; texts = []; history = []; historyStep = -1;
    originalImageDataURL = dataURL;
    draggingTextIndex = -1;
    baseImageDrawn = false;

    const img = new Image();
    img.onload = () => {
        initCanvas(img);
        document.getElementById('imageEditor').style.display = 'flex';
        document.body.style.overflow = 'hidden';
    };
    img.onerror = () => alert('Không thể tải ảnh.');
    img.src = dataURL;
}

// === LƯU LỊCH SỬ ===
function saveHistory() {
    const dataUrl = canvas.toDataURL();
    historyStep++;
    if (historyStep < history.length) history = history.slice(0, historyStep);
    history.push(dataUrl);
    if (history.length > 20) history.shift();
}

// === VẼ LẠI ẢNH GỐC + OVERLAY ===
function redrawBase() {
    if (!baseImageDrawn || !originalImageDataURL) return;
    const img = new Image();
    img.onload = () => {
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
        drawOverlays();
    };
    img.src = originalImageDataURL;
}

function drawOverlays() {
    frames.forEach(f => {
        ctx.strokeStyle = f.color;
        ctx.lineWidth = f.size;
        ctx.strokeRect(f.x, f.y, f.w, f.h);
    });
    texts.forEach(t => {
        ctx.font = `${t.size}px Arial`;
        ctx.fillStyle = t.color;
        ctx.fillText(t.text, t.x, t.y);
    });
}

// === VẼ TẠM (CHỈ KHUNG) ===
function drawTemp(x, y) {
    tempCtx.clearRect(0, 0, tempCanvas.width, tempCanvas.height);
    if (currentTool === 'frame' && isDrawing) {
        tempCtx.strokeStyle = document.getElementById('frameColor').value;
        tempCtx.lineWidth = document.getElementById('frameSize').value;
        const w = x - startX;
        const h = y - startY;
        tempCtx.strokeRect(startX, startY, w, h);
    }
}

// === XỬ LÝ SỰ KIỆN CHUỘT & CHẠM ===
let currentX = 0, currentY = 0;

function handleStart(e) {
    e.preventDefault();
    const pos = getEventPos(e);
    currentX = pos.x; currentY = pos.y;

    if (currentTool === 'frame') {
        startX = pos.x;
        startY = pos.y;
        isDrawing = true;
    } else if (currentTool === 'text') {
        const textIndex = getTextAtPoint(pos.x, pos.y);
        if (textIndex !== -1) {
            draggingTextIndex = textIndex;
            const t = texts[textIndex];
            dragOffsetX = pos.x - t.x;
            dragOffsetY = pos.y - t.y;
        } else {
            const input = document.getElementById('textInput');
            const text = input.value.trim();
            if (text) {
                texts.push({
                    x: pos.x,
                    y: pos.y,
                    text,
                    color: document.getElementById('textColor').value,
                    size: document.getElementById('fontSize').value
                });
                input.value = '';
                redrawBase();
                saveHistory();
            }
        }
    }
}

function handleMove(e) {
    e.preventDefault();
    const pos = getEventPos(e);
    currentX = pos.x; currentY = pos.y;

    if (currentTool === 'frame' && isDrawing) {
        drawTemp(pos.x, pos.y);
    } else if (currentTool === 'text' && draggingTextIndex !== -1) {
        texts[draggingTextIndex].x = pos.x - dragOffsetX;
        texts[draggingTextIndex].y = pos.y - dragOffsetY;
        redrawBase();
    }
}

function handleEnd(e) {
    if (currentTool === 'frame' && isDrawing) {
        const w = currentX - startX;
        const h = currentY - startY;
        if (Math.abs(w) > 10 && Math.abs(h) > 10) {
            frames.push({
                x: Math.min(startX, currentX),
                y: Math.min(startY, currentY),
                w: Math.abs(w),
                h: Math.abs(h),
                color: document.getElementById('frameColor').value,
                size: document.getElementById('frameSize').value
            });
            redrawBase();
            saveHistory();
        }
        tempCtx.clearRect(0, 0, tempCanvas.width, tempCanvas.height);
        isDrawing = false;
    } else if (currentTool === 'text' && draggingTextIndex !== -1) {
        redrawBase();
        saveHistory();
        draggingTextIndex = -1;
    }
}

// Gắn sự kiện cho cả mouse và touch
canvas.addEventListener('mousedown', handleStart);
canvas.addEventListener('mousemove', handleMove);
canvas.addEventListener('mouseup', handleEnd);
canvas.addEventListener('mouseout', handleEnd);

canvas.addEventListener('touchstart', handleStart, { passive: false });
canvas.addEventListener('touchmove', handleMove, { passive: false });
canvas.addEventListener('touchend', handleEnd);

// === KIỂM TRA CHỮ TẠI ĐIỂM ===
function getTextAtPoint(x, y) {
    for (let i = texts.length - 1; i >= 0; i--) {
        const t = texts[i];
        ctx.font = `${t.size}px Arial`;
        const metrics = ctx.measureText(t.text);
        const textWidth = metrics.width;
        const textHeight = t.size;

        if (x >= t.x && x <= t.x + textWidth && y >= t.y - textHeight && y <= t.y) {
            return i;
        }
    }
    return -1;
}

// === CÔNG CỤ ===
document.getElementById('toolFrame').onclick = () => { currentTool = 'frame'; updateTool(); };
document.getElementById('toolText').onclick = () => { currentTool = 'text'; updateTool(); };
document.getElementById('frameSize').oninput = e => document.getElementById('sizeValue').textContent = e.target.value;

function updateTool() {
    document.querySelectorAll('#toolFrame, #toolText').forEach(b => b.classList.remove('active'));
    document.getElementById('tool' + (currentTool === 'frame' ? 'Frame' : 'Text')).classList.add('active');
    document.getElementById('textOptions').style.display = currentTool === 'text' ? 'flex' : 'none';
    canvas.style.cursor = currentTool === 'frame' ? 'crosshair' : (currentTool === 'text' ? 'text' : 'default');
}

// === THÊM CHỮ ===
document.getElementById('addText').onclick = () => {
    const text = document.getElementById('textInput').value.trim();
    if (!text) return;
    texts.push({
        x: 50,
        y: 100 + texts.length * 40,
        text,
        color: document.getElementById('textColor').value,
        size: document.getElementById('fontSize').value
    });
    document.getElementById('textInput').value = '';
    redrawBase();
    saveHistory();
};

// === XÓA HẾT ===
document.getElementById('clearAll').onclick = () => {
    if (confirm('Xóa tất cả khung và chữ?')) {
        frames = []; texts = [];
        redrawBase();
        saveHistory();
    }
};

// === HOÀN TÁC ===
document.getElementById('undoBtn').onclick = () => {
    if (historyStep > 0) {
        historyStep--;
        const img = new Image();
        img.onload = () => {
            ctx.clearRect(0, 0, canvas.width, canvas.height);
            ctx.drawImage(img, 0, 0);
            baseImageDrawn = true;
        };
        img.src = history[historyStep];
    }
};

// === LƯU ẢNH ===
document.getElementById('saveEditedImage').onclick = () => {
    redrawBase();
    canvas.toBlob(async blob => {
        if (!blob) return alert('Lỗi tạo ảnh');
        const file = new File([blob], `edited_${Date.now()}.jpg`, { type: 'image/jpg' });

        const dt = new DataTransfer();
        const files = Array.from(currentEditingFileInput.files);
        files[currentEditingImageIndex] = file;
        files.forEach(f => dt.items.add(f));
        currentEditingFileInput.files = dt.files;

        const container = currentEditingFileInput.closest('.upload-block').querySelector('.stacked-images-container');
        await updateImagePreview(currentEditingFileInput, container);

        closeEditor();
        alert('Đã lưu ảnh chỉnh sửa!');
    }, 'image/jpg', 0.95);
};

function closeEditor() {
    document.getElementById('imageEditor').style.display = 'none';
    document.body.style.overflow = 'auto';
    originalImageDataURL = null;
    canvas.width = 1; canvas.height = 1;
    if (tempCanvas) {
        tempCanvas.remove();
        tempCanvas = null;
    }
    draggingTextIndex = -1;
    baseImageDrawn = false;
}

welcomeMsg.textContent = ` ${user.full_name || user.username || "Người dùng"}`;

floorSelect.innerHTML = '<option value="">Chọn tầng</option>';
(surveyData.floors || []).forEach(f => {
    const opt = document.createElement('option');
    opt.value = f.id_floor; opt.textContent = f.name_floor;
    floorSelect.appendChild(opt);
});

floorSelect.addEventListener('change', () => {
    const floorId = floorSelect.value;
    areaSelect.innerHTML = '<option value="">-- Chọn khu vực --</option>';
    const areas = surveyData.areas[floorId] || [];
    areas.forEach(a => {
        const opt = document.createElement('option');
        opt.value = a.id_area; opt.textContent = a.name_area;
        areaSelect.appendChild(opt);
    });
    areaSelect.disabled = areas.length === 0;
    if (areas.length > 0) {
        areaSelect.value = areas[0].id_area;
        createSections();
    } else {
        sectionsDiv.innerHTML = '';
    }
});

areaSelect.addEventListener('change', createSections);

function slugify(text) {
    return text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/\s+/g, '_').replace(/[^\w\-]/g, '').toLowerCase();
}

function fileToDataURL(file) {
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => resolve(reader.result);
        reader.onerror = reject;
        reader.readAsDataURL(file);
    });
}

async function updateImagePreview(fileInput, container) {
    const files = Array.from(fileInput.files);
    const stacked = container.querySelector('.stacked-images');
    stacked.innerHTML = '';

    if (files.length === 0) return;

    const display = files.slice(0, 4);
    const more = files.length - 4;

    for (let i = 0; i < display.length; i++) {
        const file = display[i];
        if (!file.type.startsWith('image/')) continue;

        try {
            const dataURL = await fileToDataURL(file);
            const div = document.createElement('div');
            div.style.position = 'relative';

            const img = document.createElement('img');
            img.className = 'stacked-image';
            img.src = dataURL;
            img.style.zIndex = 4 - i;
            img.style.top = i * 10 + 'px';
            img.style.left = i * 10 + 'px';

            const allDataURLs = await Promise.all(files.map(fileToDataURL));
            img.onclick = () => openLightbox(allDataURLs, i, fileInput);

            const remove = document.createElement('button');
            remove.className = 'remove-image-btn';
            remove.innerHTML = '×';
            remove.onclick = ev => {
                ev.stopPropagation();
                const dt = new DataTransfer();
                files.forEach((f, j) => { if (j !== i) dt.items.add(f); });
                fileInput.files = dt.files;
                updateImagePreview(fileInput, container);
            };

            div.appendChild(img);
            div.appendChild(remove);
            stacked.appendChild(div);
        } catch (err) {
            console.error('Lỗi đọc file:', err);
        }
    }

    if (more > 0) {
        const count = document.createElement('div');
        count.className = 'image-count';
        count.textContent = '+' + more;
        stacked.appendChild(count);
    }
}

function createSections() {
    sectionsDiv.innerHTML = '';
    if (!surveyData.sections?.length) {
        sectionsDiv.innerHTML = '<p>Không có mục khảo sát.</p>';
        return;
    }

    const tabs = document.createElement('div'); tabs.className = 'tabs';
    const contentDiv = document.createElement('div');
    sectionsDiv.appendChild(tabs); sectionsDiv.appendChild(contentDiv);

    surveyData.sections.forEach((sec, idx) => {
        const slug = slugify(sec.name_section);
        const tab = document.createElement('div'); tab.className = 'tab'; tab.textContent = sec.name_section;
        const content = document.createElement('div'); content.className = 'section-content';

        const fieldset = document.createElement('fieldset');
        const legend = document.createElement('legend'); legend.textContent = sec.name_section;

        const uploadBlock = document.createElement('div'); uploadBlock.className = 'upload-block';
        const label = document.createElement('label'); label.className = 'upload-btn'; label.innerHTML = '<i class="fa fa-camera-retro"></i>';
        const input = document.createElement('input'); input.type = 'file'; input.multiple = true; input.accept = 'image/*'; input.name = `images[${slug}][]`;
        label.appendChild(input);

        const preview = document.createElement('div'); preview.className = 'stacked-images-container';
        const stacked = document.createElement('div'); stacked.className = 'stacked-images';
        preview.appendChild(stacked);
        uploadBlock.appendChild(label); uploadBlock.appendChild(preview);
        legend.appendChild(uploadBlock);

        const optionsDiv = document.createElement('div'); optionsDiv.className = 'options';
        (surveyData.section_options[sec.id_section] || []).forEach(opt => {
            const lbl = document.createElement('label'); lbl.className = 'option';
            const cb = document.createElement('input'); cb.type = 'checkbox'; cb.name = `section[${slug}][]`; cb.value = opt.option_text;
            lbl.appendChild(cb); lbl.appendChild(document.createTextNode(' ' + opt.option_text));
            optionsDiv.appendChild(lbl);

            cb.addEventListener('change', () => {
                const no = Array.from(optionsDiv.querySelectorAll('input')).some(x => x.checked && x.value.toLowerCase() === 'không');
                uploadBlock.style.display = no ? 'none' : 'flex';
                if (no) { input.value = ''; stacked.innerHTML = ''; }
            });
        });

        input.addEventListener('change', async () => {
            const files = Array.from(input.files);
            if (files.length === 0) return;

            for (let i = 0; i < files.length; i++) {
                const file = files[i];
                if (!file.type.startsWith('image/')) continue;
                const dataURL = await fileToDataURL(file);
                openEditor(dataURL, input, i);
            }
            setTimeout(() => updateImagePreview(input, preview), 500);
        });

        fieldset.appendChild(legend); fieldset.appendChild(optionsDiv);
        content.appendChild(fieldset); contentDiv.appendChild(content);

        tab.onclick = () => {
            document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
            document.querySelectorAll('.section-content').forEach(c => c.classList.remove('active'));
            tab.classList.add('active'); content.classList.add('active');
        };

        tabs.appendChild(tab);
        if (idx === 0) setTimeout(() => tab.click(), 0);
    });
}

// Lightbox
function openLightbox(dataURLs, index, fileInput) {
    currentLightboxDataURLs = dataURLs;
    currentLightboxIndex = index;
    currentEditingFileInput = fileInput;
    document.getElementById('lightbox-img').src = dataURLs[index];
    document.getElementById('lightbox').style.display = 'flex';
    document.getElementById('editBtn').onclick = () => openEditor(dataURLs[index], fileInput, index);
}

function closeLightbox() {
    document.getElementById('lightbox').style.display = 'none';
    currentLightboxDataURLs = [];
}

function changeImage(dir) {
    currentLightboxIndex = (currentLightboxIndex + dir + currentLightboxDataURLs.length) % currentLightboxDataURLs.length;
    document.getElementById('lightbox-img').src = currentLightboxDataURLs[currentLightboxIndex];
}

// Nút
document.getElementById('cancelEdit').onclick = closeEditor;
document.getElementById('guideBtn').onclick = () => document.getElementById('guideModal').style.display = 'block';
document.querySelector('.close').onclick = () => document.getElementById('guideModal').style.display = 'none';
document.getElementById('logoutBtn').onclick = () => location.href = 'index.html';
document.getElementById('manageBtn').onclick = () => location.href = 'manage.php';

document.getElementById('btnSubmit').onclick = async () => {
    if (!floorSelect.value || !areaSelect.value) return alert('Chọn tầng và khu vực.');
    const checked = Array.from(document.querySelectorAll('.section-content')).every(sec =>
        sec.querySelectorAll('input[type=checkbox]').length === 0 ||
        Array.from(sec.querySelectorAll('input[type=checkbox]')).some(cb => cb.checked)
    );
    if (!checked) return alert('Chọn ít nhất 1 tùy chọn mỗi mục.');

    const formData = new FormData(document.getElementById('survey'));
    formData.set('user_id', user.id_user);
    formData.set('id_floor', floorSelect.value);
    formData.set('id_area', areaSelect.value);

    const btn = document.getElementById('btnSubmit');
    btn.disabled = true; btn.textContent = 'Đang gửi...';
    try {
        const res = await fetch('api_save_survey.php', { method: 'POST', body: formData });
        const data = await res.json();
        alert(data.success ? 'Lưu thành công!' : 'Lỗi: ' + (data.message || ''));
        if (data.success) {
            document.getElementById('survey').reset();
            sectionsDiv.innerHTML = '';
            floorSelect.selectedIndex = 0;
            areaSelect.disabled = true;
        }
    } catch (e) { alert('Lỗi kết nối'); }
    btn.disabled = false; btn.textContent = 'Gửi kết quả';
};

window.onclick = e => { if (e.target.classList.contains('modal')) e.target.style.display = 'none'; };
document.addEventListener('keydown', e => { if (e.key === 'Escape') { closeLightbox(); closeEditor(); } });

if (surveyData.floors?.length) {
    floorSelect.selectedIndex = 0;
    floorSelect.dispatchEvent(new Event('change'));
}
</script>
</body>
</html>