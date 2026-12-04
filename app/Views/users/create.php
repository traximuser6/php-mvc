<?php
declare(strict_types=1);
/** @var array<string, array<int,string>> $errors */
$oldName = old('name', '');
$oldEmail = old('email', '');
?>
<h1>Create user</h1>

<?php if (! empty($errors)): ?>
    <div class="errors" style="color:red">
        <ul>
            <?php foreach ($errors as $fieldErrors): ?>
                <?php foreach ($fieldErrors as $message): ?>
                    <li><?= e($message) ?></li>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="POST" action="/users">
    <?php /* CSRF token required by CsrfMiddleware */ ?>
    <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">

    <p>
        <label>Name</label><br>
        <input type="text" name="name" value="<?= e($oldName) ?>" required minlength="2" maxlength="255">
    </p>
    <p>
        <label>Email</label><br>
        <input type="email" name="email" value="<?= e($oldEmail) ?>" required>
    </p>
    <p>
        <label>Password</label><br>
        <input type="password" name="password" required minlength="6">
    </p>
    <button type="submit">Create</button>
</form>
<p><a href="/users">&larr; Back</a></p>
