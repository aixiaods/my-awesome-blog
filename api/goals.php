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
    case 'GET':
        $stmt = $pdo->prepare("SELECT g.id, g.user_id, g.title, g.status, g.is_current, g.streak, g.last_active_date, g.daily_practice, g.created_date, g.created_at FROM goals g WHERE g.user_id = ? ORDER BY g.is_current DESC, g.created_at DESC");
        $stmt->execute([$userId]);
        $goals = $stmt->fetchAll();

        foreach ($goals as &$g) {
            $s = $pdo->prepare("SELECT COUNT(*) as total, SUM(CASE WHEN status='completed' THEN 1 ELSE 0 END) as done FROM milestones WHERE goal_id = ?");
            $s->execute([$g['id']]);
            $ms = $s->fetch();
            $g['total_milestones'] = (int)$ms['total'];
            $g['done_milestones'] = (int)$ms['done'];
        }
        unset($g);

        echo json_encode($goals);
        break;

    case 'POST':
        $title = trim($data['title'] ?? '');
        $description = trim($data['description'] ?? '');
        if (empty($title)) {
            http_response_code(400);
            echo json_encode(['error' => '标题不能为空']);
            exit;
        }
        $stmt = $pdo->prepare("INSERT INTO goals (user_id, title, is_current, created_date) VALUES (?, ?, 0, ?)");
        $stmt->execute([$userId, $title, date('Y-m-d')]);
        echo json_encode(['id' => $pdo->lastInsertId(), 'message' => '创建成功']);
        break;

    case 'PUT':
        $id = (int)($data['id'] ?? 0);
        $action = $data['action'] ?? '';

        $stmt = $pdo->prepare("SELECT id FROM goals WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $userId]);
        if (!$stmt->fetch()) {
            http_response_code(404);
            echo json_encode(['error' => '目标不存在']);
            exit;
        }

        if ($action === 'switch') {
            // 切换当前目标
            $stmt = $pdo->prepare("UPDATE goals SET is_current = 0 WHERE user_id = ?");
            $stmt->execute([$userId]);
            $stmt = $pdo->prepare("UPDATE goals SET is_current = 1 WHERE id = ? AND user_id = ?");
            $stmt->execute([$id, $userId]);
            echo json_encode(['message' => '已切换']);
        } else {
            echo json_encode(['message' => 'ok']);
        }
        break;

    case 'DELETE':
        $id = (int)($data['id'] ?? 0);
        $stmt = $pdo->prepare("DELETE FROM goals WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $userId]);

        // 如果删的是当前目标，自动把剩余第一个设为当前
        $stmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM goals WHERE user_id = ? AND is_current = 1");
        $stmt->execute([$userId]);
        if ($stmt->fetch()['cnt'] == 0) {
            $stmt = $pdo->prepare("UPDATE goals SET is_current = 1 WHERE user_id = ? ORDER BY created_at DESC LIMIT 1");
            $stmt->execute([$userId]);
        }

        echo json_encode(['message' => '已删除']);
        break;

    default:
        http_response_code(405);
        echo json_encode(['error' => '方法不允许']);
}
