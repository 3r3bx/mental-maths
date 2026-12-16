<?php
declare(strict_types=1);
defined('WV') or exit;

function page_setup(bool $isPost): void
{
    $error = '';
    if ($isPost) {
        $pw = (string)($_POST['password'] ?? '');
        if (mb_strlen($pw) < 10) {
            $error = 'Use at least 10 characters.';
        } elseif ($pw !== (string)($_POST['password2'] ?? '')) {
            $error = 'The two passwords are different.';
        } elseif (setting('password_hash') === null) {
            set_setting('password_hash', password_hash($pw, PASSWORD_DEFAULT));
            session_regenerate_id(true);
            $_SESSION['auth'] = true;
            flash('Your vault is ready. Add your first watch.');
            redirect('?p=new');
        }
    }
    page_start('Set up');
    ?>
    <div class="narrow auth">
      <div class="auth-mark"><img src="assets/icon.svg" alt="" width="64" height="64"></div>
      <h1>Welcome to <?= h(config()['app_name']) ?></h1>
      <p class="muted">Choose a password. You'll use it to open your collection from any browser. Everything you add, photos included, is stored in this server's <?= driver() === 'mysql' ? 'MySQL' : 'SQLite' ?> database.</p>
      <?php if ($error): ?><p class="flash flash-error"><?= h($error) ?></p><?php endif; ?>
      <form method="post" action="?p=setup" class="stack">
        <?= csrf_field() ?>
        <label>Password <input type="password" name="password" autocomplete="new-password" minlength="10" required autofocus></label>
        <label>Same password again <input type="password" name="password2" autocomplete="new-password" minlength="10" required></label>
        <button class="btn">Create my vault</button>
      </form>
    </div>
    <?php
    page_end();
}

function page_login(bool $isPost): void
{
    if (logged_in()) {
        redirect('?p=list');
    }
    $error = '';
    if ($isPost) {
        if (password_verify((string)($_POST['password'] ?? ''), (string)setting('password_hash'))) {
            session_regenerate_id(true);
            $_SESSION['auth'] = true;
            $to = (string)($_SESSION['after_login'] ?? '?p=list');
            unset($_SESSION['after_login']);
            redirect(str_starts_with($to, '?') ? $to : '?p=list');
        }
        sleep(1); // slow down guessing
        $error = 'That password is not right.';
    }
    page_start('Log in');
    ?>
    <div class="narrow auth">
      <div class="auth-mark"><img src="assets/icon.svg" alt="" width="64" height="64"></div>
      <h1><?= h(config()['app_name']) ?></h1>
      <?php if ($error): ?><p class="flash flash-error"><?= h($error) ?></p><?php endif; ?>
      <form method="post" action="?p=login" class="stack">
        <?= csrf_field() ?>
        <label>Password <input type="password" name="password" autocomplete="current-password" required autofocus></label>
        <button class="btn">Open</button>
      </form>
    </div>
    <?php
    page_end();
}

function action_logout(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
    redirect('?p=login');
}

function action_password(): void
{
    if (!password_verify((string)($_POST['current'] ?? ''), (string)setting('password_hash'))) {
        flash('Your current password is not right.', 'error');
    } elseif (mb_strlen((string)($_POST['password'] ?? '')) < 10) {
        flash('Use at least 10 characters for the new password.', 'error');
    } elseif ($_POST['password'] !== ($_POST['password2'] ?? '')) {
        flash('The two new passwords are different.', 'error');
    } else {
        set_setting('password_hash', password_hash((string)$_POST['password'], PASSWORD_DEFAULT));
        flash('Password changed.');
    }
    redirect('?p=settings');
}
