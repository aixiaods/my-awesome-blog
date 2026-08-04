<?php
require_once 'includes/auth.php';
require_once 'config/database.php';
requireLogin();

$userId = getCurrentUserId();
$username = getCurrentUsername();

// 获取头像和会员信息
$stmt = $pdo->prepare("SELECT avatar, membership, membership_expires, daily_calls_used, last_call_date FROM users WHERE id = ?");
$stmt->execute([$userId]);
$userInfo = $stmt->fetch();
$avatar = $userInfo['avatar'] ?? '';
$membership = $userInfo['membership'] ?? 'free';
$memberExpires = $userInfo['membership_expires'] ?? '';
$callsUsed = (int)($userInfo['daily_calls_used'] ?? 0);
$lastCallDate = $userInfo['last_call_date'] ?? '';
if ($lastCallDate !== date('Y-m-d')) $callsUsed = 0;

// 读取限制配置
$limitConfigs = $pdo->query("SELECT config_key, config_value FROM agent_config WHERE config_key IN ('free_daily_limit','pro_daily_limit')")->fetchAll();
$limits = [];
foreach ($limitConfigs as $c) $limits[$c['config_key']] = (int)$c['config_value'];
$dailyLimit = $membership === 'pro' ? ($limits['pro_daily_limit'] ?? 50) : ($limits['free_daily_limit'] ?? 5);
$callsRemaining = max(0, $dailyLimit - $callsUsed);

// 目标数量
$stmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM goals WHERE user_id = ?");
$stmt->execute([$userId]);
$goalCount = (int)$stmt->fetch()['cnt'];

// 连续天数
$streak = 0;
$checkDate = date('Y-m-d', strtotime('-1 day'));
for ($i = 0; $i < 30; $i++) {
    $stmt = $pdo->prepare("SELECT COUNT(*) as total, SUM(CASE WHEN status='completed' THEN 1 ELSE 0 END) as done FROM tasks WHERE user_id = ? AND scheduled_date = ?");
    $stmt->execute([$userId, $checkDate]);
    $day = $stmt->fetch();
    if ($day['total'] > 0 && $day['done'] == $day['total']) {
        $streak++;
        $checkDate = date('Y-m-d', strtotime($checkDate . ' -1 day'));
    } else { break; }
}

// 总练习天数（有完成记录的天数）
$stmt = $pdo->prepare("SELECT COUNT(DISTINCT scheduled_date) as cnt FROM tasks WHERE user_id = ? AND status = 'completed'");
$stmt->execute([$userId]);
$totalDays = (int)$stmt->fetch()['cnt'];

// Agent调整次数
$stmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM agent_memory WHERE user_id = ? AND memory_type = 'adjustment'");
$stmt->execute([$userId]);
$adjustCount = (int)$stmt->fetch()['cnt'];

// 等级（从数据库读取配置）
$levelConfigs = $pdo->query("SELECT * FROM level_config ORDER BY level ASC")->fetchAll(PDO::FETCH_ASSOC);
$level = 1;
$levelName = '摸鱼新手';
$levelIcon = '🍵';
foreach ($levelConfigs as $lc) {
    if ($totalDays >= (int)$lc['required_days']) {
        $level = (int)$lc['level'];
        $levelName = $lc['title'];
        $levelIcon = $lc['icon'];
    } else {
        break;
    }
}

// 所有目标+里程碑+任务数据
$stmt = $pdo->prepare("SELECT * FROM goals WHERE user_id = ? ORDER BY is_current DESC, created_at DESC");
$stmt->execute([$userId]);
$goals = $stmt->fetchAll();

foreach ($goals as &$g) {
    // 里程碑
    $s = $pdo->prepare("SELECT * FROM milestones WHERE goal_id = ? ORDER BY sort_order ASC");
    $s->execute([$g['id']]);
    $g['milestones'] = $s->fetchAll();
    $g['total_ms'] = count($g['milestones']);
    $g['done_ms'] = count(array_filter($g['milestones'], function($m) { return $m['status'] === 'completed'; }));

    // 练习完成数
    $s = $pdo->prepare("SELECT COUNT(*) as cnt FROM tasks WHERE goal_id = ? AND status = 'completed'");
    $s->execute([$g['id']]);
    $g['practice_done'] = (int)$s->fetch()['cnt'];
}
unset($g);

$displayAvatar = $avatar ?: mb_substr($username, 0, 1);
$hasUpload = (strlen($avatar) > 2); // 如果超过2字符说明是文件路径
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>个人中心 - 磨洋工</title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= time() ?>">
</head>
<body>
    <main class="page">
        <div class="pf-wrap">
            <!-- 头像+信息 -->
            <div class="pf-top">
                <div class="pf-avatar-box">
                    <div class="pf-glow"></div>
                    <?php if ($hasUpload): ?>
                    <img class="pf-ava pf-ava-img" src="<?= htmlspecialchars($avatar) ?>" alt="">
                    <?php else: ?>
                    <div class="pf-ava"><?= $displayAvatar ?></div>
                    <?php endif; ?>
                </div>
                <h2 class="pf-name"><?= htmlspecialchars($username) ?></h2>
                <span class="pf-lv"><?= $levelIcon ?> Lv.<?= $level ?> · <?= $levelName ?></span>
                <span class="pf-membership <?= $membership === 'pro' ? 'pf-pro' : 'pf-free' ?>">
                    <?= $membership === 'pro' ? '⭐ Pro会员' . ($memberExpires ? ' · ' . $memberExpires . '到期' : '') : '免费版' ?>
                    · 今日剩余<?= $callsRemaining ?>次
                </span>
            </div>

            <!-- 数据 -->
            <div class="pf-stats-row">
                <div class="pf-s"><span class="pf-s-n"><?= $goalCount ?></span><span class="pf-s-l">目标数</span></div>
                <div class="pf-s"><span class="pf-s-n"><?= $streak ?></span><span class="pf-s-l">连续天</span></div>
                <div class="pf-s"><span class="pf-s-n"><?= $totalDays ?></span><span class="pf-s-l">练习天</span></div>
                <div class="pf-s"><span class="pf-s-n"><?= $adjustCount ?></span><span class="pf-s-l">调整次</span></div>
            </div>

            <!-- 目标区域 -->
            <div class="pf-goals-section">
                <p class="pf-goals-title">我的目标</p>
                <div class="pf-dropdown">
                    <div class="pf-dropdown-btn" onclick="this.parentElement.classList.toggle('open')">
                        <span id="dropdownLabel"><?= !empty($goals) ? htmlspecialchars($goals[array_search(true, array_column($goals, 'is_current')) ?: 0]['title']) : '暂无目标' ?></span>
                        <span class="pf-dropdown-arrow">&#9662;</span>
                    </div>
                    <div class="pf-dropdown-list">
                        <?php foreach ($goals as $i => $g): ?>
                        <div class="pf-dropdown-item <?= $g['is_current'] ? 'active' : '' ?>" onclick="selectGoal(<?= $i ?>)"><?= htmlspecialchars($g['title']) ?><?= $g['is_current'] ? ' · 当前' : '' ?></div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- 详情区域 固定高度内滚动 -->
                <div class="pf-goal-detail-box" id="goalDetailArea"></div>
            </div>

            <!-- 操作 -->
            <div class="pf-btns">
                <button class="pf-btn" onclick="showModal('settingsModal')">账号设置</button>
                <a href="logout.php" class="pf-btn pf-btn-out">退出登录</a>
            </div>
        </div>

        <!-- 账号设置弹窗（含头像+名称+密码+主题） -->
        <div class="modal" id="settingsModal">
            <div class="modal-content">
                <div class="modal-header">
                    <h3>账号设置</h3>
                    <button class="modal-close" onclick="hideModal('settingsModal')">&times;</button>
                </div>
                <form method="POST" action="api/profile.php" enctype="multipart/form-data">
                    <div class="form-group">
                        <label>头像（上传图片）</label>
                        <input type="file" name="avatar_file" accept="image/*" class="pf-file-input">
                    </div>
                    <div class="form-group">
                        <label>用户名</label>
                        <input type="text" name="username" value="<?= htmlspecialchars($username) ?>">
                    </div>
                    <div class="form-group">
                        <label>新密码（留空不修改）</label>
                        <input type="password" name="new_password" placeholder="留空不修改">
                    </div>
                    <div class="form-group">
                        <label>主题色</label>
                        <div class="theme-picker">
                            <span class="theme-dot" style="background:#8b5cf6" onclick="cycleToColor(0)"></span>
                            <span class="theme-dot" style="background:#f43f5e" onclick="cycleToColor(1)"></span>
                            <span class="theme-dot" style="background:#06b6d4" onclick="cycleToColor(2)"></span>
                            <span class="theme-dot" style="background:#f59e0b" onclick="cycleToColor(3)"></span>
                            <span class="theme-dot" style="background:#10b981" onclick="cycleToColor(4)"></span>
                            <span class="theme-dot" style="background:#ec4899" onclick="cycleToColor(5)"></span>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary" style="width:100%">保存</button>
                </form>
            </div>
        </div>

        <!-- 删除确认弹窗 -->
        <div class="delete-confirm" id="deleteConfirm">
            <div class="delete-confirm-box">
                <div class="delete-confirm-icon">&#9888;</div>
                <h4>确定删除这个目标吗？</h4>
                <p>删除后相关的里程碑和任务数据将被清除，无法恢复。</p>
                <div class="delete-confirm-btns">
                    <button class="dc-btn dc-cancel" onclick="cancelDelete()">取消</button>
                    <button class="dc-btn dc-confirm" onclick="confirmDelete()">确认删除</button>
                </div>
            </div>
        </div>

        <nav class="bottom-nav">
            <a href="index.php" class="bnav-item"><svg class="bnav-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M3 12l9-9 9 9"/><path d="M5 10v10a1 1 0 001 1h3a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1h3a1 1 0 001-1V10"/></svg><span>降维首页</span></a>
            <a href="steps.php" class="bnav-item"><svg class="bnav-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M20 6L9 17l-5-5"/></svg><span>步骤</span></a>
            <a href="daily.php" class="bnav-item"><svg class="bnav-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg><span>每日任务</span></a>
            <a href="profile.php" class="bnav-item active"><svg class="bnav-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="8" r="4"/><path d="M6 20v-1a6 6 0 0112 0v1"/></svg><span>我的</span></a>
        </nav>
    </main>
    <script src="assets/js/app.js?v=<?= time() ?>"></script>
    <script>
    var goalsData = <?= json_encode($goals, JSON_UNESCAPED_UNICODE) ?>;

    function cycleToColor(i) { themeIndex = i; applyThemeColor(themeColors[i]); localStorage.setItem('themeIndex', i); }
    function switchGoal(id) { request('api/goals.php', 'PUT', { id: id, action: 'switch' }).then(function() { location.reload(); }); }
    function deleteGoal(id) {
        document.getElementById('deleteConfirm').style.display = 'flex';
        document.getElementById('deleteConfirm').setAttribute('data-id', id);
    }

    function confirmDelete() {
        var id = document.getElementById('deleteConfirm').getAttribute('data-id');
        document.getElementById('deleteConfirm').style.display = 'none';
        request('api/goals.php', 'DELETE', { id: parseInt(id) }).then(function() { location.reload(); });
    }

    function cancelDelete() {
        document.getElementById('deleteConfirm').style.display = 'none';
    }

    function selectGoal(idx) {
        var g = goalsData[idx];
        if (!g) return;
        document.getElementById('dropdownLabel').textContent = g.title;
        document.querySelector('.pf-dropdown').classList.remove('open');
        showGoalDetail(idx);
    }

    function showGoalDetail(idx) {
        var g = goalsData[parseInt(idx)];
        if (!g) return;
        var msPercent = g.total_ms > 0 ? Math.round(g.done_ms / g.total_ms * 100) : 0;
        var html = '<div class="pf-detail-head"><span class="pf-detail-date">设立: ' + (g.created_date || '未知') + '</span><span class="pf-detail-streak">连续' + (g.streak || 0) + '天</span></div>';
        html += '<div class="pf-progress-block"><div class="pf-progress-label"><span>步骤进度</span><span>' + g.done_ms + '/' + g.total_ms + ' · ' + msPercent + '%</span></div>';
        html += '<div class="pf-bar"><div class="pf-bar-fill" style="width:' + msPercent + '%"></div></div>';
        html += '<div class="pf-ms-list">';
        if (g.milestones) {
            for (var i = 0; i < g.milestones.length; i++) {
                var ms = g.milestones[i];
                html += '<div class="pf-ms-item pf-ms-' + ms.status + '"><span class="pf-ms-dot"></span><span>' + escapeHtml(ms.title) + '</span></div>';
            }
        }
        html += '</div></div>';
        html += '<div class="pf-progress-block"><div class="pf-progress-label"><span>持续练习</span><span>累计' + g.practice_done + '次</span></div>';
        html += '<div class="pf-bar"><div class="pf-bar-fill pf-bar-green" style="width:' + Math.min(g.practice_done * 5, 100) + '%"></div></div></div>';
        html += '<div class="pf-detail-actions">';
        if (parseInt(g.is_current) !== 1) html += '<button class="pf-goal-btn" onclick="switchGoal(' + g.id + ')">切换到此目标</button>';
        html += '<button class="pf-goal-btn pf-goal-btn-del" onclick="deleteGoal(' + g.id + ')">删除目标</button>';
        html += '</div>';
        document.getElementById('goalDetailArea').innerHTML = html;
    }

    // 初始加载当前目标详情
    (function() {
        var currentIdx = -1;
        for (var i = 0; i < goalsData.length; i++) {
            if (parseInt(goalsData[i].is_current) === 1) { currentIdx = i; break; }
        }
        if (currentIdx < 0 && goalsData.length > 0) currentIdx = 0;
        if (currentIdx >= 0) showGoalDetail(currentIdx);
    })();

    // 点击外部关闭下拉
    document.addEventListener('click', function(e) {
        var dd = document.querySelector('.pf-dropdown');
        if (dd && !dd.contains(e.target)) dd.classList.remove('open');
    });
    </script>
</body>
</html>
