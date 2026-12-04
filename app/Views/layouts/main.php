<?php declare(strict_types=1); ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title ?? 'MiniMVC') ?></title>
    <?= \Core\View::yield('head') ?>
</head>
<body>
<header>
    <nav>
        <a href="/">Home</a>
        <a href="/users">Users</a>
        <a href="/users/create">Create User</a>
    </nav>
</header>

<main>
    <?php
    // flash messages
    if (\session_status() !== PHP_SESSION_ACTIVE && function_exists('start_secure_session')) {
        start_secure_session();
    }
    ?>
    <?php if (! empty($_SESSION['_flash'])): ?>
        <?php foreach ($_SESSION['_flash'] as $type => $message): ?>
            <div class="alert alert-<?= e($type) ?>"><?= e(is_array($message) ? json_encode($message) : $message) ?></div>
        <?php endforeach; ?>
        <?php $_SESSION['_flash'] = []; ?>
    <?php endif; ?>

    <?= $content ?? '' ?>
</main>

<?= \Core\View::yield('scripts') ?>
</body>
</html>
