<?php

$khoi = isset($_GET['khoi']) ? intval($_GET['khoi']) : 1;
$msg = $_GET['msg'] ?? '';

if ($khoi < 1 || $khoi > 5) {
    die("Khối không hợp lệ!");
}

$file = __DIR__ . "/khoi_$khoi/structure.json";
if (!file_exists($file)) {
    die("Không tìm thấy file cho khối $khoi");
}

$originalData = json_decode(file_get_contents($file), true);
if (!isset($originalData["structure"])) {
    die("File JSON không đúng định dạng!");
}

if (isset($_GET['clean'])) {
    $cleanData = [
        'khoi' => $originalData['khoi'],
        'structure' => $originalData['structure']
    ];
    
    if (file_put_contents($file, json_encode($cleanData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE))) {
        header("Location: ?khoi=$khoi&msg=cleaned");
        exit;
    } else {
        header("Location: ?khoi=$khoi&msg=clean_error");
        exit;
    }
}

$data = $originalData;
$lectures = $data["structure"];
$defaultMonth = $data["default_month"] ?? 9;

if (isset($_GET['export'])) {
    $customName = $_GET['filename'] ?? '';
    $defaultFilename = "khoi_{$khoi}_bai_giang_" . date('Y-m-d_H-i-s');
    
    if (!empty($customName)) {
        $filename = preg_replace('/[^a-zA-Z0-9_-]/', '_', trim($customName));
        $filename = preg_replace('/_+/', '_', $filename);
        $filename = trim($filename, '_');
        
        if (empty($filename)) {
            $filename = $defaultFilename;
        }
    } else {
        $filename = $defaultFilename;
    }
    
    // Check export mode
    $exportMode = $_GET['export_mode'] ?? 'full';
    $exportFields = isset($_GET['fields']) ? explode(',', $_GET['fields']) : [];
    
    $exportStructure = $lectures;
    
    // If custom mode, filter fields
    if ($exportMode === 'custom' && !empty($exportFields)) {
        $exportStructure = array_map(function($lecture) use ($exportFields) {
            $filtered = ['id' => $lecture['id']]; // id is always required
            
            // Check if 'content' (full) is selected
            $hasFullContent = in_array('content', $exportFields);
            
            foreach ($exportFields as $field) {
                $field = trim($field);
                if ($field === 'id') continue; // Already added
                
                // Handle nested fields like content.files, content.dateVersion
                if (strpos($field, 'content.') === 0) {
                    if (!$hasFullContent) { // Only process if full content is NOT selected
                        $childField = substr($field, 8); // Remove 'content.'
                        
                        if (!isset($filtered['content'])) {
                            $filtered['content'] = [];
                        }
                        
                        if (isset($lecture['content'][$childField])) {
                            $filtered['content'][$childField] = $lecture['content'][$childField];
                        }
                    }
                } else if ($field === 'content') {
                    // Full content object
                    if (isset($lecture['content'])) {
                        $filtered['content'] = $lecture['content'];
                    }
                } else {
                    // Regular top-level fields
                    if (isset($lecture[$field])) {
                        $filtered[$field] = $lecture[$field];
                    }
                }
            }
            
            return $filtered;
        }, $exportStructure);
    }
    
    $exportData = [
        'khoi' => $khoi,
        'structure' => $exportStructure
    ];
    
    header('Content-Type: application/json; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '.json"');
    header('Cache-Control: no-cache, must-revalidate');
    header('Pragma: no-cache');
    
    echo json_encode($exportData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// ===== HELPER FUNCTION: Tự động cập nhật dateVersion =====
function autoUpdateDateVersion(&$lecture) {
    if (!isset($lecture['content'])) {
        $lecture['content'] = [];
    }
    // thời gian
    // $lecture['content']['dateVersion'] = date('Y-m-d');
    date_default_timezone_set('Asia/Ho_Chi_Minh');
    $lecture['content']['dateVersion'] = date('Y-m-d H:i:s');
}

if (isset($_POST['delete_lecture']) && isset($_POST['delete_id'])) {
    $deleteId = trim($_POST['delete_id']);
    $newLectures = [];
    $found = false;
    
    foreach ($lectures as $lecture) {
        if ($lecture['id'] !== $deleteId) {
            $newLectures[] = $lecture;
        } else {
            $found = true;
        }
    }
    
    if ($found) {
        foreach ($newLectures as $i => &$lecture) {
            $lecture['index'] = $i + 1;
        }
        unset($lecture);
        
        $saveData = [
            'khoi' => $originalData['khoi'],
            'structure' => $newLectures
        ];
        
        if (file_put_contents($file, json_encode($saveData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE))) {
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                echo json_encode(['success' => true, 'message' => 'Đã xóa bài giảng thành công!']);
                exit;
            }
            header("Location: ?khoi=$khoi&msg=deleted");
            exit;
        } else {
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                echo json_encode(['success' => false, 'message' => 'Lỗi khi lưu file!']);
                exit;
            }
            $msg = 'delete_error';
        }
    } else {
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
            echo json_encode(['success' => false, 'message' => 'Không tìm thấy bài giảng!']);
            exit;
        }
        $msg = 'not_found';
    }
}

// Xử lý cập nhật tháng nhanh - TỰ ĐỘNG CÂP NHẬT DATEVERSION
if (isset($_POST['update_month'])) {
    $lectureId = $_POST['lecture_id'];
    $newMonth = intval($_POST['new_month']);
    
    if ($newMonth >= 1 && $newMonth <= 12) {
        foreach ($lectures as &$lecture) {
            if ($lecture['id'] == $lectureId) {
                $lecture['original_month'] = $newMonth;
                autoUpdateDateVersion($lecture); // ✅ Tự động cập nhật dateVersion
                break;
            }
        }
        unset($lecture);
        
        $saveData = ['khoi' => $originalData['khoi'], 'structure' => $lectures];
        file_put_contents($file, json_encode($saveData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        header("Location: ?khoi=$khoi&msg=month_updated");
        exit;
    }
}

// Xử lý cập nhật tuần nhanh - TỰ ĐỘNG CẬP NHẬT DATEVERSION
if (isset($_POST['update_week'])) {
    $lectureId = $_POST['lecture_id'];
    $newWeek = intval($_POST['new_week']);
    
    if ($newWeek >= 1 && $newWeek <= 52) {
        foreach ($lectures as &$lecture) {
            if ($lecture['id'] == $lectureId) {
                $lecture['week'] = $newWeek;
                autoUpdateDateVersion($lecture); // ✅ Tự động cập nhật dateVersion
                break;
            }
        }
        unset($lecture);
        
        $saveData = ['khoi' => $originalData['khoi'], 'structure' => $lectures];
        file_put_contents($file, json_encode($saveData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        header("Location: ?khoi=$khoi&msg=week_updated");
        exit;
    }
}

// Xử lý cập nhật tháng và tuần cùng lúc - TỰ ĐỘNG CẬP NHẬT DATEVERSION
if (isset($_POST['update_month_week'])) {
    $lectureId = $_POST['lecture_id'];
    $newMonth = intval($_POST['new_month']);
    $newWeek = intval($_POST['new_week']);
    
    if ($newMonth >= 1 && $newMonth <= 12 && $newWeek >= 1 && $newWeek <= 52) {
        foreach ($lectures as &$lecture) {
            if ($lecture['id'] == $lectureId) {
                $lecture['original_month'] = $newMonth;
                $lecture['week'] = $newWeek;
                autoUpdateDateVersion($lecture); // ✅ Tự động cập nhật dateVersion
                break;
            }
        }
        unset($lecture);
        
        $saveData = ['khoi' => $originalData['khoi'], 'structure' => $lectures];
        file_put_contents($file, json_encode($saveData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        header("Location: ?khoi=$khoi&msg=updated");
        exit;
    }
}

// Xử lý cập nhật index nhanh - TỰ ĐỘNG CẬP NHẬT DATEVERSION
if (isset($_POST['update_index'])) {
    $lectureId = $_POST['lecture_id'];
    $newIndex = intval($_POST['new_index']);
    
    if ($newIndex >= 1) {
        $oldIndex = 0;
        $targetLecture = null;
        
        foreach ($lectures as &$lecture) {
            if ($lecture['id'] == $lectureId) {
                $oldIndex = $lecture['index'];
                $targetLecture = &$lecture;
                break;
            }
        }
        unset($lecture);
        
        if ($targetLecture && $oldIndex != $newIndex) {
            if ($newIndex < $oldIndex) {
                foreach ($lectures as &$lecture) {
                    if ($lecture['id'] === $lectureId) continue;
                    if ($lecture['index'] >= $newIndex && $lecture['index'] < $oldIndex) {
                        $lecture['index']++;
                    }
                }
            } else if ($newIndex > $oldIndex) {
                foreach ($lectures as &$lecture) {
                    if ($lecture['id'] === $lectureId) continue;
                    if ($lecture['index'] > $oldIndex && $lecture['index'] <= $newIndex) {
                        $lecture['index']--;
                    }
                }
            }
            unset($lecture);
            
            $targetLecture['index'] = $newIndex;
            autoUpdateDateVersion($targetLecture); // ✅ Tự động cập nhật dateVersion
            usort($lectures, function($a, $b) { return $a['index'] <=> $b['index']; });
            
            $saveData = ['khoi' => $originalData['khoi'], 'structure' => $lectures];
            file_put_contents($file, json_encode($saveData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            header("Location: ?khoi=$khoi&msg=index_updated");
            exit;
        }
    }
}

// Xử lý cập nhật tên nhanh - TỰ ĐỘNG CẬP NHẬT DATEVERSION
if (isset($_POST['update_title'])) {
    $lectureId = $_POST['lecture_id'];
    $newTitle = trim($_POST['new_title']);
    
    if (!empty($newTitle)) {
        foreach ($lectures as &$lecture) {
            if ($lecture['id'] == $lectureId) {
                $lecture['title'] = $newTitle;
                autoUpdateDateVersion($lecture); // ✅ Tự động cập nhật dateVersion
                break;
            }
        }
        unset($lecture);
        
        $saveData = ['khoi' => $originalData['khoi'], 'structure' => $lectures];
        file_put_contents($file, json_encode($saveData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        header("Location: ?khoi=$khoi&msg=title_updated");
        exit;
    }
}

// Xử lý cập nhật mô tả nhanh - TỰ ĐỘNG CẬP NHẬT DATEVERSION
if (isset($_POST['update_description'])) {
    $lectureId = $_POST['lecture_id'];
    $newDescription = trim($_POST['new_description']);
    
    foreach ($lectures as &$lecture) {
        if ($lecture['id'] == $lectureId) {
            $lecture['description'] = $newDescription;
            autoUpdateDateVersion($lecture); // ✅ Tự động cập nhật dateVersion
            break;
        }
    }
    unset($lecture);
    
    $saveData = ['khoi' => $originalData['khoi'], 'structure' => $lectures];
    file_put_contents($file, json_encode($saveData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    header("Location: ?khoi=$khoi&msg=description_updated");
    exit;
}

// Xử lý cập nhật tên và mô tả cùng lúc - TỰ ĐỘNG CẬP NHẬT DATEVERSION
if (isset($_POST['update_title_description'])) {
    $lectureId = $_POST['lecture_id'];
    $newTitle = trim($_POST['new_title']);
    $newDescription = trim($_POST['new_description']);
    
    if (!empty($newTitle)) {
        foreach ($lectures as &$lecture) {
            if ($lecture['id'] == $lectureId) {
                $lecture['title'] = $newTitle;
                $lecture['description'] = $newDescription;
                autoUpdateDateVersion($lecture); // ✅ Tự động cập nhật dateVersion
                break;
            }
        }
        unset($lecture);
        
        $saveData = ['khoi' => $originalData['khoi'], 'structure' => $lectures];
        file_put_contents($file, json_encode($saveData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        header("Location: ?khoi=$khoi&msg=updated");
        exit;
    }
}

// Xử lý cập nhật visible_in_months nhanh - TỰ ĐỘNG CẬP NHẬT DATEVERSION
if (isset($_POST['update_visible_months'])) {
    $lectureId = $_POST['lecture_id'];
    $visibleMonths = isset($_POST['visible_months']) ? array_map('intval', $_POST['visible_months']) : [];
    $visibleMonths = array_filter($visibleMonths, function($m) { return $m >= 1 && $m <= 12; });
    $visibleMonths = array_unique($visibleMonths);
    sort($visibleMonths);
    
    foreach ($lectures as &$lecture) {
        if ($lecture['id'] == $lectureId) {
            if (!empty($visibleMonths)) {
                $lecture['visible_in_months'] = array_values($visibleMonths);
            } else {
                unset($lecture['visible_in_months']);
            }
            autoUpdateDateVersion($lecture); // ✅ Tự động cập nhật dateVersion
            break;
        }
    }
    unset($lecture);
    
    $saveData = ['khoi' => $originalData['khoi'], 'structure' => $lectures];
    file_put_contents($file, json_encode($saveData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    header("Location: ?khoi=$khoi&msg=visible_updated");
    exit;
}

// CHỨC NĂNG MỚI: Cập nhật visible_in_months hàng loạt - TỰ ĐỘNG CẬP NHẬT DATEVERSION
if (isset($_POST['bulk_update_visible_months'])) {
    $visibleMonthsInput = trim($_POST['bulk_visible_months']);
    
    if (!empty($visibleMonthsInput)) {
        $visibleMonths = array_map('intval', array_filter(array_map('trim', explode(',', $visibleMonthsInput))));
        $visibleMonths = array_filter($visibleMonths, function($m) { return $m >= 1 && $m <= 12; });
        
        if (!empty($visibleMonths)) {
            $visibleMonths = array_values(array_unique($visibleMonths));
            sort($visibleMonths);
            
            foreach ($lectures as &$lecture) {
                $lecture['visible_in_months'] = $visibleMonths;
                autoUpdateDateVersion($lecture); // ✅ Tự động cập nhật dateVersion cho TẤT CẢ
            }
            unset($lecture);
            
            $saveData = ['khoi' => $originalData['khoi'], 'structure' => $lectures];
            file_put_contents($file, json_encode($saveData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            header("Location: ?khoi=$khoi&msg=bulk_visible_updated");
            exit;
        }
    }
    
    header("Location: ?khoi=$khoi&msg=bulk_visible_empty");
    exit;
}

// CHỨC NĂNG MỚI: Reset visible_in_months - TỰ ĐỘNG CẬP NHẬT DATEVERSION
if (isset($_POST['reset_visible_months'])) {
    foreach ($lectures as &$lecture) {
        unset($lecture['visible_in_months']);
        autoUpdateDateVersion($lecture); // ✅ Tự động cập nhật dateVersion cho TẤT CẢ
    }
    unset($lecture);
    
    $saveData = ['khoi' => $originalData['khoi'], 'structure' => $lectures];
    file_put_contents($file, json_encode($saveData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    header("Location: ?khoi=$khoi&msg=visible_reset");
    exit;
}

function sortLectures($lectures, $sortBy, $defaultMonth) {
    switch ($sortBy) {
        case 'month':
            usort($lectures, function($a, $b) use ($defaultMonth) {
                $monthA = $a['original_month'] ?? $defaultMonth;
                $monthB = $b['original_month'] ?? $defaultMonth;
                if ($monthA === $monthB) {
                    return ($a['week'] ?? 1) <=> ($b['week'] ?? 1);
                }
                return $monthA <=> $monthB;
            });
            break;
            
        case 'week':
            usort($lectures, function($a, $b) {
                return ($a['week'] ?? 1) <=> ($b['week'] ?? 1);
            });
            break;
            
        case 'date':
            usort($lectures, function($a, $b) {
                $dateA = $a['content']['dateVersion'] ?? '1970-01-01';
                $dateB = $b['content']['dateVersion'] ?? '1970-01-01';
                return strcmp($dateB, $dateA);
            });
            break;
            
        case 'title':
            usort($lectures, function($a, $b) {
                return strcasecmp($a['title'] ?? '', $b['title'] ?? '');
            });
            break;
            
        default:
            usort($lectures, function($a, $b) {
                return ($a['index'] ?? PHP_INT_MAX) <=> ($b['index'] ?? PHP_INT_MAX);
            });
    }
    return $lectures;
}

$sortBy = $_GET['sort'] ?? 'index';
$filterMonth = isset($_GET['filter_month']) ? intval($_GET['filter_month']) : 0;
$filterWeek = isset($_GET['filter_week']) ? intval($_GET['filter_week']) : 0;
$searchText = isset($_GET['search']) ? trim($_GET['search']) : '';

$sortedLectures = sortLectures($lectures, $sortBy, $defaultMonth);
$filteredLectures = $sortedLectures;

$filteredLectures = array_filter($filteredLectures, function($lec) use ($filterMonth, $filterWeek, $searchText, $defaultMonth) {
    if ($filterMonth > 0) {
        if (($lec['original_month'] ?? $defaultMonth) != $filterMonth) {
            return false;
        }
    }
    
    if ($filterWeek > 0) {
        if (($lec['week'] ?? 1) != $filterWeek) {
            return false;
        }
    }
    
    if (!empty($searchText)) {
        $found = stripos($lec['title'], $searchText) !== false || 
                 stripos($lec['description'] ?? '', $searchText) !== false;
        if (!$found) {
            return false;
        }
    }
    
    return true;
});

$monthCounts = [];
$weekCounts = [];
$monthWeekCounts = [];

foreach ($lectures as $lec) {
    $month = $lec['original_month'] ?? $defaultMonth;
    $monthCounts[$month] = ($monthCounts[$month] ?? 0) + 1;
    
    $week = $lec['week'] ?? 1;
    $weekCounts[$week] = ($weekCounts[$week] ?? 0) + 1;
    
    if (!isset($monthWeekCounts[$month])) {
        $monthWeekCounts[$month] = [];
    }
    $monthWeekCounts[$month][$week] = ($monthWeekCounts[$month][$week] ?? 0) + 1;
}

$months = [
    1 => 'Tháng 1', 2 => 'Tháng 2', 3 => 'Tháng 3', 4 => 'Tháng 4',
    5 => 'Tháng 5', 6 => 'Tháng 6', 7 => 'Tháng 7', 8 => 'Tháng 8',
    9 => 'Tháng 9', 10 => 'Tháng 10', 11 => 'Tháng 11', 12 => 'Tháng 12'
];

function getMonthName($month) {
    $months = [
        1 => 'Tháng 1', 2 => 'Tháng 2', 3 => 'Tháng 3', 4 => 'Tháng 4',
        5 => 'Tháng 5', 6 => 'Tháng 6', 7 => 'Tháng 7', 8 => 'Tháng 8',
        9 => 'Tháng 9', 10 => 'Tháng 10', 11 => 'Tháng 11', 12 => 'Tháng 12'
    ];
    return $months[$month] ?? "Tháng $month";
}

$totalLectures = count($lectures);
$filteredCount = count($filteredLectures);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý Bài giảng - Khối <?=$khoi?></title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            color: #333;
        }
        .container { max-width: 1200px; margin: 0 auto; padding: 20px; }
        .header { text-align: center; margin-bottom: 30px; color: white; }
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
            backdrop-filter: blur(20px);
        }
        .back-btn:hover { background: rgba(255,255,255,0.3); transform: translateY(-2px); }
        .header h1 { font-size: 2.2rem; margin-bottom: 15px; text-shadow: 2px 2px 4px rgba(0,0,0,0.3); }
        
        /* Auto dateVersion Indicator */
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
        
        .controls {
            background: rgba(255,255,255,0.15);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            padding: 25px;
            margin-bottom: 25px;
            border: 1px solid rgba(255,255,255,0.2);
        }
        .controls h3 { color: white; margin-bottom: 20px; font-size: 1.3rem; }
        .control-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        .form-group { display: flex; flex-direction: column; gap: 8px; }
        .form-group label { color: rgba(255,255,255,0.9); font-weight: 600; font-size: 0.9rem; }
        .form-group select, .form-group input {
            padding: 12px 16px;
            border: none;
            border-radius: 10px;
            background: rgba(255,255,255,0.9);
            color: #333;
            font-size: 0.95rem;
            transition: all 0.3s ease;
        }
        .form-group select:focus, .form-group input:focus {
            outline: none;
            background: white;
            box-shadow: 0 0 0 3px rgba(102,126,234,0.3);
            transform: translateY(-1px);
        }
        .btn-group { display: flex; gap: 10px; flex-wrap: wrap; }
        .btn {
            padding: 12px 20px;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 0.9rem;
        }
        .btn-primary { background: linear-gradient(135deg, #00b894, #00cec9); color: white; }
        .btn-secondary {
            background: rgba(255,255,255,0.2);
            color: white;
            border: 1px solid rgba(255,255,255,0.3);
        }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 8px 25px rgba(0,0,0,0.2); }
        .main-content {
            background: white;
            border-radius: 20px;
            padding: 30px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
        }
        .content-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            flex-wrap: wrap;
            gap: 15px;
        }
        .content-title {
            font-size: 1.5rem;
            color: #2d3436;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .lecture-item {
            background: linear-gradient(135deg, #f8f9fa, #ffffff);
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 20px;
            border-left: 5px solid #6c5ce7;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
            transition: all 0.3s ease;
        }
        .lecture-item:hover { transform: translateX(5px); box-shadow: 0 10px 30px rgba(108,92,231,0.15); }
        .lecture-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 15px;
            flex-wrap: wrap;
            gap: 15px;
        }
        .lecture-title {
            font-size: 1.3rem;
            font-weight: 700;
            color: #2d3436;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 15px;
        }
        .lecture-index {
            background: linear-gradient(135deg, #6c5ce7, #a29bfe);
            color: white;
            padding: 10px 18px;
            border-radius: 20px;
            font-size: 1rem;
            font-weight: 700;
            min-width: 45px;
            text-align: center;
        }
        .lecture-badges { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 10px; }
        .badge {
            padding: 8px 14px;
            border-radius: 15px;
            font-size: 0.85rem;
            font-weight: 600;
            color: white;
        }
        .badge-week { background: linear-gradient(135deg, #fd79a8, #fdcb6e); }
        .badge-month { background: linear-gradient(135deg, #00cec9, #55a3ff); }
        .badge-date { background: linear-gradient(135deg, #a29bfe, #6c5ce7); }
        .lecture-controls { display: flex; gap: 8px; flex-wrap: wrap; }
        .control-btn {
            background: white;
            border: 2px solid #ddd;
            border-radius: 8px;
            padding: 10px 14px;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 0.85rem;
            display: flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
            color: #636e72;
        }
        .control-btn:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(0,0,0,0.15); }
        .control-btn.edit { color: #fdcb6e; border-color: #fdcb6e; }
        .control-btn.edit:hover { background: #fdcb6e; color: white; }
        .control-btn.delete { color: #d63031; border-color: #d63031; }
        .control-btn.delete:hover { background: #d63031; color: white; }
        .control-btn.month { color: #00b894; border-color: #00b894; }
        .control-btn.month:hover { background: #00b894; color: white; }
        .lecture-description {
            color: #636e72;
            line-height: 1.6;
            margin-top: 15px;
            padding: 15px;
            background: rgba(108,92,231,0.05);
            border-radius: 10px;
            border-left: 3px solid #6c5ce7;
        }
        
        .quick-edit-menu {
            display: none;
            background: white;
            border: 2px solid #00b894;
            border-radius: 15px;
            padding: 20px;
            margin-top: 15px;
            box-shadow: 0 10px 30px rgba(0,184,148,0.2);
        }
        .quick-edit-menu.active { 
            display: block; 
            animation: slideDown 0.4s ease;
        }
        .quick-edit-tabs {
            display: flex;
            gap: 8px;
            margin-bottom: 20px;
            border-bottom: 2px solid #e9ecef;
            padding-bottom: 10px;
        }
        .tab-btn {
            padding: 10px 20px;
            border: none;
            background: transparent;
            color: #636e72;
            font-weight: 600;
            cursor: pointer;
            border-radius: 8px 8px 0 0;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .tab-btn:hover { background: rgba(0,184,148,0.1); }
        .tab-btn.active {
            background: linear-gradient(135deg, #00b894, #00cec9);
            color: white;
        }
        .tab-content { display: none; }
        .tab-content.active { 
            display: block;
            animation: fadeIn 0.3s ease;
        }
        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .quick-form {
            display: flex;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
        }
        .quick-form label {
            font-weight: 600;
            color: #2d3436;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .quick-form input, .quick-form select, .quick-form textarea {
            padding: 10px 14px;
            border: 2px solid #dfe6e9;
            border-radius: 8px;
            font-size: 0.95rem;
            transition: all 0.3s ease;
            font-family: inherit;
        }
        .quick-form input:focus, .quick-form select:focus, .quick-form textarea:focus {
            outline: none;
            border-color: #00b894;
            box-shadow: 0 0 0 3px rgba(0,184,148,0.1);
        }
        .quick-form textarea {
            width: 100%;
            min-height: 38px;
            height: 38px;
            resize: vertical;
            line-height: 1.4;
        }
        .quick-form input[type="text"].title-input {
            flex: 1;
            min-width: 300px;
        }
        .quick-info {
            margin-top: 12px;
            padding: 12px 15px;
            background: linear-gradient(135deg, rgba(102,126,234,0.1), rgba(118,75,162,0.1));
            border-radius: 8px;
            font-size: 0.85rem;
            color: #2d3436;
            border-left: 4px solid #667eea;
        }
        
        .alert {
            padding: 15px 20px;
            border-radius: 12px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            animation: slideIn 0.4s ease;
        }
        .alert.success { background: linear-gradient(135deg, #00b894, #00cec9); color: white; }
        .alert.error { background: linear-gradient(135deg, #d63031, #e84393); color: white; }
        @keyframes slideIn {
            from { opacity: 0; transform: translateX(-20px); }
            to { opacity: 1; transform: translateX(0); }
        }
        .empty-state { text-align: center; padding: 60px 20px; color: #636e72; }
        .empty-state i { font-size: 4rem; margin-bottom: 20px; color: #ddd; }
        .filename-suggestion {
            background: linear-gradient(135deg, #f8f9fa, #e9ecef);
            border: 2px solid #e9ecef;
            border-radius: 8px;
            padding: 10px 12px;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 0.85rem;
            text-align: left;
            display: flex;
            align-items: center;
            gap: 8px;
            color: #2d3436;
        }
        .filename-suggestion:hover {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.3);
        }
        .filename-suggestion i { font-size: 0.8rem; opacity: 0.8; }
        #customFilename:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.2);
        }
        .months-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            gap: 12px;
        }
        .month-checkbox {
            display: none;
        }
        .month-label {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 16px;
            background: white;
            border: 2px solid #e9ecef;
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.3s ease;
            font-weight: 500;
        }
        .month-label:hover {
            border-color: #f39c12;
            background: #fff9e6;
            transform: translateY(-2px);
        }
        .month-checkbox:checked + .month-label {
            background: linear-gradient(135deg, #f39c12, #e67e22);
            color: white;
            border-color: #f39c12;
            box-shadow: 0 4px 12px rgba(243, 156, 18, 0.3);
        }
        .month-checkbox:checked + .month-label i {
            color: white;
        }
        .month-label i {
            color: #f39c12;
            font-size: 1.1rem;
        }
        
        /* Export Modal Styles */
        .export-field-label {
            transition: all 0.3s ease;
        }
        .export-field-label:hover {
            transform: translateY(-2px);
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        
        @media (max-width: 768px) {
            .container { padding: 15px; }
            .control-grid { grid-template-columns: 1fr; }
            .btn-group { flex-direction: column; }
            .lecture-header { flex-direction: column; align-items: flex-start; }
            .lecture-controls { align-self: flex-end; }
            .quick-edit-tabs { flex-wrap: wrap; }
            .tab-btn { padding: 8px 12px; font-size: 0.85rem; }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <a href="index.php" class="back-btn">
                <i class="fas fa-arrow-left"></i> Quay lại chọn khối
            </a>
            <h1><i class="fas fa-graduation-cap"></i> Quản lý Bài giảng Khối <?=$khoi?></h1>
            <div class="auto-dateversion-badge">
                <i class="fas fa-calendar-check"></i>
                <span>WEB SỬ DỤNG TỐT NHẤT Ở CHẾ ĐỘ MÁY TÍNH</span>
            </div>
        </div>

        <div id="exportModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; backdrop-filter: blur(5px); overflow-y: auto;">
            <div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); background: white; border-radius: 20px; padding: 32px; max-width: 700px; width: 90%; box-shadow: 0 20px 40px rgba(0,0,0,0.2); max-height: 90vh; overflow-y: auto;">
                <div style="text-align: center; margin-bottom: 24px;">
                    <div style="width: 60px; height: 60px; background: linear-gradient(135deg, #00b894, #00cec9); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 16px;">
                        <i class="fas fa-download" style="color: white; font-size: 1.8rem;"></i>
                    </div>
                    <h2 style="color: #2d3436; font-size: 1.4rem; margin-bottom: 8px;">Xuất file JSON</h2>
                    <p style="color: #636e72; font-size: 0.95rem;">Chọn chế độ xuất và tên file</p>
                </div>
                
                <!-- Export Mode Selection -->
                <div style="margin-bottom: 25px;">
                    <label style="font-weight: 600; color: #2d3436; margin-bottom: 12px; display: block;">
                        <i class="fas fa-cog"></i> Chế độ xuất:
                    </label>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                        <label style="display: flex; align-items: center; gap: 10px; padding: 15px; background: linear-gradient(135deg, #00b894, #00cec9); color: white; border-radius: 12px; cursor: pointer; transition: all 0.3s ease; border: 3px solid #00b894;" id="exportModeFullLabel">
                            <input type="radio" name="exportMode" value="full" checked style="width: 18px; height: 18px; cursor: pointer;">
                            <div>
                                <div style="font-weight: 600; font-size: 1rem;">Toàn bộ</div>
                                <div style="font-size: 0.8rem; opacity: 0.9;">Xuất tất cả dữ liệu</div>
                            </div>
                        </label>
                        <label style="display: flex; align-items: center; gap: 10px; padding: 15px; background: #f8f9fa; color: #2d3436; border-radius: 12px; cursor: pointer; transition: all 0.3s ease; border: 3px solid #e9ecef;" id="exportModeCustomLabel">
                            <input type="radio" name="exportMode" value="custom" style="width: 18px; height: 18px; cursor: pointer;">
                            <div>
                                <div style="font-weight: 600; font-size: 1rem;">Tùy chỉnh</div>
                                <div style="font-size: 0.8rem; opacity: 0.7;">Chọn trường xuất</div>
                            </div>
                        </label>
                    </div>
                </div>
                
                <!-- Custom Fields Selection -->
                <div id="customFieldsSection" style="display: none; margin-bottom: 25px; padding: 20px; background: #f8f9fa; border-radius: 12px; border: 2px solid #e9ecef;">
                    <label style="font-weight: 600; color: #2d3436; margin-bottom: 15px; display: block;">
                        <i class="fas fa-list-check"></i> Chọn các trường muốn xuất:
                    </label>
                    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 10px;">
                        <label class="export-field-label" style="display: flex; align-items: center; gap: 8px; padding: 10px; background: white; border-radius: 8px; cursor: pointer; transition: all 0.3s ease; border: 2px solid #e9ecef;">
                            <input type="checkbox" class="export-field" value="id" checked disabled style="width: 16px; height: 16px;">
                            <span style="font-size: 0.9rem; color: #2d3436;"><strong>id</strong> (bắt buộc)</span>
                        </label>
                        <label class="export-field-label" style="display: flex; align-items: center; gap: 8px; padding: 10px; background: white; border-radius: 8px; cursor: pointer; transition: all 0.3s ease; border: 2px solid #00b894; background: linear-gradient(135deg, rgba(0,184,148,0.1), rgba(0,206,201,0.1));">
                            <input type="checkbox" class="export-field" value="index" checked style="width: 16px; height: 16px;">
                            <span style="font-size: 0.9rem;">index</span>
                        </label>
                        <label class="export-field-label" style="display: flex; align-items: center; gap: 8px; padding: 10px; background: white; border-radius: 8px; cursor: pointer; transition: all 0.3s ease; border: 2px solid #00b894; background: linear-gradient(135deg, rgba(0,184,148,0.1), rgba(0,206,201,0.1));">
                            <input type="checkbox" class="export-field" value="title" checked style="width: 16px; height: 16px;">
                            <span style="font-size: 0.9rem;">title</span>
                        </label>
                        <label class="export-field-label" style="display: flex; align-items: center; gap: 8px; padding: 10px; background: white; border-radius: 8px; cursor: pointer; transition: all 0.3s ease; border: 2px solid #00b894; background: linear-gradient(135deg, rgba(0,184,148,0.1), rgba(0,206,201,0.1));">
                            <input type="checkbox" class="export-field" value="content" checked style="width: 16px; height: 16px;">
                            <span style="font-size: 0.9rem;">content</span>
                        </label>
                        <label class="export-field-label" style="display: flex; align-items: center; gap: 8px; padding: 10px; background: white; border-radius: 8px; cursor: pointer; transition: all 0.3s ease; border: 2px solid #00b894; background: linear-gradient(135deg, rgba(0,184,148,0.1), rgba(0,206,201,0.1));">
                            <input type="checkbox" class="export-field" value="content.files" checked style="width: 16px; height: 16px;">
                            <span style="font-size: 0.9rem;">content.files</span>
                        </label>
                        <label class="export-field-label" style="display: flex; align-items: center; gap: 8px; padding: 10px; background: white; border-radius: 8px; cursor: pointer; transition: all 0.3s ease; border: 2px solid #00b894; background: linear-gradient(135deg, rgba(0,184,148,0.1), rgba(0,206,201,0.1));">
                            <input type="checkbox" class="export-field" value="content.dateVersion" checked style="width: 16px; height: 16px;">
                            <span style="font-size: 0.9rem;">content.dateVersion</span>
                        </label>
                        <label class="export-field-label" style="display: flex; align-items: center; gap: 8px; padding: 10px; background: white; border-radius: 8px; cursor: pointer; transition: all 0.3s ease; border: 2px solid #00b894; background: linear-gradient(135deg, rgba(0,184,148,0.1), rgba(0,206,201,0.1));">
                            <input type="checkbox" class="export-field" value="original_month" checked style="width: 16px; height: 16px;">
                            <span style="font-size: 0.9rem;">original_month</span>
                        </label>
                        <label class="export-field-label" style="display: flex; align-items: center; gap: 8px; padding: 10px; background: white; border-radius: 8px; cursor: pointer; transition: all 0.3s ease; border: 2px solid #00b894; background: linear-gradient(135deg, rgba(0,184,148,0.1), rgba(0,206,201,0.1));">
                            <input type="checkbox" class="export-field" value="week" checked style="width: 16px; height: 16px;">
                            <span style="font-size: 0.9rem;">week</span>
                        </label>
                        <label class="export-field-label" style="display: flex; align-items: center; gap: 8px; padding: 10px; background: white; border-radius: 8px; cursor: pointer; transition: all 0.3s ease; border: 2px solid #00b894; background: linear-gradient(135deg, rgba(0,184,148,0.1), rgba(0,206,201,0.1));">
                            <input type="checkbox" class="export-field" value="lectureVersion" checked style="width: 16px; height: 16px;">
                            <span style="font-size: 0.9rem;">lectureVersion</span>
                        </label>
                        <label class="export-field-label" style="display: flex; align-items: center; gap: 8px; padding: 10px; background: white; border-radius: 8px; cursor: pointer; transition: all 0.3s ease; border: 2px solid #00b894; background: linear-gradient(135deg, rgba(0,184,148,0.1), rgba(0,206,201,0.1));">
                            <input type="checkbox" class="export-field" value="description" checked style="width: 16px; height: 16px;">
                            <span style="font-size: 0.9rem;">description</span>
                        </label>
                        <label class="export-field-label" style="display: flex; align-items: center; gap: 8px; padding: 10px; background: white; border-radius: 8px; cursor: pointer; transition: all 0.3s ease; border: 2px solid #00b894; background: linear-gradient(135deg, rgba(0,184,148,0.1), rgba(0,206,201,0.1));">
                            <input type="checkbox" class="export-field" value="visible_in_months" checked style="width: 16px; height: 16px;">
                            <span style="font-size: 0.9rem;">visible_in_months</span>
                        </label>
                    </div>
                    <div style="margin-top: 15px; display: flex; gap: 10px;">
                        <button onclick="selectAllFields()" class="btn btn-secondary" style="padding: 8px 16px; font-size: 0.85rem;">
                            <i class="fas fa-check-double"></i> Chọn tất cả
                        </button>
                        <button onclick="deselectAllFields()" class="btn btn-secondary" style="padding: 8px 16px; font-size: 0.85rem;">
                            <i class="fas fa-times"></i> Bỏ chọn tất cả
                        </button>
                    </div>
                </div>
                
                <!-- Filename Input -->
                <div style="display: flex; flex-direction: column; gap: 15px; margin-bottom: 25px;">
                    <label style="font-weight: 600; color: #2d3436;">
                        <i class="fas fa-file-signature"></i> Tên file:
                    </label>
                    <input type="text" id="customFilename" placeholder="Nhập tên file (tùy chọn)" style="padding: 14px 18px; border: 2px solid #e9ecef; border-radius: 10px; font-size: 0.95rem; background: #f8f9fa; transition: all 0.3s ease;">
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                        <div class="filename-suggestion" onclick="setFilename('khoi_<?=$khoi?>_bai_giang')">
                            <i class="fas fa-file-alt"></i> khoi_<?=$khoi?>_bai_giang
                        </div>

                         <div class="filename-suggestion" onclick="setFilename('structure')">
                            <i class="fas fa-file-alt"></i>structure
                        </div>

                        <div class="filename-suggestion" onclick="setFilename('DVO_AKA_CACTUS')">
                            <i class="fas fa-file-alt"></i>DVO_AKA_CACTUS
                        </div>


                        <div class="filename-suggestion" onclick="setFilename('backup_khoi_<?=$khoi?>_<?=date('Y-m-d')?>')">
                            <i class="fas fa-file-alt"></i> backup_khoi_<?=$khoi?>_<?=date('Y-m-d')?>
                        </div>
                    </div>
                </div>
                
                <div style="display: flex; justify-content: flex-end; gap: 12px;">
                    <button onclick="closeExportModal()" class="btn btn-secondary">
                        <i class="fas fa-times"></i> Hủy
                    </button>
                    <button onclick="exportWithCustomName()" class="btn btn-primary">
                        <i class="fas fa-download"></i> Xuất file
                    </button>
                </div>
            </div>
        </div>

        <?php if ($msg): ?>
            <div class="alert <?= $msg === 'error' || $msg === 'delete_error' || $msg === 'not_found' || $msg === 'clean_error' || $msg === 'bulk_visible_empty' ? 'error' : 'success' ?>">
                <i class="fas fa-<?= $msg === 'error' || $msg === 'delete_error' || $msg === 'not_found' || $msg === 'clean_error' || $msg === 'bulk_visible_empty' ? 'exclamation-triangle' : 'check-circle' ?>"></i>
                <?php
                $messages = [
                    'added' => 'Đã thêm bài giảng mới!',
                    'updated' => 'Đã cập nhật bài giảng! (dateVersion tự động cập nhật)',
                    'deleted' => 'Đã xóa bài giảng!',
                    'month_updated' => 'Đã cập nhật tháng! (dateVersion tự động cập nhật)',
                    'week_updated' => 'Đã cập nhật tuần! (dateVersion tự động cập nhật)',
                    'index_updated' => 'Đã cập nhật vị trí! (dateVersion tự động cập nhật)',
                    'title_updated' => 'Đã cập nhật tên! (dateVersion tự động cập nhật)',
                    'description_updated' => 'Đã cập nhật mô tả! (dateVersion tự động cập nhật)',
                    'visible_updated' => 'Đã cập nhật hiển thị thêm ở các tháng khác! (dateVersion tự động cập nhật)',
                    'bulk_visible_updated' => 'Đã cập nhật visible_in_months cho TẤT CẢ bài giảng! (dateVersion tự động cập nhật)',
                    'bulk_visible_empty' => 'Vui lòng nhập các tháng (VD: 8,9,10)!',
                    'visible_reset' => 'Đã reset visible_in_months về như cũ! (dateVersion tự động cập nhật)',
                    'cleaned' => 'Đã làm sạch file JSON!',
                    'error' => 'Có lỗi xảy ra!',
                    'delete_error' => 'Lỗi khi xóa!',
                    'not_found' => 'Không tìm thấy!',
                    'clean_error' => 'Lỗi khi làm sạch file!'
                ];
                echo $messages[$msg] ?? 'Thông báo!';
                ?>
            </div>
        <?php endif; ?>

        <div class="controls">
            <h3><i class="fas fa-filter"></i> Bộ lọc và sắp xếp</h3>
            
            <form method="get">
                <input type="hidden" name="khoi" value="<?=$khoi?>">
                <div class="control-grid">
                    <div class="form-group">
                        <label for="sort"><i class="fas fa-sort"></i> Sắp xếp theo:</label>
                        <select id="sort" name="sort" onchange="this.form.submit()">
                            <option value="index" <?= $sortBy === 'index' ? 'selected' : '' ?>>Index</option>
                            <option value="month" <?= $sortBy === 'month' ? 'selected' : '' ?>>Tháng</option>
                            <option value="week" <?= $sortBy === 'week' ? 'selected' : '' ?>>Tuần</option>
                            <option value="date" <?= $sortBy === 'date' ? 'selected' : '' ?>>Ngày cập nhật</option>
                            <option value="title" <?= $sortBy === 'title' ? 'selected' : '' ?>>Tiêu đề</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="filter_month"><i class="fas fa-calendar"></i> Lọc tháng:</label>
                        <select id="filter_month" name="filter_month" onchange="this.form.submit()">
                            <option value="0">Tất cả</option>
                            <?php foreach($monthCounts as $m => $count): ?>
                                <option value="<?=$m?>" <?= $filterMonth == $m ? 'selected' : '' ?>>
                                    <?= getMonthName($m) ?> (<?=$count?> bài)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="filter_week"><i class="fas fa-calendar-week"></i> Lọc tuần:</label>
                        <select id="filter_week" name="filter_week" onchange="this.form.submit()">
                            <option value="0">Tất cả</option>
                            <?php foreach($weekCounts as $w => $count): ?>
                                <option value="<?=$w?>" <?= $filterWeek == $w ? 'selected' : '' ?>>
                                    Tuần <?=$w?> (<?=$count?> bài)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="search"><i class="fas fa-search"></i> Tìm kiếm:</label>
                        <input type="text" id="search" name="search" value="<?=htmlspecialchars($searchText)?>" placeholder="Tìm tiêu đề/mô tả..." onkeyup="if(event.keyCode==13)this.form.submit()">
                    </div>
                </div>
                
                <div class="btn-group" style="margin-top: 20px;">
                    <a href="add.php?khoi=<?=$khoi?>" class="btn btn-primary">
                        <i class="fas fa-plus-circle"></i> Thêm bài giảng mới
                    </a>
                    <button type="button" onclick="showExportModal()" class="btn btn-primary">
                        <i class="fas fa-download"></i> Xuất file JSON
                    </button>
                                        <button type="button" onclick="resetFilters()" class="btn btn-secondary">
                        <i class="fas fa-redo"></i> Làm mới bộ lọc
                    </button>
                    <a href="?khoi=<?=$khoi?>&clean=1" onclick="return confirm('Xác nhận làm sạch file JSON? (Chỉ giữ khoi và structure)')" class="btn btn-secondary">
                        <i class="fas fa-broom"></i> Làm sạch file
                    </a>
                </div>
            </form>
            
            <div style="margin-top: 30px; padding-top: 30px; border-top: 2px solid rgba(255,255,255,0.25);">
                <h4 style="color: white; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; font-size: 1.15rem;">
                    <i class="fas fa-layer-group"></i>
                    <span>Cập nhật hàng loạt <code style="background: rgba(255,255,255,0.2); padding: 3px 8px; border-radius: 5px; font-size: 0.9em;">visible_in_months</code></span>
                </h4>
                
                <form method="post">
                    <div style="background: rgba(255,255,255,0.1); border-radius: 15px; padding: 25px; border: 1px solid rgba(255,255,255,0.2);">
                        <div class="form-group" style="margin-bottom: 20px;">
                            <label style="color: rgba(255,255,255,0.95); font-size: 1rem; margin-bottom: 10px; display: flex; align-items: center; gap: 8px;">
                                <i class="fas fa-calendar-check"></i>
                                <strong>Các tháng hiển thị cho TẤT CẢ bài giảng:</strong>
                            </label>
                            <input type="text"
                                   name="bulk_visible_months"
                                   placeholder="Ví dụ: 8,9,10"
                                   style="padding: 14px 18px; border: 2px solid rgba(255,255,255,0.3); border-radius: 12px; background: rgba(255,255,255,0.95); color: #333; font-size: 1rem; width: 100%; transition: all 0.3s ease;"
                                   onfocus="this.style.borderColor='#00b894'; this.style.background='white';"
                                   onblur="this.style.borderColor='rgba(255,255,255,0.3)'; this.style.background='rgba(255,255,255,0.95)';">
                            
                            <div style="background: rgba(102,126,234,0.15); border-left: 4px solid #667eea; border-radius: 8px; padding: 12px 15px; margin-top: 12px;">
                                <small style="color: rgba(255,255,255,0.9); display: flex; align-items: flex-start; gap: 8px; line-height: 1.5;">
                                    <i class="fas fa-info-circle" style="margin-top: 2px;"></i>
                                    <span>
                                        <strong>Hướng dẫn:</strong> Nhập các số tháng từ 1-12, phân cách bằng dấu phẩy.<br>
                                        <strong>Ví dụ:</strong> <code style="background: rgba(255,255,255,0.2); padding: 2px 6px; border-radius: 4px;">8,9,10</code> → Tất cả bài sẽ có <code style="background: rgba(255,255,255,0.2); padding: 2px 6px; border-radius: 4px;">"visible_in_months": [8,9,10]</code><br>
                                        <strong style="color: #ffffffff;">✨ dateVersion sẽ tự động cập nhật cho TẤT CẢ bài!</strong>
                                    </span>
                                </small>
                            </div>
                        </div>
                        
                        <div style="display: flex; gap: 12px; justify-content: flex-end; flex-wrap: wrap;">
                            <button type="submit" name="bulk_update_visible_months" class="btn btn-primary" style="padding: 12px 24px; font-size: 1rem;">
                                <i class="fas fa-check-double"></i> Áp dụng cho tất cả
                            </button>
                            <a href="upload_json.php?khoi=<?=$khoi?>" class="btn btn-primary">
                                <i class="fas fa-upload"></i> Upload/Thay đổi JSON
                            </a>
                            <button type="submit" name="reset_visible_months" class="btn" style="background: linear-gradient(135deg, #e17055, #d63031); color: white; padding: 12px 24px; font-size: 1rem;"
                                    onclick="return confirm('⚠️ Xác nhận xóa visible_in_months khỏi TẤT CẢ bài giảng?\n\nSau khi reset, tất cả bài sẽ không có trường visible_in_months.\n\n✨ dateVersion sẽ tự động cập nhật cho TẤT CẢ bài!')">
                                <i class="fas fa-undo"></i> Reset về như cũ
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="main-content">
            <div class="content-header">
                <h2 class="content-title">
                    <i class="fas fa-list-ul"></i>
                    <span>Danh sách bài giảng (<?=$filteredCount?>/<?=$totalLectures?>)</span>
                </h2>
            </div>

            <?php if (empty($filteredLectures)): ?>
                <div class="empty-state">
                    <i class="fas fa-search"></i>
                    <h3>Không tìm thấy bài giảng nào!</h3>
                    <p style="margin-top: 10px;">Thử thay đổi bộ lọc hoặc thêm bài mới.</p>
                </div>
            <?php else: ?>
                <?php foreach ($filteredLectures as $lecture): ?>
                    <div class="lecture-item" data-lecture-id="<?=$lecture['id']?>">
                        <div class="lecture-header">
                            <div>
                                <h3 class="lecture-title">
                                    <span class="lecture-index"><?=$lecture['index'] ?? 'N/A'?></span>
                                    <?=htmlspecialchars($lecture['title'])?>
                                </h3>
                                <div class="lecture-badges">
                                    <span class="badge badge-week">
                                        Tuần <?=$lecture['week'] ?? '1'?>
                                    </span>
                                    <span class="badge badge-month">
                                        <?= getMonthName($lecture['original_month'] ?? $defaultMonth) ?>
                                    </span>
                                    <?php if (isset($lecture['content']['dateVersion'])): ?>
                                        <span class="badge badge-date">
                                            Cập nhật: <?=$lecture['content']['dateVersion']?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="lecture-controls">
                                <button onclick="toggleQuickEdit('<?=$lecture['id']?>')" class="control-btn month">
                                    <i class="fas fa-cog"></i> Chỉnh sửa nhanh
                                </button>

                                <a href="edit.php?khoi=<?=$khoi?>&id=<?=$lecture['id']?>" class="control-btn edit">
                                    <i class="fas fa-edit"></i> Chỉnh sửa đầy đủ
                                </a>

                                <button onclick="deleteConfirm('<?=$lecture['id']?>', '<?=addslashes(htmlspecialchars($lecture['title']))?>')" class="control-btn delete">
                                    <i class="fas fa-trash"></i> Xóa
                                </button>
                            </div>
                        </div>

                        <div class="quick-edit-menu" id="quickEdit-<?=$lecture['id']?>">
                            <div class="quick-edit-tabs">
                                <button class="tab-btn active" onclick="switchTab('<?=$lecture['id']?>', 'index')">
                                    <i class="fas fa-sort-numeric-up"></i> Vị trí
                                </button>
                                <button class="tab-btn" onclick="switchTab('<?=$lecture['id']?>', 'month')">
                                    <i class="fas fa-calendar"></i> Tháng & Tuần
                                </button>
                                <button class="tab-btn" onclick="switchTab('<?=$lecture['id']?>', 'title')">
                                    <i class="fas fa-heading"></i> Tên & Mô tả
                                </button>
                                <button class="tab-btn" onclick="switchTab('<?=$lecture['id']?>', 'visible')">
                                    <i class="fas fa-calendar-plus"></i> Hiển thị thêm
                                </button>
                            </div>

                            <!-- Tab Index -->
                            <div class="tab-content active" id="tab-index-<?=$lecture['id']?>">
                                <form method="post" class="quick-form">
                                    <input type="hidden" name="lecture_id" value="<?=$lecture['id']?>">
                                    <label>
                                        <i class="fas fa-sort-numeric-up"></i> Vị trí mới:
                                    </label>
                                    <input type="number"
                                           name="new_index"
                                           min="1"
                                           max="<?=$totalLectures?>"
                                           value="<?=$lecture['index']?>"
                                           style="width: 100px; font-weight: 600;"
                                           required>
                                    <span style="color: #636e72; font-size: 0.9rem;">
                                        Hiện tại: <strong style="color: #00b894;"><?=$lecture['index']?></strong> / <?=$totalLectures?>
                                    </span>
                                    <button type="submit" name="update_index" class="btn btn-primary" style="padding: 10px 18px;">
                                        <i class="fas fa-save"></i> Lưu
                                    </button>
                                    <button type="button" onclick="toggleQuickEdit('<?=$lecture['id']?>')" class="btn btn-secondary" style="padding: 10px 18px;">
                                        <i class="fas fa-times"></i> Đóng
                                    </button>
                                </form>
                                <div class="quick-info">
                                    <i class="fas fa-info-circle"></i> Tự động sắp xếp: Các bài giảng khác sẽ tự động được đẩy lên/xuống để tránh trùng lặp index. <strong style="color: #00b894;">✨ dateVersion tự động cập nhật!</strong>
                                </div>
                            </div>

                            <!-- Tab Month & Week -->
                            <div class="tab-content" id="tab-month-<?=$lecture['id']?>">
                                <div style="display: grid; grid-template-columns: auto 1fr auto auto; gap: 15px; align-items: center;">
                                    <form method="post" style="display: contents;">
                                        <input type="hidden" name="lecture_id" value="<?=$lecture['id']?>">
                                        
                                        <label style="font-weight: 600; color: #2d3436;">
                                            <i class="fas fa-calendar"></i> Tháng:
                                        </label>
                                        <select name="new_month" style="padding: 10px 14px; border: 2px solid #dfe6e9; border-radius: 8px; font-size: 0.95rem; grid-column: 2 / 5; border-color: #00b894;">
                                            <?php foreach($months as $num => $name): ?>
                                                <option value="<?=$num?>" <?=($lecture['original_month'] ?? $defaultMonth) == $num ? 'selected' : ''?>>
                                                    <?=$name?> <?=isset($monthCounts[$num]) ? '('.$monthCounts[$num].' bài)' : ''?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        
                                        <label style="font-weight: 600; color: #2d3436;">
                                            <i class="fas fa-calendar-week"></i> Tuần:
                                        </label>
                                        <input type="number"
                                               name="new_week"
                                               min="1"
                                               max="52"
                                               value="<?=$lecture['week']?>"
                                               style="padding: 10px 14px; border: 2px solid #dfe6e9; border-radius: 8px; font-size: 0.95rem; width: 100px;"
                                               required>
                                        
                                        <button type="submit" name="update_month_week" class="btn btn-primary" style="padding: 10px 18px; white-space: nowrap;">
                                            <i class="fas fa-save"></i> Lưu
                                        </button>
                                        <button type="button" onclick="toggleQuickEdit('<?=$lecture['id']?>')" class="btn btn-secondary" style="padding: 10px 18px; white-space: nowrap;">
                                            <i class="fas fa-times"></i> Đóng
                                        </button>
                                    </form>
                                </div>
                                <div class="quick-info">
                                    <i class="fas fa-magic"></i> <strong style="color: #00b894;">✨ dateVersion sẽ tự động cập nhật khi bạn lưu!</strong>
                                </div>
                            </div>

                            <!-- Tab Title & Description -->
                            <div class="tab-content" id="tab-title-<?=$lecture['id']?>">
                                <div style="display: grid; grid-template-columns: auto 1fr auto auto; gap: 15px; align-items: center;">
                                    <form method="post" style="display: contents;">
                                        <input type="hidden" name="lecture_id" value="<?=$lecture['id']?>">
                                        
                                        <label style="font-weight: 600; color: #2d3436;">
                                            <i class="fas fa-heading"></i> Tên:
                                        </label>
                                        <input type="text"
                                               name="new_title"
                                               value="<?=htmlspecialchars($lecture['title'])?>"
                                               placeholder="Nhập tên bài giảng..."
                                               style="padding: 10px 14px; border: 2px solid #dfe6e9; border-radius: 8px; font-size: 0.95rem; grid-column: 2 / 5;"
                                               required>
                                        
                                        <label style="font-weight: 600; color: #2d3436;">
                                            <i class="fas fa-align-left"></i> Mô tả:
                                        </label>
                                        <input type="text"
                                               name="new_description"
                                               value="<?=htmlspecialchars($lecture['description'] ?? '')?>"
                                               placeholder="Nhập mô tả chi tiết..."
                                               style="padding: 10px 14px; border: 2px solid #dfe6e9; border-radius: 8px; font-size: 0.95rem;">
                                        
                                        <button type="submit" name="update_title_description" class="btn btn-primary" style="padding: 10px 18px; white-space: nowrap;">
                                            <i class="fas fa-save"></i> Lưu
                                        </button>
                                        <button type="button" onclick="toggleQuickEdit('<?=$lecture['id']?>')" class="btn btn-secondary" style="padding: 10px 18px; white-space: nowrap;">
                                            <i class="fas fa-times"></i> Đóng
                                        </button>
                                    </form>
                                </div>
                                <div class="quick-info">
                                    <i class="fas fa-magic"></i> <strong style="color: #00b894;">✨ dateVersion sẽ tự động cập nhật khi bạn lưu!</strong>
                                </div>
                            </div>

                            <!-- Tab Visible Months -->
                            <div class="tab-content" id="tab-visible-<?=$lecture['id']?>">
                                <form method="post" class="quick-form" style="display: block;">
                                    <input type="hidden" name="lecture_id" value="<?=$lecture['id']?>">
                                    <div class="months-grid">
                                        <?php for($m = 1; $m <= 12; $m++): ?>
                                        <div>
                                            <input type="checkbox"
                                                   class="month-checkbox"
                                                   id="quick_month_<?=$lecture['id']?>_<?=$m?>"
                                                   name="visible_months[]"
                                                   value="<?=$m?>"
                                                   <?= in_array($m, $lecture["visible_in_months"] ?? [$lecture["original_month"] ?? $defaultMonth]) ? 'checked' : '' ?>>
                                            <label for="quick_month_<?=$lecture['id']?>_<?=$m?>" class="month-label">
                                                <i class="fas fa-check-circle"></i>
                                                <span><?= getMonthName($m) ?></span>
                                            </label>
                                        </div>
                                        <?php endfor; ?>
                                    </div>
                                    <div style="display: flex; gap: 15px; justify-content: flex-end; margin-top: 20px;">
                                        <button type="submit" name="update_visible_months" class="btn btn-primary">
                                            <i class="fas fa-save"></i> Lưu
                                        </button>
                                        <button type="button" onclick="toggleQuickEdit('<?=$lecture['id']?>')" class="btn btn-secondary">
                                            <i class="fas fa-times"></i> Đóng
                                        </button>
                                    </div>
                                </form>
                                <div class="quick-info">
                                    <i class="fas fa-info-circle"></i> Chọn các tháng bổ sung mà bạn muốn bài giảng này xuất hiện. Tháng gốc sẽ tự động được bao gồm. <strong style="color: #00b894;">✨ dateVersion tự động cập nhật!</strong>
                                </div>
                            </div>
                        </div>

                        <?php if (!empty($lecture['description'])): ?>
                            <div class="lecture-description">
                                <i class="fas fa-info-circle"></i>
                                <?=htmlspecialchars($lecture['description'])?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <script>
        function toggleQuickEdit(lectureId) {
            const menu = document.getElementById('quickEdit-' + lectureId);
            const isActive = menu.classList.contains('active');
            
            document.querySelectorAll('.quick-edit-menu').forEach(m => {
                m.classList.remove('active');
            });
            
            if (!isActive) {
                menu.classList.add('active');
                const activeTab = menu.querySelector('.tab-content.active');
                const firstInput = activeTab.querySelector('input, select, textarea');
                if (firstInput) {
                    setTimeout(() => {
                        firstInput.focus();
                        if (firstInput.type === 'number' || firstInput.type === 'text') {
                            firstInput.select();
                        }
                    }, 100);
                }
            }
        }

        function switchTab(lectureId, tabName) {
            const menu = document.getElementById('quickEdit-' + lectureId);
            
            menu.querySelectorAll('.tab-btn').forEach(btn => {
                btn.classList.remove('active');
            });
            
            const tabIndex = {
                'index': 1,
                'month': 2,
                'title': 3,
                'visible': 4
            };
            
            menu.querySelector(`.tab-btn:nth-child(${tabIndex[tabName]})`).classList.add('active');
            
            menu.querySelectorAll('.tab-content').forEach(content => {
                content.classList.remove('active');
            });
            
            document.getElementById(`tab-${tabName}-${lectureId}`).classList.add('active');
            
            const activeTab = document.getElementById(`tab-${tabName}-${lectureId}`);
            const firstInput = activeTab.querySelector('input[type="text"], input[type="number"], textarea, select');
            if (firstInput) {
                setTimeout(() => {
                    firstInput.focus();
                    if (firstInput.type === 'text' || firstInput.type === 'number') {
                        firstInput.select();
                    }
                }, 100);
            }
        }

        document.addEventListener('click', function(e) {
            if (!e.target.closest('.quick-edit-menu') && !e.target.closest('.control-btn.month')) {
                document.querySelectorAll('.quick-edit-menu').forEach(m => {
                    m.classList.remove('active');
                });
            }
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                document.querySelectorAll('.quick-edit-menu').forEach(m => {
                    m.classList.remove('active');
                });
            }
        });

        function deleteConfirm(lectureId, lectureTitle) {
            if (confirm('Bạn có chắc chắn muốn xóa bài giảng:\n"' + lectureTitle + '"\n\nHành động này không thể hoàn tác!')) {
                const lectureItem = document.querySelector(`[data-lecture-id="${lectureId}"]`);
                
                if (lectureItem) {
                    lectureItem.style.transition = 'all 0.5s cubic-bezier(0.4, 0, 0.2, 1)';
                    lectureItem.style.opacity = '0';
                    lectureItem.style.transform = 'translateX(-100%) scale(0.8)';
                    lectureItem.style.maxHeight = lectureItem.offsetHeight + 'px';
                    
                    setTimeout(() => {
                        lectureItem.style.maxHeight = '0';
                        lectureItem.style.padding = '0';
                        lectureItem.style.margin = '0';
                    }, 200);
                    
                    setTimeout(() => {
                        lectureItem.remove();
                        updateLectureCount();
                        showSuccessMessage('Đã xóa bài giảng thành công!');
                    }, 700);
                }
                
                fetch(window.location.href, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: `delete_id=${encodeURIComponent(lectureId)}&delete_lecture=1`
                })
                .then(response => response.text())
                .then(data => {
                    console.log('Delete response:', data);
                })
                .catch(error => {
                    console.error('Error:', error);
                    showErrorMessage('Có lỗi xảy ra khi xóa bài giảng. Đang tải lại trang...');
                    setTimeout(() => {
                        window.location.reload();
                    }, 2000);
                });
            }
        }

        function updateLectureCount() {
            const countElement = document.querySelector('.content-title span');
            if (countElement) {
                const currentText = countElement.textContent;
                const matches = currentText.match(/\((\d+)\/(\d+)\)/);
                if (matches) {
                    const newFiltered = Math.max(0, parseInt(matches[1]) - 1);
                    const total = Math.max(0, parseInt(matches[2]) - 1);
                    countElement.textContent = `Danh sách bài giảng (${newFiltered}/${total})`;
                }
            }
        }

        function showSuccessMessage(message) {
            const alertDiv = document.createElement('div');
            alertDiv.className = 'alert success';
            alertDiv.innerHTML = `<i class="fas fa-check-circle"></i><span>${message}</span>`;
            
            const container = document.querySelector('.main-content');
            container.insertBefore(alertDiv, container.firstChild);
            
            alertDiv.style.opacity = '0';
            alertDiv.style.transform = 'translateX(-20px)';
            setTimeout(() => {
                alertDiv.style.transition = 'all 0.4s ease';
                alertDiv.style.opacity = '1';
                alertDiv.style.transform = 'translateX(0)';
            }, 10);
            
            setTimeout(() => {
                alertDiv.style.transition = 'all 0.5s ease';
                alertDiv.style.opacity = '0';
                alertDiv.style.transform = 'translateX(-20px)';
                setTimeout(() => {
                    if (alertDiv.parentNode) {
                        alertDiv.remove();
                    }
                }, 500);
            }, 4000);
        }

        function showErrorMessage(message) {
            const alertDiv = document.createElement('div');
            alertDiv.className = 'alert error';
            alertDiv.innerHTML = `<i class="fas fa-exclamation-triangle"></i><span>${message}</span>`;
            
            const container = document.querySelector('.main-content');
            container.insertBefore(alertDiv, container.firstChild);
            
            alertDiv.style.opacity = '0';
            alertDiv.style.transform = 'translateX(-20px)';
            setTimeout(() => {
                alertDiv.style.transition = 'all 0.4s ease';
                alertDiv.style.opacity = '1';
                alertDiv.style.transform = 'translateX(0)';
            }, 10);
        }

        setTimeout(() => {
            document.querySelectorAll('.alert').forEach(alert => {
                alert.style.transition = 'all 0.5s ease';
                alert.style.opacity = '0';
                alert.style.transform = 'translateX(-20px)';
                setTimeout(() => alert.remove(), 500);
            });
        }, 4000);

        document.querySelectorAll('.lecture-item').forEach((item, index) => {
            item.style.opacity = '0';
            item.style.transform = 'translateY(30px)';
            setTimeout(() => {
                item.style.transition = 'all 0.6s cubic-bezier(0.4, 0, 0.2, 1)';
                item.style.opacity = '1';
                item.style.transform = 'translateY(0)';
            }, index * 100);
        });

        function showExportModal() {
            const modal = document.getElementById('exportModal');
            modal.style.display = 'block';
            modal.style.opacity = '0';
            setTimeout(() => {
                modal.style.transition = 'opacity 0.3s ease';
                modal.style.opacity = '1';
            }, 10);
            
            setTimeout(() => {
                document.getElementById('customFilename').focus();
            }, 100);
        }

        function closeExportModal() {
            const modal = document.getElementById('exportModal');
            modal.style.transition = 'opacity 0.3s ease';
            modal.style.opacity = '0';
            setTimeout(() => {
                modal.style.display = 'none';
                document.getElementById('customFilename').value = '';
            }, 300);
        }

        function setFilename(filename) {
            document.getElementById('customFilename').value = filename;
            
            const input = document.getElementById('customFilename');
            input.style.background = 'linear-gradient(135deg, #e8f5e8, #f0f8f0)';
            input.style.borderColor = '#00b894';
            setTimeout(() => {
                input.style.background = '';
                input.style.borderColor = '#e9ecef';
            }, 1000);
        }

        function exportWithCustomName() {
            const filename = document.getElementById('customFilename').value.trim();
            const exportMode = document.querySelector('input[name="exportMode"]:checked').value;
            
            let exportUrl = `?khoi=<?=$khoi?>&export=1&export_mode=${exportMode}`;
            
            if (filename) {
                exportUrl += `&filename=${encodeURIComponent(filename)}`;
            }
            
            // Add selected fields for custom mode
            if (exportMode === 'custom') {
                const selectedFields = Array.from(document.querySelectorAll('.export-field:checked'))
                    .map(cb => cb.value);
                
                if (selectedFields.length > 0) {
                    exportUrl += `&fields=${encodeURIComponent(selectedFields.join(','))}`;
                }
            }
            
            const btn = document.querySelector('#exportModal .btn-primary');
            const originalText = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Đang xuất...';
            btn.disabled = true;
            
            window.location.href = exportUrl;
            
            setTimeout(() => {
                btn.innerHTML = originalText;
                btn.disabled = false;
                closeExportModal();
            }, 2000);
        }
        // ... toàn bộ code JS hiện tại của bạn ...

    // THÊM HÀM NÀY VÀO ĐÂY
    function resetFilters() {
        // Xóa các param khỏi URL nhưng giữ lại ?khoi=
        const url = new URL(window.location);
        url.searchParams.delete('sort');
        url.searchParams.delete('filter_month');
        url.searchParams.delete('filter_week');
        url.searchParams.delete('search');
        url.searchParams.delete('msg'); // optional: xóa luôn thông báo

        // Xóa bộ lọc lưu trong sessionStorage
        const khoi = url.searchParams.get('khoi');
        if (khoi) {
            sessionStorage.removeItem(`filters_khoi_${khoi}`);
        }

        // Reload trang với URL sạch
        window.location.href = url.toString();
    }
        document.addEventListener('click', function(e) {
            const modal = document.getElementById('exportModal');
            if (e.target === modal) {
                closeExportModal();
            }
        });

        document.getElementById('customFilename').addEventListener('input', function() {
            let value = this.value;
            const cleanValue = value.replace(/[^a-zA-Z0-9_-]/g, '_').replace(/_+/g, '_');
            
            if (cleanValue !== value) {
                this.value = cleanValue;
                this.style.borderColor = '#e17055';
                setTimeout(() => {
                    this.style.borderColor = '#e9ecef';
                }, 1000);
            }
        });

        document.addEventListener('DOMContentLoaded', function() {
            const urlParams = new URLSearchParams(window.location.search);
            const khoi = urlParams.get('khoi');
            
            if (khoi) {
                const filterState = {
                    sort: urlParams.get('sort') || '',
                    filter_month: urlParams.get('filter_month') || '0',
                    filter_week: urlParams.get('filter_week') || '0',
                    search: urlParams.get('search') || ''
                };
                
                const hasActiveFilters = Object.values(filterState).some(value => 
                    value && value !== '0' && value !== '');
                    
                if (hasActiveFilters) {
                    sessionStorage.setItem(`filters_khoi_${khoi}`, JSON.stringify(filterState));
                }
            }
            
            if (window.location.search.includes('msg=')) {
                const msg = urlParams.get('msg');
                const hasFilters = urlParams.has('sort') || urlParams.has('filter_month') || 
                                  urlParams.has('filter_week') || urlParams.has('search');
                
                if (!hasFilters && khoi && (msg === 'updated' || msg === 'deleted' || msg === 'added' || 
                    msg === 'month_updated' || msg === 'week_updated' || msg === 'index_updated' || 
                    msg === 'title_updated' || msg === 'description_updated' || msg === 'visible_updated' ||
                    msg === 'bulk_visible_updated' || msg === 'visible_reset')) {
                    const savedFilters = sessionStorage.getItem(`filters_khoi_${khoi}`);
                    if (savedFilters) {
                        try {
                            const filterState = JSON.parse(savedFilters);
                            const newUrl = new URL(window.location);
                            
                            Object.keys(filterState).forEach(key => {
                                if (filterState[key] && filterState[key] !== '0' && filterState[key] !== '') {
                                    newUrl.searchParams.set(key, filterState[key]);
                                }
                            });
                            
                            const hasValidFilters = Object.values(filterState).some(value => 
                                value && value !== '0' && value !== '');
                            
                            if (hasValidFilters) {
                                window.location.replace(newUrl.toString());
                                return;
                            }
                        } catch (e) {
                            sessionStorage.removeItem(`filters_khoi_${khoi}`);
                        }
                    }
                }
            }
            
            const selects = document.querySelectorAll('select[name="sort"], select[name="filter_month"], select[name="filter_week"]');
            selects.forEach(select => {
                select.addEventListener('change', function() {
                    if (khoi) {
                        const currentState = {
                            sort: document.querySelector('select[name="sort"]')?.value || '',
                            filter_month: document.querySelector('select[name="filter_month"]')?.value || '0',
                            filter_week: document.querySelector('select[name="filter_week"]')?.value || '0',
                            search: document.querySelector('input[name="search"]')?.value || ''
                        };
                        
                        sessionStorage.setItem(`filters_khoi_${khoi}`, JSON.stringify(currentState));
                    }
                });
            });
            
            const searchInput = document.querySelector('input[name="search"]');
            if (searchInput) {
                let searchTimeout;
                searchInput.addEventListener('input', function() {
                    clearTimeout(searchTimeout);
                    searchTimeout = setTimeout(() => {
                        if (khoi) {
                            const currentState = {
                                sort: document.querySelector('select[name="sort"]')?.value || '',
                                filter_month: document.querySelector('select[name="filter_month"]')?.value || '0',
                                filter_week: document.querySelector('select[name="filter_week"]')?.value || '0',
                                search: this.value || ''
                            };
                            
                            sessionStorage.setItem(`filters_khoi_${khoi}`, JSON.stringify(currentState));
                        }
                    }, 500);
                });
            }
            
            if (khoi) {
                for (let i = 0; i < sessionStorage.length; i++) {
                    const key = sessionStorage.key(i);
                    if (key && key.startsWith('filters_khoi_') && key !== `filters_khoi_${khoi}`) {
                        sessionStorage.removeItem(key);
                        i--;
                    }
                }
            }
        });

        const addButton = document.querySelector('a[href*="add.php"]');
        if (addButton) {
            const urlParams = new URLSearchParams(window.location.search);
            const filterMonth = urlParams.get('filter_month');
            const filterWeek = urlParams.get('filter_week');
            
            let href = addButton.getAttribute('href');
            
            if (filterMonth && filterMonth !== '0') {
                href += '&filter_month=' + filterMonth;
            }
            if (filterWeek && filterWeek !== '0') {
                href += '&filter_week=' + filterWeek;
            }
            
            addButton.setAttribute('href', href);
        }

        console.log('✅ Manager with AUTO dateVersion update loaded successfully');
        console.log('✨ dateVersion will be automatically updated on ANY change!');
        
        // Export mode toggle
        document.querySelectorAll('input[name="exportMode"]').forEach(radio => {
            radio.addEventListener('change', function() {
                const customSection = document.getElementById('customFieldsSection');
                const fullLabel = document.getElementById('exportModeFullLabel');
                const customLabel = document.getElementById('exportModeCustomLabel');
                
                if (this.value === 'custom') {
                    customSection.style.display = 'block';
                    customLabel.style.background = 'linear-gradient(135deg, #00b894, #00cec9)';
                    customLabel.style.color = 'white';
                    customLabel.style.borderColor = '#00b894';
                    fullLabel.style.background = '#f8f9fa';
                    fullLabel.style.color = '#2d3436';
                    fullLabel.style.borderColor = '#e9ecef';
                } else {
                    customSection.style.display = 'none';
                    fullLabel.style.background = 'linear-gradient(135deg, #00b894, #00cec9)';
                    fullLabel.style.color = 'white';
                    fullLabel.style.borderColor = '#00b894';
                    customLabel.style.background = '#f8f9fa';
                    customLabel.style.color = '#2d3436';
                    customLabel.style.borderColor = '#e9ecef';
                }
            });
        });
        
        // Field checkbox hover effects
        document.querySelectorAll('.export-field').forEach(checkbox => {
            const label = checkbox.closest('label');
            
            checkbox.addEventListener('change', function() {
                if (this.checked) {
                    label.style.borderColor = '#00b894';
                    label.style.background = 'linear-gradient(135deg, rgba(0,184,148,0.1), rgba(0,206,201,0.1))';
                } else {
                    label.style.borderColor = '#e9ecef';
                    label.style.background = 'white';
                }
            });
            
            // Initialize checked state
            if (checkbox.checked) {
                label.style.borderColor = '#00b894';
                label.style.background = 'linear-gradient(135deg, rgba(0,184,148,0.1), rgba(0,206,201,0.1))';
            }
        });
        
        window.selectAllFields = function() {
            document.querySelectorAll('.export-field:not(:disabled)').forEach(cb => {
                cb.checked = true;
                const label = cb.closest('label');
                label.style.borderColor = '#00b894';
                label.style.background = 'linear-gradient(135deg, rgba(0,184,148,0.1), rgba(0,206,201,0.1))';
            });
        }
        
        window.deselectAllFields = function() {
            document.querySelectorAll('.export-field:not(:disabled)').forEach(cb => {
                cb.checked = false;
                const label = cb.closest('label');
                label.style.borderColor = '#e9ecef';
                label.style.background = 'white';
            });
        }
    </script>
</body>
</html>