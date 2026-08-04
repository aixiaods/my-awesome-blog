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

$goalId = (int)($data['goal_id'] ?? 0);
$milestoneId = $data['milestone_id'] ?? null;
$mode = $data['mode'] ?? 'random';
$reason = trim($data['reason'] ?? '');

// 兼容旧的单任务刷新
$taskId = (int)($data['task_id'] ?? 0);
if ($taskId && !$goalId) {
    $stmt = $pdo->prepare("SELECT goal_id FROM tasks WHERE id = ? AND user_id = ?");
    $stmt->execute([$taskId, $userId]);
    $t = $stmt->fetch();
    if (!$t) { echo json_encode(['error' => '任务不存在']); exit; }
    $goalId = $t['goal_id'];
}

// 获取目标信息
$stmt = $pdo->prepare("SELECT * FROM goals WHERE id = ? AND user_id = ?");
$stmt->execute([$goalId, $userId]);
$goal = $stmt->fetch();
if (!$goal) { echo json_encode(['error' => '目标不存在']); exit; }

// 获取当前里程碑
if ($milestoneId === 'all') {
    $stmt = $pdo->prepare("SELECT * FROM milestones WHERE goal_id = ? ORDER BY sort_order ASC");
    $stmt->execute([$goalId]);
    $targets = $stmt->fetchAll();
} elseif ($milestoneId) {
    $stmt = $pdo->prepare("SELECT * FROM milestones WHERE id = ? AND goal_id = ?");
    $stmt->execute([(int)$milestoneId, $goalId]);
    $targets = $stmt->fetchAll();
} elseif ($taskId) {
    // 单任务刷新模式
    $stmt = $pdo->prepare("SELECT * FROM tasks WHERE id = ? AND user_id = ?");
    $stmt->execute([$taskId, $userId]);
    $taskData = $stmt->fetch();
    if (!$taskData) { echo json_encode(['error' => '任务不存在']); exit; }

    $api = getActiveApi($pdo);
    if (!$api) { echo json_encode(['error' => '未配置AI接口']); exit; }

    $prompt = "用户目标是「{$goal['title']}」。当前任务是「{$taskData['title']}」。请生成一个同难度的替代任务。返回JSON: {\"title\": \"新任务\", \"description\": \"描述\"}";
    $result = callAgent($pdo, '你是AI教练，只返回JSON格式。', $prompt);
    if ($result && !empty($result['title'])) {
        $stmt = $pdo->prepare("UPDATE tasks SET title = ?, description = ? WHERE id = ?");
        $stmt->execute([$result['title'], $result['description'] ?? '', $taskId]);

        // 写入调整记忆
        $stmt = $pdo->prepare("INSERT INTO agent_memory (goal_id, user_id, memory_type, content) VALUES (?, ?, 'adjustment', ?)");
        $stmt->execute([$taskData['goal_id'], $userId, '用户请求更换任务，新任务「' . $result['title'] . '」']);

        echo json_encode(['success' => true, 'title' => $result['title'], 'description' => $result['description'] ?? '']);
    } else {
        echo json_encode(['error' => 'AI生成失败，请重试']);
    }
    exit;
} else {
    echo json_encode(['error' => '缺少参数']);
    exit;
}

// 里程碑调整
$api = getActiveApi($pdo);
if (!$api) { echo json_encode(['error' => '未配置AI接口']); exit; }

// 获取全部里程碑（用于上下文）
$stmt = $pdo->prepare("SELECT * FROM milestones WHERE goal_id = ? ORDER BY sort_order ASC");
$stmt->execute([$goalId]);
$allMilestones = $stmt->fetchAll();

$allList = '';
foreach ($allMilestones as $m) {
    $allList .= "- 阶段" . $m['sort_order'] . ": " . $m['title'] . " (" . $m['description'] . ")\n";
}

$currentList = '';
$targetIds = array_column($targets, 'id');
foreach ($targets as $t) {
    $currentList .= "- 阶段" . $t['sort_order'] . ": " . $t['title'] . "\n";
}

$isSingle = (count($targets) === 1);

if ($isSingle) {
    $target = $targets[0];
    $prevStep = '';
    $nextStep = '';
    foreach ($allMilestones as $i => $m) {
        if ($m['id'] == $target['id']) {
            if ($i > 0) $prevStep = $allMilestones[$i - 1]['title'];
            if ($i < count($allMilestones) - 1) $nextStep = $allMilestones[$i + 1]['title'];
            break;
        }
    }

    $contextStr = "";
    if ($prevStep) $contextStr .= "前一步是：「{$prevStep}」\n";
    if ($nextStep) $contextStr .= "后一步是：「{$nextStep}」\n";

    if ($mode === 'random') {
        $prompt = "用户目标是「{$goal['title']}」。完整步骤路线：
$allList
需要替换的是阶段{$target['sort_order']}：「{$target['title']}」
{$contextStr}
请生成一个替代步骤，要求：
1. 必须能承接前一步的成果
2. 必须能为后一步做铺垫
3. 换一种方式或角度，但难度相当
返回JSON: [{\"title\": \"步骤标题\", \"description\": \"达成标准\", \"required_days\": 7}]
只返回JSON。";
    } else {
        $prompt = "用户目标是「{$goal['title']}」。完整步骤路线：
$allList
需要调整的是阶段{$target['sort_order']}：「{$target['title']}」
{$contextStr}
用户的调整原因：「{$reason}」

请根据用户需求重新设计这个步骤，要求：
1. 必须能承接前一步的成果
2. 必须能为后一步做铺垫
3. 符合用户提出的调整方向
返回JSON: [{\"title\": \"步骤标题\", \"description\": \"达成标准\", \"required_days\": 7}]
只返回JSON。";
    }
} else {
    if ($mode === 'random') {
        $prompt = "用户目标是「{$goal['title']}」。以下是当前的里程碑步骤：
$currentList
请随机重新生成这些步骤，保持数量不变（" . count($targets) . "个），保持递进关系，但换一种角度或路径。
返回JSON数组: [{\"title\": \"步骤标题\", \"description\": \"达成标准\", \"required_days\": 7}]
只返回JSON。";
    } else {
        $prompt = "用户目标是「{$goal['title']}」。以下是当前的里程碑步骤：
$currentList
用户提出调整原因：「{$reason}」

请根据用户的需求重新调整这些步骤，保持数量不变（" . count($targets) . "个），保持递进关系。
返回JSON数组: [{\"title\": \"步骤标题\", \"description\": \"达成标准\", \"required_days\": 7}]
只返回JSON。";
    }
}

$agentResult = callAgent($pdo, '你是AI教练，只返回JSON格式。', $prompt);

if (!is_array($agentResult) || empty($agentResult)) {
    echo json_encode(['error' => 'AI生成失败，请重试']);
    exit;
}

// 如果返回的是 [{...}] 直接用，如果被包了一层就取出来
$newSteps = isset($agentResult[0]) ? $agentResult : (isset($agentResult['milestones']) ? $agentResult['milestones'] : []);

if (empty($newSteps)) {
    echo json_encode(['error' => 'AI返回格式异常']);
    exit;
}

// 更新里程碑
foreach ($targets as $i => $old) {
    if (isset($newSteps[$i])) {
        $new = $newSteps[$i];
        $stmt = $pdo->prepare("UPDATE milestones SET title = ?, description = ?, required_days = ? WHERE id = ?");
        $stmt->execute([
            trim($new['title'] ?? $old['title']),
            trim($new['description'] ?? ''),
            (int)($new['required_days'] ?? $old['required_days']),
            $old['id']
        ]);
    }
}

echo json_encode(['success' => true, 'updated' => count($targets)]);
