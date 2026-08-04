<?php
require_once 'auth.php';
require_once '../config/database.php';
requireAdmin();

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'save_levels') {
        foreach ($_POST['levels'] as $id => $data) {
            $stmt = $pdo->prepare("UPDATE level_config SET title = ?, icon = ?, required_days = ? WHERE id = ?");
            $stmt->execute([trim($data['title']), trim($data['icon']), (int)$data['required_days'], (int)$id]);
        }
        $msg = '等级配置已保存';
    } elseif ($action === 'add_level') {
        $lvl = (int)($_POST['level'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $icon = trim($_POST['icon'] ?? '');
        $days = (int)($_POST['required_days'] ?? 10);
        if ($lvl && $title) {
            $stmt = $pdo->prepare("INSERT INTO level_config (level, title, icon, required_days) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE title=VALUES(title), icon=VALUES(icon), required_days=VALUES(required_days)");
            $stmt->execute([$lvl, $title, $icon, $days]);
            $msg = '等级已添加';
        }
    } elseif ($action === 'delete_level') {
        $id = (int)$_POST['id'];
        $pdo->prepare("DELETE FROM level_config WHERE id = ?")->execute([$id]);
        $msg = '已删除';
    }
}

$levels = $pdo->query("SELECT * FROM level_config ORDER BY level ASC")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>等级系统 - 后台</title><link rel="stylesheet" href="style.css"></head>
<body>
    <div class="admin-wrap">
        <?php include 'nav.php'; ?>
        <main class="admin-main">
            <h1>等级系统</h1>
            <?php if ($msg): ?><p class="admin-success"><?= $msg ?></p><?php endif; ?>

            <p style="font-size:12px;color:#64748b;margin-bottom:16px;">用户累计练习天数达到所需天数时自动升级，个人页显示对应图标和称号。</p>

            <form method="POST">
                <input type="hidden" name="action" value="save_levels">
                <table class="admin-table">
                    <thead><tr><th>等级</th><th>图标</th><th>称号</th><th>所需天数</th><th>操作</th></tr></thead>
                    <tbody>
                    <?php foreach ($levels as $lv): ?>
                    <tr>
                        <td>Lv.<?= $lv['level'] ?></td>
                        <td><input type="text" name="levels[<?= $lv['id'] ?>][icon]" value="<?= htmlspecialchars($lv['icon']) ?>" style="width:40px;text-align:center;padding:6px;background:#0f172a;border:1px solid #334155;border-radius:4px;color:#fff;font-size:16px;"></td>
                        <td><input type="text" name="levels[<?= $lv['id'] ?>][title]" value="<?= htmlspecialchars($lv['title']) ?>" style="width:120px;padding:6px 8px;background:#0f172a;border:1px solid #334155;border-radius:4px;color:#e2e8f0;font-size:13px;"></td>
                        <td><input type="number" name="levels[<?= $lv['id'] ?>][required_days]" value="<?= $lv['required_days'] ?>" style="width:70px;padding:6px 8px;background:#0f172a;border:1px solid #334155;border-radius:4px;color:#e2e8f0;font-size:13px;"></td>
                        <td><form method="POST" style="display:inline;"><input type="hidden" name="action" value="delete_level"><input type="hidden" name="id" value="<?= $lv['id'] ?>"><button class="admin-btn-sm admin-btn-danger" onclick="return confirm('删除？')">删除</button></form></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <button type="submit" style="margin-top:12px;padding:8px 20px;background:#8b5cf6;color:#fff;border:none;border-radius:6px;cursor:pointer;">保存配置</button>
            </form>

            <h3 style="margin-top:28px;">添加新等级</h3>
            <form method="POST" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;margin-top:8px;">
                <input type="hidden" name="action" value="add_level">
                <div><label style="font-size:10px;color:#94a3b8;display:block;margin-bottom:3px;">等级号</label><input type="number" name="level" placeholder="6" required style="width:50px;padding:6px;background:#0f172a;border:1px solid #334155;border-radius:4px;color:#e2e8f0;"></div>
                <div><label style="font-size:10px;color:#94a3b8;display:block;margin-bottom:3px;">图标</label><input type="text" name="icon" placeholder="👑" style="width:44px;padding:6px;background:#0f172a;border:1px solid #334155;border-radius:4px;color:#fff;text-align:center;font-size:16px;"></div>
                <div><label style="font-size:10px;color:#94a3b8;display:block;margin-bottom:3px;">称号</label><input type="text" name="title" placeholder="混沌创世神" required style="width:110px;padding:6px;background:#0f172a;border:1px solid #334155;border-radius:4px;color:#e2e8f0;"></div>
                <div><label style="font-size:10px;color:#94a3b8;display:block;margin-bottom:3px;">需天数</label><input type="number" name="required_days" value="90" style="width:70px;padding:6px;background:#0f172a;border:1px solid #334155;border-radius:4px;color:#e2e8f0;"></div>
                <button type="submit" style="padding:6px 14px;background:#8b5cf6;color:#fff;border:none;border-radius:6px;cursor:pointer;">添加</button>
            </form>
        </main>
    </div>
</body>
</html>
