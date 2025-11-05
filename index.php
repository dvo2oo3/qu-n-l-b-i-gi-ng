
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý Bài giảng</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            color: #333;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }

        .header {
            text-align: center;
            margin-bottom: 40px;
            color: white;
        }

        .header h1 {
            font-size: 2.5rem;
            margin-bottom: 10px;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.3);
        }

        .header p {
            font-size: 1.1rem;
            opacity: 0.9;
        }

        .grade-selector {
            background: white;
            border-radius: 20px;
            padding: 40px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            margin-bottom: 30px;
            backdrop-filter: blur(10px);
        }

        .grade-buttons {
            display: flex;
            gap: 20px;
            justify-content: center;
            flex-wrap: wrap;
        }

        .grade-btn {
            padding: 20px 30px;
            border: none;
            border-radius: 15px;
            font-size: 1.2rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            background: linear-gradient(135deg, #6c5ce7, #a29bfe);
            color: white;
            box-shadow: 0 5px 15px rgba(108, 92, 231, 0.3);
            text-decoration: none;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 10px;
            min-width: 150px;
        }

        .grade-btn:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 35px rgba(108, 92, 231, 0.4);
        }

        .grade-btn i {
            font-size: 2rem;
        }

        .grade-info {
            background: white;
            border-radius: 20px;
            padding: 30px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            text-align: center;
        }

        .grade-info h2 {
            color: #2d3436;
            margin-bottom: 15px;
            font-size: 1.8rem;
        }

        .grade-info p {
            color: #636e72;
            font-size: 1.1rem;
            line-height: 1.6;
        }

        @media (max-width: 768px) {
            .container {
                padding: 15px;
            }

            .header h1 {
                font-size: 2rem;
            }

            .grade-buttons {
                gap: 15px;
            }

            .grade-btn {
                padding: 18px 25px;
                font-size: 1.1rem;
                min-width: 140px;
            }

            .grade-btn i {
                font-size: 1.5rem;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><i class="fas fa-graduation-cap"></i> Hệ thống Quản lý Bài giảng</h1>
            <p>Quản lý và sắp xếp bài giảng theo từng khối lớp</p>
        </div>

        <!-- Grade Selector -->
        <div class="grade-selector">
            <div class="grade-buttons">
                <a href="manager.php?khoi=1" class="grade-btn">
                    <i class="fas fa-baby"></i>
                    <span>Khối 1</span>
                </a>
                <a href="manager.php?khoi=2" class="grade-btn">
                    <i class="fas fa-child"></i>
                    <span>Khối 2</span>
                </a>
                <a href="manager.php?khoi=3" class="grade-btn">
                    <i class="fas fa-user-friends"></i>
                    <span>Khối 3</span>
                </a>
                <a href="manager.php?khoi=4" class="grade-btn">
                    <i class="fas fa-university"></i>
                    <span>Khối 4</span>
                </a>
                <a href="manager.php?khoi=5" class="grade-btn">
                    <i class="fas fa-user-graduate"></i>
                    <span>Khối 5</span>
                </a>
            </div>
        </div>

        <!-- Info Section -->
        <div class="grade-info">
            <h2><i class="fas fa-info-circle"></i> Hướng dẫn sử dụng</h2>
            <p>Chọn khối lớp bạn muốn quản lý để xem danh sách bài giảng. Bạn có thể thêm, sửa, xóa và sắp xếp thứ tự các bài giảng một cách dễ dàng.</p>
        </div>
    </div>
</body>
</html>