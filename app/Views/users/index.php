<?php
declare(strict_types=1); /** @var array<int, array<string,mixed>> $users */ ?>
<h1>Users</h1>
<p><a href="/users/create">Create new user</a></p>

<?php if (empty($users)): ?>
    <p>No users yet.</p>
<?php else: ?>
    <table border="1" cellpadding="6" cellspacing="0">
        <thead>
            <tr><th>ID</th><th>Name</th><th>Email</th><th>Created</th><th></th></tr>
        </thead>
        <tbody>
        <?php foreach ($users as $user): ?>
            <tr>
                <td><?= e((string) $user['id']) ?></td>
                <td><?= e($user['name']) ?></td>
                <td><?= e($user['email']) ?></td>
                <td><?= e($user['created_at'] ?? '') ?></td>
                <td><a href="/users/<?= e((string) $user['id']) ?>">View</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
