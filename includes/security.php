<?php
/**
 * 安全工具类
 */
class Security {

    // 生成 CSRF Token
    public static function generateToken() {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    // 验证 CSRF Token
    public static function verifyToken($token) {
        return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
    }

    // 输出 CSRF 隐藏字段
    public static function csrfField() {
        return '<input type="hidden" name="_token" value="' . self::generateToken() . '">';
    }

    // 检查 POST 请求的 CSRF
    public static function checkCsrf() {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $token = $_POST['_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
            if (!self::verifyToken($token)) {
                http_response_code(403);
                die('安全验证失败，请刷新页面重试');
            }
        }
    }

    // 登录失败限制
    public static function checkLoginLimit($pdo, $ip, $maxAttempts = 5, $lockMinutes = 15) {
        $stmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM system_logs WHERE ip = ? AND action = 'login_failed' AND created_at > DATE_SUB(NOW(), INTERVAL ? MINUTE)");
        $stmt->execute([$ip, $lockMinutes]);
        $count = $stmt->fetch()['cnt'];
        return $count < $maxAttempts;
    }

    // 记录登录失败
    public static function logLoginFail($pdo, $ip, $username) {
        $stmt = $pdo->prepare("INSERT INTO system_logs (action, detail, ip) VALUES ('login_failed', ?, ?)");
        $stmt->execute(['尝试登录: ' . $username, $ip]);
    }

    // API 速率限制（根据会员等级）
    public static function checkRateLimit($pdo, $userId, $maxCalls = 20, $periodMinutes = 60) {
        // 从配置读取限制
        $stmt = $pdo->prepare("SELECT membership, daily_calls_used, last_call_date FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $user = $stmt->fetch();

        if (!$user) return false;

        $today = date('Y-m-d');

        // 如果是新的一天，重置计数
        if ($user['last_call_date'] !== $today) {
            $pdo->prepare("UPDATE users SET daily_calls_used = 0, last_call_date = ? WHERE id = ?")->execute([$today, $userId]);
            $user['daily_calls_used'] = 0;
        }

        // 读取限制配置
        $configs = $pdo->query("SELECT config_key, config_value FROM agent_config WHERE config_key IN ('free_daily_limit','pro_daily_limit')")->fetchAll();
        $limits = [];
        foreach ($configs as $c) $limits[$c['config_key']] = (int)$c['config_value'];

        $limit = $user['membership'] === 'pro' ? ($limits['pro_daily_limit'] ?? 50) : ($limits['free_daily_limit'] ?? 5);

        if ((int)$user['daily_calls_used'] >= $limit) {
            return false;
        }

        // 递增调用次数
        $pdo->prepare("UPDATE users SET daily_calls_used = daily_calls_used + 1 WHERE id = ?")->execute([$userId]);
        return true;
    }

    // 加密 API Key（存储时）
    public static function encryptKey($key) {
        $method = 'AES-256-CBC';
        $secret = self::getEncryptionSecret();
        $iv = openssl_random_pseudo_bytes(16);
        $encrypted = openssl_encrypt($key, $method, $secret, 0, $iv);
        return base64_encode($iv . '::' . $encrypted);
    }

    // 解密 API Key（读取时）
    public static function decryptKey($encrypted) {
        $method = 'AES-256-CBC';
        $secret = self::getEncryptionSecret();
        $data = base64_decode($encrypted);
        $parts = explode('::', $data, 2);
        if (count($parts) !== 2) return $encrypted; // 未加密的旧数据直接返回
        $iv = $parts[0];
        $encrypted = $parts[1];
        return openssl_decrypt($encrypted, $method, $secret, 0, $iv);
    }

    private static function getEncryptionSecret() {
        // 从配置文件读取，如果没有就生成一个
        $secretFile = __DIR__ . '/../config/.secret';
        if (file_exists($secretFile)) {
            return trim(file_get_contents($secretFile));
        }
        $secret = bin2hex(random_bytes(32));
        file_put_contents($secretFile, $secret);
        return $secret;
    }

    // 清理输入
    public static function clean($input) {
        if (is_array($input)) {
            return array_map([self::class, 'clean'], $input);
        }
        return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
    }

    // 验证文件上传安全
    public static function validateUpload($file, $maxSize = 2097152, $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp']) {
        if ($file['error'] !== UPLOAD_ERR_OK) return false;
        if ($file['size'] > $maxSize) return false;
        if (!in_array($file['type'], $allowedTypes)) return false;

        // 检查真实文件类型
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $realType = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        if (!in_array($realType, $allowedTypes)) return false;

        return true;
    }
}
