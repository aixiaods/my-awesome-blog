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
$method = $_SERVER['REQUEST_METHOD'];
$data = json_decode(file_get_contents('php://input'), true);

switch ($method) {
    case 'POST':
        $goalId = (int)($data['goal_id'] ?? 0);
        $content = trim($data['content'] ?? '');

        if (empty($content) || !$goalId) {
            echo json_encode(['error' => '内容不能为空']);
            exit;
        }

        // 验证目标属于该用户
        $stmt = $pdo->prepare("SELECT id, title FROM goals WHERE id = ? AND user_id = ?");
        $stmt->execute([$goalId, $userId]);
        $goal = $stmt->fetch();
        if (!$goal) { echo json_encode(['error' => '目标不存在']); exit; }

        // 存入补充
        $stmt = $pdo->prepare("INSERT INTO goal_contexts (goal_id, content) VALUES (?, ?)");
        $stmt->execute([$goalId, $content]);

        // 获取所有补充和当前里程碑，让 Agent 根据补充调整步骤
        $stmt = $pdo->prepare("SELECT content FROM goal_contexts WHERE goal_id = ?");
        $stmt->execute([$goalId]);
        $allContexts = array_column($stmt->fetchAll(), 'content');

        $stmt = $pdo->prepare("SELECT * FROM milestones WHERE goal_id = ? ORDER BY sort_order ASC");
        $stmt->execute([$goalId]);
        $milestones = $stmt->fetchAll();

        if (!empty($milestones)) {
            $stepsList = '';
            foreach ($milestones as $m) {
                $stepsList .= "- 阶段" . $m['sort_order'] . ": " . $m['title'] . " (" . $m['description'] . ")\n";
            }

            $contextStr = implode("\n", array_map(function($c) { return "- " . $c; }, $allContexts));

            $prompt = "用户目标是「{$goal['title']}」。

用户补充的相关经历/基础：
$contextStr

当前步骤规划：
$stepsList

请根据用户的已有经历，判断是否需要调整步骤。如果用户已有相关基础，可以跳过一些入门步骤或提高难度。
返回调整后的完整步骤（保持" . count($milestones) . "个）：
[{\"title\": \"步骤标题\", \"description\": \"达成标准\", \"required_days\": 7}]
只返回JSON数组。如果不需要调整就返回和原来一样的内容。";

            $result = callAgent($pdo, '你是AI教练，只返回JSON格式。', $prompt);

            if (is_array($result) && !empty($result)) {
                $newSteps = isset($result[0]) ? $result : [];
                foreach ($milestones as $i => $old) {
                    if (isset($newSteps[$i])) {
                        $new = $newSteps[$i];
                        $stmt = $pdo->prepare("UPDATE milestones SET title = ?, description = ?, required_days = ? WHERE id = ?");
                        $stmt->execute([
                            trim($new['title'] ?? $old['title']),
                            trim($new['description'] ?? $old['description']),
                            (int)($new['required_days'] ?? $old['required_days']),
                            $old['id']
                        ]);
                    }
                }
            }
        }

        echo json_encode(['success' => true]);
        break;

    case 'DELETE':
        $id = (int)($data['id'] ?? 0);

        // 获取该补充对应的 goal_id
        $stmt = $pdo->prepare("SELECT gc.goal_id, g.title FROM goal_contexts gc JOIN goals g ON g.id = gc.goal_id WHERE gc.id = ? AND g.user_id = ?");
        $stmt->execute([$id, $userId]);
        $ctx = $stmt->fetch();
        if (!$ctx) { echo json_encode(['error' => '不存在']); exit; }

        // 删除
        $stmt = $pdo->prepare("DELETE FROM goal_contexts WHERE id = ?");
        $stmt->execute([$id]);

        // 获取剩余补充和里程碑，让 Agent 重新评估
        $stmt = $pdo->prepare("SELECT content FROM goal_contexts WHERE goal_id = ?");
        $stmt->execute([$ctx['goal_id']]);
        $remaining = array_column($stmt->fetchAll(), 'content');

        $stmt = $pdo->prepare("SELECT * FROM milestones WHERE goal_id = ? ORDER BY sort_order ASC");
        $stmt->execute([$ctx['goal_id']]);
        $milestones = $stmt->fetchAll();

        if (!empty($milestones)) {
            $stepsList = '';
            foreach ($milestones as $m) {
                $stepsList .= "- 阶段" . $m['sort_order'] . ": " . $m['title'] . " (" . $m['description'] . ")\n";
            }

            $contextStr = empty($remaining) ? '用户没有补充任何相关经历（纯新手）' : implode("\n", array_map(function($c) { return "- " . $c; }, $remaining));

            $prompt = "用户目标是「{$ctx['title']}」。

用户当前补充的相关经历：
$contextStr

当前步骤规划：
$stepsList

用户刚删除了一条经历补充，请根据剩余经历重新评估步骤是否合理。如果用户现在没有相关经历了，步骤应该回归更基础的路线。
返回调整后的完整步骤（" . count($milestones) . "个）：
[{\"title\": \"步骤标题\", \"description\": \"达成标准\", \"required_days\": 7}]
只返回JSON数组。";

            $result = callAgent($pdo, '你是AI教练，只返回JSON格式。', $prompt);

            if (is_array($result) && !empty($result)) {
                $newSteps = isset($result[0]) ? $result : [];
                foreach ($milestones as $i => $old) {
                    if (isset($newSteps[$i])) {
                        $new = $newSteps[$i];
                        $stmt = $pdo->prepare("UPDATE milestones SET title = ?, description = ?, required_days = ? WHERE id = ?");
                        $stmt->execute([
                            trim($new['title'] ?? $old['title']),
                            trim($new['description'] ?? $old['description']),
                            (int)($new['required_days'] ?? $old['required_days']),
                            $old['id']
                        ]);
                    }
                }
            }
        }

        echo json_encode(['message' => '已删除']);
        break;

    default:
        http_response_code(405);
        echo json_encode(['error' => '方法不允许']);
}
