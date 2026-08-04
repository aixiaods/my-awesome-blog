CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    avatar VARCHAR(255) DEFAULT '',
    role ENUM('user','admin','banned') DEFAULT 'user',
    membership ENUM('free','pro') DEFAULT 'free',
    membership_expires DATE,
    daily_calls_used INT DEFAULT 0,
    last_call_date DATE,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS goals (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(200) NOT NULL,
    goal_type ENUM('skill','project') DEFAULT 'skill',
    status ENUM('active','completed','archived') DEFAULT 'active',
    is_current TINYINT(1) DEFAULT 0,
    current_milestone INT DEFAULT 1,
    streak INT DEFAULT 0,
    last_active_date DATE,
    daily_practice TEXT,
    created_date DATE,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_current (user_id, is_current)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS milestones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    goal_id INT NOT NULL,
    sort_order INT DEFAULT 1,
    title VARCHAR(200) NOT NULL,
    description TEXT,
    required_days INT DEFAULT 7,
    actual_days INT DEFAULT 0,
    status ENUM('locked','active','completed') DEFAULT 'locked',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (goal_id) REFERENCES goals(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tasks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    goal_id INT NOT NULL,
    user_id INT NOT NULL,
    title VARCHAR(200) NOT NULL,
    description TEXT,
    task_type ENUM('practice','milestone_task','extra') DEFAULT 'practice',
    scheduled_date DATE,
    status ENUM('pending','completed','expired') DEFAULT 'pending',
    completed_at DATETIME,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (goal_id) REFERENCES goals(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_date (user_id, goal_id, scheduled_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS daily_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    task_id INT NOT NULL,
    log_date DATE NOT NULL,
    status ENUM('completed','expired') NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS goal_contexts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    goal_id INT NOT NULL,
    content TEXT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (goal_id) REFERENCES goals(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS api_providers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    api_url VARCHAR(500) NOT NULL,
    api_key VARCHAR(500) NOT NULL,
    model_name VARCHAR(100) NOT NULL,
    is_active TINYINT(1) DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS agent_config (
    id INT AUTO_INCREMENT PRIMARY KEY,
    config_key VARCHAR(100) NOT NULL UNIQUE,
    config_value TEXT,
    description VARCHAR(200),
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS agent_prompts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    prompt_key VARCHAR(50) NOT NULL UNIQUE,
    title VARCHAR(100) NOT NULL,
    system_message TEXT,
    prompt_template TEXT,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS agent_rules (
    id INT AUTO_INCREMENT PRIMARY KEY,
    rule_type ENUM('forbidden','example','trigger') NOT NULL,
    content TEXT NOT NULL,
    is_active TINYINT(1) DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS agent_memory (
    id INT AUTO_INCREMENT PRIMARY KEY,
    goal_id INT NOT NULL,
    user_id INT NOT NULL,
    memory_type ENUM('decision','observation','adjustment') DEFAULT 'decision',
    content TEXT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (goal_id) REFERENCES goals(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_goal_recent (goal_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS agent_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    goal_id INT,
    request_prompt TEXT,
    response_content TEXT,
    tokens_used INT DEFAULT 0,
    duration_ms INT DEFAULT 0,
    is_success TINYINT(1) DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS level_config (
    id INT AUTO_INCREMENT PRIMARY KEY,
    level INT NOT NULL UNIQUE,
    title VARCHAR(50) NOT NULL,
    icon VARCHAR(10) DEFAULT '',
    required_days INT NOT NULL DEFAULT 5,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS site_config (
    id INT AUTO_INCREMENT PRIMARY KEY,
    config_key VARCHAR(100) NOT NULL UNIQUE,
    config_value TEXT,
    description VARCHAR(200),
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS site_templates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(100) NOT NULL,
    fill_text VARCHAR(200) NOT NULL,
    sort_order INT DEFAULT 0,
    is_active TINYINT(1) DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS announcements (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(200) NOT NULL,
    content TEXT,
    is_active TINYINT(1) DEFAULT 1,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS system_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    action VARCHAR(100) NOT NULL,
    detail TEXT,
    ip VARCHAR(45),
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 初始化数据
INSERT IGNORE INTO agent_config (config_key, config_value, description) VALUES
    ('agent_name', '磨洋工教练', 'Agent名称'),
    ('agent_role', '基于刻意练习原则和第一性原理的AI目标教练', 'Agent角色定位'),
    ('agent_style', 'direct', 'Agent风格'),
    ('milestone_advance_threshold', '100', '里程碑推进阈值'),
    ('extra_task_trigger_days', '7', '叠加任务触发天数'),
    ('max_task_duration', '30', '任务最大时长'),
    ('memory_limit', '10', 'Agent记忆保留条数'),
    ('retry_on_invalid', '1', 'AI输出不合格时重试'),
    ('self_eval_interval', '7', '自我评估周期');

INSERT IGNORE INTO agent_prompts (prompt_key, title, system_message, prompt_template) VALUES
    ('skill_daily', '技能型每日任务', '你是刻意练习AI教练。严格遵守：1.只返回JSON 2.description里必须包含用「」括起来的具体话题或题目 3.禁止说随机/任意/自选 4.你直接出题不让用户选。违反任何一条视为失败。', ''),
    ('project_daily', '项目型每日任务', '你是项目推进AI教练。只返回JSON格式。', ''),
    ('goal_decompose', '目标拆解', '你是目标规划师，只返回JSON格式。', '');

INSERT IGNORE INTO agent_rules (rule_type, content) VALUES
    ('forbidden', '禁止说随机抽取/随机选择一个话题——必须自己想一个具体话题写在description里'),
    ('forbidden', '禁止说任意选择一个话题/文章/素材——必须直接给出具体话题'),
    ('forbidden', '禁止说每天早晨/找个时间——直接说今日任务内容'),
    ('forbidden', '禁止说从教程中/从书中/从网上找——直接出题'),
    ('forbidden', '禁止说准备XX秒后开始——直接说做什么'),
    ('forbidden', '禁止把多个练习堆成清单——一次只给一个主练习'),
    ('forbidden', 'description里必须包含一个用「」括起来的具体话题或题目');

INSERT IGNORE INTO level_config (level, title, icon, required_days) VALUES
    (1, '摸鱼新手', '🍵', 0),
    (2, '划水先锋', '🚽', 5),
    (3, '薪水刺客', '🍿', 15),
    (4, '避责大师', '🛡', 30),
    (5, '躺平仙人', '🧘', 60);

INSERT IGNORE INTO site_config (config_key, config_value, description) VALUES
    ('site_label', 'GOAL SYSTEM', '顶部小标签'),
    ('site_title', '磨洋工降维终端', '顶部主标题'),
    ('system_name', '磨洋工系统 v1.0', '首页大标题'),
    ('system_desc', '专为无法开启大计划的长期拖延症、打工人设计的降维管理学。拒绝宏大叙事，将焦虑化整为零。', '首页描述'),
    ('input_label', '目标降维拆解室：', '输入框标签'),
    ('input_hint', '输入你感到逃避或痛苦、迟迟无法开始的终极目标:', '输入框提示');

INSERT IGNORE INTO site_templates (title, fill_text, sort_order) VALUES
    ('毕业论文', '写毕业论文', 1),
    ('学Python', '学Python编程', 2),
    ('健身', '去健身减肥', 3),
    ('雅思', '背雅思核心词汇', 4),
    ('晋升', '筹备工作晋升答辩', 5);
