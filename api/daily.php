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
        $date = $_GET['date'] ?? date('Y-m-d');
        $stmt = $pdo->prepare("SELECT dl.*, t.title as task_title, g.title as goal_title
            FROM daily_logs dl
            JOIN tasks t ON dl.task_id = t.id
            JOIN goals g ON t.goal_id = g.id
            WHERE dl.user_id = ? AND dl.log_date = ?
            ORDER BY dl.created_at DESC");
        $stmt->execute([$userId, $date]);
        echo json_encode($stmt->fetchAll());
        break;

    case 'POST':
        $data = json_decode(file_get_contents('php://input'), true);
        $action = $data['action'] ?? '';

        if ($action === 'stats') {
            $days = (int)($data['days'] ?? 7);
            $startDate = date('Y-m-d', strtotime("-{$days} days"));

            $stmt = $pdo->prepare("SELECT log_date, status, COUNT(*) as count
                FROM daily_logs
                WHERE user_id = ? AND log_date >= ?
                GROUP BY log_date, status
                ORDER BY log_date ASC");
            $stmt->execute([$userId, $startDate]);
            echo json_encode($stmt->fetchAll());
        } else {
            http_response_code(400);
            echo json_encode(['error' => '未知操作']);
        }
        break;

    default:
        http_response_code(405);
        echo json_encode(['error' => '方法不允许']);
}
