<?php
require_once 'auth.php';
require_once '../config/database.php';
requireAdmin();

$tab = $_GET['tab'] ?? 'login';

if ($tab === 'login') {
    $logs = $pdo->query("SELECT sl.*, u.username FROM system_logs sl LEFT JOIN users u ON u.id = sl.user_id WHERE sl.action LIKE 'login%' ORDER BY sl.created_at DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
} elseif ($tab === 'admin') {
    $logs = $pdo->query("SELECT sl.*, u.username FROM system_logs sl LEFT JOIN users u ON u.id = sl.user_id WHERE sl.action LIKE 'admin%' ORDER BY sl.created_at DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
} else {
    $logs = $pdo->query("SELECT sl.*, u.username FROM system_logs sl LEFT JOIN users u ON u.id = sl.user_id ORDER BY sl.created_at DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>系统日志 - 后台</title><link rel="stylesheet" href="style.css"></head>
<body>
    <div class="admin-wrap">
        <?php include "nav.php"; ?>
        <main class="admin-main">
            <h1>系统日志</h1>
            <div class="agent-tabs">
                <a href="?tab=login" class="<?= $tab === 'login' ? 'active' : '' ?>">登录日志</a>
                <a href="?tab=admin" class="<?= $tab === 'admin' ? 'active' : '' ?>">管理操作</a>
                <a href="?tab=all" class="<?= $tab === 'all' ? 'active' : '' ?>">全部</a>
            </div>
            <table class="admin-table">
                <thead><tr><th>时间</th><th>用户</th><th>操作</th><th>详情</th><th>IP</th></tr></thead>
                <tbody>
                <?php foreach ($logs as $l): ?>
                <tr>
                    <td style="font-size:11px;white-space:nowrap;"><?= date('m/d H:i:s', strtotime($l['created_at'])) ?></td>
                    <td><?= htmlspecialchars($l['username'] ?? '-') ?></td>
                    <td><?= htmlspecialchars($l['action']) ?></td>
                    <td style="font-size:12px;max-width:200px;overflow:hidden;text-overflow:ellipsis;"><?= htmlspecialchars($l['detail'] ?? '') ?></td>
                    <td style="font-size:11px;color:#64748b;"><?= htmlspecialchars($l['ip'] ?? '') ?></td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($logs)): ?><tr><td colspan="5" style="color:#64748b;text-align:center;">暂无日志</td></tr><?php endif; ?>
                </tbody>
            </table>
        </main>
    </div>
</body>
</html>
