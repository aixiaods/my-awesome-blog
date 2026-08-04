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

switch ($method) {
    case 'GET':
        $goalId = (int)($_GET['goal_id'] ?? 0);
        if ($goalId) {
            $stmt = $pdo->prepare("SELECT * FROM tasks WHERE goal_id = ? AND user_id = ? ORDER BY id ASC");
            $stmt->execute([$goalId, $userId]);
        } else {
            $date = $_GET['date'] ?? date('Y-m-d');
            $stmt = $pdo->prepare("SELECT t.*, g.title as goal_title FROM tasks t JOIN goals g ON t.goal_id = g.id WHERE t.user_id = ? AND t.scheduled_date = ? ORDER BY t.id ASC");
            $stmt->execute([$userId, $date]);
        }
        echo json_encode($stmt->fetchAll());
        break;

    case 'POST':
        $data = json_decode(file_get_contents('php://input'), true);
        $goalId = (int)($data['goal_id'] ?? 0);
        $title = trim($data['title'] ?? '');
        $description = trim($data['description'] ?? '');
        $scheduledDate = $data['scheduled_date'] ?? date('Y-m-d');
        $taskType = $data['task_type'] ?? 'practice';

        if (empty($title) || empty($goalId)) {
            http_response_code(400);
            echo json_encode(['error' => '标题和目标不能为空']);
            exit;
        }

        $stmt = $pdo->prepare("INSERT INTO tasks (goal_id, user_id, title, description, task_type, scheduled_date) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$goalId, $userId, $title, $description, $taskType, $scheduledDate]);
        echo json_encode(['id' => $pdo->lastInsertId(), 'message' => '创建成功']);
        break;

    case 'PUT':
        $data = json_decode(file_get_contents('php://input'), true);
        $id = (int)($data['id'] ?? 0);
        $action = $data['action'] ?? '';

        $stmt = $pdo->prepare("SELECT * FROM tasks WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $userId]);
        $task = $stmt->fetch();

        if (!$task) {
            http_response_code(404);
            echo json_encode(['error' => '任务不存在']);
            exit;
        }

        if ($action === 'complete') {
            $stmt = $pdo->prepare("UPDATE tasks SET status = 'completed', completed_at = NOW() WHERE id = ?");
            $stmt->execute([$id]);
            $stmt = $pdo->prepare("INSERT INTO daily_logs (user_id, task_id, log_date, status) VALUES (?, ?, CURDATE(), 'completed')");
            $stmt->execute([$userId, $id]);

            // 写入 Agent 观察记忆
            $stmt = $pdo->prepare("INSERT INTO agent_memory (goal_id, user_id, memory_type, content) VALUES (?, ?, 'observation', ?)");
            $stmt->execute([$task['goal_id'], $userId, '用户完成任务「' . $task['title'] . '」']);

            echo json_encode(['message' => '已完成']);
        } else {
            $title = trim($data['title'] ?? $task['title']);
            $description = trim($data['description'] ?? $task['description']);
            $stmt = $pdo->prepare("UPDATE tasks SET title = ?, description = ? WHERE id = ? AND user_id = ?");
            $stmt->execute([$title, $description, $id, $userId]);
            echo json_encode(['message' => '更新成功']);
        }
        break;

    case 'DELETE':
        $data = json_decode(file_get_contents('php://input'), true);
        $id = (int)($data['id'] ?? 0);
        $stmt = $pdo->prepare("DELETE FROM tasks WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $userId]);
        echo json_encode(['message' => '删除成功']);
        break;

    default:
        http_response_code(405);
        echo json_encode(['error' => '方法不允许']);
}
