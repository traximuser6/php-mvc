<?php
declare(strict_types=1); /** @var array<string,mixed> $user */ ?>
<h1><?= e($user['name']) ?></h1>
<p>ID: <?= e((string) $user['id']) ?></p>
<p>Email: <?= e($user['email']) ?></p>
<p>Created: <?= e($user['created_at'] ?? '') ?></p>
<p><a href="/users">&larr; Back to users</a></p>
