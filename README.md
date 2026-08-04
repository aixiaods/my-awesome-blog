# 磨洋工降维系统 v1.0

基于 AI Agent 的刻意练习目标管理系统。专为无法开启大计划的长期拖延症、打工人设计的降维管理学。

## 功能特性

- AI 智能目标拆解（技能型/项目型自动识别）
- 每日刻意练习任务动态生成（基于用户数据，非固定模板）
- 里程碑阶段管理
- Agent 记忆系统（决策连贯性）
- 多目标独立管理，自由切换
- 用户等级系统（摸鱼新手 → 躺平仙人）
- 完整后台管理（Agent 配置/API 管理/用户管理/网站信息）
- PWA 支持，移动端适配
- 兼容 OpenAI 格式 API（DeepSeek/ChatGPT/Gemini 等）

## 环境要求

| 项目 | 最低要求 |
|------|----------|
| PHP | >= 7.3 |
| MySQL | >= 5.7 |
| 必需扩展 | PDO_MySQL, cURL, mbstring, JSON, OpenSSL |

## 快速部署

### 方式一：宝塔 / 虚拟主机

1. 将整个 `goal-planner/` 目录上传至网站根目录
2. 确保 `config/` 和 `uploads/` 目录可写（chmod 755 或 777）
3. 浏览器访问 `http://你的域名/install.php`
4. 按安装向导完成配置（环境检测 → 数据库 → 管理员账号）
5. 安装完成后访问 `/admin/login.php` 配置 AI 接口

### 方式二：phpStudy / XAMPP 本地环境

1. 将目录放入 `WWW/`（phpStudy）或 `htdocs/`（XAMPP）
2. 启动 Apache + MySQL
3. 访问 `http://localhost/goal-planner/install.php`

### 方式三：Nginx 服务器

使用项目内的 `nginx.htaccess` 配置，示例：

```nginx
server {
    listen 80;
    server_name your-domain.com;
    root /www/goal-planner;
    index index.php;

    include /www/goal-planner/nginx.htaccess;

    location ~ \.php$ {
        fastcgi_pass 127.0.0.1:9000;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
    }
}
```

## 安装后配置

1. 登录后台 `/admin/login.php`
2. 进入「API 管理」添加 AI 接口（兼容 OpenAI 格式）
   - API 地址示例：`https://api.deepseek.com/v1/chat/completions`
   - 填入 API Key 和模型名称
3. 可选：在「网站信息」自定义首页文案和快捷模板

## 目录结构

```
goal-planner/
├── admin/          后台管理模块
├── api/            AJAX 接口
├── assets/         前端资源（CSS/JS）
├── config/         配置文件 + 数据库 Schema
├── includes/       公共组件（认证/安全/页头页脚）
├── uploads/        用户上传目录
├── index.php       首页（目标创建）
├── steps.php       目标拆解步骤页
├── daily.php       每日任务页
├── profile.php     个人中心
├── login.php       登录
├── register.php    注册
├── install.php     安装向导（一键建库建表）
└── manifest.json   PWA 配置
```

## 后台模块说明

| 模块 | 功能 |
|------|------|
| 仪表盘 | 数据概览、活跃用户、Agent 决策统计 |
| 用户管理 | 查看/禁用/重置密码/会员管理 |
| 等级系统 | 等级配置（图标/称号/所需天数） |
| Agent 管理 | 身份/Prompt/规则/记忆/日志 |
| API 管理 | 多 AI 接口添加/切换/测试 |
| 网站信息 | 首页文案/快捷模板配置 |
| 公告管理 | 发布/隐藏公告 |
| 系统日志 | 登录/操作审计日志 |
| 数据管理 | 统计/CSV 导出 |

## 技术栈

- 后端：PHP（原生，零框架依赖）
- 数据库：MySQL / MariaDB
- 前端：HTML + CSS + Vanilla JavaScript
- AI：OpenAI 兼容格式接口

## 注意事项

- 安装完成后 `install.php` 会自动锁定，无需手动删除
- `config/database.php` 由安装向导自动生成，请勿提前手动修改
- 生产环境建议关闭 PHP 错误显示（`display_errors = Off`）
- 建议为 `uploads/` 目录设置防执行（禁止运行 PHP 文件）

## 授权

商业授权，禁止未经授权的分发和二次销售。
