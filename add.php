<?php
// ===== KHỞI TẠO VÀ VALIDATE PARAMS =====
$khoi = isset($_GET['khoi']) ? intval($_GET['khoi']) : 1;

if ($khoi < 1 || $khoi > 5) {
    die("Tham số không hợp lệ!");
}

$file = __DIR__ . "/khoi_$khoi/structure.json";
if (!file_exists($file)) {
    die("Không tìm thấy file cho khối $khoi");
}

// ===== LOAD DỮ LIỆU =====
$data = json_decode(file_get_contents($file), true);
$lectures = &$data["structure"];
$defaultMonth = $data["default_month"] ?? 9;
$data["khoi"] = $khoi;

// ===== LẤY GIÁ TRỊ TỪ BỘ LỌC =====
$filterMonth = isset($_GET['filter_month']) && $_GET['filter_month'] > 0 
    ? intval($_GET['filter_month']) 
    : 0;

$filterWeek = isset($_GET['filter_week']) && $_GET['filter_week'] > 0 
    ? intval($_GET['filter_week']) 
    : 0;

// Sử dụng giá trị từ bộ lọc nếu có, nếu không dùng mặc định
$initialMonth = $filterMonth > 0 ? $filterMonth : $defaultMonth;
$initialWeek = $filterWeek > 0 ? $filterWeek : 1;

// ===== HELPER FUNCTIONS =====
function getNextIndex($lectures) {
    if (empty($lectures)) return 1;
    
    $maxIndex = 0;
    foreach ($lectures as $lec) {
        if (isset($lec['index']) && $lec['index'] > $maxIndex) {
            $maxIndex = $lec['index'];
        }
    }
    return $maxIndex + 1;
}

function getNextId($lectures) {
    if (empty($lectures)) return "L1";
    
    $maxNum = 0;
    foreach ($lectures as $lec) {
        if (preg_match('/^L(\d+)$/i', $lec['id'], $matches)) {
            $num = intval($matches[1]);
            if ($num > $maxNum) {
                $maxNum = $num;
            }
        }
    }
    return "L" . ($maxNum + 1);
}

function validateLectureData($data, $lectures) {
    $errors = [];
    
    if (empty(trim($data['title']))) {
        $errors[] = "Tiêu đề không được để trống!";
    }
    
    if (empty(trim($data['id']))) {
        $errors[] = "ID không được để trống!";
    } elseif (!preg_match('/^[a-zA-Z0-9_-]+$/', $data['id'])) {
        $errors[] = "ID chỉ được chứa chữ cái, số, dấu _ và -";
    } else {
        foreach($lectures as $lec) {
            if ($lec["id"] === $data['id']) {
                $errors[] = "ID '{$data['id']}' đã tồn tại! Vui lòng chọn ID khác.";
                break;
            }
        }
    }
    
    if ($data['month'] < 1 || $data['month'] > 12) {
        $errors[] = "Tháng không hợp lệ!";
    }
    
    if ($data['week'] < 1 || $data['week'] > 52) {
        $errors[] = "Tuần phải từ 1 đến 52!";
    }
    
    if ($data['index'] < 1) {
        $errors[] = "Index phải lớn hơn 0!";
    }
    
    return $errors;
}

function getMonthName($month) {
    $months = [
        1 => 'Tháng 1', 2 => 'Tháng 2', 3 => 'Tháng 3', 4 => 'Tháng 4',
        5 => 'Tháng 5', 6 => 'Tháng 6', 7 => 'Tháng 7', 8 => 'Tháng 8',
        9 => 'Tháng 9', 10 => 'Tháng 10', 11 => 'Tháng 11', 12 => 'Tháng 12'
    ];
    return $months[$month] ?? "Tháng $month";
}

function generateIdFromTitle($title) {
    $id = strtolower($title);
    $replacements = [
        '/[àáạảãâầấậẩẫăằắặẳẵ]/u' => 'a',
        '/[èéẹẻẽêềếệểễ]/u' => 'e',
        '/[ìíịỉĩ]/u' => 'i',
        '/[òóọỏõôồốộổỗơờớợởỡ]/u' => 'o',
        '/[ùúụủũưừứựửữ]/u' => 'u',
        '/[ỳýỵỷỹ]/u' => 'y',
        '/đ/u' => 'd',
        '/[^a-z0-9\s]/u' => '',
        '/\s+/' => '-',
    ];
    
    foreach ($replacements as $pattern => $replacement) {
        $id = preg_replace($pattern, $replacement, $id);
    }
    
    return substr(trim($id, '-'), 0, 50);
}

function generateFriendlyIdFromTitle($title) {
    $id = preg_replace('/[^a-zA-ZÀ-ỹ0-9\s]/u', '', $title);
    return trim(preg_replace('/\s+/', ' ', $id));
}

function generateFileNameFromText($text) {
    $name = strtolower($text);
    $replacements = [
        '/[àáạảãâầấậẩẫăằắặẳẵ]/u' => 'a',
        '/[èéẹẻẽêềếệểễ]/u' => 'e',
        '/[ìíịỉĩ]/u' => 'i',
        '/[òóọỏõôồốộổỗơờớợởỡ]/u' => 'o',
        '/[ùúụủũưừứựửữ]/u' => 'u',
        '/[ỳýỵỷỹ]/u' => 'y',
        '/đ/u' => 'd',
        '/[^a-z0-9\s\-_]/u' => '',
        '/\s+/' => ' ',
    ];
    
    foreach ($replacements as $pattern => $replacement) {
        $name = preg_replace($pattern, $replacement, $name);
    }
    
    return trim($name);
}

function buildRedirectUrl($khoi, $msg = '') {
    $baseUrl = "manager.php?khoi=$khoi";
    
    if ($msg) {
        $baseUrl .= "&msg=" . urlencode($msg);
    }
    
    if (isset($_SERVER['HTTP_REFERER'])) {
        $refererUrl = $_SERVER['HTTP_REFERER'];
        $parsedUrl = parse_url($refererUrl);
        
        if (isset($parsedUrl['query'])) {
            parse_str($parsedUrl['query'], $queryParams);
            
            $filterParams = ['sort', 'filter_month', 'filter_week', 'search'];
            foreach ($filterParams as $param) {
                if (isset($queryParams[$param]) && $queryParams[$param] !== '' && $queryParams[$param] !== '0') {
                    $baseUrl .= "&" . $param . "=" . urlencode($queryParams[$param]);
                }
            }
        }
    }
    
    return $baseUrl;
}

// ===== ✅ HÀM MỚI: TỰ ĐỘNG CẬP NHẬT DATEVERSION =====
function autoUpdateDateVersion(&$lecture) {
    if (!isset($lecture['content'])) {
        $lecture['content'] = [];
    }
    date_default_timezone_set('Asia/Ho_Chi_Minh');
    $lecture['content']['dateVersion'] = date('Y-m-d H:i:s');
}

// ===== Tự động tạo giá trị mặc định =====
$nextIndex = getNextIndex($lectures);
$nextId = getNextId($lectures);

// ===== XỬ LÝ THÊM MỚI =====
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $inputData = [
        'title' => trim($_POST["title"]),
        'description' => trim($_POST["description"]),
        'week' => (int)$_POST["week"],
        'month' => (int)$_POST["month"],
        'id' => trim($_POST["id"]),
        'index' => (int)$_POST["index"],
        'file_mode' => $_POST["file_mode"] ?? 'auto',
        'custom_files' => [
            'zip' => trim($_POST["custom_zip"] ?? ''),
            'hd_zip' => trim($_POST["custom_hd_zip"] ?? ''),
            'png' => trim($_POST["custom_png"] ?? '')
        ]
    ];
    
    $errors = validateLectureData($inputData, $lectures);
    
    if (empty($errors)) {
        // Đẩy các index >= index mới xuống dưới trước
        $targetIndex = $inputData['index'];
        foreach ($lectures as &$lecture) {
            if ($lecture['index'] >= $targetIndex) {
                $lecture['index']++;
            }
        }
        unset($lecture); // Unset reference
        
        $newLecture = [
            "id" => $inputData['id'],
            "index" => $inputData['index'],
            "title" => $inputData['title'],
            "content" => [
                "files" => []
            ],
            "original_month" => $inputData['month'],
            "visible_in_months" => [$inputData['month']],
            "week" => $inputData['week'],
            "lectureVersion" => "1.0",
            "description" => $inputData['description']
        ];
        
        $fileMode = $inputData['file_mode'];
        
        if ($fileMode === 'custom') {
            $baseName = generateFileNameFromText($inputData['title']);
            $newLecture["content"]["files"] = [
                !empty($inputData['custom_files']['zip']) ? $inputData['custom_files']['zip'] : $baseName . '.zip',
                !empty($inputData['custom_files']['hd_zip']) ? $inputData['custom_files']['hd_zip'] : $baseName . '_hd.zip',
                !empty($inputData['custom_files']['png']) ? $inputData['custom_files']['png'] : $baseName . '.png'
            ];
        } else {
            $baseName = !empty($_POST['file_base_name']) 
                ? trim($_POST['file_base_name']) 
                : generateFileNameFromText($inputData['title']);
            
            $newLecture["content"]["files"] = [
                $baseName . '.zip',
                $baseName . '_hd.zip',
                $baseName . '.png'
            ];
        }
        
        // ✅ TỰ ĐỘNG CẬP NHẬT DATEVERSION KHI THÊM MỚI
        autoUpdateDateVersion($newLecture);
        
        $lectures[] = $newLecture;
        
        usort($lectures, function($a, $b) {
            return $a['index'] <=> $b['index'];
        });
        
        if (file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE))) {
            header("Location: " . buildRedirectUrl($khoi, 'added')); 
            exit;
        } else {
            $errors[] = "Không thể lưu file! Kiểm tra quyền ghi.";
        }
    }
}

// ===== CHUẨN BỊ DỮ LIỆU HIỂN THỊ =====
$totalLectures = count($lectures);
$monthCounts = [];
foreach ($lectures as $lecture) {
    $lectureMonth = $lecture['original_month'] ?? $defaultMonth;
    $monthCounts[$lectureMonth] = ($monthCounts[$lectureMonth] ?? 0) + 1;
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Thêm bài giảng mới - Khối <?=$khoi?></title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            color: #333;
            padding: 20px;
        }
        .container { max-width: 1000px; margin: 0 auto; }
        .header { text-align: center; margin-bottom: 30px; color: white; }
        .header h1 { font-size: 2.2rem; margin-bottom: 15px; text-shadow: 2px 2px 4px rgba(0,0,0,0.3); }
        .back-btn {
            background: rgba(255,255,255,0.2);
            color: white;
            border: 2px solid rgba(255,255,255,0.3);
            padding: 12px 24px;
            border-radius: 25px;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 20px;
        }
        .back-btn:hover { background: rgba(255,255,255,0.3); transform: translateY(-2px); }
        
        /* ✅ Auto dateVersion Indicator */
        .auto-dateversion-badge {
            background: linear-gradient(135deg, #00b894, #00cec9);
            color: white;
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 0.85rem;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-top: 10px;
            animation: pulse 2s infinite;
        }
        @keyframes pulse {
            0%, 100% { box-shadow: 0 0 0 0 rgba(0, 184, 148, 0.7); }
            50% { box-shadow: 0 0 0 10px rgba(0, 184, 148, 0); }
        }
        
        .form-container {
            background: white;
            border-radius: 20px;
            padding: 40px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
        }
        .info-section { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 30px; }
        .info-card { padding: 20px; border-radius: 15px; border: 2px solid; }
        .auto-info { background: linear-gradient(135deg, #e8f5e8, #f0f8f0); border-color: #00b894; }
        .auto-info h3 { color: #00b894; margin-bottom: 15px; display: flex; align-items: center; gap: 10px; }
        .stats-info { background: linear-gradient(135deg, #e8f4fd, #f0f8ff); border-color: #6c5ce7; }
        .stats-info h3 { color: #6c5ce7; margin-bottom: 15px; display: flex; align-items: center; gap: 10px; }
        .info-item { display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; color: #636e72; }
        .auto-value {
            background: rgba(0,184,148,0.1);
            color: #00b894;
            padding: 4px 12px;
            border-radius: 15px;
            font-weight: 600;
            font-size: 0.9rem;
        }
        .stats-value {
            background: rgba(108,92,231,0.1);
            color: #6c5ce7;
            padding: 4px 12px;
            border-radius: 15px;
            font-weight: 600;
            font-size: 0.9rem;
        }
        .filter-badge {
            background: linear-gradient(135deg, #fdcb6e, #fd79a8);
            color: white;
            padding: 8px 15px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-top: 10px;
        }
        .alert {
            padding: 15px 20px;
            border-radius: 12px;
            margin-bottom: 25px;
            display: flex;
            align-items: flex-start;
            gap: 10px;
        }
        .alert.error { background: linear-gradient(135deg, #d63031, #e84393); color: white; }
        .alert.success { background: linear-gradient(135deg, #00b894, #00cec9); color: white; }
        .alert.info { background: linear-gradient(135deg, #74b9ff, #0984e3); color: white; }
        .alert ul { margin: 0; padding-left: 20px; }
        .feature-highlight {
            background: linear-gradient(135deg, #74b9ff, #0984e3);
            color: white;
            padding: 15px 20px;
            border-radius: 12px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 15px;
        }
        .feature-highlight h5 { margin-bottom: 5px; font-size: 1.1rem; }
        .feature-highlight p { margin: 0; opacity: 0.9; }
        .form-title {
            font-size: 1.8rem;
            color: #2d3436;
            margin-bottom: 30px;
            display: flex;
            align-items: center;
            gap: 15px;
            border-bottom: 3px solid #00b894;
            padding-bottom: 15px;
        }
        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 25px; margin-bottom: 25px; }
        .form-group { margin-bottom: 25px; }
        .form-group.full-width { grid-column: 1 / -1; }
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #2d3436;
            font-size: 1.1rem;
        }
        .form-group label i { margin-right: 8px; color: #00b894; }
        .form-group .required { color: #d63031; }
        .form-control {
            width: 100%;
            padding: 15px 20px;
            border: 2px solid #e9ecef;
            border-radius: 12px;
            font-size: 1rem;
            font-family: inherit;
            transition: all 0.3s ease;
            background: #f8f9fa;
        }
        .form-control:focus {
            outline: none;
            border-color: #00b894;
            background: white;
            box-shadow: 0 0 0 3px rgba(0, 184, 148, 0.1);
        }
        textarea.form-control { resize: vertical; min-height: 120px; }
        .input-group { position: relative; }
        .suggestion-btn {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            background: #00b894;
            color: white;
            border: none;
            padding: 8px 12px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 0.8rem;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        .suggestion-btn:hover {
            background: #00a085;
            transform: translateY(-50%) scale(1.05);
        }
        .form-help { 
            font-size: 0.9rem; 
            color: #636e72; 
            margin-top: 5px; 
            line-height: 1.6;
        }
        .suggestion-box {
            background: linear-gradient(135deg, #f8f9fa, #e9ecef);
            border: 2px solid #00b894;
            border-radius: 12px;
            padding: 15px;
            margin-top: 8px;
        }
        .suggestion-item {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 8px;
        }
        .suggestion-item:last-child { margin-bottom: 0; }
        .suggestion-label {
            font-weight: 600;
            color: #2d3436;
            min-width: 120px;
        }
        .suggestion-value {
            background: white;
            padding: 8px 15px;
            border-radius: 8px;
            font-family: 'Courier New', monospace;
            font-size: 0.9rem;
            flex: 1;
            border: 1px solid #dee2e6;
        }
        .suggestion-value.friendly {
            color: #00b894;
            border-color: #00b894;
        }
        .suggestion-value.technical {
            color: #6c5ce7;
            border-color: #6c5ce7;
        }
        .file-section {
            background: linear-gradient(135deg, #f8f9fa, #ffffff);
            border: 2px solid #00b894;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 25px;
        }
        .file-section h4 {
            color: #00b894;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 1.3rem;
        }
        .file-mode-toggle {
            display: flex;
            background: #f1f3f4;
            border-radius: 12px;
            padding: 4px;
            margin-bottom: 20px;
        }
        .toggle-btn {
            flex: 1;
            padding: 12px 20px;
            border: none;
            border-radius: 8px;
            background: transparent;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        .toggle-btn.active {
            background: #00b894;
            color: white;
            box-shadow: 0 2px 8px rgba(0,184,148,0.3);
        }
        .file-config { display: none; }
        .file-config.active { display: block; }
        .preview-files {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
        }
        .preview-file {
            background: rgba(0, 184, 148, 0.1);
            color: #00b894;
            padding: 15px;
            border-radius: 12px;
            font-size: 0.9rem;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 10px;
            border: 2px solid rgba(0, 184, 148, 0.2);
            word-break: break-all;
        }
        .btn-group {
            display: flex;
            gap: 8px;
            align-items: stretch;
        }
        .btn-fill {
            background: #6c5ce7;
            color: white;
            border: none;
            padding: 8px 12px;
            border-radius: 8px;
            font-size: 0.8rem;
            white-space: nowrap;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .btn-fill.friendly { background: #00b894; }
        .btn-fill:hover { opacity: 0.9; transform: scale(1.05); }
        .form-actions {
            display: flex;
            gap: 15px;
            justify-content: flex-end;
            margin-top: 30px;
            padding-top: 25px;
            border-top: 2px solid #f8f9fa;
        }
        .btn {
            padding: 15px 30px;
            border: none;
            border-radius: 12px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .btn-primary {
            background: linear-gradient(135deg, #00b894, #00cec9);
            color: white;
            box-shadow: 0 5px 15px rgba(0, 184, 148, 0.3);
        }
        .btn-secondary {
            background: #636e72;
            color: white;
            box-shadow: 0 5px 15px rgba(99, 110, 114, 0.3);
        }
        .btn:hover { transform: translateY(-2px); }
        @media (max-width: 768px) {
            .container { padding: 15px; }
            .info-section { grid-template-columns: 1fr; }
            .form-grid { grid-template-columns: 1fr; }
            .form-container { padding: 25px; }
            .form-actions { flex-direction: column; }
            .btn { justify-content: center; }
            .preview-files { grid-template-columns: 1fr; }
            .suggestion-item { flex-direction: column; align-items: flex-start; }
            .suggestion-label { min-width: auto; }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <?php $backUrl = buildRedirectUrl($khoi); ?>
            <a href="<?=htmlspecialchars($backUrl)?>" class="back-btn">
                <i class="fas fa-arrow-left"></i> Quay lại danh sách
            </a>
            <h1>
                <i class="fas fa-plus-circle"></i> 
                Thêm bài giảng mới
            </h1>
            <div class="auto-dateversion-badge">
                <i class="fas fa-calendar-check"></i>
                <span>✨ Tự động tạo dateVersion khi thêm mới</span>
            </div>
        </div>

        <div class="form-container">
            <?php if ($filterMonth > 0 || $filterWeek > 0): ?>
                <div class="alert info">
                    <i class="fas fa-filter"></i>
                    <div>
                        <strong>Đang sử dụng bộ lọc:</strong> Bài giảng mới sẽ được thêm vào 
                        <?php if ($filterMonth > 0): ?>
                            <strong><?=getMonthName($filterMonth)?></strong>
                        <?php endif; ?>
                        <?php if ($filterWeek > 0): ?>
                            <?php if ($filterMonth > 0): ?>, <?php endif; ?>
                            <strong>Tuần <?=$filterWeek?></strong>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="info-section">
                <div class="info-card auto-info">
                    <h3><i class="fas fa-magic"></i> Giá trị tự động</h3>
                    <div class="info-item">
                        <span>Index tiếp theo:</span>
                        <span class="auto-value"><?=$nextIndex?></span>
                    </div>
                    <div class="info-item">
                        <span>ID đề xuất:</span>
                        <span class="auto-value"><?=$nextId?></span>
                    </div>
                    <div class="info-item">
                        <span>Tháng mặc định:</span>
                        <span class="auto-value"><?=getMonthName($initialMonth)?></span>
                    </div>
                    <?php if ($filterMonth > 0 || $filterWeek > 0): ?>
                        <div class="filter-badge">
                            <i class="fas fa-info-circle"></i>
                            Từ bộ lọc
                        </div>
                    <?php endif; ?>
                </div>

                <div class="info-card stats-info">
                    <h3><i class="fas fa-chart-bar"></i> Thống kê khối <?=$khoi?></h3>
                    <div class="info-item">
                        <span>Tổng số bài giảng:</span>
                        <span class="stats-value"><?=$totalLectures?> bài</span>
                    </div>
                    <div class="info-item">
                        <span>Sau khi thêm:</span>
                        <span class="stats-value"><?=$totalLectures + 1?> bài</span>
                    </div>
                    <?php if (!empty($monthCounts)): ?>
                        <div class="info-item">
                            <span>Phân bố theo tháng:</span>
                            <span class="stats-value"><?=count($monthCounts)?> tháng</span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (isset($errors) && !empty($errors)): ?>
                <div class="alert error">
                    <i class="fas fa-exclamation-circle"></i>
                    <div>
                        <strong>Có lỗi xảy ra:</strong>
                        <ul>
                            <?php foreach($errors as $error): ?>
                                <li><?= htmlspecialchars($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            <?php endif; ?>

            <div class="feature-highlight">
                <i class="fas fa-lightbulb"></i>
                <div>
                    <h5>Tự động thông minh + Auto dateVersion</h5>
                    <p>Hệ thống tự động lấy tháng và tuần từ bộ lọc hiện tại. Bạn có thể chọn bất kỳ index nào - các bài giảng có index lớn hơn hoặc bằng sẽ tự động được đẩy xuống. <strong>✨ dateVersion sẽ tự động được tạo!</strong></p>
                </div>
            </div>

            <h2 class="form-title">
                <i class="fas fa-file-alt"></i>
                Thông tin bài giảng mới
            </h2>

            <form method="post">
                <input type="hidden" name="file_mode" id="file_mode" value="auto">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="index">
                            <i class="fas fa-sort-numeric-up"></i>
                            Index (Vị trí) <span class="required">*</span>
                        </label>
                        <input type="number" 
                               id="index" 
                               name="index" 
                               class="form-control"
                               value="<?=$nextIndex?>" 
                               min="1" 
                               required>
                        <div class="form-help">Tự động: <?=$nextIndex?> (index lớn nhất + 1)</div>
                    </div>

                    <div class="form-group">
                        <label for="id">
                            <i class="fas fa-tag"></i>
                            ID bài giảng <span class="required">*</span>
                        </label>
                        <div class="input-group">
                            <input type="text" 
                                   id="id" 
                                   name="id" 
                                   class="form-control"
                                   value="<?=$nextId?>" 
                                   required
                                   pattern="[a-zA-Z0-9_-]+">
                            <button type="button" class="suggestion-btn" onclick="useSuggestedId()">
                                Dùng gợi ý
                            </button>
                        </div>
                        <div class="form-help">Gợi ý: <code id="suggested-id"><?=$nextId?></code></div>
                    </div>
                </div>

                <div class="form-group full-width">
                    <label for="title">
                        <i class="fas fa-heading"></i>
                        Tiêu đề bài giảng <span class="required">*</span>
                    </label>
                    <input type="text" 
                           id="title" 
                           name="title" 
                           class="form-control" 
                           placeholder="Nhập tiêu đề bài giảng..."
                           required
                           autofocus>
                    <div class="form-help">Nhập tên bài giảng rõ ràng và dễ hiểu</div>
                </div>

                <div class="form-group full-width">
                    <label for="description">
                        <i class="fas fa-align-left"></i>
                        Mô tả bài giảng
                    </label>
                    <textarea id="description" 
                              name="description" 
                              class="form-control"
                              placeholder="Nhập mô tả chi tiết về nội dung bài giảng..."></textarea>
                    <div class="form-help">Mô tả giúp giáo viên hiểu rõ nội dung và cách triển khai bài giảng</div>
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label for="week">
                            <i class="fas fa-calendar-alt"></i>
                            Tuần học <span class="required">*</span>
                        </label>
                        <input type="number" 
                               id="week" 
                               name="week" 
                               class="form-control" 
                               value="<?=$initialWeek?>" 
                               min="1" 
                               max="52"
                               required>
                        <div class="form-help">
                            <?php if ($filterWeek > 0): ?>
                                <i class="fas fa-filter"></i> Từ bộ lọc: Tuần <?=$filterWeek?>
                            <?php else: ?>
                                Tuần thứ mấy trong năm học (1-52)
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="month">
                            <i class="fas fa-calendar"></i>
                            Tháng <span class="required">*</span>
                        </label>
                        <select id="month" name="month" class="form-control" required>
                            <?php for($m = 1; $m <= 12; $m++): ?>
                                <option value="<?=$m?>" <?= $m == $initialMonth ? 'selected' : '' ?>>
                                    <?= getMonthName($m) ?>
                                    <?php if ($m == $initialMonth && $filterMonth > 0): ?>
                                        (Từ bộ lọc)
                                    <?php elseif ($m == $defaultMonth && $filterMonth == 0): ?>
                                        (Mặc định)
                                    <?php endif; ?>
                                    <?= isset($monthCounts[$m]) ? ' ('.$monthCounts[$m].' bài)' : '' ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                        <div class="form-help">
                            <?php if ($filterMonth > 0): ?>
                                <i class="fas fa-filter"></i> Từ bộ lọc: <?=getMonthName($filterMonth)?>
                            <?php else: ?>
                                Chọn tháng phù hợp cho bài giảng này
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="file-section">
                    <h4><i class="fas fa-folder-open"></i> Cấu hình tên file</h4>
                    
                    <div class="file-mode-toggle">
                        <button type="button" class="toggle-btn active" onclick="switchFileMode('auto')">
                            <i class="fas fa-magic"></i> Tự động
                        </button>
                        <button type="button" class="toggle-btn" onclick="switchFileMode('custom')">
                            <i class="fas fa-cog"></i> Tùy chỉnh
                        </button>
                    </div>

                    <div id="auto-mode" class="file-config active">
                        <div class="form-group">
                            <label for="file_base_name">
                                <i class="fas fa-file-alt"></i>
                                Tên cơ sở cho file (tùy chọn)
                            </label>
                            <div class="btn-group">
                                <input type="text" 
                                       id="file_base_name" 
                                       name="file_base_name" 
                                       class="form-control"
                                       style="flex: 1;"
                                       value=""
                                       placeholder="Để trống để dùng tiêu đề bài giảng">
                                <button type="button" class="btn-fill" onclick="autoFillFileName('technical')">
                                    Không dấu
                                </button>
                                <button type="button" class="btn-fill friendly" onclick="autoFillFileName('friendly')">
                                    Có dấu
                                </button>
                            </div>
                            <div class="form-help">
                                Để trống để sử dụng tiêu đề bài giảng. 
                                <strong>Điều này giúp giữ tên file ổn định khi thay đổi tiêu đề.</strong>
                            </div>
                            <div class="suggestion-box">
                                <div class="suggestion-item">
                                    <span class="suggestion-label">
                                        <i class="fas fa-star"></i> Có dấu:
                                    </span>
                                    <code class="suggestion-value friendly" id="suggested-friendly-filename">[Nhập tiêu đề trước]</code>
                                </div>
                                <div class="suggestion-item">
                                    <span class="suggestion-label">
                                        <i class="fas fa-code"></i> Không dấu:
                                    </span>
                                    <code class="suggestion-value technical" id="suggested-technical-filename">[Nhập tiêu đề trước]</code>
                                </div>
                            </div>
                        </div>

                        <h5 style="margin-top: 20px; margin-bottom: 10px; color: #00b894;">
                            <i class="fas fa-eye"></i> File sẽ được tạo tự động:
                        </h5>
                        <div class="preview-files">
                            <div class="preview-file">
                                <i class="fas fa-file-archive"></i>
                                <span id="preview-zip">[Tên file].zip</span>
                            </div>
                            <div class="preview-file">
                                <i class="fas fa-file-archive"></i>
                                <span id="preview-hd">[Tên file]_hd.zip</span>
                            </div>
                            <div class="preview-file">
                                <i class="fas fa-image"></i>
                                <span id="preview-png">[Tên file].png</span>
                            </div>
                        </div>
                    </div>

                    <div id="custom-mode" class="file-config">
                        <div class="suggestion-box" style="margin-bottom: 20px; margin-top: 20px;">
                            <div class="suggestion-item">
                                <span class="suggestion-label">
                                    <i class="fas fa-star"></i> Có dấu:
                                </span>
                                <code class="suggestion-value friendly" id="custom-suggested-friendly">[Nhập tiêu đề trước]</code>
                            </div>
                            <div class="suggestion-item">
                                <span class="suggestion-label">
                                    <i class="fas fa-code"></i> Không dấu:
                                </span>
                                <code class="suggestion-value technical" id="custom-suggested-technical">[Nhập tiêu đề trước]</code>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label for="custom_zip">
                                <i class="fas fa-file-archive"></i>
                                File ZIP chính
                            </label>
                            <div class="btn-group">
                                <input type="text" 
                                       id="custom_zip" 
                                       name="custom_zip" 
                                       class="form-control"
                                       style="flex: 1;"
                                       value=""
                                       placeholder="Để trống để dùng tự động">
                                <button type="button" class="btn-fill" onclick="fillCustomField('custom_zip', 'technical', '.zip')">
                                    Không dấu
                                </button>
                                <button type="button" class="btn-fill friendly" onclick="fillCustomField('custom_zip', 'friendly', '.zip')">
                                    Có dấu
                                </button>
                            </div>
                            <div class="form-help">Tên file ZIP chứa nội dung bài giảng chính</div>
                        </div>

                        <div class="form-group">
                            <label for="custom_hd_zip">
                                <i class="fas fa-file-archive"></i>
                                File ZIP HD
                            </label>
                            <div class="btn-group">
                                <input type="text" 
                                       id="custom_hd_zip" 
                                       name="custom_hd_zip" 
                                       class="form-control"
                                       style="flex: 1;"
                                       value=""
                                       placeholder="Để trống để dùng tự động">
                                <button type="button" class="btn-fill" onclick="fillCustomField('custom_hd_zip', 'technical', '_hd.zip')">
                                    Không dấu
                                </button>
                                <button type="button" class="btn-fill friendly" onclick="fillCustomField('custom_hd_zip', 'friendly', '_hd.zip')">
                                    Có dấu
                                </button>
                            </div>
                            <div class="form-help">Tên file ZIP chất lượng cao</div>
                        </div>

                        <div class="form-group">
                            <label for="custom_png">
                                <i class="fas fa-image"></i>
                                File hình ảnh
                            </label>
                            <div class="btn-group">
                                <input type="text" 
                                       id="custom_png" 
                                       name="custom_png" 
                                       class="form-control"
                                       style="flex: 1;"
                                       value=""
                                       placeholder="Để trống để dùng tự động">
                                <button type="button" class="btn-fill" onclick="fillCustomField('custom_png', 'technical', '.png')">
                                    Không dấu
                                </button>
                                <button type="button" class="btn-fill friendly" onclick="fillCustomField('custom_png', 'friendly', '.png')">
                                    Có dấu
                                </button>
                            </div>
                            <div class="form-help">Tên file hình ảnh đại diện cho bài giảng</div>
                        </div>

                        <div class="alert success">
                            <i class="fas fa-info-circle"></i>
                            <div>
                                <strong>Lưu ý:</strong> Để trống các trường để hệ thống tự động tạo tên file dựa trên tiêu đề bài giảng.
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-actions">
                    <?php $cancelUrl = buildRedirectUrl($khoi); ?>
                    <a href="<?=htmlspecialchars($cancelUrl)?>" class="btn btn-secondary">
                        <i class="fas fa-times"></i> Hủy bỏ
                    </a>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-plus-circle"></i> Thêm bài giảng
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        let currentFileMode = 'auto';
        
        function switchFileMode(mode) {
            currentFileMode = mode;
            document.getElementById('file_mode').value = mode;
            
            document.querySelectorAll('.toggle-btn').forEach(btn => btn.classList.remove('active'));
            
            if (mode === 'auto') {
                document.querySelector('.toggle-btn:first-child').classList.add('active');
                document.getElementById('auto-mode').classList.add('active');
                document.getElementById('custom-mode').classList.remove('active');
            } else {
                document.querySelector('.toggle-btn:last-child').classList.add('active');
                document.getElementById('auto-mode').classList.remove('active');
                document.getElementById('custom-mode').classList.add('active');
            }
        }

        function autoFillFileName(type) {
            const title = document.getElementById('title').value.trim();
            if (!title) {
                alert('Vui lòng nhập tiêu đề trước!');
                document.getElementById('title').focus();
                return;
            }
            
            const fileName = type === 'friendly' 
                ? generateFriendlyIdFromTitle(title)
                : generateFileNameFromTitle(title);
            
            const fileBaseInput = document.getElementById('file_base_name');
            fileBaseInput.style.transition = 'all 0.3s ease';
            fileBaseInput.style.backgroundColor = type === 'friendly' ? '#e8f5e8' : '#e8f4fd';
            fileBaseInput.value = fileName;
            
            updateFilePreview();
            
            setTimeout(() => {
                fileBaseInput.style.backgroundColor = '#f8f9fa';
            }, 600);
            
            showTooltip(event.target, type === 'friendly' ? 'Đã dùng tên có dấu!' : 'Đã dùng tên không dấu!');
        }

        function fillCustomField(fieldId, type, suffix) {
            const title = document.getElementById('title').value.trim();
            if (!title) {
                alert('Vui lòng nhập tiêu đề trước!');
                document.getElementById('title').focus();
                return;
            }
            
            const fileName = type === 'friendly'
                ? generateFriendlyIdFromTitle(title)
                : generateFileNameFromTitle(title);
            
            const field = document.getElementById(fieldId);
            field.style.transition = 'all 0.3s ease';
            field.style.backgroundColor = type === 'friendly' ? '#e8f5e8' : '#e8f4fd';
            field.value = fileName + suffix;
            
            setTimeout(() => {
                field.style.backgroundColor = '#f8f9fa';
            }, 600);
            
            showTooltip(event.target, type === 'friendly' ? 'Đã điền tên có dấu!' : 'Đã điền tên không dấu!');
        }

        function generateFileNameFromTitle(title) {
            let name = title.toLowerCase();
            const replacements = {
                'à|á|ạ|ả|ã|â|ầ|ấ|ậ|ẩ|ẫ|ă|ằ|ắ|ặ|ẳ|ẵ': 'a',
                'è|é|ẹ|ẻ|ẽ|ê|ề|ế|ệ|ể|ễ': 'e',
                'ì|í|ị|ỉ|ĩ': 'i',
                'ò|ó|ọ|ỏ|õ|ô|ồ|ố|ộ|ổ|ỗ|ơ|ờ|ớ|ợ|ở|ỡ': 'o',
                'ù|ú|ụ|ủ|ũ|ư|ừ|ứ|ự|ử|ữ': 'u',
                'ỳ|ý|ỵ|ỷ|ỹ': 'y',
                'đ': 'd'
            };
            
            for (let pattern in replacements) {
                name = name.replace(new RegExp(pattern.split('|').join('|'), 'g'), replacements[pattern]);
            }
            
            name = name.replace(/[^a-z0-9\s\-_]/g, '');
            name = name.replace(/\s+/g, ' ').trim();
            return name;
        }

        function generateFriendlyIdFromTitle(title) {
            let id = title.replace(/[^a-zA-ZÀ-ỹ0-9\s]/g, '');
            return id.replace(/\s+/g, ' ').trim();
        }

        function useSuggestedId() {
            const title = document.getElementById('title').value.trim();
            let suggestedId;
            
            if (title) {
                suggestedId = generateFileNameFromTitle(title).replace(/\s+/g, '-');
            } else {
                suggestedId = document.getElementById('suggested-id').textContent;
            }
            
            const idInput = document.getElementById('id');
            idInput.style.transition = 'all 0.3s ease';
            idInput.style.backgroundColor = '#e8f4fd';
            idInput.value = suggestedId;
            
            setTimeout(() => {
                idInput.style.backgroundColor = '#f8f9fa';
            }, 600);
            
            showTooltip(document.querySelector('.suggestion-btn'), 'ID đã được cập nhật!');
        }

        function updateFilePreview() {
            if (currentFileMode !== 'auto') return;
            
            let baseName = document.getElementById('file_base_name').value.trim();
            if (!baseName) {
                const title = document.getElementById('title').value.trim();
                baseName = title ? generateFileNameFromTitle(title) : '[Tên file]';
            }
            
            document.getElementById('preview-zip').textContent = baseName + '.zip';
            document.getElementById('preview-hd').textContent = baseName + '_hd.zip';
            document.getElementById('preview-png').textContent = baseName + '.png';
        }

        function updateSuggestedId() {
            const title = document.getElementById('title').value.trim();
            if (!title) {
                document.getElementById('suggested-id').textContent = '<?=$nextId?>';
                document.getElementById('suggested-friendly-filename').textContent = '[Nhập tiêu đề trước]';
                document.getElementById('suggested-technical-filename').textContent = '[Nhập tiêu đề trước]';
                document.getElementById('custom-suggested-friendly').textContent = '[Nhập tiêu đề trước]';
                document.getElementById('custom-suggested-technical').textContent = '[Nhập tiêu đề trước]';
                return;
            }
            
            const suggestedId = generateFileNameFromTitle(title).replace(/\s+/g, '-');
            const suggestedFriendly = generateFriendlyIdFromTitle(title);
            const suggestedTechnical = generateFileNameFromTitle(title);
            
            if (suggestedId) {
                document.getElementById('suggested-id').textContent = suggestedId;
            }
            
            if (suggestedFriendly) {
                document.getElementById('suggested-friendly-filename').textContent = suggestedFriendly;
                document.getElementById('custom-suggested-friendly').textContent = suggestedFriendly;
            }
            
            if (suggestedTechnical) {
                document.getElementById('suggested-technical-filename').textContent = suggestedTechnical;
                document.getElementById('custom-suggested-technical').textContent = suggestedTechnical;
            }
        }

        function showTooltip(element, message) {
            const existingTooltip = element.querySelector('.custom-tooltip');
            if (existingTooltip) existingTooltip.remove();
            
            const tooltip = document.createElement('div');
            tooltip.className = 'custom-tooltip';
            tooltip.textContent = message;
            tooltip.style.cssText = `
                position: absolute;
                background: #00b894;
                color: white;
                padding: 8px 12px;
                border-radius: 6px;
                font-size: 0.8rem;
                z-index: 1000;
                top: -40px;
                left: 50%;
                transform: translateX(-50%);
                white-space: nowrap;
                opacity: 0;
                transition: all 0.3s ease;
                pointer-events: none;
                box-shadow: 0 4px 12px rgba(0,0,0,0.15);
            `;
            
            const arrow = document.createElement('div');
            arrow.style.cssText = `
                position: absolute;
                bottom: -5px;
                left: 50%;
                transform: translateX(-50%);
                width: 0;
                height: 0;
                border-left: 5px solid transparent;
                border-right: 5px solid transparent;
                border-top: 5px solid #00b894;
            `;
            tooltip.appendChild(arrow);
            
            element.style.position = 'relative';
            element.appendChild(tooltip);
            
            setTimeout(() => {
                tooltip.style.opacity = '1';
                tooltip.style.transform = 'translateX(-50%) translateY(-5px)';
            }, 10);
            
            setTimeout(() => {
                tooltip.style.opacity = '0';
                tooltip.style.transform = 'translateX(-50%) translateY(5px)';
                setTimeout(() => {
                    if (tooltip.parentNode) tooltip.parentNode.removeChild(tooltip);
                }, 300);
            }, 2500);
        }

        document.getElementById('title').addEventListener('input', function() {
            updateFilePreview();
            updateSuggestedId();
        });

        document.getElementById('file_base_name').addEventListener('input', updateFilePreview);

        updateFilePreview();
        updateSuggestedId();

        console.log('✅ Add lecture system with AUTO dateVersion loaded successfully');
        console.log('📊 Initial Month:', <?=$initialMonth?>);
        console.log('📅 Initial Week:', <?=$initialWeek?>);
        console.log('🔢 Next Index:', <?=$nextIndex?>);
        console.log('🏷️ Next ID:', '<?=$nextId?>');
        console.log('✨ dateVersion will be automatically created on save!');
        <?php if ($filterMonth > 0 || $filterWeek > 0): ?>
        console.log('🎯 Using filter values: Month=<?=$filterMonth?>, Week=<?=$filterWeek?>');
        <?php endif; ?>
    </script>
</body>
</html>