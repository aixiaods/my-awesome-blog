<?php
session_start();

// 如果已安装，跳转首页
if (file_exists(__DIR__ . '/config/.installed')) {
    header('Location: login.php');
    exit;
}

$step = (int)($_GET['step'] ?? 1);
$error = '';
$success = '';

// 处理提交
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['step'] ?? '';

    if ($action === '1') {
        // 环境检测通过，进入第二步
        header('Location: install.php?step=2');
        exit;
    } elseif ($action === '2') {
        // 数据库配置
        $host = trim($_POST['db_host'] ?? '127.0.0.1');
        $user = trim($_POST['db_user'] ?? 'root');
        $pass = $_POST['db_pass'] ?? '';
        $name = trim($_POST['db_name'] ?? 'goal_planner');

        try {
            $pdo = new PDO("mysql:host=$host;charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `$name` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $pdo->exec("USE `$name`");

            // 保存配置到 session 供下一步使用
            $_SESSION['install_db'] = compact('host', 'user', 'pass', 'name');
            header('Location: install.php?step=3');
            exit;
        } catch (PDOException $e) {
            $error = '数据库连接失败: ' . $e->getMessage();
            $step = 2;
        }
    } elseif ($action === '3') {
        // 创建管理员
        $adminUser = trim($_POST['admin_user'] ?? 'admin');
        $adminEmail = trim($_POST['admin_email'] ?? 'admin@local.com');
        $adminPass = $_POST['admin_pass'] ?? 'admin123';

        if (strlen($adminUser) < 2 || strlen($adminPass) < 6) {
            $error = '用户名至少2位，密码至少6位';
            $step = 3;
        } else {
            $db = $_SESSION['install_db'] ?? null;
            if (!$db) { header('Location: install.php?step=2'); exit; }

            try {
                $pdo = new PDO("mysql:host={$db['host']};dbname={$db['name']};charset=utf8mb4", $db['user'], $db['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

                // 建表（所有表）
                $sql = file_get_contents(__DIR__ . '/config/schema.sql');
                $pdo->exec($sql);

                // 创建管理员
                $hash = password_hash($adminPass, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("INSERT INTO users (username, email, password, role) VALUES (?, ?, ?, 'admin')");
                $stmt->execute([$adminUser, $adminEmail, $hash]);

                // 写入配置文件
                $configContent = "<?php\n";
                $configContent .= "\$db_host = '{$db['host']}';\n";
                $configContent .= "\$db_name = '{$db['name']}';\n";
                $configContent .= "\$db_user = '{$db['user']}';\n";
                $configContent .= "\$db_pass = '{$db['pass']}';\n";
                $configContent .= "\$db_charset = 'utf8mb4';\n\n";
                $configContent .= "\$dsn = \"mysql:host=\$db_host;dbname=\$db_name;charset=\$db_charset\";\n";
                $configContent .= "\$options = [\n";
                $configContent .= "    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,\n";
                $configContent .= "    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,\n";
                $configContent .= "    PDO::ATTR_EMULATE_PREPARES => false,\n";
                $configContent .= "];\n\n";
                $configContent .= "try {\n";
                $configContent .= "    \$pdo = new PDO(\$dsn, \$db_user, \$db_pass, \$options);\n";
                $configContent .= "} catch (PDOException \$e) {\n";
                $configContent .= "    die('数据库连接失败');\n";
                $configContent .= "}\n";

                file_put_contents(__DIR__ . '/config/database.php', $configContent);
                file_put_contents(__DIR__ . '/config/.installed', date('Y-m-d H:i:s'));

                header('Location: install.php?step=4');
                exit;
            } catch (PDOException $e) {
                $error = '安装失败: ' . $e->getMessage();
                $step = 3;
            }
        }
    }
}

// 环境检测
$checks = [
    'PHP 版本 >= 7.3' => version_compare(PHP_VERSION, '7.3.0', '>='),
    'PDO MySQL 扩展' => extension_loaded('pdo_mysql'),
    'cURL 扩展' => extension_loaded('curl'),
    'mbstring 扩展' => extension_loaded('mbstring'),
    'JSON 扩展' => extension_loaded('json'),
    'OpenSSL 扩展' => extension_loaded('openssl'),
    'config 目录可写' => is_writable(__DIR__ . '/config'),
];
$allPass = !in_array(false, $checks);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>安装向导 - 目标养成系统</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: -apple-system, sans-serif; background: #0f172a; color: #e2e8f0; min-height: 100vh; display: flex; align-items: center; justify-content: center; }
        .install-box { background: #1e293b; border: 1px solid #334155; border-radius: 16px; padding: 32px; width: 100%; max-width: 480px; margin: 20px; }
        h1 { font-size: 22px; color: #fff; margin-bottom: 4px; }
        .subtitle { font-size: 13px; color: #64748b; margin-bottom: 24px; }
        .steps { display: flex; gap: 4px; margin-bottom: 24px; }
        .step-dot { flex: 1; height: 4px; border-radius: 99px; background: #334155; }
        .step-dot.active { background: #8b5cf6; }
        .step-dot.done { background: #10b981; }
        .check-list { margin-bottom: 20px; }
        .check-item { display: flex; align-items: center; gap: 8px; padding: 8px 0; font-size: 14px; border-bottom: 1px solid #1e293b; }
        .check-pass { color: #10b981; }
        .check-fail { color: #f87171; }
        label { display: block; font-size: 13px; color: #94a3b8; margin: 12px 0 4px; }
        input { width: 100%; padding: 10px 12px; border: 1px solid #334155; border-radius: 8px; background: #0f172a; color: #e2e8f0; font-size: 14px; outline: none; }
        input:focus { border-color: #8b5cf6; }
        .btn { display: block; width: 100%; padding: 12px; background: #8b5cf6; color: #fff; border: none; border-radius: 8px; font-size: 15px; font-weight: 600; cursor: pointer; margin-top: 20px; }
        .btn:hover { background: #7c3aed; }
        .btn:disabled { background: #334155; color: #64748b; cursor: not-allowed; }
        .error { background: rgba(239,68,68,0.1); color: #f87171; padding: 10px; border-radius: 8px; margin-bottom: 16px; font-size: 13px; }
        .success-box { text-align: center; padding: 20px 0; }
        .success-icon { font-size: 48px; margin-bottom: 12px; }
        .success-box h2 { color: #10b981; margin-bottom: 8px; }
        .success-box p { color: #94a3b8; font-size: 13px; margin-bottom: 16px; }
        .success-box a { color: #8b5cf6; text-decoration: none; font-weight: 600; }
    </style>
</head>
<body>
    <div class="install-box">
        <h1>目标养成系统</h1>
        <p class="subtitle">安装向导</p>

        <!-- 步骤指示器 -->
        <div class="steps">
            <div class="step-dot <?= $step >= 1 ? ($step > 1 ? 'done' : 'active') : '' ?>"></div>
            <div class="step-dot <?= $step >= 2 ? ($step > 2 ? 'done' : 'active') : '' ?>"></div>
            <div class="step-dot <?= $step >= 3 ? ($step > 3 ? 'done' : 'active') : '' ?>"></div>
            <div class="step-dot <?= $step >= 4 ? 'done' : '' ?>"></div>
        </div>

        <?php if ($error): ?><div class="error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

        <?php if ($step === 1): ?>
        <!-- 步骤1: 环境检测 -->
        <h3 style="margin-bottom:12px;font-size:15px;">环境检测</h3>
        <div class="check-list">
            <?php foreach ($checks as $name => $pass): ?>
            <div class="check-item">
                <span class="<?= $pass ? 'check-pass' : 'check-fail' ?>"><?= $pass ? '✓' : '✗' ?></span>
                <span><?= $name ?></span>
            </div>
            <?php endforeach; ?>
        </div>
        <form method="POST">
            <input type="hidden" name="step" value="1">
            <button type="submit" class="btn" <?= !$allPass ? 'disabled' : '' ?>><?= $allPass ? '下一步' : '环境不满足' ?></button>
        </form>

        <?php elseif ($step === 2): ?>
        <!-- 步骤2: 数据库配置 -->
        <h3 style="margin-bottom:12px;font-size:15px;">数据库配置</h3>
        <form method="POST">
            <input type="hidden" name="step" value="2">
            <label>数据库地址</label>
            <input type="text" name="db_host" value="127.0.0.1" required>
            <label>数据库用户名</label>
            <input type="text" name="db_user" value="root" required>
            <label>数据库密码</label>
            <input type="password" name="db_pass" value="">
            <label>数据库名称</label>
            <input type="text" name="db_name" value="goal_planner" required>
            <button type="submit" class="btn">下一步</button>
        </form>

        <?php elseif ($step === 3): ?>
        <!-- 步骤3: 管理员账号 -->
        <h3 style="margin-bottom:12px;font-size:15px;">创建管理员</h3>
        <form method="POST">
            <input type="hidden" name="step" value="3">
            <label>管理员用户名</label>
            <input type="text" name="admin_user" value="admin" required>
            <label>管理员邮箱</label>
            <input type="email" name="admin_email" value="admin@local.com" required>
            <label>管理员密码</label>
            <input type="password" name="admin_pass" value="" placeholder="至少6位" required>
            <button type="submit" class="btn">完成安装</button>
        </form>

        <?php elseif ($step === 4): ?>
        <!-- 步骤4: 完成 -->
        <div class="success-box">
            <div class="success-icon">🎉</div>
            <h2>安装完成!</h2>
            <p>系统已成功安装，你可以开始使用了。</p>
            <p><a href="login.php">进入登录页</a> | <a href="admin/login.php">进入后台</a></p>
        </div>
        <?php endif; ?>
    </div>
</body>
</html>
