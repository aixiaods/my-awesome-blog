<?php
require_once 'includes/auth.php';
require_once 'config/database.php';

if (isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Security::checkCsrf();

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

    if (empty($username) || empty($password)) {
        $error = '请填写用户名和密码';
    } elseif (!Security::checkLoginLimit($pdo, $ip)) {
        $error = '登录尝试次数过多，请15分钟后再试';
    } else {
        $stmt = $pdo->prepare("SELECT id, username, password, role FROM users WHERE (username = ? OR email = ?)");
        $stmt->execute([$username, $username]);
        $user = $stmt->fetch();

        if ($user && $user['role'] === 'banned') {
            $error = '账号已被禁用，请联系管理员';
        } elseif ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            $stmt = $pdo->prepare("INSERT INTO system_logs (user_id, action, detail, ip) VALUES (?, 'login', '用户登录', ?)");
            $stmt->execute([$user['id'], $ip]);
            header('Location: index.php');
            exit;
        } else {
            Security::logLoginFail($pdo, $ip, $username);
            $error = '用户名或密码错误';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>登录 - 目标养成</title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= time() ?>">
</head>
<body class="auth-page">
    <div class="auth-container">
        <h1>目标养成</h1>
        <h2>登录</h2>
        <?php if ($error): ?>
            <div class="error-msg"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        <form method="POST">
            <?= Security::csrfField() ?>
            <div class="form-group">
                <label for="username">用户名 / 邮箱</label>
                <input type="text" id="username" name="username" value="<?= htmlspecialchars($username ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label for="password">密码</label>
                <input type="password" id="password" name="password" required>
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%">登录</button>
        </form>
        <p class="auth-link">没有账号？<a href="register.php">去注册</a></p>
    </div>
</body>
</html>
