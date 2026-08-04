<?php
require_once 'auth.php';
require_once '../config/database.php';
requireAdmin();

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $uid = (int)($_POST['uid'] ?? 0);

    if ($action === 'toggle_ban' && $uid) {
        $stmt = $pdo->prepare("SELECT role FROM users WHERE id = ?");
        $stmt->execute([$uid]);
        $u = $stmt->fetch();
        if ($u && $u['role'] !== 'admin') {
            $newRole = $u['role'] === 'banned' ? 'user' : 'banned';
            $pdo->prepare("UPDATE users SET role = ? WHERE id = ?")->execute([$newRole, $uid]);
            $msg = $newRole === 'banned' ? '已禁用' : '已启用';
        }
    } elseif ($action === 'reset_pwd' && $uid) {
        $newPwd = password_hash('123456', PASSWORD_DEFAULT);
        $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([$newPwd, $uid]);
        $msg = '密码已重置为 123456';
    } elseif ($action === 'toggle_pro' && $uid) {
        $stmt = $pdo->prepare("SELECT membership FROM users WHERE id = ?");
        $stmt->execute([$uid]);
        $cur = $stmt->fetch()['membership'] ?? 'free';
        $newMem = $cur === 'pro' ? 'free' : 'pro';
        $expires = $newMem === 'pro' ? date('Y-m-d', strtotime('+30 days')) : null;
        $pdo->prepare("UPDATE users SET membership = ?, membership_expires = ? WHERE id = ?")->execute([$newMem, $expires, $uid]);
        $msg = $newMem === 'pro' ? '已升级为Pro（30天）' : '已降为免费';
    }
}

$detailUser = null;
$detailGoals = [];
if (isset($_GET['detail'])) {
    $did = (int)$_GET['detail'];
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$did]);
    $detailUser = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($detailUser) {
        $stmt = $pdo->prepare("SELECT g.*, (SELECT COUNT(*) FROM tasks WHERE goal_id=g.id AND status='completed') as done, (SELECT COUNT(*) FROM tasks WHERE goal_id=g.id) as total FROM goals g WHERE g.user_id = ? ORDER BY g.created_at DESC");
        $stmt->execute([$did]);
        $detailGoals = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

$users = $pdo->query("SELECT u.*, COUNT(g.id) as goal_count FROM users u LEFT JOIN goals g ON g.user_id = u.id WHERE u.role != 'admin' GROUP BY u.id ORDER BY u.created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>用户管理 - 后台</title><link rel="stylesheet" href="style.css"></head>
<body>
    <div class="admin-wrap">
        <?php include "nav.php"; ?>
        <main class="admin-main">
            <h1>用户管理</h1>
            <?php if ($msg): ?><p class="admin-success"><?= $msg ?></p><?php endif; ?>

            <?php if ($detailUser): ?>
            <div style="background:#1e293b;border:1px solid #334155;border-radius:12px;padding:16px;margin-bottom:20px;">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
                    <h3 style="font-size:16px;color:#fff;"><?= htmlspecialchars($detailUser['username']) ?></h3>
                    <a href="users.php" style="color:#64748b;font-size:12px;text-decoration:none;">关闭 &times;</a>
                </div>
                <p style="font-size:12px;color:#94a3b8;margin-bottom:10px;">邮箱: <?= htmlspecialchars($detailUser['email']) ?> | 注册: <?= date('Y-m-d', strtotime($detailUser['created_at'])) ?></p>
                <?php if (!empty($detailGoals)): ?>
                <table class="admin-table"><thead><tr><th>目标</th><th>类型</th><th>连续天</th><th>完成/总</th><th>创建</th></tr></thead><tbody>
                <?php foreach ($detailGoals as $g): ?>
                <tr><td><?= htmlspecialchars($g['title']) ?><?= $g['is_current'] ? ' <span style="color:#8b5cf6;">●</span>' : '' ?></td><td><?= $g['goal_type'] ?? '-' ?></td><td><?= $g['streak'] ?></td><td><?= $g['done'] ?>/<?= $g['total'] ?></td><td style="font-size:11px;"><?= date('m/d', strtotime($g['created_at'])) ?></td></tr>
                <?php endforeach; ?>
                </tbody></table>
                <?php else: ?><p style="color:#64748b;font-size:12px;">暂无目标</p><?php endif; ?>
            </div>
            <?php endif; ?>

            <table class="admin-table">
                <thead><tr><th>ID</th><th>用户名</th><th>会员</th><th>目标</th><th>状态</th><th>注册</th><th>操作</th></tr></thead>
                <tbody>
                <?php foreach ($users as $u): ?>
                <tr>
                    <td><?= $u['id'] ?></td>
                    <td><?= htmlspecialchars($u['username']) ?></td>
                    <td><?= ($u['membership'] ?? 'free') === 'pro' ? '<span style="color:#fbbf24;font-weight:700;">Pro</span>' : '<span style="color:#64748b;">免费</span>' ?></td>
                    <td><?= $u['goal_count'] ?></td>
                    <td><?= $u['role'] === 'banned' ? '<span style="color:#f87171;">禁用</span>' : '<span style="color:#10b981;">正常</span>' ?></td>
                    <td style="font-size:11px;"><?= date('m/d', strtotime($u['created_at'])) ?></td>
                    <td style="white-space:nowrap;">
                        <a href="?detail=<?= $u['id'] ?>" class="admin-btn-sm">详情</a>
                        <form method="POST" style="display:inline;"><input type="hidden" name="action" value="toggle_pro"><input type="hidden" name="uid" value="<?= $u['id'] ?>"><button class="admin-btn-sm" style="<?= ($u['membership'] ?? 'free') === 'pro' ? 'color:#fbbf24;border-color:#fbbf24;' : '' ?>"><?= ($u['membership'] ?? 'free') === 'pro' ? '降免费' : '升Pro' ?></button></form>
                        <form method="POST" style="display:inline;"><input type="hidden" name="action" value="toggle_ban"><input type="hidden" name="uid" value="<?= $u['id'] ?>"><button class="admin-btn-sm"><?= $u['role'] === 'banned' ? '启用' : '禁用' ?></button></form>
                        <form method="POST" style="display:inline;"><input type="hidden" name="action" value="reset_pwd"><input type="hidden" name="uid" value="<?= $u['id'] ?>"><button class="admin-btn-sm" onclick="return confirm('重置为123456？')">重置</button></form>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </main>
    </div>
</body>
</html>
