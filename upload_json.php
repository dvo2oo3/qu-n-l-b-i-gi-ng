<?php
// ===== KHỞI TẠO VÀ VALIDATE =====
date_default_timezone_set('Asia/Ho_Chi_Minh'); // Giờ Việt Nam UTC+7
$khoi = isset($_GET['khoi']) ? intval($_GET['khoi']) : 0;
$msg = $_GET['msg'] ?? '';
$error = '';

if ($khoi < 1 || $khoi > 5) {
    die("Khối không hợp lệ!");
}

$file = __DIR__ . "/khoi_$khoi/structure.json";
if (!file_exists($file)) {
    die("Không tìm thấy file cho khối $khoi");
}

// Load dữ liệu hiện tại
$currentData = json_decode(file_get_contents($file), true);
$totalLectures = count($currentData['structure'] ?? []);

// ===== XỬ LÝ UPLOAD FILE JSON =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['json_file'])) {
    $uploadedFile = $_FILES['json_file'];
    
    // Kiểm tra lỗi upload
    if ($uploadedFile['error'] !== UPLOAD_ERR_OK) {
        $error = 'Có lỗi khi upload file!';
    }
    // Kiểm tra extension
    elseif (pathinfo($uploadedFile['name'], PATHINFO_EXTENSION) !== 'json') {
        $error = 'Chỉ chấp nhận file .json!';
    }
    // Kiểm tra kích thước (max 5MB)
    elseif ($uploadedFile['size'] > 5 * 1024 * 1024) {
        $error = 'File quá lớn! Tối đa 5MB.';
    }
    else {
        // Đọc và validate JSON
        $jsonContent = file_get_contents($uploadedFile['tmp_name']);
        $newData = json_decode($jsonContent, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            $error = 'File JSON không hợp lệ: ' . json_last_error_msg();
        }
        elseif (!isset($newData['structure']) || !is_array($newData['structure'])) {
            $error = 'File JSON thiếu trường "structure" hoặc không đúng định dạng!';
        }
        else {
            // Tạo backup trước khi thay thế
            $backupFile = __DIR__ . "/khoi_$khoi/structure_backup_" . date('Ymd_His') . ".json";
            copy($file, $backupFile);
            
            // Đảm bảo có trường khoi
            $newData['khoi'] = $khoi;
            
            // Kiểm tra xem có muốn giữ visible_in_months không
            $keepVisible = isset($_POST['keep_visible']) && $_POST['keep_visible'] === '1';
            
            if (!$keepVisible) {
                // Xóa visible_in_months khỏi tất cả bài giảng
                foreach ($newData['structure'] as &$lecture) {
                    unset($lecture['visible_in_months']);
                }
                unset($lecture);
            }
            
            // Lưu file mới
            if (file_put_contents($file, json_encode($newData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE))) {
                // FIXED: Redirect đơn giản, không giữ filter params
                header("Location: ?khoi=$khoi&msg=uploaded");
                exit;
            } else {
                $error = 'Không thể lưu file! Kiểm tra quyền ghi.';
            }
        }
    }
}

// ===== XỬ LÝ RESTORE TỪ BACKUP =====
if (isset($_GET['restore'])) {
    $backupFile = __DIR__ . "/khoi_$khoi/" . basename($_GET['restore']);
    
    if (file_exists($backupFile)) {
        $backupData = json_decode(file_get_contents($backupFile), true);
        
        // FIXED: Validate backup data đầy đủ hơn
        if (!$backupData) {
            $error = 'Không thể đọc file backup!';
        }
        elseif (json_last_error() !== JSON_ERROR_NONE) {
            $error = 'File backup không phải JSON hợp lệ!';
        }
        elseif (!isset($backupData['structure']) || !is_array($backupData['structure'])) {
            $error = 'File backup thiếu trường "structure"!';
        }
        else {
            // Tạo backup của file hiện tại trước khi restore
            $currentBackup = __DIR__ . "/khoi_$khoi/structure_before_restore_" . date('Ymd_His') . ".json";
            copy($file, $currentBackup);
            
            // Đảm bảo có khoi field
            $backupData['khoi'] = $khoi;
            
            // Restore
            if (file_put_contents($file, json_encode($backupData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE))) {
                // FIXED: Redirect đơn giản
                header("Location: ?khoi=$khoi&msg=restored");
                exit;
            } else {
                $error = 'Không thể restore file!';
            }
        }
    } else {
        $error = 'File backup không tồn tại!';
    }
}

// ===== XỬ LÝ XÓA BACKUP VIA AJAX =====
if (isset($_POST['ajax_delete_backup'])) {
    header('Content-Type: application/json');
    
    $backupName = basename($_POST['ajax_delete_backup']);
    $backupFile = __DIR__ . "/khoi_$khoi/" . $backupName;
    
    if (file_exists($backupFile) && (strpos($backupName, 'structure_backup_') === 0 || strpos($backupName, 'structure_before_restore_') === 0)) {
        if (unlink($backupFile)) {
            echo json_encode(['success' => true, 'message' => 'Đã xóa file backup!']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Không thể xóa file backup!']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'File không tồn tại hoặc không hợp lệ!']);
    }
    exit;
}

// ===== LẤY DANH SÁCH BACKUP =====
$backupFiles = [];
$backupDir = __DIR__ . "/khoi_$khoi/";
if (is_dir($backupDir)) {
    $files = scandir($backupDir);
    foreach ($files as $filename) {
        if (strpos($filename, 'structure_backup_') === 0 || strpos($filename, 'structure_before_restore_') === 0) {
            $filepath = $backupDir . $filename;
            $backupFiles[] = [
                'name' => $filename,
                'size' => filesize($filepath),
                'time' => filemtime($filepath),
                'path' => $filepath
            ];
        }
    }
    // Sort theo thời gian mới nhất
    usort($backupFiles, function($a, $b) {
        return $b['time'] - $a['time'];
    });
}

function formatBytes($bytes) {
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    } elseif ($bytes >= 1024) {
        return number_format($bytes / 1024, 2) . ' KB';
    }
    return $bytes . ' B';
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Upload/Thay đổi JSON - Khối <?=$khoi?></title>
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
        .container { max-width: 1200px; margin: 0 auto; }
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
        
        .main-content {
            background: white;
            border-radius: 20px;
            padding: 40px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }
        
        .alert {
            padding: 15px 20px;
            border-radius: 12px;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 10px;
            animation: slideIn 0.4s ease;
        }
        .alert.success { background: linear-gradient(135deg, #00b894, #00cec9); color: white; }
        .alert.error { background: linear-gradient(135deg, #d63031, #e84393); color: white; }
        .alert.warning { background: linear-gradient(135deg, #fdcb6e, #fd79a8); color: white; }
        
        @keyframes slideIn {
            from { opacity: 0; transform: translateX(-20px); }
            to { opacity: 1; transform: translateX(0); }
        }
        
        .section-title {
            font-size: 1.5rem;
            color: #2d3436;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
            border-bottom: 3px solid #6c5ce7;
            padding-bottom: 10px;
        }
        
        .info-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .info-card {
            background: linear-gradient(135deg, #f8f9fa, #e9ecef);
            border: 2px solid #6c5ce7;
            border-radius: 15px;
            padding: 20px;
        }
        
        .info-card h3 {
            color: #6c5ce7;
            font-size: 1.1rem;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .info-card .value {
            font-size: 2rem;
            font-weight: 700;
            color: #2d3436;
        }
        
        .upload-zone {
            border: 3px dashed #6c5ce7;
            border-radius: 15px;
            padding: 40px;
            text-align: center;
            background: linear-gradient(135deg, #f8f9fa, #ffffff);
            margin-bottom: 30px;
            transition: all 0.3s ease;
        }
        
        .upload-zone:hover {
            border-color: #00b894;
            background: linear-gradient(135deg, #e8f5e8, #f0f8f0);
        }
        
        .upload-zone.dragover {
            border-color: #00b894;
            background: linear-gradient(135deg, #e8f5e8, #f0f8f0);
            transform: scale(1.02);
        }
        
        .upload-icon {
            font-size: 4rem;
            color: #6c5ce7;
            margin-bottom: 20px;
        }
        
        .file-input-wrapper {
            position: relative;
            display: inline-block;
            margin-top: 20px;
        }
        
        .file-input-wrapper input[type="file"] {
            position: absolute;
            opacity: 0;
            width: 100%;
            height: 100%;
            cursor: pointer;
        }
        
        .file-input-label {
            background: linear-gradient(135deg, #6c5ce7, #a29bfe);
            color: white;
            padding: 15px 40px;
            border-radius: 12px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            transition: all 0.3s ease;
        }
        
        .file-input-label:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(108, 92, 231, 0.4);
        }
        
        .selected-file {
            margin-top: 20px;
            padding: 15px;
            background: linear-gradient(135deg, #e8f5e8, #f0f8f0);
            border-radius: 10px;
            display: none;
        }
        
        .selected-file.show {
            display: block;
            animation: fadeIn 0.3s ease;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        
        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-top: 20px;
            padding: 15px;
            background: linear-gradient(135deg, #fff9e6, #ffffff);
            border: 2px solid #fdcb6e;
            border-radius: 10px;
        }
        
        .checkbox-group input[type="checkbox"] {
            width: 20px;
            height: 20px;
            cursor: pointer;
        }
        
        .checkbox-group label {
            cursor: pointer;
            color: #2d3436;
            font-weight: 600;
        }
        
        .btn {
            padding: 15px 30px;
            border: none;
            border-radius: 12px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #00b894, #00cec9);
            color: white;
            box-shadow: 0 5px 15px rgba(0, 184, 148, 0.3);
        }
        
        .btn-secondary {
            background: #636e72;
            color: white;
        }
        
        .btn:hover {
            transform: translateY(-2px);
        }
        
        .backup-list {
            margin-top: 30px;
        }
        
        .backup-item {
            background: linear-gradient(135deg, #f8f9fa, #ffffff);
            border: 2px solid #e9ecef;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 15px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: all 0.3s ease;
        }
        
        .backup-item:hover {
            border-color: #6c5ce7;
            transform: translateX(5px);
        }
        
        .backup-info {
            flex: 1;
        }
        
        .backup-info h4 {
            color: #2d3436;
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .backup-info .meta {
            color: #636e72;
            font-size: 0.9rem;
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
        }
        
        .backup-actions {
            display: flex;
            gap: 10px;
        }
        
        .btn-small {
            padding: 10px 20px;
            font-size: 0.9rem;
        }
        
        .btn-danger {
            background: linear-gradient(135deg, #d63031, #e84393);
            color: white;
        }
        
        .btn-success {
            background: linear-gradient(135deg, #00b894, #00cec9);
            color: white;
        }
        
        .empty-state {
            text-align: center;
            padding: 40px;
            color: #636e72;
        }
        
        .empty-state i {
            font-size: 3rem;
            margin-bottom: 15px;
            color: #ddd;
        }
        
        @media (max-width: 768px) {
            .container { padding: 15px; }
            .main-content { padding: 25px; }
            .info-cards { grid-template-columns: 1fr; }
            .backup-item {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
            .backup-actions {
                width: 100%;
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <a href="manager.php?khoi=<?=$khoi?>" class="back-btn">
                <i class="fas fa-arrow-left"></i> Quay lại danh sách
            </a>
            <h1>
                <i class="fas fa-upload"></i>
                Upload/Thay đổi JSON - Khối <?=$khoi?>
            </h1>
        </div>

        <?php if ($msg): ?>
            <?php
            $alerts = [
                'uploaded' => ['success', 'check-circle', 'Đã upload và thay thế file JSON thành công! File cũ đã được backup.'],
                'restored' => ['success', 'history', 'Đã restore từ backup thành công!'],
                'backup_deleted' => ['success', 'trash', 'Đã xóa file backup!'],
            ];
            
            if (isset($alerts[$msg])):
                [$type, $icon, $message] = $alerts[$msg];
            ?>
                <div class="alert <?=$type?>">
                    <i class="fas fa-<?=$icon?>"></i>
                    <span><?=$message?></span>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert error">
                <i class="fas fa-exclamation-triangle"></i>
                <span><?=htmlspecialchars($error)?></span>
            </div>
        <?php endif; ?>

        <div class="main-content">
            <h2 class="section-title">
                <i class="fas fa-info-circle"></i>
                Thông tin hiện tại
            </h2>

            <div class="info-cards">
                <div class="info-card">
                    <h3><i class="fas fa-list"></i> Tổng số bài giảng</h3>
                    <div class="value"><?=$totalLectures?></div>
                </div>
                <div class="info-card">
                    <h3><i class="fas fa-file"></i> Kích thước file</h3>
                    <div class="value"><?=formatBytes(filesize($file))?></div>
                </div>
                <div class="info-card">
                    <h3><i class="fas fa-clock"></i> Cập nhật lần cuối</h3>
                    <div class="value" style="font-size: 1.2rem;"><?=date('d/m/Y H:i', filemtime($file))?></div>
                </div>
            </div>

            <h2 class="section-title">
                <i class="fas fa-cloud-upload-alt"></i>
                Upload file JSON mới
            </h2>

            <div class="alert warning">
                <i class="fas fa-exclamation-triangle"></i>
                <div>
                    <strong>Lưu ý quan trọng:</strong> 
                    <ul style="margin-top: 10px; padding-left: 20px;">
                        <li>File JSON phải có cấu trúc đúng với trường "structure" chứa mảng các bài giảng</li>
                        <li>File cũ sẽ được tự động backup trước khi thay thế</li>
                        <li>Hành động này không thể hoàn tác (trừ khi restore từ backup)</li>
                        <li>Kích thước file tối đa: 5MB</li>
                    </ul>
                </div>
            </div>

            <form method="post" enctype="multipart/form-data" id="uploadForm">
                <div class="upload-zone" id="uploadZone">
                    <i class="fas fa-file-upload upload-icon"></i>
                    <h3>Kéo thả file JSON vào đây</h3>
                    <p style="color: #636e72; margin: 10px 0;">hoặc</p>
                    
                    <div class="file-input-wrapper">
                        <input type="file" name="json_file" id="jsonFile" accept=".json" required>
                        <label class="file-input-label" for="jsonFile">
                            <i class="fas fa-folder-open"></i>
                            Chọn file từ máy tính
                        </label>
                    </div>
                    
                    <div class="selected-file" id="selectedFile">
                        <i class="fas fa-file-code"></i>
                        <strong>File đã chọn:</strong> <span id="fileName"></span>
                        (<span id="fileSize"></span>)
                    </div>
                </div>

                <div class="checkbox-group">
                    <input type="checkbox" name="keep_visible" id="keepVisible" value="1" checked>
                    <label for="keepVisible">
                        <i class="fas fa-calendar-check"></i>
                        Giữ nguyên trường <code>visible_in_months</code> nếu có trong file JSON
                    </label>
                </div>

                <div style="display: flex; gap: 15px; justify-content: flex-end; margin-top: 30px;">
                    <a href="manager.php?khoi=<?=$khoi?>" class="btn btn-secondary">
                        <i class="fas fa-times"></i> Hủy bỏ
                    </a>
                    <button type="submit" class="btn btn-primary" id="uploadBtn" disabled>
                        <i class="fas fa-upload"></i> Upload và thay thế
                    </button>
                </div>
            </form>
        </div>

        <div class="main-content">
            <h2 class="section-title">
                <i class="fas fa-history"></i>
                Danh sách Backup (<?=count($backupFiles)?>)
            </h2>

            <?php if (empty($backupFiles)): ?>
                <div class="empty-state">
                    <i class="fas fa-folder-open"></i>
                    <h3>Chưa có file backup nào</h3>
                    <p>Các file backup sẽ được tạo tự động khi bạn upload JSON mới</p>
                </div>
            <?php else: ?>
                <div class="backup-list">
                    <?php foreach ($backupFiles as $backup): ?>
                        <div class="backup-item">
                            <div class="backup-info">
                                <h4>
                                    <i class="fas fa-file-archive"></i>
                                    <?=htmlspecialchars($backup['name'])?>
                                </h4>
                                <div class="meta">
                                    <span><i class="fas fa-clock"></i> <?=date('d/m/Y - H:i:s', $backup['time'])?></span>
                                    <span><i class="fas fa-hdd"></i> <?=formatBytes($backup['size'])?></span>
                                </div>
                            </div>
                            <div class="backup-actions">
                                <a href="?khoi=<?=$khoi?>&restore=<?=urlencode($backup['name'])?>" 
                                   class="btn btn-success btn-small"
                                   onclick="return confirm('Xác nhận restore từ backup này?\n\nFile hiện tại sẽ được backup trước khi restore.')">
                                    <i class="fas fa-undo"></i> Restore
                                </a>
                                <button class="btn btn-danger btn-small delete-backup-btn"
                                        data-backup="<?=htmlspecialchars($backup['name'])?>">
                                    <i class="fas fa-trash"></i> Xóa
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        const fileInput = document.getElementById('jsonFile');
        const uploadBtn = document.getElementById('uploadBtn');
        const selectedFileDiv = document.getElementById('selectedFile');
        const fileNameSpan = document.getElementById('fileName');
        const fileSizeSpan = document.getElementById('fileSize');
        const uploadZone = document.getElementById('uploadZone');

        function formatBytes(bytes) {
            if (bytes >= 1048576) {
                return (bytes / 1048576).toFixed(2) + ' MB';
            } else if (bytes >= 1024) {
                return (bytes / 1024).toFixed(2) + ' KB';
            }
            return bytes + ' B';
        }

        function handleFileSelect(file) {
            if (!file) return;

            if (file.type !== 'application/json' && !file.name.endsWith('.json')) {
                alert('Chỉ chấp nhận file .json!');
                fileInput.value = '';
                return;
            }

            if (file.size > 5 * 1024 * 1024) {
                alert('File quá lớn! Kích thước tối đa 5MB.');
                fileInput.value = '';
                return;
            }

            fileNameSpan.textContent = file.name;
            fileSizeSpan.textContent = formatBytes(file.size);
            selectedFileDiv.classList.add('show');
            uploadBtn.disabled = false;
        }

        fileInput.addEventListener('change', function(e) {
            handleFileSelect(this.files[0]);
        });

        // Drag and drop
        uploadZone.addEventListener('dragover', function(e) {
            e.preventDefault();
            this.classList.add('dragover');
        });

        uploadZone.addEventListener('dragleave', function(e) {
            e.preventDefault();
            this.classList.remove('dragover');
        });

        uploadZone.addEventListener('drop', function(e) {
            e.preventDefault();
            this.classList.remove('dragover');
            
            const file = e.dataTransfer.files[0];
            if (file) {
                fileInput.files = e.dataTransfer.files;
                handleFileSelect(file);
            }
        });

        // Confirm before upload
        document.getElementById('uploadForm').addEventListener('submit', function(e) {
            if (!confirm('⚠️ Xác nhận upload và thay thế file JSON?\n\n' +
                        'File hiện tại sẽ được backup tự động.\n' +
                        'Hành động này sẽ thay đổi toàn bộ dữ liệu bài giảng!')) {
                e.preventDefault();
            }
        });

        // Auto-hide alerts
        setTimeout(() => {
            document.querySelectorAll('.alert').forEach(alert => {
                alert.style.transition = 'all 0.5s ease';
                alert.style.opacity = '0';
                alert.style.transform = 'translateX(-20px)';
                setTimeout(() => alert.remove(), 500);
            });
        }, 5000);

        // AJAX Delete Backup
        document.querySelectorAll('.delete-backup-btn').forEach(btn => {
            btn.addEventListener('click', async function() {
                const backupName = this.dataset.backup;
                
                if (!confirm('⚠️ Xác nhận xóa file backup này?\n\n' + backupName + '\n\nHành động này không thể hoàn tác!')) {
                    return;
                }

                const backupItem = this.closest('.backup-item');
                const originalContent = backupItem.innerHTML;
                
                // Show loading state
                this.disabled = true;
                this.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Đang xóa...';

                try {
                    const formData = new FormData();
                    formData.append('ajax_delete_backup', backupName);

                    const response = await fetch(window.location.href, {
                        method: 'POST',
                        body: formData
                    });

                    const result = await response.json();

                    if (result.success) {
                        // Fade out and remove
                        backupItem.style.transition = 'all 0.4s ease';
                        backupItem.style.opacity = '0';
                        backupItem.style.transform = 'translateX(-30px)';
                        
                        setTimeout(() => {
                            backupItem.remove();
                            
                            // Check if list is empty
                            const backupList = document.querySelector('.backup-list');
                            if (backupList && backupList.children.length === 0) {
                                backupList.innerHTML = `
                                    <div class="empty-state">
                                        <i class="fas fa-folder-open"></i>
                                        <h3>Chưa có file backup nào</h3>
                                        <p>Các file backup sẽ được tạo tự động khi bạn upload JSON mới</p>
                                    </div>
                                `;
                            }
                            
                            // Update count in title
                            const titleCount = document.querySelector('.section-title');
                            if (titleCount) {
                                const currentCount = parseInt(titleCount.textContent.match(/\((\d+)\)/)[1]);
                                titleCount.innerHTML = titleCount.innerHTML.replace(/\(\d+\)/, `(${currentCount - 1})`);
                            }
                        }, 400);

                        // Show success message
                        showAlert('success', 'check-circle', result.message);
                    } else {
                        throw new Error(result.message);
                    }
                } catch (error) {
                    console.error('Delete error:', error);
                    showAlert('error', 'exclamation-triangle', error.message || 'Có lỗi xảy ra khi xóa file!');
                    
                    // Restore button
                    this.disabled = false;
                    backupItem.innerHTML = originalContent;
                    
                    // Re-attach event listener
                    backupItem.querySelector('.delete-backup-btn').addEventListener('click', arguments.callee);
                }
            });
        });

        function showAlert(type, icon, message) {
            const alert = document.createElement('div');
            alert.className = `alert ${type}`;
            alert.innerHTML = `
                <i class="fas fa-${icon}"></i>
                <span>${message}</span>
            `;
            
            const container = document.querySelector('.container');
            const header = document.querySelector('.header');
            header.after(alert);

            setTimeout(() => {
                alert.style.transition = 'all 0.5s ease';
                alert.style.opacity = '0';
                alert.style.transform = 'translateX(-20px)';
                setTimeout(() => alert.remove(), 500);
            }, 3000);
        }

        console.log('✅ Upload JSON manager loaded successfully');
    </script>
</body>
</html>