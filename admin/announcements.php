<?php
require_once 'auth.php';
require_once '../config/database.php';
requireAdmin();

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $title = trim($_POST['title'] ?? '');
        $content = trim($_POST['content'] ?? '');
        if ($title) {
            $pdo->prepare("INSERT INTO announcements (title, content) VALUES (?, ?)")->execute([$title, $content]);
            $msg = '公告已发布';
        }
    } elseif ($action === 'toggle') {
        $id = (int)$_POST['id'];
        $pdo->prepare("UPDATE announcements SET is_active = 1 - is_active WHERE id = ?")->execute([$id]);
        $msg = '状态已切换';
    } elseif ($action === 'delete') {
        $id = (int)$_POST['id'];
        $pdo->prepare("DELETE FROM announcements WHERE id = ?")->execute([$id]);
        $msg = '已删除';
    }
}

$announcements = $pdo->query("SELECT * FROM announcements ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>公告管理 - 后台</title><link rel="stylesheet" href="style.css"></head>
<body>
    <div class="admin-wrap">
        <?php include "nav.php"; ?>
        <main class="admin-main">
            <h1>公告管理</h1>
            <?php if ($msg): ?><p class="admin-success"><?= $msg ?></p><?php endif; ?>

            <form method="POST" class="admin-form">
                <input type="hidden" name="action" value="add">
                <label>公告标题</label>
                <input type="text" name="title" placeholder="如：系统维护通知" required>
                <label>公告内容</label>
                <textarea name="content" rows="3" placeholder="详细内容..."></textarea>
                <button type="submit">发布公告</button>
            </form>

            <h3 style="margin-top:24px;">已有公告</h3>
            <table class="admin-table">
                <thead><tr><th>标题</th><th>状态</th><th>发布时间</th><th>操作</th></tr></thead>
                <tbody>
                <?php foreach ($announcements as $a): ?>
                <tr>
                    <td><?= htmlspecialchars($a['title']) ?></td>
                    <td><?= $a['is_active'] ? '<span style="color:#10b981;">显示中</span>' : '<span style="color:#64748b;">已隐藏</span>' ?></td>
                    <td style="font-size:12px;"><?= date('m/d H:i', strtotime($a['created_at'])) ?></td>
                    <td>
                        <form method="POST" style="display:inline;"><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $a['id'] ?>"><button class="admin-btn-sm"><?= $a['is_active'] ? '隐藏' : '显示' ?></button></form>
                        <form method="POST" style="display:inline;"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $a['id'] ?>"><button class="admin-btn-sm admin-btn-danger" onclick="return confirm('确定？')">删除</button></form>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </main>
    </div>
</body>
</html>
