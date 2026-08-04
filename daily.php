<?php
require_once 'includes/auth.php';
require_once 'config/database.php';
requireLogin();

$userId = getCurrentUserId();
agentCheck($pdo, $userId);

$today = date('Y-m-d');

$goal = getCurrentGoal($pdo, $userId);

if (!$goal) {
    header('Location: index.php');
    exit;
}

$goalId = $goal['id'];

$stmt = $pdo->prepare("SELECT COUNT(*) as total, SUM(CASE WHEN status='completed' THEN 1 ELSE 0 END) as done FROM tasks WHERE goal_id = ? AND user_id = ?");
$stmt->execute([$goalId, $userId]);
$progress = $stmt->fetch();

$stmt = $pdo->prepare("SELECT * FROM tasks WHERE user_id = ? AND goal_id = ? AND scheduled_date = ? ORDER BY id ASC");
$stmt->execute([$userId, $goalId, $today]);
$todayTasks = $stmt->fetchAll();

$streak = 0;
$checkDate = date('Y-m-d', strtotime('-1 day'));
for ($i = 0; $i < 30; $i++) {
    $stmt = $pdo->prepare("SELECT COUNT(*) as total, SUM(CASE WHEN status='completed' THEN 1 ELSE 0 END) as done FROM tasks WHERE user_id = ? AND goal_id = ? AND scheduled_date = ?");
    $stmt->execute([$userId, $goalId, $checkDate]);
    $day = $stmt->fetch();
    if ($day['total'] > 0 && $day['done'] == $day['total']) {
        $streak++;
        $checkDate = date('Y-m-d', strtotime($checkDate . ' -1 day'));
    } else {
        break;
    }
}

$pendingTasks = array_filter($todayTasks, function($t) { return $t['status'] === 'pending'; });
$completedTasks = array_filter($todayTasks, function($t) { return $t['status'] === 'completed'; });
$dailyCount = count($pendingTasks);
$allDone = empty($pendingTasks) && !empty($completedTasks);
$noTask = empty($todayTasks);

// Agent 话术
$agentMessages = [
    '今天只要搞定这一件事，你就已经比昨天的自己强了。',
    '别想太多，先动手5分钟试试。',
    '一小步就够了，完美主义是拖延的帮凶。',
    '你现在的状态比你以为的要好。开始吧。',
    '把它当成游戏任务，完成就有经验值。',
];
$agentMsg = $agentMessages[array_rand($agentMessages)];
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>今日修行 - 磨洋工</title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= time() ?>">
</head>
<body class="no-scroll">
    <main class="page daily-page">
        <!-- Agent Header -->
        <div class="agent-header">
            <div class="agent-header-left">
                <span class="ping-dot-sm"></span>
                <span class="agent-label">今日修行</span>
            </div>
            <span class="agent-badge">实时监测</span>
        </div>

        <!-- 内容区 -->
        <div class="daily-content">
            <?php if (!empty($pendingTasks)): ?>
                <!-- Agent 气泡 -->
                <div class="agent-bubble">
                    <span class="agent-face">[⊙_⊙] 监督官:</span>
                    "<?= $agentMsg ?>"
                </div>

                <!-- 任务卡片 -->
                <?php foreach ($pendingTasks as $task): ?>
                <div class="task-panel" data-id="<?= $task['id'] ?>">
                    <div class="task-panel-top">
                        <span class="task-panel-tag">&#127793; 主线修行 #<?= $task['id'] ?></span>
                        <div class="task-panel-meta">
                            <span class="task-timer" data-deadline="<?= date('Y-m-d', strtotime('+1 day')) ?> 00:00:00">&#9203; --:--:--</span>
                        </div>
                    </div>
                    <div class="task-panel-body">
                        <h4><?= htmlspecialchars($task['title']) ?></h4>
                        <?php if ($task['description']): ?>
                        <p class="task-panel-guide"><?= htmlspecialchars($task['description']) ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="task-panel-actions">
                        <button class="task-main-btn" onclick="completeTask(<?= $task['id'] ?>)">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M20 6L9 17l-5-5"/></svg>
                            我已无痛搞定
                        </button>
                        <div class="task-sub-btns">
                            <button class="task-sub-btn task-sub-downgrade" onclick="openRefreshModal(<?= $task['id'] ?>, 'downgrade')">&#9889; 降级</button>
                            <button class="task-sub-btn task-sub-reroll" onclick="openRefreshModal(<?= $task['id'] ?>, 'reroll')">换一个</button>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>

            <?php elseif ($allDone): ?>
                <div class="daily-triumph">
                    <span class="triumph-icon">&#10024;</span>
                    <h4>今日练习已完成</h4>
                    <p>Agent 已记录本次完成数据，明日将根据你的累积表现动态生成下一轮练习。保持节奏，不急不躁。</p>
                </div>

            <?php elseif ($noTask): ?>
                <div class="daily-triumph">
                    <span class="triumph-icon">&#128064;</span>
                    <h4>等待任务派发</h4>
                    <p>Agent 正在根据你的目标和历史数据生成今日练习，如未显示请刷新页面或前往首页创建目标。</p>
                </div>
            <?php endif; ?>

            <?php if (!empty($completedTasks) && !empty($pendingTasks)): ?>
            <div class="daily-done-list">
                <?php foreach ($completedTasks as $task): ?>
                <div class="daily-done-item">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M20 6L9 17l-5-5"/></svg>
                    <span><?= htmlspecialchars($task['title']) ?></span>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <!-- Agent 日志状态栏 -->
            <div class="agent-log-panel" id="agentLogPanel">
                <div class="agent-log-header">
                    <div class="agent-log-header-left">
                        <span class="agent-footer-dot"></span>
                        <span>AGENT MONITOR</span>
                    </div>
                    <span class="agent-log-status">LIVE</span>
                </div>
                <div class="agent-log-list" id="agentLogList">
                    <?php
                    $time = date('H:i:s');
                    $logs = [];
                    $logs[] = "[$time] 系统启动：实时监测模块已激活";

                    // 生成依据
                    $practice = json_decode($goal['daily_practice'], true);
                    $practiceTitle = $practice ? ($practice['title'] ?? '') : '';
                    if ($practiceTitle) {
                        $logs[] = "[$time] 数据读取：目标「{$goal['title']}」· 连续{$streak}天 · 已完成" . (int)$progress['done'] . "次练习";
                        $logs[] = "[$time] 步骤参考：基于当前里程碑阶段生成每日练习方向";
                        $logs[] = "[$time] 练习生成：核心练习「{$practiceTitle}」已派发";
                    }

                    if ($streak >= 3) {
                        $logs[] = "[$time] 状态评估：连续{$streak}天完成，执行力评级 A+，Agent判断可加量";
                    } elseif ($streak > 0) {
                        $logs[] = "[$time] 状态评估：连续{$streak}天完成，保持节奏中";
                    } else {
                        $logs[] = "[$time] 状态评估：检测到中断/首次，Agent已适配低阻力任务";
                    }

                    $logs[] = "[$time] 进度同步：总计" . (int)$progress['total'] . "次练习，完成率" . ($progress['total'] > 0 ? round($progress['done'] / $progress['total'] * 100) : 0) . "%";

                    if ($allDone) {
                        $logs[] = "[$time] 判定结果：今日修行已完成，明日将根据完成情况动态生成";
                    } elseif (!$noTask) {
                        $logs[] = "[$time] 等待执行：今日任务就绪，完成后Agent将记录并评估";
                    }

                    foreach ($logs as $log):
                    ?>
                    <div class="agent-log-line"><?= $log ?></div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- 降级/换一个 弹窗 -->
        <div class="modal" id="refreshModal">
            <div class="modal-content">
                <div class="modal-header">
                    <h3 id="refreshModalTitle">调整任务</h3>
                    <button class="modal-close" onclick="hideModal('refreshModal')">&times;</button>
                </div>
                <div class="form-group">
                    <label>原因说明（可选）</label>
                    <textarea id="refreshReason" rows="3" placeholder="例如：今天状态不好想降低难度 / 这个练习不适合我想换方向..."></textarea>
                </div>
                <div class="edit-step-btns">
                    <button class="es-btn es-random" onclick="doRefresh('random')">&#127922; 随机更换</button>
                    <button class="es-btn es-custom" onclick="doRefresh('reason')">&#9998; 提交原因</button>
                </div>
            </div>
        </div>

        <nav class="bottom-nav">
            <a href="index.php" class="bnav-item">
                <svg class="bnav-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M3 12l9-9 9 9"/><path d="M5 10v10a1 1 0 001 1h3a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1h3a1 1 0 001-1V10"/></svg>
                <span>降维首页</span>
            </a>
            <a href="steps.php" class="bnav-item">
                <svg class="bnav-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M20 6L9 17l-5-5"/></svg>
                <span>步骤</span>
            </a>
            <a href="daily.php" class="bnav-item active">
                <svg class="bnav-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18M8 14h.01M12 14h.01M16 14h.01M8 18h.01M12 18h.01"/></svg>
                <span>每日任务</span>
            </a>
            <a href="profile.php" class="bnav-item">
                <svg class="bnav-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="8" r="4"/><path d="M6 20v-1a6 6 0 0112 0v1"/></svg>
                <span>我的</span>
            </a>
        </nav>
    </main>
    <script src="assets/js/app.js?v=<?= time() ?>"></script>
</body>
</html>
