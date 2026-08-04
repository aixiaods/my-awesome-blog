<?php
require_once 'auth.php';
require_once '../config/database.php';
requireAdmin();

$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_site') {
        foreach ($_POST['config'] as $key => $value) {
            $stmt = $pdo->prepare("UPDATE site_config SET config_value = ? WHERE config_key = ?");
            $stmt->execute([trim($value), $key]);
        }
        $msg = '网站信息已保存';
    } elseif ($action === 'add_template') {
        $title = trim($_POST['title'] ?? '');
        $fill = trim($_POST['fill_text'] ?? '');
        if ($title && $fill) {
            $stmt = $pdo->prepare("INSERT INTO site_templates (title, fill_text, sort_order) VALUES (?, ?, (SELECT IFNULL(MAX(t.sort_order),0)+1 FROM site_templates t))");
            $stmt->execute([$title, $fill]);
            $msg = '模板已添加';
        }
    } elseif ($action === 'delete_template') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare("DELETE FROM site_templates WHERE id = ?")->execute([$id]);
        $msg = '已删除';
    } elseif ($action === 'toggle_template') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare("UPDATE site_templates SET is_active = 1 - is_active WHERE id = ?")->execute([$id]);
        $msg = '状态已切换';
    }
}

$configs = $pdo->query("SELECT * FROM site_config ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
$configMap = [];
foreach ($configs as $c) $configMap[$c['config_key']] = $c['config_value'];

$templates = $pdo->query("SELECT * FROM site_templates ORDER BY sort_order ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>网站信息 - 后台</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="admin-wrap">
        <?php include "nav.php"; ?>
        <main class="admin-main">
            <h1>网站信息管理</h1>
            <?php if ($msg): ?><p class="admin-success"><?= $msg ?></p><?php endif; ?>

            <!-- 基础信息 -->
            <form method="POST" class="admin-form">
                <input type="hidden" name="action" value="save_site">
                <h3>首页显示信息</h3>
                <label>顶部小标签（如 GOAL SYSTEM）</label>
                <input type="text" name="config[site_label]" value="<?= htmlspecialchars($configMap['site_label'] ?? '') ?>">
                <label>顶部主标题</label>
                <input type="text" name="config[site_title]" value="<?= htmlspecialchars($configMap['site_title'] ?? '') ?>">
                <label>首页大标题（系统名称）</label>
                <input type="text" name="config[system_name]" value="<?= htmlspecialchars($configMap['system_name'] ?? '') ?>">
                <label>首页描述文案</label>
                <textarea name="config[system_desc]" rows="3"><?= htmlspecialchars($configMap['system_desc'] ?? '') ?></textarea>
                <label>输入框标签</label>
                <input type="text" name="config[input_label]" value="<?= htmlspecialchars($configMap['input_label'] ?? '') ?>">
                <label>输入框提示文字</label>
                <input type="text" name="config[input_hint]" value="<?= htmlspecialchars($configMap['input_hint'] ?? '') ?>">
                <button type="submit">保存信息</button>
            </form>

            <!-- 模板管理 -->
            <h3 style="margin-top:30px;">快捷模板管理</h3>
            <p style="font-size:12px;color:#64748b;margin-bottom:12px;">首页输入框下方的快捷选项标签，点击后自动填入对应文本</p>

            <table class="admin-table">
                <thead><tr><th>显示名称</th><th>填入文本</th><th>状态</th><th>操作</th></tr></thead>
                <tbody>
                <?php foreach ($templates as $t): ?>
                <tr>
                    <td><?= htmlspecialchars($t['title']) ?></td>
                    <td style="font-size:12px;color:#94a3b8;"><?= htmlspecialchars($t['fill_text']) ?></td>
                    <td><?= $t['is_active'] ? '<span style="color:#10b981;">启用</span>' : '<span style="color:#64748b;">隐藏</span>' ?></td>
                    <td>
                        <form method="POST" style="display:inline;"><input type="hidden" name="action" value="toggle_template"><input type="hidden" name="id" value="<?= $t['id'] ?>"><button class="admin-btn-sm" type="submit"><?= $t['is_active'] ? '隐藏' : '启用' ?></button></form>
                        <form method="POST" style="display:inline;"><input type="hidden" name="action" value="delete_template"><input type="hidden" name="id" value="<?= $t['id'] ?>"><button class="admin-btn-sm admin-btn-danger" type="submit" onclick="return confirm('确定删除？')">删除</button></form>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <form method="POST" style="display:flex;gap:8px;margin-top:12px;align-items:flex-end;">
                <input type="hidden" name="action" value="add_template">
                <div style="flex:1;"><label style="font-size:11px;color:#94a3b8;">显示名称</label><input type="text" name="title" placeholder="如：健身" required style="width:100%;padding:8px;background:#0f172a;border:1px solid #334155;border-radius:6px;color:#e2e8f0;font-size:13px;"></div>
                <div style="flex:2;"><label style="font-size:11px;color:#94a3b8;">填入文本</label><input type="text" name="fill_text" placeholder="如：去健身减肥" required style="width:100%;padding:8px;background:#0f172a;border:1px solid #334155;border-radius:6px;color:#e2e8f0;font-size:13px;"></div>
                <button type="submit" style="padding:8px 16px;background:#8b5cf6;color:#fff;border:none;border-radius:6px;cursor:pointer;white-space:nowrap;">添加</button>
            </form>
        </main>
    </div>
</body>
</html>
