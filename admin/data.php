<?php
require_once 'auth.php';
require_once '../config/database.php';
requireAdmin();

// CSV导出
if (isset($_GET['export'])) {
    $type = $_GET['export'];
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=' . $type . '_' . date('Ymd') . '.csv');
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

    if ($type === 'users') {
        fputcsv($output, ['ID', '用户名', '邮箱', '状态', '注册时间']);
        $rows = $pdo->query("SELECT id, username, email, role, created_at FROM users WHERE role != 'admin'")->fetchAll();
        foreach ($rows as $r) fputcsv($output, $r);
    } elseif ($type === 'tasks') {
        fputcsv($output, ['ID', '用户', '目标', '任务', '类型', '日期', '状态']);
        $rows = $pdo->query("SELECT t.id, u.username, g.title as goal, t.title, t.task_type, t.scheduled_date, t.status FROM tasks t JOIN users u ON u.id=t.user_id JOIN goals g ON g.id=t.goal_id ORDER BY t.id DESC LIMIT 500")->fetchAll();
        foreach ($rows as $r) fputcsv($output, $r);
    } elseif ($type === 'goals') {
        fputcsv($output, ['ID', '用户', '目标', '类型', '连续天', '创建日期']);
        $rows = $pdo->query("SELECT g.id, u.username, g.title, g.goal_type, g.streak, g.created_date FROM goals g JOIN users u ON u.id=g.user_id ORDER BY g.id DESC")->fetchAll();
        foreach ($rows as $r) fputcsv($output, $r);
    }
    fclose($output);
    exit;
}

$goalStats = $pdo->query("SELECT g.title, g.goal_type, g.status, g.streak, u.username,
    (SELECT COUNT(*) FROM tasks WHERE goal_id = g.id) as task_count,
    (SELECT COUNT(*) FROM tasks WHERE goal_id = g.id AND status='completed') as done_count
    FROM goals g JOIN users u ON u.id = g.user_id ORDER BY g.created_at DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>数据管理 - 后台</title><link rel="stylesheet" href="style.css"></head>
<body>
    <div class="admin-wrap">
        <?php include "nav.php"; ?>
        <main class="admin-main">
            <h1>数据管理</h1>

            <div style="margin-bottom:20px;display:flex;gap:10px;">
                <a href="?export=users" class="admin-btn-sm" style="padding:8px 14px;">导出用户CSV</a>
                <a href="?export=goals" class="admin-btn-sm" style="padding:8px 14px;">导出目标CSV</a>
                <a href="?export=tasks" class="admin-btn-sm" style="padding:8px 14px;">导出任务CSV</a>
            </div>

            <h3>目标数据</h3>
            <table class="admin-table">
                <thead><tr><th>用户</th><th>目标</th><th>类型</th><th>连续天</th><th>任务</th><th>完成率</th></tr></thead>
                <tbody>
                <?php foreach ($goalStats as $g): ?>
                <tr>
                    <td><?= htmlspecialchars($g['username']) ?></td>
                    <td><?= htmlspecialchars($g['title']) ?></td>
                    <td><?= $g['goal_type'] ?? '-' ?></td>
                    <td><?= $g['streak'] ?></td>
                    <td><?= $g['done_count'] ?>/<?= $g['task_count'] ?></td>
                    <td><?= $g['task_count'] > 0 ? round($g['done_count'] / $g['task_count'] * 100) : 0 ?>%</td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </main>
    </div>
</body>
</html>
