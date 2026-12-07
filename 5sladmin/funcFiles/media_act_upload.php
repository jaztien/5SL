<?php
require_once(dirname(__DIR__) . '/includeFiles/init.inc.php');
require_once(ADMIN_PATH . 'includeFiles/db.inc.php');
header('Content-Type: application/json; charset=utf-8');

// 1. 自訂上傳目的地（例如依年月自動建立子資料夾，方便日後管理）
$subFolder = date('Ym') . '/';
$uploadDir = '../uploadFiles/media/';
$publicUrlPrefix = '/5SL/5sladmin/uploadFiles/media/'; // 前台讀取的網址路徑

if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

if (empty($_FILES)) {
    echo json_encode(['errorMessage' => '沒有接收到任何檔案']);
    exit;
}

//$db = new DB(); // 初始化你的 PDO 資料庫連線
$allowedExts = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'zip', 'mp3', 'mp4'];
$results = [];

foreach ($_FILES as $fileInput) {
    $names = is_array($fileInput['name']) ? $fileInput['name'] : [$fileInput['name']];
    $tmpNames = is_array($fileInput['tmp_name']) ? $fileInput['tmp_name'] : [$fileInput['tmp_name']];
    $errors = is_array($fileInput['error']) ? $fileInput['error'] : [$fileInput['error']];
    $sizes = is_array($fileInput['size']) ? $fileInput['size'] : [$fileInput['size']];

    for ($i = 0; $i < count($names); $i++) {
        if ($errors[$i] !== UPLOAD_ERR_OK) {
            echo json_encode(['errorMessage' => '上傳失敗，錯誤碼：' . $errors[$i]]);
            exit;
        }

        $originalName = $names[$i];
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if (!in_array($ext, $allowedExts)) {
            echo json_encode(['errorMessage' => "不允許的檔案類型 (.{$ext})"]);
            exit;
        }

        // 2. 產生不重複的新檔名並存入自訂目錄
        $newFileName = date('YmdHis') . '_' . uniqid() . '.' . $ext;
        $targetPath = $uploadDir . $newFileName;
        $fileUrl = $publicUrlPrefix . $newFileName;

        if (move_uploaded_file($tmpNames[$i], $targetPath)) {
            /*
            // 3. 【寫入資料庫】將上傳紀錄存入你的檔案管理資料表
            DB->insert('fsl_media_files', [
                'file_orig_name' => $originalName,
                'file_save_name' => $newFileName,
                'file_url'       => $fileUrl,
                'file_ext'       => $ext,
                'file_size'      => (int)$sizes[$i],
                'created_at'     => date('Y-m-d H:i:s')
            ]);
            */
            // 4. 準備回傳給 SunEditor 的格式
            $results[] = [
                'url'  => $fileUrl,
                //'name' => $originalName,
                'name' => '上傳功能檔案',
                'size' => (int)$sizes[$i]
            ];
        } else {
            echo json_encode(['errorMessage' => '伺服器寫入檔案失敗，請確認資料夾權限']);
            exit;
        }
    }
}

echo json_encode(['result' => $results], JSON_UNESCAPED_UNICODE);
