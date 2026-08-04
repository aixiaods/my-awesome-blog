<?php
require_once 'includes/auth.php';
require_once 'config/database.php';
requireLogin();

$userId = getCurrentUserId();
agentCheck($pdo, $userId);

$today = date('Y-m-d');

$stmt = $pdo->prepare("SELECT g.*, COUNT(t.id) as task_count FROM goals g LEFT JOIN tasks t ON t.goal_id = g.id WHERE g.user_id = ? AND g.is_current = 1 GROUP BY g.id LIMIT 1");
$stmt->execute([$userId]);
$activePlan = $stmt->fetch();

// 读取网站配置
$siteConfig = [];
$stmt = $pdo->query("SELECT config_key, config_value FROM site_config");
foreach ($stmt->fetchAll() as $row) $siteConfig[$row['config_key']] = $row['config_value'];

$siteLabel = $siteConfig['site_label'] ?? 'GOAL SYSTEM';
$siteTitle = $siteConfig['site_title'] ?? '磨洋工降维终端';
$systemName = $siteConfig['system_name'] ?? '磨洋工系统 v1.0';
$systemDesc = $siteConfig['system_desc'] ?? '';
$inputLabel = $siteConfig['input_label'] ?? '目标降维拆解室：';
$inputHint = $siteConfig['input_hint'] ?? '输入你的目标:';

// 读取模板
$templates = $pdo->query("SELECT * FROM site_templates WHERE is_active = 1 ORDER BY sort_order ASC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>目标养成</title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= time() ?>">
</head>
<body class="no-scroll">
    <main class="page">
        <!-- 顶部栏 -->
        <div class="top-bar">
            <div class="top-left">
                <span class="top-label"><?= htmlspecialchars($siteLabel) ?></span>
                <h2 class="top-title"><span class="ping-dot" id="pingDot"></span> <?= htmlspecialchars($siteTitle) ?></h2>
            </div>
            <div class="top-right">
                <button class="theme-btn" id="themeBtn" onclick="cycleTheme()"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="5"/><path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg></button>
            </div>
        </div>

        <?php if ($activePlan && $activePlan['task_count'] > 0): ?>
        <a href="daily.php" class="return-btn">&#9654; 直接返回当前计划步骤</a>
        <?php endif; ?>

        <!-- 主视觉 -->
        <div class="hero">
            <div class="hero-icon-box" id="heroIcon">
                <svg class="hero-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="8" r="4"/>
                    <path d="M6 20v-2a4 4 0 014-4h4a4 4 0 014 4v2"/>
                    <path d="M17 3l-2 2 2 2"/>
                    <path d="M7 11l-3 3h5"/>
                    <circle cx="18" cy="18" r="1.5"/>
                    <path d="M16.5 16.5l-1-1"/>
                </svg>
            </div>
            <h1 class="hero-title"><?= htmlspecialchars($systemName) ?></h1>
            <p class="hero-desc"><?= nl2br(htmlspecialchars($systemDesc)) ?></p>
        </div>

        <!-- 输入区 -->
        <div class="input-card">
            <p class="input-label"><?= htmlspecialchars($inputLabel) ?></p>
            <p class="input-hint"><?= htmlspecialchars($inputHint) ?></p>
            <form class="input-row" id="agentForm" onsubmit="askAgent(event)">
                <input type="text" id="agentInput" class="goal-input" placeholder="例如: 写毕业论文、学Python编程" autocomplete="off">
                <button type="submit" class="goal-btn" id="sendBtn">拆解它!</button>
            </form>
            <div class="tpl-scroll">
                <?php foreach ($templates as $tpl): ?>
                <span class="tpl-tag" onclick="fillAndSend('<?= htmlspecialchars($tpl['fill_text'], ENT_QUOTES) ?>')"><?= htmlspecialchars($tpl['title']) ?></span>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- AI加载 -->
        <div id="loadingState" class="loading-state" style="display:none;">
            <div class="loader-dots"><span></span><span></span><span></span></div>
            <p>AI 正在拆解你的目标...</p>
        </div>

        <!-- AI结果 -->
        <div id="resultSection" class="result-section" style="display:none;">
            <div class="result-header">
                <p class="result-title" id="resultTitle"></p>
                <button class="goal-btn" id="confirmBtn" onclick="confirmSelected()">开始执行!</button>
            </div>
            <div id="resultCards" class="result-cards"></div>
        </div>

        <!-- 底部导航 -->
        <nav class="bottom-nav">
            <a href="index.php" class="bnav-item active">
                <svg class="bnav-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M3 12l9-9 9 9"/><path d="M5 10v10a1 1 0 001 1h3a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1h3a1 1 0 001-1V10"/></svg>
                <span>降维首页</span>
            </a>
            <a href="steps.php" class="bnav-item">
                <svg class="bnav-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M20 6L9 17l-5-5"/></svg>
                <span>步骤</span>
            </a>
            <a href="daily.php" class="bnav-item">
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
