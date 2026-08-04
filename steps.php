<?php
require_once 'includes/auth.php';
require_once 'config/database.php';
requireLogin();

$userId = getCurrentUserId();

// 获取所有目标（用于切换）
$stmt = $pdo->prepare("SELECT * FROM goals WHERE user_id = ? ORDER BY is_current DESC, created_at DESC");
$stmt->execute([$userId]);
$allGoals = $stmt->fetchAll();

// 当前目标
$goal = getCurrentGoal($pdo, $userId);

if (!$goal && empty($allGoals)) {
    header('Location: index.php');
    exit;
}

if (!$goal && !empty($allGoals)) {
    // 没有当前目标但有其他目标，设第一个为当前
    $pdo->prepare("UPDATE goals SET is_current = 1 WHERE id = ?")->execute([$allGoals[0]['id']]);
    header('Location: steps.php');
    exit;
}

$goalId = $goal['id'];

// 里程碑
$stmt = $pdo->prepare("SELECT * FROM milestones WHERE goal_id = ? ORDER BY sort_order ASC");
$stmt->execute([$goalId]);
$milestones = $stmt->fetchAll();

$totalMs = count($milestones);
$completedMs = count(array_filter($milestones, function($m) { return $m['status'] === 'completed'; }));

// 已有补充经历
$stmt = $pdo->prepare("SELECT * FROM goal_contexts WHERE goal_id = ? ORDER BY created_at DESC");
$stmt->execute([$goalId]);
$contexts = $stmt->fetchAll();

// 是否首次进入（从首页拆解跳过来）
$firstTime = isset($_GET['first']) && $_GET['first'] === '1';
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>修行阶梯 - 磨洋工</title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= time() ?>">
</head>
<body class="no-scroll">
    <main class="page">
        <!-- 顶部：等级 + 目标切换 -->
        <div class="steps-top">
            <div class="steps-top-left">
                <span class="ping-dot-sm"></span>
                <span class="agent-label">修行阶梯</span>
            </div>
            <span class="steps-progress"><?= $completedMs ?>/<?= $totalMs ?></span>
        </div>

        <!-- 目标切换栏 -->
        <div class="goal-switch-bar">
            <div class="pf-dropdown" id="goalDropdown" style="flex:1;">
                <div class="pf-dropdown-btn" onclick="this.parentElement.classList.toggle('open')">
                    <span id="goalDropdownLabel"><?= htmlspecialchars($goal['title']) ?></span>
                    <span class="pf-dropdown-arrow">&#9662;</span>
                </div>
                <div class="pf-dropdown-list">
                    <?php foreach ($allGoals as $g): ?>
                    <div class="pf-dropdown-item <?= $g['id'] == $goalId ? 'active' : '' ?>" onclick="switchGoal(<?= $g['id'] ?>)"><?= htmlspecialchars($g['title']) ?></div>
                    <?php endforeach; ?>
                </div>
            </div>
            <a href="index.php" class="goal-new-btn">+ 新目标</a>
        </div>

        <!-- 里程碑时间线 -->
        <div class="timeline-wrap">
            <?php foreach ($milestones as $i => $ms): ?>
            <div class="tl-item <?= $ms['status'] === 'completed' ? 'tl-done' : ($ms['status'] === 'active' ? 'tl-active' : 'tl-locked') ?>">
                <div class="tl-rail">
                    <div class="tl-dot"></div>
                    <?php if ($i < $totalMs - 1): ?>
                    <div class="tl-line"></div>
                    <?php endif; ?>
                </div>
                <div class="tl-content">
                    <span class="tl-num"><?= $i + 1 ?></span>
                    <div class="tl-text">
                        <h4><?= htmlspecialchars($ms['title']) ?></h4>
                        <?php if ($ms['description']): ?>
                        <p><?= htmlspecialchars($ms['description']) ?></p>
                        <?php endif; ?>
                        <?php if ($ms['status'] === 'active'): ?>
                        <span class="tl-active-tag">进行中 · 预计<?= $ms['required_days'] ?>天</span>
                        <?php elseif ($ms['status'] === 'completed'): ?>
                        <span class="tl-done-tag">已完成 · <?= $ms['actual_days'] ?>天</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>

            <?php if (empty($milestones)): ?>
            <div class="empty-state"><p>暂无里程碑数据</p></div>
            <?php endif; ?>
        </div>

        <!-- 底部 -->
        <div class="steps-footer">
            <button class="steps-edit-btn" onclick="openContextModal()">&#128218; 补充前提</button>
            <a href="daily.php" class="goal-btn steps-go-btn">今日修行</a>
            <button class="steps-edit-btn" onclick="showModal('editStepsModal')">&#9998; 调整步骤</button>
        </div>

        <!-- 补充前提弹窗 -->
        <div class="modal" id="contextModal">
            <div class="modal-content">
                <div class="modal-header">
                    <h3>补充相关经历</h3>
                </div>
                <p class="ctx-hint">补充你在此目标方面的已有经历或基础，Agent 会据此调整步骤规划。</p>

                <?php if (!empty($contexts)): ?>
                <div class="ctx-list">
                    <?php foreach ($contexts as $c): ?>
                    <div class="ctx-item">
                        <span><?= htmlspecialchars($c['content']) ?></span>
                        <button class="ctx-del" onclick="confirmDeleteContext(<?= $c['id'] ?>)">删除</button>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <div class="form-group">
                    <textarea id="contextInput" rows="3" placeholder="例如：我之前有3次当众演讲的经验 / 我已经学过基础乐理..."></textarea>
                </div>
                <div class="ctx-btns">
                    <button class="es-btn es-random" onclick="hideModal('contextModal')">已无补充</button>
                    <button class="es-btn es-custom" onclick="addContext()">添加补充</button>
                </div>
            </div>
        </div>

        <!-- 补充确认弹窗（非首次进入时） -->
        <div class="modal" id="contextConfirmModal">
            <div class="modal-content">
                <div class="modal-header">
                    <h3>补充提示</h3>
                    <button class="modal-close" onclick="hideModal('contextConfirmModal')">&times;</button>
                </div>
                <p class="ctx-hint" style="margin-bottom:16px;">补充新的经历后，Agent 可能会对目前已有的步骤进行调整，以更贴合你的实际情况。确认要进行补充吗？</p>
                <div class="ctx-btns">
                    <button class="es-btn es-random" onclick="hideModal('contextConfirmModal')">取消</button>
                    <button class="es-btn es-custom" onclick="hideModal('contextConfirmModal');showModal('contextModal')">确认补充</button>
                </div>
            </div>
        </div>

        <!-- 删除补充确认 -->
        <div class="delete-confirm" id="ctxDeleteConfirm">
            <div class="delete-confirm-box">
                <div class="delete-confirm-icon">&#9888;</div>
                <h4>确定删除这条补充吗？</h4>
                <p>删除后 Agent 会根据剩余经历重新评估步骤规划。</p>
                <div class="delete-confirm-btns">
                    <button class="dc-btn dc-cancel" onclick="cancelDeleteCtx()">取消</button>
                    <button class="dc-btn dc-confirm" onclick="doDeleteContext()">确认删除</button>
                </div>
            </div>
        </div>

        <!-- 调整步骤弹窗 -->
        <div class="modal" id="editStepsModal">
            <div class="modal-content">
                <div class="modal-header">
                    <h3>调整步骤</h3>
                    <button class="modal-close" onclick="hideModal('editStepsModal')">&times;</button>
                </div>
                <div class="form-group">
                    <label>选择要调整的步骤</label>
                    <div class="pf-dropdown" id="stepDropdown">
                        <div class="pf-dropdown-btn" onclick="this.parentElement.classList.toggle('open')">
                            <span id="stepDropdownLabel">全部步骤</span>
                            <span class="pf-dropdown-arrow">&#9662;</span>
                        </div>
                        <div class="pf-dropdown-list">
                            <div class="pf-dropdown-item active" onclick="selectStep('all','全部步骤')">全部步骤</div>
                            <?php foreach ($milestones as $i => $ms): ?>
                            <div class="pf-dropdown-item" onclick="selectStep('<?= $ms['id'] ?>','阶段<?= $i+1 ?>: <?= htmlspecialchars($ms['title']) ?>')">阶段<?= $i+1 ?>: <?= htmlspecialchars($ms['title']) ?></div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <input type="hidden" id="editStepSelect" value="all">
                </div>
                <div class="form-group">
                    <label>调整原因 / 你的想法</label>
                    <textarea id="editStepReason" rows="3" placeholder="例如：这个步骤对我来说太难了 / 我想换个方向 / 加一个实践环节..."></textarea>
                </div>
                <div class="edit-step-btns">
                    <button class="es-btn es-random" onclick="adjustStep('random')">&#127922; 随机重塑</button>
                    <button class="es-btn es-custom" onclick="adjustStep('custom')">&#9998; 按需调整</button>
                </div>
            </div>
        </div>

        <nav class="bottom-nav">
            <a href="index.php" class="bnav-item"><svg class="bnav-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M3 12l9-9 9 9"/><path d="M5 10v10a1 1 0 001 1h3a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1h3a1 1 0 001-1V10"/></svg><span>降维首页</span></a>
            <a href="steps.php" class="bnav-item active"><svg class="bnav-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M20 6L9 17l-5-5"/></svg><span>步骤</span></a>
            <a href="daily.php" class="bnav-item"><svg class="bnav-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg><span>每日任务</span></a>
            <a href="profile.php" class="bnav-item"><svg class="bnav-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="8" r="4"/><path d="M6 20v-1a6 6 0 0112 0v1"/></svg><span>我的</span></a>
        </nav>
    </main>
    <script src="assets/js/app.js?v=<?= time() ?>"></script>
    <script>
    var isFirstTime = <?= $firstTime ? 'true' : 'false' ?>;

    // 首次进入自动弹出补充框
    if (isFirstTime) {
        setTimeout(function() { showModal('contextModal'); }, 300);
    }

    function openContextModal() {
        if (isFirstTime) {
            showModal('contextModal');
        } else {
            showModal('contextConfirmModal');
        }
    }

    function addContext() {
        var input = document.getElementById('contextInput');
        var content = input.value.trim();
        if (!content) { alert('请输入补充内容'); return; }

        var btn = document.querySelector('.ctx-btns .es-custom');
        btn.disabled = true;
        btn.textContent = '提交中...';

        request('api/context.php', 'POST', {
            goal_id: <?= $goalId ?>,
            content: content
        }).then(function(res) {
            if (res.error) { alert(res.error); btn.disabled = false; btn.textContent = '添加补充'; }
            else {
                input.value = '';
                btn.disabled = false;
                btn.textContent = '添加补充';
                // 在列表中追加新条目
                var list = document.querySelector('.ctx-list');
                if (!list) {
                    list = document.createElement('div');
                    list.className = 'ctx-list';
                    var hint = document.querySelector('.ctx-hint');
                    hint.parentNode.insertBefore(list, hint.nextSibling);
                }
                var item = document.createElement('div');
                item.className = 'ctx-item';
                item.innerHTML = '<span>' + escapeHtml(content) + '</span><button class="ctx-del" onclick="confirmDeleteContext(0)">删除</button>';
                list.appendChild(item);
            }
        });
    }

    var pendingDeleteCtxId = null;

    function confirmDeleteContext(id) {
        pendingDeleteCtxId = id;
        document.getElementById('ctxDeleteConfirm').style.display = 'flex';
    }

    function cancelDeleteCtx() {
        document.getElementById('ctxDeleteConfirm').style.display = 'none';
    }

    function doDeleteContext() {
        document.getElementById('ctxDeleteConfirm').style.display = 'none';
        request('api/context.php', 'DELETE', { id: pendingDeleteCtxId }).then(function() {
            // 移除对应的 DOM 元素
            var items = document.querySelectorAll('.ctx-item');
            items.forEach(function(item) {
                var btn = item.querySelector('.ctx-del');
                if (btn && btn.getAttribute('onclick').indexOf(pendingDeleteCtxId) !== -1) {
                    item.remove();
                }
            });
        });
    }

    function deleteContext(id) {
        request('api/context.php', 'DELETE', { id: id }).then(function() { location.reload(); });
    }

    function switchGoal(id) {
        request('api/goals.php', 'PUT', { id: parseInt(id), action: 'switch' }).then(function() {
            location.reload();
        });
    }

    function selectStep(val, label) {
        document.getElementById('editStepSelect').value = val;
        document.getElementById('stepDropdownLabel').textContent = label;
        document.getElementById('stepDropdown').classList.remove('open');
    }

    function adjustStep(mode) {
        var stepId = document.getElementById('editStepSelect').value;
        var reason = document.getElementById('editStepReason').value.trim();

        if (mode === 'custom' && !reason) {
            alert('请输入调整原因');
            return;
        }

        var btns = document.querySelectorAll('.es-btn');
        btns.forEach(function(b) { b.disabled = true; b.style.opacity = '0.5'; });

        request('api/refresh.php', 'POST', {
            goal_id: <?= $goalId ?>,
            milestone_id: stepId === 'all' ? 'all' : parseInt(stepId),
            mode: mode,
            reason: reason
        }).then(function(res) {
            if (res.error) {
                alert(res.error);
                btns.forEach(function(b) { b.disabled = false; b.style.opacity = '1'; });
            } else {
                location.reload();
            }
        });
    }

    // 点击外部关闭下拉
    document.addEventListener('click', function(e) {
        var dd = document.getElementById('goalDropdown');
        if (dd && !dd.contains(e.target)) dd.classList.remove('open');
    });
    </script>
</body>
</html>
