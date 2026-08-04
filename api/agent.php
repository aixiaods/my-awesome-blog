<?php
require_once '../includes/auth.php';
require_once '../config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => '未登录']);
    exit;
}

$userId = getCurrentUserId();
$data = json_decode(file_get_contents('php://input'), true);
$goalTitle = trim($data['goal'] ?? '');

if (empty($goalTitle)) {
    http_response_code(400);
    echo json_encode(['error' => '请输入目标']);
    exit;
}

$api = getActiveApi($pdo);
if (!$api) {
    http_response_code(500);
    echo json_encode(['error' => '未配置AI接口，请联系管理员']);
    exit;
}
$apiUrl = $api['api_url'];
$apiKey = $api['api_key'];
$model = $api['model_name'];

$prompt = <<<PROMPT
你是一个目标规划师。用户想达成一个目标，你需要：

第一步：判断目标类型
- skill（技能型）：需要长期反复练习来提升的能力，如演讲、编程、弹琴、画画、写作
- project（项目型）：有明确终点的任务流程，每一步做完不需重复，如写论文、考驾照、搬家、装修

第二步：设计3-5个里程碑阶段（从基础到终极）

第三步：根据类型设计daily_practice
- skill型：识别目标最底层的核心子技能（如演讲=语言组织能力），围绕这个子技能设计练习模板
- project型：设计第一阶段的第一个具体动作

目标: {$goalTitle}

## 关于daily_practice的严格要求（极其重要）

daily_practice的description字段是每日任务生成的参考模板。它必须：
1. 指明练习的核心子技能是什么（如"语言组织能力"而不是"演讲"）
2. 指明练习的形式（如"即兴话题录音"而不是"朗读短文"）
3. 指明量化标准（如"2分钟""填充词不超过5次"）
4. 指明反馈方式（如"回听录音数填充词次数"）

绝对禁止在daily_practice中出现：
- "每天选一篇/一段"——你必须说明练习形式，具体素材由每日任务动态生成
- "从XX中选择"——不允许让用户自己找素材
- "朗读短文"——这不是刻意练习，这是被动学习

好的daily_practice示例：
- 演讲目标：{"title": "即兴话题录音", "description": "核心子技能：语言组织能力。形式：给定一个话题，站立打开录音连续说2分钟不允许停顿超过3秒。验证：回听数填充词次数，目标逐日减少。"}
- 编程目标：{"title": "手写代码挑战", "description": "核心子技能：语法内化。形式：给定一个具体编程小题，不看任何参考在编辑器中手写实现，计时。验证：能否5分钟内一次运行通过。"}

返回JSON:
{"goal_type": "skill或project", "milestones": [{"title": "里程碑标题", "description": "达成标准", "required_days": 7}], "daily_practice": {"title": "练习形式名称5字内", "description": "核心子技能+练习形式+量化标准+反馈方式"}}

要求：
- goal_type 必须是 skill 或 project
- 里程碑递进，第一个最容易达成
- required_days根据难度合理估计：技能型目标每个里程碑至少14-60天（核心练习需要长期积累），项目型可短一些（7-30天）
- 里程碑推进不意味着核心练习结束，而是在核心练习之上叠加新的实践要求
- 只返回JSON
PROMPT;

$payload = [
    'model' => $model,
    'messages' => [
        ['role' => 'system', 'content' => '你是目标规划师，只返回JSON格式，不要其他文字。'],
        ['role' => 'user', 'content' => $prompt]
    ],
    'temperature' => 0.7,
    'max_tokens' => 1500
];

$ch = curl_init($apiUrl);
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode($payload),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey],
    CURLOPT_TIMEOUT => 30,
    CURLOPT_SSL_VERIFYPEER => false
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
curl_close($ch);

if ($curlError) {
    http_response_code(500);
    echo json_encode(['error' => '网络请求失败: ' . $curlError]);
    exit;
}

if ($httpCode !== 200) {
    http_response_code(500);
    echo json_encode(['error' => 'AI接口错误', 'detail' => $response]);
    exit;
}

$result = json_decode($response, true);
$content = $result['choices'][0]['message']['content'] ?? '';
$content = preg_replace('/```json\s*/', '', $content);
$content = preg_replace('/```\s*/', '', $content);
$plan = json_decode(trim($content), true);

if (!is_array($plan) || empty($plan['milestones'])) {
    http_response_code(500);
    echo json_encode(['error' => 'AI返回格式异常', 'raw' => $content]);
    exit;
}

// 取消当前目标的 is_current
$stmt = $pdo->prepare("UPDATE goals SET is_current = 0 WHERE user_id = ?");
$stmt->execute([$userId]);

// 创建目标（含类型）
$goalType = ($plan['goal_type'] ?? 'skill') === 'project' ? 'project' : 'skill';
$practiceJson = json_encode($plan['daily_practice'] ?? [], JSON_UNESCAPED_UNICODE);
$stmt = $pdo->prepare("INSERT INTO goals (user_id, title, goal_type, is_current, daily_practice, created_date, last_active_date) VALUES (?, ?, ?, 1, ?, ?, ?)");
$stmt->execute([$userId, $goalTitle, $goalType, $practiceJson, date('Y-m-d'), date('Y-m-d')]);
$goalId = $pdo->lastInsertId();

// 创建里程碑
$order = 1;
foreach ($plan['milestones'] as $ms) {
    $msStatus = ($order === 1) ? 'active' : 'locked';
    $stmt = $pdo->prepare("INSERT INTO milestones (goal_id, sort_order, title, description, required_days, status) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->execute([$goalId, $order, $ms['title'] ?? '', $ms['description'] ?? '', (int)($ms['required_days'] ?? 7), $msStatus]);
    $order++;
}

// 生成今天的第一个任务
$today = date('Y-m-d');
$dp = $plan['daily_practice'] ?? [];
if (!empty($dp['title'])) {
    $stmt = $pdo->prepare("INSERT INTO tasks (goal_id, user_id, title, description, task_type, scheduled_date) VALUES (?, ?, ?, ?, 'practice', ?)");
    $stmt->execute([$goalId, $userId, $dp['title'], $dp['description'] ?? '', $today]);
}

echo json_encode([
    'success' => true,
    'goal_id' => $goalId,
    'goal_title' => $goalTitle,
    'milestones' => count($plan['milestones']),
    'daily_practice' => $dp
]);
