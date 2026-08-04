<?php
require_once 'auth.php';
require_once '../config/database.php';
requireAdmin();

$userCount = $pdo->query("SELECT COUNT(*) FROM users WHERE role='user'")->fetchColumn();
$goalCount = $pdo->query("SELECT COUNT(*) FROM goals")->fetchColumn();
$taskCount = $pdo->query("SELECT COUNT(*) FROM tasks")->fetchColumn();
$completedCount = $pdo->query("SELECT COUNT(*) FROM tasks WHERE status='completed'")->fetchColumn();
$todayActive = $pdo->query("SELECT COUNT(DISTINCT user_id) FROM tasks WHERE scheduled_date = '" . date('Y-m-d') . "'")->fetchColumn();
$todayCompleted = $pdo->query("SELECT COUNT(*) FROM tasks WHERE scheduled_date = '" . date('Y-m-d') . "' AND status='completed'")->fetchColumn();
$aiCalls = $pdo->query("SELECT COUNT(*) FROM agent_logs")->fetchColumn();
$aiSuccess = $pdo->query("SELECT COUNT(*) FROM agent_logs WHERE is_success=1")->fetchColumn();
$aiRate = $aiCalls > 0 ? round($aiSuccess / $aiCalls * 100) : 0;

$recentUsers = $pdo->query("SELECT u.username, MAX(t.scheduled_date) as last_date, COUNT(t.id) as task_count FROM users u JOIN tasks t ON t.user_id = u.id WHERE u.role='user' GROUP BY u.id ORDER BY last_date DESC LIMIT 8")->fetchAll(PDO::FETCH_ASSOC);
$recentDecisions = $pdo->query("SELECT am.content, am.created_at, u.username FROM agent_memory am JOIN users u ON u.id = am.user_id ORDER BY am.created_at DESC LIMIT 8")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>后台 - 磨洋工</title><link rel="stylesheet" href="style.css"></head>
<body>
    <div class="admin-wrap">
        <?php include "nav.php"; ?>
        <main class="admin-main">
            <h1>仪表盘</h1>
            <div class="admin-stats">
                <div class="admin-stat"><span class="as-num"><?= $userCount ?></span><span class="as-lbl">注册用户</span></div>
                <div class="admin-stat"><span class="as-num"><?= $todayActive ?></span><span class="as-lbl">今日活跃</span></div>
                <div class="admin-stat"><span class="as-num"><?= $goalCount ?></span><span class="as-lbl">目标总数</span></div>
                <div class="admin-stat"><span class="as-num"><?= $taskCount ?></span><span class="as-lbl">任务总数</span></div>
                <div class="admin-stat"><span class="as-num"><?= $todayCompleted ?></span><span class="as-lbl">今日完成</span></div>
                <div class="admin-stat"><span class="as-num"><?= $aiRate ?>%</span><span class="as-lbl">AI成功率</span></div>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-top:24px;">
                <div>
                    <h3 style="font-size:14px;color:#94a3b8;margin-bottom:10px;">最近活跃用户</h3>
                    <table class="admin-table"><thead><tr><th>用户</th><th>最后活跃</th><th>任务数</th></tr></thead><tbody>
                    <?php foreach ($recentUsers as $u): ?><tr><td><?= htmlspecialchars($u['username']) ?></td><td><?= $u['last_date'] ?></td><td><?= $u['task_count'] ?></td></tr><?php endforeach; ?>
                    </tbody></table>
                </div>
                <div>
                    <h3 style="font-size:14px;color:#94a3b8;margin-bottom:10px;">最近Agent决策</h3>
                    <div style="max-height:250px;overflow-y:auto;">
                    <?php foreach ($recentDecisions as $d): ?>
                    <div style="padding:6px 0;border-bottom:1px solid #1e293b;font-size:12px;"><span style="color:#64748b;"><?= date('m/d H:i', strtotime($d['created_at'])) ?></span> <span style="color:#94a3b8;"><?= htmlspecialchars($d['username']) ?></span><br><span style="color:#cbd5e1;"><?= htmlspecialchars(mb_substr($d['content'], 0, 60)) ?></span></div>
                    <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </main>
    </div>
</body>
</html>
