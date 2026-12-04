<?php
declare(strict_types=1);
// home view. $name escaped via e().
\Core\View::section('head');
?>
<style>body{font-family:system-ui,sans-serif;margin:2rem}</style>
<?php \Core\View::endSection(); ?>

<h1>Welcome to <?= e($title ?? 'MiniMVC') ?></h1>
<p>Hello, <?= e($name ?? 'friend') ?>!</p>
<p>This is a teaching-grade custom MVC framework built in vanilla PHP.</p>
<ul>
    <li><a href="/users">See users</a></li>
    <li><a href="/users/create">Create a user</a></li>
</ul>
