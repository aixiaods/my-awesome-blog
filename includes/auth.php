<?php
session_start();
require_once __DIR__ . '/security.php';

function requireLogin() {
    if (!isset($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }
}

function getCurrentUserId() {
    return $_SESSION['user_id'] ?? null;
}

function getCurrentUsername() {
    return $_SESSION['username'] ?? null;
}

function getActiveApi($pdo) {
    $stmt = $pdo->query("SELECT * FROM api_providers WHERE is_active = 1 LIMIT 1");
    return $stmt->fetch();
}

function getAgentConfig($pdo) {
    $stmt = $pdo->query("SELECT config_key, config_value FROM agent_config");
    $config = [];
    foreach ($stmt->fetchAll() as $row) {
        $config[$row['config_key']] = $row['config_value'];
    }
    return $config;
}

function getAgentRules($pdo, $type) {
    $stmt = $pdo->prepare("SELECT content FROM agent_rules WHERE rule_type = ? AND is_active = 1");
    $stmt->execute([$type]);
    return array_column($stmt->fetchAll(), 'content');
}

function getCurrentGoal($pdo, $userId) {
    $stmt = $pdo->prepare("SELECT * FROM goals WHERE user_id = ? AND is_current = 1 LIMIT 1");
    $stmt->execute([$userId]);
    return $stmt->fetch();
}

function callAgent($pdo, $systemMsg, $prompt) {
    $api = getActiveApi($pdo);
    if (!$api) return null;

    $startTime = microtime(true);

    $payload = [
        'model' => $api['model_name'],
        'messages' => [
            ['role' => 'system', 'content' => $systemMsg],
            ['role' => 'user', 'content' => $prompt]
        ],
        'temperature' => 0.7,
        'max_tokens' => 1500
    ];

    $ch = curl_init($api['api_url']);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $api['api_key']],
        CURLOPT_TIMEOUT => 25,
        CURLOPT_SSL_VERIFYPEER => false
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $duration = (int)((microtime(true) - $startTime) * 1000);

    if ($httpCode !== 200) {
        // 记录失败日志
        $stmt = $pdo->prepare("INSERT INTO agent_logs (request_prompt, response_content, duration_ms, is_success) VALUES (?, ?, ?, 0)");
        $stmt->execute([mb_substr($prompt, 0, 500), $response, $duration]);
        return null;
    }

    $result = json_decode($response, true);
    $content = $result['choices'][0]['message']['content'] ?? '';
    $content = preg_replace('/```json\s*/', '', $content);
    $content = preg_replace('/```\s*/', '', $content);
    $parsed = json_decode(trim($content), true);

    // 记录成功日志
    $stmt = $pdo->prepare("INSERT INTO agent_logs (request_prompt, response_content, duration_ms, is_success) VALUES (?, ?, ?, 1)");
    $stmt->execute([mb_substr($prompt, 0, 500), mb_substr($content, 0, 1000), $duration]);

    return $parsed;
}

function buildSkillPrompt($pdo, $goal, $data) {
    $config = getAgentConfig($pdo);
    $forbidden = getAgentRules($pdo, 'forbidden');
    $examples = getAgentRules($pdo, 'example');

    $forbiddenStr = '';
    foreach ($forbidden as $f) {
        $forbiddenStr .= "- " . $f . "\n";
    }

    $exampleStr = '';
    foreach ($examples as $e) {
        $exampleStr .= $e . "\n\n";
    }

    $maxDuration = $config['max_task_duration'] ?? 30;
    $advanceThreshold = $config['milestone_advance_threshold'] ?? 100;
    $extraTrigger = $config['extra_task_trigger_days'] ?? 7;

    $prompt = <<<PROMPT
## 你的工作流程

第一步：识别目标「{$goal['title']}」的底层核心能力（2-3个子技能）
第二步：根据里程碑阶段「{$data['milestone']}」确定当前主攻子技能
第三步：围绕该子技能设计一个具体练习（指定素材、量、验证方式）

## 绝对禁止（违反任何一条视为失败）

{$forbiddenStr}

## 好任务示例（严格模仿格式）

{$exampleStr}

## 用户数据

目标：{$goal['title']}
类型：技能型
创建至今：{$data['days_since_created']} 天
连续完成：{$data['streak']} 天
距上次活跃：{$data['days_since_active']} 天
历史完成：{$data['total_done']} 次，未完成 {$data['total_expired']} 次
当前里程碑：{$data['milestone']}
用户经历补充：
{$data['contexts']}

最近练习记录：
{$data['history']}

【Agent历史决策记忆】
{$data['memory']}
（参考之前决策保持连贯，避免重复话题，逐步递进）

## 输出要求

返回JSON（只返回JSON）：
{"action": "practice", "task": {"title": "5-10字动作短语", "description": "今日话题/题目 + 怎么练 + 练多久 + 怎么验证", "type": "practice"}, "extra_task": null, "milestone_advance": false, "agent_log": "判断依据"}

- title是动作短语
- description必须包含用「」括起来的具体话题/题目
- 核心练习是长期的，不因里程碑推进而取消
- 如果streak>={$extraTrigger}天，在extra_task叠加进阶实践任务
- 如果streak>=里程碑required_days的{$advanceThreshold}%，设milestone_advance=true
- 任务不超过{$maxDuration}分钟
- extra_task同样要具体，包含「」
PROMPT;

    return $prompt;
}

function buildProjectPrompt($pdo, $goal, $data) {
    $prompt = <<<PROMPT
用户有一个项目型目标，需要你给出今天应该推进的一个具体动作。

## 项目型原则
1. 每天一个具体可完成的推进步骤
2. 步骤间有先后依赖，基于昨天成果
3. 必须有明确交付物
4. 不重复已完成步骤
5. 中断后从断点继续

## 用户数据

目标：{$goal['title']}
类型：项目型
创建至今：{$data['days_since_created']} 天
连续完成：{$data['streak']} 天
距上次活跃：{$data['days_since_active']} 天
当前里程碑：{$data['milestone']}
用户经历补充：
{$data['contexts']}

最近完成的步骤：
{$data['history']}

【Agent历史决策记忆】
{$data['memory']}

## 输出

返回JSON：
{"action": "practice", "task": {"title": "5-10字动作短语", "description": "今天具体做什么、产出什么、怎么算做完", "type": "milestone_task"}, "extra_task": null, "milestone_advance": false, "agent_log": "判断依据"}
PROMPT;

    return $prompt;
}

function agentCheck($pdo, $userId) {
    $today = date('Y-m-d');
    $goal = getCurrentGoal($pdo, $userId);
    if (!$goal) return;

    // 速率限制检查
    if (!Security::checkRateLimit($pdo, $userId)) return;

    $config = getAgentConfig($pdo);

    // 过期未完成任务
    $stmt = $pdo->prepare("UPDATE tasks SET status = 'expired' WHERE user_id = ? AND goal_id = ? AND scheduled_date < ? AND status = 'pending'");
    $stmt->execute([$userId, $goal['id'], $today]);

    // 今天已有任务则跳过
    $stmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM tasks WHERE user_id = ? AND goal_id = ? AND scheduled_date = ?");
    $stmt->execute([$userId, $goal['id'], $today]);
    if ($stmt->fetch()['cnt'] > 0) return;

    // 收集数据
    $lastDate = $goal['last_active_date'];
    $daysSinceActive = $lastDate ? (int)((strtotime($today) - strtotime($lastDate)) / 86400) : 0;

    $stmt = $pdo->prepare("SELECT title, scheduled_date, status FROM tasks WHERE user_id = ? AND goal_id = ? ORDER BY scheduled_date DESC LIMIT 10");
    $stmt->execute([$userId, $goal['id']]);
    $history = $stmt->fetchAll();

    $historyStr = '';
    $totalDone = 0;
    $totalExpired = 0;
    foreach ($history as $h) {
        $historyStr .= "- [{$h['status']}] {$h['title']} ({$h['scheduled_date']})\n";
        if ($h['status'] === 'completed') $totalDone++;
        if ($h['status'] === 'expired') $totalExpired++;
    }

    // streak
    $streak = 0;
    $checkDate = date('Y-m-d', strtotime('-1 day'));
    for ($i = 0; $i < 60; $i++) {
        $stmt = $pdo->prepare("SELECT COUNT(*) as total, SUM(CASE WHEN status='completed' THEN 1 ELSE 0 END) as done FROM tasks WHERE user_id = ? AND goal_id = ? AND scheduled_date = ?");
        $stmt->execute([$userId, $goal['id'], $checkDate]);
        $day = $stmt->fetch();
        if ($day['total'] > 0 && $day['done'] == $day['total']) {
            $streak++;
            $checkDate = date('Y-m-d', strtotime($checkDate . ' -1 day'));
        } else {
            break;
        }
    }

    // 里程碑
    $stmt = $pdo->prepare("SELECT * FROM milestones WHERE goal_id = ? AND status = 'active' LIMIT 1");
    $stmt->execute([$goal['id']]);
    $currentMs = $stmt->fetch();
    $msInfo = $currentMs ? $currentMs['title'] . '（预计' . $currentMs['required_days'] . '天）' : '无';

    // 补充经历
    $stmt = $pdo->prepare("SELECT content FROM goal_contexts WHERE goal_id = ?");
    $stmt->execute([$goal['id']]);
    $contexts = array_column($stmt->fetchAll(), 'content');
    $contextStr = !empty($contexts) ? implode("\n", array_map(function($c) { return "- " . $c; }, $contexts)) : '无补充';

    // Agent 记忆
    $memoryLimit = (int)($config['memory_limit'] ?? 10);
    $stmt = $pdo->prepare("SELECT memory_type, content, created_at FROM agent_memory WHERE goal_id = ? ORDER BY created_at DESC LIMIT ?");
    $stmt->bindValue(1, $goal['id'], PDO::PARAM_INT);
    $stmt->bindValue(2, $memoryLimit, PDO::PARAM_INT);
    $stmt->execute();
    $memories = $stmt->fetchAll();
    $memoryStr = '';
    if (!empty($memories)) {
        foreach ($memories as $m) {
            $memoryStr .= "- [" . $m['memory_type'] . " " . date('m/d', strtotime($m['created_at'])) . "] " . $m['content'] . "\n";
        }
    } else {
        $memoryStr = '无历史记忆（首次决策）';
    }

    $createdDate = $goal['created_date'] ?? date('Y-m-d');
    $daysSinceCreated = (int)((strtotime($today) - strtotime($createdDate)) / 86400);

    // 打包数据
    $data = [
        'streak' => $streak,
        'days_since_active' => $daysSinceActive,
        'days_since_created' => $daysSinceCreated,
        'total_done' => $totalDone,
        'total_expired' => $totalExpired,
        'milestone' => $msInfo,
        'contexts' => $contextStr,
        'history' => $historyStr,
        'memory' => $memoryStr,
    ];

    // 根据类型构建 prompt
    $goalType = $goal['goal_type'] ?? 'skill';
    if ($goalType === 'project') {
        $prompt = buildProjectPrompt($pdo, $goal, $data);
        $systemMsg = '你是项目推进AI教练。只返回JSON格式，不要其他内容。';
    } else {
        $prompt = buildSkillPrompt($pdo, $goal, $data);
        // system message 从数据库读
        $stmt = $pdo->prepare("SELECT system_message FROM agent_prompts WHERE prompt_key = 'skill_daily'");
        $stmt->execute();
        $row = $stmt->fetch();
        $systemMsg = $row ? $row['system_message'] : '你是刻意练习AI教练。只返回JSON。';
    }

    // 调用 AI
    $agentResult = callAgent($pdo, $systemMsg, $prompt);

    // 校验：技能型必须包含「」
    $retryOn = (int)($config['retry_on_invalid'] ?? 1);
    if ($retryOn && $agentResult && !empty($agentResult['task']) && $goalType === 'skill') {
        $desc = $agentResult['task']['description'] ?? '';
        if (mb_strpos($desc, '「') === false || mb_strpos($desc, '」') === false) {
            $retryPrompt = $prompt . "\n\n【警告】你上次输出不合格，description里没有用「」给出具体话题。必须包含「具体话题」。再次违反视为失败。";
            $agentResult = callAgent($pdo, $systemMsg, $retryPrompt);
        }
    }

    // 处理结果
    if (!$agentResult || empty($agentResult['task'])) {
        // fallback
        if ($goalType === 'skill') {
            $fallbackTitle = '最小练习：录音1分钟';
            $fallbackDesc = '打开手机录音，围绕话题「今天最让我纠结的一件事」说1分钟。（Agent暂时离线，明天恢复）';
        } else {
            $fallbackTitle = '最小推进：写下一步';
            $fallbackDesc = '写出目标「' . $goal['title'] . '」接下来最需要做的一件事。（Agent暂时离线）';
        }
        $stmt = $pdo->prepare("INSERT INTO tasks (goal_id, user_id, title, description, task_type, scheduled_date) VALUES (?, ?, ?, ?, 'practice', ?)");
        $stmt->execute([$goal['id'], $userId, $fallbackTitle, $fallbackDesc, $today]);
    } else {
        // 主任务
        $task = $agentResult['task'];
        $stmt = $pdo->prepare("INSERT INTO tasks (goal_id, user_id, title, description, task_type, scheduled_date) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$goal['id'], $userId, $task['title'], $task['description'] ?? '', $task['type'] ?? 'practice', $today]);

        // 写入决策记忆
        $agentLog = $agentResult['agent_log'] ?? '';
        $memContent = '派发「' . $task['title'] . '」| streak=' . $streak . ' | ' . $agentLog;
        $stmt = $pdo->prepare("INSERT INTO agent_memory (goal_id, user_id, memory_type, content) VALUES (?, ?, 'decision', ?)");
        $stmt->execute([$goal['id'], $userId, $memContent]);

        // 叠加任务
        if (!empty($agentResult['extra_task'])) {
            $extra = $agentResult['extra_task'];
            $stmt = $pdo->prepare("INSERT INTO tasks (goal_id, user_id, title, description, task_type, scheduled_date) VALUES (?, ?, ?, ?, 'extra', ?)");
            $stmt->execute([$goal['id'], $userId, $extra['title'], $extra['description'] ?? '', $today]);
            $stmt = $pdo->prepare("INSERT INTO agent_memory (goal_id, user_id, memory_type, content) VALUES (?, ?, 'decision', ?)");
            $stmt->execute([$goal['id'], $userId, '叠加任务「' . $extra['title'] . '」']);
        }

        // 推进里程碑
        if (!empty($agentResult['milestone_advance']) && $currentMs) {
            $stmt = $pdo->prepare("UPDATE milestones SET status = 'completed', actual_days = ? WHERE id = ?");
            $stmt->execute([$streak, $currentMs['id']]);
            $stmt = $pdo->prepare("UPDATE milestones SET status = 'active' WHERE goal_id = ? AND status = 'locked' ORDER BY sort_order ASC LIMIT 1");
            $stmt->execute([$goal['id']]);
            $stmt = $pdo->prepare("UPDATE goals SET current_milestone = current_milestone + 1 WHERE id = ?");
            $stmt->execute([$goal['id']]);
            $stmt = $pdo->prepare("INSERT INTO agent_memory (goal_id, user_id, memory_type, content) VALUES (?, ?, 'observation', ?)");
            $stmt->execute([$goal['id'], $userId, '里程碑「' . $currentMs['title'] . '」完成，用时' . $streak . '天']);
        }
    }

    // 更新 streak 和 last_active_date
    $stmt = $pdo->prepare("UPDATE goals SET streak = ?, last_active_date = ? WHERE id = ?");
    $stmt->execute([$streak, $today, $goal['id']]);
}
