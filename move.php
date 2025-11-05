<?php
declare(strict_types=1);
error_reporting(E_ALL);
ini_set('display_errors','1');

$khoi = isset($_GET['khoi']) ? (int)$_GET['khoi'] : 0;
$id   = $_GET['id']  ?? '';
$dir  = $_GET['dir'] ?? '';

if ($khoi < 1 || $khoi > 5) exit('Khối không hợp lệ.');
if ($id === '' || ($dir !== 'up' && $dir !== 'down')) exit('Thiếu tham số.');

// Sửa lỗi: **DIR** thành __DIR__
$file = __DIR__ . "/khoi_$khoi/structure.json";

if (!is_file($file)) exit("Không thấy file: khoi_$khoi/structure.json");

$json = file_get_contents($file);
$data = json_decode($json, true);

if (!is_array($data) || !isset($data['structure'])) exit('JSON sai cấu trúc.');

$lectures =& $data['structure'];

// tìm vị trí theo id
$pos = array_search($id, array_column($lectures, 'id'), true);
if ($pos === false) exit('Không tìm thấy bài giảng theo id.');

$last = count($lectures) - 1;

if ($dir === 'up') {
    if ($pos === 0) { 
        header("Location: manager.php?khoi=$khoi&msg=top"); 
        exit; 
    }
    [$lectures[$pos-1], $lectures[$pos]] = [$lectures[$pos], $lectures[$pos-1]];
} else { // down
    if ($pos === $last) { 
        header("Location: manager.php?khoi=$khoi&msg=bottom"); 
        exit; 
    }
    [$lectures[$pos+1], $lectures[$pos]] = [$lectures[$pos], $lectures[$pos+1]];
}

// cập nhật lại chỉ số index theo thứ tự mới
foreach ($lectures as $i => &$lec) {
    $lec['index'] = $i + 1;
}

// ghi file (có LOCK_EX để tránh ghi đè cùng lúc)
$ok = file_put_contents(
    $file,
    json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
    LOCK_EX
);

if ($ok === false) exit('Không ghi được file. Kiểm tra quyền: file 644, folder 755.');

header("Location: manager.php?khoi=$khoi&msg=moved", true, 303);
exit;