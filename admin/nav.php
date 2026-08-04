<button class="mobile-toggle" onclick="document.querySelector('.admin-nav').classList.toggle('open');document.querySelector('.nav-overlay').classList.toggle('open');">&#9776;</button>
<div class="nav-overlay" onclick="document.querySelector('.admin-nav').classList.remove('open');this.classList.remove('open');"></div>
<nav class="admin-nav">
    <h2>磨洋工后台</h2>
    <a href="index.php" class="<?= basename($_SERVER['PHP_SELF']) === 'index.php' ? 'active' : '' ?>"><span class="nav-icon">📊</span>仪表盘</a>
    <div class="nav-group">用户</div>
    <a href="users.php" class="<?= basename($_SERVER['PHP_SELF']) === 'users.php' ? 'active' : '' ?>"><span class="nav-icon">👥</span>用户管理</a>
    <a href="levels.php" class="<?= basename($_SERVER['PHP_SELF']) === 'levels.php' ? 'active' : '' ?>"><span class="nav-icon">⭐</span>等级系统</a>
    <div class="nav-group">AI</div>
    <a href="agent.php" class="<?= basename($_SERVER['PHP_SELF']) === 'agent.php' ? 'active' : '' ?>"><span class="nav-icon">🤖</span>Agent管理</a>
    <a href="settings.php" class="<?= basename($_SERVER['PHP_SELF']) === 'settings.php' ? 'active' : '' ?>"><span class="nav-icon">🔌</span>API管理</a>
    <div class="nav-group">内容</div>
    <a href="site.php" class="<?= basename($_SERVER['PHP_SELF']) === 'site.php' ? 'active' : '' ?>"><span class="nav-icon">🌐</span>网站信息</a>
    <a href="announcements.php" class="<?= basename($_SERVER['PHP_SELF']) === 'announcements.php' ? 'active' : '' ?>"><span class="nav-icon">📢</span>公告管理</a>
    <div class="nav-group">系统</div>
    <a href="logs.php" class="<?= basename($_SERVER['PHP_SELF']) === 'logs.php' ? 'active' : '' ?>"><span class="nav-icon">📋</span>系统日志</a>
    <a href="data.php" class="<?= basename($_SERVER['PHP_SELF']) === 'data.php' ? 'active' : '' ?>"><span class="nav-icon">💾</span>数据管理</a>
    <a href="login.php?logout=1" class="nav-logout"><span class="nav-icon">🚪</span>退出</a>
</nav>
