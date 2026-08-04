<?php
require_once '../includes/auth.php';
require_once '../config/database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$userId = getCurrentUserId();

// 头像上传
if (!empty($_FILES['avatar_file']['tmp_name'])) {
    $uploadDir = '../uploads/';
    if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

    $ext = strtolower(pathinfo($_FILES['avatar_file']['name'], PATHINFO_EXTENSION));
    $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    if (in_array($ext, $allowed) && $_FILES['avatar_file']['size'] < 2 * 1024 * 1024) {
        $filename = 'avatar_' . $userId . '_' . time() . '.' . $ext;
        $filepath = $uploadDir . $filename;

        if (move_uploaded_file($_FILES['avatar_file']['tmp_name'], $filepath)) {
            $dbPath = 'uploads/' . $filename;
            $stmt = $pdo->prepare("UPDATE users SET avatar = ? WHERE id = ?");
            $stmt->execute([$dbPath, $userId]);
        }
    }
}

// 用户名
$username = trim($_POST['username'] ?? '');
if (!empty($username) && strlen($username) >= 2) {
    $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
    $stmt->execute([$username, $userId]);
    if (!$stmt->fetch()) {
        $stmt = $pdo->prepare("UPDATE users SET username = ? WHERE id = ?");
        $stmt->execute([$username, $userId]);
        $_SESSION['username'] = $username;
    }
}

// 密码
$newPassword = $_POST['new_password'] ?? '';
if (!empty($newPassword) && strlen($newPassword) >= 6) {
    $hash = password_hash($newPassword, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
    $stmt->execute([$hash, $userId]);
}

header('Location: ../profile.php');
exit;
