var currentStrategy = 'single';
var lastAgentResult = null;
var themeColors = ['#8b5cf6', '#f43f5e', '#06b6d4', '#f59e0b', '#10b981', '#ec4899'];
var themeIndex = 0;

function cycleTheme() {
    themeIndex = (themeIndex + 1) % themeColors.length;
    var color = themeColors[themeIndex];
    applyThemeColor(color);
    localStorage.setItem('themeIndex', themeIndex);
}

function applyThemeColor(color) {
    document.documentElement.style.setProperty('--accent', color);

    var icon = document.getElementById('heroIcon');
    if (icon) icon.style.color = color;

    var btn = document.getElementById('themeBtn');
    if (btn) btn.style.color = color;

    var dot = document.getElementById('pingDot');
    if (dot) dot.style.background = color;

    var goalBtns = document.querySelectorAll('.goal-btn');
    goalBtns.forEach(function(b) { b.style.background = color; });

    var tags = document.querySelectorAll('.tpl-tag');
    tags.forEach(function(t) { t.style.borderColor = color; t.style.color = color; });

    var activeNav = document.querySelectorAll('.bnav-item.active .bnav-svg, .bnav-item.active .bnav-icon');
    activeNav.forEach(function(n) { n.style.color = color; });
}

(function initTheme() {
    var saved = localStorage.getItem('themeIndex');
    if (saved !== null) {
        themeIndex = parseInt(saved);
        var color = themeColors[themeIndex];
        setTimeout(function() { applyThemeColor(color); }, 0);
    }
})();

function setStrategy(mode) {
    currentStrategy = mode;
    var btns = document.querySelectorAll('.s-btn');
    btns.forEach(function(btn) {
        btn.classList.toggle('active', btn.getAttribute('data-mode') === mode);
    });
}

function fillAndSend(text) {
    document.getElementById('agentInput').value = text;
    document.getElementById('agentForm').dispatchEvent(new Event('submit'));
}

async function askAgent(e) {
    e.preventDefault();
    var input = document.getElementById('agentInput');
    var goal = input.value.trim();
    if (!goal) return;

    input.disabled = true;
    document.getElementById('sendBtn').disabled = true;
    var loading = document.getElementById('loadingState');
    if (loading) loading.style.display = 'block';
    var result_s = document.getElementById('resultSection');
    if (result_s) result_s.style.display = 'none';

    try {
        var result = await request('api/agent.php', 'POST', { goal: goal });

        if (loading) loading.style.display = 'none';

        if (result.error) {
            alert(result.error);
            input.disabled = false;
            document.getElementById('sendBtn').disabled = false;
        } else {
            // 拆解成功，跳转到步骤页
            window.location.href = 'steps.php?goal_id=' + result.goal_id + '&first=1';
        }
    } catch (err) {
        if (loading) loading.style.display = 'none';
        alert('请求失败，请重试');
        input.disabled = false;
        document.getElementById('sendBtn').disabled = false;
    }
}

// ========== 步骤页 ==========
async function refreshStep(taskId, goalId) {
    var card = document.querySelector('[data-task-id="' + taskId + '"]');
    if (!card) return;
    card.classList.add('refreshing');

    var result = await request('api/refresh.php', 'POST', { task_id: taskId, goal_id: goalId });

    if (result.error) {
        alert(result.error);
        card.classList.remove('refreshing');
    } else {
        card.querySelector('.step-title').textContent = result.title;
        card.querySelector('.step-desc').textContent = result.description || '';
        card.classList.remove('refreshing');
    }
}

// ========== 倒计时 ==========
function startTimers() {
    var timers = document.querySelectorAll('.task-timer');
    if (timers.length === 0) return;

    function tick() {
        var now = new Date().getTime();
        timers.forEach(function(el) {
            var deadline = new Date(el.getAttribute('data-deadline')).getTime();
            var diff = deadline - now;
            if (diff <= 0) {
                el.textContent = '⏳ 00:00:00';
                return;
            }
            var h = Math.floor(diff / 3600000);
            var m = Math.floor((diff % 3600000) / 60000);
            var s = Math.floor((diff % 60000) / 1000);
            el.textContent = '⏳ ' +
                (h < 10 ? '0' + h : h) + ':' +
                (m < 10 ? '0' + m : m) + ':' +
                (s < 10 ? '0' + s : s);
        });
    }

    tick();
    setInterval(tick, 1000);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', startTimers);
} else {
    startTimers();
}

// ========== 每日任务页 ==========
function addAgentLog(msg) {
    var panel = document.getElementById('agentLogList');
    if (!panel) return;
    var time = new Date().toLocaleTimeString();
    var line = document.createElement('div');
    line.className = 'agent-log-line';
    line.textContent = '[' + time + '] ' + msg;
    panel.insertBefore(line, panel.firstChild);
    // 限制20条
    while (panel.children.length > 20) {
        panel.removeChild(panel.lastChild);
    }
}

async function completeTask(id) {
    addAgentLog('指令接收：用户确认完成任务');
    addAgentLog('数据整合：任务ID#' + id + ' · 目标「' + (document.querySelector('.task-panel-tag')?.textContent || '') + '」');
    addAgentLog('提交Agent：完成状态 + 连续天数 + 历史完成记录 → 评估明日任务难度');
    await request('api/tasks.php', 'PUT', { id: id, action: 'complete' });
    addAgentLog('判定通过：任务完成已记录，Agent将据此生成明日练习');
    setTimeout(function() { location.reload(); }, 800);
}

var pendingRefreshTaskId = null;
var pendingRefreshType = '';

function openRefreshModal(taskId, type) {
    pendingRefreshTaskId = taskId;
    pendingRefreshType = type;
    var title = type === 'downgrade' ? '降级任务' : '更换任务';
    document.getElementById('refreshModalTitle').textContent = title;
    document.getElementById('refreshReason').value = '';
    showModal('refreshModal');
}

async function doRefresh(mode) {
    var reason = '';
    if (mode === 'reason') {
        reason = document.getElementById('refreshReason').value.trim();
        if (!reason) { alert('请输入原因'); return; }
    }

    hideModal('refreshModal');

    var actionLabel = pendingRefreshType === 'downgrade' ? '降级' : '更换';
    addAgentLog('指令接收：用户申请' + actionLabel + '任务');
    addAgentLog('数据整合：任务ID#' + pendingRefreshTaskId + ' · 类型=' + actionLabel + ' · 模式=' + (mode === 'reason' ? '按需' : '随机'));

    if (reason) {
        addAgentLog('用户原因：「' + reason + '」');
    }

    addAgentLog('提交Agent：当前任务 + ' + actionLabel + '请求 + 目标上下文 + 里程碑阶段 → 生成替代任务');
    addAgentLog('等待响应...');

    var result = await request('api/refresh.php', 'POST', {
        task_id: pendingRefreshTaskId,
        type: pendingRefreshType,
        mode: mode,
        reason: reason
    });

    if (result.error) {
        addAgentLog('异常：' + result.error);
        alert(result.error);
    } else {
        addAgentLog('Agent响应：新任务「' + result.title + '」已生成');
        addAgentLog('生成依据：根据' + (reason ? '用户原因「' + reason + '」' : '随机策略') + ' + 当前目标阶段 + 历史完成数据');
        setTimeout(function() { location.reload(); }, 800);
    }
}

async function refreshDailyTask(taskId) {
    addAgentLog('请求处理：正在生成替代任务...');
    var result = await request('api/refresh.php', 'POST', { task_id: taskId, type: 'daily' });
    if (result.error) {
        addAgentLog('异常：' + result.error);
        alert(result.error);
    } else {
        addAgentLog('任务替换成功：' + result.title);
        setTimeout(function() { location.reload(); }, 400);
    }
}

async function switchMode(goalId, mode) {
    await request('api/goals.php', 'PUT', { id: goalId, mode: mode });
    location.reload();
}

// ========== Shared ==========
async function request(url, method, data) {
    var options = {
        method: method,
        headers: { 'Content-Type': 'application/json' }
    };
    if (data) options.body = JSON.stringify(data);
    var res = await fetch(url, options);
    return res.json();
}

function escapeHtml(text) {
    var div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

async function createGoal(e) {
    e.preventDefault();
    var title = document.getElementById('goalTitle').value.trim();
    var description = document.getElementById('goalDesc').value.trim();
    if (!title) return;
    var result = await request('api/goals.php', 'POST', { title: title, description: description });
    if (result.id) location.reload();
    else alert(result.error || '创建失败');
}

async function deleteGoal(id) {
    if (!confirm('确定删除？')) return;
    await request('api/goals.php', 'DELETE', { id: id });
    location.reload();
}

async function createTask(e, goalId) {
    e.preventDefault();
    var title = document.getElementById('taskTitle').value.trim();
    var description = document.getElementById('taskDesc').value.trim();
    var scheduled_date = document.getElementById('taskDate').value;
    if (!title) return;
    var result = await request('api/tasks.php', 'POST', {
        goal_id: goalId, title: title, description: description, scheduled_date: scheduled_date
    });
    if (result.id) location.reload();
    else alert(result.error || '创建失败');
}

async function deleteTask(id) {
    if (!confirm('确定删除？')) return;
    await request('api/tasks.php', 'DELETE', { id: id });
    location.reload();
}

function showModal(id) { document.getElementById(id).classList.add('active'); }
function hideModal(id) { document.getElementById(id).classList.remove('active'); }

document.addEventListener('click', function(e) {
    if (e.target.classList.contains('modal')) e.target.classList.remove('active');
});
