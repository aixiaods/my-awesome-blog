<?php
require_once 'auth.php';
require_once '../config/database.php';
requireAdmin();

$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $name = trim($_POST['name'] ?? '');
        $url = trim($_POST['api_url'] ?? '');
        $key = trim($_POST['api_key'] ?? '');
        $model = trim($_POST['model_name'] ?? '');
        if ($name && $url && $key && $model) {
            $stmt = $pdo->prepare("INSERT INTO api_providers (name, api_url, api_key, model_name) VALUES (?, ?, ?, ?)");
            $stmt->execute([$name, $url, $key, $model]);
            $msg = '添加成功';
        }
    } elseif ($action === 'activate') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->exec("UPDATE api_providers SET is_active = 0");
        $stmt = $pdo->prepare("UPDATE api_providers SET is_active = 1 WHERE id = ?");
        $stmt->execute([$id]);
        $msg = '已切换启用';
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare("DELETE FROM api_providers WHERE id = ?");
        $stmt->execute([$id]);
        $msg = '已删除';
    }
}

$providers = $pdo->query("SELECT * FROM api_providers ORDER BY is_active DESC, id ASC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>API接口管理 - 后台</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="admin-wrap">
        <?php include "nav.php"; ?>
        <main class="admin-main">
            <h1>AI 接口管理</h1>
            <?php if ($msg): ?><p class="admin-success"><?= $msg ?></p><?php endif; ?>

            <h3>已有接口</h3>
            <table class="admin-table">
                <thead><tr><th>名称</th><th>地址</th><th>模型</th><th>状态</th><th>操作</th></tr></thead>
                <tbody>
                <?php foreach ($providers as $p): ?>
                <tr>
                    <td><?= htmlspecialchars($p['name']) ?></td>
                    <td style="font-size:11px;color:#64748b;max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= htmlspecialchars($p['api_url']) ?></td>
                    <td><?= htmlspecialchars($p['model_name']) ?></td>
                    <td><?= $p['is_active'] ? '<span style="color:#10b981;font-weight:700;">启用中</span>' : '<span style="color:#64748b;">未启用</span>' ?></td>
                    <td>
                        <?php if (!$p['is_active']): ?>
                        <form method="POST" style="display:inline;">
                            <input type="hidden" name="action" value="activate">
                            <input type="hidden" name="id" value="<?= $p['id'] ?>">
                            <button type="submit" class="admin-btn-sm">启用</button>
                        </form>
                        <?php endif; ?>
                        <form method="POST" style="display:inline;">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= $p['id'] ?>">
                            <button type="submit" class="admin-btn-sm admin-btn-danger" onclick="return confirm('确定删除？')">删除</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <h3 style="margin-top:24px;">添加新接口</h3>
            <form method="POST" class="admin-form">
                <input type="hidden" name="action" value="add">
                <label>接口名称（如：DeepSeek、ChatGPT、Gemini）</label>
                <input type="text" name="name" placeholder="DeepSeek 小鲸鱼" required>
                <label>API 地址</label>
                <input type="text" name="api_url" placeholder="https://api.deepseek.com/v1/chat/completions" required>
                <label>API Key</label>
                <input type="text" name="api_key" placeholder="sk-xxxxxxxx" required>
                <label>模型名称</label>
                <input type="text" name="model_name" placeholder="deepseek-chat" required>
                <button type="submit">添加接口</button>
            </form>
        </main>
    </div>
</body>
</html>
