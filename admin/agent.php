<?php
require_once 'auth.php';
require_once '../config/database.php';
requireAdmin();

$tab = $_GET['tab'] ?? 'identity';
$msg = '';

// 处理保存
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_config') {
        foreach ($_POST['config'] as $key => $value) {
            $stmt = $pdo->prepare("UPDATE agent_config SET config_value = ? WHERE config_key = ?");
            $stmt->execute([trim($value), $key]);
        }
        $msg = '配置已保存';
    } elseif ($action === 'save_prompt') {
        $key = $_POST['prompt_key'];
        $sys = $_POST['system_message'];
        $tpl = $_POST['prompt_template'];
        $stmt = $pdo->prepare("INSERT INTO agent_prompts (prompt_key, title, system_message, prompt_template) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE system_message = VALUES(system_message), prompt_template = VALUES(prompt_template)");
        $stmt->execute([$key, $_POST['title'] ?? $key, $sys, $tpl]);
        $msg = 'Prompt 已保存';
    } elseif ($action === 'add_rule') {
        $type = $_POST['rule_type'];
        $content = trim($_POST['content']);
        if ($content) {
            $stmt = $pdo->prepare("INSERT INTO agent_rules (rule_type, content) VALUES (?, ?)");
            $stmt->execute([$type, $content]);
            $msg = '规则已添加';
        }
    } elseif ($action === 'delete_rule') {
        $id = (int)$_POST['rule_id'];
        $pdo->prepare("DELETE FROM agent_rules WHERE id = ?")->execute([$id]);
        $msg = '已删除';
    } elseif ($action === 'clear_memory') {
        $goalId = (int)$_POST['goal_id'];
        if ($goalId) {
            $pdo->prepare("DELETE FROM agent_memory WHERE goal_id = ?")->execute([$goalId]);
        } else {
            $pdo->exec("DELETE FROM agent_memory");
        }
        $msg = '记忆已清除';
    }
}

// 读取数据
$configs = $pdo->query("SELECT * FROM agent_config ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
$configMap = [];
foreach ($configs as $c) $configMap[$c['config_key']] = $c;

$prompts = $pdo->query("SELECT * FROM agent_prompts ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
$rules = $pdo->query("SELECT * FROM agent_rules ORDER BY rule_type, id")->fetchAll(PDO::FETCH_ASSOC);
$memories = $pdo->query("SELECT am.*, g.title as goal_title, u.username FROM agent_memory am JOIN goals g ON g.id = am.goal_id JOIN users u ON u.id = am.user_id ORDER BY am.created_at DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
$logs = $pdo->query("SELECT al.*, u.username, g.title as goal_title FROM agent_logs al LEFT JOIN users u ON u.id = al.user_id LEFT JOIN goals g ON g.id = al.goal_id ORDER BY al.created_at DESC LIMIT 30")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Agent管理 - 后台</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="admin-wrap">
        <?php include "nav.php"; ?>
        <main class="admin-main">
            <h1>Agent 管理中心</h1>
            <?php if ($msg): ?><p class="admin-success"><?= $msg ?></p><?php endif; ?>

            <!-- Tab切换 -->
            <div class="agent-tabs">
                <a href="?tab=identity" class="<?= $tab === 'identity' ? 'active' : '' ?>">身份配置</a>
                <a href="?tab=prompts" class="<?= $tab === 'prompts' ? 'active' : '' ?>">Prompt模板</a>
                <a href="?tab=rules" class="<?= $tab === 'rules' ? 'active' : '' ?>">策略规则</a>
                <a href="?tab=memory" class="<?= $tab === 'memory' ? 'active' : '' ?>">记忆管理</a>
                <a href="?tab=logs" class="<?= $tab === 'logs' ? 'active' : '' ?>">调用日志</a>
            </div>

            <!-- 身份配置 -->
            <?php if ($tab === 'identity'): ?>
            <form method="POST" class="admin-form">
                <input type="hidden" name="action" value="save_config">
                <h3>Agent 身份</h3>
                <label>名称</label>
                <input type="text" name="config[agent_name]" value="<?= htmlspecialchars($configMap['agent_name']['config_value'] ?? '') ?>">
                <label>角色定位</label>
                <textarea name="config[agent_role]" rows="3"><?= htmlspecialchars($configMap['agent_role']['config_value'] ?? '') ?></textarea>
                <label>风格 (direct=直接 / gentle=温和 / tough=严厉)</label>
                <input type="text" name="config[agent_style]" value="<?= htmlspecialchars($configMap['agent_style']['config_value'] ?? '') ?>">

                <h3 style="margin-top:20px;">策略参数</h3>
                <label>里程碑推进阈值（streak达到required_days的%）</label>
                <input type="number" name="config[milestone_advance_threshold]" value="<?= $configMap['milestone_advance_threshold']['config_value'] ?? 100 ?>">
                <label>叠加任务触发天数</label>
                <input type="number" name="config[extra_task_trigger_days]" value="<?= $configMap['extra_task_trigger_days']['config_value'] ?? 7 ?>">
                <label>任务最大时长（分钟）</label>
                <input type="number" name="config[max_task_duration]" value="<?= $configMap['max_task_duration']['config_value'] ?? 30 ?>">
                <label>记忆保留条数</label>
                <input type="number" name="config[memory_limit]" value="<?= $configMap['memory_limit']['config_value'] ?? 10 ?>">
                <label>AI输出不合格时重试 (1=是 0=否)</label>
                <input type="number" name="config[retry_on_invalid]" value="<?= $configMap['retry_on_invalid']['config_value'] ?? 1 ?>" min="0" max="1">
                <label>自我评估周期（天）</label>
                <input type="number" name="config[self_eval_interval]" value="<?= $configMap['self_eval_interval']['config_value'] ?? 7 ?>">

                <button type="submit">保存配置</button>
            </form>

            <!-- 等级系统 -->
            <!-- Prompt模板 -->
            <?php elseif ($tab === 'prompts'): ?>
            <form method="POST" class="admin-form">
                <input type="hidden" name="action" value="save_prompt">
                <h3>技能型每日任务 Prompt</h3>
                <input type="hidden" name="prompt_key" value="skill_daily">
                <input type="hidden" name="title" value="技能型每日任务">
                <label>System Message</label>
                <textarea name="system_message" rows="3"><?= htmlspecialchars($prompts[0]['system_message'] ?? '你是刻意练习AI教练。严格遵守：1.只返回JSON 2.description里必须包含用「」括起来的具体话题或题目 3.禁止说随机/任意/自选 4.你直接出题，不让用户选。') ?></textarea>
                <label>Prompt 模板（支持变量：{goal_title} {streak} {history} {memory} {context}）</label>
                <textarea name="prompt_template" rows="15"><?= htmlspecialchars($prompts[0]['prompt_template'] ?? '（当前使用代码内置模板，保存后将使用此处模板）') ?></textarea>
                <button type="submit">保存 Prompt</button>
            </form>

            <!-- 策略规则 -->
            <?php elseif ($tab === 'rules'): ?>
            <h3>禁止清单</h3>
            <?php foreach ($rules as $r): if ($r['rule_type'] !== 'forbidden') continue; ?>
            <div style="display:flex;align-items:center;gap:8px;margin-bottom:6px;">
                <span style="flex:1;font-size:13px;color:#cbd5e1;"><?= htmlspecialchars($r['content']) ?></span>
                <form method="POST" style="display:inline;"><input type="hidden" name="action" value="delete_rule"><input type="hidden" name="rule_id" value="<?= $r['id'] ?>"><button class="admin-btn-sm admin-btn-danger" type="submit">删除</button></form>
            </div>
            <?php endforeach; ?>
            <form method="POST" style="display:flex;gap:8px;margin-top:10px;">
                <input type="hidden" name="action" value="add_rule">
                <input type="hidden" name="rule_type" value="forbidden">
                <input type="text" name="content" placeholder="添加禁止项..." style="flex:1;">
                <button type="submit" style="padding:8px 16px;background:#8b5cf6;color:#fff;border:none;border-radius:6px;cursor:pointer;">添加</button>
            </form>

            <h3 style="margin-top:24px;">好任务示例</h3>
            <?php foreach ($rules as $r): if ($r['rule_type'] !== 'example') continue; ?>
            <div style="display:flex;align-items:flex-start;gap:8px;margin-bottom:6px;">
                <span style="flex:1;font-size:12px;color:#94a3b8;white-space:pre-wrap;"><?= htmlspecialchars($r['content']) ?></span>
                <form method="POST" style="display:inline;"><input type="hidden" name="action" value="delete_rule"><input type="hidden" name="rule_id" value="<?= $r['id'] ?>"><button class="admin-btn-sm admin-btn-danger" type="submit">删除</button></form>
            </div>
            <?php endforeach; ?>
            <form method="POST" style="margin-top:10px;">
                <input type="hidden" name="action" value="add_rule">
                <input type="hidden" name="rule_type" value="example">
                <textarea name="content" rows="3" placeholder="添加好任务示例..." style="width:100%;margin-bottom:8px;"></textarea>
                <button type="submit" style="padding:8px 16px;background:#8b5cf6;color:#fff;border:none;border-radius:6px;cursor:pointer;">添加示例</button>
            </form>

            <!-- 记忆管理 -->
            <?php elseif ($tab === 'memory'): ?>
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;">
                <h3>Agent 决策记忆（最近50条）</h3>
                <form method="POST"><input type="hidden" name="action" value="clear_memory"><input type="hidden" name="goal_id" value="0"><button class="admin-btn-sm admin-btn-danger" onclick="return confirm('清除所有记忆？')">清空全部</button></form>
            </div>
            <table class="admin-table">
                <thead><tr><th>时间</th><th>用户</th><th>目标</th><th>类型</th><th>内容</th></tr></thead>
                <tbody>
                <?php foreach ($memories as $m): ?>
                <tr>
                    <td style="font-size:11px;white-space:nowrap;"><?= date('m/d H:i', strtotime($m['created_at'])) ?></td>
                    <td><?= htmlspecialchars($m['username']) ?></td>
                    <td style="max-width:80px;overflow:hidden;text-overflow:ellipsis;"><?= htmlspecialchars($m['goal_title']) ?></td>
                    <td><span style="font-size:10px;padding:2px 6px;border-radius:3px;background:<?= $m['memory_type'] === 'decision' ? '#8b5cf620' : ($m['memory_type'] === 'observation' ? '#10b98120' : '#f59e0b20') ?>;color:<?= $m['memory_type'] === 'decision' ? '#a78bfa' : ($m['memory_type'] === 'observation' ? '#34d399' : '#fbbf24') ?>;"><?= $m['memory_type'] ?></span></td>
                    <td style="font-size:12px;max-width:300px;"><?= htmlspecialchars($m['content']) ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <!-- 调用日志 -->
            <?php elseif ($tab === 'logs'): ?>
            <h3>AI 调用日志（最近30条）</h3>
            <?php if (empty($logs)): ?>
                <p style="color:#64748b;font-size:13px;">暂无调用日志</p>
            <?php else: ?>
            <table class="admin-table">
                <thead><tr><th>时间</th><th>用户</th><th>目标</th><th>状态</th><th>耗时</th></tr></thead>
                <tbody>
                <?php foreach ($logs as $l): ?>
                <tr>
                    <td style="font-size:11px;"><?= date('m/d H:i', strtotime($l['created_at'])) ?></td>
                    <td><?= htmlspecialchars($l['username'] ?? '-') ?></td>
                    <td><?= htmlspecialchars($l['goal_title'] ?? '-') ?></td>
                    <td><?= $l['is_success'] ? '<span style="color:#34d399;">成功</span>' : '<span style="color:#f87171;">失败</span>' ?></td>
                    <td><?= $l['duration_ms'] ?>ms</td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
            <?php endif; ?>
        </main>
    </div>
</body>
</html>
